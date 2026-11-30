<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Surgery;
use App\Models\SurgicalOperation;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\HospitalSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurgeryAdditionalOperationRowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(HospitalSeeder::class);
        $this->seed(DepartmentSeeder::class);
    }

    public function test_surgery_create_and_edit_views_render_robust_additional_operation_select2_logic(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $patientUser = User::factory()->create(['name' => 'كرار سلام']);
        $patient = Patient::create([
            'user_id' => $patientUser->id,
            'gender' => 'ذكر',
            'birth_date' => now()->subYears(30)->toDateString(),
            'insurance_type' => 'moi',
        ]);

        $department = Department::first();

        $doctorUser = User::factory()->create(['name' => 'د. حسام الجراح']);
        $doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'department_id' => $department->id,
            'phone' => '07701112233',
            'specialization' => 'جراحة',
            'qualification' => 'FICMS',
            'license_number' => 'SURG-110',
            'type' => 'surgeon',
            'consultation_fee' => 30000,
            'is_active' => true,
        ]);

        $op1 = SurgicalOperation::create([
            'name' => 'استئصال الزائدة الدودية',
            'category' => 'جراحة عامة',
            'fee' => 750000,
            'is_active' => true,
        ]);

        $op2 = SurgicalOperation::create([
            'name' => 'رتق فتق إربي أيمن',
            'category' => 'جراحة الفتق',
            'fee' => 600000,
            'is_active' => true,
        ]);

        // 1. فحص شاشة الإنشاء
        $createRes = $this->actingAs($admin)->get(route('surgeries.create', ['patient_id' => $patient->id]));
        $createRes->assertStatus(200);

        $createContent = $createRes->getContent();
        $this->assertStringContainsString('select2-add-cat', $createContent);
        $this->assertStringContainsString('select2-add-op', $createContent);
        $this->assertStringContainsString('add-op-category', $createContent);
        $this->assertStringContainsString('addAdditionalOpRow', $createContent);
        $this->assertStringContainsString("\$('#custom_surgery_fee').focus().select()", $createContent);
        $this->assertStringContainsString('$feeInput.focus().select()', $createContent);
        $this->assertStringContainsString("\$('#surgical_operation_id').select2('open')", $createContent);
        $this->assertStringContainsString('$opSelect.select2(\'open\')', $createContent);
        $this->assertStringContainsString('حسب تغطية قوى الأمن الداخلي (العملية الأولى)', $createContent);
        $this->assertStringContainsString('القياسية للداخلية - مطالبة 85%', $createContent);
        $this->assertStringContainsString('شهداء وجرحى الداخلية - مطالبة 100%', $createContent);
        $this->assertStringContainsString('كاش نقدي 100% (خارج تغطية الداخلية)', $createContent);

        // 2. تجربة حفظ عملية جراحية مع عملية ثانية إضافية عبر الطلب الرسمي
        $postData = [
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'surgery_category' => 'جراحة عامة',
            'surgical_operation_id' => $op1->id,
            'custom_surgery_fee' => '750,000',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00',
            'expected_stay_days' => 1,
            'referring_doctor_name' => 'د. حسام الجراح',
            'apply_insurance' => '1',
            'insurance_type' => 'moi',
            'copay_percentage' => 15,
            'additional_operations' => [
                [
                    'surgical_operation_id' => $op2->id,
                    'fee' => '600,000',
                    'coverage_type' => 'insurance',
                    'copay_percentage' => 15,
                    'notes' => 'عملية ثانية تكميلية',
                ],
            ],
        ];

        $storeRes = $this->actingAs($admin)->post(route('surgeries.store'), $postData);
        $storeRes->assertRedirect();

        $surgery = Surgery::latest('id')->first();
        $this->assertNotNull($surgery);
        $this->assertEquals($op1->id, $surgery->surgical_operation_id);
        $this->assertEquals('استئصال الزائدة الدودية', $surgery->surgery_type);
        $this->assertEquals(750000, $surgery->surgery_fee);

        $this->assertCount(1, $surgery->additionalOperations);
        $additionalOp = $surgery->additionalOperations->first();
        $this->assertEquals($op2->id, $additionalOp->surgical_operation_id);
        $this->assertEquals(600000, $additionalOp->fee);
        $this->assertEquals('عملية ثانية تكميلية', $additionalOp->notes);
        $this->assertEquals('insurance', $additionalOp->coverage_type);
        $this->assertEquals(15, $additionalOp->copay_percentage);

        // 3. فحص شاشة التعديل للعملية المحفوظة
        $editRes = $this->actingAs($admin)->get(route('surgeries.edit', $surgery->id));
        $editRes->assertStatus(200);

        $editContent = $editRes->getContent();
        $this->assertStringContainsString('select2-add-cat', $editContent);
        $this->assertStringContainsString('select2-add-op', $editContent);
        $this->assertStringContainsString('add-op-category', $editContent);
        $this->assertStringContainsString("\$('#custom_surgery_fee').focus().select()", $editContent);
        $this->assertStringContainsString('$feeInput.focus().select()', $editContent);
        $this->assertStringContainsString("\$('#surgical_operation_id').select2('open')", $editContent);
        $this->assertStringContainsString('$opSelect.select2(\'open\')', $editContent);
        $this->assertStringContainsString('حسب تغطية قوى الأمن الداخلي (العملية الأولى)', $editContent);
        $this->assertStringContainsString('القياسية للداخلية - مطالبة 85%', $editContent);
        $this->assertStringContainsString('شهداء وجرحى الداخلية - مطالبة 100%', $editContent);
        $this->assertStringContainsString('كاش نقدي 100% (خارج تغطية الداخلية)', $editContent);
    }
}
