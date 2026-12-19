@extends('site.layouts.app')

@section('title', '| Categorias')

@section('conteudo')
<main class="admin-page">
    <nav class="breadcrumb" aria-label="breadcrumb">
        <a href="{{ route('admin.dashboard') }}">Painel</a> &rsaquo; <span>Categorias</span>
    </nav>

    <h1>Categorias</h1>

    <livewire:admin.categories.category-manager />
</main>
@endsection
