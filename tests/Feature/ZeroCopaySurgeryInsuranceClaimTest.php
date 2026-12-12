<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryLine;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Surgery;
use App\Models\SurgicalOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ZeroCopaySurgeryInsuranceClaimTest extends TestCase
{
    use RefreshDatabase;

    public function test_zero_copay_insurance_surgery_stays_pending_until_claim_payment_and_repair_command_fixes_legacy(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات',
            'owner_name' => 'الإدارة',
            'phone' => '07700000000',
            'address' => 'بغداد',
            'license_number' => 'HOSP-ZCP-1',
        ]);
        $dept = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'العمليات',
            'type' => 'surgery',
            'room_number' => 'OR-1',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'OR-ZCP',
            'is_active' => true,
        ]);
        $docUser = User::factory()->create();
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $dept->id,
            'hospital_id' => $hospital->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'بورد',
            'license_number' => 'DOC-ZCP-1',
            'type' => 'surgeon',
            'is_active' => true,
        ]);
        $patientUser = User::factory()->create(['name' => 'مريضة فئة A']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'national_id' => '1122334455',
            'insurance_type' => 'hi',
            'copay_percentage' => 0,
        ]);
        $op = SurgicalOperation::create([
            'name' => 'عملية اختبار ضمان',
            'category' => 'الجراحة العامة',
            'fee' => 3500000,
            'is_active' => true,
        ]);

        $surgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $dept->id,
            'surgical_operation_id' => $op->id,
            'surgery_type' => $op->name,
            'surgery_fee' => 3500000,
            'insurance_type' => 'hi',
            'copay_percentage' => 0,
            'surgery_fee_paid' => 'pending',
            'surgery_fee_paid_amount' => 0,
            'scheduled_date' => now()->format('Y-m-d'),
            'scheduled_time' => '10:00',
            'status' => 'scheduled',
            'is_inpatient' => false,
        ]);

        // 1. syncPaymentStatus() must NOT auto-mark surgery_fee_paid = 'paid' before claim payment
        $surgery->syncPaymentStatus();
        $this->assertEquals('pending', $surgery->fresh()->surgery_fee_paid);
        $this->assertFalse($surgery->fresh()->getFinancialClearanceSummary()['cleared']);

        // 2. Simulate legacy broken state: paid with only 130,000 insurance_share (missing 3,500,000)
        $surgery->forceFill(['surgery_fee_paid' => 'paid', 'payment_status' => 'paid'])->save();
        Payment::create([
            'surgery_id' => $surgery->id,
            'patient_id' => $patient->id,
            'cashier_id' => $admin->id,
            'payment_type' => 'surgery',
            'amount' => 100000,
            'patient_share' => 100000,
            'insurance_share' => 130000,
            'total_amount' => 230000,
            'insurance_type' => 'hi',
            'copay_percentage' => 0,
            'payment_method' => 'cash',
            'paid_at' => now(),
        ]);

        $this->artisan('surgeries:fix-zero-copay-claims')->assertSuccessful();

        $this->assertEquals('pending', $surgery->fresh()->surgery_fee_paid);
        $this->assertEquals('partial', $surgery->fresh()->payment_status);

        // 3. Cashier opens payment form -> sees surgery fee ready for insurance claim, and submits it
        $this->actingAs($admin)
            ->get(route('cashier.surgeries.payment.form', $surgery))
            ->assertOk()
            ->assertSee('pay_surgery');

        $this->actingAs($admin)
            ->post(route('cashier.surgeries.payment.process', $surgery), [
                'pay_surgery' => 1,
                'payment_method' => 'cash',
                'amount' => 0,
            ])
            ->assertRedirect();

        $claimPayment = Payment::where('surgery_id', $surgery->id)
            ->where('insurance_share', 3500000)
            ->first();
        $this->assertNotNull($claimPayment);
        $this->assertEquals(0.0, (float) $claimPayment->amount);
        $this->assertEquals('paid', $surgery->fresh()->surgery_fee_paid);
        $this->assertFalse($surgery->fresh()->calculatePendingItemsBreakdown()['has_zero_copay_insurance_pending']);
    }

    public function test_amend_receipts_mode_updates_payment_journal_entry_and_surgery(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات',
            'owner_name' => 'الإدارة',
            'phone' => '07700000000',
            'address' => 'بغداد',
            'license_number' => 'HOSP-ZCP-2',
        ]);
        $dept = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'العمليات',
            'type' => 'surgery',
            'room_number' => 'OR-2',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'OR-ZCP-2',
            'is_active' => true,
        ]);
        $docUser = User::factory()->create();
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $dept->id,
            'hospital_id' => $hospital->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'بورد',
            'license_number' => 'DOC-ZCP-2',
            'type' => 'surgeon',
            'is_active' => true,
        ]);
        $patientUser = User::factory()->create(['name' => 'مريضة فئة A']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'national_id' => '2233445566',
            'insurance_type' => 'hi',
            'copay_percentage' => 0,
        ]);
        $op = SurgicalOperation::create([
            'name' => 'عملية تعديل وصل',
            'category' => 'الجراحة العامة',
            'fee' => 3500000,
            'is_active' => true,
        ]);

        $surgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $dept->id,
            'surgical_operation_id' => $op->id,
            'surgery_type' => $op->name,
            'surgery_fee' => 3500000,
            'insurance_type' => 'hi',
            'copay_percentage' => 0,
            'surgery_fee_paid' => 'paid',
            'surgery_fee_paid_amount' => 0,
            'scheduled_date' => now()->format('Y-m-d'),
            'scheduled_time' => '10:00',
            'status' => 'scheduled',
        ]);

        $payment = Payment::create([
            'surgery_id' => $surgery->id,
            'patient_id' => $patient->id,
            'cashier_id' => $admin->id,
            'payment_type' => 'surgery',
            'amount' => 100000,
            'patient_share' => 100000,
            'insurance_share' => 130000,
            'total_amount' => 230000,
            'insurance_type' => 'hi',
            'copay_percentage' => 0,
            'payment_method' => 'cash',
            'paid_at' => now(),
        ]);

        $hiAcc = Account::firstOrCreate(['code' => '132111'], ['name' => 'ذمم الضمان الصحي', 'type' => 'asset']);
        $liabAcc = Account::firstOrCreate(['code' => '2326111'], ['name' => 'وسيط أمانات المرضى', 'type' => 'liability']);
        $cashAcc = Account::firstOrCreate(['code' => '134112'], ['name' => 'صندوق مقبوضات الضمان', 'type' => 'asset']);

        $entry = JournalEntry::create([
            'entry_number' => 'JV-TEST-293',
            'date' => now(),
            'reference_type' => Payment::class,
            'reference_id' => $payment->id,
            'description' => 'قيد اختبار',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $admin->id,
        ]);
        JournalEntryLine::create(['journal_entry_id' => $entry->id, 'account_id' => $cashAcc->id, 'debit' => 100000, 'credit' => 0]);
        $claimLine = JournalEntryLine::create(['journal_entry_id' => $entry->id, 'account_id' => $hiAcc->id, 'debit' => 130000, 'credit' => 0]);
        $liabLine = JournalEntryLine::create(['journal_entry_id' => $entry->id, 'account_id' => $liabAcc->id, 'debit' => 0, 'credit' => 230000]);

        $this->artisan('surgeries:fix-zero-copay-claims --amend-receipts')->assertSuccessful();

        $this->assertEquals(3630000.0, (float) $payment->fresh()->insurance_share);
        $this->assertEquals(3730000.0, (float) $payment->fresh()->total_amount);
        $this->assertEquals(3630000.0, (float) $claimLine->fresh()->debit);
        $this->assertEquals(3730000.0, (float) $liabLine->fresh()->credit);
        $this->assertEquals('paid', $surgery->fresh()->surgery_fee_paid);
    }
}
