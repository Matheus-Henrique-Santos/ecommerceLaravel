<?php

namespace App\Models;

use App\Coupons\CouponException;
use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\ValueObjects\Money;
use Carbon\CarbonInterface;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Discount code redeemed at checkout.
 *
 * Eligibility (window, usage limits, minimum subtotal) and the discount
 * amount live here; App\Orders\PlaceOrder applies them while holding a row
 * lock, so concurrent checkouts cannot exceed `max_uses`.
 *
 * @property CouponType $type
 * @property Carbon|null $starts_at
 * @property Carbon|null $expires_at
 */
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory;

    /**
     * `times_used` is only changed through the counters below.
     *
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'type',
        'value',
        'min_subtotal_cents',
        'starts_at',
        'expires_at',
        'max_uses',
        'once_per_customer',
        'is_active',
    ];

    /**
     * Codes are case and whitespace insensitive for customers.
     */
    public static function normalizeCode(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /**
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::make(set: fn (string $value) => static::normalizeCode($value));
    }

    /**
     * Active coupon with the given code, or null. Callers that are about to
     * redeem it should add `lockForUpdate()` through {@see scopeActiveCode()}.
     */
    public static function findRedeemable(string $code): ?self
    {
        return static::query()->activeCode($code)->first();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActiveCode(Builder $query, string $code): void
    {
        $query->where('code', static::normalizeCode($code))->where('is_active', true);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @throws CouponException
     */
    public function ensureRedeemableBy(User $customer, Money $subtotal, ?CarbonInterface $at = null): void
    {
        $at ??= now();

        if ($this->starts_at !== null && $at->lt($this->starts_at)) {
            throw CouponException::notStarted();
        }

        if ($this->expires_at !== null && $at->gt($this->expires_at)) {
            throw CouponException::expired();
        }

        if ($this->max_uses !== null && $this->times_used >= $this->max_uses) {
            throw CouponException::exhausted();
        }

        if ($subtotal->isLessThan($this->minimumSubtotal())) {
            throw CouponException::belowMinimum($this->minimumSubtotal());
        }

        if ($this->once_per_customer && $this->wasUsedBy($customer)) {
            throw CouponException::alreadyUsed();
        }
    }

    /**
     * Discount for the given subtotal; never larger than the subtotal itself.
     */
    public function discountFor(Money $subtotal): Money
    {
        return match ($this->type) {
            CouponType::Percentage => $subtotal->percentage(min($this->value, 100)),
            CouponType::Fixed => Money::fromCents($this->value)->min($subtotal),
        };
    }

    public function minimumSubtotal(): Money
    {
        return Money::fromCents($this->min_subtotal_cents);
    }

    /**
     * Short description shown next to the code, e.g. "10% de desconto".
     */
    public function describe(): string
    {
        return match ($this->type) {
            CouponType::Percentage => "{$this->value}% de desconto",
            CouponType::Fixed => Money::fromCents($this->value)->format().' de desconto',
        };
    }

    /**
     * Whether checkout takes the coupon now, as the back office shows it. Same
     * rules as {@see ensureRedeemableBy()}, minus the ones about the purchase.
     */
    public function situation(): string
    {
        return match (true) {
            ! $this->is_active => 'Desligado',
            $this->expires_at !== null && now()->gt($this->expires_at) => 'Vencido',
            $this->max_uses !== null && $this->times_used >= $this->max_uses => 'Esgotado',
            $this->starts_at !== null && now()->lt($this->starts_at) => 'Agendado',
            default => 'Ligado',
        };
    }

    public function registerUse(): void
    {
        $this->increment('times_used');
    }

    /**
     * Gives back a use when an order is cancelled or returned; never goes below zero.
     */
    public function releaseUse(): void
    {
        static::query()
            ->whereKey($this->getKey())
            ->where('times_used', '>', 0)
            ->decrement('times_used');
    }

    private function wasUsedBy(User $customer): bool
    {
        return $this->orders()
            ->where('user_id', $customer->id)
            ->whereNotIn('status', OrderStatus::undone())
            ->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'integer',
            'min_subtotal_cents' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'max_uses' => 'integer',
            'times_used' => 'integer',
            'once_per_customer' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
