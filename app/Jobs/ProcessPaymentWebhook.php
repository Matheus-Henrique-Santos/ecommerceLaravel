<?php

namespace App\Jobs;

use App\Models\PaymentWebhookEvent;
use App\Payments\HandlePaymentNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Processes a recorded webhook outside the HTTP request, so the provider
 * gets a fast 202 and transient failures are retried by the queue. Safe to
 * run more than once: the handler skips events already processed.
 */
class ProcessPaymentWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60, 300];

    public function __construct(public PaymentWebhookEvent $event) {}

    public function handle(HandlePaymentNotification $handler): void
    {
        $handler->handle($this->event);
    }
}
