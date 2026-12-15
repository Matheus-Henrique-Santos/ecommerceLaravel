@extends('errors.layout')

@section('title', 'Erro no servidor')
@section('code', '500')
@section('heading', 'Algo deu errado do nosso lado')

@section('body')
    <p>Não foi possível concluir esta página agora. O problema foi registrado e já estamos olhando.</p>
    <p>Se você estava finalizando uma compra, confira em <strong>Meus pedidos</strong> antes de tentar de novo: o pedido não é duplicado.</p>
@endsection

@section('actions')
    <a href="{{ route('site.index') }}" class="error-button">Voltar para a página inicial</a>
    <a href="{{ route('orders.index') }}" class="error-link">Meus pedidos</a>
@endsection
