<?php

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Payments\FakePaymentGateway;
use App\Payments\InvalidWebhookPayload;
use App\Payments\InvalidWebhookSignature;
use Illuminate\Http\Request;

function signedRequest(string $body, string $signature): Request
{
    return Request::create('/webhooks/pagamentos', 'POST', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SIGNATURE' => $signature,
    ], content: $body);
}

beforeEach(function () {
    $this->gateway = new FakePaymentGateway('secret');
});

it('creates pending charges with unique references', function () {
    $order = new Order;

    $first = $this->gateway->createCharge($order);
    $second = $this->gateway->createCharge($order);

    expect($first->status)->toBe(PaymentStatus::Pending)
        ->and($first->reference)->toStartWith('fake_')
        ->and($first->reference)->not->toBe($second->reference);
});

it('parses a correctly signed webhook', function (PaymentStatus $status) {
    $webhook = $this->gateway->makeWebhook('fake_ref', $status, 1990, 'evt_1');

    $notification = $this->gateway->parseWebhook(
        signedRequest($webhook['body'], $webhook['headers']['X-Signature'])
    );

    expect($notification->eventId)->toBe('evt_1')
        ->and($notification->status)->toBe($status)
        ->and($notification->reference)->toBe('fake_ref')
        ->and($notification->amountCents)->toBe(1990)
        ->and($notification->payload['type'])->toBeString();
})->with([PaymentStatus::Approved, PaymentStatus::Refused]);

it('rejects a missing or wrong signature', function (string $signature) {
    $webhook = $this->gateway->makeWebhook('fake_ref', PaymentStatus::Approved, 1990);

    $this->gateway->parseWebhook(signedRequest($webhook['body'], $signature));
})->throws(InvalidWebhookSignature::class)->with([
    'missing' => [''],
    'garbage' => ['sha256=deadbeef'],
    'signed with another secret' => [(new FakePaymentGateway('other'))->sign('{}')],
]);

it('rejects a body changed after signing', function () {
    $webhook = $this->gateway->makeWebhook('fake_ref', PaymentStatus::Approved, 1990);
    $tampered = str_replace('1990', '1', $webhook['body']);

    $this->gateway->parseWebhook(signedRequest($tampered, $webhook['headers']['X-Signature']));
})->throws(InvalidWebhookSignature::class);

it('refuses every webhook when no secret is configured', function () {
    $gateway = new FakePaymentGateway('');
    $webhook = $gateway->makeWebhook('fake_ref', PaymentStatus::Approved, 1990);

    $gateway->parseWebhook(signedRequest($webhook['body'], $webhook['headers']['X-Signature']));
})->throws(InvalidWebhookSignature::class);

it('rejects signed payloads it does not understand', function (string $body) {
    $this->gateway->parseWebhook(signedRequest($body, $this->gateway->sign($body)));
})->throws(InvalidWebhookPayload::class)->with([
    'not json' => ['not-json'],
    'unknown type' => ['{"id":"evt_1","type":"payment.chargeback","data":{"reference":"r","amount_cents":1}}'],
    'missing id' => ['{"type":"payment.approved","data":{"reference":"r","amount_cents":1}}'],
    'missing reference' => ['{"id":"evt_1","type":"payment.approved","data":{"amount_cents":1}}'],
    'amount as string' => ['{"id":"evt_1","type":"payment.approved","data":{"reference":"r","amount_cents":"10"}}'],
    'negative amount' => ['{"id":"evt_1","type":"payment.approved","data":{"reference":"r","amount_cents":-1}}'],
]);

it('cannot build a webhook for a pending status', function () {
    $this->gateway->makeWebhook('fake_ref', PaymentStatus::Pending, 1990);
})->throws(InvalidArgumentException::class);
