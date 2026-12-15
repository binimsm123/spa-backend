<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSIONS = [
        'admin.catalog.manage' => 'admin.banners.manage',
        'admin.notifications.manage' => 'admin.announcements.send',
    ];

    public function up(): void
    {
        $guard = User::PERMISSION_GUARD;
        $tables = config('permission.table_names');
        $column = config('permission.column_names.permission_pivot_key') ?? 'permission_id';

        DB::transaction(function () use ($guard, $tables, $column): void {
            foreach (self::PERMISSIONS as $previous => $name) {
                $permission = Permission::findOrCreate($name, $guard);
                $source = Permission::query()->where(['name' => $previous, 'guard_name' => $guard])->first();
                if (! $source) {
                    continue;
                }

                $roleKey = config('permission.column_names.role_pivot_key') ?? 'role_id';
                $modelKey = config('permission.column_names.model_morph_key');
                $queries = [
                    $tables['role_has_permissions'] => DB::table($tables['role_has_permissions'])->orderBy($roleKey),
                    $tables['model_has_permissions'] => DB::table($tables['model_has_permissions'])->orderBy($modelKey)->orderBy('model_type'),
                ];
                foreach ($queries as $table => $query) {
                    $query->where($column, $source->getKey())->chunk(500, function ($rows) use ($table, $column, $permission): void {
                        DB::table($table)->insertOrIgnore($rows->map(
                            fn ($row): array => array_replace((array) $row, [$column => $permission->getKey()]),
                        )->all());
                    });
                }
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('guard_name', User::PERMISSION_GUARD)
            ->whereIn('name', array_values(self::PERMISSIONS))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
