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
        Schema::table('products', function (Blueprint $table) {
            $table->string('supplier_currency', 3)->default('USD');
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->renameColumn('unit_cost_usd', 'purchase_unit_cost');
            $table->string('purchase_currency', 3)->nullable()->default('USD');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn('purchase_currency');
            $table->renameColumn('purchase_unit_cost', 'unit_cost_usd');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('supplier_currency');
        });
    }
};
