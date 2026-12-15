@extends('errors.layout')

@section('title', 'Página não encontrada')
@section('code', '404')
@section('heading', 'Página não encontrada')

@section('body')
    <p>A página que você procura não existe ou foi removida. Confira o endereço ou continue pela loja.</p>
@endsection

@section('actions')
    <a href="{{ route('site.index') }}" class="error-button">Voltar para a página inicial</a>
    <a href="{{ route('site.shop') }}" class="error-link">Ver todos os produtos</a>
@endsection
