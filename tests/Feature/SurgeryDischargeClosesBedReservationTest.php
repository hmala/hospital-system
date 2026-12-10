<?php

namespace Tests\Feature;

use App\Models\BedReservation;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurgeryDischargeClosesBedReservationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Patient $patient;

    protected Doctor $doctor;

    protected Department $department;

    protected Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $hospital = Hospital::create([
            'name' => 'مستشفى الشفاء التخصصي',
            'owner_name' => 'د. أحمد',
            'phone' => '07700000000',
            'address' => 'بغداد',
            'license_number' => 'HOSP-TEST-002',
        ]);

        $this->department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'قسم الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '201',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'SURG02',
        ]);

        $doctorUser = User::factory()->create(['name' => 'د. جراح فحص']);
        $this->doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'department_id' => $this->department->id,
            'hospital_id' => $hospital->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'استشاري جراحة',
            'license_number' => 'DOC-TEST-456',
            'type' => 'surgeon',
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'زهراء رحمان طهماز']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'national_id' => '9876543210',
        ]);

        $this->room = Room::create([
            'room_number' => '505',
            'room_type' => 'regular',
            'floor' => 'الطابق الخامس',
            'daily_fee' => 100000,
            'status' => 'occupied',
            'beds_count' => 1,
            'has_bathroom' => true,
            'has_tv' => true,
            'has_ac' => true,
            'is_active' => true,
        ]);
    }

    public function test_final_discharge_closes_linked_bed_reservation_and_releases_room(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_type' => 'رقود سريري',
            'surgery_category' => 'minor',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00',
            'status' => 'completed',
            'surgery_fee' => 0,
            'surgery_fee_paid' => 'paid',
            'surgery_fee_paid_amount' => 0,
            'room_fee' => 100000,
            'room_fee_paid' => 'paid',
            'room_fee_paid_amount' => 100000,
            'payment_status' => 'paid',
            'is_inpatient' => true,
            'expected_stay_days' => 1,
        ]);

        $reservation = BedReservation::create([
            'surgery_id' => $surgery->id,
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00',
            'expected_stay_days' => 1,
            'daily_fee' => 100000,
            'total_fee' => 100000,
            'status' => 'confirmed',
        ]);

        $response = $this->actingAs($this->admin)
            ->post(route('cashier.surgeries.final-discharge', $surgery));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertNotNull($surgery->fresh()->discharged_at);
        $this->assertSame('completed', $reservation->fresh()->status);
        $this->assertSame('available', $this->room->fresh()->status);
        $this->assertNull($this->room->fresh()->current_occupant);
    }

    public function test_room_sync_occupancy_cleans_up_stale_bed_reservation_from_discharged_surgery(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_type' => 'رقود سريري',
            'surgery_category' => 'minor',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00',
            'status' => 'completed',
            'discharged_at' => now(),
            'discharged_by' => $this->admin->id,
            'payment_status' => 'paid',
        ]);

        $reservation = BedReservation::create([
            'surgery_id' => $surgery->id,
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00',
            'expected_stay_days' => 1,
            'daily_fee' => 100000,
            'total_fee' => 100000,
            'status' => 'confirmed',
        ]);

        $response = $this->actingAs($this->admin)
            ->post(route('rooms.sync-occupancy'));

        $response->assertRedirect(route('rooms.index'));
        $this->assertSame('completed', $reservation->fresh()->status);
        $this->assertSame('available', $this->room->fresh()->status);
        $this->assertNull($this->room->fresh()->current_occupant);
    }

    public function test_bed_reservation_create_ignores_cancelled_surgery_linked_reservation_and_stale_occupied_status(): void
    {
        $cancelledSurgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'surgery_type' => 'رقود سريري',
            'status' => 'cancelled',
            'is_inpatient' => true,
        ]);

        BedReservation::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_id' => $cancelledSurgery->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'expected_stay_days' => 1,
            'daily_fee' => 100000,
            'total_fee' => 100000,
            'status' => 'confirmed',
        ]);

        $this->room->update(['status' => 'occupied']);

        $resp = $this->actingAs($this->admin)->get(route('bed-reservations.create', [
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
        ]));

        $resp->assertOk();
        $this->assertSame('available', $this->room->fresh()->status);
        $this->assertMatchesRegularExpression(
            '/data-room-id="'.$this->room->id.'"[^>]*data-available="1"/s',
            $resp->getContent()
        );
    }

    public function test_surgeries_index_excludes_inpatient_and_paid_destroy_cancels_bed_reservation(): void
    {
        $inpatientSurgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'surgery_type' => 'رقود سريري فقط',
            'status' => 'waiting',
            'is_inpatient' => true,
            'room_fee_paid_amount' => 100000,
        ]);

        $reservation = BedReservation::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_id' => $inpatientSurgery->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00',
            'expected_stay_days' => 1,
            'daily_fee' => 100000,
            'total_fee' => 100000,
            'status' => 'confirmed',
        ]);

        $indexResp = $this->actingAs($this->admin)->get(route('surgeries.index'));
        $indexResp->assertOk();
        $this->assertFalse($indexResp->viewData('surgeries')->contains('id', $inpatientSurgery->id));

        $destroyResp = $this->actingAs($this->admin)->delete(route('surgeries.destroy', $inpatientSurgery));
        $destroyResp->assertRedirect(route('surgeries.index'));

        $this->assertSame('cancelled', $inpatientSurgery->fresh()->status);
        $this->assertSame('cancelled', $reservation->fresh()->status);
        $this->assertSame('available', $this->room->fresh()->status);
    }
}
