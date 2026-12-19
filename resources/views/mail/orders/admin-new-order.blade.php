<x-mail::message>
# Novo pedido {{ $order->number }}

Cliente: **{{ $order->customer_name }}** ({{ $order->customer_email }})<br>
Realizado em {{ $order->placedAtLabel() }}

@include('mail.orders.partials.summary')

<x-mail::button :url="$url">
Abrir pedido
</x-mail::button>
</x-mail::message>
