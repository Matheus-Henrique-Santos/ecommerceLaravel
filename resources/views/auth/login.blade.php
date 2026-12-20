@extends('site.layouts.app')

@section('title', '| Entrar')

@section('conteudo')
<main class="auth-page">
    <h1>Entrar</h1>

    @if (session('status'))
        <p class="admin-notice" role="status">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="auth-form" novalidate>
        @csrf

        <label>
            Usuário ou e-mail
            <input type="text" name="login" @error('login') aria-invalid="true" aria-describedby="login-login-error" @enderror value="{{ old('login') }}" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false">
        </label>
        @error('login') <p class="form-error" id="login-login-error">{{ $message }}</p> @enderror

        <label>
            Senha
            <input type="password" name="password" @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror required autocomplete="current-password">
        </label>
        @error('password') <p class="form-error" id="login-password-error">{{ $message }}</p> @enderror

        <label class="checkbox">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            Manter conectado
        </label>

        <button type="submit">Entrar</button>
    </form>

    <p><a href="{{ route('password.request') }}">Esqueci minha senha</a></p>
    <p>Ainda não tem conta? <a href="{{ route('register') }}">Cadastre-se</a></p>
</main>
@endsection
