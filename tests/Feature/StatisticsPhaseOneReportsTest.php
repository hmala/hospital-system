<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Surgery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StatisticsPhaseOneReportsTest extends TestCase
{
    use RefreshDatabase;

    protected Hospital $hospital;

    protected Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics reports', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics daily surgeries', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics icd10', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'export statistics', 'guard_name' => 'web']);

        $this->hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات الأهلي',
            'owner_name' => 'د. نورس',
            'phone' => '07760507060',
            'address' => 'بغداد - الحارثية',
            'license_number' => 'HOSP-STAT-'.uniqid(),
        ]);

        $this->department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '201',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '20:00:00',
        ]);
    }

    public function test_statistics_routes_enforce_permissions(): void
    {
        $unauthorized = User::factory()->create();

        $this->actingAs($unauthorized)
            ->get(route('statistics.index'))
            ->assertForbidden();

        $this->actingAs($unauthorized)
            ->get(route('statistics.medical-certificate.index'))
            ->assertForbidden();

        $this->actingAs($unauthorized)
            ->get(route('statistics.patient-account.index'))
            ->assertForbidden();

        $authorized = User::factory()->create();
        $authorized->givePermissionTo(['view statistics', 'view statistics reports']);

        $this->actingAs($authorized)
            ->get(route('statistics.index'))
            ->assertOk()
            ->assertSee('التقرير الطبي (دخول وخروج)')
            ->assertSee('قائمة حساب المرضى (العمليات)')
            ->assertSee('سجل طلبات الوصولات المرسلة للكاشير');
    }

    public function test_medical_certificate_displays_and_prints_surgery_episode(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['view statistics', 'view statistics reports', 'view statistics icd10']);

        $docUser = User::factory()->create(['name' => 'هند النعيمي']);
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'نسائية وتوليد',
            'qualification' => 'بورد نسائية وتوليد',
            'phone' => '07701111111',
            'license_number' => 'DOC-'.uniqid(),
        ]);

        $patientUser = User::factory()->create(['name' => 'أريج هاشم جودة']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'medical_number' => 'MED-ST-101',
            'birth_date' => '1993-01-01',
            'gender' => 'female',
            'blood_group' => 'O+',
        ]);

        $surgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'ولادة قيصرية ثانية',
            'diagnosis' => 'ولادة',
            'anesthesia_type' => 'general',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($user)
            ->get(route('statistics.medical-certificate.index', [
                'patient_id' => $patient->id,
                'source_type' => 'surgery',
                'source_id' => $surgery->id,
            ]))
            ->assertOk()
            ->assertSee('أريج هاشم جودة')
            ->assertSee('هند النعيمي');

        // Without patient_id query param, patient_id must still be populated in cashier request bar
        $this->actingAs($user)
            ->get(route('statistics.medical-certificate.index', [
                'source_type' => 'surgery',
                'source_id' => $surgery->id,
            ]))
            ->assertOk()
            ->assertSee('id="mc_cashier_patient_id" value="'.$patient->id.'"', false);

        $this->actingAs($user)
            ->get(route('statistics.medical-certificate.print', [
                'source_type' => 'surgery',
                'source_id' => $surgery->id,
                'issue_number' => '4032',
            ]))
            ->assertOk()
            ->assertSee('التقرير الطبي (شهادة دخول وخروج)')
            ->assertSee('4032')
            ->assertSee('أريج هاشم جودة');
    }

    public function test_patient_account_statement_groups_payments_excludes_voided_and_exports_excel(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['view statistics', 'view statistics reports', 'export statistics']);

        $docUser = User::factory()->create(['name' => 'حيدر عبد الكريم الجنابي']);
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'العيون',
            'qualification' => 'بورد طب وجراحة العيون',
            'phone' => '07702222222',
            'license_number' => 'DOC-'.uniqid(),
        ]);

        $patientUser = User::factory()->create(['name' => 'عباس جاسم عباس']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'medical_number' => 'MED-ST-202',
            'birth_date' => '1980-01-01',
            'gender' => 'male',
            'blood_group' => 'A+',
        ]);

        $surgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'عملية زراعة عدسة',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00:00',
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        Payment::create([
            'patient_id' => $patient->id,
            'surgery_id' => $surgery->id,
            'cashier_id' => $user->id,
            'receipt_number' => '47810',
            'amount' => 950000,
            'total_amount' => 950000,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => 'عملية زراعة عدسة',
            'paid_at' => now(),
        ]);

        // Voided payment must be excluded
        Payment::create([
            'patient_id' => $patient->id,
            'surgery_id' => $surgery->id,
            'cashier_id' => $user->id,
            'receipt_number' => '47811',
            'amount' => 500000,
            'total_amount' => 500000,
            'payment_method' => 'cash',
            'payment_type' => 'surgery',
            'description' => 'وصل ملغى',
            'paid_at' => now(),
            'voided_at' => now(),
        ]);

        // Pending/unpaid payment must be excluded
        Payment::create([
            'patient_id' => $patient->id,
            'surgery_id' => $surgery->id,
            'cashier_id' => $user->id,
            'receipt_number' => null,
            'amount' => 300000,
            'total_amount' => 300000,
            'payment_method' => 'pending',
            'payment_type' => 'surgery',
            'description' => 'قيد القبض',
            'paid_at' => null,
        ]);

        $this->actingAs($user)
            ->get(route('statistics.patient-account.index', [
                'patient_id' => $patient->id,
            ]))
            ->assertOk()
            ->assertSee('عملية زراعة عدسة')
            ->assertSee('950,000')
            ->assertDontSee('47810')
            ->assertDontSee('47811');

        $this->actingAs($user)
            ->get(route('statistics.patient-account.print', [
                'patient_id' => $patient->id,
                'addressed_to' => 'هيئة الضمان الصحي',
            ]))
            ->assertOk()
            ->assertSee('قائمة حساب المرضى')
            ->assertSee('هيئة الضمان الصحي')
            ->assertSee('950,000');

        $this->actingAs($user)
            ->get(route('statistics.patient-account.export', [
                'patient_id' => $patient->id,
            ]))
            ->assertOk();
    }

    public function test_signed_qr_verification_works_and_rejects_unsigned_requests(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['view statistics', 'view statistics reports', 'view statistics icd10']);

        $docUser = User::factory()->create(['name' => 'هند النعيمي']);
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'نسائية',
            'qualification' => 'بورد',
            'phone' => '07703333333',
            'license_number' => 'DOC-'.uniqid(),
        ]);

        $patientUser = User::factory()->create(['name' => 'ليلى حسن']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'medical_number' => 'MED-ST-303',
            'birth_date' => '1991-01-01',
            'gender' => 'female',
            'blood_group' => 'B+',
        ]);

        $surgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'ولادة قيصرية',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        // Unsigned verify request must be rejected (403)
        $this->get(route('statistics.medical-certificate.verify', [
            'source_type' => 'surgery',
            'source_id' => $surgery->id,
        ]))->assertForbidden();

        // Signed verify URL succeeds publicly
        $signedUrl = \Illuminate\Support\Facades\URL::signedRoute('statistics.medical-certificate.verify', [
            'source_type' => 'surgery',
            'source_id' => $surgery->id,
            'issue_number' => '9001',
            'patient_name' => 'ليلى حسن',
        ]);

        $this->get($signedUrl)
            ->assertOk()
            ->assertSee('وثيقة رسمية معتمدة وموثقة إلكترونياً')
            ->assertSee('9001')
            ->assertSee('ليلى حسن');
    }

    public function test_statistics_can_send_30000_report_fee_request_and_cashier_can_collect_it(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        $user->givePermissionTo(['view statistics', 'view statistics reports', 'view statistics daily surgeries', 'view statistics icd10']);

        $patientUser = User::factory()->create(['name' => 'مريم كريم']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'medical_number' => 'MED-ST-404',
            'birth_date' => '1994-04-04',
            'gender' => 'female',
            'blood_group' => 'O+',
        ]);

        $extraService = \App\Models\HospitalExtraService::create([
            'name' => 'إصدار تقرير',
            'category' => 'administrative',
            'department' => 'all',
            'default_price' => 30000.00,
            'is_active' => true,
            'available_in_surgery' => false,
        ]);

        // 1. Send request from Statistics -> redirects back to main statistics.index
        $this->actingAs($user)
            ->post(route('statistics.cashier-request.store'), [
                'patient_id' => $patient->id,
                'extra_service_id' => $extraService->id,
                'report_type' => 'medical_certificate',
                'source_type' => 'surgery',
                'source_id' => 1,
            ])
            ->assertRedirect(route('statistics.index'));

        $payment = Payment::where('patient_id', $patient->id)
            ->where('payment_type', 'other')
            ->first();

        $this->assertNotNull($payment);
        $this->assertSame('pending', $payment->payment_method);
        $this->assertNull($payment->paid_at);
        $this->assertEquals(30000.0, (float) $payment->amount);

        // 2. Cashier processes payment
        $this->actingAs($user)
            ->post(route('cashier.other.payment.process', $payment), [
                'payment_method' => 'cash',
            ])
            ->assertRedirect(route('cashier.receipt.print', $payment->id));

        $payment->refresh();
        $this->assertSame('cash', $payment->payment_method);
        $this->assertNotNull($payment->paid_at);
        $this->assertNotEmpty($payment->receipt_number);

        // 3. Paid request cannot be cancelled via pending-cancel endpoint
        $this->actingAs($user)
            ->delete(route('statistics.cashier-request.cancel', $payment))
            ->assertRedirect();
        $this->assertNull($payment->fresh()->voided_at);

        // 4. Unpaid pending request can be cancelled if patient changed their mind
        $pendingPay = Payment::create([
            'patient_id' => $patient->id,
            'cashier_id' => $user->id,
            'amount' => 30000,
            'total_amount' => 30000,
            'patient_share' => 30000,
            'payment_method' => 'pending',
            'payment_type' => 'other',
            'description' => 'إصدار تقرير: تقرير دخول وخروج',
            'paid_at' => null,
        ]);

        $this->actingAs($user)
            ->delete(route('statistics.cashier-request.cancel', $pendingPay))
            ->assertRedirect();
        $this->assertNotNull($pendingPay->fresh()->voided_at);

        // 5. Cancelling from Cashier also removes it from both Cashier & Statistics
        $pendingPay2 = Payment::create([
            'patient_id' => $patient->id,
            'cashier_id' => $user->id,
            'amount' => 30000,
            'total_amount' => 30000,
            'patient_share' => 30000,
            'payment_method' => 'pending',
            'payment_type' => 'other',
            'description' => 'إصدار تقرير: إصدار تقرير',
            'paid_at' => null,
        ]);

        $this->actingAs($user)
            ->post(route('cashier.other.payment.cancel', $pendingPay2))
            ->assertRedirect();
        $this->assertNotNull($pendingPay2->fresh()->voided_at);

        // 6. Statistics main page shows paid (with print report button) and cancelled requests
        $this->actingAs($user)
            ->get(route('statistics.index'))
            ->assertOk()
            ->assertSee('مريم كريم')
            ->assertSee('طباعة التقرير')
            ->assertSee('مسدد')
            ->assertSee('ملغى');
    }

    public function test_unpaid_pending_surgery_is_excluded_from_medical_certificate_and_cashier_request(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['view statistics', 'view statistics reports', 'view statistics icd10']);

        $docUser = User::factory()->create(['name' => 'د. طارق']);
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'بورد',
            'phone' => '07704444444',
            'license_number' => 'DOC-'.uniqid(),
        ]);

        $patientUser = User::factory()->create(['name' => 'حسام الدين']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'medical_number' => 'MED-ST-505',
            'birth_date' => '1988-02-02',
            'gender' => 'male',
            'blood_group' => 'B+',
        ]);

        $unpaidSurgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'عملية بانتظار القبض',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '12:00:00',
            'status' => 'completed',
            'payment_status' => 'pending',
        ]);

        $extraService = \App\Models\HospitalExtraService::create([
            'name' => 'إصدار تقرير',
            'category' => 'administrative',
            'department' => 'all',
            'default_price' => 30000.00,
            'is_active' => true,
            'available_in_surgery' => false,
        ]);

        // Shown in medical certificate list with unpaid warning (not hidden)
        $this->actingAs($user)
            ->get(route('statistics.medical-certificate.index', [
                'source_type' => 'surgery',
                'source_id' => $unpaidSurgery->id,
            ]))
            ->assertOk()
            ->assertSee('حسام الدين')
            ->assertSee('غير مسدد')
            ->assertSee('لا يمكن إرسال طلب إصدار تقرير');

        // Blocked from cashier request
        $this->actingAs($user)
            ->post(route('statistics.cashier-request.store'), [
                'patient_id' => $patient->id,
                'extra_service_id' => $extraService->id,
                'report_type' => 'medical_certificate',
                'source_type' => 'surgery',
                'source_id' => $unpaidSurgery->id,
            ])
            ->assertRedirect();

        $this->assertSame(0, Payment::where('patient_id', $patient->id)->where('payment_type', 'other')->count());

        // Blocked from direct print
        $this->actingAs($user)
            ->get(route('statistics.medical-certificate.print', [
                'source_type' => 'surgery',
                'source_id' => $unpaidSurgery->id,
            ]))
            ->assertRedirect(route('statistics.medical-certificate.index'));
    }

    public function test_statistics_icd10_directory_displays_and_filters_codes(): void
    {
        $unauthorized = User::factory()->create();
        $this->actingAs($unauthorized)
            ->get(route('statistics.icd10.index'))
            ->assertForbidden();

        $user = User::factory()->create();
        $user->givePermissionTo(['view statistics', 'view statistics reports', 'view statistics icd10']);

        \App\Models\ICD10Code::create([
            'code' => 'J00',
            'description' => 'Acute nasopharyngitis',
            'description_ar' => 'التهاب البلعوم الأنفي الحاد',
            'category' => 'Respiratory',
        ]);

        \App\Models\ICD10Code::create([
            'code' => 'K29.7',
            'description' => 'Gastritis, unspecified',
            'description_ar' => 'التهاب المعدة غير محدد',
            'category' => 'Digestive',
        ]);

        $this->actingAs($user)
            ->get(route('statistics.icd10.index', ['q' => 'J00']))
            ->assertOk()
            ->assertSee('J00')
            ->assertSee('التهاب البلعوم الأنفي الحاد')
            ->assertSee('Acute nasopharyngitis')
            ->assertSee('J00 - J99');

        $this->actingAs($user)
            ->get(route('statistics.icd10.index', ['range' => 'K']))
            ->assertOk()
            ->assertSee('K29.7')
            ->assertSee('K00 - K99');
    }
}
