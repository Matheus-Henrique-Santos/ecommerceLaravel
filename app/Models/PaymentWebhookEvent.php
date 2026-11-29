<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Payments\PaymentNotification;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Inbox of verified gateway notifications. The unique (gateway, event_id)
 * index is what makes webhook delivery idempotent: a retried event is
 * recognised on insert and never processed twice.
 *
 * @property PaymentStatus $status
 * @property array<string, mixed> $payload
 * @property Carbon|null $processed_at
 */
#[Fillable(['gateway', 'event_id', 'status', 'payment_reference', 'amount_cents', 'payload'])]
class PaymentWebhookEvent extends Model
{
    public static function record(string $gateway, PaymentNotification $notification): self
    {
        return static::query()->createOrFirst(
            ['gateway' => $gateway, 'event_id' => $notification->eventId],
            [
                'status' => $notification->status,
                'payment_reference' => $notification->reference,
                'amount_cents' => $notification->amountCents,
                'payload' => $notification->payload,
            ],
        );
    }

    public function isProcessed(): bool
    {
        return $this->processed_at !== null;
    }

    public function markProcessed(string $outcome): void
    {
        $this->forceFill(['processed_at' => now(), 'outcome' => $outcome])->save();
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
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
