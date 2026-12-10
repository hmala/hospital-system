<?php

namespace Tests\Feature;

use App\Models\BedReservation;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BedReservationDestroyAndSyncTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Department $department;

    protected Doctor $doctor;

    protected Patient $patient;

    protected Room $room403;

    protected Room $room404;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $hospital = Hospital::create([
            'name' => 'مستشفى الشفاء',
            'owner_name' => 'د. أحمد',
            'phone' => '07700000000',
            'address' => 'بغداد',
            'license_number' => 'HOSP-BED-SYNC',
        ]);

        $this->department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'النسائية والتوليد',
            'type' => 'surgery',
            'room_number' => 'OBS-1',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'OBS01',
            'is_active' => true,
        ]);

        $docUser = User::factory()->create(['name' => 'د. سناء']);
        $this->doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'hospital_id' => $hospital->id,
            'specialization' => 'نسائية',
            'qualification' => 'بورد',
            'license_number' => 'DOC-OBS-1',
            'type' => 'surgeon',
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'مريضة الرقود']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'national_id' => '4455667788',
            'insurance_type' => 'none',
        ]);

        $this->room403 = Room::create([
            'room_number' => '403',
            'room_type' => 'regular',
            'room_purpose' => 'beds',
            'floor' => 'الطابق الرابع',
            'daily_fee' => 250000,
            'status' => 'available',
            'is_active' => true,
        ]);

        $this->room404 = Room::create([
            'room_number' => '404',
            'room_type' => 'vip',
            'room_purpose' => 'beds',
            'floor' => 'الطابق الرابع',
            'daily_fee' => 350000,
            'status' => 'available',
            'is_active' => true,
        ]);
    }

    public function test_destroy_deletes_unpaid_or_only_voided_payment_bed_reservation_without_querying_payments_status_column(): void
    {
        $this->actingAs($this->admin)->post(route('bed-reservations.store'), [
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'room_id' => $this->room403->id,
            'room_waiting_mode' => '0',
        ])->assertRedirect(route('bed-reservations.index'));

        $reservation = BedReservation::where('patient_id', $this->patient->id)->firstOrFail();
        $surgery = Surgery::findOrFail($reservation->surgery_id);
        $visitId = $surgery->visit_id;

        // وصل مبطل لا يجب أن يمنع الحذف
        Payment::create([
            'patient_id' => $this->patient->id,
            'surgery_id' => $surgery->id,
            'cashier_id' => $this->admin->id,
            'receipt_number' => 'VOID-BED-001',
            'amount' => 250000,
            'total_amount' => 250000,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'paid_at' => now(),
            'voided_at' => now(),
        ]);

        $resp = $this->actingAs($this->admin)->delete(route('bed-reservations.destroy', $reservation));
        $resp->assertRedirect(route('bed-reservations.index'));
        $resp->assertSessionHas('success');

        $this->assertDatabaseMissing('bed_reservations', ['id' => $reservation->id]);
        $this->assertDatabaseMissing('surgeries', ['id' => $surgery->id]);
        if ($visitId) {
            $this->assertDatabaseMissing('visits', ['id' => $visitId]);
        }
        $this->assertSame('available', $this->room403->fresh()->status);
    }

    public function test_destroy_blocks_deletion_when_active_payment_exists(): void
    {
        $visit = Visit::create([
            'patient_id' => $this->patient->id,
            'department_id' => $this->department->id,
            'doctor_id' => $this->doctor->id,
            'visit_date' => now()->toDateString(),
            'visit_time' => '10:00',
            'visit_type' => 'surgery',
            'chief_complaint' => 'رقود سريري',
            'status' => 'pending_payment',
        ]);

        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'visit_id' => $visit->id,
            'room_id' => $this->room403->id,
            'room_fee' => 250000,
            'surgery_fee' => 0,
            'surgery_type' => 'رقود سريري',
            'is_inpatient' => true,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => now(),
            'status' => 'scheduled',
        ]);

        $reservation = BedReservation::create([
            'visit_id' => $visit->id,
            'surgery_id' => $surgery->id,
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room403->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'expected_stay_days' => 1,
            'daily_fee' => 250000,
            'total_fee' => 250000,
            'status' => 'confirmed',
        ]);

        Payment::create([
            'patient_id' => $this->patient->id,
            'surgery_id' => $surgery->id,
            'cashier_id' => $this->admin->id,
            'receipt_number' => 'ACT-BED-001',
            'amount' => 250000,
            'total_amount' => 250000,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'paid_at' => now(),
        ]);

        $resp = $this->actingAs($this->admin)->delete(route('bed-reservations.destroy', $reservation));
        $resp->assertRedirect(route('bed-reservations.index'));
        $resp->assertSessionHas('error');

        $this->assertDatabaseHas('bed_reservations', ['id' => $reservation->id]);
        $this->assertDatabaseHas('surgeries', ['id' => $surgery->id]);
    }

    public function test_waiting_inpatient_stays_pending_and_appears_in_cashier_waiting_tab(): void
    {
        $this->actingAs($this->admin)->post(route('bed-reservations.store'), [
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00',
            'room_waiting_mode' => '1',
        ])->assertRedirect(route('bed-reservations.index'));

        $surgery = Surgery::where('patient_id', $this->patient->id)->firstOrFail();
        $this->assertSame('pending', $surgery->payment_status);

        $cashierResp = $this->actingAs($this->admin)->get(route('cashier.surgeries.index'));
        $cashierResp->assertOk();
        $cashierResp->assertSee('مريضة الرقود');
        $cashierResp->assertSee('بانتظار تسكين غرفة');
    }

    public function test_assign_room_move_to_waiting_cancel_and_reactivate_sync_bed_reservation_and_occupancy(): void
    {
        $this->actingAs($this->admin)->post(route('bed-reservations.store'), [
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '12:00',
            'room_waiting_mode' => '1',
        ])->assertRedirect(route('bed-reservations.index'));

        $reservation = BedReservation::where('patient_id', $this->patient->id)->firstOrFail();
        $surgery = Surgery::findOrFail($reservation->surgery_id);

        // 1. تسكين غرفة 403 عبر زر/راوت تخصيص الغرفة
        $this->actingAs($this->admin)->post(route('surgeries.assign-room', $surgery), [
            'room_id' => $this->room403->id,
        ])->assertSessionHas('success');

        $surgery->refresh();
        $reservation->refresh();
        $this->assertSame($this->room403->id, $surgery->room_id);
        $this->assertEquals(250000.0, (float) $surgery->room_fee);
        $this->assertSame($this->room403->id, $reservation->room_id);
        $this->assertFalse((bool) $reservation->room_waiting_mode);
        $this->assertSame('confirmed', $reservation->status);

        // تظهر المريضة في إشغال الغرف وفي الكاشير
        $this->actingAs($this->admin)->get(route('inquiry.occupancy'))
            ->assertOk()
            ->assertSee('مريضة الرقود');
        $this->actingAs($this->admin)->get(route('cashier.surgeries.index'))
            ->assertOk()
            ->assertSee('مريضة الرقود');

        // 2. نقلها إلى الانتظار يزامن bed_reservation
        $this->actingAs($this->admin)->post(route('surgeries.move-to-waiting-zone', $surgery))
            ->assertSessionHas('success');

        $reservation->refresh();
        $this->assertNull($reservation->room_id);
        $this->assertTrue((bool) $reservation->room_waiting_mode);
        $this->assertSame('pending', $reservation->status);
        $this->assertSame('available', $this->room403->fresh()->status);

        // 3. إعادة تسكين غرفة 404 ثم إلغاء العملية يغلق bed_reservation أيضاً
        $this->actingAs($this->admin)->post(route('surgeries.assign-room', $surgery), [
            'room_id' => $this->room404->id,
        ])->assertSessionHas('success');

        $this->actingAs($this->admin)->post(route('surgeries.cancel', $surgery), [
            'cancellation_reason' => 'تأجيل',
        ])->assertSessionHas('success');

        $this->assertSame('cancelled', $reservation->fresh()->status);
        $this->assertSame('available', $this->room404->fresh()->status);

        // 4. استعادة العملية تعيد تفعيل bed_reservation
        $this->actingAs($this->admin)->post(route('surgeries.reactivate', $surgery))
            ->assertSessionHas('success');

        $reservation->refresh();
        $this->assertSame('confirmed', $reservation->status);
        $this->assertSame($this->room404->id, $reservation->room_id);
    }

    public function test_bed_reservation_update_syncs_room_and_fee_to_surgery(): void
    {
        $this->actingAs($this->admin)->post(route('bed-reservations.store'), [
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00',
            'room_id' => $this->room403->id,
            'room_waiting_mode' => '0',
        ])->assertRedirect(route('bed-reservations.index'));

        $reservation = BedReservation::where('patient_id', $this->patient->id)->firstOrFail();
        $surgery = Surgery::findOrFail($reservation->surgery_id);

        $this->actingAs($this->admin)->put(route('bed-reservations.update', $reservation), [
            'doctor_id' => $this->doctor->id,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:30',
            'room_id' => $this->room404->id,
            'room_waiting_mode' => '0',
            'admission_reason' => 'نقل إلى VIP',
        ])->assertRedirect(route('bed-reservations.index'));

        $surgery->refresh();
        $this->assertSame($this->room404->id, $surgery->room_id);
        $this->assertEquals(350000.0, (float) $surgery->room_fee);
        $this->assertSame('available', $this->room403->fresh()->status);
        $this->assertSame('occupied', $this->room404->fresh()->status);
    }
}
