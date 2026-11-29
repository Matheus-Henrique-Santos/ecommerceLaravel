<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $total = fake()->numberBetween(1_000, 500_000);

        return [
            'number' => now()->format('Ymd').'-'.fake()->unique()->regexify('[A-F0-9]{6}'),
            'user_id' => User::factory(),
            'status' => OrderStatus::Pending,
            'subtotal_cents' => $total,
            'discount_cents' => 0,
            'total_cents' => $total,
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'shipping_zip_code' => fake()->numerify('#####-###'),
            'shipping_street' => fake()->streetName(),
            'shipping_number' => fake()->buildingNumber(),
            'shipping_complement' => null,
            'shipping_district' => 'Centro',
            'shipping_city' => fake()->city(),
            'shipping_state' => 'SP',
            'placed_at' => now(),
        ];
    }

    public function status(OrderStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }
}
