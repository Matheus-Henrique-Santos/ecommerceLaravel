<?php

use App\Cart\CartService;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderCancelled;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\OrderReturned;
use App\Events\OrderShipped;
use App\Listeners\SendOrderNotifications;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Orders\NewOrderReceived;
use App\Notifications\Orders\OrderCancellation;
use App\Notifications\Orders\OrderConfirmation;
use App\Notifications\Orders\PaymentConfirmed;
use App\Orders\CancelOrder;
use App\Orders\CheckoutException;
use App\Orders\PlaceOrder;
use App\Orders\ShippingAddress;
use App\Payments\HandlePaymentNotification;
use App\Payments\PaymentNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
});

function checkoutAs(User $customer): Order
{
    test()->actingAs($customer);

    return app(PlaceOrder::class)->handle($customer, new ShippingAddress(
        zipCode: '01310-100',
        street: 'Avenida Paulista',
        number: '1000',
        complement: null,
        district: 'Bela Vista',
        city: 'São Paulo',
        state: 'SP',
    ));
}

function webhookFor(Payment $payment, PaymentStatus $status, string $eventId = 'evt_1'): void
{
    $event = PaymentWebhookEvent::record('fake', new PaymentNotification(
        $eventId,
        $status,
        $payment->reference,
        $payment->amount_cents,
    ));

    app(HandlePaymentNotification::class)->handle($event);
}

it('wires the order lifecycle events to the notification listener', function () {
    Event::fake();

    Event::assertListening(OrderPlaced::class, [SendOrderNotifications::class, 'handleOrderPlaced']);
    Event::assertListening(OrderPaid::class, [SendOrderNotifications::class, 'handleOrderPaid']);
    Event::assertListening(OrderShipped::class, [SendOrderNotifications::class, 'handleOrderShipped']);
    Event::assertListening(OrderCancelled::class, [SendOrderNotifications::class, 'handleOrderCancelled']);
    Event::assertListening(OrderReturned::class, [SendOrderNotifications::class, 'handleOrderReturned']);
});

it('confirms the order to the customer and alerts every admin when an order is placed', function () {
    $customer = User::factory()->create();
    [$admin, $otherAdmin] = User::factory()->admin()->count(2)->create();
    test()->actingAs($customer);
    app(CartService::class)->add(Product::factory()->create(['stock' => 5]), 2);

    $order = checkoutAs($customer);

    Notification::assertSentToTimes($customer, OrderConfirmation::class, 1);
    Notification::assertSentTo($customer, OrderConfirmation::class, fn (OrderConfirmation $n) => $n->order->is($order));
    Notification::assertSentTo([$admin, $otherAdmin], NewOrderReceived::class);
    Notification::assertNotSentTo($customer, NewOrderReceived::class);
});

it('sends nothing when the checkout fails', function () {
    $customer = User::factory()->create();
    test()->actingAs($customer);
    $product = Product::factory()->create(['stock' => 5]);
    app(CartService::class)->add($product, 3);
    Product::query()->whereKey($product->id)->update(['stock' => 1]);

    expect(fn () => checkoutAs($customer))->toThrow(CheckoutException::class);

    Notification::assertNothingSent();
});

it('confirms the payment once, even when the gateway repeats the webhook', function () {
    $payment = Payment::factory()->for(Order::factory())->create();

    webhookFor($payment, PaymentStatus::Approved, 'evt_1');
    webhookFor($payment, PaymentStatus::Approved, 'evt_2');

    Notification::assertSentToTimes($payment->order->user, PaymentConfirmed::class, 1);
    Notification::assertNotSentTo($payment->order->user, OrderCancellation::class);
});

it('tells the customer the order was cancelled because the payment was refused', function () {
    $payment = Payment::factory()->for(Order::factory())->create();
    OrderItem::factory()->for($payment->order)->create();

    webhookFor($payment, PaymentStatus::Refused);

    Notification::assertSentTo(
        $payment->order->user,
        OrderCancellation::class,
        fn (OrderCancellation $n, array $channels, User $notifiable) => str_contains(
            (string) $n->toMail($notifiable)->render(),
            'O pagamento não foi aprovado pela operadora',
        ),
    );
    Notification::assertNotSentTo($payment->order->user, PaymentConfirmed::class);
});

it('notifies a cancellation only once', function () {
    $order = Order::factory()->create();

    app(CancelOrder::class)->handle($order);
    expect(fn () => app(CancelOrder::class)->handle($order))->toThrow(Exception::class);

    Notification::assertSentToTimes($order->user, OrderCancellation::class, 1);
});

it('does not notify a change that was rolled back', function () {
    $order = Order::factory()->create();

    try {
        DB::transaction(function () use ($order): void {
            app(CancelOrder::class)->handle($order);

            throw new RuntimeException('Something failed after the cancellation.');
        });
    } catch (RuntimeException) {
        // expected
    }

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
    Notification::assertNothingSent();
});

it('queues every order e-mail and only after the transaction commits', function (string $class) {
    $notification = new $class(Order::factory()->create());

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->afterCommit)->toBeTrue()
        ->and($notification->tries)->toBe(3)
        ->and($notification->via(new stdClass))->toBe(['mail']);
})->with([
    OrderConfirmation::class,
    PaymentConfirmed::class,
    OrderCancellation::class,
    NewOrderReceived::class,
]);

it('renders the order summary with items, discount, total and address', function () {
    $order = Order::factory()->create([
        'number' => '20261129-ABC123',
        'customer_name' => 'Ana Souza',
        'subtotal_cents' => 30_000,
        'discount_cents' => 3_000,
        'total_cents' => 27_000,
        'coupon_code' => 'BEMVINDO10',
        'shipping_street' => 'Avenida Paulista',
        'shipping_number' => '1000',
        'shipping_city' => 'São Paulo',
    ]);
    OrderItem::factory()->for($order)->create([
        'product_name' => 'Cadeira | Gamer',
        'unit_price_cents' => 15_000,
        'quantity' => 2,
        'subtotal_cents' => 30_000,
    ]);

    $mail = (new OrderConfirmation($order))->toMail($order->user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Recebemos seu pedido 20261129-ABC123')
        ->and($html)->toContain('Ana Souza')
        ->toContain('Cadeira | Gamer')
        ->toContain('R$ 300,00')
        ->toContain('BEMVINDO10')
        ->toContain('R$ 30,00')
        ->toContain('R$ 270,00')
        ->toContain('Avenida Paulista, 1000')
        ->toContain(route('orders.show', $order));
});

it('hides the discount line when no coupon was used', function () {
    $order = Order::factory()->create();
    OrderItem::factory()->for($order)->create();

    $html = (string) (new PaymentConfirmed($order))->toMail($order->user)->render();

    expect($html)->toContain('Pagamento confirmado')
        ->not->toContain('Desconto');
});

it('gives admins the customer contact and the order total in the subject', function () {
    $order = Order::factory()->create([
        'customer_name' => 'Bruno Lima',
        'customer_email' => 'bruno@example.com',
        'subtotal_cents' => 12_345,
        'total_cents' => 12_345,
    ]);
    $admin = User::factory()->admin()->create();

    $mail = (new NewOrderReceived($order))->toMail($admin);

    expect($mail->subject)->toBe("Novo pedido {$order->number} — R$ 123,45")
        ->and((string) $mail->render())->toContain('Bruno Lima')->toContain('bruno@example.com');
});
