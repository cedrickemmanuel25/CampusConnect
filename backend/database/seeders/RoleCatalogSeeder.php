<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Synchronise le catalogue de référence (config/campus.php) vers roles / permissions /
 * role_permissions. Idempotent. Il s'agit de données de référence techniques issues du cahier
 * (§7.4, §7.5, §7.7), et non de données métier.
 */
class RoleCatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (config('campus.permissions') as $code => [$description]) {
                Permission::query()->updateOrCreate(['code' => $code], ['description' => $description]);
            }
            foreach (config('campus.roles') as $code => $role) {
                Role::query()->updateOrCreate(['code' => $code], ['label' => $role['label'], 'scope' => $role['scope']]);
            }

            $roles = Role::query()->pluck('id', 'code');
            $permissions = Permission::query()->pluck('id', 'code');
            foreach (config('campus.role_permissions') as $roleCode => $codes) {
                $wanted = collect($codes)->map(fn (string $c) => $permissions[$c] ?? throw new \LogicException("Permission inconnue : {$c}"));
                RolePermission::query()->where('role_id', $roles[$roleCode])->whereNotIn('permission_id', $wanted)->delete();
                foreach ($wanted as $permissionId) {
                    RolePermission::query()->firstOrCreate(['role_id' => $roles[$roleCode], 'permission_id' => $permissionId]);
                }
            }
        });
    }
}
