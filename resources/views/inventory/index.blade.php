@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <!-- Modern Compact Header & Toolbar -->
    <div class="card border shadow-xs rounded-4 bg-white mb-3">
        <div class="card-body p-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center" style="width: 46px; height: 46px;">
                        <i class="fas fa-warehouse fs-5"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h4 class="mb-0 fw-bold text-dark">إدارة المخزون</h4>
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle rounded-pill px-2.5 py-1" style="font-size: 0.75rem;">
                                {{ $totalProductsCount }} مادة
                            </span>
                            @if($selectedLocation)
                                <span class="badge bg-info bg-opacity-10 text-info border border-info-subtle rounded-pill px-2.5 py-1" style="font-size: 0.75rem;">
                                    {{ $selectedLocation->name }}
                                </span>
                            @endif
                        </div>
                        <small class="text-muted">مراقبة أرصدة المواد والدفعات والتنبيهات في جميع المخازن</small>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <a href="{{ route('inventory.print', ['location_id' => $locationId, 'search' => $search]) }}" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                        <i class="fas fa-print me-1"></i>طباعة تقرير الموجودات
                    </a>
                    <a href="{{ route('inventory.opening-balance.index') }}" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold">
                        <i class="fas fa-balance-scale me-1"></i>الرصيد الافتتاحي
                    </a>
                    <a href="{{ route('inventory.expiring') }}" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold">
                        <i class="fas fa-calendar-times me-1"></i>الصلاحية
                    </a>
                    <a href="{{ route('inventory.low_stock') }}" class="btn btn-sm btn-outline-warning text-dark rounded-pill px-3 fw-semibold">
                        <i class="fas fa-chart-line me-1"></i>المنخفض
                    </a>
                    @if(!$selectedLocation || $selectedLocation->type !== 'sub')
                        <a href="{{ route('barcodes.all', ['location_id' => $locationId]) }}" target="_blank" class="btn btn-sm btn-outline-dark rounded-pill px-3 fw-semibold">
                            <i class="fas fa-barcode me-1"></i>طباعة الباركود
                        </a>
                        <a href="{{ route('purchases.create') }}" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold shadow-xs">
                            <i class="fas fa-plus me-1"></i>توريد جديد
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Compact Stats Strip -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border shadow-xs rounded-4 bg-white h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold d-block">إجمالي المواد</span>
                        <h4 class="mb-0 fw-bold text-primary">{{ number_format($totalProductsCount) }}</h4>
                    </div>
                    <div class="rounded-3 bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        <i class="fas fa-boxes"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border shadow-xs rounded-4 bg-white h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold d-block">مواد متوفرة</span>
                        <h4 class="mb-0 fw-bold text-success">{{ number_format($availableProductsCount) }}</h4>
                    </div>
                    <div class="rounded-3 bg-success bg-opacity-10 text-success d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border shadow-xs rounded-4 bg-white h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold d-block">تحت التنبيه</span>
                        <h4 class="mb-0 fw-bold text-warning">{{ number_format($lowStockCount) }}</h4>
                    </div>
                    <div class="rounded-3 bg-warning bg-opacity-10 text-warning d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border shadow-xs rounded-4 bg-white h-100">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-semibold d-block">نقص حاد</span>
                        <h4 class="mb-0 fw-bold text-danger">{{ number_format($criticalStockCount) }}</h4>
                    </div>
                    <div class="rounded-3 bg-danger bg-opacity-10 text-danger d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        <i class="fas fa-times-circle"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="row">
        <div class="col-12">
            <div class="card border shadow-xs rounded-4 bg-white">
                <div class="card-body p-3">
                    <!-- Search & Filter Form -->
                    <form method="GET" action="{{ route('inventory.index') }}" class="row g-2 align-items-end mb-3 pb-3 border-bottom">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-muted mb-1">البحث في المواد</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0 text-muted">
                                    <i class="fas fa-search"></i>
                                </span>
                                <input type="text" name="search" class="form-control bg-light border-start-0" placeholder="ابحث باسم المادة، الباركود، رقم الدفعة، التصنيف..." value="{{ request('search') }}">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted mb-1">المخزن</label>
                            <select name="location_id" class="form-select form-select-sm bg-light" onchange="this.form.submit()">
                                <option value="">جميع المخازن</option>
                                @foreach($locations as $location)
                                    <option value="{{ $location->id }}" {{ $locationId == $location->id ? 'selected' : '' }}>{{ $location->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-center gap-2">
                            <button type="submit" class="btn btn-sm btn-primary px-4 rounded-pill fw-bold flex-grow-1">
                                <i class="fas fa-search me-1"></i>بحث
                            </button>
                            @if(request('search') || request('location_id'))
                                <a href="{{ route('inventory.index', ['location_id' => '']) }}" class="btn btn-sm btn-outline-secondary px-3 rounded-pill" title="إلغاء التصفية">
                                    <i class="fas fa-undo"></i>
                                </a>
                            @endif
                        </div>
                    </form>

                    @if(request('search') || $selectedLocation)
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <span class="text-muted small fw-semibold">الفلاتر النشطة:</span>
                            @if(request('search'))
                                <span class="badge bg-primary px-3 py-2 rounded-pill fs-6">
                                    كلمة البحث: {{ request('search') }}
                                    <a href="{{ route('inventory.index', array_merge(request()->except('search'))) }}" class="text-white ms-2 text-decoration-none">&times;</a>
                                </span>
                            @endif
                            @if($selectedLocation)
                                <span class="badge bg-secondary px-3 py-2 rounded-pill fs-6">
                                    المخزن: {{ $selectedLocation->name }}
                                    <a href="{{ route('inventory.index', array_merge(request()->except('location_id'), ['location_id' => ''])) }}" class="text-white ms-2 text-decoration-none">&times;</a>
                                </span>
                            @endif
                        </div>
                    @endif

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="inventoryTable">
                            <thead class="table-light">
                                <tr>
                                    <th class="border-0 fw-bold">
                                        <i class="fas fa-box me-2 text-primary"></i>المادة
                                    </th>
                                    <th class="border-0 fw-bold">
                                        <i class="fas fa-tag me-2 text-primary"></i>التصنيف
                                    </th>
                                    <th class="border-0 fw-bold">
                                        <i class="fas fa-balance-scale me-2 text-primary"></i>الوحدة
                                    </th>
                                    <th class="border-0 fw-bold text-center">
                                        <i class="fas fa-hashtag me-2 text-primary"></i>الرصيد الحالي
                                    </th>
                                    <th class="border-0 fw-bold text-center">
                                        <i class="fas fa-barcode me-2 text-primary"></i>الباركود
                                    </th>
                                    <th class="border-0 fw-bold text-center">
                                        <i class="fas fa-layer-group me-2 text-primary"></i>عدد الدفعات
                                    </th>
                                    <th class="border-0 fw-bold text-center">
                                        <i class="fas fa-clock me-2 text-primary"></i>قابل للتلف
                                    </th>
                                    <th class="border-0 fw-bold text-center">
                                        <i class="fas fa-exclamation-circle me-2 text-primary"></i>الحالة
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($products as $product)
                                    @php
                                        $totalQty = $product->stockBatches->sum('current_qty');
                                        $batchesCount = $product->stockBatches->count();
                                        $statusBadge = '';

                                        if ($selectedLocation && $selectedLocation->type === 'sub') {
                                            $statusBadge = '<span class="badge bg-secondary rounded-pill px-3 py-2">بدون تنبيه</span>';
                                        } else {
                                            $alertQty = $product->getAlertQuantityForLocation($locationId) ?: 0;
                                            $reorderLevel = $product->getReorderLevelForLocation($locationId) ?: 0;

                                            if ($totalQty <= $reorderLevel) {
                                                $statusBadge = '<span class="badge bg-danger rounded-pill px-3 py-2"><i class="fas fa-times-circle me-1"></i>نقص</span>';
                                            } elseif ($totalQty <= $alertQty) {
                                                $statusBadge = '<span class="badge rounded-pill px-3 py-2" style="background-color: #ffc107; color: #212529;"><i class="fas fa-exclamation-triangle me-1"></i>على الحافة</span>';
                                            } else {
                                                $statusBadge = '<span class="badge bg-success rounded-pill px-3 py-2"><i class="fas fa-check-circle me-1"></i>مستقر</span>';
                                            }
                                        }
                                    @endphp
                                    <tr class="inventory-row" style="transition: all 0.2s ease;">
                                        <td class="fw-semibold">{{ $product->name }}</td>
                                        <td>
                                            <span class="badge bg-light text-dark px-3 py-1 rounded-pill">{{ $product->category }}</span>
                                        </td>
                                        <td>{{ $product->unit }}</td>
                                        <td class="text-center">
                                            <span class="badge bg-primary fs-6 px-3 py-2 rounded-pill">{{ $totalQty }}</span>
                                        </td>
                                        <td class="text-center">
                                            @if($batch = $product->stockBatches->first())
                                                <div class="mb-2">
                                                    <span class="badge bg-secondary px-3 py-2 rounded-pill">
                                                        {{ $batch->internal_barcode }}
                                                    </span>
                                                </div>
                                                <a href="{{ route('barcodes.show', $batch) }}" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill">
                                                    <i class="fas fa-print me-1"></i>طباعة
                                                </a>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-info px-3 py-2 rounded-pill">{{ $batchesCount }}</span>
                                        </td>
                                        <td class="text-center">
                                            @if($product->is_perishable)
                                                <span class="badge bg-warning text-dark px-3 py-2 rounded-pill">
                                                    <i class="fas fa-clock me-1"></i>نعم
                                                </span>
                                            @else
                                                <span class="badge bg-secondary px-3 py-2 rounded-pill">
                                                    <i class="fas fa-infinity me-1"></i>لا
                                                </span>
                                            @endif
                                        </td>
                                        <td class="text-center">{!! $statusBadge !!}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if($products->isEmpty())
                        <div class="text-center py-5">
                            <div class="bg-light rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 80px; height: 80px;">
                                <i class="fas fa-box-open text-muted fs-1"></i>
                            </div>
                            <h5 class="text-muted">لا توجد مواد في المخزون</h5>
                            <p class="text-muted">ابدأ بإضافة توريد جديد للمخزون</p>
                            <a href="{{ route('purchases.create') }}" class="btn btn-primary px-4 py-2 rounded-pill">
                                <i class="fas fa-plus me-2"></i>إضافة توريد
                            </a>
                        </div>
                    @else
                        <div class="mt-4 d-flex justify-content-center">
                            {{ $products->links() }}
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const tableRows = document.querySelectorAll('.inventory-row');

        // Table row hover effects
        tableRows.forEach(row => {
            row.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-2px)';
                this.style.boxShadow = '0 4px 15px rgba(0,0,0,0.1)';
                this.style.transition = 'all 0.2s ease';
            });

            row.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0)';
                this.style.boxShadow = 'none';
            });
        });

        // Stats cards animation
        const statsCards = document.querySelectorAll('.card-body .bg-primary, .card-body .bg-success, .card-body .bg-warning, .card-body .bg-danger');
        statsCards.forEach((card, index) => {
            card.style.animation = `fadeInUp 0.6s ease-out ${index * 0.1}s both`;
        });

        // Badge animations
        const badges = document.querySelectorAll('.badge');
        badges.forEach(badge => {
            badge.addEventListener('mouseenter', function() {
                this.style.transform = 'scale(1.05)';
                this.style.transition = 'all 0.2s ease';
            });

            badge.addEventListener('mouseleave', function() {
                this.style.transform = 'scale(1)';
            });
        });

        // Status color coding for better visibility
        const statusBadges = document.querySelectorAll('.badge');
        statusBadges.forEach(badge => {
            if (badge.classList.contains('bg-danger')) {
                badge.style.animation = 'pulse 2s infinite';
            } else if (badge.classList.contains('bg-warning')) {
                badge.style.animation = 'pulse 3s infinite';
            }
        });
    });
