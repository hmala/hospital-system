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

        RoleManagementController::ensureStatisticsPermissionsExist();

        $allStatsPermissions = Permission::query()
            ->whereIn('name', RoleManagementController::getStatisticsPermissionsList())
            ->get();

        // إسناد كافة صلاحيات الإحصاء لمدير النظام وأي دور يملك صلاحية view statistics مسبقاً
        Role::query()->where('name', 'admin')->each(function (Role $role) use ($allStatsPermissions): void {
            $role->givePermissionTo($allStatsPermissions);
        });

        Role::query()
            ->whereHas('permissions', fn ($q) => $q->where('name', 'view statistics'))
            ->each(function (Role $role) use ($allStatsPermissions): void {
                $role->givePermissionTo($allStatsPermissions);
            });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        // عدم حذف الصلاحيات حفاظاً على إعدادات الأدوار
    }
};
