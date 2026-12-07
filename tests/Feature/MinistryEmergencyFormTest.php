<?php

namespace Tests\Feature;

use App\Models\Emergency;
use App\Models\EmergencyPatient;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MinistryEmergencyFormTest extends TestCase
{
    use RefreshDatabase;

    private User $statsUser;

    private User $plainUser;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'view statistics', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view statistics emergency form', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'export statistics', 'guard_name' => 'web']);

        $this->statsUser = User::factory()->create();
        $this->statsUser->givePermissionTo(['view statistics', 'view statistics emergency form', 'export statistics']);

        $this->plainUser = User::factory()->create();

        Hospital::query()->delete();
        Hospital::create([
            'name' => 'مستشفى الكفاءات الأهلي',
            'owner_name' => 'إدارة المستشفى',
            'license_number' => 'LIC-001',
            'address' => 'ذي قار',
            'phone' => '07800000000',
            'email' => 'info@kafaat.test',
        ]);
    }

    public function test_emergency_form_requires_view_statistics_permission(): void
    {
        $this->actingAs($this->plainUser)
            ->get(route('statistics.emergency-form.index'))
            ->assertForbidden();

        $this->actingAs($this->plainUser)
            ->get(route('statistics.emergency-form.export'))
            ->assertForbidden();
    }

    public function test_emergency_form_classifies_cases_and_exports_faithful_excel_template(): void
    {
        $targetDate = '2026-03-15 10:00:00';

        // 1) ذكر عمر 30 سنة — سكري E11.9 + قضية شرطة
        $u1 = User::factory()->create([
            'date_of_birth' => '1996-01-01',
            'gender' => 'male',
        ]);
        $p1 = Patient::create(['user_id' => $u1->id, 'gender' => 'male']);
        Emergency::forceCreate([
            'patient_id' => $p1->id,
            'emergency_type' => 'general',
            'symptoms' => 'Hyperglycemia',
            'admission_time' => $targetDate,
            'status' => 'discharged',
            'icd10_code' => 'E11.9',
            'diagnosis' => 'Type 2 diabetes',
            'medico_legal_notes' => 'تقرير شرطة رقم 12',
            'created_at' => $targetDate,
            'updated_at' => $targetDate,
        ]);

        // 2) أنثى عمر 70 سنة (EmergencyPatient) — ضغط دم I10 + وفاة
        $ep2 = EmergencyPatient::create([
            'name' => 'مريضة طوارئ',
            'gender' => 'female',
            'date_of_birth' => '1955-05-01',
        ]);
        Emergency::forceCreate([
            'emergency_patient_id' => $ep2->id,
            'emergency_type' => 'cardiac',
            'symptoms' => 'Hypertension crisis',
            'admission_time' => $targetDate,
            'status' => 'discharged',
            'discharge_type' => 'deceased',
            'icd10_code' => 'I10',
            'diagnosis' => 'Hypertension',
            'created_at' => $targetDate,
            'updated_at' => $targetDate,
        ]);

        // 3) طفل ذكر أقل من سنة — عظم الأنف S02.2 (يجب أن يطابق صف 41 وليس 35)
        $ep3 = EmergencyPatient::create([
            'name' => 'طفل رضيع',
            'gender' => 'male',
            'date_of_birth' => '2025-10-01',
        ]);
        Emergency::forceCreate([
            'emergency_patient_id' => $ep3->id,
            'emergency_type' => 'trauma',
            'symptoms' => 'Nasal trauma',
            'admission_time' => $targetDate,
            'status' => 'discharged',
            'icd10_code' => 'S02.2',
            'diagnosis' => 'Fracture of nasal bones',
            'created_at' => $targetDate,
            'updated_at' => $targetDate,
        ]);

        // 4) حالة ملغاة يجب استبعادها
        Emergency::forceCreate([
            'patient_id' => $p1->id,
            'emergency_type' => 'general',
            'symptoms' => 'Cancelled',
            'admission_time' => $targetDate,
            'status' => 'cancelled',
            'icd10_code' => 'I10',
            'created_at' => $targetDate,
            'updated_at' => $targetDate,
        ]);

        $this->actingAs($this->statsUser)
            ->get(route('statistics.emergency-form.index', ['year' => 2026, 'month' => 3]))
            ->assertOk()
            ->assertSee('مستشفى الكفاءات الأهلي')
            ->assertSee('آذار');

        $response = $this->actingAs($this->statsUser)
            ->get(route('statistics.emergency-form.export', ['year' => 2026, 'month' => 3]));

        $response->assertOk();
        $binary = $response->streamedContent();
        $this->assertNotEmpty($binary);

        $tmpFile = tempnam(sys_get_temp_dir(), 'emg_').'.xlsx';
        file_put_contents($tmpFile, $binary);

        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $this->assertSame(3, $spreadsheet->getSheetCount());

            $cover = $spreadsheet->getSheet(0);
            $table = $spreadsheet->getSheet(1);
            $deaths = $spreadsheet->getSheet(2);

            // التحقق من الترويسة والحفاظ على معادلات SUM في الغلاف
            $this->assertSame('مستشفى الكفاءات الأهلي', $cover->getCell('E9')->getValue());
            $this->assertSame('آذار', $cover->getCell('Q8')->getValue());
            $this->assertSame(2026, (int) $cover->getCell('Q9')->getValue());
            $this->assertStringStartsWith('=SUM(', (string) $cover->getCell('B13')->getValue());
            $this->assertStringStartsWith('=SUM(', (string) $cover->getCell('B14')->getValue());

            // إجمالي المراجعين: طفل <1 ذكر (B47=1)، شاب 20-44 ذكر (L47=1)، مسنة 65+ أنثى (S47=1)
            $this->assertSame(1, (int) $cover->getCell('B47')->getValue());
            $this->assertSame(1, (int) $cover->getCell('L47')->getValue());
            $this->assertSame(1, (int) $cover->getCell('S47')->getValue());

            // قضايا الشرطة (L49=1) والوفيات (S51=1) وعدم بقاء #REF!
            $this->assertSame(1, (int) $cover->getCell('L49')->getValue());
            $this->assertSame(1, (int) $cover->getCell('S51')->getValue());
            $this->assertStringNotContainsString('#REF!', (string) $cover->getCell('B51')->getValue());

            // جدول الطوارئ (صفوف البلوك الأول 118..194) + الحفاظ على معادلات SUM
            $this->assertStringStartsWith('=SUM(', (string) $table->getCell('E10')->getValue());
            $this->assertStringStartsWith('=SUM(', (string) $table->getCell('E87')->getValue());
            $this->assertSame(1, (int) $table->getCell('O118')->getValue()); // صف 1 سكري 20-44 ذكر
            $this->assertSame(1, (int) $table->getCell('V125')->getValue()); // صف 8 ضغط دم 65+ أنثى
            $this->assertSame(1, (int) $table->getCell('E158')->getValue()); // صف 41 عظم الأنف <1 ذكر
            $this->assertSame(0, (int) $table->getCell('E152')->getValue()); // صف 35 جمجمة لم يُحسب خطأً

            // ورقة الوفيات (ورقة2): جهاز الدوران (صف 7 => Excel row 14), 65+ أنثى => U14 = 1
            $this->assertSame(1, (int) $deaths->getCell('U14')->getValue());
            $this->assertStringStartsWith('=SUM(', (string) $deaths->getCell('D33')->getValue());
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_roles_edit_displays_statistics_group_and_permissions(): void
    {
        Permission::firstOrCreate(['name' => 'manage roles', 'guard_name' => 'web']);
        $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $admin = User::factory()->create();
        $admin->assignRole($role);
        $admin->givePermissionTo('manage roles');

        $this->actingAs($admin)
            ->get(route('roles.index'))
            ->assertOk()
            ->assertSee('موظف الإحصاء والتقارير الطبية');

        $this->actingAs($admin)
            ->get(route('roles.edit', $role))
            ->assertOk()
            ->assertSee('الإحصاء والتقارير الطبية الرسمية')
            ->assertSee('view statistics')
            ->assertSee('view statistics reports')
            ->assertSee('view statistics daily surgeries')
            ->assertSee('view statistics icd10')
            ->assertSee('view statistics emergency form')
            ->assertSee('export statistics');
    }
}
