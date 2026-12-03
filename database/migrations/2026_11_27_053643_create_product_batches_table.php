<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('number', 60)->unique();
            $table->string('manufacturer_number', 100)->nullable();
            $table->date('received_at');
            $table->date('manufactured_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->decimal('stock_quantity', 14, 3)->default(0);
            $table->decimal('purchase_unit_cost', 14, 2);
            $table->string('purchase_currency', 3);
            $table->decimal('exchange_rate', 14, 4);
            $table->decimal('unit_cost', 14, 2);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'expires_at', 'received_at']);
            $table->index(['expires_at', 'stock_quantity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_batches');
    }
};
