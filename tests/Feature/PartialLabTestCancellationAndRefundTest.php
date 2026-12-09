<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\InsuranceClaimBatch;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Request as MedicalRequest;
use App\Models\Surgery;
use App\Models\SurgeryLabTest;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PartialLabTestCancellationAndRefundTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Patient $patient;

    protected Doctor $doctor;

    protected Department $dept;

    protected LabTest $cbc;

    protected LabTest $fbs;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'lab_staff', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view lab tests', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'process medical requests payments', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'process surgery payments', 'guard_name' => 'web']);

        $hospital = Hospital::create([
            'name' => 'مستشفى الفرات الأهلي',
            'owner_name' => 'د. صاحب المستشفى',
            'license_number' => 'LIC-LAB-01',
            'phone' => '07700000000',
            'email' => 'info@hospital.com',
            'address' => 'بغداد',
        ]);

        $this->dept = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '202',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'SURG02',
        ]);

        $this->admin = User::factory()->create(['name' => 'مدير النظام']);
        $this->admin->assignRole('admin');
        $this->admin->givePermissionTo(['view lab tests', 'process medical requests payments', 'process surgery payments']);

        $docUser = User::factory()->create(['name' => 'د. طبيب']);
        $this->doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->dept->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'بورد',
            'license_number' => 'DOC-PART-'.uniqid(),
            'consultation_fee' => 25000,
            'type' => 'surgeon',
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'مريض ضمان']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'insurance_type' => 'hi',
        ]);

        $this->cbc = LabTest::create([
            'name' => 'CBC',
            'code' => 'CBC01',
            'category' => 'Hematology',
            'price' => 20000,
            'is_active' => true,
        ]);

        $this->fbs = LabTest::create([
            'name' => 'FBS',
            'code' => 'FBS01',
            'category' => 'Biochemistry',
            'price' => 10000,
            'is_active' => true,
        ]);
    }

    public function test_regular_lab_single_test_cancel_refunds_patient_and_reduces_insurance_share(): void
    {
        $visit = Visit::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->dept->id,
            'visit_date' => now()->toDateString(),
            'visit_time' => '10:00:00',
            'visit_type' => 'outpatient',
            'chief_complaint' => 'فحص مخبري',
            'status' => 'in_progress',
            'insurance_type' => 'hi',
        ]);

        $medRequest = MedicalRequest::create([
            'visit_id' => $visit->id,
            'type' => 'lab',
            'description' => 'طلب تحاليل',
            'status' => 'pending',
            'payment_status' => 'paid',
            'insurance_type' => 'hi',
            'details' => [
                'lab_test_ids' => [$this->cbc->id, $this->fbs->id],
                'tests' => ['CBC', 'FBS'],
            ],
        ]);

        $batch = InsuranceClaimBatch::findOrCreateOpenBatch('hi', now());

        // إجمالي 30,000: المريض دفع 25% (7,500) والضمان 75% (22,500)
        $origPayment = Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'request_id' => $medRequest->id,
            'receipt_number' => 'RCP-LAB-100',
            'amount' => 7500,
            'total_amount' => 30000,
            'patient_share' => 7500,
            'insurance_share' => 22500,
            'insurance_type' => 'hi',
            'insurance_claim_batch_id' => $batch->id,
            'copay_percentage' => 25,
            'claim_status' => 'pending',
            'payment_method' => 'cash',
            'payment_type' => 'lab',
            'paid_at' => now(),
        ]);

        // إلغاء تحليل FBS فقط (سعره 10,000 => 2,500 مريض + 7,500 ضمان)
        $cancelResp = $this->actingAs($this->admin)->post(route('lab.cancel-test', $medRequest), [
            'test_name' => 'FBS',
            'lab_test_id' => $this->fbs->id,
            'cancel_reason' => 'بطلب المريض',
        ]);
        $cancelResp->assertRedirect();

        $medRequest->refresh();
        $this->assertNotSame('cancelled', $medRequest->status);
        $this->assertSame([$this->cbc->id], $medRequest->details['lab_test_ids']);
        $this->assertSame(['CBC'], $medRequest->details['tests']);
        $this->assertCount(1, $medRequest->details['cancelled_tests']);

        $cancelEntry = $medRequest->details['cancelled_tests'][0];
        $this->assertSame('pending_refund', $cancelEntry['refund_status']);
        $this->assertEquals(2500.0, (float) $cancelEntry['patient_refund']);
        $this->assertEquals(7500.0, (float) $cancelEntry['insurance_refund']);

        // صرف الاسترجاع الجزئي في الكاشير
        $refundResp = $this->actingAs($this->admin)->post(
            route('cashier.request.partial-refund.process', ['request' => $medRequest->id, 'cancelId' => $cancelEntry['id']]),
            ['payment_method' => 'cash']
        );
        $refundResp->assertRedirect(route('cashier.index'));

        $refundPayment = Payment::where('request_id', $medRequest->id)->where('amount', '<', 0)->first();
        $this->assertNotNull($refundPayment);
        $this->assertEquals(-2500.0, (float) $refundPayment->amount);
        $this->assertEquals(-7500.0, (float) $refundPayment->insurance_share);
        $this->assertSame($batch->id, $refundPayment->insurance_claim_batch_id);
        $this->assertSame('pending', $refundPayment->claim_status);

        // صافي مطالبة الوجبة بعد تخفيض حصة الضمان = 22,500 - 7,500 = 15,000
        $netBatchClaim = (float) Payment::where('insurance_claim_batch_id', $batch->id)
            ->whereNull('voided_at')
            ->where('claim_status', '!=', 'cancelled')
            ->sum('insurance_share');
        $this->assertEquals(15000.0, $netBatchClaim);
    }

    public function test_surgery_single_lab_test_cancel_and_partial_refund_with_insurance(): void
    {
        $room = \App\Models\Room::create([
            'room_number' => '205',
            'room_type' => 'private',
            'status' => 'occupied',
            'daily_fee' => 50000,
        ]);

        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->dept->id,
            'room_id' => $room->id,
            'surgery_type' => 'عملية تجريبية',
            'surgery_fee' => 500000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'status' => 'confirmed',
            'payment_status' => 'paid',
        ]);

        $batch = InsuranceClaimBatch::findOrCreateOpenBatch('hi', now());

        $labPayment = Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $surgery->id,
            'receipt_number' => 'RCP-SLAB-200',
            'amount' => 5000,
            'total_amount' => 20000,
            'patient_share' => 5000,
            'insurance_share' => 15000,
            'insurance_type' => 'hi',
            'insurance_claim_batch_id' => $batch->id,
            'copay_percentage' => 25,
            'claim_status' => 'pending',
            'payment_method' => 'cash',
            'payment_type' => 'surgery_lab',
            'paid_at' => now(),
        ]);

        $surgeryTest = SurgeryLabTest::create([
            'surgery_id' => $surgery->id,
            'lab_test_id' => $this->cbc->id,
            'status' => 'pending',
            'payment_status' => 'paid',
            'payment_id' => $labPayment->id,
        ]);

        $cancelResp = $this->actingAs($this->admin)->post(route('staff.surgery-lab-tests.cancel', $surgeryTest), [
            'cancel_reason' => 'تغيير الخطة',
        ]);
        $cancelResp->assertRedirect();

        $surgeryTest->refresh();
        $this->assertSame('cancelled', $surgeryTest->status);
        $this->assertSame('pending_refund', $surgeryTest->payment_status);

        $indexResp = $this->actingAs($this->admin)->get(route('cashier.surgeries.index'));
        $indexResp->assertStatus(200);
        $indexResp->assertSee('استرجاع تحليل ملغي');

        $formResp = $this->actingAs($this->admin)->get(route('cashier.surgeries.payment.form', $surgery));
        $formResp->assertStatus(200);
        $formResp->assertSee('استرجاع وتخفيض الضمان');

        $refundResp = $this->actingAs($this->admin)->post(route('cashier.surgeries.lab-tests.refund', [$surgery, $surgeryTest]), [
            'payment_method' => 'cash',
        ]);
        $refundResp->assertRedirect(route('cashier.surgeries.payment.form', $surgery));

        $surgeryTest->refresh();
        $this->assertSame('refunded', $surgeryTest->payment_status);

        $refundPayment = Payment::where('surgery_id', $surgery->id)->where('amount', '<', 0)->first();
        $this->assertNotNull($refundPayment);
        $this->assertEquals(-5000.0, (float) $refundPayment->amount);
        $this->assertEquals(-15000.0, (float) $refundPayment->insurance_share);
        $this->assertSame($batch->id, $refundPayment->insurance_claim_batch_id);

        $paidResp = $this->actingAs($this->admin)->get(route('cashier.surgeries.paid'));
        $paidResp->assertStatus(200);
        $paidResp->assertSee($refundPayment->receipt_number);
    }
}
