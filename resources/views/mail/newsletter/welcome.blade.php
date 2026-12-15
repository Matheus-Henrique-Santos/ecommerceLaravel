<x-mail::message>
# Inscrição confirmada

Obrigado por assinar a newsletter da {{ config('app.name') }}! Você vai receber novidades do catálogo e cupons, no máximo uma vez por semana.

<x-mail::button :url="$shopUrl">
Ver a loja
</x-mail::button>

Não foi você ou mudou de ideia? [Cancelar a inscrição]({{ $unsubscribeUrl }}) — leva um clique.

{{ config('app.name') }}
</x-mail::message>
