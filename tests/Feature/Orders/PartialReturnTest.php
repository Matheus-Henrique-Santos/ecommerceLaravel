<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderReturned;
use App\Livewire\Admin\Orders\OrderPanel;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Orders\OrderReturnRecorded;
use App\Orders\InvalidOrderTransition;
use App\Orders\InvalidReturn;
use App\Orders\ReturnOrder;
use App\Orders\ReturnValue;
use App\Payments\RefundNotDue;
use App\Payments\RegisterRefund;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

/**
 * A delivered and paid order of three items: R$ 10,00 × 1, R$ 3,33 × 3 and R$ 0,01 × 1
 * (R$ 20,00), with a R$ 1,01 coupon: R$ 18,99 paid.
 *
 * @return array{0: Order, 1: list<OrderItem>}
 */
function deliveredOrderOfThree(): array
{
    $order = Order::factory()->status(OrderStatus::Delivered)->create([
        'subtotal_cents' => 2000, 'discount_cents' => 101, 'total_cents' => 1899,
    ]);
    $items = [];

    foreach ([[1000, 1], [333, 3], [1, 1]] as [$price, $quantity]) {
        $items[] = OrderItem::factory()->for($order)->for(Product::factory()->create(['stock' => 5]))->create([
            'unit_price_cents' => $price, 'quantity' => $quantity, 'subtotal_cents' => $price * $quantity,
        ]);
    }

    Payment::factory()->for($order)->create(['status' => PaymentStatus::Approved, 'paid_at' => now()]);

    return [$order->fresh(), $items];
}

it('splits the coupon among the items to the cent and prices units on the running total', function () {
    $shares = ReturnValue::discountShares([1 => ['subtotal' => 1000, 'quantity' => 1], 2 => ['subtotal' => 999, 'quantity' => 3], 3 => ['subtotal' => 1, 'quantity' => 1]], 101);

    expect($shares)->toBe([1 => 51, 2 => 50, 3 => 0])
        ->and(array_sum($shares))->toBe(101)
        ->and([ReturnValue::ofUnits(949, 3, 0, 1), ReturnValue::ofUnits(949, 3, 1, 1), ReturnValue::ofUnits(949, 3, 2, 1)])->toBe([316, 316, 317])
        ->and(ReturnValue::ofUnits(949, 3, 0, 3))->toBe(949)
        ->and(ReturnValue::discountShares([1 => ['subtotal' => 500, 'quantity' => 1]], 0))->toBe([1 => 0]);
});

it('returns part of the units: only those go back to stock and their value is the refund due', function () {
    Event::fake([OrderReturned::class]);
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();

    $returned = app(ReturnOrder::class)->items($order, $this->admin, 'Desistiu de dois', [$b->id => 2], expected: OrderStatus::Delivered);

    expect($returned->status)->toBe(OrderStatus::PartiallyReturned)
        ->and($returned->status->label())->toBe('Devolvido em parte')
        ->and($returned->returned_at)->toBeNull()
        ->and($returned->returned_cents)->toBe(632)
        ->and($b->fresh()->returned_quantity)->toBe(2)
        ->and($b->product->fresh()->stock)->toBe(7)
        ->and($a->product->fresh()->stock)->toBe(5)
        ->and($returned->fresh()->refundDue()->cents)->toBe(632)
        ->and(Order::query()->refundPending()->pluck('id')->all())->toBe([$order->id]);

    $return = $returned->returns()->with('items')->sole();
    expect($return->refund_cents)->toBe(632)
        ->and($return->items->sole()->only(['order_item_id', 'quantity', 'restocked', 'refund_cents']))
        ->toBe(['order_item_id' => $b->id, 'quantity' => 2, 'restocked' => true, 'refund_cents' => 632]);
    Event::assertDispatched(OrderReturned::class, fn (OrderReturned $event) => $event->return?->is($return) === true);
});

