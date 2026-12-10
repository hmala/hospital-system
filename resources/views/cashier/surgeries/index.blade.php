@extends('layouts.app')

@section('content')
@php
    $flatSurgeries = (isset($cashierSurgeries) && is_iterable($cashierSurgeries)) 
        ? $cashierSurgeries 
        : ((isset($surgeriesByPatient) && is_iterable($surgeriesByPatient)) ? $surgeriesByPatient->flatten() : (is_iterable($pendingSurgeries) ? $pendingSurgeries : collect()));
@endphp
<div class="container-fluid py-2 px-3">
    <!-- رأس الصفحة المدمج -->
    <div class="card border-0 shadow-xs rounded-3 mb-2" style="background: #ffffff; border: 1px solid #e2e8f0 !important;">
        <div class="card-body py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 34px; height: 34px; background: #ef4444; color: #fff;">
                    <i class="fas fa-procedures small"></i>
                </div>
                <h5 class="fw-bold mb-0 text-slate-800" style="font-size: 1.05rem;">
                    {{ __('كاشير ومحاسبة العمليات الجراحية') }}
                </h5>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('cashier.index') }}" 
                   class="btn btn-secondary btn-sm rounded-pill px-3 py-1 fw-semibold d-inline-flex align-items-center gap-1" style="font-size: 0.78rem;">
                    <i class="fas fa-arrow-right"></i>
                    <span>{{ __('الكاشير الرئيسي') }}</span>
                </a>
            </div>
        </div>
    </div>

    <!-- التنبيهات والإشعارات -->
    @if(session('success'))
        <div class="alert alert-success border-0 shadow-xs rounded-4 p-3 mb-4 d-flex align-items-start gap-3 fade show" role="alert" style="background-color: #ecfdf5; border-right: 5px solid #10b981 !important;">
            <div class="text-success fs-5 mt-0.5"><i class="fas fa-check-circle"></i></div>
            <div class="flex-grow-1">
                <div class="fw-bold text-success mb-1">{{ __('تمت العملية بنجاح') }}</div>
                <div class="text-dark small">{{ session('success') }}</div>
                @if(session('payment_id'))
                    <div class="mt-2.5 d-flex gap-2">
                        <a href="{{ route('cashier.receipt', session('payment_id')) }}" 
                           class="btn btn-xs btn-success rounded-pill px-3 py-1 shadow-2xs" 
                           target="_blank">
                            <i class="fas fa-eye me-1"></i>{{ __('عرض الإيصال') }}
                        </a>
                        <a href="{{ route('cashier.receipt.print', session('payment_id')) }}" 
                           class="btn btn-xs btn-outline-success bg-white rounded-pill px-3 py-1 shadow-2xs" 
                           target="_blank">
                            <i class="fas fa-print me-1"></i>{{ __('طباعة الإيصال فوراً') }}
                        </a>
                    </div>
                @endif
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('warning'))
        <div class="alert alert-warning border-0 shadow-xs rounded-4 p-3 mb-4 d-flex align-items-start gap-3 fade show" role="alert" style="background-color: #fffbeb; border-right: 5px solid #f59e0b !important;">
            <div class="text-warning fs-5 mt-0.5"><i class="fas fa-exclamation-triangle"></i></div>
            <div class="flex-grow-1">
                <div class="fw-bold text-dark mb-1">{{ __('ملاحظة هامة') }}</div>
                <div class="text-dark small">{{ session('warning') }}</div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger border-0 shadow-xs rounded-4 p-3 mb-4 d-flex align-items-start gap-3 fade show" role="alert" style="background-color: #fef2f2; border-right: 5px solid #ef4444 !important;">
            <div class="text-danger fs-5 mt-0.5"><i class="fas fa-times-circle"></i></div>
            <div class="flex-grow-1">
                <div class="fw-bold text-danger mb-1">{{ __('حدث خطأ أثناء المعالجة') }}</div>
                <div class="text-dark small">{{ session('error') }}</div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- شريط موحد مضغوط: المؤشرات + البحث الفوري + التصفية -->
    <div class="card border-0 shadow-sm rounded-3 mb-3 bg-white" style="border: 1px solid #e2e8f0 !important;">
        <div class="card-body p-2">
            <div class="row g-2 align-items-center">
                <!-- المؤشرات المصغرة -->
                <div class="col-xl-7 col-12">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="d-flex align-items-center gap-2 px-2 py-1 rounded-2 border bg-light" style="border-color: #fecaca !important; font-size: 0.8rem;">
                            <i class="fas fa-clock text-danger"></i>
                            <span class="text-muted">{{ __('معلق:') }}</span>
                            <strong class="text-danger">{{ $surgeryStats['pending_count'] ?? 0 }}</strong>
                        </div>
                        <div class="d-flex align-items-center gap-2 px-2 py-1 rounded-2 border bg-light" style="border-color: #bbf7d0 !important; font-size: 0.8rem;">
                            <i class="fas fa-bed text-success"></i>
                            <span class="text-muted">{{ __('نزلاء:') }}</span>
                            <strong class="text-success">{{ $surgeryStats['inpatient_count'] ?? 0 }}</strong>
                            @if(($surgeryStats['medically_cleared_count'] ?? 0) > 0)
                                <span class="badge bg-warning text-dark rounded-pill">{{ $surgeryStats['medically_cleared_count'] }}</span>
                            @endif
                        </div>
                        <div class="d-flex align-items-center gap-2 px-2 py-1 rounded-2 border bg-light" style="font-size: 0.8rem;">
                            <i class="fas fa-receipt text-success"></i>
                            <span class="text-muted">{{ __('إيصالات:') }}</span>
                            <strong class="text-dark">{{ $surgeryStats['today_paid'] ?? 0 }}</strong>
                        </div>
                        <div class="d-flex align-items-center gap-2 px-2 py-1 rounded-2 border bg-light" style="border-color: #bfdbfe !important; font-size: 0.8rem;">
                            <i class="fas fa-coins text-primary"></i>
                            <span class="text-muted">{{ __('اليوم:') }}</span>
                            <strong class="text-primary">{{ number_format($surgeryStats['today_revenue'] ?? 0, 0) }} <small class="text-muted fw-normal">IQD</small></strong>
                        </div>
                    </div>
                </div>

                <!-- البحث الفوري -->
                <div class="col-xl-5 col-12">
                    <div class="d-flex align-items-center justify-content-xl-end">
                        <div class="input-group input-group-sm" style="max-width: 300px;">
                            <span class="input-group-text bg-light text-muted">
                                <i class="fas fa-search"></i>
                            </span>
                            <input type="text"
                                   id="surgeryLiveSearch"
                                   class="form-control bg-light"
                                   placeholder="{{ __('بحث مريض، #رقم، هاتف...') }}"
                                   autocomplete="off">
                            <button class="btn btn-outline-secondary" type="button" id="clearSearchBtn" title="{{ __('مسح البحث') }}" style="display: none;">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- تخطيط ثنائي: شجرة التواريخ يميناً + جدول العمليات يساراً -->
    <div class="row g-3 align-items-start">
        <div class="col-lg-3">
            @include('cashier.surgeries.partials.date-tree', [
                'treeRouteName' => 'cashier.surgeries.index',
                'treeTitle' => __('شجرة التواريخ والعمليات'),
                'allLabel' => __('كل المعلق والنشط'),
                'allCount' => $totalAllActiveCount ?? 0,
            ])
        </div>

        <div class="col-lg-9">
            <!-- جدول العمليات الموحد المباشر (Master Cashier Surgery Table) -->
            <div class="card border-0 shadow-xs rounded-4 overflow-hidden mb-4" style="background: #ffffff; border: 1px solid #e2e8f0 !important;">
        <div class="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3">
            @php
                $activeTabKey = request('tab', 'pending');
                if (in_array($activeTabKey, ['inpatient', 'bed_admissions'], true)) {
                    $activeTabKey = 'discharge';
                }
                $pendingOnlyCount = $flatSurgeries ? $flatSurgeries->count() : 0;
                $dischargePendingCount = (isset($inpatientSurgeries) ? $inpatientSurgeries->count() : 0)
                    + (isset($inpatientNicus) ? $inpatientNicus->count() : 0);
                $dischargedDoneCount = isset($dischargedSurgeries) ? $dischargedSurgeries->count() : 0;
            @endphp
            <ul class="nav nav-pills p-1.5 bg-light rounded-pill border" id="cashierSurgeryTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $activeTabKey === 'pending' ? 'active' : '' }} rounded-pill fw-bold px-3.5 py-1.5 d-flex align-items-center gap-2" id="tab-pending-btn" data-bs-toggle="pill" data-bs-target="#tab-pending-pane" type="button" role="tab">
                        <i class="fas fa-cash-register text-danger"></i>
                        <span>{{ __('بانتظار الدفع') }}</span>
                        <span class="badge bg-danger rounded-pill px-2 py-0.5" id="visibleSurgeriesCount">{{ $pendingOnlyCount }}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $activeTabKey === 'discharge' ? 'active' : '' }} rounded-pill fw-bold px-3.5 py-1.5 d-flex align-items-center gap-2" id="tab-discharge-btn" data-bs-toggle="pill" data-bs-target="#tab-discharge-pane" type="button" role="tab">
                        <i class="fas fa-sign-out-alt text-primary"></i>
                        <span>{{ __('التخريج وبراءة الذمة') }}</span>
                        <span class="badge bg-primary text-white rounded-pill px-2 py-0.5">{{ $dischargePendingCount }}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $activeTabKey === 'paid' ? 'active' : '' }} rounded-pill fw-bold px-3.5 py-1.5 d-flex align-items-center gap-2" id="tab-paid-btn" data-bs-toggle="pill" data-bs-target="#tab-paid-pane" type="button" role="tab">
                        <i class="fas fa-file-invoice-dollar text-success"></i>
                        <span>{{ __('أرشيف المقبوضات') }}</span>
                        <span class="badge bg-success text-white rounded-pill px-2 py-0.5">{{ isset($paidPayments) ? $paidPayments->total() : 0 }}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $activeTabKey === 'voided' ? 'active' : '' }} rounded-pill fw-bold px-3.5 py-1.5 d-flex align-items-center gap-2" id="tab-voided-btn" data-bs-toggle="pill" data-bs-target="#tab-voided-pane" type="button" role="tab">
                        <i class="fas fa-ban text-secondary"></i>
                        <span>{{ __('الملغاة والمسترجعة') }}</span>
                        <span class="badge bg-secondary text-white rounded-pill px-2 py-0.5">{{ isset($voidedLogs) ? $voidedLogs->total() : 0 }}</span>
                    </button>
                </li>
                @php
                    $hospitalityInRoomCount = isset($hospitalityServices)
                        ? $hospitalityServices->filter(fn ($hs) => $hs->surgery && $hs->surgery->room_id && is_null($hs->surgery->discharged_at))->count()
                        : 0;
                @endphp
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $activeTabKey === 'hospitality' ? 'active' : '' }} rounded-pill fw-bold px-3.5 py-1.5 d-flex align-items-center gap-2" id="tab-hospitality-btn" data-bs-toggle="pill" data-bs-target="#tab-hospitality-pane" type="button" role="tab">
                        <i class="fas fa-utensils text-warning"></i>
                        <span>{{ __('الخدمات الفندقية (الوجبات)') }}</span>
                        <span class="badge bg-warning text-dark rounded-pill px-2 py-0.5">{{ $hospitalityInRoomCount }}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ $activeTabKey === 'reports' ? 'active' : '' }} rounded-pill fw-bold px-3.5 py-1.5 d-flex align-items-center gap-2" id="tab-reports-btn" data-bs-toggle="pill" data-bs-target="#tab-reports-pane" type="button" role="tab">
                        <i class="fas fa-file-medical-alt text-info"></i>
                        <span>{{ __('وصولات التقارير والخدمات') }}</span>
                        <span class="badge bg-info text-dark rounded-pill px-2 py-0.5">{{ isset($pendingReportPayments) ? $pendingReportPayments->count() : 0 }}</span>
                    </button>
                </li>
            </ul>

            <div class="text-muted small">
                <i class="fas fa-shield-alt text-primary me-1"></i>{{ __('براءة الذمة والتخريج النهائي حصراً عبر الكاشير') }}
            </div>
        </div>

        <div class="card-body p-0">
            <style>
                .apple-soft-table th {
                    background: #f8fafc;
                    color: #64748b;
                    font-size: 0.74rem;
                    font-weight: 600;
                    padding: 8px 12px;
                    border-bottom: 1px solid #e2e8f0;
                    letter-spacing: 0.01em;
                }
                .apple-soft-table td {
                    padding: 7px 12px;
                    border-bottom: 1px solid #f1f5f9;
                    font-size: 0.81rem;
                    vertical-align: middle;
                }
                .apple-soft-table tbody tr {
                    transition: background-color 0.14s ease;
                }
                .apple-soft-table tbody tr:hover {
                    background-color: #f8fafc;
                }
                .apple-pill-btn {
                    height: 26px;
                    padding: 0 11px;
                    border-radius: 9999px;
                    font-size: 0.72rem;
                    font-weight: 700;
                    display: inline-flex;
                    align-items: center;
                    gap: 4px;
                    text-decoration: none;
                    border: 1px solid transparent;
                    cursor: pointer;
                    transition: all 0.15s ease;
                    line-height: 1;
                    white-space: nowrap;
                }
                .apple-pill-btn:active { transform: scale(0.97); }
                .apple-pill-view { background: #dbeafe; color: #1d4ed8; border-color: #bfdbfe; }
                .apple-pill-view:hover { background: #2563eb; color: #ffffff; border-color: #2563eb; }
                .apple-pill-print { background: #10b981; color: #ffffff; border-color: #059669; }
                .apple-pill-print:hover { background: #059669; color: #ffffff; border-color: #047857; }
                .apple-pill-void { background: #ffe4e6; color: #be123c; border-color: #fecdd3; }
                .apple-pill-void:hover { background: #e11d48; color: #ffffff; border-color: #e11d48; }
                .apple-pill-warn { background: #fef3c7; color: #92400e; border-color: #fde68a; }
                .apple-pill-warn:hover { background: #f59e0b; color: #ffffff; border-color: #f59e0b; }
                .apple-pill-neutral { background: #e2e8f0; color: #334155; border-color: #cbd5e1; }
                .apple-pill-neutral:hover { background: #cbd5e1; color: #0f172a; }
            </style>
            <div class="tab-content" id="cashierSurgeryTabContent">
                {{-- التبويب الأول: بانتظار الدفع --}}
                <div class="tab-pane fade {{ $activeTabKey === 'pending' ? 'show active' : '' }}" id="tab-pending-pane" role="tabpanel">
            @if($pendingOnlyCount > 0)
                <div class="table-responsive">
                    <table class="table align-middle mb-0 text-right apple-soft-table" id="surgeriesMasterTable" style="direction: rtl;">
                        <thead>
                            <tr>
                                <th style="min-width: 205px;">{{ __('# والمريض والتغطية') }}</th>
                                <th style="min-width: 205px;">{{ __('العملية والجراح والغرفة') }}</th>
                                <th class="text-end" style="width: 165px;">{{ __('الموقف المالي') }}</th>
                                <th style="width: 145px;">{{ __('سبب الانتظار') }}</th>
                                <th class="text-center" style="width: 155px;">{{ __('الإجراء') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($flatSurgeries as $surgery)
                                @php
                                    $patient = $surgery->patient;
                                    $isCancelled = $surgery->status === 'cancelled';
                                    $additionalOpsFee = $isCancelled ? 0 : $surgery->additionalOperations->sum('fee');
                                    $surgeryFee = $isCancelled ? 0 : $surgery->getTargetPatientSurgeryFee();
                                    $surgeryFeePaidAmount = $surgery->surgery_fee_paid_amount ?? 0;
                                    $remainingSurgeryFee = max(0, $surgeryFee - $surgeryFeePaidAmount);

                                    // التأمين ونسبة التحمل للمريض
                                    $sIns = $surgery->insurance_type ?: ($patient?->insurance_type ?: 'none');
                                    $isIns = in_array($sIns, ['hi', 'moi']);

                                    // رسوم الغرفة وحساب الإقامة الفندقية التراكمية
                                    $stayDetails = $surgery->calculateStayDetails();
                                    $isStayIns = $isIns && ($stayDetails['is_insurance_calculated'] ?? false);
                                    $targetRoomFee = $isStayIns ? ($stayDetails['patient_stay_share'] ?? 0) : ($stayDetails['total_fee'] ?? ($surgery->room_fee ?? 0));
                                    $roomFee = $isCancelled ? 0 : $targetRoomFee;
                                    $roomFeePaidAmount = $surgery->room_fee_paid_amount ?? 0;
                                    $remainingRoomFee = max(0, $roomFee - $roomFeePaidAmount);

                                    // خدمات إضافية
                                    $pendingExtraFee = $isCancelled ? 0 : $surgery->extraServices->where('payment_status', '!=', 'paid')->sum(function($extra) {
                                        if ($extra->is_package_included) return 0;
                                        return (float)($extra->total_amount ?? 0);
                                    });
                                    $paidExtraFee = $surgery->extraServices->where('payment_status', 'paid')->sum(function($extra) {
                                        if ($extra->is_package_included) return 0;
                                        return (float)($extra->total_amount ?? 0);
                                    });

                                    $labCopayPct = match($sIns) {
                                        'hi' => ($patient?->getCopayPercentageFor('lab') ?? 15),
                                        'moi' => (float)($patient?->copay_percentage ?? 15),
                                        default => 100
                                    };
                                    $radCopayPct = match($sIns) {
                                        'hi' => ($patient?->getCopayPercentageFor('radiology') ?? 15),
                                        'moi' => (float)($patient?->copay_percentage ?? 15),
                                        default => 100
                                    };

                                    // تحاليل
                                    $pendingLabFee = $isCancelled ? 0 : $surgery->labTests->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled')->sum(function($test) use ($sIns, $isIns, $labCopayPct) {
                                        if ($test->is_package_included) return 0;
                                        $m = $test->labTest;
                                        if (!$m) return 0;
                                        $base = (float)($m->price ?? 0);
                                        if (!$isIns) return $base;
                                        $hi = (float)(($m->hi_price > 0) ? $m->hi_price : $base);
                                        $moi = (float)(($m->moi_price > 0) ? $m->moi_price : $base);
                                        $approved = ($sIns === 'hi') ? $hi : $moi;
                                        return round($approved * ($labCopayPct / 100));
                                    });
                                    $paidLabFee = $surgery->labTests->where('payment_status', 'paid')->sum(function($test) {
                                        if ($test->is_package_included) return 0;
                                        return (float)($test->labTest?->price ?? 0);
                                    });

                                    // أشعة
                                    $pendingRadiologyFee = $isCancelled ? 0 : $surgery->radiologyTests->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled')->sum(function($test) use ($sIns, $isIns, $radCopayPct) {
                                        if ($test->is_package_included) return 0;
                                        $m = $test->radiologyType;
                                        if (!$m) return 0;
                                        $base = (float)($m->base_price ?? 0);
                                        if (!$isIns) return $base;
                                        $hi = (float)(($m->hi_price > 0) ? $m->hi_price : $base);
                                        $moi = (float)(($m->moi_price > 0) ? $m->moi_price : $base);
                                        $approved = ($sIns === 'hi') ? $hi : $moi;
                                        return round($approved * ($radCopayPct / 100));
                                    });
                                    $paidRadiologyFee = $surgery->radiologyTests->where('payment_status', 'paid')->sum(function($test) {
                                        if ($test->is_package_included) return 0;
                                        return (float)($test->radiologyType?->base_price ?? 0);
                                    });

                                    // استشارات
                                    $pendingConsultationsFee = $isCancelled ? 0 : $surgery->consultations->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled')->sum(function($c) {
                                        if ($c->is_package_included) return 0;
                                        return (float)($c->fee > 0 ? $c->fee : 50000);
                                    });
                                    $paidConsultationsFee = $surgery->consultations->where('payment_status', 'paid')->sum(function($c) {
                                        if ($c->is_package_included) return 0;
                                        return (float)($c->fee ?? 0);
                                    });

                                    $netPatientPaidCash = (float) $surgery->payments()->sum('amount');
                                    $paidAmount = $isCancelled 
                                        ? ($netPatientPaidCash > 0 ? $netPatientPaidCash : ($surgeryFeePaidAmount + $roomFeePaidAmount))
                                        : ($surgeryFeePaidAmount + $roomFeePaidAmount + $paidLabFee + $paidRadiologyFee + $paidExtraFee + $paidConsultationsFee);
                                    $pendingAmount = $isCancelled ? 0 : ($remainingSurgeryFee + $remainingRoomFee + $pendingLabFee + $pendingRadiologyFee + $pendingExtraFee + $pendingConsultationsFee);
                                    $totalAmount = $surgeryFee + $roomFee + $pendingLabFee + $paidLabFee + $pendingRadiologyFee + $paidRadiologyFee + $pendingExtraFee + $paidExtraFee + $pendingConsultationsFee + $paidConsultationsFee;
                                    
                                    if ($isCancelled) {
                                        $excessAmount = $paidAmount;
                                    } else {
                                        $excessSurgeryFee = $surgeryFeePaidAmount > $surgeryFee ? ($surgeryFeePaidAmount - $surgeryFee) : 0;
                                        $excessRoomFee = $roomFeePaidAmount > $roomFee ? ($roomFeePaidAmount - $roomFee) : 0;
                                        $excessAmount = $excessSurgeryFee + $excessRoomFee;
                                    }

                                    $pendingRefundLabTestsCount = $surgery->labTests->where('status', 'cancelled')->where('payment_status', 'pending_refund')->count();

                                    // تصنيف الفلترة
                                    $rowFilterType = 'pending';
                                    if ($excessAmount > 0 || ($isCancelled && $paidAmount > 0) || $pendingRefundLabTestsCount > 0) {
                                        $rowFilterType = 'refund';
                                    } elseif ($pendingAmount == 0 && $surgery->billing_status === 'pending_review') {
                                        $rowFilterType = 'review';
                                    } elseif ($pendingAmount == 0) {
                                        $rowFilterType = 'paid';
                                    }

                                    // نصوص البحث الفوري
                                    $searchText = strtolower($surgery->id . ' ' . ($patient?->user?->name ?? '') . ' ' . ($patient?->national_id ?? '') . ' ' . ($patient?->user?->phone ?? '') . ' ' . $surgery->surgery_type . ' ' . ($surgery->doctor?->user?->name ?? '') . ' ' . ($surgery->department?->name ?? '') . ' ' . ($surgery->room?->room_number ?? ''));
                                @endphp

                                <tr class="surgery-table-row {{ $isCancelled ? 'table-danger bg-opacity-25' : '' }}" 
                                    data-filter-type="{{ $rowFilterType }}" 
                                    data-search-text="{{ $searchText }}">
                                    
                                    <!-- 1. # والمريض والتغطية -->
                                    <td>
                                        <div class="d-flex align-items-start gap-2">
                                            <span class="badge bg-secondary-subtle text-secondary border font-monospace px-2 py-1 fw-bold mt-0.5">
                                                #{{ $surgery->id }}
                                            </span>
                                            <div>
                                                <div class="d-flex align-items-center flex-wrap gap-1 mb-0.5">
                                                    <span class="fw-bold text-slate-800">
                                                        {{ $patient && $patient->user ? $patient->user->name : __('غير محدد') }}
                                                    </span>
                                                    @php $pIns = $surgery->insurance_type ?: ($patient?->insurance_type ?: 'none'); @endphp
                                                    @if($pIns === 'moi')
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-1.5 py-0" style="font-size: 0.66rem;">
                                                            {{ __('داخليّة') }} {{ $surgery->copay_percentage !== null ? $surgery->copay_percentage : ($patient->copay_percentage ?? 15) }}%
                                                        </span>
                                                    @elseif($pIns === 'hi')
                                                        <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-1.5 py-0" style="font-size: 0.66rem;">
                                                            {{ __('ضمان') }}
                                                        </span>
                                                    @else
                                                        <span class="badge bg-light text-secondary border rounded-pill px-1.5 py-0" style="font-size: 0.66rem;">
                                                            {{ __('كاش') }}
                                                        </span>
                                                    @endif
                                                    @if($surgery->extraServices->where('payment_status', '!=', 'paid')->where('added_from', 'surgery')->count() > 0)
                                                        <span class="badge bg-success text-white rounded-pill px-2 py-0" style="font-size: 0.66rem;">
                                                            <i class="fas fa-plus-circle me-1"></i>{{ __('خدمة من العمليات') }}
                                                        </span>
                                                    @endif
                                                </div>
                                                @if($patient && $patient->user && $patient->user->phone)
                                                    <div class="text-muted" style="font-size: 0.74rem;" dir="ltr">{{ $patient->user->phone }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>

                                    <!-- 2. العملية والجراح والغرفة -->
                                    <td>
                                        <div class="fw-bold text-slate-800 mb-0.5" style="font-size: 0.86rem;">
                                            @if($surgery->is_inpatient)
                                                <span class="badge text-white rounded-pill px-1.5 py-0 me-1" style="background-color: #6f42c1; font-size: 0.68rem;">{{ __('رقود') }}</span>
                                            @endif
                                            {{ $surgery->surgery_type }}
                                        </div>
                                        <div class="d-flex align-items-center flex-wrap gap-2 text-muted" style="font-size: 0.75rem;">
                                            <span><i class="fas fa-user-md text-danger me-1"></i>{{ $surgery->doctor->user->name ?? $surgery->surgeon_name ?? __('غير محدد') }}</span>
                                            @if($surgery->room)
                                                <span class="badge bg-light text-secondary border px-1.5 py-0">
                                                    <i class="fas fa-door-open text-primary me-1"></i>{{ $surgery->room->room_number }}
                                                </span>
                                            @endif
                                        </div>
                                    </td>

                                    <!-- 3. الموقف المالي -->
                                    <td class="text-end">
                                        @if($pendingAmount > 0)
                                            <div class="fw-extrabold text-danger fs-6">{{ number_format($pendingAmount, 0) }} <small class="fw-normal">IQD</small></div>
                                        @elseif($excessAmount > 0)
                                            <div class="fw-extrabold text-warning text-dark fs-6">+{{ number_format($excessAmount, 0) }} <small class="fw-normal">IQD</small></div>
                                        @else
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5">0 IQD</span>
                                        @endif
                                        <div class="text-muted" style="font-size: 0.72rem;">
                                            {{ __('كلي') }}: {{ number_format($totalAmount, 0) }} | {{ __('مسدد') }}: <span class="text-success fw-semibold">{{ number_format($paidAmount, 0) }}</span>
                                        </div>
                                    </td>

                                    <!-- 4. سبب الانتظار -->
                                    <td>
                                        @php
                                            $reasons = [];
                                            if ($isCancelled) $reasons[] = ['ملغاة', 'danger'];
                                            if ($surgery->is_inpatient && is_null($surgery->room_id) && ! $isCancelled) $reasons[] = ['بانتظار غرفة', 'warning'];
                                            if ($surgery->billing_status === 'pending_review') $reasons[] = ['بانتظار التسعير', 'warning'];
                                            if ($remainingSurgeryFee > 0) $reasons[] = ['رسم العملية', 'danger'];
                                            if ($remainingRoomFee > 0) $reasons[] = ['الإقامة', 'info'];
                                            if ($pendingLabFee > 0) $reasons[] = ['تحاليل', 'primary'];
                                            if ($pendingRadiologyFee > 0) $reasons[] = ['أشعة', 'primary'];
                                            if ($pendingExtraFee > 0) $reasons[] = ['خدمات إضافية', 'secondary'];
                                            if ($pendingConsultationsFee > 0) $reasons[] = ['استشارات', 'secondary'];
                                        @endphp
                                        <div class="d-flex flex-wrap gap-1">
                                            @forelse($reasons as [$rLabel, $rColor])
                                                <span class="badge bg-{{ $rColor }}-subtle text-{{ $rColor === 'warning' ? 'dark' : $rColor }} border border-{{ $rColor }}-subtle rounded-pill px-2 py-0.5" style="font-size: 0.7rem;">
                                                    {{ __($rLabel) }}
                                                </span>
                                            @empty
                                                <span class="badge bg-light text-secondary border rounded-pill px-2 py-0.5" style="font-size: 0.7rem;">{{ __('متابعة') }}</span>
                                            @endforelse
                                        </div>
                                    </td>

                                    <!-- 8. الإجراء المالي المباشر -->
                                    <td class="text-center">
                                        @php
                                            $canPaySurgeries = auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->can('process surgery payments');
                                            $canRefund = auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->can('process refunds') || auth()->user()->can('process surgery payments');
                                        @endphp

                                        @if($isCancelled && $excessAmount > 0)
                                            @if($canRefund)
                                                <a href="{{ route('cashier.surgeries.payment.form', $surgery->id) }}" class="apple-pill-btn apple-pill-void">
                                                    <i class="fas fa-undo" style="font-size: 0.65rem;"></i>
                                                    <span>{{ __('إرجاع') }} ({{ number_format($excessAmount, 0) }})</span>
                                                </a>
                                            @else
                                                <span class="rounded-pill px-2 py-0.5" style="background: #f1f5f9; color: #64748b; font-size: 0.7rem;">{{ __('غير مصرح بالاسترجاع') }}</span>
                                            @endif

                                        @elseif($pendingRefundLabTestsCount > 0)
                                            @if($canRefund)
                                                <a href="{{ route('cashier.surgeries.payment.form', $surgery->id) }}" class="apple-pill-btn apple-pill-void">
                                                    <i class="fas fa-undo" style="font-size: 0.65rem;"></i>
                                                    <span>{{ __('استرجاع تحليل ملغي') }} ({{ $pendingRefundLabTestsCount }})</span>
                                                </a>
                                            @else
                                                <span class="rounded-pill px-2 py-0.5" style="background: #f1f5f9; color: #64748b; font-size: 0.7rem;">{{ __('غير مصرح بالاسترجاع') }}</span>
                                            @endif

                                        @elseif($pendingAmount > 0)
                                            @if($canPaySurgeries)
                                                <div class="d-inline-flex align-items-center gap-1 flex-wrap justify-content-center">
                                                    <a href="{{ route('cashier.surgeries.payment.form', $surgery->id) }}" class="apple-pill-btn apple-pill-print">
                                                        <i class="fas fa-cash-register" style="font-size: 0.65rem;"></i>
                                                        <span>{{ __('قبض وتسديد') }}</span>
                                                    </a>
                                                    @if(is_null($surgery->room_id))
                                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-2 py-0.5" style="font-size: 0.66rem;" title="{{ __('مريض في منطقة الانتظار — لم تُخصص له غرفة بعد') }}">
                                                            <i class="fas fa-bed me-1"></i>{{ __('بلا غرفة') }}
                                                        </span>
                                                    @endif
                                                </div>
                                            @else
                                                <span class="rounded-pill px-2 py-0.5" style="background: #f1f5f9; color: #64748b; font-size: 0.7rem;">{{ __('غير مصرح بالقبض') }}</span>
                                            @endif

                                        @elseif($excessAmount > 0)
                                            @if($canRefund)
                                                <a href="{{ route('cashier.surgeries.payment.form', $surgery->id) }}" class="apple-pill-btn apple-pill-warn">
                                                    <i class="fas fa-undo" style="font-size: 0.65rem;"></i>
                                                    <span>{{ __('إرجاع الفارق') }} ({{ number_format($excessAmount, 0) }})</span>
                                                </a>
                                            @else
                                                <span class="rounded-pill px-2 py-0.5" style="background: #f1f5f9; color: #64748b; font-size: 0.7rem;">{{ __('غير مصرح بالاسترجاع') }}</span>
                                            @endif

                                        @elseif($pendingAmount == 0 && $surgery->billing_status === 'pending_review')
                                            @can('review surgery prices')
                                                <a href="{{ route('accountant.surgeries.review', $surgery->id) }}" class="apple-pill-btn apple-pill-warn">
                                                    <i class="fas fa-calculator" style="font-size: 0.65rem;"></i>
                                                    <span>{{ __('تسعير') }}</span>
                                                </a>
                                            @else
                                                <span class="rounded-pill px-2 py-0.5" style="background: #fefce8; color: #a16207; font-size: 0.7rem;">
                                                    <i class="fas fa-clock me-1"></i>{{ __('بانتظار التسعير') }}
                                                </span>
                                            @endcan

                                        @else
                                            <span class="rounded-pill px-2 py-0.5 fw-semibold" style="background: #ecfdf5; color: #059669; font-size: 0.7rem;">
                                                <i class="fas fa-check-double me-1"></i>{{ __('مدفوع بالكامل') }}
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- رسالة عند عدم وجود نتائج بحث -->
                <div id="noSearchResultsAlert" class="text-center py-5 d-none">
                    <div class="rounded-circle bg-light d-inline-flex align-items-center justify-content-center p-4 mb-3 text-muted">
                        <i class="fas fa-search fa-2x"></i>
                    </div>
                    <h5 class="fw-bold text-dark">{{ __('لا توجد نتائج مطابقة لبحثك') }}</h5>
                    <p class="text-muted small mb-0">{{ __('يرجى التأكد من اسم المريض أو رقم العملية أو مصطلح البحث.') }}</p>
                </div>
            @else
                <!-- حالة لا توجد عمليات معلقة -->
                <div class="text-center py-5 px-3">
                    <div class="rounded-circle bg-success-subtle text-success d-inline-flex align-items-center justify-content-center p-4 mb-3" style="width: 80px; height: 80px;">
                        <i class="fas fa-check-circle fa-3x"></i>
                    </div>
                    <h4 class="fw-bold text-slate-800 mb-1">{{ __('لا توجد عمليات معلقة للدفع حالياً') }}</h4>
                    <p class="text-muted small mb-0">{{ __('جميع العمليات الجراحية مسددة، ويمكنك متابعة التخريج وبراءة الذمة من تبويب التخريج.') }}</p>
                </div>
            @endif
        </div>
        {{-- نهاية التبويب الأول (بانتظار الدفع) --}}

        {{-- التبويب الثاني: التخريج وبراءة الذمة --}}
        <div class="tab-pane fade {{ $activeTabKey === 'discharge' ? 'show active' : '' }}" id="tab-discharge-pane" role="tabpanel">
            @if($dischargePendingCount > 0)
                <div class="px-4 py-2.5 bg-light border-bottom d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-primary small"><i class="fas fa-user-check me-1"></i>{{ __('حالات مسددة بانتظار براءة الذمة والتخريج النهائي') }}</span>
                    <span class="badge bg-primary rounded-pill">{{ $dischargePendingCount }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 text-right apple-soft-table" style="direction: rtl;">
                        <thead>
                            <tr>
                                <th style="min-width: 205px;">{{ __('# والمريض') }}</th>
                                <th style="min-width: 205px;">{{ __('العملية والجراح والغرفة') }}</th>
                                <th class="text-end" style="width: 165px;">{{ __('المبلغ المسدد') }}</th>
                                <th style="width: 145px;">{{ __('حالة التخريج') }}</th>
                                <th class="text-center" style="width: 155px;">{{ __('الإجراء') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($inpatientSurgeries ?? [] as $inpatient)
                                @php
                                    $inpPatient = $inpatient->patient;
                                    $inpName = $inpPatient?->user?->name ?? __('غير محدد');
                                    $inpPaidTotal = (float) ($inpatient->surgery_fee_paid_amount ?? 0) + (float) ($inpatient->room_fee_paid_amount ?? 0) + (float) $inpatient->extraServices->where('payment_status', 'paid')->sum('total_amount');
                                    $inpSearch = strtolower($inpatient->id . ' ' . $inpName . ' ' . ($inpPatient?->user?->phone ?? '') . ' ' . $inpatient->surgery_type . ' ' . ($inpatient->doctor?->user?->name ?? '') . ' ' . ($inpatient->room?->room_number ?? ''));
                                @endphp
                                <tr class="surgery-table-row" data-filter-type="paid" data-search-text="{{ $inpSearch }}">
                                    <td>
                                        <div class="d-flex align-items-start gap-2">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace px-2 py-1 fw-bold mt-0.5">#{{ $inpatient->id }}</span>
                                            <div>
                                                <div class="fw-bold text-slate-800">{{ $inpName }}</div>
                                                @if($inpPatient?->user?->phone)
                                                    <div class="text-muted" style="font-size: 0.74rem;" dir="ltr">{{ $inpPatient->user->phone }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-slate-800 mb-0.5" style="font-size: 0.86rem;">
                                            @if($inpatient->is_inpatient)
                                                <span class="badge text-white rounded-pill px-1.5 py-0 me-1" style="background-color: #6f42c1; font-size: 0.68rem;">{{ __('رقود') }}</span>
                                            @endif
                                            {{ $inpatient->surgery_type }}
                                        </div>
                                        <div class="d-flex align-items-center flex-wrap gap-2 text-muted" style="font-size: 0.75rem;">
                                            <span><i class="fas fa-user-md text-danger me-1"></i>{{ $inpatient->doctor->user->name ?? $inpatient->surgeon_name ?? __('غير محدد') }}</span>
                                            @if($inpatient->room)
                                                <span class="badge bg-light text-secondary border px-1.5 py-0"><i class="fas fa-door-open text-primary me-1"></i>{{ $inpatient->room->room_number }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="fw-bold text-success">{{ number_format($inpPaidTotal, 0) }} <small class="fw-normal text-muted">IQD</small></div>
                                        <small class="text-success fw-semibold" style="font-size: 0.72rem;">{{ __('مسدد بالكامل') }}</small>
                                    </td>
                                    <td>
                                        @if($inpatient->medical_discharged_at)
                                            <span class="badge bg-warning text-dark border border-warning rounded-pill px-2 py-0.5" style="font-size: 0.7rem;">
                                                <i class="fas fa-stethoscope me-1"></i>{{ __('جاهز للتخريج') }}
                                            </span>
                                        @else
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5" style="font-size: 0.7rem;">
                                                {{ __('نزيل مسدد') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex align-items-center justify-content-center gap-1 flex-wrap">
                                            <form action="{{ route('cashier.surgeries.final-discharge', $inpatient->id) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('تأكيد براءة الذمة والتخريج النهائي للمريض (:name)؟', ['name' => $inpName]) }}');">
                                                @csrf
                                                <button type="submit" class="apple-pill-btn apple-pill-print">
                                                    <i class="fas fa-sign-out-alt" style="font-size: 0.64rem;"></i>{{ __('براءة ذمة') }}
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach

                            @foreach($inpatientNicus ?? [] as $nicu)
                                @php
                                    $nicuBabyName = $nicu->patient?->user?->name ?? __('طفل خديج');
                                    $nicuBilling = method_exists($nicu, 'calculateBillingSummary') ? $nicu->calculateBillingSummary() : ['total_paid' => 0, 'net_balance' => 0];
                                    $nicuNet = (float) ($nicuBilling['net_balance'] ?? 0);
                                    $nicuPaid = (float) ($nicuBilling['total_paid'] ?? 0);
                                    $nicuSearch = strtolower($nicu->id . ' ' . $nicuBabyName . ' ' . ($nicu->incubator?->incubator_number ?? '') . ' خدج nicu');
                                @endphp
                                <tr class="surgery-table-row" data-filter-type="{{ $nicuNet > 0 ? 'pending' : 'paid' }}" data-search-text="{{ $nicuSearch }}">
                                    <td>
                                        <div class="d-flex align-items-start gap-2">
                                            <span class="badge bg-info-subtle text-info border border-info-subtle font-monospace px-2 py-1 fw-bold mt-0.5">NICU</span>
                                            <div>
                                                <div class="fw-bold text-slate-800">
                                                    {{ $nicuBabyName }}
                                                    @if($nicu->insurance_type === 'moi')
                                                        <span class="badge bg-info text-white ms-1" style="font-size: 0.65rem;">{{ __('ضمان الداخلية') }} ({{ (int)($nicu->moi_copay_percentage ?? 0) }}%)</span>
                                                    @elseif($nicu->is_insured)
                                                        <span class="badge bg-success text-white ms-1" style="font-size: 0.65rem;">{{ __('ضمان صحي') }}</span>
                                                    @endif
                                                </div>
                                                <div class="text-muted" style="font-size: 0.74rem;">{{ $nicu->admission_date?->format('Y-m-d') ?? '-' }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-slate-800 mb-0.5" style="font-size: 0.86rem;">{{ $nicu->nicuService?->name ?? __('رعاية الخدج والحاضنات') }}</div>
                                        <div class="text-muted" style="font-size: 0.75rem;">
                                            <i class="fas fa-baby text-info me-1"></i>{{ __('حاضنة') }} #{{ $nicu->incubator?->incubator_number ?? '—' }}
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        @if($nicuNet > 0)
                                            <div class="fw-extrabold text-danger fs-6">{{ number_format($nicuNet, 0) }} <small class="fw-normal">IQD</small></div>
                                        @else
                                            <div class="fw-bold text-success">{{ number_format($nicuPaid, 0) }} <small class="fw-normal text-muted">IQD</small></div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($nicu->medical_discharged_at)
                                            <span class="badge bg-warning text-dark border border-warning rounded-pill px-2 py-0.5" style="font-size: 0.7rem;">{{ __('خدج — جاهز للتخريج') }}</span>
                                        @else
                                            <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2 py-0.5" style="font-size: 0.7rem;">{{ __('خدج قيد الرعاية') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex align-items-center justify-content-center gap-1 flex-wrap">
                                            <a href="{{ route('cashier.nicu.payment.form', $nicu->id) }}" class="apple-pill-btn apple-pill-view">
                                                <i class="fas fa-cash-register" style="font-size: 0.64rem;"></i>{{ __('دفع') }}
                                            </a>
                                            @if($nicu->medical_discharged_at)
                                                <form action="{{ route('cashier.nicu.final-discharge', $nicu->id) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('تأكيد براءة الذمة والتخريج النهائي للطفل (:name)؟', ['name' => $nicuBabyName]) }}');">
                                                    @csrf
                                                    <button type="submit" class="apple-pill-btn apple-pill-print">
                                                        <i class="fas fa-sign-out-alt" style="font-size: 0.64rem;"></i>{{ __('براءة ذمة') }}
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-center py-5 px-3">
                    <div class="rounded-circle bg-success-subtle text-success d-inline-flex align-items-center justify-content-center p-4 mb-3" style="width: 72px; height: 72px;">
                        <i class="fas fa-check-circle fa-2x"></i>
                    </div>
                    <h5 class="fw-bold text-slate-800 mb-1">{{ __('لا توجد حالات بانتظار براءة الذمة حالياً') }}</h5>
                    <p class="text-muted small mb-0">{{ __('تمت براءة ذمة جميع الحالات المسددة وانتقلت إلى أرشيف المقبوضات.') }}</p>
                </div>
            @endif
        </div>
        {{-- نهاية التبويب الثاني (التخريج وبراءة الذمة) --}}

        <div class="tab-pane fade {{ $activeTabKey === 'paid' ? 'show active' : '' }}" id="tab-paid-pane" role="tabpanel">
            @if(isset($paidPayments) && $paidPayments->count() > 0)
                <div class="table-responsive">
                    <table class="table align-middle mb-0 text-right apple-soft-table" style="direction: rtl;">
                        <thead>
                            <tr>
                                <th>{{ __('رقم الإيصال') }}</th>
                                <th>{{ __('المريض') }}</th>
                                <th class="text-end">{{ __('المبلغ') }}</th>
                                <th>{{ __('الدفع') }}</th>
                                <th>{{ __('الكاشير') }}</th>
                                <th>{{ __('التاريخ والوقت') }}</th>
                                <th class="text-center">{{ __('الإجراءات') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $groupedPaidPayments = $paidPayments->getCollection()->groupBy(function ($item) {
                                    return $item->surgery_id ? 'surg_' . $item->surgery_id : 'pat_' . $item->patient_id;
                                });
                            @endphp
                            @foreach($groupedPaidPayments as $groupKey => $groupItems)
                                @php
                                    $firstPayment = $groupItems->first();
                                    $pName = $firstPayment->patient && $firstPayment->patient->user ? $firstPayment->patient->user->name : __('غير محدد');
                                    $cName = $firstPayment->cashier ? $firstPayment->cashier->name : __('غير محدد');
                                    $groupTotal = (float) $groupItems->sum('amount');
                                    $groupSearchText = strtolower($groupItems->pluck('receipt_number')->implode(' ') . ' ' . $pName . ' ' . $cName . ' ' . $firstPayment->surgery_id);
                                    $isMulti = $groupItems->count() > 1;
                                    $collapseId = 'paid-group-' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $groupKey);
                                @endphp
                                <tr class="paid-receipt-row" data-search-text="{{ $groupSearchText }}">
                                    <td>
                                        @if($isMulti)
                                            <button type="button" class="apple-pill-btn apple-pill-view" data-bs-toggle="collapse" data-bs-target="#{{ $collapseId }}">
                                                <i class="fas fa-layer-group" style="font-size: 0.66rem;"></i>{{ $groupItems->count() }} {{ __('إيصالات') }}
                                            </button>
                                        @else
                                            <span class="font-monospace px-2 py-0.5 rounded-pill" style="background: #f0fdf4; color: #15803d; font-size: 0.74rem;">
                                                {{ $firstPayment->receipt_number }}
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center flex-wrap gap-1.5">
                                            <span class="fw-semibold" style="color: #1e293b;">{{ $pName }}</span>
                                            @if($firstPayment->surgery_id)
                                                <small class="font-monospace" style="color: #94a3b8; font-size: 0.72rem;">#{{ $firstPayment->surgery_id }}</small>
                                                @if($firstPayment->surgery?->discharged_at)
                                                    <span class="rounded-pill px-2 py-0" style="background: #ecfdf5; color: #047857; font-size: 0.66rem; font-weight: 600;">{{ __('مخرّج') }}</span>
                                                @else
                                                    <span class="rounded-pill px-2 py-0" style="background: #f1f5f9; color: #64748b; font-size: 0.66rem;">{{ __('نزيل') }}</span>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-end fw-semibold {{ $groupTotal < 0 ? 'text-danger' : '' }}" style="{{ $groupTotal >= 0 ? 'color: #059669;' : '' }}">
                                        {{ number_format($groupTotal, 0) }} <small style="color: #94a3b8; font-size: 0.7rem;">IQD</small>
                                    </td>
                                    <td>
                                        @if($isMulti)
                                            <span class="rounded-pill px-2 py-0.5" style="background: #f1f5f9; color: #64748b; font-size: 0.7rem;">{{ __('متعدد') }}</span>
                                        @elseif($firstPayment->payment_method === 'card')
                                            <span class="rounded-pill px-2 py-0.5" style="background: #eff6ff; color: #2563eb; font-size: 0.7rem;">{{ __('بطاقة') }}</span>
                                        @elseif($firstPayment->payment_method === 'split')
                                            <span class="rounded-pill px-2 py-0.5" style="background: #fefce8; color: #a16207; font-size: 0.7rem;">{{ __('مختلط') }}</span>
                                        @elseif($firstPayment->payment_method === 'insurance')
                                            <span class="rounded-pill px-2 py-0.5" style="background: #f5f3ff; color: #6d28d9; font-size: 0.7rem;">{{ __('تأمين') }}</span>
                                        @else
                                            <span class="rounded-pill px-2 py-0.5" style="background: #ecfdf5; color: #059669; font-size: 0.7rem;">{{ __('نقدي') }}</span>
                                        @endif
                                    </td>
                                    <td style="color: #64748b; font-size: 0.78rem;">{{ $cName }}</td>
                                    <td class="font-monospace" dir="ltr" style="color: #94a3b8; font-size: 0.74rem;">
                                        {{ $firstPayment->paid_at ? $firstPayment->paid_at->format('Y-m-d H:i') : '-' }}
                                    </td>
                                    <td class="text-center">
                                        @if($isMulti)
                                            <button type="button" class="apple-pill-btn apple-pill-neutral" data-bs-toggle="collapse" data-bs-target="#{{ $collapseId }}">
                                                <i class="fas fa-chevron-down" style="font-size: 0.62rem;"></i>{{ __('عرض') }} ({{ $groupItems->count() }})
                                            </button>
                                        @else
                                            <div class="d-inline-flex align-items-center justify-content-center gap-1">
                                                <a href="{{ route('cashier.receipt', $firstPayment->id) }}" class="apple-pill-btn apple-pill-view" target="_blank" title="{{ __('عرض الإيصال') }}">
                                                    <i class="fas fa-eye" style="font-size: 0.66rem;"></i>{{ __('عرض') }}
                                                </a>
                                                <a href="{{ route('cashier.receipt.print', $firstPayment->id) }}" class="apple-pill-btn apple-pill-print" target="_blank" title="{{ __('طباعة') }}">
                                                    <i class="fas fa-print" style="font-size: 0.66rem;"></i>{{ __('طباعة') }}
                                                </a>
                                                @if((float) $firstPayment->amount > 0)
                                                    @can('void payment receipt')
                                                        <a href="{{ route('cashier.payments.void.form', $firstPayment->id) }}" class="apple-pill-btn apple-pill-warn" title="{{ __('تعديل / تسوية الوصل') }}">
                                                            <i class="fas fa-sliders-h" style="font-size: 0.64rem;"></i>{{ __('تعديل / تسوية') }}
                                                        </a>
                                                    @endcan
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                                @if($isMulti)
                                    <tr class="collapse" id="{{ $collapseId }}" style="background: #f8fafc;">
                                        <td colspan="7" class="p-2 ps-4">
                                            <div class="rounded-3 bg-white overflow-hidden" style="border: 1px solid #e2e8f0;">
                                                <table class="table table-sm mb-0 align-middle apple-soft-table">
                                                    <tbody>
                                                        @foreach($groupItems as $subPay)
                                                            <tr>
                                                                <td style="width: 165px;">
                                                                    <span class="font-monospace px-2 py-0.5 rounded-pill" style="{{ $subPay->amount < 0 ? 'background: #fff1f2; color: #e11d48;' : 'background: #f0fdf4; color: #15803d;' }} font-size: 0.73rem;">
                                                                        {{ $subPay->receipt_number }}
                                                                    </span>
                                                                </td>
                                                                <td class="text-end fw-semibold {{ $subPay->amount < 0 ? 'text-danger' : '' }}" style="width: 130px; {{ $subPay->amount >= 0 ? 'color: #059669;' : '' }}">
                                                                    {{ number_format($subPay->amount, 0) }} <small style="color: #94a3b8;">IQD</small>
                                                                </td>
                                                                <td style="width: 85px;">
                                                                    <span class="rounded-pill px-2 py-0.5" style="background: #f1f5f9; color: #475569; font-size: 0.69rem;">{{ $subPay->payment_method === 'card' ? __('بطاقة') : ($subPay->payment_method === 'split' ? __('مختلط') : __('نقدي')) }}</span>
                                                                </td>
                                                                <td style="color: #64748b; font-size: 0.76rem;">{{ $subPay->cashier?->name ?? '-' }}</td>
                                                                <td class="font-monospace" dir="ltr" style="color: #94a3b8; font-size: 0.72rem;">{{ $subPay->paid_at?->format('Y-m-d H:i') }}</td>
                                                                <td class="text-center" style="width: 215px;">
                                                                    <div class="d-inline-flex align-items-center justify-content-center gap-1">
                                                                        <a href="{{ route('cashier.receipt', $subPay->id) }}" class="apple-pill-btn apple-pill-view" target="_blank"><i class="fas fa-eye" style="font-size: 0.65rem;"></i>{{ __('عرض') }}</a>
                                                                        <a href="{{ route('cashier.receipt.print', $subPay->id) }}" class="apple-pill-btn apple-pill-print" target="_blank"><i class="fas fa-print" style="font-size: 0.65rem;"></i>{{ __('طباعة') }}</a>
                                                                        @if((float) $subPay->amount > 0)
                                                                            @can('void payment receipt')
                                                                                <a href="{{ route('cashier.payments.void.form', $subPay->id) }}" class="apple-pill-btn apple-pill-warn" title="{{ __('تعديل / تسوية الوصل') }}"><i class="fas fa-sliders-h" style="font-size: 0.63rem;"></i>{{ __('تعديل / تسوية') }}</a>
                                                                            @endcan
                                                                        @endif
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($paidPayments->hasPages())
                    <div class="p-3 border-top bg-light d-flex justify-content-between align-items-center">
                        <small class="text-muted">{{ __('عرض') }} {{ $paidPayments->firstItem() }} - {{ $paidPayments->lastItem() }} {{ __('من') }} {{ $paidPayments->total() }}</small>
                        {{ $paidPayments->appends(array_merge(request()->query(), ['tab' => 'paid']))->links() }}
                    </div>
                @endif
            @else
                <div class="text-center py-5 px-3">
                    <i class="fas fa-receipt fa-2x text-muted mb-2"></i>
                    <h6 class="fw-bold text-slate-800 mb-1">{{ __('لا توجد إيصالات مسددة في هذا التاريخ') }}</h6>
                    <p class="text-muted small mb-0">{{ __('اختر يوماً أو شهراً من شجرة التواريخ يميناً أو اضغط «كل المعلق والنشط» لعرض السجلات.') }}</p>
                </div>
            @endif
        </div>
        {{-- نهاية التبويب الرابع --}}

        {{-- التبويب الرابع: الوصولات الملغاة والمسترجعة --}}
        <div class="tab-pane fade {{ $activeTabKey === 'voided' ? 'show active' : '' }}" id="tab-voided-pane" role="tabpanel">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 border-bottom bg-light">
                <span class="small fw-bold text-slate-700">
                    <i class="fas fa-ban text-danger me-1"></i>{{ __('سجل الوصولات الملغاة والمسترجعة') }} ({{ isset($voidedLogs) ? $voidedLogs->total() : 0 }})
                </span>
                <a href="{{ route('cashier.surgeries.voided-report', request()->only(['scope', 'date', 'month', 'year'])) }}" target="_blank" class="apple-pill-btn apple-pill-print">
                    <i class="fas fa-print" style="font-size: 0.66rem;"></i><span>{{ __('طباعة كشف المسترجعة والملغاة') }}</span>
                </a>
            </div>
            @if(isset($voidedLogs) && $voidedLogs->count() > 0)
                <div class="table-responsive">
                    <table class="table align-middle mb-0 text-right apple-soft-table" style="direction: rtl;">
                        <thead>
                            <tr>
                                <th>{{ __('رقم الإيصال') }}</th>
                                <th>{{ __('المريض') }}</th>
                                <th class="text-end">{{ __('المبلغ') }}</th>
                                <th>{{ __('نوع الإجراء') }}</th>
                                <th>{{ __('السبب') }}</th>
                                <th>{{ __('بواسطة والتاريخ') }}</th>
                                <th class="text-center">{{ __('عرض') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($voidedLogs as $vLog)
                                @php
                                    $vPatientName = $vLog->patient && $vLog->patient->user ? $vLog->patient->user->name : __('غير محدد');
                                    $vByName = $vLog->voidedBy ? $vLog->voidedBy->name : __('غير محدد');
                                    $vSearch = strtolower($vLog->receipt_number . ' ' . $vPatientName . ' ' . $vByName . ' ' . $vLog->void_reason);
                                    $vTypeBadge = match($vLog->void_type) {
                                        'discount_refund' => ['خصم طبيب', 'primary'],
                                        'partial_refund' => ['استرجاع جزئي', 'info'],
                                        'rebill' => ['إعادة فتح', 'warning'],
                                        default => ['إلغاء كامل', 'danger'],
                                    };
                                @endphp
                                <tr class="voided-receipt-row" data-search-text="{{ $vSearch }}">
                                    <td>
                                        <span class="badge bg-secondary-subtle text-dark border font-monospace px-2 py-1">{{ $vLog->receipt_number }}</span>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-slate-800">{{ $vPatientName }}</div>
                                        @if($vLog->payment?->surgery_id)
                                            <small class="text-muted font-monospace">#{{ $vLog->payment->surgery_id }}</small>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold text-danger">
                                        {{ number_format($vLog->amount, 0) }} <small class="text-muted fw-normal">IQD</small>
                                    </td>
                                    <td>
                                        <span class="badge bg-{{ $vTypeBadge[1] }}-subtle text-{{ $vTypeBadge[1] === 'warning' ? 'dark' : $vTypeBadge[1] }} border rounded-pill px-2">
                                            {{ __($vTypeBadge[0]) }}
                                        </span>
                                    </td>
                                    <td class="small text-muted" style="max-width: 240px;">{{ $vLog->void_reason }}</td>
                                    <td>
                                        <div class="small fw-semibold">{{ $vByName }}</div>
                                        <div class="text-muted font-monospace" style="font-size: 0.72rem;" dir="ltr">{{ $vLog->created_at?->format('Y-m-d H:i') }}</div>
                                    </td>
                                    <td class="text-center">
                                        @if($vLog->payment_id)
                                            <a href="{{ route('cashier.receipt', $vLog->payment_id) }}" class="apple-pill-btn apple-pill-view" target="_blank" title="{{ __('عرض الوصل') }}">
                                                <i class="fas fa-eye" style="font-size: 0.65rem;"></i>{{ __('عرض') }}
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($voidedLogs->hasPages())
                    <div class="p-3 border-top bg-light d-flex justify-content-between align-items-center">
                        <small class="text-muted">{{ __('عرض') }} {{ $voidedLogs->firstItem() }} - {{ $voidedLogs->lastItem() }} {{ __('من') }} {{ $voidedLogs->total() }}</small>
                        {{ $voidedLogs->appends(array_merge(request()->query(), ['tab' => 'voided']))->links() }}
                    </div>
                @endif
            @else
                <div class="text-center py-5 px-3">
                    <i class="fas fa-ban fa-2x text-muted mb-2"></i>
                    <h6 class="fw-bold text-slate-800 mb-1">{{ __('لا توجد وصولات ملغاة أو مسترجعة في هذا التاريخ') }}</h6>
                </div>
            @endif
        </div>
        {{-- نهاية تبويب الملغاة والمسترجعة --}}

        {{-- تبويب 5: الخدمات الفندقية (وجبات الغرف) --}}
        <div class="tab-pane fade {{ $activeTabKey === 'hospitality' ? 'show active' : '' }}" id="tab-hospitality-pane" role="tabpanel">
            <div class="p-3 border-bottom bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h6 class="fw-bold mb-0 text-dark d-flex align-items-center gap-2">
                        <i class="fas fa-utensils text-warning"></i>
                        <span>{{ __('المرضى المسددون للخدمات الفندقية (تجهيز وجبات الغرف)') }}</span>
                    </h6>
                    <small class="text-muted">{{ __('المقيمون فعلاً بالغرف حالياً:') }} <strong>{{ $hospitalityInRoomCount }}</strong></small>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <a href="{{ route('cashier.surgeries.hospitality-report') }}" target="_blank" class="btn btn-warning btn-sm fw-bold text-dark rounded-pill px-3 shadow-xs">
                        <i class="fas fa-print me-1"></i>{{ __('طباعة كشف المقيمين بالغرف') }}
                    </a>
                </div>
            </div>

            @if(isset($hospitalityServices) && $hospitalityServices->count() > 0)
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 cashier-apple-table">
                        <thead>
                            <tr>
                                <th class="px-3">#</th>
                                <th>{{ __('المريض') }}</th>
                                <th>{{ __('الغرفة والطابق') }}</th>
                                <th>{{ __('العملية') }}</th>
                                <th>{{ __('الخدمة الفندقية') }}</th>
                                <th class="text-center">{{ __('الكمية') }}</th>
                                <th class="text-end">{{ __('المبلغ') }}</th>
                                <th class="text-center">{{ __('حالة التواجد') }}</th>
                                <th>{{ __('رقم الوصل / الدفع') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($hospitalityServices as $idx => $hs)
                                @php
                                    $hsSurgery = $hs->surgery;
                                    $hsRoom = $hsSurgery?->room;
                                    $isInRoomNow = $hsSurgery && $hsSurgery->room_id && is_null($hsSurgery->discharged_at);
                                @endphp
                                <tr class="{{ $isInRoomNow ? '' : 'opacity-75' }}">
                                    <td class="px-3 text-muted small">{{ $idx + 1 }}</td>
                                    <td class="fw-bold text-dark">{{ $hsSurgery?->patient?->user?->name ?? __('مريض') }}</td>
                                    <td>
                                        @if($hsRoom)
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1">
                                                <i class="fas fa-bed me-1"></i>{{ __('غرفة') }} {{ $hsRoom->room_number }}
                                            </span>
                                            @if($hsRoom->floor)
                                                <small class="text-muted d-block mt-0.5">{{ $hsRoom->floor }}</small>
                                            @endif
                                        @else
                                            <span class="text-muted small">{{ __('غير محدد') }}</span>
                                        @endif
                                    </td>
                                    <td class="small">{{ $hsSurgery?->surgery_type ?? '—' }}</td>
                                    <td>
                                        <span class="fw-semibold text-dark">{{ $hs->name }}</span>
                                        @if($hs->notes)
                                            <small class="text-muted d-block">{{ $hs->notes }}</small>
                                        @endif
                                    </td>
                                    <td class="text-center fw-bold">{{ $hs->quantity }}</td>
                                    <td class="text-end fw-bold text-success">{{ number_format((float) $hs->total_amount, 0) }} <small class="text-muted fw-normal">IQD</small></td>
                                    <td class="text-center">
                                        @if($isInRoomNow)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5">{{ __('مقيم بالغرفة') }}</span>
                                        @elseif($hsSurgery?->discharged_at)
                                            <span class="badge bg-secondary-subtle text-secondary border rounded-pill px-2.5">{{ __('مُخرّج') }}</span>
                                        @else
                                            <span class="badge bg-light text-muted border rounded-pill px-2.5">{{ __('بدون غرفة') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($hs->payment)
                                            <a href="{{ route('cashier.receipt', $hs->payment->id) }}" target="_blank" class="font-monospace small text-decoration-none fw-bold">
                                                {{ $hs->payment->receipt_number }}
                                            </a>
                                            <div class="text-muted font-monospace" style="font-size: 0.72rem;" dir="ltr">{{ $hs->payment->paid_at?->format('Y-m-d H:i') ?? $hs->updated_at?->format('Y-m-d H:i') }}</div>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-center py-5 px-3">
                    <i class="fas fa-utensils fa-2x text-muted mb-2"></i>
                    <h6 class="fw-bold text-slate-800 mb-1">{{ __('لا توجد خدمات فندقية مدفوعة ضمن هذه الفترة') }}</h6>
                </div>
            @endif
        </div>
        {{-- نهاية تبويب الخدمات الفندقية --}}

        {{-- تبويب وصولات التقارير والخدمات الإدارية --}}
        <div class="tab-pane fade {{ $activeTabKey === 'reports' ? 'show active' : '' }}" id="tab-reports-pane" role="tabpanel">
            @if(isset($reportExtraServices) && $reportExtraServices->isNotEmpty())
                @php
                    $defaultReportService = $reportExtraServices->first(fn ($srv) => str_contains($srv->name, 'تقرير')) ?? $reportExtraServices->first();
                @endphp
                <div class="p-3 border-bottom bg-light">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="fw-bold text-primary small">
                            <i class="fas fa-bolt me-1"></i> {{ __('إصدار وقبض وصل تقرير مباشر (كاشير ← إحصاء)') }}
                        </span>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill small">
                            {{ __('الرسم:') }} {{ number_format($defaultReportService->default_price, 0) }} {{ __('د.ع') }} — {{ __('يظهر فوراً للإحصاء للطباعة') }}
                        </span>
                    </div>
                    <form method="POST" action="{{ route('cashier.other.payment.quick-store') }}" class="row g-2 align-items-end" id="quickReportForm">
                        @csrf
                        <input type="hidden" name="patient_id" id="quick_report_patient_id" required>
                        <input type="hidden" name="extra_service_id" value="{{ $defaultReportService->id }}">
                        <div class="col-md-5 position-relative">
                            <label class="form-label small fw-bold text-muted mb-1">{{ __('المريض (بحث بالاسم / الرقم / الهاتف)') }}</label>
                            <input type="text" id="quick_report_patient_search" class="form-control form-control-sm" placeholder="{{ __('اكتب اسم المريض أو رقمه...') }}" autocomplete="off" required>
                            <div id="quick_report_patient_results" class="list-group position-absolute w-100 shadow-sm d-none" style="z-index: 1050; max-height: 220px; overflow-y: auto;"></div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-muted mb-1">{{ __('نوع التقرير') }}</label>
                            <select name="report_type" id="quick_report_type" class="form-select form-select-sm">
                                <option value="medical_certificate">{{ __('التقرير الطبي (دخول وخروج)') }}</option>
                                <option value="outpatient_emergency">{{ __('تقرير الاستشارية والطوارئ') }}</option>
                                <option value="patient_account">{{ __('قائمة حساب المرضى') }}</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold text-muted mb-1">{{ __('طريقة الدفع') }}</label>
                            <select name="payment_method" class="form-select form-select-sm">
                                <option value="cash">{{ __('كاش') }}</option>
                                <option value="card">{{ __('بطاقة') }}</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold" id="quick_report_submit_btn">
                                <i class="fas fa-receipt me-1"></i> {{ __('قبض وإصدار') }}
                            </button>
                        </div>
                    </form>
                </div>
            @endif

            @if(isset($pendingReportPayments) && $pendingReportPayments->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 apple-soft-table">
                        <thead>
                            <tr>
                                <th class="px-3">#</th>
                                <th>المريض</th>
                                <th>البيان / الخدمة</th>
                                <th class="text-end">المبلغ المطلوب</th>
                                <th>تاريخ الطلب</th>
                                <th class="text-center">الإجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($pendingReportPayments as $rPay)
                                <tr>
                                    <td class="px-3"><strong>#{{ $rPay->id }}</strong></td>
                                    <td class="fw-bold text-dark">{{ optional(optional($rPay->patient)->user)->name ?? 'غير محدد' }}</td>
                                    <td>{{ $rPay->description }}</td>
                                    <td class="text-end fw-bold text-success">{{ number_format($rPay->amount, 0) }} <small class="text-muted fw-normal">IQD</small></td>
                                    <td class="font-monospace small">{{ $rPay->created_at->format('Y-m-d H:i') }}</td>
                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <a href="{{ route('cashier.other.payment.form', $rPay->id) }}" class="btn btn-success btn-sm apple-pill-btn d-inline-flex align-items-center gap-1">
                                                <i class="fas fa-money-bill-wave"></i> تسديد وإصدار وصل
                                            </a>
                                            <form method="POST" action="{{ route('cashier.other.payment.cancel', $rPay->id) }}" onsubmit="return confirm('هل تريد إلغاء طلب الوصل هذا؟');">
                                                @csrf
                                                <button type="submit" class="btn btn-outline-danger btn-sm apple-pill-btn d-inline-flex align-items-center gap-1">
                                                    <i class="fas fa-times"></i> إلغاء
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-center py-4 px-3 border-bottom">
                    <i class="fas fa-file-medical-alt fa-lg text-muted mb-1"></i>
                    <div class="fw-bold text-slate-700 small">{{ __('لا توجد طلبات وصولات تقارير معلقة حالياً') }}</div>
                </div>
            @endif

            {{-- جدول وصولات التقارير المدفوعة مع زر الطباعة --}}
            <div class="p-3 bg-white border-top">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="fw-bold text-success small">
                            <i class="fas fa-check-circle me-1"></i> {{ __('وصولات التقارير المدفوعة') }}
                        </span>
                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill" id="paidReportVisibleCount">
                            {{ isset($paidReportPayments) ? $paidReportPayments->count() : 0 }}
                        </span>
                    </div>
                    @if(isset($paidReportPayments) && $paidReportPayments->isNotEmpty())
                        <div class="d-flex flex-wrap flex-md-nowrap align-items-center gap-1.5">
                            <div class="input-group input-group-sm" style="width: 185px;">
                                <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                                <input type="text" id="paidReportSearch" class="form-control border-start-0" placeholder="{{ __('بحث بالوصل أو الاسم...') }}" autocomplete="off">
                            </div>
                            <div class="input-group input-group-sm" style="width: 145px;">
                                <span class="input-group-text bg-light small px-2">{{ __('من') }}</span>
                                <input type="date" id="paidReportFrom" class="form-control px-1">
                            </div>
                            <div class="input-group input-group-sm" style="width: 145px;">
                                <span class="input-group-text bg-light small px-2">{{ __('إلى') }}</span>
                                <input type="date" id="paidReportTo" class="form-control px-1">
                            </div>
                            <button type="button" id="paidReportResetBtn" class="btn btn-outline-secondary btn-sm py-1 px-2" title="{{ __('إعادة تعيين') }}">
                                <i class="fas fa-undo"></i>
                            </button>
                            <a href="{{ route('cashier.surgeries.reports-report') }}" id="paidReportsPrintBtn" target="_blank" class="btn btn-primary btn-sm py-1 px-2.5 fw-bold text-nowrap" title="{{ __('طباعة كشف الوصولات') }}">
                                <i class="fas fa-print me-1"></i> {{ __('طباعة') }}
                            </a>
                        </div>
                    @endif
                </div>
                @if(isset($paidReportPayments) && $paidReportPayments->isNotEmpty())
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 apple-soft-table">
                            <thead>
                                <tr>
                                    <th class="px-3">{{ __('رقم الوصل') }}</th>
                                    <th>{{ __('المريض') }}</th>
                                    <th>{{ __('البيان / نوع التقرير') }}</th>
                                    <th class="text-end">{{ __('المبلغ المدفوع') }}</th>
                                    <th class="text-center">{{ __('الدفع') }}</th>
                                    <th>{{ __('المحصل') }}</th>
                                    <th>{{ __('تاريخ الدفع') }}</th>
                                    <th class="text-center">{{ __('طباعة') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($paidReportPayments as $pPay)
                                    @php
                                        $pPatientName = optional(optional($pPay->patient)->user)->name ?? 'غير محدد';
                                        $pSearchText = mb_strtolower(($pPay->receipt_number ?: $pPay->id) . ' ' . $pPatientName . ' ' . $pPay->description . ' ' . ($pPay->cashier?->name ?? ''));
                                    @endphp
                                    <tr class="paid-report-row" data-search-text="{{ $pSearchText }}" data-paid-date="{{ $pPay->paid_at?->toDateString() }}">
                                        <td class="px-3 font-monospace fw-bold text-primary">#{{ $pPay->receipt_number ?: $pPay->id }}</td>
                                        <td class="fw-bold text-dark">{{ optional(optional($pPay->patient)->user)->name ?? 'غير محدد' }}</td>
                                        <td>{{ $pPay->description }}</td>
                                        <td class="text-end fw-bold text-success">{{ number_format($pPay->amount, 0) }} <small class="text-muted fw-normal">IQD</small></td>
                                        <td class="text-center">
                                            <span class="badge bg-light text-dark border">
                                                {{ $pPay->payment_method === 'card' ? __('بطاقة') : ($pPay->payment_method === 'split' ? __('مركب') : __('كاش')) }}
                                            </span>
                                        </td>
                                        <td class="small text-muted">{{ $pPay->cashier?->name ?? '—' }}</td>
                                        <td class="font-monospace small">{{ $pPay->paid_at?->format('Y-m-d H:i') }}</td>
                                        <td class="text-center">
                                            <a href="{{ route('cashier.receipt.print', $pPay->id) }}" target="_blank" class="btn btn-outline-primary btn-sm apple-pill-btn d-inline-flex align-items-center gap-1">
                                                <i class="fas fa-print"></i> {{ __('طباعة الوصل') }}
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="text-center py-3 text-muted small">{{ __('لا توجد وصولات تقارير مدفوعة بعد.') }}</div>
                @endif
            </div>
        </div>
    </div>
        </div>
    </div>
        </div>
    </div>
</div>

<!-- سكريبت البحث والتصفية الفوري لصفوف الجدول -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('surgeryLiveSearch');
    const clearBtn = document.getElementById('clearSearchBtn');
    const filterBtns = document.querySelectorAll('.filter-btn');
    const tableRows = document.querySelectorAll('.surgery-table-row');
    const noResults = document.getElementById('noSearchResultsAlert');
    const visibleCounter = document.getElementById('visibleSurgeriesCount');

    let currentFilter = 'all';
    let currentQuery = '';

    function applyFilterAndSearch() {
        let visibleCount = 0;
        const q = currentQuery.trim().toLowerCase();

        tableRows.forEach(row => {
            const rowFilterType = row.getAttribute('data-filter-type') || 'pending';
            const rowSearchText = row.getAttribute('data-search-text') || '';

            // مطابقة الفلتر
            let matchesFilter = true;
            if (currentFilter === 'pending') {
                matchesFilter = (rowFilterType === 'pending');
            } else if (currentFilter === 'refund') {
                matchesFilter = (rowFilterType === 'refund');
            } else if (currentFilter === 'review') {
                matchesFilter = (rowFilterType === 'review');
            }

            // مطابقة البحث
            let matchesSearch = true;
            if (q.length > 0) {
                matchesSearch = rowSearchText.includes(q);
            }

            if (matchesFilter && matchesSearch) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (visibleCounter) {
            visibleCounter.textContent = visibleCount + ' {{ __('عملية') }}';
        }

        if (noResults) {
            noResults.classList.toggle('d-none', visibleCount > 0);
        }

        document.querySelectorAll('.paid-receipt-row, .voided-receipt-row').forEach(row => {
            const txt = row.getAttribute('data-search-text') || '';
            row.style.display = (q.length === 0 || txt.includes(q)) ? '' : 'none';
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            currentQuery = this.value;
            if (clearBtn) {
                clearBtn.style.display = currentQuery.length > 0 ? 'inline-block' : 'none';
            }
            applyFilterAndSearch();
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            if (searchInput) {
                searchInput.value = '';
                currentQuery = '';
                this.style.display = 'none';
                applyFilterAndSearch();
                searchInput.focus();
            }
        });
    }

    filterBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            filterBtns.forEach(b => {
                b.classList.remove('active', 'btn-dark', 'btn-warning', 'btn-danger', 'btn-info');
                const f = b.getAttribute('data-filter');
                if (f === 'all') b.classList.add('btn-outline-secondary');
                else if (f === 'pending') b.classList.add('btn-outline-warning', 'text-dark');
                else if (f === 'refund') b.classList.add('btn-outline-danger');
                else if (f === 'review') b.classList.add('btn-outline-info');
            });

            this.classList.add('active');
            currentFilter = this.getAttribute('data-filter');
            if (currentFilter === 'all') {
                this.classList.remove('btn-outline-secondary');
                this.classList.add('btn-dark');
            } else if (currentFilter === 'pending') {
                this.classList.remove('btn-outline-warning', 'text-dark');
                this.classList.add('btn-warning', 'text-dark');
            } else if (currentFilter === 'refund') {
                this.classList.remove('btn-outline-danger');
                this.classList.add('btn-danger');
            } else if (currentFilter === 'review') {
                this.classList.remove('btn-outline-info');
                this.classList.add('btn-info', 'text-white');
            }

            applyFilterAndSearch();
        });
    });

    // بحث سريع عن المريض لإصدار وصل تقرير مباشر (كاشير ← إحصاء)
    const qrInput = document.getElementById('quick_report_patient_search');
    const qrHidden = document.getElementById('quick_report_patient_id');
    const qrResults = document.getElementById('quick_report_patient_results');
    const qrForm = document.getElementById('quickReportForm');
    if (qrInput && qrHidden && qrResults) {
        let qrTimer = null;
        qrInput.addEventListener('input', function() {
            qrHidden.value = '';
            const q = this.value.trim();
            clearTimeout(qrTimer);
            if (q.length < 2) {
                qrResults.classList.add('d-none');
                qrResults.innerHTML = '';
                return;
            }
            qrTimer = setTimeout(function() {
                const rType = document.getElementById('quick_report_type')?.value || 'medical_certificate';
                fetch('{{ route('cashier.patients.search') }}?q=' + encodeURIComponent(q) + '&report_type=' + encodeURIComponent(rType), {
                    headers: { 'Accept': 'application/json' }
                })
                .then(r => {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(rows => {
                    qrResults.innerHTML = '';
                    if (!Array.isArray(rows) || rows.length === 0) {
                        qrResults.innerHTML = '<div class="list-group-item small text-muted">{{ __('لا توجد نتائج مطابقة') }}</div>';
                        qrResults.classList.remove('d-none');
                        return;
                    }
                    rows.forEach(p => {
                        const isEligible = p.eligible !== false;
                        const item = document.createElement('button');
                        item.type = 'button';
                        item.className = 'list-group-item list-group-item-action py-1.5 px-2 small text-end d-flex justify-content-between align-items-center gap-2 ' + (isEligible ? '' : 'list-group-item-light text-muted');
                        const badgeHtml = isEligible
                            ? '<span class="badge bg-success-subtle text-success border border-success-subtle">' + (p.status_label || '{{ __('مسدد ومؤهل') }}') + '</span>'
                            : '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">' + (p.status_label || '{{ __('عليه مستحقات غير مسددة') }}') + '</span>';
                        item.innerHTML = '<span><strong>' + p.name + '</strong>' + (p.medical_number ? ' <span class="text-muted">(#' + p.medical_number + ')</span>' : '') + '</span>' + badgeHtml;
                        if (isEligible) {
                            item.addEventListener('click', function() {
                                qrHidden.value = p.id;
                                qrInput.value = p.name + (p.medical_number ? ' (#' + p.medical_number + ')' : '');
                                qrResults.classList.add('d-none');
                            });
                        } else {
                            item.disabled = true;
                            item.style.cursor = 'not-allowed';
                        }
                        qrResults.appendChild(item);
                    });
                    qrResults.classList.remove('d-none');
                })
                .catch(() => qrResults.classList.add('d-none'));
            }, 220);
        });

        document.addEventListener('click', function(e) {
            if (!qrResults.contains(e.target) && e.target !== qrInput) {
                qrResults.classList.add('d-none');
            }
        });

        if (qrForm) {
            qrForm.addEventListener('submit', function(e) {
                if (!qrHidden.value) {
                    e.preventDefault();
                    alert('{{ __('يرجى اختيار المريض من قائمة البحث أولاً') }}');
                    qrInput.focus();
                }
            });
        }
    }

    // بحث وفلترة تاريخ فورية في جدول وصولات التقارير المدفوعة
    const paidReportSearch = document.getElementById('paidReportSearch');
    const paidReportFrom = document.getElementById('paidReportFrom');
    const paidReportTo = document.getElementById('paidReportTo');
    const paidReportResetBtn = document.getElementById('paidReportResetBtn');

    function filterPaidReports() {
        const term = (paidReportSearch?.value || '').toLowerCase().trim();
        const fromVal = paidReportFrom?.value || '';
        const toVal = paidReportTo?.value || '';
        let visible = 0;

        document.querySelectorAll('.paid-report-row').forEach(row => {
            const text = row.getAttribute('data-search-text') || '';
            const rowDate = row.getAttribute('data-paid-date') || '';
            const matchTerm = !term || text.includes(term);
            const matchFrom = !fromVal || (rowDate && rowDate >= fromVal);
            const matchTo = !toVal || (rowDate && rowDate <= toVal);
            const show = matchTerm && matchFrom && matchTo;
            row.style.display = show ? '' : 'none';
            if (show) visible++;
        });

        const cntEl = document.getElementById('paidReportVisibleCount');
        if (cntEl) cntEl.textContent = visible;

        const printBtn = document.getElementById('paidReportsPrintBtn');
        if (printBtn) {
            const params = new URLSearchParams();
            if (paidReportSearch?.value.trim()) params.set('q', paidReportSearch.value.trim());
            if (fromVal) params.set('from', fromVal);
            if (toVal) params.set('to', toVal);
            const baseHref = '{{ route('cashier.surgeries.reports-report') }}';
            const qs = params.toString();
            printBtn.href = qs ? (baseHref + '?' + qs) : baseHref;
        }
    }

    if (paidReportSearch) paidReportSearch.addEventListener('input', filterPaidReports);
    if (paidReportFrom) paidReportFrom.addEventListener('change', filterPaidReports);
    if (paidReportTo) paidReportTo.addEventListener('change', filterPaidReports);
    if (paidReportResetBtn) {
        paidReportResetBtn.addEventListener('click', function() {
            if (paidReportSearch) paidReportSearch.value = '';
            if (paidReportFrom) paidReportFrom.value = '';
            if (paidReportTo) paidReportTo.value = '';
            filterPaidReports();
        });
    }
});
</script>
@endsection