</script>

<style>
    .card {
        transition: all 0.3s ease;
    }

    .card:hover {
        transform: translateY(-2px);
        box-shadow: 0 15px 35px rgba(0,0,0,0.1) !important;
    }

    .table-hover tbody tr:hover {
        background-color: rgba(102, 126, 234, 0.05);
    }

    .btn {
        transition: all 0.3s ease;
    }

    .btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.15);
    }

    .input-group-text {
        border-radius: 10px 0 0 10px;
    }

    .form-control, .form-select {
        border-radius: 0 10px 10px 0;
        transition: all 0.3s ease;
    }

    .form-control:focus, .form-select:focus {
        transform: translateY(-2px);
        box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
    }

    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(30px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes pulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.05); }
        100% { transform: scale(1); }
    }

    .badge {
        transition: all 0.2s ease;
        cursor: default;
    }

    .badge:hover {
        transform: scale(1.05);
    }

    /* Status row highlighting */
    .table-danger {
        background-color: rgba(220, 53, 69, 0.1) !important;
        border-left: 4px solid #dc3545;
    }

    .table-warning {
        background-color: rgba(255, 193, 7, 0.1) !important;
        border-left: 4px solid #ffc107;
    }

    .table-success {
        background-color: rgba(25, 135, 84, 0.1) !important;
        border-left: 4px solid #198754;
    }

    .table-light {
        background-color: rgba(248, 249, 250, 0.5) !important;
        border-left: 4px solid #6c757d;
    }

    /* Custom scrollbar */
    ::-webkit-scrollbar {
        width: 8px;
    }

    ::-webkit-scrollbar-track {
        background: #f1f1f1;
        border-radius: 10px;
    }

    ::-webkit-scrollbar-thumb {
        background: linear-gradient(45deg, #667eea, #764ba2);
        border-radius: 10px;
    }

    ::-webkit-scrollbar-thumb:hover {
        background: linear-gradient(45deg, #5a6fd8, #6a4190);
    }
</style>
@endsection
