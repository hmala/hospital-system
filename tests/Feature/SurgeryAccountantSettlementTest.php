<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorDue;
use App\Models\Hospital;
use App\Models\Location;
use App\Models\MedicalDevice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Room;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Surgery;
use App\Models\SurgerySettlement;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurgeryAccountantSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $accountant;

    protected Doctor $surgeon;

    protected Doctor $newSurgeon;

    protected Doctor $anesthesiologist;

    protected Patient $patient;

    protected Surgery $surgery;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $fy = \App\Models\Accounting\FiscalYear::firstOrCreate(
            ['id' => 1],
            [
                'name' => 'السنة المالية 2026',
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
                'period_number' => 1,
                'name' => 'الفترة 1',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'is_closed' => false,
            ]
        );

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->accountant = User::factory()->create(['is_active' => true]);
        $this->accountant->givePermissionTo('review surgery prices');

        Hospital::firstOrCreate(
            ['id' => 1],
            [
                'name' => 'مستشفى الفيحاء',
                'owner_name' => 'الإدارة',
                'phone' => '07700000000',
                'address' => 'البصرة',
            ]
        );

        $dept = Department::firstOrCreate(
            ['id' => 1],
            ['name' => 'الجراحة العامة', 'code' => 'SURG']
        );

        // Surgeon 1
        $userSurgeon = User::factory()->create(['name' => 'د. حيدر الجراح']);
        $this->surgeon = Doctor::create([
            'user_id' => $userSurgeon->id,
            'department_id' => $dept->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'FICMS',
            'license_number' => 'DOC-SURG-1',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        // Surgeon 2
        $userNewSurgeon = User::factory()->create(['name' => 'د. كرار الجراح الجديد']);
        $this->newSurgeon = Doctor::create([
            'user_id' => $userNewSurgeon->id,
            'department_id' => $dept->id,
            'specialization' => 'جراحة المنظار',
            'qualification' => 'CABMS',
            'license_number' => 'DOC-SURG-2',
            'consultation_fee' => 30000,
            'is_active' => true,
        ]);

        // Anesthesiologist
        $userAnes = User::factory()->create(['name' => 'د. نماء طبيبة التخدير']);
        $this->anesthesiologist = Doctor::create([
            'user_id' => $userAnes->id,
            'department_id' => $dept->id,
            'specialization' => 'تخدير وعناية مركزة',
            'qualification' => 'بورد تخدير',
            'license_number' => 'DOC-ANES-1',
            'consultation_fee' => 20000,
            'type' => 'anesthesia',
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'صفا محمد أحمد']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'gender' => 'female',
            'date_of_birth' => '1995-05-15',
            'national_id' => '1995000001',
            'medical_number' => 'MED-1234',
        ]);

        $room = Room::create([
            'room_number' => '402',
            'type' => 'خاص',
            'status' => 'occupied',
            'department_id' => $dept->id,
            'price_per_day' => 50000,
        ]);

        $this->surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->surgeon->id,
            'surgeon_name' => $this->surgeon->user->name,
            'department_id' => $dept->id,
            'room_id' => $room->id,
            'room_checkin_at' => now()->subDay(),
            'surgery_type' => 'عملية قيصرية ثانية',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'completed',
            'discharged_at' => now(),
            'surgery_fee' => 850000,
            'surgery_fee_paid_amount' => 850000,
            'payment_status' => 'paid',
            'billing_status' => 'ready',
        ]);

        Payment::create([
            'patient_id' => $this->patient->id,
            'surgery_id' => $this->surgery->id,
            'amount' => 850000,
            'cash_amount' => 850000,
            'patient_share' => 850000,
            'payment_type' => 'surgery',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'receipt_number' => 'REC-SURG-001',
            'paid_at' => now(),
        ]);
    }

    public function test_accountant_can_view_surgeries_index_with_tabs_and_kpis(): void
    {
        $response = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.index'));

        $response->assertStatus(200);
        $response->assertViewIs('accountant.surgeries.index');
        $response->assertSee('محاسبة وتصفية العمليات الجراحية');
        $response->assertSee('جاهزة للتسوية');
        $response->assertSee('قيد الرقود والمتابعة');
        $response->assertSee('شيتات مسواة');
        $response->assertSee('صفا محمد أحمد');
    }

    public function test_accountant_can_view_surgery_review_form_with_consumables_and_devices(): void
    {
        // Add medical device
        $device = MedicalDevice::create([
            'name' => 'جهاز PCA',
            'type' => 'تخدير وألم',
            'usage_price' => 100000,
            'is_active' => true,
        ]);
        $this->surgery->medicalDevices()->attach($device->id, [
            'price' => 100000,
            'assigned_by' => $this->admin->id,
        ]);

        // Add OR location and Ward location
        $orLoc = Location::create([
            'name' => 'صالة العمليات 1',
            'type' => 'sub',
        ]);
        $wardLoc = Location::create([
            'name' => 'ردهة الطابق الرابع',
            'type' => 'sub',
        ]);

        $product = Product::create([
            'name' => 'خيوط جراحية Vicryl',
            'category' => 'surgical',
            'price' => 15000,
            'unit' => 'قطعة',
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $orLoc->id,
            'internal_barcode' => 'VIC-123456',
            'cost_price' => 10000,
            'initial_qty' => 50,
            'current_qty' => 45,
            'received_at' => now(),
            'expiry_date' => now()->addYear(),
        ]);

        StockMovement::create([
            'surgery_id' => $this->surgery->id,
            'batch_id' => $batch->id,
            'from_location_id' => $orLoc->id,
            'quantity' => 2,
            'type' => 'issue_to_patient',
            'user_id' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', $this->surgery->id));

        $response->assertStatus(200);
        $response->assertViewIs('accountant.surgeries.review-form');
        $response->assertSee('عملية قيصرية ثانية');
        $response->assertSee('خيوط جراحية Vicryl');
        $response->assertSee('جهاز PCA');
        $response->assertSee('شيت الاحتساب والتوزيع المالي للعملية');
    }

    public function test_accountant_can_settle_surgery_and_change_surgeon_and_update_doctor_due(): void
    {
        $payload = [
            'surgeon_id' => $this->newSurgeon->id, // Reassigned to surgeon 2
            'anesthesiologist_id' => $this->anesthesiologist->id,
            'surgical_assistant_name' => 'مساعد جراح مصطفى',
            'anesthesia_assistant_name' => 'مساعد تخدير علي',
            'theater_attendant_name' => 'معاون الصالة زين العابدين',
            'anesthesia_type' => 'تخدير نصفي',
            'start_time' => '10:00',
            'end_time' => '11:30',

            // Financial distribution matching 850,000 total
            'total_patient_fee' => 850000,
            'total_paid_amount' => 850000,
            'surgeon_share' => 450000,
            'anesthesiologist_share' => 120000,
            'surgical_assistant_share' => 30000,
            'anesthesia_assistant_share' => 20000,
            'or_consumables_cost' => 20000,
            'ward_consumables_cost' => 10000,
            'devices_cost' => 50000,
            'room_fee' => 50000,
            'or_fee' => 100000,
            'hospital_share' => 0,
            'other_fees' => 0,
            'post_journal_entry' => 0,
        ];

        $response = $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), $payload);

        $response->assertRedirect(route('accountant.surgeries.review', $this->surgery->id));
        $response->assertSessionHas('success');

        $this->surgery->refresh();
        $this->assertEquals($this->newSurgeon->id, $this->surgery->doctor_id);
        $this->assertEquals($this->newSurgeon->user->name, $this->surgery->surgeon_name);
        $this->assertEquals('settled', $this->surgery->billing_status);
        $this->assertEquals('تخدير نصفي', $this->surgery->anesthesia_type);
        $this->assertEquals('مساعد جراح مصطفى', $this->surgery->surgical_assistant_name);

        // Assert settlement record created
        $settlement = SurgerySettlement::where('surgery_id', $this->surgery->id)->first();
        $this->assertNotNull($settlement);
        $this->assertEquals(450000, $settlement->surgeon_share);
        $this->assertEquals(120000, $settlement->anesthesiologist_share);
        $this->assertEquals(90, $settlement->total_duration_minutes); // 10:00 to 11:30 = 90 mins

        // Assert DoctorDue was updated for new surgeon
        $due = DoctorDue::where('doctor_id', $this->newSurgeon->id)->first();
        $this->assertNotNull($due);
        $this->assertEquals(450000, $due->amount);
    }

    public function test_accountant_can_view_posting_stage_and_post_balanced_journal_entry(): void
    {
        $payload = [
            'surgeon_id' => $this->surgeon->id,
            'anesthesiologist_id' => $this->anesthesiologist->id,
            'surgical_assistant_name' => 'مساعد جراح',
            'anesthesia_assistant_name' => 'مساعد تخدير',
            'theater_attendant_name' => 'معين الصالة',
            'anesthesia_type' => 'تخدير عام',
            'start_time' => '09:00',
            'end_time' => '10:30',

            // Financial distribution matching 850,000 total
            'total_patient_fee' => 850000,
            'total_paid_amount' => 850000,
            'surgeon_share' => 500000,
            'anesthesiologist_share' => 150000,
            'surgical_assistant_share' => 30000,
            'anesthesia_assistant_share' => 20000,
            'theater_attendant_share' => 10000,
            'or_consumables_cost' => 0,
            'ward_consumables_cost' => 0,
            'devices_cost' => 0,
            'room_fee' => 50000,
            'or_fee' => 90000,
            'hospital_share' => 0,
            'other_fees' => 0,
        ];

        // 1. تسوية وتوزيع الشيت (حالة distributed)
        $response = $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), $payload);

        $response->assertRedirect(route('accountant.surgeries.review', $this->surgery->id));

        $settlement = SurgerySettlement::where('surgery_id', $this->surgery->id)->first();
        $this->assertNotNull($settlement);
        $this->assertEquals('distributed', $settlement->status);
        $this->assertNull($settlement->journal_entry_id);

        // 2. زيارة واجهة الترحيل الحسابي المالي (Staging View)
        $postingView = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.posting', $this->surgery->id));
        $postingView->assertStatus(200);
        $postingView->assertViewIs('accountant.surgeries.posting');
        $postingView->assertSee('واجهة الترحيل الحسابي المالي');
        $postingView->assertSee('وسيط مقبوضات المرضى');
        $postingView->assertSee('القيد متوازن تماماً');

        // 3. ترحيل القيد رسمياً إلى شجرة الحسابات
        $postResponse = $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.post_journal', $this->surgery->id));

        $postResponse->assertRedirect(route('accountant.surgeries.posting', $this->surgery->id));
        $postResponse->assertSessionHas('success');

        $settlement->refresh();
        $this->assertNotNull($settlement->journal_entry_id);
        $this->assertEquals('posted', $settlement->status);

        $entry = \App\Models\Accounting\JournalEntry::with('lines')->find($settlement->journal_entry_id);
        $this->assertNotNull($entry);
        $this->assertEquals('posted', $entry->status);

        // Assert journal entry is balanced (sum debit == sum credit == 850,000)
        $totalDebit = (float) $entry->lines->sum('debit');
        $totalCredit = (float) $entry->lines->sum('credit');
        $this->assertEquals(850000, $totalDebit);
        $this->assertEquals(850000, $totalCredit);

        // Assert clearing account 2326111 was debited
        $clearingAcc = Account::where('code', '2326111')->first();
        $debitLine = $entry->lines->where('account_id', $clearingAcc->id)->first();
        $this->assertNotNull($debitLine);
        $this->assertEquals(850000, $debitLine->debit);

        // Assert surgeon payable 23214 was credited
        $docAcc = Account::where('code', '23214')->first();
        $surgeonCreditLine = $entry->lines->where('account_id', $docAcc->id)->where('doctor_id', $this->surgeon->id)->first();
        $this->assertNotNull($surgeonCreditLine);
        $this->assertEquals(500000, $surgeonCreditLine->credit);
    }

    public function test_settled_surgery_is_locked_and_can_be_reopened_with_permission(): void
    {
        $payload = [
            'surgeon_id' => $this->surgeon->id,
            'total_patient_fee' => 850000,
            'total_paid_amount' => 850000,
            'surgeon_share' => 500000,
            'or_fee' => 350000,
        ];

        // اعتماد الشيت
        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), $payload);

        $settlement = SurgerySettlement::where('surgery_id', $this->surgery->id)->first();
        $this->assertEquals('distributed', $settlement->status);

        // مستخدم عادي بدون صلاحية إعادة الفتح لا يمكنه إعادة التعديل
        $regularUser = User::factory()->create(['is_active' => true]);
        $regularUser->givePermissionTo('review surgery prices');

        $blockedRes = $this->actingAs($regularUser)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), $payload);
        $blockedRes->assertSessionHas('error');

        // مستخدم يملك صلاحية reopen surgery settlement يقوم بإعادة فتح الشيت
        $privilegedAccountant = User::factory()->create(['is_active' => true]);
        $privilegedAccountant->givePermissionTo(['review surgery prices', 'reopen surgery settlement']);

        $reopenRes = $this->actingAs($privilegedAccountant)
            ->post(route('accountant.surgeries.reopen', $this->surgery->id));
        $reopenRes->assertRedirect(route('accountant.surgeries.review', $this->surgery->id));
        $reopenRes->assertSessionHas('success');

        $settlement->refresh();
        $this->assertEquals('draft', $settlement->status);
    }

    public function test_review_form_handles_voided_payments_without_hallucinating_fee(): void
    {
        // إبطال الوصل المالي للعملية
        $payment = Payment::where('surgery_id', $this->surgery->id)->first();
        if ($payment) {
            $payment->update([
                'voided_at' => now(),
                'void_type' => 'rebill',
                'void_reason' => 'إلغاء للاختبار',
            ]);
        }

        $response = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', $this->surgery->id));

        $response->assertStatus(200);
        // التحقق من أن المبلغ المقبوض يظهر 0 د.ع ولا يتم تعويضه بسعر العملية الكامل
        $response->assertSee('المبلغ المقبوض: 0 د.ع');
    }

    public function test_review_form_renders_package_inclusion_warnings_and_health_insurance_breakdown(): void
    {
        // 1. إضافة خدمة إضافية وتحليل مختبري مشمولين بالباقة
        \App\Models\SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'name' => 'مفرش عمليات جراحي معقم',
            'price' => 15000,
            'paid_amount' => 15000,
            'payment_status' => 'paid',
            'is_package_included' => true,
        ]);

        \App\Models\SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'name' => 'خدمة فتح طبلة منفصلة',
            'price' => 10000,
            'paid_amount' => 10000,
            'payment_status' => 'paid',
            'is_package_included' => false,
        ]);

        // 2. ضبط التأمين كضمان صحي فئة H (تحمل 25%)
        $this->surgery->update([
            'insurance_type' => 'hi',
            'policy_category' => 'H',
            'copay_percentage' => 25.0,
            'surgery_type' => 'استئصال المرارة بالناظور',
        ]);

        // 3. زيارة الشاشة والتأكد من عناصر التصميم والرسائل
        $response = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', $this->surgery->id));

        $response->assertStatus(200);
        $response->assertSee('استئصال المرارة بالناظور');
        $response->assertSee('الفئة H');
        $response->assertSee('مفرش عمليات جراحي معقم');
        $response->assertSee('مشمولة بالباقة (استقطاع من العملية)');
        $response->assertSee('منفصلة (تُسدد بحساب مستقل)');
        $response->assertSee('فائدة قرض المصرف (تمويل مستحقات الضمان - 6%)');
        $response->assertSee('ربح هيئة الضمان الصحي (عمولة الضمان - 5%)');
        $response->assertSee('إيرادات متفرقة للمستشفى (حصة إدارية للضمان - 4%)');
        $response->assertSee('الملاحظات الجراحية واستخدام الأجهزة');

        // 4. تسوية العملية وحفظ التوزيع مع الاستقطاعات
        $fee = (float) $this->surgery->getTotalSurgeryPatientFee();
        $payload = [
            'surgeon_id' => $this->surgeon->id,
            'total_patient_fee' => $fee,
            'total_paid_amount' => $fee,
            'surgeon_share' => round($fee * 0.40),
            'anesthesiologist_share' => round($fee * 0.15),
            'or_fee' => round($fee * 0.30),
            'distribution_breakdown' => [
                'hi_bank_loan_interest' => round($fee * 0.06),
                'hi_insurance_profit' => round($fee * 0.05),
                'hi_misc_revenue' => round($fee * 0.04),
            ],
        ];

        $settleRes = $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), $payload);
        $settleRes->assertSessionHas('success');

        $settlement = SurgerySettlement::where('surgery_id', $this->surgery->id)->first();
        $this->assertNotNull($settlement);
        $this->assertEquals(round($fee * 0.06), $settlement->distribution_breakdown['hi_bank_loan_interest']);

        // 5. التحقق من ظهور أسطر الاستقطاع في واجهة الترحيل
        $postingRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.posting', $this->surgery->id));
        $postingRes->assertStatus(200);
        $postingRes->assertSee('3312');
        $postingRes->assertSee('3361');
    }
}
