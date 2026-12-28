<?php

use App\Cart\CartService;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Orders\PlaceOrder;
use App\Orders\ShippingAddress;
use App\Payments\StartPayment;
use App\Support\PriceInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const CENTS_COLUMNS = [
    'products' => ['price_cents'],
    'coupons' => ['min_subtotal_cents'],
    'orders' => ['subtotal_cents', 'discount_cents', 'total_cents'],
    'order_items' => ['unit_price_cents', 'subtotal_cents'],
    'payments' => ['amount_cents'],
    'payment_webhook_events' => ['amount_cents'],
];

/**
 * @return array<string, array{type: string, nullable: bool, default: ?string}>
 */
function centsColumns(): array
{
    return collect(CENTS_COLUMNS)->flatMap(fn (array $names, string $table) => collect(Schema::getColumns($table))
        ->whereIn('name', $names)
        ->mapWithKeys(fn (array $column) => ["{$table}.{$column['name']}" => [
            'type' => $column['type_name'],
            'nullable' => $column['nullable'],
            'default' => $column['default'] === null ? null : preg_replace('/\D/', '', strtok($column['default'], ':')),
        ]]))->all();
}

it('takes the largest cart the store accepts through order and payment', function () {
    $customer = User::factory()->create();
    $this->actingAs($customer);
    $product = Product::factory()->create(['price_cents' => PriceInput::MAX_CENTS, 'stock' => CartService::MAX_QUANTITY]);
    app(CartService::class)->add($product, CartService::MAX_QUANTITY);

    $address = new ShippingAddress('01310-100', 'Avenida Paulista', '1000', null, 'Bela Vista', 'São Paulo', 'SP');
    $order = app(PlaceOrder::class)->handle($customer, $address, null);
    app(StartPayment::class)->handle($order);

    $total = PriceInput::MAX_CENTS * CartService::MAX_QUANTITY;
    expect($total)->toBeGreaterThan(2_147_483_647)
        ->and(Order::query()->sole()->total_cents)->toBe($total)
        ->and(Order::query()->sole()->items->sole()->subtotal_cents)->toBe($total)
        ->and(Payment::query()->sole()->amount_cents)->toBe($total);

    $this->get(route('orders.show', $order))->assertOk()->assertSee('R$ 98.999.999,01');
});

it('covers every amount column, and only the type changes both ways', function () {
    $amounts = DB::table('information_schema.columns')->where('table_schema', 'public')
        ->whereLike('column_name', '%\_cents')
        // Created later, already as bigint.
        ->whereNotIn('column_name', ['refunded_cents', 'returned_cents', 'refund_cents'])->count();
    $wide = centsColumns();
    $migration = require database_path('migrations/2026_12_19_000001_widen_cents_columns.php');

    $migration->down();
    $narrow = centsColumns();
    $migration->up();

    expect($wide)->toHaveCount($amounts)
        ->and(array_unique(array_column($wide, 'type')))->toBe(['int8'])
        ->and(array_unique(array_column($narrow, 'type')))->toBe(['int4'])
        ->and(array_column($wide, 'nullable'))->not->toContain(true)
        ->and($wide['coupons.min_subtotal_cents']['default'])->toBe('0')
        ->and($wide['orders.discount_cents']['default'])->toBe('0')
        ->and(centsColumns())->toBe($wide);

    $withoutType = fn (array $columns) => array_map(fn (array $column) => [$column['nullable'], $column['default']], $columns);
    expect($withoutType($narrow))->toBe($withoutType($wide));
})->skip(fn () => DB::connection()->getDriverName() !== 'pgsql', 'SQLite has a single integer type');
