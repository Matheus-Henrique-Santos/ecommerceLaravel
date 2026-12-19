<?php

use App\Enums\Role;
use App\Livewire\Admin\Categories\CategoryManager;
use App\Livewire\Admin\Products\ProductEditor;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

it('keeps the page to admins', function () {
    $this->get(route('admin.categories.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.categories.index'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.categories.index'))->assertOk()->assertSeeLivewire(CategoryManager::class);
});

it('lets a new store go from no category to its first product', function () {
    Livewire::actingAs($this->admin)->test(ProductEditor::class)->assertSee('Crie a primeira');

    Livewire::actingAs($this->admin)->test(CategoryManager::class)
        ->assertSee('Nenhuma categoria ainda.')
        ->set('name', ' Cadeiras ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Categoria "Cadeiras" criada.')
        ->assertSet('name', '');

    $category = Category::query()->sole();
    expect($category)->name->toBe('Cadeiras')->slug->toBe('cadeiras')->is_active->toBeTrue();

    Livewire::actingAs($this->admin)->test(ProductEditor::class)
        ->assertDontSee('Crie a primeira')
        ->set('form.categoryId', (string) $category->id)
        ->set('form.name', 'Cadeira Eames')
        ->set('form.sku', 'CAD-1')
        ->set('form.price', '299,90')
        ->set('form.stock', '3')
        ->call('save')
        ->assertHasNoErrors();

    $this->get(route('site.shop'))->assertSee('Cadeira Eames');
});

it('renames a category, keeping its address, and refuses a repeated name', function () {
    $category = Category::factory()->create(['name' => 'Mesas']);
    Category::factory()->create(['name' => 'Sofás']);

    Livewire::actingAs($this->admin)->test(CategoryManager::class)
        ->call('edit', $category->id)
        ->assertSet('name', 'Mesas')
        ->set('name', 'Sofás')
        ->call('save')
        ->assertHasErrors(['name' => 'unique'])
        ->set('name', 'Mesas de jantar')
        ->call('save')
        ->assertHasNoErrors();

    expect($category->fresh())->name->toBe('Mesas de jantar')->slug->toBe('mesas');
});

it('hides a category and its products from the store', function () {
    $product = Product::factory()->create(['name' => 'Poltrona Barcelona']);
    $manager = Livewire::actingAs($this->admin)->test(CategoryManager::class);

    $manager->call('toggleActive', $product->category_id);
    $this->get(route('site.shop'))->assertDontSee('Poltrona Barcelona');

    $manager->call('toggleActive', $product->category_id);
    $this->get(route('site.shop'))->assertSee('Poltrona Barcelona');
});

it('removes only categories without products, trashed ones included', function () {
    $empty = Category::factory()->create();
    $product = Product::factory()->create();
    $product->delete();

    Livewire::actingAs($this->admin)->test(CategoryManager::class)
        ->call('delete', $empty->id)
        ->assertSee('removida.')
        ->call('delete', $product->category_id)
        ->assertSee('não pode ser removida');

    expect(Category::query()->pluck('id')->all())->toBe([$product->category_id]);
});

it('checks the permission again on every action', function (string $action, array $arguments) {
    Category::factory()->create(['name' => 'Mesas']);
    $manager = Livewire::actingAs($this->admin)->test(CategoryManager::class)->set('name', 'Outra');
    $this->admin->forceFill(['role' => Role::Customer])->save();

    $manager->call($action, ...$arguments)->assertForbidden();

    expect(Category::query()->pluck('name')->all())->toBe(['Mesas']);
})->with([['save', []], ['edit', [1]], ['toggleActive', [1]], ['delete', [1]]]);
