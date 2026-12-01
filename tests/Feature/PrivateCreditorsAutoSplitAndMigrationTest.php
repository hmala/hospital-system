<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryLine;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Supplier;
use App\Models\Surgery;
use App\Models\SurgerySettlement;
use App\Models\SurgicalAssistant;
use App\Models\User;
use App\Services\Accounting\FinancialRoutingService;
use Database\Seeders\AccountingDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivateCreditorsAutoSplitAndMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $accountant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AccountingDatabaseSeeder::class);
        $this->accountant = User::factory()->create(['name' => 'محاسب الاختبار']);
    }

    public function test_opening_chart_of_accounts_automatically_splits_23214_and_migrates_existing_doctor_and_company_lines(): void
    {
        // محاكاة الحالة على الأونلاين قبل التحديث: 23214 فرع نهائي وعليه قيود أطباء ومساعدين وشركات
        $origin23214 = Account::where('code', '23214')->firstOrFail();
        Account::whereIn('code', ['232141', '232142'])->delete();
        $origin23214->update(['is_postable' => true, 'name' => 'دائنون قطاع خاص']);

        $cashAcc = Account::where('code', '134111')->firstOrFail();
        $clearingAcc = Account::where('code', '2326111')->first()
            ?? Account::create([
                'code' => '2326111',
                'name' => 'وسيط مقبوضات المرضى',
                'level' => 7,
                'account_type' => 'liability',
                'nature' => 'credit',
                'is_postable' => true,
                'is_active' => true,
                'company_id' => 1,
            ]);
        $inventoryAcc = Account::where('code', '131')->first()
            ?? Account::create([
                'code' => '131',
                'name' => 'المخزون',
                'level' => 3,
                'account_type' => 'asset',
                'nature' => 'debit',
                'is_postable' => true,
                'is_active' => true,
                'company_id' => 1,
            ]);

        $hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات',
            'owner_name' => 'الإدارة',
            'license_number' => 'LIC-SPLIT-01',
            'phone' => '07700000001',
            'email' => 'split1@hospital.com',
            'address' => 'بغداد',
        ]);

        $dept = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '201',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
        ]);
        $docUser = User::factory()->create(['name' => 'اسيل هاني ايوب']);
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $dept->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'FIBMS',
            'license_number' => 'DOC-SPLIT-1',
            'phone' => '07700000011',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);
        $supplier = Supplier::create(['name' => 'شركة الفرات للأدوية']);
        $year = FiscalYear::first();

        // 1. قيد يدوي لصرف أتعاب طبيب (مع doctor_id)
        $manualDocEntry = JournalEntry::create([
            'entry_number' => 'JV-2026-000803',
            'date' => '2026-12-01',
            'fiscal_year_id' => $year?->id,
            'description' => 'سند محاسبي لصالح (د. اسيل هاني ايوب)',
            'reference_type' => 'ManualVoucher',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->accountant->id,
            'company_id' => 1,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $manualDocEntry->id,
            'account_id' => $origin23214->id,
            'doctor_id' => $doctor->id,
            'debit' => 483000,
            'credit' => 0,
            'description' => 'حساب (د. اسيل هاني ايوب)',
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $manualDocEntry->id,
            'account_id' => $cashAcc->id,
            'debit' => 0,
            'credit' => 483000,
            'description' => 'صرف نقدي',
        ]);

        // 2. قيد تصفية عملية يتضمن مساعد جراح بدون doctor_id
        $patUser = User::factory()->create(['name' => 'مريض تجريبي']);
        $patient = Patient::create([
            'user_id' => $patUser->id,
            'name' => 'مريض تجريبي',
            'gender' => 'male',
            'date_of_birth' => '1990-01-01',
            'national_id' => '99887766',
            'medical_number' => 'MED-SPLIT-1',
        ]);
        $surgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $dept->id,
            'surgery_type' => 'عملية جراحية',
            'scheduled_date' => '2026-11-29',
            'scheduled_time' => '10:00:00',
            'status' => 'completed',
        ]);
        $settlement = SurgerySettlement::create([
            'surgery_id' => $surgery->id,
            'settled_by' => $this->accountant->id,
            'settled_at' => now(),
            'surgeon_id' => $doctor->id,
            'total_patient_fee' => 100000,
            'total_paid_amount' => 100000,
            'surgical_assistant_share' => 100000,
            'status' => 'posted',
        ]);
        $surgEntry = JournalEntry::create([
            'entry_number' => 'JV-2026-000381',
            'date' => '2026-11-29',
            'fiscal_year_id' => $year?->id,
            'reference_type' => SurgerySettlement::class,
            'reference_id' => $settlement->id,
            'description' => 'شيت تصفية عملية',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->accountant->id,
            'company_id' => 1,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $surgEntry->id,
            'account_id' => $clearingAcc->id,
            'debit' => 100000,
            'credit' => 0,
            'description' => 'إقفال الوسيط',
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $surgEntry->id,
            'account_id' => $origin23214->id,
            'debit' => 0,
            'credit' => 100000,
            'description' => 'أتعاب مساعد الجراح () عن العملية',
        ]);

        // 3. قيد فاتورة مورد شركة على 23214
        $supEntry = JournalEntry::create([
            'entry_number' => 'JV-2026-000901',
            'date' => '2026-12-01',
            'fiscal_year_id' => $year?->id,
            'reference_type' => Supplier::class,
            'reference_id' => $supplier->id,
            'description' => 'فاتورة توريد مواد طبية - شركة الفرات للأدوية',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->accountant->id,
            'company_id' => 1,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $supEntry->id,
            'account_id' => $inventoryAcc->id,
            'debit' => 2500000,
            'credit' => 0,
            'description' => 'توريد مخزني',
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $supEntry->id,
            'account_id' => $origin23214->id,
            'debit' => 0,
            'credit' => 2500000,
            'description' => 'استحقاق المورد شركة الفرات للأدوية',
        ]);

        // 4. قيد يدوي لشركة أدوية بدون مرجع Supplier
        $manualCompanyEntry = JournalEntry::create([
            'entry_number' => 'JV-2026-000902',
            'date' => '2026-12-01',
            'fiscal_year_id' => $year?->id,
            'reference_type' => 'ManualVoucher',
            'description' => 'دفعة مستحقات شركة الأدوية المتحدة',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->accountant->id,
            'company_id' => 1,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $manualCompanyEntry->id,
            'account_id' => $origin23214->id,
            'debit' => 500000,
            'credit' => 0,
            'description' => 'تسديد حساب شركة الأدوية المتحدة',
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $manualCompanyEntry->id,
            'account_id' => $cashAcc->id,
            'debit' => 0,
            'credit' => 500000,
            'description' => 'صرف نقدي للشركة',
        ]);

        // فتح شاشة شجرة الحسابات تلقائياً (كما يحدث بمجرد الرفع إلى هوستنجر)
        $response = $this->actingAs($this->accountant)->get(route('accounting.chart.index'));
        $response->assertOk();

        $origin23214->refresh();
        $doctorsAcc = Account::where('code', '232141')->first();
        $companiesAcc = Account::where('code', '232142')->first();

        $this->assertNotNull($doctorsAcc);
        $this->assertNotNull($companiesAcc);
        $this->assertFalse($origin23214->is_postable);
        $this->assertTrue($doctorsAcc->is_postable);
        $this->assertTrue($companiesAcc->is_postable);

        // الأصل 23214 لم يعد يحتوي أي قيود مباشرة
        $this->assertEquals(0, $origin23214->lines()->count());

        // قيود الأطباء ومساعد الجراح انتقلت إلى 232141 مع الحفاظ على doctor_id
        $this->assertEquals(2, $doctorsAcc->lines()->count());
        $this->assertDatabaseHas('acc_journal_entry_lines', [
            'journal_entry_id' => $manualDocEntry->id,
            'account_id' => $doctorsAcc->id,
            'doctor_id' => $doctor->id,
            'debit' => 483000.00,
        ]);
        $this->assertDatabaseHas('acc_journal_entry_lines', [
            'journal_entry_id' => $surgEntry->id,
            'account_id' => $doctorsAcc->id,
            'credit' => 100000.00,
        ]);

        // قيود الشركات انتقلت إلى 232142
        $this->assertEquals(2, $companiesAcc->lines()->count());
        $this->assertDatabaseHas('acc_journal_entry_lines', [
            'journal_entry_id' => $supEntry->id,
            'account_id' => $companiesAcc->id,
            'credit' => 2500000.00,
        ]);
        $this->assertDatabaseHas('acc_journal_entry_lines', [
            'journal_entry_id' => $manualCompanyEntry->id,
            'account_id' => $companiesAcc->id,
            'debit' => 500000.00,
        ]);

        // جميع القيود ما زالت متوازنة 100%
        $this->assertTrue($manualDocEntry->fresh()->isBalanced());
        $this->assertTrue($surgEntry->fresh()->isBalanced());
        $this->assertTrue($supEntry->fresh()->isBalanced());
        $this->assertTrue($manualCompanyEntry->fresh()->isBalanced());

        // رصيد الأصل التجميعي 23214 يساوي مجموع رصيدي 232141 + 232142
        // 232141 (credit nature): 100,000 - 483,000 = -383,000
        // 232142 (credit nature): 2,500,000 - 500,000 = 2,000,000
        // Total 23214 = 1,617,000
        $this->assertEquals(-383000.0, $doctorsAcc->getBalance());
        $this->assertEquals(2000000.0, $companiesAcc->getBalance());
        $this->assertEquals(1617000.0, $origin23214->getBalance());
    }

    public function test_new_routings_and_omni_search_separate_doctors_from_suppliers(): void
    {
        $hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات 2',
            'owner_name' => 'الإدارة',
            'license_number' => 'LIC-SPLIT-02',
            'phone' => '07700000002',
            'email' => 'split2@hospital.com',
            'address' => 'بغداد',
        ]);

        $dept = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'الجراحة',
            'type' => 'surgery',
            'room_number' => '202',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
        ]);
        $docUser = User::factory()->create(['name' => 'كريم حسن']);
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $dept->id,
            'specialization' => 'عظام',
            'qualification' => 'FIBMS',
            'license_number' => 'DOC-SPLIT-2',
            'phone' => '07700000012',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);
        SurgicalAssistant::create(['name' => 'علي صادق', 'type' => 'surgeon_assistant', 'is_active' => true]);
        $supplier = Supplier::create(['name' => 'مذخر الرافدين الطبي']);

        Account::firstOrCreate(
            ['code' => '131'],
            ['name' => 'المخزون', 'level' => 3, 'account_type' => 'asset', 'nature' => 'debit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );

        // 1. فاتورة مورد تذهب لـ 232142
        $routing = app(FinancialRoutingService::class);
        $supEntry = $routing->recordSupplierInvoice($supplier->id, 'INV-SPLIT-1', 750000, '2026-12-01', 'شراء أدوية');
        $companiesAcc = Account::where('code', '232142')->firstOrFail();
        $this->assertDatabaseHas('acc_journal_entry_lines', [
            'journal_entry_id' => $supEntry->id,
            'account_id' => $companiesAcc->id,
            'credit' => 750000.00,
        ]);

        // 2. سند صرف طبيب يذهب لـ 232141
        $cashAcc = Account::where('code', '134111')->firstOrFail();
        $settlement = $routing->recordDoctorPayoutVoucher($doctor, 300000, $cashAcc, [], 'دفعة', $this->accountant->id);
        $doctorsAcc = Account::where('code', '232141')->firstOrFail();
        $this->assertDatabaseHas('acc_journal_entry_lines', [
            'journal_entry_id' => $settlement->journal_entry_id,
            'account_id' => $doctorsAcc->id,
            'doctor_id' => $doctor->id,
            'debit' => 300000.00,
        ]);

        // 3. شاشة السندات (Omni-Search) تربط الطبيب بـ 232141 والمورد بـ 232142
        $resp = $this->actingAs($this->accountant)->get(route('accounting.vouchers.create', 'payment'));
        $resp->assertOk();
        $omni = collect($resp->viewData('omniSearchData'));
        $docItem = $omni->firstWhere('type', 'doctor');
        $supItem = $omni->firstWhere('type', 'supplier');

        $this->assertNotNull($docItem);
        $this->assertEquals('232141', $docItem['code']);
        $this->assertNotNull($supItem);
        $this->assertEquals('232142', $supItem['code']);
        $this->assertEquals('مذخر الرافدين الطبي', $supItem['name']);
    }

    public function test_can_reclassify_line_between_sibling_branches_and_split_other_leaf_account(): void
    {
        $doctorsAcc = Account::where('code', '232141')->firstOrFail();
        $companiesAcc = Account::where('code', '232142')->firstOrFail();
        $cashAcc = Account::where('code', '134111')->firstOrFail();

        $entry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => '2026-12-01',
            'description' => 'قيد تجربة نقل سطر',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->accountant->id,
            'company_id' => 1,
        ]);
        $line = JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $doctorsAcc->id,
            'debit' => 125000,
            'credit' => 0,
            'description' => 'سطر منقول',
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $cashAcc->id,
            'debit' => 0,
            'credit' => 125000,
        ]);

        // نقل السطر من 232141 إلى 232142 عبر زر الشجرة
        $reclassResp = $this->actingAs($this->accountant)->postJson(
            route('accounting.chart.reclassify-line', $line->id),
            ['target_account_id' => $companiesAcc->id]
        );
        $reclassResp->assertOk()->assertJson(['success' => true]);
        $this->assertEquals($companiesAcc->id, $line->fresh()->account_id);
        $this->assertDatabaseHas('acc_audit_logs', [
            'action' => 'reclassify_line',
            'auditable_id' => $line->id,
        ]);

        // تجربة معالج تفريع حساب نهائي آخر يحتوي قيود مسبقة (مثلاً 23215)
        $otherCreditor = Account::where('code', '23215')->firstOrFail();
        $entry2 = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => '2026-12-01',
            'description' => 'قيد على دائنون عالم خارجي',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->accountant->id,
            'company_id' => 1,
        ]);
        $line2 = JournalEntryLine::create([
            'journal_entry_id' => $entry2->id,
            'account_id' => $otherCreditor->id,
            'debit' => 0,
            'credit' => 200000,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry2->id,
            'account_id' => $cashAcc->id,
            'debit' => 200000,
            'credit' => 0,
        ]);

        $splitResp = $this->actingAs($this->accountant)->post(route('accounting.chart.split', $otherCreditor->id), [
            'branch1_code' => '232151',
            'branch1_name' => 'شركات طبية خارجية',
            'branch2_code' => '232152',
            'branch2_name' => 'أطباء زائرون خارجيون',
            'target_branch' => '1',
        ]);
        $splitResp->assertRedirect(route('accounting.chart.index'));

        $this->assertFalse($otherCreditor->fresh()->is_postable);
        $branch1 = Account::where('code', '232151')->firstOrFail();
        $this->assertEquals($branch1->id, $line2->fresh()->account_id);
    }
}
