<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each refund given back, with its amount, who recorded it and when. payments.refunded_cents
     * stays the running total (what the checks under the lock read), but alone it keeps only the
     * last date and the last admin: two partial refunds of an order returned in parts could not
     * be told apart. Bigint, like every other amount column.
     *
     * Refunds recorded before this become one entry each, with the total, the date and the admin
     * the payment kept. Those refunded before the amounts were recorded (refunded_cents null) get
     * none: their amount is unknown. down() and up() again merge the entries of a payment into one.
     */
    public function up(): void
    {
        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('refunded_cents');
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });

        DB::table('payment_refunds')->insertUsing(
            ['payment_id', 'refunded_cents', 'refunded_by', 'created_at'],
            DB::table('payments')
                ->select(['id', 'refunded_cents', 'refunded_by'])
                ->selectRaw('coalesce(refunded_at, updated_at, created_at)')
                ->where('refunded_cents', '>', 0)
                ->orderBy('id'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
    }
};
