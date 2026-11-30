<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseDuplicateAndBatchSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin']);

        Location::firstOrCreate([
            'name' => 'المخزن الرئيسي',
            'type' => 'main',
        ]);
    }

    public function test_purchase_creation_supports_multiple_lines_for_same_product_with_independent_batches()
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        $supplier = Supplier::create(['name' => 'شركة التوريد']);
        $product = Product::create([
            'name' => 'شاش طبي',
            'code' => 'MED-GAUZE-01',
            'category' => 'مستلزمات',
            'unit' => 'قطعة',
            'is_perishable' => false,
        ]);

        $response = $this->actingAs($user)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-DUP-TEST-01',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 10,
                    'cost_price' => 100,
                ],
                [
                    'product_id' => $product->id,
                    'qty' => 20,
                    'cost_price' => 120,
                ],
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchases', [
            'invoice_number' => 'INV-DUP-TEST-01',
        ]);

        $purchase = Purchase::where('invoice_number', 'INV-DUP-TEST-01')->first();
        $response->assertRedirect(route('purchases.show', $purchase->id));
        $this->assertCount(2, $purchase->items);

        foreach ($purchase->items as $item) {
            $this->assertEquals($product->id, $item->product_id);
            $this->assertNotNull($item->stockBatch);
            $this->assertEquals($product->id, $item->stockBatch->product_id);
            $this->assertEquals($item->id, $item->stockBatch->purchase_item_id);
        }
    }

    public function test_purchase_creation_succeeds_and_creates_matching_stock_batches()
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        $supplier = Supplier::create(['name' => 'شركة التوريد 2']);
        $prod1 = Product::create([
            'name' => 'كانيولا خضراء',
            'code' => 'CAN-GRN-01',
            'category' => 'مستلزمات',
            'unit' => 'قطعة',
            'is_perishable' => false,
        ]);
        $prod2 = Product::create([
            'name' => 'كانيولا زرقاء',
            'code' => 'CAN-BLU-01',
            'category' => 'مستلزمات',
            'unit' => 'قطعة',
            'is_perishable' => false,
        ]);

        $response = $this->actingAs($user)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-VALID-SYNC-01',
            'items' => [
                [
                    'product_id' => $prod1->id,
                    'qty' => 50,
                    'cost_price' => 500,
                ],
                [
                    'product_id' => $prod2->id,
                    'qty' => 75,
                    'cost_price' => 600,
                ],
            ],
        ]);

        $response->assertRedirect();
        $purchase = Purchase::where('invoice_number', 'INV-VALID-SYNC-01')->firstOrFail();

        $this->assertCount(2, $purchase->items);

        foreach ($purchase->items as $item) {
            $this->assertNotNull($item->stockBatch);
            $this->assertEquals($item->product_id, $item->stockBatch->product_id, 'StockBatch product_id must match PurchaseItem product_id');
            $this->assertEquals($item->qty, $item->stockBatch->current_qty);
        }
    }

    public function test_purchase_update_adds_increased_qty_to_main_warehouse_even_when_original_batch_moved_to_sub_location()
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        $supplier = Supplier::create(['name' => 'مجهز القساطر']);
        $mainLocation = Location::where('type', 'main')->firstOrFail();
        $floor4 = Location::create(['name' => 'ردهة الطابق الرابع', 'type' => 'sub']);

        $foley = Product::create([
            'name' => 'فولي سليكون تو وي حجم 16',
            'code' => 'PRD-0148',
            'category' => 'مستلزمات',
            'unit' => 'قطعة',
            'is_perishable' => false,
        ]);
        $newProduct = Product::create([
            'name' => 'شاش معقم',
            'code' => 'PRD-0999',
            'category' => 'مستلزمات',
            'unit' => 'قطعة',
            'is_perishable' => false,
        ]);

        // 1. إنشاء فاتورة أولية بكمية 44
        $this->actingAs($user)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-FOLEY-7',
            'items' => [
                [
                    'product_id' => $foley->id,
                    'qty' => 44,
                    'cost_price' => 1981,
                ],
            ],
        ])->assertRedirect();

        $purchase = Purchase::where('invoice_number', 'INV-FOLEY-7')->firstOrFail();
        $purchaseItem = $purchase->items()->firstOrFail();
        $batch = $purchaseItem->stockBatch;

        // محاكاة الحالة التاريخية: الوجبة الأصلية انتقلت بالكامل إلى الطابق الرابع وبقي بها 20 قطعة
        $batch->update([
            'location_id' => $floor4->id,
            'current_qty' => 20,
        ]);

        $this->assertEquals(0, \App\Models\StockBatch::where('location_id', $mainLocation->id)->where('product_id', $foley->id)->sum('current_qty'));

        // 2. تعديل الفاتورة: زيادة الكمية من 44 إلى 60 (+16) + إضافة مادة جديدة
        $response = $this->actingAs($user)->put(route('purchases.update', $purchase), [
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-FOLEY-7',
            'items' => [
                [
                    'item_id' => $purchaseItem->id,
                    'product_id' => $foley->id,
                    'qty' => 60,
                    'cost_price' => 1981,
                ],
                [
                    'product_id' => $newProduct->id,
                    'qty' => 12,
                    'cost_price' => 500,
                ],
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('purchases.show', $purchase));

        // 3. الزيادة (16) يجب أن تظهر في المخزن الرئيسي، ورصيد الطابق الرابع يبقى 20 بدون تغيير
        $this->assertEquals(16, \App\Models\StockBatch::where('location_id', $mainLocation->id)->where('product_id', $foley->id)->sum('current_qty'));
        $this->assertEquals(20, $batch->fresh()->current_qty);
        $this->assertEquals($floor4->id, $batch->fresh()->location_id);

        // المادة المضافة حديثاً تظهر في المخزن الرئيسي
        $this->assertEquals(12, \App\Models\StockBatch::where('location_id', $mainLocation->id)->where('product_id', $newProduct->id)->sum('current_qty'));
    }

    public function test_full_transfer_from_main_warehouse_keeps_parent_batch_anchored_in_main_at_zero_qty()
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        $supplier = Supplier::create(['name' => 'شركة التوريد']);
        $mainLocation = Location::where('type', 'main')->firstOrFail();
        $subLocation = Location::create(['name' => 'ردهة الطابق الثاني', 'type' => 'sub']);

        $product = Product::create([
            'name' => 'فولي سليكون تو وي حجم 18',
            'code' => 'PRD-0149',
            'category' => 'مستلزمات',
            'unit' => 'قطعة',
            'is_perishable' => false,
        ]);

        $this->actingAs($user)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-ANCHOR-01',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 10,
                    'cost_price' => 2000,
                ],
            ],
        ])->assertRedirect();

        $purchase = Purchase::where('invoice_number', 'INV-ANCHOR-01')->firstOrFail();
        $purchaseItem = $purchase->items()->firstOrFail();
        $parentBatch = $purchaseItem->stockBatch;

        // تحويل كامل الكمية (10) من المخزن الرئيسي إلى الطابق الثاني
        $this->actingAs($user)->post(route('stock-transfers.store'), [
            'from_location_id' => $mainLocation->id,
            'to_location_id' => $subLocation->id,
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 10,
                ],
            ],
        ])->assertSessionHasNoErrors();

        // الوجبة الأم تبقى في المخزن الرئيسي برصيد 0، والطابق الثاني يستلم وجبة فرعية برصيد 10
        $parentBatch->refresh();
        $this->assertEquals($mainLocation->id, $parentBatch->location_id);
        $this->assertEquals(0, $parentBatch->current_qty);
        $this->assertEquals(10, \App\Models\StockBatch::where('location_id', $subLocation->id)->where('product_id', $product->id)->sum('current_qty'));
        $this->assertEquals($parentBatch->id, $purchaseItem->fresh()->stockBatch->id);
    }
}
