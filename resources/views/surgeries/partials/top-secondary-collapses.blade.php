{{-- Collapsible Container 6: Supplies (مستلزمات ومواد العملية) --}}
@if(isset($visibleTabs['detail_supplies']))
    @php $canWriteSupplies = $visibleTabs['detail_supplies']['can_write']; @endphp
    <div class="collapse mt-3" id="collapseSuppliesTopSection">
        <div class="p-3 rounded-3 border bg-white">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pb-2 mb-2 border-bottom">
                <h6 class="fw-bold text-primary mb-0 d-flex align-items-center gap-2">
                    <i class="fas fa-boxes"></i>
                    <span>{{ __('مستلزمات ومواد العملية') }}</span>
                    <span class="badge rounded-pill {{ $orDispensedItems->count() > 0 ? 'bg-primary text-white' : 'bg-light text-muted border' }}">{{ $orDispensedItems->count() }}</span>
                </h6>
                @if($canWriteSupplies && $operationStoreLocation && $operationSupplyBatches->isNotEmpty())
                    <button class="btn btn-outline-primary fw-bold d-inline-flex align-items-center gap-1.5 px-2.5 py-1 rounded-pill shadow-xs"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#collapseSupplyDispenseSection"
                            aria-expanded="false"
                            aria-controls="collapseSupplyDispenseSection"
                            id="btnToggleSupplyDispense"
                            style="font-size: 0.8rem;">
                        <i class="fas fa-cart-plus text-primary"></i>
                        <span>{{ __('صرف مستلزمات') }}</span>
                        <span class="badge rounded-pill bg-primary text-white px-1.5 py-0">{{ $operationSupplyBatches->count() }}</span>
                    </button>
                @endif
            </div>

            @if($canWriteSupplies)
                @if(!$operationStoreLocation)
                    <div class="alert alert-warning rounded-3 mb-2">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        {{ __('لم يتم العثور على مخزن فرعي للعمليات أو مخزن رئيسي. يرجى مراجعة إدارة المخازن.') }}
                    </div>
                @elseif($operationSupplyBatches->isEmpty())
                    <div class="text-center py-3 text-muted small border rounded-3 bg-light mb-2">
                        {{ __('لا يوجد رصيد متوفر حالياً في') }} {{ $operationStoreLocation->name }}
                    </div>
                @else
                    <div class="collapse mb-3" id="collapseSupplyDispenseSection">
                        <form id="detailSuppliesForm" action="{{ route('surgeries.supplies.dispense', $surgery) }}" method="POST" class="clin-section-card clin-surface-white mb-0 p-3 border rounded-3">
                            @csrf
                            <input type="hidden" name="location_id" value="{{ $operationStoreLocation->id }}">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 pb-2 border-bottom">
                                <h6 class="fw-bold text-primary mb-0 small">
                                    <i class="fas fa-cart-arrow-down me-1"></i>{{ __('صرف من مخزن العمليات') }} ({{ $operationStoreLocation->name }})
                                </h6>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1 rounded-pill fw-bold" id="suppliesSelectedBadge">
                                        <span id="suppliesSelectedCount">0</span> {{ __('مادة محددة') }}
                                    </span>
                                    <button type="submit" id="btnSubmitSuppliesTop" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold shadow-sm" disabled>
                                        <i class="fas fa-check-circle me-1"></i>{{ __('صرف') }} (<span class="btn-selected-count">0</span>)
                                    </button>
                                </div>
                            </div>

                            <div class="row g-2 align-items-center mb-2">
                                <div class="col-md-5">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light"><i class="fas fa-search text-muted"></i></span>
                                        <input type="text" id="supplyLiveSearch" class="form-control" placeholder="{{ __('بحث سريع باسم المادة أو الباركود...') }}" oninput="filterSupplyGrid()">
                                        <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('supplyLiveSearch').value=''; filterSupplyGrid();">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="col-md-7 d-flex flex-wrap align-items-center justify-content-md-end gap-1">
                                    <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill active px-2 py-1 supply-filter-btn" data-cat="all" onclick="filterSupplyCategory('all', this)">{{ __('الكل') }}</button>
                                    <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-1 supply-filter-btn" data-cat="supply" onclick="filterSupplyCategory('supply', this)">{{ __('مستلزمات') }}</button>
                                    <button type="button" class="btn btn-xs btn-outline-info rounded-pill px-2 py-1 supply-filter-btn" data-cat="medicine" onclick="filterSupplyCategory('medicine', this)">{{ __('أدوية ومحاليل') }}</button>
                                    <button type="button" class="btn btn-xs btn-outline-success rounded-pill px-2 py-1 supply-filter-btn" data-cat="selected" onclick="filterSupplyCategory('selected', this)">{{ __('المحدد فقط') }} (<span id="filterSelectedCount">0</span>)</button>
                                </div>
                            </div>

                            <div class="table-responsive rounded-3 border" style="max-height: 360px; overflow-y: auto;">
                                <table class="table table-sm table-hover align-middle mb-0" id="suppliesBatchTable" style="font-size:0.85rem;">
                                    <thead class="table-light sticky-top" style="z-index: 2;">
                                        <tr>
                                            <th style="width: 40px;" class="text-center">
                                                <input type="checkbox" class="form-check-input" id="masterSupplyCheck" onchange="toggleSelectAllSupplies(this)">
                                            </th>
                                            <th>{{ __('المادة / المستلزم') }}</th>
                                            <th style="width: 130px;">{{ __('التصنيف') }}</th>
                                            <th style="width: 120px;">{{ __('الوجبة') }}</th>
                                            <th style="width: 100px;" class="text-center">{{ __('المتوفر') }}</th>
                                            <th style="width: 120px;" class="text-center">{{ __('الكمية') }}</th>
                                            <th style="width: 150px;">{{ __('ملاحظات') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($operationSupplyBatches as $batch)
                                            @php
                                                $prod = $batch->product;
                                                $isSupply = $prod?->isSupply();
                                                $catText = $isSupply ? __('مستلزم جراحي') : ($prod?->category ?: __('أدوية ومحاليل'));
                                                $catType = $isSupply ? 'supply' : 'medicine';
                                                $unitText = $prod?->unit ?? __('قطعة');
                                                $lotText = $batch->internal_barcode ?: ($batch->manufacturer_lot_number ?: '#'.$batch->id);
                                                $isOutOfStock = ((float) $batch->current_qty) <= 0;
                                            @endphp
                                            <tr class="supply-batch-row {{ $isOutOfStock ? 'table-danger' : '' }}"
                                                id="supply_row_{{ $batch->id }}"
                                                data-batch-id="{{ $batch->id }}"
                                                data-cat="{{ $catType }}"
                                                data-name="{{ strtolower($prod?->name ?? '') }}"
                                                data-lot="{{ strtolower($lotText) }}">
                                                <td class="text-center">
                                                    <input type="checkbox" class="form-check-input supply-item-checkbox" id="chk_batch_{{ $batch->id }}" name="items[{{ $batch->id }}][batch_id]" value="{{ $batch->id }}" {{ $isOutOfStock ? 'disabled' : '' }} onchange="handleSupplyItemToggle({{ $batch->id }})">
                                                </td>
                                                <td>
                                                    <label for="chk_batch_{{ $batch->id }}" class="fw-bold {{ $isOutOfStock ? 'text-danger' : 'text-dark' }} d-block mb-0 cursor-pointer user-select-none">{{ $prod?->name ?? __('مادة مخزنية') }}</label>
                                                </td>
                                                <td><span class="badge {{ $isSupply ? 'bg-primary-subtle text-primary' : 'bg-info-subtle text-info' }} rounded-pill px-2 py-1">{{ $catText }}</span></td>
                                                <td><span class="font-monospace small text-muted">{{ $lotText }}</span></td>
                                                <td class="text-center"><span class="badge {{ $isOutOfStock ? 'bg-danger text-white' : 'bg-success-subtle text-success' }} rounded-pill px-2 py-1 fw-bold">{{ $batch->current_qty }} {{ $unitText }}</span></td>
                                                <td>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" class="form-control text-center fw-bold supply-qty-input" id="qty_batch_{{ $batch->id }}" name="items[{{ $batch->id }}][quantity]" value="1" min="1" max="{{ $batch->current_qty }}" data-max="{{ $batch->current_qty }}" disabled oninput="handleSupplyQtyInput({{ $batch->id }})">
                                                        <span class="input-group-text small bg-light text-muted px-1">{{ $unitText }}</span>
                                                    </div>
                                                </td>
                                                <td><input type="text" class="form-control form-control-sm supply-notes-input" id="notes_batch_{{ $batch->id }}" name="items[{{ $batch->id }}][admin_notes]" placeholder="{{ __('ملاحظات...') }}" disabled></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </form>
                    </div>
                @endif
            @endif

            @if($orDispensedItems->count() > 0)
                <div class="table-responsive rounded-3 border">
                    <table class="table table-sm table-hover align-middle mb-0" style="font-size:0.86rem;">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('المادة / المستلزم') }}</th>
                                <th class="text-center">{{ __('الكمية') }}</th>
                                <th>{{ __('المصروف بواسطة') }}</th>
                                <th>{{ __('ملاحظات') }}</th>
                                @if($canWriteSupplies)
                                    <th class="text-center" width="110">{{ __('إرجاع') }}</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($orDispensedItems as $item)
                                @php
                                    $itemUnit = $item->batch?->product?->unit ?? '';
                                    $fromLocName = $item->stockMovement?->fromLocation?->name ?? __('مخزن العمليات');
                                    $dispenserName = $item->administeredBy?->full_name ?? $item->administeredBy?->name ?? __('موظف العمليات');
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $item->description }}</div>
                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:0.7rem;">{{ $fromLocName }}</span>
                                    </td>
                                    <td class="text-center fw-bold text-success">{{ $item->quantity ?? $item->dosage ?? 1 }} @if($item->quantity && $itemUnit)<small class="text-muted fw-normal">{{ $itemUnit }}</small>@endif</td>
                                    <td>
                                        <div class="small fw-semibold text-dark">{{ $dispenserName }}</div>
                                        <small class="text-muted">{{ $item->administered_at ? $item->administered_at->format('Y-m-d H:i') : ($item->created_at?->format('Y-m-d H:i') ?? '-') }}</small>
                                    </td>
                                    <td class="small text-muted">{{ $item->admin_notes ?: '—' }}</td>
                                    @if($canWriteSupplies)
                                        <td class="text-center">
                                            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-2 py-0" onclick="submitDeleteAction('{{ route('surgeries.supplies.reverse', [$surgery, $item]) }}', @js(__('هل تريد إلغاء هذا الصرف وإعادة الكمية إلى مخزن العمليات؟')))">
                                                <i class="fas fa-undo-alt me-1"></i>{{ __('إرجاع') }}
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-center py-2 text-muted small">{{ __('لم يتم صرف مواد أو مستلزمات من مخزن العمليات لهذه العملية حتى الآن.') }}</div>
            @endif
        </div>
    </div>
