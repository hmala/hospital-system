<?php

use App\Http\Controllers\RoleManagementController;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        RoleManagementController::ensureStatisticsPermissionsExist();

        $role = Role::firstOrCreate(['name' => 'statistics_staff', 'guard_name' => 'web']);
        $role->syncPermissions(RoleManagementController::getStatisticsPermissionsList());

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        // عدم حذف الدور حفاظاً على المستخدمين المرتبطين به
    }
};
