<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Location;
use App\Models\StockTransferRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        $transferRequests = StockTransferRequest::with(['fromLocation', 'toLocation', 'requestedBy', 'approvedBy', 'receivedBy'])
            ->where(function ($q) use ($location) {
                $q->where('to_location_id', $location->id)
                    ->orWhere('from_location_id', $location->id);
            })
            ->latest()
            ->take(25)
            ->get();

        $mainLocation = Location::where('type', 'main')->first();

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
            'pending_transfers_count' => $pendingTransfersCount,
        ];

        return view('department-store.show', compact(
            'location',
            'activeBatches',
            'transferRequests',
            'mainLocation',
            'stats',
            'config'
        ));
    }
}
