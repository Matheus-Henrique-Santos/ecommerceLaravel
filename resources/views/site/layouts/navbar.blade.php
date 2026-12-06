<nav class="site-nav" aria-label="Navegação principal">

    <div class="logo">
        <a href="{{ route('site.index') }}">
            <img src="{{ asset('img/navbar/logo.svg') }}" alt="">
            <span class="brand">Furniture</span>
        </a>
    </div>

    <div class="links">
        <ul>
            <li>
                <a href="{{ route('site.index') }}">Home</a>
            </li>
            <li>
                <a href="{{ route('site.shop') }}">Shop</a>
            </li>
            <li>
                <a href="{{ route('site.sobre-nos') }}">Sobre </a>
            </li>
            <li>
                <a href="{{ route('site.contato') }}">Contato</a>
            </li>
        </ul>
    </div>


    <div class="icons-nav">

        <span class="account-menu">
            <img src="{{ asset('img/navbar/person.svg') }}" alt="Minha conta">
            @auth
                <span>{{ auth()->user()->name }}</span>
                <a href="{{ route('orders.index') }}">Meus pedidos</a>
                @can('access-admin')
                    <a href="{{ route('admin.dashboard') }}">Painel</a>
                @endcan
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Sair</button>
                </form>
            @else
                <a href="{{ route('login') }}">Entrar</a>
                <a href="{{ route('register') }}">Cadastrar</a>
            @endauth
        </span>

        <livewire:cart.cart-counter />

    </div>

</nav>
