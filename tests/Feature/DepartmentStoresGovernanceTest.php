<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockBatch;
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

    public function test_emergency_staff_can_view_received_stock_without_internal_dispense(): void
    {
        $emergencyUser = User::factory()->create(['name' => 'أحمد الطوارئ', 'role' => 'emergency_staff', 'is_active' => true]);
        $emergencyUser->assignRole('emergency_staff');

        $this->actingAs($emergencyUser)->get(route('emergency-store.index'))->assertOk();

        $location = Location::where('code', Location::CODE_EMERGENCY_STORE)->first();
        $this->assertNotNull($location);
        $this->assertSame('sub', $location->type);

        $product = Product::create([
            'name' => 'كفوف طبية معقمة',
            'code' => 'ER-GLV-01',
            'unit' => 'علبة',
            'alert_quantity' => 2,
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $location->id,
            'internal_barcode' => 'ER-B-100',
            'initial_qty' => 20,
            'current_qty' => 20,
            'cost_price' => 5000,
            'received_at' => now(),
        ]);

        $response = $this->actingAs($emergencyUser)->get(route('emergency-store.index'));
        $response->assertOk();
        $response->assertSee('مخزن وعُهدة قسم الطوارئ');
        $response->assertSee('مخزن وعُهدة الطوارئ');
        $response->assertSee('كفوف طبية معقمة');
        $response->assertDontSee('تكليف أمين العهدة');
        $response->assertDontSee('صرف مستهلك للقسم');
        $response->assertDontSee('سجل الصرف الداخلي للقسم');
    }

    public function test_lab_staff_can_view_received_kits_without_internal_dispense(): void
    {
        $labUser = User::factory()->create(['name' => 'سارة المختبر', 'role' => 'lab_staff', 'is_active' => true]);
        $labUser->assignRole('lab_staff');

        $this->actingAs($labUser)->get(route('lab-store.index'))->assertOk();

        $location = Location::where('code', Location::CODE_LAB_STORE)->first();
        $this->assertNotNull($location);
        $this->assertSame('sub', $location->type);

        $product = Product::create([
            'name' => 'كت تحليل CBC',
            'code' => 'LAB-CBC-01',
            'unit' => 'كت',
            'alert_quantity' => 2,
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'location_id' => $location->id,
            'internal_barcode' => 'LAB-B-200',
            'initial_qty' => 10,
            'current_qty' => 10,
            'cost_price' => 12000,
            'received_at' => now(),
        ]);

        $response = $this->actingAs($labUser)->get(route('lab-store.index'));
        $response->assertOk();
        $response->assertSee('مخزن وعُهدة قسم المختبر');
        $response->assertSee('مخزن وعُهدة المختبر');
        $response->assertSee('كت تحليل CBC');
        $response->assertDontSee('تكليف أمين العهدة');
        $response->assertDontSee('صرف مستهلك للقسم');
        $response->assertDontSee('سجل الصرف الداخلي للقسم');
    }
}
