<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\HealthInsuranceCategory;
use App\Models\Hospital;
use App\Models\Incubator;
use App\Models\IncubatorReservation;
use App\Models\NicuConsultation;
use App\Models\NicuService;
use App\Models\NicuServiceLog;
use App\Models\Patient;
use App\Models\Room;
use App\Models\User;
use App\Services\NicuBillingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NicuInsuranceConversionAndExternalConsultationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $unauthorizedUser;

    protected IncubatorReservation $reservation;

    protected NicuService $nicuService;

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

        $incubator = Incubator::create([
            'room_id' => $room->id,
            'device_code' => 'INC-01',
            'incubator_number' => '01',
            'name' => 'حاضنة 1',
            'daily_fee' => 150000,
            'status' => Incubator::STATUS_AVAILABLE,
        ]);

        $patientUser = User::create([
            'name' => 'علي حسين والد الطفل',
            'email' => 'parent@example.com',
            'password' => bcrypt('password'),
            'national_id' => '199012345678',
        ]);

        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'national_id' => '199012345678',
            'insurance_type' => 'none',
        ]);

        $docUser = User::create([
            'name' => 'د. أحمد استشاري أطفال',
            'email' => 'doc_nicu@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $department->id,
            'specialization' => 'استشاري خداجة',
            'qualification' => 'بورد عربي',
            'license_number' => 'DOC-NICU-'.uniqid(),
        ]);

        $this->admin = User::create([
            'name' => 'مدير النظام',
            'email' => 'admin_conv@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->admin->assignRole('admin');

        $this->unauthorizedUser = User::create([
            'name' => 'مستخدم بدون صلاحية',
            'email' => 'guest_conv@example.com',
            'password' => bcrypt('password'),
        ]);

        // باقة خدمة الخدج بتسعيرة كاش وتسعيرة ضمان
        $this->nicuService = NicuService::create([
            'name' => 'باقة رعاية خدج متقدمة',
            'code' => 'advanced_incubator',
            'daily_fee' => 150000, // سعر الكاش
            'hi_price' => 100000,  // سعر الضمان
            'is_hi_active' => true,
            'official_claim_name' => 'رقود حديثي الولادة اليومي',
            'is_active' => true,
        ]);

        HealthInsuranceCategory::create([
            'code' => 'E',
            'name' => 'الفئة E (موظفو الدولة)',
            'copay_percentage' => 25,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // حجز طفل كاش نقد كامل
        $this->reservation = IncubatorReservation::create([
            'patient_id' => $patient->id,
            'incubator_id' => $incubator->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $department->id,
            'nicu_service_id' => $this->nicuService->id,
            'baby_name' => 'طفل علي حسين',
            'admission_date' => now()->toDateString(),
            'admission_time' => now()->format('H:i'),
            'birth_weight' => 1800,
            'gestational_age' => '32 أسبوع',
            'insurance_type' => 'none',
            'status' => IncubatorReservation::STATUS_ADMITTED,
        ]);

        // سجل خدمة مفتوح
        NicuServiceLog::create([
            'reservation_id' => $this->reservation->id,
            'nicu_service_id' => $this->nicuService->id,
            'daily_fee' => 150000,
            'start_time' => now(),
            'days_count' => 1,
            'total_cost' => 150000,
        ]);
    }

    public function test_user_with_permission_can_convert_nicu_reservation_from_cash_to_health_insurance_retroactively()
    {
        // إضافة استشارة داخلية (40,000 د.ع)
        NicuConsultation::create([
            'reservation_id' => $this->reservation->id,
            'consultation_type' => 'internal',
            'doctor_id' => $this->doctor->id,
            'specialty' => 'طب الأطفال والخدج',
            'fee' => 40000,
            'reason' => 'متابعة استشارية داخلية',
            'status' => NicuConsultation::STATUS_REQUESTED,
        ]);

        // إضافة استشارة طبيب زائر خارجي (60,000 د.ع) - يجب أن تبقى كاش 100% دائماً
        NicuConsultation::create([
            'reservation_id' => $this->reservation->id,
            'consultation_type' => 'external',
            'external_doctor_name' => 'د. فراس استشاري جراحة أطفال',
            'specialty' => 'جراحة أطفال',
            'fee' => 60000,
            'reason' => 'استدعاء طبيب زائر لفحص البطن',
            'status' => NicuConsultation::STATUS_REQUESTED,
        ]);

        // قبل التحويل: الحساب بالكامل 100% كاش على المريض
        $billingService = app(NicuBillingService::class);
        $beforeDetails = $billingService->calculateStayDetails($this->reservation);
        $this->assertEquals(0, $beforeDetails['insurance_grand_total']);
        $this->assertEquals(250000, $beforeDetails['patient_grand_total']); // 150,000 + 40,000 + 60,000

        // تنفيذ التحويل إلى الضمان الصحي بأثر رجعي
        $response = $this->actingAs($this->admin)->post(route('nicu.reservations.convert-insurance', $this->reservation), [
            'insurance_type' => 'hi',
            'policy_category' => 'E',
            'insurance_card_no' => 'HIA-987654',
            'encounter_number' => 'ENC-112233',
            'conversion_scope' => 'retroactive',
            'notes' => 'أحضر الأب بطاقة الضمان الصحي وتم التفعيل',
        ]);

        $response->assertSessionHas('success');

        $this->reservation->refresh();
        $this->assertEquals('hi', $this->reservation->insurance_type);
        $this->assertEquals('E', $this->reservation->policy_category);
        $this->assertEquals('HIA-987654', $this->reservation->insurance_card_no);
        $this->assertTrue($this->reservation->is_insured);

        // بعد التحويل:
        // 1. باقة الحاضنة اليومية تحولت لتسعيرة الضمان 100,000 د.ع
        // ووفق مصفوفة الخداجة (32 أسبوع): الأيام 1-5 نسبة الضمان 75% والمريض 25% (حصة المريض = 25,000 د.ع، حصة الضمان = 75,000 د.ع)
        // 2. الاستشارة الداخلية: مشمولة بالضمان (90% ضمان = 36,000 د.ع، 10% مريض = 4,000 د.ع)
        // 3. الاستشارة الخارجية: كاش 100% على المريض دائماً (60,000 د.ع مريض، 0 د.ع ضمان)!
        $afterDetails = $billingService->calculateStayDetails($this->reservation);

        $this->assertEquals(111000, $afterDetails['insurance_grand_total']); // 75,000 (حاضنة) + 36,000 (استشارة داخلية)
        $this->assertEquals(89000, $afterDetails['patient_grand_total']);    // 25,000 (حاضنة) + 4,000 (داخلية) + 60,000 (طبيب خارجي كاش 100%)

        // التحقق من الاستشارة الخارجية بصورة مستقلة
        $extConsultation = collect($afterDetails['consultations'])->firstWhere('consultation_type', 'external');
        $this->assertEquals(60000, $extConsultation->patient_share);
        $this->assertEquals(0, $extConsultation->insurance_share);
        $this->assertFalse($extConsultation->is_covered);
    }

    public function test_unauthorized_user_cannot_convert_insurance()
    {
        $response = $this->actingAs($this->unauthorizedUser)->post(route('nicu.reservations.convert-insurance', $this->reservation), [
            'insurance_type' => 'hi',
            'policy_category' => 'E',
            'insurance_card_no' => 'HIA-123',
            'conversion_scope' => 'retroactive',
        ]);

        $response->assertStatus(403);
    }

    public function test_can_revert_insured_baby_back_to_cash()
    {
        // جعل الطفل مضمون أولاً
        $this->reservation->update([
            'insurance_type' => 'hi',
            'policy_category' => 'E',
            'insurance_card_no' => 'HIA-123',
        ]);

        // التحويل إلى كاش (none)
        $response = $this->actingAs($this->admin)->post(route('nicu.reservations.convert-insurance', $this->reservation), [
            'insurance_type' => 'none',
            'conversion_scope' => 'retroactive',
            'notes' => 'إلغاء الضمان والتحويل إلى نقدي كاش',
        ]);

        $response->assertSessionHas('success');

        $this->reservation->refresh();
        $this->assertEquals('none', $this->reservation->insurance_type);
        $this->assertFalse($this->reservation->is_insured);

        $billingService = app(NicuBillingService::class);
        $details = $billingService->calculateStayDetails($this->reservation);

        $this->assertEquals(0, $details['insurance_grand_total']);
        $this->assertEquals(150000, $details['patient_grand_total']); // عاد لسعر الكاش اليومي 150,000
    }

    public function test_cannot_convert_discharged_reservation()
    {
        $this->reservation->update([
            'status' => IncubatorReservation::STATUS_DISCHARGED,
            'discharge_date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($this->admin)->post(route('nicu.reservations.convert-insurance', $this->reservation), [
            'insurance_type' => 'hi',
            'policy_category' => 'E',
            'insurance_card_no' => 'HIA-999',
            'conversion_scope' => 'retroactive',
        ]);

        $response->assertSessionHas('error');
    }
}
