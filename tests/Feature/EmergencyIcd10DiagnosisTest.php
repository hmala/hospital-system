<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Emergency;
use App\Models\Hospital;
use App\Models\ICD10Code;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmergencyIcd10DiagnosisTest extends TestCase
{
    use RefreshDatabase;

    protected Hospital $hospital;

    protected Department $department;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $this->hospital = Hospital::create([
            'name' => 'مستشفى الشفاء',
            'owner_name' => 'د. حسام',
            'phone' => '07700000000',
            'address' => 'بغداد',
            'license_number' => 'HOSP-LIC-'.uniqid(),
        ]);

        $this->department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'قسم الطوارئ',
            'type' => 'emergency',
            'room_number' => '101',
            'consultation_fee' => 15000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '20:00:00',
        ]);
    }

    public function test_emergency_update_medical_requires_and_saves_icd10_code(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $patientUser = User::factory()->create(['name' => 'أحمد علي']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'medical_number' => 'MED-ICD-'.rand(1000, 9999),
            'birth_date' => '1992-05-10',
            'gender' => 'male',
            'blood_group' => 'O+',
        ]);

        ICD10Code::create([
            'code' => 'J00',
            'description' => 'Acute nasopharyngitis',
            'description_ar' => 'التهاب البلعوم الأنفي الحاد',
            'category' => 'Respiratory',
        ]);

        $emergency = Emergency::create([
            'patient_id' => $patient->id,
            'priority' => 'urgent',
            'status' => 'in_progress',
            'emergency_type' => 'medical',
            'symptoms' => 'حمى وسعال',
            'admission_time' => now(),
            'is_active' => true,
        ]);

        // 1. Missing icd10_code is allowed (optional)
        $this->actingAs($admin)
            ->post(route('emergency.update-medical', $emergency), [
                'icd10_code' => '',
                'diagnosis' => 'تحت المراقبة',
            ])
            ->assertSessionHasNoErrors();

        // 2. 'other' without custom code is rejected
        $this->actingAs($admin)
            ->post(route('emergency.update-medical', $emergency), [
                'icd10_code' => 'other',
                'icd10_custom_code' => '',
                'diagnosis' => 'تشخيص مخصص',
            ])
            ->assertSessionHasErrors('icd10_custom_code');

        // 3. Save standard ICD-10 code
        $this->actingAs($admin)
            ->post(route('emergency.update-medical', $emergency), [
                'icd10_code' => 'J00',
                'diagnosis' => 'راحة وسوائل دافئة',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('emergencies', [
            'id' => $emergency->id,
            'icd10_code' => 'J00',
            'diagnosis' => 'راحة وسوائل دافئة',
        ]);

        // 4. Save custom ICD-10 code when 'other' selected
        $this->actingAs($admin)
            ->post(route('emergency.update-medical', $emergency), [
                'icd10_code' => 'other',
                'icd10_custom_code' => 'CUSTOM-99',
                'diagnosis' => 'تشخيص مخصص',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('emergencies', [
            'id' => $emergency->id,
            'icd10_code' => 'CUSTOM-99',
        ]);
    }

    public function test_emergency_show_and_medical_report_display_icd10_code(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $patientUser = User::factory()->create(['name' => 'سارة محمد']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'medical_number' => 'MED-ICD-'.rand(1000, 9999),
            'birth_date' => '1995-03-15',
            'gender' => 'female',
            'blood_group' => 'A+',
        ]);

        ICD10Code::create([
            'code' => 'K29.7',
            'description' => 'Gastritis, unspecified',
            'description_ar' => 'التهاب المعدة غير محدد',
            'category' => 'Digestive',
        ]);

        $emergency = Emergency::create([
            'patient_id' => $patient->id,
            'priority' => 'urgent',
            'status' => 'in_progress',
            'emergency_type' => 'medical',
            'symptoms' => 'ألم في المعدة',
            'diagnosis' => 'توصية بحمية غذائية',
            'icd10_code' => 'K29.7',
            'admission_time' => now(),
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('emergency.show', $emergency))
            ->assertOk()
            ->assertSee('emg_icd10_search')
            ->assertSee('K29.7')
            ->assertSee('التهاب المعدة غير محدد');

        $this->actingAs($admin)
            ->get(route('emergency.medical-report', $emergency))
            ->assertOk()
            ->assertSee('K29.7');
    }
}
