<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\SurgeryExtraService;
use App\Models\SurgeryLabTest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierSurgeryVoidAndReceiptTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Patient $patient;

    protected Surgery $surgery;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $hospital = Hospital::create([
            'name' => 'مستشفى الشفاء التخصصي',
            'owner_name' => 'د. أحمد',
            'phone' => '07700000000',
            'address' => 'بغداد',
            'license_number' => 'HOSP-TEST-001',
        ]);
        $department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'قسم الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '201',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'SURG01',
        ]);

        $doctorUser = User::factory()->create(['name' => 'د. جراح فحص']);
        $doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'department_id' => $department->id,
            'hospital_id' => $hospital->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'استشاري جراحة',
            'license_number' => 'DOC-TEST-123',
            'type' => 'surgeon',
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'مريضة تجريبية']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'insurance_type' => 'hi',
            'copay_percentage' => 15.00,
            'national_id' => '1234567890',
        ]);

        $room = Room::create([
            'room_number' => '501',
            'room_type' => 'regular',
            'floor' => 'الطابق الخامس',
            'daily_fee' => 200000,
            'status' => 'available',
            'beds_count' => 1,
            'has_bathroom' => true,
            'has_tv' => true,
            'has_ac' => true,
            'is_active' => true,
        ]);

        $this->surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $department->id,
            'surgery_type' => 'ناظور تشخيصي',
            'surgery_category' => 'major',
            'surgery_fee' => 400000,
            'original_surgery_fee' => 400000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => now(),
            'status' => 'completed',
            'payment_status' => 'paid',
            'surgery_fee_paid' => 'paid',
            'surgery_fee_paid_amount' => 400000,
            'room_id' => $room->id,
            'room_fee' => 0,
            'room_fee_paid_amount' => 0,
            'insurance_type' => 'hi',
            'copay_percentage' => 15.00,
        ]);
    }

    public function test_voiding_surgery_payment_returns_surgery_to_cashier_pending_list(): void
    {
        $extra = SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'name' => 'خدمة فندقية خاصة',
            'price' => 20000,
            'quantity' => 1,
            'total_amount' => 20000,
            'payment_status' => 'paid',
        ]);

        $payment = Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'receipt_number' => 'REC-TEST-001',
            'amount' => 20000,
            'total_amount' => 20000,
            'patient_share' => 20000,
            'insurance_share' => 0,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => "دفع رسوم العملية الجراحية: ناظور تشخيصي (ID: #{$this->surgery->id})\nالعناصر المدفوعة:\n- خدمة إضافية: خدمة فندقية خاصة - مدفوع: 20,000 د.ع",
            'paid_at' => now(),
        ]);

        $extra->update(['payment_id' => $payment->id]);

        // Void the payment with rebill
        $response = $this->actingAs($this->admin)->post(route('cashier.payments.void', $payment->id), [
            'void_type' => 'rebill',
            'void_reason' => 'إعادة الفتح للتصحيح',
        ]);

        $response->assertRedirect(route('cashier.index'));

        // Refresh surgery and verify it is returned to pending
        $this->surgery->refresh();
        $this->assertEquals('pending', $this->surgery->payment_status);
        $this->assertEquals('pending', $extra->fresh()->payment_status);
        $this->assertNull($extra->fresh()->payment_id);

        // Verify surgery is visible in cashier surgeries index
        $cashierResponse = $this->actingAs($this->admin)->get(route('cashier.surgeries.index'));
        $cashierResponse->assertOk();
        $cashierResponse->assertSee($this->patient->user->name);
    }

    public function test_surgery_receipt_shows_accurate_amounts_without_bloated_fees(): void
    {
        $payment = Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'receipt_number' => 'REC-TEST-002',
            'amount' => 30000,
            'total_amount' => 30000,
            'patient_share' => 30000,
            'insurance_share' => 0,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => "دفع رسوم العملية الجراحية: ناظور تشخيصي (ID: #{$this->surgery->id})\nالعناصر المدفوعة:\n- أجور الغرفة والإقامة (مشمولة بالكامل ضمن باقة العملية - 0 د.ع)\n- خدمة إضافية: خدمات فندقية - مدفوع: 30,000 د.ع\n- حصة المريض: 30,000 د.ع",
            'paid_at' => now(),
        ]);

        $receiptResponse = $this->actingAs($this->admin)->get(route('cashier.receipt', $payment->id));
        $receiptResponse->assertOk();
        $receiptResponse->assertSee('30,000');
        // It should NOT show the unbilled 400,000 surgery fee in the table
        $receiptResponse->assertDontSee('400,000');
    }

    public function test_cashier_self_healing_reconciles_past_voided_surgeries(): void
    {
        // Simulate a surgery where payment was voided in the past but DB still has stale 'paid' status
        $extra = SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'name' => 'خدمة قديمة',
            'price' => 50000,
            'quantity' => 1,
            'total_amount' => 50000,
            'payment_status' => 'paid',
        ]);

        $voidedPayment = Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'receipt_number' => 'REC-VOIDED-003',
            'amount' => 450000,
            'total_amount' => 450000,
            'patient_share' => 450000,
            'insurance_share' => 0,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => "دفع رسوم العملية الجراحية: ناظور تشخيصي (ID: #{$this->surgery->id})\nالعناصر المدفوعة:\n- رسوم العملية الجراحية (مشمولة بالكامل) - مدفوع: 400,000 د.ع\n- خدمة إضافية: خدمة قديمة - مدفوع: 50,000 د.ع",
            'paid_at' => now()->subDay(),
            'voided_at' => now()->subHours(2),
            'void_reason' => 'إعادة الفتح للتصحيح على هوستنجر',
            'void_type' => 'rebill',
        ]);

        $extra->update(['payment_id' => $voidedPayment->id]);

        // At this point, the surgery still has stale status
        $this->surgery->update([
            'payment_status' => 'paid',
            'surgery_fee_paid' => 'paid',
            'surgery_fee_paid_amount' => 400000,
        ]);

        // Now cashier visits cashier.surgeries.index
        $response = $this->actingAs($this->admin)->get(route('cashier.surgeries.index'));
        $response->assertOk();

        // Verify that self-healing automatically fixed the surgery
        $this->surgery->refresh();
        $this->assertEquals('pending', $this->surgery->payment_status);
        $this->assertEquals(0, (float) $this->surgery->surgery_fee_paid_amount);
        $this->assertEquals('pending', $extra->fresh()->payment_status);

        // Verify patient is now visible in the list
        $response->assertSee($this->patient->user->name);
    }

    public function test_surgeries_paid_archive_renders_without_error_when_payment_paid_at_is_null(): void
    {
        // Payment with paid_at = null
        Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'receipt_number' => 'REC-NULL-DATE',
            'amount' => 50000,
            'total_amount' => 50000,
            'patient_share' => 50000,
            'insurance_share' => 0,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => 'دفعة تجريبية بدون تاريخ دفع محدد',
            'paid_at' => null,
        ]);

        $response = $this->actingAs($this->admin)->get(route('cashier.surgeries.paid'));
        $response->assertOk();
        $response->assertSee('REC-NULL-DATE');
    }

    public function test_smart_reopen_and_partial_refund_for_cancelled_surgery_with_executed_services(): void
    {
        // 1. إنشاء وصل دفع مركب للعملية
        $payment = Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'receipt_number' => 'REC-PARTIAL-001',
            'amount' => 765000,
            'total_amount' => 765000,
            'patient_share' => 765000,
            'insurance_share' => 0,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => "دفع رسوم العملية الجراحية: استئصال اللوزتين (ID: #{$this->surgery->id})\nالعناصر المدفوعة:\n- رسوم العملية الجراحية (الأساسية والإضافية) - مدفوع: 650,000 د.ع\n- تحليل: HBsAg screen (غير مشمول بالعملية - 10,000 د.ع)\n- تحليل: HIV screen (غير مشمول بالعملية - 15,000 د.ع)\n- تحليل: Hepatitis C Virus Screen (غير مشمول بالعملية - 15,000 د.ع)\n- خدمة إضافية: اجور فتح طبلة - مدفوع: 75,000 د.ع",
            'paid_at' => now(),
        ]);

        $this->surgery->update([
            'status' => 'cancelled',
            'surgery_fee_paid_amount' => 650000,
            'surgery_fee_paid' => 'paid',
        ]);

        // 2. التحقق من عرض نموذج التسوية الذكي
        $formResponse = $this->actingAs($this->admin)->get(route('cashier.payments.void.form', $payment->id));
        $formResponse->assertOk();
        $formResponse->assertSee('تسوية واسترجاع جزئي للبنود');
        $formResponse->assertSee('HBsAg screen');
        $formResponse->assertSee('اجور فتح طبلة');

        // 3. تنفيذ الاسترجاع الجزئي لرسوم العملية فقط (650,000) واستبقاء التحاليل وفتح الطبلة (115,000)
        $voidResponse = $this->actingAs($this->admin)->post(route('cashier.payments.void', $payment->id), [
            'void_type' => 'partial_refund',
            'void_reason' => 'إلغاء العملية الجراحية مع استبقاء أجور التحاليل المنفذة وفتح الطبلة',
            'refund_amount' => 650000,
            'refund_payment_method' => 'cash',
            'refunded_items' => [
                'رسوم العملية الجراحية (الأساسية والإضافية) (650,000 د.ع)',
            ],
            'retained_items' => [
                'تحليل: HBsAg screen (10,000 د.ع)',
                'تحليل: HIV screen (15,000 د.ع)',
                'تحليل: Hepatitis C Virus Screen (15,000 د.ع)',
                'خدمة إضافية: اجور فتح طبلة (75,000 د.ع)',
            ],
        ]);

        $refundPayment = Payment::where('amount', -650000)->where('surgery_id', $this->surgery->id)->first();
        $this->assertNotNull($refundPayment);
        $voidResponse->assertRedirect(route('cashier.receipt.print', $refundPayment->id));

        // 4. مطابقة الحسابات
        $this->assertEquals('partial_refund', $payment->fresh()->void_type);
        $this->assertEquals(0, (float) $this->surgery->fresh()->surgery_fee_paid_amount);

        // مجموع المدفوع ناقص المسترجع للعملية أصبح 115,000 د.ع بالضبط لصالح المستشفى
        $netCashPaid = Payment::where('surgery_id', $this->surgery->id)->sum('amount');
        $this->assertEquals(115000, (float) $netCashPaid);

        // 5. التحقق من طباعة سند الاسترجاع والتسوية
        $printResponse = $this->actingAs($this->admin)->get(route('cashier.receipt.print', $refundPayment->id));
        $printResponse->assertOk();
        $printResponse->assertSee('سند استرجاع مالي وتسوية');
        $printResponse->assertSee('REC-PARTIAL-001');
        $printResponse->assertSee('650,000');
        $printResponse->assertSee('الخدمات المنفذة المستبقاة بالمستشفى');
    }

    public function test_discharged_surgery_reopened_for_rebill_appears_in_cashier_and_allows_repayment(): void
    {
        $payment = Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'receipt_number' => 'REC-DISCHARGED-REOPEN',
            'amount' => 400000,
            'total_amount' => 400000,
            'patient_share' => 400000,
            'insurance_share' => 0,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => "دفع رسوم العملية الجراحية: ناظور تشخيصي (ID: #{$this->surgery->id})",
            'paid_at' => now(),
        ]);

        // المريض مخرّج نهائياً ومكتمل الدفع
        $this->patient->update(['insurance_type' => 'none']);
        $this->surgery->update([
            'insurance_type' => 'none',
            'status' => 'completed',
            'payment_status' => 'paid',
            'surgery_fee_paid' => 'paid',
            'surgery_fee_paid_amount' => 400000,
            'discharged_at' => now(),
        ]);

        // إعادة فتح الوصل للتصحيح (rebill)
        $this->actingAs($this->admin)->post(route('cashier.payments.void', $payment->id), [
            'void_type' => 'rebill',
            'void_reason' => 'إعادة فتح لإعادة التسديد',
        ])->assertRedirect();

        $this->assertEquals('pending', $this->surgery->fresh()->payment_status);

        // يظهر المريض في شاشة كاشير العمليات رغم وجود discharged_at
        $indexResponse = $this->actingAs($this->admin)->get(route('cashier.surgeries.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee($this->patient->user->name);

        // يفتح نموذج الدفع بدون إعادة توجيه
        $paymentPage = $this->actingAs($this->admin)->get(route('cashier.surgeries.payment.form', $this->surgery));
        $paymentPage->assertOk();

        // يقبل إعادة التسديد
        $payResponse = $this->actingAs($this->admin)->post(route('cashier.surgeries.payment.process', $this->surgery), [
            'pay_surgery' => '1',
            'pay_room' => '1',
            'amount' => $this->surgery->getTotalSurgeryPatientFee(),
            'payment_method' => 'cash',
        ]);
        $payResponse->assertSessionHasNoErrors();
        $payResponse->assertRedirect();
        $this->assertEquals('paid', $this->surgery->fresh()->surgery_fee_paid);
        $this->assertEquals(400000, (float) $this->surgery->fresh()->surgery_fee_paid_amount);
    }

    public function test_cancelled_surgery_refund_processes_deductions_and_package_inclusion(): void
    {
        // 1. Initial paid payment for surgery
        Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'receipt_number' => 'REC-ORIG-001',
            'amount' => 500000,
            'total_amount' => 500000,
            'patient_share' => 500000,
            'insurance_share' => 0,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => 'أجور عملية جراحية',
            'paid_at' => now(),
        ]);

        $this->surgery->update([
            'status' => 'cancelled',
            'surgery_fee' => 500000,
            'surgery_fee_paid' => 'paid',
            'surgery_fee_paid_amount' => 500000,
            'payment_status' => 'paid',
        ]);

        $extra = SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'name' => 'فتح طبلة واستشارة',
            'price' => 50000,
            'quantity' => 1,
            'total_amount' => 50000,
            'payment_status' => 'pending',
        ]);

        $labModel = \App\Models\LabTest::create([
            'name' => 'تحليل سكر تراكمي',
            'code' => 'HBA1C',
            'price' => 20000,
            'cost' => 5000,
            'is_active' => true,
        ]);

        $surgeryLab = SurgeryLabTest::create([
            'surgery_id' => $this->surgery->id,
            'lab_test_id' => $labModel->id,
            'payment_status' => 'pending',
            'status' => 'pending',
            'included_deductible_price' => 20000,
        ]);

        // 2. Access refund payment form
        $getRes = $this->actingAs($this->admin)->get(route('cashier.surgeries.payment.form', $this->surgery));
        $getRes->assertOk();
        $getRes->assertSee('بطاقة تسوية واحتساب استرجاع العملية الملغاة');

        // 3. Process refund: extra is unbundled (deducted 50k), lab is included in package (0 deduction)
        $postRes = $this->actingAs($this->admin)->post(route('cashier.surgeries.payment.refund', $this->surgery), [
            'pay_extra_services' => [$extra->id],
            'pay_lab_tests' => [$surgeryLab->id],
            'package_included' => [
                'lab' => [$surgeryLab->id => '1'], // included -> 0 deduction
                'extra' => [$extra->id => '0'],     // unbundled -> 50k deduction
            ],
            'payment_method' => 'cash',
            'refund_reason' => 'إلغاء العملية بطلب المريض واستقطاع الفحوصات',
        ]);

        $postRes->assertSessionHasNoErrors();
        $postRes->assertRedirect();

        // 4. Verification: Net refund = 500,000 - 50,000 = 450,000 IQD (stored as negative -450,000)
        $refundPayment = Payment::where('surgery_id', $this->surgery->id)
            ->where('amount', '<', 0)
            ->first();

        $this->assertNotNull($refundPayment);
        $this->assertEquals(-450000, (float) $refundPayment->amount);
        $this->assertEquals('paid', $extra->fresh()->payment_status);
        $this->assertEquals('paid', $surgeryLab->fresh()->payment_status);
        $this->assertEquals('refunded', $this->surgery->fresh()->payment_status);
        $this->assertEquals('refunded', $this->surgery->fresh()->surgery_fee_paid);
        $this->assertEquals('cancelled', $this->surgery->fresh()->status);
    }

    public function test_discount_refund_keeps_original_receipt_intact_and_issues_negative_voucher(): void
    {
        $paidAt = now()->subDay();
        $originalPayment = Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'receipt_number' => 'REC-DISC-001',
            'amount' => 10000000,
            'total_amount' => 10000000,
            'patient_share' => 10000000,
            'insurance_share' => 0,
            'payment_method' => 'card',
            'payment_type' => 'surgery',
            'description' => 'دفع رسوم العملية الجراحية',
            'paid_at' => $paidAt,
        ]);

        $response = $this->actingAs($this->admin)->post(route('cashier.payments.void', $originalPayment->id), [
            'void_type' => 'discount_refund',
            'refund_amount' => 1000000,
            'discount_doctor_name' => 'د. أحمد الجراح',
            'refund_payment_method' => 'cash',
            'void_reason' => 'خصم بأمر الطبيب المعالج بعد التسديد',
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $freshOriginal = $originalPayment->fresh();
        $this->assertEquals('REC-DISC-001', $freshOriginal->receipt_number);
        $this->assertNotNull($freshOriginal->paid_at);
        $this->assertNull($freshOriginal->voided_at);
        $this->assertStringContainsString('د. أحمد الجراح', (string) $freshOriginal->notes);

        $discountVoucher = Payment::where('original_receipt_number', 'REC-DISC-001')
            ->where('amount', '<', 0)
            ->first();

        $this->assertNotNull($discountVoucher);
        $this->assertEquals(-1000000, (float) $discountVoucher->amount);
        $this->assertEquals('cash', $discountVoucher->payment_method);
    }

    public function test_voided_receipts_report_renders_official_print_view(): void
    {
        $payment = Payment::create([
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'receipt_number' => 'REC-VOID-REP-01',
            'amount' => 75000,
            'total_amount' => 75000,
            'patient_share' => 75000,
            'insurance_share' => 0,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => 'وصل اختبار ملغي',
            'paid_at' => now(),
        ]);

        \App\Models\PaymentVoidLog::create([
            'payment_id' => $payment->id,
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->admin->id,
            'voided_by' => $this->admin->id,
            'receipt_number' => 'REC-VOID-REP-01',
            'amount' => 75000,
            'void_type' => 'refund',
            'void_reason' => 'إلغاء بطلب المريض',
        ]);

        $indexResp = $this->actingAs($this->admin)->get(route('cashier.surgeries.index'));
        $indexResp->assertOk();
        $indexResp->assertSee(route('cashier.surgeries.voided-report'), false);

        $reportResp = $this->actingAs($this->admin)->get(route('cashier.surgeries.voided-report'));
        $reportResp->assertOk();
        $reportResp->assertSee('كشف الوصولات الملغاة والمسترجعة — كاشير العمليات');
        $reportResp->assertSee('REC-VOID-REP-01');
        $reportResp->assertSee('إلغاء بطلب المريض');
        $reportResp->assertSee('75,000');
    }
}
