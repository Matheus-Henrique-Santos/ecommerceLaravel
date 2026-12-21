@extends('site.layouts.app')

@section('title', '| Cadastro')

@section('conteudo')
<main class="auth-page">
    <h1>Criar conta</h1>

    <form method="POST" action="{{ route('register.store') }}" class="auth-form" novalidate>
        @csrf

        <label>
            Nome
            <input type="text" name="name" @error('name') aria-invalid="true" aria-describedby="register-name-error" @enderror value="{{ old('name') }}" required autofocus autocomplete="name">
        </label>
        @error('name') <p class="form-error" id="register-name-error">{{ $message }}</p> @enderror

        <label>
            E-mail
            <input type="email" name="email" @error('email') aria-invalid="true" aria-describedby="register-email-error" @enderror value="{{ old('email') }}" required autocomplete="username">
        </label>
        @error('email') <p class="form-error" id="register-email-error">{{ $message }}</p> @enderror

        <label>
            Senha
            <input type="password" name="password" aria-describedby="password-hint @error('password') register-password-error @enderror" @error('password') aria-invalid="true" @enderror required autocomplete="new-password">
        </label>
        @include('auth.partials.password-hint')
        @error('password') <p class="form-error" id="register-password-error">{{ $message }}</p> @enderror

        <label>
            Confirme a senha
            <input type="password" name="password_confirmation" required autocomplete="new-password">
        </label>

        <button type="submit">Cadastrar</button>
    </form>

    <p>Já tem conta? <a href="{{ route('login') }}">Entrar</a></p>
</main>
@endsection
