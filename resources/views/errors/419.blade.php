@extends('errors.layout')

@php
    // Back to the form the visitor was on, but never to another site.
    $back = url()->previous();
    $home = url('/');
    $back = ($back === $home || str_starts_with($back, $home.'/')) ? $back : route('site.index');
@endphp

@section('title', 'Sessão expirada')
@section('code', '419')
@section('heading', 'Sua sessão expirou')

@section('body')
    <p>A página ficou aberta por muito tempo e, por segurança, o formulário não foi enviado.</p>
    <p>Volte, recarregue a página e envie de novo. Nada foi cobrado nem alterado.</p>
@endsection

@section('actions')
    <a href="{{ $back }}" class="error-button">Voltar e tentar de novo</a>
    <a href="{{ route('site.index') }}" class="error-link">Página inicial</a>
@endsection
