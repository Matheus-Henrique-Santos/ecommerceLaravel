<?php

use App\Cart\CartService;
use App\Coupons\CouponException;
use App\Enums\OrderStatus;
use App\Livewire\Admin\Orders\OrderPanel;
use App\Livewire\Checkout\CheckoutPage;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\Orders\OrderConfirmation;
use App\Notifications\Orders\PaymentConfirmed;
use App\Orders\CancelOrder;
use App\Orders\CheckoutException;
use App\Orders\PlaceOrder;
use App\Orders\ShippingAddress;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->customer = User::factory()->create();
    $this->actingAs($this->customer);

    $this->product = Product::factory()->create(['name' => 'Luminária', 'price_cents' => 20_000, 'stock' => 10]);
    app(CartService::class)->add($this->product, 2);
});

function orderWithCoupon(?string $code, ?Money $expectedTotal = null): Order
{
    $address = new ShippingAddress(
        zipCode: '01310-100',
        street: 'Avenida Paulista',
        number: '1000',
        complement: null,
        district: 'Bela Vista',
        city: 'São Paulo',
        state: 'SP',
    );

    return app(PlaceOrder::class)->handle(test()->customer, $address, $expectedTotal, $code);
}

function checkoutWithAddress()
{
    return Livewire::test(CheckoutPage::class)
        ->set('form.zipCode', '01310-100')
        ->set('form.street', 'Avenida Paulista')
        ->set('form.number', '1000')
        ->set('form.district', 'Bela Vista')
        ->set('form.city', 'São Paulo')
        ->set('form.state', 'SP');
}

it('stores the discount and coupon snapshot on the order', function () {
    $coupon = Coupon::factory()->percentage(10)->create(['code' => 'DEZ']);

    $order = orderWithCoupon('dez', Money::fromCents(36_000));

    expect($order->coupon_id)->toBe($coupon->id)
        ->and($order->coupon_code)->toBe('DEZ')
        ->and($order->subtotal_cents)->toBe(40_000)
        ->and($order->discount_cents)->toBe(4_000)
        ->and($order->total_cents)->toBe(36_000)
        ->and($coupon->fresh()->times_used)->toBe(1);
});

it('places orders without a coupon as before', function () {
    $order = orderWithCoupon(null);

    expect($order->coupon_id)->toBeNull()
        ->and($order->discount_cents)->toBe(0)
        ->and($order->total_cents)->toBe(40_000);
});

it('rolls back everything when the coupon is not redeemable', function (array $attributes) {
    Coupon::factory()->create(['code' => 'RUIM', ...$attributes]);

    expect(fn () => orderWithCoupon('RUIM'))->toThrow(CouponException::class);

    $this->assertDatabaseCount('orders', 0);
    expect($this->product->fresh()->stock)->toBe(10)
        ->and(app(CartService::class)->count())->toBe(2)
        ->and(Coupon::query()->sole()->times_used)->toBe($attributes['times_used'] ?? 0);
})->with([
    'unknown or inactive' => [['is_active' => false]],
    'limit reached' => [['max_uses' => 1, 'times_used' => 1]],
    'below minimum' => [['min_subtotal_cents' => 50_000]],
]);

it('refuses the order when the confirmed total ignores the discount', function () {
    Coupon::factory()->fixed(5_000)->create(['code' => 'CINQUENTA']);

    expect(fn () => orderWithCoupon('CINQUENTA', Money::fromCents(40_000)))
        ->toThrow(CheckoutException::class);

    expect(Coupon::query()->sole()->times_used)->toBe(0);
});

it('stops accepting a coupon once its last use is taken', function () {
    Coupon::factory()->create(['code' => 'UMAVEZ', 'max_uses' => 1]);

    orderWithCoupon('UMAVEZ');
    app(CartService::class)->add($this->product);

    expect(fn () => orderWithCoupon('UMAVEZ'))->toThrow(CouponException::class, 'limite de usos');
});

it('gives the coupon use back when the order is cancelled', function () {
    $coupon = Coupon::factory()->create(['code' => 'VOLTA', 'max_uses' => 1]);

    $order = orderWithCoupon('VOLTA');
    app(CancelOrder::class)->handle($order);

    expect($coupon->fresh()->times_used)->toBe(0);
});

it('applies a coupon and updates the summary', function () {
    Coupon::factory()->fixed(5_000)->create(['code' => 'CINQUENTA']);

    Livewire::test(CheckoutPage::class)
        ->set('couponCode', ' cinquenta ')
        ->call('applyCoupon')
        ->assertHasNoErrors()
        ->assertSet('appliedCoupon', 'CINQUENTA')
        ->assertSet('expectedTotalCents', 35_000)
        ->assertSee('R$ 50,00 de desconto')
        ->assertSee('R$ 350,00');
});