it('closes the order as returned when the last units come back, with refunds adding up to what was paid', function () {
    $coupon = Coupon::factory()->create(['times_used' => 1]);
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();
    $order->forceFill(['coupon_id' => $coupon->id])->save();
    $returnOrder = app(ReturnOrder::class);

    $order = $returnOrder->items($order, $this->admin, 'Um', [$b->id => 1, $c->id => 1]);
    expect($order->returned_cents)->toBe(316 + 1)->and($coupon->fresh()->times_used)->toBe(1);

    app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(317));
    $payment = $order->payment()->sole();
    expect($payment->status)->toBe(PaymentStatus::Approved)
        ->and($payment->refunded_cents)->toBe(317)
        ->and($order->fresh()->isRefundPending())->toBeFalse();

    $order = $returnOrder->items($order->fresh(), $this->admin, 'O resto', null);

    expect($order->status)->toBe(OrderStatus::Returned)
        ->and($order->returned_at)->not->toBeNull()
        ->and($order->returned_cents)->toBe(1899)
        ->and($coupon->fresh()->times_used)->toBe(0)
        ->and($order->fresh()->refundDue()->cents)->toBe(1899 - 317);

    app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(1582));
    expect($order->payment()->sole())->status->toBe(PaymentStatus::Refunded)->refunded_cents->toBe(1899)
        ->and((int) $order->returns()->sum('refund_cents'))->toBe(1899);

    // The last return is not "the value paid": what is left of it, after the first refund.
    Notification::assertSentTo($order->user, OrderReturnRecorded::class, function (OrderReturnRecorded $n, array $channels, User $to) {
        $mail = (string) $n->toMail($to)->render();

        return ! $n->partial && str_contains($mail, 'Recebemos o restante dos itens') && str_contains($mail, 'O valor dos itens devolvidos (R$ 15,82) será devolvido.');
    });
    Notification::assertNotSentTo($order->user, OrderReturnRecorded::class, fn (OrderReturnRecorded $n, array $channels, User $to) => str_contains((string) $n->toMail($to)->render(), 'O valor pago será devolvido'));
});

it('tells the customer what is left to refund after a partial refund, not the value paid', function () {
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();
    $returnOrder = app(ReturnOrder::class);
    $order = $returnOrder->items($order, $this->admin, 'Um', [$a->id => 1]);
    app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(949));
    $returnOrder->items($order->fresh(), $this->admin, 'O resto', null);

    $this->actingAs($order->user)->get(route('orders.show', $order))
        ->assertSee('O valor dos itens devolvidos (R$ 9,50) será devolvido.')
        ->assertDontSee('O valor pago será devolvido');
});

it('leaves nothing pending when the refunds of the partial returns already gave back all that was paid', function () {
    [$order, [$a]] = deliveredOrderOfThree();
    $returnOrder = app(ReturnOrder::class);
    $order = $returnOrder->items($order, $this->admin, 'Um', [$a->id => 1]);
    app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(1899));

    $order = $returnOrder->items($order->fresh(), $this->admin, 'O resto', null);

    expect($order->status)->toBe(OrderStatus::Returned)
        ->and($order->fresh()->isRefundPending())->toBeFalse()
        ->and(Order::query()->refundPending()->exists())->toBeFalse();
    expect(fn () => app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(1)))->toThrow(RefundNotDue::class);
    Notification::assertSentTo($order->user, OrderReturnRecorded::class, function (OrderReturnRecorded $n, array $channels, User $to) {
        $mail = (string) $n->toMail($to)->render();

        return ! $n->partial && ! str_contains($mail, 'será devolvido');
    });
    $this->actingAs($order->user)->get(route('orders.show', $order))
        ->assertOk()
        ->assertDontSee('será devolvido');
});

