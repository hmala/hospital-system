<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Product;
use App\Models\Room;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Surgery;
use App\Models\SurgeryTreatment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubStorePatientDispenseAndReversalTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Patient $patient;

    protected Department $department;

    protected Room $room;

    protected Surgery $surgery;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $hospital = Hospital::create([
            'name' => 'مستشفى الفيحاء التخصصي',
            'owner_name' => 'د. فراس',
            'phone' => '07700000001',
            'address' => 'بغداد',
            'license_number' => 'HOSP-TEST-SUB-01',
        ]);

        $this->department = Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'قسم الجراحة العامة',
            'type' => 'surgery',
            'room_number' => '301',
            'consultation_fee' => 25000,
            'working_hours_start' => '08:00:00',
            'working_hours_end' => '16:00:00',
            'code' => 'SURG-SUB',
        ]);

        $doctorUser = User::factory()->create(['name' => 'د. سمير الجراح']);
        $doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'department_id' => $this->department->id,
            'hospital_id' => $hospital->id,
            'specialization' => 'جراحة عامة',
            'qualification' => 'استشاري جراحة',
            'license_number' => 'DOC-SUB-999',
            'type' => 'surgeon',
            'is_active' => true,
        ]);

        $patientUser = User::factory()->create(['name' => 'أحمد عبد الله']);
        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'insurance_type' => 'none',
            'national_id' => '9876543210',
        ]);

        $this->room = Room::create([
            'room_number' => '502',
            'room_type' => 'regular',
            'floor' => 'الطابق الخامس',
            'daily_fee' => 150000,
            'status' => 'occupied',
            'beds_count' => 1,
            'has_bathroom' => true,
            'has_tv' => true,
            'has_ac' => true,
            'is_active' => true,
        ]);

        $this->surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $doctor->id,
            'department_id' => $this->department->id,
            'room_id' => $this->room->id,
            'surgery_type' => 'استئصال المرارة بالناظور',
            'surgery_category' => 'major',
            'surgery_fee' => 500000,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => now(),
            'status' => 'admitted',
            'payment_status' => 'paid',
        ]);
    }

    /**
     * اختبار أن صرف مستلزم طبي من عهدة الطابق ينقص رصيد الوجبة ويسجل حركة issue_to_patient
     */
    public function test_dispense_floor_item_decrements_sub_store_stock_and_logs_issue_to_patient_movement(): void
    {
        $floorSubStore = Location::create([
            'name' => 'مخزن الطابق الخامس',
            'type' => 'sub',
            'code' => 'SUB-FL-05',
        ]);

        $supplyProduct = Product::create([
            'name' => 'كانيولا وريدية مقاس 20',
            'code' => 'CAN-20',
            'category' => 'مستلزمات طبية',
            'unit' => 'قطعة',
            'alert_quantity' => 10,
        ]);

        $batch = StockBatch::create([
            'product_id' => $supplyProduct->id,
            'location_id' => $floorSubStore->id,
            'internal_barcode' => 'BATCH-CAN-001',
            'cost_price' => 2000,
            'initial_qty' => 30,
            'current_qty' => 30,
            'expiry_date' => now()->addYear(),
            'received_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->post(route('clinical-station.supplies.dispense', $this->surgery), [
            'batch_id' => $batch->id,
            'quantity' => 5,
            'admin_notes' => 'صرف كانيولا لغرفة المريض',
            'expected_type' => 'supply',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // تحقق من إنقاص رصيد الوجبة في المخزن الفرعي (30 - 5 = 25)
        $this->assertEquals(25, $batch->fresh()->current_qty);

        // تحقق من تسجيل حركة المخزن issue_to_patient
        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id,
            'from_location_id' => $floorSubStore->id,
            'quantity' => 5,
            'type' => 'issue_to_patient',
            'surgery_id' => $this->surgery->id,
        ]);

        // تحقق من تسجيل المستلزم في جدول خطة علاج ومستلزمات المريض
        $this->assertDatabaseHas('surgery_treatments', [
            'surgery_id' => $this->surgery->id,
            'item_type' => 'supply',
            'batch_id' => $batch->id,
            'quantity' => 5,
        ]);
    }

    /**
     * اختبار أن حذف مستلزم طبي مصروف للمريض يعيد الرصيد للوجبة ويسجل حركة إرجاع return
     */
    public function test_delete_dispensed_treatment_restores_stock_and_logs_return_movement(): void
    {
        $floorSubStore = Location::create([
            'name' => 'مخزن تمريض الطابق الخامس',
            'type' => 'sub',
            'code' => 'SUB-NURSE-05',
        ]);

        $supplyProduct = Product::create([
            'name' => 'شاش جراحي معقم',
            'code' => 'GAUZE-01',
            'category' => 'مستلزمات جراحية',
            'unit' => 'باكيت',
            'alert_quantity' => 5,
        ]);

        $batch = StockBatch::create([
            'product_id' => $supplyProduct->id,
            'location_id' => $floorSubStore->id,
            'internal_barcode' => 'BATCH-GAUZE-001',
            'cost_price' => 1500,
            'initial_qty' => 20,
            'current_qty' => 16, // كان 20 وصُرف منه 4 للمريض
            'expiry_date' => now()->addYear(),
            'received_at' => now(),
        ]);

        $movement = StockMovement::create([
            'batch_id' => $batch->id,
            'from_location_id' => $floorSubStore->id,
            'quantity' => 4,
            'type' => 'issue_to_patient',
            'user_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'notes' => 'صرف شاش للمريض',
        ]);

        $treatment = SurgeryTreatment::create([
            'surgery_id' => $this->surgery->id,
            'item_type' => 'supply',
            'description' => $supplyProduct->name,
            'quantity' => 4,
            'batch_id' => $batch->id,
            'stock_movement_id' => $movement->id,
            'prescribed_by' => $this->admin->id,
            'status' => 'administered',
        ]);

        // حذف المستلزم من سجل المريض
        $response = $this->actingAs($this->admin)->delete(route('clinical-station.treatments.delete', $treatment), [
            'tab' => 'supplies',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // تحقق من استعادة الرصيد للمخزن الفرعي (16 + 4 = 20)
        $this->assertEquals(20, $batch->fresh()->current_qty);

        // تحقق من تسجيل حركة الإرجاع return
        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id,
            'from_location_id' => $floorSubStore->id,
            'quantity' => 4,
            'type' => 'return',
            'surgery_id' => $this->surgery->id,
        ]);

        // تحقق من حذف سجل المستلزم
        $this->assertDatabaseMissing('surgery_treatments', [
            'id' => $treatment->id,
        ]);
    }

    /**
     * اختبار احتساب حركات issue_to_patient في كرت الاستهلاك الشهري في NursingSubStoreController
     */
    public function test_monthly_consumptions_includes_issue_to_patient_in_nursing_sub_stores(): void
    {
        $nursingStore = Location::create([
            'name' => 'مخزن تمريض الطابق الثاني',
            'type' => 'sub',
            'code' => 'SUB-NURSE-02',
        ]);

        $product = Product::create([
            'name' => 'سرنجة 5 مل',
            'code' => 'SYR-05',
            'category' => 'مستلزمات',
            'unit' => 'قطعة',
            'alert_quantity' => 20,
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $nursingStore->id,
            'internal_barcode' => 'BATCH-SYR-001',
            'cost_price' => 500,
            'initial_qty' => 100,
            'current_qty' => 85,
            'expiry_date' => now()->addYear(),
            'received_at' => now(),
        ]);

        // حركة صرف للمريض issue_to_patient
        StockMovement::create([
            'batch_id' => $batch->id,
            'from_location_id' => $nursingStore->id,
            'quantity' => 15,
            'type' => 'issue_to_patient',
            'user_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'notes' => 'صرف سرنجات للمريض',
        ]);

        // صفحة index
        $responseIndex = $this->actingAs($this->admin)->get(route('nursing-sub-stores.index'));
        $responseIndex->assertOk();

        $monthlyConsumptions = $responseIndex->viewData('monthlyConsumptions');
        $this->assertNotNull($monthlyConsumptions);
        $this->assertTrue(isset($monthlyConsumptions[$nursingStore->id]));
        $this->assertEquals(15, (int) $monthlyConsumptions[$nursingStore->id]->total_qty);

        // صفحة show
        $responseShow = $this->actingAs($this->admin)->get(route('nursing-sub-stores.show', $nursingStore));
        $responseShow->assertOk();
        $responseShow->assertSee('صرف مريض');
    }

    /**
     * اختبار احتساب حركات issue_to_patient في كرت الاستهلاك الشهري في SurgeryStoreController
     */
    public function test_monthly_consumptions_includes_issue_to_patient_in_surgery_store_index(): void
    {
        $surgeryStore = Location::create([
            'name' => 'مخزن عمليات الصالة الرئيسية',
            'type' => 'sub',
            'code' => 'SUB-OP-MAIN',
        ]);

        $product = Product::create([
            'name' => 'خيط جراحي فيكريل 2-0',
            'code' => 'VIC-20',
            'category' => 'مستلزمات عمليات',
            'unit' => 'خيط',
            'alert_quantity' => 10,
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $surgeryStore->id,
            'internal_barcode' => 'BATCH-VIC-001',
            'cost_price' => 5000,
            'initial_qty' => 50,
            'current_qty' => 42,
            'expiry_date' => now()->addYear(),
            'received_at' => now(),
        ]);

        // حركة صرف لعملية جراحية
        StockMovement::create([
            'batch_id' => $batch->id,
            'from_location_id' => $surgeryStore->id,
            'quantity' => 8,
            'type' => 'issue_to_patient',
            'user_id' => $this->admin->id,
            'surgery_id' => $this->surgery->id,
            'notes' => 'صرف خيوط لعملية جراحية',
        ]);

        $response = $this->actingAs($this->admin)->get(route('surgery-store.index'));
        $response->assertOk();

        $monthlyConsumptions = $response->viewData('monthlyConsumptions');
        $this->assertNotNull($monthlyConsumptions);
        $this->assertTrue(isset($monthlyConsumptions[$surgeryStore->id]));
        $this->assertEquals(8, (int) $monthlyConsumptions[$surgeryStore->id]->total_qty);
    }

    /**
     * اختبار حل المخزن الفرعي تلقائياً للمريض الداخلي حتى لو لم تكن غرفته محددة بطابق صريح
     */
    public function test_floor_sub_store_location_fallback_for_inpatient_without_room_floor(): void
    {
        $inpatientSurgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'department_id' => $this->department->id,
            'surgery_type' => 'رقود سريري ومتابعة باطنية',
            'is_inpatient' => true,
            'status' => 'admitted',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => now(),
        ]);

        $wardStore = Location::create([
            'name' => 'مخزن تمريض ردهة الأجنحة',
            'type' => 'sub',
            'code' => 'WARD-STORE-01',
        ]);

        // التحقق من Fallback
        $resolvedLocation = $inpatientSurgery->getFloorSubStoreLocation();
        $this->assertNotNull($resolvedLocation);
        $this->assertEquals($wardStore->id, $resolvedLocation->id);

        // التحقق عند وجود مستخدم مخصص له مخزن فرعي
        $nurseUser = User::factory()->create([
            'location_id' => $wardStore->id,
        ]);
        $resolvedNurseLocation = $inpatientSurgery->getFloorSubStoreLocation($nurseUser);
        $this->assertNotNull($resolvedNurseLocation);
        $this->assertEquals($wardStore->id, $resolvedNurseLocation->id);
    }
}
