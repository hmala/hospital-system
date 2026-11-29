<?php

namespace Tests\Feature;

use App\Models\Emergency;
use App\Models\EmergencyLabRequest;
use App\Models\EmergencyRadiologyRequest;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\RadiologyRequest;
use App\Models\RadiologyType;
use App\Models\Request as VisitLabRequest;
use App\Models\Surgery;
use App\Models\SurgeryDocument;
use App\Models\SurgeryLabTest;
use App\Models\SurgeryRadiologyTest;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InquiryPatientHistoryUnifiedTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $patientUser = User::factory()->create([
            'name' => 'زهراء محمد علي',
            'phone' => '07700000000',
        ]);

        $this->patient = Patient::create([
            'user_id' => $patientUser->id,
            'national_id' => '1234567890',
        ]);
    }

    public function test_patient_history_aggregates_all_labs_radiology_and_documents(): void
    {
        // 1. مستندات
        PatientDocument::create([
            'patient_id' => $this->patient->id,
            'title' => 'بطاقة الهوية الوطنية',
            'category' => 'national_id',
            'file_path' => 'documents/id.jpg',
            'file_type' => 'image/jpeg',
            'file_size' => 1024,
            'uploaded_by' => $this->admin->id,
        ]);

        $hospital = \App\Models\Hospital::create([
            'name' => 'مستشفى الفيحاء',
            'address' => 'بغداد',
            'phone' => '07700000000',
            'email' => 'hospital@example.com',
            'owner_name' => 'إدارة المستشفى',
            'license_number' => 'LIC-TEST-01',
        ]);

        $department = \App\Models\Department::create([
            'hospital_id' => $hospital->id,
            'name' => 'قسم الجراحة العامة',
            'type' => 'other',
            'room_number' => 'SUR-1',
            'consultation_fee' => 0,
            'is_active' => true,
        ]);

        $surgery = Surgery::create([
            'patient_id' => $this->patient->id,
            'department_id' => $department->id,
            'doctor_id' => null,
            'surgery_type' => 'عملية جراحية تجريبية',
            'status' => 'completed',
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00:00',
            'cost' => 50000,
        ]);

        SurgeryDocument::create([
            'surgery_id' => $surgery->id,
            'patient_id' => $this->patient->id,
            'title' => 'استمارة موافقة التخدير',
            'document_type_name' => 'موافقة تخدير',
            'file_path' => 'surgery_docs/consent.pdf',
            'file_name' => 'consent.pdf',
            'file_type' => 'application/pdf',
            'file_size' => 2048,
            'uploaded_by' => $this->admin->id,
        ]);

        // 2. تحاليل من زيارة + عملية + طوارئ
        $visit = Visit::create([
            'patient_id' => $this->patient->id,
            'department_id' => $department->id,
            'visit_type' => 'consultation',
            'chief_complaint' => 'فحص روتيني دوري',
            'visit_date' => now()->toDateString(),
            'visit_time' => '10:00:00',
            'status' => 'completed',
        ]);

        VisitLabRequest::create([
            'visit_id' => $visit->id,
            'type' => 'lab',
            'description' => 'CBC فحص الدم الشامل',
            'status' => 'completed',
            'result' => 'Hemoglobin: 13.5',
        ]);

        $labTest = LabTest::create([
            'name' => 'Blood Sugar سكر الدم',
            'code' => 'BS01',
            'price' => 5000,
            'main_category' => 'كيمياء سريرية',
            'is_active' => true,
        ]);

        SurgeryLabTest::create([
            'surgery_id' => $surgery->id,
            'lab_test_id' => $labTest->id,
            'status' => 'completed',
            'result' => 'Sugar: 110 mg/dL',
        ]);

        $emergency = Emergency::create([
            'patient_id' => $this->patient->id,
            'emergency_type' => 'general',
            'priority' => 'urgent',
            'status' => 'completed',
            'symptoms' => 'ألم حاد في البطن',
            'admission_time' => now(),
        ]);

        $emergencyLab = EmergencyLabRequest::create([
            'emergency_id' => $emergency->id,
            'patient_id' => $this->patient->id,
            'status' => 'completed',
        ]);
        $emergencyLab->labTests()->attach($labTest->id, [
            'result' => 'Normal Sugar in ER',
        ]);

        // 3. أشعة من زيارة + عملية + طوارئ
        $doctorUser = User::factory()->create();
        $doctor = \App\Models\Doctor::create([
            'user_id' => $doctorUser->id,
            'department_id' => $department->id,
            'phone' => '07701234567',
            'specialization' => 'أشعة',
            'qualification' => 'Board',
            'license_number' => 'DOC-RAD-01',
            'is_active' => true,
        ]);

        $radType = RadiologyType::create([
            'name' => 'أشعة الصدر X-Ray Chest',
            'code' => 'XR01',
            'base_price' => 10000,
            'main_category' => 'الأشعة السينية',
            'is_active' => true,
        ]);

        RadiologyRequest::create([
            'patient_id' => $this->patient->id,
            'doctor_id' => $doctor->id,
            'radiology_type_id' => $radType->id,
            'clinical_indication' => 'فحص روتيني للصدر',
            'requested_date' => now(),
            'status' => 'completed',
        ]);

        SurgeryRadiologyTest::create([
            'surgery_id' => $surgery->id,
            'radiology_type_id' => $radType->id,
            'status' => 'completed',
            'result' => 'Chest is clear post-op',
        ]);

        $emergencyRad = EmergencyRadiologyRequest::create([
            'emergency_id' => $emergency->id,
            'patient_id' => $this->patient->id,
            'status' => 'completed',
        ]);
        $emergencyRad->radiologyTypes()->attach($radType->id, [
            'result' => 'No fractures found',
        ]);

        // تنفيذ الطلب
        $response = $this->actingAs($this->admin)->get(route('inquiry.patients.history', $this->patient->id));

        $response->assertStatus(200);

        // التحقق من تجميع المستندات
        $response->assertSee('بطاقة الهوية الوطنية');
        $response->assertSee('استمارة موافقة التخدير');
        $response->assertSee('الأرشيف الطبي الرقمي');

        // التحقق من التحاليل
        $response->assertSee('CBC فحص الدم الشامل');
        $response->assertSee('Sugar: 110 mg/dL');
        $response->assertSee('Normal Sugar in ER');

        // التحقق من الأشعة
        $response->assertSee('أشعة الصدر X-Ray Chest');
        $response->assertSee('Chest is clear post-op');
        $response->assertSee('No fractures found');

        // التحقق من وجود عناصر المعاينة المباشرة
        $response->assertSee('mediaPreviewModal');
        $response->assertSee('previewMediaModal');
    }
}
