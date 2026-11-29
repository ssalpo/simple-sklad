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
        Schema::table('orders', function (Blueprint $table): void {
            $table->decimal('refund_due', 14, 2)->default(0);
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->decimal('returned_quantity', 14, 3)->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('refund_due');
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('returned_quantity');
        });
    }
};
