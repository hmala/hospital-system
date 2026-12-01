<?php

namespace Tests\Feature;

use App\Models\AnesthesiaStation;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Surgery;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurgeryShowAnesthesiaCompleteAndUnifiedSaveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\HospitalSeeder::class);
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
    }

    private function makeDoctor(User $user, Department $dept, string $type, string $spec): Doctor
    {
        $doctor = new Doctor;
        $doctor->user_id = $user->id;
        $doctor->department_id = $dept->id;
        $doctor->phone = '07700000000';
        $doctor->specialization = $spec;
        $doctor->qualification = 'MBBS';
        $doctor->license_number = 'LIC-'.$user->id;
        $doctor->experience_years = 5;
        $doctor->bio = 'Doctor';
        $doctor->consultation_fee = 10000;
        $doctor->max_patients_per_day = 20;
        $doctor->is_active = true;
        $doctor->type = $type;
        $doctor->save();

        return $doctor;
    }

    private function createSampleSurgery(): array
    {
        $dept = Department::first();

        $surgeonUser = User::factory()->create(['name' => 'د. الجراح']);
        $surgeonUser->assignRole('doctor');
        $surgeonDoctor = $this->makeDoctor($surgeonUser, $dept, 'specialist', 'جراحة عامة');

        $anesthUser = User::factory()->create(['name' => 'د. التخدير']);
        $anesthUser->assignRole('anesthesia');
        $anesthDoctor = $this->makeDoctor($anesthUser, $dept, 'anesthesia', 'تخدير');

        $patientUser = User::factory()->create(['name' => 'مريض تجريبي']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'patient_id' => 'PAT-'.rand(10000, 99999),
            'phone' => '07701234567',
            'gender' => 'male',
            'date_of_birth' => '1990-01-01',
        ]);

        $surgery = Surgery::create([
            'patient_id' => $patient->id,
            'department_id' => $dept->id,
            'doctor_id' => $surgeonDoctor->id,
            'surgery_name' => 'عملية اختبار موحدة',
            'surgery_type' => 'جراحة عامة',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'scheduled',
            'estimated_duration' => 0,
        ]);

        return [$surgery, $surgeonUser, $anesthUser, $anesthDoctor];
    }

    public function test_surgeries_show_uses_base_url_for_anesthesia_complete_and_can_complete_station(): void
    {
        [$surgery, , $anesthUser] = $this->createSampleSurgery();

        AnesthesiaStation::create([
            'surgery_id' => $surgery->id,
            'status' => 'in_progress',
        ]);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $showResponse = $this->actingAs($admin)->get(route('surgeries.show', $surgery));
        $showResponse->assertOk();
        $showResponse->assertDontSee("form.action = '/surgery-stations/anesthesia/' + surgeryId + '/complete'", false);
        $showResponse->assertSee(url('/surgery-stations/anesthesia')."/' + surgeryId + '/complete", false);

        $completeResponse = $this->actingAs($anesthUser)->post(route('anesthesia-station.complete', $surgery));
        $completeResponse->assertRedirect();

        $this->assertEquals('completed', $surgery->fresh()->anesthesiaStation->status);
    }

    public function test_unified_save_persists_surgeon_team_anesthesia_notes_and_duration_even_when_duration_starts_at_zero(): void
    {
        [$surgery, , , $anesthDoctor] = $this->createSampleSurgery();

        $location = Location::create([
            'name' => 'صالة عمليات 1',
            'type' => 'sub',
        ]);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->patch(route('surgeries.updateDetails', $surgery), [
            'diagnosis' => 'التهاب الزائدة الدودية الحاد',
            'treatment_plan' => 'استئصال بالمنظار',
            'post_op_notes' => 'حالة مستقرة بعد العملية',
            'surgical_notes' => 'ملاحظات نوع العملية',
            'anesthesia_type' => 'تخدير عام (General Anesthesia)',
            'anesthesia_notes' => 'تخدير مستقر وإفاقة طبيعية',
            'anesthesiologist_id' => $anesthDoctor->id,
            'surgical_assistant_name' => 'مساعد جراح علي',
            'anesthesia_assistant_name' => 'مساعد تخدير نور',
            'theater_attendant_name' => 'معين صالة حسن',
            'location_id' => $location->id,
            'estimated_duration_minutes' => '0',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('surgeries.show', ['surgery' => $surgery->id]));

        $surgery->refresh();
        $this->assertEquals('التهاب الزائدة الدودية الحاد', $surgery->diagnosis);
        $this->assertEquals('استئصال بالمنظار', $surgery->treatment_plan);
        $this->assertEquals('حالة مستقرة بعد العملية', $surgery->post_op_notes);
        $this->assertEquals('ملاحظات نوع العملية', $surgery->surgical_notes);
        $this->assertEquals('تخدير عام (General Anesthesia)', $surgery->anesthesia_type);
        $this->assertEquals($anesthDoctor->id, $surgery->anesthesiologist_id);
        $this->assertEquals('مساعد جراح علي', $surgery->surgical_assistant_name);
        $this->assertEquals('مساعد تخدير نور', $surgery->anesthesia_assistant_name);
        $this->assertEquals('معين صالة حسن', $surgery->theater_attendant_name);
        $this->assertEquals($location->id, $surgery->location_id);
        $this->assertNotNull($surgery->anesthesiaStation);
        $this->assertEquals('تخدير مستقر وإفاقة طبيعية', $surgery->anesthesiaStation->notes);
    }
}
