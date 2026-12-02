@extends('layouts.app')

@section('title', 'سجل مطالبات وخدمات الضمان الصحي')

@section('content')
<div class="container-fluid px-4 py-3">
    <!-- Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">الرئيسية</a></li>
                    <li class="breadcrumb-item"><a href="#">الحسابات والمالية</a></li>
                    <li class="breadcrumb-item active" aria-current="page">مطالبات الضمان الصحي</li>
                </ol>
            </nav>
            <h3 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                <i class="fas fa-shield-alt text-primary"></i>
                <span>سجل مطالبات وخدمات الضمان الصحي</span>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-7 fw-normal">كشف تفصيلي تنفيذي</span>
            </h3>
            <p class="text-muted small mb-0">متابعة دقيقة لكل مريض وفئة ضمانه، الخدمات المقدمة، أسعار الخدمات، المبالغ المقبوضة نقداً، ومطالبات المستشفى لدى هيئة الضمان</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 d-print-none">
            <a href="{{ route('insurance.claims.export', array_merge(request()->query(), ['view_mode' => $viewMode])) }}" class="btn btn-success btn-sm rounded-pill px-3 fw-bold shadow-sm">
                <i class="fas fa-file-excel me-1.5"></i> تصدير إكسيل (Excel)
            </a>
            <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-bold bg-white shadow-sm">
                <i class="fas fa-print me-1.5"></i> طباعة الكشف
            </button>
            <a href="{{ route('treasury.index') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-bold bg-white shadow-sm">
                <i class="fas fa-vault me-1.5"></i> خزينة المستشفى
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-4 border-0 shadow-sm mb-3 d-print-none">
            <i class="fas fa-check-circle me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-4 border-0 shadow-sm mb-3 d-print-none">
            <i class="fas fa-exclamation-triangle me-1"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show rounded-4 border-0 shadow-sm mb-3 d-print-none">
            <i class="fas fa-info-circle me-1"></i> {{ session('warning') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- لوحة المطابقة المحاسبية اللحظية (الأستاذ العام 132111 / 132112 مقابل أرقام المطالبات) -->
    @if(isset($reconciliation))
    <div class="row g-3 mb-4 d-print-none">
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm rounded-4 bg-white border-top border-3 border-info h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="fw-bold text-dark">
                            <i class="fas fa-shield-alt text-info me-1"></i>
                            مطابقة ذمم هيأة الضمان الصحي الوطنية (<span class="font-monospace text-primary">132111</span>)
                        </div>
                        @if(abs($reconciliation['hi_variance']) < 1)
                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5">
                                <i class="fas fa-check-circle me-1"></i> مطابق للأستاذ العام 100%
                            </span>
                        @else
                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle rounded-pill px-2.5 font-monospace">
                                فارق: {{ number_format($reconciliation['hi_variance']) }} د.ع
                            </span>
                        @endif
                    </div>
                    <div class="row g-2 text-center small">
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light">
                                <div class="text-muted">مجموع المطالبات المفتوحة بالوصولات</div>
                                <div class="fw-bold fs-6 text-info font-monospace">{{ number_format($reconciliation['hi_open_claims']) }} د.ع</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light">
                                <div class="text-muted">رصيد حساب 132111 بالأستاذ العام</div>
                                <div class="fw-bold fs-6 text-dark font-monospace">{{ number_format($reconciliation['hi_gl_balance']) }} د.ع</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm rounded-4 bg-white border-top border-3 border-primary h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="fw-bold text-dark">
                            <i class="fas fa-shield-halved text-primary me-1"></i>
                            مطابقة ذمم قوى الأمن الداخلي — MOI (<span class="font-monospace text-primary">132112</span>)
                        </div>
                        @if(abs($reconciliation['moi_variance']) < 1)
                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5">
                                <i class="fas fa-check-circle me-1"></i> مطابق للأستاذ العام 100%
                            </span>
                        @else
                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle rounded-pill px-2.5 font-monospace">
                                فارق: {{ number_format($reconciliation['moi_variance']) }} د.ع
                            </span>
                        @endif
                    </div>
                    <div class="row g-2 text-center small">
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light">
                                <div class="text-muted">مجموع المطالبات المفتوحة بالوصولات</div>
                                <div class="fw-bold fs-6 text-primary font-monospace">{{ number_format($reconciliation['moi_open_claims']) }} د.ع</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light">
                                <div class="text-muted">رصيد حساب 132112 بالأستاذ العام</div>
                                <div class="fw-bold fs-6 text-dark font-monospace">{{ number_format($reconciliation['moi_gl_balance']) }} د.ع</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    <!-- الوجبات الشهرية التلقائية للمطالبات والتحصيل المحاسبي -->
    @if(isset($batches) && $batches->isNotEmpty())
    <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white d-print-none">
        <div class="card-header bg-white border-bottom py-2.5 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-layer-group text-primary me-1"></i>
                    الوجبات الشهرية التلقائية للمطالبات (Batches) والتحصيل المالي
                </h6>
                <small class="text-muted">كل وصل ضمان أو داخلية يأخذ رقم مطالبة تلقائياً ويُجمّع هنا حسب الشهر للرفع والتحصيل وإقفال ذمم 132111 / 132112.</small>
            </div>
            <button class="btn btn-sm btn-outline-secondary rounded-pill px-3" type="button" data-bs-toggle="collapse" data-bs-target="#claimBatchesCollapse">
                <i class="fas fa-chevron-down me-1"></i> عرض / إخفاء الوجبات ({{ $batches->count() }})
            </button>
        </div>
        <div class="collapse show" id="claimBatchesCollapse">
            <div class="table-responsive" style="max-height: 290px;">
                <table class="table table-sm table-hover align-middle mb-0 text-center small">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th>رقم الوجبة</th>
                            <th>الجهة الضامنة</th>
                            <th>الشهر</th>
                            <th>عدد الوصولات</th>
                            <th class="text-end">إجمالي المطالبة (د.ع)</th>
                            <th class="text-end">المحصّل (د.ع)</th>
                            <th>الحالة</th>
                            <th>إجراءات التحصيل والفلترة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($batches as $batch)
                            @php
                                $batchTotal = (float) ($batch->total_claim_amount ?? 0);
                                $batchBadge = match($batch->status) {
                                    'collected' => 'bg-success-subtle text-success border-success-subtle',
                                    'submitted' => 'bg-primary-subtle text-primary border-primary-subtle',
                                    default => 'bg-warning-subtle text-dark border-warning-subtle',
                                };
                            @endphp
                            <tr>
                                <td><span class="badge bg-dark font-monospace">{{ $batch->batch_number }}</span></td>
                                <td>
                                    <span class="badge {{ $batch->insurance_type === 'moi' ? 'bg-primary-subtle text-primary' : 'bg-info-subtle text-info' }} border">
                                        {{ $batch->insurance_type === 'moi' ? 'قوى الأمن الداخلي (132112)' : 'الضمان الصحي (132111)' }}
                                    </span>
                                </td>
                                <td class="font-monospace fw-semibold">{{ $batch->period_month }}</td>
                                <td class="fw-bold">{{ number_format($batch->claims_count ?? 0) }}</td>
                                <td class="text-end font-monospace fw-bold text-primary">{{ number_format($batchTotal) }} د.ع</td>
                                <td class="text-end font-monospace fw-bold text-success">{{ number_format($batch->collected_amount ?? 0) }} د.ع</td>
                                <td><span class="badge border {{ $batchBadge }}">{{ $batch->status_label }}</span></td>
                                <td class="text-nowrap">
                                    <a href="{{ route('insurance.claims.index', ['batch_id' => $batch->id, 'view_mode' => 'receipt']) }}" class="btn btn-xs btn-outline-secondary rounded-pill px-2">
                                        <i class="fas fa-filter me-1"></i> عرض الوصولات
                                    </a>
                                    @if($batch->status === 'open' && $batchTotal > 0)
                                        <form action="{{ route('insurance.claims.batches.submit', $batch->id) }}" method="POST" class="d-inline" onsubmit="return confirm('تثبيت وإرسال هذه الوجبة للجهة الضامنة؟ سيتم فتح وجبة جديدة تلقائياً لأي وصولات لاحقة في نفس الشهر.');">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-outline-primary rounded-pill px-2">
                                                <i class="fas fa-paper-plane me-1"></i> إرسال للجهة
                                            </button>
                                        </form>
                                    @endif
                                    @if($batch->status !== 'collected' && $batchTotal > 0)
                                        <button type="button" class="btn btn-xs btn-success rounded-pill px-2"
                                                onclick="openCollectBatchModal({{ $batch->id }}, '{{ $batch->batch_number }}', '{{ addslashes($batch->insurance_label) }}', {{ $batchTotal }})">
                                            <i class="fas fa-hand-holding-usd me-1"></i> تحصيل وسند قبض
                                        </button>
                                    @elseif($batch->collectionJournalEntry)
                                        <span class="badge bg-light text-dark border font-monospace">قيد: {{ $batch->collectionJournalEntry->entry_number }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

    <!-- بطاقات المؤشرات المالية للضمان (KPI Cards) -->
    <div class="row g-3 mb-4">
        <!-- 1. إجمالي مطالبات الضمان -->
        <div class="col-12 col-sm-6 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-white">
                <div class="card-body p-3 border-start border-4 border-info d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-uppercase fw-bold text-muted" style="font-size: 0.72rem;">إجمالي مطالبات الضمان</span>
                            <div class="rounded-circle p-1 bg-info bg-opacity-10 text-info" style="width: 28px; height: 28px; display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-shield-halved" style="font-size: 0.85rem;"></i>
                            </div>
                        </div>
                        <h4 class="fw-bold text-info mb-1">
                            {{ number_format($kpis->total_insurance_share ?? 0) }} <small class="fs-7 text-muted">د.ع</small>
                        </h4>
                    </div>
                    <div class="small text-muted mt-2 d-flex justify-content-between align-items-center" style="font-size: 0.73rem;">
                        <span>ذمم مدينة قيد التحصيل</span>
                        <span class="badge bg-info-subtle text-info fw-bold">حصة الضمان</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. إجمالي المدفوع نقداً من المرضى -->
        <div class="col-12 col-sm-6 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-white">
                <div class="card-body p-3 border-start border-4 border-success d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-uppercase fw-bold text-muted" style="font-size: 0.72rem;">تحمل المرضى نقداً</span>
                            <div class="rounded-circle p-1 bg-success bg-opacity-10 text-success" style="width: 28px; height: 28px; display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-hand-holding-dollar" style="font-size: 0.85rem;"></i>
                            </div>
                        </div>
                        <h4 class="fw-bold text-success mb-1">
                            + {{ number_format($kpis->total_patient_paid ?? 0) }} <small class="fs-7 text-muted">د.ع</small>
                        </h4>
                    </div>
                    <div class="small text-muted mt-2 d-flex justify-content-between align-items-center" style="font-size: 0.73rem;">
                        <span>نقد مقبوض في الصندوق</span>
                        <span class="badge bg-success-subtle text-success fw-bold">نسبة التحمل (Copay)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. إجمالي القيمة الاستحقاقية للخدمات -->
        <div class="col-12 col-sm-6 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-white">
                <div class="card-body p-3 border-start border-4 border-primary d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-uppercase fw-bold text-muted" style="font-size: 0.72rem;">إجمالي أسعار الخدمات</span>
                            <div class="rounded-circle p-1 bg-primary bg-opacity-10 text-primary" style="width: 28px; height: 28px; display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-file-invoice-dollar" style="font-size: 0.85rem;"></i>
                            </div>
                        </div>
                        <h4 class="fw-bold text-primary mb-1">
                            {{ number_format($kpis->total_gross ?? 0) }} <small class="fs-7 text-muted">د.ع</small>
                        </h4>
                    </div>
                    <div class="small text-muted mt-2 d-flex justify-content-between align-items-center" style="font-size: 0.73rem;">
                        <span>(نقد المريض + حصة الضمان)</span>
                        <span class="badge bg-primary-subtle text-primary fw-bold">استحقاق كلي</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. عدد المطالبات والخدمات -->
        <div class="col-12 col-sm-6 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-white">
                <div class="card-body p-3 border-start border-4 border-warning d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-uppercase fw-bold text-muted" style="font-size: 0.72rem;">عدد الخدمات المسددة</span>
                            <div class="rounded-circle p-1 bg-warning bg-opacity-10 text-warning" style="width: 28px; height: 28px; display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-receipt" style="font-size: 0.85rem;"></i>
                            </div>
                        </div>
                        <h4 class="fw-bold text-dark mb-1">
                            {{ number_format($kpis->total_claims ?? 0) }} <small class="fs-7 text-muted">إيصال</small>
                        </h4>
                    </div>
                    <div class="small text-muted mt-2 d-flex justify-content-between align-items-center" style="font-size: 0.73rem;">
                        <span>إجمالي حركات الضمان</span>
                        <span class="badge bg-warning-subtle text-dark fw-bold">عمليات مسجلة</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. عدد المرضى المستفيدين -->
        <div class="col-12 col-sm-6 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-white">
                <div class="card-body p-3 border-start border-4 border-dark d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-uppercase fw-bold text-muted" style="font-size: 0.72rem;">المرضى المستفيدين</span>
                            <div class="rounded-circle p-1 bg-dark bg-opacity-10 text-dark" style="width: 28px; height: 28px; display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-users" style="font-size: 0.85rem;"></i>
                            </div>
                        </div>
                        <h4 class="fw-bold text-dark mb-1">
                            {{ number_format($kpis->total_patients ?? 0) }} <small class="fs-7 text-muted">مريض</small>
                        </h4>
                    </div>
                    <div class="small text-muted mt-2 d-flex justify-content-between align-items-center" style="font-size: 0.73rem;">
                        <span>مرضى فريدين بالفترة</span>
                        <span class="badge bg-light text-dark border fw-bold">مشمول بالضمان</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- شريط ملخص فئات الضمان السريع -->
    @if($categoryBreakdown->isNotEmpty())
    <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white d-print-none">
        <div class="card-body p-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <span class="fw-bold text-dark small"><i class="fas fa-tags text-primary me-1"></i> توزيع المطالبات حسب فئات الضمان للمرضى:</span>
                <span class="text-muted small">انقر على أي فئة للفلترة الفورية</span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @foreach($categoryBreakdown as $cb)
                <a href="{{ route('insurance.claims.index', array_merge(request()->except(['category_id', 'page']), ['category_id' => $categories->firstWhere('name', $cb->cat_name)?->id])) }}" 
                   class="btn btn-sm {{ request('category_id') == $categories->firstWhere('name', $cb->cat_name)?->id ? 'btn-primary' : 'btn-light border' }} rounded-pill px-3 py-1 text-decoration-none d-flex align-items-center gap-2">
                    <span class="fw-bold">{{ $cb->cat_name }}</span>
                    @if($cb->cat_code && $cb->cat_code !== 'N/A')
                        <span class="badge bg-secondary-subtle text-secondary">{{ $cb->cat_code }}</span>
                    @endif
                    <span class="badge bg-primary text-white rounded-pill">{{ number_format($cb->claims_count) }} مطالبة</span>
                    <span class="fw-bold small text-info">{{ number_format($cb->total_share) }} د.ع</span>
                </a>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    <!-- فلتر البحث المتقدم وشريط التحكم -->
    <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white d-print-none">
        <div class="card-body p-3">
            <form action="{{ route('insurance.claims.index') }}" method="GET" id="insuranceClaimsFilterForm">
                <!-- شريط أزرار الفترات السريعة -->
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3 pb-2 border-bottom">
                    <span class="small fw-bold text-muted me-1"><i class="fas fa-calendar-alt text-primary me-1"></i> الفترة السريعة:</span>
                    <button type="button" class="btn btn-xs rounded-pill px-2.5 py-1 fw-bold {{ request('quick_period') == 'today' ? 'btn-primary' : 'btn-light border' }}" onclick="applyQuickPeriod('today')">اليوم</button>
                    <button type="button" class="btn btn-xs rounded-pill px-2.5 py-1 fw-bold {{ request('quick_period') == 'yesterday' ? 'btn-primary' : 'btn-light border' }}" onclick="applyQuickPeriod('yesterday')">أمس</button>
                    <button type="button" class="btn btn-xs rounded-pill px-2.5 py-1 fw-bold {{ request('quick_period') == 'this_week' ? 'btn-primary' : 'btn-light border' }}" onclick="applyQuickPeriod('this_week')">هذا الأسبوع</button>
                    <button type="button" class="btn btn-xs rounded-pill px-2.5 py-1 fw-bold {{ request('quick_period') == 'this_month' ? 'btn-primary' : 'btn-light border' }}" onclick="applyQuickPeriod('this_month')">هذا الشهر</button>
                    <button type="button" class="btn btn-xs rounded-pill px-2.5 py-1 fw-bold {{ request('quick_period') == 'last_month' ? 'btn-primary' : 'btn-light border' }}" onclick="applyQuickPeriod('last_month')">الشهر السابق</button>
                    <button type="button" class="btn btn-xs rounded-pill px-2.5 py-1 fw-bold {{ request('quick_period') == 'this_year' ? 'btn-primary' : 'btn-light border' }}" onclick="applyQuickPeriod('this_year')">هذا العام</button>
                    <button type="button" class="btn btn-xs rounded-pill px-2.5 py-1 fw-bold {{ request('quick_period') == 'all' || (!request('quick_period') && !request('from_date') && !request('to_date')) ? 'btn-primary' : 'btn-light border' }}" onclick="applyQuickPeriod('all')">كل الأوقات</button>
                    <input type="hidden" name="quick_period" id="quickPeriodInput" value="{{ request('quick_period') }}">
                </div>

                <div class="row g-2 align-items-end">
                    <!-- من تاريخ -->
                    <div class="col-12 col-sm-6 col-md-2">
                        <label class="form-label small text-muted mb-1 fw-semibold">من تاريخ</label>
                        <input type="date" name="from_date" class="form-control form-control-sm rounded-3" value="{{ request('from_date') }}">
                    </div>

                    <!-- إلى تاريخ -->
                    <div class="col-12 col-sm-6 col-md-2">
                        <label class="form-label small text-muted mb-1 fw-semibold">إلى تاريخ</label>
                        <input type="date" name="to_date" class="form-control form-control-sm rounded-3" value="{{ request('to_date') }}">
                    </div>

                    <!-- فئة الضمان للمريض -->
                    <div class="col-12 col-sm-6 col-md-2">
                        <label class="form-label small text-muted mb-1 fw-semibold">فئة ضمان المريض</label>
                        <select name="category_id" class="form-select form-select-sm rounded-3">
                            <option value="">جميع فئات الضمان</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ request('category_id') == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }} {{ $category->code ? '(' . $category->code . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- نوع الخدمة / القسم -->
                    <div class="col-12 col-sm-6 col-md-2">
                        <label class="form-label small text-muted mb-1 fw-semibold">نوع الخدمة / القسم</label>
                        <select name="payment_type" class="form-select form-select-sm rounded-3">
                            <option value="">جميع الأقسام</option>
                            @foreach($paymentTypes as $key => $label)
                                <option value="{{ $key }}" {{ request('payment_type') == $key ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- الطبيب المعالج / الاستشاري -->
                    <div class="col-12 col-sm-6 col-md-2">
                        <label class="form-label small text-muted mb-1 fw-semibold">الطبيب المعالج / الاستشاري</label>
                        <select name="doctor_id" class="form-select form-select-sm rounded-3">
                            <option value="">جميع الأطباء</option>
                            @foreach($doctors as $doc)
                                <option value="{{ $doc->id }}" {{ request('doctor_id') == $doc->id ? 'selected' : '' }}>
                                    د. {{ preg_replace('/^(د\.\s*)+/u', '', $doc->user?->name) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- البحث النصي -->
                    <div class="col-12 col-sm-6 col-md-2">
                        <label class="form-label small text-muted mb-1 fw-semibold">بحث سريع</label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="search" class="form-control rounded-start-3" placeholder="المريض، المطالبة، الإيصال..." value="{{ request('search') }}">
                            <button type="submit" class="btn btn-primary rounded-end-3" title="بحث">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>

                    <!-- الجهة الضامنة -->
                    <div class="col-12 col-sm-6 col-md-4">
                        <label class="form-label small text-muted mb-1 fw-semibold">الجهة الضامنة</label>
                        <select name="insurance_type" class="form-select form-select-sm rounded-3">
                            <option value="">الكل (الضمان الصحي + قوى الأمن الداخلي)</option>
                            <option value="hi" {{ request('insurance_type') === 'hi' ? 'selected' : '' }}>الضمان الصحي الوطني (132111)</option>
                            <option value="moi" {{ request('insurance_type') === 'moi' ? 'selected' : '' }}>وزارة الداخلية / قوى الأمن (132112)</option>
                        </select>
                    </div>

                    <!-- الوجبة الشهرية -->
                    <div class="col-12 col-sm-6 col-md-4">
                        <label class="form-label small text-muted mb-1 fw-semibold">رقم الوجبة الشهرية</label>
                        <select name="batch_id" class="form-select form-select-sm rounded-3">
                            <option value="">جميع الوجبات الشهرية</option>
                            @foreach($allBatchesForFilter ?? [] as $bFilter)
                                <option value="{{ $bFilter->id }}" {{ (string) request('batch_id') === (string) $bFilter->id ? 'selected' : '' }}>
                                    {{ $bFilter->batch_number }} ({{ $bFilter->status_label }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- حالة المطالبة -->
                    <div class="col-12 col-sm-6 col-md-4">
                        <label class="form-label small text-muted mb-1 fw-semibold">حالة المطالبة</label>
                        <select name="claim_status" class="form-select form-select-sm rounded-3">
                            <option value="">جميع الحالات</option>
                            <option value="pending" {{ request('claim_status') === 'pending' ? 'selected' : '' }}>مفتوحة / قيد التجميع</option>
                            <option value="claimed" {{ request('claim_status') === 'claimed' ? 'selected' : '' }}>مرسلة للجهة الضامنة</option>
                            <option value="settled" {{ request('claim_status') === 'settled' ? 'selected' : '' }}>محصّلة ومغلقة</option>
                        </select>
                    </div>
                </div>

                <input type="hidden" name="view_mode" value="{{ $viewMode }}">

                <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top">
                    <span class="small text-muted">
                        <i class="fas fa-filter text-secondary me-1"></i> الفلاتر الحالية تعرض: 
                        <strong class="text-primary">{{ $kpis->total_patients ?? 0 }}</strong> مريض (مجموع <strong class="text-primary">{{ $kpis->total_claims ?? 0 }}</strong> مطالبة)
                    </span>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold">
                            <i class="fas fa-check me-1"></i> تطبيق الفلترة
                        </button>
                        <a href="{{ route('insurance.claims.index') }}" class="btn btn-light btn-sm border rounded-pill px-3 text-muted">
                            <i class="fas fa-undo me-1"></i> إعادة ضبط
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- جدول كشف وسجلات مطالبات الضمان الصحي -->
    <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden mb-4">
        <div class="card-header bg-white py-3 border-0 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                    <i class="fas fa-list-check text-primary"></i>
                    <span>{{ $viewMode === 'patient_grouped' ? 'كشف مطالبات الضمان الصحي (مجمّع حسب المرضى)' : 'تفاصيل مطالبات الخدمات الطبية (حسب الوصولات)' }}</span>
                    @if($viewMode === 'patient_grouped')
                        <span class="badge bg-light text-dark border fw-normal fs-7">عرض {{ $patientsPaginated->firstItem() ?? 0 }} إلى {{ $patientsPaginated->lastItem() ?? 0 }} من أصل {{ $patientsPaginated->total() }} مريض</span>
                    @else
                        <span class="badge bg-light text-dark border fw-normal fs-7">عرض {{ $claims->firstItem() ?? 0 }} إلى {{ $claims->lastItem() ?? 0 }} من أصل {{ $claims->total() }} مطالبة</span>
                    @endif
                </h5>
                <p class="text-muted small mb-0 mt-1">
                    @if($viewMode === 'patient_grouped')
                        يتم عرض كل مريض ومجموعة خدماته وفحوصاته الطبية المسددة تباعاً تليها المجاميع الخاصة به ثم المريض التالي
                    @else
                        يتم عرض الوصولات والسندات بشكل فردي ومفصل محاسبياً
                    @endif
                </p>
            </div>
            <div class="d-flex align-items-center gap-2 d-print-none">
                <!-- مبدل طريقة العرض -->
                <div class="btn-group p-0.5 bg-light rounded-pill border shadow-xs">
                    <a href="{{ request()->fullUrlWithQuery(['view_mode' => 'patient_grouped']) }}" class="btn btn-sm rounded-pill px-3 {{ $viewMode === 'patient_grouped' ? 'btn-primary text-white shadow-sm fw-bold' : 'btn-light text-muted' }}" title="عرض تجميعي لكل مريض تتبعه خدماته ومجاميعه">
                        <i class="fas fa-users me-1"></i> حسب المريض
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['view_mode' => 'receipt']) }}" class="btn btn-sm rounded-pill px-3 {{ $viewMode === 'receipt' ? 'btn-primary text-white shadow-sm fw-bold' : 'btn-light text-muted' }}" title="عرض فردي مسطح لكل وصل">
                        <i class="fas fa-receipt me-1"></i> حسب الوصل
                    </a>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0 text-nowrap" id="insuranceClaimsTable">
                @if($viewMode === 'patient_grouped')
                    <!-- ==================== العرض المجمّع حسب المرضى ==================== -->
                    <thead class="table-light border-top border-bottom" style="font-size: 0.8rem;">
                        <tr>
                            <th class="ps-3 py-3" style="width: 50px;">#</th>
                            <th>رقم الإيصال والمطالبة</th>
                            <th>التاريخ والوقت</th>
                            <th>القسم / نوع الخدمة</th>
                            <th>الطبيب المعالج / الاستشاري</th>
                            <th>تفاصيل الفحص / الخدمة</th>
                            <th class="text-end">السعر الكلي</th>
                            <th class="text-end">تحمل المريض (نقداً)</th>
                            <th class="text-end pe-3">مطالبة الضمان</th>
                            <th class="text-center">التغطية</th>
                            <th class="text-center d-print-none">طباعة</th>
                        </tr>
                    </thead>
                    <tbody style="font-size: 0.84rem;">
                        @forelse($patientsPaginated as $pIndex => $pItem)
                        @php
                            $patient = $patientsMap->get($pItem->patient_id);
                            $patientPayments = $paymentsByPatient->get($pItem->patient_id, collect());
                            $categoryName = $patient?->healthInsuranceCategory?->name ?? 'غير محدد';
                            $categoryCode = $patient?->healthInsuranceCategory?->code;
                            $cardNo = $patient?->insurance_card_no ?: '—';
                            $patientGross = (float)$pItem->total_gross;
                            $patientPaid = (float)$pItem->total_patient_paid;
                            $patientInsurance = (float)$pItem->total_insurance_share;
                            $patientCoverage = $patientGross > 0 ? round(($patientInsurance / $patientGross) * 100, 1) : 0;
                            
                            $catBadgeClass = match($categoryCode) {
                                'A' => 'bg-danger-subtle text-danger border-danger-subtle',
                                'B' => 'bg-warning-subtle text-dark border-warning-subtle',
                                'C' => 'bg-info-subtle text-info border-info-subtle',
                                'D' => 'bg-success-subtle text-success border-success-subtle',
                                'E' => 'bg-primary-subtle text-primary border-primary-subtle',
                                'H' => 'bg-purple-subtle text-purple border-purple-subtle',
                                default => 'bg-light text-dark border-secondary-subtle'
                            };
                        @endphp

                        <!-- 1. شريط هيدر المريض (Patient Header) -->
                        <tr class="border-top border-2 border-primary border-opacity-50" style="background-color: #f1f6ff !important;">
                            <td colspan="11" class="py-2.5 px-3">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <div class="d-flex align-items-center gap-2.5 flex-wrap">
                                        <span class="badge bg-primary text-white rounded-pill px-2.5 py-1 fw-bold fs-7">
                                            مريض #{{ $patientsPaginated->firstItem() + $pIndex }}
                                        </span>
                                        <div class="fw-bold fs-6 text-dark d-flex align-items-center gap-1.5">
                                            <i class="fas fa-user-circle text-primary fs-5"></i>
                                            <span>{{ $patient?->name ?? 'مريض غير محدد' }}</span>
                                        </div>
                                        <span class="badge border rounded-pill px-2.5 py-1 {{ $catBadgeClass }}">
                                            <i class="fas fa-id-badge me-1"></i>
                                            <strong>{{ $categoryName }}</strong>
                                            @if($categoryCode) <span class="ms-1 opacity-75">({{ $categoryCode }})</span> @endif
                                        </span>
                                        @if($cardNo !== '—')
                                            <span class="badge bg-white text-dark border font-monospace">
                                                <i class="fas fa-credit-card text-muted me-1"></i>{{ $cardNo }}
                                            </span>
                                        @endif
                                        @if($patient?->user?->phone)
                                            <span class="text-muted small font-monospace">
                                                <i class="fas fa-phone text-muted me-1"></i>{{ $patient->user->phone }}
                                            </span>
                                        @endif
                                        @if($patient?->file_number)
                                            <span class="text-muted small font-monospace">
                                                <i class="fas fa-folder text-muted me-1"></i>ملف: #{{ $patient->file_number }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-white text-primary border border-primary-subtle rounded-pill px-3 py-1 font-monospace fw-bold">
                                            <i class="fas fa-receipt me-1"></i> إجمالي الخدمات: {{ $pItem->receipts_count }}
                                        </span>
                                    </div>
                                </div>
                            </td>
                        </tr>

                        <!-- 2. أسطر خدمات هذا المريض واحدة تلو الأخرى -->
                        @foreach($patientPayments as $sIndex => $payment)
                            @php
                                $gross = (float)($payment->amount + $payment->insurance_share);
                                $patientPaid = (float)$payment->amount;
                                $insuranceShare = (float)$payment->insurance_share;
                                $copayPercent = $payment->copay_percentage ?? ($gross > 0 ? round(($patientPaid / $gross) * 100, 1) : 0);
                                $coveragePercent = $gross > 0 ? round(($insuranceShare / $gross) * 100, 1) : (100 - $copayPercent);
                                $doctorName = $payment->attending_doctor_name;

                                $deptBadgeClass = match($payment->payment_type) {
                                    'appointment' => 'bg-primary-subtle text-primary border-primary-subtle',
                                    'lab' => 'bg-teal-subtle text-teal border-teal-subtle',
                                    'radiology' => 'bg-warning-subtle text-dark border-warning-subtle',
                                    'emergency' => 'bg-danger-subtle text-danger border-danger-subtle',
                                    'surgery' => 'bg-indigo-subtle text-indigo border-indigo-subtle',
                                    default => 'bg-secondary-subtle text-secondary border-secondary-subtle'
                                };
                            @endphp
                            <tr class="align-middle border-bottom border-light" style="background-color: #ffffff;">
                                <td class="ps-4 text-muted small font-monospace" style="width: 45px;">
                                    <span class="text-secondary opacity-75">↳ {{ $sIndex + 1 }}</span>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border font-monospace fw-bold">
                                        {{ $payment->receipt_number ?: '#' . $payment->id }}
                                    </span>
                                    @if($payment->claim_number)
                                        <div class="mt-1">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace" style="font-size: 0.7rem;">
                                                {{ $payment->claim_number }}
                                            </span>
                                        </div>
                                    @endif
                                    @if($payment->claimBatch)
                                        <div class="text-muted font-monospace" style="font-size: 0.68rem;">
                                            {{ $payment->claimBatch->batch_number }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <div class="text-dark fw-semibold" style="font-size: 0.8rem;">{{ $payment->paid_at ? $payment->paid_at->format('Y-m-d') : '—' }}</div>
                                    <small class="text-muted font-monospace" style="font-size: 0.7rem;">{{ $payment->paid_at ? $payment->paid_at->format('h:i A') : '' }}</small>
                                </td>
                                <td>
                                    <span class="badge border rounded-pill px-2.5 py-1 {{ $deptBadgeClass }}">
                                        {{ $payment->payment_type_name }}
                                    </span>
                                </td>
                                <td>
                                    @if($doctorName)
                                        <span class="badge bg-light text-dark border rounded-pill px-2.5 py-1 fw-semibold text-wrap" style="max-width: 170px;">
                                            <i class="fas fa-user-md text-primary me-1"></i>{{ $doctorName }}
                                        </span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="text-wrap text-dark small" style="max-width: 320px; line-height: 1.35;" title="{{ $payment->service_details_text }}">
                                        {{ $payment->service_details_text }}
                                    </div>
                                </td>
                                <td class="text-end fw-bold text-dark font-monospace">
                                    {{ number_format($gross) }} <small class="text-muted">د.ع</small>
                                </td>
                                <td class="text-end fw-bold text-success font-monospace">
                                    {{ number_format($patientPaid) }} <small class="text-muted">د.ع</small>
                                </td>
                                <td class="text-end pe-3 fw-bold text-info font-monospace">
                                    {{ number_format($insuranceShare) }} <small class="text-muted">د.ع</small>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2 py-1 font-monospace" title="تغطية الضمان: {{ $coveragePercent }}% | تحمل المريض: {{ $copayPercent }}%">
                                        {{ $coveragePercent }}%
                                    </span>
                                </td>
                                <td class="text-center d-print-none">
                                    <a href="{{ route('cashier.receipt.print', $payment->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm p-1 px-2 rounded-pill" title="طباعة الإيصال">
                                        <i class="fas fa-print"></i>
                                    </a>
                                </td>
                            </tr>
                        @endforeach

                        <!-- 3. سطر مجاميع هذا المريض -->
                        <tr class="border-bottom border-2 border-secondary border-opacity-25 fw-bold" style="background-color: #f8fafc !important;">
                            <td colspan="6" class="text-end pe-3 py-2 text-muted" style="font-size: 0.82rem;">
                                <i class="fas fa-calculator text-primary me-1"></i> مجموع استحقاقات المريض ({{ $patient?->name }}):
                            </td>
                            <td class="text-end text-dark font-monospace" style="font-size: 0.85rem;">
                                {{ number_format($patientGross) }} د.ع
                            </td>
                            <td class="text-end text-success font-monospace" style="font-size: 0.85rem;">
                                {{ number_format($patientPaid) }} د.ع
                            </td>
                            <td class="text-end pe-3 text-info font-monospace" style="font-size: 0.85rem;">
                                {{ number_format($patientInsurance) }} د.ع
                            </td>
                            <td class="text-center">
                                <span class="badge bg-light text-dark border rounded-pill px-2 py-1 font-monospace">
                                    {{ $patientCoverage }}%
                                </span>
                            </td>
                            <td class="d-print-none"></td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="11" class="text-center py-5 text-muted">
                                <div class="d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-shield-alt fa-3x text-muted opacity-25 mb-3"></i>
                                    <h6 class="fw-bold">لا توجد مطالبات أو خدمات مسجلة مطابقة للبحث المحدد</h6>
                                    <p class="small text-muted mb-2">جرب تغيير الفترة الزمنية أو إزالة فلاتر البحث للعثور على السجلات المطلوبة</p>
                                    <a href="{{ route('insurance.claims.index') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                                        <i class="fas fa-undo me-1"></i> إعادة ضبط الفلاتر
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @endforelse

                        <!-- عمليات بدون ملف مريض مسجل (إن وجدت) -->
                        @if($unassignedPayments->isNotEmpty())
                        <tr class="border-top border-2 border-warning" style="background-color: #fffbeb !important;">
                            <td colspan="11" class="py-2.5 px-3">
                                <div class="d-flex align-items-center gap-2 text-warning-emphasis fw-bold">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <span>عمليات وإيصالات بدون ملف مريض مسجل ({{ $unassignedPayments->count() }} إيصال)</span>
                                </div>
                            </td>
                        </tr>
                        @foreach($unassignedPayments as $uIndex => $payment)
                            @php
                                $gross = (float)($payment->amount + $payment->insurance_share);
                                $patientPaid = (float)$payment->amount;
                                $insuranceShare = (float)$payment->insurance_share;
                                $copayPercent = $payment->copay_percentage ?? ($gross > 0 ? round(($patientPaid / $gross) * 100, 1) : 0);
                                $coveragePercent = $gross > 0 ? round(($insuranceShare / $gross) * 100, 1) : (100 - $copayPercent);
                                $doctorName = $payment->attending_doctor_name;
                            @endphp
                            <tr class="align-middle border-bottom border-light" style="background-color: #ffffff;">
                                <td class="ps-4 text-muted small font-monospace">↳ {{ $uIndex + 1 }}</td>
                                <td><span class="badge bg-light text-dark border font-monospace">{{ $payment->receipt_number ?: '#' . $payment->id }}</span></td>
                                <td><small class="text-muted">{{ $payment->paid_at ? $payment->paid_at->format('Y-m-d H:i') : '—' }}</small></td>
                                <td><span class="badge bg-secondary-subtle text-secondary">{{ $payment->payment_type_name }}</span></td>
                                <td><small class="text-muted">{{ $doctorName ?: '—' }}</small></td>
                                <td><small class="text-dark">{{ $payment->service_details_text }}</small></td>
                                <td class="text-end fw-bold font-monospace">{{ number_format($gross) }} د.ع</td>
                                <td class="text-end fw-bold text-success font-monospace">{{ number_format($patientPaid) }} د.ع</td>
                                <td class="text-end pe-3 fw-bold text-info font-monospace">{{ number_format($insuranceShare) }} د.ع</td>
                                <td class="text-center font-monospace">{{ $coveragePercent }}%</td>
                                <td class="text-center d-print-none">
                                    <a href="{{ route('cashier.receipt.print', $payment->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm p-1 px-2 rounded-pill"><i class="fas fa-print"></i></a>
                                </td>
                            </tr>
                        @endforeach
                        @endif
                    </tbody>
                    @if($patientsPaginated->isNotEmpty())
                    <tfoot class="table-light border-top fw-bold" style="font-size: 0.85rem;">
                        <tr>
                            <td colspan="6" class="ps-3 py-3 text-end">مجموع المرضى في الصفحة الحالية:</td>
                            <td class="text-end text-dark font-monospace">
                                {{ number_format($patientsPaginated->sum('total_gross')) }} د.ع
                            </td>
                            <td class="text-end text-success font-monospace">
                                {{ number_format($patientsPaginated->sum('total_patient_paid')) }} د.ع
                            </td>
                            <td class="text-end pe-3 text-info font-monospace">
                                {{ number_format($patientsPaginated->sum('total_insurance_share')) }} د.ع
                            </td>
                            <td class="text-center text-muted">—</td>
                            <td class="d-print-none"></td>
                        </tr>
                    </tfoot>
                    @endif
                @else
                    <!-- ==================== العرض التفصيلي المسطح للوصولات ==================== -->
                    <thead class="table-light border-top border-bottom" style="font-size: 0.8rem;">
                        <tr>
                            <th class="ps-3 py-3" style="width: 50px;">#</th>
                            <th>رقم الإيصال والمطالبة</th>
                            <th>التاريخ والوقت</th>
                            <th>اسم المريض</th>
                            <th>فئة الضمان</th>
                            <th>رقم البطاقة / الباج</th>
                            <th>القسم / نوع الخدمة</th>
                            <th>الطبيب المعالج / الاستشاري</th>
                            <th>تفاصيل الفحص / الخدمة</th>
                            <th class="text-end">السعر الكلي</th>
                            <th class="text-end">تحمل المريض (نقداً)</th>
                            <th class="text-end pe-3">مطالبة الضمان</th>
                            <th class="text-center">التغطية</th>
                        </tr>
                    </thead>
                    <tbody style="font-size: 0.84rem;">
                        @forelse($claims as $index => $payment)
                        @php
                            $gross = (float)($payment->amount + $payment->insurance_share);
                            $patientPaid = (float)$payment->amount;
                            $insuranceShare = (float)$payment->insurance_share;
                            $copayPercent = $payment->copay_percentage ?? ($gross > 0 ? round(($patientPaid / $gross) * 100, 1) : 0);
                            $coveragePercent = $gross > 0 ? round(($insuranceShare / $gross) * 100, 1) : (100 - $copayPercent);

                            $categoryName = $payment->patient?->healthInsuranceCategory?->name ?? 'غير محدد';
                            $categoryCode = $payment->patient?->healthInsuranceCategory?->code;
                            $cardNo = $payment->insurance_card_no ?: ($payment->patient?->insurance_card_no ?: '—');
                            $doctorName = $payment->attending_doctor_name;

                            $catBadgeClass = match($categoryCode) {
                                'A' => 'bg-danger-subtle text-danger border-danger-subtle',
                                'B' => 'bg-warning-subtle text-dark border-warning-subtle',
                                'C' => 'bg-info-subtle text-info border-info-subtle',
                                'D' => 'bg-success-subtle text-success border-success-subtle',
                                'E' => 'bg-primary-subtle text-primary border-primary-subtle',
                                'H' => 'bg-purple-subtle text-purple border-purple-subtle',
                                default => 'bg-light text-dark border-secondary-subtle'
                            };

                            $deptBadgeClass = match($payment->payment_type) {
                                'appointment' => 'bg-primary-subtle text-primary border-primary-subtle',
                                'lab' => 'bg-teal-subtle text-teal border-teal-subtle',
                                'radiology' => 'bg-warning-subtle text-dark border-warning-subtle',
                                'emergency' => 'bg-danger-subtle text-danger border-danger-subtle',
                                'surgery' => 'bg-indigo-subtle text-indigo border-indigo-subtle',
                                default => 'bg-secondary-subtle text-secondary border-secondary-subtle'
                            };
                        @endphp
                        <tr>
                            <td class="ps-3 fw-bold text-muted">{{ $claims->firstItem() + $index }}</td>
                            <td>
                                <span class="badge bg-light text-dark border font-monospace fw-bold">
                                    {{ $payment->receipt_number ?: '#' . $payment->id }}
                                </span>
                                @if($payment->claim_number)
                                    <div class="mt-1">
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace" style="font-size: 0.7rem;">
                                            {{ $payment->claim_number }}
                                        </span>
                                    </div>
                                @endif
                                @if($payment->claimBatch)
                                    <div class="text-muted font-monospace" style="font-size: 0.68rem;">
                                        {{ $payment->claimBatch->batch_number }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="text-dark fw-semibold">{{ $payment->paid_at ? $payment->paid_at->format('Y-m-d') : '—' }}</div>
                                <small class="text-muted font-monospace" style="font-size: 0.72rem;">{{ $payment->paid_at ? $payment->paid_at->format('h:i A') : '' }}</small>
                            </td>
                            <td>
                                <div class="fw-bold text-dark d-flex align-items-center gap-1.5">
                                    <i class="fas fa-user-circle text-primary opacity-75"></i>
                                    <span>{{ $payment->patient?->name ?? 'مريض غير محدد' }}</span>
                                </div>
                                @if($payment->patient?->phone)
                                    <small class="text-muted font-monospace" style="font-size: 0.72rem;">{{ $payment->patient->phone }}</small>
                                @endif
                            </td>
                            <td>
                                <span class="badge border rounded-pill px-2.5 py-1 {{ $catBadgeClass }}">
                                    <i class="fas fa-id-badge me-1"></i>
                                    <strong>{{ $categoryName }}</strong>
                                    @if($categoryCode)
                                        <span class="ms-1 opacity-75">({{ $categoryCode }})</span>
                                    @endif
                                </span>
                            </td>
                            <td>
                                @if($cardNo !== '—')
                                    <span class="badge bg-light text-dark border font-monospace">
                                        <i class="fas fa-credit-card text-muted me-1"></i>{{ $cardNo }}
                                    </span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge border rounded-pill px-2.5 py-1 {{ $deptBadgeClass }}">
                                    {{ $payment->payment_type_name }}
                                </span>
                            </td>
                            <td>
                                @if($doctorName)
                                    <span class="badge bg-light text-dark border rounded-pill px-2.5 py-1 fw-semibold text-wrap" style="max-width: 170px;">
                                        <i class="fas fa-user-md text-primary me-1"></i>{{ $doctorName }}
                                    </span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                <div class="text-wrap text-dark small" style="max-width: 280px; line-height: 1.35;" title="{{ $payment->service_details_text }}">
                                    {{ $payment->service_details_text }}
                                </div>
                            </td>
                            <td class="text-end fw-bold text-dark font-monospace">
                                {{ number_format($gross) }} <small class="text-muted">د.ع</small>
                            </td>
                            <td class="text-end fw-bold text-success font-monospace">
                                {{ number_format($patientPaid) }} <small class="text-muted">د.ع</small>
                            </td>
                            <td class="text-end pe-3 fw-bold text-info font-monospace">
                                {{ number_format($insuranceShare) }} <small class="text-muted">د.ع</small>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2 py-1 font-monospace" title="تغطية الضمان: {{ $coveragePercent }}% | تحمل المريض: {{ $copayPercent }}%">
                                    {{ $coveragePercent }}%
                                </span>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="13" class="text-center py-5 text-muted">
                                <div class="d-flex flex-column align-items-center justify-content-center">
                                    <i class="fas fa-shield-alt fa-3x text-muted opacity-25 mb-3"></i>
                                    <h6 class="fw-bold">لا توجد مطالبات أو خدمات مسجلة مطابقة للبحث المحدد</h6>
                                    <p class="small text-muted mb-2">جرب تغيير الفترة الزمنية أو إزالة فلاتر البحث للعثور على السجلات المطلوبة</p>
                                    <a href="{{ route('insurance.claims.index') }}" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                                        <i class="fas fa-undo me-1"></i> إعادة ضبط الفلاتر
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                    @if($claims->isNotEmpty())
                    <tfoot class="table-light border-top fw-bold" style="font-size: 0.85rem;">
                        <tr>
                            <td colspan="9" class="ps-3 py-3 text-end">مجموع الصفحة الحالية:</td>
                            <td class="text-end text-dark font-monospace">
                                {{ number_format($claims->sum(fn($p) => $p->amount + $p->insurance_share)) }} د.ع
                            </td>
                            <td class="text-end text-success font-monospace">
                                {{ number_format($claims->sum('amount')) }} د.ع
                            </td>
                            <td class="text-end pe-3 text-info font-monospace">
                                {{ number_format($claims->sum('insurance_share')) }} د.ع
                            </td>
                            <td class="text-center text-muted">—</td>
                        </tr>
                    </tfoot>
                    @endif
                @endif
            </table>
        </div>

        @if($viewMode === 'patient_grouped' && $patientsPaginated->hasPages())
        <div class="card-footer bg-white border-0 py-3 d-flex justify-content-between align-items-center flex-wrap gap-2 d-print-none">
            <span class="text-muted small">
                عرض <strong>{{ $patientsPaginated->firstItem() }}</strong> إلى <strong>{{ $patientsPaginated->lastItem() }}</strong> من أصل <strong>{{ $patientsPaginated->total() }}</strong> مريض
            </span>
            <div>
                {{ $patientsPaginated->links() }}
            </div>
        </div>
        @elseif($viewMode === 'receipt' && $claims->hasPages())
        <div class="card-footer bg-white border-0 py-3 d-flex justify-content-between align-items-center flex-wrap gap-2 d-print-none">
            <span class="text-muted small">
                عرض <strong>{{ $claims->firstItem() }}</strong> إلى <strong>{{ $claims->lastItem() }}</strong> من أصل <strong>{{ $claims->total() }}</strong> مطالبة مسجلة
            </span>
            <div>
                {{ $claims->links() }}
            </div>
        </div>
        @endif
    </div>

    <!-- قسم مطالبات العناية المركزة للكبار (CCU / ICU Claims & Remaining Balance) -->
    @if(isset($ccuClaimsSummary) && $ccuClaimsSummary['claims_count'] > 0)
    <div class="card border-0 shadow-sm rounded-4 mt-4 bg-white overflow-hidden">
        <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="fw-bold text-danger mb-0">
                    <i class="fas fa-heartbeat me-2"></i>
                    مطالبات العناية المركزة للكبار (CCU / ICU) — القيمة الأصلية والباقي بذمة الضمان
                </h5>
                <small class="text-muted">تظهر القيمة الأصلية للفحوصات المشمولة بالباقة (التي تظهر 0 على المريض) إضافةً لصافي مطالبة الضمان والرصيد المتبقي للتحصيل.</small>
            </div>
            <div class="d-flex gap-2 small flex-wrap">
                <span class="badge bg-info-subtle text-dark border border-info-subtle px-3 py-2 font-monospace">
                    أصل المشمول بالباقة: {{ number_format($ccuClaimsSummary['total_bundled_reference']) }} د.ع
                </span>
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 font-monospace">
                    صافي المطالبة: {{ number_format($ccuClaimsSummary['total_insurance_share']) }} د.ع
                </span>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 font-monospace">
                    الباقي بذمة الضمان: {{ number_format($ccuClaimsSummary['total_remaining_balance']) }} د.ع
                </span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-center small">
                <thead class="table-light">
                    <tr>
                        <th>الإضبارة والمريض</th>
                        <th>الباقة والأيام</th>
                        <th>القيمة الأصلية للفحوصات المشمولة</th>
                        <th>حصة المريض</th>
                        <th>مطالبة الضمان الفعلية</th>
                        <th>المُحصّل من الضمان</th>
                        <th>الباقي بذمة الضمان</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($ccuClaimsSummary['items'] as $item)
                        @php
                            $adm = $item['admission'];
                            $d = $item['details'];
                        @endphp
                        <tr>
                            <td class="text-start">
                                <div class="fw-bold">#{{ $adm->id }} — {{ $adm->patient?->user?->name ?? 'مريض' }}</div>
                                <small class="text-muted">فئة {{ $d['policy_category'] }} • {{ optional($adm->admission_date)->format('Y-m-d') }}</small>
                            </td>
                            <td>
                                <span class="fw-bold text-dark">{{ $d['active_service']?->name ?? 'العناية المركزة' }}</span>
                                <div class="small text-muted">{{ $d['days_count'] }} يوم (السنوي {{ $d['total_annual_days_with_current'] }}/{{ $d['annual_max_days'] }})</div>
                            </td>
                            <td class="font-monospace text-info fw-bold">{{ number_format($d['bundled_reference_total']) }} د.ع</td>
                            <td class="font-monospace">{{ number_format($d['patient_grand_total']) }} د.ع</td>
                            <td class="font-monospace text-success fw-bold">{{ number_format($d['insurance_grand_total']) }} د.ع</td>
                            <td class="font-monospace">{{ number_format($d['hia_collected_amount']) }} د.ع</td>
                            <td class="font-monospace text-danger fw-bold">{{ number_format($d['hia_remaining_balance']) }} د.ع</td>
                            <td class="text-nowrap">
                                <a href="{{ route('cashier.ccu.payment.form', $adm->id) }}" class="btn btn-sm btn-outline-primary py-0 px-2">التفصيل والتحصيل</a>
                                <a href="{{ route('cashier.ccu.itemized-receipt.print', $adm->id) }}" target="_blank" class="btn btn-sm btn-outline-dark py-0 px-2">طباعة المطالبة</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>

<style>
/* ألوان مخصصة للشارات */
.bg-purple-subtle { background-color: rgba(147, 51, 234, 0.1) !important; color: #9333ea !important; }
.border-purple-subtle { border-color: rgba(147, 51, 234, 0.25) !important; }
.bg-teal-subtle { background-color: rgba(20, 184, 166, 0.1) !important; color: #0d9488 !important; }
.border-teal-subtle { border-color: rgba(20, 184, 166, 0.25) !important; }
.bg-indigo-subtle { background-color: rgba(99, 102, 241, 0.1) !important; color: #4f46e5 !important; }
.border-indigo-subtle { border-color: rgba(99, 102, 241, 0.25) !important; }

/* تنسيقات الطباعة الورقية الفخمة */
@media print {
    body {
        background-color: #fff !important;
        font-size: 11px !important;
    }
    .container-fluid {
        padding: 0 !important;
    }
    .card {
        border: none !important;
        box-shadow: none !important;
    }
    .card-header, .table-responsive {
        border: none !important;
    }
    table {
        width: 100% !important;
        border-collapse: collapse !important;
    }
    th, td {
        padding: 4px 6px !important;
        border: 1px solid #ddd !important;
    }
    .badge {
        border: none !important;
        background: transparent !important;
        color: #000 !important;
        padding: 0 !important;
    }
    .d-print-none {
        display: none !important;
    }
}
</style>

<!-- Modal تحصيل وجبة مطالبات الضمان / الداخلية -->
<div class="modal fade" id="collectBatchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="collectBatchForm" method="POST" action="">
            @csrf
            <div class="modal-content rounded-4 border-0 shadow">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-hand-holding-usd me-1"></i> تحصيل وجبة مطالبات وإقفال الذمة
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-light border mb-3 small">
                        <div><strong>رقم الوجبة:</strong> <span id="collectBatchNumberDisplay" class="font-monospace text-primary fw-bold"></span></div>
                        <div><strong>الجهة الضامنة:</strong> <span id="collectBatchEntityDisplay" class="fw-semibold"></span></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small">حساب الإيداع (البنك أو الصندوق المستلم)</label>
                        <select name="deposit_account_id" class="form-select" required>
                            @foreach($depositAccounts ?? [] as $depAcc)
                                <option value="{{ $depAcc->id }}">[{{ $depAcc->code }}] {{ $depAcc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small">المبلغ المحصّل فعلياً (د.ع)</label>
                        <input type="number" step="0.01" min="1" name="collected_amount" id="collectBatchAmountInput" class="form-control font-monospace fw-bold" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small">رقم الصك / الحوالة / المرجع</label>
                        <input type="text" name="reference_no" class="form-control" placeholder="مثال: CHK-99812 أو إشعار مصرفي">
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small">ملاحظات</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4 fw-bold">اعتماد التحصيل وتوليد القيد</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function applyQuickPeriod(period) {
    document.getElementById('quickPeriodInput').value = period;
    // تفريغ حقول التاريخ اليدوية عند اختيار فترة سريعة لتجنب التضارب
    document.querySelector('input[name="from_date"]').value = '';
    document.querySelector('input[name="to_date"]').value = '';
    document.getElementById('insuranceClaimsFilterForm').submit();
}

function openCollectBatchModal(batchId, batchNumber, entityLabel, amount) {
    const baseUrl = "{{ url('insurance-claims/batches') }}";
    document.getElementById('collectBatchForm').action = baseUrl + '/' + batchId + '/collect';
    document.getElementById('collectBatchNumberDisplay').textContent = batchNumber;
    document.getElementById('collectBatchEntityDisplay').textContent = entityLabel;
    document.getElementById('collectBatchAmountInput').value = amount;
    const modal = new bootstrap.Modal(document.getElementById('collectBatchModal'));
    modal.show();
}
</script>
@endsection
