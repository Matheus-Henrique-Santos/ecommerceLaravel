<?php

use App\Http\Requests\Api\V1\ListProductsRequest;
use App\Models\Category;
use App\Models\Product;

beforeEach(function () {
    $this->category = Category::factory()->create(['name' => 'Cadeiras', 'slug' => 'cadeiras']);
});

it('lists visible products with exact prices', function () {
    Product::factory()->for($this->category)->create([
        'name' => 'Cadeira Eames',
        'slug' => 'cadeira-eames',
        'price_cents' => 129_990,
        'stock' => 3,
    ]);

    $this->getJson(route('api.v1.products.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'cadeira-eames')
        ->assertJsonPath('data.0.price.cents', 129_990)
        ->assertJsonPath('data.0.price.formatted', 'R$ 1.299,90')
        ->assertJsonPath('data.0.in_stock', true)
        ->assertJsonPath('data.0.category.slug', 'cadeiras')
        ->assertJsonStructure([
            'data' => [['id', 'name', 'slug', 'sku', 'description', 'price', 'stock', 'in_stock', 'image_url', 'category', 'url']],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
        ]);
});

it('hides inactive products, products of inactive categories and deleted products', function () {
    Product::factory()->for($this->category)->create(['slug' => 'visivel']);
    Product::factory()->for($this->category)->inactive()->create();
    Product::factory()->for(Category::factory()->inactive())->create();
    Product::factory()->for($this->category)->create()->delete();

    $this->getJson(route('api.v1.products.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'visivel');
});

it('filters by category and search term', function () {
    $tables = Category::factory()->create(['slug' => 'mesas']);
    Product::factory()->for($this->category)->create(['name' => 'Cadeira Gamer', 'slug' => 'cadeira-gamer']);
    Product::factory()->for($this->category)->create(['name' => 'Banqueta Alta', 'slug' => 'banqueta-alta']);
    Product::factory()->for($tables)->create(['name' => 'Mesa Gamer', 'slug' => 'mesa-gamer']);

    $this->getJson(route('api.v1.products.index', ['category' => 'cadeiras', 'search' => 'gamer']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'cadeira-gamer');
});

it('sorts by price and paginates', function () {
    foreach ([30_000, 10_000, 20_000] as $price) {
        Product::factory()->for($this->category)->create(['price_cents' => $price]);
    }

    $response = $this->getJson(route('api.v1.products.index', ['sort' => 'menor-preco', 'per_page' => 2]))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 2);

    expect(array_column(array_column($response->json('data'), 'price'), 'cents'))->toBe([10_000, 20_000]);

    expect($response->json('links.next'))->toContain('sort=menor-preco')->toContain('per_page=2');
});

it('rejects invalid query parameters', function (array $query, string $field) {
    $this->getJson(route('api.v1.products.index', $query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown sort' => [['sort' => 'preco'], 'sort'],
    'page size above the limit' => [['per_page' => ListProductsRequest::MAX_PER_PAGE + 1], 'per_page'],
    'page size below 1' => [['per_page' => 0], 'per_page'],
]);

it('shows a product by slug', function () {
    Product::factory()->for($this->category)->create(['slug' => 'cadeira-eames', 'stock' => 0]);

    $this->getJson(route('api.v1.products.show', 'cadeira-eames'))
        ->assertOk()
        ->assertJsonPath('data.slug', 'cadeira-eames')
        ->assertJsonPath('data.in_stock', false)
        ->assertJsonPath('data.category.name', 'Cadeiras');
});

it('answers 404 for products that are not visible', function () {
    Product::factory()->for($this->category)->inactive()->create(['slug' => 'inativo']);

    $this->getJson(route('api.v1.products.show', 'inativo'))->assertNotFound();
    $this->getJson(route('api.v1.products.show', 'nao-existe'))->assertNotFound();
});

it('lists active categories with the number of visible products', function () {
    Product::factory()->for($this->category)->count(2)->create();
    Product::factory()->for($this->category)->inactive()->create();
    Category::factory()->inactive()->create(['name' => 'Oculta']);
    Category::factory()->create(['name' => 'Armários', 'slug' => 'armarios']);

    $this->getJson(route('api.v1.categories.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.slug', 'armarios')
        ->assertJsonPath('data.0.products_count', 0)
        ->assertJsonPath('data.1.slug', 'cadeiras')
        ->assertJsonPath('data.1.products_count', 2);
});
