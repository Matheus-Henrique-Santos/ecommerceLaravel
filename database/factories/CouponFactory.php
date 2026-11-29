<?php

namespace Database\Factories;

use App\Enums\CouponType;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->regexify('[A-Z]{5}[0-9]{2}'),
            'type' => CouponType::Percentage,
            'value' => 10,
            'min_subtotal_cents' => 0,
            'starts_at' => null,
            'expires_at' => null,
            'max_uses' => null,
            'once_per_customer' => false,
            'is_active' => true,
        ];
    }

    public function percentage(int $percent): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CouponType::Percentage,
            'value' => $percent,
        ]);
    }

    public function fixed(int $cents): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CouponType::Fixed,
            'value' => $cents,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
