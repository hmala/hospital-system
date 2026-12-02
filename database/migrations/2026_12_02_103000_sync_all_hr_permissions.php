<?php

use App\Http\Controllers\RoleManagementController;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $hrPermissions = RoleManagementController::getHrPermissionsList();

        foreach ($hrPermissions as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }

        // إسناد كافة صلاحيات الموارد البشرية لدوري admin و hr_manager
        foreach (['admin', 'super_admin'] as $adminRoleName) {
            $adminRole = Role::where('name', $adminRoleName)->where('guard_name', 'web')->first();
            if ($adminRole) {
                $adminRole->givePermissionTo($hrPermissions);
            }
        }

        $hrManagerRole = Role::where('name', 'hr_manager')->where('guard_name', 'web')->first();
        if ($hrManagerRole) {
            // نمنح مدير الموارد البشرية كل صلاحيات HR عدا صلاحيات مدير الإدارة العليا الحصرية
            $hrManagerPerms = array_values(array_diff($hrPermissions, [
                'approve hr action cancellation',
                'approve admin leaves',
            ]));
            $hrManagerRole->givePermissionTo($hrManagerPerms);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        // لا نحذف الصلاحيات عند التراجع للحفاظ على ربط الأدوار القائمة
    }
};
