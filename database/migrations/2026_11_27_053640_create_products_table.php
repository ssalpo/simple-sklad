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
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('sku')->unique();
            $table->string('barcode', 100)->nullable()->unique();
            $table->string('name');
            $table->string('unit', 20)->default('шт');
            $table->decimal('purchase_price_usd', 14, 2)->default(0);
            $table->decimal('sale_price', 14, 2)->default(0);
            $table->string('sale_currency', 3)->default('TJS');
            $table->boolean('tracks_expiry')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
