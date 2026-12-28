@use('App\Enums\OrderStatus')
{{-- The refund still due of a cancelled or returned order, or of the units returned so far. --}}
@php
    $why = match ($order->status) {
        OrderStatus::Returned => 'O pedido foi devolvido.',
        OrderStatus::PartiallyReturned => 'Parte do pedido foi devolvida.',
        default => 'O pedido foi cancelado, mas o pagamento entrou.',
    };
@endphp
<p>{{ $why }} Devolva <strong>{{ $order->refundDue()->format() }}</strong> ao cliente fora da loja (a loja não movimenta dinheiro) e registre aqui. Confira no extrato o valor creditado: um boleto pago com atraso inclui multa e juros.</p>
{{-- Asked with the amount, and only after it is valid (refund → refund-ready → confirmRefund). --}}
<form wire:key="refund-form" wire:submit="refund" class="admin-form" novalidate
      x-data x-on:refund-ready.window="if (window.confirm($event.detail.message)) $wire.confirmRefund()">
    <label>
        Valor devolvido (R$)
        <input type="text" inputmode="decimal" wire:model="refundAmount" required @error('refundAmount') aria-invalid="true" aria-describedby="refund-amount-error" @enderror>
    </label>
    @error('refundAmount') <p class="form-error" id="refund-amount-error">{{ $message }}</p> @enderror
    <div class="admin-form-actions">
        <button type="submit" wire:loading.attr="disabled">Registrar reembolso feito</button>
    </div>
</form>
