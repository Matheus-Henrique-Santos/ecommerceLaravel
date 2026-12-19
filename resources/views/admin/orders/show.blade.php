@extends('site.layouts.app')

@section('title', '| Pedido '.$order->number)

@section('conteudo')
<main class="admin-page">
    <nav class="breadcrumb" aria-label="breadcrumb">
        <a href="{{ route('admin.dashboard') }}">Painel</a> &rsaquo;
        <a href="{{ route('admin.orders.index') }}">Pedidos</a> &rsaquo; <span>{{ $order->number }}</span>
    </nav>

    <h1>Pedido {{ $order->number }}</h1>

    <livewire:admin.orders.order-panel :order="$order" />
</main>
@endsection
