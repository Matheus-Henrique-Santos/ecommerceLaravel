<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use App\Models\PaymentRefund;
use App\ValueObjects\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Orders are identified by their public number; the internal id is never
 * exposed.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $address = $this->shippingAddress();

        return [
            'number' => $this->number,
            'status' => [
                'value' => $this->status->value,
                'label' => $this->status->label(),
            ],
            'placed_at' => $this->placed_at->toIso8601String(),
            'shipped_at' => $this->shipped_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'returned_at' => $this->returned_at?->toIso8601String(),
            'tracking_code' => $this->tracking_code,
            'coupon_code' => $this->coupon_code,
            'subtotal' => $this->subtotal()->toArray(),
            'discount' => $this->discount()->toArray(),
            'total' => $this->total()->toArray(),
            'returned' => Money::fromCents($this->returned_cents)->toArray(),
            'shipping_address' => [
                'zip_code' => $address->zipCode,
                'street' => $address->street,
                'number' => $address->number,
                'complement' => $address->complement,
                'district' => $address->district,
                'city' => $address->city,
                'state' => $address->state,
            ],
            'items_count' => $this->whenCounted('items'),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'payment' => $this->whenLoaded('payment', fn () => $this->payment === null ? null : [
                'status' => $this->payment->status->value,
                'label' => $this->payment->status->label(),
                'paid_at' => $this->payment->paid_at?->toIso8601String(),
                'refunded' => Money::fromCents((int) $this->payment->refunded_cents)->toArray(),
                'refunds' => $this->payment->refunds->map(fn (PaymentRefund $refund) => [
                    'amount' => $refund->amount()->toArray(),
                    'refunded_at' => $refund->created_at->toIso8601String(),
                ])->all(),
            ]),
            'url' => route('orders.show', $this->resource),
        ];
    }
}
