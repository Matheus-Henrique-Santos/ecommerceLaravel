<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Payments\FakePaymentGateway;
use App\Payments\PaymentGateway;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

/**
 * Development helper: sends a signed fake-gateway webhook through the real
 * HTTP endpoint, exercising signature check, idempotency and the queue.
 */
class SimulatePaymentWebhook extends Command
{
    protected $signature = 'payments:simulate
        {order : Número do pedido (ex.: 20261129-A1B2C3)}
        {--refuse : Simula pagamento recusado em vez de aprovado}';

    protected $description = 'Envia um webhook assinado do gateway fake para o pagamento de um pedido';

    public function handle(PaymentGateway $gateway, Kernel $kernel): int
    {
        if (! $gateway instanceof FakePaymentGateway) {
            $this->error('Disponível apenas com PAYMENT_GATEWAY=fake.');

            return self::FAILURE;
        }

        $payment = Order::query()
            ->where('number', $this->argument('order'))
            ->first()
            ?->payment;

        if ($payment === null) {
            $this->error('Pedido sem pagamento iniciado.');

            return self::FAILURE;
        }

        $status = $this->option('refuse') ? PaymentStatus::Refused : PaymentStatus::Approved;
        $webhook = $gateway->makeWebhook($payment->reference, $status, $payment->amount_cents);

        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        foreach ($webhook['headers'] as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $response = $kernel->handle(
            Request::create(route('payments.webhook', absolute: false), 'POST', server: $server, content: $webhook['body'])
        );

        $this->line("Webhook {$status->value} enviado: HTTP {$response->getStatusCode()}");

        return $response->getStatusCode() === 202 ? self::SUCCESS : self::FAILURE;
    }
}
