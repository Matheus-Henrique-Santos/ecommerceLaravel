<?php

use App\Http\Controllers\HomeController;
use App\Models\Category;
use App\Models\Product;

it('renders public page', function (string $routeName) {
    $this->get(route($routeName))
        ->assertOk()
        ->assertViewIs($routeName === 'site.index' ? 'site.principal' : $routeName);
})->with([
    'home' => 'site.index',
    'shop' => 'site.shop',
    'about' => 'site.sobre-nos',
    'contact' => 'site.contato',
    'cart' => 'site.cart',
]);

it('features the newest visible products on the home page', function () {
    Product::factory()->create(['name' => 'Luminária Antiga', 'created_at' => now()->subDay()]);
    $newest = Product::factory()->create(['name' => 'Luminária Nova']);
    Product::factory()->inactive()->create(['name' => 'Luminária Inativa']);
    Product::factory()->for(Category::factory()->inactive())->create(['name' => 'Luminária Oculta']);

    $this->get(route('site.index'))
        ->assertOk()
        ->assertSeeInOrder(['Luminária Nova', 'Luminária Antiga'])
        ->assertSee(route('site.product', $newest->slug), escape: false)
        ->assertSee($newest->formatted_price)
        ->assertDontSee('Luminária Inativa')
        ->assertDontSee('Luminária Oculta');
});

it('limits the featured products on the home page', function () {
    Product::factory()->count(HomeController::FEATURED_LIMIT + 2)->create();

    $this->get(route('site.index'))
        ->assertOk()
        ->assertViewHas('products', fn ($products) => $products->count() === HomeController::FEATURED_LIMIT);
});

it('shows an empty state on the home page without products', function () {
    $this->get(route('site.index'))
        ->assertOk()
        ->assertSee('Nenhum produto disponível no momento.');
});

it('renders the store 404 page for unknown routes', function () {
    $this->get('/rota-que-nao-existe')
        ->assertNotFound()
        ->assertSee('Página não encontrada')
        ->assertSee(route('site.index'), escape: false);
});

it('does not expose the legacy debug routes', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with([
    '/teste/1/2',
    '/clientes/fornecedores',
    '/product',
]);
