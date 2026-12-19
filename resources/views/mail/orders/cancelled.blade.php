<x-mail::message>
# Pedido {{ $order->number }} cancelado

Olá, {{ $order->customer_name }}.

@if ($paymentRefused)
O pagamento não foi aprovado pela operadora, por isso o pedido foi cancelado e os itens reservados foram liberados.
@elseif ($refundDue)
Seu pedido foi cancelado. O valor pago será devolvido, e entraremos em contato por este e-mail para combinar a devolução.
@else
Seu pedido foi cancelado e os itens reservados foram liberados.
@endif

@include('mail.orders.partials.summary')

<x-mail::button :url="$shopUrl">
Voltar à loja
</x-mail::button>

Se tiver qualquer dúvida, é só responder este e-mail.<br>
{{ config('app.name') }}
</x-mail::message>
