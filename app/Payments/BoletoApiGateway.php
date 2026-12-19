<?php

namespace App\Payments;

use App\Calendar\BusinessDays;
use App\Calendar\LocalBusinessDays;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Pays orders by boleto through boleto-api (POST /v1/boletos, webhooks
 * signed with HMAC-SHA256 in Boleto-Signature).
 *
 * The Idempotency-Key is derived from the order number and the body only
 * from the order, so trying again after a timeout or from the order page
 * returns the boleto already issued instead of a second one. The order is kept pending until the due date plus
 * a grace period (banks still accept late payments for a few days).
 *
 * Webhook body: {"id","type","createdAt","data":{"id","amountCents","dueDate","digitableLine","payment":{"amountPaidCents",…}}}
 */
final class BoletoApiGateway implements PaymentGateway
{
    public const NAME = 'boleto-api';

    public const SIGNATURE_HEADER = 'Boleto-Signature';

    public const SIGNATURE_TOLERANCE_SECONDS = 300;

    private const TIMEZONE = 'America/Sao_Paulo';

    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly string $webhookSecret,
        private readonly int $dueDays = 3,
        private readonly int $graceBusinessDays = 3,
        private readonly int $timeoutSeconds = 10,
        private readonly BusinessDays $businessDays = new LocalBusinessDays,
    ) {}

    /**
     * @param  array<string, mixed>  $config  payments.gateways.boleto-api
     */
    public static function fromConfig(HttpFactory $http, array $config, ?BusinessDays $businessDays = null): self
    {
        foreach (['url' => 'BOLETO_API_URL', 'key' => 'BOLETO_API_KEY', 'webhook_secret' => 'BOLETO_API_WEBHOOK_SECRET'] as $field => $env) {
            if (trim((string) ($config[$field] ?? '')) === '') {
                throw new InvalidArgumentException("PAYMENT_GATEWAY=boleto-api requires {$env}.");
            }
        }

        $dueDays = (int) ($config['due_days'] ?? 3);
        if ($dueDays < 1 || $dueDays > 60) {
            throw new InvalidArgumentException('BOLETO_API_DUE_DAYS must be between 1 and 60.');
        }

        return new self(
            $http,
            rtrim((string) $config['url'], '/'),
            (string) $config['key'],
            (string) $config['webhook_secret'],
            $dueDays,
            max(0, (int) ($config['grace_days'] ?? 3)),
            max(1, (int) ($config['timeout'] ?? 10)),
            $businessDays ?? new LocalBusinessDays,
        );
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function requiresPayerDocument(): bool
    {
        return true;
    }

    public function createCharge(Order $order): Charge
    {
        if (blank($order->customer_document)) {
            throw new InvalidArgumentException("Order {$order->number} has no payer document.");
        }

        // Derived from the order, not from "now": a retry on another day sends the
        // same body, so the service replays the boleto instead of refusing the key.
        // Rolled to the next banking business day, so the boleto is never due on a
        // weekend or holiday (local and calendario-api share the banking rules, so
        // the date does not change if a retry falls back to the local calendar).
        $dueDate = $this->businessDays->nextBusinessDay(
            $order->placed_at->copy()->setTimezone(self::TIMEZONE)->startOfDay()->addDays($this->dueDays),
        );

        $response = $this->send(fn (PendingRequest $request) => $request
            ->withHeaders(['Idempotency-Key' => 'pedido-'.$order->number])
            ->post('/v1/boletos', [
                'payer' => [
                    'name' => mb_substr($order->customer_name, 0, 100),
                    'document' => $order->customer_document,
                ],
                'amountCents' => $order->total_cents,
                'dueDate' => $dueDate->toDateString(),
            ]), 'issue', ['order' => $order->number]);

        $boleto = $response->json();
        $id = is_array($boleto) ? ($boleto['id'] ?? null) : null;

        if (! is_string($id) || $id === '' || ($boleto['amountCents'] ?? null) !== $order->total_cents) {
            Log::error('boleto-api returned an unexpected boleto.', ['order' => $order->number, 'status' => $response->status()]);

            throw new PaymentGatewayUnavailable('O serviço de boletos respondeu de forma inesperada.');
        }

        $due = Carbon::parse((string) ($boleto['dueDate'] ?? $dueDate->toDateString()), self::TIMEZONE);

        return new Charge(
            reference: $id,
            details: [
                'digitable_line' => (string) ($boleto['digitableLineFormatted'] ?? $boleto['digitableLine'] ?? ''),
                'due_date' => $due->toDateString(),
                'our_number' => $boleto['ourNumber'] ?? null,
            ],
            // Eloquent stores the wall-clock time, so convert to the application's zone first.
            expiresAt: $this->expiresAt($due)->setTimezone((string) config('app.timezone')),
        );
    }

    /**
     * Until when the order stays reserved: a boleto due on a weekend or
     * holiday can be paid on the next business day, and the bank confirms
     * the payment a few business days later, so the grace period counts
     * banking business days (BusinessDays driver) from the last payable day.
     */
    public function expiresAt(Carbon $dueDate): Carbon
    {
        $lastPayableDay = $this->businessDays->nextBusinessDay($dueDate);

        return Carbon::parse(
            $this->businessDays->add($lastPayableDay, $this->graceBusinessDays)->toDateString(),
            self::TIMEZONE,
        )->endOfDay();
    }

    /**
     * Cancels the boleto of an order that will not be paid anymore, so the
     * customer cannot pay it by mistake. Safe to call more than once: a boleto
     * already cancelled or paid answers 409.
     *
     * @return bool false when the boleto was not open anymore: settlement() tells if it was paid
     *
     * @throws PaymentGatewayUnavailable when the service is down or failed (worth retrying)
     * @throws ChargeCancellationRefused when the service refused it for good
     */
    public function cancel(Payment $payment): bool
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request->post('/v1/boletos/'.rawurlencode($payment->reference).'/cancel'),
            'cancel',
            ['payment_id' => $payment->id, 'order_id' => $payment->order_id],
            returnClientErrors: true,
        );

        if ($response->successful()) {
            return true;
        }

        if ($response->status() === 409) {
            return false;
        }

        throw new ChargeCancellationRefused(sprintf(
            'boleto-api refused to cancel boleto %s (HTTP %d, %s).',
            $payment->reference,
            $response->status(),
            (string) $response->json('code', 'no code'),
        ));
    }

    /**
     * The payment the service has for a boleto, as its boleto.paid webhook would
     * bring it. Null only when the service says it was not paid.
     *
     * @throws ChargeLookupRefused when the service does not tell (unknown boleto, key without boletos:read)
     * @throws PaymentGatewayUnavailable when the service is down or failed
     */
    public function settlement(Payment $payment): ?PaymentNotification
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request->get('/v1/boletos/'.rawurlencode($payment->reference)),
            'lookup',
            ['payment_id' => $payment->id, 'order_id' => $payment->order_id],
            returnClientErrors: true,
        );

        if (! $response->successful()) {
            throw new ChargeLookupRefused(sprintf(
                'boleto-api refused to look up boleto %s (HTTP %d, %s).',
                $payment->reference,
                $response->status(),
                (string) $response->json('code', 'no code'),
            ));
        }

        $status = $response->json('status');

        if (in_array($status, ['registered', 'canceled'], true)) {
            return null;
        }

        $charged = $response->json('amountCents');
        $paid = $response->json('payment.amountPaidCents');

        if ($status !== 'paid' || ! is_int($charged) || ! is_int($paid) || $paid < 0) {
            Log::error('boleto-api returned an unexpected boleto.', ['payment_id' => $payment->id, 'status' => $response->status()]);

            throw new ChargeLookupRefused('O serviço de boletos respondeu de forma inesperada.');
        }

        // Without the payer's data, unlike the full answer.
        return new PaymentNotification(
            'consulta-'.$payment->reference,
            PaymentStatus::Approved,
            $payment->reference,
            self::settledAmount($paid, $charged),
            ['source' => 'lookup', 'amountCents' => $charged, 'payment' => $response->json('payment')],
        );
    }

    /**
     * A boleto paid late carries the bank's fine and interest: anything at or
     * above the charged amount settles the order. Less than that is reported as
     * it is, so HandlePaymentNotification flags the mismatch. The amount
     * actually received stays in the stored payload.
     */
    private static function settledAmount(int $paid, int $charged): int
    {
        return $paid >= $charged ? $charged : $paid;
    }

    /**
     * The boleto's PDF as the service renders it.
     *
     * @throws PaymentGatewayUnavailable
     */
    public function pdf(Payment $payment): string
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request->accept('application/pdf')->get('/v1/boletos/'.rawurlencode($payment->reference).'/pdf'),
            'pdf',
        );

        $body = $response->body();

        if (! str_starts_with($body, '%PDF-')) {
            throw new PaymentGatewayUnavailable('O serviço de boletos não devolveu um PDF.');
        }

        return $body;
    }

    public function parseWebhook(Request $request): PaymentNotification
    {
        $body = $request->getContent();

        $this->verifySignature($body, (string) $request->header(self::SIGNATURE_HEADER, ''));

        $data = json_decode($body, true);

        if (! is_array($data) || ! is_string($data['type'] ?? null)) {
            throw InvalidWebhookPayload::malformed();
        }

        $type = $data['type'];

        // Anything else (boleto.overdue, or an event type added to the service
        // later) is acknowledged with 2xx so the service does not keep
        // redelivering something the store does not act on.
        if (! in_array($type, ['boleto.paid', 'boleto.canceled'], true)) {
            throw new IgnoredWebhook($type);
        }

        $eventId = $data['id'] ?? null;
        $boleto = $data['data'] ?? null;

        if (! is_string($eventId) || $eventId === '' || ! is_array($boleto)) {
            throw InvalidWebhookPayload::malformed();
        }

        $reference = $boleto['id'] ?? null;

        if (! is_string($reference) || $reference === '') {
            throw InvalidWebhookPayload::malformed();
        }

        $charged = $boleto['amountCents'] ?? null;

        [$status, $amount] = $type === 'boleto.paid'
            ? [PaymentStatus::Approved, $boleto['payment']['amountPaidCents'] ?? null]
            : [PaymentStatus::Refused, $charged];

        if (! is_int($amount) || $amount < 0 || ! is_int($charged) || $charged < 0) {
            throw InvalidWebhookPayload::malformed();
        }

        if ($status === PaymentStatus::Approved) {
            $amount = self::settledAmount($amount, $charged);
        }

        return new PaymentNotification($eventId, $status, $reference, $amount, $data);
    }

    /**
     * Header value for a body, as boleto-api signs it. Used by tests and by
     * whoever needs to replay a delivery by hand.
     */
    public function sign(string $body, int $timestamp): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $this->webhookSecret);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @param  array<string, mixed>  $context  identifiers for the logs (never the payer's data)
     * @param  bool  $returnClientErrors  hand 4xx answers back to the caller instead of throwing
     *
     * @throws PaymentGatewayUnavailable
     */
    private function send(callable $call, string $operation, array $context = [], bool $returnClientErrors = false): Response
    {
        $request = $this->http->baseUrl($this->baseUrl)
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout($this->timeoutSeconds)
            ->connectTimeout(min(5, $this->timeoutSeconds))
            ->retry(3, 200, fn (Throwable $e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()), throw: false);

        try {
            $response = $call($request);
        } catch (ConnectionException $e) {
            Log::warning('boleto-api unreachable.', ['operation' => $operation, ...$context, 'error' => $e->getMessage()]);

            throw new PaymentGatewayUnavailable('O serviço de boletos está fora do ar.', previous: $e);
        }

        if ($response->successful()) {
            return $response;
        }

        // Only the problem's code and title: the body may echo the payer's data.
        $details = [
            'operation' => $operation,
            ...$context,
            'status' => $response->status(),
            'code' => $response->json('code'),
            'title' => $response->json('title'),
            'request_id' => $response->header('X-Request-Id'),
        ];

        if ($response->json('code') === 'idempotency_key_reused') {
            // The key pedido-<number> was used with another body: the order changed
            // after its boleto was issued (or two stores share the API key). Retrying
            // cannot fix it, someone has to look at the order.
            Log::critical('boleto-api refused the order key: it was already used for another boleto.', $details);
        } elseif (! ($returnClientErrors && $response->status() === 409)) {
            Log::warning('boleto-api refused the request.', $details);
        }

        if ($returnClientErrors && $response->clientError()) {
            return $response;
        }

        throw new PaymentGatewayUnavailable('O serviço de boletos recusou o pedido.');
    }

    /**
     * Fails closed: the header must carry a timestamp within the tolerance
     * and an HMAC of "<t>.<body>" with the configured secret, compared in
     * constant time.
     */
    private function verifySignature(string $body, string $header): void
    {
        if (preg_match('/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', trim($header), $m) !== 1) {
            throw new InvalidWebhookSignature;
        }

        $timestamp = (int) $m[1];

        if (abs(time() - $timestamp) > self::SIGNATURE_TOLERANCE_SECONDS
            || ! hash_equals(hash_hmac('sha256', $timestamp.'.'.$body, $this->webhookSecret), $m[2])) {
            throw new InvalidWebhookSignature;
        }
    }
}
