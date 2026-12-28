<?php

namespace App\Livewire\Admin\Orders;

use App\Enums\OrderStatus;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Models\Order;
use App\Orders\CancelOrder;
use App\Orders\DeliverOrder;
use App\Orders\InvalidOrderTransition;
use App\Orders\ReturnOrder;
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
 * confirm the delivery, cancel, record the return or the refund. The rules live in the
 * action classes, which read the order again under a lock; a page left open
 * while someone else changed the order gets a message instead of an error.
 */
class OrderPanel extends Component
{
    use ForgetsErrorsOfEditedFields, ShowsFeedback;

    /** An order adds up to much more than the price of one product. */
    private const MAX_REFUND_CENTS = 99_999_999_999;

    #[Locked]
    public Order $order;

    /** The status on the screen; $order is read again from the database on every request. */
    #[Locked]
    public string $shownStatus = '';

    public string $trackingCode = '';

    public string $refundAmount = '';

    public string $returnReason = '';

    /** Off when the product came back damaged and cannot be sold again. */
    public bool $returnRestock = true;

    /** An amount other than the one received, typed once and waiting to be confirmed. */
    #[Locked]
    public ?int $unusualRefundCents = null;

    public function mount(Order $order): void
    {
        Gate::authorize('manage', $order);

        $this->show($order);
    }

    public function ship(ShipOrder $shipOrder): void
    {
        $this->validateTrackingCode();

        $this->perform(
            fn () => $shipOrder->handle($this->order, $this->trackingCode),
            'Pedido marcado como enviado. O cliente foi avisado por e-mail.',
        );
    }

    public function correctTrackingCode(ShipOrder $shipOrder): void
    {
        $this->validateTrackingCode();

        $this->perform(fn () => $shipOrder->correctTrackingCode($this->order, $this->trackingCode), 'Código de rastreio atualizado. O cliente vê na página do pedido; o e-mail não é enviado de novo.');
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

    /**
     * Submitting the form only checks it: the confirmation is asked after the
     * reason is valid (the browser receives "return-ready" and then calls
     * confirmReturn), so the admin never confirms something that is refused.
     */
    public function registerReturn(): void
    {
        Gate::authorize('manage', $this->order);

        $this->validateReturn();

        $this->dispatch('return-ready');
    }

    public function confirmReturn(ReturnOrder $returnOrder): void
    {
        Gate::authorize('manage', $this->order);

        $this->validateReturn();

        $restock = $this->returnRestock;
        $reason = $this->returnReason;

        $this->perform(
            fn () => $returnOrder->handle($this->order, auth()->user(), $reason, $restock, OrderStatus::from($this->shownStatus)),
            ($restock ? 'Devolução registrada. Os itens voltaram ao estoque' : 'Devolução registrada. Os itens não voltaram ao estoque')
                .' e o cliente foi avisado por e-mail.',
        );
    }

    /**
     * Like the return: submitting only checks the amount, and the browser asks
     * to confirm it (with the amount) after "refund-ready", then calls
     * confirmRefund. An order with nothing to refund any more (changed on
     * another screen) gets the message without being asked.
     */
    public function refund(): void
    {
        Gate::authorize('manage', $this->order);

        $cents = $this->checkedRefundCents();
        if ($cents === null) {
            return;
        }

        if (! $this->order->isRefundPending()) {
            $this->perform(fn () => throw new RefundNotDue, '');

            return;
        }

        $this->dispatch('refund-ready', message: 'Confirmar que '.Money::fromCents($cents)->format().' já foi devolvido ao cliente? Não dá para desfazer.');
    }

    public function confirmRefund(RegisterRefund $registerRefund): void
    {
        Gate::authorize('manage', $this->order);

        $cents = $this->checkedRefundCents();
        if ($cents === null) {
            return;
        }

        $this->perform(
            fn () => $registerRefund->handle($this->order, auth()->user(), Money::fromCents($cents)),
            'Reembolso registrado.',
        );
    }

    public function render(): View
    {
        $this->order->loadMissing(['items', 'payment.refundedBy', 'returnedBy']);

        return view('livewire.admin.orders.order-panel', [
            'received' => $this->order->payment?->receivedInstead(),
        ]);
    }

    /**
     * Livewire actions do not go through the route middleware, so the
     * permission is checked again on each one.
     */
    private function perform(callable $action, string $done): void
    {
        Gate::authorize('manage', $this->order);

        $this->reset('notice', 'problem');

        try {
            $action();
            $this->say($done);
        } catch (InvalidOrderTransition|RefundNotDue $e) {
            $this->complain($e->getMessage().' O pedido foi alterado em outra tela; confira a situação atual.');
        }

        $this->show($this->order->fresh() ?? $this->order);
    }

    /**
     * The amount typed, or null with the error on the field. A typo would close
     * the refund for good, so an amount other than the one received has to be
     * sent twice.
     */
    private function checkedRefundCents(): ?int
    {
        $this->validate(
            ['refundAmount' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ((PriceInput::toCents((string) $value, self::MAX_REFUND_CENTS) ?? 0) < 1) {
                    $fail('Informe o valor devolvido, por exemplo 1.299,90.');
                }
            }]],
            attributes: ['refundAmount' => 'valor devolvido'],
        );

        $cents = (int) PriceInput::toCents($this->refundAmount, self::MAX_REFUND_CENTS);
        $due = $this->order->isRefundPending() ? $this->order->refundDue() : null;

        if ($due !== null && $cents !== $due->cents && $cents !== $this->unusualRefundCents) {
            $this->unusualRefundCents = $cents;
            $this->addError('refundAmount', $this->order->status === OrderStatus::PartiallyReturned || (int) $this->order->payment?->refunded_cents > 0
                ? "O valor a devolver é {$due->format()}. Se devolveu mesmo ".Money::fromCents($cents)->format().', registre de novo para confirmar.'
                : "O valor recebido foi {$due->format()}. Se devolveu mesmo ".Money::fromCents($cents)->format().', registre de novo para confirmar.');

            return null;
        }

        return $cents;
    }

    private function validateReturn(): void
    {
        $this->returnReason = trim($this->returnReason);

        $this->validate(
            [
                'returnReason' => ['required', 'string', 'max:'.ReturnOrder::MAX_REASON_LENGTH],
                'returnRestock' => ['boolean'],
            ],
            attributes: ['returnReason' => 'motivo da devolução'],
        );
    }

    private function validateTrackingCode(): void
    {
        $this->validate(
            ['trackingCode' => ['nullable', 'string', 'max:60']],
            attributes: ['trackingCode' => 'código de rastreio'],
        );
    }

    private function show(Order $order): void
    {
        $this->order = $order;
        $this->shownStatus = $order->status->value;
        $this->trackingCode = (string) $order->tracking_code;
        $this->unusualRefundCents = null;

        // Kept when the order changed on another screen and can still be returned.
        if ($order->status !== OrderStatus::Delivered) {
            $this->returnReason = '';
            $this->returnRestock = true;
        }

        if ($order->isRefundPending()) {
            $this->refundAmount = PriceInput::fromCents($order->refundDue()->cents);
        }
    }
}
