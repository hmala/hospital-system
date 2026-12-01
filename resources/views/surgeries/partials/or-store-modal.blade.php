@if($canViewOrStoreTab && $orCurrentLocation)
<div class="modal fade" id="orStoreModal" tabindex="-1" aria-labelledby="orStoreModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-light border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="orStoreModalLabel">
                    <i class="fas fa-warehouse text-warning"></i>
                    <span>{{ __('مخزن وعُهدة العمليات:') }} {{ $orCurrentLocation->name }}</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                {{-- OR Store Top Action Header --}}
                <div class="card border-0 shadow-sm rounded-4 mb-4" style="background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);">
                    <div class="card-body p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3 flex-wrap">
                            <div class="rounded-circle bg-warning bg-opacity-25 text-warning-emphasis d-flex align-items-center justify-content-center shadow-xs" style="width: 48px; height: 48px;">
                                <i class="fas fa-boxes fa-lg"></i>
                            </div>
                            <div>
                                <h6 class="mb-1 fw-bold text-dark">دولاب ومخزن: {{ $orCurrentLocation->name }}</h6>
                                <p class="text-muted small mb-0 d-flex flex-wrap align-items-center gap-2">
                                    <span>{{ __('المسؤول عن العهدة:') }}</span>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5">
                                        <i class="fas fa-check-circle me-1"></i> {{ __('حسابك مخول بالطلب والصرف') }}
                                    </span>
                                    <span>{{ __('• إجمالي المواد المتوفرة:') }} <strong class="text-primary">{{ $orStockBatches->sum('current_qty') }}</strong> {{ __('وحدة') }}</span>
                                </p>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <a href="{{ route('stock-transfers.create', ['to_location_id' => $orCurrentLocation->id]) }}" class="btn btn-warning rounded-pill px-3 py-2 fw-bold shadow-sm text-dark">
                                <i class="fas fa-plus-circle me-1"></i> {{ __('+ طلب تعزيز مواد') }}
                            </a>
                            <a href="{{ route('stock-transfers.returns.create', ['from_location_id' => $orCurrentLocation->id, 'from_surgery' => 1]) }}" class="btn btn-outline-danger rounded-pill px-3 py-2 fw-bold shadow-xs">
                                <i class="fas fa-undo-alt me-1"></i> {{ __('إرجاع عهدة للمخزن الرئيسي') }}
                            </a>
                            <a href="{{ route('stock-transfers.requests.index') }}" class="btn btn-outline-secondary rounded-pill px-3 py-2 shadow-xs">
                                <i class="fas fa-history me-1"></i> {{ __('سجل الطلبيات') }}
                            </a>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    {{-- OR Stock Inventory Table --}}
                    <div class="col-lg-8">
                        <div class="card border rounded-4 shadow-xs h-100 bg-white">
                            <div class="card-header bg-white py-3 px-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="fas fa-boxes text-primary fs-5"></i>
                                    <h6 class="mb-0 fw-bold text-dark">{{ __('المستلزمات والأدوية المتوفرة في عهدة العمليات') }}</h6>
                                </div>
                                <span class="badge bg-primary text-white rounded-pill px-3 py-1" id="orStockItemsCountBadge">{{ $orStockBatches->count() }} مادة</span>
                            </div>

                            {{-- Live Search & Category Filters --}}
                            <div class="p-3 bg-light border-bottom">
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-5">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                            <input type="text" id="orStockSearchInput" class="form-control bg-white border-start-0 ps-0" placeholder="{{ __('بحث باسم المادة، الباركود، أو رقم الوجبة...') }}">
                                            <button class="btn btn-outline-secondary border-start-0 bg-white" type="button" id="clearOrStockSearch" style="display:none;">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-md-7 d-flex align-items-center gap-1 flex-wrap justify-content-md-end">
                                        <span class="text-muted small me-1">{{ __('تصفية:') }}</span>
                                        <button type="button" class="btn btn-xs btn-dark rounded-pill px-2 py-1 or-stock-filter-btn active" data-filter="all">{{ __('الكل') }}</button>
                                        <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-1 or-stock-filter-btn" data-filter="supplies">{{ __('مستلزمات') }}</button>
                                        <button type="button" class="btn btn-xs btn-outline-info rounded-pill px-2 py-1 or-stock-filter-btn" data-filter="medicines">{{ __('أدوية/أخرى') }}</button>
                                        <button type="button" class="btn btn-xs btn-outline-warning rounded-pill px-2 py-1 or-stock-filter-btn" data-filter="low">{{ __('نفاد') }}</button>
                                        <button type="button" class="btn btn-xs btn-outline-danger rounded-pill px-2 py-1 or-stock-filter-btn" data-filter="expiring">{{ __('قريبة الانتهاء') }}</button>
                                    </div>
                                </div>
                            </div>

                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0" id="orStockTable">
                                        <thead class="table-light">
                                            <tr>
                                                <th class="py-2 px-3">{{ __('المادة / المستلزم') }}</th>
                                                <th class="py-2 text-center">{{ __('الرصيد الحالي') }}</th>
                                                <th class="py-2 text-center">{{ __('تاريخ الصلاحية') }}</th>
                                                <th class="py-2 text-center">{{ __('رقم الوجبة') }}</th>
                                                <th class="py-2 text-center">{{ __('الحالة') }}</th>
                                                <th class="py-2 text-center" style="width: 100px;">{{ __('إجراء') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody id="orStockTableBody">
                                            @forelse($orStockBatches as $batch)
                                                @php
                                                    $isExpiringSoon = $batch->expiry_date && $batch->expiry_date->diffInDays(now()) <= 60;
                                                    $isLowStock = $batch->current_qty <= ($batch->product?->alert_quantity ?? 5);
                                                    $isSupply = $batch->product?->isSupply() ?? false;
                                                    $isMedicine = ! $isSupply;
                                                @endphp
                                                <tr class="or-stock-row"
                                                    data-name="{{ mb_strtolower($batch->product?->name ?? '') }}"
                                                    data-barcode="{{ mb_strtolower($batch->internal_barcode ?: ($batch->manufacturer_lot_number ?: '#'.$batch->id)) }}"
                                                    data-is-supply="{{ $isSupply ? '1' : '0' }}"
                                                    data-is-medicine="{{ $isMedicine ? '1' : '0' }}"
                                                    data-is-low="{{ $isLowStock ? '1' : '0' }}"
                                                    data-is-expiring="{{ $isExpiringSoon ? '1' : '0' }}">
                                                    <td class="px-3">
                                                        <div class="fw-bold text-dark">{{ $batch->product?->name ?? __('مادة غير معروفة') }}</div>
                                                        <small class="text-muted">{{ $batch->product?->category ?? __('عام') }} • وحدة: {{ $batch->product?->unit ?? __('قطعة') }}</small>
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="fw-bolder fs-6 {{ $isLowStock ? 'text-danger' : 'text-success' }}">
                                                            {{ $batch->current_qty }}
                                                        </span>
                                                        <small class="text-muted d-block">{{ $batch->product?->unit ?? __('وحدة') }}</small>
                                                    </td>
                                                    <td class="text-center">
                                                        @if($batch->expiry_date)
                                                            <span class="badge {{ $isExpiringSoon ? 'bg-danger text-white' : 'bg-light text-dark border' }} rounded-pill px-2 py-1">
                                                                {{ $batch->expiry_date->format('Y-m-d') }}
                                                            </span>
                                                        @else
                                                            <span class="text-muted">-</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="badge bg-light text-secondary border rounded-pill px-2 py-1 small">
                                                            {{ $batch->internal_barcode ?: ($batch->manufacturer_lot_number ?: '#'.$batch->id) }}
                                                        </span>
                                                    </td>
                                                    <td class="text-center">
                                                        @if($isLowStock)
                                                            <span class="badge bg-warning text-dark rounded-pill px-2 py-1">{{ __('شارف على النفاد') }}</span>
                                                        @else
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1">{{ __('متوفر') }}</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-center">
                                                        @if($isOperationCustodian)
                                                            <a href="{{ route('stock-transfers.returns.create', ['from_location_id' => $orCurrentLocation->id, 'batch_id' => $batch->id, 'from_surgery' => 1]) }}"
                                                               class="btn btn-sm btn-outline-warning rounded-pill px-2 py-1 fw-bold text-nowrap shadow-xs">
                                                                <i class="fas fa-undo-alt me-1"></i> {{ __('إرجاع') }}
                                                            </a>
                                                        @else
                                                            <span class="text-muted small">-</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="6" class="text-center py-5 text-muted">
                                                        <i class="fas fa-box-open fa-3x mb-3 text-secondary opacity-50"></i>
                                                        <p class="mb-0 fw-semibold">لا يوجد رصيد مواد مسجل في {{ $orCurrentLocation->name }} حالياً</p>
                                                    </td>
                                                </tr>
                                            @endforelse
                                            <tr id="noMatchingOrStockRow" style="display: none;">
                                                <td colspan="6" class="text-center py-4 text-muted">
                                                    <i class="fas fa-search fa-2x mb-2 text-secondary opacity-50"></i>
                                                    <p class="mb-0 fw-semibold">{{ __('لا توجد مواد تطابق معايير البحث والتصفية المحددة.') }}</p>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Recent OR Stock Movements Feed --}}
                    <div class="col-lg-4">
                        <div class="card border rounded-4 shadow-xs h-100 bg-white">
                            <div class="card-header bg-white py-3 px-3 border-bottom d-flex align-items-center justify-content-between">
                                <h6 class="mb-0 fw-bold text-dark">
                                    <i class="fas fa-history text-info me-2"></i> {{ __('سجل حركات مخزن العمليات') }}
                                </h6>
                                <span class="badge bg-info text-white rounded-pill px-2 py-1 small">{{ __('مباشر') }}</span>
                            </div>
                            <div class="card-body p-3">
                                @if($orRecentMovements->count())
                                    <div class="list-group list-group-flush">
                                        @foreach($orRecentMovements as $mv)
                                            <div class="list-group-item px-0 py-2 border-bottom">
                                                <div class="d-flex justify-content-between align-items-start gap-2">
                                                    <div>
                                                        <div class="fw-bold text-dark small">{{ $mv->batch?->product?->name ?? __('مادة مخزنية') }}</div>
                                                        <small class="text-muted d-block">
                                                            <i class="fas fa-user text-primary me-1"></i>
                                                            {{ __('بواسطة:') }} <strong>{{ $mv->user?->full_name ?? $mv->user?->name ?? __('كادر العمليات') }}</strong>
                                                        </small>
                                                        @if($mv->surgery)
                                                            <small class="text-primary d-block">
                                                                <i class="fas fa-procedures me-1"></i>
                                                                <a href="{{ route('surgeries.show', ['surgery' => $mv->surgery_id, 'tab' => 'detail_supplies']) }}" class="text-decoration-none">
                                                                    عملية #{{ $mv->surgery_id }} — {{ $mv->surgery->patient?->user?->name ?? __('مريض') }}
                                                                </a>
                                                            </small>
                                                        @endif
                                                    </div>
                                                    @if($mv->type === 'return')
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1">
                                                            +{{ $mv->quantity }}
                                                        </span>
                                                    @else
                                                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger-subtle rounded-pill px-2 py-1">
                                                            -{{ $mv->quantity }}
                                                        </span>
                                                    @endif
                                                </div>
                                                <small class="text-muted d-block mt-1" style="font-size: 0.72rem;">
                                                    <i class="far fa-clock me-1"></i> {{ $mv->created_at ? $mv->created_at->diffForHumans() : '-' }}
                                                </small>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <div class="text-center py-5 text-muted small">
                                        <i class="fas fa-clipboard-check fa-2x mb-2 text-secondary opacity-50"></i>
                                        <p class="mb-0">لا توجد حركات مسجلة حديثاً في {{ $orCurrentLocation->name }}.</p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endif