it('lists each return of an order returned in parts to the customer, with the units left and what was refunded', function () {
    $this->freezeTime();
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();
    $returnOrder = app(ReturnOrder::class);
    $order = $returnOrder->items($order, $this->admin, 'Um', [$b->id => 1]);

    $page = fn () => $this->actingAs($order->user)->get(route('orders.show', $order))->assertOk();
    $page()->assertSee('Devoluções')
        ->assertSeeInOrder(['Devoluções', Order::localTime(now()), 'Itens no valor de R$ 3,16', '1 × '.$b->product_name, 'Ainda com você: 4 unidades.'])
        ->assertDontSee('Já reembolsado');

    $this->travel(1)->day();
    app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(316));
    $order = $returnOrder->items($order->fresh(), $this->admin, 'Mais dois', [$b->id => 1, $c->id => 1]);

    $page()->assertSeeInOrder([
        'Devoluções',
        'Itens no valor de R$ 3,16', '1 × '.$b->product_name,
        'Itens no valor de R$ 3,17', '1 × '.$b->product_name, '1 × '.$c->product_name,
        'Ainda com você: 2 unidades.',
        'Já reembolsado:', 'R$ 3,16', Order::localTime(now()).' · R$ 3,16',
    ]);

    $returnOrder->items($order->fresh(), $this->admin, 'O resto', null);
    $page()->assertSeeInOrder(['Devoluções', 'Itens no valor de R$ 3,16', 'Itens no valor de R$ 3,17', '1 × '.$a->product_name, '1 × '.$b->product_name])
        ->assertDontSee('Ainda com você');
});

it('shows no list of returns on an order returned at once, nor on one never returned', function () {
    [$order] = deliveredOrderOfThree();
    $this->actingAs($order->user)->get(route('orders.show', $order))->assertOk()->assertDontSee('Devoluções');

    app(ReturnOrder::class)->items($order, $this->admin, 'Tudo', null);
    $this->actingAs($order->user)->get(route('orders.show', $order))->assertOk()
        ->assertSee('Devolvido')
        ->assertDontSee('Devoluções');
    Notification::assertSentTo($order->user, OrderReturnRecorded::class, fn (OrderReturnRecorded $n, array $channels, User $to) => str_contains((string) $n->toMail($to)->render(), 'Recebemos os itens do seu pedido'));
});

it('tells by e-mail the same amount left as the order page, refunds of earlier returns pending or not', function () {
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();
    $returnOrder = app(ReturnOrder::class);
    $order = $returnOrder->items($order, $this->admin, 'Um', [$a->id => 1]);

    $returnOrder->items($order->fresh(), $this->admin, 'O resto', null);

    // Nothing refunded yet: the last e-mail says all of it (R$ 18,99), not only its own units (R$ 9,50).
    Notification::assertSentTo($order->user, OrderReturnRecorded::class, fn (OrderReturnRecorded $n, array $channels, User $to) => ! $n->partial
        && str_contains((string) $n->toMail($to)->render(), 'O valor dos itens devolvidos (R$ 18,99) será devolvido.'));
    $this->actingAs($order->user)->get(route('orders.show', $order))
        ->assertSee('O valor dos itens devolvidos (R$ 18,99) será devolvido.');
});

it('refuses a return made on a screen drawn before another return of the same order', function () {
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();
    $order = app(ReturnOrder::class)->items($order, $this->admin, 'Primeiro', [$c->id => 1]);
    $other = User::factory()->admin()->create();

    $first = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order->fresh()]);
    $stale = Livewire::actingAs($other)->test(OrderPanel::class, ['order' => $order->fresh()]);

    // Both saw two of the three units of b still with the customer, and both record "the one that came back".
    $first->set('returnReason', 'Voltou uma')->set('returnQuantities', [$a->id => 0, $b->id => 1])->call('confirmReturn')
        ->assertSee('Devolução registrada.');
    $stale->set('returnReason', 'Voltou uma')->set('returnQuantities', [$a->id => 0, $b->id => 1])->call('confirmReturn')
        ->assertSee('Outra devolução deste pedido foi registrada enquanto esta tela estava aberta.')
        ->assertSet('shownReturns', 2)
        // The choice stays for the admin to check and send again (b has two units left: 1 ≤ 2 is kept as is).
        ->assertSet('returnQuantities', [$a->id => 0, $b->id => 1]);

    expect($b->fresh()->returned_quantity)->toBe(1)
        ->and($b->product->fresh()->stock)->toBe(6)
        ->and($order->returns()->count())->toBe(2)
        ->and($order->fresh()->returned_cents)->toBe(1 + 316);
});

