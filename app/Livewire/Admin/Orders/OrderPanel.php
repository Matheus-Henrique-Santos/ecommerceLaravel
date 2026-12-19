<?php

namespace App\Livewire\Admin\Orders;

use App\Enums\OrderStatus;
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
use App\Support\PriceInput;
use App\ValueObjects\Money;
use Closure;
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

    /** An order adds up to much more than the price of one product. */
    private const MAX_REFUND_CENTS = 99_999_999_999;

    #[Locked]
    public Order $order;

    /** The status on the screen; $order is read again from the database on every request. */
    #[Locked]
    public string $shownStatus = '';

    public string $trackingCode = '';

    public string $refundAmount = '';

    public string $notice = '';

    public string $problem = '';

    public function mount(Order $order): void
    {
        Gate::authorize('manage', $order);

        $this->show($order);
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
            fn () => $cancelOrder->handle($this->order, OrderStatus::from($this->shownStatus)),
            'Pedido cancelado. Os itens voltaram ao estoque e o cliente foi avisado por e-mail.',
        );
    }

    public function refund(RegisterRefund $registerRefund): void
    {
        $this->validate(
            ['refundAmount' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ((PriceInput::toCents((string) $value, self::MAX_REFUND_CENTS) ?? 0) < 1) {
                    $fail('Informe o valor devolvido, por exemplo 1.299,90.');
                }
            }]],
            attributes: ['refundAmount' => 'valor devolvido'],
        );

        $this->perform(fn () => $registerRefund->handle(
            $this->order,
            auth()->user(),
            Money::fromCents((int) PriceInput::toCents($this->refundAmount, self::MAX_REFUND_CENTS)),
        ), 'Reembolso registrado.');
    }

    public function render(): View
    {
        $this->order->loadMissing(['items', 'payment.refundedBy']);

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

        $this->show($this->order->fresh() ?? $this->order);
    }

    private function show(Order $order): void
    {
        $this->order = $order;
        $this->shownStatus = $order->status->value;

        if ($order->isRefundPending() && $order->payment !== null) {
            $this->refundAmount = PriceInput::fromCents(($this->received() ?? $order->payment->amount())->cents);
        }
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
