<x-mail::message>
# Devolução do pedido {{ $order->number }} registrada

Olá, {{ $order->customer_name }}.

Recebemos os itens do seu pedido de volta e a devolução foi registrada.
@if ($refundDue)
O valor pago será devolvido, e entraremos em contato por este e-mail para combinar a devolução.
@endif

@include('mail.orders.partials.summary')

<x-mail::button :url="$shopUrl">
Voltar à loja
</x-mail::button>

Se tiver qualquer dúvida, é só responder este e-mail.<br>
{{ config('app.name') }}
</x-mail::message>