it('keeps the units chosen, within what is left, when a return is refused for a stale screen', function () {
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();
    // Already returned in part, so only the number of returns changes behind the stale screen.
    $order = app(ReturnOrder::class)->items($order, $this->admin, 'Primeira', [$c->id => 1]);
    $stale = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order->fresh()])
        ->set('returnReason', 'Voltaram')->set('returnQuantities', [$a->id => '', $b->id => 3])->set('returnDamaged', [$b->id => true]);

    app(ReturnOrder::class)->items($order->fresh(), User::factory()->admin()->create(), 'Outra tela', [$b->id => 2]);

    // Refused as a stale screen, not as "at most 1 unit" of b.
    $stale->call('registerReturn')
        ->assertNotDispatched('return-ready')
        ->assertHasNoErrors()
        ->assertSee('Outra devolução deste pedido foi registrada enquanto esta tela estava aberta.')
        ->assertSet('returnQuantities', [$a->id => 0, $b->id => 1])
        ->assertSet('returnDamaged', [$a->id => false, $b->id => true])
        ->assertSet('returnReason', 'Voltaram');
    expect($b->fresh()->returned_quantity)->toBe(2);
});

it('refuses a refund confirmed on a screen drawn before another refund or return of the order', function () {
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();
    $order = app(ReturnOrder::class)->items($order, $this->admin, 'Um', [$a->id => 1]);
    $other = User::factory()->admin()->create();

    $stale = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order->fresh()])
        ->assertSet('refundAmount', '9,49');

    // Meanwhile another admin refunds those R$ 9,49 and records the return of c (R$ 0,01 more due).
    Livewire::actingAs($other)->test(OrderPanel::class, ['order' => $order->fresh()])
        ->call('refund')->assertDispatched('refund-ready')->call('confirmRefund')->assertSee('Reembolso registrado.');
    app(ReturnOrder::class)->items($order->fresh(), $other, 'Outro', [$c->id => 1]);

    $message = 'O valor a devolver mudou enquanto esta tela estava aberta: outro reembolso ou devolução foi registrado.';
    $stale->call('refund')->assertNotDispatched('refund-ready')->assertSee($message)
        ->assertSet('refundAmount', '0,01');

    // Calling the confirmation straight from a stale screen is refused too.
    $older = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order->fresh()]);
    app(RegisterRefund::class)->handle($order->fresh(), $other, Money::fromCents(1));
    $older->set('refundAmount', '0,01')->call('confirmRefund')->assertSee($message);

    expect($order->payment()->sole()->refunded_cents)->toBe(949 + 1);
});

it('checks under the lock that the refund was asked on the order as it is now', function () {
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();
    $order = app(ReturnOrder::class)->items($order, $this->admin, 'Um', [$a->id => 1]);
    $seen = ['refunded_cents' => 0, 'returns' => 1];

    app(ReturnOrder::class)->items($order->fresh(), $this->admin, 'Outro', [$c->id => 1]);

    expect(fn () => app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(949), $seen))
        ->toThrow(RefundNotDue::class, 'O valor a devolver mudou');
    expect((int) $order->payment()->sole()->refunded_cents)->toBe(0); // null until the first refund

    app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(1), ['refunded_cents' => 0, 'returns' => 2]);

    // Only the refunded amount changed since the screen: refused as well.
    expect(fn () => app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(949), ['refunded_cents' => 0, 'returns' => 2]))
        ->toThrow(RefundNotDue::class, 'O valor a devolver mudou');
    expect($order->payment()->sole()->refunded_cents)->toBe(1);
});

it('reads the orders returned before the returns were itemized as returned whole', function () {
    [$legacy, $items] = deliveredOrderOfThree();
    $legacy->forceFill(['status' => OrderStatus::Returned, 'returned_at' => now()])->save();
    [$delivered, $open] = deliveredOrderOfThree();

    (require database_path('migrations/2026_12_28_000002_backfill_returned_orders.php'))->up();

    expect($legacy->fresh()->returned_cents)->toBe(1899)
        ->and(collect($items)->map(fn (OrderItem $item) => $item->fresh()->returnableQuantity())->all())->toBe([0, 0, 0])
        ->and($delivered->fresh()->returned_cents)->toBe(0)
        ->and($open[1]->fresh()->returned_quantity)->toBe(0);
});

