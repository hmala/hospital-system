@extends('layouts.app')

@push('styles')
<style>
.surgery-active-choice {
    border-color: #dc3545 !important;
    color: #dc3545 !important;
    background-color: rgba(220, 53, 69, 0.04) !important;
    font-weight: 700 !important;
}
.surgery-active-choice:focus {
    border-color: #dc3545 !important;
    box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25) !important;
}
.hero-surgery-banner {
    background: linear-gradient(135deg, rgba(13, 110, 253, 0.08) 0%, rgba(13, 110, 253, 0.02) 100%);
    border: 1px solid rgba(13, 110, 253, 0.25);
}
</style>
@endpush

@section('content')
<div class="container-fluid px-3 px-md-4 py-3">
    <!-- Header Bar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h3 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-file-invoice-dollar text-primary me-2"></i>
                    شيت محاسبة وتصفية العملية الجراحية #{{ $surgery->id }}
                    @if($activeAdditionalOp)
                        <span class="badge bg-info text-dark fs-6 ms-1">العملية الإضافية #{{ $activeAdditionalOp->id }}</span>
                    @elseif($activeExtraService)
                        <span class="badge bg-info text-dark fs-6 ms-1">شيت خدمة: {{ $activeExtraService->name ?: ($activeExtraService->service?->name ?? 'متفرقة') }}</span>
                    @endif
                </h3>
                @if($settlement)
                    @if($settlement->status === 'posted')
                        <span class="badge bg-success px-3 py-2 fs-6">
                            <i class="fas fa-check-double me-1"></i>تم الترحيل المحاسبي (قيد #{{ $settlement->journal_entry_id ?? '-' }})
                        </span>
                    @elseif($settlement->status === 'distributed')
                        <span class="badge bg-primary px-3 py-2 fs-6">
                            <i class="fas fa-lock me-1"></i>تم التقسيم (بانتظار الترحيل الحسابي)
                        </span>
                    @else
                        <span class="badge bg-warning text-dark px-3 py-2 fs-6">
                            <i class="fas fa-hourglass-half me-1"></i>قيد المراجعة والتقسيم
                        </span>
                    @endif
                @else
                    <span class="badge bg-warning text-dark px-3 py-2 fs-6">
                        <i class="fas fa-hourglass-half me-1"></i>قيد المراجعة والتقسيم
                    </span>
                @endif
            </div>
        </div>
        <div class="d-flex gap-2 mt-2 mt-md-0 flex-wrap">
            @if($settlement)
                <a href="{{ route('accountant.surgeries.posting', array_filter(['surgery' => $surgery->id, 'op_id' => $activeAdditionalOp?->id, 'extra_id' => $activeExtraService?->id])) }}" class="btn btn-primary shadow-sm fw-bold">
                    <i class="fas fa-book-journal-whills me-1"></i> واجهة الترحيل الحسابي
                </a>
                <a href="{{ route('accountant.surgeries.print_sheet', array_filter(['surgery' => $surgery->id, 'op_id' => $activeAdditionalOp?->id, 'extra_id' => $activeExtraService?->id])) }}" target="_blank" class="btn btn-outline-dark shadow-sm">
                    <i class="fas fa-print me-1"></i> طباعة شيت التصفية
                </a>
            @endif
            @if($isLocked && $canReopen && $settlement?->status !== 'posted')
                <form method="POST" action="{{ route('accountant.surgeries.reopen', $surgery->id) }}" class="d-inline" onsubmit="return confirm('هل أنت متأكد من إعادة فتح شيت التصفية لإعادة التقسيم والتعديل؟');">
                    @csrf
                    <input type="hidden" name="additional_operation_id" value="{{ $activeAdditionalOp?->id }}">
                    <input type="hidden" name="surgery_extra_service_id" value="{{ $activeExtraService?->id }}">
                    <button type="submit" class="btn btn-outline-danger shadow-sm fw-bold">
                        <i class="fas fa-unlock me-1"></i> إعادة فتح التقسيم للتعديل
                    </button>
                </form>
            @endif
            <a href="{{ route('accountant.surgeries.index') }}" class="btn btn-outline-secondary shadow-sm">
                <i class="fas fa-arrow-right me-1"></i> العودة للقائمة
            </a>
        </div>
    </div>

    @if($surgery->additionalOperations->isNotEmpty() || $splittableExtraServices->isNotEmpty())
    <!-- 🔀 شريط التبديل والدمج بين العمليات الجراحية وشيتات الخدمات المتفرقة المستقلة داخل نفس الحجز -->
    <div class="card border-primary border-opacity-25 shadow-sm rounded-3 mb-3 bg-light">
        <div class="card-body p-2">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 px-1">
                <div class="small fw-bold text-muted">
                    <i class="fas fa-layer-group text-primary me-1"></i>
                    يحتوي هذا الحجز على {{ 1 + $surgery->additionalOperations->count() + $splittableExtraServices->count() }} شيتات تقسيم مستقلة
                    @if($surgery->additionalOperations->isNotEmpty())
                        (العمليات: <span class="text-primary">{{ number_format($combinedSurgeriesFee, 0) }} د.ع</span>)
                    @endif
                    @if($splittableExtraServices->isNotEmpty())
                        | خدمات مستقلة: <span class="text-info-emphasis">{{ number_format($splittableExtrasPaidTotal, 0) }} د.ع</span>
                    @endif
                </div>
                @if(!$activeAdditionalOp && !$activeExtraService && $surgery->additionalOperations->isNotEmpty() && !$isLocked)
                    <div class="d-flex gap-2">
                        @if($combineOps)
                            <a href="{{ route('accountant.surgeries.review', ['surgery' => $surgery->id, 'combine_ops' => 0]) }}" class="btn btn-xs btn-outline-secondary fw-bold">
                                <i class="fas fa-code-branch me-1"></i> فصل كل عملية بشيت مستقل
                            </a>
                        @else
                            <a href="{{ route('accountant.surgeries.review', ['surgery' => $surgery->id, 'combine_ops' => 1]) }}" class="btn btn-xs btn-success fw-bold shadow-xs">
                                <i class="fas fa-object-group me-1"></i> توحيد وجمع أجرة العمليتين في شيت واحد ({{ number_format($combinedSurgeriesFee, 0) }} د.ع)
                            </a>
                        @endif
                    </div>
                @endif
            </div>
            <div class="row g-2">
                <div class="col-md-6 col-xl-4">
                    <a href="{{ route('accountant.surgeries.review', $surgery->id) }}"
                       class="btn w-100 text-start p-2 border {{ (! $activeAdditionalOp && ! $activeExtraService) ? 'btn-primary text-white shadow-sm' : 'btn-white bg-white text-dark' }}">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold"><i class="fas fa-procedures me-1"></i> {{ $combineOps ? 'شيت موحد (الأساسية + الإضافية):' : 'العملية الأولى (الأساسية):' }} {{ $surgery->surgery_type }}</span>
                            <span class="badge {{ $surgery->settlement ? ($surgery->settlement->status === 'posted' ? 'bg-success' : 'bg-info text-dark') : 'bg-warning text-dark' }}">
                                {{ $surgery->settlement ? ($surgery->settlement->status === 'posted' ? 'مرحلة' : 'مقسمة') : 'بانتظار التقسيم' }}
                            </span>
                        </div>
                        <div class="small mt-1 {{ (! $activeAdditionalOp && ! $activeExtraService) ? 'text-white-50' : 'text-muted' }}">
                            التسعيرة: {{ number_format((float) $surgery->surgery_fee, 0) }} د.ع
                            @if($combineOps)
                                | المدمج بالشيت: {{ number_format($registeredSurgeryFee, 0) }} د.ع
                            @endif
                        </div>
                    </a>
                </div>
                @foreach($surgery->additionalOperations as $idx => $addOpItem)
                    @php
                        $isThisActive = $activeAdditionalOp && (int) $activeAdditionalOp->id === (int) $addOpItem->id;
                        $addOpSettled = $addOpItem->settlement;
                        $isIncludedInPrimary = in_array((int) $addOpItem->id, $primaryIncludedOpIds ?? [], true) || ($combineOps && in_array((int) $addOpItem->id, $includedAdditionalOpIds ?? [], true));
                        $isAddCash = ($addOpItem->coverage_type === 'cash');
                    @endphp
                    <div class="col-md-6 col-xl-4">
                        <a href="{{ route('accountant.surgeries.review', ['surgery' => $surgery->id, 'op_id' => $addOpItem->id]) }}"
                           class="btn w-100 text-start p-2 border {{ $isThisActive ? 'btn-primary text-white shadow-sm' : 'btn-white bg-white text-dark' }}">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-bold"><i class="fas fa-plus-circle me-1"></i> العملية الإضافية #{{ $idx + 2 }}: {{ $addOpItem->surgicalOperation?->name ?? 'عملية إضافية' }}</span>
                                <span class="badge {{ $addOpSettled ? ($addOpSettled->status === 'posted' ? 'bg-success' : 'bg-info text-dark') : ($isIncludedInPrimary ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning text-dark') }}">
                                    {{ $addOpSettled ? ($addOpSettled->status === 'posted' ? 'مرحلة' : 'مقسمة') : ($isIncludedInPrimary ? 'مدمجة بالشيت الموحد' : 'بانتظار التقسيم') }}
                                </span>
                            </div>
                            <div class="small mt-1 {{ ! $isThisActive ? 'text-muted' : 'text-white-50' }}">
                                التسعيرة: {{ number_format((float) $addOpItem->fee, 0) }} د.ع | المسار: {{ $isAddCash ? 'كاش 100%' : 'تأمين/داخلية' }}
                            </div>
                        </a>
                    </div>
                @endforeach
                @foreach($splittableExtraServices as $esItem)
                    @php
                        $isThisEsActive = $activeExtraService && (int) $activeExtraService->id === (int) $esItem->id;
                        $esSettled = $esItem->settlement;
                        $esName = $esItem->name ?: ($esItem->service?->name ?? 'خدمة متفرقة');
                    @endphp
                    <div class="col-md-6 col-xl-4">
                        <a href="{{ route('accountant.surgeries.review', ['surgery' => $surgery->id, 'extra_id' => $esItem->id]) }}"
                           class="btn w-100 text-start p-2 border {{ $isThisEsActive ? 'btn-info text-dark shadow-sm border-info' : 'btn-white bg-white text-dark' }}">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-bold"><i class="fas fa-columns me-1"></i> شيت خدمة: {{ $esName }}</span>
                                <span class="badge {{ $esSettled ? ($esSettled->status === 'posted' ? 'bg-success' : 'bg-primary') : 'bg-warning text-dark' }}">
                                    {{ $esSettled ? ($esSettled->status === 'posted' ? 'مرحلة' : 'مقسمة') : 'بانتظار التقسيم' }}
                                </span>
                            </div>
                            <div class="small mt-1 {{ $isThisEsActive ? 'text-dark' : 'text-muted' }}">
                                المبلغ المسدد: {{ number_format((float) $esItem->actual_paid_amount, 0) }} د.ع | شيت تقسيم مستقل
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    @if($pediatricObservationDoctor)
        <div class="alert alert-info border-0 shadow-sm py-2 px-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <i class="fas fa-baby me-1 text-info-emphasis"></i>
                <strong>طبيب الأطفال المسجل من معاينة الخدج (#{{ $pediatricObservationDoctor['observation_id'] }}):</strong>
                <span class="badge bg-info text-dark ms-1">{{ $pediatricObservationDoctor['name'] }}</span>
                <span class="small text-muted ms-1">({{ $pediatricObservationDoctor['specialization'] }})</span>
            </div>
            <span class="small text-muted">يُقترح تلقائياً عند فتح شيت خدمة متفرقة تخص الأطفال / إنعاش طفل.</span>
        </div>
    @endif

    <!-- 🌟 HERO SURGERY & INSURANCE BANNER (تكبير نوع العملية، سجل التبديل، العمليتين، الأجهزة، والصالة) -->
    <div class="card hero-surgery-banner shadow-sm rounded-3 mb-3">
        <div class="card-body p-3">
            <div class="row align-items-center g-3">
                <div class="col-lg-7">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2 py-1 fs-7">
                            <i class="fas fa-scalpel me-1"></i> {{ $activeAdditionalOp ? 'العملية الإضافية المستقلة بالشيت' : ($combineOps ? 'شيت موحد للعمليتين معاً' : 'العملية الجراحية المسجلة') }}
                        </span>
                        @if($surgery->location || $surgery->operationTheater)
                            <span class="badge bg-dark bg-opacity-10 text-dark border px-2 py-1 fs-7">
                                <i class="fas fa-door-open text-danger me-1"></i>
                                {{ $surgery->location?->name ?? $surgery->operationTheater?->name }}
                                @if($resolvedOrCostCenter)
                                    — مركز كلفة: <strong class="font-monospace">[{{ $resolvedOrCostCenter->code }}] {{ $resolvedOrCostCenter->name }}</strong>
                                @endif
                            </span>
                        @endif
                    </div>
                    <h2 class="fw-bold text-primary mb-1 font-monospace" style="font-size: 1.75rem; letter-spacing: -0.5px;">
                        {{ $activeOperationTitle ?? $surgery->surgery_type }}
                        @if($combineOps && $surgery->additionalOperations->isNotEmpty())
                            <span class="fs-5 text-dark">+ {{ $surgery->additionalOperations->pluck('surgicalOperation.name')->filter()->join(' + ') }}</span>
                        @endif
                    </h2>

                    @if($surgery->previous_surgery_type || $surgery->surgeryTypeChanges->isNotEmpty())
                        <div class="mt-2 p-2 rounded-2 bg-warning bg-opacity-10 border border-warning border-opacity-50 small">
                            <div class="fw-bold text-dark">
                                <i class="fas fa-exchange-alt text-warning me-1"></i> سجل تبديل / تغيير نوع العملية:
                                @if($surgery->previous_surgery_type)
                                    <span class="text-muted text-decoration-line-through">{{ $surgery->previous_surgery_type }}</span>
                                    <i class="fas fa-arrow-left mx-1 text-warning"></i>
                                    <span class="text-primary">{{ $surgery->surgery_type }}</span>
                                @endif
                            </div>
                            @if($surgery->surgeryTypeChanges->isNotEmpty())
                                @foreach($surgery->surgeryTypeChanges->take(3) as $tc)
                                    <div class="text-muted fs-7 mt-1">
                                        • من <strong>{{ $tc->old_type }}</strong> إلى <strong class="text-dark">{{ $tc->new_type }}</strong>
                                        ({{ $tc->changedBy?->name ?? 'مستخدم' }} — {{ $tc->created_at?->format('Y-m-d H:i') }})
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    @endif

                    @if($surgery->additionalOperations->isNotEmpty())
                        <div class="mt-2 d-flex flex-wrap gap-2 small">
                            <span class="badge bg-white text-dark border px-2 py-1">
                                العملية 1: <strong>{{ $surgery->surgery_type }}</strong> ({{ number_format((float) $surgery->surgery_fee, 0) }} د.ع)
                            </span>
                            @foreach($surgery->additionalOperations as $idx => $addOpItem)
                                <span class="badge bg-white text-dark border px-2 py-1">
                                    العملية {{ $idx + 2 }}: <strong>{{ $addOpItem->surgicalOperation?->name ?? 'إضافية' }}</strong> ({{ number_format((float) $addOpItem->fee, 0) }} د.ع)
                                </span>
                            @endforeach
                            <span class="badge bg-primary text-white px-2 py-1">
                                مجموع العمليتين: {{ number_format($combinedSurgeriesFee, 0) }} د.ع
                            </span>
                        </div>
                    @endif

                    @if($surgery->medicalDevices->isNotEmpty())
                        <div class="mt-2 d-flex flex-wrap align-items-center gap-1 small">
                            <span class="fw-bold text-dark me-1"><i class="fas fa-microscope text-warning me-1"></i>الأجهزة المستخدمة ({{ $surgery->medicalDevices->count() }}):</span>
                            @foreach($surgery->medicalDevices as $dev)
                                @php $devFeeTop = (float) ($dev->pivot->price ?? $dev->usage_price ?? 0); @endphp
                                <span class="badge bg-warning bg-opacity-25 text-dark border border-warning border-opacity-50">
                                    {{ $dev->name ?? $dev->device_name }}: <strong>{{ number_format($devFeeTop, 0) }} د.ع</strong>
                                </span>
                            @endforeach
                            <span class="badge bg-dark text-white font-monospace">المجموع: {{ number_format($devicesTotal, 0) }} د.ع</span>
                        </div>
                    @endif

                    <div class="text-muted small d-flex flex-wrap gap-3 align-items-center mt-2">
                        <span><i class="fas fa-user text-secondary me-1"></i> المريض: <strong class="text-dark fs-6">{{ $surgery->patient?->user?->name ?? $surgery->patient?->name ?? 'غير محدد' }}</strong></span>
                        <span><i class="fas fa-id-card text-secondary me-1"></i> الإضبارة / الهوية: <strong class="text-dark">{{ $surgery->patient?->medical_number ?? $surgery->patient?->national_id ?? '-' }}</strong></span>
                        <span><i class="fas fa-tag text-secondary me-1"></i> الدرجة: <span class="badge bg-secondary">{{ $surgery->surgery_classification ?? 'كبرى' }}</span></span>
                    </div>
                </div>
                <div class="col-lg-5 text-lg-end">
                    <small class="text-muted d-block mb-1 fw-semibold">نوع التغطية والضمان الصحي:</small>
                    @if($isHealthInsurance)
                        <div class="p-2 rounded-3 border bg-white shadow-sm d-inline-block text-start">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge px-3 py-1 fs-6 text-white" style="background-color: #6f42c1;">
                                    <i class="fas fa-shield-alt me-1"></i> ضمان صحي وطني: الفئة {{ $insuranceCategory?->code ?? $surgery->policy_category ?? 'H' }}
                                </span>
                                <span class="badge bg-light text-dark border font-monospace">تحمل: {{ $copayPercentage }}%</span>
                            </div>
                            <div class="small text-muted">
                                <strong>توزيع الاستقطاع:</strong> المريض ({{ $copayPercentage }}%) | مطالبة الضمان ({{ 100 - $copayPercentage }}%)
                            </div>
                            <div class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 mt-1 fs-8">
                                <i class="fas fa-lock me-1"></i> استقطاع إلزامي: 15% (6% بنك + 5% ضمان + 4% متفرقة)
                            </div>
                        </div>
                    @elseif($isMoi)
                        <div class="p-2 rounded-3 border bg-white shadow-sm d-inline-block text-start">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="badge bg-dark text-white px-3 py-1 fs-6">
                                    <i class="fas fa-user-shield text-warning me-1"></i> قوى الأمن الداخلي (MOI)
                                </span>
                                <span class="badge bg-warning text-dark border font-monospace">رسوم ضمان: 2%</span>
                            </div>
                            <div class="small text-muted">
                                @if($copayPercentage >= 15)
                                    <span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i> تحمل المريض {{ $copayPercentage }}% (رسوم ضمان الداخلية 2%)</span>
                                @else
                                    <span class="text-primary fw-bold"><i class="fas fa-check-circle me-1"></i> مشمولة بالكامل (تحمل المريض 0 د.ع)</span>
                                @endif
                            </div>
                        </div>
                    @else
                        <div class="p-2 rounded-3 border bg-white shadow-sm d-inline-block text-start">
                            <span class="badge bg-success text-white px-3 py-2 fs-6">
                                <i class="fas fa-money-bill-wave me-1"></i> عملية خاصة / داخلية (نقدي - Cash)
                            </span>
                            <div class="small text-muted mt-1">
                                تسوية نقدية 100% مع الصندوق / الكاشير
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Alerts -->
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 d-flex align-items-center" role="alert">
            <i class="fas fa-check-circle fa-lg me-2"></i>
            <div>{{ session('success') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 d-flex align-items-center" role="alert">
            <i class="fas fa-exclamation-triangle fa-lg me-2"></i>
            <div>{{ session('error') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show shadow-sm border-0 d-flex align-items-center" role="alert">
            <i class="fas fa-exclamation-circle fa-lg me-2"></i>
            <div>{{ session('warning') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($totalPaidInCashier <= 0)
        <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center mb-3 py-3" role="alert">
            <i class="fas fa-exclamation-triangle fa-2x text-warning me-3"></i>
            <div>
                <strong class="d-block fs-6">⚠️ تنبيه مالي: لا توجد وصولات مقبوضة سارية لهذه العملية بالكاشير (المبلغ المقبوض: 0 د.ع)</strong>
                <span class="small text-muted">
                    إما لم يتم تسديد الوصل لدى الكاشير بعد، أو تم إبطال/استرجاع الوصل المالي. تم احتساب المبلغ المقبوض صفراً لعكس الواقع المالي بدقة ومنع توزيع أموال لم تُقبض في الصندوق.
                </span>
            </div>
        </div>
    @endif

    @if(isset($otherPatientSurgeries) && $otherPatientSurgeries->isNotEmpty())
        <div class="alert alert-info border-0 shadow-sm mb-3 py-2">
            <div class="fw-bold small mb-1">
                <i class="fas fa-procedures me-1"></i> تنبيه: توجد حجوزات عمليات أخرى مسجلة لنفس المريض:
            </div>
            <div class="d-flex flex-wrap gap-2 small">
                @foreach($otherPatientSurgeries as $otherSurg)
                    <a href="{{ route('accountant.surgeries.review', $otherSurg->id) }}" class="badge bg-white text-dark border text-decoration-none py-1 px-2">
                        #{{ $otherSurg->id }}: {{ $otherSurg->surgery_type }} ({{ number_format((float) $otherSurg->getTotalSurgeryPatientFee(), 0) }} د.ع) — {{ $otherSurg->scheduled_date ? \Carbon\Carbon::parse($otherSurg->scheduled_date)->format('Y-m-d') : '-' }}
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if(($surgery->billing_status === 'pending_review' || $surgery->devices_billing_status === 'pending_review') && !$isLocked)
        <div class="card border-warning shadow-sm rounded-3 mb-3">
            <div class="card-header bg-warning bg-opacity-25 py-2 px-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold text-dark small">
                    <i class="fas fa-exclamation-circle text-warning me-1"></i>
                    يوجد تعديل بنوع العملية أو الأجهزة بانتظار اعتماد التسعيرة النهائية (Confirm Prices)
                </span>
                @if($surgery->surgicalOperation)
                    <span class="badge bg-dark">السعر القياسي للعملية الحالية: {{ number_format((float) $surgery->surgicalOperation->fee, 0) }} د.ع</span>
                @endif
            </div>
            <div class="card-body p-3">
                <form method="POST" action="{{ route('accountant.surgeries.confirm', $surgery->id) }}">
                    @csrf
                    <input type="hidden" name="redirect_to" value="review">
                    <div class="row g-2 align-items-end">
                        @if($surgery->billing_status === 'pending_review')
                            <div class="col-md-4">
                                <label class="form-label small fw-bold mb-1">تسعيرة العملية الأساسية (د.ع)</label>
                                <input type="number" step="any" min="0" name="surgery_fee" class="form-control form-control-sm fw-bold" value="{{ (float) ($surgery->surgery_fee ?: ($surgery->surgicalOperation?->fee ?? 0)) }}" required>
                            </div>
                            @foreach($surgery->additionalOperations as $addOpItem)
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold mb-1">تسعيرة: {{ $addOpItem->surgicalOperation?->name ?? 'عملية إضافية' }}</label>
                                    <input type="number" step="any" min="0" name="additional_ops[{{ $addOpItem->id }}]" class="form-control form-control-sm" value="{{ (float) $addOpItem->fee }}" required>
                                </div>
                            @endforeach
                        @endif
                        @foreach($surgery->medicalDevices as $dev)
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-1">أجرة جهاز: {{ $dev->name }}</label>
                                <input type="number" step="any" min="0" name="device_prices[{{ $dev->id }}]" class="form-control form-control-sm" value="{{ (float) ($dev->pivot->price ?? $dev->usage_price ?? 0) }}" required>
                            </div>
                        @endforeach
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-warning btn-sm fw-bold w-100">
                                <i class="fas fa-check-circle me-1"></i> اعتماد الأسعار وإرسالها للشيت
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Top Summary Banner (مطابق لترويسة نظام الـ ERP) -->
    <div class="card border-0 shadow-sm rounded-3 mb-3 bg-white">
        <div class="card-body p-3">
            <div class="row g-2 align-items-center">
                <div class="col-md-3">
                    <div class="p-2 border rounded bg-primary bg-opacity-10 text-center">
                        <small class="text-muted d-block fw-bold">أجور العملية المسجلة (المستهدفة بالشيت)</small>
                        <span class="fs-4 fw-bold text-primary font-monospace" id="header_registered_display">{{ number_format($registeredSurgeryFee) }}</span>
                        <small class="text-muted">د.ع</small>
                        @if($surgery->additionalOperations->isNotEmpty())
                            <div class="small text-muted mt-1">إجمالي العمليتين: <strong>{{ number_format($combinedSurgeriesFee, 0) }} د.ع</strong></div>
                        @endif
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-2 border rounded bg-warning bg-opacity-10 text-center">
                        <small class="text-muted d-block fw-bold">{{ $isExtraServiceSheet ? 'المبلغ المسدد للخدمة' : 'المستلم بالكاشير (للشيت النشط)' }}</small>
                        <span class="fs-4 fw-bold text-dark font-monospace" id="header_paid_display">{{ number_format($totalPaidInCashier) }}</span>
                        <small class="text-muted">د.ع</small>
                        @if(! $activeAdditionalOp && ! $activeExtraService && ($splittableExtrasPaidTotal ?? 0) > 0)
                            <div class="small text-info-emphasis mt-1">مفصول لشيتات مستقلة: {{ number_format($splittableExtrasPaidTotal, 0) }} د.ع</div>
                        @endif
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-2 border rounded bg-light text-center">
                        <small class="text-muted d-block">الطبيب الجراح</small>
                        <strong class="text-primary fs-6" id="header_surgeon_display">
                            {{ $surgery->doctor?->user?->name ?? $surgery->surgeon_name ?? 'غير محدد' }}
                        </strong>
                        <small class="text-muted d-block">كود: {{ $surgery->doctor_id ? 'DOC-'.$surgery->doctor_id : '-' }}</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-2 border rounded bg-info bg-opacity-10 text-center">
                        <small class="text-muted d-block fw-bold">الوقت المستغرق بالصالة</small>
                        <span class="fs-5 fw-bold text-info">
                            {{ floor($durationMinutes / 60) }} س و {{ ($durationMinutes % 60) }} د
                        </span>
                        <small class="text-muted d-block">({{ $durationMinutes }} دقيقة مسجلة)</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('accountant.surgeries.settle', $surgery->id) }}" id="settlementForm" onsubmit="return confirmSettlementBalance();">
        @csrf
        <input type="hidden" name="additional_operation_id" value="{{ $activeAdditionalOp?->id }}">
        <input type="hidden" name="surgery_extra_service_id" value="{{ $activeExtraService?->id }}">
        <input type="hidden" name="total_duration_minutes" value="{{ $durationMinutes }}">
        @if($combineOps && ! empty($includedAdditionalOpIds))
            @foreach($includedAdditionalOpIds as $incOpId)
                <input type="hidden" name="included_additional_op_ids[]" value="{{ $incOpId }}">
            @endforeach
        @endif

        @php
            $sheetSurgeonId = $surgery->doctor_id;
            $sheetSurgeonName = $surgery->doctor?->user?->name ?? $surgery->surgeon_name;
            $sheetAnesthId = $surgery->anesthesiologist_id;
            $sheetAnesthName = $surgery->anesthesiologist?->user?->name ?? $surgery->anesthesiologist?->name;

            if ($isExtraServiceSheet) {
                $esTitleLower = mb_strtolower((string) ($activeExtraService->name ?: ($activeExtraService->service?->name ?? '')));
                $isPediatricEs = str_contains($esTitleLower, 'طفل') || str_contains($esTitleLower, 'خدج') || str_contains($esTitleLower, 'وليد') || str_contains($esTitleLower, 'انعاش') || str_contains($esTitleLower, 'إنعاش');

                if ($settlement) {
                    $sheetSurgeonId = $settlement->surgeon_id;
                    $sheetSurgeonName = $settlement->surgeon?->user?->name ?? $settlement->surgeon?->name ?? '';
                    $sheetAnesthId = $settlement->anesthesiologist_id;
                    $sheetAnesthName = $settlement->anesthesiologist?->user?->name ?? $settlement->anesthesiologist?->name ?? '';
                } else {
                    $sheetSurgeonId = ($isPediatricEs && ! empty($pediatricObservationDoctor['doctor_id'])) ? $pediatricObservationDoctor['doctor_id'] : null;
                    $sheetSurgeonName = ($isPediatricEs && ! empty($pediatricObservationDoctor['name'])) ? $pediatricObservationDoctor['name'] : '';
                    $sheetAnesthId = str_contains($esTitleLower, 'pca') ? $surgery->anesthesiologist_id : null;
                    $sheetAnesthName = str_contains($esTitleLower, 'pca') ? ($surgery->anesthesiologist?->user?->name ?? $surgery->anesthesiologist?->name ?? '') : '';
                }
            }
        @endphp

        <!-- 1. Operative Header Card (بيانات الكادر، التخدير، المساعدين مع البحث اللحظي) -->
        <div class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold small">
                    <i class="fas fa-users-gear me-1 text-warning"></i> كادر الصالة والعملية الجراحية (Surgery Operative Team)
                </span>
                <span class="badge bg-light text-dark small">
                    {{ !is_null($surgery->discharged_at) ? 'المريض مخرّج (OUT)' : 'المريض راقد بالردهة (IN)' }}
                </span>
            </div>
            <div class="card-body p-3 bg-light bg-opacity-25">
                <div class="row g-3">
                    <!-- الطبيب الجراح (بحث فوري ذكي) -->
                    <!-- الطبيب الجراح / الطبيب المسؤول (بحث فوري ذكي) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-danger mb-1">
                            <i class="fas fa-stethoscope me-1"></i> {{ $isExtraServiceSheet ? 'الطبيب المسؤول (مثل طبيب الأطفال)' : 'الطبيب الجراح' }} <span class="text-danger">*</span>
                            <small class="text-muted fw-normal">(بحث فوري ذكي)</small>
                        </label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-danger"><i class="fas fa-search text-danger"></i></span>
                            <input type="text" id="surgeon_search_input" class="form-control form-control-sm surgery-active-choice"
                                   placeholder="ابحث باسم الطبيب..." autocomplete="off"
                                   value="{{ $sheetSurgeonName }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <input type="hidden" name="surgeon_id" id="surgeon_id" value="{{ old('surgeon_id', $sheetSurgeonId) }}">
                        </div>
                        <div id="surgeon_dropdown" class="dropdown-menu shadow border-0 w-100 mt-1" style="max-height: 220px; overflow-y: auto; display: none;">
                            @foreach($allDoctors as $doc)
                                <a href="javascript:void(0)" class="dropdown-item py-2 px-3 small doctor-opt"
                                   data-id="{{ $doc->id }}"
                                   data-name="{{ $doc->user?->name ?? $doc->name }}"
                                   data-spec="{{ $doc->specialization ?? 'جراحة' }}">
                                    <div class="fw-bold text-dark">{{ $doc->user?->name ?? $doc->name }}</div>
                                    <div class="text-muted fs-7">{{ $doc->specialization ?? 'جراحة' }}</div>
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- طبيب التخدير (بحث فوري ذكي) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-danger mb-1">
                            <i class="fas fa-syringe me-1"></i> طبيب التخدير
                            <small class="text-muted fw-normal">(بحث فوري ذكي)</small>
                        </label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-danger"><i class="fas fa-search text-danger"></i></span>
                            <input type="text" id="anesthesia_search_input" class="form-control form-control-sm surgery-active-choice"
                                   placeholder="ابحث باسم طبيب التخدير..." autocomplete="off"
                                   value="{{ $sheetAnesthName }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <input type="hidden" name="anesthesiologist_id" id="anesthesiologist_id" value="{{ old('anesthesiologist_id', $sheetAnesthId) }}">
                        </div>
                        <div id="anesthesia_dropdown" class="dropdown-menu shadow border-0 w-100 mt-1" style="max-height: 220px; overflow-y: auto; display: none;">
                            <a href="javascript:void(0)" class="dropdown-item py-2 px-3 small text-muted anes-opt" data-id="" data-name="">
                                -- غير محدد --
                            </a>
                            @foreach($anesthesiologists as $doc)
                                <a href="javascript:void(0)" class="dropdown-item py-2 px-3 small anes-opt"
                                   data-id="{{ $doc->id }}"
                                   data-name="{{ $doc->user?->name ?? $doc->name }}"
                                   data-spec="{{ $doc->specialization ?? 'تخدير' }}">
                                    <div class="fw-bold text-dark">{{ $doc->user?->name ?? $doc->name }}</div>
                                    <div class="text-muted fs-7">{{ $doc->specialization ?? 'تخدير' }}</div>
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- نوع التخدير -->
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-danger mb-1">
                            <i class="fas fa-mask-ventilator me-1"></i> نوع التخدير
                        </label>
                        <select name="anesthesia_type" class="form-select form-select-sm surgery-active-choice" {{ $isLocked ? 'disabled' : '' }}>
                            <option value="تخدير عام" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير عام') ? 'selected' : '' }}>تخدير عام (General)</option>
                            <option value="تخدير نصفي" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير نصفي') ? 'selected' : '' }}>تخدير نصفي (Spinal/Epidural)</option>
                            <option value="تخدير موضعي" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير موضعي') ? 'selected' : '' }}>تخدير موضعي (Local)</option>
                            <option value="تخدير كتلي/إحصاري" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير كتلي/إحصاري') ? 'selected' : '' }}>تخدير كتلي (Block / TAP Block)</option>
                            <option value="تسكين ومراقبة" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تسكين ومراقبة') ? 'selected' : '' }}>تسكين ومراقبة (Sedation)</option>
                        </select>
                    </div>

                    <!-- مساعد الجراح (من قائمة surgical-assistants مع بحث ذكي) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-danger mb-1">
                            <i class="fas fa-user-nurse me-1"></i> مساعد الجراح
                            <a href="{{ url('/surgical-assistants') }}" target="_blank" class="text-decoration-none fs-7 ms-1 text-danger" title="إدارة المساعدين">
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="surgical_assistant_name" id="surgical_assistant_input" class="form-control form-control-sm surgery-active-choice"
                                   placeholder="اختر أو اكتب مساعد الجراح..." autocomplete="off"
                                   value="{{ old('surgical_assistant_name', $surgery->surgical_assistant_name) }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <button class="btn btn-outline-danger dropdown-toggle" type="button" data-bs-toggle="dropdown" {{ $isLocked ? 'disabled' : '' }}></button>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0" style="max-height: 200px; overflow-y: auto;">
                                @php
                                    $surgAssts = $surgicalAssistants->where('type', 'surgical');
                                @endphp
                                @forelse($surgAssts as $sa)
                                    <li><a class="dropdown-item small" href="javascript:void(0)" onclick="selectAssistant('surgical', '{{ $sa->name }}')">{{ $sa->name }}</a></li>
                                @empty
                                    <li><span class="dropdown-item small text-muted">لا يوجد مساعدون مسجلون</span></li>
                                @endforelse
                            </ul>
                        </div>
                    </div>

                    <!-- مساعد التخدير (من قائمة surgical-assistants) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-danger mb-1">
                            <i class="fas fa-syringe me-1"></i> مساعد التخدير
                            <a href="{{ url('/surgical-assistants') }}" target="_blank" class="text-decoration-none fs-7 ms-1 text-danger">
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="anesthesia_assistant_name" id="anesthesia_assistant_input" class="form-control form-control-sm surgery-active-choice"
                                   placeholder="اختر أو اكتب مساعد التخدير..." autocomplete="off"
                                   value="{{ old('anesthesia_assistant_name', $surgery->anesthesia_assistant_name) }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <button class="btn btn-outline-danger dropdown-toggle" type="button" data-bs-toggle="dropdown" {{ $isLocked ? 'disabled' : '' }}></button>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0" style="max-height: 200px; overflow-y: auto;">
                                @php
                                    $anesAssts = $surgicalAssistants->where('type', 'anesthesia');
                                @endphp
                                @forelse($anesAssts as $sa)
                                    <li><a class="dropdown-item small" href="javascript:void(0)" onclick="selectAssistant('anesthesia', '{{ $sa->name }}')">{{ $sa->name }}</a></li>
                                @empty
                                    <li><span class="dropdown-item small text-muted">لا يوجد مساعدون مسجلون</span></li>
                                @endforelse
                            </ul>
                        </div>
                    </div>

                    <!-- معين الصالة / القابلة (من قائمة surgical-assistants) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-danger mb-1">
                            <i class="fas fa-hand-holding-medical me-1"></i> معين الصالة / القابلة
                            <a href="{{ url('/surgical-assistants') }}" target="_blank" class="text-decoration-none fs-7 ms-1 text-danger">
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="theater_attendant_name" id="theater_attendant_input" class="form-control form-control-sm surgery-active-choice"
                                   placeholder="اختر أو اكتب معين الصالة / القابلة..." autocomplete="off"
                                   value="{{ old('theater_attendant_name', $surgery->theater_attendant_name) }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <button class="btn btn-outline-danger dropdown-toggle" type="button" data-bs-toggle="dropdown" {{ $isLocked ? 'disabled' : '' }}></button>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0" style="max-height: 200px; overflow-y: auto;">
                                @php
                                    $attendants = $surgicalAssistants->where('type', 'theater_attendant');
                                @endphp
                                @forelse($attendants as $sa)
                                    <li><a class="dropdown-item small" href="javascript:void(0)" onclick="selectAssistant('attendant', '{{ $sa->name }}')">{{ $sa->name }}</a></li>
                                @empty
                                    <li><span class="dropdown-item small text-muted">لا يوجد مسجلون</span></li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 1.5 Collapsible Section: الملاحظات الجراحية واستخدام الأجهزة (Surgical Notes & Medical Devices) -->
        <div class="card border-0 shadow-sm rounded-3 mb-3 border-start border-danger border-4">
            <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center"
                 data-bs-toggle="collapse" data-bs-target="#surgicalNotesAndDevicesCollapse" style="cursor: pointer;">
                <span class="fw-bold text-dark">
                    <i class="fas fa-clipboard-list text-danger me-2"></i>
                    الملاحظات الجراحية واستخدام الأجهزة (Surgical Notes & Medical Devices)
                </span>
                <div class="d-flex align-items-center gap-2">
                    @if($surgery->medicalDevices->isNotEmpty())
                        <span class="badge bg-warning text-dark"><i class="fas fa-microscope me-1"></i> {{ $surgery->medicalDevices->count() }} أجهزة</span>
                    @endif
                    <span class="btn btn-sm btn-outline-danger py-0 px-2 fs-7">
                        <i class="fas fa-chevron-down"></i> عرض / إخفاء
                    </span>
                </div>
            </div>
            <div class="collapse show" id="surgicalNotesAndDevicesCollapse">
                <div class="card-body p-3 bg-light bg-opacity-25">
                    <div class="row g-3">
                        <!-- ملاحظات الجراحة ومساعد الجراح -->
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-white h-100 shadow-sm">
                                <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
                                    <strong class="text-danger small">
                                        <i class="fas fa-user-nurse me-1"></i> ملاحظات الجراحة ومساعد الجراح
                                    </strong>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle fs-7">
                                        {{ $surgery->surgical_assistant_name ?: 'مساعد الجراح' }}
                                    </span>
                                </div>
                                <div class="small text-secondary" style="min-height: 60px; white-space: pre-line;">
                                    {{ $surgery->operationTheaterStation?->procedure_notes 
                                       ?? $surgery->operationTheaterStation?->notes 
                                       ?? $surgery->surgical_notes 
                                       ?? $surgery->notes 
                                       ?? 'لا توجد ملاحظات جراحية مسجلة من الصالة.' }}
                                </div>
                            </div>
                        </div>

                        <!-- ملاحظات التخدير ومساعد التخدير -->
                        <div class="col-md-6">
                            <div class="p-3 border rounded-3 bg-white h-100 shadow-sm">
                                <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
                                    <strong class="text-info small">
                                        <i class="fas fa-syringe me-1"></i> ملاحظات التخدير ومساعد التخدير
                                    </strong>
                                    <span class="badge bg-info-subtle text-info border border-info-subtle fs-7">
                                        {{ $surgery->anesthesia_assistant_name ?: 'مساعد التخدير' }}
                                    </span>
                                </div>
                                <div class="small text-secondary" style="min-height: 60px; white-space: pre-line;">
                                    {{ $surgery->anesthesiaStation?->notes 
                                       ?? $surgery->anesthesia_notes 
                                       ?? 'لا توجد ملاحظات تخدير مسجلة من محطة التخدير.' }}
                                </div>
                            </div>
                        </div>

                        <!-- الأجهزة والتقنيات الطبية المستخدمة بالصالة -->
                        <div class="col-12">
                            <div class="border rounded-3 bg-white p-3 shadow-sm">
                                <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
                                    <strong class="text-dark small">
                                        <i class="fas fa-microscope text-warning me-1"></i> الأجهزة والتقنيات المستخدمة في صالة العمليات (OR Medical Devices)
                                    </strong>
                                    <span class="badge bg-secondary font-monospace">{{ $surgery->medicalDevices->count() }} جهاز</span>
                                </div>
                                @if($surgery->medicalDevices->isNotEmpty())
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered table-hover mb-0 text-start small">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>الجهاز / التقنية</th>
                                                    <th>الكود</th>
                                                    <th>كلفة الاستخدام المسجلة</th>
                                                    <th>حالة الباقة والشمول</th>
                                                    <th>الحالة التشغيلية</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($surgery->medicalDevices as $dev)
                                                    @php
                                                        $devFee = (float) ($dev->pivot->price ?? $dev->usage_price ?? 0);
                                                    @endphp
                                                    <tr>
                                                        <td class="fw-bold">{{ $dev->name ?? $dev->device_name }}</td>
                                                        <td><code>{{ $dev->code ?? 'DEV' }}</code></td>
                                                        <td class="text-primary fw-bold font-monospace">{{ number_format($devFee) }} د.ع</td>
                                                        <td>
                                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                                <i class="fas fa-exclamation-triangle me-1"></i> مشمولة بالباقة (استقطاع من العملية)
                                                            </span>
                                                        </td>
                                                        <td><span class="badge bg-success">تم الاستخدام</span></td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <div class="text-muted small text-center py-2">
                                        <i class="fas fa-info-circle me-1"></i> لم يتم تسجيل أجهزة أو نواظير مستخدمة في محطة الصالة لهذه العملية.
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. The Unified ERP Financial Settlement Sheet (شيت الاحتساب والتوزيع المالي الموحد) -->
        @php
            // أجور العملية المسجلة هي المستهدفة بالتوزيع في الشيت المالي
            $defaultTotalPaid = $registeredSurgeryFee > 0 ? $registeredSurgeryFee : ($totalPaidInCashier > 0 ? $totalPaidInCashier : $totalSurgeryFee);

            // الفحوصات والخدمات المشمولة بالباقة فقط تُقتطع افتراضياً من أتعاب العملية؛ المنفصلة تُسدد خارج الشيت
            $packageLabTotal = ($activeAdditionalOp || $isExtraServiceSheet)
                ? 0.0
                : (float) $surgery->labTests->where('is_package_included', true)->sum(
                    fn ($lt) => (float) (($lt->included_deductible_price ?? 0) > 0 ? $lt->included_deductible_price : ($lt->labTest?->price ?? 0))
                );
            $packageRadTotal = ($activeAdditionalOp || $isExtraServiceSheet)
                ? 0.0
                : (float) $surgery->radiologyTests->where('is_package_included', true)->sum(
                    fn ($rt) => (float) (($rt->included_deductible_price ?? 0) > 0 ? $rt->included_deductible_price : ($rt->radiologyType?->base_price ?? 0))
                );
            $packageExtraServicesTotal = ($activeAdditionalOp || $isExtraServiceSheet)
                ? 0.0
                : (float) $surgery->extraServices->where('is_package_included', true)->sum(
                    fn ($es) => (float) $es->effective_deductible_amount
                );

            if ($settlement) {
                $dist = $settlement->getNormalizedDistribution();
                $defaultTotalPaid = (float) $dist['total_amount'];
                $initSurgeonShare = (float) $dist['surgeon_share'];
                $initAnesthesiaShare = (float) $dist['anesthesiologist_share'];
                $initAssistantShare = (float) $dist['surgical_assistant_share'];
                $initAnesAssistantShare = (float) $dist['anesthesia_assistant_share'];
                $initAttendantShare = (float) $dist['theater_attendant_share'];
                $initDevicesCost = (float) $dist['devices_cost'];
                $initLabCost = (float) $dist['lab_cost_share'];
                $initRadCost = (float) $dist['radiology_cost_share'];
                $initOrConsumables = (float) $dist['consumables_cost'];
                $initOtherFees = (float) $dist['other_fees'];
                $initRoomFee = (float) $dist['room_fee'];
                $valHiBank = (float) $dist['hi_bank_loan_interest'];
                $valHiProfit = (float) $dist['hi_insurance_profit'];
                $valHiMisc = (float) $dist['hi_misc_revenue'];
                $valMoiFee = (float) $dist['moi_fee_amount'];
                $savedCompanyCreditors = $dist['company_creditors'] ?? [];
                $savedExtraStaff = $dist['extra_staff'] ?? [];
                $savedExtraLineItems = $dist['extra_line_items'] ?? [];
                $initOrFee = (float) $dist['or_fee'];
                $initHospitalShare = (float) $dist['hospital_share'];
            } elseif ($isExtraServiceSheet) {
                $initSurgeonShare = 0;
                $initAnesthesiaShare = 0;
                $initAssistantShare = 0;
                $initAnesAssistantShare = 0;
                $initAttendantShare = 0;
                $initDevicesCost = 0;
                $initLabCost = 0;
                $initRadCost = 0;
                $initOrConsumables = 0;
                $initOtherFees = 0;
                $initRoomFee = 0;
                $valHiBank = 0;
                $valHiProfit = 0;
                $valHiMisc = 0;
                $valMoiFee = 0;
                $savedCompanyCreditors = [];
                $savedExtraStaff = [];
                $savedExtraLineItems = [];
                $initOrFee = 0;
                $initHospitalShare = $defaultTotalPaid;
            } else {
                $initSurgeonShare = $defaultTotalPaid > 0 ? max(0, $defaultTotalPaid * 0.45) : 0;
                $initAnesthesiaShare = $defaultTotalPaid > 0 ? max(0, $defaultTotalPaid * 0.15) : 0;
                $initAssistantShare = $defaultTotalPaid > 0 ? 30000 : 0;
                $initAnesAssistantShare = $defaultTotalPaid > 0 ? 20000 : 0;
                $initAttendantShare = $defaultTotalPaid > 0 ? 10000 : 0;
                $initDevicesCost = $devicesTotal;
                $initLabCost = $packageLabTotal;
                $initRadCost = $packageRadTotal;
                $initOrConsumables = $totalOrConsumablesCost + $totalWardConsumablesCost;
                $initOtherFees = $packageExtraServicesTotal;
                $initRoomFee = $roomFee;
                $valHiBank = $hiBankLoanInterest;
                $valHiProfit = $hiInsuranceProfit;
                $valHiMisc = $hiMiscRevenue;
                $valMoiFee = $moiFeeAmount;
                $savedCompanyCreditors = [];
                $savedExtraStaff = [];
                $savedExtraLineItems = [];
                $initOrFee = $defaultTotalPaid > 0 ? max(0, $defaultTotalPaid * 0.20) : 0;
                $initHospitalShare = 0;
            }

            $orCostCenterText = $resolvedOrCostCenter
                ? ($resolvedOrCostCenter->code.' ('.$resolvedOrCostCenter->name.')')
                : '111 (صالة العمليات)';
            $extraStaffIdxCounter = 0;
            $extraLineIdxCounter = 0;
        @endphp

        <div class="card border-0 shadow-sm rounded-3 mb-4 border-top border-primary border-3">
            <div class="card-header bg-white py-3 px-3 d-flex flex-wrap justify-content-between align-items-center">
                <div>
                    <h5 class="fw-bold mb-0 text-dark">
                        <i class="fas fa-coins text-warning me-2"></i>
                        شيت الاحتساب والتوزيع المالي للعملية (طبق الأصل لنموذج الـ ERP الموحد)
                    </h5>
                    <small class="text-muted">
                        جميع الحسابات ومراكز الكلفة والخدمات الإضافية والتحاليل مدمجة في شيت واحد - الأسعار والحصص قابلة للتعديل
                    </small>
                </div>
                <div class="d-flex align-items-center gap-2 mt-2 mt-md-0">
                    @if(!$isLocked)
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="autoSuggestDistribution()">
                            <i class="fas fa-magic me-1"></i> احتساب مقترح تلقائي
                        </button>
                    @endif
                    <span class="badge bg-dark px-3 py-2 fs-6">
                        أجور العملية المستهدفة للتوزيع: <span id="display_total_paid">{{ number_format($defaultTotalPaid) }}</span> د.ع
                    </span>
                </div>
            </div>

            <div class="card-body p-0">
                <input type="hidden" name="total_patient_fee" value="{{ $totalSurgeryFee }}">
                <input type="hidden" name="total_paid_amount" id="total_paid_amount" value="{{ $defaultTotalPaid }}">

                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0 text-nowrap text-center">
                        <thead class="table-dark text-white small">
                            <tr>
                                <th style="width: 45px;">#</th>
                                <th class="text-start ps-3">الوصف وبند التوزيع المالي</th>
                                <th>الحساب / المستفيد</th>
                                <th>رقم الحساب (الشجرة)</th>
                                <th>مركز الكلفة</th>
                                <th style="width: 140px;">التفاصيل والملحقات</th>
                                <th style="width: 220px;">المبلغ بالدينار (د.ع)</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <!-- 1. حصة الطبيب الجراح -->
                            <tr class="table-primary bg-opacity-10">
                                <td class="fw-bold">1</td>
                                <td class="text-start ps-3 fw-bold text-primary">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><i class="fas fa-user-md me-1"></i> حصة الطبيب الجراح</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-0" onclick="addExtraStaffRow('surgeon')" title="إضافة جراح ثانٍ / مشارك">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2" id="surgeon_account_display">
                                    {{ $sheetSurgeonName ?: ($isExtraServiceSheet ? 'الطبيب المسؤول (اختياري)' : 'الجراح') }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">232141</span></td>
                                <td>{{ $orCostCenterText }}</td>
                                <td class="text-muted fs-7">صافي أتعاب الجراح</td>
                                <td>
                                    <input type="number" step="any" min="0" name="surgeon_share" id="surgeon_share"
                                           class="form-control form-control-sm text-center fw-bold text-primary sheet-input"
                                           value="{{ $initSurgeonShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraStaff)->where('role', 'surgeon') as $sRow)
                                @php $sIdx = $extraStaffIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-staff-row', ['idx' => $sIdx, 'row' => $sRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_staff_surgeon" class="d-none"></tr>

                            <!-- 2. حصة المخدر -->
                            <tr>
                                <td class="fw-bold">2</td>
                                <td class="text-start ps-3 fw-bold text-info">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><i class="fas fa-syringe me-1"></i> حصة طبيب التخدير</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-info rounded-pill px-2 py-0" onclick="addExtraStaffRow('anesthesiologist')" title="إضافة طبيب تخدير ثانٍ">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2" id="anesthesia_account_display">
                                    {{ $sheetAnesthName ?: 'طبيب التخدير' }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">232141</span></td>
                                <td>{{ $orCostCenterText }}</td>
                                <td class="text-muted fs-7">صافي أتعاب التخدير</td>
                                <td>
                                    <input type="number" step="any" min="0" name="anesthesiologist_share" id="anesthesiologist_share"
                                           class="form-control form-control-sm text-center fw-bold text-info sheet-input"
                                           value="{{ $initAnesthesiaShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraStaff)->where('role', 'anesthesiologist') as $sRow)
                                @php $sIdx = $extraStaffIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-staff-row', ['idx' => $sIdx, 'row' => $sRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_staff_anesthesiologist" class="d-none"></tr>

                            <!-- 3. حصة مساعد الجراح -->
                            <tr>
                                <td class="fw-bold">3</td>
                                <td class="text-start ps-3">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span>حصة مساعد الجراح</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0" onclick="addExtraStaffRow('surgical_assistant')" title="إضافة مساعد جراح ثانٍ">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2" id="surg_asst_display">
                                    {{ $surgery->surgical_assistant_name ?: 'سلة مساعد الجراح' }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">232141</span></td>
                                <td>{{ $orCostCenterText }}</td>
                                <td class="text-muted fs-7">مساعد الصالة</td>
                                <td>
                                    <input type="number" step="any" min="0" name="surgical_assistant_share" id="surgical_assistant_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initAssistantShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraStaff)->where('role', 'surgical_assistant') as $sRow)
                                @php $sIdx = $extraStaffIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-staff-row', ['idx' => $sIdx, 'row' => $sRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_staff_surgical_assistant" class="d-none"></tr>

                            <!-- 4. حصة مساعد التخدير -->
                            <tr>
                                <td class="fw-bold">4</td>
                                <td class="text-start ps-3">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span>حصة مساعد التخدير</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0" onclick="addExtraStaffRow('anesthesia_assistant')" title="إضافة مساعد تخدير ثانٍ">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2" id="anes_asst_display">
                                    {{ $surgery->anesthesia_assistant_name ?: 'سلة مساعد التخدير' }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">232141</span></td>
                                <td>{{ $orCostCenterText }}</td>
                                <td class="text-muted fs-7">مساعد تخدير</td>
                                <td>
                                    <input type="number" step="any" min="0" name="anesthesia_assistant_share" id="anesthesia_assistant_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initAnesAssistantShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraStaff)->where('role', 'anesthesia_assistant') as $sRow)
                                @php $sIdx = $extraStaffIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-staff-row', ['idx' => $sIdx, 'row' => $sRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_staff_anesthesia_assistant" class="d-none"></tr>

                            <!-- 5. حصة معين الصالة / القابلة -->
                            <tr>
                                <td class="fw-bold">5</td>
                                <td class="text-start ps-3">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span>معين الصالة / القابلة المأذونة</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0" onclick="addExtraStaffRow('theater_attendant')" title="إضافة معين صالة / قابلة إضافية">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2" id="attendant_display">
                                    {{ $surgery->theater_attendant_name ?: 'سلة معين الصالة / القابلات' }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">232141</span></td>
                                <td>{{ $orCostCenterText }}</td>
                                <td class="text-muted fs-7">تمريض الصالة</td>
                                <td>
                                    <input type="number" step="any" min="0" name="theater_attendant_share" id="theater_attendant_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initAttendantShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraStaff)->where('role', 'theater_attendant') as $sRow)
                                @php $sIdx = $extraStaffIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-staff-row', ['idx' => $sIdx, 'row' => $sRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_staff_theater_attendant" class="d-none"></tr>

                            <!-- 6. الناظور الجراحي، التاب بلوك والأجهزة التخصصية (قابلة للتعديل والتقسيم) -->
                            <tr class="table-warning bg-opacity-10">
                                <td class="fw-bold">6</td>
                                <td class="text-start ps-3 fw-bold text-dark">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><i class="fas fa-microscope text-warning me-1"></i> الأجهزة والتقنيات التخصصية (ناظور / TAP Block / PCA)</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-dark rounded-pill px-2 py-0" onclick="addExtraLineItemRow('devices')" title="إضافة جهاز أو تقنية إضافية">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2">إيراد استخدام أجهزة العمليات</td>
                                <td><span class="badge bg-secondary font-monospace">4312112</span></td>
                                <td>113 (قسم النواظير)</td>
                                <td>
                                    @if($surgery->medicalDevices->isNotEmpty())
                                        <button class="btn btn-xs btn-outline-warning text-dark py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#devicesCollapse">
                                            <i class="fas fa-sliders me-1"></i> الأجهزة ({{ $surgery->medicalDevices->count() }})
                                        </button>
                                    @else
                                        <span class="text-muted fs-7">لا توجد ملحقات</span>
                                    @endif
                                </td>
                                <td>
                                    <input type="number" step="any" min="0" name="devices_cost" id="devices_cost"
                                           class="form-control form-control-sm text-center fw-bold sheet-input"
                                           value="{{ $initDevicesCost }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraLineItems)->where('category', 'devices') as $lRow)
                                @php $lIdx = $extraLineIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-line-row', ['idx' => $lIdx, 'row' => $lRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_line_devices" class="d-none"></tr>
                            @if($surgery->medicalDevices->isNotEmpty())
                                <tr class="collapse" id="devicesCollapse">
                                    <td colspan="7" class="p-2 bg-warning bg-opacity-10">
                                        <div class="table-responsive">
                                            <table class="table table-xs table-bordered bg-white mb-0 text-start small">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>اسم الجهاز / الإجراء التخصصي</th>
                                                        <th>الكود</th>
                                                        <th>السعر المسجل</th>
                                                        <th>حالة الباقة</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($surgery->medicalDevices as $dev)
                                                        @php
                                                            $devFee = (float) ($dev->pivot->price ?? $dev->usage_price ?? 0);
                                                        @endphp
                                                        <tr>
                                                            <td class="fw-bold">{{ $dev->name ?? $dev->device_name }}</td>
                                                            <td><code>{{ $dev->code ?? 'DEV' }}</code></td>
                                                            <td class="text-primary fw-bold">{{ number_format($devFee) }} د.ع</td>
                                                            <td><span class="badge bg-info">أجهزة تخصصية</span></td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 7. التحاليل والفحوصات المخبرية (مجموع مدمج مع Collapse وقابل لتعديل السعر) -->
                            <tr>
                                <td class="fw-bold">7</td>
                                <td class="text-start ps-3 fw-bold text-danger">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><i class="fas fa-vial text-danger me-1"></i> التحاليل والفحوصات المخبرية</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-danger rounded-pill px-2 py-0" onclick="addExtraLineItemRow('lab')" title="إضافة بند مختبر إضافي">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2">إيراد قسم المختبر المركزي</td>
                                <td><span class="badge bg-secondary font-monospace">4312121</span></td>
                                <td>21 (المختبر)</td>
                                <td>
                                    @if($surgery->labTests->isNotEmpty())
                                        <button class="btn btn-xs btn-outline-danger py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#labCollapse">
                                            <i class="fas fa-list me-1"></i> الفحوصات ({{ $surgery->labTests->count() }})
                                        </button>
                                    @else
                                        <span class="text-muted fs-7">لا توجد تحاليل</span>
                                    @endif
                                </td>
                                <td>
                                    <!-- سعر المختبر مدمج وقابل للتعديل حسب الاتفاق -->
                                    <input type="number" step="any" min="0" name="other_fees_lab" id="lab_cost_input"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initLabCost }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraLineItems)->where('category', 'lab') as $lRow)
                                @php $lIdx = $extraLineIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-line-row', ['idx' => $lIdx, 'row' => $lRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_line_lab" class="d-none"></tr>
                            @if($surgery->labTests->isNotEmpty())
                                <tr class="collapse" id="labCollapse">
                                    <td colspan="7" class="p-2 bg-light">
                                        <div class="table-responsive">
                                            <table class="table table-xs table-bordered bg-white mb-0 text-start small">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>اسم الفحص المختبري</th>
                                                        <th>السعر</th>
                                                        <th>المسدد بالكاشير</th>
                                                        <th>حالة الباقة والشمول</th>
                                                        <th>حالة الدفع</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($surgery->labTests as $lt)
                                                        <tr>
                                                             <td>{{ $lt->labTest?->name ?? 'تحليل مختبري' }}</td>
                                                             <td>{{ number_format($lt->price) }} د.ع</td>
                                                             <td class="text-success fw-bold">{{ number_format($lt->paid_amount) }} د.ع</td>
                                                             <td>
                                                                 @if($lt->is_package_included)
                                                                     <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                                         <i class="fas fa-exclamation-triangle me-1"></i> مشمولة بالباقة (استقطاع من العملية)
                                                                     </span>
                                                                 @else
                                                                     <span class="badge bg-secondary-subtle text-secondary border">منفصلة (تُسدد بحساب مستقل)</span>
                                                                 @endif
                                                             </td>
                                                             <td>
                                                                 <span class="badge {{ $lt->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">
                                                                     {{ $lt->payment_status === 'paid' ? 'مسدد' : 'معلق' }}
                                                                 </span>
                                                             </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 8. الفحوصات الإشعاعية والسونار (مجموع مدمج مع Collapse) -->
                            <tr>
                                <td class="fw-bold">8</td>
                                <td class="text-start ps-3 fw-bold text-primary">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><i class="fas fa-x-ray text-primary me-1"></i> الفحوصات الإشعاعية والسونار (الأشعة)</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-0" onclick="addExtraLineItemRow('radiology')" title="إضافة بند أشعة إضافي">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2">إيراد قسم الأشعة والتصوير</td>
                                <td><span class="badge bg-secondary font-monospace">4312131</span></td>
                                <td>22 (الأشعة)</td>
                                <td>
                                    @if($surgery->radiologyTests->isNotEmpty())
                                        <button class="btn btn-xs btn-outline-primary py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#radCollapse">
                                            <i class="fas fa-list me-1"></i> الأشعة ({{ $surgery->radiologyTests->count() }})
                                        </button>
                                    @else
                                        <span class="text-muted fs-7">لا توجد أشعة</span>
                                    @endif
                                </td>
                                <td>
                                    <input type="number" step="any" min="0" name="radiology_cost_share" id="radiology_cost_input"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initRadCost }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraLineItems)->where('category', 'radiology') as $lRow)
                                @php $lIdx = $extraLineIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-line-row', ['idx' => $lIdx, 'row' => $lRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_line_radiology" class="d-none"></tr>
                            @if($surgery->radiologyTests->isNotEmpty())
                                <tr class="collapse" id="radCollapse">
                                    <td colspan="7" class="p-2 bg-light">
                                        <div class="table-responsive">
                                            <table class="table table-xs table-bordered bg-white mb-0 text-start small">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>نوع الفحص الشعاعي</th>
                                                        <th>السعر</th>
                                                        <th>المسدد بالكاشير</th>
                                                        <th>حالة الباقة والشمول</th>
                                                        <th>الحالة</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($surgery->radiologyTests as $rt)
                                                        <tr>
                                                            <td>{{ $rt->radiologyType?->name ?? 'فحص أشعة' }}</td>
                                                            <td>{{ number_format($rt->price) }} د.ع</td>
                                                            <td class="text-success fw-bold">{{ number_format($rt->paid_amount) }} د.ع</td>
                                                            <td>
                                                                @if($rt->is_package_included)
                                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                                        <i class="fas fa-exclamation-triangle me-1"></i> مشمولة بالباقة (استقطاع من العملية)
                                                                    </span>
                                                                @else
                                                                    <span class="badge bg-secondary-subtle text-secondary border">منفصلة (تُسدد بحساب مستقل)</span>
                                                                @endif
                                                            </td>
                                                            <td><span class="badge bg-success">مسدد</span></td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 9. كلفة المواد والمستلزمات الطبية المستهلكة (صالة وردهات مع Collapse) -->
                            <tr>
                                <td class="fw-bold">9</td>
                                <td class="text-start ps-3">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><i class="fas fa-boxes-stacked text-secondary me-1"></i> كلفة المواد والمستلزمات المستخدمة (الصالة والردهة)</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0" onclick="addExtraLineItemRow('consumables')" title="إضافة بند مستلزمات إضافي">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2">استرداد كلفة مواد العمليات</td>
                                <td><span class="badge bg-secondary font-monospace">3263</span></td>
                                <td>{{ $orCostCenterText }}</td>
                                <td>
                                    @php
                                        $totalConsCount = $orConsumables->count() + $wardConsumables->count();
                                    @endphp
                                    @if($totalConsCount > 0)
                                        <button class="btn btn-xs btn-outline-secondary py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#consumablesCollapse">
                                            <i class="fas fa-box-archive me-1"></i> المواد ({{ $totalConsCount }})
                                        </button>
                                    @else
                                        <span class="text-muted fs-7">لم تسجل مواد</span>
                                    @endif
                                </td>
                                <td>
                                    <input type="number" step="any" min="0" name="or_consumables_cost" id="or_consumables_cost"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initOrConsumables }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraLineItems)->where('category', 'consumables') as $lRow)
                                @php $lIdx = $extraLineIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-line-row', ['idx' => $lIdx, 'row' => $lRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_line_consumables" class="d-none"></tr>
                            @if($totalConsCount > 0)
                                <tr class="collapse" id="consumablesCollapse">
                                    <td colspan="7" class="p-2 bg-light">
                                        <div class="row g-2 text-start">
                                            <div class="col-md-6">
                                                <div class="border rounded p-2 bg-white">
                                                    <span class="fw-bold small text-primary d-block mb-1">مواد صالة العمليات (كلفة: {{ number_format($totalOrConsumablesCost) }} د.ع)</span>
                                                    <div style="max-height: 150px; overflow-y: auto;">
                                                        @foreach($orConsumables as $item)
                                                            <div class="d-flex justify-content-between border-bottom py-1 fs-7">
                                                                <span>{{ $item['name'] }} ({{ $item['quantity'] }} {{ $item['unit'] }})</span>
                                                                <span class="fw-bold">{{ number_format($item['total_cost']) }} د.ع</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="border rounded p-2 bg-white">
                                                    <span class="fw-bold small text-info d-block mb-1">علاجات ومستلزمات الردهة (كلفة: {{ number_format($totalWardConsumablesCost) }} د.ع)</span>
                                                    <div style="max-height: 150px; overflow-y: auto;">
                                                        @foreach($wardConsumables as $item)
                                                            <div class="d-flex justify-content-between border-bottom py-1 fs-7">
                                                                <span>{{ $item['name'] }} ({{ $item['quantity'] }} {{ $item['unit'] }})</span>
                                                                <span class="fw-bold">{{ number_format($item['total_cost']) }} د.ع</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 10. الإضافات ومتفرقات الكاشير (فتح طبلة، مفرش، خدمات إضافية من /admin/extra-services) -->
                            <tr class="table-info bg-opacity-10">
                                <td class="fw-bold">10</td>
                                <td class="text-start ps-3 fw-bold text-dark">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><i class="fas fa-receipt text-info me-1"></i> متفرقات الكاشير وإضافات المستشفى (فتح طبلة / خدمات)</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-info text-dark rounded-pill px-2 py-0" onclick="addExtraLineItemRow('other_fees')" title="إضافة بند متفرقات إضافي">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2">
                                    {{ ($isExtraServiceSheet && $extraServiceRevenueAccount) ? $extraServiceRevenueAccount->name.' (دليل الإيرادات)' : 'إيرادات وخدمات طبية أخرى' }}
                                </td>
                                <td>
                                    <span class="badge {{ ($isExtraServiceSheet && $extraServiceRevenueAccount) ? 'bg-info text-dark' : 'bg-secondary' }} font-monospace">
                                        {{ ($isExtraServiceSheet && $extraServiceRevenueAccount) ? $extraServiceRevenueAccount->code : '431218' }}
                                    </span>
                                </td>
                                <td>{{ $orCostCenterText }}</td>
                                <td>
                                    @if($surgery->extraServices->isNotEmpty())
                                        <button class="btn btn-xs btn-outline-info text-dark py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#extraServicesCollapse">
                                            <i class="fas fa-list-check me-1"></i> البنود ({{ $surgery->extraServices->count() }})
                                        </button>
                                    @else
                                        <span class="text-muted fs-7">لا توجد خدمات</span>
                                    @endif
                                </td>
                                <td>
                                    <!-- حقل إجمالي المتفرقات قابل للتعديل بالكامل -->
                                    <input type="number" step="any" min="0" name="other_fees" id="other_fees"
                                           class="form-control form-control-sm text-center fw-bold sheet-input"
                                           value="{{ $initOtherFees }}"
                                           oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraLineItems)->where('category', 'other_fees') as $lRow)
                                @php $lIdx = $extraLineIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-line-row', ['idx' => $lIdx, 'row' => $lRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_line_other_fees" class="d-none"></tr>
                            @if($surgery->extraServices->isNotEmpty())
                                <tr class="collapse" id="extraServicesCollapse">
                                    <td colspan="7" class="p-2 bg-info bg-opacity-10">
                                        <div class="table-responsive">
                                            <table class="table table-xs table-bordered bg-white mb-0 text-start small">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>الخدمة الإضافية / المتفرقات</th>
                                                        <th>السعر الأصلي (الدليل)</th>
                                                        <th>المسدد / المستقطع</th>
                                                        <th>حالة الباقة والتقسيم</th>
                                                        <th>حالة الدفع</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($surgery->extraServices as $extra)
                                                        <tr>
                                                            <td class="fw-bold">{{ $extra->name ?: ($extra->service?->name ?? 'خدمة كاشير إضافية') }}</td>
                                                            <td class="font-monospace fw-bold text-primary">{{ number_format($extra->original_catalog_price) }} د.ع</td>
                                                            <td class="font-monospace fw-bold {{ $extra->is_package_included ? 'text-danger' : 'text-success' }}">
                                                                @if($extra->is_package_included)
                                                                    مستقطع: {{ number_format($extra->effective_deductible_amount) }} د.ع
                                                                @else
                                                                    {{ number_format($extra->actual_paid_amount) }} د.ع
                                                                @endif
                                                            </td>
                                                            <td>
                                                                @if($extra->is_package_included)
                                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                                        <i class="fas fa-exclamation-triangle me-1"></i> مشمولة بالباقة (استقطاع من العملية)
                                                                    </span>
                                                                @elseif($extra->service?->requires_settlement_split && $extra->actual_paid_amount > 0)
                                                                    <a href="{{ route('accountant.surgeries.review', ['surgery' => $surgery->id, 'extra_id' => $extra->id]) }}"
                                                                       class="badge bg-info text-dark text-decoration-none">
                                                                        <i class="fas fa-columns me-1"></i> شيت تقسيم مستقل (افتح الشيت)
                                                                    </a>
                                                                @else
                                                                    <span class="badge bg-secondary-subtle text-secondary border">منفصلة (تُسدد بحساب مستقل) — ترحيل مباشر</span>
                                                                @endif
                                                            </td>
                                                            <td>
                                                                <span class="badge {{ $extra->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">
                                                                    {{ $extra->payment_status === 'paid' ? 'مدفوعة' : 'معلقة' }}
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 11. سعر الغرفة والإقامة الفندقية -->
                            <tr>
                                <td class="fw-bold">11</td>
                                <td class="text-start ps-3">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><i class="fas fa-door-open text-secondary me-1"></i> سعر الغرفة والإقامة الفندقية</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0" onclick="addExtraLineItemRow('room')" title="إضافة بند إقامة إضافي">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2">إيرادات الرقود والإقامة</td>
                                <td><span class="badge bg-secondary font-monospace">4312141</span></td>
                                <td>12 (أجنحة الرقود)</td>
                                <td class="text-muted fs-7">
                                    غرفة: {{ $surgery->room?->room_number ?? '-' }} ({{ $roomDays }} يوم)
                                </td>
                                <td>
                                    <input type="number" step="any" min="0" name="room_fee" id="room_fee"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initRoomFee }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraLineItems)->where('category', 'room') as $lRow)
                                @php $lIdx = $extraLineIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-line-row', ['idx' => $lIdx, 'row' => $lRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_line_room" class="d-none"></tr>

                            <!-- استقطاعات الضمان الصحي المؤسسية (15% ثابتة غير قابلة للتعديل) -->
                            @if($isHealthInsurance || $valHiBank > 0 || $valHiProfit > 0 || $valHiMisc > 0)
                                <tr class="table-danger bg-opacity-10 border-top border-danger">
                                    <td class="fw-bold text-danger"><i class="fas fa-pen-to-square"></i></td>
                                    <td class="text-start ps-3 fw-bold text-danger">
                                        <i class="fas fa-university me-1"></i> فائدة قرض المصرف (تمويل مستحقات الضمان)
                                    </td>
                                    <td class="text-start ps-2">دائنون قطاع خاص تمويلي</td>
                                    <td><span class="badge bg-danger font-monospace">2321431</span></td>
                                    <td>641 (صالة العمليات)</td>
                                    <td>
                                        <span class="badge bg-warning-subtle text-dark border border-warning-subtle">
                                            <i class="fas fa-edit me-1"></i> 6% افتراضي (قابل للتعديل يدوياً)
                                        </span>
                                    </td>
                                    <td>
                                        <input type="number" step="any" min="0" name="distribution_breakdown[hi_bank_loan_interest]" id="hi_bank_loan_interest"
                                               class="form-control form-control-sm text-center fw-bold text-danger sheet-input"
                                               value="{{ $valHiBank }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                    </td>
                                </tr>
                                <tr class="table-danger bg-opacity-10">
                                    <td class="fw-bold text-danger"><i class="fas fa-lock"></i></td>
                                    <td class="text-start ps-3 fw-bold text-danger">
                                        <i class="fas fa-hand-holding-dollar me-1"></i> ربح هيئة الضمان الصحي (عمولة الضمان - 5%)
                                    </td>
                                    <td class="text-start ps-2">رسوم عقود هيأة الضمان الصحي</td>
                                    <td><span class="badge bg-danger font-monospace">384731</span></td>
                                    <td>641 (صالة العمليات)</td>
                                    <td>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                            <i class="fas fa-lock me-1"></i> 5% استقطاع إلزامي
                                        </span>
                                    </td>
                                    <td>
                                        <input type="number" step="any" min="0" name="distribution_breakdown[hi_insurance_profit]" id="hi_insurance_profit"
                                               class="form-control form-control-sm text-center fw-bold text-danger sheet-input"
                                               value="{{ $valHiProfit }}" readonly oninput="recalcSheet()">
                                        <input type="hidden" name="hi_insurance_profit" value="{{ $valHiProfit }}">
                                    </td>
                                </tr>
                                <tr class="table-success bg-opacity-10">
                                    <td class="fw-bold text-success"><i class="fas fa-pen-to-square"></i></td>
                                    <td class="text-start ps-3 fw-bold text-success">
                                        <i class="fas fa-file-invoice-dollar me-1"></i> ايرادات عرضية خدمات الضمان
                                    </td>
                                    <td class="text-start ps-2">ايرادات عرضية خدمات الضمان</td>
                                    <td><span class="badge bg-success font-monospace">49211</span></td>
                                    <td>641 (صالة العمليات)</td>
                                    <td>
                                        <span class="badge bg-warning-subtle text-dark border border-warning-subtle">
                                            <i class="fas fa-edit me-1"></i> 4% افتراضي (قابل للتعديل يدوياً)
                                        </span>
                                    </td>
                                    <td>
                                        <input type="number" step="any" min="0" name="distribution_breakdown[hi_misc_revenue]" id="hi_misc_revenue"
                                               class="form-control form-control-sm text-center fw-bold text-success sheet-input"
                                               value="{{ $valHiMisc }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                    </td>
                                </tr>
                            @endif

                            <!-- استقطاعات قوى الأمن الداخلي (الداخلية - MOI) -->
                            @if($isMoi || $valMoiFee > 0)
                                <tr class="table-danger bg-opacity-10 border-top border-danger">
                                    <td class="fw-bold text-danger"><i class="fas fa-lock"></i></td>
                                    <td class="text-start ps-3 fw-bold text-danger">
                                        <i class="fas fa-shield-halved me-1"></i> رسوم ضمان قوى الأمن الداخلي (الداخلية - 2%)
                                    </td>
                                    <td class="text-start ps-2">رسوم عقود الرعاية الصحية لوزارة الداخلية</td>
                                    <td><span class="badge bg-danger font-monospace">384732</span></td>
                                    <td>641 (صالة العمليات)</td>
                                    <td>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                            <i class="fas fa-lock me-1"></i> 2% رسوم ضمان
                                        </span>
                                    </td>
                                    <td>
                                        <input type="number" step="any" min="0" name="distribution_breakdown[moi_fee_amount]" id="moi_fee_amount"
                                               class="form-control form-control-sm text-center fw-bold text-danger sheet-input"
                                               value="{{ $valMoiFee }}" readonly oninput="recalcSheet()">
                                        <input type="hidden" name="moi_fee_amount" value="{{ $valMoiFee }}">
                                    </td>
                                </tr>
                            @endif

                            <!-- 11.5 دائنون — الشركات والمجهزين (232142) -->
                            <tr class="table-primary bg-opacity-10 border-top border-primary">
                                <td class="fw-bold text-primary"><i class="fas fa-building"></i></td>
                                <td class="text-start ps-3 fw-bold text-primary">
                                    دائنون — الشركات المتعاملة
                                    <div class="text-muted fw-normal fs-7">فرع شجرة (232142)</div>
                                </td>
                                <td colspan="4" class="text-start">
                                    @if(!$isLocked)
                                        <div class="position-relative">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-white"><i class="fas fa-search text-primary"></i></span>
                                                <input type="text" id="companyCreditorSearchInput" class="form-control"
                                                       placeholder="ابحث باسم الشركة أو رقم الحساب (232142...) لإضافتها للشيت..." autocomplete="off">
                                                <a href="{{ route('accounting.companies.index') }}" target="_blank" class="btn btn-outline-primary" title="فتح واجهة الشركات لإضافة شركة جديدة">
                                                    <i class="fas fa-plus"></i> واجهة الشركات
                                                </a>
                                            </div>
                                            <div id="companyCreditorDropdown" class="list-group position-absolute w-100 shadow border mt-1 d-none" style="z-index: 1060; max-height: 220px; overflow-y: auto;"></div>
                                        </div>
                                    @else
                                        <span class="text-muted small">الشركات المضافة في هذا الشيت ({{ count($savedCompanyCreditors) }})</span>
                                    @endif
                                </td>
                                <td class="text-center fw-bold text-primary font-monospace" id="display_company_creditors_total">
                                    {{ number_format(collect($savedCompanyCreditors)->sum('amount')) }} د.ع
                                </td>
                            </tr>
                            @foreach($savedCompanyCreditors as $cIdx => $cRow)
                                <tr class="company-creditor-row bg-primary bg-opacity-10">
                                    <td class="fw-bold text-primary"><i class="fas fa-building"></i></td>
                                    <td class="text-start ps-3 fw-bold text-dark">
                                        دائنون — {{ $cRow['company_name'] }}
                                        <input type="hidden" name="company_creditors[{{ $cIdx }}][company_id]" value="{{ $cRow['company_id'] }}">
                                    </td>
                                    <td class="text-start ps-2">
                                        <input type="text" name="company_creditors[{{ $cIdx }}][note]"
                                               class="form-control form-control-sm"
                                               value="{{ $cRow['note'] ?? '' }}"
                                               placeholder="بيان / جهاز / مستلزمات..." {{ $isLocked ? 'readonly' : '' }}>
                                    </td>
                                    <td><span class="badge bg-dark font-monospace">{{ $cRow['account_code'] ?: '232142' }}</span></td>
                                    <td>641 (صالة العمليات)</td>
                                    <td>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-danger py-0 px-2" onclick="removeCompanyCreditorRow(this)">
                                                <i class="fas fa-trash-alt me-1"></i> حذف
                                            </button>
                                        @else
                                            <span class="badge bg-secondary">مقفل</span>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="number" step="any" min="0" name="company_creditors[{{ $cIdx }}][amount]"
                                               class="form-control form-control-sm text-center fw-bold text-primary sheet-input company-creditor-amount"
                                               value="{{ $cRow['amount'] }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                    </td>
                                </tr>
                            @endforeach
                            <tr id="companyCreditorsAnchorRow" class="d-none"></tr>

                            <!-- 12. صالة العمليات (حصة المستشفى الأساسية) -->
                            <tr class="table-success bg-opacity-10">
                                <td class="fw-bold">12</td>
                                <td class="text-start ps-3 fw-bold text-success">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><i class="fas fa-hospital me-1"></i> صالة العمليات الجراحية (حصة المستشفى)</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-success rounded-pill px-2 py-0" onclick="addExtraLineItemRow('or_fee')" title="إضافة تفصيل حصة صالة إضافية">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2">إيراد أجور صالات العمليات الجراحية</td>
                                <td><span class="badge bg-secondary font-monospace">4312111</span></td>
                                <td>{{ $orCostCenterText }}</td>
                                <td class="text-success fs-7 fw-bold">إيراد الصالة</td>
                                <td>
                                    <input type="number" step="any" min="0" name="or_fee" id="or_fee"
                                           class="form-control form-control-sm text-center fw-bold text-success sheet-input"
                                           value="{{ $initOrFee }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraLineItems)->where('category', 'or_fee') as $lRow)
                                @php $lIdx = $extraLineIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-line-row', ['idx' => $lIdx, 'row' => $lRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_line_or_fee" class="d-none"></tr>

                            <!-- 13. أخرى للمستشفى / تسويات متنوعة -->
                            <tr>
                                <td class="fw-bold">13</td>
                                <td class="text-start ps-3">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span>أخرى للمستشفى / إيرادات إضافية متنوعة</span>
                                        @if(!$isLocked)
                                            <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0" onclick="addExtraLineItemRow('hospital_share')" title="إضافة بند مستشفى إضافي">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-start ps-2">
                                    {{ ($isExtraServiceSheet && $extraServiceRevenueAccount) ? $extraServiceRevenueAccount->name.' (دليل الإيرادات)' : 'إيرادات وخدمات طبية أخرى' }}
                                </td>
                                <td>
                                    <span class="badge {{ ($isExtraServiceSheet && $extraServiceRevenueAccount) ? 'bg-info text-dark' : 'bg-secondary' }} font-monospace">
                                        {{ ($isExtraServiceSheet && $extraServiceRevenueAccount) ? $extraServiceRevenueAccount->code : '431218' }}
                                    </span>
                                </td>
                                <td>{{ $orCostCenterText }}</td>
                                <td class="text-muted fs-7">تسوية إضافية</td>
                                <td>
                                    <input type="number" step="any" min="0" name="hospital_share" id="hospital_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initHospitalShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @foreach(collect($savedExtraLineItems)->where('category', 'hospital_share') as $lRow)
                                @php $lIdx = $extraLineIdxCounter++; @endphp
                                @include('accountant.surgeries.partials.extra-line-row', ['idx' => $lIdx, 'row' => $lRow, 'isLocked' => $isLocked, 'orCostCenterText' => $orCostCenterText])
                            @endforeach
                            <tr id="anchor_line_hospital_share" class="d-none"></tr>
                        </tbody>

                        <!-- شريط المطابقة والمتبقي (Footer المطابق للصورة) -->
                        <tfoot class="table-light fs-6">
                            <tr class="border-top border-2">
                                <th colspan="6" class="text-end pe-3 fw-bold">مجموع المبالغ الموزعة بالشيت:</th>
                                <th class="text-center fw-bold text-dark font-monospace fs-5" id="display_sum_allocated">0 د.ع</th>
                            </tr>
                            <tr id="balance_row">
                                <th colspan="6" class="text-end pe-3 fw-bold">احتساب المتبقي للطبيب / الفارق:</th>
                                <th class="text-center fw-bold" id="display_remaining_balance">0 د.ع</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- أزرار الإجراءات والحفظ والمرحلة القادمة -->
                <div class="p-3 bg-light border-top">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            @if($isLocked)
                                <div class="text-danger fw-bold small">
                                    <i class="fas fa-lock me-1"></i> الشيت مقفل وموزع. لا يمكن التعديل إلا بواسطة مستخدم يحمل صلاحية "إعادة فتح التقسيم".
                                </div>
                            @else
                                <div class="text-muted small">
                                    <i class="fas fa-info-circle text-primary me-1"></i> عند الحفظ، سيتم تثبيت الحصص وقفل الشيت، والانتقال لواجهة الترحيل الحسابي لترحيل القيد لشجرة الحسابات.
                                </div>
                            @endif
                        </div>

                        <div class="d-flex gap-2">
                            @if(!$isLocked)
                                <button type="submit" class="btn btn-primary px-4 shadow-sm fw-bold">
                                    <i class="fas fa-save me-1"></i> حفظ واعتماد شيت التصفية والتقسيم
                                </button>
                            @else
                                <a href="{{ route('accountant.surgeries.posting', array_filter(['surgery' => $surgery->id, 'op_id' => $activeAdditionalOp?->id, 'extra_id' => $activeExtraService?->id])) }}" class="btn btn-primary px-4 shadow-sm fw-bold">
                                    <i class="fas fa-arrow-left me-1"></i> الانتقال لواجهة الترحيل الحسابي
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<!-- JavaScript للبحث الذكي اللحظي وإعادة الاحتساب الديناميكي -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        setupDoctorSearch('surgeon_search_input', 'surgeon_dropdown', 'surgeon_id', 'surgeon_account_display', 'header_surgeon_display');
        setupDoctorSearch('anesthesia_search_input', 'anesthesia_dropdown', 'anesthesiologist_id', 'anesthesia_account_display', null);
        document.querySelectorAll('.extra-staff-search-input').forEach(initExtraStaffInput);
        document.querySelectorAll('.extra-device-search-input').forEach(initExtraDeviceInput);
        recalcSheet();
    });

    function setupDoctorSearch(inputId, dropdownId, hiddenId, displayId, headerDisplayId) {
        const input = document.getElementById(inputId);
        const dropdown = document.getElementById(dropdownId);
        const hidden = document.getElementById(hiddenId);
        const display = document.getElementById(displayId);
        const headerDisplay = headerDisplayId ? document.getElementById(headerDisplayId) : null;

        if (!input || !dropdown) return;

        input.addEventListener('focus', function () {
            filterOptions(input.value);
            dropdown.style.display = 'block';
        });

        input.addEventListener('input', function () {
            filterOptions(input.value);
            dropdown.style.display = 'block';
        });

        function filterOptions(query) {
            const q = query.trim().toLowerCase();
            const items = dropdown.querySelectorAll('.dropdown-item');
            items.forEach(item => {
                const text = item.innerText.toLowerCase();
                if (text.includes(q)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        dropdown.querySelectorAll('.dropdown-item').forEach(item => {
            item.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                if (hidden) hidden.value = id;
                input.value = name;
                if (display) display.innerText = name || 'غير محدد';
                if (headerDisplay) headerDisplay.innerText = name || 'غير محدد';
                dropdown.style.display = 'none';
            });
        });

        document.addEventListener('click', function (e) {
            if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.style.display = 'none';
            }
        });
    }

    function selectAssistant(type, name) {
        if (type === 'surgical') {
            document.getElementById('surgical_assistant_input').value = name;
            document.getElementById('surg_asst_display').innerText = name;
        } else if (type === 'anesthesia') {
            document.getElementById('anesthesia_assistant_input').value = name;
            document.getElementById('anes_asst_display').innerText = name;
        } else if (type === 'attendant') {
            document.getElementById('theater_attendant_input').value = name;
            document.getElementById('attendant_display').innerText = name;
        }
    }

    function recalcSheet() {
        const totalPaid = parseFloat(document.getElementById('total_paid_amount').value) || 0;
        
        const inputs = document.querySelectorAll('.sheet-input');
        let sumAllocated = 0;
        inputs.forEach(input => {
            sumAllocated += parseFloat(input.value) || 0;
        });

        const remaining = totalPaid - sumAllocated;

        document.getElementById('display_sum_allocated').innerText = new Intl.NumberFormat().format(sumAllocated) + ' د.ع';
        
        const balanceDisplay = document.getElementById('display_remaining_balance');
        const balanceRow = document.getElementById('balance_row');

        if (Math.abs(remaining) < 0.01) {
            balanceDisplay.innerHTML = '<span class="badge bg-success px-3 py-1 fs-6"><i class="fas fa-check-circle me-1"></i>مطابق تماماً (0 د.ع)</span>';
            balanceRow.className = 'table-success bg-opacity-25';
        } else if (remaining > 0) {
            balanceDisplay.innerHTML = '<span class="badge bg-warning text-dark px-3 py-1 fs-6"><i class="fas fa-exclamation-circle me-1"></i>متبقي للتوزيع: ' + new Intl.NumberFormat().format(remaining) + ' د.ع</span>';
            balanceRow.className = 'table-warning bg-opacity-25';
        } else {
            balanceDisplay.innerHTML = '<span class="badge bg-danger px-3 py-1 fs-6"><i class="fas fa-times-circle me-1"></i>عجز / زيادة بالتوزيع: ' + new Intl.NumberFormat().format(Math.abs(remaining)) + ' د.ع</span>';
            balanceRow.className = 'table-danger bg-opacity-25';
        }
    }

    function autoSuggestDistribution() {
        const totalPaid = parseFloat(document.getElementById('total_paid_amount').value) || 0;
        if (totalPaid <= 0) {
            alert('لا يمكن عمل توزيع تلقائي لأن المبلغ المستلم بالوصل هو 0 د.ع');
            return;
        }

        const surgeon = Math.round(totalPaid * 0.45);
        const anesthesia = Math.round(totalPaid * 0.15);
        const surgAsst = totalPaid >= 300000 ? 30000 : 15000;
        const anesAsst = totalPaid >= 300000 ? 20000 : 10000;
        const attendant = totalPaid >= 300000 ? 10000 : 5000;

        const devices = parseFloat(document.getElementById('devices_cost')?.value) || 0;
        const lab = parseFloat(document.getElementById('lab_cost_input')?.value) || 0;
        const rad = parseFloat(document.getElementById('radiology_cost_input')?.value) || 0;
        const consumables = parseFloat(document.getElementById('or_consumables_cost')?.value) || 0;
        const extra = parseFloat(document.getElementById('other_fees')?.value) || 0;
        const room = parseFloat(document.getElementById('room_fee')?.value) || 0;

        const hiBank = parseFloat(document.getElementById('hi_bank_loan_interest')?.value) || 0;
        const hiProfit = parseFloat(document.getElementById('hi_insurance_profit')?.value) || 0;
        const hiMisc = parseFloat(document.getElementById('hi_misc_revenue')?.value) || 0;
        const moiFee = parseFloat(document.getElementById('moi_fee_amount')?.value) || 0;

        let companyCreditorsTotal = 0;
        document.querySelectorAll('.company-creditor-amount').forEach(input => {
            companyCreditorsTotal += parseFloat(input.value) || 0;
        });

        let extraStaffTotal = 0;
        document.querySelectorAll('.extra-staff-amount').forEach(input => {
            extraStaffTotal += parseFloat(input.value) || 0;
        });

        let extraLinesTotal = 0;
        document.querySelectorAll('.extra-line-amount').forEach(input => {
            extraLinesTotal += parseFloat(input.value) || 0;
        });

        const subtotalOther = devices + lab + rad + consumables + extra + room + surgeon + anesthesia + surgAsst + anesAsst + attendant + hiBank + hiProfit + hiMisc + moiFee + companyCreditorsTotal + extraStaffTotal + extraLinesTotal;
        const remainingForOr = Math.max(0, totalPaid - subtotalOther);

        document.getElementById('surgeon_share').value = surgeon;
        document.getElementById('anesthesiologist_share').value = anesthesia;
        document.getElementById('surgical_assistant_share').value = surgAsst;
        document.getElementById('anesthesia_assistant_share').value = anesAsst;
        document.getElementById('theater_attendant_share').value = attendant;
        document.getElementById('or_fee').value = remainingForOr;
        if (document.getElementById('hospital_share')) document.getElementById('hospital_share').value = 0;

        recalcSheet();
    }

    function confirmSettlementBalance() {
        const totalPaid = parseFloat(document.getElementById('total_paid_amount')?.value) || 0;
        let sumAllocated = 0;
        document.querySelectorAll('.sheet-input').forEach(input => {
            sumAllocated += parseFloat(input.value) || 0;
        });

        let companiesTotal = 0;
        document.querySelectorAll('.company-creditor-amount').forEach(input => {
            companiesTotal += parseFloat(input.value) || 0;
        });
        const compTotalEl = document.getElementById('display_company_creditors_total');
        if (compTotalEl) {
            compTotalEl.innerText = new Intl.NumberFormat().format(companiesTotal) + ' د.ع';
        }
        const remaining = totalPaid - sumAllocated;
        if (Math.abs(remaining) >= 0.01) {
            return confirm('تنبيه: الشيت غير متوازن حالياً بفارق (' + new Intl.NumberFormat().format(Math.abs(remaining)) + ' د.ع)، ولن يتمكن النظام من ترحيله لشجرة الحسابات حتى تتم موازنته. هل تريد الحفظ رغم ذلك؟');
        }
        return true;
    }

    const creditorCompaniesDataset = @json($creditorCompaniesData, JSON_UNESCAPED_UNICODE);
    let nextCompanyRowIdx = {{ count($savedCompanyCreditors) }};

    function escapeHtmlCompany(str) {
        return String(str ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }

    function addCompanyCreditorRow(company) {
        const anchor = document.getElementById('companyCreditorsAnchorRow');
        if (!anchor) return;

        const idx = nextCompanyRowIdx++;
        const tr = document.createElement('tr');
        tr.className = 'company-creditor-row bg-primary bg-opacity-10';
        tr.innerHTML = `
            <td class="fw-bold text-primary"><i class="fas fa-building"></i></td>
            <td class="text-start ps-3 fw-bold text-dark">
                دائنون — ${escapeHtmlCompany(company.name)}
                <input type="hidden" name="company_creditors[${idx}][company_id]" value="${company.id}">
            </td>
            <td class="text-start ps-2">
                <input type="text" name="company_creditors[${idx}][note]" class="form-control form-control-sm" placeholder="بيان / جهاز / مستلزمات...">
            </td>
            <td><span class="badge bg-dark font-monospace">${escapeHtmlCompany(company.account_code)}</span></td>
            <td>641 (صالة العمليات)</td>
            <td>
                <button type="button" class="btn btn-xs btn-outline-danger py-0 px-2" onclick="removeCompanyCreditorRow(this)">
                    <i class="fas fa-trash-alt me-1"></i> حذف
                </button>
            </td>
            <td>
                <input type="number" step="any" min="0" name="company_creditors[${idx}][amount]"
                       class="form-control form-control-sm text-center fw-bold text-primary sheet-input company-creditor-amount"
                       value="0" oninput="recalcSheet()">
            </td>
        `;
        anchor.parentNode.insertBefore(tr, anchor);
        const amountInput = tr.querySelector('.company-creditor-amount');
        if (amountInput) {
            amountInput.focus();
            amountInput.select();
        }
        recalcSheet();
    }

    function removeCompanyCreditorRow(btn) {
        const row = btn.closest('tr.company-creditor-row');
        if (row) {
            row.remove();
            recalcSheet();
        }
    }

    (function initCompanyCreditorSearch() {
        const input = document.getElementById('companyCreditorSearchInput');
        const dropdown = document.getElementById('companyCreditorDropdown');
        if (!input || !dropdown) return;

        function renderMatches(query) {
            const q = (query || '').trim().toLowerCase();
            const matches = creditorCompaniesDataset.filter(c => {
                if (!q) return true;
                return (c.name || '').toLowerCase().includes(q)
                    || (c.account_code || '').toLowerCase().includes(q)
                    || (c.category || '').toLowerCase().includes(q);
            }).slice(0, 15);

            if (matches.length === 0) {
                dropdown.innerHTML = '<div class="list-group-item text-muted small">لا توجد شركة مطابقة — أضفها أولاً من واجهة الشركات</div>';
                dropdown.classList.remove('d-none');
                return;
            }

            dropdown.innerHTML = matches.map(c => `
                <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-3 company-search-pick" data-company-id="${c.id}">
                    <div class="text-start">
                        <div class="fw-bold text-dark">${escapeHtmlCompany(c.name)}</div>
                        <small class="text-muted">${escapeHtmlCompany(c.category || 'شركة دائنة')}</small>
                    </div>
                    <span class="badge bg-dark font-monospace">${escapeHtmlCompany(c.account_code)}</span>
                </button>
            `).join('');

            dropdown.classList.remove('d-none');
            dropdown.querySelectorAll('.company-search-pick').forEach(btn => {
                btn.addEventListener('click', function () {
                    const compId = parseInt(this.dataset.companyId, 10);
                    const picked = creditorCompaniesDataset.find(item => item.id === compId);
                    if (picked) {
                        addCompanyCreditorRow(picked);
                    }
                    input.value = '';
                    dropdown.classList.add('d-none');
                });
            });
        }

        input.addEventListener('focus', () => renderMatches(input.value));
        input.addEventListener('input', () => renderMatches(input.value));
        document.addEventListener('click', (e) => {
            if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.classList.add('d-none');
            }
        });
    })();

    const doctorsDataset = @json($doctorsData ?? [], JSON_UNESCAPED_UNICODE);
    const assistantsDataset = @json($assistantsData ?? [], JSON_UNESCAPED_UNICODE);
    const medicalDevicesDataset = @json($medicalDevicesData ?? [], JSON_UNESCAPED_UNICODE);
    const orCostCenterTextJs = @json($orCostCenterText ?? '111 (صالة العمليات)', JSON_UNESCAPED_UNICODE);

    let nextExtraStaffIdx = {{ $extraStaffIdxCounter ?? 0 }};
    let nextExtraLineIdx = {{ $extraLineIdxCounter ?? 0 }};

    const staffRoleLabelsJs = {
        surgeon: 'جراح إضافي',
        anesthesiologist: 'طبيب تخدير إضافي',
        surgical_assistant: 'مساعد جراح إضافي',
        anesthesia_assistant: 'مساعد تخدير إضافي',
        theater_attendant: 'معين صالة / قابلة إضافية'
    };

    const extraLineMetaJs = {
        devices: { code: '4312112', cc: '113 (قسم النواظير)', title: 'جهاز / تقنية إضافية' },
        lab: { code: '4312121', cc: '21 (المختبر الطبي)', title: 'تحليل مختبري إضافي' },
        radiology: { code: '4312131', cc: '22 (الأشعة والسونار)', title: 'فحص أشعة / سونار إضافي' },
        consumables: { code: '3263', cc: orCostCenterTextJs, title: 'مواد مستهلكة إضافية' },
        other_fees: { code: '431218', cc: orCostCenterTextJs, title: 'متفرقات / خدمة إضافية' },
        room: { code: '4312141', cc: '12 (الردهات)', title: 'أجور إقامة إضافية' },
        or_fee: { code: '4312111', cc: orCostCenterTextJs, title: 'حصة صالة إضافية' },
        hospital_share: { code: '431218', cc: orCostCenterTextJs, title: 'تسوية مستشفى إضافية' }
    };

    function addExtraStaffRow(role) {
        const anchor = document.getElementById('anchor_staff_' + role);
        if (!anchor) return;
        const idx = nextExtraStaffIdx++;
        const roleLabel = staffRoleLabelsJs[role] || 'كادر طبي إضافي';

        const tr = document.createElement('tr');
        tr.className = 'dynamic-extra-staff-row bg-primary bg-opacity-10';
        tr.innerHTML = `
            <td class="fw-bold text-primary">+</td>
            <td class="text-start ps-3">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-1">${escapeHtmlCompany(roleLabel)}</span>
                <input type="hidden" name="extra_staff[${idx}][role]" value="${escapeHtmlCompany(role)}">
                <input type="text" name="extra_staff[${idx}][note]" class="form-control form-control-sm" placeholder="صفة / ملاحظة (اختياري)...">
            </td>
            <td class="text-start ps-2 position-relative">
                <input type="hidden" name="extra_staff[${idx}][doctor_id]" class="extra-staff-doc-id" value="">
                <input type="hidden" name="extra_staff[${idx}][assistant_id]" class="extra-staff-asst-id" value="">
                <input type="text" name="extra_staff[${idx}][name]" class="form-control form-control-sm fw-bold extra-staff-search-input"
                       data-role="${escapeHtmlCompany(role)}" placeholder="ابحث بالاسم..." autocomplete="off">
                <div class="list-group position-absolute w-100 shadow border mt-1 d-none extra-staff-dropdown" style="z-index: 1060; max-height: 200px; overflow-y: auto;"></div>
            </td>
            <td><span class="badge bg-secondary font-monospace">232141</span></td>
            <td>${escapeHtmlCompany(orCostCenterTextJs)}</td>
            <td>
                <button type="button" class="btn btn-xs btn-outline-danger py-0 px-2" onclick="removeDynamicSubRow(this)">
                    <i class="fas fa-trash-alt me-1"></i> حذف
                </button>
            </td>
            <td>
                <input type="number" step="any" min="0" name="extra_staff[${idx}][amount]"
                       class="form-control form-control-sm text-center fw-bold text-primary sheet-input extra-staff-amount"
                       value="0" oninput="recalcSheet()">
            </td>
        `;
        anchor.parentNode.insertBefore(tr, anchor);
        const searchInput = tr.querySelector('.extra-staff-search-input');
        if (searchInput) {
            initExtraStaffInput(searchInput);
            searchInput.focus();
        }
        recalcSheet();
    }

    function initExtraStaffInput(input) {
        if (!input || input.readOnly) return;
        const cell = input.closest('td');
        const dropdown = cell?.querySelector('.extra-staff-dropdown');
        const docHidden = cell?.querySelector('.extra-staff-doc-id');
        const asstHidden = cell?.querySelector('.extra-staff-asst-id');
        const role = input.dataset.role || 'surgeon';
        if (!dropdown) return;

        const isDoctorRole = (role === 'surgeon' || role === 'anesthesiologist');
        const sourceList = isDoctorRole
            ? doctorsDataset
            : assistantsDataset.filter(a => {
                if (role === 'surgical_assistant') return a.type === 'surgical' || !a.type;
                if (role === 'anesthesia_assistant') return a.type === 'anesthesia' || !a.type;
                if (role === 'theater_attendant') return a.type === 'theater_attendant' || !a.type;
                return true;
            });

        function render(query) {
            const q = (query || '').trim().toLowerCase();
            const matches = sourceList.filter(item => {
                if (!q) return true;
                return (item.name || '').toLowerCase().includes(q) || (item.spec || '').toLowerCase().includes(q);
            }).slice(0, 15);

            if (matches.length === 0) {
                dropdown.innerHTML = '<div class="list-group-item text-muted small">لا توجد نتائج مطابقة (يمكنك كتابة الاسم مباشرة)</div>';
                dropdown.classList.remove('d-none');
                return;
            }

            dropdown.innerHTML = matches.map(item => `
                <button type="button" class="list-group-item list-group-item-action py-1 px-2 small extra-staff-pick"
                        data-id="${item.id}" data-name="${escapeHtmlCompany(item.name)}">
                    <div class="fw-bold text-dark">${escapeHtmlCompany(item.name)}</div>
                    ${item.spec ? `<small class="text-muted">${escapeHtmlCompany(item.spec)}</small>` : ''}
                </button>
            `).join('');

            dropdown.classList.remove('d-none');
            dropdown.querySelectorAll('.extra-staff-pick').forEach(btn => {
                btn.addEventListener('click', function () {
                    const id = this.dataset.id;
                    const name = this.dataset.name;
                    input.value = name;
                    if (isDoctorRole && docHidden) docHidden.value = id;
                    if (!isDoctorRole && asstHidden) asstHidden.value = id;
                    dropdown.classList.add('d-none');
                    const amt = input.closest('tr')?.querySelector('.extra-staff-amount');
                    if (amt) { amt.focus(); amt.select(); }
                });
            });
        }

        input.addEventListener('focus', () => render(input.value));
        input.addEventListener('input', () => {
            if (docHidden) docHidden.value = '';
            if (asstHidden) asstHidden.value = '';
            render(input.value);
        });
        document.addEventListener('click', (e) => {
            if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.classList.add('d-none');
            }
        });
    }

    function addExtraLineItemRow(category) {
        const anchor = document.getElementById('anchor_line_' + category);
        if (!anchor) return;
        const idx = nextExtraLineIdx++;
        const meta = extraLineMetaJs[category] || extraLineMetaJs.other_fees;
        const isDevice = (category === 'devices');

        const tr = document.createElement('tr');
        tr.className = 'dynamic-extra-line-row bg-light';
        tr.innerHTML = `
            <td class="fw-bold text-secondary">+</td>
            <td class="text-start ps-3 position-relative">
                <span class="badge bg-secondary-subtle text-dark border mb-1">${escapeHtmlCompany(meta.title)}</span>
                <input type="hidden" name="extra_line_items[${idx}][category]" value="${escapeHtmlCompany(category)}">
                <input type="hidden" name="extra_line_items[${idx}][device_id]" class="extra-line-device-id" value="">
                <input type="text" name="extra_line_items[${idx}][label]"
                       class="form-control form-control-sm ${isDevice ? 'extra-device-search-input' : ''}"
                       placeholder="${isDevice ? 'ابحث باسم الجهاز أو اكتب البيان...' : 'اكتب البيان / التفصيل...'}" autocomplete="off">
                ${isDevice ? '<div class="list-group position-absolute w-100 shadow border mt-1 d-none extra-device-dropdown" style="z-index: 1060; max-height: 200px; overflow-y: auto;"></div>' : ''}
            </td>
            <td class="text-start ps-2 text-muted fs-7">${escapeHtmlCompany(meta.title)}</td>
            <td><span class="badge bg-secondary font-monospace">${escapeHtmlCompany(meta.code)}</span></td>
            <td>${escapeHtmlCompany(meta.cc)}</td>
            <td>
                <button type="button" class="btn btn-xs btn-outline-danger py-0 px-2" onclick="removeDynamicSubRow(this)">
                    <i class="fas fa-trash-alt me-1"></i> حذف
                </button>
            </td>
            <td>
                <input type="number" step="any" min="0" name="extra_line_items[${idx}][amount]"
                       class="form-control form-control-sm text-center fw-bold sheet-input extra-line-amount"
                       value="0" oninput="recalcSheet()">
            </td>
        `;
        anchor.parentNode.insertBefore(tr, anchor);
        if (isDevice) {
            const devInput = tr.querySelector('.extra-device-search-input');
            if (devInput) {
                initExtraDeviceInput(devInput);
                devInput.focus();
            }
        } else {
            const labelInput = tr.querySelector('input[type="text"]');
            if (labelInput) labelInput.focus();
        }
        recalcSheet();
    }

    function initExtraDeviceInput(input) {
        if (!input || input.readOnly) return;
        const cell = input.closest('td');
        const dropdown = cell?.querySelector('.extra-device-dropdown');
        const devHidden = cell?.querySelector('.extra-line-device-id');
        if (!dropdown) return;

        function render(query) {
            const q = (query || '').trim().toLowerCase();
            const matches = medicalDevicesDataset.filter(d => !q || (d.name || '').toLowerCase().includes(q) || (d.type || '').toLowerCase().includes(q)).slice(0, 15);
            if (matches.length === 0) {
                dropdown.classList.add('d-none');
                return;
            }
            dropdown.innerHTML = matches.map(d => `
                <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-1 px-2 small extra-device-pick"
                        data-id="${d.id}" data-name="${escapeHtmlCompany(d.name)}" data-price="${d.usage_price}">
                    <span>${escapeHtmlCompany(d.name)}</span>
                    <span class="badge bg-warning text-dark font-monospace">${new Intl.NumberFormat().format(d.usage_price)} د.ع</span>
                </button>
            `).join('');
            dropdown.classList.remove('d-none');
            dropdown.querySelectorAll('.extra-device-pick').forEach(btn => {
                btn.addEventListener('click', function () {
                    input.value = this.dataset.name;
                    if (devHidden) devHidden.value = this.dataset.id;
                    const amt = input.closest('tr')?.querySelector('.extra-line-amount');
                    if (amt && (parseFloat(amt.value) || 0) <= 0) {
                        amt.value = parseFloat(this.dataset.price) || 0;
                    }
                    dropdown.classList.add('d-none');
                    recalcSheet();
                });
            });
        }

        input.addEventListener('focus', () => render(input.value));
        input.addEventListener('input', () => {
            if (devHidden) devHidden.value = '';
            render(input.value);
        });
        document.addEventListener('click', (e) => {
            if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.classList.add('d-none');
            }
        });
    }

    function removeDynamicSubRow(btn) {
        const row = btn.closest('tr');
        if (row) {
            row.remove();
            recalcSheet();
        }
    }
</script>
@endsection
