<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Payer CPF/CNPJ (digits only) for gateways that need it, what the
     * customer needs to pay a charge and until when it can be paid.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('customer_document', 14)->nullable()->after('customer_email');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->json('details')->nullable()->after('amount_cents');
            $table->timestamp('expires_at')->nullable()->after('details');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['details', 'expires_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('customer_document');
        });
    }
};
