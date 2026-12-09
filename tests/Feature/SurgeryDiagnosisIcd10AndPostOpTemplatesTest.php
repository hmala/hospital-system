<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\ICD10Code;
use App\Models\OperativeReportTemplate;
use App\Models\Patient;
use App\Models\Surgery;
use App\Models\SurgeryTabPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SurgeryDiagnosisIcd10AndPostOpTemplatesTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;

    protected Surgery $surgery;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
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

        $dept = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '201',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'SURG01',
        ]);

        $this->staff = User::factory()->create(['name' => 'مدير العمليات']);
        $this->staff->assignRole('admin');
        $this->staff->givePermissionTo(['view surgeries', 'edit surgeries']);

        $surgeonUser = User::factory()->create(['name' => 'د. جراح']);
        $doctor = Doctor::create([
            'user_id' => $surgeonUser->id,
            'department_id' => $dept->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'بورد',
            'license_number' => 'DOC-ICD-'.uniqid(),
            'consultation_fee' => 25000,
            'type' => 'surgeon',
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'مريض اختبار']);
        $patient = Patient::create(['user_id' => $patientUser->id]);

        $this->surgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $dept->id,
            'surgery_type' => 'عملية تجريبية',
            'surgery_fee' => 500000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        OperativeReportTemplate::create([
            'title_en' => 'Laparoscopic Cholecystectomy',
            'title_ar' => 'استئصال المرارة بالناظور',
            'category' => 'الجراحة العامة',
            'body' => '- Under GA/ETT\n- Gallbladder excised cleanly.',
            'is_active' => true,
        ]);

        ICD10Code::create([
            'code' => 'K80.2',
            'description' => 'Calculus of gallbladder without cholecystitis',
            'description_ar' => 'حصوة المرارة بدون التهاب',
            'category' => 'Digestive',
        ]);

        SurgeryTabPermission::query()->firstOrCreate(
            ['role_name' => 'admin', 'tab_key' => 'detail_diagnosis'],
            ['access_level' => SurgeryTabPermission::ACCESS_WRITE]
        );
    }

    public function test_surgery_show_places_icd10_on_diagnosis_and_templates_on_post_op_notes(): void
    {
        $resp = $this->actingAs($this->staff)->get(route('surgeries.show', $this->surgery));

        $resp->assertStatus(200);
        $resp->assertSee('id="surgeryIcd10Search"', false);
        $resp->assertSee('icd10-autocomplete-dropdown', false);
        $resp->assertSee('id="postOpTemplateSearch"', false);
        $resp->assertDontSee('id="diagTemplateSearch"', false);

        $initialIcdResp = $this->actingAs($this->staff)->getJson(route('doctor.icd10.search', ['initial' => 1]));
        $initialIcdResp->assertStatus(200);
        $initialIcdResp->assertJsonFragment(['code' => 'K80.2']);

        $icdResp = $this->actingAs($this->staff)->getJson(route('doctor.icd10.search', ['q' => 'K80']));
        $icdResp->assertStatus(200);
        $icdResp->assertJsonFragment(['code' => 'K80.2']);

        $saveResp = $this->actingAs($this->staff)->patch(route('surgeries.updateDetails', $this->surgery), [
            'tab' => 'detail_diagnosis',
            'diagnosis' => '[K80.2] حصوة المرارة بدون التهاب',
            'post_op_notes' => "- Under GA/ETT\n- Gallbladder excised cleanly.",
        ]);
        $saveResp->assertRedirect();

        $this->surgery->refresh();
        $this->assertSame('[K80.2] حصوة المرارة بدون التهاب', $this->surgery->diagnosis);
        $this->assertStringContainsString('Gallbladder excised cleanly.', (string) $this->surgery->post_op_notes);
    }
}
