<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('activity_logs')->orderBy('id')->chunkById(500, function ($logs): void {
            foreach ($logs as $log) {
                DB::table('activity_log')->insert([
                    'log_name' => 'legacy-http',
                    'description' => $log->route_name ?? 'http.request',
                    'causer_type' => $log->user_id ? User::class : null,
                    'causer_id' => $log->user_id,
                    'properties' => json_encode(['user_name' => $log->user_name, 'method' => $log->method, 'route_name' => $log->route_name, 'path' => $log->path, 'status' => $log->status], JSON_THROW_ON_ERROR),
                    'created_at' => $log->created_at,
                    'updated_at' => $log->created_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('activity_log')->where('log_name', 'legacy-http')->delete();
    }
};