it('keeps the damaged units of an item out of the stock', function () {
    [$order, [$a, $b]] = deliveredOrderOfThree();

    $order = app(ReturnOrder::class)->items($order, $this->admin, 'Um quebrado', [$a->id => 1, $b->id => 1], damaged: [$a->id]);

    expect($a->product->fresh()->stock)->toBe(5)
        ->and($b->product->fresh()->stock)->toBe(6)
        ->and($order->return_restocked)->toBeFalse()
        ->and($order->returns()->sole()->items()->orderBy('order_item_id')->pluck('restocked')->all())->toBe([false, true]);
});

it('refuses more units than the customer has, none, or an item of another order, changing nothing', function (Closure $quantities, string $message) {
    [$order, $items] = deliveredOrderOfThree();
    app(ReturnOrder::class)->items($order, $this->admin, 'Dois', [$items[1]->id => 2]);

    expect(fn () => app(ReturnOrder::class)->items($order->fresh(), $this->admin, 'Mais', $quantities($items)))
        ->toThrow(InvalidReturn::class, $message);

    expect($order->fresh()->returned_cents)->toBe(632)
        ->and($order->returns()->count())->toBe(1)
        ->and($items[1]->fresh()->returned_quantity)->toBe(2)
        ->and($items[1]->product->fresh()->stock)->toBe(7);
})->with([
    'more than left' => [fn (array $items) => [$items[1]->id => 2], 'Só restam 1 unidade(s)'],
    'none' => [fn (array $items) => [$items[0]->id => 0], 'Escolha pelo menos uma unidade'],
    'negative' => [fn (array $items) => [$items[0]->id => -1], 'Só restam 1 unidade(s)'],
    'other order' => [fn (array $items) => [OrderItem::factory()->create()->id => 1], 'não é deste pedido'],
]);

it('returns only delivered orders or ones returned in part', function (OrderStatus $status) {
    [$order, $items] = deliveredOrderOfThree();
    $order->forceFill(['status' => $status])->save();

    expect(fn () => app(ReturnOrder::class)->items($order, $this->admin, 'Desistiu', [$items[0]->id => 1]))
        ->toThrow(InvalidOrderTransition::class);
})->with([OrderStatus::Pending, OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Returned]);

it('does not refund twice the units of a partial return', function () {
    [$order, $items] = deliveredOrderOfThree();
    $order = app(ReturnOrder::class)->items($order, $this->admin, 'Um', [$items[0]->id => 1]);

    app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(949));

    expect(fn () => app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(949)))
        ->toThrow(RefundNotDue::class);
    expect($order->payment()->sole()->refunded_cents)->toBe(949);
});

it('keeps the returned amounts as bigint, like every other amount column', function () {
    [$order, [$a]] = deliveredOrderOfThree();
    $big = 9_000_000_000;
    $order->forceFill(['subtotal_cents' => $big, 'discount_cents' => 0, 'total_cents' => $big])->save();
    $a->forceFill(['unit_price_cents' => $big - 1334, 'subtotal_cents' => $big - 1334])->save();

    $order = app(ReturnOrder::class)->items($order->fresh(), $this->admin, 'Caro', [$a->id => 1]);

    expect($order->fresh()->returned_cents)->toBe($big - 1334)
        ->and($order->returns()->sole()->refund_cents)->toBe($big - 1334);
});

it('takes the value of the returned units out of the money received this month', function () {
    $this->travelTo('2026-12-15 15:00:00');
    [$order, $items] = deliveredOrderOfThree();
    $received = fn () => $this->actingAs($this->admin)->get(route('admin.dashboard'))->viewData('receivedThisMonth')->cents;
    expect($received())->toBe(1899);

    app(ReturnOrder::class)->items($order, $this->admin, 'Um', [$items[0]->id => 1]);

    expect($received())->toBe(1899 - 949)
        ->and($this->actingAs($this->admin)->get(route('admin.dashboard'))->viewData('refundsPending'))->toBe(1);
});

