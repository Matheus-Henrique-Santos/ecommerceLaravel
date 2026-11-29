<x-mail::message>
# Recebemos seu pedido {{ $order->number }}

Olá, {{ $order->customer_name }}! Seu pedido foi registrado e está aguardando a confirmação do pagamento. Os itens ficam reservados para você até lá.

@include('mail.orders.partials.summary')

<x-mail::button :url="$url">
Acompanhar pedido
</x-mail::button>

Obrigado por comprar com a gente,<br>
{{ config('app.name') }}
</x-mail::message>
