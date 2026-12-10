<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Emergency;
use App\Models\Hospital;
use App\Models\HospitalExtraService;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OutpatientEmergencyReportTest extends TestCase
{
    use RefreshDatabase;

    protected Hospital $hospital;

    protected Department $department;

    protected Doctor $femaleDoctor;

    protected User $statsUser;

    protected User $cashierUser;

    protected HospitalExtraService $reportService;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'view statistics', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics reports', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view cashier', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'process consultation payments', 'guard_name' => 'web']);

        $this->hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات الأهلي',
            'owner_name' => 'د. نورس',
            'phone' => '+964 (0) 776 050 7060',
            'email' => 'info@alkafaathospital.com',
            'address' => 'بغداد - الحارثية، شارع الكندي',
            'license_number' => 'HOSP-OP-'.uniqid(),
        ]);

        $this->department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'العيادة الاستشارية',
            'type' => 'outpatient',
            'room_number' => '101',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '20:00:00',
        ]);

        $docUser = User::factory()->create([
            'name' => 'سجى اسعد عبيد',
            'gender' => 'female',
        ]);
        $this->femaleDoctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'طب الأطفال وحديثي الولادة',
            'qualification' => 'بورد',
            'license_number' => 'DOC-OP-'.uniqid(),
            'consultation_fee' => 25000,
            'type' => 'consultant',
            'is_active' => true,
        ]);

        $this->statsUser = User::factory()->create(['name' => 'موظف الإحصاء']);
        $this->statsUser->givePermissionTo(['view statistics', 'view statistics reports']);

        $this->cashierUser = User::factory()->create(['name' => 'كاشير الأرضي']);
        $this->cashierUser->givePermissionTo(['view cashier', 'process consultation payments']);

        $this->reportService = HospitalExtraService::create([
            'name' => 'إصدار تقرير طبي',
            'department' => 'general',
            'category' => 'administrative',
            'default_price' => 15000,
            'is_active' => true,
        ]);
    }

    public function test_outpatient_report_requires_permission_and_lists_visit_and_emergency_episodes(): void
    {
        $unauthorized = User::factory()->create();
        $this->actingAs($unauthorized)
            ->get(route('statistics.outpatient-report.index'))
            ->assertForbidden();

        $patientUser = User::factory()->create([
            'name' => 'جود محمد اتله',
            'gender' => 'female',
            'phone' => '07701112233',
        ]);
        $patient = Patient::create(['user_id' => $patientUser->id]);

        $visitDate = Carbon::parse('2026-12-05'); // Saturday (السبت)
        Visit::create([
            'patient_id' => $patient->id,
            'doctor_id' => $this->femaleDoctor->id,
            'department_id' => $this->department->id,
            'visit_date' => $visitDate->toDateString(),
            'visit_time' => '10:30:00',
            'visit_type' => 'checkup',
            'chief_complaint' => 'ضيق تنفس',
            'diagnosis' => ['description' => 'التهاب حاد في القصبات مع حساسية الصدر'],
            'status' => 'completed',
        ]);

        Emergency::create([
            'patient_id' => $patient->id,
            'doctor_id' => $this->femaleDoctor->id,
            'priority' => 'urgent',
            'status' => 'completed',
            'emergency_type' => 'respiratory',
            'symptoms' => 'حساسية حادة',
            'diagnosis' => 'ربو تحسسي',
            'admission_time' => $visitDate->copy()->setTime(14, 0),
        ]);

        $response = $this->actingAs($this->statsUser)
            ->get(route('statistics.outpatient-report.index', [
                'patient_id' => $patient->id,
                'from' => '2026-12-01',
                'to' => '2026-12-31',
            ]));

        $response->assertOk()
            ->assertSee('تقارير الاستشارية والطوارئ')
            ->assertSee('جود محمد اتله')
            ->assertSee('سجى اسعد عبيد')
            ->assertSee('طب الأطفال وحديثي الولادة')
            ->assertSee('السبت')
            ->assertSee('راجعت المريضة جود محمد اتله');
    }

    public function test_print_blocked_until_cashier_misc_fee_paid_then_prints_and_verifies(): void
    {
        $patientUser = User::factory()->create([
            'name' => 'علي حسن كريم',
            'gender' => 'male',
            'phone' => '07709998877',
        ]);
        $patient = Patient::create(['user_id' => $patientUser->id]);

        $visit = Visit::create([
            'patient_id' => $patient->id,
            'doctor_id' => $this->femaleDoctor->id,
            'department_id' => $this->department->id,
            'visit_date' => '2026-12-06', // Sunday (الأحد)
            'visit_time' => '09:00:00',
            'visit_type' => 'checkup',
            'chief_complaint' => 'حمى',
            'diagnosis' => ['description' => 'التهاب لوزتين حاد'],
            'status' => 'completed',
        ]);

        // Unpaid: print must be blocked
        $blockedResp = $this->actingAs($this->statsUser)
            ->get(route('statistics.outpatient-report.print', [
                'patient_id' => $patient->id,
                'source_type' => 'visit',
                'source_id' => $visit->id,
            ]));
        $blockedResp->assertRedirect(route('statistics.outpatient-report.index', ['patient_id' => $patient->id]));
        $blockedResp->assertSessionHas('error');

        // Ground-floor cashier search with report_type=outpatient_emergency finds outpatient patient
        $searchResp = $this->actingAs($this->cashierUser)
            ->getJson(route('cashier.patients.search', [
                'q' => 'علي حسن',
                'report_type' => 'outpatient_emergency',
            ]));
        $searchResp->assertOk()
            ->assertJsonFragment([
                'id' => $patient->id,
                'name' => 'علي حسن كريم',
                'eligible' => true,
            ]);

        // Ground-floor cashier issues quick misc report payment
        $payResp = $this->actingAs($this->cashierUser)
            ->post(route('cashier.other.payment.quick-store'), [
                'patient_id' => $patient->id,
                'extra_service_id' => $this->reportService->id,
                'report_type' => 'outpatient_emergency',
                'payment_method' => 'cash',
            ]);
        $payment = Payment::where('patient_id', $patient->id)->where('payment_type', 'other')->latest('id')->first();
        $this->assertNotNull($payment);
        $this->assertNotNull($payment->paid_at);
        $payResp->assertRedirect(route('cashier.receipt.print', $payment->id));

        // Statistics dashboard routes this receipt to outpatient-report
        $statsDash = $this->actingAs($this->statsUser)->get(route('statistics.index'));
        $statsDash->assertOk()
            ->assertSee('statistics/outpatient-report?patient_id='.$patient->id);

        // Now printing succeeds with male phrasing, attending doctor + specialty, and single hospital director signature
        $printResp = $this->actingAs($this->statsUser)
            ->get(route('statistics.outpatient-report.print', [
                'patient_id' => $patient->id,
                'source_type' => 'visit',
                'source_id' => $visit->id,
                'issue_number' => '5023',
                'issue_date' => '2026/12/6',
                'diagnosis' => 'التهاب لوزتين حاد',
                'leave_days' => '3 أيام',
            ]));

        $printResp->assertOk()
            ->assertSee('مستشفى الكفاءات الأهلي')
            ->assertSee('5023')
            ->assertSee('علي حسن كريم')
            ->assertSee('راجع المريض علي حسن كريم')
            ->assertSee('الأحد')
            ->assertSee('التهاب لوزتين حاد')
            ->assertSee('ويمنح إجازة لمدة ( 3 أيام )')
            ->assertSee('سجى اسعد عبيد')
            ->assertSee('طب الأطفال وحديثي الولادة')
            ->assertSee('مدير المستشفى');
    }
}
