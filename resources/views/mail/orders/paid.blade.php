<x-mail::message>
# {{ $order->total()->isZero() ? 'Pedido confirmado' : 'Pagamento confirmado' }}

Olá, {{ $order->customer_name }}! O {{ $order->total()->isZero() ? '' : 'pagamento do ' }}pedido **{{ $order->number }}** foi {{ $order->total()->isZero() ? 'confirmado' : 'aprovado' }} e já começamos a separar seus produtos.

@include('mail.orders.partials.summary')

<x-mail::button :url="$url">
Ver pedido
</x-mail::button>

Até breve,<br>
{{ config('app.name') }}
</x-mail::message>