@endif

{{-- Collapsible Container 7: Follow-ups (سجل المتابعات الدورية) --}}
@if(isset($visibleTabs['detail_followups']))
    @php $allFollowUps = ($surgery->residentStationFollowUps ?? collect())->sortByDesc('created_at'); @endphp
    <div class="collapse mt-3" id="collapseFollowupsTopSection">
        <div class="p-3 rounded-3 border bg-white">
            <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
                <h6 class="fw-bold text-primary mb-0 d-flex align-items-center gap-2">
                    <i class="fas fa-clipboard-list"></i>
                    <span>{{ __('سجل المتابعات الدورية') }}</span>
                    <span class="badge rounded-pill {{ $allFollowUps->count() > 0 ? 'bg-primary text-white' : 'bg-light text-muted border' }}">{{ $allFollowUps->count() }}</span>
                </h6>
                <span class="badge bg-secondary-subtle text-secondary border"><i class="fas fa-eye me-1"></i>{{ __('سجل المقيم والتمريض') }}</span>
            </div>
            @if($allFollowUps->count() > 0)
                <div class="table-responsive rounded-3 border">
                    <table class="table table-sm table-bordered align-middle mb-0" style="font-size:0.86rem;">
                        <thead class="table-light">
                            <tr>
                                <th width="12%">{{ __('التاريخ') }}</th>
                                <th width="10%">{{ __('الوردية') }}</th>
                                <th width="20%">{{ __('المسجل') }}</th>
                                <th>{{ __('الملاحظات') }}</th>
                                <th width="16%">{{ __('وقت التسجيل') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($allFollowUps as $followUp)
                                <tr>
                                    <td>{{ optional($followUp->follow_up_date)->format('Y-m-d') ?? '—' }}</td>
                                    <td>{{ $followUp->session === 'morning' ? __('صباحاً') : __('مساءً') }}</td>
                                    <td>{{ $followUp->resident?->user?->full_name ?? $followUp->resident?->user?->name ?? $followUp->resident_name ?? __('غير محدد') }}</td>
                                    <td>
                                        @if($followUp->other_notes)
                                            <div class="small">{!! nl2br(e($followUp->other_notes)) !!}</div>
                                        @elseif(!empty($followUp->notes))
                                            <div class="small">{!! nl2br(e($followUp->notes)) !!}</div>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                    <td class="text-muted small">{{ optional($followUp->created_at)->format('Y-m-d H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-muted small py-2 text-center">{{ __('لا توجد متابعات مسجلة بعد.') }}</div>
            @endif
        </div>
    </div>
@endif

{{-- Collapsible Container 8: Consultations (سجل الاستشارات الطبية) --}}
@if(isset($visibleTabs['detail_consultations']))
    @php $allConsultations = ($surgery->consultations ?? collect())->sortByDesc('created_at'); @endphp
    <div class="collapse mt-3" id="collapseConsultationsTopSection">
        <div class="p-3 rounded-3 border bg-white">
            <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
                <h6 class="fw-bold text-primary mb-0 d-flex align-items-center gap-2">
                    <i class="fas fa-user-md"></i>
                    <span>{{ __('سجل الاستشارات الطبية') }}</span>
                    <span class="badge rounded-pill {{ $allConsultations->count() > 0 ? 'bg-primary text-white' : 'bg-light text-muted border' }}">{{ $allConsultations->count() }}</span>
                </h6>
                <a href="{{ route('clinical-station.show', ['surgery' => $surgery->id, 'tab' => 'consultations']) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                    <i class="fas fa-plus me-1"></i>{{ __('طلب استشارة جديدة') }}
                </a>
            </div>
            @if($allConsultations->count() > 0)
                <div class="d-flex flex-column gap-2">
                    @foreach($allConsultations as $consultation)
                        <div class="card border rounded-3 overflow-hidden shadow-xs">
                            <div class="card-header bg-light d-flex flex-wrap align-items-center justify-content-between py-2 px-3 gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge {{ $consultation->statusBadgeClass() }} px-2 py-1">{{ __($consultation->statusLabel()) }}</span>
                                    <span class="fw-bold text-dark">{{ __('د.') }} {{ $consultation->doctor?->user?->name ?? __('طبيب غير محدد') }}</span>
                                    <span class="text-muted small">({{ $consultation->specialty }})</span>
                                </div>
                                <span class="text-muted small">{{ $consultation->created_at->format('Y-m-d h:i A') }}</span>
                            </div>
                            <div class="card-body p-2.5">
                                <div class="small text-dark mb-1"><strong>{{ __('السبب:') }}</strong> {{ $consultation->reason }}</div>
                                @if($consultation->status === 'completed')
                                    <div class="p-2 bg-success bg-opacity-10 border border-success-subtle rounded-2 small text-dark">
                                        <strong>{{ __('رد الاستشاري:') }}</strong> {{ $consultation->consultant_response }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center py-2 text-muted small">{{ __('لا توجد استشارات طبية مسجلة لهذه العملية') }}</div>
            @endif
        </div>
    </div>
@endif
