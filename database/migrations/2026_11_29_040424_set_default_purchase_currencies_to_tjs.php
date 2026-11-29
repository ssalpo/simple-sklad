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
            $table->string('supplier_currency', 3)->default('TJS')->change();
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('purchase_currency', 3)->nullable()->default('TJS')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('supplier_currency', 3)->default('USD')->change();
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('purchase_currency', 3)->nullable()->default('USD')->change();
        });
    }
};
