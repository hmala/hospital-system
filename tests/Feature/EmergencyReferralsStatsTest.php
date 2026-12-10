<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Emergency;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\HospitalSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmergencyReferralsStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_emergency_referrals_stats_counts_surgery_and_admission_by_doctor(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(HospitalSeeder::class);
        $this->seed(DepartmentSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $dept = Department::first();

        $doc1User = User::factory()->create(['name' => 'د. طارق الطوارئ']);
        $doc1 = Doctor::create([
            'user_id' => $doc1User->id,
            'department_id' => $dept?->id ?? 1,
            'phone' => '07701111111',
            'specialization' => 'طوارئ',
            'qualification' => 'MBBS',
            'license_number' => 'EMG-001',
            'type' => 'emergency',
            'is_active' => true,
        ]);

        $doc2User = User::factory()->create(['name' => 'د. سارة المناوبة']);
        $doc2 = Doctor::create([
            'user_id' => $doc2User->id,
            'department_id' => $dept?->id ?? 1,
            'phone' => '07702222222',
            'specialization' => 'طوارئ',
            'qualification' => 'MBBS',
            'license_number' => 'EMG-002',
            'type' => 'emergency',
            'is_active' => true,
        ]);

        $p1User = User::factory()->create(['name' => 'مريض محول عمليات']);
        $p1 = Patient::create(['user_id' => $p1User->id]);

        $p2User = User::factory()->create(['name' => 'مريض محول رقود']);
        $p2 = Patient::create(['user_id' => $p2User->id]);

        $p3User = User::factory()->create(['name' => 'مريض عادي']);
        $p3 = Patient::create(['user_id' => $p3User->id]);

        Emergency::create([
            'patient_id' => $p1->id,
            'doctor_id' => $doc1->id,
            'priority' => 'urgent',
            'status' => 'transferred',
            'emergency_type' => 'surgical',
            'symptoms' => 'ألم بطن حاد',
            'admission_time' => now(),
            'requires_surgery' => true,
            'requires_admission' => false,
        ]);

        Emergency::create([
            'patient_id' => $p2->id,
            'doctor_id' => $doc2->id,
            'priority' => 'urgent',
            'status' => 'transferred',
            'emergency_type' => 'medical',
            'symptoms' => 'ضيق تنفس',
            'admission_time' => now(),
            'requires_surgery' => false,
            'requires_admission' => true,
        ]);

        Emergency::create([
            'patient_id' => $p3->id,
            'doctor_id' => $doc1->id,
            'priority' => 'non_urgent',
            'status' => 'discharged',
            'emergency_type' => 'medical',
            'symptoms' => 'صداع',
            'admission_time' => now(),
            'requires_surgery' => false,
            'requires_admission' => false,
        ]);

        $resp = $this->actingAs($admin)->get(route('accountant.emergency.referrals-stats', [
            'from_date' => now()->toDateString(),
            'to_date' => now()->toDateString(),
        ]));

        $resp->assertOk();
        $resp->assertSee('إحصائية تحويلات الطوارئ للعمليات والرقود');
        $resp->assertSee('د. طارق الطوارئ');
        $resp->assertSee('د. سارة المناوبة');
        $resp->assertSee('مريض محول عمليات');
        $resp->assertSee('مريض محول رقود');
        $resp->assertDontSee('مريض عادي');

        $this->assertSame(3, $resp->viewData('totalEmergencyCases'));
        $this->assertSame(1, $resp->viewData('totalSurgeryReferrals'));
        $this->assertSame(1, $resp->viewData('totalAdmissionReferrals'));
        $this->assertSame(2, $resp->viewData('totalReferredCases'));

        $printResp = $this->actingAs($admin)->get(route('accountant.emergency.referrals-stats', [
            'from_date' => now()->toDateString(),
            'to_date' => now()->toDateString(),
            'print' => 1,
        ]));

        $printResp->assertOk();
        $printResp->assertSee('معاينة الطباعة الرسمية');
        $printResp->assertSee('د. طارق الطوارئ');
        $printResp->assertSee('مريض محول عمليات');
    }
}
