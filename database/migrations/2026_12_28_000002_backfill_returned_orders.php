<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Orders returned before the returns were recorded item by item came back whole: every
     * unit is with the store and the returned value is the order's total, so the API and the
     * screens read them like an order returned now. Their history stays without return rows.
     */
    public function up(): void
    {
        $returned = DB::table('orders')->select('id')->where('status', 'returned');

        DB::table('order_items')
            ->whereIn('order_id', $returned)
            ->where('returned_quantity', 0)
            ->update(['returned_quantity' => DB::raw('quantity')]);

        DB::table('orders')
            ->where('status', 'returned')
            ->where('returned_cents', 0)
            ->update(['returned_cents' => DB::raw('total_cents')]);
    }

    public function down(): void
    {
        // Nothing to undo: the columns go away with the previous migration.
    }
};
