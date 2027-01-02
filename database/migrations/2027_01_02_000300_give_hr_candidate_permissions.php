<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Candidates now have a menu item under KeyPeople. Roles that run HR (KeyPeople + edit employees)
 * get the candidate permissions so the page works for them. Only adds; takes nothing away.
 */
return new class extends Migration
{
    public function up(): void
    {
        $names = ['candidate-view', 'candidate-create', 'candidate-edit', 'candidate-approval', 'candidate-joining-form-edit'];
        $perms = collect($names)->map(fn ($n) => Permission::findOrCreate($n, 'web'));
        foreach (Role::where('guard_name', 'web')->get() as $role) {
            if ($role->hasPermissionTo('module-keypeople') && $role->hasPermissionTo('user-edit')) {
                $role->givePermissionTo($perms->all());
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Permissions stay: they may have been given by hand too.
    }
};
