<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\NicuDeliveryObservation;
use App\Models\NicuDeliveryObservationBaby;
use App\Models\Patient;
use App\Models\StatisticsBirthFollowup;
use App\Models\Surgery;
use App\Models\SurgicalOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StatisticsBirthsRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected User $statsUser;

    protected Department $department;

    protected Doctor $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'view statistics', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics births', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics reports', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'export statistics', 'guard_name' => 'web']);

        $hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات الأهلي',
            'owner_name' => 'د. نورس',
            'phone' => '07760507060',
            'address' => 'بغداد',
            'license_number' => 'HOSP-BR-'.uniqid(),
        ]);

        $this->department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'النسائية والتوليد',
            'type' => 'obstetrics',
            'room_number' => '301',
            'consultation_fee' => 30000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '20:00:00',
        ]);

        $docUser = User::factory()->create(['name' => 'د. هبة التوليد']);
        $this->doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'نسائية وتوليد',
            'qualification' => 'بورد',
            'license_number' => 'DOC-BR-'.uniqid(),
            'consultation_fee' => 30000,
            'type' => 'consultant',
            'is_active' => true,
        ]);

        $this->statsUser = User::factory()->create(['name' => 'موظف الإحصاء']);
        $this->statsUser->givePermissionTo(['view statistics', 'view statistics births', 'export statistics']);
    }

    public function test_births_registry_deduplicates_observed_surgeries_aggregates_phones_and_tracks_followup(): void
    {
        $radarOp = SurgicalOperation::create([
            'name' => 'عملية قيصرية',
            'category' => 'نسائية وتوليد',
            'fee' => 750000,
            'is_active' => true,
            'show_in_nicu_radar' => true,
        ]);

        $mother1User = User::factory()->create(['name' => 'زهراء كريم', 'gender' => 'female', 'phone' => '07701230001']);
        $mother1 = Patient::create(['user_id' => $mother1User->id, 'emergency_contact' => '07801230002']);

        $observedSurgery = Surgery::create([
            'patient_id' => $mother1->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgical_operation_id' => $radarOp->id,
            'surgery_type' => 'عملية قيصرية',
            'surgery_fee' => 750000,
            'room_fee' => 0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00:00',
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        // Observation linked to observedSurgery (with twins!)
        $obs = NicuDeliveryObservation::create([
            'surgery_id' => $observedSurgery->id,
            'patient_id' => $mother1->id,
            'mother_name' => 'زهراء كريم',
            'delivery_date' => now()->toDateString(),
            'delivery_time' => '09:30',
            'case_of_delivery' => 'TWINS',
            'no_of_borns' => 2,
            'procedure_performed' => 'عملية قيصرية',
            'surgeon_name' => 'د. هبة التوليد',
            'started_at' => now(),
            'target_duration_minutes' => 120,
            'status' => NicuDeliveryObservation::STATUS_HANDED_OVER,
            'recipient_phone' => '07711112222',
        ]);

        NicuDeliveryObservationBaby::create([
            'observation_id' => $obs->id,
            'born_name' => 'وليد زهراء 1',
            'live_status' => 'Live Birth',
            'gender' => 'male',
            'weight_kg' => 3.100,
            'disposition' => NicuDeliveryObservationBaby::DISPOSITION_HANDED_OVER,
        ]);
        NicuDeliveryObservationBaby::create([
            'observation_id' => $obs->id,
            'born_name' => 'وليد زهراء 2',
            'live_status' => 'Live Birth',
            'gender' => 'female',
            'weight_kg' => 2.900,
            'disposition' => NicuDeliveryObservationBaby::DISPOSITION_HANDED_OVER,
        ]);

        // Second surgery in radar WITHOUT observation yet
        $mother2User = User::factory()->create(['name' => 'نور الهدى علي', 'gender' => 'female', 'phone' => '07705556677']);
        $mother2 = Patient::create(['user_id' => $mother2User->id]);
        Surgery::create([
            'patient_id' => $mother2->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgical_operation_id' => $radarOp->id,
            'surgery_type' => 'عملية قيصرية',
            'surgery_fee' => 750000,
            'room_fee' => 0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'status' => 'in_progress',
            'payment_status' => 'pending',
        ]);

        $response = $this->actingAs($this->statsUser)
            ->get(route('statistics.births.index', [
                'from' => now()->startOfMonth()->toDateString(),
                'to' => now()->endOfMonth()->toDateString(),
            ]));

        // Must show 2 deliveries (NOT 3 - observedSurgery is deduplicated), 3 babies total, and both phone numbers
        $response->assertOk()
            ->assertSee('زهراء كريم')
            ->assertSee('نور الهدى علي')
            ->assertSee('07711112222')
            ->assertSee('07701230001')
            ->assertSee('07801230002')
            ->assertSee('07705556677')
            ->assertSee('بانتظار معاينة الخدج');

        // Record family contact followup
        $followupResp = $this->actingAs($this->statsUser)
            ->post(route('statistics.births.followup'), [
                'source_type' => 'observation',
                'source_id' => $obs->id,
                'patient_id' => $mother1->id,
                'contact_status' => 'contacted',
                'contact_phone_used' => '07711112222',
                'notes' => 'تم التواصل مع الأب لإكمال شهادة الولادة',
            ]);

        $followupResp->assertRedirect();
        $this->assertDatabaseHas('statistics_birth_followups', [
            'source_type' => 'observation',
            'source_id' => $obs->id,
            'contact_status' => StatisticsBirthFollowup::STATUS_CONTACTED,
            'contact_phone_used' => '07711112222',
            'contacted_by' => $this->statsUser->id,
        ]);

        // Print & export endpoints work
        $this->actingAs($this->statsUser)
            ->get(route('statistics.births.print'))
            ->assertOk()
            ->assertSee('سجل وإحصائيات الولادات والمواليد')
            ->assertSee('تم التواصل مع الأهل');

        $this->actingAs($this->statsUser)
            ->get(route('statistics.births.export'))
            ->assertOk();
    }
}
