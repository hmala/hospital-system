@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <!-- Header Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-lg" style="background: linear-gradient(135deg, #0ea5e9 0%, #3b82f6 100%); border-radius: 20px;">
                <div class="card-body p-4 text-white">
                    <div class="d-flex justify-content-between align-items-center flex-column flex-md-row gap-3">
                        <div>
                            <h2 class="mb-1 fw-bold">
                                <i class="fas fa-balance-scale me-3"></i>إدارة الرصيد الافتتاحي للمخزون
                            </h2>
                            <p class="mb-0 opacity-75">إثبات الأرصدة التأسيسية للمواد في المستودع والمخازن بدون فواتير مشتريات تجارية</p>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="{{ route('inventory.index') }}" class="btn btn-light text-primary px-3 py-2 rounded-pill fw-bold">
                                <i class="fas fa-boxes me-1"></i>المستودع العام
                            </a>
                            <a href="{{ route('inventory.opening-balance.create') }}" class="btn btn-warning text-dark px-4 py-2 rounded-pill fw-bold shadow-sm">
                                <i class="fas fa-plus-circle me-1"></i>إضافة رصيد افتتاحي
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success border-0 shadow-sm rounded-3 mb-4 d-flex align-items-center">
        <i class="fas fa-check-circle fs-4 me-3"></i>
        <div>{{ session('success') }}</div>
    </div>
    @endif

    @if(session('error'))
    <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-4 d-flex align-items-center">
        <i class="fas fa-exclamation-circle fs-4 me-3"></i>
        <div>{{ session('error') }}</div>
    </div>
    @endif

    @if($canMigrateLegacy && $legacyPurchase)
    <!-- Banner for Migrating Purchase 7 -->
    <div class="card border-0 shadow-sm mb-4 bg-light-warning border-start border-warning border-5" style="border-radius: 12px; background: #fffbeb;">
        <div class="card-body p-4 d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold text-warning-emphasis mb-1">
                    <i class="fas fa-magic me-2"></i>ترحيل الفاتورة التأسيسية رقم {{ $legacyPurchase->invoice_number }} (#{{ $legacyPurchase->id }})
                </h5>
                <p class="mb-0 text-muted">
                    يوجد <strong>{{ $legacyUnmigratedCount }}</strong> وجبة مواد مسجلة كفاتورة شراء ورقية (رقم 0). يمكنك تحويلها تلقائياً إلى <strong>رصيد افتتاحي رسمي</strong> لحمايتها من التضارب المحاسبي وحماية كميات الأقسام.
                </p>
            </div>
            <form action="{{ route('inventory.opening-balance.migrate', $legacyPurchase) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من ترحيل جميع مواد هذه الفاتورة لتصبح أرصدة افتتاحية رسمية؟');">
                @csrf
                <button type="submit" class="btn btn-warning px-4 py-2 rounded-pill fw-bold text-dark text-nowrap shadow-sm">
                    <i class="fas fa-arrow-right-arrow-left me-2"></i>ترحيل الفاتورة إلى رصيد افتتاحي
                </button>
            </form>
        </div>
    </div>
    @endif

    <!-- Stats Cards -->
    <div class="row mb-4 g-3">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 15px;">
                <div class="card-body p-3 text-center">
                    <div class="bg-primary-subtle text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-2" style="width: 50px; height: 50px;">
                        <i class="fas fa-cubes fs-5"></i>
                    </div>
                    <h3 class="mb-0 fw-bold text-primary">{{ number_format($totalItemsCount) }}</h3>
                    <small class="text-muted">عدد المواد المسجلة</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 15px;">
                <div class="card-body p-3 text-center">
                    <div class="bg-info-subtle text-info rounded-circle d-inline-flex align-items-center justify-content-center mb-2" style="width: 50px; height: 50px;">
                        <i class="fas fa-layer-group fs-5"></i>
                    </div>
                    <h3 class="mb-0 fw-bold text-info">{{ number_format($totalInitialQty) }}</h3>
                    <small class="text-muted">إجمالي الكمية التأسيسية</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 15px;">
                <div class="card-body p-3 text-center">
                    <div class="bg-success-subtle text-success rounded-circle d-inline-flex align-items-center justify-content-center mb-2" style="width: 50px; height: 50px;">
                        <i class="fas fa-warehouse fs-5"></i>
                    </div>
                    <h3 class="mb-0 fw-bold text-success">{{ number_format($totalCurrentQty) }}</h3>
                    <small class="text-muted">المتبقي حالياً بالمستودع</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 15px;">
                <div class="card-body p-3 text-center">
                    <div class="bg-secondary-subtle text-secondary rounded-circle d-inline-flex align-items-center justify-content-center mb-2" style="width: 50px; height: 50px;">
                        <i class="fas fa-coins fs-5"></i>
                    </div>
                    <h3 class="mb-0 fw-bold text-secondary">{{ number_format($totalCostValue, 0) }} <small class="fs-6">د.ع</small></h3>
                    <small class="text-muted">القيمة التأسيسية الإجمالية</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Table -->
    <div class="card border-0 shadow-lg" style="border-radius: 15px;">
        <div class="card-header bg-light border-0 py-3" style="border-radius: 15px 15px 0 0;">
            <form method="GET" action="{{ route('inventory.opening-balance.index') }}" class="row g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                        <input type="text" name="search" class="form-control border-start-0" placeholder="بحث بالاسم، الكود، الباركود، أو اللوت..." value="{{ $search }}">
                    </div>
                </div>
                <div class="col-md-4">
                    <select name="location_id" class="form-select" onchange="this.form.submit()">
                        <option value="all">جميع المخازن والردهات</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc->id }}" {{ (string)$locationId === (string)$loc->id ? 'selected' : '' }}>
                                {{ $loc->name }} ({{ $loc->type === 'main' ? 'المخزن الرئيسي' : 'فرعي' }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary px-3 rounded-pill fw-bold w-100">
                        <i class="fas fa-filter me-1"></i>تصفية
                    </button>
                    @if($search || $locationId)
                        <a href="{{ route('inventory.opening-balance.index') }}" class="btn btn-outline-secondary rounded-pill px-3" title="إعادة تعيين">
                            <i class="fas fa-times"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 50px;">#</th>
                            <th>المادة</th>
                            <th>الموقع / المخزن</th>
                            <th class="text-center">الكمية التأسيسية</th>
                            <th class="text-center fw-bold" style="background-color: #d1fae5; color: #065f46; border-inline: 2px solid #10b981;">
                                <i class="fas fa-warehouse me-1"></i>المتبقي بالمخزن
                            </th>
                            <th class="text-center">المحول للأقسام</th>
                            <th>سعر التكلفة</th>
                            <th>القيمة التأسيسية</th>
                            <th>تاريخ الصلاحية</th>
                            <th>الباركود</th>
                            <th class="text-center" style="width: 110px;">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($batches as $idx => $batch)
                        @php
                            $committedOutside = max(0, (int)$batch->initial_qty - (int)$batch->current_qty);
                            $rowSubtotal = (float)$batch->initial_qty * (float)$batch->cost_price;
                        @endphp
                        <tr>
                            <td class="text-center text-muted fw-bold">{{ $batches->firstItem() + $idx }}</td>
                            <td>
                                <div class="fw-bold text-dark">{{ $batch->product?->name ?? 'غير محدد' }}</div>
                                <small class="text-muted">كود: <code>{{ $batch->product?->code ?? '-' }}</code> | الوحدة: {{ $batch->product?->unit ?? '-' }}</small>
                            </td>
                            <td>
                                <span class="badge {{ $batch->location?->type === 'main' ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-secondary-subtle text-dark' }} px-2 py-1 rounded-pill">
                                    {{ $batch->location?->name ?? 'غير محدد' }}
                                </span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-primary fs-6 px-3 py-1 rounded-pill">{{ $batch->initial_qty }}</span>
                            </td>
                            <td class="text-center" style="background-color: {{ $batch->current_qty > 0 ? '#ecfdf5' : '#fef2f2' }}; border-inline: 2px solid {{ $batch->current_qty > 0 ? '#6ee7b7' : '#fca5a5' }};">
                                <span class="badge {{ $batch->current_qty > 0 ? 'bg-success' : 'bg-danger' }} fs-6 px-3 py-1 rounded-pill shadow-xs">
                                    {{ $batch->current_qty }}
                                </span>
                            </td>
                            <td class="text-center">
                                @if($committedOutside > 0)
                                    <span class="badge bg-warning text-dark px-2 py-1 rounded-pill" title="تم تحويلها للأقسام أو صرفها">
                                        <i class="fas fa-share me-1"></i>{{ $committedOutside }}
                                    </span>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td class="fw-bold">{{ number_format($batch->cost_price, 2) }} <small class="text-muted">د.ع</small></td>
                            <td class="fw-bold text-secondary">{{ number_format($rowSubtotal, 0) }} <small class="text-muted">د.ع</small></td>
                            <td>
                                @if($batch->expiry_date)
                                    <span class="badge {{ $batch->expiry_date->isPast() ? 'bg-danger' : ($batch->expiry_date->diffInMonths(now()) <= 3 ? 'bg-warning text-dark' : 'bg-light text-dark') }} px-2 py-1 rounded-pill">
                                        {{ $batch->expiry_date->format('Y-m-d') }}
                                    </span>
                                @else
                                    <span class="text-muted">غير محدد</span>
                                @endif
                            </td>
                            <td>
                                <code>{{ $batch->internal_barcode }}</code>
                                @if($batch->manufacturer_lot_number)
                                    <div class="small text-muted">لوت: {{ $batch->manufacturer_lot_number }}</div>
                                @endif
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <a href="{{ route('inventory.opening-balance.edit', $batch) }}" class="btn btn-sm btn-outline-primary rounded-circle p-2" title="تعديل الرصيد">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    @if($committedOutside == 0)
                                    <form action="{{ route('inventory.opening-balance.destroy', $batch) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا البند من الرصيد الافتتاحي؟');" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-circle p-2" title="حذف">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                    @else
                                    <button class="btn btn-sm btn-light text-muted rounded-circle p-2" disabled title="لا يمكن الحذف لتحويل مواد للأقسام">
                                        <i class="fas fa-lock"></i>
                                    </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="11" class="text-center py-5">
                                <div class="text-muted">
                                    <i class="fas fa-box-open fs-1 mb-3 text-secondary opacity-50"></i>
                                    <h5>لا توجد أرصدة افتتاحية مسجلة حتى الآن</h5>
                                    <p class="mb-3">يمكنك إضافة رصيد افتتاحي جديد أو ترحيل الفاتورة التأسيسية السابقة</p>
                                    <a href="{{ route('inventory.opening-balance.create') }}" class="btn btn-primary rounded-pill px-4">
                                        <i class="fas fa-plus-circle me-1"></i>إضافة رصيد افتتاحي الآن
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($batches->hasPages())
        <div class="card-footer bg-light border-0 py-3">
            <div class="d-flex justify-content-center">
                {{ $batches->links() }}
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
