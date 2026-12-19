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
    </head>

    <body>
       @include('site/layouts/navbar')
       @yield('conteudo')
       <hr>
       @include('site/layouts/footer')
    </body>
</html>
