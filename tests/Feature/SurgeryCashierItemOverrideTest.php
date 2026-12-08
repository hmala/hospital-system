<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\SurgeryLabTest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SurgeryCashierItemOverrideTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;

    protected Department $department;

    protected Doctor $doctor;

    protected Patient $patient;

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
        $this->cashier->givePermissionTo(['process surgery payments', 'view surgery payments', 'view cashier surgeries']);

        $patientUser = User::factory()->create(['name' => 'مريض التعديل']);
        $this->patient = Patient::create(['user_id' => $patientUser->id]);

        $doctorUser = User::factory()->create(['name' => 'د. جراح']);
        $this->doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'بورد',
            'license_number' => 'DOC-OVR-'.uniqid(),
            'consultation_fee' => 25000,
            'type' => 'consultant',
            'is_active' => true,
        ]);

        $this->room = Room::create([
            'room_number' => '402',
            'room_type' => 'regular',
            'room_purpose' => 'beds',
            'floor' => 'الطابق الرابع',
            'daily_fee' => 0,
            'status' => 'available',
            'beds_count' => 1,
            'is_active' => true,
        ]);
    }

    public function test_overriding_surgery_fee_requires_reason_note(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_type' => 'عملية تجريبية',
            'surgery_fee' => 500000,
            'room_fee' => 0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        $formResp = $this->actingAs($this->cashier)->get(route('cashier.surgeries.payment.form', $surgery->id));
        $formResp->assertStatus(200);
        $formResp->assertSee('id="custom_surgery_fee_input"', false);
        $formResp->assertSee('id="surgery_fee_override_reason"', false);

        $failResp = $this->actingAs($this->cashier)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'payment_method' => 'cash',
            'amount' => 400000,
            'pay_surgery' => '1',
            'surgery_payment_type' => 'full',
            'custom_surgery_fee' => 400000,
            'package_included_submitted' => '1',
        ]);

        $failResp->assertSessionHasErrors('surgery_fee_override_reason');
        $this->assertEquals(0, Payment::where('surgery_id', $surgery->id)->count());
    }

    public function test_cashier_can_override_surgery_and_lab_fees_with_reasons_and_record_discounts(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_type' => 'عملية تجريبية',
            'surgery_fee' => 500000,
            'room_fee' => 0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        $lab = LabTest::create([
            'name' => 'CBC',
            'code' => 'CBC-01',
            'price' => 50000,
            'status' => 'active',
            'main_category' => 'Hematology',
        ]);

        $sLab = SurgeryLabTest::create([
            'surgery_id' => $surgery->id,
            'lab_test_id' => $lab->id,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        $okResp = $this->actingAs($this->cashier)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'payment_method' => 'cash',
            'amount' => 430000,
            'pay_surgery' => '1',
            'surgery_payment_type' => 'full',
            'custom_surgery_fee' => 400000,
            'surgery_fee_override_reason' => 'تخفيض رسوم العملية بأمر المدير',
            'pay_lab_tests' => [$sLab->id],
            'custom_lab_fees' => [$sLab->id => 30000],
            'lab_fee_override_reasons' => [$sLab->id => 'خصم خاص على التحليل'],
            'package_included_submitted' => '1',
        ]);

        $okResp->assertRedirect();
        $surgery->refresh();
        $this->assertSame('paid', $surgery->surgery_fee_paid);
        $this->assertEquals(400000.0, (float) $surgery->surgery_fee_paid_amount);

        $payment = Payment::where('surgery_id', $surgery->id)->latest('id')->first();
        $this->assertNotNull($payment);
        $this->assertEquals(430000.0, (float) $payment->amount);
        $this->assertEquals(120000.0, (float) $payment->discount_amount);
        $this->assertStringContainsString('تخفيض رسوم العملية بأمر المدير', (string) $payment->notes);
        $this->assertStringContainsString('خصم خاص على التحليل', (string) $payment->notes);
        $this->assertStringContainsString('تخفيض رسوم العملية بأمر المدير', (string) $payment->description);
        $this->assertStringContainsString('خصم خاص على التحليل', (string) $payment->description);

        $overrides = collect($payment->included_package_items)->where('type', 'item_price_override')->values();
        $this->assertCount(2, $overrides);
    }
}
