@extends('errors.layout')

@section('title', 'Em manutenção')
@section('code', '503')
@section('heading', 'Estamos em manutenção')

@section('body')
    <p>A loja está passando por uma atualização rápida e volta em instantes. Seu carrinho e seus pedidos estão guardados.</p>
@endsection

@section('actions')
    <a href="{{ url('/') }}" class="error-button">Tentar novamente</a>
@endsection
