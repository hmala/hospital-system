<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\StockTransferRequest;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class InventoryReportsController extends Controller
{
    public function index()
    {
        return view('inventory.reports.index');
    }

    public function received(Request $request)
    {
        $data = $this->buildReceivedReportData($request);

        return view('inventory.reports.received', $data);
    }

    public function receivedPrint(Request $request)
    {
        $data = $this->buildReceivedReportData($request);
        $data['hospital'] = app(\App\Services\Statistics\StatisticsContextService::class)->getHospitalInfo();

        return view('inventory.reports.received-print', $data);
    }

    public function issued(Request $request)
    {
        $data = $this->buildIssuedReportData($request);

        return view('inventory.reports.issued', $data);
    }

    public function issuedPrint(Request $request)
    {
        $data = $this->buildIssuedReportData($request);
        $data['hospital'] = app(\App\Services\Statistics\StatisticsContextService::class)->getHospitalInfo();

        return view('inventory.reports.issued-print', $data);
    }

    private function buildIssuedReportData(Request $request): array
    {
        $mainLocation = Location::where('type', 'main')->first();
        $mode = in_array($request->input('mode'), ['by_departments', 'single_department', 'single_product'], true)
            ? $request->input('mode')
            : 'by_departments';
        $receiptStatus = in_array($request->input('receipt_status'), ['all', 'received', 'pending_receipt'], true)
            ? $request->input('receipt_status')
            : 'all';

        $fromDate = $request->input('from_date', now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', now()->format('Y-m-d'));
        $locationId = $request->filled('to_location_id') ? $request->integer('to_location_id') : null;
        $productId = $request->filled('product_id') ? $request->integer('product_id') : null;

        $locations = Location::query()
            ->when($mainLocation, fn ($q) => $q->where('id', '!=', $mainLocation->id))
            ->orderBy('name')
            ->get();

        $products = Product::orderBy('name')->get();

        $rows = $this->collectIssuedRows(
            $mainLocation?->id,
            $fromDate,
            $toDate,
            $mode,
            $receiptStatus,
            $locationId,
            $productId
        );

        $departmentGroups = $rows->groupBy('to_location_id')->map(function (Collection $deptRows) {
            $first = $deptRows->first();
            $itemsSummary = $deptRows->groupBy('product_id')->map(function (Collection $prodRows) {
                $pFirst = $prodRows->first();

                return [
                    'product_id' => $pFirst['product_id'],
                    'product_name' => $pFirst['product_name'],
                    'unit' => $pFirst['unit'],
                    'total_qty' => (int) $prodRows->sum('qty'),
                    'avg_cost' => $prodRows->sum('qty') > 0
                        ? round((float) $prodRows->sum('total_value') / (int) $prodRows->sum('qty'), 2)
                        : 0.0,
                    'total_value' => round((float) $prodRows->sum('total_value'), 2),
                    'movements' => $prodRows->sortByDesc('issued_at')->values(),
                ];
            })->sortBy('product_name')->values();

            return [
                'location_id' => $first['to_location_id'],
                'location_name' => $first['to_location_name'],
                'total_qty' => (int) $deptRows->sum('qty'),
                'total_value' => round((float) $deptRows->sum('total_value'), 2),
                'items_count' => $itemsSummary->count(),
                'items' => $itemsSummary,
            ];
        })->sortBy('location_name')->values();

        $singleDeptItems = $mode === 'single_department'
            ? ($departmentGroups->first()['items'] ?? collect())
            : collect();

        $grandQty = (int) $rows->sum('qty');
        $grandValue = round((float) $rows->sum('total_value'), 2);
        $selectedLocation = $locationId ? $locations->firstWhere('id', $locationId) : null;
        $selectedProduct = $productId ? $products->firstWhere('id', $productId) : null;

        return compact(
            'mainLocation',
            'mode',
            'receiptStatus',
            'fromDate',
            'toDate',
            'locationId',
            'productId',
            'locations',
            'products',
            'selectedLocation',
            'selectedProduct',
            'rows',
            'departmentGroups',
            'singleDeptItems',
            'grandQty',
            'grandValue'
        );
    }

    private function collectIssuedRows(
        ?int $mainLocationId,
        string $fromDate,
        string $toDate,
        string $mode,
        string $receiptStatus,
        ?int $locationId,
        ?int $productId
    ): Collection {
        if (! $mainLocationId) {
            return collect();
        }

        if ($mode === 'single_department' && ! $locationId) {
            return collect();
        }

        if ($mode === 'single_product' && ! $productId) {
            return collect();
        }

        $start = Carbon::parse($fromDate)->startOfDay();
        $end = Carbon::parse($toDate)->endOfDay();

        if ($receiptStatus === 'all') {
            $query = StockMovement::with(['batch.product', 'toLocation', 'user'])
                ->where('from_location_id', $mainLocationId)
                ->where('type', 'transfer')
                ->whereBetween('created_at', [$start, $end]);

            if (in_array($mode, ['single_department', 'single_product'], true) && $locationId) {
                $query->where('to_location_id', $locationId);
            }

            if ($mode === 'single_product' && $productId) {
                $query->whereHas('batch', fn ($bq) => $bq->where('product_id', $productId));
            }

            return $query->orderByDesc('created_at')->get()->map(function (StockMovement $m) {
                $unitCost = (float) ($m->batch?->cost_price ?? 0);
                $qty = (int) $m->quantity;

                return [
                    'issued_at' => $m->created_at,
                    'to_location_id' => $m->to_location_id ?? 0,
                    'to_location_name' => $m->toLocation?->name ?? 'غير محدد',
                    'product_id' => $m->batch?->product_id ?? 0,
                    'product_name' => $m->batch?->product?->name ?? 'مادة محذوفة',
                    'unit' => $m->batch?->product?->unit ?? '-',
                    'qty' => $qty,
                    'unit_cost' => $unitCost,
                    'total_value' => round($qty * $unitCost, 2),
                    'user_name' => $m->user?->name ?? '-',
                    'status_label' => 'مصروف فعلي',
                    'notes' => $m->notes ?: 'صرف مخزني من المخزن الرئيسي',
                ];
            });
        }

        $statuses = $receiptStatus === 'received' ? ['completed', 'received'] : ['approved'];

        $requests = StockTransferRequest::with(['toLocation', 'approvedBy', 'receivedBy'])
            ->where('from_location_id', $mainLocationId)
            ->whereIn('status', $statuses)
            ->whereBetween('approved_at', [$start, $end])
            ->when(
                in_array($mode, ['single_department', 'single_product'], true) && $locationId,
                fn ($q) => $q->where('to_location_id', $locationId)
            )
            ->orderByDesc('approved_at')
            ->get();

        $allProductIds = $requests->flatMap(fn ($req) => collect($req->items ?? [])->pluck('product_id'))
            ->filter()
            ->unique()
            ->values();

        $productsMap = Product::whereIn('id', $allProductIds)->get()->keyBy('id');
        $latestBatchCosts = StockBatch::whereIn('product_id', $allProductIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('product_id')
            ->map(fn ($grp) => (float) ($grp->first()?->cost_price ?? 0));

        $rows = collect();
        foreach ($requests as $req) {
            $statusLabel = in_array($req->status, ['completed', 'received'], true)
                ? 'مؤكد الاستلام'
                : 'بانتظار تأكيد الاستلام';

            foreach ($req->items ?? [] as $item) {
                $pId = (int) ($item['product_id'] ?? 0);
                if (! $pId) {
                    continue;
                }
                if ($mode === 'single_product' && $productId && $pId !== $productId) {
                    continue;
                }

                $qty = (int) ($item['approved_qty'] ?? $item['qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $product = $productsMap->get($pId);
                $unitCost = (float) ($latestBatchCosts->get($pId) ?? 0);

                $rows->push([
                    'issued_at' => $req->approved_at ?? $req->created_at,
                    'to_location_id' => $req->to_location_id ?? 0,
                    'to_location_name' => $req->toLocation?->name ?? 'غير محدد',
                    'product_id' => $pId,
                    'product_name' => $product?->name ?? ('مادة #'.$pId),
                    'unit' => $product?->unit ?? '-',
                    'qty' => $qty,
                    'unit_cost' => $unitCost,
                    'total_value' => round($qty * $unitCost, 2),
                    'user_name' => $req->approvedBy?->name ?? '-',
                    'status_label' => $statusLabel.' (طلب #'.$req->id.')',
                    'notes' => $req->received_notes ?: ('طلب نقل #'.$req->id),
                ]);
            }
        }

        return $rows;
    }

    private function buildReceivedReportData(Request $request): array
    {
        $mode = in_array($request->input('mode'), ['all_suppliers', 'single_supplier'], true)
            ? $request->input('mode')
            : 'all_suppliers';

        $fromDate = $request->input('from_date', now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', now()->format('Y-m-d'));
        $supplierId = $request->filled('supplier_id') ? $request->integer('supplier_id') : null;

        $suppliers = Supplier::orderBy('name')->get();
        $selectedSupplier = $supplierId ? $suppliers->firstWhere('id', $supplierId) : null;

        $start = Carbon::parse($fromDate)->startOfDay();
        $end = Carbon::parse($toDate)->endOfDay();

        if ($mode === 'single_supplier' && ! $supplierId) {
            $purchases = collect();
        } else {
            $purchases = Purchase::with(['supplier', 'user', 'items.product'])
                ->whereBetween('received_at', [$start, $end])
                ->when($mode === 'single_supplier' && $supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
                ->orderByDesc('received_at')
                ->orderByDesc('id')
                ->get();
        }

        $supplierSummaries = $purchases->groupBy('supplier_id')->map(function (Collection $grp) {
            $first = $grp->first();
            $totalQty = $grp->sum(fn (Purchase $p) => (int) $p->items->sum('qty'));
            $totalAmount = round((float) $grp->sum('total_amount'), 2);

            return [
                'supplier_id' => $first->supplier_id,
                'supplier_name' => $first->supplier?->name ?? 'مجهز غير محدد',
                'invoices_count' => $grp->count(),
                'items_count' => $grp->sum(fn (Purchase $p) => $p->items->count()),
                'total_qty' => $totalQty,
                'total_amount' => $totalAmount,
            ];
        })->sortBy('supplier_name')->values();

        $itemRows = collect();
        foreach ($purchases as $purchase) {
            foreach ($purchase->items as $item) {
                $itemRows->push([
                    'received_at' => $purchase->received_at,
                    'invoice_number' => $purchase->invoice_number ?: ('#'.$purchase->id),
                    'purchase_id' => $purchase->id,
                    'supplier_name' => $purchase->supplier?->name ?? '-',
                    'product_name' => $item->product?->name ?? 'مادة محذوفة',
                    'unit' => $item->product?->unit ?? '-',
                    'qty' => (int) $item->qty,
                    'unit_cost' => (float) $item->unit_cost,
                    'subtotal' => (float) $item->subtotal,
                    'expiry_date' => $item->expiry_date,
                ]);
            }
        }

        $grandInvoices = $purchases->count();
        $grandQty = (int) $itemRows->sum('qty');
        $grandAmount = round((float) $itemRows->sum('subtotal'), 2);

        return compact(
            'mode',
            'fromDate',
            'toDate',
            'supplierId',
            'suppliers',
            'selectedSupplier',
            'purchases',
            'supplierSummaries',
            'itemRows',
            'grandInvoices',
            'grandQty',
            'grandAmount'
        );
    }
}
