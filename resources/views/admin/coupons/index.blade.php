@extends('site.layouts.app')

@section('title', '| Cupons')

@section('conteudo')
<main class="admin-page">
    <nav class="breadcrumb" aria-label="breadcrumb">
        <a href="{{ route('admin.dashboard') }}">Painel</a> &rsaquo; <span>Cupons</span>
    </nav>

    <h1>Cupons</h1>

    <livewire:admin.coupons.coupon-manager />
</main>
@endsection
