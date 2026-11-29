<?php

namespace Tests\Feature;

use App\Models\Incubator;
use App\Models\IncubatorReservation;
use App\Models\NicuMedicalOrder;
use App\Models\Patient;
use App\Models\Request as MedicalRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MedicalRequestCancellationAndSyncTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $labUser;

    protected User $radiologyUser;

    protected User $cashierUser;

    protected User $nicuDoctorUser;

    protected Patient $patient;

    protected IncubatorReservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();

        // إنشاء الأدوار والصلاحيات
        Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'lab_staff']);
        Role::firstOrCreate(['name' => 'radiology_staff']);
        Role::firstOrCreate(['name' => 'cashier']);
        Role::firstOrCreate(['name' => 'nicu_doctor']);

        Permission::firstOrCreate(['name' => 'view lab tests']);
        Permission::firstOrCreate(['name' => 'process medical requests payments']);
        Permission::firstOrCreate(['name' => 'view radiology']);
        Permission::firstOrCreate(['name' => 'manage nicu clinical']);
        Permission::firstOrCreate(['name' => 'order nicu lab tests']);
        Permission::firstOrCreate(['name' => 'order nicu radiology']);

        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole('admin');

        $this->labUser = User::factory()->create();
        $this->labUser->assignRole('lab_staff');
        $this->labUser->givePermissionTo('view lab tests');

        $this->radiologyUser = User::factory()->create();
        $this->radiologyUser->assignRole('radiology_staff');
        $this->radiologyUser->givePermissionTo('view radiology');

        $this->cashierUser = User::factory()->create();
        $this->cashierUser->assignRole('cashier');
        $this->cashierUser->givePermissionTo('process medical requests payments');

        $this->nicuDoctorUser = User::factory()->create();
        $this->nicuDoctorUser->assignRole('nicu_doctor');
        $this->nicuDoctorUser->givePermissionTo(['manage nicu clinical', 'order nicu lab tests', 'order nicu radiology']);

        $patientUser = User::factory()->create();
        $this->patient = Patient::create(['user_id' => $patientUser->id]);

        $incubator = Incubator::create([
            'incubator_number' => 'INC-01',
            'room_number' => 'NICU-1',
            'device_model' => 'Drager Isolette 8000',
            'status' => 'occupied',
            'daily_rate' => 50000,
        ]);

        $this->reservation = IncubatorReservation::create([
            'patient_id' => $this->patient->id,
            'baby_name' => 'طفل فحص الإلغاء',
            'incubator_id' => $incubator->id,
            'admission_date' => now()->subDay(),
            'admission_time' => '10:00:00',
            'start_date' => now()->subDay(),
            'status' => IncubatorReservation::STATUS_ADMITTED,
            'daily_cost' => 50000,
            'total_cost' => 50000,
            'admission_weight' => 2.5,
            'created_by' => $this->adminUser->id,
        ]);
    }

    public function test_canceling_lab_request_from_nicu_cancels_in_nicu_and_disappears_from_lab_and_cashier()
    {
        // 1. إنشاء طلب تحاليل للطفل في الخدج
        $medReq = MedicalRequest::create([
            'incubator_reservation_id' => $this->reservation->id,
            'type' => 'lab',
            'description' => 'تحاليل خديج: CBC, CRP',
            'details' => [
                'tests' => ['CBC', 'CRP'],
                'priority' => 'urgent',
            ],
            'status' => 'pending',
            'payment_status' => 'pending',
            'requested_by' => $this->nicuDoctorUser->id,
        ]);

        NicuMedicalOrder::create([
            'reservation_id' => $this->reservation->id,
            'order_type' => NicuMedicalOrder::TYPE_LAB,
            'item_name' => 'CBC',
            'order_group_id' => 'REQ-'.$medReq->id,
            'status' => NicuMedicalOrder::STATUS_PENDING,
            'ordered_by' => $this->nicuDoctorUser->id,
            'ordered_at' => now(),
        ]);

        // التحقق من ظهور الطلب في قائمة المختبر والكاشير قبل الإلغاء
        $labIndexResponse = $this->actingAs($this->labUser)->get(route('lab.index'));
        $labIndexResponse->assertStatus(200);
        $labIndexResponse->assertSee((string) $medReq->id);

        $cashierIndexResponse = $this->actingAs($this->cashierUser)->get(route('cashier.index'));
        $cashierIndexResponse->assertStatus(200);

        // 2. إلغاء الطلب من الخدج
        $cancelResponse = $this->actingAs($this->nicuDoctorUser)->post(
            route('nicu.requests.cancel', ['reservation' => $this->reservation->id, 'request' => $medReq->id]),
            ['cancel_reason' => 'تحسن حالة الطفل وعدم الحاجة للفحص']
        );

        $cancelResponse->assertSessionHas('success');

        // 3. التحقق من تحديث السجلات
        $medReq->refresh();
        $this->assertEquals('cancelled', $medReq->status);
        $this->assertEquals('cancelled', $medReq->payment_status);

        $nicuOrder = NicuMedicalOrder::where('order_group_id', 'REQ-'.$medReq->id)->first();
        $this->assertEquals(NicuMedicalOrder::STATUS_CANCELLED, $nicuOrder->status);

        // 4. التحقق من اختفاء الطلب من طابور المختبر
        $labAfterResponse = $this->actingAs($this->labUser)->get(route('lab.index'));
        $labAfterResponse->assertDontSee('طلب #'.$medReq->id);

        // 5. التحقق من بقائه في الخدج موسوماً بـ [ملغي]
        $nicuShowResponse = $this->actingAs($this->nicuDoctorUser)->get(
            route('nicu.show', ['reservation' => $this->reservation->id, 'tab' => 'labPane'])
        );
        $nicuShowResponse->assertStatus(200);
        $nicuShowResponse->assertSee('ملغي');
        $nicuShowResponse->assertSee('تحسن حالة الطفل وعدم الحاجة للفحص');
    }

    public function test_canceling_lab_request_from_lab_staff_cancels_and_syncs_nicu()
    {
        $medReq = MedicalRequest::create([
            'incubator_reservation_id' => $this->reservation->id,
            'type' => 'lab',
            'description' => 'تحاليل خديج: Serum Bilirubin',
            'details' => [
                'tests' => ['Serum Bilirubin'],
                'priority' => 'urgent',
            ],
            'status' => 'pending',
            'payment_status' => 'pending',
            'requested_by' => $this->nicuDoctorUser->id,
        ]);

        NicuMedicalOrder::create([
            'reservation_id' => $this->reservation->id,
            'order_type' => NicuMedicalOrder::TYPE_LAB,
            'item_name' => 'Serum Bilirubin',
            'order_group_id' => 'REQ-'.$medReq->id,
            'status' => NicuMedicalOrder::STATUS_PENDING,
            'ordered_by' => $this->nicuDoctorUser->id,
            'ordered_at' => now(),
        ]);

        // إلغاء من المختبر
        $cancelResponse = $this->actingAs($this->labUser)->post(
            route('lab.cancel', $medReq->id),
            ['cancel_reason' => 'عينة غير صالحة ولم يتم سحب عينة بديلة']
        );

        $cancelResponse->assertSessionHas('success');

        $medReq->refresh();
        $this->assertEquals('cancelled', $medReq->status);
        $this->assertEquals('cancelled', $medReq->payment_status);

        $nicuOrder = NicuMedicalOrder::where('order_group_id', 'REQ-'.$medReq->id)->first();
        $this->assertEquals(NicuMedicalOrder::STATUS_CANCELLED, $nicuOrder->status);
    }

    public function test_canceling_request_from_cashier_cancels_and_removes_from_queues()
    {
        $medReq = MedicalRequest::create([
            'patient_id' => $this->patient->id,
            'type' => 'lab',
            'description' => 'تحليل سكر تراكمي HbA1c',
            'details' => [
                'tests' => ['HbA1c'],
            ],
            'status' => 'pending',
            'payment_status' => 'pending',
            'requested_by' => $this->adminUser->id,
        ]);

        $cancelResponse = $this->actingAs($this->cashierUser)->post(
            route('cashier.request.cancel', $medReq->id),
            ['cancel_reason' => 'إلغاء الطلب بطلب من المريض قبل الدفع']
        );

        $cancelResponse->assertSessionHas('success');

        $medReq->refresh();
        $this->assertEquals('cancelled', $medReq->status);
        $this->assertEquals('cancelled', $medReq->payment_status);

        // اختفاء من المختبر والكاشير
        $this->flushSession();
        $labResponse = $this->actingAs($this->labUser)->get(route('lab.index'));
        $labResponse->assertDontSee('تحليل سكر تراكمي HbA1c');
    }

    public function test_cannot_cancel_already_completed_request()
    {
        $medReq = MedicalRequest::create([
            'incubator_reservation_id' => $this->reservation->id,
            'type' => 'lab',
            'description' => 'تحليل دم كامل CBC',
            'status' => 'completed',
            'payment_status' => 'paid',
            'requested_by' => $this->nicuDoctorUser->id,
        ]);

        $cancelResponse = $this->actingAs($this->nicuDoctorUser)->post(
            route('nicu.requests.cancel', ['reservation' => $this->reservation->id, 'request' => $medReq->id]),
            ['cancel_reason' => 'محاولة إلغاء فحص مكتمل']
        );

        $cancelResponse->assertSessionHas('error');

        $medReq->refresh();
        $this->assertEquals('completed', $medReq->status);
    }
}
