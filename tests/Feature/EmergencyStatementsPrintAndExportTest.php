<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmergencyStatementsPrintAndExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view emergency statements', 'guard_name' => 'web']);

        $this->admin = User::factory()->create(['name' => 'مدير النظام']);
        $this->admin->assignRole('admin');
        $this->admin->givePermissionTo(['view emergency statements']);
    }

    public function test_emergency_statements_print_and_excel_export_work(): void
    {
        Payment::create([
            'cashier_id' => $this->admin->id,
            'receipt_number' => 'EMG-TEST-001',
            'amount' => 35000,
            'payment_method' => 'cash',
            'payment_type' => 'emergency',
            'paid_at' => now(),
        ]);

        $indexResp = $this->actingAs($this->admin)->get(route('cashier.emergency.statements'));
        $indexResp->assertStatus(200);
        $indexResp->assertSee(route('cashier.emergency.statements.print'), false);
        $indexResp->assertSee(route('cashier.emergency.statements.export'), false);

        $printResp = $this->actingAs($this->admin)->get(route('cashier.emergency.statements.print'));
        $printResp->assertStatus(200);
        $printResp->assertSee('35,000');
        $printResp->assertDontSee('EMG-TEST-001');

        $exportResp = $this->actingAs($this->admin)->get(route('cashier.emergency.statements.export'));
        $exportResp->assertStatus(200);
        $this->assertStringContainsString('emergency_statements_', (string) $exportResp->headers->get('content-disposition'));
    }
}
