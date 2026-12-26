<?php

use App\Coupons\CouponException;
use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use App\ValueObjects\Money;
use Database\Seeders\CouponSeeder;

beforeEach(function () {
    $this->customer = User::factory()->create();
});

it('normalizes codes on write and lookup', function () {
    Coupon::factory()->create(['code' => '  bemvindo10 ']);

    expect(Coupon::query()->sole()->code)->toBe('BEMVINDO10')
        ->and(Coupon::findRedeemable('BemVindo10'))->not->toBeNull()
        ->and(Coupon::findRedeemable(' bemvindo10'))->not->toBeNull();
});

it('does not find inactive or unknown coupons', function () {
    Coupon::factory()->inactive()->create(['code' => 'OFF']);

    expect(Coupon::findRedeemable('OFF'))->toBeNull()
        ->and(Coupon::findRedeemable('NOPE'))->toBeNull();
});

it('calculates percentage discounts rounding down', function () {
    $coupon = Coupon::factory()->percentage(15)->make();

    expect($coupon->discountFor(Money::fromCents(10_000))->cents)->toBe(1_500)
        ->and($coupon->discountFor(Money::fromCents(999))->cents)->toBe(149);
});

it('never discounts more than the subtotal', function () {
    $fixed = Coupon::factory()->fixed(5_000)->make();

    expect($fixed->discountFor(Money::fromCents(20_000))->cents)->toBe(5_000)
        ->and($fixed->discountFor(Money::fromCents(3_000))->cents)->toBe(3_000);
});

it('accepts a coupon inside its validity window', function () {
    $coupon = Coupon::factory()->create([
        'starts_at' => now()->subDay(),
        'expires_at' => now()->addDay(),
    ]);

    $coupon->ensureRedeemableBy($this->customer, Money::fromCents(1_000));
})->throwsNoExceptions();

it('rejects coupons that are not redeemable', function (array $attributes, string $message) {
    $coupon = Coupon::factory()->create($attributes);

    expect(fn () => $coupon->ensureRedeemableBy($this->customer, Money::fromCents(10_000)))
        ->toThrow(CouponException::class, $message);
})->with([
    'not started' => [fn () => ['starts_at' => now()->addHour()], 'ainda não está válido'],
    'expired' => [fn () => ['expires_at' => now()->subMinute()], 'expirou'],
    'usage limit reached' => [['max_uses' => 3, 'times_used' => 3], 'limite de usos'],
    'below minimum subtotal' => [['min_subtotal_cents' => 10_001], 'a partir de R$ 100,01'],
]);

it('accepts the exact minimum subtotal', function () {
    $coupon = Coupon::factory()->create(['min_subtotal_cents' => 10_000]);

    $coupon->ensureRedeemableBy($this->customer, Money::fromCents(10_000));
})->throwsNoExceptions();

it('allows a single use per customer when configured', function () {
    $coupon = Coupon::factory()->create(['once_per_customer' => true]);
    $order = Order::factory()->for($this->customer)->create(['coupon_id' => $coupon->id]);

    expect(fn () => $coupon->ensureRedeemableBy($this->customer, Money::fromCents(10_000)))
        ->toThrow(CouponException::class, 'já usou');

    expect(fn () => $coupon->ensureRedeemableBy(User::factory()->create(), Money::fromCents(10_000)))
        ->not->toThrow(CouponException::class);

    $order->forceFill(['status' => OrderStatus::Cancelled])->save();

    expect(fn () => $coupon->ensureRedeemableBy($this->customer, Money::fromCents(10_000)))
        ->not->toThrow(CouponException::class);

    // A returned purchase did not stand either.
    $order->forceFill(['status' => OrderStatus::Returned])->save();

    expect(fn () => $coupon->ensureRedeemableBy($this->customer, Money::fromCents(10_000)))
        ->not->toThrow(CouponException::class);
});

it('releases uses without going below zero', function () {
    $coupon = Coupon::factory()->create();
    $coupon->registerUse();

    $coupon->releaseUse();
    $coupon->releaseUse();

    expect($coupon->fresh()->times_used)->toBe(0);
});

it('describes the discount', function () {
    expect(Coupon::factory()->percentage(10)->make()->describe())->toBe('10% de desconto')
        ->and(Coupon::factory()->fixed(5_000)->make()->describe())->toBe('R$ 50,00 de desconto');
});

it('seeds demo coupons idempotently', function () {
    $this->seed(CouponSeeder::class);
    $this->seed(CouponSeeder::class);

    expect(Coupon::query()->orderBy('code')->pluck('code')->all())
        ->toBe(['BEMVINDO10', 'BLACKFRIDAY', 'FRETE50']);
});
