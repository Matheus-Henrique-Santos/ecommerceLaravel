@extends('site.layouts.app')

@section('title', '| Esqueci minha senha')

@section('conteudo')
<main class="auth-page">
    <h1>Esqueci minha senha</h1>

    @if (session('status'))
        <p class="admin-notice" role="status">{{ session('status') }}</p>
    @endif

    <p>Informe o e-mail da conta e enviamos um link para você criar uma nova senha.</p>

    <form method="POST" action="{{ route('password.email') }}" class="auth-form" novalidate>
        @csrf

        <label>
            E-mail
            <input type="email" name="email" @error('email') aria-invalid="true" aria-describedby="forgot-email-error" @enderror value="{{ old('email') }}" required autocomplete="username">
        </label>
        @error('email') <p class="form-error" id="forgot-email-error">{{ $message }}</p> @enderror

        <button type="submit">Enviar link</button>
    </form>

    @guest
        <p>Lembrou? <a href="{{ route('login') }}">Entrar</a></p>
    @endguest
</main>
@endsection
