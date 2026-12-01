<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class InventoryOpeningBalanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Location $mainLocation;

    protected Location $subLocation;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'manage inventory', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view inventory', 'guard_name' => 'web']);

        $this->user = User::factory()->create();
        $this->user->givePermissionTo(['manage inventory', 'view inventory']);

        $this->mainLocation = Location::create([
            'name' => 'المخزن الرئيسي',
            'type' => 'main',
            'code' => Location::CODE_MAIN_WAREHOUSE,
        ]);

        $this->subLocation = Location::create([
            'name' => 'مخزن العمليات',
            'type' => 'sub',
        ]);
    }

    public function test_user_can_view_opening_balance_index_and_create_pages()
    {
        $product = Product::create([
            'name' => 'فولي تو وي حجم 16',
            'code' => 'FOL-16',
            'unit' => 'قطعة',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $this->mainLocation->id,
            'is_opening_balance' => true,
            'internal_barcode' => 'FOL-16-OB1-L001',
            'cost_price' => 1500,
            'initial_qty' => 50,
            'current_qty' => 50,
            'received_at' => now(),
        ]);

        $responseIndex = $this->actingAs($this->user)->get(route('inventory.opening-balance.index'));
        $responseIndex->assertStatus(200);
        $responseIndex->assertSee('إدارة الرصيد الافتتاحي للمخزون');
        $responseIndex->assertSee('فولي تو وي حجم 16');

        $responseCreate = $this->actingAs($this->user)->get(route('inventory.opening-balance.create'));
        $responseCreate->assertStatus(200);
        $responseCreate->assertSee('إضافة رصيد افتتاحي للمخزون');
    }

    public function test_can_store_opening_balance_batches_and_movements()
    {
        $product = Product::create([
            'name' => 'كانولا زرقاء 22G',
            'code' => 'CAN-22',
            'unit' => 'قطعة',
            'is_perishable' => false,
        ]);

        $postData = [
            'location_id' => $this->mainLocation->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 100,
                    'cost_price' => 350,
                    'expiry_date' => '2028-12-31',
                    'manufacturer_lot_number' => 'LOT-CAN-99',
                    'supplier_barcode' => 'SUP-CAN-888',
                ],
            ],
        ];

        $response = $this->actingAs($this->user)->post(route('inventory.opening-balance.store'), $postData);
        $response->assertRedirect(route('inventory.opening-balance.index', ['location_id' => $this->mainLocation->id]));

        $batch = StockBatch::where('product_id', $product->id)->where('is_opening_balance', true)->first();
        $this->assertNotNull($batch);
        $this->assertEquals(100, $batch->initial_qty);
        $this->assertEquals(100, $batch->current_qty);
        $this->assertEquals(350, $batch->cost_price);
        $this->assertEquals('LOT-CAN-99', $batch->manufacturer_lot_number);
        $this->assertNull($batch->purchase_item_id);

        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id,
            'type' => 'opening_balance',
            'quantity' => 100,
            'from_location_id' => $this->mainLocation->id,
            'to_location_id' => $this->mainLocation->id,
        ]);
    }

    public function test_can_update_opening_balance_batch_and_movement()
    {
        $product = Product::create([
            'name' => 'سرنجة 5cc',
            'code' => 'SYR-5',
            'unit' => 'باكيت',
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $this->mainLocation->id,
            'is_opening_balance' => true,
            'internal_barcode' => 'SYR-5-OB1-L001',
            'cost_price' => 1000,
            'initial_qty' => 50,
            'current_qty' => 50,
            'received_at' => now(),
        ]);

        StockMovement::create([
            'batch_id' => $batch->id,
            'from_location_id' => $this->mainLocation->id,
            'to_location_id' => $this->mainLocation->id,
            'quantity' => 50,
            'type' => 'opening_balance',
            'user_id' => $this->user->id,
        ]);

        // Update to 70 (+20)
        $response = $this->actingAs($this->user)->put(route('inventory.opening-balance.update', $batch), [
            'qty' => 70,
            'cost_price' => 1200,
            'expiry_date' => '2029-01-01',
        ]);

        $response->assertRedirect(route('inventory.opening-balance.index', ['location_id' => $this->mainLocation->id]));

        $batch->refresh();
        $this->assertEquals(70, $batch->initial_qty);
        $this->assertEquals(70, $batch->current_qty);
        $this->assertEquals(1200, $batch->cost_price);

        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id,
            'type' => 'opening_balance',
            'quantity' => 70,
        ]);

        // Direct update via current_qty on shelf: set remaining to 30 (with 0 transferred, initial becomes 30)
        $responseCurrent = $this->actingAs($this->user)->put(route('inventory.opening-balance.update', $batch), [
            'current_qty' => 30,
            'cost_price' => 1200,
        ]);
        $responseCurrent->assertRedirect(route('inventory.opening-balance.index', ['location_id' => $this->mainLocation->id]));

        $batch->refresh();
        $this->assertEquals(30, $batch->current_qty);
        $this->assertEquals(30, $batch->initial_qty);
    }

    public function test_cannot_reduce_opening_balance_below_transferred_or_consumed_quantity()
    {
        $product = Product::create([
            'name' => 'شاش معقم',
            'code' => 'GAU-01',
            'unit' => 'باكيت',
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $this->mainLocation->id,
            'is_opening_balance' => true,
            'internal_barcode' => 'GAU-01-OB1-L001',
            'cost_price' => 2000,
            'initial_qty' => 50,
            'current_qty' => 30, // 20 pieces transferred to floor!
            'received_at' => now(),
        ]);

        // Trying to reduce initial qty to 10 (less than 20 committed)
        $response = $this->actingAs($this->user)->put(route('inventory.opening-balance.update', $batch), [
            'qty' => 10,
            'cost_price' => 2000,
        ]);

        $response->assertSessionHasErrors('error');
        $batch->refresh();
        $this->assertEquals(50, $batch->initial_qty);
        $this->assertEquals(30, $batch->current_qty);
    }

    public function test_can_delete_unconsumed_batch_and_cannot_delete_consumed_batch()
    {
        $product = Product::create([
            'name' => 'مادة اختبار',
            'code' => 'TST-01',
            'unit' => 'قطعة',
        ]);

        // Batch 1: Unconsumed
        $batch1 = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $this->mainLocation->id,
            'is_opening_balance' => true,
            'internal_barcode' => 'TST-01-OB1-L001',
            'cost_price' => 500,
            'initial_qty' => 20,
            'current_qty' => 20,
            'received_at' => now(),
        ]);

        StockMovement::create([
            'batch_id' => $batch1->id,
            'from_location_id' => $this->mainLocation->id,
            'to_location_id' => $this->mainLocation->id,
            'quantity' => 20,
            'type' => 'opening_balance',
            'user_id' => $this->user->id,
        ]);

        $resDelete1 = $this->actingAs($this->user)->delete(route('inventory.opening-balance.destroy', $batch1));
        $resDelete1->assertSessionHas('success');
        $this->assertDatabaseMissing('stock_batches', ['id' => $batch1->id]);

        // Batch 2: Consumed/Transferred partially
        $batch2 = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $this->mainLocation->id,
            'is_opening_balance' => true,
            'internal_barcode' => 'TST-01-OB1-L002',
            'cost_price' => 500,
            'initial_qty' => 20,
            'current_qty' => 15,
            'received_at' => now(),
        ]);

        $resDelete2 = $this->actingAs($this->user)->delete(route('inventory.opening-balance.destroy', $batch2));
        $resDelete2->assertSessionHas('error');
        $this->assertDatabaseHas('stock_batches', ['id' => $batch2->id]);
    }

    public function test_migrate_legacy_purchase_converts_batches_to_opening_balance()
    {
        $supplier = Supplier::create(['name' => 'مورد تأسيسي']);
        $purchase = Purchase::create([
            'supplier_id' => $supplier->id,
            'invoice_number' => '0',
            'total_amount' => 50000,
            'received_at' => now(),
            'user_id' => $this->user->id,
        ]);

        $product = Product::create([
            'name' => 'فولي سليكون تو وي 18',
            'code' => 'FOL-SIL-18',
            'unit' => 'قطعة',
        ]);

        $item = PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'qty' => 53,
            'unit_cost' => 1000,
            'subtotal' => 53000,
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'purchase_item_id' => $item->id,
            'location_id' => $this->mainLocation->id,
            'is_opening_balance' => false,
            'internal_barcode' => 'FOL-SIL-18-P1-L01',
            'cost_price' => 1000,
            'initial_qty' => 53,
            'current_qty' => 34,
            'received_at' => now(),
        ]);

        StockMovement::create([
            'batch_id' => $batch->id,
            'from_location_id' => $this->mainLocation->id,
            'to_location_id' => $this->mainLocation->id,
            'quantity' => 53,
            'type' => 'purchase',
            'user_id' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)->post(route('inventory.opening-balance.migrate', $purchase));
        $response->assertRedirect(route('inventory.opening-balance.index'));
        $response->assertSessionHas('success');

        $batch->refresh();
        $this->assertTrue($batch->is_opening_balance);

        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id,
            'type' => 'opening_balance',
        ]);
    }
}
