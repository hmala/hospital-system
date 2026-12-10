<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CashierReportPrintTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view cashier reports', 'guard_name' => 'web']);
        $adminRole->givePermissionTo('view cashier reports');

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        Hospital::firstOrCreate([
            'name' => 'مستشفى الكفاءات الأهلي',
        ], [
            'owner_name' => 'إدارة المستشفى',
            'phone' => '07700000000',
            'address' => 'بغداد',
            'license_number' => 'LIC-TEST-001',
        ]);
    }

    public function test_cashier_report_print_renders_with_standard_header_and_coverage_column(): void
    {
        // 1. Create a cash payment
        $cashPayment = Payment::create([
            'amount' => 50000,
            'paid_amount' => 50000,
            'payment_method' => 'cash',
            'payment_type' => 'appointment',
            'status' => 'paid',
            'receipt_number' => 'REC-CASH-101',
            'cashier_id' => $this->admin->id,
            'insurance_type' => 'none',
            'insurance_share' => 0,
            'paid_at' => now(),
        ]);

        // 2. Create an insurance payment
        $insurancePayment = Payment::create([
            'amount' => 10000,
            'paid_amount' => 10000,
            'payment_method' => 'cash',
            'payment_type' => 'appointment',
            'status' => 'paid',
            'receipt_number' => 'REC-INS-202',
            'cashier_id' => $this->admin->id,
            'insurance_type' => 'hi',
            'insurance_card_no' => 'INS-CARD-888',
            'insurance_share' => 40000,
            'paid_at' => now(),
        ]);

        // 3. Request report print
        $response = $this->actingAs($this->admin)->get(route('cashier.report', [
            'range' => 'all',
            'print' => '1',
        ]));

        $response->assertOk();

        // Standardized 3-Zone Hospital Header Assertions
        $response->assertSee('مستشفى الكفاءات الأهلي');
        $response->assertSee("Al-Kafa'at Private Hospital", false);
        $response->assertSee('كشف مقبوضات ووصولات الكاشير المعتمد');
        $response->assertSee('قسم الحسابات المالية والتدقيق');

        // Total repetition prevention CSS check
        $response->assertSee('display: table-row-group;', false);

        // Watermark, browser header suppression and spacer row assertions
        $response->assertSee('report-watermark');
        $response->assertSee('opacity: 0.15', false);
        $response->assertSee('margin: 0 !important;', false);
        $response->assertSee('page-top-spacer-row');

        // Coverage Column Assertions
        $response->assertSee('نوع التغطية');
        $response->assertSee('REC-CASH-101');
        $response->assertSee('نقدي (كاش)');
        $response->assertSee('REC-INS-202');
        $response->assertSee('الضمان الصحي الوطني');
        $response->assertSee('INS-CARD-888');
        $response->assertSee('حصة الضمان: 40,000 د.ع');

        // Totals Assertions
        $response->assertSee('60,000'); // 50k + 10k total cash collected
        $response->assertSee('40,000'); // total insurance share
    }

    public function test_cashier_report_includes_nicu_payments_for_incubator_filter_and_print(): void
    {
        $patientUser = User::factory()->create(['name' => 'أم طفل اختبار']);
        $patient = \App\Models\Patient::create(['user_id' => $patientUser->id]);

        $incubator = \App\Models\Incubator::create([
            'incubator_number' => 'INC-01',
            'status' => 'occupied',
            'daily_fee' => 100000,
            'is_active' => true,
        ]);

        $reservation = \App\Models\IncubatorReservation::create([
            'patient_id' => $patient->id,
            'incubator_id' => $incubator->id,
            'baby_name' => 'طفل اختبار الخدج',
            'admission_date' => now()->toDateString(),
            'admission_time' => '10:00:00',
            'status' => 'active',
            'insurance_type' => 'none',
        ]);

        $nicuPayment = \App\Models\NicuPayment::create([
            'incubator_reservation_id' => $reservation->id,
            'patient_id' => $patient->id,
            'cashier_id' => $this->admin->id,
            'receipt_number' => 'NICU-REC-901',
            'payment_type' => \App\Models\NicuPayment::TYPE_DEPOSIT,
            'amount' => 150000,
            'payment_method' => 'cash',
            'financial_status' => 'paid',
            'notes' => 'سلفة حاضنة اختبار',
            'paid_at' => now(),
        ]);

        $htmlResp = $this->actingAs($this->admin)->get(route('cashier.report', [
            'range' => 'today',
            'payment_type' => 'incubator',
        ]));

        $htmlResp->assertOk();
        $htmlResp->assertSee('NICU-REC-901');
        $htmlResp->assertSee('150,000');
        $htmlResp->assertSee(route('cashier.nicu.receipt', $nicuPayment->id), false);

        $printResp = $this->actingAs($this->admin)->get(route('cashier.report', [
            'range' => 'today',
            'payment_type' => 'incubator',
            'print' => '1',
        ]));

        $printResp->assertOk();
        $printResp->assertSee('NICU-REC-901');
        $printResp->assertSee('طفل اختبار الخدج');
        $printResp->assertSee('150,000');
    }
}
