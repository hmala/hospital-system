<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockTransferRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MainWarehouseStockSyncInTransferRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['name' => 'manage inventory', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view stock transfers', 'guard_name' => 'web']);
    }

    public function test_show_request_syncs_available_stock_with_main_warehouse_and_shows_other_departments()
    {
        $mainLocation = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main']);
        $orStore = Location::create(['name' => 'مخزن صالة العمليات', 'type' => 'sub']);
        $floor4Store = Location::create(['name' => 'ردهة الطابق الرابع', 'type' => 'sub']);

        $manager = User::factory()->create(['name' => 'أمين المخزن الرئيسي']);
        $manager->givePermissionTo('manage inventory');

        $prodA = Product::create(['name' => 'شاش جراحي معقم', 'code' => 'GAU-01', 'unit' => 'باكيت']);
        $prodB = Product::create(['name' => 'سلك جراحي راوند', 'code' => 'SUT-02', 'unit' => 'درزن']);
        $prodC = Product::create(['name' => 'كانولا وردية 20G', 'code' => 'CAN-03', 'unit' => 'قطعة']);

        // 1. ProdA: 100 in Main Warehouse
        StockBatch::create([
            'product_id' => $prodA->id,
            'location_id' => $mainLocation->id,
            'internal_barcode' => 'BATCH-A-01',
            'cost_price' => 500,
            'initial_qty' => 100,
            'current_qty' => 100,
            'expiry_date' => now()->addYears(2),
            'received_at' => now(),
        ]);

        // 2. ProdB: 0 in Main Warehouse, but 50 in Floor 4 Store
        StockBatch::create([
            'product_id' => $prodB->id,
            'location_id' => $floor4Store->id,
            'internal_barcode' => 'BATCH-B-01',
            'cost_price' => 2000,
            'initial_qty' => 50,
            'current_qty' => 50,
            'expiry_date' => now()->addYears(2),
            'received_at' => now(),
        ]);

        // 3. ProdC: 30 in Main Warehouse (with null location_id which defaults to main warehouse)
        StockBatch::create([
            'product_id' => $prodC->id,
            'location_id' => null,
            'internal_barcode' => 'BATCH-C-01',
            'cost_price' => 300,
            'initial_qty' => 30,
            'current_qty' => 30,
            'expiry_date' => now()->addYears(2),
            'received_at' => now(),
        ]);

        // Create pending request from OR store requesting all 3 items
        $request = StockTransferRequest::create([
            'from_location_id' => $mainLocation->id,
            'to_location_id' => $orStore->id,
            'requested_by' => $manager->id,
            'status' => 'pending',
            'items' => [
                ['product_id' => (string) $prodA->id, 'qty' => 25, 'original_qty' => 25],
                ['product_id' => (string) $prodB->id, 'qty' => 10, 'original_qty' => 10],
                ['product_id' => (string) $prodC->id, 'qty' => 15, 'original_qty' => 15],
            ],
        ]);

        $response = $this->actingAs($manager)->get(route('stock-transfers.requests.show', $request));

        $response->assertStatus(200);
        $response->assertSee('المتوفر بالمخزن الرئيسي');
        $response->assertSee('شاش جراحي معقم');
        $response->assertSee('100'); // ProdA available in main
        $response->assertSee('30');  // ProdC available in main (including null location batch)
        $response->assertSee('+50 بأقسام أخرى'); // ProdB available in Floor 4
        $response->assertSee('غير متوفر بالمخزن الرئيسي'); // ProdB status
    }

    public function test_store_request_automatically_enforces_main_warehouse_as_source()
    {
        $mainLocation = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main']);
        $orStore = Location::create(['name' => 'مخزن صالة العمليات', 'type' => 'sub']);

        $manager = User::factory()->create(['name' => 'أمين المستودع']);
        $manager->givePermissionTo('manage inventory');

        $prod = Product::create(['name' => 'سرنجة 5cc', 'code' => 'SYR-05', 'unit' => 'قطعة']);

        StockBatch::create([
            'product_id' => $prod->id,
            'location_id' => $mainLocation->id,
            'internal_barcode' => 'BATCH-SYR-01',
            'cost_price' => 100,
            'initial_qty' => 200,
            'current_qty' => 200,
            'expiry_date' => now()->addYear(),
            'received_at' => now(),
        ]);

        // Post request without specifying from_location_id (department just selects to_location_id and items)
        $response = $this->actingAs($manager)->post(route('stock-transfers.requests.store'), [
            'to_location_id' => $orStore->id,
            'items' => [
                ['product_id' => $prod->id, 'qty' => 50],
            ],
        ]);

        $response->assertRedirect(route('stock-transfers.requests.index'));

        $request = StockTransferRequest::latest('id')->first();
        $this->assertNotNull($request);
        $this->assertEquals($mainLocation->id, $request->from_location_id);

        // View request and verify it reads 200 from main warehouse
        $showResponse = $this->actingAs($manager)->get(route('stock-transfers.requests.show', $request));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('200');
    }

    public function test_approve_request_deducts_accurately_from_main_warehouse_batches()
    {
        $mainLocation = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main']);
        $orStore = Location::create(['name' => 'مخزن صالة العمليات', 'type' => 'sub']);

        $manager = User::factory()->create(['name' => 'أمين المستودع']);
        $manager->givePermissionTo('manage inventory');

        $prod = Product::create(['name' => 'قفازات معقمة قياس 7.5', 'code' => 'GLV-75', 'unit' => 'زوج']);

        $batch = StockBatch::create([
            'product_id' => $prod->id,
            'location_id' => $mainLocation->id,
            'internal_barcode' => 'BATCH-GLV-01',
            'cost_price' => 1000,
            'initial_qty' => 100,
            'current_qty' => 100,
            'expiry_date' => now()->addYear(),
            'received_at' => now(),
        ]);

        $request = StockTransferRequest::create([
            'from_location_id' => $mainLocation->id,
            'to_location_id' => $orStore->id,
            'requested_by' => $manager->id,
            'status' => 'pending',
            'items' => [
                ['product_id' => $prod->id, 'qty' => 40, 'original_qty' => 40],
            ],
        ]);

        $approveResponse = $this->actingAs($manager)->post(route('stock-transfers.requests.approve', $request), [
            'approved_items' => [
                0 => ['qty' => 40],
            ],
        ]);

        $approveResponse->assertRedirect(route('stock-transfers.requests.show', $request));
        $approveResponse->assertSessionHas('success');

        $request->refresh();
        $this->assertEquals('approved', $request->status);
        $this->assertEquals(40, $request->items[0]['qty']);

        // Main warehouse remaining is 60, OR store has 40
        $this->assertEquals(60, StockBatch::where('location_id', $mainLocation->id)->where('product_id', $prod->id)->sum('current_qty'));
        $this->assertEquals(40, StockBatch::where('location_id', $orStore->id)->where('product_id', $prod->id)->sum('current_qty'));
    }
}
