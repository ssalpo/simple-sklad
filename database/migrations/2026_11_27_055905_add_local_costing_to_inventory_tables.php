<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('supplier_price', 14, 2)->default(0)->after('unit');
            $table->decimal('exchange_rate', 14, 4)->default(1)->after('supplier_price');
            $table->decimal('cost_price', 14, 2)->default(0)->after('exchange_rate');
            $table->dropColumn(['purchase_price_usd', 'sale_currency']);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->decimal('unit_cost', 14, 2)->default(0)->after('unit_price');
            $table->decimal('line_cost', 14, 2)->default(0)->after('line_total');
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->decimal('exchange_rate', 14, 4)->nullable()->after('unit_cost_usd');
            $table->decimal('unit_cost', 14, 2)->nullable()->after('exchange_rate');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropColumn(['exchange_rate', 'unit_cost']);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['unit_cost', 'line_cost']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('purchase_price_usd', 14, 2)->default(0);
            $table->string('sale_currency', 3)->default('TJS');
            $table->dropColumn(['supplier_price', 'exchange_rate', 'cost_price']);
        });
    }
};
