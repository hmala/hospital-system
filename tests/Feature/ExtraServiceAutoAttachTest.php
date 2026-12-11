<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\HospitalExtraService;
use App\Models\Patient;
use App\Models\Surgery;
use App\Models\SurgicalOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExtraServiceAutoAttachTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_admin_can_configure_auto_attach_all_and_per_operation_services(): void
    {
        $user = $this->createAdminUser();
        $deliveryOp = SurgicalOperation::create(['name' => 'القيصرية الاولى', 'category' => 'النسائيه والتوليد', 'fee' => 500000, 'is_active' => true]);
        $otherOp = SurgicalOperation::create(['name' => 'استئصال الزائدة', 'category' => 'الجراحة العامة', 'fee' => 300000, 'is_active' => true]);

        // 1. Service for ALL operations
        $this->actingAs($user)->post(route('admin.extra-services.store'), [
            'name' => 'تخطيط قلب',
            'department' => 'general',
            'category' => 'medical',
            'default_price' => 15000,
            'is_active' => 1,
            'auto_attach_all' => 1,
        ])->assertRedirect();

        // 2. Service ONLY for delivery operation
        $this->actingAs($user)->post(route('admin.extra-services.store'), [
            'name' => 'إنعاش طفل',
            'department' => 'general',
            'category' => 'care',
            'default_price' => 50000,
            'is_active' => 1,
            'auto_attach_all' => 0,
            'auto_attach_operation_ids' => [$deliveryOp->id],
        ])->assertRedirect();

        $resuscitation = HospitalExtraService::where('name', 'إنعاش طفل')->firstOrFail();
        $this->assertFalse($resuscitation->auto_attach_all);
        $this->assertTrue($resuscitation->autoAttachOperations()->where('surgical_operations.id', $deliveryOp->id)->exists());

        // Create minimal patient, dept, doctor
        $hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات',
            'owner_name' => 'الإدارة',
            'phone' => '07700000000',
            'address' => 'بغداد',
            'license_number' => 'HOSP-AUTO-SRV',
        ]);
        $dept = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'العمليات',
            'type' => 'surgery',
            'room_number' => 'OR-1',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'OR01',
            'is_active' => true,
        ]);
        $docUser = User::factory()->create();
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $dept->id,
            'hospital_id' => $hospital->id,
            'specialization' => 'نسائية',
            'qualification' => 'بورد',
            'license_number' => 'DOC-AUTO-1',
            'type' => 'surgeon',
            'is_active' => true,
        ]);
        $patientUser = User::factory()->create(['name' => 'مريضة اختبار']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'national_id' => '9988776655',
            'insurance_type' => 'none',
        ]);

        // Delivery surgery gets BOTH تخطيط قلب + إنعاش طفل
        $deliverySurgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $dept->id,
            'surgical_operation_id' => $deliveryOp->id,
            'surgery_type' => $deliveryOp->name,
            'scheduled_date' => now()->format('Y-m-d'),
            'scheduled_time' => '10:00',
            'status' => 'scheduled',
        ]);
        $deliverySurgery->attachDefaultExtraServices();

        $this->assertTrue($deliverySurgery->extraServices()->where('name', 'تخطيط قلب')->exists());
        $this->assertTrue($deliverySurgery->extraServices()->where('name', 'إنعاش طفل')->exists());

        // Non-delivery surgery gets ONLY تخطيط قلب
        $otherSurgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $dept->id,
            'surgical_operation_id' => $otherOp->id,
            'surgery_type' => $otherOp->name,
            'scheduled_date' => now()->format('Y-m-d'),
            'scheduled_time' => '11:00',
            'status' => 'scheduled',
        ]);
        $otherSurgery->attachDefaultExtraServices();

        $this->assertTrue($otherSurgery->extraServices()->where('name', 'تخطيط قلب')->exists());
        $this->assertFalse($otherSurgery->extraServices()->where('name', 'إنعاش طفل')->exists());

        $this->actingAs($user)->get(route('admin.extra-services.index'))
            ->assertOk()
            ->assertSee('تلقائي: كل العمليات')
            ->assertSee('تلقائي: 1 عملية');
    }
}
