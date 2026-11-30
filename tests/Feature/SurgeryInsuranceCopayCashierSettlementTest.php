<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\HealthInsuranceCategory;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Surgery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SurgeryInsuranceCopayCashierSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected User $cashierUser;
    protected Patient $patient;
    protected Doctor $doctor;
    protected Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $this->cashierUser = User::factory()->create(['name' => 'موظف كاشير']);
        $this->cashierUser->assignRole('cashier');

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

        $category = HealthInsuranceCategory::create([
            'code' => 'D',
            'name' => 'فئة د',
            'consultation_copay' => 15,
            'lab_copay' => 15,
            'radiology_copay' => 15,
            'surgery_copay' => 25,
            'stay_copay' => 10,
        ]);

        $patientUser = User::factory()->create(['name' => 'علي هوبي']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'gender' => 'male',
            'birth_date' => '1990-01-01',
            'insurance_type' => 'hi',
            'health_insurance_category_id' => $category->id,
            'copay_percentage' => 25,
        ]);
    }

    public function test_surgery_with_insurance_copay_calculates_patient_target_fee_and_marks_paid(): void
    {
        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $this->doctor->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'استئصال فطر شرجي',
            'surgery_fee' => 1000000.00,
            'insurance_type' => 'hi',
            'copay_percentage' => 25.00,
            'status' => 'completed',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
        ]);

        // يجب أن تكون حصة المريض المستهدفة 250,000 د.ع فقط
        $this->assertEquals(250000.00, $surgery->getTargetPatientSurgeryFee());

        // محاكاة دفع المريض لحصته 250,000 د.ع
        $surgery->update([
            'surgery_fee_paid_amount' => 250000.00,
        ]);

        $status = $surgery->syncPaymentStatus();

        $this->assertEquals('paid', $status);
        $this->assertEquals('paid', $surgery->surgery_fee_paid);

        $breakdown = $surgery->calculatePendingItemsBreakdown();
        $this->assertEquals(0.00, $breakdown['remaining_surgery_fee']);
        $this->assertFalse($breakdown['has_unpaid_items']);
    }
}
