<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'gateway' => 'fake',
            'reference' => 'fake_'.Str::lower((string) Str::ulid()),
            'status' => PaymentStatus::Pending,
            'amount_cents' => fn (array $attributes) => (int) Order::query()
                ->whereKey($attributes['order_id'])
                ->value('total_cents'),
            'paid_at' => null,
        ];
    }

    public function status(PaymentStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'paid_at' => $status === PaymentStatus::Approved ? now() : null,
        ]);
    }
}
