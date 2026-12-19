<?php

namespace App\Livewire\Admin\Orders;

use App\Enums\PaymentStatus;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Models\Order;
use App\Models\PaymentWebhookEvent;
use App\Orders\CancelOrder;
use App\Orders\DeliverOrder;
use App\Orders\InvalidOrderTransition;
use App\Orders\ShipOrder;
use App\Payments\RefundNotDue;
use App\Payments\RegisterRefund;
use App\ValueObjects\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One order in the back office, with what can be done to it now: ship,
 * confirm the delivery, cancel or record the refund. The rules live in the
 * action classes, which read the order again under a lock; a page left open
 * while someone else changed the order gets a message instead of an error.
 */
class OrderPanel extends Component
{
    use ForgetsErrorsOfEditedFields;

    #[Locked]
    public Order $order;

    public string $trackingCode = '';

    public string $notice = '';

    public string $problem = '';

    public function mount(Order $order): void
    {
        Gate::authorize('manage', $order);

        $this->order = $order;
    }

    public function ship(ShipOrder $shipOrder): void
    {
        $this->validate(
            ['trackingCode' => ['nullable', 'string', 'max:60']],
            attributes: ['trackingCode' => 'código de rastreio'],
        );

        $this->perform(
            fn () => $shipOrder->handle($this->order, $this->trackingCode),
            'Pedido marcado como enviado. O cliente foi avisado por e-mail.',
        );
    }

    public function deliver(DeliverOrder $deliverOrder): void
    {
        $this->perform(fn () => $deliverOrder->handle($this->order), 'Entrega registrada.');
    }

    public function cancel(CancelOrder $cancelOrder): void
    {
        $this->perform(
            fn () => $cancelOrder->handle($this->order),
            'Pedido cancelado. Os itens voltaram ao estoque e o cliente foi avisado por e-mail.',
        );
    }

    public function refund(RegisterRefund $registerRefund): void
    {
        $this->perform(fn () => $registerRefund->handle($this->order), 'Reembolso registrado.');
    }

    public function render(): View
    {
        $this->order->loadMissing(['items', 'payment']);

        return view('livewire.admin.orders.order-panel', [
            'received' => $this->received(),
        ]);
    }

    /**
     * Livewire actions do not go through the route middleware, so the
     * permission is checked again on each one.
     */
    private function perform(callable $action, string $done): void
    {
        Gate::authorize('manage', $this->order);

        $this->notice = $this->problem = '';

        try {
            $action();
            $this->notice = $done;
        } catch (InvalidOrderTransition|RefundNotDue $e) {
            $this->problem = $e->getMessage().' O pedido foi alterado em outra tela; confira a situação atual.';
        }

        $this->order = $this->order->fresh(['items', 'payment']) ?? $this->order;
    }

    /**
     * What the provider confirmed, when it differs from the charge (a boleto
     * paid for less is refused as payment, but the money is there).
     */
    private function received(): ?Money
    {
        $payment = $this->order->payment;

        if ($payment === null) {
            return null;
        }

        $cents = PaymentWebhookEvent::query()
            ->where('gateway', $payment->gateway)
            ->where('payment_reference', $payment->reference)
            ->where('status', PaymentStatus::Approved)
            ->whereNotNull('processed_at')
            ->latest('id')
            ->value('amount_cents');

        return $cents === null || (int) $cents === $payment->amount_cents ? null : Money::fromCents((int) $cents);
    }
}
