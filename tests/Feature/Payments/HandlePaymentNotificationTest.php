<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\ProcessPaymentWebhook;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Orders\RefundRequired;
use App\Payments\HandlePaymentNotification;
use App\Payments\PaymentNotification;
use Illuminate\Support\Facades\Notification;

function paymentFor(OrderStatus $orderStatus = OrderStatus::Pending, ?Product $product = null, int $quantity = 1): Payment
{
    $order = Order::factory()->status($orderStatus)->create(['total_cents' => 10_000]);

    if ($product !== null) {
        OrderItem::factory()->for($order)->for($product)->create(['quantity' => $quantity]);
    }

    return Payment::factory()->for($order)->create();
}

function notify(Payment $payment, PaymentStatus $status, ?int $amountCents = null, string $eventId = 'evt_1'): string
{
    $event = PaymentWebhookEvent::record('fake', new PaymentNotification(
        $eventId,
        $status,
        $payment->reference,
        $amountCents ?? $payment->amount_cents,
    ));

    return app(HandlePaymentNotification::class)->handle($event);
}

it('approves the payment and marks the order as paid', function () {
    $payment = paymentFor();

    expect(notify($payment, PaymentStatus::Approved))->toBe('approved');

    $payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::Approved)
        ->and($payment->paid_at)->not->toBeNull()
        ->and($payment->order->status)->toBe(OrderStatus::Paid)
        ->and(PaymentWebhookEvent::sole()->isProcessed())->toBeTrue();
});

it('refuses the payment, cancels the order and returns the stock', function () {
    $product = Product::factory()->create(['stock' => 1]);
    $payment = paymentFor(product: $product, quantity: 2);

    expect(notify($payment, PaymentStatus::Refused))->toBe('refused');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Refused)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($product->fresh()->stock)->toBe(3);
});

it('processes each event only once', function () {
    $product = Product::factory()->create(['stock' => 0]);
    $payment = paymentFor(product: $product, quantity: 2);
    $event = PaymentWebhookEvent::record('fake', new PaymentNotification('evt_1', PaymentStatus::Refused, $payment->reference, $payment->amount_cents));

    (new ProcessPaymentWebhook($event))->handle(app(HandlePaymentNotification::class));
    (new ProcessPaymentWebhook($event))->handle(app(HandlePaymentNotification::class));

    expect($product->fresh()->stock)->toBe(2)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('ignores a late event for a payment that is already final', function () {
    $payment = paymentFor();
    notify($payment, PaymentStatus::Approved, eventId: 'evt_1');

    expect(notify($payment, PaymentStatus::Refused, eventId: 'evt_2'))->toBe('ignored: payment already approved');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Approved)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('does not approve when the paid amount differs from the charge', function () {
    $payment = paymentFor();

    expect(notify($payment, PaymentStatus::Approved, amountCents: 1))->toBe('rejected: amount mismatch');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and(PaymentWebhookEvent::sole()->isProcessed())->toBeTrue();
});

it('flags a payment approved after its order was cancelled for refund and tells the admins', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $payment = paymentFor(OrderStatus::Cancelled);

    expect(notify($payment, PaymentStatus::Approved))->toBe('paid after cancellation: refund required');

    expect($payment->fresh()->status)->toBe(PaymentStatus::PaidAfterCancellation)
        ->and($payment->fresh()->paid_at)->not->toBeNull()
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Cancelled);
    Notification::assertSentTo($admin, RefundRequired::class, fn (RefundRequired $n) => $n->order->is($payment->order)
        && $n->receivedCents === 10_000);
    Notification::assertNotSentTo($customer, RefundRequired::class);
});

it('flags a payment for refund even after its charge was cancelled or for less than the charge', function (PaymentStatus $paymentStatus, int $amount) {
    Notification::fake();
    User::factory()->admin()->create();
    $payment = paymentFor(OrderStatus::Cancelled);
    $payment->forceFill(['status' => $paymentStatus])->save();

    expect(notify($payment, PaymentStatus::Approved, $amount))->toBe('paid after cancellation: refund required')
        ->and($payment->fresh()->status)->toBe(PaymentStatus::PaidAfterCancellation);
    Notification::assertSentTimes(RefundRequired::class, 1);
})->with([
    'charge cancelled first' => [PaymentStatus::Refused, 10_000],
    'paid less than the charge' => [PaymentStatus::Pending, 9_000],
]);

it('asks for the refund only once', function () {
    Notification::fake();
    User::factory()->admin()->create();
    $payment = paymentFor(OrderStatus::Cancelled);

    notify($payment, PaymentStatus::Approved, eventId: 'evt_1');

    expect(notify($payment, PaymentStatus::Approved, eventId: 'evt_2'))->toBe('ignored: payment already paid_after_cancellation')
        ->and(notify($payment, PaymentStatus::Refused, eventId: 'evt_3'))->toBe('ignored: payment already paid_after_cancellation');
    Notification::assertSentTimes(RefundRequired::class, 1);
});

it('renders the refund e-mail with the order and the amount received', function () {
    $payment = paymentFor(OrderStatus::Cancelled);

    $mail = (new RefundRequired($payment->order, 10_300))->toMail(User::factory()->admin()->create());

    expect($mail->subject)->toBe("Reembolso necessário: pedido {$payment->order->number} pago após o cancelamento")
        ->and((string) $mail->render())->toContain('R$ 103,00')
        ->toContain($payment->reference);
});

it('ignores events for unknown payments', function () {
    $event = PaymentWebhookEvent::record('fake', new PaymentNotification('evt_1', PaymentStatus::Approved, 'fake_unknown', 100));

    expect(app(HandlePaymentNotification::class)->handle($event))->toBe('ignored: unknown payment reference')
        ->and($event->fresh()->isProcessed())->toBeTrue();
});
