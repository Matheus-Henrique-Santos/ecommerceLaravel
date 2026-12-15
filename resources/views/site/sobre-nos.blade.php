@extends('site.layouts.app')

@section('title', '| Sobre nós')

@section('conteudo')
<main class="content-page">
    <h1>Sobre a Furniture</h1>

    <p class="content-lead">
        A Furniture é uma loja de móveis, decoração e eletrônicos para a casa. Escolhemos peças que
        aguentam o uso do dia a dia, mostramos o estoque real de cada produto e só cobramos depois que o
        pedido é confirmado.
    </p>

    <p class="content-notice">
        Esta é uma <strong>loja de demonstração</strong>, parte de um projeto de portfólio: o catálogo, o
        carrinho, o checkout com cupom e o painel administrativo funcionam de verdade, mas o pagamento é
        simulado e nenhum pedido é cobrado ou entregue.
    </p>

    <section aria-labelledby="como-comprar">
        <h2 id="como-comprar">Como funciona a compra</h2>
        <ol class="content-steps">
            <li>Escolha os produtos na <a href="{{ route('site.shop') }}">loja</a> e adicione ao carrinho (o carrinho fica salvo mesmo sem login).</li>
            <li>Entre ou crie sua conta e informe o endereço de entrega.</li>
            <li>Aplique um cupom, se tiver, e confirme o pedido: os itens ficam reservados enquanto o pagamento é aprovado.</li>
            <li>Acompanhe tudo em <strong>Meus pedidos</strong> e pelos e-mails de confirmação.</li>
        </ol>
    </section>

    <section id="pagamento" aria-labelledby="pagamento-titulo">
        <h2 id="pagamento-titulo">Formas de pagamento</h2>
        <p>
            O pedido é pago pelo gateway de pagamento da loja. Enquanto o pagamento não é confirmado, o pedido
            fica como <em>aguardando pagamento</em>; se não for pago no prazo, ele é cancelado sozinho e o estoque
            volta para a loja. Nesta demonstração o gateway é simulado.
        </p>
    </section>

    <section id="trocas" aria-labelledby="trocas-titulo">
        <h2 id="trocas-titulo">Trocas e devoluções</h2>
        <p>
            Comprou pela internet e se arrependeu? Você pode desistir em até 7 dias a partir do recebimento,
            como garante o Código de Defesa do Consumidor (art. 49), e recebe o valor de volta. Para defeitos,
            fale com a gente pela página de <a href="{{ route('site.contato') }}">contato</a> informando o
            número do pedido.
        </p>
    </section>

    <section id="privacidade" aria-labelledby="privacidade-titulo">
        <h2 id="privacidade-titulo">Privacidade</h2>
        <p>
            Guardamos só o necessário para entregar o pedido: nome, e-mail e endereço. A senha é armazenada com
            hash e nunca é enviada por e-mail. A newsletter guarda apenas o e-mail, e todo e-mail dela traz um
            link para cancelar a inscrição com um clique.
        </p>
    </section>
</main>
@endsection
