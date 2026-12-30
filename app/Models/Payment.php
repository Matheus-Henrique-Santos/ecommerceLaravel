<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\ValueObjects\Money;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A charge created on a payment gateway for an order. Its status only
 * changes through verified webhooks (App\Payments\HandlePaymentNotification)
 * and when an admin records a refund (App\Payments\RegisterRefund), so nothing
 * is mass assignable.
 *
 * @property PaymentStatus $status
 * @property Carbon|null $paid_at
 * @property array<string, mixed>|null $details what the customer needs to pay (boleto line and due date)
 * @property Carbon|null $expires_at
 * @property Carbon|null $refunded_at
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * The admin who recorded the refund.
     *
     * @return BelongsTo<User, $this>
     */
    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    /**
     * Each refund recorded, oldest first; they add up to refunded_cents.
     *
     * @return HasMany<PaymentRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class)->orderBy('id');
    }

    /**
     * What the provider confirmed, when it is not the amount charged (a boleto
     * paid for less is refused as payment, but the money came in). Otherwise null.
     */
    public function receivedInstead(): ?Money
    {
        $cents = PaymentWebhookEvent::query()
            ->where('gateway', $this->gateway)
            ->where('payment_reference', $this->reference)
            ->where('status', PaymentStatus::Approved)
            ->whereNotNull('processed_at')
            ->latest('id')
            ->value('amount_cents');

        return $cents === null || (int) $cents === $this->amount_cents ? null : Money::fromCents((int) $cents);
    }

    public function isBoleto(): bool
    {
        return $this->gateway === 'boleto-api';
    }

    public function amount(): Money
    {
        return Money::fromCents($this->amount_cents);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount_cents' => 'integer',
            'paid_at' => 'datetime',
            'details' => 'array',
            'expires_at' => 'datetime',
            'refunded_at' => 'datetime',
            'refunded_cents' => 'integer',
        ];
    }
}
