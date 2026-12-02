@if($canViewOrStoreTab && $orCurrentLocation)
<div class="modal fade" id="orStoreModal" tabindex="-1" aria-labelledby="orStoreModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" style="max-width: 1180px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            {{-- Header --}}
            <div class="modal-header bg-white border-bottom py-3 px-4">
                <div class="d-flex align-items-center gap-2.5 flex-wrap">
                    <div class="rounded-3 bg-warning bg-opacity-15 text-warning-emphasis d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                        <i class="fas fa-warehouse"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0 fs-6" id="orStoreModalLabel">
                            {{ __('مخزن وعُهدة العمليات:') }} <span class="text-primary">{{ $orCurrentLocation->name }}</span>
                        </h5>
                        <div class="small text-muted" style="font-size: 0.76rem;">
                            {{ __('إجمالي الوحدات:') }} <strong class="text-dark">{{ number_format((float) $orStockBatches->sum('current_qty'), 0) }}</strong>
                            <span class="mx-1.5">•</span>
                            {{ __('عدد الوجبات:') }} <strong class="text-dark">{{ $orStockBatches->count() }}</strong>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-3 p-md-4" style="background: #f8fafc;">
                {{-- Top Toolbar: Actions + Tabs --}}
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 bg-white p-2.5 rounded-3 border shadow-2xs">
                    <ul class="nav nav-pills gap-1.5" id="orStoreModalTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active rounded-pill px-3 py-1.5 fw-bold small d-flex align-items-center gap-1.5" id="or-tab-stock-btn" data-bs-toggle="pill" data-bs-target="#or-tab-stock-pane" type="button" role="tab">
                                <i class="fas fa-boxes"></i>
                                <span>{{ __('جرد المواد المتوفرة') }}</span>
                                <span class="badge bg-white text-primary rounded-pill px-2" id="orStockItemsCountBadge">{{ $orStockBatches->count() }}</span>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link rounded-pill px-3 py-1.5 fw-bold small d-flex align-items-center gap-1.5" id="or-tab-movements-btn" data-bs-toggle="pill" data-bs-target="#or-tab-movements-pane" type="button" role="tab">
                                <i class="fas fa-history"></i>
                                <span>{{ __('سجل الحركات') }}</span>
                                <span class="badge bg-secondary bg-opacity-15 text-dark rounded-pill px-2">{{ $orRecentMovements->count() }}</span>
                            </button>
                        </li>
                    </ul>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <a href="{{ route('stock-transfers.create', ['to_location_id' => $orCurrentLocation->id]) }}" class="btn btn-warning btn-sm rounded-pill px-3 py-1.5 fw-bold text-dark shadow-2xs">
                            <i class="fas fa-plus-circle me-1"></i>{{ __('طلب تعزيز') }}
                        </a>
                        <a href="{{ route('stock-transfers.returns.create', ['from_location_id' => $orCurrentLocation->id, 'from_surgery' => 1]) }}" class="btn btn-outline-danger btn-sm rounded-pill px-3 py-1.5 fw-semibold">
                            <i class="fas fa-undo-alt me-1"></i>{{ __('إرجاع للمخزن الرئيسي') }}
                        </a>
                        <a href="{{ route('stock-transfers.requests.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3 py-1.5 fw-semibold">
                            <i class="fas fa-list-alt me-1"></i>{{ __('سجل الطلبيات') }}
                        </a>
                    </div>
                </div>

                <div class="tab-content" id="orStoreModalTabContent">
                    {{-- Tab 1: Full-Width Stock Inventory --}}
                    <div class="tab-pane fade show active" id="or-tab-stock-pane" role="tabpanel">
                        <div class="card border rounded-3 shadow-2xs bg-white overflow-hidden">
                            <div class="p-2.5 bg-white border-bottom">
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-5">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                            <input type="text" id="orStockSearchInput" class="form-control bg-light border-start-0 ps-0" placeholder="{{ __('ابحث باسم المادة، الباركود، أو رقم الوجبة...') }}">
                                            <button class="btn btn-outline-secondary border-start-0 bg-light" type="button" id="clearOrStockSearch" style="display:none;">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-md-7 d-flex align-items-center gap-1 flex-wrap justify-content-md-end">
                                        <button type="button" class="btn btn-sm btn-dark rounded-pill px-2.5 py-0.5 or-stock-filter-btn active" style="font-size: 0.76rem;" data-filter="all">{{ __('الكل') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-0.5 or-stock-filter-btn" style="font-size: 0.76rem;" data-filter="supplies">{{ __('مستلزمات') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-2.5 py-0.5 or-stock-filter-btn" style="font-size: 0.76rem;" data-filter="medicines">{{ __('أدوية/أخرى') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-2.5 py-0.5 or-stock-filter-btn" style="font-size: 0.76rem;" data-filter="low">{{ __('نفاد') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2.5 py-0.5 or-stock-filter-btn" style="font-size: 0.76rem;" data-filter="expiring">{{ __('قريبة الانتهاء') }}</button>
                                    </div>
                                </div>
                            </div>

                            <div class="table-responsive" style="max-height: 440px; overflow-y: auto;">
                                <table class="table table-hover table-sm align-middle mb-0" id="orStockTable" style="font-size: 0.85rem;">
                                    <thead class="table-light sticky-top" style="z-index: 2;">
                                        <tr>
                                            <th class="py-2.5 px-3">{{ __('المادة / المستلزم') }}</th>
                                            <th class="py-2.5 text-center text-nowrap">{{ __('الرصيد الحالي') }}</th>
                                            <th class="py-2.5 text-center text-nowrap">{{ __('تاريخ الصلاحية') }}</th>
                                            <th class="py-2.5 text-center text-nowrap">{{ __('رقم الوجبة') }}</th>
                                            <th class="py-2.5 text-center text-nowrap">{{ __('الحالة') }}</th>
                                            <th class="py-2.5 text-center text-nowrap" style="width: 100px;">{{ __('إجراء') }}</th>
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
                                                <td class="px-3 py-2">
                                                    <div class="fw-bold text-dark">{{ $batch->product?->name ?? __('مادة غير معروفة') }}</div>
                                                    <small class="text-muted">{{ $batch->product?->category ?? __('عام') }} • {{ $batch->product?->unit ?? __('قطعة') }}</small>
                                                </td>
                                                <td class="text-center text-nowrap">
                                                    <span class="fw-bold {{ $isLowStock ? 'text-danger' : 'text-success' }}">{{ $batch->current_qty }}</span>
                                                    <small class="text-muted">{{ $batch->product?->unit ?? __('وحدة') }}</small>
                                                </td>
                                                <td class="text-center text-nowrap">
                                                    @if($batch->expiry_date)
                                                        <span class="badge {{ $isExpiringSoon ? 'bg-danger text-white' : 'bg-light text-dark border' }} rounded-pill px-2 py-0.5">
                                                            {{ $batch->expiry_date->format('Y-m-d') }}
                                                        </span>
                                                    @else
                                                        <span class="text-muted">—</span>
                                                    @endif
                                                </td>
                                                <td class="text-center text-nowrap">
                                                    <span class="badge bg-light text-secondary border rounded-pill px-2 py-0.5 font-monospace small">
                                                        {{ $batch->internal_barcode ?: ($batch->manufacturer_lot_number ?: '#'.$batch->id) }}
                                                    </span>
                                                </td>
                                                <td class="text-center text-nowrap">
                                                    @if($isLowStock)
                                                        <span class="badge bg-warning text-dark rounded-pill px-2 py-0.5">{{ __('شارف على النفاد') }}</span>
                                                    @else
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5">{{ __('متوفر') }}</span>
                                                    @endif
                                                </td>
                                                <td class="text-center text-nowrap">
                                                    @if($isOperationCustodian)
                                                        <a href="{{ route('stock-transfers.returns.create', ['from_location_id' => $orCurrentLocation->id, 'batch_id' => $batch->id, 'from_surgery' => 1]) }}"
                                                           class="btn btn-sm btn-outline-warning rounded-pill px-2.5 py-0.5 fw-bold text-nowrap">
                                                            <i class="fas fa-undo-alt me-1"></i>{{ __('إرجاع') }}
                                                        </a>
                                                    @else
                                                        <span class="text-muted small">—</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="6" class="text-center py-5 text-muted">
                                                    <i class="fas fa-box-open fa-2x mb-2 opacity-50 d-block"></i>
                                                    {{ __('لا يوجد رصيد مواد مسجل في') }} {{ $orCurrentLocation->name }} {{ __('حالياً') }}
                                                </td>
                                            </tr>
                                        @endforelse
                                        <tr id="noMatchingOrStockRow" style="display: none;">
                                            <td colspan="6" class="text-center py-4 text-muted">
                                                {{ __('لا توجد مواد تطابق معايير البحث والتصفية المحددة.') }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    {{-- Tab 2: Full-Width Recent Movements --}}
                    <div class="tab-pane fade" id="or-tab-movements-pane" role="tabpanel">
                        <div class="card border rounded-3 shadow-2xs bg-white overflow-hidden">
                            <div class="table-responsive" style="max-height: 490px; overflow-y: auto;">
                                <table class="table table-hover table-sm align-middle mb-0" style="font-size: 0.85rem;">
                                    <thead class="table-light sticky-top">
                                        <tr>
                                            <th class="py-2.5 px-3">{{ __('المادة') }}</th>
                                            <th class="py-2.5 text-center">{{ __('الكمية') }}</th>
                                            <th class="py-2.5">{{ __('بواسطة') }}</th>
                                            <th class="py-2.5">{{ __('العملية / المريض') }}</th>
                                            <th class="py-2.5 text-end px-3">{{ __('الوقت') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($orRecentMovements as $mv)
                                            <tr>
                                                <td class="px-3 fw-bold text-dark">{{ $mv->batch?->product?->name ?? __('مادة مخزنية') }}</td>
                                                <td class="text-center">
                                                    @if($mv->type === 'return')
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5">+{{ $mv->quantity }}</span>
                                                    @else
                                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-0.5">-{{ $mv->quantity }}</span>
                                                    @endif
                                                </td>
                                                <td class="small text-muted">{{ $mv->user?->full_name ?? $mv->user?->name ?? __('كادر العمليات') }}</td>
                                                <td class="small">
                                                    @if($mv->surgery)
                                                        <a href="{{ route('surgeries.show', ['surgery' => $mv->surgery_id, 'tab' => 'detail_supplies']) }}" class="text-decoration-none fw-semibold">
                                                            #{{ $mv->surgery_id }} — {{ $mv->surgery->patient?->user?->name ?? __('مريض') }}
                                                        </a>
                                                    @else
                                                        <span class="text-muted">—</span>
                                                    @endif
                                                </td>
                                                <td class="text-end px-3 small text-muted" dir="ltr">{{ $mv->created_at ? $mv->created_at->diffForHumans() : '—' }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="text-center py-5 text-muted">
                                                    {{ __('لا توجد حركات مسجلة حديثاً في') }} {{ $orCurrentLocation->name }}
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endif
