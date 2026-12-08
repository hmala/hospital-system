<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\HospitalExtraService;
use App\Models\Patient;
use App\Models\Surgery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SurgeryExtraServicePediatricianTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;

    protected Department $pediatricsDept;

    protected Doctor $surgeon;

    protected Doctor $pediatrician;

    protected Patient $patient;

    protected Surgery $surgery;

    protected HospitalExtraService $pedService;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'view surgeries', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'edit surgeries', 'guard_name' => 'web']);

        $hospital = Hospital::create([
            'name' => 'مستشفى الفرات الأهلي',
            'owner_name' => 'د. صاحب المستشفى',
            'license_number' => 'LIC-001',
            'phone' => '07700000000',
            'email' => 'info@hospital.com',
            'address' => 'بغداد',
        ]);

        $surgeryDept = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '201',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'SURG01',
        ]);

        $this->pediatricsDept = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'عيادة الأطفال',
            'type' => 'clinic',
            'room_number' => '105',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'PED01',
        ]);

        $this->staff = User::factory()->create(['name' => 'موظف العمليات']);
        $this->staff->givePermissionTo(['view surgeries', 'edit surgeries']);

        $surgeonUser = User::factory()->create(['name' => 'د. جراح']);
        $this->surgeon = Doctor::create([
            'user_id' => $surgeonUser->id,
            'department_id' => $surgeryDept->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'بورد',
            'license_number' => 'DOC-S-'.uniqid(),
            'consultation_fee' => 25000,
            'type' => 'surgeon',
            'is_active' => true,
        ]);

        $pedUser = User::factory()->create(['name' => 'د. حيدر عبد الأمير']);
        $this->pediatrician = Doctor::create([
            'user_id' => $pedUser->id,
            'department_id' => $this->pediatricsDept->id,
            'specialization' => 'اطفال',
            'qualification' => 'بورد أطفال',
            'license_number' => 'DOC-PED-'.uniqid(),
            'consultation_fee' => 25000,
            'type' => 'consultant',
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'مريضة ولادة']);
        $this->patient = Patient::create(['user_id' => $patientUser->id]);

        $this->surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->surgeon->id,
            'department_id' => $surgeryDept->id,
            'surgery_type' => 'ولادة قيصرية',
            'surgery_fee' => 500000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        $this->pedService = HospitalExtraService::create([
            'name' => 'طبيب اطفال',
            'department' => 'general',
            'category' => 'medical',
            'default_price' => 25000,
            'available_in_surgery' => true,
            'is_active' => true,
        ]);
    }

    public function test_surgery_show_includes_pediatricians_and_requires_selection_for_pediatric_service(): void
    {
        $showResp = $this->actingAs($this->staff)->get(route('surgeries.show', $this->surgery));
        $showResp->assertStatus(200);
        $showResp->assertSee('id="surgery_extra_service_pediatrician"', false);
        $showResp->assertSee('د. حيدر عبد الأمير');

        $missingResp = $this->actingAs($this->staff)->post(route('surgeries.extra-services.add', $this->surgery), [
            'service_id' => $this->pedService->id,
            'quantity' => 1,
        ]);
        $missingResp->assertSessionHas('error');
        $this->assertEquals(0, $this->surgery->extraServices()->count());

        $okResp = $this->actingAs($this->staff)->post(route('surgeries.extra-services.add', $this->surgery), [
            'service_id' => $this->pedService->id,
            'pediatrician_doctor_id' => $this->pediatrician->id,
            'quantity' => 1,
        ]);
        $okResp->assertSessionHas('success');

        $saved = $this->surgery->extraServices()->first();
        $this->assertNotNull($saved);
        $this->assertSame('طبيب اطفال (د. حيدر عبد الأمير)', $saved->name);
    }
}
