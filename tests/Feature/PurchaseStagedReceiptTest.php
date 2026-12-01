<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PurchaseStagedReceiptTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Location $mainLocation;

    protected Supplier $supplier;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'manage inventory', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view purchases', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'create purchases', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'edit purchases', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'delete purchases', 'guard_name' => 'web']);

        $this->user = User::factory()->create();
        $this->user->givePermissionTo([
            'manage inventory',
            'view purchases',
            'create purchases',
            'edit purchases',
            'delete purchases',
        ]);

        $this->mainLocation = Location::create([
            'name' => 'المخزن الرئيسي',
            'type' => 'main',
            'code' => Location::CODE_MAIN_WAREHOUSE,
        ]);

        $this->supplier = Supplier::create(['name' => 'شركة الأدوية المتحدة']);
        $this->product = Product::create([
            'name' => 'ديكادرون 4mg',
            'code' => 'DEC-04',
            'unit' => 'أمبول',
            'is_perishable' => false,
        ]);
    }

    public function test_can_save_purchase_as_draft_without_creating_batches_until_received()
    {
        $postData = [
            'supplier_id' => $this->supplier->id,
            'invoice_number' => 'INV-DRAFT-101',
            'receive_now' => '0',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'qty' => 50,
                    'cost_price' => 500,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)->post(route('purchases.store'), $postData);
        $purchase = Purchase::where('invoice_number', 'INV-DRAFT-101')->first();

        $this->assertNotNull($purchase);
        $this->assertNull($purchase->received_at);
        $response->assertRedirect(route('purchases.show', $purchase));

        // Ensure NO StockBatch exists yet!
        $this->assertEquals(0, StockBatch::where('product_id', $this->product->id)->count());

        // View show page: must display receive button
        $responseShow = $this->actingAs($this->user)->get(route('purchases.show', $purchase));
        $responseShow->assertStatus(200);
        $responseShow->assertSee('إيداع المواد في المخزن الرئيسي الآن');
    }

    public function test_can_receive_pending_purchase_and_it_deposits_batches_into_main_warehouse()
    {
        $postData = [
            'supplier_id' => $this->supplier->id,
            'invoice_number' => 'INV-STAGE-202',
            'receive_now' => '0',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'qty' => 60,
                    'cost_price' => 750,
                ],
            ],
        ];

        $this->actingAs($this->user)->post(route('purchases.store'), $postData);
        $purchase = Purchase::where('invoice_number', 'INV-STAGE-202')->firstOrFail();
        $this->assertNull($purchase->received_at);

        // Click the receive button!
        $responseReceive = $this->actingAs($this->user)->post(route('purchases.receive', $purchase));
        $responseReceive->assertRedirect(route('purchases.show', $purchase));
        $responseReceive->assertSessionHas('success');

        $purchase->refresh();
        $this->assertNotNull($purchase->received_at);

        // Batches must now be created in the Main Warehouse!
        $batch = StockBatch::where('product_id', $this->product->id)->first();
        $this->assertNotNull($batch);
        $this->assertEquals($this->mainLocation->id, $batch->location_id);
        $this->assertEquals(60, $batch->initial_qty);
        $this->assertEquals(60, $batch->current_qty);
        $this->assertEquals(750, $batch->cost_price);

        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id,
            'type' => 'purchase',
            'quantity' => 60,
            'from_location_id' => $this->mainLocation->id,
            'to_location_id' => $this->mainLocation->id,
        ]);
    }

    public function test_can_edit_and_delete_pending_purchase_without_stock_movement_constraints()
    {
        $purchase = Purchase::create([
            'supplier_id' => $this->supplier->id,
            'invoice_number' => 'INV-PEND-303',
            'total_amount' => 10000,
            'received_at' => null,
            'user_id' => $this->user->id,
        ]);

        $item = $purchase->items()->create([
            'product_id' => $this->product->id,
            'qty' => 20,
            'unit_cost' => 500,
            'subtotal' => 10000,
        ]);

        // Edit pending purchase: change quantity to 35
        $responseUpdate = $this->actingAs($this->user)->put(route('purchases.update', $purchase), [
            'supplier_id' => $this->supplier->id,
            'invoice_number' => 'INV-PEND-303',
            'items' => [
                [
                    'item_id' => $item->id,
                    'product_id' => $this->product->id,
                    'qty' => 35,
                    'cost_price' => 500,
                ],
            ],
        ]);

        $responseUpdate->assertRedirect(route('purchases.show', $purchase));
        $item->refresh();
        $this->assertEquals(35, $item->qty);

        // Delete pending purchase cleanly
        $responseDelete = $this->actingAs($this->user)->delete(route('purchases.destroy', $purchase));
        $responseDelete->assertRedirect(route('purchases.index'));
        $this->assertDatabaseMissing('purchases', ['id' => $purchase->id]);
    }
}
