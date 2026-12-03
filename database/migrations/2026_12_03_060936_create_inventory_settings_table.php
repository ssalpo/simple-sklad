<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('block_expired_sales')->default(true);
            $table->timestamps();
        });
        DB::table('inventory_settings')->insert(['id' => 1, 'block_expired_sales' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_settings');
    }
};
