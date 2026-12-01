<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\StockTransferRequest;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PurchaseDisplacedBatchAndReturnFixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'nurse', 'guard_name' => 'web']);
    }

    public function test_repair_command_restores_displaced_root_batch_surplus_to_main_warehouse(): void
    {
        $main = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main', 'code' => Location::CODE_MAIN_WAREHOUSE]);
        $ward4 = Location::create(['name' => 'ردهة الطابق الرابع', 'type' => 'sub']);
        $user = User::factory()->create();
        $supplier = Supplier::create(['name' => 'مورد تجريبي']);
        $product = Product::create(['name' => 'فولي سليكون 16', 'code' => 'FOL-16', 'unit' => 'قطعة']);

        $purchase = Purchase::create([
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-REP-01',
            'total_amount' => 25000,
            'received_at' => now(),
            'user_id' => $user->id,
        ]);

        $purchaseItem = $purchase->items()->create([
            'product_id' => $product->id,
            'qty' => 250,
            'unit_cost' => 100,
            'subtotal' => 25000,
        ]);

        $displacedRoot = StockBatch::create([
            'product_id' => $product->id,
            'purchase_item_id' => $purchaseItem->id,
            'location_id' => $ward4->id,
            'internal_barcode' => 'PRD-FOL-16-01',
            'cost_price' => 100,
            'initial_qty' => 250,
            'current_qty' => 226,
            'received_at' => now(),
            'original_received_at' => now()->subDays(5),
        ]);

        StockMovement::create([
            'batch_id' => $displacedRoot->id,
            'from_location_id' => $main->id,
            'to_location_id' => $main->id,
            'quantity' => 250,
            'type' => 'purchase',
            'user_id' => $user->id,
        ]);

        $transferMove = StockMovement::create([
            'batch_id' => $displacedRoot->id,
            'from_location_id' => $main->id,
            'to_location_id' => $ward4->id,
            'quantity' => 20,
            'type' => 'transfer',
            'user_id' => $user->id,
        ]);

        $this->artisan('inventory:repair-displaced-root-batches')
            ->assertExitCode(0);

        $displacedRoot->refresh();
        $this->assertEquals($main->id, $displacedRoot->location_id);
        $this->assertEquals(206, $displacedRoot->current_qty);

        $childBatch = StockBatch::where('parent_batch_id', $displacedRoot->id)->first();
        $this->assertNotNull($childBatch);
        $this->assertEquals($ward4->id, $childBatch->location_id);
        $this->assertEquals(20, $childBatch->initial_qty);
        $this->assertEquals(20, $childBatch->current_qty);

        $this->assertEquals($childBatch->id, $transferMove->fresh()->batch_id);
    }

    public function test_purchase_update_syncs_multiple_batches_and_destroy_rolls_back_when_child_batches_exist(): void
    {
        $main = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main', 'code' => Location::CODE_MAIN_WAREHOUSE]);
        $ward = Location::create(['name' => 'ردهة الطابق الثاني', 'type' => 'sub']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $supplier = Supplier::create(['name' => 'مورد']);
        $prodFree = Product::create(['name' => 'مادة حرة', 'code' => 'FREE-1', 'unit' => 'قطعة', 'is_perishable' => false]);
        $prodMoved = Product::create(['name' => 'مادة منقولة', 'code' => 'MOV-1', 'unit' => 'قطعة', 'is_perishable' => false]);

        $purchase = Purchase::create([
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-LOCK-01',
            'total_amount' => 3000,
            'received_at' => now(),
            'user_id' => $admin->id,
        ]);

        $itemFree = $purchase->items()->create([
            'product_id' => $prodFree->id,
            'qty' => 10,
            'unit_cost' => 100,
            'subtotal' => 1000,
        ]);
        $batchFree = StockBatch::create([
            'product_id' => $prodFree->id,
            'purchase_item_id' => $itemFree->id,
            'location_id' => $main->id,
            'internal_barcode' => 'B-FREE-1',
            'cost_price' => 100,
            'initial_qty' => 10,
            'current_qty' => 10,
            'received_at' => now(),
        ]);
        StockMovement::create([
            'batch_id' => $batchFree->id,
            'from_location_id' => $main->id,
            'to_location_id' => $main->id,
            'quantity' => 10,
            'type' => 'purchase',
            'user_id' => $admin->id,
        ]);

        $itemMoved = $purchase->items()->create([
            'product_id' => $prodMoved->id,
            'qty' => 20,
            'unit_cost' => 100,
            'subtotal' => 2000,
        ]);
        $parentBatch = StockBatch::create([
            'product_id' => $prodMoved->id,
            'purchase_item_id' => $itemMoved->id,
            'location_id' => $main->id,
            'internal_barcode' => 'B-MOV-PARENT',
            'cost_price' => 100,
            'initial_qty' => 20,
            'current_qty' => 0,
            'received_at' => now(),
        ]);
        StockMovement::create([
            'batch_id' => $parentBatch->id,
            'from_location_id' => $main->id,
            'to_location_id' => $main->id,
            'quantity' => 20,
            'type' => 'purchase',
            'user_id' => $admin->id,
        ]);
        $childBatch = StockBatch::create([
            'product_id' => $prodMoved->id,
            'purchase_item_id' => $itemMoved->id,
            'parent_batch_id' => $parentBatch->id,
            'location_id' => $ward->id,
            'internal_barcode' => 'B-MOV-CHILD',
            'cost_price' => 100,
            'initial_qty' => 20,
            'current_qty' => 20,
            'received_at' => now(),
        ]);
        StockMovement::create([
            'batch_id' => $childBatch->id,
            'from_location_id' => $main->id,
            'to_location_id' => $ward->id,
            'quantity' => 20,
            'type' => 'transfer',
            'user_id' => $admin->id,
        ]);

        // 1. Destroy must fail atomically without deleting itemFree
        $destroyRes = $this->actingAs($admin)->delete(route('purchases.destroy', $purchase));
        $destroyRes->assertSessionHas('error');
        $this->assertDatabaseHas('purchases', ['id' => $purchase->id]);
        $this->assertDatabaseHas('purchase_items', ['id' => $itemFree->id]);
        $this->assertDatabaseHas('stock_batches', ['id' => $batchFree->id]);

        // 2. Update itemMoved qty +5 and cost_price 150 adds +5 to main and syncs cost across child batch
        $updateRes = $this->actingAs($admin)->put(route('purchases.update', $purchase), [
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-LOCK-01',
            'items' => [
                [
                    'item_id' => $itemFree->id,
                    'product_id' => $prodFree->id,
                    'qty' => 10,
                    'cost_price' => 100,
                ],
                [
                    'item_id' => $itemMoved->id,
                    'product_id' => $prodMoved->id,
                    'qty' => 25,
                    'cost_price' => 150,
                ],
            ],
        ]);
        $updateRes->assertSessionHasNoErrors();

        $this->assertEquals(5, $parentBatch->fresh()->current_qty);
        $this->assertEquals(150, (float) $parentBatch->fresh()->cost_price);
        $this->assertEquals(150, (float) $childBatch->fresh()->cost_price);
    }

    public function test_return_create_defaults_to_non_empty_sub_location_and_enforces_duplicate_batch_and_receipt_rules(): void
    {
        $main = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main', 'code' => Location::CODE_MAIN_WAREHOUSE]);
        $emptySub = Location::create(['name' => 'الاحصاء', 'type' => 'sub']);
        $orStore = Location::create(['name' => 'مخزن العمليات', 'type' => 'sub']);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $nurse = User::factory()->create(['location_id' => $orStore->id]);
        $nurse->assignRole('nurse');

        $product = Product::create(['name' => 'سلك جراحي', 'code' => 'SILK-5', 'unit' => 'خيط']);
        $mainParent = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $main->id,
            'internal_barcode' => 'MAIN-SILK-1',
            'cost_price' => 500,
            'initial_qty' => 10,
            'current_qty' => 2,
            'received_at' => now(),
        ]);
        $orBatch = StockBatch::create([
            'product_id' => $product->id,
            'parent_batch_id' => $mainParent->id,
            'location_id' => $orStore->id,
            'internal_barcode' => 'OR-SILK-1',
            'cost_price' => 500,
            'initial_qty' => 8,
            'current_qty' => 8,
            'received_at' => now(),
        ]);

        // 1. Admin opening /stock-transfers/returns/create defaults to non-empty sub-location ($orStore), not empty $emptySub
        $createRes = $this->actingAs($admin)->get(route('stock-transfers.returns.create'));
        $createRes->assertStatus(200);
        $this->assertEquals($orStore->id, $createRes->viewData('selectedFromLocation')->id);

        // 2. Duplicate rows sharing same batch_id exceeding current_qty (5 + 5 = 10 > 8) must fail
        $dupRes = $this->actingAs($nurse)->post(route('stock-transfers.returns.store'), [
            'from_location_id' => $orStore->id,
            'to_location_id' => $main->id,
            'items' => [
                ['product_id' => $product->id, 'batch_id' => $orBatch->id, 'qty' => 5, 'reason' => 'فائض'],
                ['product_id' => $product->id, 'batch_id' => $orBatch->id, 'qty' => 5, 'reason' => 'فائض'],
            ],
        ]);
        $dupRes->assertSessionHasErrors(['qty']);
        $this->assertEquals(0, StockTransferRequest::count());

        // 3. Valid full return of 8 keeps floor batch at $orStore with qty 0 and restores qty to $mainParent
        $validRes = $this->actingAs($nurse)->post(route('stock-transfers.returns.store'), [
            'from_location_id' => $orStore->id,
            'to_location_id' => $main->id,
            'items' => [
                ['product_id' => $product->id, 'batch_id' => $orBatch->id, 'qty' => 8, 'reason' => 'فائض'],
            ],
        ]);
        $validRes->assertSessionHasNoErrors();
        $returnReq = StockTransferRequest::firstOrFail();

        $approveRes = $this->actingAs($admin)->post(route('stock-transfers.requests.approve', $returnReq));
        $approveRes->assertSessionHasNoErrors();

        $orBatch->refresh();
        $mainParent->refresh();
        $this->assertEquals($orStore->id, $orBatch->location_id);
        $this->assertEquals(0, $orBatch->current_qty);
        $this->assertEquals(10, $mainParent->current_qty);

        // 4. Floor nurse requester cannot confirm receipt on return to Main Warehouse
        $nurseReceiveRes = $this->actingAs($nurse)->post(route('stock-transfers.requests.receive', $returnReq));
        $nurseReceiveRes->assertStatus(403);

        // 5. Admin confirms receipt successfully
        $adminReceiveRes = $this->actingAs($admin)->post(route('stock-transfers.requests.receive', $returnReq));
        $adminReceiveRes->assertSessionHasNoErrors();
        $this->assertEquals('completed', $returnReq->fresh()->status);
    }
}
