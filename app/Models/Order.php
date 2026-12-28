<?php

namespace App\Models;

use App\Calendar\BusinessDays;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Orders\InvalidOrderTransition;
use App\Orders\ShippingAddress;
use App\ValueObjects\Money;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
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
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $returned_at
 * @property bool|null $return_restocked
 */
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * The database default, also on a model just created.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['returned_cents' => 0];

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
     * The admin who recorded the return.
     *
     * @return BelongsTo<User, $this>
     */
    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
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
     * The returns of a delivered order (one per time units came back).
     *
     * @return HasMany<OrderReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class);
    }

    /**
     * @throws InvalidOrderTransition
     */
    public function transitionTo(OrderStatus $next): void
    {
        if (! $this->status->canTransitionTo($next)) {
            throw InvalidOrderTransition::between($this->status, $next);
        }

        $this->forceFill([
            'status' => $next,
            ...match ($next) {
                OrderStatus::Shipped => ['shipped_at' => now()],
                OrderStatus::Delivered => ['delivered_at' => now()],
                OrderStatus::Returned => ['returned_at' => now()],
                default => [],
            },
        ])->save();
    }

    /**
     * Orders with money to give back: cancelled or returned ones whose money came in and
     * was not given back yet (paid ones cancelled in the back office, boletos paid after the
     * cancellation, delivered orders the customer sent back), and orders returned in part
     * whose returned value is more than what was refunded so far. Refunds of earlier partial
     * returns that already add up to the amount charged leave nothing pending.
     *
     * @param  Builder<self>  $query
     */
    public function scopeRefundPending(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query
                ->whereIn('status', OrderStatus::undone())
                ->whereHas('payment', fn ($payment) => $payment
                    ->whereIn('status', [PaymentStatus::Approved, PaymentStatus::PaidAfterCancellation])
                    ->whereRaw('coalesce(payments.refunded_cents, 0) < payments.amount_cents')))
            ->orWhere(fn (Builder $query) => $query
                ->where('status', OrderStatus::PartiallyReturned)
                ->whereHas('payment', fn ($payment) => $payment
                    ->where('status', PaymentStatus::Approved)
                    ->whereRaw('coalesce(payments.refunded_cents, 0) < orders.returned_cents'))));
    }

    public function isRefundPending(): bool
    {
        $payment = $this->payment;

        if ($this->status === OrderStatus::PartiallyReturned) {
            return $payment?->status === PaymentStatus::Approved && $this->returned_cents > (int) $payment->refunded_cents;
        }

        if (! $this->status->isUndone() || ! in_array($payment?->status, [PaymentStatus::Approved, PaymentStatus::PaidAfterCancellation], true)) {
            return false;
        }

        // Refunds of earlier partial returns may already add up to all that came in.
        return (int) $payment->refunded_cents === 0
            || ($payment->receivedInstead() ?? $payment->amount())->cents > (int) $payment->refunded_cents;
    }

    /**
     * What is still to be given back: the money received (minus refunds of earlier partial
     * returns) when the sale is undone, the value of the units returned so far (minus what
     * was refunded) when it was returned in part, nothing otherwise.
     */
    public function refundDue(): Money
    {
        if (! $this->isRefundPending() || $this->payment === null) {
            return Money::fromCents(0);
        }

        $refunded = (int) $this->payment->refunded_cents;

        if ($this->status === OrderStatus::PartiallyReturned) {
            return Money::fromCents(max(0, $this->returned_cents - $refunded));
        }

        $received = $this->payment->receivedInstead() ?? $this->payment->amount();

        return Money::fromCents(max(0, $received->cents - $refunded));
    }

    /**
     * The payment as the customer reads it: an approved payment of an order
     * cancelled or returned is money still to be given back, not just "Aprovado".
     *
     * @return array{label: string, tone: string}|null label and CSS modifier
     */
    public function customerPaymentStatus(): ?array
    {
        if ($this->payment === null) {
            return null;
        }

        if ($this->isRefundPending() && $this->payment->status === PaymentStatus::Approved) {
            return ['label' => 'Recebido — será reembolsado', 'tone' => 'refund-pending'];
        }

        return ['label' => $this->payment->status->label(), 'tone' => $this->payment->status->value];
    }

    /**
     * Back-office search: part of the number, or of the customer's name or e-mail.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        // Same escaping as Product::search(), identical on PostgreSQL and SQLite.
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term));
        $pattern = "%{$escaped}%";

        $query->where(fn (Builder $query) => $query
            ->whereRaw("lower(number) like ? escape '!'", [$pattern])
            ->orWhereRaw("lower(customer_name) like ? escape '!'", [$pattern])
            ->orWhereRaw("lower(customer_email) like ? escape '!'", [$pattern]));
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
        return self::localTime($this->placed_at);
    }

    /**
     * A stored date (UTC) as the store's clock shows it.
     */
    public static function localTime(Carbon $at): string
    {
        return $at->copy()->timezone(BusinessDays::TIMEZONE)->format('d/m/Y H:i');
    }

    /** The last moment to give up the purchase: seven days after the day of the delivery, in the store's time. */
    public function withdrawalDeadline(): ?Carbon
    {
        return $this->delivered_at?->copy()->timezone(BusinessDays::TIMEZONE)->addDays(7)->endOfDay();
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
            'returned_cents' => 'integer',
            'placed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'returned_at' => 'datetime',
            'return_restocked' => 'boolean',
        ];
    }
}
