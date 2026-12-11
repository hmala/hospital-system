<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InventoryReceivedReportTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_reports_hub_and_received_reports_work_for_all_and_single_supplier(): void
    {
        $user = $this->createAdminUser();
        $supA = Supplier::create(['name' => 'شركة دجلة']);
        $supB = Supplier::create(['name' => 'مكتب الفرات']);

        $prodA = Product::create(['name' => 'باراسيتامول', 'code' => 'PARA-500', 'unit' => 'شريط']);
        $prodB = Product::create(['name' => 'قطن طبي', 'code' => 'COT-100', 'unit' => 'لفة']);

        $today = now()->format('Y-m-d');

        $purchaseA = Purchase::create([
            'supplier_id' => $supA->id,
            'invoice_number' => 'INV-1001',
            'total_amount' => 15000,
            'received_at' => now(),
            'user_id' => $user->id,
        ]);

        PurchaseItem::create([
            'purchase_id' => $purchaseA->id,
            'product_id' => $prodA->id,
            'qty' => 10,
            'unit_cost' => 1500,
            'subtotal' => 15000,
        ]);

        $purchaseB = Purchase::create([
            'supplier_id' => $supB->id,
            'invoice_number' => 'INV-2002',
            'total_amount' => 8000,
            'received_at' => now(),
            'user_id' => $user->id,
        ]);

        PurchaseItem::create([
            'purchase_id' => $purchaseB->id,
            'product_id' => $prodB->id,
            'qty' => 4,
            'unit_cost' => 2000,
            'subtotal' => 8000,
        ]);

        // Reports Hub
        $this->actingAs($user)
            ->get(route('inventory.reports.index'))
            ->assertOk()
            ->assertSee('بوابة تقارير المخزن الرئيسي والمجهزين');

        // Mode 1: all_suppliers
        $this->actingAs($user)
            ->get(route('inventory.reports.received', [
                'mode' => 'all_suppliers',
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('شركة دجلة')
            ->assertSee('مكتب الفرات')
            ->assertSee('INV-1001')
            ->assertSee('INV-2002');

        // Mode 2: single_supplier (print check avoids dropdown options)
        $this->actingAs($user)
            ->get(route('inventory.reports.received.print', [
                'mode' => 'single_supplier',
                'supplier_id' => $supA->id,
                'from_date' => $today,
                'to_date' => $today,
            ]))
            ->assertOk()
            ->assertSee('شركة دجلة')
            ->assertSee('باراسيتامول')
            ->assertSee('15,000')
            ->assertDontSee('قطن طبي');
    }
}
