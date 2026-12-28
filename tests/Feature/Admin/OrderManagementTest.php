<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Livewire\Admin\Orders\OrderPanel;
use App\Livewire\Admin\Orders\OrderTable;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Orders\NewOrderReceived;
use App\Notifications\Orders\OrderCancellation;
use App\Notifications\Orders\OrderReturnRecorded;
use App\Notifications\Orders\OrderSent;
use App\Orders\CancelOrder;
use App\Orders\DeliverOrder;
use App\Orders\InvalidOrderTransition;
use App\Orders\ReturnOrder;
use App\Orders\ShipOrder;
use App\Payments\HandlePaymentNotification;
use App\Payments\PaymentNotification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

/** An order as the store leaves it: charged, and approved by the gateway's webhook. */
function paidOrder(int $quantity = 2): Order
{
    $order = Order::factory()->create();
    $product = Product::factory()->create(['stock' => 5]);
    OrderItem::factory()->for($order)->for($product)->create(['quantity' => $quantity]);
    approve(Payment::factory()->for($order)->create());

    return $order->fresh();
}

/** A paid order that reached the customer. */
function deliveredOrder(int $quantity = 2): Order
{
    $order = paidOrder($quantity);
    app(ShipOrder::class)->handle($order);
    app(DeliverOrder::class)->handle($order);

    return $order->fresh();
}

function approve(Payment $payment, ?int $cents = null): string
{
    return app(HandlePaymentNotification::class)->handle(PaymentWebhookEvent::record('fake', new PaymentNotification(
        'evt_'.uniqid(), PaymentStatus::Approved, $payment->reference, $cents ?? $payment->amount_cents,
    )));
}

/** @return list<string> */
function listedOrders(LengthAwarePaginator $orders): array
{
    return $orders->getCollection()->pluck('number')->all();
}

it('keeps the order pages to admins', function () {
    $order = Order::factory()->create();
    $pages = [route('admin.orders.index'), route('admin.orders.show', $order)];

    foreach ($pages as $page) {
        $this->get($page)->assertRedirect(route('login'));
    }

    // Not even the owner of the order.
    foreach ($pages as $page) {
        $this->actingAs($order->user)->get($page)->assertForbidden();
    }

    $this->actingAs($this->admin)->get($pages[0])->assertOk()->assertSeeLivewire(OrderTable::class)->assertSee($order->number);
    $this->actingAs($this->admin)->get($pages[1])->assertOk()->assertSeeLivewire(OrderPanel::class)->assertSee($order->customer_email);
});

it('takes the admin from the e-mail to the order', function () {
    $order = Order::factory()->create();
    $url = (new NewOrderReceived($order))->toMail($this->admin)->viewData['url'];

    expect($url)->toBe(route('admin.orders.show', $order));
    $this->actingAs($this->admin)->get($url)->assertOk();
});

it('searches and filters the orders', function () {
    $ana = Order::factory()->create(['customer_name' => 'Ana Souza', 'customer_email' => 'ana@example.com', 'placed_at' => now()->subDay()]);
    $rui = Order::factory()->status(OrderStatus::Paid)->create(['customer_name' => 'Rui 100%', 'customer_email' => 'rui@example.com']);
    $refund = paidOrder();
    app(CancelOrder::class)->handle($refund);
    $cancelled = Order::factory()->status(OrderStatus::Cancelled)->create(['placed_at' => now()->subDays(2)]);

    Livewire::actingAs($this->admin)->test(OrderTable::class)
        ->assertViewHas('orders', fn ($orders) => $orders->total() === 4)
        ->set('search', 'SOUZA')
        ->assertViewHas('orders', fn ($orders) => listedOrders($orders) === [$ana->number])
        ->set('search', '%')
        ->assertViewHas('orders', fn ($orders) => listedOrders($orders) === [$rui->number])
        ->set('search', strtolower($rui->number))
        ->assertViewHas('orders', fn ($orders) => listedOrders($orders) === [$rui->number])
        ->set('search', '')
        ->set('status', 'paid')
        ->assertViewHas('orders', fn ($orders) => listedOrders($orders) === [$rui->number])
        ->set('status', OrderTable::REFUND_PENDING)
        ->assertViewHas('orders', fn ($orders) => listedOrders($orders) === [$refund->number])
        ->set('status', 'cancelled')
        ->assertViewHas('orders', fn ($orders) => listedOrders($orders) === [$refund->number, $cancelled->number]);
});

