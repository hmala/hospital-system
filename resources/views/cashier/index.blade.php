@extends('layouts.app')

@section('content')
<div class="container-fluid py-2 px-3" id="cashier-content">
    <!-- شريط علوي موحد: العنوان + البحث + التواريخ -->
    <div class="card border-0 shadow-sm rounded-3 mb-2 bg-white" style="border: 1px solid #e2e8f0 !important;">
        <div class="card-body py-2 px-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <!-- العنوان والتحديث -->
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                        <i class="fas fa-cash-register text-success"></i>
                        <span>{{ __('محطة الكاشير') }}</span>
                        <span class="badge bg-success rounded-pill" id="live-indicator" style="font-size: 0.7rem;">
                            <i class="fas fa-circle fa-xs"></i> {{ __("مباشر") }}
                        </span>
                    </h5>
                    <span class="text-muted small d-none d-md-inline" id="last-update">{{ __("آخر تحديث: الآن") }}</span>
                    <div class="d-inline-flex align-items-center gap-1 bg-light px-2 py-1 rounded-pill border small">
                        <i class="fas fa-stopwatch text-primary"></i>
                        <select id="refreshIntervalSelect" class="form-select form-select-sm border-0 bg-transparent py-0 ps-1 pe-4 fw-bold text-dark" style="font-size: 0.78rem; width: auto; cursor: pointer;">
                            <option value="15000">{{ __("15 ثانية") }}</option>
                            <option value="30000" selected>{{ __("30 ثانية") }}</option>
                            <option value="60000">{{ __("دقيقة واحدة") }}</option>
                            <option value="120000">{{ __("دقيقتين") }}</option>
                            <option value="0">{{ __("إيقاف التلقائي") }}</option>
                        </select>
                        <button type="button" id="manualRefreshBtn" class="btn btn-sm btn-outline-primary rounded-circle p-0 d-inline-flex align-items-center justify-content-center" style="width: 22px; height: 22px;" title="{{ __("تحديث فوري الآن") }}">
                            <i class="fas fa-sync-alt fa-xs" id="refreshIcon"></i>
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            {{ session('success') }}
            @if(session('payment_id'))
                <br>
                <div class="mt-2">
                    <a href="{{ route('cashier.receipt', session('payment_id')) }}" 
                       class="btn btn-sm btn-light me-2" 
                       target="_blank">
                        <i class="fas fa-eye me-1"></i>
                        {{ __('عرض الإيصال') }}
                    </a>
                    <a href="{{ route('cashier.receipt.print', session('payment_id')) }}" 
                       class="btn btn-sm btn-light" 
                       target="_blank">
                        <i class="fas fa-print me-1"></i>
                        {{ __('طباعة الإيصال') }}
                    </a>
                </div>
            @endif
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i>
            {{ session('warning') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- لوحة التحكم الرئيسية -->
    <div class="row mb-4">
        <div class="col-12">
            <!-- إحصائيات اليوم المضغوطة -->
            <div class="row g-2 mb-2">
                <div class="col-6 col-xl-3">
                    <div class="card border-0 rounded-3 shadow-sm h-100" style="border: 1px solid #d1fae5 !important;">
                        <div class="card-body py-2 px-3 d-flex align-items-center justify-content-between">
                            <div>
                                <small class="text-muted d-block">{{ __("المحصلة اليوم") }}</small>
                                <strong class="text-success fs-6">{{ number_format($todayStats['total_collected'], 0) }} <small class="fw-normal text-muted">IQD</small></strong>
                            </div>
                            <i class="fas fa-money-bill-wave text-success"></i>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="card border-0 rounded-3 shadow-sm h-100" style="border: 1px solid #cffafe !important;">
                        <div class="card-body py-2 px-3 d-flex align-items-center justify-content-between">
                            <div>
                                <small class="text-muted d-block">{{ __("أجور الأطباء") }}</small>
                                <strong class="text-info fs-6">{{ number_format($todayStats['doctor_fees'], 0) }} <small class="fw-normal text-muted">IQD</small></strong>
                            </div>
                            <i class="fas fa-user-md text-info"></i>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="card border-0 rounded-3 shadow-sm h-100" style="border: 1px solid #dbeafe !important;">
                        <div class="card-body py-2 px-3 d-flex align-items-center justify-content-between">
                            <div>
                                <small class="text-muted d-block">{{ __("ربح المستشفى") }}</small>
                                <strong class="text-primary fs-6">{{ number_format($todayStats['hospital_profit'], 0) }} <small class="fw-normal text-muted">IQD</small></strong>
                            </div>
                            <i class="fas fa-building text-primary"></i>
                        </div>
                    </div>
                </div>

                <div class="col-6 col-xl-3">
                    <div class="card border-0 rounded-3 shadow-sm h-100" style="border: 1px solid #fef3c7 !important;">
                        <div class="card-body py-2 px-3 d-flex align-items-center justify-content-between">
                            <div>
                                <small class="text-muted d-block">{{ __("المعاملات المعلقة") }}</small>
                                <strong class="text-warning fs-6">{{ $todayStats['pending_appointments_count'] + $todayStats['pending_requests_count'] + ($todayStats['pending_emergency_count'] ?? 0) }}</strong>
                                <small class="text-muted ms-1">({{ __('مواعيد:') }} {{ $todayStats['pending_appointments_count'] }} | {{ __('طلبات:') }} {{ $todayStats['pending_requests_count'] }})</small>
                            </div>
                            <i class="fas fa-clock text-warning"></i>
                        </div>
                    </div>
                </div>
            </div>

<!-- عرض المعاملات المعلقة: شجرة التواريخ يميناً + التبويبات يساراً -->
                    <div class="row g-3 align-items-start mb-4">
                        <div class="col-lg-3">
                            @include('cashier.surgeries.partials.date-tree', [
                                'treeRouteName' => 'cashier.index',
                                'treeTitle' => __('شجرة التواريخ والمعلقات'),
                                'allLabel' => __('جميع المعلقات'),
                                'allCount' => $totalAllGeneralPending ?? 0,
                            ])
                        </div>
                        <div class="col-lg-9">
                            @php
                                $canConsultation = auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin']) || auth()->user()->can('process consultation payments');
                                $canFullMedical = auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin']) || auth()->user()->can('process medical requests payments');
                                $canUltrasoundOnly = !$canFullMedical && auth()->user()->can('process ultrasound payments');
                                $canMedicalRequests = $canFullMedical || $canUltrasoundOnly;
                                $canEmergency = auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin']) || auth()->user()->can('process emergency payments');
                                $canPharmacy = auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin']) || auth()->user()->can('process pharmacy payments') || auth()->user()->can('view cashier pharmacy');

                                $appointmentsCount = ($canConsultation && isset($pendingAppointments)) ? $pendingAppointments->total() : 0;
                                $requestsCount = ($canMedicalRequests && isset($pendingMedicalRequests)) ? $pendingMedicalRequests->total() : 0;
                                $postponedCount = ($canMedicalRequests && isset($postponedMedicalRequests)) ? $postponedMedicalRequests->total() : ($postponedRequestsCount ?? 0);
                                $emergencyCount = ($canEmergency && isset($pendingEmergencyPayments)) ? $pendingEmergencyPayments->total() : 0;
                                $pharmacyCount = ($canPharmacy && isset($pendingPharmacySales)) ? (is_object($pendingPharmacySales) && method_exists($pendingPharmacySales, 'total') ? $pendingPharmacySales->total() : $pendingPharmacySales->count()) : ($pendingPharmacyCount ?? 0);
                                $otherCount = isset($pendingOtherPayments) ? $pendingOtherPayments->count() : 0;
                                $combinedCount = $appointmentsCount + $requestsCount + $emergencyCount + $pharmacyCount + $otherCount;
                            @endphp

                            @if(($postponedCount ?? 0) > 0)
                                <div class="alert alert-warning border-warning d-flex align-items-center justify-content-between p-3 mb-3 rounded-3 shadow-sm bg-warning bg-opacity-10">
                                    <div class="d-flex align-items-center">
                                        <div class="bg-warning text-dark rounded-circle p-2 me-3 shadow-xs d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                                            <i class="fas fa-clock fa-lg"></i>
                                        </div>
                                        <div>
                                            <strong class="text-dark d-block fs-6 mb-0">{{ __("تنبيه الكاشير: يوجد (:count) فحوصات مؤجلة بطلب المريض بانتظار تسديدها عند عودته!", ["count" => $postponedCount]) }}</strong>
                                            <span class="small text-muted">{{ __("يمكنك استعراض الفحوصات المؤجلة ومعرفة أسباب التأجيل وتسديدها فوراً بمجرد حضور المريض.") }}</span>
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-warning btn-sm fw-bold px-3 text-dark shadow-sm" onclick="document.getElementById('tab-postponed-btn').click();">
                                        <i class="fas fa-arrow-down me-1"></i> {{ __("فتح الفحوصات المؤجلة الآن") }}
                                    </button>
                                </div>
                            @endif

                            <div class="card border-0 shadow-sm">
                                <div class="card-header bg-white border-bottom p-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                                        <div>
                                            <h5 class="mb-1 text-dark fw-bold">
                                                <i class="fas fa-cash-register me-2 text-primary"></i>
                                                {{ __('المعاملات المعلقة بانتظار الدفع') }}
                                            </h5>
                                            <p class="text-muted small mb-0">{{ __("يمكنك استعراض كافة الطلبات معاً أو فرزها حسب التبويب المطلوب") }}</p>
                                        </div>
                                        
                                        <ul class="nav nav-pills bg-light p-2 rounded-3 border flex-wrap gap-1" id="pendingTabs" role="tablist">
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link active fw-bold px-3 py-1-5 rounded-pill" id="tab-all-btn" data-bs-toggle="pill" data-bs-target="#tab-all" type="button" role="tab">
                                                    <i class="fas fa-layer-group me-1"></i> {{ __("الكل") }}
                                                    <span class="badge bg-secondary ms-1 rounded-pill">{{ $combinedCount }}</span>
                                                </button>
                                            </li>
                                            @if($canConsultation)
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link fw-bold px-3 py-1-5 rounded-pill" id="tab-appointments-btn" data-bs-toggle="pill" data-bs-target="#tab-appointments" type="button" role="tab">
                                                    <i class="fas fa-calendar-check me-1 text-warning"></i> {{ __("كشفية الاستشارية") }}
                                                    <span class="badge bg-warning text-dark ms-1 rounded-pill">{{ $appointmentsCount }}</span>
                                                </button>
                                            </li>
                                            @endif
                                            @if($canMedicalRequests)
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link fw-bold px-3 py-1-5 rounded-pill" id="tab-requests-btn" data-bs-toggle="pill" data-bs-target="#tab-requests" type="button" role="tab">
                                                    @if($canUltrasoundOnly)
                                                        <i class="fas fa-wave-square me-1 text-primary"></i> {{ __("السونار الخارجي") }}
                                                    @else
                                                        <i class="fas fa-flask me-1 text-primary"></i> {{ __("التحاليل والأشعة") }}
                                                    @endif
                                                    <span class="badge bg-primary ms-1 rounded-pill">{{ $requestsCount }}</span>
                                                </button>
                                            </li>
                                            @endif
                                            @if($canEmergency)
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link fw-bold px-3 py-1-5 rounded-pill" id="tab-emergency-btn" data-bs-toggle="pill" data-bs-target="#tab-emergency" type="button" role="tab">
                                                    <i class="fas fa-ambulance me-1 text-danger"></i> {{ __("الطوارئ") }}
                                                    <span class="badge bg-danger ms-1 rounded-pill">{{ $emergencyCount }}</span>
                                                </button>
                                            </li>
                                            @endif
                                            @if($canPharmacy)
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link fw-bold px-3 py-1-5 rounded-pill" id="tab-pharmacy-btn" data-bs-toggle="pill" data-bs-target="#tab-pharmacy" type="button" role="tab">
                                                    <i class="fas fa-pills me-1 text-success"></i> {{ __("الصيدلية والعلاج") }}
                                                    <span class="badge bg-success ms-1 rounded-pill">{{ $pharmacyCount }}</span>
                                                </button>
                                            </li>
                                            @endif
                                            @if($canMedicalRequests)
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link fw-bold px-3 py-1-5 rounded-pill {{ ($postponedCount ?? 0) > 0 ? 'text-warning' : '' }}" id="tab-postponed-btn" data-bs-toggle="pill" data-bs-target="#tab-postponed" type="button" role="tab">
                                                    <i class="fas fa-clock me-1 text-warning"></i> {{ __("الفحوصات المؤجلة") }}
                                                    @if(($postponedCount ?? 0) > 0)
                                                        <span class="badge bg-warning text-dark ms-1 rounded-pill">{{ $postponedCount }}</span>
                                                    @else
                                                        <span class="badge bg-secondary ms-1 rounded-pill">0</span>
                                                    @endif
                                                </button>
                                            </li>
                                            @endif
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link fw-bold px-3 py-1-5 rounded-pill" id="tab-nicu-btn" data-bs-toggle="pill" data-bs-target="#tab-nicu" type="button" role="tab">
                                                    <i class="fas fa-baby me-1 text-primary"></i> {{ __("الخدج والحاضنات") }}
                                                    <span class="badge bg-primary ms-1 rounded-pill">{{ $pendingNicuCount ?? 0 }}</span>
                                                </button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link fw-bold px-3 py-1-5 rounded-pill" id="tab-ccu-btn" data-bs-toggle="pill" data-bs-target="#tab-ccu" type="button" role="tab">
                                                    <i class="fas fa-heartbeat me-1 text-danger"></i> {{ __("العناية المركزة (CCU)") }}
                                                    <span class="badge bg-danger ms-1 rounded-pill">{{ $pendingCcuCount ?? 0 }}</span>
                                                </button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link fw-bold px-3 py-1-5 rounded-pill" id="tab-misc-reports-btn" data-bs-toggle="pill" data-bs-target="#tab-misc-reports" type="button" role="tab">
                                                    <i class="fas fa-file-medical-alt me-1 text-info"></i> {{ __("المتفرقات والتقارير") }}
                                                    <span class="badge bg-info text-dark ms-1 rounded-pill">{{ $otherCount ?? 0 }}</span>
                                                </button>
                                            </li>
                                            <li class="nav-item ms-auto" role="presentation">
                                                <button class="nav-link fw-bold px-3 py-1-5 rounded-pill {{ ($pendingRefundCount ?? 0) > 0 ? 'text-danger border border-danger' : '' }}" id="tab-refunds-btn" data-bs-toggle="pill" data-bs-target="#tab-refunds" type="button" role="tab">
                                                    <i class="fas fa-undo-alt me-1 text-danger"></i> {{ __("مستحقات الاسترجاع") }}
                                                    @if(($pendingRefundCount ?? 0) > 0)
                                                        <span class="badge bg-danger ms-1 rounded-pill">{{ $pendingRefundCount }}</span>
                                                    @else
                                                        <span class="badge bg-secondary ms-1 rounded-pill">0</span>
                                                    @endif
                                                </button>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                                <div class="card-body p-0">
                                    <div class="tab-content" id="pendingTabsContent">

                                        <!-- تبويب الكل -->
                                        <div class="tab-pane fade show active" id="tab-all" role="tabpanel">
                                                <!-- شريط التصفية المالية السريعة (كاش / ضمان) + حقل البحث -->
                                                <div class="px-3 py-2 d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom bg-white">
                                                    <div class="d-flex align-items-center flex-wrap gap-2">
                                                        <span class="text-muted small fw-bold"><i class="fas fa-filter text-primary me-1"></i>{{ __("تصفية مالية:") }}</span>
                                                        <div class="btn-group btn-group-sm" role="group" id="financialFilterGroup">
                                                            <button type="button" class="btn btn-outline-secondary active py-1 px-3 fw-bold filter-finance-btn" data-filter="all">
                                                                <i class="fas fa-list me-1"></i> {{ __("الكل") }} ({{ $combinedCount }})
                                                            </button>
                                                            <button type="button" class="btn btn-outline-secondary py-1 px-3 fw-bold filter-finance-btn" data-filter="cash">
                                                                <i class="fas fa-money-bill-wave text-success me-1"></i> {{ __("نقدي / كاش") }}
                                                            </button>
                                                            <button type="button" class="btn btn-outline-secondary py-1 px-3 fw-bold filter-finance-btn" data-filter="insurance">
                                                                <i class="fas fa-shield-alt text-primary me-1"></i> {{ __("مشمول بالضمان") }}
                                                            </button>
                                                        </div>

                                                        @canany(['void payment receipt', 'view cashier reports'])
                                                            <a href="{{ route('cashier.payments.void.logs') }}" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold" title="{{ __("سجل تدقيق الوصولات الملغاة والمبطلة") }}">
                                                                <i class="fas fa-shield-alt me-1"></i>{{ __("تدقيق الملغيات") }}
                                                            </a>
                                                        @endcanany

                                                        <form method="GET" action="{{ route('cashier.index') }}" class="d-flex align-items-center" id="cashierSearchForm">
                                                            @if(request('scope'))
                                                                <input type="hidden" name="scope" value="{{ request('scope') }}">
                                                            @endif
                                                            @if(request('date'))
                                                                <input type="hidden" name="date" value="{{ request('date') }}">
                                                            @endif
                                                            @if(request('month'))
                                                                <input type="hidden" name="month" value="{{ request('month') }}">
                                                            @endif
                                                            @if(request('year'))
                                                                <input type="hidden" name="year" value="{{ request('year') }}">
                                                            @endif
                                                            <div class="input-group input-group-sm" style="width: 240px;">
                                                                <span class="input-group-text bg-light text-primary"><i class="fas fa-search"></i></span>
                                                                <input type="text" name="search" id="cashierSearchInput" class="form-control bg-light" placeholder="{{ __("بحث مريض، هاتف، وصل...") }}" value="{{ $search ?? '' }}" autocomplete="off">
                                                                @if(!empty($search))
                                                                    <a href="{{ route('cashier.index', request()->except(['search', 'appointments_page', 'requests_page', 'postponed_page', 'emergency_page', 'pharmacy_page'])) }}" class="btn btn-outline-secondary text-danger" title="{{ __('مسح البحث') }}"><i class="fas fa-times"></i></a>
                                                                @endif
                                                            </div>
                                                        </form>
                                                    </div>
                                                    <div class="small text-muted" id="financialFilterCountText">
                                                        {{ __('عرض كافة المعاملات المعلقة') }}
                                                    </div>
                                                </div>

                                            @if($combinedCount > 0)
                                                <div class="table-responsive">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>{{ __("رقم") }}</th>
                                                                <th>{{ __("النوع") }}</th>
                                                                <th>{{ __("المريض والتصنيف") }}</th>
                                                                <th>{{ __("التفاصيل والعيادة") }}</th>
                                                                <th class="text-end">{{ __("المبلغ") }}</th>
                                                                <th>{{ __("التاريخ والوقت") }}</th>
                                                                <th class="text-center">{{ __("الإجراء") }}</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            {{-- المواعيد --}}
                                                            @if($canConsultation)
                                                                @foreach($pendingAppointments ?? [] as $appointment)
                                                                    @php
                                                                        $patientName = optional(optional($appointment->patient)->user)->name ?? __('غير محدد');
                                                                        $patientId = optional($appointment->patient)->national_id ?? '---';
                                                                        $doctorName = optional(optional($appointment->doctor)->user)->name ?? __('غير محدد');
                                                                        $department = optional($appointment->department)->name ?? __('غير محدد');
                                                                        $insType = $appointment->insurance_type ?? optional($appointment->patient)->insurance_type ?? 'none';
                                                                        $baseFee = (float)($appointment->consultation_fee > 0 ? $appointment->consultation_fee : (optional($appointment->doctor)->consultation_fee ?? 0));
                                                                        $doctor = $appointment->doctor;
                                                                        $patient = $appointment->patient;
                                                                        $isIns = in_array($insType, ['hi', 'moi']);
                                                                        if ($isIns) {
                                                                            $approvedFee = ($insType === 'moi' && $doctor && $doctor->moi_price > 0) ? (float)$doctor->moi_price : (($insType === 'hi' && $doctor && $doctor->hi_price > 0) ? (float)$doctor->hi_price : $baseFee);
                                                                            $copayPct = ($insType === 'hi' && $patient) ? $patient->getCopayPercentageFor('consultation') : (float)($patient->copay_percentage ?? 15);
                                                                            $patientShare = round($approvedFee * ($copayPct / 100));
                                                                        } else {
                                                                            $approvedFee = $baseFee;
                                                                            $copayPct = 100;
                                                                            $patientShare = $baseFee;
                                                                        }
                                                                    @endphp
                                                                    <tr class="pending-all-row" data-financial-type="{{ $isIns ? 'insurance' : 'cash' }}">
                                                                        <td><strong>#{{ $appointment->id }}</strong></td>
                                                                        <td><span class="badge bg-warning"><i class="fas fa-calendar-check me-1"></i> {{ __("كشفية") }}</span></td>
                                                                        <td>
                                                                            <div class="fw-semibold">{{ $patientName }}
                                                                                @if($insType === 'moi')
                                                                                    <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                                @elseif($insType === 'hi')
                                                                                    <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                                @else
                                                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                                @endif
                                                                            </div>
                                                                            <small class="text-muted">{{ $patientId }}</small>
                                                                        </td>
                                                                        <td>
                                                                            <small class="text-muted">
                                                                                @if($doctorName !== __('غير محدد')) {{ __('د.') }} {{ $doctorName }}<br> @endif
                                                                                {{ $department }}
                                                                            </small>
                                                                        </td>
                                                                        <td class="text-end">
                                                                            @if($isIns)
                                                                                <div class="text-success fw-bold">{{ number_format($patientShare) }} {{ __('د.ع') }} <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-0 px-1" style="font-size:0.68rem;">{{ __("تحمل") }} {{ (float)$copayPct }}%</span></div>
                                                                                <small class="text-muted d-block" style="font-size:0.72rem;">{{ __("معتمد:") }} {{ number_format($approvedFee) }} {{ __('د.ع') }}</small>
                                                                            @else
                                                                                <span class="text-success fw-bold">{{ number_format($baseFee) }} {{ __('د.ع') }}</span>
                                                                            @endif
                                                                        </td>
                                                                        <td>
                                                                            <small>{{ $appointment->created_at->format('Y-m-d') }}</small><br>
                                                                            <small class="text-muted">{{ $appointment->created_at->format('H:i') }}</small>
                                                                        </td>
                                                                        <td class="text-center">
                                                                            <a href="{{ route('cashier.payment.form', $appointment->id) }}" class="btn btn-success btn-sm px-3 shadow-sm">
                                                                                <i class="fas fa-money-bill-wave me-1"></i> {{ __("تسديد") }}
                                                                            </a>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            @endif

                                                            {{-- الطلبات الطبية --}}
                                                            @if($canMedicalRequests)
                                                                @php $seenVisitsTabAll = []; @endphp
                                                                @foreach($pendingMedicalRequests ?? [] as $request)
                                                                    @if($request->visit_id && in_array($request->visit_id, $seenVisitsTabAll))
                                                                        @continue
                                                                    @endif
                                                                    @if($request->visit_id)
                                                                        @php $seenVisitsTabAll[] = $request->visit_id; @endphp
                                                                    @endif

                                                                    @php
                                                                        $siblingRequests = $request->visit_id 
                                                                            ? \App\Models\Request::where('visit_id', $request->visit_id)
                                                                                ->where('payment_status', 'pending')
                                                                                ->where('status', '!=', 'cancelled')
                                                                                ->get()
                                                                            : collect([$request]);
                                                                        if ($siblingRequests->isEmpty()) {
                                                                            $siblingRequests = collect([$request]);
                                                                        }

                                                                        $reqPatient = optional(optional($request->visit)->patient);
                                                                        $reqAppt = optional(optional($request->visit)->appointment);
                                                                        $docName = optional(optional(optional($request->visit)->doctor)->user)->name;

                                                                        $totalComputedApproved = 0;
                                                                        $totalComputedPatient = 0;
                                                                        $hasAnyComputedItems = false;
                                                                        $typesPresent = [];
                                                                        $detailsSummaries = [];
                                                                        $primaryInsType = 'none';
                                                                        $primaryCopayPct = 15;

                                                                        foreach ($siblingRequests as $subReq) {
                                                                            $subDetails = is_string($subReq->details) ? json_decode($subReq->details, true) : $subReq->details;
                                                                            $subIsDirect = empty($reqAppt->doctor_id) && (in_array(optional($subReq->visit)->visit_type, ['lab', 'radiology', 'external'], true) || (!empty($subDetails['direct_lab_visit']) || !empty($subDetails['direct_radiology_visit']) || !empty($subDetails['created_at_inquiry'])));
                                                                            $subInsType = $subIsDirect ? 'none' : ($subReq->insurance_type ?? optional($reqAppt)->insurance_type ?? optional($reqPatient)->insurance_type ?? 'none');
                                                                            $primaryInsType = $subInsType;
                                                                            $subIsIns = in_array($subInsType, ['hi', 'moi']);
                                                                            $subCopayPct = ($subInsType === 'hi' && $reqPatient) ? $reqPatient->getCopayPercentageFor($subReq->type) : (float)($reqPatient->copay_percentage ?? 15);
                                                                            $primaryCopayPct = $subCopayPct;

                                                                            if (!in_array($subReq->type, $typesPresent)) {
                                                                                $typesPresent[] = $subReq->type;
                                                                            }

                                                                            if ($subReq->type === 'lab') {
                                                                                $pkgId = $subDetails['package_id'] ?? null;
                                                                                $pkg = $pkgId ? \App\Models\Package::find($pkgId) : null;
                                                                                if ($pkg) {
                                                                                    $hasAnyComputedItems = true;
                                                                                    $pkgPrice = (float)$pkg->price;
                                                                                    $totalComputedApproved += $pkgPrice;
                                                                                    $totalComputedPatient += $pkgPrice;
                                                                                    $pkgTestIds = $pkg->labTests()->pluck('lab_tests.id')->toArray();
                                                                                    $allTestIds = $subDetails['lab_test_ids'] ?? [];
                                                                                    $extraTestIds = array_diff($allTestIds, $pkgTestIds);
                                                                                    foreach ($extraTestIds as $tId) {
                                                                                        $t = \App\Models\LabTest::find($tId);
                                                                                        if ($t) {
                                                                                            $p = $t->calculateInsurancePricing($subInsType, $subCopayPct);
                                                                                            $totalComputedApproved += $p['approved_price'];
                                                                                            $totalComputedPatient += $p['patient_share'];
                                                                                        }
                                                                                    }
                                                                                    $detailsSummaries[] = '<span class="text-primary fw-semibold"><i class="fas fa-box text-warning me-1"></i> ' . ($subDetails['package_name'] ?? $pkg->name) . '</span>';
                                                                                } else {
                                                                                    $testIds = $subDetails['lab_test_ids'] ?? [];
                                                                                    if (!empty($testIds)) {
                                                                                        $hasAnyComputedItems = true;
                                                                                        foreach ($testIds as $tId) {
                                                                                            $t = \App\Models\LabTest::find($tId);
                                                                                            if ($t) {
                                                                                                $p = $t->calculateInsurancePricing($subInsType, $subCopayPct);
                                                                                                $totalComputedApproved += $p['approved_price'];
                                                                                                $totalComputedPatient += $p['patient_share'];
                                                                                            }
                                                                                        }
                                                                                        $detailsSummaries[] = '<span class="text-primary"><i class="fas fa-vial me-1"></i> ' . count($testIds) . ' ' . __('تحليل') . '</span>';
                                                                                    } elseif (!empty($subDetails['tests'])) {
                                                                                        $hasAnyComputedItems = true;
                                                                                        foreach ($subDetails['tests'] as $tName) {
                                                                                            $t = \App\Models\LabTest::where('name', $tName)->orWhere('code', $tName)->first();
                                                                                            if ($t) {
                                                                                                $p = $t->calculateInsurancePricing($subInsType, $subCopayPct);
                                                                                                $totalComputedApproved += $p['approved_price'];
                                                                                                $totalComputedPatient += $p['patient_share'];
                                                                                            }
                                                                                        }
                                                                                        $detailsSummaries[] = '<span class="text-primary"><i class="fas fa-vial me-1"></i> ' . count($subDetails['tests']) . ' ' . __('تحليل') . '</span>';
                                                                                    } else {
                                                                                        $detailsSummaries[] = e($subReq->description ?? __('تحاليل مخبرية'));
                                                                                    }
                                                                                }
                                                                            } elseif ($subReq->type === 'radiology') {
                                                                                $typeIds = $subDetails['radiology_type_ids'] ?? $subDetails['radiology_types'] ?? $subDetails['radiology_type_id'] ?? $subDetails['ultrasound_type_id'] ?? [];
                                                                                if (!is_array($typeIds)) $typeIds = [$typeIds];
                                                                                if (!empty($typeIds)) {
                                                                                    $hasAnyComputedItems = true;
                                                                                    foreach ($typeIds as $rId) {
                                                                                        $r = \App\Models\RadiologyType::find($rId);
                                                                                        if ($r) {
                                                                                            $p = $r->calculateInsurancePricing($subInsType, $subCopayPct);
                                                                                            $totalComputedApproved += $p['approved_price'];
                                                                                            $totalComputedPatient += $p['patient_share'];
                                                                                        }
                                                                                    }
                                                                                    $detailsSummaries[] = '<span class="text-info"><i class="fas fa-camera me-1"></i> ' . count($typeIds) . ' ' . __('فحص أشعة') . '</span>';
                                                                                } else {
                                                                                    $detailsSummaries[] = e($subReq->description ?? __('فحص شعاعي'));
                                                                                }
                                                                            } else {
                                                                                if ($subReq->total_amount > 0) {
                                                                                    $totalComputedApproved += $subReq->total_amount;
                                                                                    $totalComputedPatient += $subReq->total_amount;
                                                                                }
                                                                                $detailsSummaries[] = e($subReq->description ?? $subReq->type);
                                                                            }
                                                                        }
                                                                        $isIns = in_array($primaryInsType, ['hi', 'moi']);
                                                                    @endphp
                                                                    <tr class="pending-all-row" data-financial-type="{{ $isIns ? 'insurance' : 'cash' }}">
                                                                        <td>
                                                                            <strong>#{{ $siblingRequests->pluck('id')->implode(', #') }}</strong>
                                                                        </td>
                                                                        <td>
                                                                            @foreach($typesPresent as $tp)
                                                                                @if($tp === 'lab')
                                                                                    <span class="badge bg-primary mb-1"><i class="fas fa-flask me-1"></i> {{ __("تحاليل") }}</span>
                                                                                @elseif($tp === 'radiology')
                                                                                    <span class="badge bg-info text-dark mb-1"><i class="fas fa-x-ray me-1"></i> {{ __("أشعة") }}</span>
                                                                                @elseif($tp === 'pharmacy')
                                                                                    <span class="badge bg-success mb-1"><i class="fas fa-pills me-1"></i> {{ __("صيدلية") }}</span>
                                                                                @else
                                                                                    <span class="badge bg-secondary mb-1">{{ $tp }}</span>
                                                                                @endif
                                                                            @endforeach
                                                                            @if($siblingRequests->count() > 1)
                                                                                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 d-block mt-1" style="font-size: 0.7rem;"><i class="fas fa-link me-1"></i> {{ __("طلب موحد") }} ({{ $siblingRequests->count() }})</span>
                                                                            @endif
                                                                        </td>
                                                                        <td>
                                                                            <div class="fw-semibold">{{ optional(optional($reqPatient)->user)->name ?? __('غير محدد') }}
                                                                                @if($primaryInsType === 'moi')
                                                                                    <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                                @elseif($primaryInsType === 'hi')
                                                                                    <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                                @else
                                                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                                @endif
                                                                            </div>
                                                                            <small class="text-muted">{{ optional($reqPatient)->national_id ?? __('غير محدد') }}</small>
                                                                        </td>
                                                                        <td>
                                                                            {!! implode(' <span class="text-muted mx-1">+</span> ', $detailsSummaries) !!}
                                                                            @if($docName) <br><small class="text-muted">{{ __('طلب:') }} {{ __('د.') }} {{ $docName }}</small> @endif
                                                                        </td>
                                                                        <td class="text-end">
                                                                            @if($isIns && $hasAnyComputedItems)
                                                                                <div class="text-success fw-bold">{{ number_format($totalComputedPatient) }} {{ __('د.ع') }} <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-0 px-1" style="font-size:0.68rem;">{{ __("تحمل") }} {{ (float)$primaryCopayPct }}%</span></div>
                                                                                <small class="text-muted d-block" style="font-size:0.72rem;">{{ __("معتمد:") }} {{ number_format($totalComputedApproved) }} {{ __('د.ع') }}</small>
                                                                            @else
                                                                                <span class="text-success fw-bold">{{ $hasAnyComputedItems ? number_format($totalComputedApproved) . ' ' . __('د.ع') : __('يحدد عند التسديد') }}</span>
                                                                            @endif
                                                                        </td>
                                                                        <td>
                                                                            <small>{{ $request->created_at->format('Y-m-d') }}</small><br>
                                                                            <small class="text-muted">{{ $request->created_at->format('H:i') }}</small>
                                                                        </td>
                                                                        <td class="text-center">
                                                                            <a href="{{ route('cashier.request.payment.form', $request->id) }}" class="btn btn-success btn-sm px-3 shadow-sm">
                                                                                <i class="fas fa-money-bill-wave me-1"></i> {{ $siblingRequests->count() > 1 ? __('تسديد شامل') . ' (' . $siblingRequests->count() . ')' : __('تسديد') }}
                                                                            </a>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            @endif

                                                            {{-- الطوارئ --}}
                                                            @if($canEmergency)
                                                                @foreach($pendingEmergencyPayments ?? [] as $payment)
                                                                    @php
                                                                        $em = $payment->emergency;
                                                                        $patientName = $em->patient ? (optional($em->patient->user)->name ?? __('غير محدد')) : ($em->emergencyPatient->name ?? __('غير محدد'));
                                                                        $patientId = $em->patient ? (optional($em->patient->user)->phone ?? '---') : ($em->emergencyPatient->phone ?? '---');
                                                                        $emServicesCount = $em->services->count();
                                                                        $emServicesTotalQty = (int) $em->services->sum(fn($s) => max(1, (int)($s->pivot->quantity ?? 1)));
                                                                        $emInsType = $payment->insurance_type ?? optional($em->patient)->insurance_type ?? 'none';
                                                                        $isEmIns = in_array($emInsType, ['hi', 'moi']);
                                                                    @endphp
                                                                    <tr class="pending-all-row" data-financial-type="{{ $isEmIns ? 'insurance' : 'cash' }}">
                                                                        <td><strong>#{{ $payment->id }}</strong></td>
                                                                        <td><span class="badge bg-danger"><i class="fas fa-ambulance me-1"></i> {{ __("طوارئ") }}</span></td>
                                                                        <td>
                                                                            <div class="fw-semibold">{{ $patientName }}
                                                                                @if($emInsType === 'moi')
                                                                                    <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                                @elseif($emInsType === 'hi')
                                                                                    <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                                @else
                                                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                                @endif
                                                                            </div>
                                                                            <small class="text-muted">{{ $patientId }}</small>
                                                                        </td>
                                                                        <td>
                                                                            <span class="badge bg-{{ $payment->emergency->priority_color }}">{{ $payment->emergency->priority_text }}</span>
                                                                            <small class="text-muted d-block mt-1">{{ __('خدمات:') }} {{ $emServicesTotalQty }}{{ $emServicesTotalQty != $emServicesCount ? ' (' . $emServicesCount . ' ' . __('أنواع') . ')' : '' }}</small>
                                                                        </td>
                                                                        <td class="text-end text-success fw-bold">{{ number_format($payment->amount, 2) }} IQD</td>
                                                                        <td>
                                                                            <small>{{ $payment->created_at->format('Y-m-d') }}</small><br>
                                                                            <small class="text-muted">{{ $payment->created_at->format('H:i') }}</small>
                                                                        </td>
                                                                        <td class="text-center">
                                                                            <a href="{{ route('cashier.emergency.payment.form', $payment->id) }}" class="btn btn-success btn-sm px-3 shadow-sm">
                                                                                <i class="fas fa-money-bill-wave me-1"></i> {{ __("تسديد") }}
                                                                            </a>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            @endif

                                                            {{-- طلبات التقارير والخدمات الإدارية --}}
                                                            @foreach($pendingOtherPayments ?? [] as $otherPay)
                                                                <tr class="pending-all-row" data-financial-type="cash">
                                                                    <td><strong>#{{ $otherPay->id }}</strong></td>
                                                                    <td><span class="badge bg-info text-dark"><i class="fas fa-file-medical-alt me-1"></i> {{ __("تقارير / إدارية") }}</span></td>
                                                                    <td>
                                                                        <div class="fw-semibold">{{ optional(optional($otherPay->patient)->user)->name ?? __('غير محدد') }}
                                                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                        </div>
                                                                        <small class="text-muted">{{ optional(optional($otherPay->patient)->user)->phone ?? '---' }}</small>
                                                                    </td>
                                                                    <td><span class="small fw-semibold text-dark">{{ $otherPay->description }}</span></td>
                                                                    <td class="text-end text-success fw-bold">{{ number_format($otherPay->amount, 2) }} IQD</td>
                                                                    <td>
                                                                        <small>{{ $otherPay->created_at->format('Y-m-d') }}</small><br>
                                                                        <small class="text-muted">{{ $otherPay->created_at->format('H:i') }}</small>
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <div class="d-inline-flex align-items-center gap-1">
                                                                            <a href="{{ route('cashier.other.payment.form', $otherPay->id) }}" class="btn btn-success btn-sm px-3 shadow-sm">
                                                                                <i class="fas fa-money-bill-wave me-1"></i> {{ __("تسديد") }}
                                                                            </a>
                                                                            <form method="POST" action="{{ route('cashier.other.payment.cancel', $otherPay->id) }}" onsubmit="return confirm('هل تريد إلغاء طلب الوصل هذا؟');">
                                                                                @csrf
                                                                                <button type="submit" class="btn btn-outline-danger btn-sm px-2">
                                                                                    <i class="fas fa-times"></i> {{ __("إلغاء") }}
                                                                                </button>
                                                                            </form>
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            @endforeach

                                                            {{-- فواتير الصيدلية --}}
                                                            @if($canPharmacy)
                                                                @foreach($pendingPharmacySales ?? [] as $sale)
                                                                    @php
                                                                        $pName = $sale->patient_name ?? optional(optional($sale->patient)->user)->name ?? __('مريض مباشر OTC');
                                                                        $pNatId = optional($sale->patient)->national_id ?? '---';
                                                                        $saleIns = $sale->insurance_type ?? 'none';
                                                                        $isIns = in_array($saleIns, ['health_insurance', 'interior_ministry', 'hi', 'moi']);
                                                                        $copay = (float)($sale->copay_percentage ?? 0);
                                                                        $pShare = (float)$sale->patient_share;
                                                                        $itemsCount = $sale->items->count();
                                                                    @endphp
                                                                    <tr class="pending-all-row" data-financial-type="{{ $isIns ? 'insurance' : 'cash' }}">
                                                                        <td><strong>{{ $sale->invoice_number }}</strong></td>
                                                                        <td><span class="badge bg-success"><i class="fas fa-pills me-1"></i> {{ $sale->sale_type === 'inpatient' ? __("صيدلية (رقود)") : __("صيدلية") }}</span></td>
                                                                        <td>
                                                                            <div class="fw-semibold">{{ $pName }}
                                                                                @if($sale->surgery && $sale->surgery->room)
                                                                                    <span class="badge bg-warning bg-opacity-10 text-dark border border-warning-subtle fs-8 ms-1"><i class="fas fa-bed me-1"></i>غرفة {{ $sale->surgery->room->room_number }}</span>
                                                                                @endif
                                                                                @if($saleIns === 'interior_ministry' || $saleIns === 'moi')
                                                                                    <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                                @elseif($saleIns === 'health_insurance' || $saleIns === 'hi')
                                                                                    <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                                @else
                                                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                                @endif
                                                                            </div>
                                                                            <small class="text-muted">{{ $pNatId }}</small>
                                                                        </td>
                                                                        <td>
                                                                            <span class="badge bg-light text-dark border">{{ $sale->sale_type === 'prescription' ? __('وصفة عيادة') : ($sale->sale_type === 'emergency' ? __('طوارئ') : __('مباشر OTC')) }}</span>
                                                                            <small class="text-muted d-block mt-1">{{ __('أصناف:') }} {{ $itemsCount }}</small>
                                                                        </td>
                                                                        <td class="text-end">
                                                                            @if($isIns)
                                                                                <div class="text-success fw-bold">{{ number_format($pShare) }} {{ __('د.ع') }} <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-0 px-1" style="font-size:0.68rem;">{{ __("تحمل") }} {{ $copay }}%</span></div>
                                                                                <small class="text-muted d-block" style="font-size:0.72rem;">{{ __("إجمالي:") }} {{ number_format($sale->total_amount) }} {{ __('د.ع') }}</small>
                                                                            @else
                                                                                <span class="text-success fw-bold">{{ number_format($pShare) }} {{ __('د.ع') }}</span>
                                                                            @endif
                                                                        </td>
                                                                        <td>
                                                                            <small>{{ $sale->created_at->format('Y-m-d') }}</small><br>
                                                                            <small class="text-muted">{{ $sale->created_at->format('H:i') }}</small>
                                                                        </td>
                                                                        <td class="text-center">
                                                                            <a href="{{ route('cashier.pharmacy.payment.form', $sale->id) }}" class="btn btn-success btn-sm px-3 shadow-sm">
                                                                                <i class="fas fa-money-bill-wave me-1"></i> {{ __("تسديد") }}
                                                                            </a>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            @endif


                                                        </tbody>
                                                    </table>
                                                </div>
                                                <div class="p-3 border-top bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                                                    <div class="small text-muted">
                                                        <i class="fas fa-info-circle text-primary me-1"></i>
                                                        {{ __('يعرض تبويب') }} <strong>{{ __('الكل') }}</strong> {{ __('أحدث المعاملات المجمعة. لتصفح كامل الصفحات المقسمة والمفهرسة، اختر التبويب المطلوب:') }}
                                                    </div>
                                                    <div class="d-flex gap-2">
                                                        @if($canConsultation)
                                                            <button type="button" class="btn btn-outline-warning btn-sm fw-bold px-2 py-1 text-dark" onclick="document.getElementById('tab-appointments-btn').click()">
                                                                <i class="fas fa-calendar-check me-1"></i> {{ __("كشفية الاستشارية") }} ({{ $appointmentsCount }})
                                                            </button>
                                                        @endif
                                                        @if($canMedicalRequests)
                                                            <button type="button" class="btn btn-outline-primary btn-sm fw-bold px-2 py-1" onclick="document.getElementById('tab-requests-btn').click()">
                                                                <i class="fas fa-flask me-1"></i> {{ __("التحاليل والأشعة") }} ({{ $requestsCount }})
                                                            </button>
                                                        @endif
                                                        @if($canEmergency)
                                                            <button type="button" class="btn btn-outline-danger btn-sm fw-bold px-2 py-1" onclick="document.getElementById('tab-emergency-btn').click()">
                                                                <i class="fas fa-ambulance me-1"></i> {{ __("الطوارئ") }} ({{ $emergencyCount }})
                                                            </button>
                                                        @endif
                                                        @if($canPharmacy)
                                                            <button type="button" class="btn btn-outline-success btn-sm fw-bold px-2 py-1" onclick="document.getElementById('tab-pharmacy-btn').click()">
                                                                <i class="fas fa-pills me-1"></i> {{ __("الصيدلية والعلاج") }} ({{ $pharmacyCount }})
                                                            </button>
                                                        @endif
                                                    </div>
                                                </div>
                                            @else
                                                <div class="text-center py-5">
                                                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                                    <p class="text-muted mb-0">{{ __('لا توجد معاملات معلقة حالياً') }}</p>
                                                </div>
                                            @endif
                                        </div>

                                        <!-- تبويب كشفية الاستشارية -->
                                        @if($canConsultation)
                                        <div class="tab-pane fade" id="tab-appointments" role="tabpanel">
                                            @if($appointmentsCount > 0)
                                                <div class="table-responsive">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>{{ __("رقم الموعد") }}</th>
                                                                <th>{{ __("المريض") }}</th>
                                                                <th>{{ __("الطبيب المعالج") }}</th>
                                                                <th>{{ __("العيادة / التخصص") }}</th>
                                                                <th class="text-end">{{ __("أجور الكشفية") }}</th>
                                                                <th>{{ __("تاريخ الحجز") }}</th>
                                                                <th class="text-center">{{ __("الإجراء") }}</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($pendingAppointments ?? [] as $appointment)
                                                                @php
                                                                    $patientName = optional(optional($appointment->patient)->user)->name ?? __('غير محدد');
                                                                    $patientId = optional($appointment->patient)->national_id ?? '---';
                                                                    $doctorName = optional(optional($appointment->doctor)->user)->name ?? __('غير محدد');
                                                                    $department = optional($appointment->department)->name ?? __('غير محدد');
                                                                    $insType = $appointment->insurance_type ?? optional($appointment->patient)->insurance_type ?? 'none';
                                                                    $baseFee = (float)($appointment->consultation_fee > 0 ? $appointment->consultation_fee : (optional($appointment->doctor)->consultation_fee ?? 0));
                                                                    $doctor = $appointment->doctor;
                                                                    $patient = $appointment->patient;
                                                                    $isIns = in_array($insType, ['hi', 'moi']);
                                                                    if ($isIns) {
                                                                        $approvedFee = ($insType === 'moi' && $doctor && $doctor->moi_price > 0) ? (float)$doctor->moi_price : (($insType === 'hi' && $doctor && $doctor->hi_price > 0) ? (float)$doctor->hi_price : $baseFee);
                                                                        $copayPct = ($insType === 'hi' && $patient) ? $patient->getCopayPercentageFor('consultation') : (float)($patient->copay_percentage ?? 15);
                                                                        $patientShare = round($approvedFee * ($copayPct / 100));
                                                                    } else {
                                                                        $approvedFee = $baseFee;
                                                                        $copayPct = 100;
                                                                        $patientShare = $baseFee;
                                                                    }
                                                                @endphp
                                                                <tr>
                                                                    <td><strong>#{{ $appointment->id }}</strong></td>
                                                                    <td>
                                                                        <div class="fw-semibold">{{ $patientName }}
                                                                            @if($insType === 'moi')
                                                                                <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                            @elseif($insType === 'hi')
                                                                                <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                            @else
                                                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                            @endif
                                                                        </div>
                                                                        <small class="text-muted">{{ $patientId }}</small>
                                                                    </td>
                                                                    <td>{{ __('د.') }} {{ $doctorName }}</td>
                                                                    <td>{{ $department }}</td>
                                                                    <td class="text-end">
                                                                        @if($isIns)
                                                                            <div class="text-success fw-bold">{{ number_format($patientShare) }} {{ __('د.ع') }} <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-0 px-1" style="font-size:0.68rem;">{{ __("تحمل") }} {{ (float)$copayPct }}%</span></div>
                                                                            <small class="text-muted d-block" style="font-size:0.72rem;">{{ __("معتمد:") }} {{ number_format($approvedFee) }} {{ __('د.ع') }}</small>
                                                                        @else
                                                                            <span class="text-success fw-bold">{{ number_format($baseFee) }} {{ __('د.ع') }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>{{ $appointment->created_at->format('Y-m-d H:i') }}</td>
                                                                    <td class="text-center">
                                                                        <a href="{{ route('cashier.payment.form', $appointment->id) }}" class="btn btn-success btn-sm px-3 shadow-sm">
                                                                            <i class="fas fa-money-bill-wave me-1"></i> {{ __('تسديد الكشفية') }}
                                                                        </a>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                                @if(isset($pendingAppointments) && $pendingAppointments->hasPages())
                                                    <div class="p-3 border-top bg-light d-flex justify-content-between align-items-center">
                                                        <span class="small text-muted">{{ __('عرض') }} {{ $pendingAppointments->firstItem() }} {{ __('إلى') }} {{ $pendingAppointments->lastItem() }} {{ __('من أصل') }} {{ $pendingAppointments->total() }} {{ __('موعد') }}</span>
                                                        {{ $pendingAppointments->links() }}
                                                    </div>
                                                @endif
                                            @else
                                                <div class="text-center py-5">
                                                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                                    <p class="text-muted mb-0">{{ __('لا توجد مواعيد استشارية معلقة بانتظار الدفع') }}</p>
                                                </div>
                                            @endif
                                        </div>
                                        @endif

                                        <!-- تبويب التحاليل والأشعة -->
                                        @if($canMedicalRequests)
                                        <div class="tab-pane fade" id="tab-requests" role="tabpanel">
                                            @if($requestsCount > 0)
                                                <div class="table-responsive">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>{{ __("رقم الطلب") }}</th>
                                                                <th>{{ __("القسم") }}</th>
                                                                <th>{{ __("المريض") }}</th>
                                                                <th>{{ __("تفاصيل الفحص / التحليل") }}</th>
                                                                <th>{{ __("الطبيب الطالب") }}</th>
                                                                <th class="text-end">{{ __("المبلغ المطلوب") }}</th>
                                                                <th>{{ __("التاريخ والوقت") }}</th>
                                                                <th class="text-center">{{ __("الإجراء") }}</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @php $seenVisitsTabRequests = []; @endphp
                                                            @foreach($pendingMedicalRequests ?? [] as $request)
                                                                @if($request->visit_id && in_array($request->visit_id, $seenVisitsTabRequests))
                                                                    @continue
                                                                @endif
                                                                @if($request->visit_id)
                                                                    @php $seenVisitsTabRequests[] = $request->visit_id; @endphp
                                                                @endif

                                                                @php
                                                                    $siblingRequests = $request->visit_id 
                                                                        ? \App\Models\Request::where('visit_id', $request->visit_id)
                                                                            ->where('payment_status', 'pending')
                                                                            ->where('status', '!=', 'cancelled')
                                                                            ->get()
                                                                        : collect([$request]);
                                                                    if ($siblingRequests->isEmpty()) {
                                                                        $siblingRequests = collect([$request]);
                                                                    }
                                                                    $details = is_string($request->details) ? json_decode($request->details, true) : $request->details;
                                                                    $reqPatient = optional(optional($request->visit)->patient);
                                                                    $reqAppt = optional(optional($request->visit)->appointment);
                                                                    $isDirectVisit = empty($reqAppt->doctor_id) && (in_array(optional($request->visit)->visit_type, ['lab', 'radiology', 'external'], true) || (!empty($details['direct_lab_visit']) || !empty($details['direct_radiology_visit']) || !empty($details['created_at_inquiry'])));
                                                                    
                                                                    if ($isDirectVisit) {
                                                                        $insType = 'none';
                                                                    } else {
                                                                        $insType = $request->insurance_type ?? optional($reqAppt)->insurance_type ?? optional($reqPatient)->insurance_type ?? 'none';
                                                                    }
                                                                    
                                                                    $docName = optional(optional(optional($request->visit)->doctor)->user)->name ?? '---';
                                                                    $isIns = in_array($insType, ['hi', 'moi']);
                                                                    
                                                                    $computedApproved = 0;
                                                                    $computedPatient = 0;
                                                                    $hasComputedItems = false;
                                                                    $copayPct = ($insType === 'hi' && $reqPatient) ? $reqPatient->getCopayPercentageFor($request->type) : (float)($reqPatient->copay_percentage ?? 15);

                                                                    if ($request->type === 'lab') {
                                                                        $packageId = $details['package_id'] ?? null;
                                                                        $pkg = $packageId ? \App\Models\Package::find($packageId) : null;

                                                                        if ($pkg) {
                                                                            $hasComputedItems = true;
                                                                            $pkgPrice = (float)$pkg->price;
                                                                            $computedApproved += $pkgPrice;
                                                                            $computedPatient += $pkgPrice;

                                                                            $pkgTestIds = $pkg->labTests()->pluck('lab_tests.id')->toArray();
                                                                            $allTestIds = $details['lab_test_ids'] ?? [];
                                                                            $extraTestIds = array_diff($allTestIds, $pkgTestIds);
                                                                            foreach ($extraTestIds as $tId) {
                                                                                $t = \App\Models\LabTest::find($tId);
                                                                                if ($t) {
                                                                                    $p = $t->calculateInsurancePricing($insType, $copayPct);
                                                                                    $computedApproved += $p['approved_price'];
                                                                                    $computedPatient += $p['patient_share'];
                                                                                }
                                                                            }
                                                                        } else {
                                                                            $testIds = $details['lab_test_ids'] ?? [];
                                                                            if (!empty($testIds)) {
                                                                                foreach ($testIds as $tId) {
                                                                                    $t = \App\Models\LabTest::find($tId);
                                                                                    if ($t) {
                                                                                        $hasComputedItems = true;
                                                                                        $p = $t->calculateInsurancePricing($insType, $copayPct);
                                                                                        $computedApproved += $p['approved_price'];
                                                                                        $computedPatient += $p['patient_share'];
                                                                                    }
                                                                                }
                                                                            } elseif (!empty($details['tests'])) {
                                                                                foreach ($details['tests'] as $tName) {
                                                                                    $t = \App\Models\LabTest::where('name', $tName)->orWhere('code', $tName)->first();
                                                                                    if ($t) {
                                                                                        $hasComputedItems = true;
                                                                                        $p = $t->calculateInsurancePricing($insType, $copayPct);
                                                                                        $computedApproved += $p['approved_price'];
                                                                                        $computedPatient += $p['patient_share'];
                                                                                    }
                                                                                }
                                                                            }
                                                                        }
                                                                    } elseif ($request->type === 'radiology') {
                                                                        $typeIds = $details['radiology_type_ids'] ?? $details['radiology_types'] ?? $details['radiology_type_id'] ?? $details['ultrasound_type_id'] ?? [];
                                                                        if (!is_array($typeIds)) $typeIds = [$typeIds];
                                                                        if (!empty($typeIds)) {
                                                                            foreach ($typeIds as $rId) {
                                                                                $r = \App\Models\RadiologyType::find($rId);
                                                                                if ($r) {
                                                                                    $hasComputedItems = true;
                                                                                    $p = $r->calculateInsurancePricing($insType, $copayPct);
                                                                                    $computedApproved += $p['approved_price'];
                                                                                    $computedPatient += $p['patient_share'];
                                                                                }
                                                                            }
                                                                        }
                                                                    }
                                                                @endphp
                                                                <tr>
                                                                    <td><strong>#{{ $siblingRequests->pluck('id')->implode(', #') }}</strong></td>
                                                                    <td>
                                                                        @if($siblingRequests->count() > 1)
                                                                            @foreach($siblingRequests->pluck('type')->unique() as $stp)
                                                                                @if($stp === 'lab')
                                                                                    <span class="badge bg-primary px-2 py-1 mb-1"><i class="fas fa-flask me-1"></i> {{ __("المختبر") }}</span>
                                                                                @elseif($stp === 'radiology')
                                                                                    <span class="badge bg-info text-dark px-2 py-1 mb-1"><i class="fas fa-x-ray me-1"></i> {{ __("الأشعة") }}</span>
                                                                                @else
                                                                                    <span class="badge bg-secondary px-2 py-1 mb-1">{{ $stp }}</span>
                                                                                @endif
                                                                            @endforeach
                                                                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 d-block mt-1" style="font-size: 0.7rem;"><i class="fas fa-link me-1"></i> {{ __("طلب موحد") }}</span>
                                                                        @else
                                                                            @if($request->type === 'lab')
                                                                                <span class="badge bg-primary px-2 py-1"><i class="fas fa-flask me-1"></i> {{ __("المختبر") }}</span>
                                                                            @elseif($request->type === 'radiology')
                                                                                <span class="badge bg-info text-dark px-2 py-1"><i class="fas fa-x-ray me-1"></i> {{ __("الأشعة") }}</span>
                                                                            @elseif($request->type === 'pharmacy')
                                                                                <span class="badge bg-success px-2 py-1"><i class="fas fa-pills me-1"></i> {{ __("الصيدلية") }}</span>
                                                                            @else
                                                                                <span class="badge bg-secondary px-2 py-1">{{ $request->type }}</span>
                                                                            @endif
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-semibold">{{ optional(optional($reqPatient)->user)->name ?? __('غير محدد') }}
                                                                            @if($insType === 'moi')
                                                                                <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                            @elseif($insType === 'hi')
                                                                                <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                            @else
                                                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                            @endif
                                                                        </div>
                                                                        <small class="text-muted">{{ optional($reqPatient)->national_id ?? __('غير محدد') }}</small>
                                                                    </td>
                                                                    <td>
                                                                        @if($request->type === 'lab')
                                                                            @if(!empty($details['package_id']))
                                                                                @php $pkgName = $details['package_name'] ?? optional(\App\Models\Package::find($details['package_id']))->name ?? __('باقة مختبر'); @endphp
                                                                                <div>
                                                                                    <span class="text-primary fw-bold"><i class="fas fa-box text-warning me-1"></i> {{ $pkgName }}</span>
                                                                                    <small class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 ms-1">{{ count($details['lab_test_ids'] ?? []) }} {{ __('تحليل مشمول') }}</small>
                                                                                </div>
                                                                            @elseif(isset($details['lab_test_ids']))
                                                                                <span class="text-dark fw-bold"><i class="fas fa-vial text-primary me-1"></i> {{ count($details['lab_test_ids']) }} {{ __('تحليل') }}</span>
                                                                            @else
                                                                                <span>{{ $request->description }}</span>
                                                                            @endif
                                                                        @elseif($request->type === 'radiology' && isset($details['radiology_type_ids']))
                                                                            <span class="text-dark fw-bold"><i class="fas fa-camera text-info me-1"></i> {{ count($details['radiology_type_ids']) }} {{ __('فحص أشعة') }}</span>
                                                                        @else
                                                                            <span>{{ $request->description }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>{{ __('د.') }} {{ $docName }}</td>
                                                                    <td class="text-end">
                                                                        @if($isIns && $hasComputedItems)
                                                                            <div class="text-success fw-bold">{{ number_format($computedPatient) }} {{ __('د.ع') }} <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-0 px-1" style="font-size:0.68rem;">{{ __("تحمل") }} {{ (float)$copayPct }}%</span></div>
                                                                            <small class="text-muted d-block" style="font-size:0.72rem;">{{ __("معتمد:") }} {{ number_format($computedApproved) }} {{ __('د.ع') }}</small>
                                                                        @elseif($isIns && $request->total_amount > 0)
                                                                            @php $pShare = round($request->total_amount * ($copayPct / 100)); @endphp
                                                                            <div class="text-success fw-bold">{{ number_format($pShare) }} {{ __('د.ع') }} <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-0 px-1" style="font-size:0.68rem;">{{ __("تحمل") }} {{ (float)$copayPct }}%</span></div>
                                                                            <small class="text-muted d-block" style="font-size:0.72rem;">{{ __("معتمد:") }} {{ number_format($request->total_amount) }} {{ __('د.ع') }}</small>
                                                                        @else
                                                                            <span class="text-success fw-bold">{{ $request->total_amount !== null ? number_format($request->total_amount) . ' ' . __('د.ع') : ($hasComputedItems ? number_format($computedApproved) . ' ' . __('د.ع') : __('يحدد عند التسديد')) }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>{{ $request->created_at->format('Y-m-d H:i') }}</td>
                                                                    <td class="text-center">
                                                                        <div class="d-flex align-items-center justify-content-center gap-1">
                                                                            <a href="{{ route('cashier.request.payment.form', $request->id) }}" class="btn btn-success btn-sm px-3 shadow-sm">
                                                                                <i class="fas fa-money-bill-wave me-1"></i> {{ $siblingRequests->count() > 1 ? __("تسديد شامل (:count)", ["count" => $siblingRequests->count()]) : __("تسديد الفحوصات") }}
                                                                            </a>
                                                                            <button type="button" 
                                                                                    class="btn btn-outline-danger btn-sm px-2 shadow-sm" 
                                                                                    title="{{ __('إلغاء الطلب') }}"
                                                                                    onclick="openCashierCancelReqModal({{ $request->id }}, '{{ addslashes($reqPatient->name ?? ($request->incubatorReservation?->baby_name ?? __('المريض'))) }}', '{{ addslashes($request->description) }}')">
                                                                                <i class="fas fa-times"></i>
                                                                            </button>
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                                @if(isset($pendingMedicalRequests) && $pendingMedicalRequests->hasPages())
                                                    <div class="p-3 border-top bg-light d-flex justify-content-between align-items-center">
                                                        <span class="small text-muted">{{ __('عرض') }} {{ $pendingMedicalRequests->firstItem() }} {{ __('إلى') }} {{ $pendingMedicalRequests->lastItem() }} {{ __('من أصل') }} {{ $pendingMedicalRequests->total() }} {{ __('طلب') }}</span>
                                                        {{ $pendingMedicalRequests->links() }}
                                                    </div>
                                                @endif
                                            @else
                                                <div class="text-center py-5">
                                                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                                    <p class="text-muted mb-0">{{ __('لا توجد طلبات فحوصات أو خدمات بانتظار الدفع') }}</p>
                                                </div>
                                            @endif
                                        </div>
                                        @endif

                                        <!-- تبويب الطوارئ -->
                                        @if($canEmergency)
                                        <div class="tab-pane fade" id="tab-emergency" role="tabpanel">
                                            @if($emergencyCount > 0)
                                                 <div class="table-responsive">
                                                     <table class="table table-hover align-middle mb-0">
                                                         <thead class="table-light">
                                                             <tr>
                                                                 <th>{{ __("رقم الإشعار") }}</th>
                                                                 <th>{{ __("المريض") }}</th>
                                                                 <th>{{ __("درجة الخطورة") }}</th>
                                                                 <th>{{ __("الخدمات") }}</th>
                                                                 <th class="text-end">{{ __("المبلغ المطلوب") }}</th>
                                                                 <th>{{ __("التاريخ والوقت") }}</th>
                                                                 <th class="text-center">{{ __("الإجراء") }}</th>
                                                             </tr>
                                                         </thead>
                                                         <tbody>
                                                             @foreach($pendingEmergencyPayments ?? [] as $payment)
                                                                 @php
                                                                     $em = $payment->emergency;
                                                                     $patientName = $em->patient ? (optional($em->patient->user)->name ?? __('غير محدد')) : ($em->emergencyPatient->name ?? __('غير محدد'));
                                                                     $patientId = $em->patient ? (optional($em->patient->user)->phone ?? '---') : ($em->emergencyPatient->phone ?? '---');
                                                                     $emInsType = $payment->insurance_type ?? optional($em->patient)->insurance_type ?? 'none';
                                                                 @endphp
                                                                 <tr>
                                                                     <td><strong>#{{ $payment->id }}</strong></td>
                                                                     <td>
                                                                         <div class="fw-semibold">{{ $patientName }}
                                                                             @if($emInsType === 'moi')
                                                                                 <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                             @elseif($emInsType === 'hi')
                                                                                 <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                             @else
                                                                                 <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                             @endif
                                                                         </div>
                                                                         <small class="text-muted">{{ $patientId }}</small>
                                                                     </td>
                                                                     <td>
                                                                         <span class="badge bg-{{ $payment->emergency->priority_color }} px-2 py-1">
                                                                             {{ $payment->emergency->priority_text }}
                                                                         </span>
                                                                     </td>
                                                                     <td>
                                                                         @php
                                                                            $emTotalQty = (int) $payment->emergency->services->sum(fn($s) => max(1, (int)($s->pivot->quantity ?? 1)));
                                                                            $emCount = $payment->emergency->services->count();
                                                                        @endphp
                                                                        <small class="text-muted">{{ __("عدد الخدمات:") }} <strong>{{ $emTotalQty }}</strong>{{ $emTotalQty != $emCount ? " ({$emCount} " . __("أنواع") . ")" : '' }}</small>
                                                                     </td>
                                                                     <td class="text-end text-success fw-bold">{{ number_format($payment->amount, 2) }} IQD</td>
                                                                     <td>{{ $payment->created_at->format('Y-m-d H:i') }}</td>
                                                                     <td class="text-center">
                                                                         <a href="{{ route('cashier.emergency.payment.form', $payment->id) }}" class="btn btn-success btn-sm px-3 shadow-sm">
                                                                             <i class="fas fa-money-bill-wave me-1"></i> {{ __('تسديد الطوارئ') }}
                                                                         </a>
                                                                     </td>
                                                                 </tr>
                                                             @endforeach
                                                         </tbody>
                                                     </table>
                                                 </div>
                                                 @if(isset($pendingEmergencyPayments) && $pendingEmergencyPayments->hasPages())
                                                     <div class="p-3 border-top bg-light d-flex justify-content-between align-items-center">
                                                         <span class="small text-muted">{{ __('عرض') }} {{ $pendingEmergencyPayments->firstItem() }} {{ __('إلى') }} {{ $pendingEmergencyPayments->lastItem() }} {{ __('من أصل') }} {{ $pendingEmergencyPayments->total() }} {{ __('حالة') }}</span>
                                                         {{ $pendingEmergencyPayments->links() }}
                                                     </div>
                                                 @endif
                                            @else
                                                <div class="text-center py-5">
                                                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                                    <p class="text-muted mb-0">{{ __('لا توجد خدمات طوارئ معلقة بانتظار الدفع') }}</p>
                                                </div>
                                            @endif
                                        </div>
                                        @endif

                                        <!-- تبويب الفحوصات والخدمات المؤجلة (Postponed Requests) -->
                                        @if($canMedicalRequests)
                                        <div class="tab-pane fade" id="tab-postponed" role="tabpanel">
                                            @if(($postponedCount ?? 0) > 0)
                                                <div class="table-responsive">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>{{ __("رقم الطلب") }}</th>
                                                                <th>{{ __("القسم") }}</th>
                                                                <th>{{ __("المريض") }}</th>
                                                                <th>{{ __("الفحوصات المؤجلة وسبب التأجيل") }}</th>
                                                                <th>{{ __("الطبيب الطالب") }}</th>
                                                                <th class="text-end">{{ __("المبلغ المطلوب") }}</th>
                                                                <th>{{ __("تاريخ ووقت التأجيل") }}</th>
                                                                <th class="text-center">{{ __("الإجراء") }}</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($postponedMedicalRequests ?? [] as $request)
                                                                @php
                                                                    $details = is_string($request->details) ? json_decode($request->details, true) : $request->details;
                                                                    $pName = optional(optional($request->visit)->patient)->user->name ?? __('غير محدد');
                                                                    $pPhone = optional(optional($request->visit)->patient)->user->phone ?? (optional(optional($request->visit)->patient)->national_id ?? '---');
                                                                    $docName = optional(optional(optional($request->visit)->doctor)->user)->name ?? '---';
                                                                    $pReqInsType = $request->insurance_type ?? optional(optional($request->visit)->patient)->insurance_type ?? 'none';
                                                                    
                                                                    // استخراج أسماء الفحوصات
                                                                    $testsList = [];
                                                                    if ($request->type === 'lab') {
                                                                        if (!empty($details['tests'])) {
                                                                            $testsList = $details['tests'];
                                                                        } elseif (!empty($details['lab_test_ids'])) {
                                                                            $testsList = \App\Models\LabTest::whereIn('id', $details['lab_test_ids'])->pluck('name')->toArray();
                                                                        }
                                                                    } elseif ($request->type === 'radiology') {
                                                                        if (!empty($details['radiology_type_names'])) {
                                                                            $testsList = $details['radiology_type_names'];
                                                                        } else {
                                                                            $typeIds = $details['radiology_type_ids'] ?? $details['radiology_types'] ?? $details['radiology_type_id'] ?? [];
                                                                            if (!is_array($typeIds)) $typeIds = [$typeIds];
                                                                            if (!empty($typeIds)) {
                                                                                $testsList = \App\Models\RadiologyType::whereIn('id', $typeIds)->pluck('name')->toArray();
                                                                            }
                                                                        }
                                                                    }
                                                                    
                                                                    $postponementReason = $details['postponement_reason'] ?? $details['custom_postponement_reason'] ?? $details['cancellation_reason'] ?? __('بطلب من المريض');
                                                                    $estAmount = (float)($request->total_amount > 0 ? $request->total_amount : 0);
                                                                @endphp
                                                                <tr>
                                                                    <td>
                                                                        <strong class="text-warning">#{{ $request->id }}</strong>
                                                                        <span class="badge bg-warning text-dark border border-warning ms-1" style="font-size: 0.7rem;">
                                                                            <i class="fas fa-clock me-1"></i> {{ __("مؤجل") }}
                                                                        </span>
                                                                    </td>
                                                                    <td>
                                                                        @if($request->type === 'lab')
                                                                            <span class="badge bg-primary text-white"><i class="fas fa-flask me-1"></i> {{ __("مختبر") }}</span>
                                                                        @elseif($request->type === 'radiology')
                                                                            <span class="badge bg-info text-dark"><i class="fas fa-x-ray me-1"></i> {{ __("أشعة / سونار") }}</span>
                                                                        @else
                                                                            <span class="badge bg-secondary text-white">{{ $request->type }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">{{ $pName }}
                                                                            @if($pReqInsType === 'moi')
                                                                                <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                            @elseif($pReqInsType === 'hi')
                                                                                <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                            @else
                                                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                            @endif
                                                                        </div>
                                                                        <small class="text-muted"><i class="fas fa-phone-alt fa-xs me-1"></i>{{ $pPhone }}</small>
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-semibold text-dark mb-1">
                                                                            @if(!empty($testsList))
                                                                                {{ implode('، ', $testsList) }}
                                                                            @else
                                                                                {{ $request->description ?: __('فحوصات طبية مؤجلة') }}
                                                                            @endif
                                                                        </div>
                                                                        <div class="d-inline-flex align-items-center gap-1 bg-warning bg-opacity-10 border border-warning border-opacity-25 px-2 py-0.5 rounded-pill text-dark small">
                                                                            <i class="fas fa-info-circle text-warning fa-xs"></i>
                                                                            <span class="small fw-semibold">{{ __("سبب التأجيل:") }} {{ $postponementReason }}</span>
                                                                        </div>
                                                                    </td>
                                                                    <td>
                                                                        <small class="text-muted">
                                                                            @if($docName !== '---') {{ __('د.') }} {{ $docName }}<br> @endif
                                                                            {{ optional(optional($request->visit)->department)->name ?? __('العيادة') }}
                                                                        </small>
                                                                    </td>
                                                                    <td class="text-end">
                                                                        @if($estAmount > 0)
                                                                            <span class="fw-bold text-dark">{{ number_format($estAmount, 0) }} {{ __('د.ع') }}</span>
                                                                        @else
                                                                            <span class="text-muted small">{{ __('حسب التسعيرة') }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <small class="text-dark fw-semibold">{{ $request->created_at->format('Y-m-d') }}</small><br>
                                                                        <small class="text-muted">{{ $request->created_at->format('H:i') }}</small>
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <a href="{{ route('cashier.request.payment.form', $request->id) }}" class="btn btn-warning btn-sm px-3 fw-bold text-dark shadow-sm">
                                                                            <i class="fas fa-money-bill-wave me-1"></i> {{ __('تسديد الآن') }}
                                                                        </a>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                                @if(isset($postponedMedicalRequests) && $postponedMedicalRequests->hasPages())
                                                    <div class="p-3 border-top bg-light d-flex justify-content-between align-items-center">
                                                        <span class="small text-muted">{{ __('عرض') }} {{ $postponedMedicalRequests->firstItem() }} {{ __('إلى') }} {{ $postponedMedicalRequests->lastItem() }} {{ __('من أصل') }} {{ $postponedMedicalRequests->total() }} {{ __('طلب مؤجل') }}</span>
                                                        {{ $postponedMedicalRequests->links() }}
                                                    </div>
                                                @endif
                                            @else
                                                <div class="text-center py-5">
                                                    <div class="bg-warning bg-opacity-10 rounded-circle d-inline-flex p-3 mb-3 text-warning">
                                                        <i class="fas fa-clock fa-3x"></i>
                                                    </div>
                                                    <h6 class="fw-bold text-dark mb-1">{{ __("لا توجد فحوصات أو خدمات مؤجلة حالياً") }}</h6>
                                                    <p class="text-muted mb-0 small">{{ __("جميع طلبات المرضى إما مسددة بالكامل أو قيد المتابعة النشطة.") }}</p>
                                                </div>
                                            @endif
                                        </div>
                                        @endif

                                        <!-- تبويب الصيدلية والعلاج -->
                                        @if($canPharmacy)
                                        <div class="tab-pane fade" id="tab-pharmacy" role="tabpanel">
                                            @if($pharmacyCount > 0)
                                                <div class="table-responsive">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>{{ __("رقم الفاتورة") }}</th>
                                                                <th>{{ __("النوع") }}</th>
                                                                <th>{{ __("المريض") }}</th>
                                                                <th>{{ __("الأدوية والخدمات") }}</th>
                                                                <th>{{ __("الطبيب / المصدر") }}</th>
                                                                <th class="text-end">{{ __("المبلغ المطلوب") }}</th>
                                                                <th>{{ __("التاريخ والوقت") }}</th>
                                                                <th class="text-center">{{ __("الإجراء") }}</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($pendingPharmacySales ?? [] as $sale)
                                                                @php
                                                                    $pName = $sale->patient_name ?? optional(optional($sale->patient)->user)->name ?? __('مريض مباشر OTC');
                                                                    $pNatId = optional($sale->patient)->national_id ?? '---';
                                                                    $saleIns = $sale->insurance_type ?? 'none';
                                                                    $isIns = in_array($saleIns, ['health_insurance', 'interior_ministry', 'hi', 'moi']);
                                                                    $copay = (float)($sale->copay_percentage ?? 0);
                                                                    $pShare = (float)$sale->patient_share;
                                                                    $itemsSummary = $sale->items->map(fn($it) => $it->item_type === 'medicine' ? ($it->medicine?->name ?? __('دواء')) : ($it->service?->name ?? __('خدمة')))->join('، ');
                                                                @endphp
                                                                <tr>
                                                                    <td><strong class="font-monospace text-primary">{{ $sale->invoice_number }}</strong></td>
                                                                    <td>
                                                                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1">
                                                                            <i class="fas fa-pills me-1"></i>
                                                                            {{ $sale->sale_type === 'inpatient' ? __('رقود') : ($sale->sale_type === 'prescription' ? __('وصفة عيادة') : ($sale->sale_type === 'emergency' ? __('طوارئ') : __('مباشر OTC'))) }}
                                                                        </span>
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-semibold">{{ $pName }}
                                                                            @if($saleIns === 'interior_ministry' || $saleIns === 'moi')
                                                                                <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                            @elseif($saleIns === 'health_insurance' || $saleIns === 'hi')
                                                                                <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                            @else
                                                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي") }}</span>
                                                                            @endif
                                                                        </div>
                                                                        <small class="text-muted">{{ $pNatId }}</small>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-light text-dark border px-2 py-1" title="{{ $itemsSummary }}">
                                                                            {{ $sale->items->count() }} {{ __('أصناف') }}
                                                                        </span>
                                                                        <small class="text-muted d-block text-truncate mt-1" style="max-width: 200px;">
                                                                            {{ $itemsSummary }}
                                                                        </small>
                                                                    </td>
                                                                    <td>
                                                                        @if($sale->prescription && $sale->prescription->doctor && $sale->prescription->doctor->user)
                                                                            <small class="text-muted">{{ __('د.') }} {{ $sale->prescription->doctor->user->name }}</small>
                                                                        @else
                                                                            <small class="text-muted">{{ __('صيدلية المستشفى') }}</small>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-end">
                                                                        @if($isIns)
                                                                            <div class="text-success fw-bold font-monospace">{{ number_format($pShare) }} {{ __('د.ع') }} <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-0 px-1" style="font-size:0.68rem;">{{ __("تحمل") }} {{ $copay }}%</span></div>
                                                                            <small class="text-muted d-block font-monospace" style="font-size:0.72rem;">{{ __("إجمالي:") }} {{ number_format($sale->total_amount) }} {{ __('د.ع') }}</small>
                                                                        @else
                                                                            <span class="text-success fw-bold font-monospace">{{ number_format($pShare) }} {{ __('د.ع') }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <small>{{ $sale->created_at->format('Y-m-d') }}</small><br>
                                                                        <small class="text-muted">{{ $sale->created_at->format('H:i') }}</small>
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <a href="{{ route('cashier.pharmacy.payment.form', $sale->id) }}" class="btn btn-success btn-sm px-3 shadow-sm">
                                                                            <i class="fas fa-money-bill-wave me-1"></i> {{ __("تسديد وقبض") }}
                                                                        </a>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                                @if(isset($pendingPharmacySales) && method_exists($pendingPharmacySales, 'hasPages') && $pendingPharmacySales->hasPages())
                                                    <div class="p-3 border-top bg-light d-flex justify-content-between align-items-center">
                                                        <span class="small text-muted">{{ __('عرض') }} {{ $pendingPharmacySales->firstItem() }} {{ __('إلى') }} {{ $pendingPharmacySales->lastItem() }} {{ __('من أصل') }} {{ $pendingPharmacySales->total() }} {{ __('فاتورة') }}</span>
                                                        {{ $pendingPharmacySales->links() }}
                                                    </div>
                                                @endif
                                            @else
                                                <div class="text-center py-5">
                                                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                                    <p class="text-muted mb-0">{{ __('لا توجد فواتير صيدلية معلقة بانتظار الدفع حالياً') }}</p>
                                                </div>
                                            @endif
                                        </div>
                                        @endif

                                        <!-- تبويب الخدج والحاضنات (NICU Consolidated Inpatient Folios) -->
                                        <div class="tab-pane fade" id="tab-nicu" role="tabpanel">
                                            @if(isset($nicuAccounts) && count($nicuAccounts) > 0)
                                                <div class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                    <div>
                                                        <strong class="text-dark"><i class="fas fa-baby text-primary me-1"></i> {{ __("الحسابات المالية الموحدة للحاضنات والخدج") }}</strong>
                                                        <span class="text-muted small d-block">{{ __("نظام القيد المالي الموحد: تُجمع تلقائياً كافة أجور الإقامة، الفحوصات المخبرية، والأشعة، مع احتساب المبالغ المسددة سابقاً والتسديد المباشر.") }}</span>
                                                    </div>
                                                    <span class="badge bg-primary fs-7 px-3 py-2">
                                                        <i class="fas fa-user-clock me-1"></i> {{ count($nicuAccounts) }} {{ __("حاضنة نشطة") }}
                                                    </span>
                                                </div>

                                                <div class="table-responsive">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>{{ __("# الحجز") }}</th>
                                                                <th>{{ __("الطفل / المسؤول") }}</th>
                                                                <th>{{ __("الحاضنة والباقة") }}</th>
                                                                <th>{{ __("تاريخ الدخول") }}</th>
                                                                <th class="text-end">{{ __("إجمالي الفاتورة") }}</th>
                                                                <th class="text-end">{{ __("المسدد سابقاً") }}</th>
                                                                <th class="text-end">{{ __("المتبقي / الفائض") }}</th>
                                                                <th class="text-center">{{ __("الإجراء المالي") }}</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($nicuAccounts as $acc)
                                                                @php
                                                                    $res = $acc['reservation'];
                                                                    $stay = $acc['stay_details'];
                                                                    $babyName = $res->baby_name ?: __('طفل') . ' ' . ($res->patient?->name ?? __('غير محدد'));
                                                                    $parentName = $res->patient?->name ?? __('غير محدد');
                                                                    $phone = $res->patient?->phone ?? '-';
                                                                    $isSettled = $acc['net_balance'] <= 0;
                                                                @endphp
                                                                <tr class="{{ $isSettled ? 'table-success bg-opacity-25' : '' }}">
                                                                    <td>
                                                                        <strong>#{{ $res->id }}</strong>
                                                                        <span class="badge bg-light text-dark border ms-1 font-monospace">{{ __('ملف:') }} #{{ $res->patient?->national_id ?: $res->patient_id }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">{{ $babyName }}</div>
                                                                        <small class="text-muted">{{ __('المسؤول:') }} {{ $parentName }} • {{ $phone }}</small>
                                                                        @if($res->status === 'discharged')
                                                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle d-inline-block mt-1" style="font-size: 0.68rem;">
                                                                                <i class="fas fa-exclamation-triangle me-1"></i> {{ __('خروج معلق مالياً') }}
                                                                            </span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle fw-bold">
                                                                            <i class="fas fa-baby me-1"></i> #{{ $res->incubator?->name ?? $res->incubator_id }}
                                                                        </span>
                                                                        <div class="small text-muted mt-1">{{ $res->nicuService?->name ?? __('باقة الخدج') }}</div>
                                                                    </td>
                                                                    <td>
                                                                        <span class="small font-monospace">{{ optional($res->admission_date)->format('Y-m-d') ?: optional($res->created_at)->format('Y-m-d') }}</span>
                                                                        <small class="text-muted d-block">({{ $stay['billable_days'] ?? 1 }} {{ __("يوم فندقي") }})</small>
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <strong class="text-dark">{{ number_format($acc['gross_total'], 0) }} {{ __('د.ع') }}</strong>
                                                                        @if(!empty($res->insurance_type) && $res->insurance_type !== 'none')
                                                                            <small class="text-info d-block" style="font-size:0.75rem;">({{ __('حصة المريض بعد الضمان') }})</small>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <strong class="text-success">{{ number_format($acc['total_paid'], 0) }} {{ __('د.ع') }}</strong>
                                                                        @if($acc['total_paid'] > 0)
                                                                            <small class="text-muted d-block" style="font-size:0.72rem;">({{ $res->payments->count() }} {{ __("دفعات") }})</small>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-end">
                                                                        @if($acc['excess_deposit'] > 0)
                                                                            <span class="badge bg-warning-subtle text-dark border border-warning px-2 py-1 fs-7">
                                                                                <i class="fas fa-hand-holding-usd text-warning me-1"></i> {{ __("فائض:") }} +{{ number_format($acc['excess_deposit'], 0) }} {{ __('د.ع') }}
                                                                            </span>
                                                                            <small class="text-primary d-block fw-bold" style="font-size:0.72rem;">{{ __('مستحق الصرف للمريض') }}</small>
                                                                        @elseif($isSettled)
                                                                            <span class="badge bg-success px-2 py-1 fs-7">
                                                                                <i class="fas fa-check-circle me-1"></i> {{ __('خالص (0 د.ع)') }}
                                                                            </span>
                                                                        @else
                                                                            <strong class="text-danger fs-6">{{ number_format($acc['net_balance'], 0) }} {{ __('د.ع') }}</strong>
                                                                            <small class="text-danger d-block" style="font-size:0.72rem;">{{ __('مستحق بالصندوق') }}</small>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <div class="btn-group btn-group-sm">
                                                                            @if($acc['excess_deposit'] > 0)
                                                                                <a href="{{ route('cashier.nicu.payment.form', $res->id) }}#refund_section" class="btn btn-warning text-dark fw-bold px-2 py-1 shadow-sm" title="{{ __("صرف واسترجاع فائض الرسوم للمريض") }}">
                                                                                    <i class="fas fa-undo-alt me-1 text-danger"></i> {{ __("إرجاع الفائض") }}
                                                                                </a>
                                                                            @endif
                                                                            <a href="{{ route('cashier.nicu.payment.form', $res->id) }}" class="btn btn-success fw-bold px-2 py-1 shadow-sm" title="{{ __("تسديد رسوم الحاضنة") }}">
                                                                                <i class="fas fa-file-invoice-dollar me-1"></i> {{ __("تسديد الرسوم") }}
                                                                            </a>
                                                                            <a href="{{ route('cashier.nicu.itemized-receipt.print', $res->id) }}" class="btn btn-outline-info px-2 py-1" target="_blank" title="{{ __("طباعة كشف حراري تفصيلي بالتحاليل والأشعة") }}">
                                                                                <i class="fas fa-receipt me-1"></i> {{ __("وصل تفصيلي") }}
                                                                            </a>
                                                                            <a href="{{ route('nicu.statement', $res) }}" class="btn btn-outline-primary px-2 py-1" target="_blank" title="{{ __("عرض كشف الحساب التراكمي") }}">
                                                                                <i class="fas fa-file-invoice-dollar me-1"></i> {{ __("كشف") }}
                                                                            </a>
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            @else
                                                <div class="text-center py-5">
                                                    <i class="fas fa-baby fa-3x text-muted opacity-50 mb-3"></i>
                                                    <p class="text-muted mb-0">{{ __('لا توجد حجوزات حاضنات نشطة حالياً في قسم الخدج') }}</p>
                                                </div>
                                            @endif
                                        </div>

                                        <!-- تبويب العناية المركزة للكبار (CCU Inpatient Folios) -->
                                        <div class="tab-pane fade" id="tab-ccu" role="tabpanel">
                                            @if(isset($ccuAccounts) && count($ccuAccounts) > 0)
                                                <div class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                    <div>
                                                        <strong class="text-danger"><i class="fas fa-heartbeat me-1"></i> {{ __("حسابات مرضى العناية المركزة للكبار (CCU / ICU)") }}</strong>
                                                    </div>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <a href="{{ route('cashier.ccu.statements') }}" class="btn btn-sm btn-outline-primary fw-bold">{{ __('كشوفات CCU') }}</a>
                                                        <span class="badge bg-danger fs-7 px-3 py-2">
                                                            <i class="fas fa-procedures me-1"></i> {{ count($ccuAccounts) }} {{ __("إضبارة نشطة") }}
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="table-responsive">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>{{ __("الإضبارة والمريض") }}</th>
                                                                <th>{{ __("السرير والباقة") }}</th>
                                                                <th>{{ __("الدخول والأيام") }}</th>
                                                                <th class="text-end">{{ __("مستحق على المريض") }}</th>
                                                                <th class="text-end">{{ __("المقبوض / الأمانات") }}</th>
                                                                <th class="text-end">{{ __("المتبقي / الفائض") }}</th>
                                                                <th class="text-center">{{ __("الإجراء") }}</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($ccuAccounts as $acc)
                                                                @php
                                                                    $adm = $acc['admission'];
                                                                    $stay = $acc['stay_details'];
                                                                    $isSettled = ($acc['net_balance'] <= 0 && $acc['excess_deposit'] <= 0);
                                                                @endphp
                                                                <tr>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">#{{ $adm->id }} — {{ $adm->patient?->user?->name ?? __('مريض') }}</div>
                                                                        <small class="text-muted">{{ $adm->patient?->user?->phone ?? '-' }}</small>
                                                                        @if($adm->status === 'discharged')
                                                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1" style="font-size: 0.68rem;">{{ __('خروج معلق مالياً') }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle fw-bold">
                                                                            <i class="fas fa-bed me-1"></i> {{ $adm->bed?->bed_number ?? '#'.$adm->icu_bed_id }}
                                                                        </span>
                                                                        <div class="small text-muted mt-1">{{ $stay['active_service']?->name ?? __('تلقائي') }}</div>
                                                                    </td>
                                                                    <td>
                                                                        <span class="small font-monospace">{{ optional($adm->admission_date)->format('Y-m-d') }}</span>
                                                                        <small class="text-muted d-block">({{ $stay['days_count'] ?? 1 }} {{ __('يوم') }})</small>
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <strong class="text-dark font-monospace">{{ number_format($acc['gross_total'], 0) }} {{ __('د.ع') }}</strong>
                                                                        @if($stay['is_insured'])
                                                                            <small class="text-info d-block" style="font-size:0.72rem;">{{ __('بعد حصة الضمان') }} ({{ number_format($stay['insurance_grand_total']) }})</small>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <strong class="text-success font-monospace">{{ number_format($acc['total_paid'], 0) }} {{ __('د.ع') }}</strong>
                                                                    </td>
                                                                    <td class="text-end">
                                                                        @if($acc['excess_deposit'] > 0)
                                                                            <span class="badge bg-warning-subtle text-dark border border-warning px-2 py-1">
                                                                                {{ __('فائض:') }} +{{ number_format($acc['excess_deposit'], 0) }} {{ __('د.ع') }}
                                                                            </span>
                                                                        @elseif($isSettled)
                                                                            <span class="badge bg-success px-2 py-1">{{ __('خالص (0 د.ع)') }}</span>
                                                                        @else
                                                                            <strong class="text-danger fs-6 font-monospace">{{ number_format($acc['net_balance'], 0) }} {{ __('د.ع') }}</strong>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <div class="btn-group btn-group-sm">
                                                                            <a href="{{ route('cashier.ccu.payment.form', $adm->id) }}" class="btn btn-success fw-bold px-2 py-1 shadow-sm">
                                                                                <i class="fas fa-file-invoice-dollar me-1"></i> {{ __("تسديد الرسوم") }}
                                                                            </a>
                                                                            <a href="{{ route('cashier.ccu.itemized-receipt.print', $adm->id) }}" class="btn btn-outline-info px-2 py-1" target="_blank">
                                                                                <i class="fas fa-receipt me-1"></i> {{ __("وصل تفصيلي") }}
                                                                            </a>
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            @else
                                                <div class="text-center py-5">
                                                    <i class="fas fa-heartbeat fa-3x text-muted opacity-50 mb-3"></i>
                                                    <p class="text-muted mb-0">{{ __('لا توجد حالات عناية مركزة للكبار نشطة أو معلقة مالياً حالياً.') }}</p>
                                                </div>
                                            @endif
                                        </div>



                                        <!-- تبويب المتفرقات والتقارير (إصدار وقبض وصولات التقارير الطبية من الأرضي إلى الإحصاء بالسرداب) -->
                                        <div class="tab-pane fade" id="tab-misc-reports" role="tabpanel">
                                            @if(isset($reportExtraServices) && $reportExtraServices->isNotEmpty())
                                                @php
                                                    $defaultMiscReportService = $reportExtraServices->first(fn ($srv) => str_contains($srv->name, 'تقرير')) ?? $reportExtraServices->first();
                                                @endphp
                                                <div class="p-3 border-bottom bg-light">
                                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                                        <span class="fw-bold text-primary small">
                                                            <i class="fas fa-bolt me-1"></i> {{ __('قبض وإصدار وصل تقرير مباشر (كاشير الأرضي ← إحصاء السرداب)') }}
                                                        </span>
                                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill small">
                                                            {{ __('يُفعّل الطباعة فوراً في الإحصاء بدون إعادة المريض للكاشير') }}
                                                        </span>
                                                    </div>
                                                    <form method="POST" action="{{ route('cashier.other.payment.quick-store') }}" class="row g-2 align-items-end" id="cashierMainQuickReportForm">
                                                        @csrf
                                                        <input type="hidden" name="patient_id" id="cm_quick_report_patient_id" required>
                                                        <div class="col-md-4 position-relative">
                                                            <label class="form-label small fw-bold text-muted mb-1">{{ __('المريض (بحث بالاسم / الرقم / الهاتف)') }}</label>
                                                            <input type="text" id="cm_quick_report_patient_search" class="form-control form-control-sm" placeholder="{{ __('اكتب اسم المريض أو رقمه...') }}" autocomplete="off" required>
                                                            <div id="cm_quick_report_patient_results" class="list-group position-absolute w-100 shadow-sm d-none" style="z-index: 1055; max-height: 220px; overflow-y: auto;"></div>
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label small fw-bold text-muted mb-1">{{ __('نوع التقرير') }}</label>
                                                            <select name="report_type" id="cm_quick_report_type" class="form-select form-select-sm">
                                                                <option value="outpatient_emergency" selected>{{ __('استشارية وطوارئ') }}</option>
                                                                <option value="medical_certificate">{{ __('دخول وخروج (عمليات)') }}</option>
                                                                <option value="patient_account">{{ __('قائمة حساب المرضى') }}</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-2">
                                                            <label class="form-label small fw-bold text-muted mb-1">{{ __('خدمة المتفرقات') }}</label>
                                                            <select name="extra_service_id" id="cm_quick_report_service" class="form-select form-select-sm">
                                                                @foreach($reportExtraServices as $srv)
                                                                    <option value="{{ $srv->id }}" data-price="{{ (float) $srv->default_price }}" {{ $srv->id === $defaultMiscReportService->id ? 'selected' : '' }}>
                                                                        {{ $srv->name }} ({{ number_format($srv->default_price, 0) }})
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="col-md-1">
                                                            <label class="form-label small fw-bold text-muted mb-1">{{ __('المبلغ') }}</label>
                                                            <input type="number" name="custom_amount" id="cm_quick_report_amount" class="form-control form-control-sm" min="0" step="250" value="{{ (float) $defaultMiscReportService->default_price }}">
                                                        </div>
                                                        <div class="col-md-1">
                                                            <label class="form-label small fw-bold text-muted mb-1">{{ __('الدفع') }}</label>
                                                            <select name="payment_method" class="form-select form-select-sm">
                                                                <option value="cash">{{ __('كاش') }}</option>
                                                                <option value="card">{{ __('بطاقة') }}</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-2">
                                                            <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold">
                                                                <i class="fas fa-receipt me-1"></i> {{ __('قبض وإصدار') }}
                                                            </button>
                                                        </div>
                                                    </form>
                                                </div>
                                            @endif

                                            @if(isset($pendingOtherPayments) && $pendingOtherPayments->isNotEmpty())
                                                <div class="table-responsive border-bottom">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light small">
                                                            <tr>
                                                                <th>#</th>
                                                                <th>{{ __('المريض') }}</th>
                                                                <th>{{ __('البيان / التقرير المطلوب') }}</th>
                                                                <th class="text-end">{{ __('المبلغ') }}</th>
                                                                <th>{{ __('تاريخ الطلب') }}</th>
                                                                <th class="text-center">{{ __('الإجراء') }}</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($pendingOtherPayments as $otherPay)
                                                                <tr>
                                                                    <td><strong>#{{ $otherPay->id }}</strong></td>
                                                                    <td class="fw-bold">{{ optional(optional($otherPay->patient)->user)->name ?? __('غير محدد') }}</td>
                                                                    <td class="small">{{ $otherPay->description }}</td>
                                                                    <td class="text-end fw-bold text-success">{{ number_format($otherPay->amount, 0) }} IQD</td>
                                                                    <td class="small font-monospace">{{ $otherPay->created_at->format('Y-m-d H:i') }}</td>
                                                                    <td class="text-center">
                                                                        <div class="d-inline-flex gap-1">
                                                                            <a href="{{ route('cashier.other.payment.form', $otherPay->id) }}" class="btn btn-success btn-sm px-3">
                                                                                <i class="fas fa-money-bill-wave me-1"></i> {{ __('تسديد') }}
                                                                            </a>
                                                                            <form method="POST" action="{{ route('cashier.other.payment.cancel', $otherPay->id) }}" onsubmit="return confirm('هل تريد إلغاء طلب الوصل هذا؟');">
                                                                                @csrf
                                                                                <button type="submit" class="btn btn-outline-danger btn-sm px-2">
                                                                                    <i class="fas fa-times"></i>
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
                                                <div class="text-center py-3 text-muted small border-bottom">
                                                    {{ __('لا توجد طلبات متفرقات أو تقارير معلقة حالياً.') }}
                                                </div>
                                            @endif

                                            @if(isset($paidOtherReportPayments) && $paidOtherReportPayments->isNotEmpty())
                                                <div class="p-3 bg-white">
                                                    <div class="fw-bold small text-success mb-2">
                                                        <i class="fas fa-check-circle me-1"></i> {{ __('أحدث وصولات التقارير المدفوعة (المتفرقات)') }}
                                                    </div>
                                                    <div class="table-responsive">
                                                        <table class="table table-sm table-hover align-middle mb-0">
                                                            <thead class="table-light small">
                                                                <tr>
                                                                    <th>{{ __('رقم الوصل') }}</th>
                                                                    <th>{{ __('المريض') }}</th>
                                                                    <th>{{ __('البيان') }}</th>
                                                                    <th class="text-end">{{ __('المبلغ') }}</th>
                                                                    <th>{{ __('التاريخ') }}</th>
                                                                    <th class="text-center">{{ __('الوصل') }}</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                @foreach($paidOtherReportPayments as $pRep)
                                                                    <tr class="small">
                                                                        <td class="font-monospace fw-bold">#{{ $pRep->receipt_number }}</td>
                                                                        <td class="fw-bold">{{ optional(optional($pRep->patient)->user)->name ?? __('غير محدد') }}</td>
                                                                        <td>{{ $pRep->description }}</td>
                                                                        <td class="text-end fw-bold text-success">{{ number_format($pRep->amount, 0) }}</td>
                                                                        <td class="font-monospace">{{ optional($pRep->paid_at)->format('Y-m-d H:i') }}</td>
                                                                        <td class="text-center">
                                                                            <a href="{{ route('cashier.receipt.print', $pRep->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2">
                                                                                <i class="fas fa-print"></i>
                                                                            </a>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>

                                        <!-- تبويب مستحقات الاسترجاع (Refunds) -->
                                        <div class="tab-pane fade" id="tab-refunds" role="tabpanel">
                                            @php
                                                $hasAnyRefunds = (isset($pendingRefundRequests) && $pendingRefundRequests->count() > 0) 
                                                               || (isset($pendingPartialLabRefunds) && $pendingPartialLabRefunds->count() > 0)
                                                               || (isset($pendingEmergencyRefunds) && $pendingEmergencyRefunds->count() > 0)
                                                               || (isset($pendingEmergencyRadRefunds) && $pendingEmergencyRadRefunds->count() > 0)
                                                               || (isset($pendingEmergencyLabRefunds) && $pendingEmergencyLabRefunds->count() > 0)
                                                               || (isset($nicuRefundAccounts) && count($nicuRefundAccounts) > 0)
                                                               || (isset($ccuRefundAccounts) && count($ccuRefundAccounts) > 0);
                                            @endphp
                                            @if($hasAnyRefunds)
                                                <div class="table-responsive">
                                                    <table class="table table-hover align-middle mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>{{ __("رقم الطلب / الحالة") }}</th>
                                                                <th>{{ __("القسم / الخدمة") }}</th>
                                                                <th>{{ __("المريض") }}</th>
                                                                <th>{{ __("الوصل الأصلي") }}</th>
                                                                <th>{{ __("سبب وتاريخ الإلغاء") }}</th>
                                                                <th class="text-end">{{ __("المبلغ المستحق إرجاعه") }}</th>
                                                                <th class="text-center">{{ __("الإجراء") }}</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            {{-- استرجاع طلبات الفحوصات الطبية (مختبر / أشعة) --}}
                                                            @foreach($pendingRefundRequests ?? [] as $req)
                                                                @php
                                                                    $details = is_string($req->details) ? json_decode($req->details, true) : $req->details;
                                                                    $pName = $req->visit?->patient?->user?->name ?? $req->payments->first()?->patient?->user?->name ?? __('غير محدد');
                                                                    $pPhone = $req->visit?->patient?->user?->phone ?? $req->payments->first()?->patient?->user?->phone ?? ($req->visit?->patient?->national_id ?? '---');
                                                                    $paidAmount = (float)($details['paid_amount'] ?? $req->payments()->where('amount', '>', 0)->sum('amount'));
                                                                    $alreadyRefunded = abs((float)$req->payments()->where('amount', '<', 0)->sum('amount'));
                                                                    $netRefund = max(0, $paidAmount - $alreadyRefunded);
                                                                    $receiptNo = $details['paid_receipt_number'] ?? optional($req->payments()->where('amount', '>', 0)->latest()->first())->receipt_number;
                                                                    $cancelledAt = $details['cancelled_at'] ?? $req->updated_at->format('Y-m-d H:i');
                                                                    $cancelledBy = $details['cancelled_by_name'] ?? __('موظف القسم');
                                                                    $cancelReason = $details['cancel_reason'] ?? __('بطلب من المريض');
                                                                    $rInsType = $req->insurance_type ?? optional($req->visit?->patient)->insurance_type ?? 'none';
                                                                @endphp
                                                                <tr>
                                                                    <td>
                                                                        <strong class="text-danger">{{ __('طلب') }} #{{ $req->id }}</strong>
                                                                        <span class="badge bg-danger-subtle text-danger border border-danger border-opacity-25 ms-1">{{ __('ملغي بعد الدفع') }}</span>
                                                                    </td>
                                                                    <td>
                                                                        @if($req->type === 'lab')
                                                                            <span class="badge bg-primary text-white"><i class="fas fa-flask me-1"></i> {{ __("مختبر") }}</span>
                                                                            @if(!empty($details['package_name']))
                                                                                <div class="small fw-semibold text-dark mt-1">{{ __('باقة:') }} {{ $details['package_name'] }}</div>
                                                                            @endif
                                                                        @else
                                                                            <span class="badge bg-info text-dark"><i class="fas fa-x-ray me-1"></i> {{ __('أشعة / تصوير') }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">{{ $pName }}
                                                                            @if($rInsType === 'moi')
                                                                                <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                            @elseif($rInsType === 'hi')
                                                                                <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                            @else
                                                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                            @endif
                                                                        </div>
                                                                        <small class="text-muted">{{ $pPhone }}</small>
                                                                    </td>
                                                                    <td>
                                                                        @if($receiptNo)
                                                                            <span class="badge bg-secondary font-monospace">#{{ $receiptNo }}</span>
                                                                        @else
                                                                            <span class="text-muted small">{{ __('مسدد مسبقاً') }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <div class="small text-danger fw-semibold"><i class="fas fa-ban me-1"></i> {{ $cancelReason }}</div>
                                                                        <small class="text-muted">{{ __("بواسطة:") }} {{ $cancelledBy }} ({{ $cancelledAt }})</small>
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <span class="fs-6 fw-bold text-danger">{{ number_format($netRefund, 0) }} {{ __('د.ع') }}</span>
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <button type="button" 
                                                                                class="btn btn-danger btn-sm px-3 fw-bold shadow-sm btn-open-refund"
                                                                                data-id="{{ $req->id }}"
                                                                                data-patient="{{ $pName }}"
                                                                                data-receipt="{{ $receiptNo ?? '---' }}"
                                                                                data-amount="{{ $netRefund }}"
                                                                                data-service="{{ $req->type === 'lab' ? __('تحاليل المختبر') : __('الأشعة والتصوير') }}"
                                                                                data-action="{{ route('cashier.request.refund.process', $req->id) }}">
                                                                            <i class="fas fa-undo-alt me-1"></i> {{ __("صرف استرجاع (Refund)") }}
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            @endforeach

                                                            {{-- استرجاع جزئي لتحاليل مفردة ملغاة بعد الدفع --}}
                                                            @foreach($pendingPartialLabRefunds ?? [] as $partial)
                                                                @php
                                                                    $pReq = $partial['request'];
                                                                    $pItem = $partial['item'];
                                                                    $pName = $pReq->visit?->patient?->user?->name ?? $pReq->payments->first()?->patient?->user?->name ?? __('غير محدد');
                                                                    $pPhone = $pReq->visit?->patient?->user?->phone ?? $pReq->payments->first()?->patient?->user?->phone ?? ($pReq->visit?->patient?->national_id ?? '---');
                                                                    $patientRefundAmt = (float) ($pItem['patient_refund'] ?? 0);
                                                                    $insRefundAmt = (float) ($pItem['insurance_refund'] ?? 0);
                                                                    $pInsType = $pItem['insurance_type'] ?? ($pReq->insurance_type ?? 'none');
                                                                    $pReceiptNo = $pItem['original_receipt_number'] ?? '---';
                                                                @endphp
                                                                <tr>
                                                                    <td>
                                                                        <strong class="text-danger">{{ __('طلب') }} #{{ $pReq->id }}</strong>
                                                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1">{{ __('إلغاء تحليل مفرد') }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-primary text-white"><i class="fas fa-vial me-1"></i> {{ __('تحليل:') }} {{ $pItem['name'] ?? '' }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">{{ $pName }}
                                                                            @if($pInsType === 'moi')
                                                                                <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                            @elseif($pInsType === 'hi')
                                                                                <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                            @else
                                                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                            @endif
                                                                        </div>
                                                                        <small class="text-muted">{{ $pPhone }}</small>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-secondary font-monospace">#{{ $pReceiptNo }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <div class="small text-danger fw-semibold"><i class="fas fa-ban me-1"></i> {{ $pItem['reason'] ?? __('إلغاء تحليل مفرد') }}</div>
                                                                        <small class="text-muted">{{ __("بواسطة:") }} {{ $pItem['cancelled_by_name'] ?? __('المختبر') }} ({{ $pItem['cancelled_at'] ?? '' }})</small>
                                                                        @if($insRefundAmt > 0)
                                                                            <div class="mt-1"><span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">{{ __('تخفيض حصة الضمان:') }} {{ number_format($insRefundAmt, 0) }} {{ __('د.ع') }}</span></div>
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <span class="fs-6 fw-bold text-danger">{{ number_format($patientRefundAmt, 0) }} {{ __('د.ع') }}</span>
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <button type="button"
                                                                                class="btn btn-danger btn-sm px-3 fw-bold shadow-sm btn-open-refund"
                                                                                data-id="{{ $pReq->id }}"
                                                                                data-patient="{{ $pName }}"
                                                                                data-receipt="{{ $pReceiptNo }}"
                                                                                data-amount="{{ $patientRefundAmt }}"
                                                                                data-service="{{ __('تحليل ملغي:') }} {{ $pItem['name'] ?? '' }}"
                                                                                data-action="{{ route('cashier.request.partial-refund.process', ['request' => $pReq->id, 'cancelId' => $pItem['id']]) }}">
                                                                            <i class="fas fa-undo-alt me-1"></i> {{ __("صرف استرجاع جزئي") }}
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            @endforeach

                                                            {{-- استرجاع حالات الطوارئ الملغاة بعد السداد --}}
                                                            @foreach($pendingEmergencyRefunds ?? [] as $emg)
                                                                @php
                                                                    $emgPatientName = $emg->patient?->user?->name ?? $emg->emergencyPatient?->name ?? __('غير محدد');
                                                                    $emgPatientPhone = $emg->patient?->user?->phone ?? $emg->emergencyPatient?->phone ?? '---';
                                                                    $emgPaidAmount = (float)$emg->payments()->where('amount', '>', 0)->sum('amount');
                                                                    $emgAlreadyRefunded = abs((float)$emg->payments()->where('amount', '<', 0)->sum('amount'));
                                                                    $emgNetRefund = max(0, $emgPaidAmount - $emgAlreadyRefunded);
                                                                    $emgReceiptNo = optional($emg->payments()->where('amount', '>', 0)->latest()->first())->receipt_number;
                                                                    $emgCancelledAt = $emg->updated_at->format('Y-m-d H:i');
                                                                    $emgInsType = optional($emg->payments()->latest()->first())->insurance_type ?? optional($emg->patient)->insurance_type ?? 'none';
                                                                @endphp
                                                                <tr>
                                                                    <td>
                                                                        <strong class="text-danger">{{ __('طوارئ') }} #{{ $emg->id }}</strong>
                                                                        <span class="badge bg-danger-subtle text-danger border border-danger border-opacity-25 ms-1">{{ __('ملغي بعد الدفع') }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-danger text-white"><i class="fas fa-ambulance me-1"></i> {{ __('طوارئ وإسعاف') }}</span>
                                                                        @if($emg->doctor)
                                                                            <div class="small fw-semibold text-dark mt-1">{{ __('د.') }} {{ $emg->doctor->user?->name ?? $emg->doctor->name }}</div>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">{{ $emgPatientName }}
                                                                            @if($emgInsType === 'moi')
                                                                                <span class="badge bg-primary fs-8 ms-1"><i class="fas fa-shield-alt me-1"></i>{{ __("داخليّة") }}</span>
                                                                            @elseif($emgInsType === 'hi')
                                                                                <span class="badge bg-info text-dark fs-8 ms-1"><i class="fas fa-heartbeat me-1"></i>{{ __("ضمان صحي") }}</span>
                                                                            @else
                                                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle fs-8 ms-1" title="{{ __("دفع نقدي كامل (خارج الضمان)") }}"><i class="fas fa-money-bill-wave me-1"></i>{{ __("نقدي (كاش)") }}</span>
                                                                            @endif
                                                                        </div>
                                                                        <small class="text-muted">{{ $emgPatientPhone }}</small>
                                                                    </td>
                                                                    <td>
                                                                        @if($emgReceiptNo)
                                                                            <span class="badge bg-secondary font-monospace">#{{ $emgReceiptNo }}</span>
                                                                        @else
                                                                            <span class="text-muted small">{{ __('مسدد مسبقاً') }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <div class="small text-danger fw-semibold"><i class="fas fa-ban me-1"></i> {{ __('حالة طوارئ ملغاة') }}</div>
                                                                        <small class="text-muted">{{ __('بتأريخ:') }} {{ $emgCancelledAt }}</small>
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <span class="fs-6 fw-bold text-danger">{{ number_format($emgNetRefund, 0) }} {{ __('د.ع') }}</span>
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <button type="button" 
                                                                                class="btn btn-danger btn-sm px-3 fw-bold shadow-sm btn-open-refund"
                                                                                data-id="{{ $emg->id }}"
                                                                                data-patient="{{ $emgPatientName }}"
                                                                                data-receipt="{{ $emgReceiptNo ?? '---' }}"
                                                                                data-amount="{{ $emgNetRefund }}"
                                                                                data-service="{{ __('طوارئ وإسعاف') }}"
                                                                                data-action="{{ route('cashier.emergency.refund.process', $emg->id) }}">
                                                                            <i class="fas fa-undo-alt me-1"></i> {{ __("صرف استرجاع (Refund)") }}
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            @endforeach

                                                            {{-- استرجاع طلبات أشعة الطوارئ الملغاة بعد السداد --}}
                                                            @foreach($pendingEmergencyRadRefunds ?? [] as $radReq)
                                                                @php
                                                                    $emgPatientName = $radReq->emergency?->patient?->user?->name ?? $radReq->emergency?->emergencyPatient?->name ?? __('غير محدد');
                                                                    $emgPatientPhone = $radReq->emergency?->patient?->user?->phone ?? $radReq->emergency?->emergencyPatient?->phone ?? '---';
                                                                    $radItems = $radReq->radiologyTypes;
                                                                    $radRefundAmount = (float)$radItems->sum(fn($t) => $t->base_price ?? $t->price ?? 0);
                                                                    $receiptNo = optional($radReq->payment)->receipt_number ?? optional($radReq->emergency?->payments()->where('amount', '>', 0)->latest()->first())->receipt_number;
                                                                    $radCancelledAt = $radReq->updated_at->format('Y-m-d H:i');
                                                                    $itemsText = $radItems->pluck('name')->join('، ');
                                                                @endphp
                                                                <tr>
                                                                    <td>
                                                                        <strong class="text-danger">{{ __('أشعة طوارئ') }} #{{ $radReq->id }}</strong>
                                                                        <div class="small text-muted font-monospace">{{ __('حالة') }} #{{ $radReq->emergency_id }}</div>
                                                                        <span class="badge bg-danger-subtle text-danger border border-danger border-opacity-25 mt-1">{{ __('ملغي بعد الدفع') }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-info text-dark"><i class="fas fa-x-ray me-1"></i> {{ __('أشعة طوارئ') }}</span>
                                                                        <div class="small fw-semibold text-dark mt-1">{{ $itemsText }}</div>
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">{{ $emgPatientName }}</div>
                                                                        <small class="text-muted">{{ $emgPatientPhone }}</small>
                                                                    </td>
                                                                    <td>
                                                                        @if($receiptNo)
                                                                            <span class="badge bg-secondary font-monospace">#{{ $receiptNo }}</span>
                                                                        @else
                                                                            <span class="text-muted small">{{ __('مسدد مسبقاً') }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <div class="small text-danger fw-semibold"><i class="fas fa-ban me-1"></i> {{ $radReq->notes ?: __('طلب إلغاء من قبل الطبيب / المريض') }}</div>
                                                                        <small class="text-muted">{{ __('بتأريخ:') }} {{ $radCancelledAt }}</small>
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <span class="fs-6 fw-bold text-danger">{{ number_format($radRefundAmount, 0) }} {{ __('د.ع') }}</span>
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <button type="button" 
                                                                                class="btn btn-danger btn-sm px-3 fw-bold shadow-sm btn-open-refund"
                                                                                data-id="{{ $radReq->id }}"
                                                                                data-patient="{{ $emgPatientName }}"
                                                                                data-receipt="{{ $receiptNo ?? '---' }}"
                                                                                data-amount="{{ $radRefundAmount }}"
                                                                                data-service="{{ __('أشعة طوارئ') }}: {{ $itemsText }}"
                                                                                data-action="{{ route('cashier.emergency.request.refund.process', ['type' => 'radiology', 'id' => $radReq->id]) }}">
                                                                            <i class="fas fa-undo-alt me-1"></i> {{ __("صرف استرجاع (Refund)") }}
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            @endforeach

                                                            {{-- استرجاع طلبات مختبر الطوارئ الملغاة بعد السداد --}}
                                                            @foreach($pendingEmergencyLabRefunds ?? [] as $labReq)
                                                                @php
                                                                    $emgPatientName = $labReq->emergency?->patient?->user?->name ?? $labReq->emergency?->emergencyPatient?->name ?? __('غير محدد');
                                                                    $emgPatientPhone = $labReq->emergency?->patient?->user?->phone ?? $labReq->emergency?->emergencyPatient?->phone ?? '---';
                                                                    $labItems = $labReq->labTests;
                                                                    $labRefundAmount = (float)$labItems->sum('price');
                                                                    $receiptNo = optional($labReq->payment)->receipt_number ?? optional($labReq->emergency?->payments()->where('amount', '>', 0)->latest()->first())->receipt_number;
                                                                    $labCancelledAt = $labReq->updated_at->format('Y-m-d H:i');
                                                                    $itemsText = $labItems->pluck('name')->join('، ');
                                                                @endphp
                                                                <tr>
                                                                    <td>
                                                                        <strong class="text-danger">{{ __('مختبر طوارئ') }} #{{ $labReq->id }}</strong>
                                                                        <div class="small text-muted font-monospace">{{ __('حالة') }} #{{ $labReq->emergency_id }}</div>
                                                                        <span class="badge bg-danger-subtle text-danger border border-danger border-opacity-25 mt-1">{{ __('ملغي بعد الدفع') }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-primary text-white"><i class="fas fa-flask me-1"></i> {{ __('مختبر طوارئ') }}</span>
                                                                        <div class="small fw-semibold text-dark mt-1">{{ $itemsText }}</div>
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">{{ $emgPatientName }}</div>
                                                                        <small class="text-muted">{{ $emgPatientPhone }}</small>
                                                                    </td>
                                                                    <td>
                                                                        @if($receiptNo)
                                                                            <span class="badge bg-secondary font-monospace">#{{ $receiptNo }}</span>
                                                                        @else
                                                                            <span class="text-muted small">{{ __('مسدد مسبقاً') }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td>
                                                                        <div class="small text-danger fw-semibold"><i class="fas fa-ban me-1"></i> {{ $labReq->notes ?: __('طلب إلغاء من قبل الطبيب / المريض') }}</div>
                                                                        <small class="text-muted">{{ __('بتأريخ:') }} {{ $labCancelledAt }}</small>
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <span class="fs-6 fw-bold text-danger">{{ number_format($labRefundAmount, 0) }} {{ __('د.ع') }}</span>
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <button type="button" 
                                                                                class="btn btn-danger btn-sm px-3 fw-bold shadow-sm btn-open-refund"
                                                                                data-id="{{ $labReq->id }}"
                                                                                data-patient="{{ $emgPatientName }}"
                                                                                data-receipt="{{ $receiptNo ?? '---' }}"
                                                                                data-amount="{{ $labRefundAmount }}"
                                                                                data-service="{{ __('مختبر طوارئ') }}: {{ $itemsText }}"
                                                                                data-action="{{ route('cashier.emergency.request.refund.process', ['type' => 'lab', 'id' => $labReq->id]) }}">
                                                                            <i class="fas fa-undo-alt me-1"></i> {{ __("صرف استرجاع (Refund)") }}
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            @endforeach

                                                            {{-- استرجاع فائض أمانات حاضنات الخدج (NICU Excess Deposits) --}}
                                                            @foreach($nicuRefundAccounts ?? [] as $acc)
                                                                @php
                                                                    $res = $acc['reservation'];
                                                                    $babyName = $res->baby_name ?: __('طفل') . ' ' . ($res->patient?->name ?? __('غير محدد'));
                                                                    $parentName = $res->patient?->name ?? __('غير محدد');
                                                                    $phone = $res->patient?->phone ?? '-';
                                                                @endphp
                                                                <tr class="table-warning bg-opacity-10">
                                                                    <td>
                                                                        <strong class="text-primary">{{ __('حاضنة') }} #{{ $res->id }}</strong>
                                                                        <span class="badge bg-primary-subtle text-primary border border-primary border-opacity-25 ms-1">
                                                                            <i class="fas fa-baby me-1"></i> {{ __('الخدج') }}
                                                                        </span>
                                                                        <span class="badge bg-light text-dark border ms-1 font-monospace">{{ __('ملف:') }} #{{ $res->patient?->national_id ?: $res->patient_id }}</span>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-info text-dark">
                                                                            <i class="fas fa-procedures me-1"></i> #{{ $res->incubator?->name ?? $res->incubator_id }}
                                                                        </span>
                                                                        <div class="small fw-semibold text-dark mt-1">{{ $res->nicuService?->name ?? __('باقة الخدج') }}</div>
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">{{ $babyName }}</div>
                                                                        <small class="text-muted">{{ __('المسؤول:') }} {{ $parentName }} • {{ $phone }}</small>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-success-subtle text-success border border-success-subtle font-monospace">
                                                                            {{ __('أمانات:') }} {{ number_format($acc['total_paid'], 0) }} {{ __('د.ع') }}
                                                                        </span>
                                                                        <small class="text-muted d-block" style="font-size: 0.72rem;">{{ __('المطالبة:') }} {{ number_format($acc['gross_total'], 0) }} {{ __('د.ع') }}</small>
                                                                    </td>
                                                                    <td>
                                                                        <div class="small text-danger fw-semibold"><i class="fas fa-undo-alt me-1"></i> {{ __('فائض أمانات بعد تصفية الحساب') }}</div>
                                                                        <small class="text-muted">{{ __('الحالة:') }} {{ $res->status_arabic ?? $res->status }}</small>
                                                                    </td>
                                                                    <td class="text-end">
                                                                        <span class="fs-6 fw-bold text-danger">{{ number_format($acc['excess_deposit'], 0) }} {{ __('د.ع') }}</span>
                                                                        <small class="text-muted d-block" style="font-size: 0.72rem;">{{ __('فائض أمانات') }}</small>
                                                                    </td>
                                                                    <td class="text-center">
                                                                        <a href="{{ route('cashier.nicu.payment.form', $res->id) }}#refund_section" class="btn btn-warning text-dark fw-bold btn-sm shadow-sm" title="{{ __('صرف واسترجاع فائض الأمانات') }}">
                                                                            <i class="fas fa-undo-alt me-1 text-danger"></i> {{ __("إرجاع الأمانات") }}
                                                                        </a>
                                                                    </td>
                                                                </tr>
                                                            @endforeach

                                                            {{-- استرجاع فائض أمانات العناية المركزة للكبار (CCU Excess Deposits) --}}
                                                            @foreach($ccuRefundAccounts ?? [] as $acc)
                                                                @php
                                                                    $adm = $acc['admission'];
                                                                @endphp
                                                                <tr class="table-warning bg-opacity-10">
                                                                    <td>
                                                                        <strong class="text-danger">{{ __('عناية') }} #{{ $adm->id }}</strong>
                                                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1">CCU</span>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-info text-dark">{{ __('سرير') }} {{ $adm->bed?->bed_number }}</span>
                                                                        <div class="small fw-semibold text-dark mt-1">{{ $acc['stay_details']['active_service']?->name ?? __('العناية المركزة') }}</div>
                                                                    </td>
                                                                    <td>
                                                                        <div class="fw-bold text-dark">{{ $adm->patient?->user?->name ?? __('مريض') }}</div>
                                                                        <small class="text-muted">{{ $adm->patient?->user?->phone ?? '-' }}</small>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-success-subtle text-success font-monospace">{{ __('أمانات:') }} {{ number_format($acc['total_paid'], 0) }} {{ __('د.ع') }}</span>
                                                                    </td>
                                                                    <td><div class="small text-danger fw-semibold">{{ __('فائض أمانات عناية مركزة') }}</div></td>
                                                                    <td class="text-end"><span class="fs-6 fw-bold text-danger">{{ number_format($acc['excess_deposit'], 0) }} {{ __('د.ع') }}</span></td>
                                                                    <td class="text-center">
                                                                        <a href="{{ route('cashier.ccu.payment.form', $adm->id) }}" class="btn btn-warning text-dark fw-bold btn-sm shadow-sm">
                                                                            <i class="fas fa-undo-alt me-1 text-danger"></i> {{ __("صرف الفائض") }}
                                                                        </a>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            @else
                                                <div class="text-center py-5">
                                                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                                    <p class="text-muted mb-0">{{ __('لا توجد طلبات أو حالات ملغاة بانتظار استرجاع المبالغ حالياً') }}</p>
                                                </div>
                                            @endif
                                        </div>

                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div> <!-- end sections container -->
        </div> <!-- end col-12 -->
    </div> <!-- end row mb-4 -->

</div> <!-- end container-fluid #cashier-content -->

<!-- مودال معالجة استرجاع المبالغ للمرضى (Medical Request Refund Modal) - يوضع خارج حاوية cashier-content لحمايته من التحديث الدوري -->
<div class="modal fade" id="medicalRefundModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header bg-danger text-white p-3">
                <div class="d-flex align-items-center">
                    <div class="bg-white text-danger rounded-circle p-2 me-2 shadow-xs d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                        <i class="fas fa-hand-holding-usd"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0">{{ __("صرف استرجاع مالي للمريض (Refund)") }}</h5>
                        <small class="text-white-50">{{ __("إشعار دائن وتسليم المبلغ للمريض") }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="medicalRefundForm" method="POST" onsubmit="var btn = this.querySelector('button[type=submit]'); btn.disabled = true; btn.innerHTML = '<i class=\'fas fa-spinner fa-spin me-1\'></i> {{ __("جاري الصرف...") }}';">
                @csrf
                <div class="modal-body p-4 text-end bg-light">
                    <div class="card border-0 shadow-xs p-3 bg-white mb-3 rounded-3">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">{{ __("المريض:") }}</span>
                            <strong id="refundModalPatientName" class="text-dark">---</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">{{ __("نوع الفحص:") }}</span>
                            <span id="refundModalServiceType" class="badge bg-secondary-subtle text-secondary">---</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">{{ __("رقم الوصل الأصلي:") }}</span>
                            <span id="refundModalReceiptNo" class="font-monospace fw-bold text-primary">---</span>
                        </div>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold text-dark">{{ __("المبلغ المستحق إرجاعه:") }}</span>
                            <span id="refundModalAmount" class="fs-5 fw-bold text-danger">0 {{ __('د.ع') }}</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark small">{{ __("طريقة إرجاع المبلغ:") }}</label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="payment_method" id="ref_method_cash" value="cash" checked>
                                <label class="form-check-label fw-semibold" for="ref_method_cash">{{ __("💵 نقداً (Cash)") }}</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="payment_method" id="ref_method_card" value="card">
                                <label class="form-check-label fw-semibold" for="ref_method_card">{{ __("💳 بطاقة (Card)") }}</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-bold text-dark small">{{ __("ملاحظات الاسترجاع (اختياري):") }}</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="{{ __("مثال: تم تسليم المبلغ نقداً للمريض بسبب تعذر الفحص...") }}">
                    </div>
                </div>
                <div class="modal-footer bg-white justify-content-between p-3">
                    <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">{{ __("إلغاء وتراجع") }}</button>
                    <button type="submit" class="btn btn-danger fw-bold px-4 shadow-sm">
                        <i class="fas fa-check-circle me-1"></i> {{ __("تأكيد صرف الاسترجاع وتوليد السند") }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection

@section('scripts')
<script>
// إدارة التحديث التلقائي ل{{ __('محطة الكاشير') }} (الافتراضي 30 ثانية مع تحكم مرن)
const defaultRefreshInterval = 30000;
let savedRefreshInterval = localStorage.getItem('cashier_refresh_interval');
let refreshInterval = (savedRefreshInterval !== null) ? parseInt(savedRefreshInterval, 10) : defaultRefreshInterval;
let refreshTimer = null;
let isRefreshing = false;

function updateLiveIndicatorUI() {
    const indicator = $('#live-indicator');
    const select = $('#refreshIntervalSelect');
    
    if (select.length) {
        select.val(refreshInterval);
    }
    
    if (refreshInterval === 0) {
        indicator.removeClass('bg-success').addClass('bg-secondary')
                 .html('<i class="fas fa-pause fa-xs me-1"></i> ' + @json(__('متوقف (يدوي)')));
    } else {
        const seconds = Math.round(refreshInterval / 1000);
        const label = seconds >= 60 ? (seconds / 60) + ' ' + @json(__('د')) : seconds + ' ' + @json(__('ث'));
        indicator.removeClass('bg-secondary').addClass('bg-success')
                 .html('<i class="fas fa-circle fa-xs me-1"></i> ' + @json(__('مباشر')) + ' (' + label + ')');
    }
}

function scheduleNextRefresh(delay) {
    if (refreshTimer) {
        clearTimeout(refreshTimer);
        refreshTimer = null;
    }
    if (refreshInterval > 0) {
        refreshTimer = setTimeout(performCashierRefresh, delay !== undefined ? delay : refreshInterval);
    }
}

function performCashierRefresh(isManual) {
    if (isRefreshing) return;

    // إيقاف التحديث اللحظي إذا كان هناك أي مودال مفتوح أو المستند غير مرئي
    if (!isManual) {
        if ($('.modal.show').length > 0 || $('body').hasClass('modal-open') || document.querySelector('.modal.show')) {
            scheduleNextRefresh(10000); // تأجيل في حال وجود نافذة منبثقة مفتوحة
            return;
        }
        if (document.hidden) {
            scheduleNextRefresh(15000); // تأجيل في حال كان التبويب في الخلفية
            return;
        }
        // إيقاف التحديث إذا كان الكاشير يكتب في حقل بحث أو نموذج
        if ($('input:focus, textarea:focus, select:focus').length > 0) {
            scheduleNextRefresh(10000);
            return;
        }
    }

    isRefreshing = true;
    const refreshIcon = $('#refreshIcon');
    refreshIcon.addClass('fa-spin text-primary');

    $.ajax({
        url: window.location.href,
        type: 'GET',
        cache: false,
        success: function(response) {
            const parser = new DOMParser();
            const doc = parser.parseFromString(response, 'text/html');
            const newContent = doc.getElementById('cashier-content');
            
            if (newContent) {
                const activeTabBtnId = $('#pendingTabs button.active').attr('id');
                const currentScroll = window.scrollY;
                
                $('#cashier-content').html($(newContent).html());
                
                if (activeTabBtnId) {
                    var tabToActivate = document.getElementById(activeTabBtnId);
                    if (tabToActivate) {
                        var tabInstance = new bootstrap.Tab(tabToActivate);
                        tabInstance.show();
                    }
                }
                
                window.scrollTo(0, currentScroll);
                
                const now = new Date();
                const time = now.toLocaleTimeString('ar-IQ');
                $('#last-update').text(@json(__('آخر تحديث:')) + ' ' + time);

                // مزامنة أداة الاختيار ومؤشر المباشر بعد حقن المحتوى
                updateLiveIndicatorUI();
            }
        },
        error: function(error) {
            console.error('Cashier refresh error:', error);
        },
        complete: function() {
            isRefreshing = false;
            refreshIcon.removeClass('fa-spin text-primary');
            scheduleNextRefresh();
        }
    });
}

// استجابة لتغيير مدة التحديث من القائمة
$(document).on('change', '#refreshIntervalSelect', function() {
    const val = parseInt($(this).val(), 10);
    refreshInterval = isNaN(val) ? defaultRefreshInterval : val;
    localStorage.setItem('cashier_refresh_interval', refreshInterval);
    updateLiveIndicatorUI();
    scheduleNextRefresh();
});

// زر التحديث اليدوي الفوري
$(document).on('click', '#manualRefreshBtn', function(e) {
    e.preventDefault();
    performCashierRefresh(true);
});

// استئناف التحديث الذكي عند العودة للتبويب
document.addEventListener('visibilitychange', function() {
    if (!document.hidden && refreshInterval > 0) {
        scheduleNextRefresh(2000);
    }
});

function openRefundModal(requestId, patientName, receiptNo, amount, serviceType, customActionUrl) {
    const modalEl = document.getElementById('medicalRefundModal');
    const form = document.getElementById('medicalRefundForm');
    
    document.getElementById('refundModalPatientName').textContent = patientName || @json(__('غير محدد'));
    document.getElementById('refundModalServiceType').textContent = serviceType || '---';
    document.getElementById('refundModalReceiptNo').textContent = '#' + (receiptNo || '---');
    document.getElementById('refundModalAmount').textContent = Number(amount || 0).toLocaleString('en-US') + ' {{ __('د.ع') }}';
    
    form.action = customActionUrl || `{{ url('/cashier/request-refund') }}/${requestId}`;
    
    if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    } else {
        $(modalEl).modal('show');
    }
}

$(document).on('click', '.btn-open-refund', function(e) {
    e.preventDefault();
    const btn = $(this);
    openRefundModal(
        btn.data('id'),
        btn.data('patient'),
        btn.data('receipt'),
        btn.data('amount'),
        btn.data('service'),
        btn.data('action')
    );
});

$(document).ready(function() {
    const now = new Date();
    const time = now.toLocaleTimeString('ar-IQ');
    $('#last-update').text(@json(__('آخر تحديث:')) + ' ' + time);

    updateLiveIndicatorUI();
    scheduleNextRefresh();

    // restore tab from URL hash if present
    var hash = window.location.hash;
    if (hash) {
        var btn = $('#pendingTabs button[data-bs-target="' + hash + '"]');
        if (btn.length) {
            btn.tab('show');
        }
    }
});

// keep URL hash in sync with selected tab
$(document).on('shown.bs.tab', '#pendingTabs button', function(e) {
    var target = $(e.target).data('bs-target');
    if (history.replaceState) {
        history.replaceState(null, null, target);
    } else {
        window.location.hash = target;
    }
});

// تصفية مالية سريعة لتبويب الكل (كاش / ضمان)
$(document).on('click', '.filter-finance-btn', function() {
    const filter = $(this).data('filter');
    $('.filter-finance-btn').removeClass('active btn-primary text-white').addClass('btn-outline-secondary');
    $(this).addClass('active btn-primary text-white').removeClass('btn-outline-secondary');

    let visibleCount = 0;
    const rows = $('#tab-all tbody tr.pending-all-row');
    rows.each(function() {
        const rowType = $(this).data('financial-type');
        if (filter === 'all' || rowType === filter) {
            $(this).show();
            visibleCount++;
        } else {
            $(this).hide();
        }
    });

    const countText = $('#financialFilterCountText');
    if (countText.length) {
        if (filter === 'all') {
            countText.text('{{ __('عرض كافة المعاملات المعلقة') }} (' + visibleCount + ')');
        } else if (filter === 'cash') {
            countText.html('<span class="badge bg-secondary-subtle text-secondary border">' + @json(__('عرض المعاملات النقدية فقط')) + ' (' + visibleCount + ')</span>');
        } else if (filter === 'insurance') {
            countText.html('<span class="badge bg-info-subtle text-dark border">' + @json(__('عرض معاملات الضمان الصحي وقوى الأمن')) + ' (' + visibleCount + ')</span>');
        }
    }
});

// البحث الفوري عبر AJAX بدون إعادة تحميل الصفحة أو إظهار شاشة التحميل
let cashierSearchTimer = null;
let cashierSearchController = null;

function runCashierAjaxSearch(query) {
    const url = new URL(window.location.href);
    const trimmed = (query || '').trim();
    if (trimmed) {
        url.searchParams.set('search', trimmed);
    } else {
        url.searchParams.delete('search');
    }
    ['appointments_page', 'requests_page', 'postponed_page', 'emergency_page', 'pharmacy_page'].forEach(p => url.searchParams.delete(p));
    window.history.replaceState({}, '', url.toString());

    if (cashierSearchController) cashierSearchController.abort();
    cashierSearchController = new AbortController();

    fetch(url.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        signal: cashierSearchController.signal
    })
        .then(res => res.text())
        .then(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newTabs = doc.getElementById('pendingTabs');
            const newContent = doc.getElementById('pendingTabsContent');
            const curTabs = document.getElementById('pendingTabs');
            const curContent = document.getElementById('pendingTabsContent');

            if (newTabs && curTabs) curTabs.innerHTML = newTabs.innerHTML;
            if (newContent && curContent) curContent.innerHTML = newContent.innerHTML;

            const inp = document.getElementById('cashierSearchInput');
            if (inp) {
                inp.focus();
                const len = inp.value.length;
                inp.setSelectionRange(len, len);
            }
        })
        .catch(err => {
            if (err.name !== 'AbortError') console.error('Search error:', err);
        });
}

document.addEventListener('input', function(e) {
    if (e.target && e.target.id === 'cashierSearchInput') {
        clearTimeout(cashierSearchTimer);
        const val = e.target.value;
        const delay = val.trim() === '' ? 200 : 350;
        cashierSearchTimer = setTimeout(() => runCashierAjaxSearch(val), delay);
    }
});

document.addEventListener('submit', function(e) {
    if (e.target && e.target.id === 'cashierSearchForm') {
        e.preventDefault();
        clearTimeout(cashierSearchTimer);
        const inp = document.getElementById('cashierSearchInput');
        runCashierAjaxSearch(inp ? inp.value : '');
    }
});

function openCashierCancelReqModal(requestId, patientName, description) {
    const modalEl = document.getElementById('cashierCancelReqModal');
    const form = document.getElementById('cashierCancelReqForm');
    const pNameEl = document.getElementById('cashierCancelReqPatientName');
    const descEl = document.getElementById('cashierCancelReqDesc');
    
    if (pNameEl) pNameEl.textContent = patientName || @json(__('المريض'));
    if (descEl) descEl.textContent = description || ('طلب #' + requestId);
    if (form) form.action = `{{ url('cashier/request') }}/${requestId}/cancel`;
    
    if (modalEl && typeof bootstrap !== 'undefined') {
        new bootstrap.Modal(modalEl).show();
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const cmInput = document.getElementById('cm_quick_report_patient_search');
    const cmHidden = document.getElementById('cm_quick_report_patient_id');
    const cmResults = document.getElementById('cm_quick_report_patient_results');
    const cmType = document.getElementById('cm_quick_report_type');
    const cmService = document.getElementById('cm_quick_report_service');
    const cmAmount = document.getElementById('cm_quick_report_amount');
    const cmForm = document.getElementById('cashierMainQuickReportForm');

    if (cmService && cmAmount) {
        cmService.addEventListener('change', function() {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.dataset.price !== undefined) {
                cmAmount.value = opt.dataset.price;
            }
        });
    }

    if (cmInput && cmHidden && cmResults) {
        let cmTimer = null;
        cmInput.addEventListener('input', function() {
            cmHidden.value = '';
            const q = this.value.trim();
            clearTimeout(cmTimer);
            if (q.length < 2) {
                cmResults.classList.add('d-none');
                cmResults.innerHTML = '';
                return;
            }
            const rType = cmType ? cmType.value : 'outpatient_emergency';
            cmTimer = setTimeout(function() {
                fetch('{{ route('cashier.patients.search') }}?q=' + encodeURIComponent(q) + '&report_type=' + encodeURIComponent(rType), {
                    headers: { 'Accept': 'application/json' }
                })
                .then(r => r.json())
                .then(rows => {
                    cmResults.innerHTML = '';
                    if (!Array.isArray(rows) || rows.length === 0) {
                        cmResults.innerHTML = '<div class="list-group-item small text-muted">{{ __('لا توجد نتائج مطابقة') }}</div>';
                        cmResults.classList.remove('d-none');
                        return;
                    }
                    rows.forEach(p => {
                        const isEligible = p.eligible !== false;
                        const item = document.createElement('button');
                        item.type = 'button';
                        item.className = 'list-group-item list-group-item-action py-1.5 px-2 small text-end d-flex justify-content-between align-items-center gap-2 ' + (isEligible ? '' : 'list-group-item-light text-muted');
                        const badgeHtml = isEligible
                            ? '<span class="badge bg-success-subtle text-success border border-success-subtle">' + (p.status_label || '{{ __('مؤهل') }}') + '</span>'
                            : '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">' + (p.status_label || '{{ __('غير مؤهل') }}') + '</span>';
                        item.innerHTML = '<span><strong>' + p.name + '</strong>' + (p.medical_number ? ' <span class="text-muted">(#' + p.medical_number + ')</span>' : '') + '</span>' + badgeHtml;
                        if (isEligible) {
                            item.addEventListener('click', function() {
                                cmHidden.value = p.id;
                                cmInput.value = p.name + (p.medical_number ? ' (#' + p.medical_number + ')' : '');
                                cmResults.classList.add('d-none');
                            });
                        } else {
                            item.disabled = true;
                            item.style.cursor = 'not-allowed';
                        }
                        cmResults.appendChild(item);
                    });
                    cmResults.classList.remove('d-none');
                })
                .catch(() => cmResults.classList.add('d-none'));
            }, 220);
        });

        document.addEventListener('click', function(e) {
            if (!cmResults.contains(e.target) && e.target !== cmInput) {
                cmResults.classList.add('d-none');
            }
        });

        if (cmForm) {
            cmForm.addEventListener('submit', function(e) {
                if (!cmHidden.value) {
                    e.preventDefault();
                    alert('{{ __('يرجى اختيار المريض من قائمة البحث أولاً') }}');
                    cmInput.focus();
                }
            });
        }
    }
});
</script>

<!-- مودال إلغاء الطلب غير المسدد من الكاشير -->
<div class="modal fade" id="cashierCancelReqModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-exclamation-triangle me-2"></i> {{ __("تأكيد إلغاء الطلب") }}
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="cashierCancelReqForm" method="POST">
                @csrf
                <div class="modal-body p-4 text-end">
                    <p class="fs-6 text-dark mb-1">
                        {{ __("هل أنت متأكد من رغبتك في إلغاء طلب الفحص للمريض") }} <strong id="cashierCancelReqPatientName" class="text-danger"></strong>{{ app()->getLocale() === 'en' ? '?' : '؟' }}
                    </p>
                    <p class="small text-muted mb-3" id="cashierCancelReqDesc"></p>
                    <div class="alert alert-warning py-2 px-3 small border-0 mb-3">
                        <i class="fas fa-info-circle me-1"></i> {{ __("سيتم إلغاء الطلب فوراً وإزالته من طابور فحص المختبر / الأشعة ومن كاشير التحاليل لتصفية القيود.") }}
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-muted">{{ __("سبب الإلغاء (اختياري):") }}</label>
                        <input type="text" name="cancel_reason" class="form-control form-control-sm" placeholder="{{ __("مثال: عدم رغبة المريض، طلب بالخطأ، مغادرة...") }}" value="{{ __("إلغاء الطلب غير المسدد من الكاشير") }}">
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">{{ __("تراجع") }}</button>
                    <button type="submit" class="btn btn-danger fw-bold px-4">
                        <i class="fas fa-check me-1"></i> {{ __("نعم، إلغاء الطلب الآن") }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.5; }
}

#live-indicator {
    animation: pulse 2s ease-in-out infinite;
}

#live-indicator i {
    color: #fff;
}

#cashier-content table.table {
    font-size: 1.04rem;
    font-weight: 700;
}

#cashier-content table.table th,
#cashier-content table.table td {
    vertical-align: middle;
    font-weight: 700;
}

/* تنسيقات الطباعة */
@media print {
    body * {
        visibility: hidden;
    }
    
    #cashier-content, #cashier-content * {
        visibility: visible;
    }
    
    #cashier-content {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
    }
    
    .btn, .card-header .btn {
        display: none !important;
    }
    
    .card {
        border: 1px solid #dee2e6 !important;
        margin-bottom: 20px;
    }
}
</style>
@endsection
