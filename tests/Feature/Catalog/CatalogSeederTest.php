<?php

use App\Models\Category;
use App\Models\Product;
use Database\Seeders\CatalogSeeder;

it('seeds the demo catalog', function () {
    $this->seed();

    expect(Category::count())->toBe(3)
        ->and(Product::count())->toBe(8)
        ->and(Product::active()->inCategory('celulares')->count())->toBe(3)
        ->and(Product::where('sku', 'NTB-PRO-14')->value('slug'))->toBe('notebook-pro-14-16-gb');
});

it('is idempotent', function () {
    $this->seed(CatalogSeeder::class);
    $this->seed(CatalogSeeder::class);

    expect(Category::count())->toBe(3)
        ->and(Product::count())->toBe(8);
});

it('keeps back office edits when it runs again (the container seeds on every start)', function () {
    $this->seed(CatalogSeeder::class);
    Product::where('sku', 'CEL-AUR-128')->sole()->update([
        'name' => 'Aurora 128 GB (vitrine)',
        'price_cents' => 159_990,
        'stock' => 3,
        'is_active' => false,
    ]);
    Category::where('slug', 'notebooks')->sole()->update(['is_active' => false]);

    $this->seed(CatalogSeeder::class);

    expect(Product::where('sku', 'CEL-AUR-128')->sole())
        ->name->toBe('Aurora 128 GB (vitrine)')
        ->price_cents->toBe(159_990)
        ->stock->toBe(3)
        ->is_active->toBeFalse()
        ->and(Category::where('slug', 'notebooks')->sole()->is_active)->toBeFalse();
});

it('does not bring back, or crash on, products and categories deleted in the back office', function () {
    $this->seed(CatalogSeeder::class);
    Product::where('sku', 'ACS-FON-BT')->sole()->delete();
    Category::where('slug', 'celulares')->sole()->delete();

    $this->seed(CatalogSeeder::class);

    expect(Product::where('sku', 'ACS-FON-BT')->exists())->toBeFalse()
        ->and(Product::withTrashed()->where('sku', 'ACS-FON-BT')->count())->toBe(1)
        ->and(Category::where('slug', 'celulares')->exists())->toBeFalse()
        ->and(Category::withTrashed()->count())->toBe(3)
        ->and(Product::withTrashed()->count())->toBe(8);
});

it('recreates a demo product that was removed from the database for good', function () {
    $this->seed(CatalogSeeder::class);
    Product::where('sku', 'NTB-AIR-13')->sole()->forceDelete();

    $this->seed(CatalogSeeder::class);

    expect(Product::where('sku', 'NTB-AIR-13')->sole()->price_cents)->toBe(389_900);
});
