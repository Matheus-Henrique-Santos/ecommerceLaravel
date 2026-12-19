@extends('site.layouts.app')

@section('conteudo')
<main>
    <div class="header-home">
        <div class="square-home">

            <div class="square-home-content">
                <p class="header-eyebrow">Nova Chegada</p>
                <h1>Descubra nossa <br>nova coleção</h1>
                <p>
                    Móveis, decoração e eletrônicos para a casa, com o estoque real de cada produto e entrega
                    no endereço que você escolher.
                </p>
            </div>

            <div class="square-home-btn">
                <a class="btn" href="{{ route('site.shop') }}">Comprar Agora</a>
            </div>
        </div>
    </div>

    <div class="main-home">
        <div class="section-variety-home">
            <div class="section-title-home">
                <h2>
                    Navegue pelas Variedades
                </h2>
                <p>
                    Ideias para cada ambiente da casa.
                </p>
            </div>
            <div class="section-img-home">
                <div class="section-img-bloco">
                    <img src="{{ asset('img/main/home/img106.svg') }}" alt="">
                    <h3>Sala de jantar</h3>
                </div>
                <div class="section-img-bloco">
                    <img src="{{ asset('img/main/home/img100.svg') }}" alt="">
                    <h3>Sala de estar</h3>
                </div>
                <div class="section-img-bloco">
                    <img src="{{ asset('img/main/home/img101.svg') }}" alt="">
                    <h3>Quarto</h3>
                </div>

            </div>
        </div>

        <div class="section-product-main">
            <h2>Novidades</h2>

            @if ($products->isNotEmpty())
                <div class="catalog-grid">
                    @include('site.components.product')
                </div>
            @else
                <p>Nenhum produto disponível no momento.</p>
            @endif
        </div>
    </div>
</main>
@endsection
