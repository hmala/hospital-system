<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Surgery;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\HospitalSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurgeryDateTreeIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Department $department;

    private Doctor $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(HospitalSeeder::class);
        $this->seed(DepartmentSeeder::class);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->admin->assignRole('admin');

        $this->department = Department::where('type', 'surgery')->first() ?? Department::first();

        $doctorUser = User::factory()->create(['name' => 'جراح الاختبار', 'role' => 'doctor']);
        $doctorUser->assignRole('doctor');

        $this->doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'department_id' => $this->department->id,
            'phone' => '07700000001',
            'license_number' => 'LIC-001',
            'specialization' => 'General Surgery',
            'qualification' => 'MBBS',
            'type' => 'specialist',
        ]);
    }

    private function makeSurgery(array $overrides = [], string $patientName = 'مريض افتراضي', string $phone = '07711111111'): Surgery
    {
        $patientUser = User::factory()->create([
            'name' => $patientName,
            'phone' => $phone,
            'role' => 'patient',
        ]);

        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'gender' => 'male',
        ]);

        return Surgery::create(array_merge([
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'استئصال الزائدة',
            'scheduled_date' => now()->format('Y-m-d'),
            'scheduled_time' => '10:00:00',
            'status' => 'scheduled',
        ], $overrides));
    }

    public function test_index_renders_date_tree_and_pinned_active_now_node_with_previous_days_inpatients(): void
    {
        $threeDaysAgo = now()->subDays(3)->format('Y-m-d');
        $today = now()->format('Y-m-d');

        $this->makeSurgery([
            'scheduled_date' => $threeDaysAgo,
            'status' => 'completed',
            'discharged_at' => null,
        ], 'مريض راقد قديم');

        $this->makeSurgery([
            'scheduled_date' => $today,
            'status' => 'scheduled',
        ], 'مريض اليوم');

        $this->makeSurgery([
            'scheduled_date' => $today,
            'status' => 'completed',
            'discharged_at' => now(),
        ], 'مريض مخرج');

        $response = $this->actingAs($this->admin)->get(route('surgeries.index'));

        $response->assertOk();
        $response->assertSee('النشطة والنزلاء حالياً');
        $response->assertSee('مريض راقد قديم');
        $response->assertSee('مريض اليوم');
        $response->assertDontSee('مريض مخرج');
        $response->assertSee('data-tree-date="'.$threeDaysAgo.'"', false);
        $response->assertSee('data-tree-date="'.$today.'"', false);
    }

    public function test_ajax_date_selection_and_status_filter_work_accurately(): void
    {
        $targetDate = '2026-10-15';
        $otherDate = '2026-10-16';

        $this->makeSurgery([
            'scheduled_date' => $targetDate,
            'status' => 'scheduled',
        ], 'حجز يوم 15');

        $this->makeSurgery([
            'scheduled_date' => $targetDate,
            'status' => 'cancelled',
        ], 'ملغاة يوم 15');

        $this->makeSurgery([
            'scheduled_date' => $otherDate,
            'status' => 'scheduled',
        ], 'حجز يوم 16');

        $ajaxResponse = $this->actingAs($this->admin)
            ->getJson(route('surgeries.index', ['date' => $targetDate, 'ajax' => 1]));

        $ajaxResponse->assertOk()
            ->assertJsonStructure(['html', 'total', 'summaryLabel', 'activeNowCount'])
            ->assertJsonPath('total', 2);

        $html = $ajaxResponse->json('html');
        $this->assertStringContainsString('حجز يوم 15', $html);
        $this->assertStringContainsString('ملغاة يوم 15', $html);
        $this->assertStringNotContainsString('حجز يوم 16', $html);

        $filteredResponse = $this->actingAs($this->admin)
            ->getJson(route('surgeries.index', ['date' => $targetDate, 'status' => 'cancelled', 'ajax' => 1]));

        $filteredResponse->assertOk()->assertJsonPath('total', 1);
        $filteredHtml = $filteredResponse->json('html');
        $this->assertStringContainsString('ملغاة يوم 15', $filteredHtml);
        $this->assertStringNotContainsString('حجز يوم 15', $filteredHtml);
    }

    public function test_search_matches_phone_external_surgeon_and_id(): void
    {
        $surgery = $this->makeSurgery([
            'doctor_id' => null,
            'surgeon_name' => 'د. خارجي نادر',
            'status' => 'scheduled',
        ], 'سالم علي', '07899887766');

        $this->makeSurgery(['status' => 'scheduled'], 'مريض آخر', '07700009999');

        $byPhone = $this->actingAs($this->admin)
            ->getJson(route('surgeries.index', ['search' => '07899887766', 'ajax' => 1]));
        $byPhone->assertOk()->assertJsonPath('total', 1);
        $this->assertStringContainsString('سالم علي', $byPhone->json('html'));

        $bySurgeon = $this->actingAs($this->admin)
            ->getJson(route('surgeries.index', ['search' => 'خارجي نادر', 'ajax' => 1]));
        $bySurgeon->assertOk()->assertJsonPath('total', 1);

        $byId = $this->actingAs($this->admin)
            ->getJson(route('surgeries.index', ['search' => '#'.$surgery->id, 'ajax' => 1]));
        $byId->assertOk()->assertJsonPath('total', 1);
    }

    public function test_or_store_modal_only_renders_for_assigned_operation_custodian(): void
    {
        $orLocation = Location::create([
            'name' => 'مخزن صالات العمليات',
            'type' => 'sub',
        ]);

        $nonCustodian = User::factory()->create(['role' => 'admin']);
        $nonCustodian->assignRole('admin');

        $this->actingAs($nonCustodian)
            ->get(route('surgeries.index'))
            ->assertOk()
            ->assertDontSee('id="orStoreModal"', false);

        $custodian = User::factory()->create([
            'role' => 'admin',
            'location_id' => $orLocation->id,
        ]);
        $custodian->assignRole('admin');

        $this->actingAs($custodian)
            ->get(route('surgeries.index'))
            ->assertOk()
            ->assertSee('id="orStoreModal"', false)
            ->assertSee('مخزن وعُهدة العمليات');
    }

    public function test_daily_staff_report_renders_staff_columns_morning_evening_anesthesia_and_external_highlight(): void
    {
        $reportDate = '2026-11-26';

        $anesthMorningUser = User::factory()->create(['name' => 'عمار حامد', 'role' => 'doctor']);
        $anesthMorning = Doctor::create([
            'user_id' => $anesthMorningUser->id,
            'department_id' => $this->department->id,
            'phone' => '07700000002',
            'license_number' => 'LIC-002',
            'specialization' => 'Anesthesia',
            'qualification' => 'MBBS',
            'type' => 'specialist',
        ]);

        $anesthEveningUser = User::factory()->create(['name' => 'وسام عدنان', 'role' => 'doctor']);
        $anesthEvening = Doctor::create([
            'user_id' => $anesthEveningUser->id,
            'department_id' => $this->department->id,
            'phone' => '07700000003',
            'license_number' => 'LIC-003',
            'specialization' => 'Anesthesia',
            'qualification' => 'MBBS',
            'type' => 'specialist',
        ]);

        $this->makeSurgery([
            'scheduled_date' => $reportDate,
            'scheduled_time' => '09:30:00',
            'anesthesiologist_id' => $anesthMorning->id,
            'surgical_assistant_name' => 'مساعد جراح خارجي',
            'anesthesia_assistant_name' => 'زينب',
            'theater_attendant_name' => 'منير',
            'status' => 'completed',
        ], 'مريض صباحي');

        $this->makeSurgery([
            'scheduled_date' => $reportDate,
            'scheduled_time' => '16:00:00',
            'anesthesiologist_id' => $anesthEvening->id,
            'surgical_assistant_name' => 'علي',
            'anesthesia_type' => 'local',
            'anesthesia_assistant_name' => null,
            'theater_attendant_name' => 'عمر',
            'status' => 'completed',
        ], 'مريض مسائي');

        $this->makeSurgery([
            'scheduled_date' => $reportDate,
            'status' => 'cancelled',
        ], 'عملية ملغاة');

        $response = $this->actingAs($this->admin)
            ->get(route('surgeries.daily-staff-report', ['date' => $reportDate]));

        $response->assertOk();
        $response->assertSee('التقرير اليومي لعمل كادر قسم العمليات في صالات العمليات');
        $response->assertSee('د عمار حامد');
        $response->assertSee('د وسام عدنان');
        $response->assertSee('report-external-assistant');
        $response->assertSee('مساعد جراح خارجي');
        $response->assertSee('موضعي');
        $response->assertSee('منير');
        $response->assertSee('مجموع العمليات الجراحية في قسم العمليات ( 2 عملية )');
    }
}
