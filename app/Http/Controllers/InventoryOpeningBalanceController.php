<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventoryOpeningBalanceController extends Controller
{
    /**
     * عرض وإدارة الأرصدة الافتتاحية للمخازن
     */
    public function index(Request $request)
    {
        $locations = Location::warehouseAccessible()->orderBy('name')->get();
        $locationId = $request->get('location_id');
        if ($locationId === '' || $locationId === 'all') {
            $locationId = null;
        }

        $search = trim($request->get('search', ''));

        $query = StockBatch::with(['product', 'location', 'parentBatch'])
            ->where('is_opening_balance', true);

        if ($locationId) {
            $query->where('location_id', $locationId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('internal_barcode', 'LIKE', "%{$search}%")
                    ->orWhere('original_barcode', 'LIKE', "%{$search}%")
                    ->orWhere('manufacturer_lot_number', 'LIKE', "%{$search}%")
                    ->orWhereHas('product', function ($pq) use ($search) {
                        $pq->where('name', 'LIKE', "%{$search}%")
                            ->orWhere('code', 'LIKE', "%{$search}%")
                            ->orWhere('category', 'LIKE', "%{$search}%");
                    });
            });
        }

        // إحصائيات الأرصدة الافتتاحية
        $statsQuery = clone $query;
        $allBatches = $statsQuery->get();

        $totalItemsCount = $allBatches->pluck('product_id')->unique()->count();
        $totalInitialQty = (int) $allBatches->sum('initial_qty');
        $totalCurrentQty = (int) $allBatches->sum('current_qty');
        $totalCostValue = (float) $allBatches->sum(function ($b) {
            return (float) $b->initial_qty * (float) $b->cost_price;
        });

        $batches = $query->orderBy('id', 'desc')->paginate(25)->withQueryString();

        // فحص وجود فاتورة تأسيسية (مثل فاتورة 7 برقم 0) قابلة للترحيل
        $legacyPurchase = Purchase::where('invoice_number', '0')
            ->orWhere('id', 7)
            ->first();

        $canMigrateLegacy = false;
        $legacyUnmigratedCount = 0;
        if ($legacyPurchase) {
            $legacyUnmigratedCount = StockBatch::whereHas('purchaseItem', function ($q) use ($legacyPurchase) {
                $q->where('purchase_id', $legacyPurchase->id);
            })->where('is_opening_balance', false)->count();

            $canMigrateLegacy = $legacyUnmigratedCount > 0;
        }

        return view('inventory.opening-balance.index', compact(
            'batches',
            'locations',
            'locationId',
            'search',
            'totalItemsCount',
            'totalInitialQty',
            'totalCurrentQty',
            'totalCostValue',
            'legacyPurchase',
            'canMigrateLegacy',
            'legacyUnmigratedCount'
        ));
    }

    /**
     * واجهة إضافة رصيد افتتاحي
     */
    public function create()
    {
        $products = Product::orderBy('name')->get();
        $locations = Location::warehouseAccessible()->orderBy('name')->get();
        $mainLocation = $this->resolveMainLocation();

        return view('inventory.opening-balance.create', compact('products', 'locations', 'mainLocation'));
    }

    /**
     * حفظ وتثبيت الرصيد الافتتاحي
     */
    public function store(Request $request)
    {
        $request->validate([
            'location_id' => 'required|exists:locations,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.cost_price' => 'required|numeric|min:0',
            'items.*.expiry_date' => 'nullable|date',
            'items.*.manufacturer_lot_number' => 'nullable|string|max:100',
            'items.*.supplier_barcode' => 'nullable|string|max:100',
        ]);

        $location = Location::findOrFail($request->location_id);

        try {
            DB::transaction(function () use ($request, $location) {
                $lineIndex = 1;
                foreach ($request->items as $itemData) {
                    $product = Product::findOrFail($itemData['product_id']);

                    if ($product->is_perishable && empty($itemData['expiry_date'])) {
                        throw new \InvalidArgumentException("المادة {$product->name} قابلة للتلف ويجب تحديد تاريخ انتهاء لها.");
                    }

                    $qty = (int) $itemData['qty'];
                    $costPrice = (float) $itemData['cost_price'];
                    $expiryDate = $itemData['expiry_date'] ?? null;
                    $lotNumber = $itemData['manufacturer_lot_number'] ?? null;
                    $supplierBarcode = $itemData['supplier_barcode'] ?? null;

                    $barcode = $this->generateOpeningBatchBarcode($product, $location->id, $lineIndex);

                    $batch = StockBatch::create([
                        'product_id' => $product->id,
                        'purchase_item_id' => null,
                        'location_id' => $location->id,
                        'is_opening_balance' => true,
                        'internal_barcode' => $barcode,
                        'original_barcode' => $barcode,
                        'supplier_barcode' => $supplierBarcode,
                        'manufacturer_lot_number' => $lotNumber,
                        'cost_price' => $costPrice,
                        'initial_qty' => $qty,
                        'current_qty' => $qty,
                        'expiry_date' => $expiryDate,
                        'received_at' => now(),
                        'original_received_at' => now(),
                    ]);

                    StockMovement::create([
                        'batch_id' => $batch->id,
                        'from_location_id' => $location->id,
                        'to_location_id' => $location->id,
                        'quantity' => $qty,
                        'type' => 'opening_balance',
                        'user_id' => Auth::id(),
                        'notes' => "إثبات رصيد افتتاحي تأسيسي في {$location->name}",
                    ]);

                    $lineIndex++;
                }
            });

            return redirect()->route('inventory.opening-balance.index', ['location_id' => $location->id])
                ->with('success', 'تم حفظ وتثبيت الرصيد الافتتاحي بنجاح.');

        } catch (\Exception $e) {
            return back()->withInput()->withErrors(['error' => 'حدث خطأ أثناء حفظ الرصيد الافتتاحي: '.$e->getMessage()]);
        }
    }

    /**
     * تعديل بند رصيد افتتاحي
     */
    public function edit(StockBatch $batch)
    {
        abort_unless($batch->is_opening_balance, 404, 'هذه الوجبة ليست رصيداً افتتاحياً.');

        $batch->load(['product', 'location', 'childBatches']);

        $committedOutside = max(0, (int) $batch->initial_qty - (int) $batch->current_qty);
        if ($batch->childBatches->isNotEmpty()) {
            $committedOutside = max($committedOutside, (int) $batch->childBatches->sum('initial_qty'));
        }

        return view('inventory.opening-balance.edit', compact('batch', 'committedOutside'));
    }

    /**
     * تحديث رصيد افتتاحي ومزامنة المخزون
     */
    public function update(Request $request, StockBatch $batch)
    {
        abort_unless($batch->is_opening_balance, 404, 'هذه الوجبة ليست رصيداً افتتاحياً.');

        $request->validate([
            'qty' => 'nullable|integer|min:1',
            'current_qty' => 'nullable|integer|min:0',
            'cost_price' => 'required|numeric|min:0',
            'expiry_date' => 'nullable|date',
            'manufacturer_lot_number' => 'nullable|string|max:100',
            'supplier_barcode' => 'nullable|string|max:100',
        ]);

        try {
            DB::transaction(function () use ($request, $batch) {
                $batch = StockBatch::where('id', $batch->id)->lockForUpdate()->firstOrFail();

                $expiryDate = $request->filled('expiry_date') ? $request->expiry_date : $batch->expiry_date;
                if ($batch->product && $batch->product->is_perishable && empty($expiryDate)) {
                    throw new \InvalidArgumentException("المادة {$batch->product->name} قابلة للتلف ويجب تحديد تاريخ انتهاء.");
                }

                // حساب الكمية المحولة أو المصروفة بالفعل للأقسام
                $committedOutside = max(0, (int) $batch->initial_qty - (int) $batch->current_qty);
                if ($batch->childBatches()->exists()) {
                    $committedOutside = max($committedOutside, (int) $batch->childBatches()->sum('initial_qty'));
                }

                if ($request->has('current_qty') && $request->input('current_qty') !== null && $request->input('current_qty') !== '') {
                    $newCurrentQty = (int) $request->current_qty;
                    $newInitialQty = $newCurrentQty + $committedOutside;
                } else {
                    $newInitialQty = (int) ($request->qty ?? $batch->initial_qty);
                    if ($newInitialQty < $committedOutside) {
                        throw new \InvalidArgumentException("لا يمكن تقليل الكمية إلى ({$newInitialQty}) لأنه تم صرف أو تحويل ({$committedOutside}) منها للأقسام.");
                    }
                    $newCurrentQty = max(0, $newInitialQty - $committedOutside);
                }

                $batch->update([
                    'initial_qty' => $newInitialQty,
                    'current_qty' => $newCurrentQty,
                    'cost_price' => $request->cost_price,
                    'expiry_date' => $expiryDate,
                    'manufacturer_lot_number' => $request->manufacturer_lot_number,
                    'supplier_barcode' => $request->supplier_barcode,
                ]);

                // تحديث حركة الرصيد الافتتاحي الأصلية
                $movement = StockMovement::where('batch_id', $batch->id)
                    ->where('type', 'opening_balance')
                    ->first();

                if ($movement) {
                    $movement->update([
                        'quantity' => $newInitialQty,
                    ]);
                }
            });

            return redirect()->route('inventory.opening-balance.index', ['location_id' => $batch->location_id])
                ->with('success', "تم تحديث الرصيد الافتتاحي لمادة {$batch->product?->name} بنجاح.");

        } catch (\Exception $e) {
            return back()->withInput()->withErrors(['error' => 'حدث خطأ أثناء التحديث: '.$e->getMessage()]);
        }
    }

    /**
     * حذف بند رصيد افتتاحي غير مستهلك
     */
    public function destroy(StockBatch $batch)
    {
        abort_unless($batch->is_opening_balance, 404, 'هذه الوجبة ليست رصيداً افتتاحياً.');

        try {
            DB::transaction(function () use ($batch) {
                $batch = StockBatch::where('id', $batch->id)->lockForUpdate()->firstOrFail();

                $hasTransfersOrDispense = (int) $batch->current_qty < (int) $batch->initial_qty
                    || $batch->childBatches()->exists()
                    || StockMovement::where('batch_id', $batch->id)->whereNotIn('type', ['opening_balance', 'purchase'])->exists();

                if ($hasTransfersOrDispense) {
                    throw new \InvalidArgumentException('لا يمكن حذف هذا الرصيد الافتتاحي لوجود عمليات صرف أو نقل مخزني تمت عليه للأقسام.');
                }

                StockMovement::where('batch_id', $batch->id)->delete();
                $batch->delete();
            });

            return back()->with('success', 'تم حذف بند الرصيد الافتتاحي بنجاح.');

        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * ترحيل فاتورة تأسيسية (مثل فاتورة 7 / رقم 0) إلى سجلات رصيد افتتاحي رسمية
     */
    public function migrateLegacyPurchase(Purchase $purchase)
    {
        try {
            $migratedBatchesCount = 0;

            DB::transaction(function () use ($purchase, &$migratedBatchesCount) {
                $purchase->load(['items.stockBatches']);

                foreach ($purchase->items as $item) {
                    foreach ($item->stockBatches as $batch) {
                        $batch->update([
                            'is_opening_balance' => true,
                        ]);

                        // تحديث حركة الشراء إلى حركة رصيد افتتاحي
                        StockMovement::where('batch_id', $batch->id)
                            ->where('type', 'purchase')
                            ->update([
                                'type' => 'opening_balance',
                                'notes' => 'مرحل من الفاتورة التأسيسية رقم '.$purchase->invoice_number,
                            ]);

                        $migratedBatchesCount++;
                    }
                }
            });

            return redirect()->route('inventory.opening-balance.index')
                ->with('success', "تم ترحيل ({$migratedBatchesCount}) وجبة تأسيسية من الفاتورة (#{$purchase->id}) إلى نظام الرصيد الافتتاحي الرسمي بنجاح!");

        } catch (\Exception $e) {
            return back()->with('error', 'حدث خطأ أثناء الترحيل: '.$e->getMessage());
        }
    }

    private function resolveMainLocation(): Location
    {
        $main = Location::where('type', 'main')
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [Location::CODE_MAIN_WAREHOUSE])
            ->orderBy('id')
            ->first();

        if ($main) {
            return $main;
        }

        return Location::create([
            'name' => 'المخزن الرئيسي',
            'type' => 'main',
            'code' => Location::CODE_MAIN_WAREHOUSE,
        ]);
    }

    private function generateOpeningBatchBarcode(Product $product, int $locationId, int $lineIndex): string
    {
        $productCode = $product->code ?: "PRD-{$product->id}";
        $lineCode = str_pad($lineIndex, 3, '0', STR_PAD_LEFT);
        $barcode = "{$productCode}-OB{$locationId}-L{$lineCode}";

        if (StockBatch::where('internal_barcode', $barcode)->exists()) {
            return $this->generateOpeningBatchBarcode($product, $locationId, $lineIndex + 1);
        }

        return $barcode;
    }
}
