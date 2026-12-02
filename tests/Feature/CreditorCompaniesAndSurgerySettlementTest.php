<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\CostCenter;
use App\Models\Accounting\CreditorCompany;
use App\Models\Accounting\FiscalPeriod;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryLine;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Surgery;
use App\Models\SurgerySettlement;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditorCompaniesAndSurgerySettlementTest extends TestCase
{
    use RefreshDatabase;

    protected User $accountant;

    protected Doctor $surgeon;

    protected Patient $patient;

    protected Surgery $surgery;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $fy = FiscalYear::firstOrCreate(
            ['id' => 1],
            [
                'name' => 'السنة المالية 2026',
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
                'period_number' => 1,
                'name' => 'الفترة 1',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'is_closed' => false,
            ]
        );

        $parent2321 = Account::firstOrCreate(
            ['code' => '2321', 'company_id' => 1],
            [
                'name' => 'دائنون تجاريون',
                'level' => 4,
                'account_type' => 'liability',
                'nature' => 'credit',
                'is_postable' => false,
                'is_active' => true,
            ]
        );

        $parent23214 = Account::firstOrCreate(
            ['code' => '23214', 'company_id' => 1],
            [
                'name' => 'دائنون قطاع خاص',
                'parent_id' => $parent2321->id,
                'level' => 5,
                'account_type' => 'liability',
                'nature' => 'credit',
                'is_postable' => false,
                'is_active' => true,
            ]
        );

        foreach ([
            ['code' => '232141', 'name' => 'دائنو الأطباء والكوادر الطبية', 'parent_id' => $parent23214->id, 'level' => 6, 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '232142', 'name' => 'دائنو الشركات والمجهزين', 'parent_id' => $parent23214->id, 'level' => 6, 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '2326111', 'name' => 'وسيط المرضى', 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '4312111', 'name' => 'إيراد صالة العمليات', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '431218', 'name' => 'إيرادات متفرقة', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '134111', 'name' => 'صندوق الكاشير', 'account_type' => 'asset', 'nature' => 'debit'],
        ] as $acc) {
            Account::firstOrCreate(
                ['code' => $acc['code'], 'company_id' => 1],
                array_merge([
                    'level' => 6,
                    'is_postable' => true,
                    'is_active' => true,
                ], $acc)
            );
        }

        CostCenter::firstOrCreate(
            ['code' => '111'],
            ['name' => 'صالة العمليات', 'is_active' => true, 'company_id' => 1]
        );

        $this->accountant = User::factory()->create(['role' => 'accountant', 'is_active' => true]);
        $this->accountant->assignRole('accountant');
        $this->accountant->givePermissionTo('review surgery prices');

        Hospital::firstOrCreate(
            ['id' => 1],
            [
                'name' => 'مستشفى الكفائات الأهلي',
                'owner_name' => 'الإدارة',
                'phone' => '07700000000',
                'address' => 'بغداد',
            ]
        );

        $dept = Department::firstOrCreate(
            ['id' => 1],
            ['name' => 'قسم الجراحة العامة', 'code' => 'SURG']
        );

        $surgeonUser = User::factory()->create(['name' => 'د. مهند الجراح', 'role' => 'doctor']);
        $surgeonUser->assignRole('doctor');
        $this->surgeon = Doctor::create([
            'user_id' => $surgeonUser->id,
            'department_id' => $dept->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'FICMS',
            'license_number' => 'DOC-COMP-1',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'مريض اختبار الشركات', 'role' => 'patient']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'national_id' => 'COMP-1001',
        ]);

        $this->surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->surgeon->id,
            'department_id' => $dept->id,
            'surgery_type' => 'عملية منظار متقدمة',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'completed',
            'discharged_at' => now(),
            'surgery_fee' => 1000000,
            'surgery_fee_paid_amount' => 1000000,
            'payment_status' => 'paid',
            'insurance_type' => 'none',
        ]);

        Payment::create([
            'patient_id' => $this->patient->id,
            'surgery_id' => $this->surgery->id,
            'payment_type' => 'surgery',
            'amount' => 1000000,
            'cash_amount' => 1000000,
            'patient_share' => 1000000,
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'receipt_number' => 'REC-COMP-1',
            'paid_at' => now(),
            'received_by' => $this->accountant->id,
        ]);
    }

    public function test_adding_creditor_companies_creates_sequential_sub_accounts_under_232142_and_migrates_legacy_lines(): void
    {
        $parent232142 = Account::where('code', '232142')->firstOrFail();

        // محاكاة وجود قيد قديم مباشر على 232142 قبل إنشاء أول شركة
        $cashAcc = Account::where('code', '134111')->firstOrFail();
        $legacyEntry = JournalEntry::create([
            'entry_number' => 'JV-LEG-232142',
            'date' => now()->toDateString(),
            'fiscal_year_id' => 1,
            'fiscal_period_id' => 1,
            'description' => 'رصيد سابق على 232142',
            'status' => 'posted',
            'posted_at' => now(),
            'company_id' => 1,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $legacyEntry->id,
            'account_id' => $cashAcc->id,
            'debit' => 50000,
            'credit' => 0,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $legacyEntry->id,
            'account_id' => $parent232142->id,
            'debit' => 0,
            'credit' => 50000,
            'description' => 'قيد سابق',
        ]);

        $this->actingAs($this->accountant)
            ->post(route('accounting.companies.store'), [
                'name' => 'شركة النخبة للأجهزة الطبية',
                'category' => 'أجهزة طبية ومناظير',
                'phone' => '07701112233',
            ])
            ->assertRedirect(route('accounting.companies.index'))
            ->assertSessionHas('success');

        $this->actingAs($this->accountant)
            ->post(route('accounting.companies.store'), [
                'name' => 'مذخر الرافدين للمستلزمات',
                'category' => 'مستلزمات جراحية',
            ])
            ->assertRedirect(route('accounting.companies.index'))
            ->assertSessionHas('success');

        $parent232142->refresh();
        $this->assertFalse((bool) $parent232142->is_postable);
        $this->assertEquals(0, $parent232142->lines()->count());

        $generalChild = Account::where('code', '2321420')->first();
        $this->assertNotNull($generalChild);
        $this->assertEquals(50000.0, $generalChild->getBalance());

        $comp1 = CreditorCompany::with('account')->where('name', 'شركة النخبة للأجهزة الطبية')->firstOrFail();
        $comp2 = CreditorCompany::with('account')->where('name', 'مذخر الرافدين للمستلزمات')->firstOrFail();

        $this->assertEquals('2321421', $comp1->account->code);
        $this->assertEquals($parent232142->id, $comp1->account->parent_id);
        $this->assertTrue((bool) $comp1->account->is_postable);

        $this->assertEquals('2321422', $comp2->account->code);
        $this->assertEquals($parent232142->id, $comp2->account->parent_id);

        // تعديل اسم الشركة يحدّث اسم الحساب في الشجرة
        $this->actingAs($this->accountant)
            ->put(route('accounting.companies.update', $comp1->id), [
                'name' => 'شركة النخبة الدولية للأجهزة',
                'category' => 'أجهزة طبية ومناظير',
            ])
            ->assertRedirect(route('accounting.companies.index'));

        $this->assertEquals('شركة النخبة الدولية للأجهزة', $comp1->fresh()->account->name);
    }

    public function test_surgery_settlement_company_creditors_post_to_company_subaccount_and_appear_in_company_ledger_and_vouchers(): void
    {
        $this->actingAs($this->accountant)
            ->post(route('accounting.companies.store'), [
                'name' => 'شركة الأفق للمناظير',
                'category' => 'أجهزة طبية ومناظير',
            ])
            ->assertRedirect(route('accounting.companies.index'));

        $company = CreditorCompany::with('account')->firstOrFail();

        $reviewRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', $this->surgery->id));
        $reviewRes->assertOk();
        $reviewRes->assertSee('شركة الأفق للمناظير');
        $reviewRes->assertSee($company->account->code);

        // توزيع 1,000,000 د.ع: 450,000 جراح + 150,000 شركة الأفق + 400,000 صالة العمليات
        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), [
                'surgeon_id' => $this->surgeon->id,
                'total_patient_fee' => 1000000,
                'total_paid_amount' => 1000000,
                'surgeon_share' => 450000,
                'anesthesiologist_share' => 0,
                'or_fee' => 400000,
                'company_creditors' => [
                    [
                        'company_id' => $company->id,
                        'amount' => 150000,
                        'note' => 'تأجير جهاز ناظور',
                    ],
                ],
            ])
            ->assertRedirect(route('accountant.surgeries.review', $this->surgery->id))
            ->assertSessionHas('success');

        $postingRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.posting', $this->surgery->id));
        $postingRes->assertOk();
        $postingRes->assertSee('القيد متوازن تماماً (0 د.ع فارق)');
        $postingRes->assertSee('شركة الأفق للمناظير');
        $postingRes->assertSee('2321421');
        $postingRes->assertSee('150,000');

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.post_journal', $this->surgery->id))
            ->assertRedirect(route('accountant.surgeries.posting', $this->surgery->id))
            ->assertSessionHas('success');

        $settlement = SurgerySettlement::where('surgery_id', $this->surgery->id)->firstOrFail();
        $entry = JournalEntry::with('lines')->findOrFail($settlement->journal_entry_id);

        $this->assertEquals(1000000.0, (float) $entry->lines->sum('debit'));
        $this->assertEquals(1000000.0, (float) $entry->lines->sum('credit'));

        $companyLine = $entry->lines->where('account_id', $company->account_id)->first();
        $this->assertNotNull($companyLine);
        $this->assertEquals(150000.0, (float) $companyLine->credit);

        // رصيد الحساب الفرعي وحساب 232142 الأب يساوي 150,000 د.ع
        $this->assertEquals(150000.0, $company->account->getBalance());
        $this->assertEquals(150000.0, Account::where('code', '232142')->firstOrFail()->getBalance());

        // ظهور الحركة في كشف حساب الشركة وواجهة الشركات وطباعة الشيت والبحث الشامل للسندات
        $this->actingAs($this->accountant)
            ->get(route('accounting.companies.index'))
            ->assertOk()
            ->assertSee('شركة الأفق للمناظير')
            ->assertSee('2321421')
            ->assertSee('150,000');

        $this->actingAs($this->accountant)
            ->get(route('accounting.companies.show', $company->id))
            ->assertOk()
            ->assertSee('150,000')
            ->assertSee('تأجير جهاز ناظور');

        $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.print_sheet', $this->surgery->id))
            ->assertOk()
            ->assertSee('شركة الأفق للمناظير')
            ->assertSee('2321421');

        $this->actingAs($this->accountant)
            ->get(route('accounting.vouchers.create', 'payment'))
            ->assertOk()
            ->assertSee('شركة الأفق للمناظير')
            ->assertSee('2321421');
    }

    public function test_company_delete_allowed_only_when_empty_and_blocked_when_entries_or_settlement_exist(): void
    {
        $parent232142 = Account::where('code', '232142')->firstOrFail();

        // 1. شركة فارغة بدون أي قيود: تقبل الحذف النهائي وتعيد الأب إلى postable إذا لم يبق فروع
        $this->actingAs($this->accountant)
            ->post(route('accounting.companies.store'), [
                'name' => 'شركة مؤقتة للحذف',
            ])
            ->assertRedirect(route('accounting.companies.index'));

        $emptyComp = CreditorCompany::with('account')->where('name', 'شركة مؤقتة للحذف')->firstOrFail();
        $emptyAccId = $emptyComp->account_id;
        $this->assertEquals('2321421', $emptyComp->account->code);
        $this->assertFalse((bool) $parent232142->fresh()->is_postable);

        $this->actingAs($this->accountant)
            ->delete(route('accounting.companies.destroy', $emptyComp->id))
            ->assertRedirect(route('accounting.companies.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('creditor_companies', ['id' => $emptyComp->id]);
        $this->assertDatabaseMissing('acc_accounts', ['id' => $emptyAccId]);
        $this->assertTrue((bool) $parent232142->fresh()->is_postable);

        // 2. شركة عليها حركة مالية (حتى لو تصفّر رصيدها إلى 0!): يمنع حذفها ويسمح بإيقافها فقط
        $this->actingAs($this->accountant)
            ->post(route('accounting.companies.store'), [
                'name' => 'شركة ذات حركات مسددة',
            ])
            ->assertRedirect(route('accounting.companies.index'));

        $busyComp = CreditorCompany::with('account')->where('name', 'شركة ذات حركات مسددة')->firstOrFail();
        $cashAcc = Account::where('code', '134111')->firstOrFail();

        $entry = JournalEntry::create([
            'entry_number' => 'JV-COMP-ZERO-BAL',
            'date' => now()->toDateString(),
            'fiscal_year_id' => 1,
            'fiscal_period_id' => 1,
            'description' => 'استحقاق وتسديد كامل',
            'status' => 'posted',
            'posted_at' => now(),
            'company_id' => 1,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $busyComp->account_id,
            'debit' => 250000,
            'credit' => 250000,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $cashAcc->id,
            'debit' => 0,
            'credit' => 0,
        ]);

        $this->assertEquals(0.0, $busyComp->account->getBalance());

        $this->actingAs($this->accountant)
            ->delete(route('accounting.companies.destroy', $busyComp->id))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('creditor_companies', ['id' => $busyComp->id]);
        $this->assertDatabaseHas('acc_accounts', ['id' => $busyComp->account_id]);

        // يمكن إيقافها بدلاً من الحذف
        $this->actingAs($this->accountant)
            ->patch(route('accounting.companies.toggle', $busyComp->id))
            ->assertRedirect(route('accounting.companies.index'));

        $this->assertFalse((bool) $busyComp->fresh()->is_active);
        $this->assertFalse((bool) $busyComp->account->fresh()->is_active);

        // 3. شركة مرتبطة بشيت تصفية عملية غير مرحّل: يمنع حذفها أيضاً
        $this->actingAs($this->accountant)
            ->post(route('accounting.companies.store'), [
                'name' => 'شركة محجوزة بشيت تصفية',
            ])
            ->assertRedirect(route('accounting.companies.index'));

        $pendingComp = CreditorCompany::with('account')->where('name', 'شركة محجوزة بشيت تصفية')->firstOrFail();

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), [
                'surgeon_id' => $this->surgeon->id,
                'total_patient_fee' => 1000000,
                'total_paid_amount' => 1000000,
                'surgeon_share' => 500000,
                'anesthesiologist_share' => 0,
                'or_fee' => 400000,
                'company_creditors' => [
                    [
                        'company_id' => $pendingComp->id,
                        'amount' => 100000,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($this->accountant)
            ->delete(route('accounting.companies.destroy', $pendingComp->id))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('creditor_companies', ['id' => $pendingComp->id]);
    }

    public function test_10_companies_sequence_uses_2321421_to_23214210_without_prefix_collision(): void
    {
        $parent232142 = Account::where('code', '232142')->firstOrFail();

        // وجود فرع قديم بصيغة 001 لا يمنع الترقيم الشجري الجديد من البدء بـ 2321421
        Account::create([
            'code' => '232142001',
            'name' => 'تيست قديم',
            'parent_id' => $parent232142->id,
            'level' => 7,
            'account_type' => 'liability',
            'nature' => 'credit',
            'is_postable' => true,
            'is_active' => true,
            'company_id' => 1,
        ]);

        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($this->accountant)
                ->post(route('accounting.companies.store'), [
                    'name' => "شركة رقم {$i}",
                ])
                ->assertRedirect(route('accounting.companies.index'));

            $comp = CreditorCompany::with('account')->where('name', "شركة رقم {$i}")->firstOrFail();
            $this->assertEquals('232142'.$i, $comp->account->code);
        }

        // اقتراح الكود التالي يجب أن يكون 23214211 وليس 23214210 (حل مشكلة الترتيب النصي 9 > 10)
        $this->actingAs($this->accountant)
            ->getJson(route('accounting.chart.suggest-code', ['parent_id' => $parent232142->id]))
            ->assertOk()
            ->assertJson(['suggested_code' => '23214211']);

        // التأكد من عدم تداخل رصيد 23214210 داخل 2321421 إذا تفرّع 2321421
        $acc1 = Account::where('code', '2321421')->firstOrFail();
        $acc10 = Account::where('code', '23214210')->firstOrFail();
        $cashAcc = Account::where('code', '134111')->firstOrFail();

        $sub1 = Account::create([
            'code' => '23214211',
            'name' => 'فرع شركة 1',
            'parent_id' => $acc1->id,
            'level' => 8,
            'account_type' => 'liability',
            'nature' => 'credit',
            'is_postable' => true,
            'is_active' => true,
            'company_id' => 1,
        ]);
        $acc1->update(['is_postable' => false]);

        $entry = JournalEntry::create([
            'entry_number' => 'JV-PREFIX-TEST',
            'date' => now()->toDateString(),
            'fiscal_year_id' => 1,
            'fiscal_period_id' => 1,
            'description' => 'اختبار عزل الأرصدة',
            'status' => 'posted',
            'posted_at' => now(),
            'company_id' => 1,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $acc10->id,
            'debit' => 0,
            'credit' => 700000,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $sub1->id,
            'debit' => 0,
            'credit' => 100000,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $cashAcc->id,
            'debit' => 800000,
            'credit' => 0,
        ]);

        $this->assertEquals(100000.0, $acc1->getBalance());
        $this->assertEquals(700000.0, $acc10->getBalance());
        $this->assertEquals(800000.0, $parent232142->getBalance());
    }
}
