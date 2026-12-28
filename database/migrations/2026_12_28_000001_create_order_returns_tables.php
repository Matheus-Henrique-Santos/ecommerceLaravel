<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A delivered order may come back in parts: each return records which items and how many
     * units, whether each went back to stock, and the value due to the customer for them.
     * order_items.returned_quantity and orders.returned_cents add the returns up, so the
     * screens and the refund do not sum the history on every read. Amounts are bigint, like the
     * other amount columns: an order can be worth more than an int holds.
     */
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->unsignedBigInteger('refund_cents');
            $table->timestamps();
        });

        Schema::create('order_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->boolean('restocked');
            $table->unsignedBigInteger('refund_cents');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('returned_quantity')->default(0);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('returned_cents')->default(0);
        });
    }

    public function down(): void
    {
        // Without the returns tables an order returned in part is read as delivered again.
        DB::table('orders')->where('status', 'partially_returned')->update(['status' => 'delivered']);
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('returned_cents'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('returned_quantity'));
        Schema::dropIfExists('order_return_items');
        Schema::dropIfExists('order_returns');
    }
};
