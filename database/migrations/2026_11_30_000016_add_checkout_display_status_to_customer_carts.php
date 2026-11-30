<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_carts', function (Blueprint $table): void {
            $table->timestamp('cashier_scanned_at')->nullable();
            $table->timestamp('receipt_printed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_carts', function (Blueprint $table): void {
            $table->dropColumn(['cashier_scanned_at', 'receipt_printed_at']);
        });
    }
};
