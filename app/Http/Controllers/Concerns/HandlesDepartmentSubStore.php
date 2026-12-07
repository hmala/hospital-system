<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Location;
use App\Models\LocationCustodianHistory;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\StockTransferRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

trait HandlesDepartmentSubStore
{
    /**
     * إعدادات المخزن الفرعي الخاصة بالقسم (الصلاحية، العناوين، المسارات، الأدوار).
     */
    abstract protected function storeConfig(): array;

    /**
     * تحديد موقع المخزن الفرعي للمستخدم.
     */
    abstract protected function resolveStoreForUser(User $user, bool $createIfMissing = true): ?Location;

    protected function authorizeDepartmentStore(): User
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        $config = $this->storeConfig();
        $canAccess = $user->can($config['permission'])
            || $user->can('manage inventory')
            || $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->role === 'admin';

        if (! $canAccess) {
            abort(403, $config['forbidden_message']);
        }

        return $user;
    }

    protected function isStoreAdmin(User $user): bool
    {
        return $user->can('manage inventory')
            || $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->role === 'admin';
    }

    protected function ensureAuthorizedDepartmentLocation(User $user, Location $location): void
    {
        if ($this->isStoreAdmin($user)) {
            return;
        }

        $allowedStore = $this->resolveStoreForUser($user, false);
        if (! $allowedStore || $location->id !== $allowedStore->id) {
            abort(403, 'غير مصرح لك بالوصول لمخازن أقسام أخرى خارج مخزن عهدتك المعتمد.');
        }
    }

    public function index(Request $request): View
    {
        $user = $this->authorizeDepartmentStore();
        $location = $this->resolveStoreForUser($user, true);

        return $this->renderStoreView($request, $location);
    }

    public function show(Request $request, Location $location): View
    {
        $user = $this->authorizeDepartmentStore();
        $this->ensureAuthorizedDepartmentLocation($user, $location);

        return $this->renderStoreView($request, $location);
    }

    protected function renderStoreView(Request $request, Location $location): View
    {
        $config = $this->storeConfig();

        $location->load([
            'custodian',
            'staff',
            'custodianHistories.user',
            'custodianHistories.assignedBy',
            'stockBatches.product',
        ]);

        $activeBatches = $location->stockBatches
            ->where('current_qty', '>', 0)
            ->sortBy('expiry_date')
            ->values();

        $fromDate = trim((string) $request->query('from_date', ''));
        $toDate = trim((string) $request->query('to_date', ''));

        $movementsQuery = StockMovement::with([
            'batch.product',
            'user',
        ])
            ->where('from_location_id', $location->id)
            ->whereIn('type', ['dispense', 'issue_to_patient', 'transfer']);

        if ($fromDate !== '') {
            $movementsQuery->whereDate('created_at', '>=', $fromDate);
        }

        if ($toDate !== '') {
            $movementsQuery->whereDate('created_at', '<=', $toDate);
        }

        $movements = $movementsQuery->latest()->paginate(20)->withQueryString();

        $transferRequests = StockTransferRequest::with(['fromLocation', 'toLocation', 'requestedBy', 'approvedBy', 'receivedBy'])
            ->where(function ($q) use ($location) {
                $q->where('to_location_id', $location->id)
                    ->orWhere('from_location_id', $location->id);
            })
            ->latest()
            ->take(25)
            ->get();

        $mainLocation = Location::where('type', 'main')->first();

        $staffRoles = $config['staff_roles'];
        $availableStaff = User::where(function ($q) use ($staffRoles) {
            $q->whereHas('roles', fn ($rq) => $rq->whereIn('name', $staffRoles))
                ->orWhereIn('role', $staffRoles);
        })
            ->where('is_active', true)
            ->with('location')
            ->orderBy('name')
            ->get();

        $monthlyConsumptionStats = StockMovement::where('from_location_id', $location->id)
            ->whereIn('type', ['dispense', 'issue_to_patient'])
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->selectRaw('count(*) as count, COALESCE(sum(quantity), 0) as total_qty')
            ->first();

        $pendingTransfersCount = $transferRequests
            ->where('to_location_id', $location->id)
            ->whereIn('status', ['pending', 'approved'])
            ->count();

        $lowStockCount = $activeBatches->filter(function ($batch) {
            $threshold = max(1, (int) ($batch->product?->alert_quantity ?? 5));

            return $batch->current_qty <= $threshold;
        })->count();

        $expiringSoonCount = $activeBatches->filter(function ($batch) {
            return $batch->expiry_date && \Carbon\Carbon::parse($batch->expiry_date)->lte(now()->addDays(60));
        })->count();

        $stats = [
            'total_items_in_stock' => (int) $activeBatches->sum('current_qty'),
            'unique_products' => $activeBatches->pluck('product_id')->unique()->count(),
            'low_stock_count' => $lowStockCount,
            'expiring_soon_count' => $expiringSoonCount,
            'monthly_consumptions_count' => (int) ($monthlyConsumptionStats->count ?? 0),
            'monthly_consumptions_qty' => (int) ($monthlyConsumptionStats->total_qty ?? 0),
            'pending_transfers_count' => $pendingTransfersCount,
        ];

        return view('department-store.show', compact(
            'location',
            'activeBatches',
            'movements',
            'transferRequests',
            'mainLocation',
            'availableStaff',
            'stats',
            'fromDate',
            'toDate',
            'config'
        ));
    }

    public function dispenseDepartmentItem(Request $request, Location $location): RedirectResponse
    {
        $user = $this->authorizeDepartmentStore();
        $this->ensureAuthorizedDepartmentLocation($user, $location);
        $config = $this->storeConfig();

        $validated = $request->validate([
            'batch_id' => 'required|exists:stock_batches,id',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:500',
        ], [
            'batch_id.required' => 'يرجى اختيار المادة من رصيد المخزن.',
            'quantity.required' => 'يرجى تحديد الكمية المصروفة.',
            'quantity.min' => 'الكمية المصروفة يجب أن تكون 1 على الأقل.',
        ]);

        try {
            DB::transaction(function () use ($validated, $location, $user, $config) {
                $batch = StockBatch::with('product')
                    ->where('id', $validated['batch_id'])
                    ->where('location_id', $location->id)
                    ->lockForUpdate()
                    ->first();

                if (! $batch) {
                    throw new \Exception('الوجبة المحددة غير موجودة في رصيد هذا المخزن.');
                }

                if ($batch->current_qty < $validated['quantity']) {
                    throw new \Exception("الكمية المطلوبة ({$validated['quantity']}) تتجاوز الرصيد المتوفر في المخزن ({$batch->current_qty}).");
                }

                $batch->decrement('current_qty', $validated['quantity']);

                $notes = $config['dispense_note_prefix'];
                if (! empty($validated['notes'])) {
                    $notes .= ' | '.trim($validated['notes']);
                }

                StockMovement::create([
                    'batch_id' => $batch->id,
                    'from_location_id' => $location->id,
                    'to_location_id' => null,
                    'quantity' => $validated['quantity'],
                    'type' => 'dispense',
                    'user_id' => $user->id,
                    'notes' => $notes,
                ]);
            });

            return redirect()->back()
                ->with('success', $config['dispense_success_message']);
        } catch (\Throwable $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    public function assignCustodian(Request $request, Location $location): RedirectResponse
    {
        $user = $this->authorizeDepartmentStore();
        $this->ensureAuthorizedDepartmentLocation($user, $location);
        $config = $this->storeConfig();

        $validated = $request->validate([
            'custodian_id' => 'required|exists:users,id',
            'notes' => 'nullable|string|max:500',
            'sync_user_location' => 'nullable|boolean',
        ], [
            'custodian_id.required' => 'يرجى اختيار الموظف المسؤول عن العهدة.',
            'custodian_id.exists' => 'المستخدم المختار غير موجود بالسجلات.',
        ]);

        $newCustodian = User::findOrFail($validated['custodian_id']);
        $previousCustodian = $location->custodian;

        $location->update([
            'custodian_id' => $newCustodian->id,
        ]);

        if ($request->boolean('sync_user_location')) {
            $newCustodian->update(['location_id' => $location->id]);
        }

        LocationCustodianHistory::create([
            'location_id' => $location->id,
            'user_id' => $newCustodian->id,
            'assigned_by' => $user->id,
            'assigned_at' => now(),
            'notes' => $validated['notes'] ?: ($previousCustodian
                ? "نقل عهدة {$config['department_label']} من ({$previousCustodian->name}) إلى ({$newCustodian->name})"
                : "تكليف رسمي بعهدة {$config['department_label']} لـ ({$newCustodian->name})"),
        ]);

        return redirect()->back()
            ->with('success', "تم تعيين ({$newCustodian->name}) مسؤولاً رسمياً عن عهدة ({$location->name}) بنجاح.");
    }
}
