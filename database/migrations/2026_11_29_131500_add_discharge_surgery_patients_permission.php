<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // إنشاء صلاحية براءة الذمة والتخريج النهائي لمرضى العمليات
        $perm = Permission::firstOrCreate(['name' => 'discharge surgery patients']);

        // منحها تلقائياً للأدوار الإدارية والكاشير والمحاسبة
        $roles = Role::whereIn('name', [
            'admin',
            'admin-hsop',
            'hospital_admin',
            'super_admin',
            'cashier',
            'accountant',
            'chief_accountant',
        ])->get();

        foreach ($roles as $role) {
            if (!$role->hasPermissionTo($perm)) {
                $role->givePermissionTo($perm);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $perm = Permission::where('name', 'discharge surgery patients')->first();
        if ($perm) {
            $perm->delete();
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
