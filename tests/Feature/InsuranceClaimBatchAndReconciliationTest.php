<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\FiscalPeriod;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\InsuranceClaimBatch;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Surgery;
use App\Models\SurgerySettlement;
use App\Models\User;
use App\Services\Accounting\FinancialRoutingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsuranceClaimBatchAndReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected User $accountant;

    protected Patient $hiPatient;

    protected Patient $moiPatient;

    protected Doctor $surgeon;

    protected Account $bankAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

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
                'period_number' => 1,
                'name' => '2026-P1',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'is_closed' => false,
            ]
        );

        foreach ([
            ['code' => '134111', 'name' => 'صندوق المقبوضات النقدية العامة', 'account_type' => 'asset', 'nature' => 'debit'],
            ['code' => '134112', 'name' => 'صندوق مقبوضات الضمان الصحي', 'account_type' => 'asset', 'nature' => 'debit'],
            ['code' => '134113', 'name' => 'صندوق مقبوضات قوى الأمن الداخلي', 'account_type' => 'asset', 'nature' => 'debit'],
            ['code' => '132111', 'name' => 'ذمم ومطالبات هيأة الضمان الصحي الوطنية', 'account_type' => 'asset', 'nature' => 'debit'],
            ['code' => '132112', 'name' => 'ذمم ومطالبات وزارة الداخلية (قوى الأمن الداخلي)', 'account_type' => 'asset', 'nature' => 'debit'],
            ['code' => '1331', 'name' => 'المصرف - الحساب الجاري', 'account_type' => 'asset', 'nature' => 'debit'],
            ['code' => '2326111', 'name' => 'وسيط مقبوضات المرضى', 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '232141', 'name' => 'دائنو الأطباء والكوادر الطبية', 'account_type' => 'liability', 'nature' => 'credit'],
        ] as $acc) {
            Account::firstOrCreate(
                ['code' => $acc['code']],
                [
                    'name' => $acc['name'],
                    'level' => 5,
                    'account_type' => $acc['account_type'],
                    'nature' => $acc['nature'],
                    'is_postable' => true,
                    'is_active' => true,
                    'company_id' => 1,
                ]
            );
        }

        $this->bankAccount = Account::where('code', '1331')->firstOrFail();

        $this->accountant = User::factory()->create(['is_active' => true]);
        $this->accountant->assignRole('accountant');

        $dept = Department::firstOrCreate(['id' => 1], ['name' => 'الجراحة العامة', 'code' => 'SURG']);
        $docUser = User::factory()->create(['name' => 'د. أركان الجراح']);
        $this->surgeon = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $dept->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'FICMS',
            'license_number' => 'DOC-CLM-1',
            'phone' => '07701234567',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        $hiUser = User::factory()->create(['name' => 'مريض ضمان صحي']);
        $this->hiPatient = Patient::create([
            'user_id' => $hiUser->id,
            'name' => 'مريض ضمان صحي',
            'insurance_type' => 'hi',
            'insurance_card_no' => 'HI-CARD-100',
            'copay_percentage' => 25.0,
        ]);

        $moiUser = User::factory()->create(['name' => 'مريض قوى الأمن']);
        $this->moiPatient = Patient::create([
            'user_id' => $moiUser->id,
            'name' => 'مريض قوى الأمن',
            'insurance_type' => 'moi',
            'insurance_card_no' => 'MOI-CARD-200',
            'copay_percentage' => 15.0,
        ]);
    }

    public function test_unsettled_or_unposted_surgery_cannot_be_paid_in_staff_settlements(): void
    {
        $unpostedSurgery = Surgery::create([
            'patient_id' => $this->hiPatient->id,
            'doctor_id' => $this->surgeon->id,
            'department_id' => $this->surgeon->department_id,
            'surgery_type' => 'عملية غير مرحلة',
            'surgery_fee' => 1000000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00:00',
            'operation_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        // مقسمة فقط (distributed) بدون ترحيل قيد محاسبي
        SurgerySettlement::create([
            'surgery_id' => $unpostedSurgery->id,
            'settled_by' => $this->accountant->id,
            'settled_at' => now(),
            'surgeon_id' => $this->surgeon->id,
            'total_patient_fee' => 1000000,
            'total_paid_amount' => 1000000,
            'surgeon_share' => 450000,
            'status' => 'distributed',
        ]);

        // لا تظهر في قائمة البنود القابلة للصرف، وتظهر في تنبيه العمليات الموقوفة
        $indexRes = $this->actingAs($this->accountant)->get(route('accounting.staff-settlements.index', [
            'staff_type' => 'doctor',
            'staff_id' => $this->surgeon->id,
        ]));
        $indexRes->assertOk();
        $indexRes->assertSee('عمليات موقوفة عن المحاسبة');
        $indexRes->assertSee('مقسمة بانتظار الترحيل المحاسبي');

        // محاولة الصرف تُرفض برمجياً
        $payoutRes = $this->actingAs($this->accountant)->post(route('accounting.staff-settlements.payout'), [
            'staff_type' => 'doctor',
            'staff_id' => $this->surgeon->id,
            'cash_box_account_id' => Account::where('code', '134111')->value('id'),
            'selected_items_payload' => json_encode([[
                'service_type' => 'surgery_surgeon',
                'reference_id' => $unpostedSurgery->id,
                'amount' => 450000,
            ]]),
        ]);
        $payoutRes->assertSessionHas('error');
        $this->assertDatabaseCount('doctor_settlements', 0);
    }

    public function test_cashier_payment_auto_assigns_claim_number_batch_gl_line_and_collects_batch(): void
    {
        $routing = app(FinancialRoutingService::class);

        $hiPayment = Payment::create([
            'patient_id' => $this->hiPatient->id,
            'receipt_number' => 'REC-TEST-HI-1',
            'amount' => 250000,
            'total_amount' => 1000000,
            'patient_share' => 250000,
            'insurance_share' => 750000,
            'insurance_type' => 'hi',
            'copay_percentage' => 25.0,
            'claim_status' => 'pending',
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'paid_at' => now(),
        ]);

        $moiPayment = Payment::create([
            'patient_id' => $this->moiPatient->id,
            'receipt_number' => 'REC-TEST-MOI-1',
            'amount' => 150000,
            'total_amount' => 1000000,
            'patient_share' => 150000,
            'insurance_share' => 850000,
            'insurance_type' => 'moi',
            'copay_percentage' => 15.0,
            'claim_status' => 'pending',
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'paid_at' => now(),
        ]);

        $this->assertNotNull($hiPayment->claim_number);
        $this->assertStringStartsWith('CLM-HI-', $hiPayment->claim_number);
        $this->assertNotNull($hiPayment->insurance_claim_batch_id);

        $this->assertNotNull($moiPayment->claim_number);
        $this->assertStringStartsWith('CLM-MOI-', $moiPayment->claim_number);
        $this->assertNotNull($moiPayment->insurance_claim_batch_id);

        $hiEntry = $routing->recordPaymentReceipt($hiPayment, $this->accountant->id);
        $moiEntry = $routing->recordPaymentReceipt($moiPayment, $this->accountant->id);

        $hiRecLine = $hiEntry->lines()->where('account_id', Account::where('code', '132111')->value('id'))->first();
        $moiRecLine = $moiEntry->lines()->where('account_id', Account::where('code', '132112')->value('id'))->first();

        $this->assertStringContainsString($hiPayment->claim_number, $hiRecLine->description);
        $this->assertStringContainsString($moiPayment->claim_number, $moiRecLine->description);

        // التحقق من شاشة المطالبات ولوحة المطابقة المحاسبية
        $claimsRes = $this->actingAs($this->accountant)->get(route('insurance.claims.index', ['view_mode' => 'receipt']));
        $claimsRes->assertOk();
        $claimsRes->assertSee($hiPayment->claim_number);
        $claimsRes->assertSee($moiPayment->claim_number);
        $claimsRes->assertSee('مطابق للأستاذ العام 100%');

        // إرسال وتحصيل وجبة الضمان الصحي إلى المصرف 1331
        $hiBatch = InsuranceClaimBatch::findOrFail($hiPayment->insurance_claim_batch_id);
        $this->actingAs($this->accountant)->post(route('insurance.claims.batches.submit', $hiBatch->id))
            ->assertSessionHas('success');

        $this->assertEquals('claimed', $hiPayment->fresh()->claim_status);

        $this->actingAs($this->accountant)->post(route('insurance.claims.batches.collect', $hiBatch->id), [
            'deposit_account_id' => $this->bankAccount->id,
            'collected_amount' => 750000,
            'reference_no' => 'CHK-2026-88',
        ])->assertSessionHas('success');

        $hiBatch->refresh();
        $this->assertEquals('collected', $hiBatch->status);
        $this->assertEquals('settled', $hiPayment->fresh()->claim_status);

        $collectEntry = JournalEntry::with('lines')->findOrFail($hiBatch->collection_journal_entry_id);
        $this->assertTrue($collectEntry->isBalanced());
        $this->assertEquals(750000.0, (float) $collectEntry->lines->where('account_id', $this->bankAccount->id)->first()->debit);
        $this->assertEquals(750000.0, (float) $collectEntry->lines->where('account_id', Account::where('code', '132111')->value('id'))->first()->credit);
        $this->assertEquals(0.0, (float) Account::where('code', '132111')->first()->getBalance());
    }
}
