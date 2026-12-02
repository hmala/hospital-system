@extends('accounting.layout')

@section('title', 'تسوية وكشوفات حسابات الكوادر الطبية')

@section('accounting_content')
<div class="card shadow-sm border-0 rounded-4 mb-4">
    <div class="card-body p-4">
        <!-- Staff Selector & Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pb-3 mb-4 border-bottom">
            <div>
                <h5 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                    <span class="badge bg-primary rounded-3 p-2"><i class="fas fa-user-md fs-6"></i></span>
                    مركز تسوية وتدقيق مستحقات الكوادر الطبية (Doctor & Staff Settlement Hub)
                </h5>
                <p class="text-muted small mb-0">تدقيق العمليات والكشفيات واختيار البنود المستحقة بـ Checkbox وإصدار سندات الصرف المحاسبية المقفلة</p>
            </div>

            <!-- Quick Print Voucher alert if just settled -->
            @if(session('latest_settlement_id'))
                <a href="{{ route('accounting.staff-settlements.print-voucher', session('latest_settlement_id')) }}" target="_blank" class="btn btn-success btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-2">
                    <i class="fas fa-print"></i>
                    <span>طباعة سند الصرف الأخير [{{ session('latest_settlement_id') }}]</span>
                </a>
            @endif
        </div>

        <!-- Staff Type & Selection Form -->
        <form method="GET" action="{{ route('accounting.staff-settlements.index') }}" id="filterForm" class="row g-3 align-items-end mb-4 bg-light p-3 rounded-4 border">
            <div class="col-md-3">
                <label class="form-label small fw-bold text-dark">فئة الكادر الطبي:</label>
                <div class="btn-group w-100" role="group">
                    <input type="radio" class="btn-check" name="staff_type" id="typeDoctor" value="doctor" {{ $staffType === 'doctor' ? 'checked' : '' }} onchange="this.form.submit()">
                    <label class="btn btn-sm btn-outline-primary fw-semibold" for="typeDoctor"><i class="fas fa-stethoscope me-1"></i> أطباء وجراحون</label>

                    <input type="radio" class="btn-check" name="staff_type" id="typeAssistant" value="surgical_assistant" {{ $staffType === 'surgical_assistant' ? 'checked' : '' }} onchange="this.form.submit()">
                    <label class="btn btn-sm btn-outline-primary fw-semibold" for="typeAssistant"><i class="fas fa-hands-helping me-1"></i> مساعدو الصالة</label>
                </div>
            </div>

            <div class="col-md-5 position-relative">
                <label class="form-label small fw-bold text-dark d-flex justify-content-between align-items-center mb-1">
                    <span>
                        @if($staffType === 'doctor')
                            <i class="fas fa-user-md text-primary me-1"></i> اختيار الطبيب / الجراح: <span class="text-danger">*</span>
                        @else
                            <i class="fas fa-hands-helping text-primary me-1"></i> اختيار المساعد / المعين: <span class="text-danger">*</span>
                        @endif
                    </span>
                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fs-8">
                        بحث فوري ذكي
                    </span>
                </label>

                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-primary"></i></span>
                    <input type="text" 
                           id="staff_search_input" 
                           class="form-control form-control-sm border-start-0 border-end-0 fw-bold text-dark" 
                           placeholder="{{ $staffType === 'doctor' ? 'ابحث باسم الطبيب أو الاختصاص (مثال: د. علي، جراحة)...' : 'ابحث باسم المساعد أو النوع (مثال: أحمد، تخدير)...' }}" 
                           value="{{ $selectedStaff ? ($staffType === 'doctor' ? ($selectedStaff->user?->name ?? 'طبيب #'.$selectedStaff->id).' ('.($selectedStaff->specialization ?? ($selectedStaff->department?->name ?? 'عام')).')' : $selectedStaff->name.' ('.($selectedStaff->type === 'anesthesia' ? 'مساعد تخدير' : ($selectedStaff->type === 'theater_attendant' ? 'معين صالة' : 'مساعد جراح')).')') : '' }}"
                           autocomplete="off">
                    <button type="button" class="btn btn-outline-secondary border-start-0" id="staff_clear_btn" title="مسح الاختيار">
                        <i class="fas fa-times text-muted"></i>
                    </button>
                    <input type="hidden" name="staff_id" id="staff_id_hidden" value="{{ $staffId }}" required>
                </div>

                <!-- Dropdown Autocomplete Menu -->
                <div id="staff_dropdown" class="dropdown-menu shadow-lg border rounded-3 w-100 mt-1 py-1" style="max-height: 280px; overflow-y: auto; display: none; z-index: 1060;">
                    <div class="px-3 py-1 text-muted small bg-light border-bottom d-flex justify-content-between align-items-center">
                        <span><i class="fas fa-list-ul me-1"></i> انقر للاختيار والتحميل الفوري:</span>
                        <span class="badge bg-secondary badge-sm" id="staff_count_badge"></span>
                    </div>
                    <div id="staff_list_container">
                        @if($staffType === 'doctor')
                            @foreach($doctors as $doc)
                                @php
                                    $docName = $doc->user?->name ?? 'طبيب #'.$doc->id;
                                    $docSpec = $doc->specialization ?? ($doc->department?->name ?? 'عام');
                                    $fullLabel = $docName . ' (' . $docSpec . ')';
                                @endphp
                                <a href="javascript:void(0)" class="dropdown-item py-2 px-3 small border-bottom border-light staff-option {{ (string)$staffId === (string)$doc->id ? 'active bg-primary text-white' : '' }}"
                                   data-id="{{ $doc->id }}"
                                   data-name="{{ $fullLabel }}"
                                   data-search="{{ mb_strtolower($docName . ' ' . $docSpec) }}">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="fw-bold {{ (string)$staffId === (string)$doc->id ? 'text-white' : 'text-dark' }}">
                                            <i class="fas fa-user-md me-1 text-primary opacity-75"></i> {{ $docName }}
                                        </div>
                                        <span class="badge {{ (string)$staffId === (string)$doc->id ? 'bg-light text-primary' : 'bg-light text-muted' }} rounded-pill font-monospace small">
                                            {{ $docSpec }}
                                        </span>
                                    </div>
                                </a>
                            @endforeach
                        @else
                            @foreach($assistants as $ast)
                                @php
                                    $astName = $ast->name;
                                    $astType = $ast->type === 'anesthesia' ? 'مساعد تخدير' : ($ast->type === 'theater_attendant' ? 'معين صالة' : 'مساعد جراح');
                                    $fullLabel = $astName . ' (' . $astType . ')';
                                @endphp
                                <a href="javascript:void(0)" class="dropdown-item py-2 px-3 small border-bottom border-light staff-option {{ (string)$staffId === (string)$ast->id ? 'active bg-primary text-white' : '' }}"
                                   data-id="{{ $ast->id }}"
                                   data-name="{{ $fullLabel }}"
                                   data-search="{{ mb_strtolower($astName . ' ' . $astType) }}">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="fw-bold {{ (string)$staffId === (string)$ast->id ? 'text-white' : 'text-dark' }}">
                                            <i class="fas fa-hands-helping me-1 text-primary opacity-75"></i> {{ $astName }}
                                        </div>
                                        <span class="badge {{ (string)$staffId === (string)$ast->id ? 'bg-light text-primary' : 'bg-light text-muted' }} rounded-pill font-monospace small">
                                            {{ $astType }}
                                        </span>
                                    </div>
                                </a>
                            @endforeach
                        @endif
                    </div>
                    <div id="staff_no_results" class="p-3 text-center text-muted small d-none">
                        <i class="fas fa-search me-1"></i> لا توجد نتائج مطابقة لبحثك
                    </div>
                </div>
            </div>

            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1 rounded-3">
                    <i class="fas fa-search me-1"></i> عرض كشف الحساب
                </button>
                @if($staffId)
                    <a href="{{ route('accounting.staff-settlements.index', ['staff_type' => $staffType]) }}" class="btn btn-outline-secondary btn-sm rounded-3" title="إعادة ضبط">
                        <i class="fas fa-redo"></i>
                    </a>
                @endif
            </div>

            @if($staffId)
                <!-- Secondary Filters Accordion / Row -->
                <div class="col-12 pt-2 border-top">
                    <div class="row g-2">
                        <div class="col-md-2">
                            <label class="form-label small text-muted mb-1">من تاريخ:</label>
                            <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted mb-1">إلى تاريخ:</label>
                            <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small text-muted mb-1">نوع الخدمة:</label>
                            <select name="service_type" class="form-select form-select-sm">
                                <option value="all" {{ $serviceTypeFilter === 'all' ? 'selected' : '' }}>-- كافة الخدمات والعمليات --</option>
                                <option value="surgery" {{ $serviceTypeFilter === 'surgery' ? 'selected' : '' }}>عمليات جراحية وتخدير</option>
                                <option value="clinic" {{ $serviceTypeFilter === 'clinic' ? 'selected' : '' }}>كشفيات عيادة واستشارات</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted mb-1">التغطية:</label>
                            <select name="coverage_type" class="form-select form-select-sm">
                                <option value="all" {{ $coverageFilter === 'all' ? 'selected' : '' }}>الكل (كاش وضمان)</option>
                                <option value="cash" {{ $coverageFilter === 'cash' ? 'selected' : '' }}>نقدي (كاش 100%)</option>
                                <option value="health_insurance" {{ $coverageFilter === 'health_insurance' ? 'selected' : '' }}>ضمان صحي</option>
                                <option value="moi" {{ $coverageFilter === 'moi' ? 'selected' : '' }}>قوى الأمن الداخلي</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small text-muted mb-1">حالة السداد:</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>الكل (مستحق ومسدد)</option>
                                <option value="pending" {{ $statusFilter === 'pending' ? 'selected' : '' }}>المستحق غير المسدد فقط</option>
                                <option value="settled" {{ $statusFilter === 'settled' ? 'selected' : '' }}>المسدد مسبقاً (أرشيف)</option>
                            </select>
                        </div>
                    </div>
                </div>
            @endif
        </form>

        @if($selectedStaff)
            <!-- Top Summary KPI Cards -->
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="card bg-warning bg-opacity-10 border border-warning border-opacity-25 rounded-4 p-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="text-muted small fw-bold d-block">المستحق غير المسدد:</span>
                                <h4 class="fw-bold text-warning-emphasis mb-0 font-monospace">
                                    {{ number_format($stats['total_unsettled_amount'], 0) }} <small class="fs-6">د.ع</small>
                                </h4>
                            </div>
                            <div class="bg-warning text-dark p-2 rounded-3 fs-5">
                                <i class="fas fa-hourglass-half"></i>
                            </div>
                        </div>
                        <span class="small text-muted mt-2 d-block">عدد الخدمات المعلقة: ({{ $stats['total_unsettled_count'] }})</span>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card bg-primary bg-opacity-10 border border-primary border-opacity-25 rounded-4 p-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="text-muted small fw-bold d-block">المحدد حالياً للصرف:</span>
                                <h4 class="fw-bold text-primary mb-0 font-monospace" id="kpiSelectedAmount">
                                    0 <small class="fs-6">د.ع</small>
                                </h4>
                            </div>
                            <div class="bg-primary text-white p-2 rounded-3 fs-5">
                                <i class="fas fa-check-square"></i>
                            </div>
                        </div>
                        <span class="small text-muted mt-2 d-block" id="kpiSelectedCount">تم تحديد (0) بنود</span>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card bg-success bg-opacity-10 border border-success border-opacity-25 rounded-4 p-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="text-muted small fw-bold d-block">المسدد سابقاً (أرشيف):</span>
                                <h4 class="fw-bold text-success mb-0 font-monospace">
                                    {{ number_format($stats['total_settled_amount'], 0) }} <small class="fs-6">د.ع</small>
                                </h4>
                            </div>
                            <div class="bg-success text-white p-2 rounded-3 fs-5">
                                <i class="fas fa-check-double"></i>
                            </div>
                        </div>
                        <span class="small text-muted mt-2 d-block">عدد العمليات المسددة: ({{ $stats['total_settled_count'] }})</span>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card bg-secondary bg-opacity-10 border border-secondary border-opacity-25 rounded-4 p-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <span class="text-muted small fw-bold d-block">إجمالي الحركات المعروضة:</span>
                                <h4 class="fw-bold text-dark mb-0 font-monospace">
                                    {{ number_format($stats['total_all_amount'], 0) }} <small class="fs-6">د.ع</small>
                                </h4>
                            </div>
                            <div class="bg-secondary text-white p-2 rounded-3 fs-5">
                                <i class="fas fa-calculator"></i>
                            </div>
                        </div>
                        <span class="small text-muted mt-2 d-block">إجمالي البنود: ({{ $items->count() }})</span>
                    </div>
                </div>
            </div>

            @if(isset($pendingUnpostedSurgeries) && $pendingUnpostedSurgeries->isNotEmpty())
                <div class="alert alert-warning border-warning-subtle rounded-4 shadow-sm mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <div class="fw-bold text-dark">
                            <i class="fas fa-lock text-warning me-1"></i>
                            عمليات موقوفة عن المحاسبة ({{ $pendingUnpostedSurgeries->count() }}) — لا يمكن صرفها إلا بعد التقسيم والترحيل المحاسبي:
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach($pendingUnpostedSurgeries as $pSurg)
                            <div class="bg-white border rounded-3 px-3 py-2 small d-flex align-items-center gap-2">
                                <span class="badge bg-dark font-monospace">#{{ $pSurg['surgery_id'] }}</span>
                                <span class="fw-semibold">{{ $pSurg['patient_name'] }} — {{ $pSurg['surgery_type'] }}</span>
                                <span class="badge bg-warning-subtle text-dark">{{ $pSurg['status_label'] }}</span>
                                <a href="{{ $pSurg['action_url'] }}" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-0">{{ $pSurg['action_label'] }}</a>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Items Table -->
            <div class="table-responsive border rounded-4 mb-5 shadow-sm">
                <table class="table table-hover align-middle mb-0 text-center small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;">
                                <input type="checkbox" class="form-check-input" id="checkAll" title="تحديد / إلغاء تحديد الكل المتاح">
                            </th>
                            <th style="width: 110px;">التاريخ</th>
                            <th style="width: 100px;">رقم السجل</th>
                            <th class="text-start" style="min-width: 160px;">المريض</th>
                            <th class="text-start" style="min-width: 220px;">الخدمة / الإجراء</th>
                            <th style="width: 120px;">نوع التغطية</th>
                            <th style="width: 140px;">حصة الكادر (د.ع)</th>
                            <th style="width: 170px;">حالة السداد والتسوية</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $item)
                            <tr class="{{ $item['is_settled'] ? 'table-light text-muted opacity-75' : '' }}">
                                <td>
                                    @if($item['is_settled'])
                                        <input type="checkbox" class="form-check-input" disabled title="مسدد مسبقاً برقم [{{ $item['settlement_number'] }}]">
                                    @else
                                        <input type="checkbox" 
                                               class="form-check-input item-checkbox" 
                                               value="{{ $item['key'] }}"
                                               data-amount="{{ $item['amount'] }}"
                                               data-payload="{{ json_encode($item) }}">
                                    @endif
                                </td>
                                <td class="font-monospace">{{ $item['service_date'] }}</td>
                                <td><span class="badge bg-secondary font-monospace">{{ $item['reference_number'] }}</span></td>
                                <td class="text-start fw-bold text-dark">{{ $item['patient_name'] }}</td>
                                <td class="text-start">
                                    <span class="d-block text-dark fw-semibold">{{ $item['service_title'] }}</span>
                                </td>
                                <td>
                                    @if($item['coverage_type'] === 'health_insurance')
                                        <span class="badge bg-info text-dark">🛡️ ضمان صحي</span>
                                    @elseif($item['coverage_type'] === 'moi')
                                        <span class="badge bg-primary">🚔 قوى الأمن</span>
                                    @else
                                        <span class="badge bg-success">💵 نقدي (كاش)</span>
                                    @endif
                                </td>
                                <td class="font-monospace fw-bold text-primary fs-6">
                                    {{ number_format($item['amount'], 0) }}
                                </td>
                                <td>
                                    @if($item['is_settled'])
                                        <span class="badge bg-success d-inline-flex align-items-center gap-1 p-1 px-2">
                                            <i class="fas fa-check-circle"></i>
                                            <span>مسدد: {{ $item['settlement_number'] }}</span>
                                        </span>
                                        @if($item['settled_at'])
                                            <div class="text-muted font-monospace" style="font-size: 11px;">
                                                {{ \Carbon\Carbon::parse($item['settled_at'])->format('Y-m-d') }}
                                            </div>
                                        @endif
                                    @else
                                        <span class="badge bg-warning text-dark d-inline-flex align-items-center gap-1 p-1 px-2">
                                            <i class="fas fa-clock"></i>
                                            <span>مستحق غير مسدد</span>
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-5 text-muted">
                                    <i class="fas fa-inbox fs-2 d-block mb-2 text-secondary"></i>
                                    لا توجد حركات أو خدمات مطابقة لمعايير الفلترة المحددة لهذا الكادر.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Sticky Floating Action Footer -->
            <div class="fixed-bottom bg-white border-top shadow-lg py-3 px-4" style="z-index: 1040;">
                <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" id="btnToggleSelectAll">
                            <i class="fas fa-check-double me-1"></i> تحديد الكل المتاح
                        </button>
                        <div class="vr mx-2"></div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="text-muted small">المحدد للصرف:</span>
                            <span class="badge bg-primary fs-6 font-monospace" id="floatingCountBadge">0 خدمات</span>
                            <span class="fw-bold fs-5 text-primary font-monospace" id="floatingAmountDisplay">0 د.ع</span>
                        </div>
                    </div>

                    <div class="d-flex gap-2 align-items-center">
                        <!-- Print Statement Only Button -->
                        <a href="{{ route('accounting.staff-settlements.print-statement', request()->all()) }}" target="_blank" class="btn btn-outline-dark btn-sm rounded-pill px-3 shadow-sm d-flex align-items-center gap-2">
                            <i class="fas fa-print"></i>
                            <span>🖨️ طباعة كشف حساب للمراجعة</span>
                        </a>

                        <!-- Direct Instant Payout Button -->
                        <button type="button" class="btn btn-success btn-sm rounded-pill px-4 shadow d-flex align-items-center gap-2 fw-bold" id="btnOpenPayoutModal" disabled>
                            <i class="fas fa-money-bill-wave"></i>
                            <span>💵 اعتماد وصرف نقدي فوري</span>
                        </button>
                    </div>
                </div>
            </div>
        @else
            <!-- Placeholder when no staff is selected -->
            <div class="text-center py-5 my-5 text-muted">
                <div class="bg-light d-inline-block p-4 rounded-circle mb-3">
                    <i class="fas fa-user-md text-primary opacity-50" style="font-size: 3.5rem;"></i>
                </div>
                <h5 class="fw-bold text-dark">يرجى اختيار الطبيب أو المساعد من القائمة أعلاه</h5>
                <p class="small text-muted max-w-md mx-auto">اختر الكادر الطبي لعرض كشف حسابه التفصيلي بجميع العمليات والكشفيات والبدء بتحديد البنود المراد صرفها وتسويتها.</p>
            </div>
        @endif
    </div>
