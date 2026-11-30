<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Incubator;
use App\Models\IncubatorReservation;
use App\Models\Patient;
use App\Models\Request as MedicalRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RadiologyUnifiedTabsAndNicuLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected $patient;

    protected $department;

    protected function setUp(): void
    {
        parent::setUp();

        Hospital::firstOrCreate(
            ['name' => 'مستشفى الشفاء التخصصي'],
            ['address' => 'بغداد', 'phone' => '07700000000', 'email' => 'info@example.com', 'owner_name' => 'المدير العام', 'license_number' => 'HOSP-12345']
        );

        Permission::firstOrCreate(['name' => 'view radiology', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'process radiology requests', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'radiology_staff', 'guard_name' => 'web']);

        $this->user = User::factory()->create();
        $this->user->assignRole('radiology_staff');
        $this->user->givePermissionTo(['view radiology', 'process radiology requests']);

        $patientUser = User::factory()->create(['name' => 'سارة كريم خليل']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'gender' => 'female',
            'birth_date' => '1995-03-20',
            'medical_number' => 'MED-778899',
            'phone' => '07712340000',
        ]);

        $this->department = Department::create([
            'hospital_id' => 1,
            'name' => 'قسم الأطفال والخدج',
            'type' => 'other',
            'room_number' => 'NICU-01',
            'consultation_fee' => 0,
            'working_hours_start' => '08:00',
            'working_hours_end' => '16:00',
        ]);
    }

    public function test_radiology_index_renders_all_eight_tabs_in_unified_ribbon()
    {
        $response = $this->actingAs($this->user)
            ->get(route('radiology-staff.index'));

        $response->assertStatus(200);

        // الشريط العريض للتبويبات
        $response->assertSee('radiology-tabs-ribbon-wrapper', false);
        $response->assertSee('id="radiologyTabs"', false);

        // التبويبات الـ 8 كاملة
        $response->assertSee('id="station-tab"', false);
        $response->assertSee('الاستشارية');

        $response->assertSee('id="direct-tab"', false);
        $response->assertSee('طلبات مباشرة');

        $response->assertSee('id="inprogress-tab"', false);
        $response->assertSee('قيد الفحص');

        $response->assertSee('id="completed-tab"', false);
        $response->assertSee('المكتملة والطباعة');

        $response->assertSee('id="pending-tab"', false);
        $response->assertSee('الطلبات المعلقة (أيام سابقة)');

        $response->assertSee('id="emergency-tab"', false);
        $response->assertSee('الطوارئ');

        $response->assertSee('id="nicu-tab"', false);
        $response->assertSee('الخدج والحاضنات');

        $response->assertSee('id="all-tab"', false);
        $response->assertSee('كافة الطلبات');
    }

    public function test_radiology_index_renders_five_kpi_cards_including_nicu()
    {
        $response = $this->actingAs($this->user)
            ->get(route('radiology-staff.index'));

        $response->assertStatus(200);

        // بطاقات الأقسام العلوية الـ 5
        $response->assertSee('id="radiology-department-cards"', false);
        $response->assertSee('id="kpi-consultation-count"', false);
        $response->assertSee('id="kpi-direct-count"', false);
        $response->assertSee('id="kpi-emergency-count"', false);
        $response->assertSee('id="kpi-nicu-count"', false);
        $response->assertSee('id="kpi-all-count"', false);
        $response->assertSee('أشعة وسونار الخدج والحاضنات');
    }

    public function test_radiology_index_with_nicu_tab_activates_nicu_pane_and_displays_orders()
    {
        $incubator = Incubator::create([
            'incubator_number' => 'INC-03',
            'incubator_type' => 'intensive',
            'status' => 'occupied',
            'daily_fee' => 50000,
        ]);

        $docUser = User::factory()->create(['name' => 'د. فراس استشاري الخدج']);
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'hospital_id' => 1,
            'department_id' => $this->department->id,
            'specialization' => 'خدج وحديثي ولادة',
            'qualification' => 'دكتوراه',
            'license_number' => 'DOC-NICU-11',
            'phone' => '07700000088',
        ]);

        $reservation = IncubatorReservation::create([
            'patient_id' => $this->patient->id,
            'incubator_id' => $incubator->id,
            'doctor_id' => $doctor->id,
            'baby_name' => 'طفل سارة كريم (توأم أ)',
            'admission_date' => now()->toDateString(),
            'admission_time' => now()->format('H:i:s'),
            'status' => 'active',
        ]);

        $nicuRad = MedicalRequest::create([
            'incubator_reservation_id' => $reservation->id,
            'type' => 'radiology',
            'subtype' => 'ultrasound',
            'description' => 'سونار دماغ ودوبلر للرأس Brain Ultrasound',
            'status' => 'pending',
            'payment_status' => 'paid',
            'priority' => 'urgent',
            'details' => json_encode([
                'priority' => 'urgent',
                'doctor_notes' => 'متابعة نزيف داخل البطينات IVH',
            ]),
        ]);

        $response = $this->actingAs($this->user)
            ->get(route('radiology-staff.index', ['tab' => 'nicu']));

        $response->assertStatus(200);

        // التحقق من تفعيل تبويب الخدج وحاويته
        $response->assertSee('id="nicu-pane" role="tabpanel"', false);
        $response->assertSee('tab-pane fade show active" id="nicu-pane"', false);

        // التحقق من ظهور بيانات الفحص والطفل
        $response->assertSee('طفل سارة كريم (توأم أ)');
        $response->assertSee('سونار دماغ ودوبلر للرأس');
        $response->assertSee('#INC-03');
    }

    public function test_radiology_index_emergency_pane_renders_even_when_no_emergency_requests()
    {
        $response = $this->actingAs($this->user)
            ->get(route('radiology-staff.index', ['tab' => 'emergency']));

        $response->assertStatus(200);

        // حاوية الطوارئ موجودة ومفعلة حتى وإن كان العدد 0
        $response->assertSee('id="emergency-pane" role="tabpanel"', false);
        $response->assertSee('tab-pane fade show active" id="emergency-pane"', false);
        $response->assertSee('سجل طلبات فحوصات قسم الطوارئ');
    }
}
