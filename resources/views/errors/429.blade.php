@extends('errors.layout')

@section('title', 'Muitas tentativas')
@section('code', '429')
@section('heading', 'Muitas tentativas seguidas')

@php
    // Retry-After comes from the limit that was hit: a minute for most forms, up to ten
    // minutes for the links sent to one e-mail.
    $retryAfter = isset($exception) ? (int) ($exception->getHeaders()['Retry-After'] ?? 0) : 0;
    $minutes = max(1, (int) ceil($retryAfter / 60));
@endphp

@section('body')
    <p>Recebemos vários envios em pouco tempo. {{ $minutes > 1 ? "Espere {$minutes} minutos" : 'Espere um minuto' }} e tente de novo.</p>
@endsection

@section('actions')
    <a href="{{ route('site.index') }}" class="error-button">Voltar para a página inicial</a>
@endsection
