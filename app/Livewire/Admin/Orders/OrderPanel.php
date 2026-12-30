<?php

namespace App\Livewire\Admin\Orders;

use App\Enums\OrderStatus;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Models\Order;
use App\Models\OrderItem;
use App\Orders\CancelOrder;
use App\Orders\DeliverOrder;
use App\Orders\InvalidOrderTransition;
use App\Orders\InvalidReturn;
use App\Orders\ReturnOrder;
use App\Orders\ShipOrder;
use App\Payments\RefundNotDue;
use App\Payments\RegisterRefund;
use App\Support\PriceInput;
use App\ValueObjects\Money;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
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

    /** How many returns were recorded when the screen was drawn (see ReturnOrder::items). */
    #[Locked]
    public int $shownReturns = 0;

    /** How much of the payment had been refunded when the screen was drawn (see RegisterRefund). */
    #[Locked]
    public int $shownRefundedCents = 0;

    public string $trackingCode = '';

    public string $refundAmount = '';

    public string $returnReason = '';

    /**
     * Units coming back per order item id (all that are left, unless changed).
     *
     * @var array<int, int|string>
     */
    public array $returnQuantities = [];

    /**
     * Items whose units came back damaged and cannot be sold again, per order item id.
     *
     * @var array<int, bool>
     */
    public array $returnDamaged = [];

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

        if ($this->refuseStaleReturnScreen()) {
            return;
        }

        $quantities = $this->validateReturn();

        if ($quantities === []) {
            // Nothing left with the customer: returned on another screen meanwhile.
            $this->perform(fn () => throw InvalidOrderTransition::changed($this->order->status), '');

            return;
        }

        // The confirmation says what is coming back, so a wrong quantity is caught before it is final.
        $lines = $this->order->items()->whereKey(array_keys($quantities))->orderBy('id')->get()
            ->map(fn (OrderItem $item): string => "{$quantities[$item->id]} × {$item->product_name}".(($this->returnDamaged[$item->id] ?? false) ? ' (com avaria)' : ''))
            ->implode('; ');

        $this->dispatch('return-ready', items: "Voltam: {$lines}.");
    }

    public function confirmReturn(ReturnOrder $returnOrder): void
    {
        Gate::authorize('manage', $this->order);

        if ($this->refuseStaleReturnScreen()) {
            return;
        }

        $quantities = $this->validateReturn();
        $damaged = array_values(array_filter(array_keys($quantities), fn (int $id): bool => (bool) ($this->returnDamaged[$id] ?? false)));
        $reason = $this->returnReason;

        $stock = match (true) {
            $damaged === [] => 'Os itens voltaram ao estoque',
            count($damaged) === count($quantities) => 'Os itens não voltaram ao estoque',
            default => 'Os itens avariados não voltaram ao estoque',
        };

        $this->perform(
            function () use ($returnOrder, $reason, $quantities, $damaged): void {
                $returnOrder->items($this->order, auth()->user(), $reason, $quantities, $damaged, OrderStatus::from($this->shownStatus), $this->shownReturns);
                $this->returnReason = ''; // A next return of the units left has its own reason.
            },
            "Devolução registrada. {$stock} e o cliente foi avisado por e-mail.",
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

        // Before the amount: on a stale screen "the amount due is R$ X, send again to confirm"
        // would invite refunding twice.
        if ($this->refundScreenIsStale()) {
            $this->perform(fn () => throw RefundNotDue::changedMeanwhile(), '');

            return;
        }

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

        if ($this->refundScreenIsStale()) {
            $this->perform(fn () => throw RefundNotDue::changedMeanwhile(), '');

            return;
        }

        $cents = $this->checkedRefundCents();
        if ($cents === null) {
            return;
        }

        $seen = ['refunded_cents' => $this->shownRefundedCents, 'returns' => $this->shownReturns];

        $this->perform(
            fn () => $registerRefund->handle($this->order, auth()->user(), Money::fromCents($cents), $seen),
            'Reembolso registrado.',
        );
    }

    public function render(): View
    {
        $this->order->loadMissing(['items', 'payment.refundedBy', 'payment.refunds.refundedBy', 'returnedBy', 'returns.items', 'returns.returnedBy']);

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
            $refused = false;
        } catch (InvalidOrderTransition|InvalidReturn|RefundNotDue $e) {
            $this->complain($e->getMessage().' O pedido foi alterado em outra tela; confira a situação atual.');
            $refused = true;
        }

        $this->show($this->order->fresh() ?? $this->order, keepChoice: $refused);
    }

    /**
     * Checked before the units, which are validated against the order as it is now: on a screen
     * drawn before another return "at most 1" would hide that the order changed. ReturnOrder
     * checks the same again under the lock.
     */
    private function refuseStaleReturnScreen(): bool
    {
        $status = $this->order->status;

        if ($status->value !== $this->shownStatus) {
            $this->perform(fn () => throw InvalidOrderTransition::changed($status), '');

            return true;
        }

        if ($this->order->returns()->count() !== $this->shownReturns) {
            $this->perform(fn () => throw InvalidOrderTransition::returnedMeanwhile(), '');

            return true;
        }

        return false;
    }

    /**
     * A refund or a return was recorded after this screen showed the amount due. (A payment that
     * came in with another amount is caught by checkedRefundCents, which tells the right one.)
     */
    private function refundScreenIsStale(): bool
    {
        return (int) $this->order->payment?->refunded_cents !== $this->shownRefundedCents
            || $this->order->returns()->count() !== $this->shownReturns;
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

    /**
     * The reason and the units chosen per item, checked against what the customer still has.
     * Only the items coming back are in the result, which is empty when the customer has no
     * units left.
     *
     * @return array<int, int> units per order item id
     */
    private function validateReturn(): array
    {
        $this->resetErrorBag('returnQuantities');
        $this->returnReason = trim($this->returnReason);
        $items = $this->order->items()->get()->filter(fn (OrderItem $item): bool => $item->returnableQuantity() > 0);
        $rules = ['returnReason' => ['required', 'string', 'max:'.ReturnOrder::MAX_REASON_LENGTH]];
        $attributes = ['returnReason' => 'motivo da devolução'];

        foreach ($items as $item) {
            $rules["returnQuantities.{$item->id}"] = ['required', 'integer', 'min:0', 'max:'.$item->returnableQuantity()];
            $rules["returnDamaged.{$item->id}"] = ['boolean'];
            $attributes["returnQuantities.{$item->id}"] = "quantidade de {$item->product_name}";
        }

        $this->validate($rules, attributes: $attributes);

        $quantities = [];

        foreach ($items as $item) {
            $units = (int) $this->returnQuantities[$item->id];

            if ($units > 0) {
                $quantities[$item->id] = $units;
            }
        }

        // No units left at all means the order changed on another screen: the action says so.
        if ($quantities === [] && $items->isNotEmpty()) {
            throw ValidationException::withMessages(['returnQuantities' => 'Escolha pelo menos uma unidade para devolver.']);
        }

        return $quantities;
    }

    private function validateTrackingCode(): void
    {
        $this->validate(
            ['trackingCode' => ['nullable', 'string', 'max:60']],
            attributes: ['trackingCode' => 'código de rastreio'],
        );
    }

    /**
     * $keepChoice: the action was refused because the order changed on another screen, so the
     * units and damage chosen stay (within what is left) for the admin to check and send again.
     */
    private function show(Order $order, bool $keepChoice = false): void
    {
        $chosen = $keepChoice ? $this->returnQuantities : [];
        $chosenDamaged = $keepChoice ? $this->returnDamaged : [];

        $this->order = $order;
        $this->shownStatus = $order->status->value;
        $this->shownReturns = $order->returns()->count();
        $this->shownRefundedCents = (int) $order->payment?->refunded_cents;
        $this->trackingCode = (string) $order->tracking_code;
        $this->unusualRefundCents = null;

        // The reason is kept when the order changed on another screen and can still be returned;
        // the units start again from what is left, unless the admin's choice is being kept.
        if (! $order->status->acceptsReturn()) {
            $this->returnReason = '';
        }

        $this->returnQuantities = [];
        $this->returnDamaged = [];

        foreach ($order->items()->get() as $item) {
            $left = $item->returnableQuantity();

            if ($left > 0) {
                // A kept field left empty stays empty-handed (0), never "all units".
                $this->returnQuantities[$item->id] = array_key_exists($item->id, $chosen)
                    ? (is_numeric($chosen[$item->id]) ? max(0, min($left, (int) $chosen[$item->id])) : 0)
                    : $left;
                $this->returnDamaged[$item->id] = (bool) ($chosenDamaged[$item->id] ?? false);
            }
        }

        if ($order->isRefundPending()) {
            $this->refundAmount = PriceInput::fromCents($order->refundDue()->cents);
        }
    }
}
