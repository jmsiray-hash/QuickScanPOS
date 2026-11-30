<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_cart_items', function (Blueprint $table): void {
            $table->decimal('promo_price', 10, 2)->nullable();
            $table->string('discount_type', 30)->nullable();
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->decimal('tax_amount', 10, 2)->default(0);
            $table->decimal('line_total', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_cart_items', function (Blueprint $table): void {
            $table->dropColumn([
                'promo_price',
                'discount_type',
                'discount_percent',
                'discount_amount',
                'tax_amount',
                'line_total',
            ]);
        });
    }
};
