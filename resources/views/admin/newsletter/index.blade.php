@extends('site.layouts.app')

@section('title', '| Newsletter')

@section('conteudo')
<main class="admin-page">
    <nav class="breadcrumb" aria-label="breadcrumb">
        <a href="{{ route('admin.dashboard') }}">Painel</a> &rsaquo; <span>Newsletter</span>
    </nav>

    <h1>Newsletter</h1>

    <script src="{{ asset('js/newsletter-draft.js') }}"></script>
    <livewire:admin.newsletter.newsletter-composer />
</main>
@endsection
