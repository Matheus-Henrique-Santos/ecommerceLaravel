<?php

namespace App\Payments;

use App\Enums\PaymentStatus;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Local driver used in development and tests. Charges are created without
 * any network call, and webhooks follow the same contract a real provider
 * would: a JSON body signed with HMAC-SHA256 in the X-Signature header.
 *
 *     {"id": "evt_...", "type": "payment.approved", "data": {"reference": "fake_...", "amount_cents": 1990}}
 */
final class FakePaymentGateway implements PaymentGateway
{
    public const SIGNATURE_HEADER = 'X-Signature';

    private const EVENT_TYPES = [
        'payment.approved' => PaymentStatus::Approved,
        'payment.refused' => PaymentStatus::Refused,
    ];

    public function __construct(private readonly string $webhookSecret) {}

    public function name(): string
    {
        return 'fake';
    }

    public function requiresPayerDocument(): bool
    {
        return false;
    }

    public function createCharge(Order $order): Charge
    {
        return new Charge('fake_'.Str::lower((string) Str::ulid()));
    }

    public function parseWebhook(Request $request): PaymentNotification
    {
        $body = $request->getContent();

        $this->verifySignature($body, (string) $request->header(self::SIGNATURE_HEADER, ''));

        $data = json_decode($body, true);

        if (! is_array($data)) {
            throw InvalidWebhookPayload::malformed();
        }

        $type = $data['type'] ?? null;
        $status = is_string($type) ? (self::EVENT_TYPES[$type] ?? null) : null;

        if ($status === null) {
            throw InvalidWebhookPayload::unsupportedType(is_string($type) ? $type : 'unknown');
        }

        $eventId = $data['id'] ?? null;
        $reference = $data['data']['reference'] ?? null;
        $amount = $data['data']['amount_cents'] ?? null;

        $isValid = is_string($eventId) && $eventId !== ''
            && is_string($reference) && $reference !== ''
            && is_int($amount) && $amount >= 0;

        if (! $isValid) {
            throw InvalidWebhookPayload::malformed();
        }

        return new PaymentNotification($eventId, $status, $reference, $amount, $data);
    }

    /**
     * Builds a webhook body exactly as the provider would send it, plus its
     * signature header. Used by tests and by `php artisan payments:simulate`.
     *
     * @return array{body: string, headers: array<string, string>}
     */
    public function makeWebhook(string $reference, PaymentStatus $status, int $amountCents, ?string $eventId = null): array
    {
        $type = array_search($status, self::EVENT_TYPES, true);

        if ($type === false) {
            throw new InvalidArgumentException("No webhook event for status [{$status->value}].");
        }

        $body = json_encode([
            'id' => $eventId ?? 'evt_'.Str::lower((string) Str::ulid()),
            'type' => $type,
            'data' => ['reference' => $reference, 'amount_cents' => $amountCents],
        ], JSON_THROW_ON_ERROR);

        return [
            'body' => $body,
            'headers' => [self::SIGNATURE_HEADER => $this->sign($body)],
        ];
    }

    public function sign(string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $body, $this->webhookSecret);
    }

    /**
     * Fails closed: without a configured secret no webhook is accepted, and
     * the comparison is constant-time to avoid leaking the signature.
     */
    private function verifySignature(string $body, string $signature): void
    {
        if ($this->webhookSecret === '' || ! hash_equals($this->sign($body), $signature)) {
            throw new InvalidWebhookSignature;
        }
    }
}
