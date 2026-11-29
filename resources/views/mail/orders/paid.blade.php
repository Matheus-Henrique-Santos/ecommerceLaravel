<x-mail::message>
# Pagamento confirmado

Olá, {{ $order->customer_name }}! O pagamento do pedido **{{ $order->number }}** foi aprovado e já começamos a separar seus produtos.

@include('mail.orders.partials.summary')

<x-mail::button :url="$url">
Ver pedido
</x-mail::button>

Até breve,<br>
{{ config('app.name') }}
</x-mail::message>
