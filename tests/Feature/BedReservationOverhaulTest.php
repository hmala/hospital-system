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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BedReservationOverhaulTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected Hospital $hospital;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $this->hospital = Hospital::create([
            'name' => 'مستشفى الفيحاء',
            'address' => 'بغداد',
            'phone' => '07700000000',
            'email' => 'hospital@example.com',
            'owner_name' => 'إدارة المستشفى',
            'license_number' => 'LIC-BED-01',
        ]);

        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole('admin');
    }

    protected function createPatient(array $attributes = []): Patient
    {
        $user = User::factory()->create();

        return Patient::create(array_merge([
            'user_id' => $user->id,
            'national_id' => '1234567890',
            'phone_number' => '07700000000',
            'gender' => 'male',
            'date_of_birth' => '1990-01-01',
            'insurance_type' => 'none',
        ], $attributes));
    }

    protected function createDoctor(Department $department, string $specialization = 'باطنية'): Doctor
    {
        $docUser = User::factory()->create();

        return Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $department->id,
            'phone' => '0770'.rand(1000000, 9999999),
            'specialization' => $specialization,
            'qualification' => 'Board',
            'license_number' => 'LIC-'.uniqid(),
            'is_active' => true,
        ]);
    }

    public function test_can_view_bed_reservation_create_page()
    {
        $patient = $this->createPatient();
        $department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'الباطنية',
            'type' => 'other',
            'room_number' => 'INT-1',
            'consultation_fee' => 0,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'is_active' => true,
        ]);
        $this->createDoctor($department, 'باطنية');
        $room = Room::create([
            'room_number' => '401',
            'room_type' => 'regular',
            'floor' => 'الطابق الرابع',
            'room_purpose' => 'beds',
            'daily_fee' => 75000,
            'status' => 'available',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('bed-reservations.create', ['patient_id' => $patient->id]));

        $response->assertStatus(200);
        $response->assertSee('حجز رقود سريري مبدئي');
        $response->assertSee('لا توجد ليلة أولى مجانية؛ يبدأ عداد الأيام تلقائياً من لحظة إتمام الحجز');
        $response->assertSee('مستندات ومرفقات العملية الجراحية');
        $response->assertSee($room->room_number);
    }

    public function test_can_store_inpatient_admission_unified_with_surgery_workflow_and_no_free_first_night()
    {
        $patient = $this->createPatient(['insurance_type' => 'none']);
        $department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'الجراحة',
            'type' => 'other',
            'room_number' => 'SUR-1',
            'consultation_fee' => 0,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'is_active' => true,
        ]);
        $doctor = $this->createDoctor($department, 'باطنية');
        $room = Room::create([
            'room_number' => '502',
            'room_type' => 'regular',
            'floor' => 'الطابق الخامس',
            'room_purpose' => 'beds',
            'daily_fee' => 60000,
            'status' => 'available',
            'is_active' => true,
        ]);

        $postData = [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'room_id' => $room->id,
            'room_waiting_mode' => '0',
            'apply_insurance' => '0',
            'admission_reason' => 'ملاحظة سريرية',
        ];

        $response = $this->actingAs($this->adminUser)
            ->post(route('bed-reservations.store'), $postData);

        $response->assertRedirect(route('bed-reservations.index'));

        $this->assertDatabaseHas('surgeries', [
            'patient_id' => $patient->id,
            'room_id' => $room->id,
            'surgery_type' => 'رقود سريري',
            'is_inpatient' => true,
            'room_fee' => 60000.00,
        ]);

        $surgery = Surgery::where('patient_id', $patient->id)->firstOrFail();

        $stayDetails = $surgery->calculateStayDetails();
        $this->assertEquals(60000.00, $stayDetails['initial_fee']);
        $this->assertEquals(60000.00, $stayDetails['total_fee']);

        $this->assertDatabaseHas('bed_reservations', [
            'patient_id' => $patient->id,
            'surgery_id' => $surgery->id,
            'room_id' => $room->id,
            'daily_fee' => 60000.00,
        ]);

        $this->assertEquals('occupied', $room->fresh()->status);

        $radSelectionResp = $this->actingAs($this->adminUser)
            ->get(route('staff.surgery-radiology-tests.selection'));
        $radSelectionResp->assertStatus(200);
        $radSelectionResp->assertSee('رقود سريري');

        $labSelectionResp = $this->actingAs($this->adminUser)
            ->get(route('staff.surgery-lab-tests.selection'));
        $labSelectionResp->assertStatus(200);
        $labSelectionResp->assertSee('رقود سريري');

        $cashierResp = $this->actingAs($this->adminUser)
            ->get(route('cashier.surgeries.index'));
        $cashierResp->assertStatus(200);
        $cashierResp->assertSee('حالات الرقود السريري');
    }

    public function test_waiting_mode_creates_waiting_inpatient_and_does_not_occupy_room()
    {
        $patient = $this->createPatient(['insurance_type' => 'none']);
        $department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'الأطفال',
            'type' => 'other',
            'room_number' => 'PED-1',
            'consultation_fee' => 0,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'is_active' => true,
        ]);
        $doctor = $this->createDoctor($department, 'أطفال');

        $postData = [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '12:00',
            'room_waiting_mode' => '1',
            'admission_reason' => 'حجز بالانتظار',
        ];

        $response = $this->actingAs($this->adminUser)
            ->post(route('bed-reservations.store'), $postData);

        $response->assertRedirect(route('bed-reservations.index'));

        $this->assertDatabaseHas('surgeries', [
            'patient_id' => $patient->id,
            'room_id' => null,
            'is_inpatient' => true,
            'status' => 'waiting',
            'room_fee' => 0.00,
        ]);

        $this->assertDatabaseHas('bed_reservations', [
            'patient_id' => $patient->id,
            'room_id' => null,
            'room_waiting_mode' => true,
            'daily_fee' => 0.00,
        ]);
    }

    public function test_can_edit_and_update_bed_reservation_and_transfer_room()
    {
        $patient = $this->createPatient();
        $department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'الرقود العام',
            'type' => 'other',
            'room_number' => 'GEN-1',
            'consultation_fee' => 0,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'is_active' => true,
        ]);
        $doctor = $this->createDoctor($department, 'جراحة عامة');

        $room1 = Room::create([
            'hospital_id' => $this->hospital->id,
            'department_id' => $department->id,
            'room_number' => '101',
            'room_type' => 'regular',
            'capacity' => 1,
            'daily_fee' => 50000.00,
            'floor' => 1,
            'status' => 'available',
            'is_active' => true,
        ]);

        $room2 = Room::create([
            'hospital_id' => $this->hospital->id,
            'department_id' => $department->id,
            'room_number' => '102',
            'room_type' => 'vip',
            'capacity' => 1,
            'daily_fee' => 90000.00,
            'floor' => 1,
            'status' => 'available',
            'is_active' => true,
        ]);

        // حجز المريض في غرفة 101
        $this->actingAs($this->adminUser)->post(route('bed-reservations.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'room_id' => $room1->id,
            'admission_reason' => 'مراقبة سريرية',
        ]);

        $reservation = BedReservation::where('patient_id', $patient->id)->firstOrFail();
        $this->assertEquals($room1->id, $reservation->room_id);

        // فتح شاشة التعديل
        $editResp = $this->actingAs($this->adminUser)->get(route('bed-reservations.edit', $reservation));
        $editResp->assertStatus(200);
        $editResp->assertSee('تعديل حجز الرقود السريري');
        $editResp->assertSee('تعديل حجز رقود سريري');

        // تحديث الحجز ونقله لغرفة 102
        $updateResp = $this->actingAs($this->adminUser)->put(route('bed-reservations.update', $reservation), [
            'doctor_id' => $doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:30',
            'room_id' => $room2->id,
            'admission_reason' => 'تم نقل المريض لغرفة VIP',
        ]);

        $updateResp->assertRedirect(route('bed-reservations.index'));

        $this->assertEquals($room2->id, $reservation->fresh()->room_id);
        $this->assertEquals('available', $room1->fresh()->status);
    }

    public function test_can_delete_bed_reservation_and_free_room()
    {
        $patient = $this->createPatient();
        $department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'الباطنية',
            'type' => 'other',
            'room_number' => 'MED-1',
            'consultation_fee' => 0,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'is_active' => true,
        ]);
        $doctor = $this->createDoctor($department, 'باطنية');

        $room = Room::create([
            'hospital_id' => $this->hospital->id,
            'department_id' => $department->id,
            'room_number' => '205',
            'room_type' => 'regular',
            'capacity' => 1,
            'daily_fee' => 45000.00,
            'floor' => 2,
            'status' => 'available',
            'is_active' => true,
        ]);

        $this->actingAs($this->adminUser)->post(route('bed-reservations.store'), [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '14:00',
            'room_id' => $room->id,
            'admission_reason' => 'حجز تجريبي للحذف',
        ]);

        $reservation = BedReservation::where('patient_id', $patient->id)->firstOrFail();
        $surgeryId = $reservation->surgery_id;

        $deleteResp = $this->actingAs($this->adminUser)->delete(route('bed-reservations.destroy', $reservation));
        $deleteResp->assertRedirect(route('bed-reservations.index'));

        $this->assertDatabaseMissing('bed_reservations', ['id' => $reservation->id]);
        if ($surgeryId) {
            $this->assertDatabaseMissing('surgeries', ['id' => $surgeryId]);
        }
        $this->assertEquals('available', $room->fresh()->status);
    }
}
