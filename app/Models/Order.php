<?php

namespace App\Models;

use App\Calendar\BusinessDays;
use App\Enums\OrderStatus;
use App\Orders\InvalidOrderTransition;
use App\Orders\ShippingAddress;
use App\ValueObjects\Money;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Orders are only created by App\Orders\PlaceOrder, so nothing is mass
 * assignable: status, totals and the customer snapshot are always set
 * explicitly.
 *
 * @property OrderStatus $status
 * @property Carbon $placed_at
 */
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    /**
     * @throws InvalidOrderTransition
     */
    public function transitionTo(OrderStatus $next): void
    {
        if (! $this->status->canTransitionTo($next)) {
            throw InvalidOrderTransition::between($this->status, $next);
        }

        $this->forceFill(['status' => $next])->save();
    }

    public function subtotal(): Money
    {
        return Money::fromCents($this->subtotal_cents);
    }

    public function discount(): Money
    {
        return Money::fromCents($this->discount_cents);
    }

    public function total(): Money
    {
        return Money::fromCents($this->total_cents);
    }

    public function shippingAddress(): ShippingAddress
    {
        return new ShippingAddress(
            zipCode: $this->shipping_zip_code,
            street: $this->shipping_street,
            number: $this->shipping_number,
            complement: $this->shipping_complement,
            district: $this->shipping_district,
            city: $this->shipping_city,
            state: $this->shipping_state,
        );
    }

    /**
     * When the order was placed, as the customer's clock showed it (dates are stored in UTC).
     */
    public function placedAtLabel(): string
    {
        return $this->placed_at->copy()->timezone(BusinessDays::TIMEZONE)->format('d/m/Y H:i');
    }

    /**
     * Human friendly, non-sequential identifier used in URLs and e-mails, so
     * order ids (and sales volume) are never exposed.
     */
    public static function generateNumber(): string
    {
        do {
            $number = now(BusinessDays::TIMEZONE)->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        } while (static::query()->where('number', $number)->exists());

        return $number;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'subtotal_cents' => 'integer',
            'discount_cents' => 'integer',
            'total_cents' => 'integer',
            'placed_at' => 'datetime',
        ];
    }
}
