<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\LocationCustodianHistory;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentStoresGovernanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_unauthorized_user_cannot_access_emergency_or_lab_store(): void
    {
        $receptionist = User::factory()->create(['role' => 'receptionist']);
        $receptionist->assignRole('receptionist');

        $this->actingAs($receptionist)->get(route('emergency-store.index'))->assertForbidden();
        $this->actingAs($receptionist)->get(route('lab-store.index'))->assertForbidden();
    }

    public function test_emergency_staff_can_view_dispense_and_assign_custodian_for_emergency_store(): void
    {
        $emergencyUser = User::factory()->create(['name' => 'أحمد الطوارئ', 'role' => 'emergency_staff', 'is_active' => true]);
        $emergencyUser->assignRole('emergency_staff');

        $response = $this->actingAs($emergencyUser)->get(route('emergency-store.index'));
        $response->assertOk();
        $response->assertSee('مخزن وعُهدة قسم الطوارئ');
        $response->assertSee('مخزن وعُهدة الطوارئ');

        $location = Location::where('code', Location::CODE_EMERGENCY_STORE)->first();
        $this->assertNotNull($location);
        $this->assertSame('sub', $location->type);

        $product = Product::create([
            'name' => 'كفوف طبية معقمة',
            'code' => 'ER-GLV-01',
            'unit' => 'علبة',
            'alert_quantity' => 2,
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $location->id,
            'internal_barcode' => 'ER-B-100',
            'initial_qty' => 20,
            'current_qty' => 20,
            'cost_price' => 5000,
            'received_at' => now(),
        ]);

        $dispenseResp = $this->actingAs($emergencyUser)->post(route('emergency-store.dispense', $location), [
            'batch_id' => $batch->id,
            'quantity' => 5,
            'notes' => 'استهلاك شفت صباحي',
        ]);
        $dispenseResp->assertRedirect();

        $this->assertSame(15, $batch->fresh()->current_qty);
        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id,
            'from_location_id' => $location->id,
            'quantity' => 5,
            'type' => 'dispense',
            'user_id' => $emergencyUser->id,
        ]);

        $custodianResp = $this->actingAs($emergencyUser)->post(route('emergency-store.assign-custodian', $location), [
            'custodian_id' => $emergencyUser->id,
            'sync_user_location' => '1',
            'notes' => 'تكليف رسمي بعهدة الطوارئ',
        ]);
        $custodianResp->assertRedirect();

        $this->assertSame($emergencyUser->id, $location->fresh()->custodian_id);
        $this->assertSame($location->id, $emergencyUser->fresh()->location_id);
        $this->assertTrue(LocationCustodianHistory::where('location_id', $location->id)->where('user_id', $emergencyUser->id)->exists());
    }

    public function test_lab_staff_can_view_and_dispense_internal_kits_from_lab_store(): void
    {
        $labUser = User::factory()->create(['name' => 'سارة المختبر', 'role' => 'lab_staff', 'is_active' => true]);
        $labUser->assignRole('lab_staff');

        $response = $this->actingAs($labUser)->get(route('lab-store.index'));
        $response->assertOk();
        $response->assertSee('مخزن وعُهدة قسم المختبر');
        $response->assertSee('مخزن وعُهدة المختبر');

        $location = Location::where('code', Location::CODE_LAB_STORE)->first();
        $this->assertNotNull($location);
        $this->assertSame('sub', $location->type);

        $product = Product::create([
            'name' => 'كت تحليل CBC',
            'code' => 'LAB-CBC-01',
            'unit' => 'كت',
            'alert_quantity' => 2,
        ]);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $location->id,
            'internal_barcode' => 'LAB-B-200',
            'initial_qty' => 10,
            'current_qty' => 10,
            'cost_price' => 12000,
            'received_at' => now(),
        ]);

        $dispenseResp = $this->actingAs($labUser)->post(route('lab-store.dispense', $location), [
            'batch_id' => $batch->id,
            'quantity' => 3,
            'notes' => 'استهلاك قسم الهيماتولوجي',
        ]);
        $dispenseResp->assertRedirect();

        $this->assertSame(7, $batch->fresh()->current_qty);
        $this->assertSame(1, StockMovement::where('batch_id', $batch->id)->where('type', 'dispense')->count());
    }
}
