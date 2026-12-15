@extends('errors.layout')

@section('title', 'Muitas tentativas')
@section('code', '429')
@section('heading', 'Muitas tentativas seguidas')

@section('body')
    <p>Recebemos vários envios em pouco tempo. Espere um minuto e tente de novo.</p>
@endsection

@section('actions')
    <a href="{{ route('site.index') }}" class="error-button">Voltar para a página inicial</a>
@endsection
