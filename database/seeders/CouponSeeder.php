<?php

namespace Database\Seeders;

use App\Enums\CouponType;
use App\Models\Coupon;
use Illuminate\Database\Seeder;

/**
 * Demo coupons covering each rule. Idempotent: matched by code.
 */
class CouponSeeder extends Seeder
{
    public function run(): void
    {
        $coupons = [
            'BEMVINDO10' => ['type' => CouponType::Percentage, 'value' => 10, 'once_per_customer' => true],
            'FRETE50' => ['type' => CouponType::Fixed, 'value' => 5_000, 'min_subtotal_cents' => 30_000],
            'BLACKFRIDAY' => ['type' => CouponType::Percentage, 'value' => 25, 'max_uses' => 100, 'expires_at' => now()->addMonth()->endOfDay()],
        ];

        foreach ($coupons as $code => $attributes) {
            Coupon::query()->firstOrCreate(['code' => $code], $attributes);
        }
    }
}