it('records a partial return from the panel, item by item, validating before asking', function () {
    [$order, [$a, $b, $c]] = deliveredOrderOfThree();

    $panel = Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order])
        ->assertSet("returnQuantities.{$b->id}", 3)
        ->set('returnReason', 'Devolveu dois')
        ->set('returnQuantities', [$a->id => 0, $b->id => 0, $c->id => 0])
        ->call('registerReturn')
        ->assertHasErrors(['returnQuantities' => 'Escolha pelo menos uma unidade para devolver.'])
        ->assertNotDispatched('return-ready')
        ->set('returnQuantities', [$a->id => 0, $b->id => 4, $c->id => 0])
        ->call('registerReturn')
        ->assertHasErrors("returnQuantities.{$b->id}")
        ->assertSeeHtml('aria-describedby="return-line-'.$b->id.'-left return-line-'.$b->id.'-error"')
        ->assertSeeHtml('id="return-line-'.$b->id.'-error"')
        ->assertNotDispatched('return-ready')
        ->set('returnQuantities', [$a->id => 0, $b->id => 2, $c->id => 0])
        ->set("returnDamaged.{$b->id}", false)
        ->call('registerReturn')
        ->assertHasNoErrors()
        ->assertDispatched('return-ready', items: "Voltam: 2 × {$b->product_name}.");

    expect($order->fresh()->status)->toBe(OrderStatus::Delivered);

    $panel->call('confirmReturn')
        ->assertSee('Devolução registrada. Os itens voltaram ao estoque e o cliente foi avisado por e-mail.')
        ->assertSee('Devolvido em parte')
        ->assertSee('2 × '.$b->product_name.' — voltou ao estoque')
        ->assertSee('3 (2 devolvidas)')
        ->assertSee('Parte do pedido foi devolvida.')
        ->assertSeeHtml('<strong>R$ 6,32</strong>')
        ->assertSee('Registrar reembolso feito')
        ->assertSee('Registrar devolução')
        ->assertSet('refundAmount', '6,32')
        ->assertSet("returnQuantities.{$b->id}", 1)
        ->assertSet('returnReason', '');

    expect($order->fresh())->status->toBe(OrderStatus::PartiallyReturned)->returned_cents->toBe(632);

    Notification::assertSentTo($order->user, OrderReturnRecorded::class, function (OrderReturnRecorded $n, array $channels, User $to) use ($b) {
        $mail = (string) $n->toMail($to)->render();

        return str_contains($mail, 'Recebemos parte dos itens')
            && str_contains($mail, '2 × '.e($b->product_name))
            && str_contains($mail, 'O valor dos itens devolvidos (R$ 6,32) será devolvido.');
    });

    $this->actingAs($order->user)->get(route('orders.show', $order))
        ->assertSee('Devolvido em parte')
        ->assertSee('3 (2 devolvidas)')
        ->assertSee('Itens no valor de R$ 6,32')
        ->assertSee('O valor dos itens devolvidos (R$ 6,32) será devolvido.');

    Sanctum::actingAs($order->user);
    $api = $this->getJson(route('api.v1.orders.show', $order->number))
        ->assertOk()
        ->assertJsonPath('data.status.value', 'partially_returned')
        ->assertJsonPath('data.returned', ['cents' => 632, 'formatted' => 'R$ 6,32']);
    expect(collect($api->json('data.items'))->pluck('returned_quantity', 'sku')->sortKeys()->all())
        ->toBe(collect([$a->sku => 0, $b->sku => 2, $c->sku => 0])->sortKeys()->all());
});

