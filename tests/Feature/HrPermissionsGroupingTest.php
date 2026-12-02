<?php

namespace Tests\Feature;

use App\Http\Controllers\RoleManagementController;
use App\Models\HrEmployee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class HrPermissionsGroupingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function test_all_hr_permissions_exist_have_definitions_and_group_under_hr(): void
    {
        RoleManagementController::ensureHrPermissionsExist();

        $controller = new RoleManagementController;
        $definitions = RoleManagementController::getPermissionDefinitions();
        $hrPermissions = RoleManagementController::getHrPermissionsList();

        $this->assertCount(28, $hrPermissions);

        foreach ($hrPermissions as $permName) {
            $this->assertTrue(
                Permission::where('name', $permName)->exists(),
                "Permission [{$permName}] should exist in database."
            );
            $this->assertArrayHasKey(
                $permName,
                $definitions,
                "Permission [{$permName}] should have a definition in getPermissionDefinitions()."
            );
            $this->assertSame(
                'hr',
                $controller->permissionGroup($permName),
                "Permission [{$permName}] should be grouped under 'hr'."
            );
        }
    }

    public function test_roles_edit_displays_all_hr_permissions_under_hr_section(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole($adminRole);

        $role = Role::firstOrCreate(['name' => 'hr_manager', 'guard_name' => 'web']);

        $response = $this->actingAs($admin)->get(route('roles.edit', $role));

        $response->assertOk();
        $response->assertSee('الموارد البشرية والرواتب (HR)');
        $response->assertSee('manage hr allowances');
        $response->assertSee('link employee user');
        $response->assertSee('manage hr leaves');
    }

    public function test_hr_allowances_and_link_user_enforce_dedicated_permissions(): void
    {
        RoleManagementController::ensureHrPermissionsExist();

        $userWithEditOnly = User::factory()->create();
        $userWithEditOnly->givePermissionTo(['view hr', 'view employees', 'edit employees']);

        $employee = HrEmployee::create([
            'employee_code' => 'EMP-PERM-001',
            'full_name' => 'موظف اختبار الصلاحيات',
            'gender' => 'male',
            'phone' => '07700000001',
            'staff_type' => 'administrative',
            'job_title' => 'موظف إداري',
            'employment_type' => 'full_time',
            'hire_date' => now()->format('Y-m-d'),
            'basic_salary' => 500000,
            'status' => 'active',
        ]);

        // من لديه edit employees فقط لا يستطيع إدارة المخصصات أو ربط الحساب
        $this->actingAs($userWithEditOnly)
            ->post(route('hr.employees.allowances.store', $employee->id), [
                'title' => 'مخصص سكن',
                'amount' => 100000,
            ])
            ->assertForbidden();

        $targetUser = User::factory()->create();
        $this->actingAs($userWithEditOnly)
            ->post(route('hr.employees.link-user', $employee->id), [
                'user_id' => $targetUser->id,
            ])
            ->assertForbidden();

        // من لديه الصلاحيات المخصصة ينجح
        $userWithDedicated = User::factory()->create();
        $userWithDedicated->givePermissionTo(['view hr', 'manage hr allowances', 'link employee user']);

        $this->actingAs($userWithDedicated)
            ->post(route('hr.employees.allowances.store', $employee->id), [
                'title' => 'مخصص سكن',
                'amount' => 100000,
            ])
            ->assertRedirect();

        $this->actingAs($userWithDedicated)
            ->post(route('hr.employees.link-user', $employee->id), [
                'user_id' => $targetUser->id,
            ])
            ->assertRedirect();
    }
}
