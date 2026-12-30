<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * ReturnOrder never returns more units than are left, but only under its lock: a fix by
     * hand, a seeder or a future path that skips it would leave an item "returned" more than it
     * was sold (and stock and refunds counted on it). The database refuses it. "unsigned" is
     * not enforced by PostgreSQL, so the lower bound is checked as well.
     *
     * Only on PostgreSQL (production and CI): SQLite cannot add a CHECK to an existing table.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_returned_quantity_check CHECK (returned_quantity >= 0 AND returned_quantity <= quantity)');
        DB::statement('ALTER TABLE order_return_items ADD CONSTRAINT order_return_items_quantity_check CHECK (quantity > 0)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE order_return_items DROP CONSTRAINT IF EXISTS order_return_items_quantity_check');
        DB::statement('ALTER TABLE order_items DROP CONSTRAINT IF EXISTS order_items_returned_quantity_check');
    }
};
