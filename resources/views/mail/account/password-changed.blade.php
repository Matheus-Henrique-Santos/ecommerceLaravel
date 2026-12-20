<x-mail::message>
# Sua senha foi alterada

A senha da sua conta na {{ config('app.name') }} acabou de ser trocada. Os outros aparelhos e os tokens da API foram desconectados.

Não foi você? [Crie outra senha agora]({{ $forgotUrl }}) e confira seus pedidos.

{{ config('app.name') }}
</x-mail::message>
