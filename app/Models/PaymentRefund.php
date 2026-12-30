<?php

namespace App\Models;

use App\ValueObjects\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One refund given back to the customer. Created only by App\Payments\RegisterRefund, in the same
 * transaction that adds it to payments.refunded_cents, so the entries of a payment add up to it.
 *
 * @property int $refunded_cents
 * @property int|null $refunded_by
 * @property Carbon $created_at
 */
class PaymentRefund extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * The admin who recorded it.
     *
     * @return BelongsTo<User, $this>
     */
    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function amount(): Money
    {
        return Money::fromCents($this->refunded_cents);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'refunded_cents' => 'integer',
        ];
    }
}
