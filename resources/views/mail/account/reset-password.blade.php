<x-mail::message>
# Crie uma nova senha

Recebemos um pedido para trocar a senha da sua conta na {{ config('app.name') }}.

<x-mail::button :url="$resetUrl">
Criar nova senha
</x-mail::button>

O link vale por {{ $minutes }} minutos e só funciona uma vez. Se não foi você que pediu, ignore este e-mail: sua senha continua a mesma.

{{ config('app.name') }}
</x-mail::message>
