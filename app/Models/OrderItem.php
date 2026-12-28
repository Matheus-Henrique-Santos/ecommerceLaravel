<?php

namespace App\Models;

use App\ValueObjects\Money;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot of a product at the moment of purchase. Name, SKU and price are
 * copied so later catalog changes never rewrite past orders.
 */
#[Fillable(['product_id', 'product_name', 'sku', 'unit_price_cents', 'quantity', 'subtotal_cents'])]
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    /**
     * The database default, also on a model just created.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['returned_quantity' => 0];

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function unitPrice(): Money
    {
        return Money::fromCents($this->unit_price_cents);
    }

    public function subtotal(): Money
    {
        return Money::fromCents($this->subtotal_cents);
    }

    /** Units still with the customer: bought minus the ones already returned. */
    public function returnableQuantity(): int
    {
        return $this->quantity - $this->returned_quantity;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price_cents' => 'integer',
            'quantity' => 'integer',
            'subtotal_cents' => 'integer',
            'returned_quantity' => 'integer',
        ];
    }
}
