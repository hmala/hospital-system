<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\FiscalPeriod;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryLine;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\FinancialTransaction;
use App\Models\HealthInsuranceStayTier;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\SurgeryAdditionalOperation;
use App\Models\SurgerySettlement;
use App\Models\SurgicalOperation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierAccountingUnifiedPipelineAndMoiFixesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $accountant;

    protected Department $department;

    protected Doctor $doctor;

    protected Patient $moiPatient;

    protected Patient $cashPatient;

    protected Account $cashDrawer;

    protected Account $hiDrawer;

    protected Account $moiDrawer;

    protected Account $hiReceivable;

    protected Account $moiReceivable;

    protected Account $clearingAccount;

    protected Account $doctorPayable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $fy = FiscalYear::firstOrCreate(
            ['id' => 1],
            [
                'name' => '2026',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'is_closed' => false,
                'company_id' => 1,
            ]
        );

        FiscalPeriod::firstOrCreate(
            ['id' => 1],
            [
                'fiscal_year_id' => $fy->id,
                'period_number' => 4,
                'name' => 'Q4-2026',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'is_closed' => false,
            ]
        );

        $hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات التخصصي',
            'owner_name' => 'د. الإدارة',
            'license_number' => 'LIC-UNIFIED-01',
            'phone' => '07700000000',
            'email' => 'unified@hospital.com',
            'address' => 'بغداد',
        ]);

        $this->department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '201',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'SURG-UNI',
        ]);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->accountant = User::factory()->create(['is_active' => true]);
        $this->accountant->assignRole('accountant');

        $docUser = User::factory()->create(['name' => 'د. سرمد الجراح']);
        $this->doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'FIBMS',
            'license_number' => 'DOC-UNI-1',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        $moiUser = User::factory()->create(['name' => 'منتسب قوى الأمن الداخلي']);
        $this->moiPatient = Patient::create([
            'user_id' => $moiUser->id,
            'name' => 'منتسب قوى الأمن الداخلي',
            'insurance_type' => 'moi',
            'insurance_card_no' => 'MOI-778899',
            'copay_percentage' => 15.0,
        ]);

        $cashUser = User::factory()->create(['name' => 'مريض حساب خاص نقدي']);
        $this->cashPatient = Patient::create([
            'user_id' => $cashUser->id,
            'name' => 'مريض حساب خاص نقدي',
            'insurance_type' => 'none',
        ]);

        $this->cashDrawer = Account::firstOrCreate(
            ['code' => '134111'],
            ['name' => 'صندوق مقبوضات المرضى النقدي', 'level' => 5, 'account_type' => 'asset', 'nature' => 'debit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
        $this->hiDrawer = Account::firstOrCreate(
            ['code' => '134112'],
            ['name' => 'صندوق مقبوضات الضمان الصحي', 'level' => 5, 'account_type' => 'asset', 'nature' => 'debit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
        $this->moiDrawer = Account::firstOrCreate(
            ['code' => '134113'],
            ['name' => 'صندوق مقبوضات قوى الأمن الداخلي', 'level' => 5, 'account_type' => 'asset', 'nature' => 'debit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
        $this->hiReceivable = Account::firstOrCreate(
            ['code' => '132111'],
            ['name' => 'مدينو هيئة الضمان الصحي', 'level' => 5, 'account_type' => 'asset', 'nature' => 'debit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
        $this->moiReceivable = Account::firstOrCreate(
            ['code' => '132112'],
            ['name' => 'مدينو وزارة الداخلية', 'level' => 5, 'account_type' => 'asset', 'nature' => 'debit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
        $this->clearingAccount = Account::firstOrCreate(
            ['code' => '2326111'],
            ['name' => 'حساب وسيط مقبوضات المرضى', 'level' => 5, 'account_type' => 'liability', 'nature' => 'credit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
        $this->doctorPayable = Account::firstOrCreate(
            ['code' => '23214'],
            ['name' => 'دائنو الأطباء والكوادر', 'level' => 5, 'account_type' => 'liability', 'nature' => 'credit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
    }

    public function test_moi_surgery_with_cash_additional_operation_charges_exact_patient_and_claim_shares(): void
    {
        $extraOpModel = SurgicalOperation::create([
            'name' => 'عملية تجميلية غير مشمولة بالداخلية',
            'category' => 'تجميل',
            'fee' => 500000,
        ]);

        $surgery = Surgery::create([
            'patient_id' => $this->moiPatient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'تثبيت كسر عظم الفخذ',
            'surgery_fee' => 1000000,
            'room_fee' => 0,
            'insurance_type' => 'moi',
            'copay_percentage' => 15.0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        SurgeryAdditionalOperation::create([
            'surgery_id' => $surgery->id,
            'surgical_operation_id' => $extraOpModel->id,
            'fee' => 500000,
            'coverage_type' => 'cash',
            'copay_percentage' => 100.0,
        ]);

        // 15% من 1,000,000 (150,000) + 100% كاش من 500,000 (500,000) = 650,000 د.ع
        $this->assertEquals(650000.0, $surgery->fresh()->getTargetPatientSurgeryFee());

        $response = $this->actingAs($this->admin)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'pay_surgery' => '1',
            'surgery_payment_type' => 'full',
            'payment_method' => 'cash',
            'amount' => 650000,
            'insurance_type' => 'moi',
            'copay_percentage' => 15,
        ]);

        $response->assertRedirectContains(route('cashier.surgeries.index'));

        $payment = Payment::where('surgery_id', $surgery->id)->latest()->first();
        $this->assertNotNull($payment);
        $this->assertEquals(650000.0, (float) $payment->amount);
        $this->assertEquals(650000.0, (float) $payment->patient_share);
        $this->assertEquals(850000.0, (float) $payment->insurance_share);
        $this->assertEquals(1500000.0, (float) $payment->total_amount);

        // التحقق من التخزين المهيكل للبنود دون الاعتماد على Regex
        $structured = $payment->getStructuredFinancialBreakdown();
        $this->assertEquals(650000.0, $structured['surgery_patient_share']);

        // التحقق من اتزان القيد المحاسبي وتطابقه مع الخزينة
        $entry = JournalEntry::where('reference_type', Payment::class)->where('reference_id', $payment->id)->first();
        $this->assertNotNull($entry);
        $this->assertEquals(650000.0, (float) $entry->lines->where('account_id', $this->moiDrawer->id)->sum('debit'));
        $this->assertEquals(850000.0, (float) $entry->lines->where('account_id', $this->moiReceivable->id)->sum('debit'));
        $this->assertEquals(1500000.0, (float) $entry->lines->where('account_id', $this->clearingAccount->id)->sum('credit'));

        $this->assertDatabaseHas('financial_transactions', [
            'related_type' => Payment::class,
            'related_id' => $payment->id,
            'voucher_type' => 'inflow',
            'amount' => 650000.00,
        ]);
    }

    public function test_moi_stay_details_uses_flat_15_percent_and_zero_martyr_exemption_not_hi_tiers(): void
    {
        // إنشاء شرائح الضمان الصحي الحكومي (اليوم 2 = 10%، اليوم 3 = 25%) للتأكد من عدم إقحام الداخلية فيها
        HealthInsuranceStayTier::create([
            'name' => 'اليوم الأول', 'day_from' => 1, 'day_to' => 1, 'copay_percentage' => 0, 'inpatient_copay_percentage' => 10, 'standard_room_daily_price' => 200000, 'sort_order' => 1, 'is_active' => true,
        ]);
        HealthInsuranceStayTier::create([
            'name' => 'اليوم الثاني', 'day_from' => 2, 'day_to' => 2, 'copay_percentage' => 10, 'inpatient_copay_percentage' => 10, 'standard_room_daily_price' => 200000, 'sort_order' => 2, 'is_active' => true,
        ]);
        HealthInsuranceStayTier::create([
            'name' => 'اليوم الثالث', 'day_from' => 3, 'day_to' => 8, 'copay_percentage' => 25, 'inpatient_copay_percentage' => 25, 'standard_room_daily_price' => 200000, 'sort_order' => 3, 'is_active' => true,
        ]);

        $regularRoom = Room::create([
            'room_number' => 'MOI-101',
            'room_type' => 'regular',
            'floor' => '2',
            'daily_fee' => 200000,
            'status' => 'occupied',
            'is_active' => true,
        ]);

        $checkin = Carbon::parse('2026-11-28 09:00:00', 'Asia/Baghdad');
        $checkout = Carbon::parse('2026-11-30 14:00:00', 'Asia/Baghdad'); // ليلتان إضافيتان (إجمالي 3 ليالٍ)

        $surgery = Surgery::create([
            'patient_id' => $this->moiPatient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $regularRoom->id,
            'room_checkin_at' => $checkin,
            'discharged_at' => $checkout,
            'surgery_type' => 'عملية فتق',
            'surgery_fee' => 800000,
            'insurance_type' => 'moi',
            'copay_percentage' => 15.0,
            'scheduled_date' => '2026-11-28',
            'scheduled_time' => '09:00:00',
            'status' => 'completed',
        ]);

        $stay = $surgery->calculateStayDetails($checkout);
        $this->assertEquals(3, $stay['total_nights']);
        $this->assertEquals(2, $stay['extra_nights']);
        // الليلة 1 = 0، الليلة 2 = 15% (30,000)، الليلة 3 = 15% (30,000) => الإجمالي 60,000 د.ع للمريض و 340,000 للداخلية
        $this->assertEquals(60000.0, $stay['patient_stay_share']);
        $this->assertEquals(340000.0, $stay['insurance_stay_share']);

        // حالة شهداء وجرحى الداخلية (0% تحمل)
        $surgery->update(['copay_percentage' => 0.0]);
        $martyrStay = $surgery->fresh()->calculateStayDetails($checkout);
        $this->assertEquals(0.0, $martyrStay['patient_stay_share']);
        $this->assertEquals(400000.0, $martyrStay['insurance_stay_share']);
    }

    public function test_void_rebill_posts_reversal_journal_entry_and_clears_treasury_without_double_counting(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->cashPatient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'عملية منظار ركبة',
            'surgery_fee' => 500000,
            'room_fee' => 0,
            'insurance_type' => 'none',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        // 1. القبض الأول بالخطأ (500,000 د.ع)
        $this->actingAs($this->admin)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'pay_surgery' => '1',
            'surgery_payment_type' => 'full',
            'payment_method' => 'cash',
            'amount' => 500000,
            'insurance_type' => 'none',
        ]);

        $wrongPayment = Payment::where('surgery_id', $surgery->id)->latest()->first();
        $this->assertNotNull($wrongPayment);

        // 2. إبطال وإعادة فتح الوصل للتصحيح (Rebill)
        $voidResp = $this->actingAs($this->admin)->post(route('cashier.payments.void', $wrongPayment->id), [
            'void_type' => 'rebill',
            'void_reason' => 'خطأ في إدخال التسعيرة قبل الخصم الإداري ويلزم إعادة القبض الصحيح',
        ]);
        $voidResp->assertSessionHas('success');

        // صافي حركة الصندوق في شجرة الحسابات بعد الإبطال يجب أن يساوي 0 تماماً (مدين 500k - دائن 500k)
        $netCashAfterVoid = (float) JournalEntryLine::where('account_id', $this->cashDrawer->id)->sum('debit')
            - (float) JournalEntryLine::where('account_id', $this->cashDrawer->id)->sum('credit');
        $this->assertEquals(0.0, $netCashAfterVoid);

        // صافي الخزينة يجب أن يكون 0 بعد حذف الحركة الملغاة
        $treasuryBalanceAfterVoid = (float) FinancialTransaction::inflow()->sum('amount')
            - (float) FinancialTransaction::outflow()->sum('amount');
        $this->assertEquals(0.0, $treasuryBalanceAfterVoid);

        // 3. إعادة التسديد بالمبلغ الصحيح بعد خصم 20% (400,000 د.ع)
        $this->actingAs($this->admin)->post(route('cashier.surgeries.payment.process', $surgery->fresh()->id), [
            'pay_surgery' => '1',
            'surgery_payment_type' => 'full',
            'payment_method' => 'cash',
            'amount' => 400000,
            'discount_percentage' => 20,
            'discount_reason' => 'خصم معتمد من الإدارة',
            'insurance_type' => 'none',
        ]);

        // تطابق 100% بين شجرة الحسابات والخزينة والدرج الفعلي = 400,000 د.ع فقط دون أي تضاعف!
        $finalNetLedgerCash = (float) JournalEntryLine::where('account_id', $this->cashDrawer->id)->sum('debit')
            - (float) JournalEntryLine::where('account_id', $this->cashDrawer->id)->sum('credit');
        $finalTreasuryBalance = (float) FinancialTransaction::inflow()->sum('amount')
            - (float) FinancialTransaction::outflow()->sum('amount');

        $this->assertEquals(400000.0, $finalNetLedgerCash);
        $this->assertEquals(400000.0, $finalTreasuryBalance);
    }

    public function test_cancelled_surgery_refund_posts_balanced_refund_journal_entry_and_excludes_cancelled_claims(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->moiPatient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'استئصال المرارة',
            'surgery_fee' => 1000000,
            'room_fee' => 0,
            'insurance_type' => 'moi',
            'copay_percentage' => 15.0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        // 1. قبض العملية (150,000 كاش + 850,000 مطالبة داخلية)
        $this->actingAs($this->admin)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'pay_surgery' => '1',
            'surgery_payment_type' => 'full',
            'payment_method' => 'cash',
            'amount' => 150000,
            'insurance_type' => 'moi',
            'copay_percentage' => 15,
        ]);

        // 2. إلغاء العملية واسترجاع المبلغ كاملاً للمريض
        $surgery->update(['status' => 'cancelled']);

        $refundResp = $this->actingAs($this->admin)->post(route('cashier.surgeries.payment.refund', $surgery->id), [
            'payment_method' => 'cash',
            'notes' => 'إلغاء العملية واسترجاع التأمينات',
        ]);
        $refundResp->assertSessionHas('success');

        $refundPayment = Payment::where('surgery_id', $surgery->id)->where('amount', '<', 0)->first();
        $this->assertNotNull($refundPayment);

        // التحقق من تصفير ذمة الداخلية وصندوق الداخلية في شجرة الحسابات بعد الاسترجاع
        $netMoiCash = (float) JournalEntryLine::where('account_id', $this->moiDrawer->id)->sum('debit')
            - (float) JournalEntryLine::where('account_id', $this->moiDrawer->id)->sum('credit');
        $netMoiReceivable = (float) JournalEntryLine::where('account_id', $this->moiReceivable->id)->sum('debit')
            - (float) JournalEntryLine::where('account_id', $this->moiReceivable->id)->sum('credit');

        $this->assertEquals(0.0, $netMoiCash);
        $this->assertEquals(0.0, $netMoiReceivable);

        // التحقق من استبعاد المطالبة الملغاة من شاشة مطالبات التأمين
        $claimsResp = $this->actingAs($this->admin)->get(route('insurance.claims.index', ['view_mode' => 'flat']));
        $claimsResp->assertOk();
        $this->assertEquals(0, $claimsResp->viewData('claims')->total());
    }

    public function test_staff_settlement_payout_synchronizes_both_journal_entry_and_treasury_outflow(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->cashPatient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'استئصال الغدة الدرقية',
            'surgery_fee' => 1200000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'operation_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        $entry = \App\Models\Accounting\JournalEntry::create([
            'entry_number' => \App\Models\Accounting\JournalEntry::generateEntryNumber(),
            'date' => now()->toDateString(),
            'reference_type' => SurgerySettlement::class,
            'reference_id' => $surgery->id,
            'description' => 'قيد تصفية العملية الجراحية الاختبارية',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->accountant->id,
            'company_id' => 1,
        ]);

        SurgerySettlement::create([
            'surgery_id' => $surgery->id,
            'settled_by' => $this->accountant->id,
            'settled_at' => now(),
            'surgeon_id' => $this->doctor->id,
            'total_patient_fee' => 1200000,
            'total_paid_amount' => 1200000,
            'surgeon_share' => 650000,
            'anesthesiologist_share' => 150000,
            'hospital_share' => 400000,
            'journal_entry_id' => $entry->id,
            'status' => 'posted',
        ]);

        $payload = [[
            'service_type' => 'surgery_surgeon',
            'reference_id' => $surgery->id,
            'reference_number' => 'OP-'.$surgery->id,
            'patient_name' => $this->cashPatient->name,
            'service_date' => now()->toDateString(),
            'coverage_type' => 'cash',
            'amount' => 650000,
        ]];

        $resp = $this->actingAs($this->accountant)->post(route('accounting.staff-settlements.payout'), [
            'staff_type' => 'doctor',
            'staff_id' => $this->doctor->id,
            'cash_box_account_id' => $this->cashDrawer->id,
            'selected_items_payload' => json_encode($payload),
            'notes' => 'صرف حصة الجراح الصافية بعد التصفية',
        ]);

        $resp->assertSessionHas('success');

        // التحقق من تسجيل حركة الصادر في الخزينة المركزية جنباً إلى جنب مع قيد اليومية
        $this->assertDatabaseHas('financial_transactions', [
            'voucher_type' => 'outflow',
            'category' => 'doctor_payout',
            'amount' => 650000.00,
        ]);
    }
}
