<x-mail::message>
# Novo pedido {{ $order->number }}

Cliente: **{{ $order->customer_name }}** ({{ $order->customer_email }})<br>
Realizado em {{ $order->placed_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}

@include('mail.orders.partials.summary')

<x-mail::button :url="$url">
Abrir painel
</x-mail::button>
</x-mail::message>
