<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\ProcessPaymentWebhook;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Payments\PaymentGateway;
use Illuminate\Support\Facades\Queue;

function postWebhook(array $webhook, ?string $signature = null)
{
    return test()->call('POST', route('payments.webhook'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SIGNATURE' => $signature ?? $webhook['headers']['X-Signature'],
    ], content: $webhook['body']);
}

beforeEach(function () {
    $this->gateway = app(PaymentGateway::class);
    $this->payment = Payment::factory()->create();
});

it('stores a verified event and queues it for processing', function () {
    Queue::fake();

    postWebhook($this->gateway->makeWebhook($this->payment->reference, PaymentStatus::Approved, $this->payment->amount_cents, 'evt_1'))
        ->assertStatus(202)
        ->assertJson(['received' => true, 'duplicate' => false]);

    $event = PaymentWebhookEvent::sole();
    expect($event->event_id)->toBe('evt_1')
        ->and($event->gateway)->toBe('fake')
        ->and($event->status)->toBe(PaymentStatus::Approved)
        ->and($event->isProcessed())->toBeFalse();

    Queue::assertPushed(ProcessPaymentWebhook::class, fn ($job) => $job->event->is($event));
});

it('acknowledges a redelivered event without queueing it again once processed', function () {
    $webhook = $this->gateway->makeWebhook($this->payment->reference, PaymentStatus::Approved, $this->payment->amount_cents, 'evt_1');

    postWebhook($webhook)->assertStatus(202);
    expect(PaymentWebhookEvent::sole()->isProcessed())->toBeTrue();

    Queue::fake();
    postWebhook($webhook)->assertStatus(202)->assertJson(['duplicate' => true]);

    expect(PaymentWebhookEvent::count())->toBe(1);
    Queue::assertNothingPushed();
});

it('queues a redelivered event again when its job never finished', function () {
    Queue::fake();
    $webhook = $this->gateway->makeWebhook($this->payment->reference, PaymentStatus::Approved, $this->payment->amount_cents, 'evt_1');

    postWebhook($webhook)->assertStatus(202);
    // the first job exhausted its retries (or the worker lost it): the event is still unprocessed
    postWebhook($webhook)->assertStatus(202)->assertJson(['duplicate' => true]);

    expect(PaymentWebhookEvent::count())->toBe(1);
    Queue::assertPushed(ProcessPaymentWebhook::class, 2);
});

it('applies a redelivered event only once even when both jobs run', function () {
    $webhook = $this->gateway->makeWebhook($this->payment->reference, PaymentStatus::Approved, $this->payment->amount_cents, 'evt_1');
    Queue::fake();
    postWebhook($webhook)->assertStatus(202);
    postWebhook($webhook)->assertStatus(202);

    $jobs = Queue::pushed(ProcessPaymentWebhook::class);
    expect($jobs)->toHaveCount(2);
    $jobs->each(fn (ProcessPaymentWebhook $job) => app()->call([$job, 'handle']));

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Approved)
        ->and($this->payment->order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(PaymentWebhookEvent::sole()->outcome)->toBe('approved');
});

it('rejects requests with an invalid signature', function () {
    Queue::fake();
    $webhook = $this->gateway->makeWebhook($this->payment->reference, PaymentStatus::Approved, $this->payment->amount_cents);

    postWebhook($webhook, 'sha256=forged')->assertUnauthorized();

    expect(PaymentWebhookEvent::count())->toBe(0);
    Queue::assertNothingPushed();
    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Pending);
});

it('rejects signed payloads it does not understand', function () {
    $body = '{"id":"evt_1","type":"payment.chargeback"}';

    postWebhook(['body' => $body, 'headers' => []], $this->gateway->sign($body))->assertStatus(400);

    expect(PaymentWebhookEvent::count())->toBe(0);
});

it('marks the order as paid end to end', function () {
    $order = $this->payment->order;

    postWebhook($this->gateway->makeWebhook($this->payment->reference, PaymentStatus::Approved, $this->payment->amount_cents))
        ->assertStatus(202);

    expect($this->payment->fresh()->status)->toBe(PaymentStatus::Approved)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(PaymentWebhookEvent::sole()->outcome)->toBe('approved');
});

it('simulates gateway webhooks from the command line', function () {
    $order = $this->payment->order;

    $this->artisan('payments:simulate', ['order' => $order->number])
        ->expectsOutputToContain('HTTP 202')
        ->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('fails to simulate a webhook for an order without payment', function () {
    $order = Order::factory()->create();

    $this->artisan('payments:simulate', ['order' => $order->number])->assertFailed();
});
