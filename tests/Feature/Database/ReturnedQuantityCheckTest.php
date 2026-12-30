<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The CHECK constraints exist only on PostgreSQL.');
    }

    $order = Order::factory()->status(OrderStatus::Delivered)->create();
    $this->item = OrderItem::factory()->for($order)->for(Product::factory()->create())->create(['quantity' => 2]);
    $this->return = OrderReturn::query()->forceCreate(['order_id' => $order->id, 'reason' => 'Teste', 'refund_cents' => 0]);
});

it('accepts from none to all the units of an item as returned', function (int $returned) {
    DB::table('order_items')->where('id', $this->item->id)->update(['returned_quantity' => $returned]);

    expect($this->item->fresh()->returned_quantity)->toBe($returned);
})->with([0, 1, 2]);

it('refuses in the database more units returned than sold, or fewer than none', function (int $returned) {
    expect(fn () => DB::transaction(fn () => DB::table('order_items')->where('id', $this->item->id)->update(['returned_quantity' => $returned])))
        ->toThrow(QueryException::class, 'order_items_returned_quantity_check');

    expect($this->item->fresh()->returned_quantity)->toBe(0);
})->with([3, -1]);

it('refuses a returned line of no units', function () {
    expect(fn () => DB::transaction(fn () => DB::table('order_return_items')->insert([
        'order_return_id' => $this->return->id, 'order_item_id' => $this->item->id, 'quantity' => 0, 'restocked' => true, 'refund_cents' => 0,
    ])))->toThrow(QueryException::class, 'order_return_items_quantity_check');
});
