<x-mail::message>
# Seu pedido está a caminho

Olá, {{ $order->customer_name }}! O pedido **{{ $order->number }}** foi entregue à transportadora.

@if ($order->tracking_code)
Código de rastreio: **{{ $order->tracking_code }}**
@endif

@include('mail.orders.partials.summary')

<x-mail::button :url="$url">
Ver pedido
</x-mail::button>

Até breve,<br>
{{ config('app.name') }}
</x-mail::message>
