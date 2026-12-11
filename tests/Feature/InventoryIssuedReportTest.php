<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\StockTransferRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InventoryIssuedReportTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_issued_report_supports_all_three_modes_and_print(): void
    {
        $user = $this->createAdminUser();
        $main = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main']);
        $deptA = Location::create(['name' => 'مخزن العمليات', 'type' => 'department']);
        $deptB = Location::create(['name' => 'مخزن الطوارئ', 'type' => 'department']);

        $prod1 = Product::create(['name' => 'سيرنج 5مل', 'code' => 'SYR-5', 'unit' => 'قطعة']);
        $prod2 = Product::create(['name' => 'كانولا 20', 'code' => 'CAN-20', 'unit' => 'قطعة']);

        $batch1 = StockBatch::create([
            'product_id' => $prod1->id,
            'location_id' => $deptA->id,
            'internal_barcode' => 'BAR-ISS-1',
            'cost_price' => 500,
            'initial_qty' => 10,
            'current_qty' => 10,
            'received_at' => now(),
        ]);

        $batch2 = StockBatch::create([
            'product_id' => $prod2->id,
            'location_id' => $deptB->id,
            'internal_barcode' => 'BAR-ISS-2',
            'cost_price' => 1200,
            'initial_qty' => 4,
            'current_qty' => 4,
            'received_at' => now(),
        ]);

        StockMovement::create([
            'batch_id' => $batch1->id,
            'from_location_id' => $main->id,
            'to_location_id' => $deptA->id,
            'quantity' => 10,
            'type' => 'transfer',
            'user_id' => $user->id,
        ]);

        StockMovement::create([
            'batch_id' => $batch2->id,
            'from_location_id' => $main->id,
            'to_location_id' => $deptB->id,
            'quantity' => 4,
            'type' => 'transfer',
            'user_id' => $user->id,
        ]);

        $today = now()->format('Y-m-d');

        // 1. by_departments
        $this->actingAs($user)
            ->get(route('inventory.reports.issued', [
                'mode' => 'by_departments',
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('مخزن العمليات')
            ->assertSee('مخزن الطوارئ')
            ->assertSee('سيرنج 5مل')
            ->assertSee('كانولا 20');

        // 2. single_department (interactive + print)
        $this->actingAs($user)
            ->get(route('inventory.reports.issued', [
                'mode' => 'single_department',
                'to_location_id' => $deptA->id,
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('سيرنج 5مل');

        $this->actingAs($user)
            ->get(route('inventory.reports.issued.print', [
                'mode' => 'single_department',
                'to_location_id' => $deptA->id,
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('سيرنج 5مل')
            ->assertDontSee('كانولا 20');

        // 3. single_product (interactive + print)
        $this->actingAs($user)
            ->get(route('inventory.reports.issued', [
                'mode' => 'single_product',
                'product_id' => $prod2->id,
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('مخزن الطوارئ');

        $this->actingAs($user)
            ->get(route('inventory.reports.issued.print', [
                'mode' => 'single_product',
                'product_id' => $prod2->id,
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('مخزن الطوارئ')
            ->assertDontSee('مخزن العمليات');

        // Print A4
        $this->actingAs($user)
            ->get(route('inventory.reports.issued.print', [
                'mode' => 'by_departments',
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('تقرير المواد المصروفة من المخزن الرئيسي');
    }

    public function test_issued_report_filters_by_receipt_status(): void
    {
        $user = $this->createAdminUser();
        $main = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main']);
        $deptA = Location::create(['name' => 'مخزن الرقود', 'type' => 'department']);
        $prod = Product::create(['name' => 'شاش معقم', 'code' => 'GAU-10', 'unit' => 'ربطة']);

        StockBatch::create([
            'product_id' => $prod->id,
            'location_id' => $deptA->id,
            'internal_barcode' => 'BAR-REC-1',
            'cost_price' => 300,
            'initial_qty' => 20,
            'current_qty' => 20,
            'received_at' => now(),
        ]);

        StockTransferRequest::create([
            'from_location_id' => $main->id,
            'to_location_id' => $deptA->id,
            'requested_by' => $user->id,
            'approved_by' => $user->id,
            'received_by' => $user->id,
            'items' => [['product_id' => $prod->id, 'qty' => 7, 'approved_qty' => 7]],
            'status' => 'completed',
            'approved_at' => now(),
            'received_at' => now(),
        ]);

        StockTransferRequest::create([
            'from_location_id' => $main->id,
            'to_location_id' => $deptA->id,
            'requested_by' => $user->id,
            'approved_by' => $user->id,
            'items' => [['product_id' => $prod->id, 'qty' => 3, 'approved_qty' => 3]],
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $today = now()->format('Y-m-d');

        $this->actingAs($user)
            ->get(route('inventory.reports.issued', [
                'mode' => 'single_department',
                'to_location_id' => $deptA->id,
                'receipt_status' => 'received',
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('شاش معقم')
            ->assertSee('2,100');

        $this->actingAs($user)
            ->get(route('inventory.reports.issued', [
                'mode' => 'single_department',
                'to_location_id' => $deptA->id,
                'receipt_status' => 'pending_receipt',
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('شاش معقم')
            ->assertSee('900');
    }
}
