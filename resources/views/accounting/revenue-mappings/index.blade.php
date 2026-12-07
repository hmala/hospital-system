@extends('accounting.layout')

@section('title', 'ربط الخدمات والأقسام بشجرة الحسابات')

@section('accounting_content')
@php
    $activeMeta = $modulesMeta[$activeModule] ?? [];
    $defaultMap = $moduleData['default_mapping'];
    $categories = $moduleData['categories'];
    $items = $moduleData['items'];
@endphp

<!-- Broken Rules Alert -->
@if($brokenMappings->isNotEmpty())
<div class="alert alert-danger rounded-4 shadow-sm border-0 mb-4 d-flex align-items-start gap-3">
    <i class="fas fa-exclamation-triangle fs-4 mt-1"></i>
    <div>
        <div class="fw-bold mb-1">تنبيه رقابي: توجد ({{ $brokenMappings->count() }}) قاعدة ربط تشير إلى حساب موقوف أو أصبح تجميعياً بعد تفريعه!</div>
        <div class="small">النظام سيحول حركاتها مؤقتاً إلى الوسيط <code>2326111</code> لحين تحديثها:</div>
        <ul class="small mb-0 mt-1">
            @foreach($brokenMappings as $bm)
                <li>
                    <strong>{{ $modulesMeta[$bm->module]['label'] ?? $bm->module }}</strong> —
                    {{ $bm->scope_label ?: $bm->scope_key }}
                    (الحساب: <code>{{ $bm->account?->code ?? 'محذوف' }}</code> - {{ $bm->account?->name ?? '' }})
                </li>
            @endforeach
        </ul>
    </div>
</div>
@endif

