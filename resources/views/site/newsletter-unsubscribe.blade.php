@extends('site.layouts.app')

@section('title', '| Newsletter')

@section('conteudo')
<main class="content-page">
    <h1>Newsletter</h1>

    @if (session('newsletter_unsubscribed'))
        <p class="form-success" role="status">{{ session('newsletter_unsubscribed') }}</p>
    @endif

    @if ($subscriber->isActive())
        <p>O e-mail <strong>{{ $subscriber->email }}</strong> está inscrito na newsletter. Quer parar de receber?</p>
        <form method="POST" action="{{ route('newsletter.unsubscribe.destroy', $subscriber->token) }}" class="auth-form">
            @csrf
            @method('DELETE')
            <button type="submit">Cancelar inscrição</button>
        </form>
    @else
        <p>O e-mail <strong>{{ $subscriber->email }}</strong> não recebe mais a newsletter. Mudou de ideia? É só se inscrever de novo pelo rodapé.</p>
    @endif

    <p><a href="{{ route('site.index') }}">Voltar para a loja</a></p>
</main>
@endsection
