{{--
    Standalone layout for error pages: no Livewire, no session, no database.
    A 500 caused by the database (or a 503 during maintenance) must still render.
--}}
<!DOCTYPE html>
<html lang="pt-br">
    <head>
        <title>Furniture | @yield('title')</title>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <link rel="stylesheet" href="{{ asset('css/style.css') }}">
        <link rel="shortcut icon" href="{{ asset('img/favicon.ico') }}" type="image/x-icon">
    </head>
    <body class="error-body">
        <header class="error-header">
            <a href="{{ route('site.index') }}" class="error-brand">
                <img src="{{ asset('img/navbar/logo.svg') }}" alt="">
                <span class="brand">Furniture</span>
            </a>
        </header>

        <main class="error-page">
            <p class="error-code">Erro @yield('code')</p>
            <h1>@yield('heading')</h1>
            @yield('body')

            <div class="error-actions">
                @yield('actions')
            </div>
        </main>
    </body>
</html>
