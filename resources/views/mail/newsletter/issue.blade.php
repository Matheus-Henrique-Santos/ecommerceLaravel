<x-mail::message>
{{ $body }}

<x-mail::button :url="$shopUrl">
Ver a loja
</x-mail::button>

@if ($unsubscribeUrl)
Você recebe este e-mail porque assinou a newsletter da {{ config('app.name') }}. [Cancelar a inscrição]({{ $unsubscribeUrl }})
@else
Este é um teste: só você recebeu. Na newsletter de verdade, aqui fica o link para cancelar a inscrição.
@endif
</x-mail::message>