it('ships and delivers a paid order, and the customer follows it', function () {
    $order = paidOrder();

    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->assertSee('Marcar como enviado')
        ->set('trackingCode', ' AA123456785BR ')
        ->call('ship')
        ->assertHasNoErrors()
        ->assertSee('Pedido marcado como enviado.')
        ->assertSee('Marcar como entregue')
        ->assertDontSee('Cancelar pedido');

    expect($order->fresh())
        ->status->toBe(OrderStatus::Shipped)
        ->tracking_code->toBe('AA123456785BR')
        ->shipped_at->not->toBeNull();

    Notification::assertSentTo($order->user, OrderSent::class, fn (OrderSent $n, array $channels, User $to) => str_contains(
        (string) $n->toMail($to)->render(), 'AA123456785BR',
    ));

    $this->actingAs($order->user)->get(route('orders.show', $order))->assertSee('AA123456785BR')->assertSee('Enviado em');

    Livewire::actingAs($this->admin);
    $this->travelTo('2026-12-21 01:30:00'); // still the 20th at the store
    $panel->call('deliver')->assertSee('Entrega registrada.')->assertSee('desistir da compra até')->assertSee('27/12/2026');

    expect($order->fresh())->status->toBe(OrderStatus::Delivered)->delivered_at->not->toBeNull();

    $this->travelTo('2026-12-28 02:59:00');
    $panel->call('$refresh')->assertSee('27/12/2026');
    $this->travelTo('2026-12-28 03:01:00');
    // Past the seven days a return is still recorded (a defect), with a warning.
    $panel->call('$refresh')->assertDontSee('desistir da compra')->assertSee('O prazo de desistência acabou em')->assertSeeHtml('<strong>27/12/2026</strong>')
        ->assertSee('Registrar devolução')->assertSeeHtml('fora do prazo de desistência');
});

it('records the return of a delivered order, gives the stock back and keeps the refund pending until it is recorded', function () {
    $order = deliveredOrder(quantity: 2);
    $payment = $order->payment;
    $product = $order->items->first()->product;
    expect($product->fresh()->stock)->toBe(5);

    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->assertSee('desistir da compra até')
        ->assertDontSeeHtml('fora do prazo de desistência')
        ->assertSeeHtml('O valor dos itens devolvidos terá de ser devolvido ao cliente.')
        ->assertSet("returnQuantities.{$order->items->first()->id}", 2)
        ->assertSet("returnDamaged.{$order->items->first()->id}", false)
        ->set('returnReason', '  Desistiu da compra  ')
        ->call('registerReturn')
        ->assertHasNoErrors()
        ->assertDispatched('return-ready')
        ->assertSeeHtml("data-confirm=\"Registrar a devolução do pedido {$order->number}?");

    // Submitting only checks the form: nothing changes until the admin confirms.
    expect($order->fresh()->status)->toBe(OrderStatus::Delivered)
        ->and($product->fresh()->stock)->toBe(5);
    Notification::assertNotSentTo($order->user, OrderReturnRecorded::class);

    $panel->call('confirmReturn')
        ->assertHasNoErrors()
        ->assertSee('Devolução registrada. Os itens voltaram ao estoque e o cliente foi avisado por e-mail.')
        ->assertSeeHtml('<p class="return-reason">Desistiu da compra</p>')
        ->assertSee("Devolução registrada por {$this->admin->name}.")
        ->assertSee('O pedido foi devolvido.')
        ->assertSee('Registrar reembolso feito')
        ->assertDontSee('Cancelar pedido');

    expect($order->fresh())
        ->status->toBe(OrderStatus::Returned)
        ->returned_at->not->toBeNull()
        ->returned_by->toBe($this->admin->id)
        ->return_reason->toBe('Desistiu da compra')
        ->return_restocked->toBeTrue()
        ->and($product->fresh()->stock)->toBe(7)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Approved)
        ->and(Order::query()->refundPending()->pluck('number')->all())->toBe([$order->number]);

    Notification::assertSentTo($order->user, OrderReturnRecorded::class, function (OrderReturnRecorded $n, array $channels, User $to) use ($order) {
        $mail = $n->toMail($to);

        return $mail->subject === "Devolução do pedido {$order->number} registrada"
            && str_contains((string) $mail->render(), 'O valor pago será devolvido');
    });

    $this->actingAs($order->user)->get(route('orders.show', $order))
        ->assertSee('Devolvido em')->assertSee('O valor pago será devolvido');

    // The provider repeating the approval does not reopen nor close anything.
    expect(approve($payment))->toBe('ignored: payment already approved')
        ->and(Order::query()->refundPending()->count())->toBe(1);

    // Listed with the other refunds to make, and closed by the same form.
    Livewire::actingAs($this->admin)->test(OrderTable::class)->set('status', OrderTable::REFUND_PENDING)
        ->assertViewHas('orders', fn (LengthAwarePaginator $orders) => listedOrders($orders) === [$order->number]);

    $panel->call('refund')->assertDispatched('refund-ready')->call('confirmRefund')->assertSee('Reembolso registrado.')->assertSee('Nada a fazer neste pedido.');

    expect($payment->fresh())->status->toBe(PaymentStatus::Refunded)->refunded_cents->toBe($payment->amount_cents)
        ->and(Order::query()->refundPending()->count())->toBe(0);
});

