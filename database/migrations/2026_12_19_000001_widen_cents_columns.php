<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every amount, by table, with its default value (null: none). On PostgreSQL an
     * unsigned integer is a plain int4, so amounts stopped at R$ 21.474.836,47.
     */
    private const COLUMNS = [
        'products' => ['price_cents' => null],
        'coupons' => ['min_subtotal_cents' => 0],
        'orders' => ['subtotal_cents' => null, 'discount_cents' => 0, 'total_cents' => null],
        'order_items' => ['unit_price_cents' => null, 'subtotal_cents' => null],
        'payments' => ['amount_cents' => null],
        'payment_webhook_events' => ['amount_cents' => null],
    ];

    public function up(): void
    {
        $this->change(fn (Blueprint $table, string $column) => $table->unsignedBigInteger($column));
    }

    /**
     * Refused by the database when an amount no longer fits: better than truncating it.
     */
    public function down(): void
    {
        $this->change(fn (Blueprint $table, string $column) => $table->unsignedInteger($column));
    }

    /**
     * @param  Closure(Blueprint, string): ColumnDefinition  $type
     */
    private function change(Closure $type): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns, $type) {
                foreach ($columns as $column => $default) {
                    $definition = $type($table, $column);

                    // change() keeps only what is declared again here.
                    if ($default !== null) {
                        $definition->default($default);
                    }

                    $definition->change();
                }
            });
        }
    }
};
