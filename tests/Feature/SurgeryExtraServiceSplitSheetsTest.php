<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\FiscalPeriod;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\RevenueMapping;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorSettlement;
use App\Models\DoctorSettlementItem;
use App\Models\Hospital;
use App\Models\HospitalExtraService;
use App\Models\NicuDeliveryObservation;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\SurgeryExtraService;
use App\Models\SurgerySettlement;
use App\Models\User;
use App\Services\Accounting\HospitalRevenueCatalogService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurgeryExtraServiceSplitSheetsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $accountant;

    protected User $nicuNurse;

    protected Doctor $surgeon;

    protected Doctor $anesthesiologist;

    protected Doctor $pediatrician;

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

        Hospital::firstOrCreate(
            ['id' => 1],
            [
                'name' => 'مستشفى الفيحاء',
                'owner_name' => 'الإدارة',
                'phone' => '07700000000',
                'address' => 'البصرة',
            ]
        );

        $surgDept = Department::firstOrCreate(
            ['id' => 1],
            ['name' => 'الجراحة العامة', 'code' => 'SURG']
        );

        $pedDept = Department::create([
            'hospital_id' => 1,
            'name' => 'قسم الأطفال والخدج',
            'code' => 'PED',
            'type' => 'outpatient',
            'room_number' => 'NICU-1',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '20:00:00',
        ]);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->accountant = User::factory()->create(['is_active' => true]);
        $this->accountant->givePermissionTo(['review surgery prices', 'reopen surgery settlement']);

        $this->nicuNurse = User::factory()->create(['is_active' => true]);
        $this->nicuNurse->givePermissionTo('manage nicu delivery observations');

        $surgeonUser = User::factory()->create(['name' => 'د. علي الجراح']);
        $this->surgeon = Doctor::create([
            'user_id' => $surgeonUser->id,
            'department_id' => $surgDept->id,
            'specialization' => 'نسائية وتوليد',
            'qualification' => 'FICMS',
            'license_number' => 'LIC-SURG-1',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        $anesUser = User::factory()->create(['name' => 'د. سرمد المخدر']);
        $this->anesthesiologist = Doctor::create([
            'user_id' => $anesUser->id,
            'department_id' => $surgDept->id,
            'specialization' => 'تخدير وعناية مركزة',
            'qualification' => 'Board',
            'license_number' => 'LIC-ANES-1',
            'consultation_fee' => 20000,
            'type' => 'anesthesia',
            'is_active' => true,
        ]);

        $pedUser = User::factory()->create(['name' => 'د. زينب طبيبة الأطفال']);
        $pedUser->assignRole('nicu_doctor');
        $this->pediatrician = Doctor::create([
            'user_id' => $pedUser->id,
            'department_id' => $pedDept->id,
            'specialization' => 'طب الأطفال والخدج',
            'qualification' => 'CABP',
            'license_number' => 'LIC-PED-1',
            'consultation_fee' => 25000,
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'نور الهدى كريم']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'gender' => 'female',
            'date_of_birth' => '1996-03-10',
            'national_id' => '1996000099',
            'medical_number' => 'MED-9999',
        ]);

        $room = Room::create([
            'room_number' => '305',
            'type' => 'خاص',
            'status' => 'occupied',
            'department_id' => $surgDept->id,
            'price_per_day' => 50000,
        ]);

        $this->surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->surgeon->id,
            'anesthesiologist_id' => $this->anesthesiologist->id,
            'surgeon_name' => $surgeonUser->name,
            'department_id' => $surgDept->id,
            'room_id' => $room->id,
            'room_checkin_at' => now()->subDay(),
            'surgery_type' => 'عملية قيصرية',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00:00',
            'status' => 'completed',
            'discharged_at' => now(),
            'surgery_fee' => 1000000,
            'surgery_fee_paid_amount' => 1000000,
            'payment_status' => 'paid',
            'billing_status' => 'ready',
        ]);
    }

    public function test_admin_can_toggle_settlement_split_flag_on_extra_services(): void
    {
        $service = HospitalExtraService::create([
            'name' => 'PCA',
            'code' => 'PCA-01',
            'category' => 'medical',
            'department' => 'general',
            'default_price' => 200000,
            'is_active' => true,
            'available_in_surgery' => true,
            'requires_settlement_split' => false,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.extra-services.toggle-settlement-split', $service))
            ->assertRedirect();

        $service->refresh();
        $this->assertTrue($service->requires_settlement_split);

        $this->actingAs($this->admin)
            ->get(route('admin.extra-services.index'))
            ->assertOk()
            ->assertSee('شيت تقسيم مستقل');
    }

    public function test_nicu_observation_stores_db_pediatrician_and_prefills_pediatric_extra_service_sheet(): void
    {
        $resusService = HospitalExtraService::create([
            'name' => 'إنعاش طفل',
            'code' => 'RESUS-01',
            'category' => 'nicu',
            'department' => 'all',
            'default_price' => 50000,
            'is_active' => true,
            'available_in_surgery' => true,
            'requires_settlement_split' => true,
        ]);

        $extraResus = SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'service_id' => $resusService->id,
            'name' => 'إنعاش طفل',
            'price' => 50000,
            'quantity' => 1,
            'total_amount' => 50000,
            'payment_status' => 'paid',
            'is_package_included' => false,
        ]);

        Payment::create([
            'patient_id' => $this->patient->id,
            'surgery_id' => $this->surgery->id,
            'amount' => 1050000,
            'cash_amount' => 1050000,
            'patient_share' => 1050000,
            'payment_type' => 'surgery',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'receipt_number' => 'REC-PED-1',
            'paid_at' => now(),
        ]);

        // تسجيل معاينة خدج مع اختيار طبيب الأطفال من قاعدة البيانات
        $this->actingAs($this->nicuNurse)
            ->post(route('nicu.observations.store-manual'), [
                'patient_id' => $this->patient->id,
                'mother_name' => 'نور الهدى كريم',
                'pediatric_doctor_id' => $this->pediatrician->id,
                'delivery_date' => now()->toDateString(),
                'no_of_borns' => 1,
            ])
            ->assertRedirect();

        $obs = NicuDeliveryObservation::latest('id')->firstOrFail();
        $this->assertEquals($this->pediatrician->id, $obs->pediatric_doctor_id);
        $this->assertEquals($this->pediatrician->user_id, $obs->nicu_doctor_id);
        $this->assertEquals($this->pediatrician->user->name, $obs->nicu_doctor_name);
        $this->assertEquals($this->surgery->id, $obs->surgery_id);

        // فتح شيت خدمة إنعاش طفل يجب أن يُظهر الطبيبة ويملأها مسبقاً
        $subSheetRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', [
                'surgery' => $this->surgery->id,
                'extra_id' => $extraResus->id,
            ]));

        $subSheetRes->assertOk();
        $subSheetRes->assertSee('شيت خدمة: إنعاش طفل');
        $subSheetRes->assertSee($this->pediatrician->user->name);
        $subSheetRes->assertSee('value="'.$this->pediatrician->id.'"', false);
    }

    public function test_package_included_extra_service_shows_original_catalog_price_and_deducts_into_other_fees(): void
    {
        $folderService = HospitalExtraService::create([
            'name' => 'أجور فتح طبلة',
            'code' => 'FOLD-01',
            'category' => 'general',
            'department' => 'general',
            'default_price' => 75000,
            'is_active' => true,
            'available_in_surgery' => true,
            'requires_settlement_split' => false,
        ]);

        // في النظام يتم تخزين price=0 أحياناً عند تضمين الخدمة بالباقة
        $includedExtra = SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'service_id' => $folderService->id,
            'name' => 'أجور فتح طبلة',
            'price' => 0,
            'quantity' => 1,
            'total_amount' => 0,
            'included_deductible_price' => null,
            'payment_status' => 'paid',
            'is_package_included' => true,
        ]);

        $this->assertEquals(75000.0, $includedExtra->original_catalog_price);
        $this->assertEquals(75000.0, $includedExtra->effective_deductible_amount);

        Payment::create([
            'patient_id' => $this->patient->id,
            'surgery_id' => $this->surgery->id,
            'amount' => 1000000,
            'cash_amount' => 1000000,
            'patient_share' => 1000000,
            'payment_type' => 'surgery',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'receipt_number' => 'REC-PKG-1',
            'paid_at' => now(),
        ]);

        $res = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', $this->surgery->id));

        $res->assertOk();
        $res->assertSee('75,000 د.ع');
        $res->assertSee('value="75000"', false); // معبأ تلقائياً في حقل other_fees
        $res->assertSee('مستقطع: 75,000 د.ع');
    }

    public function test_revenue_catalog_excludes_splittable_extra_services_and_clears_direct_ones(): void
    {
        $splitAcc = Account::create([
            'code' => '4312199',
            'name' => 'إيراد PCA المتخصصة',
            'account_type' => 'revenue',
            'nature' => 'credit',
            'level' => 5,
            'is_postable' => true,
            'is_active' => true,
        ]);
        $directAcc = Account::create([
            'code' => '4312198',
            'name' => 'إيراد فتح الطبلة المباشر',
            'account_type' => 'revenue',
            'nature' => 'credit',
            'level' => 5,
            'is_postable' => true,
            'is_active' => true,
        ]);

        $pcaService = HospitalExtraService::create([
            'name' => 'PCA',
            'code' => 'PCA-02',
            'category' => 'medical',
            'department' => 'general',
            'default_price' => 200000,
            'is_active' => true,
            'available_in_surgery' => true,
            'requires_settlement_split' => true,
        ]);

        $directService = HospitalExtraService::create([
            'name' => 'فتح طبلة مباشر',
            'code' => 'FOLD-02',
            'category' => 'general',
            'department' => 'general',
            'default_price' => 75000,
            'is_active' => true,
            'available_in_surgery' => true,
            'requires_settlement_split' => false,
        ]);

        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'extra_service',
            'scope_type' => 'service_item',
            'scope_key' => (string) $pcaService->id,
            'account_id' => $splitAcc->id,
            'is_active' => true,
        ]);
        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'extra_service',
            'scope_type' => 'service_item',
            'scope_key' => (string) $directService->id,
            'account_id' => $directAcc->id,
            'is_active' => true,
        ]);

        $payment = Payment::create([
            'patient_id' => $this->patient->id,
            'surgery_id' => $this->surgery->id,
            'amount' => 1275000,
            'total_amount' => 1275000,
            'cash_amount' => 1275000,
            'patient_share' => 1275000,
            'payment_type' => 'surgery',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'receipt_number' => 'REC-MAP-1',
            'paid_at' => now(),
        ]);

        SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'service_id' => $pcaService->id,
            'payment_id' => $payment->id,
            'name' => 'PCA',
            'price' => 200000,
            'total_amount' => 200000,
            'payment_status' => 'paid',
            'is_package_included' => false,
        ]);

        SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'service_id' => $directService->id,
            'payment_id' => $payment->id,
            'name' => 'فتح طبلة مباشر',
            'price' => 75000,
            'total_amount' => 75000,
            'payment_status' => 'paid',
            'is_package_included' => false,
        ]);

        $lines = app(HospitalRevenueCatalogService::class)->decomposePaymentToCreditLines($payment, 1275000.0);

        $accountIds = array_column($lines, 'account_id');
        $this->assertContains($directAcc->id, $accountIds);
        $this->assertNotContains($splitAcc->id, $accountIds);
    }

    public function test_three_independent_sheets_post_separate_balanced_journals_and_pay_staff_without_collision(): void
    {
        $pcaRevenueAcc = Account::create([
            'code' => '4312195',
            'name' => 'إيراد جهاز PCA',
            'account_type' => 'revenue',
            'nature' => 'credit',
            'level' => 5,
            'is_postable' => true,
            'is_active' => true,
        ]);
        $cashBoxAcc = Account::create([
            'code' => '18111',
            'name' => 'الصندوق الرئيسي',
            'account_type' => 'asset',
            'nature' => 'debit',
            'level' => 5,
            'is_postable' => true,
            'is_active' => true,
        ]);

        $resusCatalog = HospitalExtraService::create([
            'name' => 'إنعاش طفل',
            'category' => 'nicu',
            'department' => 'all',
            'default_price' => 50000,
            'is_active' => true,
            'available_in_surgery' => true,
            'requires_settlement_split' => true,
        ]);
        $pcaCatalog = HospitalExtraService::create([
            'name' => 'PCA',
            'category' => 'medical',
            'department' => 'general',
            'default_price' => 200000,
            'is_active' => true,
            'available_in_surgery' => true,
            'requires_settlement_split' => true,
        ]);

        RevenueMapping::create([
            'company_id' => 1,
            'module' => 'extra_service',
            'scope_type' => 'service_item',
            'scope_key' => (string) $pcaCatalog->id,
            'account_id' => $pcaRevenueAcc->id,
            'is_active' => true,
        ]);

        $resusExtra = SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'service_id' => $resusCatalog->id,
            'name' => 'إنعاش طفل',
            'price' => 50000,
            'total_amount' => 50000,
            'payment_status' => 'paid',
            'is_package_included' => false,
        ]);
        $pcaExtra = SurgeryExtraService::create([
            'surgery_id' => $this->surgery->id,
            'service_id' => $pcaCatalog->id,
            'name' => 'PCA',
            'price' => 200000,
            'total_amount' => 200000,
            'payment_status' => 'paid',
            'is_package_included' => false,
        ]);

        // إجمالي المقبوض = 1,000,000 عملية + 50,000 إنعاش طفل + 200,000 PCA = 1,250,000
        Payment::create([
            'patient_id' => $this->patient->id,
            'surgery_id' => $this->surgery->id,
            'amount' => 1250000,
            'cash_amount' => 1250000,
            'patient_share' => 1250000,
            'payment_type' => 'surgery',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'receipt_number' => 'REC-3SHEETS-1',
            'paid_at' => now(),
        ]);

        // شاشة المراجعة الرئيسية يجب أن تعرض 3 شيتات وتخصم 250,000 من مستلم العملية الرئيسي لتجنب التكرار
        $primaryReview = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.review', $this->surgery->id));
        $primaryReview->assertOk();
        $primaryReview->assertSee('3 شيتات تقسيم مستقلة');
        $primaryReview->assertSee('1,000,000');
        $primaryReview->assertSee('مفصول لشيتات مستقلة: 250,000 د.ع');

        // 1) تسوية وترحيل الشيت الأساسي (1,000,000)
        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), [
                'surgeon_id' => $this->surgeon->id,
                'anesthesiologist_id' => $this->anesthesiologist->id,
                'total_patient_fee' => 1000000,
                'total_paid_amount' => 1000000,
                'surgeon_share' => 500000,
                'anesthesiologist_share' => 150000,
                'or_fee' => 350000,
            ])
            ->assertRedirect();

        $this->surgery->refresh();
        // لا يصبح settled حتى تُصفى شيتات الخدمات المستقلة
        $this->assertEquals('ready', $this->surgery->billing_status);

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.post_journal', $this->surgery->id))
            ->assertRedirect();

        // 2) تسوية وترحيل شيت إنعاش طفل (50,000: 30,000 لطبيب الأطفال + 20,000 للمستشفى)
        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), [
                'surgery_extra_service_id' => $resusExtra->id,
                'surgeon_id' => $this->pediatrician->id,
                'total_patient_fee' => 50000,
                'total_paid_amount' => 50000,
                'surgeon_share' => 30000,
                'hospital_share' => 20000,
            ])
            ->assertRedirect();

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.post_journal', $this->surgery->id), [
                'surgery_extra_service_id' => $resusExtra->id,
            ])
            ->assertRedirect();

        // 3) تسوية وترحيل شيت PCA (200,000: 100,000 لطبيب التخدير + 100,000 لحساب PCA في RevenueMapping)
        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.settle', $this->surgery->id), [
                'surgery_extra_service_id' => $pcaExtra->id,
                'anesthesiologist_id' => $this->anesthesiologist->id,
                'total_patient_fee' => 200000,
                'total_paid_amount' => 200000,
                'surgeon_share' => 0,
                'anesthesiologist_share' => 100000,
                'hospital_share' => 100000,
            ])
            ->assertRedirect();

        $this->actingAs($this->accountant)
            ->post(route('accountant.surgeries.post_journal', $this->surgery->id), [
                'surgery_extra_service_id' => $pcaExtra->id,
            ])
            ->assertRedirect();

        $this->surgery->refresh();
        $this->assertEquals('settled', $this->surgery->billing_status);

        $settlements = SurgerySettlement::where('surgery_id', $this->surgery->id)->get();
        $this->assertCount(3, $settlements);

        $pcaSettlement = $settlements->firstWhere('surgery_extra_service_id', $pcaExtra->id);
        $this->assertNotNull($pcaSettlement);
        $pcaEntry = JournalEntry::with('lines')->findOrFail($pcaSettlement->journal_entry_id);
        $this->assertEquals(200000.0, (float) $pcaEntry->lines->sum('debit'));
        $this->assertEquals(200000.0, (float) $pcaEntry->lines->sum('credit'));
        // تأكد من ترحيل حصة المستشفى لحساب RevenueMapping المخصص (4312195)
        $this->assertNotNull($pcaEntry->lines->where('account_id', $pcaRevenueAcc->id)->first());

        // التحقق من عدم تأثر طبيب الجراحة الأساسي بشيتات الخدمات
        $this->assertEquals($this->surgeon->id, $this->surgery->settlement->surgeon_id);

        // التحقق من ظهور أتعاب طبيب التخدير مرتين بدون تصادم مفاتيح (العملية 150,000 + PCA 100,000)
        $anesStaffPage = $this->actingAs($this->admin)
            ->get(route('accounting.staff-settlements.index', [
                'staff_type' => 'doctor',
                'staff_id' => $this->anesthesiologist->id,
            ]));
        $anesStaffPage->assertOk();
        $anesStaffPage->assertSee('150,000');
        $anesStaffPage->assertSee('100,000');

        // التحقق من صرف مستحقات طبيب التخدير من كلا الشيتين في StaffSettlementController
        $payoutPayload = json_encode([
            [
                'service_type' => 'surgery_anesthesia',
                'reference_id' => $this->surgery->id,
                'reference_number' => 'OP-'.$this->surgery->id,
                'patient_name' => $this->patient->user->name,
                'service_date' => now()->toDateString(),
                'coverage_type' => 'cash',
                'amount' => 150000,
            ],
            [
                'service_type' => 'surgery_anesthesia_extra_srv',
                'reference_id' => $pcaExtra->id,
                'reference_number' => 'OP-'.$this->surgery->id.'-SRV-'.$pcaExtra->id,
                'patient_name' => $this->patient->user->name,
                'service_date' => now()->toDateString(),
                'coverage_type' => 'cash',
                'amount' => 100000,
            ],
        ]);

        $this->actingAs($this->admin)
            ->post(route('accounting.staff-settlements.payout'), [
                'staff_type' => 'doctor',
                'staff_id' => $this->anesthesiologist->id,
                'cash_box_account_id' => $cashBoxAcc->id,
                'selected_items_payload' => $payoutPayload,
            ])
            ->assertRedirect();

        $settlementRecord = DoctorSettlement::latest('id')->firstOrFail();
        $this->assertEquals(250000.0, (float) $settlementRecord->total_amount);
        $this->assertEquals(2, DoctorSettlementItem::where('settlement_id', $settlementRecord->id)->count());

        // التحقق من شاشة صرف طبيب الأطفال لشيت إنعاش طفل (30,000)
        $pedStaffPage = $this->actingAs($this->admin)
            ->get(route('accounting.staff-settlements.index', [
                'staff_type' => 'doctor',
                'staff_id' => $this->pediatrician->id,
            ]));
        $pedStaffPage->assertOk();
        $pedStaffPage->assertSee('إنعاش طفل');
        $pedStaffPage->assertSee('30,000');

        // التحقق من طباعة الشيت للخدمة المستقلة
        $printRes = $this->actingAs($this->accountant)
            ->get(route('accountant.surgeries.print_sheet', [
                'surgery' => $this->surgery->id,
                'extra_id' => $resusExtra->id,
            ]));
        $printRes->assertOk();
        $printRes->assertSee('إنعاش طفل');
        $printRes->assertSee($this->pediatrician->user->name);
    }
}
