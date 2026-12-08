<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\HospitalExtraService;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Surgery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CashierQuickReportPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashier;

    protected User $statsUser;

    protected Department $department;

    protected Doctor $doctor;

    protected Patient $patient;

    protected HospitalExtraService $reportService;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'process surgery payments', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view cashier surgeries', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics reports', 'guard_name' => 'web']);

        $hospital = Hospital::create([
            'name' => 'مستشفى الفرات الأهلي',
            'owner_name' => 'د. صاحب المستشفى',
            'license_number' => 'LIC-001',
            'phone' => '07700000000',
            'email' => 'info@hospital.com',
            'address' => 'بغداد',
        ]);

        $this->department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'قسم الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '201',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'SURG01',
        ]);

        $docUser = User::factory()->create(['name' => 'د. جراح']);
        $this->doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'بورد',
            'license_number' => 'DOC-QR-'.uniqid(),
            'consultation_fee' => 25000,
            'type' => 'consultant',
            'is_active' => true,
        ]);

        $this->cashier = User::factory()->create(['name' => 'موظف الكاشير']);
        $this->cashier->givePermissionTo(['process surgery payments', 'view cashier surgeries']);

        $this->statsUser = User::factory()->create(['name' => 'موظف الإحصاء']);
        $this->statsUser->givePermissionTo(['view statistics', 'view statistics reports']);

        $patientUser = User::factory()->create(['name' => 'علي محمود الساعدي', 'phone' => '07701234567']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
        ]);

        $this->reportService = HospitalExtraService::create([
            'name' => 'إصدار تقرير طبي رسمي',
            'department' => 'general',
            'category' => 'administrative',
            'default_price' => 15000,
            'is_active' => true,
        ]);
    }

    public function test_patient_without_episodes_is_excluded_from_search_and_rejected(): void
    {
        $searchResp = $this->actingAs($this->cashier)
            ->getJson(route('cashier.patients.search', ['q' => 'علي محمود']));

        $searchResp->assertStatus(200);
        $searchResp->assertExactJson([]);

        $postResp = $this->actingAs($this->cashier)->post(route('cashier.other.payment.quick-store'), [
            'patient_id' => $this->patient->id,
            'extra_service_id' => $this->reportService->id,
            'report_type' => 'medical_certificate',
            'payment_method' => 'cash',
        ]);

        $postResp->assertSessionHas('error');
        $this->assertEquals(0, Payment::where('patient_id', $this->patient->id)->count());
    }

    public function test_unsettled_patient_shows_ineligible_in_search_and_is_rejected(): void
    {
        Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'عملية غير مسددة',
            'surgery_fee' => 500000,
            'room_fee' => 0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'confirmed',
            'payment_status' => 'pending',
        ]);

        $searchResp = $this->actingAs($this->cashier)
            ->getJson(route('cashier.patients.search', ['q' => 'علي محمود']));

        $searchResp->assertStatus(200);
        $searchResp->assertJsonFragment([
            'id' => $this->patient->id,
            'name' => 'علي محمود الساعدي',
            'eligible' => false,
            'status_label' => 'عليه مستحقات غير مسددة',
        ]);

        $postResp = $this->actingAs($this->cashier)->post(route('cashier.other.payment.quick-store'), [
            'patient_id' => $this->patient->id,
            'extra_service_id' => $this->reportService->id,
            'report_type' => 'medical_certificate',
            'payment_method' => 'cash',
        ]);

        $postResp->assertSessionHas('error');
        $this->assertEquals(0, Payment::where('patient_id', $this->patient->id)->count());
    }

    public function test_settled_patient_appears_eligible_and_statistics_sees_quick_report_paid(): void
    {
        Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'عملية مسددة',
            'surgery_fee' => 500000,
            'surgery_fee_paid' => 'paid',
            'surgery_fee_paid_amount' => 500000,
            'room_fee' => 0,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        $searchResp = $this->actingAs($this->cashier)
            ->getJson(route('cashier.patients.search', ['q' => 'علي محمود']));

        $searchResp->assertStatus(200);
        $searchResp->assertJsonFragment([
            'id' => $this->patient->id,
            'name' => 'علي محمود الساعدي',
            'eligible' => true,
            'status_label' => 'مسدد ومؤهل',
        ]);

        $acctBeforeResp = $this->actingAs($this->statsUser)
            ->get(route('statistics.patient-account.index', ['patient_id' => $this->patient->id]));
        $acctBeforeResp->assertStatus(200);
        $acctBeforeResp->assertDontSee('طباعة الكشف (A4)');

        $certBeforeResp = $this->actingAs($this->statsUser)
            ->get(route('statistics.medical-certificate.index', ['patient_id' => $this->patient->id]));
        $certBeforeResp->assertStatus(200);
        $certBeforeResp->assertSee('id="mc_print_submit_btn" class="btn btn-print-official d-none"', false);

        $response = $this->actingAs($this->cashier)->post(route('cashier.other.payment.quick-store'), [
            'patient_id' => $this->patient->id,
            'extra_service_id' => $this->reportService->id,
            'report_type' => 'medical_certificate',
            'payment_method' => 'cash',
        ]);

        $payment = Payment::where('patient_id', $this->patient->id)
            ->where('payment_type', 'other')
            ->latest('id')
            ->first();

        $this->assertNotNull($payment);
        $this->assertNotNull($payment->paid_at);
        $this->assertNotNull($payment->receipt_number);
        $this->assertEquals(15000.0, (float) $payment->amount);
        $this->assertStringStartsWith('إصدار تقرير:', (string) $payment->description);
        $response->assertRedirect(route('cashier.receipt.print', $payment->id));

        $statsResponse = $this->actingAs($this->statsUser)
            ->get(route('statistics.medical-certificate.index', ['patient_id' => $this->patient->id]));

        $statsResponse->assertStatus(200);
        $statsResponse->assertSee('مسدد (وصل #'.$payment->receipt_number.')');
        $statsResponse->assertSee('id="mc_print_submit_btn" class="btn btn-print-official "', false);

        $indexResponse = $this->actingAs($this->statsUser)->get(route('statistics.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('statistics/medical-certificate?patient_id='.$this->patient->id);

        $cashierIndexResp = $this->actingAs($this->cashier)->get(route('cashier.surgeries.index', ['tab' => 'reports']));
        $cashierIndexResp->assertStatus(200);
        $cashierIndexResp->assertSee('#'.$payment->receipt_number);
        $cashierIndexResp->assertSee(route('cashier.receipt.print', $payment->id));

        $reportSheetResp = $this->actingAs($this->cashier)->get(route('cashier.surgeries.reports-report'));
        $reportSheetResp->assertStatus(200);
        $reportSheetResp->assertSee('#'.$payment->receipt_number);
        $reportSheetResp->assertSee('كشف وصولات التقارير الطبية المدفوعة');

        $acctAfterResp = $this->actingAs($this->statsUser)
            ->get(route('statistics.patient-account.index', ['patient_id' => $this->patient->id]));
        $acctAfterResp->assertStatus(200);
        $acctAfterResp->assertSee('طباعة الكشف (A4)');
        $acctAfterResp->assertDontSee((string) $payment->description);
    }
}
