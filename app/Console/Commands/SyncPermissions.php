<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class SyncPermissions extends Command
{
    protected $signature = 'access:sync-permissions';

    protected $description = 'Synchronize web permissions with access configuration';

    public function handle(PermissionRegistrar $registrar): int
    {
        $names = array_keys(config('access.permissions'));
        $renames = config('access.permission_renames', []);
        if ($names === []) {
            $this->error('Список прав пуст: синхронизация отменена.');

            return self::FAILURE;
        }
        foreach ($renames as $old => $new) {
            if (! is_string($old) || ! is_string($new) || $old === $new || in_array($old, $names, true) || ! in_array($new, $names, true)) {
                $this->error('Некорректное переименование права: старое имя должно отсутствовать в списке, а новое — присутствовать.');

                return self::FAILURE;
            }
        }

        $registrar->forgetCachedPermissions();
        try {
            $changes = DB::transaction(function () use ($names, $renames, $registrar): array {
                $changes = ['created' => [], 'removed' => [], 'renamed' => []];
                foreach ($renames as $old => $new) {
                    $source = Permission::query()->where('guard_name', 'web')->where('name', $old)->first();
                    if (! $source) {
                        continue;
                    }
                    $target = Permission::query()->where('guard_name', 'web')->where('name', $new)->first();
                    if ($target) {
                        $this->mergeAssignments($source, $target, $registrar);
                        $source->delete();
                    } else {
                        $source->update(['name' => $new]);
                    }
                    $changes['renamed'][$old] = $new;
                }
                foreach ($names as $name) {
                    $permission = Permission::findOrCreate($name, 'web');
                    if ($permission->wasRecentlyCreated) {
                        $changes['created'][] = $name;
                    }
                }
                $obsolete = Permission::query()->where('guard_name', 'web')->whereNotIn('name', $names)->get();
                foreach ($obsolete as $permission) {
                    $changes['removed'][] = $permission->name;
                    $permission->delete();
                }
                activity('access')->withProperties($changes)->log('permissions.synchronized');

                return $changes;
            });
        } finally {
            $registrar->forgetCachedPermissions();
        }

        $this->info('Синхронизация прав завершена. Добавлено: '.count($changes['created']).', удалено: '.count($changes['removed']).', переименовано: '.count($changes['renamed']).'.');

        return self::SUCCESS;
    }

    private function mergeAssignments(Permission $source, Permission $target, PermissionRegistrar $registrar): void
    {
        foreach (['model_has_permissions', 'role_has_permissions'] as $table) {
            $tableName = config('permission.table_names.'.$table);
            $rows = DB::table($tableName)->where($registrar->pivotPermission, $source->getKey())->get();
            foreach ($rows as $row) {
                $attributes = (array) $row;
                $attributes[$registrar->pivotPermission] = $target->getKey();
                DB::table($tableName)->insertOrIgnore($attributes);
            }
        }
    }
}
