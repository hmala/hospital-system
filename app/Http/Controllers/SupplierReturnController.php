<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierReturnController extends Controller
{
    public function index(Request $request)
    {
        $query = SupplierReturn::with(['supplier', 'purchase', 'user', 'items.product'])
            ->latest('return_date')
            ->latest('id');

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('return_date', '>=', $request->input('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('return_date', '<=', $request->input('to_date'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('return_number', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        $summaryQuery = clone $query;
        $returnIds = (clone $summaryQuery)->pluck('id');
        $totalAmount = (float) (clone $summaryQuery)->sum('total_amount');
        $totalQty = (int) DB::table('supplier_return_items')
            ->whereIn('supplier_return_id', $returnIds)
            ->sum('qty');
        $totalReturns = $returnIds->count();

        $returns = $query->paginate(20)->withQueryString();
        $suppliers = Supplier::orderBy('name')->get();

        return view('supplier_returns.index', compact(
            'returns',
            'suppliers',
            'totalReturns',
            'totalQty',
            'totalAmount'
        ));
    }

    public function create()
    {
        $mainLocation = Location::where('type', 'main')->first();
        if (! $mainLocation) {
            return redirect()->route('supplier-returns.index')
                ->withErrors(['main' => 'لم يتم العثور على المخزن الرئيسي في النظام.']);
        }

        $suppliers = Supplier::orderBy('name')->get();
        $purchases = Purchase::with('supplier')->latest('received_at')->limit(100)->get();

        $batches = StockBatch::with('product')
            ->where('location_id', $mainLocation->id)
            ->where('current_qty', '>', 0)
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->get()
            ->sortBy(fn ($b) => $b->product?->name ?? '')
            ->values();

        return view('supplier_returns.create', compact('mainLocation', 'suppliers', 'purchases', 'batches'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'purchase_id' => 'nullable|exists:purchases,id',
            'return_date' => 'required|date',
            'reason' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.stock_batch_id' => 'required|exists:stock_batches,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.unit_cost' => 'required|numeric|min:0',
        ], [
            'supplier_id.required' => 'يرجى اختيار المجهز.',
            'return_date.required' => 'يرجى تحديد تاريخ الإرجاع.',
            'items.required' => 'يرجى إضافة مادة واحدة على الأقل للإرجاع.',
            'items.min' => 'يرجى إضافة مادة واحدة على الأقل للإرجاع.',
        ]);

        $mainLocation = Location::where('type', 'main')->first();
        if (! $mainLocation) {
            return back()->withInput()->withErrors(['main' => 'لم يتم العثور على المخزن الرئيسي.']);
        }

        $supplierReturn = DB::transaction(function () use ($validated, $mainLocation) {
            $batchRequests = [];
            foreach ($validated['items'] as $item) {
                $batchId = (int) $item['stock_batch_id'];
                $qty = (int) $item['qty'];
                $batchRequests[$batchId] = ($batchRequests[$batchId] ?? 0) + $qty;
            }

            $lockedBatches = StockBatch::with('product')
                ->whereIn('id', array_keys($batchRequests))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($batchRequests as $batchId => $requestedQty) {
                $batch = $lockedBatches->get($batchId);
                if (! $batch || (int) $batch->location_id !== (int) $mainLocation->id) {
                    throw ValidationException::withMessages([
                        'items' => 'إحدى الوجبات المختارة لا تنتمي إلى المخزن الرئيسي.',
                    ]);
                }

                if ((int) $batch->current_qty < $requestedQty) {
                    $name = $batch->product?->name ?? ('#'.$batchId);
                    throw ValidationException::withMessages([
                        'items' => "الكمية المطلوبة للمادة ({$name}) تتجاوز الرصيد المتاح في الوجبة ({$batch->current_qty}).",
                    ]);
                }
            }

            $prefix = 'SR-'.now()->format('Ymd').'-';
            $lastReturn = SupplierReturn::where('return_number', 'like', $prefix.'%')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();
            $nextSeq = $lastReturn ? ((int) substr($lastReturn->return_number, -4)) + 1 : 1;
            $returnNumber = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

            $supplierReturn = SupplierReturn::create([
                'return_number' => $returnNumber,
                'supplier_id' => (int) $validated['supplier_id'],
                'purchase_id' => $validated['purchase_id'] ?? null,
                'location_id' => $mainLocation->id,
                'return_date' => $validated['return_date'],
                'total_amount' => 0,
                'reason' => $validated['reason'] ?? null,
                'user_id' => Auth::id(),
            ]);

            $totalAmount = 0.0;
            $supplierName = Supplier::where('id', $validated['supplier_id'])->value('name') ?? '';

            foreach ($validated['items'] as $item) {
                $batch = $lockedBatches->get((int) $item['stock_batch_id']);
                $qty = (int) $item['qty'];
                $unitCost = round((float) $item['unit_cost'], 2);
                $subtotal = round($qty * $unitCost, 2);
                $totalAmount += $subtotal;

                $batch->decrement('current_qty', $qty);

                $supplierReturn->items()->create([
                    'product_id' => $batch->product_id,
                    'stock_batch_id' => $batch->id,
                    'qty' => $qty,
                    'unit_cost' => $unitCost,
                    'subtotal' => $subtotal,
                ]);

                StockMovement::create([
                    'batch_id' => $batch->id,
                    'from_location_id' => $mainLocation->id,
                    'to_location_id' => null,
                    'quantity' => $qty,
                    'type' => 'supplier_return',
                    'user_id' => Auth::id(),
                    'notes' => trim("إرجاع إلى المجهز: {$supplierName} ({$returnNumber})".(! empty($validated['reason']) ? ' - '.$validated['reason'] : '')),
                ]);
            }

            $supplierReturn->update(['total_amount' => round($totalAmount, 2)]);

            return $supplierReturn;
        });

        return redirect()
            ->route('supplier-returns.show', $supplierReturn)
            ->with('success', "تم تسجيل سند إرجاع المواد رقم {$supplierReturn->return_number} وخصم الكميات من المخزن الرئيسي بنجاح.");
    }

    public function show(SupplierReturn $supplierReturn)
    {
        $supplierReturn->load(['supplier', 'purchase', 'location', 'user', 'items.product', 'items.stockBatch']);

        return view('supplier_returns.show', compact('supplierReturn'));
    }

    public function print(SupplierReturn $supplierReturn)
    {
        $supplierReturn->load(['supplier', 'purchase', 'location', 'user', 'items.product', 'items.stockBatch']);
        $hospital = app(\App\Services\Statistics\StatisticsContextService::class)->getHospitalInfo();

        return view('supplier_returns.print', compact('supplierReturn', 'hospital'));
    }
}