it('keeps a damaged return out of the stock', function () {
    $order = deliveredOrder(quantity: 2);

    Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->set('returnReason', 'Chegou quebrado')
        ->set("returnDamaged.{$order->items->first()->id}", true)
        ->call('confirmReturn')
        ->assertSee('Devolução registrada. Os itens não voltaram ao estoque')
        ->assertSee('com avaria, não voltou ao estoque');

    expect($order->fresh())->status->toBe(OrderStatus::Returned)->return_restocked->toBeFalse()
        ->and($order->items->first()->product->fresh()->stock)->toBe(5);
});

it('asks why the order came back before asking for the confirmation', function (string $reason) {
    $order = deliveredOrder();

    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->set('returnReason', $reason);

    $panel->call('registerReturn')->assertHasErrors('returnReason')->assertNotDispatched('return-ready');
    // Called straight from the browser, the confirmation step checks the reason again.
    $panel->call('confirmReturn')->assertHasErrors('returnReason')->assertDontSee('Devolução registrada.');

    expect($order->fresh()->status)->toBe(OrderStatus::Delivered);
    Notification::assertNotSentTo($order->user, OrderReturnRecorded::class);
})->with([
    'empty' => [''],
    'only spaces' => ['   '],
    'too long' => [str_repeat('a', ReturnOrder::MAX_REASON_LENGTH + 1)],
]);

it('gives the coupon use back and leaves the returned sale out of the month', function () {
    $this->travelTo('2026-12-15 15:00:00');
    $coupon = Coupon::factory()->create(['times_used' => 1, 'once_per_customer' => true]);
    $order = deliveredOrder();
    $order->forceFill(['coupon_id' => $coupon->id])->save();

    $received = fn () => $this->actingAs($this->admin)->get(route('admin.dashboard'))->viewData('receivedThisMonth')->cents;
    expect($received())->toBe($order->payment->amount_cents);

    app(ReturnOrder::class)->handle($order, $this->admin, 'Desistiu', restock: true);

    expect($coupon->fresh()->times_used)->toBe(0)
        ->and($received())->toBe(0)
        ->and($this->actingAs($this->admin)->get(route('admin.dashboard'))->viewData('refundsPending'))->toBe(1);
});

it('only returns a delivered order, and only once', function (OrderStatus $status) {
    $order = paidOrder();
    $order->forceFill(['status' => $status])->save();

    expect(fn () => app(ReturnOrder::class)->handle($order, $this->admin, 'Desistiu', restock: true))
        ->toThrow(InvalidOrderTransition::class);

    expect($order->fresh()->status)->toBe($status)
        ->and($order->items->first()->product->fresh()->stock)->toBe(5);

    Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order->fresh()])
        ->assertDontSee('Registrar devolução');
})->with([OrderStatus::Pending, OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Returned]);

it('does not return twice an order returned on another screen', function () {
    $order = deliveredOrder(quantity: 2);
    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order]);

    app(ReturnOrder::class)->handle($order->fresh(), $this->admin, 'Desistiu', restock: true);

    $panel->set('returnReason', 'Desistiu')->call('confirmReturn')
        ->assertSee('O pedido agora está "Devolvido". O pedido foi alterado em outra tela');

    expect($order->items->first()->product->fresh()->stock)->toBe(7);
    Notification::assertSentToTimes($order->user, OrderReturnRecorded::class, 1);
});

