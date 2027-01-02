<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * KeyEarn > Incentives > Team costing shows salaries and CTC, so only Admin and Super Admin get it.
 * Only adds; takes nothing away.
 */
return new class extends Migration
{
    public function up(): void
    {
        $perm = Permission::findOrCreate('team-costing-view', 'web');
        foreach (Role::where('guard_name', 'web')->whereIn('name', ['Admin', 'Superadmin'])->get() as $role) {
            $role->givePermissionTo($perm);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The permission stays: it may have been given by hand too.
    }
};