</div>

<!-- Modal: Quick Instant Payout Confirmation -->
@if($selectedStaff)
<div class="modal fade" id="payoutModal" tabindex="-1" aria-labelledby="payoutModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-success text-white rounded-top-4">
                <h5 class="modal-title fw-bold fs-6 d-flex align-items-center gap-2" id="payoutModalLabel">
                    <i class="fas fa-receipt"></i>
                    اعتماد تسوية وإصدار سند صرف نقدي رسمي
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('accounting.staff-settlements.payout') }}" method="POST" id="payoutForm">
                @csrf
                <input type="hidden" name="staff_type" value="{{ $staffType }}">
                <input type="hidden" name="staff_id" value="{{ $selectedStaff->id }}">
                <input type="hidden" name="selected_items_payload" id="modalPayloadInput" value="">

                <div class="modal-body p-4">
                    <!-- Staff Info card -->
                    <div class="bg-light p-3 rounded-3 border mb-3">
                        <div class="small text-muted">المستفيد من السند:</div>
                        <div class="fw-bold fs-6 text-dark">
                            {{ $staffType === 'doctor' ? ($selectedStaff->user?->name ?? 'طبيب #'.$selectedStaff->id) : $selectedStaff->name }}
                        </div>
                        <div class="small text-muted mt-1">
                            عدد الخدمات المحددة للتسوية: <span class="fw-bold text-primary font-monospace" id="modalItemsCount">0</span> خدمة
                        </div>
                    </div>

                    <!-- Total Amount Display -->
                    <div class="alert alert-success border-success border-opacity-25 rounded-3 text-center mb-3 py-2">
                        <div class="small text-muted">إجمالي مبلغ سند الصرف:</div>
                        <div class="fs-4 fw-bold font-monospace text-success" id="modalTotalAmount">0 د.ع</div>
                    </div>

                    <!-- Cash Box Selection -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">القاصة / الصندوق الصارف للنقدية: <span class="text-danger">*</span></label>
                        <select name="cash_box_account_id" class="form-select" required>
                            @foreach($cashAccounts as $cashAcc)
                                <option value="{{ $cashAcc->id }}" {{ $cashAcc->code === '134111' ? 'selected' : '' }}>
                                    {{ $cashAcc->code }} - {{ $cashAcc->name }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text small">سيتم تقييد السند محاسبياً: (مدين: مستحقات الكادر 232141 / دائن: الصندوق المختار).</div>
                    </div>

                    <!-- Notes -->
                    <div class="mb-2">
                        <label class="form-label small fw-semibold text-dark">ملاحظات أو بيان السند:</label>
                        <input type="text" name="notes" class="form-control" placeholder="صرف مستحقات أتعاب طبية...">
                    </div>
                </div>
                <div class="modal-footer bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-bold shadow-sm" id="btnConfirmSubmitPayout">
                        <i class="fas fa-check-circle me-1"></i> تأكيد السداد وإصدار السند
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // -------------------------------------------------------------
    // Live Search Autocomplete for Staff (Doctor / Assistant)
    // -------------------------------------------------------------
    const staffInput = document.getElementById('staff_search_input');
    const staffDropdown = document.getElementById('staff_dropdown');
    const staffHidden = document.getElementById('staff_id_hidden');
    const staffClearBtn = document.getElementById('staff_clear_btn');
    const filterForm = document.getElementById('filterForm');
    const staffOptions = document.querySelectorAll('.staff-option');
    const noResults = document.getElementById('staff_no_results');
    const countBadge = document.getElementById('staff_count_badge');

    function normalizeArabic(str) {
        if (!str) return '';
        return str.toString().toLowerCase()
            .replace(/[أإآ]/g, 'ا')
            .replace(/[ة]/g, 'ه')
            .replace(/[ى]/g, 'ي')
            .replace(/[ؤ]/g, 'و')
            .replace(/[ئ]/g, 'ي')
            .trim();
    }

    function filterStaffList(query) {
        const q = normalizeArabic(query);
        let visibleCount = 0;

        staffOptions.forEach(opt => {
            const searchData = normalizeArabic(opt.getAttribute('data-search') || '');
            if (!q || searchData.includes(q)) {
                opt.style.display = 'block';
                visibleCount++;
            } else {
                opt.style.display = 'none';
            }
        });

        if (countBadge) {
            countBadge.innerText = `${visibleCount} متاح`;
        }

        if (noResults) {
            if (visibleCount === 0) {
                noResults.classList.remove('d-none');
            } else {
                noResults.classList.add('d-none');
            }
        }
    }

    if (staffInput && staffDropdown) {
        // Show dropdown and filter on focus
        staffInput.addEventListener('focus', function () {
            filterStaffList(staffInput.value);
            staffDropdown.style.display = 'block';
        });

        // Filter on each keystroke
        staffInput.addEventListener('input', function () {
            filterStaffList(staffInput.value);
            staffDropdown.style.display = 'block';
        });

        // Select an item from dropdown
        staffOptions.forEach(opt => {
            opt.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                if (staffHidden) staffHidden.value = id;
                if (staffInput) staffInput.value = name;
                staffDropdown.style.display = 'none';
                if (filterForm) filterForm.submit();
            });
        });

        // Clear button
        if (staffClearBtn) {
            staffClearBtn.addEventListener('click', function () {
                if (staffInput) staffInput.value = '';
                if (staffHidden) staffHidden.value = '';
                filterStaffList('');
                staffDropdown.style.display = 'block';
                if (staffInput) staffInput.focus();
            });
        }

        // Keyboard navigation (Enter, Escape)
        staffInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const visibleOpts = Array.from(staffOptions).filter(opt => opt.style.display !== 'none');
                if (visibleOpts.length > 0) {
                    visibleOpts[0].click();
                } else if (filterForm && staffHidden && staffHidden.value) {
                    filterForm.submit();
                }
            } else if (e.key === 'Escape') {
                staffDropdown.style.display = 'none';
            }
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', function (e) {
            if (!staffInput.contains(e.target) && !staffDropdown.contains(e.target) && !(staffClearBtn && staffClearBtn.contains(e.target))) {
                staffDropdown.style.display = 'none';
            }
        });
    }

    // -------------------------------------------------------------
    // Item Selection & Floating Bar Calculation
    // -------------------------------------------------------------
    const checkAll = document.getElementById('checkAll');
    const btnToggleSelectAll = document.getElementById('btnToggleSelectAll');
    const itemCheckboxes = document.querySelectorAll('.item-checkbox');
    const kpiSelectedAmount = document.getElementById('kpiSelectedAmount');
    const kpiSelectedCount = document.getElementById('kpiSelectedCount');
    const floatingCountBadge = document.getElementById('floatingCountBadge');
    const floatingAmountDisplay = document.getElementById('floatingAmountDisplay');
    const btnOpenPayoutModal = document.getElementById('btnOpenPayoutModal');

    const modalPayloadInput = document.getElementById('modalPayloadInput');
    const modalItemsCount = document.getElementById('modalItemsCount');
    const modalTotalAmount = document.getElementById('modalTotalAmount');
    const payoutModalEl = document.getElementById('payoutModal');
    let payoutModal = null;
    if (payoutModalEl) {
        payoutModal = new bootstrap.Modal(payoutModalEl);
    }

    function calculateSelection() {
        let count = 0;
        let total = 0.0;
        let payload = [];

        itemCheckboxes.forEach(cb => {
            if (cb.checked && !cb.disabled) {
                count++;
                const amount = parseFloat(cb.dataset.amount || 0);
                total += amount;
                try {
                    payload.push(JSON.parse(cb.dataset.payload));
                } catch (e) {
                    console.error('Payload parse error', e);
                }
            }
        });

        const formatted = new Intl.NumberFormat('en-US').format(total) + ' د.ع';
        
        if (kpiSelectedAmount) kpiSelectedAmount.innerHTML = formatted;
        if (kpiSelectedCount) kpiSelectedCount.innerText = `تم تحديد (${count}) بنود`;
        if (floatingCountBadge) floatingCountBadge.innerText = `${count} خدمات`;
        if (floatingAmountDisplay) floatingAmountDisplay.innerText = formatted;

        if (btnOpenPayoutModal) {
            btnOpenPayoutModal.disabled = (count === 0);
        }

        if (modalPayloadInput) modalPayloadInput.value = JSON.stringify(payload);
        if (modalItemsCount) modalItemsCount.innerText = count;
        if (modalTotalAmount) modalTotalAmount.innerText = formatted;
    }

    if (checkAll) {
        checkAll.addEventListener('change', function () {
            itemCheckboxes.forEach(cb => {
                if (!cb.disabled) {
                    cb.checked = checkAll.checked;
                }
            });
            calculateSelection();
        });
    }

    if (btnToggleSelectAll) {
        btnToggleSelectAll.addEventListener('click', function () {
            const anyUnchecked = Array.from(itemCheckboxes).some(cb => !cb.disabled && !cb.checked);
            itemCheckboxes.forEach(cb => {
                if (!cb.disabled) {
                    cb.checked = anyUnchecked;
                }
            });
            if (checkAll) checkAll.checked = anyUnchecked;
            calculateSelection();
        });
    }

    itemCheckboxes.forEach(cb => {
        cb.addEventListener('change', function () {
            calculateSelection();
            if (checkAll) {
                const allChecked = Array.from(itemCheckboxes).every(c => c.disabled || c.checked);
                checkAll.checked = allChecked;
            }
        });
    });

    if (btnOpenPayoutModal && payoutModal) {
        btnOpenPayoutModal.addEventListener('click', function () {
            payoutModal.show();
        });
    }
});
</script>
@endpush
@endsection
