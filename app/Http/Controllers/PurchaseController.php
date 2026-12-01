<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PurchaseController extends Controller
{
    /**
     * استمارة إنشاء فاتورة مشتريات
     */
    public function index()
    {
        $purchases = Purchase::with('supplier', 'user')
            ->orderBy('received_at', 'desc')
            ->paginate(20);

        $totalPurchasesCount = Purchase::count();
        $totalPurchasesAmount = (float) Purchase::sum('total_amount');
        $receivedPurchasesCount = Purchase::whereNotNull('received_at')->count();
        $pendingPurchasesCount = Purchase::whereNull('received_at')->count();

        return view('purchases.index', compact(
            'purchases',
            'totalPurchasesCount',
            'totalPurchasesAmount',
            'receivedPurchasesCount',
            'pendingPurchasesCount'
        ));
    }

    public function create()
    {
        $products = Product::orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();

        return view('purchases.create', compact('products', 'suppliers'));
    }

    public function show(Purchase $purchase)
    {
        $purchase->load('supplier', 'user', 'items.product', 'items.stockBatch', 'items.stockBatches.location');

        return view('purchases.show', compact('purchase'));
    }

    /**
     * حفظ فاتورة المشتريات وتوليد الوجبات (Batches)
     */
    public function store(Request $request)
    {
        $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'invoice_number' => 'required|string|unique:purchases,invoice_number',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.cost_price' => 'required|numeric|min:0',
            'items.*.expiry_date' => 'nullable|date',
        ]);

        DB::beginTransaction();

        try {
            $receiveNow = $request->boolean('receive_now', true);

            $purchase = Purchase::create([
                'supplier_id' => $request->supplier_id,
                'invoice_number' => $request->invoice_number,
                'total_amount' => $this->calculateTotal($request->items),
                'received_at' => $receiveNow ? now() : null,
                'user_id' => Auth::id(),
            ]);

            $mainLocation = $this->resolveMainLocation();

            $lineIndex = 1;
            foreach ($request->items as $itemData) {
                $product = Product::findOrFail($itemData['product_id']);

                if ($product->is_perishable && empty($itemData['expiry_date'])) {
                    throw new \InvalidArgumentException("المادة {$product->name} قابلة للتلف ويجب تحديد تاريخ انتهاء.");
                }

                $subtotal = $itemData['qty'] * $itemData['cost_price'];

                $purchaseItem = $purchase->items()->create([
                    'product_id' => $product->id,
                    'qty' => $itemData['qty'],
                    'unit_cost' => $itemData['cost_price'],
                    'subtotal' => $subtotal,
                    'expiry_date' => $itemData['expiry_date'] ?? null,
                ]);

                if ($receiveNow) {
                    $internalBarcode = $this->generateBatchBarcode($product, $purchase->id, $lineIndex);

                    $batch = StockBatch::create([
                        'product_id' => $product->id,
                        'purchase_item_id' => $purchaseItem->id,
                        'location_id' => $mainLocation->id,
                        'internal_barcode' => $internalBarcode,
                        'original_barcode' => $internalBarcode,
                        'cost_price' => $itemData['cost_price'],
                        'initial_qty' => $itemData['qty'],
                        'current_qty' => $itemData['qty'],
                        'expiry_date' => $itemData['expiry_date'] ?? null,
                        'received_at' => now(),
                        'original_received_at' => now(),
                    ]);

                    StockMovement::create([
                        'batch_id' => $batch->id,
                        'from_location_id' => $mainLocation->id,
                        'to_location_id' => $mainLocation->id,
                        'quantity' => $itemData['qty'],
                        'type' => 'purchase',
                        'user_id' => Auth::id(),
                    ]);

                    $lineIndex++;
                }
            }

            DB::commit();

            $msg = $receiveNow
                ? 'تم حفظ الفاتورة وتوريد المواد للمخزن الرئيسي بنجاح'
                : 'تم حفظ فاتورة المشتريات كمسودة بانتظار وصول الشحنة والاستلام المخزني';

            return redirect()->route('purchases.show', $purchase)->with('success', $msg);

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->withErrors(['purchase' => 'حدث خطأ أثناء المعالجة: '.$e->getMessage()]);
        }
    }

    public function edit(Purchase $purchase)
    {
        $purchase->load('supplier', 'items.product', 'items.stockBatch', 'items.stockBatches.location');
        $products = Product::orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();
        $mainLocation = $this->resolveMainLocation();

        return view('purchases.edit', compact('purchase', 'products', 'suppliers', 'mainLocation'));
    }

    /**
     * تحديث فاتورة المشتريات ومزامنة الوجبات المخزنية
     */
    public function update(Request $request, Purchase $purchase)
    {
        $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'invoice_number' => 'required|string|unique:purchases,invoice_number,'.$purchase->id,
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.cost_price' => 'required|numeric|min:0',
            'items.*.expiry_date' => 'nullable|date',
        ]);

        DB::beginTransaction();

        try {
            $purchase = Purchase::where('id', $purchase->id)->lockForUpdate()->firstOrFail();

            $purchase->update([
                'supplier_id' => $request->supplier_id,
                'invoice_number' => $request->invoice_number,
                'total_amount' => $this->calculateTotal($request->items),
            ]);

            if ($purchase->received_at === null) {
                // الفاتورة ما زالت مسودة ولم تودع وجباتها بالمخزن بعد
                $existingItemIds = $purchase->items()->pluck('id')->toArray();
                $submittedItemIds = [];

                foreach ($request->items as $itemData) {
                    $product = Product::findOrFail($itemData['product_id']);
                    if ($product->is_perishable && empty($itemData['expiry_date'])) {
                        throw new \InvalidArgumentException("المادة {$product->name} قابلة للتلف ويجب تحديد تاريخ انتهاء.");
                    }
                    $subtotal = $itemData['qty'] * $itemData['cost_price'];
                    $itemId = $itemData['item_id'] ?? null;

                    if ($itemId && in_array($itemId, $existingItemIds)) {
                        $submittedItemIds[] = $itemId;
                        $purchase->items()->where('id', $itemId)->update([
                            'product_id' => $product->id,
                            'qty' => $itemData['qty'],
                            'unit_cost' => $itemData['cost_price'],
                            'subtotal' => $subtotal,
                            'expiry_date' => $itemData['expiry_date'] ?? null,
                        ]);
                    } else {
                        $newItem = $purchase->items()->create([
                            'product_id' => $product->id,
                            'qty' => $itemData['qty'],
                            'unit_cost' => $itemData['cost_price'],
                            'subtotal' => $subtotal,
                            'expiry_date' => $itemData['expiry_date'] ?? null,
                        ]);
                        $submittedItemIds[] = $newItem->id;
                    }
                }

                $toDelete = array_diff($existingItemIds, $submittedItemIds);
                if (! empty($toDelete)) {
                    $purchase->items()->whereIn('id', $toDelete)->delete();
                }

                DB::commit();

                return redirect()->route('purchases.show', $purchase)->with('success', 'تم تحديث بيانات مسودة الفاتورة بنجاح');
            }

            $mainLocation = $this->resolveMainLocation();

            $existingItemIds = $purchase->items()->pluck('id');
            if ($existingItemIds->isNotEmpty()) {
                StockBatch::whereIn('purchase_item_id', $existingItemIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }

            $existingItems = $purchase->items()->with('stockBatches', 'stockBatch')->get()->keyBy('id');
            $submittedItemIds = [];
            $lineIndex = $purchase->items()->count() + 1;

            foreach ($request->items as $itemData) {
                $product = Product::findOrFail($itemData['product_id']);

                if ($product->is_perishable && empty($itemData['expiry_date'])) {
                    throw new \InvalidArgumentException("المادة {$product->name} قابلة للتلف ويجب تحديد تاريخ انتهاء.");
                }

                $subtotal = $itemData['qty'] * $itemData['cost_price'];
                $itemId = $itemData['item_id'] ?? null;

                if ($itemId && $existingItems->has($itemId)) {
                    // تحديث عنصر موجود مع حماية الكميات المصروفة أو المنقولة وإيداع أي زيادة بالمخزن الرئيسي
                    $submittedItemIds[] = $itemId;
                    $purchaseItem = $existingItems->get($itemId);
                    $oldQty = (int) $purchaseItem->qty;
                    $newQty = (int) $itemData['qty'];
                    $delta = $newQty - $oldQty;

                    $batches = $purchaseItem->stockBatches;

                    if ($batches->isEmpty()) {
                        $lineIndex = $this->createMainWarehouseBatch(
                            $purchase,
                            $purchaseItem,
                            $product,
                            $mainLocation,
                            $newQty,
                            $itemData['cost_price'],
                            $itemData['expiry_date'] ?? null,
                            $lineIndex
                        );
                    } else {
                        $batchIds = $batches->pluck('id');
                        $hasExternalMovements = StockMovement::whereIn('batch_id', $batchIds)
                            ->where('type', '!=', 'purchase')
                            ->exists()
                            || $batches->where('location_id', '!=', $mainLocation->id)->isNotEmpty()
                            || $batches->contains(fn ($b) => $b->childBatches()->exists());

                        if ($hasExternalMovements && (int) $product->id !== (int) $purchaseItem->product_id) {
                            throw new \InvalidArgumentException("لا يمكن تغيير صنف المادة {$purchaseItem->product?->name} لوجود عمليات صرف أو نقل مخزني تمت عليها.");
                        }

                        $mainBatches = $batches->where('location_id', $mainLocation->id)->sortBy('id')->values();
                        $totalMainCurrent = (int) $mainBatches->sum('current_qty');
                        $displacedRootBatches = $batches->whereNull('parent_batch_id')
                            ->where('location_id', '!=', $mainLocation->id);

                        if ($displacedRootBatches->isNotEmpty()) {
                            $hasAnyTransferRecord = StockMovement::whereIn('batch_id', $displacedRootBatches->pluck('id'))
                                ->where('type', 'transfer')
                                ->exists();

                            if ($hasAnyTransferRecord) {
                                $committedOutsideMain = 0;
                                foreach ($displacedRootBatches as $dBatch) {
                                    $transferredQty = (int) StockMovement::where('batch_id', $dBatch->id)
                                        ->where('type', 'transfer')
                                        ->where('to_location_id', $dBatch->location_id)
                                        ->sum('quantity');
                                    $committedOutsideMain += $transferredQty > 0 ? $transferredQty : (int) $dBatch->current_qty;
                                }
                                $committedOutsideMain += (int) $batches->whereNotNull('parent_batch_id')
                                    ->where('location_id', '!=', $mainLocation->id)
                                    ->sum('initial_qty');
                            } else {
                                $committedOutsideMain = max(0, $oldQty - $totalMainCurrent);
                            }
                        } else {
                            $committedOutsideMain = max(0, $oldQty - $totalMainCurrent);
                        }

                        if ($newQty < $committedOutsideMain) {
                            throw new \InvalidArgumentException("لا يمكن تقليل كمية المادة {$product->name} إلى ({$newQty}) لأنه تم صرف أو تحويل ({$committedOutsideMain}) منها بالفعل.");
                        }

                        if ($mainBatches->isNotEmpty()) {
                            $primaryMainBatch = $mainBatches->first();
                            $targetMainTotal = max(0, $newQty - $committedOutsideMain);
                            $effectiveMainDelta = $targetMainTotal - $totalMainCurrent;

                            if ($effectiveMainDelta > 0) {
                                $primaryMainBatch->initial_qty += $effectiveMainDelta;
                                $primaryMainBatch->current_qty += $effectiveMainDelta;
                                $primaryMainBatch->save();

                                $purchaseMovement = StockMovement::where('batch_id', $primaryMainBatch->id)
                                    ->where('type', 'purchase')
                                    ->first();

                                if ($purchaseMovement) {
                                    $purchaseMovement->update([
                                        'quantity' => max(0, (int) $purchaseMovement->quantity + $effectiveMainDelta),
                                    ]);
                                } else {
                                    StockMovement::create([
                                        'batch_id' => $primaryMainBatch->id,
                                        'from_location_id' => $mainLocation->id,
                                        'to_location_id' => $mainLocation->id,
                                        'quantity' => $effectiveMainDelta,
                                        'type' => 'purchase',
                                        'user_id' => Auth::id(),
                                    ]);
                                }
                            } elseif ($effectiveMainDelta < 0) {
                                $toDeduct = abs($effectiveMainDelta);
                                foreach ($mainBatches->reverse() as $mBatch) {
                                    if ($toDeduct <= 0) {
                                        break;
                                    }
                                    $deduct = min((int) $mBatch->current_qty, $toDeduct);
                                    if ($deduct > 0) {
                                        $mBatch->current_qty -= $deduct;
                                        $mBatch->initial_qty = max((int) $mBatch->current_qty, (int) $mBatch->initial_qty - $deduct);
                                        $mBatch->save();

                                        $mMovement = StockMovement::where('batch_id', $mBatch->id)
                                            ->where('type', 'purchase')
                                            ->first();
                                        if ($mMovement) {
                                            $mMovement->update([
                                                'quantity' => max(0, (int) $mMovement->quantity - $deduct),
                                            ]);
                                        }

                                        $toDeduct -= $deduct;
                                    }
                                }
                            }
                        } else {
                            // الوجبات السابقة انتقلت بالكامل خارج المخزن الرئيسي: نحفظها كما هي ونضيف أي فائض غير محوّل إلى المخزن الرئيسي
                            $surplusForMain = max(0, $newQty - $committedOutsideMain);
                            $qtyToAddToMain = $displacedRootBatches->isNotEmpty()
                                ? $surplusForMain
                                : max(0, $delta);

                            if ($qtyToAddToMain > 0) {
                                $lineIndex = $this->createMainWarehouseBatch(
                                    $purchase,
                                    $purchaseItem,
                                    $product,
                                    $mainLocation,
                                    $qtyToAddToMain,
                                    $itemData['cost_price'],
                                    $itemData['expiry_date'] ?? null,
                                    $lineIndex
                                );
                            }
                        }

                        // مزامنة سعر التكلفة وتاريخ الانتهاء (وصنف المادة إن لم تكن منقولة) عبر جميع وجبات هذا البند
                        foreach ($batches as $syncBatch) {
                            if (! $hasExternalMovements) {
                                $syncBatch->product_id = $product->id;
                            }
                            $syncBatch->cost_price = $itemData['cost_price'];
                            $syncBatch->expiry_date = $itemData['expiry_date'] ?? null;
                            $syncBatch->save();
                        }
                    }

                    $purchaseItem->update([
                        'product_id' => $product->id,
                        'qty' => $newQty,
                        'unit_cost' => $itemData['cost_price'],
                        'subtotal' => $subtotal,
                        'expiry_date' => $itemData['expiry_date'] ?? null,
                    ]);
                } else {
                    // إضافة مادة جديدة للفاتورة
                    $purchaseItem = $purchase->items()->create([
                        'product_id' => $product->id,
                        'qty' => $itemData['qty'],
                        'unit_cost' => $itemData['cost_price'],
                        'subtotal' => $subtotal,
                        'expiry_date' => $itemData['expiry_date'] ?? null,
                    ]);

                    $lineIndex = $this->createMainWarehouseBatch(
                        $purchase,
                        $purchaseItem,
                        $product,
                        $mainLocation,
                        (int) $itemData['qty'],
                        $itemData['cost_price'],
                        $itemData['expiry_date'] ?? null,
                        $lineIndex
                    );
                }
            }

            // حذف المواد التي أزالها المستخدم من الفاتورة بعد التحقق من عدم صرفها أو نقلها
            foreach ($existingItems as $id => $existingItem) {
                if (! in_array($id, $submittedItemIds)) {
                    $batches = $existingItem->stockBatches;
                    foreach ($batches as $batch) {
                        $hasExternalActivity = StockMovement::where('batch_id', $batch->id)
                            ->where('type', '!=', 'purchase')
                            ->exists()
                            || (int) $batch->location_id !== (int) $mainLocation->id
                            || $batch->childBatches()->exists()
                            || $batch->current_qty < $batch->initial_qty;

                        if ($hasExternalActivity) {
                            throw new \InvalidArgumentException("لا يمكن إزالة المادة {$existingItem->product?->name} من الفاتورة لوجود عمليات صرف أو نقل مخزني تمت عليها.");
                        }

                        StockMovement::where('batch_id', $batch->id)->delete();
                        $batch->delete();
                    }
                    $existingItem->delete();
                }
            }

            DB::commit();

            return redirect()->route('purchases.show', $purchase)->with('success', 'تم تحديث فاتورة المشتريات بنجاح');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->withErrors(['purchase' => 'حدث خطأ أثناء التحديث: '.$e->getMessage()]);
        }
    }

    /**
     * استلام شحنة مشتريات وتوريد المواد للمخزن الرئيسي
     */
    public function receive(Purchase $purchase)
    {
        if ($purchase->received_at !== null) {
            return back()->with('error', 'هذه الفاتورة تم استلامها وإيداعها بالمخزن مسبقاً.');
        }

        DB::beginTransaction();

        try {
            $purchase = Purchase::where('id', $purchase->id)->lockForUpdate()->firstOrFail();
            $mainLocation = $this->resolveMainLocation();

            $lineIndex = 1;
            foreach ($purchase->items as $purchaseItem) {
                $product = $purchaseItem->product;

                if ($product && $product->is_perishable && empty($purchaseItem->expiry_date)) {
                    throw new \InvalidArgumentException("المادة {$product->name} قابلة للتلف ويجب تحديد تاريخ انتهاء.");
                }

                $internalBarcode = $this->generateBatchBarcode($product, $purchase->id, $lineIndex);

                $batch = StockBatch::create([
                    'product_id' => $purchaseItem->product_id,
                    'purchase_item_id' => $purchaseItem->id,
                    'location_id' => $mainLocation->id,
                    'internal_barcode' => $internalBarcode,
                    'original_barcode' => $internalBarcode,
                    'cost_price' => $purchaseItem->unit_cost,
                    'initial_qty' => $purchaseItem->qty,
                    'current_qty' => $purchaseItem->qty,
                    'expiry_date' => $purchaseItem->expiry_date,
                    'received_at' => now(),
                    'original_received_at' => now(),
                ]);

                StockMovement::create([
                    'batch_id' => $batch->id,
                    'from_location_id' => $mainLocation->id,
                    'to_location_id' => $mainLocation->id,
                    'quantity' => $purchaseItem->qty,
                    'type' => 'purchase',
                    'user_id' => Auth::id(),
                ]);

                $lineIndex++;
            }

            $purchase->update([
                'received_at' => now(),
            ]);

            DB::commit();

            return redirect()->route('purchases.show', $purchase)->with('success', 'تم استلام الشحنة وإيداع كافة المواد في المخزن الرئيسي بنجاح!');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'حدث خطأ أثناء استلام الفاتورة: '.$e->getMessage());
        }
    }

    /**
     * حذف فاتورة المشتريات والوجبات المخزنية غير المصروفة
     */
    public function destroy(Purchase $purchase)
    {
        DB::beginTransaction();

        try {
            $purchase = Purchase::where('id', $purchase->id)->lockForUpdate()->firstOrFail();

            if ($purchase->received_at === null) {
                $purchase->items()->delete();
                $purchase->delete();

                DB::commit();

                return redirect()->route('purchases.index')->with('success', 'تم حذف مسودة فاتورة المشتريات بنجاح');
            }

            $mainLocation = $this->resolveMainLocation();

            $itemIds = $purchase->items()->pluck('id');
            if ($itemIds->isNotEmpty()) {
                StockBatch::whereIn('purchase_item_id', $itemIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }

            $purchase->load('items.stockBatches');

            // التحقق من جميع العناصر والوجبات أولاً قبل حذف أي سجل
            foreach ($purchase->items as $item) {
                foreach ($item->stockBatches as $batch) {
                    $hasExternalActivity = StockMovement::where('batch_id', $batch->id)
                        ->where('type', '!=', 'purchase')
                        ->exists()
                        || (int) $batch->location_id !== (int) $mainLocation->id
                        || $batch->childBatches()->exists()
                        || (int) $batch->current_qty < (int) $batch->initial_qty;

                    if ($hasExternalActivity) {
                        DB::rollBack();

                        return back()->with('error', 'لا يمكن حذف الفاتورة لوجود عمليات صرف أو نقل مخزني تمت على بعض موادها.');
                    }
                }
            }

            foreach ($purchase->items as $item) {
                foreach ($item->stockBatches as $batch) {
                    StockMovement::where('batch_id', $batch->id)->delete();
                    $batch->delete();
                }
                $item->delete();
            }

            $purchase->delete();

            DB::commit();

            return redirect()->route('purchases.index')->with('success', 'تم حذف فاتورة المشتريات بنجاح');

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'حدث خطأ أثناء حذف الفاتورة: '.$e->getMessage());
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

    private function createMainWarehouseBatch(
        Purchase $purchase,
        \App\Models\PurchaseItem $purchaseItem,
        Product $product,
        Location $mainLocation,
        int $qty,
        $costPrice,
        $expiryDate,
        int $lineIndex
    ): int {
        $internalBarcode = $this->generateBatchBarcode($product, $purchase->id, $lineIndex);

        $batch = StockBatch::create([
            'product_id' => $product->id,
            'purchase_item_id' => $purchaseItem->id,
            'location_id' => $mainLocation->id,
            'internal_barcode' => $internalBarcode,
            'original_barcode' => $internalBarcode,
            'cost_price' => $costPrice,
            'initial_qty' => $qty,
            'current_qty' => $qty,
            'expiry_date' => $expiryDate,
            'received_at' => now(),
            'original_received_at' => now(),
        ]);

        StockMovement::create([
            'batch_id' => $batch->id,
            'from_location_id' => $mainLocation->id,
            'to_location_id' => $mainLocation->id,
            'quantity' => $qty,
            'type' => 'purchase',
            'user_id' => Auth::id(),
        ]);

        return $lineIndex + 1;
    }

    private function generateBatchBarcode(Product $product, int $purchaseId, int $lineIndex)
    {
        $productCode = $product->code ?: "PRD-{$product->id}";
        $lineCode = str_pad($lineIndex, 2, '0', STR_PAD_LEFT);
        $barcode = "{$productCode}-P{$purchaseId}-L{$lineCode}";

        if (StockBatch::where('internal_barcode', $barcode)->exists()) {
            return $this->generateBatchBarcode($product, $purchaseId, $lineIndex + 1);
        }

        return $barcode;
    }

    private function calculateTotal($items)
    {
        return collect($items)->sum(function ($item) {
            return $item['qty'] * $item['cost_price'];
        });
    }
}