<!-- Top KPI & Retroactive Clearing Banner -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="bg-white rounded-4 p-3 shadow-sm border border-slate-200 h-100 d-flex align-items-center justify-content-between">
            <div>
                <span class="text-muted small d-block">حالة القسم الحالي ({{ $activeMeta['label'] ?? '' }})</span>
                <div class="fw-bold fs-5 text-dark mt-1">
                    <span class="text-success">{{ number_format($moduleData['mapped_items_count']) }}</span> مربوطة
                    <span class="text-muted mx-1">/</span>
                    <span class="{{ $moduleData['unmapped_items_count'] > 0 ? 'text-warning' : 'text-muted' }}">{{ number_format($moduleData['unmapped_items_count']) }}</span> غير مربوطة
                </div>
            </div>
            <div class="bg-primary bg-opacity-10 text-primary p-3 rounded-4 fs-4">
                <i class="fas {{ $activeMeta['icon'] ?? 'fa-link' }}"></i>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="bg-white rounded-4 p-3 shadow-sm border border-slate-200 h-100 d-flex align-items-center justify-content-between">
            <div>
                <span class="text-muted small d-block">رصيد الوسيط الحالي (2326111)</span>
                <div class="fw-bold fs-5 font-monospace {{ $clearingBalance > 0 ? 'text-danger' : 'text-success' }} mt-1">
                    {{ number_format($clearingBalance, 2) }} د.ع
                </div>
                <span class="text-muted" style="font-size: 11px;">
                    وصولات غير جراحية قابلة للمزامنة: <strong>{{ number_format($pendingClearingCount) }}</strong>
                    @if(($pendingClearingAmount ?? 0) > 0)
                        (<span class="font-monospace text-primary fw-semibold">{{ number_format($pendingClearingAmount, 2) }} د.ع</span>)
                    @endif
                </span>
            </div>
            <div class="bg-danger bg-opacity-10 text-danger p-3 rounded-4 fs-4">
                <i class="fas fa-funnel-dollar"></i>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="bg-white rounded-4 p-3 shadow-sm border border-slate-200 h-100 d-flex flex-column justify-content-between">
            <div>
                <span class="fw-bold text-dark small d-block">مزامنة الوسيط 2326111 ونقل أرصدة الفروع</span>
                <span class="text-muted" style="font-size: 11px;">توليد قيد يومية مجمّع للوصولات غير المربوطة، أو نقل رصيد فرع متغيّر.</span>
            </div>
            <div class="mt-2 d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary rounded-3 flex-grow-1 fw-semibold" id="btnPreviewRetroClear">
                    <i class="fas fa-sync-alt me-1"></i> مزامنة الكل (2326111)
                </button>
                <button type="button" class="btn btn-sm btn-outline-warning text-dark rounded-3 fw-semibold" id="btnOpenMigrateModal" title="نقل رصيد من فرع قديم إلى فرع جديد">
                    <i class="fas fa-exchange-alt me-1"></i> نقل رصيد فرع
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Main Workspace Card -->
<div class="bg-white rounded-4 shadow-sm border border-slate-200 p-3 p-md-4">
    <!-- Module Switcher Tabs -->
    <div class="d-flex flex-wrap gap-2 pb-3 mb-4 border-bottom">
        @foreach($modulesMeta as $mKey => $mInfo)
            <a href="{{ route('accounting.revenue-mappings.index', ['module' => $mKey]) }}"
               class="btn btn-sm rounded-pill px-3 py-2 fw-semibold {{ $activeModule === $mKey ? 'btn-primary shadow-sm' : 'btn-light border text-dark' }}">
                <i class="fas {{ $mInfo['icon'] }} me-1"></i> {{ $mInfo['label'] }}
            </a>
        @endforeach
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h5 class="fw-bold text-dark mb-1">
                <i class="fas {{ $activeMeta['icon'] ?? 'fa-cog' }} text-primary me-1"></i>
                {{ $activeMeta['label'] ?? '' }}
            </h5>
            <p class="text-muted small mb-0">{{ $activeMeta['description'] ?? '' }} <span class="text-primary">(الأولوية: تخصيص الخدمة ⬅️ تخصيص الفئة ⬅️ افتراضي القسم)</span></p>
        </div>
        <a href="{{ route('accounting.chart.index') }}" class="btn btn-sm btn-outline-dark rounded-3">
            <i class="fas fa-sitemap me-1"></i> فتح الشجرة لإنشاء/تعديل فرع
        </a>
    </div>

    <!-- 1. Module Default Card -->
    <div class="card border-primary border-opacity-25 bg-primary bg-opacity-10 rounded-4 mb-4">
        <div class="card-body p-3">
            <div class="row g-3 align-items-end mapping-row-container"
                 data-module="{{ $activeModule }}"
                 data-scope-type="module_default"
                 data-scope-key="default"
                 data-scope-label="افتراضي قسم: {{ $activeMeta['label'] ?? $activeModule }}">
                <div class="col-lg-3">
                    <div class="fw-bold text-primary mb-1"><i class="fas fa-layer-group me-1"></i> الحساب الافتراضي للقسم كله</div>
                    <div class="small text-muted">ينطبق تلقائياً على أي فئة أو خدمة لم يُحدد لها حساب خاص.</div>
                </div>
                <div class="col-lg-5">
                    <label class="form-label small fw-semibold text-dark mb-1">حساب الإيراد في الشجرة (قابل للتقييد):</label>
                    <div class="position-relative">
                        <input type="hidden" class="map-account-id" value="{{ $defaultMap?->account_id ?? '' }}">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" class="form-control bg-white map-account-search"
                                   placeholder="ابحث بكود أو اسم الحساب..."
                                   value="{{ $defaultMap?->account ? $defaultMap->account->code.' - '.$defaultMap->account->name : '' }}"
                                   autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary bg-white map-clear-btn" title="مسح وإلغاء الربط"><i class="fas fa-times"></i></button>
                            <button type="button" class="btn btn-outline-secondary bg-white map-toggle-btn" title="فتح قائمة الحسابات"><i class="fas fa-chevron-down"></i></button>
                        </div>
                        <div class="map-dropdown list-group position-absolute w-100 shadow-lg border mt-1 d-none" style="z-index: 1060; max-height: 240px; overflow-y: auto;"></div>
                    </div>
                </div>
                <div class="col-lg-2">
                    <label class="form-label small fw-semibold text-dark mb-1">مركز الكلفة:</label>
                    <select class="form-select form-select-sm bg-white map-cost-center">
                        <option value="">-- بدون --</option>
                        @foreach($costCenters as $cc)
                            <option value="{{ $cc->id }}" {{ (int) ($defaultMap?->cost_center_id ?? 0) === (int) $cc->id ? 'selected' : '' }}>
                                {{ $cc->code }} - {{ $cc->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 d-flex gap-1 align-items-center">
                    <button type="button" class="btn btn-sm btn-primary rounded-3 px-2 flex-grow-1 fw-semibold btn-save-mapping">
                        <i class="fas fa-save me-1"></i> حفظ الافتراضي
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-info rounded-3 px-2 btn-sync-scope" title="مزامنة وصولات هذا القسم من الوسيط 2326111">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                </div>
                <div class="col-12 mapping-status-note small mt-1"></div>
            </div>
        </div>
    </div>

    <!-- 2. Categories Table (Bulk Mapping) -->
    @if($categories->isNotEmpty())
    <div class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold text-dark mb-0">
                <i class="fas fa-tags text-success me-1"></i>
                الربط حسب التصنيف / الفئة ({{ $categories->count() }} تصنيف — يربط عشرات الخدمات دفعة واحدة)
            </h6>
        </div>
        <div class="table-responsive border rounded-4">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th style="width: 24%;">التصنيف / الفئة</th>
                        <th class="text-center" style="width: 9%;">عدد الخدمات</th>
                        <th style="width: 34%;">تخصيص حساب الفئة (أو تركه للموروث)</th>
                        <th style="width: 17%;">مركز الكلفة</th>
                        <th class="text-center" style="width: 16%;">الإجراء / الحالة</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($categories as $cat)
                    @php
                        $own = $cat['own_mapping'];
                        $eff = $cat['effective_mapping'];
                    @endphp
                    <tr class="mapping-row-container"
                        data-module="{{ $activeModule }}"
                        data-scope-type="category"
                        data-scope-key="{{ $cat['key'] }}"
                        data-scope-label="فئة: {{ $cat['label'] }}">
                        <td>
                            <div class="fw-bold text-dark">{{ $cat['label'] }}</div>
                            <div class="mapping-status-note text-muted" style="font-size: 11px;">
                                @if($eff && $eff->account)
                                    <span class="{{ $own ? 'text-success fw-semibold' : 'text-primary' }}">
                                        {{ $cat['inherited_from'] }}: <code>{{ $eff->account->code }}</code> {{ $eff->account->name }}
                                    </span>
                                @else
                                    <span class="text-warning">{{ $cat['inherited_from'] }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-light text-dark border">{{ $cat['count'] }}</span>
                        </td>
                        <td>
                            <div class="position-relative">
                                <input type="hidden" class="map-account-id" value="{{ $own?->account_id ?? '' }}">
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control map-account-search"
                                           placeholder="{{ $eff?->account ? 'موروث: '.$eff->account->code.' - '.$eff->account->name : 'اختر حساباً للفئة...' }}"
                                           value="{{ $own?->account ? $own->account->code.' - '.$own->account->name : '' }}"
                                           autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary map-clear-btn" title="مسح التخصيص"><i class="fas fa-times"></i></button>
                                    <button type="button" class="btn btn-outline-secondary map-toggle-btn" title="فتح القائمة"><i class="fas fa-chevron-down"></i></button>
                                </div>
                                <div class="map-dropdown list-group position-absolute w-100 shadow-lg border mt-1 d-none" style="z-index: 1060; max-height: 240px; overflow-y: auto;"></div>
                            </div>
                        </td>
                        <td>
                            <select class="form-select form-select-sm map-cost-center">
                                <option value="">-- موروث / بدون --</option>
                                @foreach($costCenters as $cc)
                                    <option value="{{ $cc->id }}" {{ (int) ($own?->cost_center_id ?? 0) === (int) $cc->id ? 'selected' : '' }}>
                                        {{ $cc->code }} - {{ $cc->name }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td class="text-center">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-success rounded-3 px-2 btn-save-mapping">
                                    <i class="fas fa-save me-1"></i> حفظ
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-info rounded-3 px-2 btn-sync-scope" title="مزامنة وصولات هذه الفئة السابقة من 2326111">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <!-- 3. Individual Services Table -->
    <div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h6 class="fw-bold text-dark mb-0">
                <i class="fas fa-list-ul text-primary me-1"></i>
                الخدمات المفردة ({{ number_format($items->count()) }} خدمة) — خصّص خدمة بعينها أو اتركها ترث من فئتها
            </h6>
            <div class="d-flex gap-2 align-items-center">
                <div class="input-group input-group-sm" style="width: 280px;">
                    <span class="input-group-text bg-light"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" id="serviceItemsSearch" class="form-control" placeholder="بحث باسم الخدمة أو الكود أو الفئة...">
                </div>
                <select id="serviceItemsFilter" class="form-select form-select-sm" style="width: 170px;">
                    <option value="all">الكل</option>
                    <option value="custom">مخصصة يدوياً فقط</option>
                    <option value="unmapped">غير مربوطة فقط</option>
                </select>
            </div>
        </div>

        <div class="table-responsive border rounded-4" style="max-height: 540px; overflow-y: auto;">
            <table class="table table-hover align-middle mb-0 small" id="serviceItemsTable">
                <thead class="table-light sticky-top">
                    <tr>
                        <th style="width: 26%;">الخدمة / الفحص</th>
                        <th style="width: 15%;">الفئة والأسعار</th>
                        <th style="width: 31%;">تخصيص حساب خاص للخدمة (اختياري)</th>
                        <th style="width: 15%;">مركز الكلفة</th>
                        <th class="text-center" style="width: 13%;">حفظ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $idx => $item)
                    @php
                        $own = $item['own_mapping'];
                        $eff = $item['effective_mapping'];
                        $isCustom = ! empty($own);
                        $isUnmapped = empty($eff);
                    @endphp
                    <tr class="mapping-row-container service-item-row {{ $idx >= 100 ? 'd-none extra-hidden-row' : '' }}"
                        data-search="{{ mb_strtolower($item['name'].' '.$item['code'].' '.$item['category_label']) }}"
                        data-custom="{{ $isCustom ? '1' : '0' }}"
                        data-unmapped="{{ $isUnmapped ? '1' : '0' }}"
                        data-module="{{ $activeModule }}"
                        data-scope-type="service_item"
                        data-scope-key="{{ $item['id'] }}"
                        data-scope-label="خدمة: {{ $item['name'] }}">
                        <td>
                            <div class="fw-bold text-dark">{{ $item['name'] }}</div>
                            <div class="mapping-status-note" style="font-size: 11px;">
                                @if($eff && $eff->account)
                                    <span class="{{ $own ? 'text-success fw-semibold' : 'text-primary' }}">
                                        {{ $item['inherited_from'] }}: <code>{{ $eff->account->code }}</code> {{ $eff->account->name }}
                                    </span>
                                @else
                                    <span class="text-warning">{{ $item['inherited_from'] }}</span>
                                @endif
                            </div>
                        </td>
                        <td>
                            <div class="text-muted">{{ $item['category_label'] }}</div>
                            <div class="font-monospace" style="font-size: 11px;">
                                نقد: <strong>{{ number_format($item['price'], 0) }}</strong>
                                @if($item['hi_price'] > 0) | ضمان: {{ number_format($item['hi_price'], 0) }} @endif
                                @if($item['moi_price'] > 0) | داخلية: {{ number_format($item['moi_price'], 0) }} @endif
                            </div>
                        </td>
                        <td>
                            <div class="position-relative">
                                <input type="hidden" class="map-account-id" value="{{ $own?->account_id ?? '' }}">
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control map-account-search"
                                           placeholder="{{ $eff?->account ? 'يرث: '.$eff->account->code.' - '.$eff->account->name : 'تخصيص حساب للخدمة...' }}"
                                           value="{{ $own?->account ? $own->account->code.' - '.$own->account->name : '' }}"
                                           autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary map-clear-btn" title="مسح التخصيص"><i class="fas fa-times"></i></button>
                                    <button type="button" class="btn btn-outline-secondary map-toggle-btn" title="فتح القائمة"><i class="fas fa-chevron-down"></i></button>
                                </div>
                                <div class="map-dropdown list-group position-absolute w-100 shadow-lg border mt-1 d-none" style="z-index: 1060; max-height: 220px; overflow-y: auto;"></div>
                            </div>
                        </td>
                        <td>
                            <select class="form-select form-select-sm map-cost-center">
                                <option value="">-- موروث / بدون --</option>
                                @foreach($costCenters as $cc)
                                    <option value="{{ $cc->id }}" {{ (int) ($own?->cost_center_id ?? 0) === (int) $cc->id ? 'selected' : '' }}>
                                        {{ $cc->code }} - {{ $cc->name }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td class="text-center">
                            <div class="d-inline-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-3 px-2 btn-save-mapping">
                                    <i class="fas fa-save me-1"></i> حفظ
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-info rounded-3 px-2 btn-sync-scope" title="مزامنة وصولات هذه الخدمة السابقة من 2326111">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">لا توجد خدمات مسجلة في هذا القسم حالياً.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->count() > 100)
            <div class="text-center mt-2" id="showAllItemsWrap">
                <button type="button" class="btn btn-sm btn-light border rounded-pill px-4" id="btnShowAllItems">
                    عرض جميع الخدمات ({{ number_format($items->count()) }}) أو استخدم البحث الفوري أعلاه
                </button>
            </div>
        @endif
    </div>
</div>
@endsection

@push('modals')
<!-- Retroactive Clearing Preview Modal -->
<div class="modal fade" id="retroClearModal" tabindex="-1" aria-hidden="true" dir="rtl">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-dark">
                    <i class="fas fa-funnel-dollar text-primary me-1"></i> معاينة تصفية الوصولات غير الجراحية من الوسيط 2326111
                </h5>
                <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <div class="alert alert-info small rounded-3 mb-2">
                    سيتم إنشاء <strong>قيد يومية مجمّع ومرتب</strong> (من حـ/ الوسيط <code>2326111</code> إلى حسابات الإيرادات المربوطة) للوصولات غير الجراحية فقط. العمليات الجراحية لا تُمس نهائياً.
                </div>
                <div id="retroScopeBanner" class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-2 mb-3 d-none"></div>
                <div id="retroResultAlert" class="alert alert-success small rounded-3 d-none mb-3"></div>
                <div id="retroPreviewLoading" class="text-center py-4 text-muted">
                    <i class="fas fa-spinner fa-spin fs-4 mb-2 d-block"></i> جاري احتساب الأرصدة...
                </div>
                <div id="retroPreviewBody" class="d-none">
                    <div class="row g-2 mb-3 text-center">
                        <div class="col-6">
                            <div class="bg-light rounded-3 p-2 border">
                                <span class="text-muted small d-block">عدد الوصولات القابلة للمزامنة</span>
                                <strong class="fs-5 text-dark" id="retroCount">0</strong>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="bg-light rounded-3 p-2 border">
                                <span class="text-muted small d-block">إجمالي المبلغ المرحل للإيرادات</span>
                                <strong class="fs-5 text-success font-monospace" id="retroAmount">0.00 د.ع</strong>
                            </div>
                        </div>
                    </div>
                    <div class="table-responsive border rounded-3" style="max-height: 280px; overflow-y: auto;">
                        <table class="table table-sm mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>كود الحساب</th>
                                    <th>اسم الحساب المستلم</th>
                                    <th class="text-end">المبلغ المرحل (د.ع)</th>
                                </tr>
                            </thead>
                            <tbody id="retroSummaryBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light rounded-3 px-3" data-bs-dismiss="modal">إغلاق</button>
                <form action="{{ route('accounting.revenue-mappings.retroactive-execute') }}" method="POST" id="retroExecuteForm">
                    @csrf
                    <input type="hidden" name="module" id="retroScopeModule" value="">
                    <input type="hidden" name="scope_type" id="retroScopeType" value="">
                    <input type="hidden" name="scope_key" id="retroScopeKey" value="">
                    <input type="hidden" name="scope_label" id="retroScopeLabel" value="">
                    <button type="submit" class="btn btn-success rounded-3 px-4 fw-bold" id="btnRetroExecute" disabled>
                        <i class="fas fa-check-circle me-1"></i> تنفيذ المزامنة وتوليد القيد الآن
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Branch Balance Migration Modal -->
<div class="modal fade" id="migrateBranchModal" tabindex="-1" aria-hidden="true" dir="rtl">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold text-dark">
                    <i class="fas fa-exchange-alt text-warning me-1"></i> نقل الرصيد بين فرعين عند تغيير الربط
                </h5>
                <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <div class="alert alert-warning bg-opacity-10 border-warning border-opacity-50 small rounded-3 mb-3">
                    يُنشئ هذا الإجراء <strong>قيد تسوية رسمي متوازن</strong> بتاريخ اليوم لنقل الرصيد من الفرع القديم إلى الفرع الجديد دون المساس بالقيود التاريخية المرحلة.
                </div>

                <input type="hidden" id="migScopeModule" value="">
                <input type="hidden" id="migScopeType" value="">
                <input type="hidden" id="migScopeKey" value="">
                <input type="hidden" id="migScopeLabel" value="">

                <div id="migScopeContextBadge" class="badge bg-info bg-opacity-10 text-dark border border-info border-opacity-25 px-3 py-2 mb-3 d-none"></div>
                <div id="migResultAlert" class="alert small rounded-3 d-none mb-3"></div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-dark mb-1">من الحساب القديم (المصدر):</label>
                        <div class="position-relative mig-acc-wrap" data-source="all">
                            <input type="hidden" id="migFromAccountId" value="">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                <input type="text" class="form-control bg-white mig-acc-search" id="migFromAccountSearch" placeholder="ابحث بكود أو اسم الحساب القديم..." autocomplete="off">
                                <button type="button" class="btn btn-outline-secondary mig-acc-clear" title="مسح"><i class="fas fa-times"></i></button>
                                <button type="button" class="btn btn-outline-secondary mig-acc-toggle" title="فتح القائمة"><i class="fas fa-chevron-down"></i></button>
                            </div>
                            <div class="mig-acc-dropdown list-group position-absolute w-100 shadow-lg border mt-1 d-none" style="z-index: 1070; max-height: 220px; overflow-y: auto;"></div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-dark mb-1">إلى الحساب الجديد (الهدف):</label>
                        <div class="position-relative mig-acc-wrap" data-source="postable">
                            <input type="hidden" id="migToAccountId" value="">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                <input type="text" class="form-control bg-white mig-acc-search" id="migToAccountSearch" placeholder="ابحث بكود أو اسم الحساب الجديد..." autocomplete="off">
                                <button type="button" class="btn btn-outline-secondary mig-acc-clear" title="مسح"><i class="fas fa-times"></i></button>
                                <button type="button" class="btn btn-outline-secondary mig-acc-toggle" title="فتح القائمة"><i class="fas fa-chevron-down"></i></button>
                            </div>
                            <div class="mig-acc-dropdown list-group position-absolute w-100 shadow-lg border mt-1 d-none" style="z-index: 1070; max-height: 220px; overflow-y: auto;"></div>
                        </div>
                    </div>
                </div>

                <div class="mb-3 p-3 bg-light rounded-3 border">
                    <label class="form-label small fw-bold text-dark d-block mb-2">نطاق الرصيد المراد نقله:</label>
                    <div class="form-check mb-2" id="migScopeOnlyWrap">
                        <input class="form-check-input" type="radio" name="migMode" id="migModeScopeOnly" value="scope_only">
                        <label class="form-check-label small fw-semibold" for="migModeScopeOnly">
                            نقل حركات الخدمة/النطاق الحالي فقط (مفيد إذا الحساب القديم يضم خدمات أخرى تبقى فيه)
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="migMode" id="migModeFullBalance" value="full_balance" checked>
                        <label class="form-check-label small fw-semibold" for="migModeFullBalance">
                            نقل كامل رصيد الحساب القديم إلى الحساب الجديد (أو الرصيد ضمن الفترة المحددة)
                        </label>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">من تاريخ (اختياري):</label>
                        <input type="date" class="form-control form-control-sm" id="migDateFrom">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">إلى تاريخ (اختياري):</label>
                        <input type="date" class="form-control form-control-sm" id="migDateTo">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">مركز الكلفة (اختياري):</label>
                        <select class="form-select form-select-sm" id="migCostCenterId">
                            <option value="">-- بدون --</option>
                            @foreach($costCenters as $cc)
                                <option value="{{ $cc->id }}">{{ $cc->code }} - {{ $cc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div id="migPreviewBox" class="bg-light rounded-3 p-3 border d-none">
                    <div class="row g-2 text-center">
                        <div class="col-md-4">
                            <span class="text-muted small d-block">رصيد المصدر الحالي</span>
                            <strong class="font-monospace text-dark" id="migFromBal">0.00 د.ع</strong>
                        </div>
                        <div class="col-md-4">
                            <span class="text-muted small d-block">رصيد الهدف الحالي</span>
                            <strong class="font-monospace text-dark" id="migToBal">0.00 د.ع</strong>
                        </div>
                        <div class="col-md-4">
                            <span class="text-muted small d-block">المبلغ القابل للنقل</span>
                            <strong class="font-monospace fs-5 text-success" id="migTransferAmount">0.00 د.ع</strong>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-light rounded-3 px-3" data-bs-dismiss="modal">إغلاق</button>
                <button type="button" class="btn btn-outline-primary rounded-3 px-3 fw-semibold" id="btnPreviewMigration">
                    <i class="fas fa-calculator me-1"></i> معاينة المبلغ
                </button>
                <button type="button" class="btn btn-warning rounded-3 px-4 fw-bold text-dark" id="btnExecuteMigration" disabled>
                    <i class="fas fa-check-circle me-1"></i> تنفيذ النقل وتوليد القيد
                </button>
            </div>
        </div>
    </div>
</div>
@endpush

@push('scripts')
<script>
    const POSTABLE_ACCOUNTS = @json($postableAccounts, JSON_UNESCAPED_UNICODE);
    const ALL_MIGRATE_ACCOUNTS = @json($allTreeAccountsForMigrate, JSON_UNESCAPED_UNICODE);
    const UPSERT_URL = "{{ route('accounting.revenue-mappings.upsert') }}";
    const RETRO_PREVIEW_URL = "{{ route('accounting.revenue-mappings.retroactive-preview') }}";
    const RETRO_EXECUTE_URL = "{{ route('accounting.revenue-mappings.retroactive-execute') }}";
    const MIGRATE_PREVIEW_URL = "{{ route('accounting.revenue-mappings.migrate-preview') }}";
    const MIGRATE_EXECUTE_URL = "{{ route('accounting.revenue-mappings.migrate-execute') }}";
    const CSRF_TOKEN = "{{ csrf_token() }}";

    function escapeMapHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    document.querySelectorAll('.mapping-row-container').forEach(container => {
        const searchInput = container.querySelector('.map-account-search');
        const hiddenId = container.querySelector('.map-account-id');
        const dropdown = container.querySelector('.map-dropdown');
        const clearBtn = container.querySelector('.map-clear-btn');
        const toggleBtn = container.querySelector('.map-toggle-btn');
        const ccSelect = container.querySelector('.map-cost-center');
        const saveBtn = container.querySelector('.btn-save-mapping');

        if (!searchInput || !dropdown || !saveBtn) return;

        function renderAccounts(query, showAll = false) {
            const q = query.trim().toLowerCase();
            if (!showAll && q.length < 1) {
                dropdown.classList.add('d-none');
                dropdown.innerHTML = '';
                return;
            }

            const matches = (q === '' && showAll
                ? POSTABLE_ACCOUNTS
                : POSTABLE_ACCOUNTS.filter(a => a.code.toLowerCase().includes(q) || a.name.toLowerCase().includes(q))
            ).slice(0, 30);

            if (matches.length === 0) {
                dropdown.innerHTML = '<div class="p-2 text-muted text-center small">لا توجد حسابات مطابقة</div>';
                dropdown.classList.remove('d-none');
                return;
            }

            dropdown.innerHTML = matches.map(a => `
                <button type="button" class="list-group-item list-group-item-action py-2 px-2 text-end map-acc-opt"
                        data-id="${a.id}" data-code="${escapeMapHtml(a.code)}" data-name="${escapeMapHtml(a.name)}">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <span class="fw-semibold text-dark">${escapeMapHtml(a.name)}</span>
                        <span class="badge ${a.account_type === 'revenue' ? 'bg-success' : 'bg-secondary'} font-monospace">${escapeMapHtml(a.code)}</span>
                    </div>
                </button>
            `).join('');
            dropdown.classList.remove('d-none');

            dropdown.querySelectorAll('.map-acc-opt').forEach(opt => {
                opt.addEventListener('click', () => {
                    hiddenId.value = opt.dataset.id;
                    searchInput.value = `${opt.dataset.code} - ${opt.dataset.name}`;
                    dropdown.classList.add('d-none');
                });
            });
        }

        searchInput.addEventListener('input', () => {
            if (searchInput.value.trim() === '') {
                hiddenId.value = '';
            }
            renderAccounts(searchInput.value, false);
        });

        clearBtn?.addEventListener('click', () => {
            hiddenId.value = '';
            searchInput.value = '';
            dropdown.classList.add('d-none');
            saveMapping();
        });

        toggleBtn?.addEventListener('click', () => {
            if (!dropdown.classList.contains('d-none')) {
                dropdown.classList.add('d-none');
            } else {
                renderAccounts(searchInput.value, true);
                searchInput.focus();
            }
        });

        document.addEventListener('click', (e) => {
            if (!container.contains(e.target)) {
                dropdown.classList.add('d-none');
            }
        });

        function saveMapping() {
            const origHtml = saveBtn.innerHTML;
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

            fetch(UPSERT_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    module: container.dataset.module,
                    scope_type: container.dataset.scopeType,
                    scope_key: container.dataset.scopeKey,
                    scope_label: container.dataset.scopeLabel,
                    account_id: hiddenId.value || null,
                    cost_center_id: ccSelect?.value || null,
                })
            })
            .then(res => res.json().then(data => ({ ok: res.ok, data })))
            .then(({ ok, data }) => {
                saveBtn.disabled = false;
                if (!ok || !data.success) {
                    saveBtn.innerHTML = origHtml;
                    alert(data.message || 'تعذر حفظ الربط.');
                    return;
                }

                saveBtn.innerHTML = '<i class="fas fa-check"></i> تم';
                setTimeout(() => { saveBtn.innerHTML = origHtml; }, 1200);

                const statusNote = container.querySelector('.mapping-status-note');
                if (statusNote && data.mapping) {
                    let html = `<span class="text-success fw-semibold">مخصص الآن: <code>${escapeMapHtml(data.mapping.account_code)}</code> ${escapeMapHtml(data.mapping.account_name)}</span>`;
                    if (data.previous_account) {
                        const prev = data.previous_account;
                        html += `
                            <div class="mt-1 p-2 rounded-3 bg-warning bg-opacity-10 border border-warning border-opacity-50 d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <span class="text-dark" style="font-size: 11px;">
                                    <i class="fas fa-exchange-alt text-warning me-1"></i>
                                    تغيّر الفرع من <code>${escapeMapHtml(prev.code)}</code> (${escapeMapHtml(prev.name)} — الرصيد: ${new Intl.NumberFormat('en-US', { minimumFractionDigits: 2 }).format(prev.balance)} د.ع)
                                </span>
                                <button type="button"
                                        class="btn btn-sm btn-warning fw-semibold rounded-2 py-0 px-2 btn-trigger-migrate"
                                        data-from-id="${prev.id}"
                                        data-from-code="${escapeMapHtml(prev.code)}"
                                        data-from-name="${escapeMapHtml(prev.name)}"
                                        data-to-id="${data.mapping.account_id}"
                                        data-to-code="${escapeMapHtml(data.mapping.account_code)}"
                                        data-to-name="${escapeMapHtml(data.mapping.account_name)}"
                                        data-module="${escapeMapHtml(container.dataset.module || '')}"
                                        data-scope-type="${escapeMapHtml(container.dataset.scopeType || '')}"
                                        data-scope-key="${escapeMapHtml(container.dataset.scopeKey || '')}"
                                        data-scope-label="${escapeMapHtml(container.dataset.scopeLabel || '')}">
                                    نقل الرصيد للفرع الجديد
                                </button>
                            </div>`;
                    }
                    statusNote.innerHTML = html;
                } else if (statusNote && data.cleared) {
                    statusNote.innerHTML = `<span class="text-muted">أُزيل التخصيص (سيستخدم التوريث عند إعادة التحميل)</span>`;
                }
            })
            .catch(() => {
                saveBtn.disabled = false;
                saveBtn.innerHTML = origHtml;
                alert('حدث خطأ في الاتصال بالخادم.');
            });
        }

        saveBtn.addEventListener('click', saveMapping);
    });

    // Search & filter individual services
    const serviceSearchInput = document.getElementById('serviceItemsSearch');
    const serviceFilterSelect = document.getElementById('serviceItemsFilter');
    const showAllBtn = document.getElementById('btnShowAllItems');
    let showAllClicked = false;

    function filterServiceRows() {
        const q = (serviceSearchInput?.value || '').trim().toLowerCase();
        const mode = serviceFilterSelect?.value || 'all';
        let shown = 0;

        document.querySelectorAll('.service-item-row').forEach((row, idx) => {
            const matchesText = !q || (row.dataset.search || '').includes(q);
            const matchesMode = mode === 'all'
                || (mode === 'custom' && row.dataset.custom === '1')
                || (mode === 'unmapped' && row.dataset.unmapped === '1');

            const shouldShow = matchesText && matchesMode && (q !== '' || mode !== 'all' || showAllClicked || idx < 100);
            row.classList.toggle('d-none', !shouldShow);
            if (shouldShow) shown++;
        });

        const wrap = document.getElementById('showAllItemsWrap');
        if (wrap) {
            wrap.classList.toggle('d-none', q !== '' || mode !== 'all' || showAllClicked);
        }
    }

    serviceSearchInput?.addEventListener('input', filterServiceRows);
    serviceFilterSelect?.addEventListener('change', filterServiceRows);
    showAllBtn?.addEventListener('click', () => {
        showAllClicked = true;
        filterServiceRows();
    });

    // Retroactive 2326111 clearing preview (global or scoped)
    function openRetroSyncModal(scope = null) {
        const modalEl = document.getElementById('retroClearModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const loading = document.getElementById('retroPreviewLoading');
        const body = document.getElementById('retroPreviewBody');
        const btnExec = document.getElementById('btnRetroExecute');
        const scopeBanner = document.getElementById('retroScopeBanner');
        const resultAlert = document.getElementById('retroResultAlert');

        document.getElementById('retroScopeModule').value = scope?.module || '';
        document.getElementById('retroScopeType').value = scope?.scopeType || '';
        document.getElementById('retroScopeKey').value = scope?.scopeKey || '';
        document.getElementById('retroScopeLabel').value = scope?.scopeLabel || '';

        resultAlert.classList.add('d-none');
        resultAlert.innerHTML = '';

        if (scope && scope.scopeKey) {
            scopeBanner.textContent = `نطاق المزامنة: ${scope.scopeLabel || (scope.module + ' / ' + scope.scopeKey)}`;
            scopeBanner.classList.remove('d-none');
        } else {
            scopeBanner.classList.add('d-none');
            scopeBanner.textContent = '';
        }

        loading.classList.remove('d-none');
        loading.innerHTML = '<i class="fas fa-spinner fa-spin fs-4 mb-2 d-block"></i> جاري احتساب الأرصدة...';
        body.classList.add('d-none');
        btnExec.disabled = true;
        modal.show();

        const params = new URLSearchParams();
        if (scope?.module) params.set('module', scope.module);
        if (scope?.scopeType) params.set('scope_type', scope.scopeType);
        if (scope?.scopeKey) params.set('scope_key', scope.scopeKey);
        const url = params.toString() ? `${RETRO_PREVIEW_URL}?${params.toString()}` : RETRO_PREVIEW_URL;

        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(res => res.json())
            .then(data => {
                loading.classList.add('d-none');
                body.classList.remove('d-none');
                document.getElementById('retroCount').textContent = new Intl.NumberFormat('en-US').format(data.payments_count || 0);
                document.getElementById('retroAmount').textContent = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2 }).format(data.total_cleared_amount || 0) + ' د.ع';

                const tbody = document.getElementById('retroSummaryBody');
                if (data.summary && data.summary.length > 0) {
                    tbody.innerHTML = data.summary.map(row => `
                        <tr>
                            <td class="font-monospace fw-bold">${escapeMapHtml(row.code)}</td>
                            <td>${escapeMapHtml(row.name)}</td>
                            <td class="text-end font-monospace fw-bold text-success">${new Intl.NumberFormat('en-US', { minimumFractionDigits: 2 }).format(row.amount)}</td>
                        </tr>
                    `).join('');
                    btnExec.disabled = false;
                } else {
                    tbody.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">لا توجد وصولات مربوطة قابلة للمزامنة في هذا النطاق حالياً.</td></tr>';
                    btnExec.disabled = true;
                }
            })
            .catch(() => {
                loading.innerHTML = '<span class="text-danger">تعذر تحميل المعاينة.</span>';
            });
    }

    document.getElementById('btnPreviewRetroClear')?.addEventListener('click', () => openRetroSyncModal(null));

    document.addEventListener('click', (e) => {
        const syncBtn = e.target.closest('.btn-sync-scope');
        if (syncBtn) {
            const container = syncBtn.closest('.mapping-row-container');
            if (!container) return;
            openRetroSyncModal({
                module: container.dataset.module,
                scopeType: container.dataset.scopeType,
                scopeKey: container.dataset.scopeKey,
                scopeLabel: container.dataset.scopeLabel,
            });
            return;
        }

        const migBtn = e.target.closest('.btn-trigger-migrate');
        if (migBtn) {
            openMigrateModal({
                fromId: migBtn.dataset.fromId,
                fromLabel: `${migBtn.dataset.fromCode} - ${migBtn.dataset.fromName}`,
                toId: migBtn.dataset.toId,
                toLabel: `${migBtn.dataset.toCode} - ${migBtn.dataset.toName}`,
                module: migBtn.dataset.module,
                scopeType: migBtn.dataset.scopeType,
                scopeKey: migBtn.dataset.scopeKey,
                scopeLabel: migBtn.dataset.scopeLabel,
            });
        }
    });

    document.getElementById('retroExecuteForm')?.addEventListener('submit', function (e) {
        e.preventDefault();
        const btnExec = document.getElementById('btnRetroExecute');
        const resultAlert = document.getElementById('retroResultAlert');
        const origHtml = btnExec.innerHTML;
        btnExec.disabled = true;
        btnExec.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> جاري الترحيل...';

        fetch(RETRO_EXECUTE_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                module: document.getElementById('retroScopeModule').value || null,
                scope_type: document.getElementById('retroScopeType').value || null,
                scope_key: document.getElementById('retroScopeKey').value || null,
                scope_label: document.getElementById('retroScopeLabel').value || null,
            })
        })
        .then(res => res.json().then(data => ({ ok: res.ok, data })))
        .then(({ ok, data }) => {
            btnExec.innerHTML = origHtml;
            if (!ok || !data.success) {
                btnExec.disabled = false;
                resultAlert.className = 'alert alert-danger small rounded-3 mb-3';
                resultAlert.textContent = data.message || 'تعذر تنفيذ المزامنة.';
                resultAlert.classList.remove('d-none');
                return;
            }
            resultAlert.className = 'alert alert-success small rounded-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2';
            resultAlert.innerHTML = `
                <span><i class="fas fa-check-circle me-1"></i> ${escapeMapHtml(data.message)}</span>
                ${data.print_url ? `<a href="${escapeMapHtml(data.print_url)}" target="_blank" class="btn btn-sm btn-outline-success fw-semibold rounded-3"><i class="fas fa-print me-1"></i> عرض/طباعة القيد (${escapeMapHtml(data.entry_number)})</a>` : ''}
            `;
            resultAlert.classList.remove('d-none');
            btnExec.disabled = true;
        })
        .catch(() => {
            btnExec.disabled = false;
            btnExec.innerHTML = origHtml;
            alert('حدث خطأ في الاتصال بالخادم.');
        });
    });

    // Branch Balance Migration Modal + ICD-10 Dropdowns
    document.querySelectorAll('#migrateBranchModal .mig-acc-wrap').forEach(wrap => {
        const listSource = wrap.dataset.source === 'all' ? ALL_MIGRATE_ACCOUNTS : POSTABLE_ACCOUNTS;
        const hidden = wrap.querySelector('input[type="hidden"]');
        const search = wrap.querySelector('.mig-acc-search');
        const dropdown = wrap.querySelector('.mig-acc-dropdown');
        const clearBtn = wrap.querySelector('.mig-acc-clear');
        const toggleBtn = wrap.querySelector('.mig-acc-toggle');

        function renderMigList(qStr, showAll = false) {
            const q = qStr.trim().toLowerCase();
            if (!showAll && q.length < 1) {
                dropdown.classList.add('d-none');
                dropdown.innerHTML = '';
                return;
            }
            const matches = (q === '' && showAll
                ? listSource
                : listSource.filter(a => a.code.toLowerCase().includes(q) || a.name.toLowerCase().includes(q))
            ).slice(0, 35);

            if (matches.length === 0) {
                dropdown.innerHTML = '<div class="p-2 text-muted text-center small">لا توجد حسابات مطابقة</div>';
                dropdown.classList.remove('d-none');
                return;
            }

            dropdown.innerHTML = matches.map(a => `
                <button type="button" class="list-group-item list-group-item-action py-2 px-2 text-end mig-acc-opt"
                        data-id="${a.id}" data-code="${escapeMapHtml(a.code)}" data-name="${escapeMapHtml(a.name)}">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <span class="fw-semibold text-dark">${escapeMapHtml(a.name)}</span>
                        <span class="badge ${a.account_type === 'revenue' ? 'bg-success' : 'bg-secondary'} font-monospace">${escapeMapHtml(a.code)}</span>
                    </div>
                </button>
            `).join('');
            dropdown.classList.remove('d-none');

            dropdown.querySelectorAll('.mig-acc-opt').forEach(opt => {
                opt.addEventListener('click', () => {
                    hidden.value = opt.dataset.id;
                    search.value = `${opt.dataset.code} - ${opt.dataset.name}`;
                    dropdown.classList.add('d-none');
                });
            });
        }

        search.addEventListener('input', () => {
            if (search.value.trim() === '') hidden.value = '';
            renderMigList(search.value, false);
        });
        clearBtn?.addEventListener('click', () => {
            hidden.value = '';
            search.value = '';
            dropdown.classList.add('d-none');
        });
        toggleBtn?.addEventListener('click', () => {
            if (!dropdown.classList.contains('d-none')) {
                dropdown.classList.add('d-none');
            } else {
                renderMigList(search.value, true);
                search.focus();
            }
        });
        document.addEventListener('click', (e) => {
            if (!wrap.contains(e.target)) dropdown.classList.add('d-none');
        });
    });

    function openMigrateModal(opts = {}) {
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('migrateBranchModal'));
        document.getElementById('migFromAccountId').value = opts.fromId || '';
        document.getElementById('migFromAccountSearch').value = opts.fromLabel || '';
        document.getElementById('migToAccountId').value = opts.toId || '';
        document.getElementById('migToAccountSearch').value = opts.toLabel || '';

        document.getElementById('migScopeModule').value = opts.module || '';
        document.getElementById('migScopeType').value = opts.scopeType || '';
        document.getElementById('migScopeKey').value = opts.scopeKey || '';
        document.getElementById('migScopeLabel').value = opts.scopeLabel || '';

        const hasScope = Boolean(opts.module && opts.scopeType && opts.scopeKey);
        const scopeOnlyRadio = document.getElementById('migModeScopeOnly');
        const fullBalRadio = document.getElementById('migModeFullBalance');
        const scopeBadge = document.getElementById('migScopeContextBadge');

        scopeOnlyRadio.disabled = !hasScope;
        if (hasScope) {
            scopeOnlyRadio.checked = true;
            scopeBadge.textContent = `النطاق المحدد: ${opts.scopeLabel || (opts.module + ' / ' + opts.scopeKey)}`;
            scopeBadge.classList.remove('d-none');
        } else {
            fullBalRadio.checked = true;
            scopeBadge.classList.add('d-none');
        }

        document.getElementById('migPreviewBox').classList.add('d-none');
        document.getElementById('migResultAlert').classList.add('d-none');
        document.getElementById('btnExecuteMigration').disabled = true;

        modal.show();
        if (opts.fromId && opts.toId) {
            previewAccountMigration();
        }
    }

    function previewAccountMigration() {
        const fromId = document.getElementById('migFromAccountId').value;
        const toId = document.getElementById('migToAccountId').value;
        const mode = document.querySelector('input[name="migMode"]:checked')?.value || 'full_balance';
        const resultAlert = document.getElementById('migResultAlert');
        const previewBox = document.getElementById('migPreviewBox');
        const execBtn = document.getElementById('btnExecuteMigration');

        resultAlert.classList.add('d-none');
        if (!fromId || !toId) {
            resultAlert.className = 'alert alert-warning small rounded-3 mb-3';
            resultAlert.textContent = 'يرجى اختيار الحساب القديم والحساب الجديد أولاً.';
            resultAlert.classList.remove('d-none');
            return;
        }

        const params = new URLSearchParams({
            from_account_id: fromId,
            to_account_id: toId,
            mode: mode,
        });
        const m = document.getElementById('migScopeModule').value;
        const st = document.getElementById('migScopeType').value;
        const sk = document.getElementById('migScopeKey').value;
        const df = document.getElementById('migDateFrom').value;
        const dt = document.getElementById('migDateTo').value;
        if (m) params.set('module', m);
        if (st) params.set('scope_type', st);
        if (sk) params.set('scope_key', sk);
        if (df) params.set('date_from', df);
        if (dt) params.set('date_to', dt);

        fetch(`${MIGRATE_PREVIEW_URL}?${params.toString()}`, { headers: { 'Accept': 'application/json' } })
            .then(res => res.json().then(data => ({ ok: res.ok, data })))
            .then(({ ok, data }) => {
                if (!ok || !data.success) {
                    previewBox.classList.add('d-none');
                    execBtn.disabled = true;
                    resultAlert.className = 'alert alert-danger small rounded-3 mb-3';
                    resultAlert.textContent = data.message || 'تعذر احتساب الرصيد القابل للنقل.';
                    resultAlert.classList.remove('d-none');
                    return;
                }
                const fmt = v => new Intl.NumberFormat('en-US', { minimumFractionDigits: 2 }).format(v || 0) + ' د.ع';
                document.getElementById('migFromBal').textContent = fmt(data.from_account?.current_balance);
                document.getElementById('migToBal').textContent = fmt(data.to_account?.current_balance);
                document.getElementById('migTransferAmount').textContent = fmt(data.transferable_amount);
                previewBox.classList.remove('d-none');
                execBtn.disabled = !(Number(data.transferable_amount || 0) > 0);
            })
            .catch(() => {
                resultAlert.className = 'alert alert-danger small rounded-3 mb-3';
                resultAlert.textContent = 'حدث خطأ أثناء المعاينة.';
                resultAlert.classList.remove('d-none');
            });
    }

    document.getElementById('btnOpenMigrateModal')?.addEventListener('click', () => openMigrateModal({}));
    document.getElementById('btnPreviewMigration')?.addEventListener('click', previewAccountMigration);
    document.querySelectorAll('input[name="migMode"]').forEach(r => {
        r.addEventListener('change', () => {
            if (document.getElementById('migFromAccountId').value && document.getElementById('migToAccountId').value) {
                previewAccountMigration();
            }
        });
    });

    document.getElementById('btnExecuteMigration')?.addEventListener('click', () => {
        const execBtn = document.getElementById('btnExecuteMigration');
        const resultAlert = document.getElementById('migResultAlert');
        const origHtml = execBtn.innerHTML;
        execBtn.disabled = true;
        execBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> جاري النقل...';

        fetch(MIGRATE_EXECUTE_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                from_account_id: document.getElementById('migFromAccountId').value,
                to_account_id: document.getElementById('migToAccountId').value,
                mode: document.querySelector('input[name="migMode"]:checked')?.value || 'full_balance',
                module: document.getElementById('migScopeModule').value || null,
                scope_type: document.getElementById('migScopeType').value || null,
                scope_key: document.getElementById('migScopeKey').value || null,
                scope_label: document.getElementById('migScopeLabel').value || null,
                cost_center_id: document.getElementById('migCostCenterId').value || null,
                date_from: document.getElementById('migDateFrom').value || null,
                date_to: document.getElementById('migDateTo').value || null,
            })
        })
        .then(res => res.json().then(data => ({ ok: res.ok, data })))
        .then(({ ok, data }) => {
            execBtn.innerHTML = origHtml;
            if (!ok || !data.success) {
                execBtn.disabled = false;
                resultAlert.className = 'alert alert-danger small rounded-3 mb-3';
                resultAlert.textContent = data.message || 'تعذر تنفيذ نقل الرصيد.';
                resultAlert.classList.remove('d-none');
                return;
            }
            resultAlert.className = 'alert alert-success small rounded-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2';
            resultAlert.innerHTML = `
                <span><i class="fas fa-check-circle me-1"></i> ${escapeMapHtml(data.message)}</span>
                ${data.print_url ? `<a href="${escapeMapHtml(data.print_url)}" target="_blank" class="btn btn-sm btn-outline-success fw-semibold rounded-3"><i class="fas fa-print me-1"></i> عرض/طباعة القيد (${escapeMapHtml(data.entry_number)})</a>` : ''}
            `;
            resultAlert.classList.remove('d-none');
            execBtn.disabled = true;
        })
        .catch(() => {
            execBtn.disabled = false;
            execBtn.innerHTML = origHtml;
            alert('حدث خطأ في الاتصال بالخادم.');
        });
    });
</script>
@endpush
