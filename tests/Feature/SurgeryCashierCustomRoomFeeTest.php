<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SurgeryCashierCustomRoomFeeTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;

    protected Department $department;

    protected Patient $patient;

    protected Doctor $doctor;

    protected Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'process surgery payments', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view surgery payments', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view cashier surgeries', 'guard_name' => 'web']);

        $hospital = Hospital::create([
            'name' => 'مستشفى الفرات الأهلي',
            'owner_name' => 'د. صاحب المستشفى',
            'license_number' => 'LIC-001',
            'phone' => '07700000000',
            'email' => 'info@hospital.com',
            'address' => 'بغداد',
        ]);

        $this->department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'قسم الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '201',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'SURG01',
        ]);

        $this->cashier = User::factory()->create();
        $this->cashier->givePermissionTo('process surgery payments');
        $this->cashier->givePermissionTo('view surgery payments');
        $this->cashier->givePermissionTo('view cashier surgeries');

        $patientUser = User::factory()->create(['name' => 'مريض تجريبي']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
        ]);

        $doctorUser = User::factory()->create(['name' => 'د. جراح تجريبي']);
        $this->doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'بورد جراحة عامة',
            'license_number' => 'DOC-ROOM-'.uniqid(),
            'consultation_fee' => 25000,
            'type' => 'consultant',
            'is_active' => true,
        ]);

        $this->room = Room::create([
            'room_number' => '401',
            'room_type' => 'vip',
            'room_purpose' => 'beds',
            'floor' => 'الطابق الرابع',
            'daily_fee' => 150000,
            'status' => 'available',
            'beds_count' => 1,
            'is_active' => true,
        ]);
    }

    public function test_payment_form_renders_unlocked_room_fee_and_override_reason_inputs(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_type' => 'عملية تجريبية',
            'surgery_fee' => 500000,
            'room_fee' => 150000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        $response = $this->actingAs($this->cashier)->get(route('cashier.surgeries.payment.form', $surgery->id));

        $response->assertStatus(200);
        $response->assertSee('id="custom_room_fee_input"', false);
        $response->assertSee('id="room_fee_override_reason"', false);
    }

    public function test_default_room_payment_remains_unchanged_without_override(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_type' => 'عملية تجريبية',
            'surgery_fee' => 500000,
            'room_fee' => 150000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        $response = $this->actingAs($this->cashier)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'payment_method' => 'cash',
            'amount' => 150000,
            'pay_room' => '1',
            'room_payment_type' => 'full',
            'custom_room_fee' => 150000,
            'package_included_submitted' => '1',
        ]);

        $response->assertRedirect();
        $surgery->refresh();
        $this->assertEquals(150000.0, (float) $surgery->room_fee_paid_amount);

        $payment = Payment::where('surgery_id', $surgery->id)->latest('id')->first();
        $this->assertNotNull($payment);
        $this->assertEquals(150000.0, (float) $payment->amount);
        $this->assertNull($payment->notes);
    }

    public function test_cashier_can_override_room_fee_with_reason_note(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_type' => 'عملية تجريبية',
            'surgery_fee' => 500000,
            'room_fee' => 150000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        $response = $this->actingAs($this->cashier)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'payment_method' => 'cash',
            'amount' => 80000,
            'pay_room' => '1',
            'room_payment_type' => 'full',
            'custom_room_fee' => 80000,
            'room_fee_override_reason' => 'تخفيض إقامة بموافقة الإدارة',
            'package_included_submitted' => '1',
        ]);

        $response->assertRedirect();
        $surgery->refresh();
        $this->assertEquals(80000.0, (float) $surgery->room_fee_paid_amount);
        $this->assertEquals(80000.0, (float) $surgery->room_fee);

        $payment = Payment::where('surgery_id', $surgery->id)->latest('id')->first();
        $this->assertNotNull($payment);
        $this->assertEquals(80000.0, (float) $payment->amount);
        $this->assertStringContainsString('تخفيض إقامة بموافقة الإدارة', (string) $payment->notes);
        $this->assertStringContainsString('تخفيض إقامة بموافقة الإدارة', (string) $payment->description);
        $this->assertStringContainsString('تعديل يدوي من 150,000 د.ع', (string) $payment->description);
        $overrideItem = collect($payment->included_package_items)->firstWhere('type', 'room_fee_override');
        $this->assertNotNull($overrideItem);
        $this->assertEquals(150000.0, (float) $overrideItem['original_amount']);
        $this->assertEquals(80000.0, (float) $overrideItem['overridden_amount']);
        $this->assertSame('تخفيض إقامة بموافقة الإدارة', $overrideItem['reason']);
    }

    public function test_overriding_room_fee_requires_reason_note(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_type' => 'عملية تجريبية',
            'surgery_fee' => 500000,
            'room_fee' => 150000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        $response = $this->actingAs($this->cashier)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'payment_method' => 'cash',
            'amount' => 80000,
            'pay_room' => '1',
            'room_payment_type' => 'full',
            'custom_room_fee' => 80000,
            'package_included_submitted' => '1',
        ]);

        $response->assertSessionHasErrors('room_fee_override_reason');
        $surgery->refresh();
        $this->assertEquals(0.0, (float) $surgery->room_fee_paid_amount);
    }
}
