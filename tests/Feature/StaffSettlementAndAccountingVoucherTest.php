<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\JournalEntry;
use App\Models\Doctor;
use App\Models\DoctorDue;
use App\Models\DoctorSettlement;
use App\Models\Patient;
use App\Models\Surgery;
use App\Models\SurgerySettlement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffSettlementAndAccountingVoucherTest extends TestCase
{
    use RefreshDatabase;

    protected User $accountant;

    protected Doctor $doctor;

    protected Patient $patient;

    protected Account $doctorAccount;

    protected Account $cashBoxAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);

        $fy = \App\Models\Accounting\FiscalYear::firstOrCreate(
            ['id' => 1],
            [
                'name' => '2026',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'is_closed' => false,
                'company_id' => 1,
            ]
        );

        \App\Models\Accounting\FiscalPeriod::firstOrCreate(
            ['id' => 1],
            [
                'fiscal_year_id' => $fy->id,
                'period_number' => 4,
                'name' => 'Q4-2026',
                'start_date' => '2026-10-01',
                'end_date' => '2026-12-31',
                'is_closed' => false,
            ]
        );

        // 1. إنشاء مستخدم محاسب
        $this->accountant = User::factory()->create();
        $this->accountant->assignRole('accountant');

        // 2. إنشاء طبيب ومريض
        $docUser = User::factory()->create(['name' => 'د. زياد طارق']);
        $dept = \App\Models\Department::firstOrCreate(
            ['id' => 1],
            ['name' => 'الجراحة العامة', 'code' => 'SURG']
        );
        $this->doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $dept->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'FICMS',
            'license_number' => 'DOC-TEST-1',
            'phone' => '07700000001',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        $patUser = User::factory()->create(['name' => 'حسين علي']);
        $this->patient = Patient::create([
            'user_id' => $patUser->id,
            'name' => 'حسين علي',
            'gender' => 'male',
            'date_of_birth' => '1990-01-01',
            'national_id' => '1990111222',
            'medical_number' => 'MED-TEST-1',
        ]);

        // 3. التأكد من وجود الحسابات المحاسبية
        $parent23214 = Account::firstOrCreate(
            ['code' => '23214'],
            ['name' => 'دائنون قطاع خاص', 'level' => 5, 'account_type' => 'liability', 'nature' => 'credit', 'is_postable' => false, 'is_active' => true, 'company_id' => 1]
        );
        $this->doctorAccount = Account::firstOrCreate(
            ['code' => '232141'],
            ['name' => 'دائنو الأطباء والكوادر الطبية', 'parent_id' => $parent23214->id, 'level' => 6, 'account_type' => 'liability', 'nature' => 'credit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );

        $this->cashBoxAccount = Account::firstOrCreate(
            ['code' => '134111'],
            ['name' => 'صندوق المقبوضات النقدية العامة', 'level' => 5, 'account_type' => 'asset', 'nature' => 'debit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
    }

    /**
     * اختبار الوصول إلى واجهة كشف الحساب وعرض الخدمات
     */
    public function test_accountant_can_view_staff_settlement_hub(): void
    {
        // تجهيز عملية جراحية للطبيب
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->doctor->department_id,
            'surgery_type' => 'استئصال زائدة دودية',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'operation_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        $entry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => now()->toDateString(),
            'fiscal_year_id' => 1,
            'fiscal_period_id' => 1,
            'reference_type' => SurgerySettlement::class,
            'reference_id' => $surgery->id,
            'description' => 'قيد تصفية عملية الاختبار 1',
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
            'total_patient_fee' => 750000,
            'total_paid_amount' => 750000,
            'surgeon_share' => 300000,
            'anesthesiologist_share' => 100000,
            'journal_entry_id' => $entry->id,
            'status' => 'posted',
        ]);

        $response = $this->actingAs($this->accountant)->get(route('accounting.staff-settlements.index', [
            'staff_type' => 'doctor',
            'staff_id' => $this->doctor->id,
        ]));

        $response->assertStatus(200);
        $response->assertSee('مركز تسوية وتدقيق مستحقات الكوادر الطبية');
        $response->assertSee('د. زياد طارق');
        $response->assertSee('300,000');
    }

    /**
     * اختبار الاعتماد والصرف النقدي الفوري وتوليد السند المحاسبي المزدوج المتوازن
     */
    public function test_payout_creates_balanced_journal_entry_and_settlement_items(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->doctor->department_id,
            'surgery_type' => 'عملية فتق إربي',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'operation_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        $entry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => now()->toDateString(),
            'fiscal_year_id' => 1,
            'fiscal_period_id' => 1,
            'reference_type' => SurgerySettlement::class,
            'reference_id' => $surgery->id,
            'description' => 'قيد تصفية عملية الاختبار 2',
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
            'total_patient_fee' => 800000,
            'total_paid_amount' => 800000,
            'surgeon_share' => 350000,
            'journal_entry_id' => $entry->id,
            'status' => 'posted',
        ]);

        $due = DoctorDue::create([
            'doctor_id' => $this->doctor->id,
            'amount' => 50000,
            'status' => 'pending',
            'notes' => 'كشفية استشارية للمريض حسين علي',
        ]);

        $selectedPayload = [
            [
                'service_type' => 'surgery_surgeon',
                'reference_id' => $surgery->id,
                'reference_number' => 'OP-'.$surgery->id,
                'patient_name' => 'حسين علي',
                'service_date' => now()->toDateString(),
                'coverage_type' => 'cash',
                'amount' => 350000,
            ],
            [
                'service_type' => 'clinic_visit',
                'reference_id' => $due->id,
                'doctor_due_id' => $due->id,
                'reference_number' => 'DUE-'.$due->id,
                'patient_name' => 'حسين علي',
                'service_date' => now()->toDateString(),
                'coverage_type' => 'cash',
                'amount' => 50000,
            ],
        ];

        $response = $this->actingAs($this->accountant)->post(route('accounting.staff-settlements.payout'), [
            'staff_type' => 'doctor',
            'staff_id' => $this->doctor->id,
            'cash_box_account_id' => $this->cashBoxAccount->id,
            'selected_items_payload' => json_encode($selectedPayload),
            'notes' => 'صرف مستحقات عمليات وكشفيات الأسبوع',
        ]);

        $response->assertSessionHas('success');

        // التحقق من إنشاء سجل التسوية
        $this->assertDatabaseHas('doctor_settlements', [
            'staff_type' => 'doctor',
            'staff_id' => $this->doctor->id,
            'total_amount' => 400000.00,
            'items_count' => 2,
            'status' => 'paid',
        ]);

        $settlement = DoctorSettlement::where('staff_id', $this->doctor->id)->first();
        $this->assertNotNull($settlement);
        $this->assertNotNull($settlement->journal_entry_id);

        // التحقق من بنود التسوية
        $this->assertDatabaseHas('doctor_settlement_items', [
            'settlement_id' => $settlement->id,
            'service_type' => 'surgery_surgeon',
            'reference_id' => $surgery->id,
            'amount' => 350000.00,
        ]);

        $this->assertDatabaseHas('doctor_settlement_items', [
            'settlement_id' => $settlement->id,
            'service_type' => 'clinic_visit',
            'reference_id' => $due->id,
            'amount' => 50000.00,
        ]);

        // التحقق من تحديث حالة الـ DoctorDue إلى paid
        $due->refresh();
        $this->assertEquals('paid', $due->status);

        // التحقق من القيد المحاسبي المتوازن المزدوج
        $entry = JournalEntry::find($settlement->journal_entry_id);
        $this->assertNotNull($entry);
        $this->assertEquals(2, $entry->lines->count());

        $debitLine = $entry->lines->where('account_id', $this->doctorAccount->id)->first();
        $creditLine = $entry->lines->where('account_id', $this->cashBoxAccount->id)->first();

        $this->assertNotNull($debitLine);
        $this->assertEquals(400000.00, (float) $debitLine->debit);
        $this->assertEquals($this->doctor->id, $debitLine->doctor_id);

        $this->assertNotNull($creditLine);
        $this->assertEquals(400000.00, (float) $creditLine->credit);

        // التحقق من اتزان القيد تماماً
        $this->assertEquals((float) $debitLine->debit, (float) $creditLine->credit);
    }

    /**
     * اختبار قفل البنود ومنع إعادة صرف نفس البنود مرتين
     */
    public function test_strict_lock_prevents_double_payout_of_same_service(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->doctor->department_id,
            'surgery_type' => 'استئصال حصى الكلى',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '12:00:00',
            'operation_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        $entry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => now()->toDateString(),
            'fiscal_year_id' => 1,
            'fiscal_period_id' => 1,
            'reference_type' => SurgerySettlement::class,
            'reference_id' => $surgery->id,
            'description' => 'قيد تصفية عملية الاختبار 3',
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
            'total_patient_fee' => 500000,
            'total_paid_amount' => 500000,
            'surgeon_share' => 200000,
            'journal_entry_id' => $entry->id,
            'status' => 'posted',
        ]);

        $selectedPayload = [
            [
                'service_type' => 'surgery_surgeon',
                'reference_id' => $surgery->id,
                'reference_number' => 'OP-'.$surgery->id,
                'patient_name' => 'حسين علي',
                'service_date' => now()->toDateString(),
                'coverage_type' => 'cash',
                'amount' => 200000,
            ],
        ];

        // الصرف الأول
        $this->actingAs($this->accountant)->post(route('accounting.staff-settlements.payout'), [
            'staff_type' => 'doctor',
            'staff_id' => $this->doctor->id,
            'cash_box_account_id' => $this->cashBoxAccount->id,
            'selected_items_payload' => json_encode($selectedPayload),
        ]);

        $this->assertEquals(1, DoctorSettlement::where('staff_id', $this->doctor->id)->count());

        // محاولة الصرف الثاني لنفس العملية
        $response = $this->actingAs($this->accountant)->post(route('accounting.staff-settlements.payout'), [
            'staff_type' => 'doctor',
            'staff_id' => $this->doctor->id,
            'cash_box_account_id' => $this->cashBoxAccount->id,
            'selected_items_payload' => json_encode($selectedPayload),
        ]);

        $response->assertSessionHas('error');
        // التأكد من عدم إنشاء سند أو تسوية ثانية مكررة
        $this->assertEquals(1, DoctorSettlement::where('staff_id', $this->doctor->id)->count());
    }

    /**
     * اختبار طباعة كشف الحساب الورقي للمراجعة وسند الصرف
     */
    public function test_print_statement_and_voucher_screens_work(): void
    {
        // 1. كشف الحساب
        $statementResponse = $this->actingAs($this->accountant)->get(route('accounting.staff-settlements.print-statement', [
            'staff_type' => 'doctor',
            'staff_id' => $this->doctor->id,
        ]));
        $statementResponse->assertStatus(200);
        $statementResponse->assertSee('كشف للمراجعة والتدقيق فقط');

        // 2. سند الصرف
        $settlement = DoctorSettlement::create([
            'settlement_number' => 'STL-TEST-001',
            'staff_type' => 'doctor',
            'staff_id' => $this->doctor->id,
            'staff_name' => 'د. زياد طارق',
            'total_amount' => 150000,
            'items_count' => 1,
            'status' => 'paid',
            'cash_box_account_id' => $this->cashBoxAccount->id,
            'created_by_id' => $this->accountant->id,
            'paid_by_id' => $this->accountant->id,
            'paid_at' => now(),
        ]);

        $voucherResponse = $this->actingAs($this->accountant)->get(route('accounting.staff-settlements.print-voucher', $settlement->id));
        $voucherResponse->assertStatus(200);
        $voucherResponse->assertSee('STL-TEST-001');
        $voucherResponse->assertSee('سند صرف نقدي رسمي');
    }

    /**
     * اختبار واجهة السندات العامة بالـ T-Account وتضمين بيانات الـ Omni-Search
     */
    public function test_voucher_create_view_contains_omni_search_and_t_account(): void
    {
        $response = $this->actingAs($this->accountant)->get(route('accounting.vouchers.create', 'payment'));

        $response->assertStatus(200);
        $response->assertSee('T-Account + Omni-Search');
        $response->assertSee('الطرف المدين (Debit) - من حـ/');
        $response->assertSee('الطرف الدائن (Credit) - إلى حـ/');
        $response->assertSee('د. زياد طارق'); // التحقق من وجود الطبيب في بيانات الـ Omni-Search
    }
}
