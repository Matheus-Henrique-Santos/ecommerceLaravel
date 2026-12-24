<!DOCTYPE html>
<html lang="pt-br">
    <head>
        <title>Furniture @yield('title')</title>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="stylesheet" href="{{ asset('css/style.css') }}">
        <link rel="shortcut icon" href="{{asset ('img/favicon.ico')}}" type="image/x-icon">
        <script src="{{ asset('js/form-focus.js') }}" defer></script>
        <script src="{{ asset('js/form-errors.js') }}" defer></script>
        <script src="{{ asset('js/session-expired.js') }}" defer></script>
    </head>

    <body>
       {{-- Shown by js/session-expired.js when a Livewire action gets a 419 (session or page out of date). --}}
       <div id="session-expired" class="session-expired" role="alert" hidden>
           <p><strong>Esta página expirou.</strong> Ela ficou aberta por muito tempo ou o sistema foi atualizado, e a última ação não foi feita. Recarregue para continuar.</p>
           <button type="button" class="error-button">Recarregar</button>
       </div>
       @include('site/layouts/navbar')
       @yield('conteudo')
       <hr>
       @include('site/layouts/footer')
    </body>
</html>
