<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Incubator;
use App\Models\IncubatorReservation;
use App\Models\LabTest;
use App\Models\NicuMedicalOrder;
use App\Models\NicuService;
use App\Models\Patient;
use App\Models\Room;
use App\Models\User;
use App\Services\NicuBillingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NicuMoiInsuranceAndTwoStepDischargeTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $nicuDoctorUser;

    protected User $cashierUser;

    protected IncubatorReservation $reservation;

    protected Incubator $incubator;

    protected NicuService $nicuService;

    protected Patient $patient;

    protected Doctor $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $hospital = Hospital::create([
            'name' => 'مستشفى الفيحاء الأهلي',
            'owner_name' => 'د. حسام',
            'license_number' => 'LIC-100',
            'phone' => '07700000000',
            'address' => 'بغداد',
        ]);

        $department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'قسم الخدج والحاضنات',
            'type' => 'medical',
            'room_number' => 'NICU-1',
            'consultation_fee' => 15000,
        ]);

        $room = Room::create([
            'room_number' => 'NICU-101',
            'type' => 'nicu',
            'status' => 'available',
            'daily_fee' => 0,
        ]);

        $this->incubator = Incubator::create([
            'room_id' => $room->id,
            'device_code' => 'INC-01',
            'incubator_number' => '01',
            'name' => 'حاضنة 1',
            'daily_fee' => 150000,
            'status' => Incubator::STATUS_AVAILABLE,
        ]);

        $this->nicuService = NicuService::create([
            'name' => 'باقة رعاية متقدمة (حاضنة + أكسجين)',
            'code' => 'NICU-ADV',
            'daily_fee' => 200000,
            'hi_price' => 120000,
            'is_hi_active' => true,
            'moi_price' => 160000,
            'is_moi_active' => true,
            'fixed_copay_percentage' => null,
            'is_active' => true,
        ]);

        $patientUser = User::create([
            'name' => 'والد الطفل الخديج',
            'email' => 'parent_nicu@example.com',
            'password' => bcrypt('password'),
            'national_id' => '199012345678',
        ]);

        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'national_id' => '199012345678',
            'insurance_type' => 'none',
        ]);

        $docUser = User::create([
            'name' => 'د. كمال استشاري الخدج',
            'email' => 'kamal_doc@example.com',
            'password' => bcrypt('password'),
        ]);
        $docUser->assignRole('nicu_doctor');
        $this->nicuDoctorUser = $docUser;

        $this->doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $department->id,
            'specialization' => 'استشاري خداجة',
            'qualification' => 'بورد عربي',
            'license_number' => 'DOC-NICU-'.uniqid(),
        ]);

        $this->admin = User::create([
            'name' => 'مشرف النظام',
            'email' => 'admin_nicu@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->admin->assignRole('admin');

        $this->cashierUser = User::create([
            'name' => 'كاشير المستشفى',
            'email' => 'cashier_nicu@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->cashierUser->assignRole('cashier');

        $this->reservation = IncubatorReservation::create([
            'patient_id' => $this->patient->id,
            'incubator_id' => $this->incubator->id,
            'nicu_service_id' => $this->nicuService->id,
            'doctor_id' => $this->doctor->id,
            'baby_name' => 'طفل والد الطفل الخديج',
            'birth_weight' => 1500,
            'current_weight' => 1500,
            'gestational_age' => '32',
            'admission_date' => now()->subDays(3)->toDateString(),
            'admission_time' => '10:00:00',
            'insurance_type' => 'none',
            'status' => IncubatorReservation::STATUS_ADMITTED,
        ]);
        $this->incubator->update(['status' => Incubator::STATUS_OCCUPIED]);
    }

    public function test_nicu_service_moi_pricing_and_fixed_copay_configuration(): void
    {
        $this->assertEquals(160000, $this->nicuService->getEffectiveFee('moi'));
        $this->assertEquals(120000, $this->nicuService->getEffectiveFee('hi'));
        $this->assertEquals(200000, $this->nicuService->getEffectiveFee('none'));

        // Test fallback to daily_fee when moi_price is 0
        $serviceWithoutMoi = NicuService::create([
            'name' => 'خدمة عادية',
            'code' => 'NICU-NORM',
            'daily_fee' => 100000,
            'moi_price' => 0,
            'is_moi_active' => false,
            'is_active' => true,
        ]);
        $this->assertEquals(100000, $serviceWithoutMoi->getEffectiveFee('moi'));
    }

    public function test_moi_insurance_calculation_zero_and_fifteen_percent_copay(): void
    {
        $billingService = app(NicuBillingService::class);

        // 1. اختبار تغطية قوى الأمن بنسبة تحمل 0% (تغطية 100% داخلية)
        $billingService->convertInsurance(
            $this->reservation,
            'moi',
            null,
            'MOI-9988',
            null,
            'retroactive',
            'تحويل لضمان الداخلية 0%',
            $this->admin->id,
            0.0
        );

        $this->reservation->refresh();
        $this->assertEquals('moi', $this->reservation->insurance_type);
        $this->assertEquals(0.0, (float) $this->reservation->moi_copay_percentage);

        $details = $billingService->calculateStayDetails($this->reservation);
        // الأجرة الفعالة هي moi_price = 160,000
        $this->assertEquals(0.0, $details['patient_share_total']);
        $this->assertGreaterThan(0, $details['insurance_share_total']);

        // 2. اختبار تغطية قوى الأمن بنسبة تحمل 15% (المريض يسدد 15% نقداً)
        $billingService->convertInsurance(
            $this->reservation,
            'moi',
            null,
            'MOI-9988',
            null,
            'retroactive',
            'تحويل لضمان الداخلية 15%',
            $this->admin->id,
            15.0
        );

        $this->reservation->refresh();
        $this->assertEquals(15.0, (float) $this->reservation->moi_copay_percentage);

        $details15 = $billingService->calculateStayDetails($this->reservation);
        $totalCost = $details15['total_service_cost'];
        $expectedPatientShare = round($totalCost * 0.15, 2);
        $this->assertEquals($expectedPatientShare, $details15['patient_share_total']);
        $this->assertEquals($totalCost - $expectedPatientShare, $details15['insurance_share_total']);
    }

    public function test_custom_fixed_copay_override_and_gestational_matrix_fallback(): void
    {
        $billingService = app(NicuBillingService::class);

        // 1. تطبيق نسبة استقطاع مخصصة ثابتة (10%)
        $billingService->convertInsurance(
            $this->reservation,
            'hi',
            'E',
            'HIA-112233',
            null,
            'retroactive',
            'استقطاع مخصص 10%',
            $this->admin->id,
            null,
            10.0
        );

        $this->reservation->refresh();
        $this->assertEquals(10.0, (float) $this->reservation->custom_copay_percentage);

        $detailsCustom = $billingService->calculateStayDetails($this->reservation);
        $totalCost = $detailsCustom['total_service_cost'];
        $this->assertEquals(round($totalCost * 0.10, 2), $detailsCustom['patient_share_total']);

        // 2. إذا كانت الفئة A، تكون معفاة 100% دوماً بغض النظر عن النسبة
        $billingService->convertInsurance(
            $this->reservation,
            'hi',
            'A',
            'HIA-A-111',
            null,
            'retroactive',
            'فئة A معفاة',
            $this->admin->id,
            null,
            10.0
        );
        $detailsA = $billingService->calculateStayDetails($this->reservation);
        $this->assertEquals(0.0, $detailsA['patient_share_total']);
        $this->assertEquals($detailsA['total_service_cost'], $detailsA['insurance_share_total']);

        // 3. Fallback التلقائي عند ترك الحقل فارغاً: تعتمد قواعد العمر الحملي
        $billingService->convertInsurance(
            $this->reservation,
            'hi',
            'E',
            'HIA-112233',
            null,
            'retroactive',
            'إرجاع للنسب الأصلية',
            $this->admin->id,
            null,
            null // null custom copay
        );
        $this->reservation->custom_copay_percentage = null;
        $this->reservation->save();

        $detailsDefault = $billingService->calculateStayDetails($this->reservation);
        // في الأيام 1-5 للعمر 32 أسبوع: نسبة الضمان 75% والمريض 25%
        $this->assertEquals(round($detailsDefault['total_service_cost'] * 0.25, 2), $detailsDefault['patient_share_total']);
    }

    public function test_two_step_medical_discharge_freezes_financial_stay_and_frees_incubator(): void
    {
        $this->actingAs($this->nicuDoctorUser);

        // 1. إجراء إذن الخروج الطبي وتفريغ الحاضنة
        $response = $this->post(route('nicu.medical-discharge', $this->reservation), [
            'discharge_type' => 'improved',
            'discharge_notes' => 'الطفل بحالة ممتازة وجاهز للخروج إلى حضن الأم',
        ]);

        $response->assertSessionHas('success');
        $this->reservation->refresh();
        $this->incubator->refresh();

        // تحقق من توثيق الخروج الطبي
        $this->assertNotNull($this->reservation->medical_discharged_at);
        $this->assertEquals($this->nicuDoctorUser->id, $this->reservation->medical_discharged_by);
        $this->assertEquals('improved', $this->reservation->discharge_type);

        // الحاضنة تحررت فورياً لتصبح متاحة لمريض جديد!
        $this->assertEquals(Incubator::STATUS_AVAILABLE, $this->incubator->status);

        // الحجز لا يزال معتمداً في حالة الرقود بانتظار الكاشير
        $this->assertEquals(IncubatorReservation::STATUS_ADMITTED, $this->reservation->status);

        // 2. تجميد العداد المالي
        $billingService = app(NicuBillingService::class);
        $initialStay = $billingService->calculateStayDetails($this->reservation);
        $frozenDays = $initialStay['days_count'];
        $frozenTotal = $initialStay['grand_total'];

        // محاكاة مرور وقت افتراضي: العداد يبقى ثابتاً ومجمداً عند medical_discharged_at
        $this->travel(5)->days();
        $recalculatedStay = $billingService->calculateStayDetails($this->reservation);
        $this->assertEquals($frozenDays, $recalculatedStay['days_count']);
        $this->assertEquals($frozenTotal, $recalculatedStay['grand_total']);
    }

    public function test_cashier_final_discharge_enforces_settled_balance_and_archives_case(): void
    {
        $this->reservation->update([
            'medical_discharged_at' => now(),
            'medical_discharged_by' => $this->nicuDoctorUser->id,
            'discharge_type' => 'improved',
        ]);

        $this->actingAs($this->cashierUser);

        // محاولة التخريج النهائي والرصيد لا يزال غير مسدد
        $responseBlocked = $this->post(route('cashier.nicu.final-discharge', $this->reservation));
        $responseBlocked->assertSessionHas('error');
        $this->assertEquals(IncubatorReservation::STATUS_ADMITTED, $this->reservation->fresh()->status);

        // تسديد كامل الفاتورة
        $stay = app(NicuBillingService::class)->calculateStayDetails($this->reservation);
        \App\Models\NicuPayment::create([
            'incubator_reservation_id' => $this->reservation->id,
            'patient_id' => $this->patient->id,
            'cashier_id' => $this->cashierUser->id,
            'amount' => $stay['net_balance'],
            'payment_method' => 'cash',
            'payment_type' => 'deposit',
            'financial_status' => 'paid',
            'receipt_number' => 'NICU-PAY-1234',
            'paid_at' => now(),
        ]);

        // بعد تصفية الرصيد: ينجح التخريج النهائي وبراءة الذمة
        $responseSuccess = $this->post(route('cashier.nicu.final-discharge', $this->reservation));
        $responseSuccess->assertSessionHas('success');

        $this->reservation->refresh();
        $this->assertEquals(IncubatorReservation::STATUS_DISCHARGED, $this->reservation->status);
        $this->assertNotNull($this->reservation->final_discharged_at);
        $this->assertEquals($this->cashierUser->id, $this->reservation->final_discharged_by);
    }

    public function test_prescription_print_excludes_stopped_medications_and_renders_duration_days(): void
    {
        $this->actingAs($this->nicuDoctorUser);

        // دواء نشط مع مدة استخدام
        NicuMedicalOrder::create([
            'reservation_id' => $this->reservation->id,
            'order_type' => NicuMedicalOrder::TYPE_MEDICATION,
            'item_name' => 'Ampicillin 100mg IV',
            'instructions' => 'كل 12 ساعة بالوريد ببطء',
            'duration_days' => 7,
            'price' => 5000,
            'status' => 'pending',
            'ordered_at' => now(),
            'stopped_at' => null,
        ]);

        // دواء موقوف (يجب أن يختفي من الوصفة المطبوعة)
        NicuMedicalOrder::create([
            'reservation_id' => $this->reservation->id,
            'order_type' => NicuMedicalOrder::TYPE_MEDICATION,
            'item_name' => 'Gentamicin 15mg IV',
            'instructions' => 'تم إيقافه بسبب انتهاء الكورس',
            'duration_days' => 3,
            'price' => 4000,
            'status' => 'completed',
            'ordered_at' => now()->subDays(3),
            'stopped_at' => now()->subDay(),
            'stopped_by' => $this->nicuDoctorUser->id,
        ]);

        $response = $this->get(route('nicu.print.prescription', $this->reservation));
        $response->assertOk();
        $response->assertSee('Ampicillin 100mg IV');
        $response->assertSee('7 أيام');
        $response->assertDontSee('Gentamicin 15mg IV');
    }

    public function test_nicu_doctor_can_view_lab_results_print_without_403(): void
    {
        $labTest = LabTest::create([
            'name' => 'Complete Blood Count (CBC)',
            'code' => 'CBC-01',
            'price' => 15000,
            'sample_type' => 'blood',
        ]);

        $order = NicuMedicalOrder::create([
            'reservation_id' => $this->reservation->id,
            'order_type' => NicuMedicalOrder::TYPE_LAB,
            'item_name' => 'Complete Blood Count (CBC)',
            'price' => 15000,
            'status' => 'completed',
            'result' => 'WBC: 9.5, Hb: 14.2',
            'ordered_at' => now(),
        ]);

        $this->actingAs($this->nicuDoctorUser);

        $response = $this->get(route('lab.nicu-orders.print', $order));
        $this->assertNotEquals(403, $response->getStatusCode());
        $response->assertOk();
    }

    public function test_convert_to_moi_buttons_and_strict_permission_guard(): void
    {
        // 1. مستخدم بدون صلاحية convert nicu insurance لا يرى أزرار التحويل ولا يمكنه التحويل
        $unauthorizedCashier = User::create([
            'name' => 'كاشير بدون صلاحية تحويل',
            'email' => 'cashier_noconv@example.com',
            'password' => bcrypt('password'),
        ]);
        $unauthorizedCashier->assignRole('cashier');

        $this->actingAs($unauthorizedCashier);
        $this->get(route('cashier.nicu.payment.form', $this->reservation))
            ->assertOk()
            ->assertDontSee('تحويل لضمان الداخلية')
            ->assertDontSee('تحويل للضمان الصحي');

        $this->post(route('nicu.reservations.convert-insurance', $this->reservation), [
            'insurance_type' => 'moi',
            'moi_copay_percentage' => '15',
            'conversion_scope' => 'retroactive',
        ])->assertForbidden();

        // 2. مستخدم يمتلك صلاحية convert nicu insurance يرى الزرين في الشاشات الثلاث
        $authorizedUser = User::create([
            'name' => 'موظف مخول بتحويل الضمان',
            'email' => 'conv_user@example.com',
            'password' => bcrypt('password'),
        ]);
        $authorizedUser->givePermissionTo(['view incubator reservations', 'view cashier', 'convert nicu insurance']);

        $this->actingAs($authorizedUser);

        $this->get(route('nicu.show', $this->reservation))
            ->assertOk()
            ->assertSee('تحويل إلى الضمان الصحي')
            ->assertSee('تحويل إلى ضمان الداخلية');

        $this->get(route('nicu.reservations.index'))
            ->assertOk()
            ->assertSee('تحويل للضمان')
            ->assertSee('تحويل للداخلية');

        $this->get(route('cashier.nicu.payment.form', $this->reservation))
            ->assertOk()
            ->assertSee('تحويل للضمان الصحي')
            ->assertSee('تحويل لضمان الداخلية');

        // 3. تنفيذ التحويل إلى ضمان الداخلية بنسبة تحمل 15% والتحقق من البيانات والعرض
        $this->post(route('nicu.reservations.convert-insurance', $this->reservation), [
            'insurance_type' => 'moi',
            'moi_copay_percentage' => '15',
            'moi_insurance_card_no' => 'MOI-554433',
            'conversion_scope' => 'retroactive',
            'notes' => 'تحويل مباشر لضمان قوى الأمن',
        ])->assertRedirect();

        $this->reservation->refresh();
        $this->assertEquals('moi', $this->reservation->insurance_type);
        $this->assertNull($this->reservation->policy_category);
        $this->assertEquals(15.0, (float) $this->reservation->moi_copay_percentage);
        $this->assertEquals('MOI-554433', $this->reservation->insurance_card_no);

        $summary = $this->reservation->calculateBillingSummary();
        $this->assertGreaterThan(0, $summary['insurance_grand_total']);

        $this->get(route('nicu.statement', $this->reservation))
            ->assertOk()
            ->assertSee('ضمان قوى الأمن الداخلي (MOI)')
            ->assertSee('تحمل 15% / تغطية 85%')
            ->assertDontSee('هيئة الضمان الصحي (HIA)');

        $this->get(route('cashier.nicu.payment.form', $this->reservation))
            ->assertOk()
            ->assertSee('ضمان قوى الأمن (الداخلية)')
            ->assertSee('تحمل 15%')
            ->assertDontSee('فئة E •');
    }
}
