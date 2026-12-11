<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\StockTransferRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockTransferController extends Controller
{
    /**
     * تحديد المخزن الفرعي الفعّال للمستخدم (إما موقعه المباشر أو مخزن الخدج الديناميكي لحامل صلاحية manage nicu store).
     */
    protected function resolveEffectiveSubLocation(?User $user): ?Location
    {
        if (! $user) {
            return null;
        }

        if ($user->location_id) {
            $location = Location::find($user->location_id);
            if ($location && $location->type === 'sub') {
                return $location;
            }
        }

        if ($user->can('manage nicu store')) {
            return Location::resolveNicuStore(false);
        }

        if ($user->can('manage emergency store')) {
            return Location::resolveEmergencyStoreForUser($user, false);
        }

        if ($user->can('manage lab store')) {
            return Location::resolveLabStoreForUser($user, false);
        }

        return null;
    }

    private function resolveMainLocation(): ?Location
    {
        return Location::where('type', 'main')
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [Location::CODE_MAIN_WAREHOUSE])
            ->orderBy('id')
            ->first();
    }

    public function indexRequests(Request $request)
    {
        $user = Auth::user();
        $isSuperAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'super_admin']);
        $isAdmin = $user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('manage inventory'));

        $query = StockTransferRequest::with(['fromLocation', 'toLocation', 'requestedBy', 'approvedBy', 'receivedBy']);

        // إذا كان المستخدم كادر تمريضي أو عهدة قسم وليس مديراً عاماً أو أمين مخزن، نحصر الطلبات بما يخص عهدته أو ما رفعه هو
        $userLocation = null;
        if (! $isAdmin) {
            $effectiveSubLocation = $this->resolveEffectiveSubLocation($user);
            $userLocationId = $effectiveSubLocation?->id ?: $user?->location_id;
            if ($userLocationId) {
                $userLocation = $effectiveSubLocation ?: Location::find($userLocationId);
            }

            $query->where(function ($q) use ($user, $userLocationId) {
                if ($userLocationId) {
                    $q->where('to_location_id', $userLocationId)
                        ->orWhere('from_location_id', $userLocationId)
                        ->orWhere('requested_by', $user?->id);
                } else {
                    $q->where('requested_by', $user?->id);
                }
            });
        }

        $requests = $query->orderBy('created_at', 'desc')->paginate(20);

        return view('stock-transfers.requests.index', compact('requests', 'isAdmin', 'isSuperAdmin', 'userLocation'));
    }

    public function create(Request $request)
    {
        $user = Auth::user();
        $mainLocations = Location::where('type', 'main')->orderBy('name')->get();
        $subLocations = Location::where('type', 'sub')->excludePharmacy()->orderBy('name')->get();
        $products = Product::orderBy('name')->get();

        $isAdmin = $user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('manage inventory'));
        $effectiveSubLocation = $this->resolveEffectiveSubLocation($user);

        // تحديد ما إذا كان المستخدم مقيداً بمخزنه الفرعي
        $targetLocationId = (! $isAdmin && $effectiveSubLocation)
            ? $effectiveSubLocation->id
            : ($request->query('to_location_id') ?: ($user?->location_id ?: null));
        $lockedLocation = null;
        $isLockedToLocation = false;

        if ($targetLocationId) {
            $lockedLocation = $subLocations->firstWhere('id', $targetLocationId) ?? Location::where('type', 'sub')->find($targetLocationId);
        }

        // إذا كان المستخدم ليس مديراً عاماً ولديه مخزن أو تم تمرير مخزن من محطة التمريض، يُقفل الاختيار
        if ($lockedLocation && (! $isAdmin || $request->has('to_location_id'))) {
            $isLockedToLocation = true;
        }

        $canDirectTransfer = (bool) ($user && ($isAdmin || $user->can('view stock transfers')));

        return view('stock-transfers.create', compact(
            'mainLocations',
            'subLocations',
            'products',
            'lockedLocation',
            'isLockedToLocation',
            'canDirectTransfer'
        ));
    }

    public function storeRequest(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('manage inventory'));
        $effectiveLocationId = $this->resolveEffectiveSubLocation($user)?->id ?: $user?->location_id;

        // إذا كان المستخدم كادر تمريضي أو مسؤول عهدة قسم، نلزم الطلب بمخزنه لمنع التلاعب
        if (! $isAdmin) {
            if (! $effectiveLocationId) {
                abort(403, 'غير مصرح لك بإنشاء طلب مخزني بدون ارتباط حسابك بمخزن قسم.');
            }
            if ($request->to_location_id != $effectiveLocationId) {
                return back()->withInput()->withErrors(['to_location_id' => 'غير مصرح لك بطلب مواد لغير مخزن عهدتك المعتمد.']);
            }
        }

        $request->validate([
            'to_location_id' => 'required|exists:locations,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.notes' => 'nullable|string|max:500',
        ]);

        $mainLocation = $this->resolveMainLocation();
        if (! $mainLocation) {
            return back()->withInput()->withErrors(['to_location_id' => 'لا يوجد مخزن رئيسي متاح لإنشاء الطلب.']);
        }

        $toLocation = Location::find($request->to_location_id);
        if (! $toLocation || $toLocation->type !== 'sub') {
            return back()->withInput()->withErrors(['to_location_id' => 'يجب اختيار مخزن فرعي صحيح.']);
        }

        $itemsPayload = [];
        foreach ($request->items as $item) {
            $qty = (int) $item['qty'];
            $entry = [
                'product_id' => (int) $item['product_id'],
                'qty' => $qty,
                'original_qty' => $qty,
            ];
            if (! empty($item['notes'])) {
                $entry['notes'] = trim((string) $item['notes']);
            }
            $itemsPayload[] = $entry;
        }

        StockTransferRequest::create([
            'from_location_id' => $mainLocation->id,
            'to_location_id' => $toLocation->id,
            'requested_by' => Auth::id(),
            'items' => $itemsPayload,
            'status' => 'pending',
        ]);

        return redirect()->route('stock-transfers.requests.index')
            ->with('success', 'تم إنشاء طلب المخزون بنجاح. سيتم مراجعته من المخزن الرئيسي.');
    }

    public function editRequest(StockTransferRequest $stockTransferRequest)
    {
        $user = Auth::user();
        $isSuperAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'inventory_manager']);
        $isWarehouseStaff = $isSuperAdmin || ($user && $user->can('manage inventory'));
        $effectiveLocationId = $this->resolveEffectiveSubLocation($user)?->id ?: $user?->location_id;
        $isOwnerOrCustodian = ($stockTransferRequest->requested_by == $user?->id)
            || ($effectiveLocationId && ($stockTransferRequest->to_location_id == $effectiveLocationId || $stockTransferRequest->from_location_id == $effectiveLocationId));

        if (! $isWarehouseStaff && ! $isOwnerOrCustodian) {
            abort(403, 'غير مصرح لك بتعديل هذا الطلب. التعديل متاح لمقدم الطلب أو مسؤول عهدة الطابق أو موظف المخزن الرئيسي.');
        }

        if ($stockTransferRequest->status !== 'pending') {
            return redirect()->route('stock-transfers.requests.show', $stockTransferRequest)
                ->withErrors(['status' => 'لا يمكن تعديل الطلب بعد اعتماده أو رفضه.']);
        }

        $mainLocations = Location::where('type', 'main')->orderBy('name')->get();
        $subLocations = Location::where('type', 'sub')->excludePharmacy()->orderBy('name')->get();
        $products = Product::orderBy('name')->get();
        $lockedLocation = $stockTransferRequest->toLocation;
        $isLockedToLocation = ! $isSuperAdmin || (bool) $user?->location_id;

        // تجهيز قائمة المواد الحالية في الطلب
        $rawItems = is_array($stockTransferRequest->items) ? $stockTransferRequest->items : json_decode($stockTransferRequest->items, true);
        $currentItems = [];
        if (! empty($rawItems)) {
            $productIds = collect($rawItems)->pluck('product_id')->filter();
            $fetchedProducts = Product::whereIn('id', $productIds)->get()->keyBy('id');
            foreach ($rawItems as $it) {
                $pid = $it['product_id'] ?? null;
                $prod = $fetchedProducts->get($pid);
                if ($prod) {
                    $currentItems[] = [
                        'product_id' => $prod->id,
                        'name' => $prod->name,
                        'code' => $prod->code ?: 'PRD-'.$prod->id,
                        'unit' => $prod->unit ?: 'وحدة',
                        'qty' => (int) ($it['qty'] ?? 1),
                        'batch_id' => $it['batch_id'] ?? null,
                        'reason' => $it['reason'] ?? null,
                        'notes' => $it['notes'] ?? null,
                    ];
                }
            }
        }

        return view('stock-transfers.requests.edit', compact(
            'stockTransferRequest',
            'mainLocations',
            'subLocations',
            'products',
            'lockedLocation',
            'isLockedToLocation',
            'currentItems'
        ));
    }

    public function updateRequest(Request $request, StockTransferRequest $stockTransferRequest)
    {
        $user = Auth::user();
        $isSuperAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'inventory_manager']);
        $isWarehouseStaff = $isSuperAdmin || ($user && $user->can('manage inventory'));
        $effectiveLocationId = $this->resolveEffectiveSubLocation($user)?->id ?: $user?->location_id;
        $isOwnerOrCustodian = ($stockTransferRequest->requested_by == $user?->id)
            || ($effectiveLocationId && ($stockTransferRequest->to_location_id == $effectiveLocationId || $stockTransferRequest->from_location_id == $effectiveLocationId));

        if (! $isWarehouseStaff && ! $isOwnerOrCustodian) {
            abort(403, 'غير مصرح لك بتعديل هذا الطلب. التعديل متاح لمقدم الطلب أو مسؤول عهدة الطابق أو موظف المخزن الرئيسي.');
        }

        if ($stockTransferRequest->status !== 'pending') {
            return redirect()->route('stock-transfers.requests.show', $stockTransferRequest)
                ->withErrors(['status' => 'لا يمكن تعديل الطلب بعد اعتماده أو رفضه.']);
        }

        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.notes' => 'nullable|string|max:500',
        ]);

        $mainLocation = $stockTransferRequest->fromLocation ?: $this->resolveMainLocation();
        if (! $mainLocation) {
            return back()->withInput()->withErrors(['items' => 'لا يوجد مخزن رئيسي متاح للطلب.']);
        }

        $existingRawItems = is_array($stockTransferRequest->items)
            ? $stockTransferRequest->items
            : (json_decode((string) $stockTransferRequest->items, true) ?? []);
        $existingByProduct = collect($existingRawItems)->keyBy('product_id');

        $itemsPayload = [];
        foreach ($request->items as $item) {
            $qty = (int) $item['qty'];
            $existingItem = $existingByProduct->get($item['product_id']);
            $preservedFields = [];
            if (is_array($existingItem)) {
                foreach (['batch_id', 'reason', 'notes', 'admin_notes'] as $field) {
                    if (array_key_exists($field, $existingItem) && $existingItem[$field] !== null && $existingItem[$field] !== '') {
                        $preservedFields[$field] = $existingItem[$field];
                    }
                }
            }

            $entry = array_merge($preservedFields, [
                'product_id' => (int) $item['product_id'],
                'qty' => $qty,
                'original_qty' => $qty,
            ]);
            if (array_key_exists('notes', $item) && $item['notes'] !== null && $item['notes'] !== '') {
                $entry['notes'] = trim((string) $item['notes']);
            }
            $itemsPayload[] = $entry;
        }

        $stockTransferRequest->update([
            'items' => $itemsPayload,
        ]);

        return redirect()->route('stock-transfers.requests.show', $stockTransferRequest)
            ->with('success', 'تم تحديث طلبية تعزيز المخزون بنجاح.');
    }

    public function destroyRequest(StockTransferRequest $stockTransferRequest)
    {
        $user = Auth::user();
        $isSuperAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'super_admin']);
        $effectiveLocationId = $this->resolveEffectiveSubLocation($user)?->id ?: $user?->location_id;
        $isOwnerOrCustodian = ($stockTransferRequest->requested_by == $user?->id)
            || ($effectiveLocationId && $stockTransferRequest->to_location_id == $effectiveLocationId);

        if (! $isSuperAdmin && ! $isOwnerOrCustodian) {
            abort(403, 'غير مصرح لك بإلغاء هذا الطلب. الإلغاء متاح فقط لمقدم الطلب أو مسؤول عهدة الطابق المستلم.');
        }

        $deleted = DB::transaction(function () use ($stockTransferRequest) {
            $lockedRequest = StockTransferRequest::where('id', $stockTransferRequest->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest || $lockedRequest->status !== 'pending') {
                return false;
            }

            $lockedRequest->delete();

            return true;
        });

        if (! $deleted) {
            return back()->withErrors(['status' => 'لا يمكن إلغاء الطلب بعد اعتماده أو رفضه.']);
        }

        return redirect()->route('stock-transfers.requests.index')
            ->with('success', 'تم إلغاء وحذف طلبية تعزيز المخزون بنجاح.');
    }

    public function createReturn(Request $request)
    {
        $user = Auth::user();
        $mainLocations = Location::where('type', 'main')->orderBy('name')->get();
        $subLocations = Location::where('type', 'sub')->excludePharmacy()->orderBy('name')->get();

        $userLocation = $this->resolveEffectiveSubLocation($user);
        $isSubLocationUser = $userLocation && $userLocation->type === 'sub';
        $isAdminRole = $user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('manage inventory'));

        if (! $isAdminRole && ! $isSubLocationUser) {
            abort(403, 'غير مصرح لك بإنشاء طلب إرجاع بدون ارتباط حسابك بمخزن قسم فرعي.');
        }

        $purchase = null;
        $purchaseProductIds = collect();
        if ($request->filled('purchase_id')) {
            $purchase = Purchase::with('items.product')->find($request->purchase_id);
            if ($purchase) {
                $purchaseProductIds = $purchase->items->pluck('product_id')->filter()->unique()->values();
            }
        }

        // 1. تحديد المخزن الفرعي (مخزن الطابق المصدر) — اختيار أول مخزن يمتلك رصيداً فعلياً للإدارة
        $selectedFromLocationId = $request->query('from_location_id');
        if (! $selectedFromLocationId && $isSubLocationUser) {
            $selectedFromLocationId = $userLocation->id;
        }

        // قفل المخزن فقط لكادر القسم/الطابق الفرعي غير الإداري
        $isLockedToLocation = false;
        if ($isSubLocationUser && ! $isAdminRole) {
            $selectedFromLocationId = $userLocation->id;
            $isLockedToLocation = true;
        }

        if (! $selectedFromLocationId && $isAdminRole) {
            $subIds = $subLocations->pluck('id');
            if ($purchaseProductIds->isNotEmpty()) {
                $purchaseSubLocIds = StockBatch::where('current_qty', '>', 0)
                    ->whereIn('location_id', $subIds)
                    ->whereIn('product_id', $purchaseProductIds)
                    ->pluck('location_id')
                    ->unique();
                if ($purchaseSubLocIds->isNotEmpty()) {
                    $selectedFromLocationId = $purchaseSubLocIds->first();
                }
            }

            if (! $selectedFromLocationId) {
                $nonEmptySubIds = StockBatch::where('current_qty', '>', 0)
                    ->whereIn('location_id', $subIds)
                    ->pluck('location_id')
                    ->unique();
                $firstNonEmpty = $subLocations->first(fn ($loc) => $nonEmptySubIds->contains($loc->id));
                $selectedFromLocationId = $firstNonEmpty?->id;
            }
        }

        $selectedFromLocation = $selectedFromLocationId
            ? Location::where('type', 'sub')->find($selectedFromLocationId)
            : null;
        if (! $selectedFromLocation) {
            $selectedFromLocation = $subLocations->first();
        }

        // 2. جلب وجبات المخزن الفرعي المتوفرة فعلياً فقط (current_qty > 0)
        $floorBatches = collect();
        if ($selectedFromLocation) {
            $batchQuery = StockBatch::with('product')
                ->where('location_id', $selectedFromLocation->id)
                ->where('current_qty', '>', 0);

            if ($purchaseProductIds->isNotEmpty()) {
                $batchQuery->whereIn('product_id', $purchaseProductIds);
            }

            $floorBatches = $batchQuery->orderBy('expiry_date')->get();
        }

        // 3. التحقق من وجود وجبة محددة مسبقاً ضمن نطاق المخزن المصرّح به فقط
        $preselectedBatch = null;
        if ($request->filled('batch_id')) {
            $preselectedBatch = $floorBatches->firstWhere('id', (int) $request->query('batch_id'));
        }

        // 4. أسباب الإرجاع القياسية
        $standardReasons = [
            'surplus' => 'فائض عن حاجة المريض / خروج المريض',
            'cancelled_surgery' => 'إلغاء حجز العملية الجراحية',
            'near_expiry' => 'قرب انتهاء الصلاحية للاستبدال',
            'damaged' => 'مادة تالفة أو عبوة غير صالحة',
            'other' => 'أخرى (يرجى التوضيح في الملاحظات)',
        ];

        // 5. تجهيز بيانات الوجبات كـ array للواجهة الأمامية
        $batchesData = $floorBatches->map(function ($b) {
            return [
                'id' => $b->id,
                'product_id' => $b->product_id,
                'name' => $b->product?->name ?? 'مادة غير معروفة',
                'lot' => $b->internal_barcode ?: ($b->manufacturer_lot_number ?: '#'.$b->id),
                'exp' => $b->expiry_date ? $b->expiry_date->format('Y-m-d') : 'غير محدد',
                'qty' => $b->current_qty,
                'unit' => $b->product?->unit ?? 'وحدة',
            ];
        })->values();

        return view('stock-transfers.return', compact(
            'mainLocations',
            'subLocations',
            'selectedFromLocation',
            'isLockedToLocation',
            'floorBatches',
            'batchesData',
            'preselectedBatch',
            'standardReasons',
            'purchase'
        ));
    }

    public function storeReturn(Request $request)
    {
        $user = Auth::user();

        // 1. التحقق من صحة المدخلات الأساسية
        $request->validate([
            'from_location_id' => 'required|exists:locations,id',
            'to_location_id' => 'required|exists:locations,id|different:from_location_id',
        ]);

        $fromLocationId = $request->from_location_id;
        $toLocationId = $request->to_location_id;

        // التحقق الأمني: إذا كان المستخدم مرتبطاً بمخزن فرعي وليس مديراً أو أمين مخزن رئيسي
        $userLocation = $this->resolveEffectiveSubLocation($user);
        $isSubLocationUser = $userLocation && $userLocation->type === 'sub';
        $isAdminRole = $user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('manage inventory'));

        if (! $isAdminRole && ! $isSubLocationUser) {
            abort(403, 'غير مصرح لك بتقديم طلب إرجاع مخزني.');
        }

        if ($isSubLocationUser && ! $isAdminRole) {
            if ($fromLocationId != $userLocation->id) {
                abort(403, 'غير مصرح لك بتقديم طلب إرجاع نيابة عن مخزن طابق آخر.');
            }
        }

        $fromLocation = Location::find($fromLocationId);
        $toLocation = Location::find($toLocationId);

        if (! $fromLocation || ! $toLocation || $fromLocation->type !== 'sub' || $toLocation->type !== 'main') {
            return back()->withInput()->withErrors(['return' => 'يجب أن يكون الإرجاع من مخزن فرعي إلى مخزن رئيسي فقط.']);
        }

        // 2. تجميع المواد (سواء أُرسلت كـ items مصفوفة متعددة أو حقول مفردة)
        $rawItems = [];
        if ($request->has('items') && is_array($request->items)) {
            $rawItems = $request->items;
        } elseif ($request->filled('product_id')) {
            $rawItems = [
                [
                    'product_id' => $request->product_id,
                    'batch_id' => $request->batch_id,
                    'qty' => $request->qty,
                    'reason' => $request->reason,
                    'notes' => $request->notes,
                ],
            ];
        }

        if (empty($rawItems)) {
            return back()->withInput()->withErrors(['items' => 'يرجى تحديد مادة واحدة على الأقل للإرجاع.']);
        }

        $itemsPayload = [];
        $requestedQtyByBatch = [];
        $requestedQtyByProduct = [];

        foreach ($rawItems as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $batchId = ! empty($item['batch_id']) ? (int) $item['batch_id'] : null;
            $qtyNeeded = (int) ($item['qty'] ?? 0);
            $reason = $item['reason'] ?? ($request->input('reason') ?? 'فائض عن حاجة الطابق');
            $notes = $item['notes'] ?? ($request->input('notes') ?? null);
            $reason = is_scalar($reason) ? mb_substr(trim((string) $reason), 0, 255) : 'فائض عن حاجة الطابق';
            $notes = is_scalar($notes) && trim((string) $notes) !== '' ? mb_substr(trim((string) $notes), 0, 500) : null;

            if ($productId <= 0 || $qtyNeeded < 1) {
                return back()->withInput()->withErrors(['qty' => 'يرجى تحديد المادة والكمية المطلوبة بدقة (الكمية يجب أن تكون 1 على الأقل).']);
            }

            if ($batchId) {
                $requestedQtyByBatch[$batchId] = ($requestedQtyByBatch[$batchId] ?? 0) + $qtyNeeded;
            }
            $requestedQtyByProduct[$productId] = ($requestedQtyByProduct[$productId] ?? 0) + $qtyNeeded;

            $itemsPayload[] = [
                'product_id' => $productId,
                'batch_id' => $batchId,
                'qty' => $qtyNeeded,
                'reason' => $reason,
                'notes' => $notes,
            ];
        }

        DB::beginTransaction();

        try {
            // التحقق من تطابق الوجبات والكميات التراكمية مع قفل صفوف الوجبات لمنع التكرار أو التجاوز
            foreach ($itemsPayload as $entry) {
                if ($entry['batch_id']) {
                    $batch = StockBatch::where('id', $entry['batch_id'])
                        ->where('location_id', $fromLocationId)
                        ->lockForUpdate()
                        ->first();

                    if (! $batch || (int) $batch->product_id !== (int) $entry['product_id']) {
                        DB::rollBack();

                        return back()->withInput()->withErrors(['qty' => 'الوجبة المحددة غير صالحة أو لا تطابق المادة المختارة في هذا المخزن.']);
                    }

                    $totalForBatch = $requestedQtyByBatch[$entry['batch_id']];
                    if ((int) $batch->current_qty < $totalForBatch) {
                        DB::rollBack();

                        return back()->withInput()->withErrors(['qty' => "الكمية المطلوبة ({$totalForBatch}) تتجاوز الرصيد المتاح في الوجبة المحددة ({$batch->current_qty})."]);
                    }
                }
            }

            foreach ($requestedQtyByProduct as $pid => $totalForProduct) {
                $availableQty = (int) StockBatch::where('product_id', $pid)
                    ->where('location_id', $fromLocationId)
                    ->where('current_qty', '>', 0)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->sum('current_qty');

                if ($availableQty < $totalForProduct) {
                    DB::rollBack();

                    return back()->withInput()->withErrors(['qty' => "الكمية المطلوبة ({$totalForProduct}) تتجاوز المخزون المتاح في مخزن هذا الطابق ({$availableQty})."]);
                }
            }

            $stockTransferRequest = StockTransferRequest::create([
                'from_location_id' => $fromLocationId,
                'to_location_id' => $toLocationId,
                'requested_by' => Auth::id(),
                'items' => $itemsPayload,
                'status' => 'pending',
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->withErrors(['return' => 'حدث خطأ أثناء إنشاء طلب الإرجاع: '.$e->getMessage()]);
        }

        if ($request->filled('from_nursing')) {
            return redirect()->route('nursing-station.index', ['location_id' => $fromLocationId])
                ->with('success', 'تم إنشاء طلب إرجاع المواد للمخزن الرئيسي بنجاح (طلب رقم #'.$stockTransferRequest->id.'). بانتظار اعتماد أمين المخزن.');
        }

        if ($request->filled('from_surgery')) {
            return redirect()->route('surgeries.index', ['tab' => 'or_store', 'location_id' => $fromLocationId])
                ->with('success', 'تم إنشاء طلب إرجاع المواد من مخزن العمليات للمخزن الرئيسي بنجاح (طلب رقم #'.$stockTransferRequest->id.'). بانتظار اعتماد أمين المخزن.');
        }

        return redirect()->route('stock-transfers.requests.index')
            ->with('success', 'تم إنشاء طلب إرجاع المخزون بنجاح (طلب رقم #'.$stockTransferRequest->id.'). لا يتم تنفيذ الإرجاع إلا بعد موافقة المخزن الرئيسي.');
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        if (! ($user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('manage inventory')
            || $user->can('view stock transfers')))) {
            abort(403, 'غير مصرح لك بتنفيذ التحويل الفوري المباشر.');
        }

        $request->validate([
            'from_location_id' => 'required|exists:locations,id|different:to_location_id',
            'to_location_id' => 'required|exists:locations,id|different:from_location_id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.notes' => 'nullable|string|max:500',
        ]);

        $fromLocationId = $request->from_location_id;
        $toLocationId = $request->to_location_id;

        $items = $request->items;

        DB::beginTransaction();

        try {
            $mainLocation = $this->resolveMainLocation();

            foreach ($items as $item) {
                $productId = $item['product_id'];
                $qtyNeeded = $item['qty'];

                $batches = StockBatch::where('product_id', $productId)
                    ->where('location_id', $fromLocationId)
                    ->where('current_qty', '>', 0)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->fefo()
                    ->get();

                $availableQty = $batches->sum('current_qty');
                if ($availableQty < $qtyNeeded) {
                    DB::rollBack();

                    return back()->withInput()->withErrors(['items' => 'الكمية المطلوبة لمادة واحدة أو أكثر تتجاوز المخزون المتاح.']);
                }

                foreach ($batches as $batch) {
                    if ($qtyNeeded <= 0) {
                        break;
                    }

                    $transferQty = min($batch->current_qty, $qtyNeeded);
                    $transferTime = now();

                    $batch->current_qty -= $transferQty;
                    $batch->save();

                    $restoredParent = null;
                    if ($mainLocation && (int) $toLocationId === (int) $mainLocation->id && $batch->parent_batch_id) {
                        $restoredParent = StockBatch::where('id', $batch->parent_batch_id)
                            ->where('location_id', $mainLocation->id)
                            ->lockForUpdate()
                            ->first();
                    }

                    if ($restoredParent) {
                        $restoredParent->current_qty += $transferQty;
                        $restoredParent->save();
                        $newBatch = $restoredParent;
                    } else {
                        $newBatch = StockBatch::create([
                            'product_id' => $batch->product_id,
                            'location_id' => $toLocationId,
                            'purchase_item_id' => $batch->purchase_item_id,
                            'internal_barcode' => $this->generateBatchBarcode($batch->product_id),
                            'original_barcode' => $batch->original_barcode ?: $batch->internal_barcode,
                            'cost_price' => $batch->cost_price,
                            'initial_qty' => $transferQty,
                            'current_qty' => $transferQty,
                            'expiry_date' => $batch->expiry_date,
                            'received_at' => $transferTime,
                            'original_received_at' => $batch->original_received_at ?: $batch->received_at,
                            'parent_batch_id' => $batch->id,
                        ]);
                    }

                    StockMovement::create([
                        'batch_id' => $newBatch->id,
                        'from_location_id' => $fromLocationId,
                        'to_location_id' => $toLocationId,
                        'quantity' => $transferQty,
                        'type' => 'transfer',
                        'user_id' => Auth::id(),
                    ]);

                    $qtyNeeded -= $transferQty;
                }
            }

            $transferItemsPayload = collect($items)->map(function ($item) {
                $qty = (int) $item['qty'];
                $entry = [
                    'product_id' => (int) $item['product_id'],
                    'qty' => $qty,
                    'original_qty' => $qty,
                    'approved_qty' => $qty,
                ];
                if (! empty($item['notes'])) {
                    $entry['notes'] = trim((string) $item['notes']);
                }

                return $entry;
            })->values()->all();

            $now = now();
            $transferRequest = StockTransferRequest::create([
                'from_location_id' => $fromLocationId,
                'to_location_id' => $toLocationId,
                'requested_by' => Auth::id(),
                'approved_by' => Auth::id(),
                'received_by' => Auth::id(),
                'items' => $transferItemsPayload,
                'status' => 'received',
                'approved_at' => $now,
                'received_at' => $now,
                'received_notes' => 'تحويل وصرف فوري مباشر من المخزن الرئيسي',
            ]);

            DB::commit();

            return redirect()->route('stock-transfers.requests.show', $transferRequest)
                ->with('success', 'تم الصرف والتحويل الفوري بنجاح وإضافته لرصيد المخزن المستلم (#'.$transferRequest->id.').');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->withErrors(['transfer' => 'حدث خطأ أثناء التحويل: '.$e->getMessage()]);
        }
    }

    public function showRequest(StockTransferRequest $stockTransferRequest)
    {
        $user = Auth::user();
        $isAdmin = $user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('manage inventory'));
        $effectiveLocationId = $this->resolveEffectiveSubLocation($user)?->id ?: $user?->location_id;

        if (! $isAdmin) {
            $matchesLocation = $effectiveLocationId && (
                $stockTransferRequest->to_location_id == $effectiveLocationId
                || $stockTransferRequest->from_location_id == $effectiveLocationId
            );
            $isRequester = $stockTransferRequest->requested_by == $user?->id;

            if (! $matchesLocation && ! $isRequester) {
                abort(403, 'غير مصرح لك بالاطلاع على طلبات مخازن الطوابق الأخرى.');
            }
        }

        $stockTransferRequest->loadMissing(['fromLocation', 'toLocation', 'requestedBy', 'approvedBy', 'receivedBy']);
        $mainLocation = $this->resolveMainLocation();
        if (! $stockTransferRequest->from_location_id && $mainLocation) {
            $stockTransferRequest->update(['from_location_id' => $mainLocation->id]);
            $stockTransferRequest->setRelation('fromLocation', $mainLocation);
        }
        $request = $stockTransferRequest;

        $effectiveFromLocationId = $stockTransferRequest->from_location_id ?: $mainLocation?->id;
        $isMain = $mainLocation && ($effectiveFromLocationId == $mainLocation->id || $stockTransferRequest->fromLocation?->type === 'main');

        $productIds = collect($request->items)->pluck('product_id')->map(fn ($id) => (int) $id)->filter()->unique()->values();

        $subLocationBatches = StockBatch::with('product')
            ->where('location_id', $request->to_location_id)
            ->whereIn('product_id', $productIds)
            ->where('current_qty', '>', 0)
            ->fefo()
            ->get();

        $fromLocationBatchesQuery = StockBatch::whereIn('product_id', $productIds)
            ->where('current_qty', '>', 0);

        if ($effectiveFromLocationId) {
            $fromLocationBatchesQuery->where('location_id', $effectiveFromLocationId);
        }
        $fromLocationBatches = $fromLocationBatchesQuery->get();

        $fromLocationQuantities = [];
        foreach ($productIds as $pid) {
            $fromLocationQuantities[$pid] = (int) $fromLocationBatches->where('product_id', $pid)->sum('current_qty');
        }

        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        return view('stock-transfers.requests.show', compact(
            'stockTransferRequest',
            'subLocationBatches',
            'fromLocationQuantities',
            'products',
            'isAdmin'
        ));
    }

    public function printRequest(StockTransferRequest $stockTransferRequest)
    {
        $user = Auth::user();
        $isAdmin = $user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('manage inventory'));
        $effectiveLocationId = $this->resolveEffectiveSubLocation($user)?->id ?: $user?->location_id;

        if (! $isAdmin) {
            $matchesLocation = $effectiveLocationId && (
                $stockTransferRequest->to_location_id == $effectiveLocationId
                || $stockTransferRequest->from_location_id == $effectiveLocationId
            );
            $isRequester = $stockTransferRequest->requested_by == $user?->id;

            if (! $matchesLocation && ! $isRequester) {
                abort(403, 'غير مصرح لك بطباعة مستندات طلبات مخازن الطوابق الأخرى.');
            }
        }

        $stockTransferRequest->loadMissing(['fromLocation', 'toLocation', 'requestedBy', 'approvedBy', 'receivedBy']);
        $mainLocation = $this->resolveMainLocation();
        if (! $stockTransferRequest->from_location_id && $mainLocation) {
            $stockTransferRequest->update(['from_location_id' => $mainLocation->id]);
            $stockTransferRequest->setRelation('fromLocation', $mainLocation);
        }

        $productIds = collect($stockTransferRequest->items)->pluck('product_id')->filter()->unique();
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');
        $hospital = \App\Models\Hospital::first();

        return view('stock-transfers.requests.print', compact('stockTransferRequest', 'products', 'hospital', 'isAdmin'));
    }

    public function approveRequest(Request $request, StockTransferRequest $stockTransferRequest)
    {
        $user = Auth::user();
        if (! ($user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || $user->can('manage inventory')))) {
            abort(403, 'غير مصرح لك بالموافقة على طلبات التحويل، الصلاحية مخصصة لأمين المخزن الرئيسي.');
        }

        $request->validate([
            'approved_items' => 'nullable|array',
            'approved_items.*.qty' => 'nullable|integer|min:0',
            'approved_items.*.admin_notes' => 'nullable|string|max:500',
        ]);

        $approvedInputItems = $request->input('approved_items', []);

        DB::beginTransaction();

        try {
            $stockTransferRequest = StockTransferRequest::where('id', $stockTransferRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($stockTransferRequest->status !== 'pending') {
                DB::rollBack();

                return back()->withErrors(['status' => 'هذا الطلب ليس قيد الانتظار.']);
            }

            $mainLocation = $this->resolveMainLocation();
            $fromLocationId = $stockTransferRequest->from_location_id ?: $mainLocation?->id;
            $isMain = $mainLocation && ($fromLocationId == $mainLocation->id || $stockTransferRequest->fromLocation?->type === 'main');
            $toLocationId = $stockTransferRequest->to_location_id;
            $updatedItemsPayload = [];

            foreach ($stockTransferRequest->items as $index => $item) {
                $productId = (int) $item['product_id'];
                $originalQty = (int) ($item['original_qty'] ?? $item['qty']);

                // تحديد الكمية المعتمدة للصرف (إما القيمة المعدلة من الإدارة أو الأصلية)
                if (isset($approvedInputItems[$index]['qty'])) {
                    $qtyNeeded = max(0, (int) $approvedInputItems[$index]['qty']);
                } else {
                    $qtyNeeded = (int) $item['qty'];
                }

                $adminNotes = isset($approvedInputItems[$index]['admin_notes'])
                    ? trim((string) $approvedInputItems[$index]['admin_notes'])
                    : ($item['admin_notes'] ?? null);

                $specifiedBatchId = $item['batch_id'] ?? null;

                $batchQuery = StockBatch::where('product_id', $productId)
                    ->where('location_id', $fromLocationId)
                    ->where('current_qty', '>', 0);

                if ($specifiedBatchId) {
                    if (! $isMain) {
                        $batchQuery->where('id', (int) $specifiedBatchId);
                    } else {
                        $batchQuery->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $specifiedBatchId]);
                    }
                }

                $batches = $batchQuery->orderBy('id')->lockForUpdate()->fefo()->get();

                $availableQty = (int) $batches->sum('current_qty');
                if ($availableQty < $qtyNeeded) {
                    DB::rollBack();

                    $productName = Product::find($productId)?->name ?? 'المادة';

                    return back()->withErrors(['approve' => "الكمية المعتمدة ({$qtyNeeded}) للمادة '{$productName}' تتجاوز المخزون المتاح في المخزن المصدر ({$availableQty})."]);
                }

                $remainingToDeduct = $qtyNeeded;
                if ($remainingToDeduct > 0) {
                    foreach ($batches as $batch) {
                        if ($remainingToDeduct <= 0) {
                            break;
                        }

                        $transferQty = min($batch->current_qty, $remainingToDeduct);
                        $transferTime = now();

                        $batch->current_qty -= $transferQty;
                        $batch->save();

                        $restoredParent = null;
                        if (! $isMain && $mainLocation && (int) $toLocationId === (int) $mainLocation->id && $batch->parent_batch_id) {
                            $restoredParent = StockBatch::where('id', $batch->parent_batch_id)
                                ->where('location_id', $mainLocation->id)
                                ->lockForUpdate()
                                ->first();
                        }

                        if ($restoredParent) {
                            $restoredParent->current_qty += $transferQty;
                            $restoredParent->save();
                            $newBatch = $restoredParent;
                        } else {
                            $newBatch = StockBatch::create([
                                'product_id' => $batch->product_id,
                                'location_id' => $toLocationId,
                                'purchase_item_id' => $batch->purchase_item_id,
                                'internal_barcode' => $this->generateBatchBarcode($batch->product_id),
                                'original_barcode' => $batch->original_barcode ?: $batch->internal_barcode,
                                'cost_price' => $batch->cost_price,
                                'initial_qty' => $transferQty,
                                'current_qty' => $transferQty,
                                'expiry_date' => $batch->expiry_date,
                                'received_at' => $transferTime,
                                'original_received_at' => $batch->original_received_at ?: $batch->received_at,
                                'parent_batch_id' => $batch->id,
                            ]);
                        }

                        StockMovement::create([
                            'batch_id' => $newBatch->id,
                            'from_location_id' => $fromLocationId,
                            'to_location_id' => $toLocationId,
                            'quantity' => $transferQty,
                            'type' => 'transfer',
                            'user_id' => Auth::id(),
                        ]);

                        $remainingToDeduct -= $transferQty;
                    }
                }

                $itemUpdated = $item;
                $itemUpdated['original_qty'] = $originalQty;
                $itemUpdated['qty'] = $qtyNeeded;
                if ($qtyNeeded != $originalQty) {
                    $itemUpdated['modified_by_admin'] = true;
                }
                if ($adminNotes) {
                    $itemUpdated['admin_notes'] = $adminNotes;
                }
                $updatedItemsPayload[] = $itemUpdated;
            }

            $stockTransferRequest->update([
                'from_location_id' => $fromLocationId,
                'items' => $updatedItemsPayload,
                'status' => 'approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            DB::commit();

            return redirect()->route('stock-transfers.requests.show', $stockTransferRequest)
                ->with('success', 'تمت الموافقة على طلب المخزون وتحويل المواد.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['approve' => 'حدث خطأ أثناء الموافقة: '.$e->getMessage()]);
        }
    }

    public function rejectRequest(Request $request, StockTransferRequest $stockTransferRequest)
    {
        $user = Auth::user();
        if (! ($user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || $user->can('manage inventory')))) {
            abort(403, 'غير مصرح لك برفض طلبات التحويل، الصلاحية مخصصة لأمين المخزن الرئيسي.');
        }

        $rejected = DB::transaction(function () use ($stockTransferRequest) {
            $lockedRequest = StockTransferRequest::where('id', $stockTransferRequest->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedRequest || $lockedRequest->status !== 'pending') {
                return false;
            }

            $lockedRequest->update([
                'status' => 'rejected',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            return true;
        });

        if (! $rejected) {
            return back()->withErrors(['status' => 'هذا الطلب ليس قيد الانتظار.']);
        }

        return redirect()->route('stock-transfers.requests.show', $stockTransferRequest)
            ->with('success', 'تم رفض طلب المخزون.');
    }

    public function receiveRequest(Request $request, StockTransferRequest $stockTransferRequest)
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $isAdmin = $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('manage inventory');

        $stockTransferRequest->loadMissing('toLocation');
        $isReturnToMain = $stockTransferRequest->toLocation?->type === 'main';

        if ($isReturnToMain) {
            if (! $isAdmin) {
                abort(403, 'غير مصرح لك بتأكيد استلام شحنة مرجعة للمخزن الرئيسي. الصلاحية مخصصة لأمين المخزن الرئيسي.');
            }
        } else {
            $isRequester = $stockTransferRequest->requested_by == $user->id;
            $effectiveLocationId = $this->resolveEffectiveSubLocation($user)?->id ?: $user->location_id;
            $isDestinationStaff = $effectiveLocationId && $stockTransferRequest->to_location_id == $effectiveLocationId;
            $isWardOrORStaff = $user->hasRole(['head_nurse', 'nurse', 'nicu_nurse', 'icu_nurse', 'surgery_staff', 'surgery_nurse', 'anesthesia', 'surgeon', 'emergency_staff', 'lab_staff', 'lab_technician'])
                || $user->can('manage nicu store')
                || $user->can('manage emergency store')
                || $user->can('manage lab store')
                || in_array($user->role, ['nurse', 'head_nurse', 'doctor', 'surgery_staff', 'emergency_staff', 'lab_staff', 'lab_technician']);

            if (! $isAdmin && ! $isRequester && ! ($isDestinationStaff && $isWardOrORStaff)) {
                abort(403, 'غير مصرح لك بتأكيد استلام هذا الطلب. الصلاحية مخصصة لكادر التمريض والعمليات بالقسم المستلم أو مقدم الطلب.');
            }
        }

        $validated = $request->validate([
            'received_notes' => 'nullable|string|max:1000',
        ]);

        $outcome = DB::transaction(function () use ($stockTransferRequest, $user, $validated) {
            $lockedRequest = StockTransferRequest::where('id', $stockTransferRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== 'approved') {
                return $lockedRequest->status === 'completed' ? 'already_completed' : 'invalid_status';
            }

            $lockedRequest->update([
                'status' => 'completed',
                'received_by' => $user->id,
                'received_at' => now(),
                'received_notes' => $validated['received_notes'] ?? null,
            ]);

            return 'completed';
        });

        if ($outcome === 'already_completed') {
            return back()->with('info', 'تم تأكيد استلام هذا الطلب وإيداعه بالعهدة مسبقاً.');
        }

        if ($outcome === 'invalid_status') {
            return back()->withErrors(['status' => 'لا يمكن تأكيد استلام الطلب إلا بعد صرفه واعتماده من المخزن الرئيسي.']);
        }

        return redirect()->route('stock-transfers.requests.show', $stockTransferRequest)
            ->with('success', 'تم تأكيد استلام الشحنة وإيداعها في عهدة القسم بنجاح.');
    }

    private function generateBatchBarcode($productId)
    {
        $prefix = "B{$productId}";
        $date = now()->format('ymd');
        $random = strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $barcode = "{$prefix}-{$date}-{$random}";

        if (StockBatch::where('internal_barcode', $barcode)->exists()) {
            return $this->generateBatchBarcode($productId);
        }

        return $barcode;
    }
}
