@extends('site.layouts.app')

@section('title', '| Painel')

@section('conteudo')
<main class="admin-page">
    <h1>Painel administrativo</h1>
    <p>Olá, {{ auth()->user()->name }}.</p>

    <h2>Pedidos</h2>
    <dl class="admin-stats">
        <div><dt><a href="{{ route('admin.orders.index', ['situacao' => 'paid']) }}">A enviar</a></dt><dd>{{ $toShip }}</dd></div>
        <div><dt><a href="{{ route('admin.orders.index', ['situacao' => 'reembolso']) }}">Reembolsos pendentes</a></dt><dd>{{ $refundsPending }}</dd></div>
        <div><dt>Recebido no mês</dt><dd>{{ $receivedThisMonth->format() }}</dd></div>
    </dl>
    <p><a class="admin-button" href="{{ route('admin.orders.index') }}">Gerenciar pedidos</a></p>

    <h2>Catálogo</h2>
    <dl class="admin-stats">
        <div><dt>Produtos</dt><dd>{{ $products }}</dd></div>
        <div><dt>Ativos</dt><dd>{{ $activeProducts }}</dd></div>
        <div><dt>Sem estoque</dt><dd>{{ $outOfStock }}</dd></div>
        <div><dt>Categorias</dt><dd>{{ $categories }}</dd></div>
    </dl>

    <p><a class="admin-button" href="{{ route('admin.products.index') }}">Gerenciar produtos</a>
        <a class="admin-button" href="{{ route('admin.categories.index') }}">Categorias</a>
        <a class="admin-button" href="{{ route('admin.coupons.index') }}">Cupons</a>
        <a class="admin-button" href="{{ route('admin.newsletter.index') }}">Newsletter</a></p>
</main>
@endsection
