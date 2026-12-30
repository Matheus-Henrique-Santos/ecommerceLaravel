<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The panel refuses a refund under R$ 0,01 and RegisterRefund adds each one to the total, but
     * only along that path: a fix by hand or a future path that skips it could record an entry of
     * zero or less (one more line on the customer's page with no money behind it) or leave the
     * running total negative, and the amount still due would be counted from it. "unsigned" is not
     * enforced by PostgreSQL, so the database checks both.
     *
     * No upper bound on payments.refunded_cents: a boleto paid above its value is refunded by what
     * was received, which can exceed amount_cents.
     *
     * Only on PostgreSQL (production and CI): SQLite cannot add a CHECK to an existing table.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_refunded_cents_check CHECK (refunded_cents > 0)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_refunded_cents_check CHECK (refunded_cents IS NULL OR refunded_cents >= 0)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_refunded_cents_check');
        DB::statement('ALTER TABLE payment_refunds DROP CONSTRAINT IF EXISTS payment_refunds_refunded_cents_check');
    }
};