it('refuses a tracking code the column cannot hold', function () {
    $order = paidOrder();

    Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->set('trackingCode', str_repeat('A', 61))
        ->call('ship')
        ->assertHasErrors('trackingCode');

    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('cancels a paid order, gives the stock back and keeps the refund pending until it is recorded', function () {
    $order = paidOrder(quantity: 2);
    $payment = $order->payment;

    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->call('cancel')
        ->assertSee('Pedido cancelado.')
        ->assertSee('Registrar reembolso feito');

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->items->first()->product->fresh()->stock)->toBe(7)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Approved);

    Notification::assertSentTo($order->user, OrderCancellation::class, fn (OrderCancellation $n, array $channels, User $to) => str_contains(
        (string) $n->toMail($to)->render(), 'O valor pago será devolvido',
    ));

    $panel->call('refund')->assertDispatched('refund-ready')->call('confirmRefund')->assertSee('Reembolso registrado.')->assertSee('Nada a fazer neste pedido.');

    expect($payment->fresh())->status->toBe(PaymentStatus::Refunded)->refunded_at->not->toBeNull()
        ->refunded_cents->toBe($payment->amount_cents)->refunded_by->toBe($this->admin->id)
        ->and(Order::query()->refundPending()->count())->toBe(0);

    // The provider repeating the approval later does not ask for a second refund.
    expect(approve($payment))->toBe('ignored: payment already refunded')
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Refunded);
});

it('records the refund of a charge paid after the cancellation, for the amount that came in', function () {
    $order = Order::factory()->create(['total_cents' => 10_000]);
    $payment = Payment::factory()->for($order)->create(['amount_cents' => 10_000]);
    app(CancelOrder::class)->handle($order);
    approve($payment, 4_000);

    Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order->fresh()])
        ->assertSee('R$ 40,00')
        ->assertSet('refundAmount', '40,00')
        ->set('refundAmount', 'tudo')
        ->call('refund')
        ->assertHasErrors('refundAmount')
        ->assertNotDispatched('refund-ready')
        // Not what came in: asked again before it is recorded.
        ->set('refundAmount', '41,25')
        ->call('refund')
        ->assertHasErrors('refundAmount')
        ->assertNotDispatched('refund-ready')
        ->assertSee('O valor recebido foi R$ 40,00.')
        ->call('refund')
        ->assertHasNoErrors()
        ->assertDispatched('refund-ready', message: 'Confirmar que R$ 41,25 já foi devolvido ao cliente? Não dá para desfazer.')
        ->call('confirmRefund')
        ->assertHasNoErrors()
        ->assertSee('Reembolso registrado.')
        ->assertSee("R$ 41,25), registrado por {$this->admin->name}");

    expect($payment->fresh())->status->toBe(PaymentStatus::Refunded)->refunded_cents->toBe(4_125);
});

it('asks to confirm the refund only after the amount is valid, and checks it again on confirming', function () {
    $order = paidOrder();
    $payment = $order->payment;
    app(CancelOrder::class)->handle($order->fresh());

    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order->fresh()])
        ->set('refundAmount', '')
        ->call('refund')
        ->assertHasErrors('refundAmount')
        ->assertNotDispatched('refund-ready');

    // Emptied between the confirmation and the request: refused, nothing recorded.
    $panel->call('confirmRefund')->assertHasErrors('refundAmount')->assertDontSee('Reembolso registrado.');
    expect($payment->fresh()->status)->toBe(PaymentStatus::Approved);

    // An amount other than the received one cannot skip the second send by calling confirmRefund directly.
    $panel->set('refundAmount', '1,00')->call('confirmRefund')->assertHasErrors('refundAmount');
    expect($payment->fresh()->status)->toBe(PaymentStatus::Approved);
});

it('shows the customer an approved payment of a cancelled order as still to be refunded', function () {
    $order = paidOrder();
    app(CancelOrder::class)->handle($order->fresh());

    $this->actingAs($order->user)->get(route('orders.show', $order))
        ->assertSee('Recebido — será reembolsado')
        ->assertSee('is-refund-pending', false)
        ->assertDontSee('>Aprovado<', false);

    $order->payment->forceFill(['status' => PaymentStatus::Refunded, 'refunded_at' => now()])->save();

    $this->actingAs($order->user)->get(route('orders.show', $order))
        ->assertSee('Reembolsado')
        ->assertDontSee('Recebido — será reembolsado');
});

