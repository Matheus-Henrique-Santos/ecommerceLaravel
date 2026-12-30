<x-mail::message>
# Devolução do pedido {{ $order->number }} registrada

Olá, {{ $order->customer_name }}.

{{ $partial ? 'Recebemos parte dos itens do seu pedido de volta e a devolução foi registrada.' : (($rest ?? false) ? 'Recebemos o restante dos itens do seu pedido de volta e a devolução foi registrada.' : 'Recebemos os itens do seu pedido de volta e a devolução foi registrada.') }}

@if ($returnedItems->isNotEmpty())
Itens devolvidos:

@foreach ($returnedItems as $line)
- {{ $line->quantity }} × {{ $line->orderItem->product_name }}
@endforeach

@endif
@if ($refundDue)
{{ $refund ? "O valor dos itens devolvidos ({$refund->format()}) será devolvido." : 'O valor pago será devolvido.' }} Entraremos em contato por este e-mail para combinar o reembolso.
@endif

@include('mail.orders.partials.summary')

<x-mail::button :url="$shopUrl">
Voltar à loja
</x-mail::button>

Se tiver qualquer dúvida, é só responder este e-mail.<br>
{{ config('app.name') }}
</x-mail::message>
