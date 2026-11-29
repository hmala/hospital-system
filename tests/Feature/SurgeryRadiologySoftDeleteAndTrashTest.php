<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\RadiologyType;
use App\Models\Surgery;
use App\Models\SurgeryRadiologyTest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SurgeryRadiologySoftDeleteAndTrashTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected Patient $patient;

    protected Doctor $doctor;

    protected Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'radiology_staff', 'guard_name' => 'web']);

        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole('admin');

        $patientUser = User::factory()->create(['name' => 'مريض تجريبي']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'gender' => 'male',
            'birth_date' => '1990-01-01',
        ]);

        $hospital = Hospital::first() ?? Hospital::create([
            'name' => 'مستشفى الشفاء',
            'owner_name' => 'المدير العام',
            'phone' => '07780507060',
            'address' => 'بغداد',
            'license_number' => 'LIC-12345',
        ]);

        $this->department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'قسم الجراحة العامة',
            'type' => 'other',
            'room_number' => '101',
            'consultation_fee' => 0,
        ]);

        $doctorUser = User::factory()->create(['name' => 'طبيب جراح']);
        $this->doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'department_id' => $this->department->id,
            'type' => 'surgeon',
            'specialization' => 'جراحة عامة',
            'qualification' => 'MBChB',
            'license_number' => 'DOC-123',
            'is_active' => true,
        ]);
    }

    public function test_can_cancel_surgery_radiology_selection_and_it_disappears_from_selection_list(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'استئصال الزائدة',
            'status' => 'scheduled',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:00:00',
            'radiology_not_required' => false,
        ]);

        // يجب أن تظهر في شاشة الاختيار
        $response = $this->actingAs($this->adminUser)
            ->get(route('staff.surgery-radiology-tests.selection'));

        $response->assertOk();
        $response->assertSee('استئصال الزائدة');

        // حذف / إلغاء الطلب من شاشة الاختيار
        $cancelResponse = $this->actingAs($this->adminUser)
            ->delete(route('staff.surgery-radiology-tests.cancel-selection', $surgery));

        $cancelResponse->assertRedirect(route('staff.surgery-radiology-tests.selection'));
        $cancelResponse->assertSessionHas('success');

        $surgery->refresh();
        $this->assertTrue($surgery->radiology_not_required);

        // التأكد من اختفائها من شاشة الاختيار
        $afterResponse = $this->actingAs($this->adminUser)
            ->get(route('staff.surgery-radiology-tests.selection'));

        $afterResponse->assertDontSee('استئصال الزائدة');
    }

    public function test_soft_deletes_surgery_radiology_test_and_moves_to_trash(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'جراحة صدرية',
            'status' => 'scheduled',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '11:00:00',
        ]);

        $radiologyType = RadiologyType::create([
            'name' => 'أشعة سينية للصدر',
            'code' => 'XRAY_CHEST',
            'base_price' => 25000,
            'category' => 'X-Ray',
        ]);

        $test = SurgeryRadiologyTest::create([
            'surgery_id' => $surgery->id,
            'radiology_type_id' => $radiologyType->id,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        // الحذف اللين
        $deleteResponse = $this->actingAs($this->adminUser)
            ->delete(route('staff.surgery-radiology-tests.destroy', $test));

        $deleteResponse->assertRedirect();
        $deleteResponse->assertSessionHas('success');

        // التأكد من الحذف اللين
        $this->assertSoftDeleted('surgery_radiology_tests', ['id' => $test->id]);

        // التأكد من ظهوره في سلة المحذوفات
        $trashResponse = $this->actingAs($this->adminUser)
            ->get(route('staff.surgery-radiology-tests.trash'));

        $trashResponse->assertOk();
        $trashResponse->assertSee('أشعة سينية للصدر');

        // استعادة الطلب
        $restoreResponse = $this->actingAs($this->adminUser)
            ->post(route('staff.surgery-radiology-tests.restore', $test->id));

        $restoreResponse->assertRedirect();
        $restoreResponse->assertSessionHas('success');

        $this->assertNotSoftDeleted('surgery_radiology_tests', ['id' => $test->id]);
    }
}