it('does not offer nor accept the refund of an order that was not cancelled after paid', function (OrderStatus $status, ?PaymentStatus $payment) {
    $order = Order::factory()->status($status)->create();
    if ($payment !== null) {
        Payment::factory()->for($order)->status($payment)->create();
    }

    Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->assertDontSee('Registrar reembolso feito')
        ->set('refundAmount', '10,00')
        ->call('refund')
        ->assertNotDispatched('refund-ready')
        ->assertSee('Este pedido não tem valor a devolver.')
        ->call('confirmRefund')
        ->assertSee('Este pedido não tem valor a devolver.');

    expect($order->payment()->value('status'))->toBe($payment);
})->with([
    'paid, not cancelled' => [OrderStatus::Paid, PaymentStatus::Approved],
    'cancelled without payment' => [OrderStatus::Cancelled, null],
    'cancelled, refused' => [OrderStatus::Cancelled, PaymentStatus::Refused],
]);

it('explains when the order changed on another screen', function () {
    $order = paidOrder();
    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order]);

    app(CancelOrder::class)->handle($order->fresh());

    $panel->call('ship')->assertSee('O pedido foi alterado em outra tela')->assertSee('Registrar reembolso feito');

    expect($order->fresh())->status->toBe(OrderStatus::Cancelled)->shipped_at->toBeNull();
    Notification::assertNotSentTo($order->user, OrderSent::class);
});

it('does not cancel an order that was paid while the screen was open', function () {
    $order = Order::factory()->create();
    $payment = Payment::factory()->for($order)->create();
    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])->assertSee('Aguardando pagamento');

    approve($payment);

    $panel->call('cancel')->assertSee('O pedido agora está "Pago".')->assertSee('Marcar como enviado');
    expect($order->fresh()->status)->toBe(OrderStatus::Paid);

    // Now knowing it was paid, the admin may still cancel it.
    $panel->call('cancel')->assertSee('Pedido cancelado.');
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('checks the permission again on every action', function (string $action) {
    $order = paidOrder();
    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order]);

    $panel->set('refundAmount', '10,00')->set('returnReason', 'Desistiu');
    $this->admin->forceFill(['role' => Role::Customer])->save();

    $panel->call($action)->assertForbidden();

    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
})->with(['ship', 'correctTrackingCode', 'deliver', 'cancel', 'refund', 'confirmRefund', 'registerReturn', 'confirmReturn']);

it('shows a payment that does not match the charge', function () {
    $order = Order::factory()->create(['total_cents' => 10_000]);
    $payment = Payment::factory()->for($order)->create(['amount_cents' => 10_000]);
    approve($payment, 9_000);

    Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->assertSee('mas a cobrança é de R$ 100,00')
        ->assertDontSee('Aguardando a confirmação do pagamento')
        ->call('cancel')
        ->assertSee('O valor terá de ser devolvido');

    Notification::assertSentTo($order->user, OrderCancellation::class, fn (OrderCancellation $n, array $channels, User $to) => str_contains(
        (string) $n->toMail($to)->render(), 'O valor pago será devolvido',
    ));
});

it('lets the tracking code be added or fixed until the delivery', function () {
    $order = paidOrder();
    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->call('ship')
        ->set('trackingCode', 'BB1BR')
        ->call('correctTrackingCode')
        ->assertSee('Código de rastreio atualizado.');

    expect($order->fresh()->tracking_code)->toBe('BB1BR');
    Notification::assertSentToTimes($order->user, OrderSent::class, 1);

    $panel->call('deliver')->set('trackingCode', 'CC1BR')->call('correctTrackingCode')->assertSee('O pedido agora está "Entregue".');
    expect($order->fresh()->tracking_code)->toBe('BB1BR');
});

it('answers the same action twice with a new message to be focused and announced', function () {
    $order = paidOrder();

    Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->call('ship')
        ->assertSeeHtml('wire:key="feedback-1"')
        ->set('trackingCode', 'AA123456785BR')
        ->call('correctTrackingCode')
        ->assertSeeHtml('wire:key="feedback-2"')
        // Another request of the page is not a new answer: the focus stays where it is.
        ->call('$refresh')
        ->assertSeeHtml('wire:key="feedback-2"')
        ->call('correctTrackingCode')
        ->assertSee('Código de rastreio atualizado.')
        ->assertSeeHtml('wire:key="feedback-3"');
});

it('says how many orders were found', function () {
    $order = paidOrder();
    paidOrder();

    Livewire::actingAs($this->admin)->test(OrderTable::class)
        ->assertSee('2 pedidos encontrados.')
        ->set('search', $order->number)
        ->assertSee('1 pedido encontrado.')
        ->set('search', 'nada disso')
        ->assertSee('Nenhum pedido encontrado.');
});
