<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupplierReturnTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_supplier_return_deducts_main_store_batch_and_logs_movement(): void
    {
        $user = $this->createAdminUser();
        $main = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main']);
        $supplier = Supplier::create(['name' => 'شركة الرافدين للأدوية']);
        $product = Product::create(['name' => 'أموكسيسيلين 500', 'code' => 'AMX-500', 'unit' => 'علبة']);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $main->id,
            'internal_barcode' => 'BAR-TEST-001',
            'cost_price' => 2500,
            'initial_qty' => 20,
            'current_qty' => 20,
            'received_at' => now()->subDays(5),
        ]);

        $response = $this->actingAs($user)->post(route('supplier-returns.store'), [
            'supplier_id' => $supplier->id,
            'return_date' => '2026-12-11',
            'reason' => 'قرب انتهاء الصلاحية',
            'items' => [
                [
                    'stock_batch_id' => $batch->id,
                    'qty' => 5,
                    'unit_cost' => 2500,
                ],
            ],
        ]);

        $supplierReturn = SupplierReturn::first();
        $this->assertNotNull($supplierReturn);
        $response->assertRedirect(route('supplier-returns.show', $supplierReturn));

        $this->assertEquals(15, $batch->fresh()->current_qty);
        $this->assertEquals(12500.0, (float) $supplierReturn->total_amount);

        $this->assertDatabaseHas('supplier_return_items', [
            'supplier_return_id' => $supplierReturn->id,
            'product_id' => $product->id,
            'stock_batch_id' => $batch->id,
            'qty' => 5,
            'unit_cost' => 2500,
            'subtotal' => 12500,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id,
            'from_location_id' => $main->id,
            'to_location_id' => null,
            'quantity' => 5,
            'type' => 'supplier_return',
        ]);

        $this->actingAs($user)->get(route('supplier-returns.index'))->assertOk()->assertSee($supplierReturn->return_number);
        $this->actingAs($user)->get(route('supplier-returns.print', $supplierReturn))->assertOk()->assertSee('أموكسيسيلين 500');
    }

    public function test_supplier_return_rejects_quantity_exceeding_available_batch_stock(): void
    {
        $user = $this->createAdminUser();
        $main = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main']);
        $supplier = Supplier::create(['name' => 'مجهز النور']);
        $product = Product::create(['name' => 'شاش طبي', 'code' => 'GAU-01', 'unit' => 'ربطة']);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $main->id,
            'internal_barcode' => 'BAR-TEST-002',
            'cost_price' => 1000,
            'initial_qty' => 4,
            'current_qty' => 4,
            'received_at' => now(),
        ]);

        $response = $this->actingAs($user)->post(route('supplier-returns.store'), [
            'supplier_id' => $supplier->id,
            'return_date' => '2026-12-11',
            'items' => [
                [
                    'stock_batch_id' => $batch->id,
                    'qty' => 10,
                    'unit_cost' => 1000,
                ],
            ],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertEquals(4, $batch->fresh()->current_qty);
        $this->assertEquals(0, SupplierReturn::count());
        $this->assertEquals(0, StockMovement::count());
    }

    public function test_supplier_can_be_edited_and_safely_deleted_only_when_unused(): void
    {
        $user = $this->createAdminUser();
        $unusedSupplier = Supplier::create(['name' => 'مجهز قديم']);
        $linkedSupplier = Supplier::create(['name' => 'مجهز مرتبط']);
        $main = Location::create(['name' => 'المخزن الرئيسي', 'type' => 'main']);

        $this->actingAs($user)
            ->get(route('suppliers.edit', $unusedSupplier))
            ->assertOk()
            ->assertSee('مجهز قديم');

        $this->actingAs($user)
            ->put(route('suppliers.update', $unusedSupplier), [
                'name' => 'مجهز محدث',
                'phone' => '07701234567',
            ])
            ->assertRedirect(route('suppliers.index'));

        $this->assertDatabaseHas('suppliers', [
            'id' => $unusedSupplier->id,
            'name' => 'مجهز محدث',
            'phone' => '07701234567',
        ]);

        $this->actingAs($user)
            ->delete(route('suppliers.destroy', $unusedSupplier))
            ->assertRedirect(route('suppliers.index'));

        $this->assertSoftDeleted('suppliers', ['id' => $unusedSupplier->id]);

        $this->actingAs($user)
            ->get(route('suppliers.index', ['trashed' => 1]))
            ->assertOk()
            ->assertSee('مجهز محدث');

        $this->actingAs($user)
            ->post(route('suppliers.restore', $unusedSupplier->id))
            ->assertRedirect(route('suppliers.index', ['trashed' => 1]));

        $this->assertDatabaseHas('suppliers', ['id' => $unusedSupplier->id, 'deleted_at' => null]);

        $openingSupplier = Supplier::create(['name' => 'الرصيد البدائي']);
        $this->actingAs($user)
            ->delete(route('suppliers.destroy', $openingSupplier))
            ->assertRedirect(route('suppliers.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('suppliers', ['id' => $openingSupplier->id, 'deleted_at' => null]);

        SupplierReturn::create([
            'return_number' => 'SR-TEST-0001',
            'supplier_id' => $linkedSupplier->id,
            'location_id' => $main->id,
            'return_date' => '2026-12-11',
            'total_amount' => 0,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->delete(route('suppliers.destroy', $linkedSupplier))
            ->assertRedirect(route('suppliers.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('suppliers', ['id' => $linkedSupplier->id]);
    }
}
