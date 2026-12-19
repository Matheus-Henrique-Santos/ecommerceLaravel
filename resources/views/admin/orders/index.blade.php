@extends('site.layouts.app')

@section('title', '| Pedidos')

@section('conteudo')
<main class="admin-page">
    <nav class="breadcrumb" aria-label="breadcrumb">
        <a href="{{ route('admin.dashboard') }}">Painel</a> &rsaquo; <span>Pedidos</span>
    </nav>

    <h1>Pedidos</h1>

    <livewire:admin.orders.order-table />
</main>
@endsection