it('shows why a coupon cannot be applied', function (string $code, string $message) {
    Coupon::factory()->create(['code' => 'MINIMO', 'min_subtotal_cents' => 100_000]);

    Livewire::test(CheckoutPage::class)
        ->set('couponCode', $code)
        ->call('applyCoupon')
        ->assertHasErrors('couponCode')
        ->assertSee($message)
        ->assertSet('appliedCoupon', null)
        ->assertSet('expectedTotalCents', 40_000);
})->with([
    'empty' => ['', 'Informe o código do cupom.'],
    'unknown' => ['NAOEXISTE', 'Cupom inválido.'],
    'below minimum' => ['MINIMO', 'a partir de R$ 1.000,00'],
]);

it('removes an applied coupon', function () {
    Coupon::factory()->percentage(10)->create(['code' => 'DEZ']);

    Livewire::test(CheckoutPage::class)
        ->set('couponCode', 'DEZ')
        ->call('applyCoupon')
        ->call('removeCoupon')
        ->assertSet('appliedCoupon', null)
        ->assertSet('expectedTotalCents', 40_000);
});

it('does not let the client set the applied coupon directly', function () {
    Coupon::factory()->percentage(50)->create(['code' => 'METADE']);

    Livewire::test(CheckoutPage::class)->set('appliedCoupon', 'METADE');
})->throws(Exception::class, 'locked property');

it('places the order with the applied coupon', function () {
    Coupon::factory()->percentage(10)->create(['code' => 'DEZ']);

    checkoutWithAddress()
        ->set('couponCode', 'DEZ')
        ->call('applyCoupon')
        ->call('placeOrder')
        ->assertHasNoErrors();

    $order = Order::query()->sole();

    expect($order->coupon_code)->toBe('DEZ')
        ->and($order->total_cents)->toBe(36_000)
        ->and($order->payment->amount_cents)->toBe(36_000);

    $this->get(route('orders.show', $order))
        ->assertSee('Desconto (DEZ)')
        ->assertSee('R$ 360,00');
});

it('drops a coupon that expired before confirmation and keeps the cart', function () {
    $coupon = Coupon::factory()->percentage(10)->create(['code' => 'DEZ']);

    $page = checkoutWithAddress()
        ->set('couponCode', 'DEZ')
        ->call('applyCoupon');

    $coupon->update(['expires_at' => now()->subMinute()]);

    $page->call('placeOrder')
        ->assertHasErrors('couponCode')
        ->assertSee('Este cupom expirou.')
        ->assertSet('appliedCoupon', null)
        ->assertSet('expectedTotalCents', 40_000)
        ->assertNoRedirect();

    $this->assertDatabaseCount('orders', 0);
    expect(app(CartService::class)->count())->toBe(2);
});

it('confirms at once an order the coupon covers entirely, with nothing to charge', function (Closure $coupon) {
    Notification::fake();
    $coupon(Coupon::factory())->create(['code' => 'PRESENTE']);

    $page = checkoutWithAddress()->set('couponCode', 'presente')->call('applyCoupon')->call('placeOrder');

    $order = Order::query()->sole();
    $page->assertRedirect(route('orders.show', $order));

    expect($order->total_cents)->toBe(0)
        ->and($order->status)->toBe(OrderStatus::Paid)
        ->and(Payment::count())->toBe(0);

    foreach ([OrderConfirmation::class => 'não há nada a pagar', PaymentConfirmed::class => 'Pedido confirmado'] as $mail => $text) {
        Notification::assertSentTo($this->customer, $mail, fn ($n, array $channels, User $to) => str_contains(
            (string) $n->toMail($to)->render(), $text,
        ));
    }

    $this->get(route('orders.show', $order))->assertOk()->assertSee('Pago')->assertDontSee('Cobrança pendente');

    // The back office ships it like any other, and cancelling leaves nothing to give back.
    Livewire::actingAs(User::factory()->admin()->create())->test(OrderPanel::class, ['order' => $order])
        ->assertSee('Marcar como enviado')
        ->assertSee('Sem cobrança')
        ->call('cancel')
        ->assertDontSee('Registrar reembolso feito');
})->with([
    'percentage' => [fn ($coupon) => $coupon->percentage(100)],
    'fixed amount above the cart' => [fn ($coupon) => $coupon->fixed(99_900)],
]);
