<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\ClearingSyncItem;
use App\Models\Accounting\CostCenter;
use App\Models\Accounting\FiscalPeriod;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\RevenueMapping;
use App\Models\Appointment;
use App\Models\ConsultationRevenue;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\HospitalExtraService;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\RadiologyType;
use App\Models\Request as MedicalRequest;
use App\Models\Surgery;
use App\Models\SurgeryExtraService;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitExtraService;
use App\Services\Accounting\FinancialRoutingService;
use Database\Seeders\AccountingDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingRevenueMappingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Hospital $hospital;

    protected Department $department;

    protected Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AccountingDatabaseSeeder::class);

        $this->user = User::factory()->create();
        $this->hospital = Hospital::first() ?? Hospital::create([
            'name' => 'مستشفى الكفائات الأهلي',
            'address' => 'بغداد',
            'phone' => '07700000000',
        ]);
        $this->department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'قسم الاستشارية العام',
            'type' => 'internal',
            'room_number' => '101',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);
        $this->patient = Patient::create([
            'user_id' => $this->user->id,
            'name' => 'مريض اختبار الربط',
        ]);
    }

    public function test_revenue_mappings_screen_and_hierarchical_upsert_work(): void
    {
        $sonar = RadiologyType::create([
            'main_category' => 'سونار',
            'subcategory' => 'سونار',
            'name' => 'سونار بطن وحوض',
            'code' => 'US-01',
            'base_price' => 25000,
            'is_active' => true,
        ]);

        $ecg = RadiologyType::create([
            'main_category' => 'إيكو',
            'subcategory' => 'تخطيط',
            'name' => 'تخطيط قلب ECG',
            'code' => 'ECG-01',
            'base_price' => 15000,
            'is_active' => true,
        ]);

        $sonarAcc = Account::where('code', '4312132')->firstOrFail();
        $echoParent = Account::where('code', '4312135')->firstOrFail();

        // إنشاء فرع مخصص بيد المستخدم كما طلب: 43121352 إيرادات تخطيط القلب
        $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $echoParent->id,
            'code' => '43121352',
            'name' => 'إيرادات تخطيط القلب',
        ])->assertRedirect(route('accounting.chart.index'));

        $ecgAcc = Account::where('code', '43121352')->firstOrFail();

        $this->actingAs($this->user)
            ->get(route('accounting.revenue-mappings.index', ['module' => 'radiology']))
            ->assertOk()
            ->assertSee('الأشعة والسونار والإيكو')
            ->assertSee('سونار بطن وحوض')
            ->assertSee('تخطيط قلب ECG');

        // ربط فئة سونار كاملة
        $this->actingAs($this->user)->postJson(route('accounting.revenue-mappings.upsert'), [
            'module' => 'radiology',
            'scope_type' => 'category',
            'scope_key' => 'سونار',
            'scope_label' => 'فئة: سونار',
            'account_id' => $sonarAcc->id,
        ])->assertOk()->assertJson(['success' => true]);

        // تخصيص خدمة مفردة: تخطيط قلب -> 43121352
        $this->actingAs($this->user)->postJson(route('accounting.revenue-mappings.upsert'), [
            'module' => 'radiology',
            'scope_type' => 'service_item',
            'scope_key' => (string) $ecg->id,
            'scope_label' => 'خدمة: تخطيط قلب ECG',
            'account_id' => $ecgAcc->id,
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame($sonarAcc->id, RevenueMapping::resolveFor('radiology', 'سونار', (string) $sonar->id)?->account_id);
        $this->assertSame($ecgAcc->id, RevenueMapping::resolveFor('radiology', 'إيكو', (string) $ecg->id)?->account_id);

        // الحماية: منع حذف أو إيقاف حساب مربوط بخدمة
        $this->actingAs($this->user)
            ->patch(route('accounting.chart.toggle', $ecgAcc->id))
            ->assertSessionHas('error');
        $this->assertTrue($ecgAcc->fresh()->is_active);
    }

    public function test_unified_multi_service_payment_splits_revenue_pro_rata_and_reverses_accurately(): void
    {
        $labAcc = Account::where('code', '4312121')->firstOrFail();
        $sonarAcc = Account::where('code', '4312132')->firstOrFail();
        $adminParent = Account::where('code', '43121')->firstOrFail();

        // فرع فتح طبلة ينشئه المستخدم
        $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $adminParent->id,
            'code' => '4312191',
            'name' => 'إيرادات فتح طبلة مريض',
        ])->assertRedirect();
        $fileAcc = Account::where('code', '4312191')->firstOrFail();

        $labTest = LabTest::create([
            'main_category' => 'المختبر',
            'subcategory' => 'Biochemistry',
            'name' => 'فحص سكر الدم',
            'code' => 'GLU',
            'price' => 20000,
            'is_active' => true,
        ]);

        $sonar = RadiologyType::create([
            'main_category' => 'سونار',
            'subcategory' => 'سونار',
            'name' => 'سونار عام',
            'code' => 'US-GEN',
            'base_price' => 30000,
            'is_active' => true,
        ]);

        $extra = HospitalExtraService::create([
            'name' => 'فتح طبلة مريض',
            'code' => 'OPEN-FILE',
            'category' => 'administrative',
            'department' => 'general',
            'default_price' => 10000,
            'is_active' => true,
        ]);

        $labCc = CostCenter::where('code', '21')->first();
        $radCc = CostCenter::where('code', '22')->first();

        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'lab',
            'scope_type' => 'category',
            'scope_key' => 'Biochemistry',
            'account_id' => $labAcc->id,
            'cost_center_id' => $labCc?->id,
            'is_active' => true,
        ]);
        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'radiology',
            'scope_type' => 'category',
            'scope_key' => 'سونار',
            'account_id' => $sonarAcc->id,
            'cost_center_id' => $radCc?->id,
            'is_active' => true,
        ]);
        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'extra_service',
            'scope_type' => 'service_item',
            'scope_key' => (string) $extra->id,
            'account_id' => $fileAcc->id,
            'is_active' => true,
        ]);

        $visit = Visit::create([
            'patient_id' => $this->patient->id,
            'department_id' => $this->department->id,
            'visit_date' => now()->toDateString(),
            'visit_time' => '10:00:00',
            'visit_type' => 'checkup',
            'chief_complaint' => 'فحص دوري',
            'status' => 'scheduled',
        ]);

        // إجمالي قبل الخصم 60,000 (20k + 30k + 10k) -> بعد خصم 50% يصبح 30,000 (10k + 15k + 5k)
        $payment = Payment::create([
            'patient_id' => $this->patient->id,
            'receipt_number' => 'REC-MULTI-001',
            'amount' => 30000,
            'total_amount' => 60000,
            'patient_share' => 60000,
            'insurance_share' => 0,
            'discount_amount' => 30000,
            'insurance_type' => 'none',
            'payment_method' => 'cash',
            'payment_type' => 'lab',
            'paid_at' => now(),
        ]);

        MedicalRequest::create([
            'visit_id' => $visit->id,
            'type' => 'lab',
            'description' => 'طلب تحليل مختبر',
            'payment_status' => 'paid',
            'payment_id' => $payment->id,
            'details' => ['lab_test_ids' => [$labTest->id]],
        ]);
        MedicalRequest::create([
            'visit_id' => $visit->id,
            'type' => 'radiology',
            'description' => 'طلب سونار',
            'payment_status' => 'paid',
            'payment_id' => $payment->id,
            'details' => ['radiology_type_ids' => [$sonar->id]],
        ]);
        VisitExtraService::create([
            'visit_id' => $visit->id,
            'service_id' => $extra->id,
            'name' => $extra->name,
            'price' => 10000,
            'quantity' => 1,
            'total_amount' => 10000,
            'payment_status' => 'paid',
            'payment_id' => $payment->id,
        ]);

        $routing = app(FinancialRoutingService::class);
        $entry = $routing->recordPaymentReceipt($payment, $this->user->id);

        // المرحلة 1: قيد الكاشير الأصلي يظل نقياً عبر الوسيط 2326111
        $clearingId = Account::where('code', '2326111')->value('id');
        $this->assertTrue($entry->isBalanced());
        $this->assertEquals(30000.0, (float) $entry->lines->where('account_id', $clearingId)->sum('credit'));

        // المرحلة 2 (التلقائية): قيد التحويل من الوسيط (ClearingTransfer) يوزع الإيرادات على الـ 3 حسابات
        $transferEntry = JournalEntry::where('reference_type', 'ClearingTransfer')
            ->where('reference_id', $payment->id)
            ->first();
        $this->assertNotNull($transferEntry);
        $this->assertTrue($transferEntry->isBalanced());
        $this->assertEquals(30000.0, (float) $transferEntry->lines->where('account_id', $clearingId)->sum('debit'));
        $this->assertEquals(10000.0, (float) $transferEntry->lines->where('account_id', $labAcc->id)->sum('credit'));
        $this->assertEquals(15000.0, (float) $transferEntry->lines->where('account_id', $sonarAcc->id)->sum('credit'));
        $this->assertEquals(5000.0, (float) $transferEntry->lines->where('account_id', $fileAcc->id)->sum('credit'));
        $this->assertEquals(0.0, Account::find($clearingId)->getBalance());

        // استرجاع جزئي 6,000 د.ع (20%) -> يعكس 2326111 بقيد الاسترجاع + يعكس التحويل نسبياً (2k + 3k + 1k) بحيث يبقى الوسيط صفراً
        $refundPayment = Payment::create([
            'patient_id' => $this->patient->id,
            'receipt_number' => 'REF-MULTI-001',
            'original_receipt_number' => 'REC-MULTI-001',
            'amount' => -6000,
            'total_amount' => -6000,
            'insurance_type' => 'none',
            'payment_method' => 'cash',
            'payment_type' => 'lab',
            'paid_at' => now(),
        ]);

        $refEntry = $routing->recordRefundVoucher($refundPayment, $this->user->id);
        $this->assertNotNull($refEntry);
        $this->assertTrue($refEntry->isBalanced());
        $this->assertEquals(6000.0, (float) $refEntry->lines->where('account_id', $clearingId)->sum('debit'));

        $adjEntry = JournalEntry::where('reference_type', 'ClearingTransferReversal')
            ->where('reference_id', $refundPayment->id)
            ->first();
        $this->assertNotNull($adjEntry);
        $this->assertTrue($adjEntry->isBalanced());
        $this->assertEquals(2000.0, (float) $adjEntry->lines->where('account_id', $labAcc->id)->sum('debit'));
        $this->assertEquals(3000.0, (float) $adjEntry->lines->where('account_id', $sonarAcc->id)->sum('debit'));
        $this->assertEquals(1000.0, (float) $adjEntry->lines->where('account_id', $fileAcc->id)->sum('debit'));
        $this->assertEquals(0.0, Account::find($clearingId)->getBalance());
        $this->assertEquals(8000.0, $labAcc->fresh()->getBalance());
        $this->assertEquals(12000.0, $sonarAcc->fresh()->getBalance());
        $this->assertEquals(4000.0, $fileAcc->fresh()->getBalance());
    }

    public function test_appointment_payment_splits_doctor_share_and_mapped_clinic_revenue_and_retroactive_clears_2326111(): void
    {
        $dept = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'عيادة الباطنية',
            'type' => 'internal',
            'room_number' => '102',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        $docUser = User::factory()->create(['name' => 'د. أحمد']);
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $dept->id,
            'specialization' => 'باطنية',
            'qualification' => 'FICMS',
            'license_number' => 'DOC-REV-001',
            'phone' => '07700000002',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        $clinicAcc = Account::where('code', '431217')->firstOrFail();
        $docPayableAcc = Account::where('code', '232141')->firstOrFail();

        // 1. وصل قديم قبل الربط يدخل 2326111
        $labTest = LabTest::create([
            'main_category' => 'المختبر',
            'subcategory' => 'Hematology',
            'name' => 'CBC',
            'code' => 'CBC-1',
            'price' => 15000,
            'is_active' => true,
        ]);
        $visit = Visit::create([
            'patient_id' => $this->patient->id,
            'department_id' => $dept->id,
            'visit_date' => now()->toDateString(),
            'visit_time' => '10:00:00',
            'visit_type' => 'lab',
            'chief_complaint' => 'تحليل مختبري',
            'status' => 'scheduled',
        ]);

        $oldPayment = Payment::create([
            'patient_id' => $this->patient->id,
            'receipt_number' => 'OLD-LAB-01',
            'amount' => 15000,
            'total_amount' => 15000,
            'patient_share' => 15000,
            'insurance_share' => 0,
            'insurance_type' => 'none',
            'payment_method' => 'cash',
            'payment_type' => 'lab',
            'paid_at' => now(),
        ]);
        MedicalRequest::create([
            'visit_id' => $visit->id,
            'type' => 'lab',
            'description' => 'طلب تحليل قديم',
            'payment_status' => 'paid',
            'payment_id' => $oldPayment->id,
            'details' => ['lab_test_ids' => [$labTest->id]],
        ]);

        $routing = app(FinancialRoutingService::class);
        $oldEntry = $routing->recordPaymentReceipt($oldPayment, $this->user->id);
        $clearingId = Account::where('code', '2326111')->value('id');
        $this->assertEquals(15000.0, (float) $oldEntry->lines->where('account_id', $clearingId)->sum('credit'));

        // 2. الآن يربط المحاسب العيادة + فئة Hematology
        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'department',
            'scope_type' => 'service_item',
            'scope_key' => (string) $dept->id,
            'account_id' => $clinicAcc->id,
            'is_active' => true,
        ]);
        $hematologyAcc = Account::where('code', '4312122')->firstOrFail();
        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'lab',
            'scope_type' => 'category',
            'scope_key' => 'Hematology',
            'account_id' => $hematologyAcc->id,
            'is_active' => true,
        ]);

        // 3. وصل كشفية عيادة بحصة طبيب 15,000 + حصة مستشفى 10,000
        $appt = Appointment::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $dept->id,
            'appointment_date' => now()->toDateString(),
            'appointment_time' => '10:00:00',
            'consultation_fee' => 25000,
            'status' => 'confirmed',
        ]);
        $apptPayment = Payment::create([
            'patient_id' => $this->patient->id,
            'appointment_id' => $appt->id,
            'receipt_number' => 'APPT-001',
            'amount' => 25000,
            'total_amount' => 25000,
            'patient_share' => 25000,
            'insurance_share' => 0,
            'insurance_type' => 'none',
            'payment_method' => 'cash',
            'payment_type' => 'appointment',
            'paid_at' => now(),
        ]);
        ConsultationRevenue::updateOrCreate(
            ['payment_id' => $apptPayment->id],
            [
                'receipt_number' => $apptPayment->receipt_number,
                'payment_method' => 'cash',
                'payment_type' => 'appointment',
                'appointment_id' => $appt->id,
                'patient_id' => $this->patient->id,
                'doctor_id' => $doctor->id,
                'department_id' => $dept->id,
                'total_amount' => 25000,
                'doctor_share' => 15000,
                'hospital_share' => 10000,
                'doctor_percentage' => 60,
                'movement_type' => 'payment',
                'revenue_date' => now()->toDateString(),
                'paid_at' => now(),
            ]
        );

        $apptEntry = $routing->recordPaymentReceipt($apptPayment, $this->user->id);
        $this->assertTrue($apptEntry->isBalanced());
        $this->assertEquals(25000.0, (float) $apptEntry->lines->where('account_id', $clearingId)->sum('credit'));

        $apptTransfer = JournalEntry::where('reference_type', 'ClearingTransfer')
            ->where('reference_id', $apptPayment->id)
            ->first();
        $this->assertNotNull($apptTransfer);
        $this->assertEquals(15000.0, (float) $apptTransfer->lines->where('account_id', $docPayableAcc->id)->where('doctor_id', $doctor->id)->sum('credit'));
        $this->assertEquals(10000.0, (float) $apptTransfer->lines->where('account_id', $clinicAcc->id)->sum('credit'));

        // 3-ب. إبطال كامل لوصل الكشفية يعكس قيد القبض + قيد التحويل معاً
        $routing->reversePaymentReceipt($apptPayment, 'refund', 'اختبار عكس مزدوج', $this->user->id);
        $this->assertEquals(0.0, $clinicAcc->fresh()->getBalance());

        // 4. عملية جراحية مع خدمة إضافية غير مشمولة بالباقة (اجور فتح طبلة 75,000 -> 4312191) + خدمة مشمولة (تخطيط قلب 15,000)
        $adminParent = Account::where('code', '43121')->firstOrFail();
        $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $adminParent->id,
            'code' => '4312191',
            'name' => 'ايرادات فتح طبلة مريض',
        ])->assertRedirect();
        $fileAcc = Account::where('code', '4312191')->firstOrFail();

        $openFileSvc = HospitalExtraService::create([
            'name' => 'اجور فتح طبلة',
            'code' => 'OPEN-FILE-SURG',
            'category' => 'administrative',
            'department' => 'general',
            'default_price' => 75000,
            'is_active' => true,
        ]);
        $ecgPkgSvc = HospitalExtraService::create([
            'name' => 'تخطيط قلب',
            'code' => 'ECG-PKG',
            'category' => 'medical',
            'department' => 'general',
            'default_price' => 15000,
            'is_active' => true,
        ]);

        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'extra_service',
            'scope_type' => 'service_item',
            'scope_key' => (string) $openFileSvc->id,
            'account_id' => $fileAcc->id,
            'is_active' => true,
        ]);

        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $dept->id,
            'surgery_type' => 'عملية تجريبية',
            'surgery_fee' => 500000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'status' => 'confirmed',
            'payment_status' => 'paid',
        ]);

        $surgPayment = Payment::create([
            'patient_id' => $this->patient->id,
            'surgery_id' => $surgery->id,
            'receipt_number' => 'SURG-001',
            'amount' => 575000,
            'total_amount' => 575000,
            'patient_share' => 575000,
            'insurance_share' => 0,
            'insurance_type' => 'none',
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'paid_at' => now(),
        ]);

        SurgeryExtraService::create([
            'surgery_id' => $surgery->id,
            'service_id' => $openFileSvc->id,
            'name' => $openFileSvc->name,
            'price' => 75000,
            'quantity' => 1,
            'total_amount' => 75000,
            'payment_status' => 'paid',
            'payment_id' => $surgPayment->id,
            'is_package_included' => false,
        ]);
        SurgeryExtraService::create([
            'surgery_id' => $surgery->id,
            'service_id' => $ecgPkgSvc->id,
            'name' => $ecgPkgSvc->name,
            'price' => 15000,
            'quantity' => 1,
            'total_amount' => 15000,
            'payment_status' => 'paid',
            'payment_id' => $surgPayment->id,
            'is_package_included' => true,
        ]);

        $surgEntry = $routing->recordPaymentReceipt($surgPayment, $this->user->id);
        $this->assertEquals(575000.0, (float) $surgEntry->lines->where('account_id', $clearingId)->sum('credit'));

        // التحويل التلقائي للعملية ينقل 75,000 فقط (فتح الطبلة غير المشمول) إلى 4312191 ويُبقي 500,000 العملية في 2326111
        $surgTransfer = JournalEntry::where('reference_type', 'ClearingTransfer')
            ->where('reference_id', $surgPayment->id)
            ->first();
        $this->assertNotNull($surgTransfer);
        $this->assertEquals(75000.0, (float) $surgTransfer->lines->where('account_id', $fileAcc->id)->sum('credit'));
        $this->assertEquals(75000.0, $fileAcc->fresh()->getBalance());

        // 5. معاينة وتنفيذ التصفية بأثر رجعي تفرغ OLD-LAB-01 فقط ولا تلمس SURG-001 (500,000 تبقى بالوسيط)
        $this->actingAs($this->user)
            ->getJson(route('accounting.revenue-mappings.retroactive-preview'))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'payments_count' => 1,
                'total_cleared_amount' => 15000,
            ]);

        $this->actingAs($this->user)
            ->post(route('accounting.revenue-mappings.retroactive-execute'))
            ->assertRedirect(route('accounting.revenue-mappings.index'))
            ->assertSessionHas('success');

        $this->assertEquals(15000.0, (float) $hematologyAcc->fresh()->getBalance());
        $this->assertEquals(500000.0, (float) Account::find($clearingId)->getBalance());

        // إعادة المعاينة يجب أن تعيد 0 (لا تكرار)
        $this->actingAs($this->user)
            ->getJson(route('accounting.revenue-mappings.retroactive-preview'))
            ->assertOk()
            ->assertJson(['payments_count' => 0]);
    }

    public function test_scoped_smart_sync_creates_consolidated_batch_entry_for_mixed_receipt_and_handles_item_void(): void
    {
        $labParent = Account::where('code', '431212')->firstOrFail();
        $biochemAcc = Account::where('code', '4312121')->first();
        if (! $biochemAcc) {
            $this->actingAs($this->user)->post(route('accounting.chart.store'), [
                'parent_id' => $labParent->id,
                'code' => '4312121',
                'name' => 'إيرادات الكيمياء الحيوية',
            ])->assertRedirect();
            $biochemAcc = Account::where('code', '4312121')->firstOrFail();
        }
        $hematologyAcc = Account::where('code', '4312122')->firstOrFail();

        $testA = LabTest::create([
            'main_category' => 'المختبر',
            'subcategory' => 'Biochemistry',
            'name' => 'وظائف كلى',
            'code' => 'RFT-SYNC',
            'price' => 20000,
            'is_active' => true,
        ]);
        $testB = LabTest::create([
            'main_category' => 'المختبر',
            'subcategory' => 'Hematology',
            'name' => 'صورة دم CBC',
            'code' => 'CBC-SYNC',
            'price' => 10000,
            'is_active' => true,
        ]);

        $visit = Visit::create([
            'patient_id' => $this->patient->id,
            'department_id' => $this->department->id,
            'visit_date' => now()->toDateString(),
            'visit_time' => '09:30:00',
            'visit_type' => 'lab',
            'chief_complaint' => 'تحاليل مختبرية',
            'status' => 'scheduled',
        ]);

        // وصل 1 مختلط (testA = 20,000 + testB = 10,000) قبل الربط
        $payment1 = Payment::create([
            'patient_id' => $this->patient->id,
            'receipt_number' => 'SYNC-MIX-01',
            'amount' => 30000,
            'total_amount' => 30000,
            'patient_share' => 30000,
            'insurance_share' => 0,
            'insurance_type' => 'none',
            'payment_method' => 'cash',
            'payment_type' => 'lab',
            'paid_at' => now(),
        ]);
        MedicalRequest::create([
            'visit_id' => $visit->id,
            'type' => 'lab',
            'description' => 'طلب مختلط قبل الربط',
            'payment_status' => 'paid',
            'payment_id' => $payment1->id,
            'details' => ['lab_test_ids' => [$testA->id, $testB->id]],
        ]);

        // وصل 2 يحتوي على testA فقط (20,000) قبل الربط
        $payment2 = Payment::create([
            'patient_id' => $this->patient->id,
            'receipt_number' => 'SYNC-SINGLE-02',
            'amount' => 20000,
            'total_amount' => 20000,
            'patient_share' => 20000,
            'insurance_share' => 0,
            'insurance_type' => 'none',
            'payment_method' => 'cash',
            'payment_type' => 'lab',
            'paid_at' => now(),
        ]);
        MedicalRequest::create([
            'visit_id' => $visit->id,
            'type' => 'lab',
            'description' => 'طلب وظائف كلى قبل الربط',
            'payment_status' => 'paid',
            'payment_id' => $payment2->id,
            'details' => ['lab_test_ids' => [$testA->id]],
        ]);

        $routing = app(FinancialRoutingService::class);
        $routing->recordPaymentReceipt($payment1, $this->user->id);
        $routing->recordPaymentReceipt($payment2, $this->user->id);

        $clearingId = Account::where('code', '2326111')->value('id');
        $this->assertEquals(50000.0, (float) Account::find($clearingId)->getBalance());

        // ربط testA فقط بحساب 4312121
        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'lab',
            'scope_type' => 'service_item',
            'scope_key' => (string) $testA->id,
            'scope_label' => 'وظائف كلى',
            'account_id' => $biochemAcc->id,
            'is_active' => true,
        ]);

        // معاينة مزامنة testA فقط -> يجمع الوصلين بـ 40,000 ويترك 10,000 في الوسيط
        $this->actingAs($this->user)
            ->getJson(route('accounting.revenue-mappings.retroactive-preview', [
                'module' => 'lab',
                'scope_type' => 'service_item',
                'scope_key' => (string) $testA->id,
            ]))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'payments_count' => 2,
                'total_cleared_amount' => 40000,
            ]);

        // تنفيذ المزامنة النطاقية -> قيد يومية واحد مجمّع ClearingSyncBatch
        $execRes = $this->actingAs($this->user)
            ->postJson(route('accounting.revenue-mappings.retroactive-execute'), [
                'module' => 'lab',
                'scope_type' => 'service_item',
                'scope_key' => (string) $testA->id,
                'scope_label' => 'وظائف كلى',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $batchEntryId = $execRes->json('entry_id');
        $batchEntry = JournalEntry::with('lines')->findOrFail($batchEntryId);
        $this->assertEquals('ClearingSyncBatch', $batchEntry->reference_type);
        $this->assertTrue($batchEntry->isBalanced());
        $this->assertEquals(2, ClearingSyncItem::where('journal_entry_id', $batchEntryId)->count());

        $this->assertEquals(40000.0, (float) $biochemAcc->fresh()->getBalance());
        $this->assertEquals(10000.0, (float) Account::find($clearingId)->getBalance());

        // إعادة معاينة testA تعيد 0
        $this->actingAs($this->user)
            ->getJson(route('accounting.revenue-mappings.retroactive-preview', [
                'module' => 'lab',
                'scope_type' => 'service_item',
                'scope_key' => (string) $testA->id,
            ]))
            ->assertOk()
            ->assertJson(['payments_count' => 0]);

        // ربط testB ومزامنته يُصفر الوسيط بالكامل
        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'lab',
            'scope_type' => 'service_item',
            'scope_key' => (string) $testB->id,
            'scope_label' => 'صورة دم CBC',
            'account_id' => $hematologyAcc->id,
            'is_active' => true,
        ]);

        $this->actingAs($this->user)
            ->postJson(route('accounting.revenue-mappings.retroactive-execute'), [
                'module' => 'lab',
                'scope_type' => 'service_item',
                'scope_key' => (string) $testB->id,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertEquals(10000.0, (float) $hematologyAcc->fresh()->getBalance());
        $this->assertEquals(0.0, (float) Account::find($clearingId)->getBalance());

        // إبطال payment2 يعكس حصته فقط (20,000) من الدفعة المجمّعة بدون المساس بحصة payment1
        $routing->reversePaymentReceipt($payment2, 'refund', 'إبطال وصل ضمن دفعة مزامنة', $this->user->id);

        $itemReversal = JournalEntry::where('reference_type', 'ClearingBatchItemReversal')
            ->where('reference_id', $payment2->id)
            ->first();
        $this->assertNotNull($itemReversal);
        $this->assertTrue($itemReversal->isBalanced());
        $this->assertEquals(20000.0, (float) $biochemAcc->fresh()->getBalance());
        $this->assertEquals(0.0, (float) Account::find($clearingId)->getBalance());
    }

    public function test_branch_change_offers_and_executes_scope_only_and_full_balance_account_migration(): void
    {
        $adminParent = Account::where('code', '43121')->firstOrFail();

        $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $adminParent->id,
            'code' => '4312198',
            'name' => 'إيرادات خدمات قديمة',
        ])->assertRedirect();
        $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $adminParent->id,
            'code' => '4312199',
            'name' => 'إيرادات طبلة فرع جديد',
        ])->assertRedirect();

        $oldBranchAcc = Account::where('code', '4312198')->firstOrFail();
        $newBranchAcc = Account::where('code', '4312199')->firstOrFail();

        $svc1 = HospitalExtraService::create([
            'name' => 'اجور فتح طبلة خاص',
            'code' => 'MIG-SVC-01',
            'category' => 'administrative',
            'department' => 'general',
            'default_price' => 30000,
            'is_active' => true,
        ]);
        $svc2 = HospitalExtraService::create([
            'name' => 'تقرير طبي مفصل',
            'code' => 'MIG-SVC-02',
            'category' => 'administrative',
            'department' => 'general',
            'default_price' => 45000,
            'is_active' => true,
        ]);

        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'extra_service',
            'scope_type' => 'service_item',
            'scope_key' => (string) $svc1->id,
            'account_id' => $oldBranchAcc->id,
            'is_active' => true,
        ]);
        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'extra_service',
            'scope_type' => 'service_item',
            'scope_key' => (string) $svc2->id,
            'account_id' => $oldBranchAcc->id,
            'is_active' => true,
        ]);

        $visit = Visit::create([
            'patient_id' => $this->patient->id,
            'department_id' => $this->department->id,
            'visit_date' => now()->toDateString(),
            'visit_time' => '11:00:00',
            'visit_type' => 'consultation',
            'chief_complaint' => 'خدمات إدارية',
            'status' => 'scheduled',
        ]);

        $p1 = Payment::create([
            'patient_id' => $this->patient->id,
            'receipt_number' => 'MIG-P1',
            'amount' => 30000,
            'total_amount' => 30000,
            'patient_share' => 30000,
            'insurance_share' => 0,
            'insurance_type' => 'none',
            'payment_method' => 'cash',
            'payment_type' => 'other',
            'paid_at' => now(),
        ]);
        VisitExtraService::create([
            'visit_id' => $visit->id,
            'service_id' => $svc1->id,
            'name' => $svc1->name,
            'price' => 30000,
            'quantity' => 1,
            'total_amount' => 30000,
            'payment_status' => 'paid',
            'payment_id' => $p1->id,
        ]);

        $p2 = Payment::create([
            'patient_id' => $this->patient->id,
            'receipt_number' => 'MIG-P2',
            'amount' => 45000,
            'total_amount' => 45000,
            'patient_share' => 45000,
            'insurance_share' => 0,
            'insurance_type' => 'none',
            'payment_method' => 'cash',
            'payment_type' => 'other',
            'paid_at' => now(),
        ]);
        VisitExtraService::create([
            'visit_id' => $visit->id,
            'service_id' => $svc2->id,
            'name' => $svc2->name,
            'price' => 45000,
            'quantity' => 1,
            'total_amount' => 45000,
            'payment_status' => 'paid',
            'payment_id' => $p2->id,
        ]);

        $routing = app(FinancialRoutingService::class);
        $routing->recordPaymentReceipt($p1, $this->user->id);
        $routing->recordPaymentReceipt($p2, $this->user->id);

        $this->assertEquals(75000.0, (float) $oldBranchAcc->fresh()->getBalance());

        // تغيير ربط svc1 إلى الفرع الجديد يكشف previous_account ويقترح النقل
        $this->actingAs($this->user)
            ->postJson(route('accounting.revenue-mappings.upsert'), [
                'module' => 'extra_service',
                'scope_type' => 'service_item',
                'scope_key' => (string) $svc1->id,
                'scope_label' => 'اجور فتح طبلة خاص',
                'account_id' => $newBranchAcc->id,
            ])
            ->assertOk()
            ->assertJsonPath('previous_account.id', $oldBranchAcc->id)
            ->assertJsonPath('previous_account.balance', 75000);

        // معاينة النقل بنطاق الخدمة فقط -> يعزل 30,000 ويترك 45,000 لـ svc2
        $this->actingAs($this->user)
            ->getJson(route('accounting.revenue-mappings.migrate-preview', [
                'from_account_id' => $oldBranchAcc->id,
                'to_account_id' => $newBranchAcc->id,
                'mode' => 'scope_only',
                'module' => 'extra_service',
                'scope_type' => 'service_item',
                'scope_key' => (string) $svc1->id,
            ]))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'transferable_amount' => 30000,
            ]);

        // تنفيذ النقل بنطاق الخدمة فقط
        $migRes1 = $this->actingAs($this->user)
            ->postJson(route('accounting.revenue-mappings.migrate-execute'), [
                'from_account_id' => $oldBranchAcc->id,
                'to_account_id' => $newBranchAcc->id,
                'mode' => 'scope_only',
                'module' => 'extra_service',
                'scope_type' => 'service_item',
                'scope_key' => (string) $svc1->id,
                'scope_label' => 'اجور فتح طبلة خاص',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $migEntry1 = JournalEntry::with('lines')->findOrFail($migRes1->json('entry_id'));
        $this->assertEquals('AccountBalanceTransfer', $migEntry1->reference_type);
        $this->assertTrue($migEntry1->isBalanced());
        $this->assertEquals(30000.0, (float) $newBranchAcc->fresh()->getBalance());
        $this->assertEquals(45000.0, (float) $oldBranchAcc->fresh()->getBalance());

        // تنفيذ نقل كامل الرصيد المتبقي (full_balance)
        $this->actingAs($this->user)
            ->postJson(route('accounting.revenue-mappings.migrate-execute'), [
                'from_account_id' => $oldBranchAcc->id,
                'to_account_id' => $newBranchAcc->id,
                'mode' => 'full_balance',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertEquals(0.0, (float) $oldBranchAcc->fresh()->getBalance());
        $this->assertEquals(75000.0, (float) $newBranchAcc->fresh()->getBalance());

        // التحقق من حماية الفترة المالية المقفلة
        $today = now()->toDateString();
        $closedPeriod = FiscalPeriod::forDate($today);
        if ($closedPeriod) {
            $closedPeriod->update(['is_closed' => true]);
        } else {
            $fy = FiscalYear::firstOrCreate(
                ['company_id' => 1, 'name' => now()->format('Y')],
                ['start_date' => now()->startOfYear()->toDateString(), 'end_date' => now()->endOfYear()->toDateString(), 'is_closed' => false]
            );
            FiscalPeriod::create([
                'fiscal_year_id' => $fy->id,
                'period_number' => (int) now()->month,
                'name' => 'فترة اختبار مقفلة',
                'start_date' => now()->startOfMonth()->toDateString(),
                'end_date' => now()->endOfMonth()->toDateString(),
                'is_closed' => true,
            ]);
        }
        $this->actingAs($this->user)
            ->postJson(route('accounting.revenue-mappings.migrate-execute'), [
                'from_account_id' => $newBranchAcc->id,
                'to_account_id' => $oldBranchAcc->id,
                'mode' => 'full_balance',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }
}
