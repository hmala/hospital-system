<?php

use App\Models\Location;
use App\Models\LocationCustodianHistory;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        try {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            $emergencyPerm = Permission::firstOrCreate(['name' => 'manage emergency store', 'guard_name' => 'web']);
            $labPerm = Permission::firstOrCreate(['name' => 'manage lab store', 'guard_name' => 'web']);

            $emergencyRoles = ['emergency_staff', 'nurse', 'head_nurse', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin'];
            foreach ($emergencyRoles as $roleName) {
                $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if ($role && ! $role->hasPermissionTo($emergencyPerm)) {
                    $role->givePermissionTo($emergencyPerm);
                }
            }

            $labRoles = ['lab_staff', 'lab_technician', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin'];
            foreach ($labRoles as $roleName) {
                $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if ($role && ! $role->hasPermissionTo($labPerm)) {
                    $role->givePermissionTo($labPerm);
                }
            }

            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        } catch (\Throwable $e) {
            // تجاهل في حال التشغيل الجزئي
        }

        try {
            if (Schema::hasTable('locations')) {
                $this->provisionStoreLocation(
                    code: 'emergency',
                    defaultName: 'مخزن وعُهدة قسم الطوارئ',
                    keywords: ['طوارئ', 'طوارى', 'emergency', 'ER'],
                    roleNames: ['emergency_staff', 'nurse', 'head_nurse']
                );

                $this->provisionStoreLocation(
                    code: 'lab',
                    defaultName: 'مخزن وعُهدة قسم المختبر',
                    keywords: ['مختبر', 'تحاليل', 'lab'],
                    roleNames: ['lab_staff', 'lab_technician']
                );
            }
        } catch (\Throwable $e) {
            // تجاهل أي خطأ عابر في حال التشغيل الجزئي
        }
    }

    protected function provisionStoreLocation(string $code, string $defaultName, array $keywords, array $roleNames): void
    {
        $hasCode = Schema::hasColumn('locations', 'code');
        $location = $hasCode ? Location::where('code', $code)->where('type', 'sub')->first() : null;

        if (! $location) {
            $location = Location::where('type', 'sub')
                ->where(function ($q) use ($keywords) {
                    foreach ($keywords as $idx => $kw) {
                        if ($idx === 0) {
                            $q->where('name', 'like', "%{$kw}%");
                        } else {
                            $q->orWhere('name', 'like', "%{$kw}%");
                        }
                    }
                })
                ->orderBy('id')
                ->first();
        }

        if (! $location) {
            $payload = [
                'name' => $defaultName,
                'type' => 'sub',
            ];
            if ($hasCode) {
                $payload['code'] = $code;
            }
            $location = Location::create($payload);
        } elseif ($hasCode && empty($location->code)) {
            $location->update(['code' => $code]);
        }

        if (! $location->custodian_id) {
            $staff = User::where(function ($q) use ($roleNames) {
                $q->whereHas('roles', fn ($rq) => $rq->whereIn('name', $roleNames))
                    ->orWhereIn('role', $roleNames);
            })
                ->where('is_active', true)
                ->first();

            if ($staff) {
                $location->update(['custodian_id' => $staff->id]);

                LocationCustodianHistory::create([
                    'location_id' => $location->id,
                    'user_id' => $staff->id,
                    'assigned_by' => $staff->id,
                    'assigned_at' => now(),
                    'notes' => "تكليف نظامي أولي: ({$staff->name}) مسؤولاً عن عهدة ({$location->name})",
                ]);
            }
        }
    }

    public function down(): void
    {
        try {
            foreach (['manage emergency store', 'manage lab store'] as $permName) {
                $perm = Permission::where('name', $permName)->where('guard_name', 'web')->first();
                if ($perm) {
                    $perm->delete();
                }
            }
            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        } catch (\Throwable $e) {
            //
        }
    }
};
