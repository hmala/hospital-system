<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\FiscalPeriod;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Surgery;
use App\Models\SurgeryAdditionalOperation;
use App\Models\SurgerySettlement;
use App\Models\SurgicalOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurgerySeparateRowCashierAndDualSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $accountant;

    protected Department $department;

    protected Doctor $surgeon;

    protected Doctor $anesthesiologist;

    protected Patient $moiPatient;

    protected Account $moiDrawer;

    protected Account $moiReceivable;

    protected Account $clearingAccount;

    protected Account $doctorPayable;

    protected Account $orRevenue;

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
            'name' => 'مستشفى الكفاءات',
            'owner_name' => 'الإدارة',
            'license_number' => 'LIC-DUAL-01',
            'phone' => '07700000000',
            'email' => 'dual@hospital.com',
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
            'code' => 'SURG-DUAL',
        ]);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->accountant = User::factory()->create(['is_active' => true]);
        $this->accountant->assignRole('accountant');

        $docUser = User::factory()->create(['name' => 'د. فائز الجراح']);
        $this->surgeon = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'FIBMS',
            'license_number' => 'DOC-DUAL-1',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        $anesUser = User::factory()->create(['name' => 'د. سارة التخدير']);
        $this->anesthesiologist = Doctor::create([
            'user_id' => $anesUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'تخدير',
            'qualification' => 'FIBMS',
            'license_number' => 'DOC-DUAL-2',
            'consultation_fee' => 20000,
            'type' => 'anesthesia',
            'is_active' => true,
        ]);

        $patUser = User::factory()->create(['name' => 'منتسب قوى الأمن']);
        $this->moiPatient = Patient::create([
            'user_id' => $patUser->id,
            'name' => 'منتسب قوى الأمن',
            'insurance_type' => 'moi',
            'insurance_card_no' => 'MOI-58',
            'copay_percentage' => 15.0,
        ]);

        $this->moiDrawer = Account::firstOrCreate(
            ['code' => '134113'],
            ['name' => 'صندوق مقبوضات قوى الأمن الداخلي', 'level' => 5, 'account_type' => 'asset', 'nature' => 'debit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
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
        $this->orRevenue = Account::firstOrCreate(
            ['code' => '4312111'],
            ['name' => 'إيراد صالة العمليات', 'level' => 5, 'account_type' => 'revenue', 'nature' => 'credit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
        Account::firstOrCreate(
            ['code' => '384732'],
            ['name' => 'رسوم عقود الرعاية الصحية لوزارة الداخلية', 'level' => 6, 'account_type' => 'expense', 'nature' => 'debit', 'is_postable' => true, 'is_active' => true, 'company_id' => 1]
        );
    }

    public function test_cashier_displays_independent_rows_and_exact_moi_claim_and_allows_partial_or_combined_payment(): void
    {
        $extraOpType = SurgicalOperation::create([
            'name' => 'بتر اصبع قدم سكري',
            'category' => 'الجراحة العامة',
            'fee' => 1000000,
        ]);

        $room = \App\Models\Room::create([
            'room_number' => '501',
            'type' => 'خاص',
            'status' => 'occupied',
            'department_id' => $this->department->id,
            'price_per_day' => 50000,
        ]);

        $surgery = Surgery::create([
            'patient_id' => $this->moiPatient->id,
            'doctor_id' => $this->surgeon->id,
            'department_id' => $this->department->id,
            'room_id' => $room->id,
            'surgery_type' => 'اعادة عملية تكميم معدة الى تحويل مسار مطوق',
            'surgery_fee' => 1000000,
            'room_fee' => 0,
            'insurance_type' => 'moi',
            'copay_percentage' => 15.0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        $addOp = SurgeryAdditionalOperation::create([
            'surgery_id' => $surgery->id,
            'surgical_operation_id' => $extraOpType->id,
            'fee' => 1000000,
            'coverage_type' => 'cash',
            'copay_percentage' => 100.0,
        ]);

        // 1. فحص صفحة الدفع: ظهور السطرين المستقلين بالأرقام الدقيقة (150,000 + 850,000 للأولى، و 1,000,000 + 0 للثانية)
        $formResp = $this->actingAs($this->admin)->get(route('cashier.surgeries.payment.form', $surgery->id));
        $formResp->assertOk();
        $formResp->assertSee('اعادة عملية تكميم معدة الى تحويل مسار مطوق');
        $formResp->assertSee('بتر اصبع قدم سكري');
        $formResp->assertSee('150,000');
        $formResp->assertSee('850,000');
        $formResp->assertSee('1,000,000');
        $formResp->assertSee('pay_additional_operations[]');

        // 2. تسديد العملية الأساسية فقط أولاً (150,000 نقداً و 850,000 مطالبة داخلية)
        $payPrimaryResp = $this->actingAs($this->admin)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'additional_operations_rendered' => '1',
            'pay_surgery' => '1',
            'surgery_payment_type' => 'full',
            'payment_method' => 'cash',
            'amount' => 150000,
            'insurance_type' => 'moi',
            'copay_percentage' => 15,
        ]);
        $payPrimaryResp->assertRedirectContains(route('cashier.surgeries.index'));

        $p1 = Payment::where('surgery_id', $surgery->id)->latest()->first();
        $this->assertEquals(150000.0, (float) $p1->amount);
        $this->assertEquals(850000.0, (float) $p1->insurance_share);
        $this->assertEquals('pending', $addOp->fresh()->payment_status);

        // 3. تسديد العملية الإضافية الكاش لوحدها لاحقاً (1,000,000 كاش وصفر مطالبة)
        $payAddResp = $this->actingAs($this->admin)->post(route('cashier.surgeries.payment.process', $surgery->id), [
            'additional_operations_rendered' => '1',
            'pay_additional_operations' => [$addOp->id],
            'payment_method' => 'cash',
            'amount' => 1000000,
            'insurance_type' => 'moi',
            'copay_percentage' => 15,
        ]);
        $payAddResp->assertRedirectContains(route('cashier.surgeries.index'));

        $addOp->refresh();
        $this->assertEquals('paid', $addOp->payment_status);
        $this->assertEquals(1000000.0, (float) $addOp->paid_amount);

        $p2 = Payment::where('surgery_id', $surgery->id)->latest('id')->first();
        $this->assertEquals(1000000.0, (float) $p2->amount);
        $this->assertEquals(0.0, (float) $p2->insurance_share);
    }

    public function test_accountant_can_settle_and_post_primary_and_additional_operations_independently_and_show_both_in_staff_settlements(): void
    {
        $extraOpType = SurgicalOperation::create([
            'name' => 'بتر اصبع قدم سكري',
            'category' => 'الجراحة العامة',
            'fee' => 1000000,
        ]);

        $room = \App\Models\Room::create([
            'room_number' => '501',
            'type' => 'خاص',
            'status' => 'occupied',
            'department_id' => $this->department->id,
            'price_per_day' => 50000,
        ]);

        $surgery = Surgery::create([
            'patient_id' => $this->moiPatient->id,
            'doctor_id' => $this->surgeon->id,
            'department_id' => $this->department->id,
            'room_id' => $room->id,
            'surgery_type' => 'اعادة عملية تكميم معدة الى تحويل مسار مطوق',
            'surgery_fee' => 1000000,
            'surgery_fee_paid_amount' => 1150000,
            'surgery_fee_paid' => 'paid',
            'room_fee' => 0,
            'insurance_type' => 'moi',
            'copay_percentage' => 15.0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'operation_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'paid',
            'billing_status' => 'ready',
        ]);

        $addOp = SurgeryAdditionalOperation::create([
            'surgery_id' => $surgery->id,
            'surgical_operation_id' => $extraOpType->id,
            'fee' => 1000000,
            'coverage_type' => 'cash',
            'copay_percentage' => 100.0,
            'payment_status' => 'paid',
            'paid_amount' => 1000000,
        ]);

        // 1. تقسيم وترحيل العملية الأولى (داخلية 15% - 1,000,000)
        $revPrimary = $this->actingAs($this->accountant)->get(route('accountant.surgeries.review', $surgery->id));
        $revPrimary->assertOk();
        $revPrimary->assertSee('اعادة عملية تكميم معدة الى تحويل مسار مطوق');

        $this->actingAs($this->accountant)->post(route('accountant.surgeries.settle', $surgery->id), [
            'surgeon_id' => $this->surgeon->id,
            'anesthesiologist_id' => $this->anesthesiologist->id,
            'total_patient_fee' => 1000000,
            'total_paid_amount' => 1000000,
            'surgeon_share' => 400000,
            'anesthesiologist_share' => 100000,
            'or_fee' => 480000,
            'distribution_breakdown' => ['moi_fee_amount' => 20000],
        ])->assertRedirect();

        // لا يزال الحجز ينتظر تقسيم العملية الثانية الإضافية
        $this->assertEquals('ready', $surgery->fresh()->billing_status);

        $this->actingAs($this->accountant)->post(route('accountant.surgeries.post_journal', $surgery->id))->assertRedirect();

        // 2. تقسيم وترحيل العملية الثانية الإضافية (كاش 100% - 1,000,000)
        $revAdd = $this->actingAs($this->accountant)->get(route('accountant.surgeries.review', ['surgery' => $surgery->id, 'op_id' => $addOp->id]));
        $revAdd->assertOk();
        $revAdd->assertSee('بتر اصبع قدم سكري');

        $this->actingAs($this->accountant)->post(route('accountant.surgeries.settle', $surgery->id), [
            'additional_operation_id' => $addOp->id,
            'surgeon_id' => $this->surgeon->id,
            'anesthesiologist_id' => $this->anesthesiologist->id,
            'total_patient_fee' => 1000000,
            'total_paid_amount' => 1000000,
            'surgeon_share' => 550000,
            'anesthesiologist_share' => 120000,
            'or_fee' => 330000,
        ])->assertRedirect();

        // بعد إتمام الشيتين تصبح حالة الحجز settled بالكامل
        $this->assertEquals('settled', $surgery->fresh()->billing_status);

        $this->actingAs($this->accountant)->post(route('accountant.surgeries.post_journal', $surgery->id), [
            'additional_operation_id' => $addOp->id,
        ])->assertRedirect();

        // التحقق من وجود شيتين وقيدين محاسبيين مستقلين
        $this->assertEquals(2, SurgerySettlement::where('surgery_id', $surgery->id)->count());
        $this->assertEquals(2, JournalEntry::where('reference_type', SurgerySettlement::class)->count());

        // 3. التحقق من ظهورهما كسطرين مستقلين في تسويات الكوادر الطبية للجراح والمخدر
        $staffResp = $this->actingAs($this->accountant)->get(route('accounting.staff-settlements.index', [
            'staff_type' => 'doctor',
            'staff_id' => $this->surgeon->id,
        ]));
        $staffResp->assertOk();
        $staffResp->assertSee('400,000');
        $staffResp->assertSee('550,000');
        $staffResp->assertSee('بتر اصبع قدم سكري');
    }
}
