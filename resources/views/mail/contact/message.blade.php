<x-mail::message>
# Nova mensagem pelo site

**Assunto:** {{ $topic }}<br>
**De:** {{ $name }} ({{ $email }})
@if ($orderNumber)
<br>**Pedido:** {{ $orderNumber }}
@endif

<x-mail::panel>
{!! nl2br(e($body), false) !!}
</x-mail::panel>

Responda este e-mail para falar direto com quem escreveu.
</x-mail::message>