it('keeps each refund apart, adding up to the total refunded, with who recorded it and when', function () {
    $this->freezeSecond(); // dates are stored to the second
    [$order, [$a, $b]] = deliveredOrderOfThree();
    $other = User::factory()->admin()->create(['name' => 'Bia Financeiro']);
    $returnOrder = app(ReturnOrder::class);

    $order = $returnOrder->items($order, $this->admin, 'Um', [$a->id => 1]);
    app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(949));
    $first = now()->copy();

    $this->travel(2)->days();
    $order = $returnOrder->items($order->fresh(), $this->admin, 'Outro', [$b->id => 1]);
    app(RegisterRefund::class)->handle($order->fresh(), $other, Money::fromCents(316));

    $payment = $order->payment()->sole();
    $refunds = $payment->refunds()->get();
    expect($refunds)->toHaveCount(2)
        ->and($refunds->pluck('refunded_cents')->all())->toBe([949, 316])
        ->and($refunds->sum('refunded_cents'))->toBe($payment->refunded_cents)
        ->and($refunds->pluck('refunded_by')->all())->toBe([$this->admin->id, $other->id])
        ->and($refunds[0]->created_at->equalTo($first))->toBeTrue()
        ->and($refunds[1]->created_at->equalTo(now()))->toBeTrue();

    // The panel lists both, and who recorded each; the customer sees both, without who.
    Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order->fresh()])
        ->assertSeeInOrder([
            'Reembolsos',
            Order::localTime($first).' · R$ 9,49, registrado por '.$this->admin->name,
            Order::localTime(now()).' · R$ 3,16, registrado por Bia Financeiro',
            'Total reembolsado', 'R$ 12,65',
        ]);
    $this->actingAs($order->user)->get(route('orders.show', $order))->assertOk()
        ->assertSeeInOrder(['Já reembolsado:', 'R$ 12,65', Order::localTime($first).' · R$ 9,49', Order::localTime(now()).' · R$ 3,16'])
        ->assertDontSee('Bia Financeiro');

    // And so does the API, oldest first.
    Sanctum::actingAs($order->user);
    $this->getJson(route('api.v1.orders.show', $order->number))->assertOk()
        ->assertJsonPath('data.payment.refunded', ['cents' => 1265, 'formatted' => 'R$ 12,65'])
        ->assertJsonPath('data.payment.refunds.0.amount.cents', 949)
        ->assertJsonPath('data.payment.refunds.0.refunded_at', $first->toIso8601String())
        ->assertJsonPath('data.payment.refunds.1.amount.cents', 316);
    $this->getJson(route('api.v1.orders.index'))->assertOk()
        ->assertJsonPath('data.0.payment.refunds.1.amount.cents', 316);
});

it('shows a single refund as one line on the panel and no refunds on a payment never refunded', function () {
    [$order] = deliveredOrderOfThree();
    Sanctum::actingAs($order->user);
    $this->getJson(route('api.v1.orders.show', $order->number))->assertOk()
        ->assertJsonPath('data.payment.refunded.cents', 0)
        ->assertJsonPath('data.payment.refunds', []);

    $order = app(ReturnOrder::class)->items($order, $this->admin, 'Tudo', null);
    app(RegisterRefund::class)->handle($order->fresh(), $this->admin, Money::fromCents(1899));

    Livewire::actingAs($this->admin)->test(OrderPanel::class, ['order' => $order->fresh()])
        ->assertSee('Reembolsado em')
        ->assertSee('(R$ 18,99), registrado por '.$this->admin->name)
        ->assertDontSee('Total reembolsado');
    expect($order->payment()->sole()->refunds()->sole()->refunded_cents)->toBe(1899);
});

it('turns each refund recorded before the history into one entry with its total, date and admin', function () {
    $migration = require database_path('migrations/2026_12_30_000002_create_payment_refunds_table.php');
    $migration->down();

    [$order] = deliveredOrderOfThree();
    $order->payment->forceFill([
        'refunded_cents' => 1899, 'refunded_at' => '2026-12-20 10:00:00', 'refunded_by' => $this->admin->id,
    ])->save();
    [$untouched] = deliveredOrderOfThree();

    $migration->up();

    $refund = $order->payment()->sole()->refunds()->sole();
    expect($refund->refunded_cents)->toBe(1899)
        ->and($refund->refunded_by)->toBe($this->admin->id)
        ->and($refund->created_at->equalTo($order->payment->refunded_at))->toBeTrue()
        ->and($untouched->payment()->sole()->refunds()->exists())->toBeFalse();
});

it('keeps each refund as bigint, like every other amount column', function () {
    $type = collect(Schema::getColumns('payment_refunds'))->firstWhere('name', 'refunded_cents')['type_name'];

    expect($type)->toBe('int8');
})->skip(fn () => DB::connection()->getDriverName() !== 'pgsql', 'SQLite has a single integer type');
