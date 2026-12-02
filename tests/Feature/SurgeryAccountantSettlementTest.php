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

        // Assert surgeon payable 232141 was credited
        $docAcc = Account::where('code', '232141')->first();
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
        $response->assertSee('فائدة قرض المصرف (تمويل مستحقات الضمان)');
        $response->assertSee('2321431');
        $response->assertSee('ربح هيئة الضمان الصحي (عمولة الضمان - 5%)');
        $response->assertSee('384731');
        $response->assertSee('ايرادات عرضية خدمات الضمان');
        $response->assertSee('49211');
        $response->assertSee('الملاحظات الجراحية واستخدام الأجهزة');

        // 4. تسوية العملية وحفظ التوزيع مع تعديل فائدة القرض وإيرادات الضمان العرضية يدوياً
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

        // 5. التحقق من ظهور أسطر الاستقطاع بالحسابات الجديدة في واجهة الترحيل
        $postingRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.posting', $this->surgery->id));
        $postingRes->assertStatus(200);
        $postingRes->assertSee('2321431');
        $postingRes->assertSee('384731');
        $postingRes->assertSee('49211');
        $postingRes->assertSee('ايرادات عرضية خدمات الضمان');
    }

    public function test_full_18_item_parity_across_review_posting_journal_and_print_sheet(): void
    {
        foreach ([
            ['code' => '2326111', 'name' => 'وسيط مقبوضات المرضى', 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '23214', 'name' => 'دائنون قطاع خاص', 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '4312111', 'name' => 'إيراد صالة العمليات', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '4312112', 'name' => 'إيراد الأجهزة التخصصية', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '4312121', 'name' => 'إيراد المختبر', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '4312131', 'name' => 'إيراد الأشعة', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '4312141', 'name' => 'إيراد الإقامة', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '431218', 'name' => 'إيرادات أخرى', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '3263', 'name' => 'مواد طبية مستهلكة', 'account_type' => 'expense', 'nature' => 'debit'],
            ['code' => '384732', 'name' => 'رسوم عقود الرعاية الصحية لوزارة الداخلية', 'account_type' => 'expense', 'nature' => 'debit'],
        ] as $accData) {
            Account::firstOrCreate(
                ['code' => $accData['code']],
                [
                    'name' => $accData['name'],
                    'level' => 5,
                    'account_type' => $accData['account_type'],
                    'nature' => $accData['nature'],
                    'is_postable' => true,
                    'is_active' => true,
                    'company_id' => 1,
                ]
            );
        }

        $this->surgery->update([
            'insurance_type' => 'moi',
            'copay_percentage' => 15.0,
            'surgery_fee' => 1000000,
            'surgery_fee_paid_amount' => 150000,
        ]);

        // مجموع البنود = 1,000,000 تماماً (بدون نسبة 13% الملغاة، حيث حصة الصالة المباشرة 230,000):
        // 350000 + 100000 + 30000 + 20000 + 10000 + 50000 + 40000 + 60000 + 25000 + 15000 + 30000 + 20000 + 230000 + 20000 = 1,000,000
        $payload = [
            'surgeon_id' => $this->surgeon->id,
            'anesthesiologist_id' => $this->anesthesiologist->id,
            'surgical_assistant_name' => 'مساعد جراح',
            'anesthesia_assistant_name' => 'مساعد تخدير',
            'theater_attendant_name' => 'معين صالة',
            'anesthesia_type' => 'تخدير عام',
            'total_patient_fee' => 1000000,
            'total_paid_amount' => 1000000,
            'surgeon_share' => 350000,
            'anesthesiologist_share' => 100000,
            'surgical_assistant_share' => 30000,
            'anesthesia_assistant_share' => 20000,
            'theater_attendant_share' => 10000,
            'devices_cost' => 50000,
            'other_fees_lab' => 40000,
            'radiology_cost_share' => 60000,
            'or_consumables_cost' => 25000,
            'other_fees' => 15000,
            'room_fee' => 30000,
            'or_fee' => 230000,
            'hospital_share' => 20000,
            'distribution_breakdown' => [
                'moi_fee_amount' => 20000,
            ],
        ];

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), $payload)
            ->assertRedirect(route('accountant.surgeries.review', $this->surgery->id))
            ->assertSessionHas('success');

        $postingRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.posting', $this->surgery->id));
        $postingRes->assertOk();
        $postingRes->assertSee('القيد متوازن تماماً (0 د.ع فارق)');
        $postingRes->assertSee('4312121');
        $postingRes->assertSee('4312131');
        $postingRes->assertSee('3263');
        $postingRes->assertSee('384732');
        $postingRes->assertDontSee('صافي إيراد المستشفى من نسبة قوى الأمن الداخلي (13%)');
        $postingRes->assertSee('250,000'); // إجمالي حصة المستشفى والصالة (230000 + 20000)

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.post_journal', $this->surgery->id))
            ->assertRedirect(route('accountant.surgeries.posting', $this->surgery->id))
            ->assertSessionHas('success');

        $settlement = SurgerySettlement::where('surgery_id', $this->surgery->id)->firstOrFail();
        $entry = \App\Models\Accounting\JournalEntry::with('lines')->findOrFail($settlement->journal_entry_id);

        $this->assertEquals(1000000.0, (float) $entry->lines->sum('debit'));
        $this->assertEquals(1000000.0, (float) $entry->lines->sum('credit'));
        $this->assertNotNull($entry->lines->where('account_id', Account::where('code', '4312121')->value('id'))->first());
        $this->assertNotNull($entry->lines->where('account_id', Account::where('code', '4312131')->value('id'))->first());
        $this->assertNotNull($entry->lines->where('account_id', Account::where('code', '3263')->value('id'))->first());

        $printRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.print_sheet', $this->surgery->id));
        $printRes->assertOk();
        $printRes->assertSee('4312121');
        $printRes->assertSee('4312131');
        $printRes->assertSee('1,000,000 د.ع');
    }

    public function test_review_prefills_only_package_included_items_and_preserves_zero_values(): void
    {
        $labTest = \App\Models\LabTest::create([
            'name' => 'CBC',
            'code' => 'LAB-CBC',
            'category' => 'أمراض الدم',
            'price' => 25000,
        ]);
        \App\Models\SurgeryLabTest::create([
            'surgery_id' => $this->surgery->id,
            'lab_test_id' => $labTest->id,
            'payment_status' => 'paid',
            'is_package_included' => false,
        ]);

        \App\Models\SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'name' => 'فتح طبلة منفصل',
            'price' => 15000,
            'total_amount' => 15000,
            'payment_status' => 'paid',
            'is_package_included' => false,
        ]);

        \App\Models\SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'name' => 'مفرش مشمول بالباقة',
            'price' => 12000,
            'total_amount' => 12000,
            'payment_status' => 'paid',
            'is_package_included' => true,
        ]);

        $reviewInitial = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', $this->surgery->id));
        $reviewInitial->assertOk();
        $reviewInitial->assertSee('id="lab_cost_input"', false);
        $reviewInitial->assertDontSee('name="other_fees_lab" id="lab_cost_input"'."\n".'                                           class="form-control form-control-sm text-center sheet-input"'."\n".'                                           value="25000"', false);
        $reviewInitial->assertSee('value="12000"', false);

        // حفظ الشيت بقيمة 0 للمختبر والمتفرقات والتأكد من بقائها 0 عند إعادة التحميل
        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), [
                'surgeon_id' => $this->surgeon->id,
                'total_patient_fee' => 850000,
                'total_paid_amount' => 850000,
                'surgeon_share' => 500000,
                'other_fees_lab' => 0,
                'other_fees' => 0,
                'or_fee' => 350000,
            ])
            ->assertRedirect(route('accountant.surgeries.review', $this->surgery->id));

        $reviewReloaded = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', $this->surgery->id));
        $reviewReloaded->assertOk();
        $reviewReloaded->assertDontSee('value="12000"', false);
        $reviewReloaded->assertDontSee('value="15000"', false);
    }

    public function test_legacy_settlement_without_lab_or_rad_breakdown_keys_reconciles_with_zero_gap(): void
    {
        $labTest = \App\Models\LabTest::create([
            'name' => 'تحليل سابق',
            'code' => 'LAB-LEG',
            'category' => 'كيمياء',
            'price' => 35000,
        ]);
        \App\Models\SurgeryLabTest::create([
            'surgery_id' => $this->surgery->id,
            'lab_test_id' => $labTest->id,
            'included_deductible_price' => 35000,
            'payment_status' => 'paid',
            'is_package_included' => true,
        ]);

        // محاكاة شيت قديم محفوظ قبل التحديث بدون مفتاح lab_cost_share في distribution_breakdown
        SurgerySettlement::create([
            'surgery_id' => $this->surgery->id,
            'settled_by' => $this->accountant->id,
            'settled_at' => now(),
            'surgeon_id' => $this->surgeon->id,
            'total_patient_fee' => 850000,
            'total_paid_amount' => 850000,
            'surgeon_share' => 450000,
            'anesthesiologist_share' => 100000,
            'or_consumables_cost' => 15000,
            'or_fee' => 230000,
            'hospital_share' => 20000,
            'distribution_breakdown' => [],
            'status' => 'distributed',
        ]);

        // المجموع المحفوظ = 815,000 + الفحص المختبري 35,000 = 850,000
        $postingRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.posting', $this->surgery->id));
        $postingRes->assertOk();
        $postingRes->assertSee('القيد متوازن تماماً (0 د.ع فارق)');
        $postingRes->assertSee('35,000');
        $postingRes->assertSee('15,000');
        $postingRes->assertSee('20,000');
    }

    public function test_pending_reviews_search_works_without_sql_errors_and_resets_page_on_tab_switch(): void
    {
        $patientUser = $this->patient->user;
        $patientUser->update(['name' => 'مريض اختبار البحث الدقيق', 'phone' => '07701234567']);
        $this->patient->update(['national_id' => 'NAT-998877']);
        $this->surgeon->user->update(['name' => 'د. جراح البحث الفريد']);
        $this->surgery->update([
            'surgery_type' => 'عملية قلبية تخصصية',
            'surgeon_name' => null,
        ]);

        // البحث بالاسم، رقم الهوية، اسم الجراح (من علاقة doctor.user)، رقم العملية مع #، ومن رابط يحمل page=2
        foreach ([
            'مريض اختبار البحث',
            'NAT-998877',
            'جراح البحث الفريد',
            'قلبية تخصصية',
            '#'.$this->surgery->id,
        ] as $term) {
            $res = $this->actingAs($this->accountant)
                ->get(route('accountant.surgeries.index', ['search' => $term]));
            $res->assertOk();
            $res->assertSee('مريض اختبار البحث الدقيق');
        }

        // عند وجود page=2 مع tab أو search لا يجب أن يكرر رابط التبويب page=2
        $pageTwoRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.index', ['page' => 2, 'search' => 'مريض اختبار البحث']));
        $pageTwoRes->assertOk();
        $pageTwoRes->assertDontSee('page=2&amp;tab=settled', false);
        $pageTwoRes->assertDontSee('tab=settled&amp;page=2', false);
    }

    public function test_moi_review_form_excludes_13_percent_hospital_net_revenue_line(): void
    {
        $this->surgery->update([
            'insurance_type' => 'moi',
            'copay_percentage' => 15.0,
            'surgery_fee' => 3600000,
            'surgery_fee_paid_amount' => 540000,
        ]);

        $res = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', $this->surgery->id));

        $res->assertOk();
        $res->assertSee('رسوم ضمان قوى الأمن الداخلي (الداخلية - 2%)');
        $res->assertSee('72000');
        $res->assertDontSee('صافي إيراد المستشفى من نسبة الداخلية (13%)');
        $res->assertDontSee('moi_hospital_net_revenue');
        $res->assertDontSee('468000');
    }

    public function test_dynamic_plus_extra_staff_and_line_items_flow_to_posting_journal_staff_settlement_and_print(): void
    {
        foreach ([
            ['code' => '2326111', 'name' => 'وسيط مقبوضات المرضى', 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '232141', 'name' => 'دائنو الأطباء والكوادر الطبية', 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '4312111', 'name' => 'إيراد صالة العمليات', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '4312112', 'name' => 'إيراد الأجهزة التخصصية', 'account_type' => 'revenue', 'nature' => 'credit'],
            ['code' => '4312121', 'name' => 'إيراد المختبر', 'account_type' => 'revenue', 'nature' => 'credit'],
        ] as $accData) {
            Account::firstOrCreate(
                ['code' => $accData['code']],
                [
                    'name' => $accData['name'],
                    'level' => 5,
                    'account_type' => $accData['account_type'],
                    'nature' => $accData['nature'],
                    'is_postable' => true,
                    'is_active' => true,
                    'company_id' => 1,
                ]
            );
        }

        $secondAsst = \App\Models\SurgicalAssistant::create([
            'name' => 'مساعد جراح ثانٍ محمود',
            'type' => 'surgical',
            'is_active' => true,
        ]);

        // إجمالي 850,000 = 300,000 + 100,000 + 150,000 (جراح ثانٍ) + 40,000 (مساعد ثانٍ) + 60,000 (جهاز إضافي) + 20,000 (مختبر إضافي) + 180,000 (صالة)
        $payload = [
            'surgeon_id' => $this->surgeon->id,
            'anesthesiologist_id' => $this->anesthesiologist->id,
            'total_patient_fee' => 850000,
            'total_paid_amount' => 850000,
            'surgeon_share' => 300000,
            'anesthesiologist_share' => 100000,
            'or_fee' => 180000,
            'extra_staff' => [
                [
                    'role' => 'surgeon',
                    'doctor_id' => $this->newSurgeon->id,
                    'name' => $this->newSurgeon->user->name,
                    'amount' => 150000,
                    'note' => 'جراح مشارك ثانٍ',
                ],
                [
                    'role' => 'surgical_assistant',
                    'assistant_id' => $secondAsst->id,
                    'name' => $secondAsst->name,
                    'amount' => 40000,
                    'note' => 'مساعد إضافي',
                ],
            ],
            'extra_line_items' => [
                [
                    'category' => 'devices',
                    'label' => 'جهاز ناظور ثانٍ إضافي',
                    'amount' => 60000,
                ],
                [
                    'category' => 'lab',
                    'label' => 'فحص مخبري إضافي',
                    'amount' => 20000,
                ],
            ],
        ];

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), $payload)
            ->assertRedirect(route('accountant.surgeries.review', $this->surgery->id))
            ->assertSessionHas('success');

        $postingRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.posting', $this->surgery->id));
        $postingRes->assertOk();
        $postingRes->assertSee('القيد متوازن تماماً (0 د.ع فارق)');
        $postingRes->assertSee('د. كرار الجراح الجديد');
        $postingRes->assertSee('مساعد جراح ثانٍ محمود');
        $postingRes->assertSee('جهاز ناظور ثانٍ إضافي');
        $postingRes->assertSee('فحص مخبري إضافي');

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.post_journal', $this->surgery->id))
            ->assertRedirect(route('accountant.surgeries.posting', $this->surgery->id))
            ->assertSessionHas('success');

        $settlement = SurgerySettlement::where('surgery_id', $this->surgery->id)->firstOrFail();
        $entry = \App\Models\Accounting\JournalEntry::with('lines')->findOrFail($settlement->journal_entry_id);
        $this->assertEquals(850000.0, (float) $entry->lines->sum('debit'));
        $this->assertEquals(850000.0, (float) $entry->lines->sum('credit'));

        // التحقق من تحديث رصيد الجراح الثاني وظهوره في شاشة تسوية الكوادر
        $doc2Fin = \App\Models\DoctorFinancialAccount::where('doctor_id', $this->newSurgeon->id)->first();
        $this->assertNotNull($doc2Fin);
        $this->assertEquals(150000.0, (float) $doc2Fin->balance);

        $staffDocRes = $this->actingAs($this->admin)->get(route('accounting.staff-settlements.index', [
            'staff_type' => 'doctor',
            'staff_id' => $this->newSurgeon->id,
        ]));
        $staffDocRes->assertOk();
        $staffDocRes->assertSee('150,000');
        $staffDocRes->assertSee('جراح مشارك');

        $staffAsstRes = $this->actingAs($this->admin)->get(route('accounting.staff-settlements.index', [
            'staff_type' => 'surgical_assistant',
            'staff_id' => $secondAsst->id,
        ]));
        $staffAsstRes->assertOk();
        $staffAsstRes->assertSee('40,000');

        // التحقق من ورقة الطباعة
        $printRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.print_sheet', $this->surgery->id));
        $printRes->assertOk();
        $printRes->assertSee('د. كرار الجراح الجديد');
        $printRes->assertSee('جهاز ناظور ثانٍ إضافي');
    }

    public function test_combined_two_operations_type_change_banner_and_two_devices_work_seamlessly(): void
    {
        $extraOpType = \App\Models\SurgicalOperation::create([
            'name' => 'رفع التصاقات بطنية',
            'category' => 'الجراحة العامة',
            'fee' => 450000,
        ]);

        $addOp = \App\Models\SurgeryAdditionalOperation::create([
            'surgery_id' => $this->surgery->id,
            'surgical_operation_id' => $extraOpType->id,
            'fee' => 450000,
            'coverage_type' => 'cash',
            'copay_percentage' => 100.0,
        ]);

        $dev1 = MedicalDevice::create(['name' => 'ناظور بطن HD', 'type' => 'تنظير', 'usage_price' => 100000, 'status' => 'active']);
        $dev2 = MedicalDevice::create(['name' => 'جهاز تخدير PCA', 'type' => 'تخدير', 'usage_price' => 75000, 'status' => 'active']);
        $this->surgery->medicalDevices()->attach([
            $dev1->id => ['price' => 100000, 'assigned_by' => $this->admin->id],
            $dev2->id => ['price' => 75000, 'assigned_by' => $this->admin->id],
        ]);

        $this->surgery->update([
            'previous_surgery_type' => 'عملية قيصرية أولى',
            'billing_status' => 'pending_review',
        ]);
        \App\Models\SurgeryTypeChange::create([
            'surgery_id' => $this->surgery->id,
            'old_type' => 'عملية قيصرية أولى',
            'new_type' => 'عملية قيصرية ثانية',
            'changed_by' => $this->admin->id,
        ]);

        // فتح الشيت مع توحيد العمليتين (850,000 + 450,000 = 1,300,000) وظهور الجهازين وسجل تبديل النوع
        $reviewCombined = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', ['surgery' => $this->surgery->id, 'combine_ops' => 1]));
        $reviewCombined->assertOk();
        $reviewCombined->assertSee('عملية قيصرية أولى');
        $reviewCombined->assertSee('رفع التصاقات بطنية');
        $reviewCombined->assertSee('1,300,000');
        $reviewCombined->assertSee('ناظور بطن HD');
        $reviewCombined->assertSee('جهاز تخدير PCA');
        $reviewCombined->assertSee('175,000');

        // اعتماد السعر من داخل الشيت عبر confirmPrices مع redirect_to=review
        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.confirm', $this->surgery->id), [
                'redirect_to' => 'review',
                'surgery_fee' => 850000,
                'additional_ops' => [$addOp->id => 450000],
                'device_prices' => [$dev1->id => 100000, $dev2->id => 75000],
            ])
            ->assertRedirect(route('accountant.surgeries.review', $this->surgery->id));

        // تصفية الشيت الموحد للعمليتين (1,300,000)
        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), [
                'surgeon_id' => $this->surgeon->id,
                'anesthesiologist_id' => $this->anesthesiologist->id,
                'included_additional_op_ids' => [$addOp->id],
                'total_patient_fee' => 1300000,
                'total_paid_amount' => 1300000,
                'surgeon_share' => 600000,
                'anesthesiologist_share' => 200000,
                'devices_cost' => 175000,
                'or_fee' => 325000,
            ])
            ->assertRedirect(route('accountant.surgeries.review', $this->surgery->id))
            ->assertSessionHas('success');

        // تصبح حالة الحجز settled بالكامل لأن الإضافية مشمولة بالشيت الموحد
        $this->assertEquals('settled', $this->surgery->fresh()->billing_status);
    }

    public function test_admin_can_link_or_theaters_to_cost_centers_in_departments_and_post_to_actual_theater_cost_center(): void
    {
        foreach ([
            ['code' => '2326111', 'name' => 'وسيط مقبوضات المرضى', 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '232141', 'name' => 'دائنو الأطباء والكوادر الطبية', 'account_type' => 'liability', 'nature' => 'credit'],
            ['code' => '4312111', 'name' => 'إيراد صالة العمليات', 'account_type' => 'revenue', 'nature' => 'credit'],
        ] as $accData) {
            Account::firstOrCreate(
                ['code' => $accData['code']],
                [
                    'name' => $accData['name'],
                    'level' => 5,
                    'account_type' => $accData['account_type'],
                    'nature' => $accData['nature'],
                    'is_postable' => true,
                    'is_active' => true,
                    'company_id' => 1,
                ]
            );
        }

        $ccParent = \App\Models\Accounting\CostCenter::firstOrCreate(
            ['code' => '11', 'company_id' => 1],
            ['name' => 'صالات العمليات', 'level' => 2, 'is_active' => true]
        );
        $ccTheater2 = \App\Models\Accounting\CostCenter::firstOrCreate(
            ['code' => '114', 'company_id' => 1],
            ['name' => 'صالة العمليات رقم 2', 'parent_id' => $ccParent->id, 'level' => 3, 'is_active' => true]
        );

        // إضافة صالة العمليات 2 وربطها بمركز الكلفة 114 من شاشة /departments/admin
        $this->actingAs($this->admin)
            ->post(route('departments.or-locations.store'), [
                'name' => 'صالة العمليات 2',
                'code' => 'OR-2',
                'cost_center_id' => $ccTheater2->id,
                'sync_waiting_theater' => '1',
            ])
            ->assertRedirect(route('departments.admin', ['tab' => 'theaters']))
            ->assertSessionHas('success');

        $orLoc2 = Location::where('name', 'صالة العمليات 2')->firstOrFail();
        $this->assertEquals($ccTheater2->id, $orLoc2->cost_center_id);

        $this->surgery->update(['location_id' => $orLoc2->id]);

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), [
                'surgeon_id' => $this->surgeon->id,
                'total_patient_fee' => 850000,
                'total_paid_amount' => 850000,
                'surgeon_share' => 500000,
                'or_fee' => 350000,
            ])
            ->assertRedirect();

        $postingRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.posting', $this->surgery->id));
        $postingRes->assertOk();
        $postingRes->assertSee('114 - صالة العمليات رقم 2');

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.post_journal', $this->surgery->id))
            ->assertRedirect();

        $settlement = SurgerySettlement::where('surgery_id', $this->surgery->id)->firstOrFail();
        $entry = \App\Models\Accounting\JournalEntry::with('lines')->findOrFail($settlement->journal_entry_id);
        $orAccId = Account::where('code', '4312111')->value('id');
        $orLine = $entry->lines->where('account_id', $orAccId)->first();
        $this->assertNotNull($orLine);
        $this->assertEquals($ccTheater2->id, $orLine->cost_center_id);
    }
}
