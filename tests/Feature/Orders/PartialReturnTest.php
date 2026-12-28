<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderReturned;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Orders\InvalidOrderTransition;
use App\Orders\InvalidReturn;
use App\Orders\ReturnOrder;
use App\Orders\ReturnValue;
use App\Payments\RefundNotDue;
use App\Payments\RegisterRefund;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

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
        ->and($order->returns()->sum('refund_cents'))->toBe(1899);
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

it('takes the value of the returned units out of the money received this month', function () {
    $this->travelTo('2026-12-15 15:00:00');
    [$order, $items] = deliveredOrderOfThree();
    $received = fn () => $this->actingAs($this->admin)->get(route('admin.dashboard'))->viewData('receivedThisMonth')->cents;
    expect($received())->toBe(1899);

    app(ReturnOrder::class)->items($order, $this->admin, 'Um', [$items[0]->id => 1]);

    expect($received())->toBe(1899 - 949)
        ->and($this->actingAs($this->admin)->get(route('admin.dashboard'))->viewData('refundsPending'))->toBe(1);
});
