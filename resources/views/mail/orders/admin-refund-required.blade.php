<x-mail::message>
# Reembolso necessário — pedido {{ $order->number }}

O pedido foi **cancelado** e os itens voltaram ao estoque, mas o pagamento foi confirmado depois disso.
O pedido não foi reaberto: devolva o valor ao cliente.

- Cliente: **{{ $order->customer_name }}** ({{ $order->customer_email }})
- Valor confirmado pelo provedor: **{{ $received->format() }}**
@if ($reference)
- Cobrança: `{{ $reference }}`
@endif

Confira no extrato o valor creditado (um boleto pago com atraso inclui multa e juros) antes de devolver.
Depois de devolver, registre o reembolso na página do pedido.

@include('mail.orders.partials.summary')

<x-mail::button :url="$url">
Abrir pedido
</x-mail::button>
</x-mail::message>
