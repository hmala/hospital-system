<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Room;
use App\Models\Surgery;
use App\Models\SurgeryAdditionalOperation;
use App\Models\SurgeryExtraService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DailySurgeriesReportTest extends TestCase
{
    use RefreshDatabase;

    protected Hospital $hospital;

    protected Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics daily surgeries', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'export statistics', 'guard_name' => 'web']);

        $this->hospital = Hospital::create([
            'name' => 'مستشفى الكفاءات الأهلي',
            'owner_name' => 'د. نورس',
            'phone' => '07760507060',
            'address' => 'بغداد - الحارثية',
            'license_number' => 'HOSP-DS-'.uniqid(),
        ]);

        $this->department = Department::create([
            'hospital_id' => $this->hospital->id,
            'name' => 'العمليات الجراحية',
            'type' => 'surgery',
            'room_number' => '101',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '20:00:00',
        ]);
    }

    public function test_daily_surgeries_report_displays_prints_and_exports_with_procedures(): void
    {
        $unauthorized = User::factory()->create();
        $this->actingAs($unauthorized)
            ->get(route('statistics.daily-surgeries.index'))
            ->assertForbidden();

        $user = User::factory()->create();
        $user->givePermissionTo(['view statistics', 'view statistics daily surgeries', 'export statistics']);

        $docUser = User::factory()->create(['name' => 'د. آن صباح بهية']);
        $doctor = Doctor::create([
            'user_id' => $docUser->id,
            'department_id' => $this->department->id,
            'specialization' => 'نسائية وتوليد',
            'qualification' => 'بورد',
            'phone' => '07705555555',
            'license_number' => 'DOC-'.uniqid(),
        ]);

        $room = Room::create([
            'department_id' => $this->department->id,
            'room_number' => 'A410',
            'room_type' => 'regular',
            'daily_fee' => 200000,
            'status' => 'occupied',
        ]);

        $patientUser = User::factory()->create(['name' => 'نانسي خالد عدنان']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'medical_number' => 'MED-DS-101',
            'birth_date' => now()->subYears(23)->toDateString(),
            'gender' => 'female',
            'blood_group' => 'O+',
        ]);

        $surgery = Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $room->id,
            'surgery_type' => 'عملية الولادة القيصرية الأولى',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '09:00:00',
            'discharged_at' => now()->addDay(),
            'surgery_fee' => 1500000,
            'surgery_fee_paid_amount' => 1500000,
            'status' => 'completed',
            'payment_status' => 'paid',
        ]);

        $addOpCatalog = \App\Models\SurgicalOperation::create([
            'name' => 'إنعاش طفل',
            'category' => 'general',
            'default_price' => 50000,
            'is_active' => true,
        ]);

        SurgeryAdditionalOperation::create([
            'surgery_id' => $surgery->id,
            'surgical_operation_id' => $addOpCatalog->id,
            'fee' => 50000,
        ]);

        SurgeryExtraService::create([
            'surgery_id' => $surgery->id,
            'name' => 'جهاز إعطاء PCA',
            'price' => 200000,
            'quantity' => 1,
            'total_amount' => 200000,
        ]);

        // Cancelled surgery must be excluded
        Surgery::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'عملية ملغاة',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00:00',
            'status' => 'cancelled',
        ]);

        $this->actingAs($user)
            ->get(route('statistics.daily-surgeries.index'))
            ->assertOk()
            ->assertSee('نانسي خالد عدنان')
            ->assertSee('23F')
            ->assertSee('A410')
            ->assertSee('د. آن صباح بهية')
            ->assertSee('عملية الولادة القيصرية الأولى')
            ->assertSee('إنعاش طفل')
            ->assertDontSee('جهاز إعطاء PCA')
            ->assertDontSee('عملية ملغاة');

        $this->actingAs($user)
            ->get(route('statistics.daily-surgeries.print'))
            ->assertOk()
            ->assertSee('قائمة العمليات ليوم')
            ->assertSee('نانسي خالد عدنان')
            ->assertDontSee('المبلغ');

        $this->actingAs($user)
            ->get(route('statistics.daily-surgeries.export'))
            ->assertOk();
    }
}
