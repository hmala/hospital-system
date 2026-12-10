@extends('layouts.app')

@section('content')
<style>
    .apple-pay-page .card {
        border-color: #e2e8f0 !important;
        border-radius: 14px;
    }
    .apple-pay-page .table th {
        background: #f8fafc;
        color: #64748b;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 8px 10px;
        border-bottom: 1px solid #e2e8f0;
    }
    .apple-pay-page .table td {
        padding: 7px 10px;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.82rem;
    }
    .apple-pay-page .table tbody tr:hover {
        background-color: #f8fafc;
    }
    .apple-pay-topbar {
        background: #ffffff;
        border-bottom: 1px solid #e2e8f0;
        padding: 12px 18px;
        border-radius: 14px 14px 0 0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    .apple-pay-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
    }
    .segmented-control-pills {
        display: inline-flex;
        align-items: center;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        border-radius: 50rem;
        padding: 3px;
        gap: 2px;
        box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.05);
        position: relative;
        user-select: none;
        width: 100%;
        justify-content: space-between;
    }
    .segmented-pill-input {
        position: absolute;
        opacity: 0;
        width: 0;
        height: 0;
        pointer-events: none;
    }
    .segmented-pill-label {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 4px;
        padding: 4px 10px;
        font-size: 0.75rem;
        font-weight: 700;
        color: #64748b;
        border-radius: 50rem;
        cursor: pointer;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        margin-bottom: 0;
        flex: 1;
        text-align: center;
        white-space: nowrap;
    }
    .segmented-pill-label:hover {
        color: #1e293b;
        background: rgba(255, 255, 255, 0.7);
    }
    .segmented-pill-label i {
        font-size: 0.72rem;
    }
    /* Active Included (Green) */
    .segmented-pill-input:checked + .segmented-pill-label.pill-included {
        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        color: #ffffff !important;
        box-shadow: 0 2px 6px rgba(16, 185, 129, 0.35);
    }
    /* Active Unbundled / Non-included (Blue) */
    .segmented-pill-input:checked + .segmented-pill-label.pill-unbundled {
        background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
        color: #ffffff !important;
        box-shadow: 0 2px 6px rgba(59, 130, 246, 0.35);
    }

    /* Extra Services Smart Autocomplete (Exact ICD-10 Architecture & Styling) */
    .extra-service-autocomplete-wrapper {
        position: relative;
        overflow: visible !important;
        z-index: 1060 !important;
    }
    .extra-services-autocomplete-dropdown,
    .icd10-autocomplete-dropdown {
        position: absolute;
        top: calc(100% + 6px);
        right: 0;
        left: 0;
        width: 100% !important;
        min-width: 480px;
        z-index: 999999 !important;
        max-height: 420px;
        overflow-y: auto;
        background: #ffffff !important;
        border: 2px solid #005a9c !important;
        border-radius: 10px;
        box-shadow: 0 20px 45px rgba(0, 0, 0, 0.35), 0 6px 16px rgba(0, 90, 156, 0.2) !important;
    }
    .icd10-dropdown-header {
        background: linear-gradient(135deg, #f0f7ff, #e0f2fe);
        border-bottom: 2px solid #bae6fd;
        padding: 8px 16px;
        font-size: 0.85rem;
        font-weight: 700;
        color: #0369a1;
        position: sticky;
        top: 0;
        z-index: 2;
    }
    .icd10-item {
        padding: 12px 18px;
        border-bottom: 1px solid #e2e8f0;
        cursor: pointer;
        transition: all 0.18s ease;
        text-align: right;
        background: #ffffff;
    }
    .icd10-item:hover, .icd10-item.active {
        background-color: #f0f7ff !important;
        border-right: 4px solid #005a9c;
    }
    .icd10-item:last-child {
        border-bottom: none;
    }
    .icd10-code-badge {
        font-family: monospace;
        font-weight: 800;
        font-size: 0.92rem;
        background: linear-gradient(135deg, #005a9c, #0284c7);
        color: #ffffff;
        padding: 4px 10px;
        border-radius: 6px;
        letter-spacing: 0.5px;
        display: inline-block;
    }
    .icd10-category-badge {
        font-size: 0.78rem;
        color: #475569;
        background-color: #f1f5f9;
        padding: 3px 9px;
        border-radius: 6px;
        font-weight: 500;
        border: 1px solid #e2e8f0;
    }
    .icd10-title-ar {
        font-weight: 700;
        color: #0f172a;
        font-size: 1rem;
        line-height: 1.5;
    }
    .icd10-empty-hint {
        padding: 24px 18px;
        text-align: center;
        color: #64748b;
        background: #ffffff;
    }
    .icd10-custom-option {
        background-color: #f8fafc;
        border-top: 2px dashed #0284c7;
        font-weight: 700;
        color: #0284c7;
        padding: 12px 18px;
    }
    .icd10-custom-option:hover {
        background-color: #e0f2fe !important;
    }
    .price-flash-highlight {
        animation: priceFlash 1.2s ease-out;
    }
    @keyframes priceFlash {
        0% { background-color: #d1fae5; border-color: #10b981; }
        100% { background-color: #ffffff; border-color: #dee2e6; }
    }
</style>
@php
    $isCancelled = $surgery->status === 'cancelled';
    $netPatientPaidCash = (float) $surgery->payments()->whereNull('voided_at')->where('amount', '>', 0)->sum('amount');
    $isRefundMode = $isCancelled && ($netPatientPaidCash > 0 || ($surgery->surgery_fee_paid_amount ?? 0) > 0);

    // بيانات التأمين والضمان الصحي
    $patient = $surgery->patient;
    $defaultInsurance = $surgery->insurance_type ?? $patient->insurance_type ?? 'none';
    $isInsurance = ($defaultInsurance !== 'none');
    $defaultCardNo = $patient->insurance_card_no ?? $patient->insurance_booklet_number ?? '';
    $hiCategory = $patient ? $patient->healthInsuranceCategory : null;
    if ($surgery->copay_percentage !== null) {
        $defaultCopay = (float)$surgery->copay_percentage;
    } elseif ($defaultInsurance === 'hi' && $patient?->healthInsuranceCategory) {
        $defaultCopay = (float)$patient->getCopayPercentageFor('surgery');
    } else {
        $defaultCopay = (float)($patient->copay_percentage ?? 15.0);
    }

    // حساب التكاليف مع تتبع حالة الدفع المستقل للعملية الأساسية ولكل عملية إضافية
    $primarySurgeryFee = (float) ($surgery->surgery_fee ?? 0);
    $additionalOpsFee = (float) $surgery->additionalOperations->sum('fee');
    $devicesFee = 0;
    $totalSurgeryFee = $primarySurgeryFee + $additionalOpsFee;

    $primaryTargetPatientFee = $surgery->getPrimaryTargetPatientSurgeryFee($defaultInsurance, (float) $defaultCopay);
    $targetPatientSurgeryFee = $surgery->getTargetPatientSurgeryFee();

    $surgeryFeePaidAmount = (float) ($surgery->surgery_fee_paid_amount ?? 0);
    $addOpsPaidSum = (float) $surgery->additionalOperations->sum('paid_amount');
    $primarySurgeryPaidAmount = max(0, $surgeryFeePaidAmount - $addOpsPaidSum);
    $remainingPrimarySurgeryFee = $isCancelled ? 0 : max(0, $primaryTargetPatientFee - $primarySurgeryPaidAmount);

    $remainingSurgeryFee = $isCancelled ? 0 : max(0, $targetPatientSurgeryFee - $surgeryFeePaidAmount);
    $excessSurgeryFee = $isCancelled ? ($netPatientPaidCash > 0 ? $netPatientPaidCash : $surgeryFeePaidAmount) : ($surgeryFeePaidAmount > $targetPatientSurgeryFee ? ($surgeryFeePaidAmount - $targetPatientSurgeryFee) : 0);

    $hasUnpaidAdditionalOps = ! $isCancelled && $surgery->additionalOperations->contains(function ($op) use ($surgery, $defaultInsurance, $defaultCopay) {
        $bd = $op->calculatePricingBreakdown($surgery, $defaultInsurance, (float) $defaultCopay);
        return $op->payment_status !== 'paid' && ($bd['remaining_patient_share'] > 0 || $bd['gross_fee'] > 0);
    });
    $primarySurgeryFeePaid = $isCancelled
        ? ($primarySurgeryPaidAmount <= 0)
        : ($remainingPrimarySurgeryFee <= 0 && ($primaryTargetPatientFee > 0 || $surgery->surgery_fee_paid === 'paid'));
    $surgeryFeePaid = $isCancelled
        ? ($surgeryFeePaidAmount <= 0)
        : ($primarySurgeryFeePaid && ! $hasUnpaidAdditionalOps && $remainingSurgeryFee <= 0 && $excessSurgeryFee <= 0);

    // رسوم الغرفة الفندقية (الليلة الأولى + الليالي الإضافية بعد 12 ظهراً مع استقطاع الضمان المتدرج)
    $stayDetails = $surgery->calculateStayDetails();
    $isStayIns = in_array($defaultInsurance, ['hi', 'moi']) && ($stayDetails['is_insurance_calculated'] ?? false);
    $stayPatientShare = (float)($stayDetails['patient_stay_share'] ?? ($stayDetails['total_fee'] ?? 0));
    $stayInsuranceShare = (float)($stayDetails['insurance_stay_share'] ?? 0);

    $roomFee = $isCancelled ? 0 : ($stayDetails['total_fee'] ?? ($surgery->room_fee ?? 0));
    $roomFeePaidAmount = (float)($surgery->room_fee_paid_amount ?? 0);
    $targetPatientRoomFee = $isStayIns ? $stayPatientShare : $roomFee;
    $remainingRoomFee = $isCancelled ? 0 : max(0, $targetPatientRoomFee - $roomFeePaidAmount);
    $excessRoomFee = $isCancelled ? 0 : max(0, $roomFeePaidAmount - $targetPatientRoomFee);
    $roomFeePaid = $isCancelled ? ($roomFeePaidAmount <= 0) : ($remainingRoomFee <= 0 && $excessRoomFee <= 0);
    $totalExcess = $excessSurgeryFee + $excessRoomFee;
    
    // تحاليل معلقة ومدفوعة
    $pendingLabTests = $isCancelled 
        ? ($isRefundMode ? $surgery->labTests->where('payment_status', '!=', 'paid') : collect())
        : $surgery->labTests->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled');
    $paidLabTests = $surgery->labTests->filter(function($test) use ($isCancelled, $isRefundMode) {
        return in_array($test->payment_status, ['paid', 'pending_refund', 'refunded'], true) || !empty($test->payment_id) || ($isCancelled && !$isRefundMode && $test->labTest);
    });
    $isPostOpLabDefault = $isRefundMode || ($surgery->surgery_fee_paid === 'paid') || ($surgery->status === 'completed') || ($surgery->postOpResidentStation !== null);
    $labCopayPct = match($defaultInsurance) {
        'hi' => ($patient?->getCopayPercentageFor('lab') ?? 15),
        'moi' => (float)($patient?->copay_percentage ?? 15),
        default => 100
    };
    $pendingLabFee = $pendingLabTests->sum(function($test) use ($defaultInsurance, $labCopayPct) {
        $m = $test->labTest;
        if (!$m) return 0;
        $base = (float)($test->included_deductible_price ?: ($m->price ?? 0));
        if (!in_array($defaultInsurance, ['hi', 'moi'])) {
            return $base;
        }
        $hi = (float)(($m->hi_price > 0) ? $m->hi_price : $base);
        $moi = (float)(($m->moi_price > 0) ? $m->moi_price : $base);
        $approved = ($defaultInsurance === 'hi') ? $hi : $moi;
        return round($approved * ($labCopayPct / 100));
    });
    $paidLabFee = $paidLabTests->sum(function($test) {
        if ($test->is_package_included) {
            return 0;
        }
        return (float)($test->labTest?->price ?? 0);
    });
    
    // أشعة معلقة ومدفوعة
    $pendingRadiologyTests = $isCancelled 
        ? ($isRefundMode ? $surgery->radiologyTests->where('payment_status', '!=', 'paid') : collect())
        : $surgery->radiologyTests->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled');
    $paidRadiologyTests = $surgery->radiologyTests->filter(function($test) use ($isCancelled, $isRefundMode) {
        return $test->payment_status === 'paid' || !empty($test->payment_id) || ($isCancelled && !$isRefundMode && $test->radiologyType);
    });
    $radCopayPct = match($defaultInsurance) {
        'hi' => ($patient?->getCopayPercentageFor('radiology') ?? 15),
        'moi' => (float)($patient?->copay_percentage ?? 15),
        default => 100
    };
    $pendingRadiologyFee = $pendingRadiologyTests->sum(function($test) use ($defaultInsurance, $radCopayPct) {
        $m = $test->radiologyType;
        if (!$m) return 0;
        $base = (float)($m->base_price ?? 0);
        if (!in_array($defaultInsurance, ['hi', 'moi'])) {
            return $base;
        }
        $hi = (float)(($m->hi_price > 0) ? $m->hi_price : $base);
        $moi = (float)(($m->moi_price > 0) ? $m->moi_price : $base);
        $approved = ($defaultInsurance === 'hi') ? $hi : $moi;
        return round($approved * ($radCopayPct / 100));
    });
    $paidRadiologyFee = $paidRadiologyTests->sum(function($test) {
        if ($test->is_package_included) {
            return 0;
        }
        return (float)($test->radiologyType?->base_price ?? 0);
    });
    
    // خدمات إضافية وفندقية معلقة ومدفوعة
    $pendingExtraServices = ($isCancelled
        ? ($isRefundMode ? $surgery->extraServices->where('payment_status', '!=', 'paid') : collect())
        : $surgery->extraServices->where('payment_status', '!=', 'paid'))
        ->sortByDesc(fn ($e) => $e->added_from === 'surgery' ? 1 : 0)
        ->values();
    $paidExtraServices = $surgery->extraServices->where('payment_status', 'paid');
    $pendingExtraFee = $pendingExtraServices->sum('total_amount');
    $paidExtraFee = $paidExtraServices->sum(function($extra) {
        if ($extra->is_package_included) {
            return 0;
        }
        return (float)($extra->total_amount ?? 0);
    });

    // استشارات سريرية معلقة ومدفوعة
    $pendingConsultations = $isCancelled 
        ? ($isRefundMode ? $surgery->consultations->where('payment_status', '!=', 'paid') : collect())
        : $surgery->consultations->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled');
    $paidConsultations = $surgery->consultations->where('payment_status', 'paid');
    $pendingConsultationsFee = $pendingConsultations->sum('fee');
    $paidConsultationsFee = $paidConsultations->sum(function($c) {
        if ($c->is_package_included) {
            return 0;
        }
        return (float)($c->fee ?? 0);
    });

    // تفاصيل مدفوعات الصندوق والتأمين
    $patientPaidCash = (float) $surgery->payments->sum('amount');
    $insurancePaidAmount = (float) $surgery->payments->sum('insurance_share');

    // المبالغ (تشمل رسوم الغرفة وتعتمد على المبالغ المدفوعة جزئياً والخدمات الإضافية والاستشارات)
    $hasPendingItems = ($remainingSurgeryFee > 0) || ($remainingRoomFee > 0) || ($pendingLabTests->count() > 0) || ($pendingRadiologyTests->count() > 0) || ($pendingExtraServices->count() > 0) || ($pendingConsultations->count() > 0) || $isRefundMode;
    $pendingAmount = $isRefundMode ? $excessSurgeryFee : ($remainingSurgeryFee + $remainingRoomFee + $pendingLabFee + $pendingRadiologyFee + $pendingExtraFee + $pendingConsultationsFee);
    $paidAmount = $surgeryFeePaidAmount + $roomFeePaidAmount + $paidLabFee + $paidRadiologyFee + $paidExtraFee + $paidConsultationsFee;
    $totalAmount = $isRefundMode ? $totalSurgeryFee : ($targetPatientSurgeryFee + $roomFee + $pendingLabFee + $paidLabFee + $pendingRadiologyFee + $paidRadiologyFee + $pendingExtraFee + $paidExtraFee + $pendingConsultationsFee + $paidConsultationsFee);
@endphp

<div class="container-fluid px-3 py-2 apple-pay-page">
    <div class="row justify-content-center">
        <div class="col-12">
            <div class="card border shadow-xs">
                <div class="apple-pay-topbar">
                    <div class="d-flex align-items-center gap-3">
                        <span class="apple-pay-icon" style="{{ $isCancelled ? 'background: #fff1f2; color: #e11d48;' : 'background: #eff6ff; color: #2563eb;' }}">
                            <i class="fas {{ $isCancelled ? 'fa-undo' : 'fa-file-invoice-dollar' }}"></i>
                        </span>
                        <div>
                            <h5 class="mb-0 fw-bold" style="color: #0f172a; font-size: 1.02rem;">
                                @if($isCancelled)
                                    {{ __('استرجاع رسوم العملية الجراحية') }}
                                    <span class="badge rounded-pill ms-1" style="background: #ffe4e6; color: #be123c; font-size: 0.72rem;">{{ __('عملية ملغاة') }}</span>
                                @else
                                    {{ __('تسوية ودفع رسوم العملية الجراحية') }}
                                    @if($surgery->payment_status === 'partial')
                                        <span class="badge rounded-pill ms-1" style="background: #fef3c7; color: #92400e; font-size: 0.72rem;">{{ __('دفع جزئي سابق') }}</span>
                                    @endif
                                @endif
                            </h5>
                            <small style="color: #64748b; font-size: 0.76rem;">{{ __('عملية') }} #{{ $surgery->id }} — {{ $surgery->surgery_type }}</small>
                        </div>
                    </div>
                    <a href="{{ route('cashier.surgeries.index') }}" class="btn btn-sm rounded-pill px-3 fw-semibold" style="background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; font-size: 0.78rem;">
                        <i class="fas fa-arrow-right me-1"></i>{{ __('العودة لسجل العمليات') }}
                    </a>
                </div>
                <div class="card-body p-3">
                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i> {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if(session('warning'))
                        <div class="alert alert-warning alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i> {{ session('warning') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i> {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if($errors->any())
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <h6 class="alert-heading mb-1"><i class="fas fa-times-circle me-1"></i> {{ __('تعذر الدفع بسبب أخطاء في المدخلات:') }}</h6>
                            <ul class="mb-0 ps-3">
                                @foreach($errors->all() as $err)
                                    <li>{{ $err }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if(session('payment_id'))
                        <div class="alert alert-info border-0 shadow-sm rounded-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="fw-bold">
                                <i class="fas fa-receipt me-1"></i> {{ __('تم إصدار الوصل بنجاح — يمكنك طباعته مباشرة:') }}
                            </div>
                            <a href="{{ route('cashier.receipt.print', session('payment_id')) }}" target="_blank" class="btn btn-sm btn-primary fw-bold rounded-pill px-3">
                                <i class="fas fa-print me-1"></i> {{ __('طباعة الوصل') }}
                            </a>
                        </div>
                    @endif

                    <!-- شريط ملخص العملية والمريض والحساب الموحد (Compact Executive Strip) -->
                    <div class="border rounded-3 mb-3 p-2.5" style="background: #f8fafc;">
                        <div class="row g-2 align-items-center">
                            <div class="col-lg-7">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="badge bg-dark font-monospace">#{{ $surgery->id }}</span>
                                    <strong class="text-dark">{{ $surgery->patient?->user?->name ?? __('غير محدد') }}</strong>
                                    <span class="badge rounded-pill" style="{{ $defaultInsurance !== 'none' ? 'background: #dcfce7; color: #166534;' : 'background: #dbeafe; color: #1d4ed8;' }} font-size: 0.72rem;">
                                        {{ $defaultInsurance === 'hi' ? __('🛡️ الضمان الصحي') : ($defaultInsurance === 'moi' ? __('🛡️ قوى الأمن') : __('💵 نقدي')) }}
                                        @if($defaultInsurance !== 'none') ({{ (float)$defaultCopay }}%) @endif
                                    </span>
                                    @if($surgery->patient?->user?->phone)
                                        <small class="text-muted font-monospace" dir="ltr"><i class="fas fa-phone me-1"></i>{{ $surgery->patient->user->phone }}</small>
                                    @endif
                                    @if($paidAmount > 0)
                                        <button type="button" class="btn btn-sm rounded-pill px-2.5 py-0 fw-semibold" style="background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; font-size: 0.71rem;" data-bs-toggle="collapse" data-bs-target="#paidItemsCollapse">
                                            <i class="fas fa-history me-1"></i>{{ __('المدفوع سابقاً') }} ({{ number_format($paidAmount, 0) }})
                                        </button>
                                    @endif
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-3 small text-muted" style="font-size: 0.78rem;">
                                    <span><i class="fas fa-procedures text-primary me-1"></i><strong class="text-dark">{{ $surgery->surgery_type }}</strong></span>
                                    <span><i class="fas fa-user-md text-danger me-1"></i>{{ __('د.') }} {{ $surgery->doctor?->user?->name ?? __('غير محدد') }}</span>
                                    <span><i class="fas fa-bed text-info me-1"></i>{{ __('غرفة') }} {{ $surgery->room?->room_number ?? '—' }}</span>
                                    @if($defaultInsurance !== 'none' && $defaultCardNo)
                                        <span class="font-monospace text-primary">{{ $defaultCardNo }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="col-lg-5">
                                <div class="row g-2 text-center">
                                    <div class="col-4">
                                        <div class="bg-white border rounded-3 py-1 px-2">
                                            <small class="text-muted d-block" style="font-size: 0.68rem;">{{ __('المدفوع') }}</small>
                                            <strong class="text-success small font-monospace">{{ number_format($paidAmount, 0) }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white border border-danger-subtle rounded-3 py-1 px-2">
                                            <small class="text-muted d-block" style="font-size: 0.68rem;">{{ __('المتبقي') }}</small>
                                            <strong class="text-danger small font-monospace">{{ number_format($pendingAmount, 0) }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white border rounded-3 py-1 px-2">
                                            <small class="text-muted d-block" style="font-size: 0.68rem;">{{ __('الإجمالي') }}</small>
                                            <strong class="text-primary small font-monospace">{{ number_format($totalAmount, 0) }}</strong>
                                        </div>
                                    </div>
                                </div>
                                @if($insurancePaidAmount > 0 || in_array($defaultInsurance, ['hi', 'moi']))
                                    <div class="d-flex justify-content-between mt-1 px-1" style="font-size: 0.74rem;">
                                        <span class="text-success fw-semibold">{{ __('نقدي:') }} {{ number_format($patientPaidCash, 0) }} د.ع</span>
                                        <span class="text-info-emphasis fw-semibold">{{ __('الضمان:') }} {{ number_format($insurancePaidAmount, 0) }} د.ع</span>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if($paidAmount > 0)
                    <div class="collapse mb-3" id="paidItemsCollapse">
                        <div class="border rounded-3 bg-white overflow-hidden">
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>{{ __('البند') }}</th>
                                        <th>{{ __('التفاصيل') }}</th>
                                        <th class="text-end">{{ __('التكلفة (IQD)') }}</th>
                                        <th class="text-center">{{ __('الحالة') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @if($surgeryFeePaidAmount > 0)
                                    <tr class="table-success">
                                        <td>
                                            <i class="fas fa-procedures text-success me-2"></i>
                                            {{ __('رسوم العملية الجراحية') }}
                                        </td>
                                        <td>
                                            {{ $surgery->surgery_type }}
                                            @if($remainingSurgeryFee > 0)
                                                <small class="text-muted d-block">({{ __('تم دفع جزء من الرسوم') }})</small>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            {{ number_format($surgeryFeePaidAmount, 0) }}
                                            @if($remainingSurgeryFee > 0)
                                                <br><small class="text-muted">{{ __('من حصة المريض المطلوبة') }} {{ number_format($targetPatientSurgeryFee, 0) }}</small>
                                            @elseif($isInsurance && in_array($defaultInsurance, ['hi', 'moi']))
                                                <br><small class="text-muted">{{ __('(كامل حصة المريض المعتمدة بنسبة') }} {{ (float)$defaultCopay }}%)</small>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if($remainingSurgeryFee > 0)
                                                <span class="badge bg-warning text-dark"><i class="fas fa-adjust me-1"></i>{{ __('مدفوع جزئياً') }}</span>
                                            @else
                                                <span class="badge bg-success"><i class="fas fa-check me-1"></i>{{ __('مدفوع') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @endif
                                    
                                    @if($roomFeePaidAmount > 0)
                                    <tr class="table-success">
                                        <td>
                                            <i class="fas fa-door-open text-success me-2"></i>
                                            {{ __('أجور الغرفة') }}
                                        </td>
                                        <td>
                                            {{ __('الغرفة') }} {{ $surgery->room->room_number ?? __('غير محدد') }}
                                            @if($remainingRoomFee > 0)
                                                <small class="text-muted d-block">({{ __('تم دفع جزء من الرسوم') }})</small>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            {{ number_format($roomFeePaidAmount, 0) }}
                                            @if($remainingRoomFee > 0)
                                                <br><small class="text-muted">{{ __('من إجمالي') }} {{ number_format($roomFee, 0) }}</small>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if($remainingRoomFee > 0)
                                                <span class="badge bg-warning text-dark"><i class="fas fa-adjust me-1"></i>{{ __('مدفوع جزئياً') }}</span>
                                            @else
                                                <span class="badge bg-success"><i class="fas fa-check me-1"></i>{{ __('مدفوع') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @endif
                                    
                                    @foreach($paidLabTests as $labTest)
                                    <tr class="{{ $labTest->status === 'cancelled' && $labTest->payment_status === 'pending_refund' ? 'table-warning' : 'table-success' }}">
                                        <td>
                                            <i class="fas fa-vial {{ $labTest->status === 'cancelled' ? 'text-danger' : 'text-success' }} me-2"></i>
                                            {{ __('تحليل') }}
                                        </td>
                                        <td>
                                            @if($labTest->labTest)
                                                {{ $labTest->labTest->name }} ({{ $labTest->labTest->code ?? '-' }})
                                            @else
                                                <em>{{ __('غير محدد') }}</em> (ID #{{ $labTest->lab_test_id }})
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            @if($labTest->is_package_included)
                                                <span class="badge bg-info text-dark">{{ __('مشمول بالباقة (0 د.ع)') }}</span>
                                            @else
                                                {{ number_format(optional($labTest->labTest)->price ?? 0, 0) }}
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if($labTest->status === 'cancelled' && $labTest->payment_status === 'pending_refund')
                                                <button type="button" class="btn btn-danger btn-xs px-2 py-0.5 fw-bold" onclick="submitSingleSurgeryLabRefund('{{ route('cashier.surgeries.lab-tests.refund', [$surgery, $labTest]) }}', @js($labTest->labTest?->name ?? 'التحليل'))">
                                                    <i class="fas fa-undo-alt me-1"></i>{{ __('استرجاع وتخفيض الضمان') }}
                                                </button>
                                            @elseif($labTest->payment_status === 'refunded')
                                                @php
                                                    $matchedLabRefundPay = $surgery->payments
                                                        ->where('amount', '<', 0)
                                                        ->where('payment_type', 'surgery_lab')
                                                        ->whereNull('voided_at')
                                                        ->filter(fn ($p) => str_contains((string) $p->description, (string) ($labTest->labTest?->name ?? '')))
                                                        ->last();
                                                @endphp
                                                <div class="d-inline-flex align-items-center gap-1">
                                                    <span class="badge bg-secondary"><i class="fas fa-undo me-1"></i>{{ __('مسترجع') }}</span>
                                                    @if($matchedLabRefundPay)
                                                        <a href="{{ route('cashier.receipt.print', $matchedLabRefundPay->id) }}" target="_blank" class="btn btn-xs btn-outline-primary py-0 px-2" title="{{ __('طباعة وصل الاسترجاع') }}">
                                                            <i class="fas fa-print me-1"></i>{{ $matchedLabRefundPay->receipt_number }}
                                                        </a>
                                                    @endif
                                                </div>
                                            @else
                                                <span class="badge bg-success"><i class="fas fa-check me-1"></i>{{ __('مدفوع') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                    
                                    @foreach($paidRadiologyTests as $radiologyTest)
                                    <tr class="table-success">
                                        <td>
                                            <i class="fas fa-radiation text-success me-2"></i>
                                            {{ __('أشعة') }}
                                        </td>
                                        <td>{{ $radiologyTest->radiologyType->name ?? __('غير محدد') }}</td>
                                        <td class="text-end">
                                            @if($radiologyTest->is_package_included)
                                                <span class="badge bg-info text-dark">{{ __('مشمول بالباقة (0 د.ع)') }}</span>
                                            @else
                                                {{ number_format($radiologyTest->radiologyType->base_price ?? 0, 0) }}
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-success"><i class="fas fa-check me-1"></i>{{ __('مدفوع') }}</span>
                                        </td>
                                    </tr>
                                    @endforeach

                                    @foreach($paidExtraServices as $extraService)
                                    <tr class="table-success">
                                        <td>
                                            <i class="fas fa-concierge-bell text-success me-2"></i>
                                            {{ __('خدمة إضافية') }}
                                        </td>
                                        <td>{{ $extraService->name ?? __('غير محدد') }}</td>
                                        <td class="text-end">
                                            @if($extraService->is_package_included)
                                                <span class="badge bg-info text-dark">{{ __('مشمول بالباقة (0 د.ع)') }}</span>
                                            @else
                                                {{ number_format($extraService->total_amount ?? 0, 0) }}
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-success"><i class="fas fa-check me-1"></i>{{ __('مدفوع') }}</span>
                                        </td>
                                    </tr>
                                    @endforeach

                                    @foreach($paidConsultations as $consultation)
                                    <tr class="table-success">
                                        <td>
                                            <i class="fas fa-user-md text-success me-2"></i>
                                            {{ __('استشارة طبية') }}
                                        </td>
                                        <td>{{ __('د.') }} {{ $consultation->doctor?->user?->name ?? __('طبيب استشاري') }} ({{ $consultation->specialty ?: __('استشارة تخصصية') }})</td>
                                        <td class="text-end">
                                            @if($consultation->is_package_included)
                                                <span class="badge bg-info text-dark">{{ __('مشمول بالباقة (0 د.ع)') }}</span>
                                            @else
                                                {{ number_format($consultation->fee ?? 0, 0) }}
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-success"><i class="fas fa-check me-1"></i>{{ __('مدفوع') }}</span>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="table-success">
                                    <tr>
                                        <td colspan="2" class="text-end"><strong>{{ __('إجمالي المدفوع المعتمد:') }}</strong></td>
                                        <td class="text-end"><strong>{{ number_format($paidAmount, 0) }} IQD</strong></td>
                                        <td></td>
                                    </tr>
                                    @if($patientPaidCash > 0 && ($insurancePaidAmount > 0 || in_array($defaultInsurance, ['hi', 'moi'])))
                                    <tr class="text-muted" style="font-size: 0.85rem; background-color: #f8fafc;">
                                        <td colspan="4" class="text-end py-2">
                                            <span class="text-success fw-bold"><i class="fas fa-user-check me-1"></i>{{ __('المسدد نقداً من المريض:') }} {{ number_format($patientPaidCash, 0) }} {{ __('د.ع') }}</span>
                                            <span class="mx-2 text-muted">|</span>
                                            <span class="text-info-emphasis fw-bold"><i class="fas fa-shield-alt me-1"></i>{{ __('مطالبة وتغطية الضمان:') }} {{ number_format($insurancePaidAmount, 0) }} {{ __('د.ع') }}</span>
                                        </td>
                                    </tr>
                                    @endif
                                </tfoot>
                            </table>
                            </div>
                        </div>
                    </div>
                    @endif

                    @php
                        $surgeryRefundPayments = $surgery->payments->where('amount', '<', 0)->whereNull('voided_at')->values();
                    @endphp
                    @if($surgeryRefundPayments->isNotEmpty())
                        <div class="card border-danger-subtle shadow-sm rounded-3 mb-3">
                            <div class="card-header bg-danger-subtle text-danger-emphasis py-2 px-3 d-flex align-items-center justify-content-between">
                                <span class="fw-bold small"><i class="fas fa-undo-alt me-1"></i> {{ __('وصولات الاسترجاع الصادرة') }} ({{ $surgeryRefundPayments->count() }})</span>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle mb-0" style="font-size: 0.82rem;">
                                        <thead class="table-light">
                                            <tr>
                                                <th>{{ __('رقم الوصل') }}</th>
                                                <th>{{ __('التفاصيل') }}</th>
                                                <th class="text-end">{{ __('المسترجع للمريض') }}</th>
                                                <th class="text-end">{{ __('تخفيض الضمان') }}</th>
                                                <th class="text-center">{{ __('الطباعة') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($surgeryRefundPayments as $rp)
                                                <tr>
                                                    <td class="font-monospace fw-bold text-danger">{{ $rp->receipt_number }}</td>
                                                    <td>{{ $rp->description }}</td>
                                                    <td class="text-end fw-bold text-danger">{{ number_format(abs((float) $rp->amount), 0) }} {{ __('د.ع') }}</td>
                                                    <td class="text-end fw-bold text-info-emphasis">{{ number_format(abs((float) ($rp->insurance_share ?? 0)), 0) }} {{ __('د.ع') }}</td>
                                                    <td class="text-center">
                                                        <a href="{{ route('cashier.receipt.print', $rp->id) }}" target="_blank" class="btn btn-xs btn-outline-danger rounded-pill px-2.5">
                                                            <i class="fas fa-print me-1"></i> {{ __('طباعة الوصل') }}
                                                        </a>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if($totalExcess > 0)
                    <!-- شريط استرجاع الفائض المدمج -->
                    <div class="border rounded-3 mb-3 p-2.5" style="{{ $isCancelled ? 'background: #fff1f2; border-color: #fecdd3 !important;' : 'background: #eff6ff; border-color: #bfdbfe !important;' }}">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge rounded-pill px-2.5 py-1 fw-bold" style="{{ $isCancelled ? 'background: #ffe4e6; color: #be123c;' : 'background: #dbeafe; color: #1d4ed8;' }}">
                                    <i class="fas {{ $isCancelled ? 'fa-ban' : 'fa-undo' }} me-1"></i>
                                    {{ $isCancelled ? __('مسترجع عملية ملغاة:') : __('فائض مستحق للاسترجاع:') }}
                                    {{ number_format($totalExcess, 0) }} {{ __('د.ع') }}
                                </span>
                                @if(!$isCancelled && $excessRoomFee > 0 && $excessSurgeryFee > 0)
                                    <small class="text-muted">({{ __('غرفة:') }} {{ number_format($excessRoomFee, 0) }} + {{ __('عملية:') }} {{ number_format($excessSurgeryFee, 0) }})</small>
                                @elseif(!$isCancelled && $excessRoomFee > 0)
                                    <small class="text-muted">({{ __('فارق الغرفة') }})</small>
                                @elseif($isCancelled && $surgery->insurance_type && $surgery->insurance_type !== 'none')
                                    <small class="text-muted">{{ __('تم إلغاء مطالبة التأمين تلقائياً') }}</small>
                                @endif
                            </div>

                            @if(!$isRefundMode)
                            <form action="{{ route('cashier.surgeries.payment.refund', $surgery->id) }}" method="POST" class="d-flex flex-wrap align-items-center gap-2 m-0">
                                @csrf
                                <div class="d-flex align-items-center gap-2 bg-white border rounded-pill px-2.5 py-1">
                                    <label class="form-check-label small fw-semibold mb-0" style="cursor: pointer;">
                                        <input class="form-check-input me-1" type="radio" name="payment_method" value="cash" checked required> {{ __('نقدي') }}
                                    </label>
                                    <label class="form-check-label small fw-semibold mb-0" style="cursor: pointer;">
                                        <input class="form-check-input me-1" type="radio" name="payment_method" value="card"> {{ __('بطاقة') }}
                                    </label>
                                </div>
                                <input type="text" class="form-control form-control-sm rounded-pill" name="notes" style="width: 190px;" placeholder="{{ __('ملاحظة الاسترجاع...') }}">
                                <button type="submit" class="btn btn-sm {{ $isCancelled ? 'btn-danger' : 'btn-primary' }} rounded-pill px-3 fw-bold">
                                    <i class="fas fa-check-circle me-1"></i> {{ __('استرجاع') }} {{ number_format($totalExcess, 0) }}
                                </button>
                            </form>
                            @endif
                        </div>
                    </div>
                    @endif

                    @if(!$isCancelled || $isRefundMode)
                    <!-- شريط أدوات سريع: إضافة خدمة + تعديل الضمان/الخصم -->
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 px-3 py-2 border rounded-3" style="background: #f8fafc;">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <button type="button" class="btn btn-sm fw-bold rounded-pill px-3" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; font-size: 0.78rem;" data-bs-toggle="collapse" data-bs-target="#addExtraServiceCollapse">
                                <i class="fas fa-plus-circle me-1"></i> {{ __('إضافة خدمة إضافية / فندقية') }}
                            </button>
                            @if(($pendingAmount > 0 || $hasPendingItems))
                                <button type="button" class="btn btn-sm fw-bold rounded-pill px-3" style="background: #dbeafe; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.78rem;" data-bs-toggle="collapse" data-bs-target="#coverageDiscountCollapse">
                                    <i class="fas fa-sliders-h me-1"></i> {{ $defaultInsurance !== 'none' ? __('تفاصيل الضمان والتحمل') : __('إضافة خصم مالي') }}
                                </button>
                            @endif
                        </div>
                        <small style="color: #64748b; font-size: 0.76rem;">
                            <i class="fas fa-info-circle me-1"></i>{{ __('حدّد البنود المطلوبة بالأسفل ثم اختر طريقة الدفع') }}
                        </small>
                    </div>

                    <div class="collapse mb-3" id="addExtraServiceCollapse">
                        <div class="card border border-warning rounded-3 shadow-sm bg-white overflow-visible position-relative" style="z-index: 1050;">
                            <div class="card-body p-3">
                                <!-- شرائح التصفية السريعة للفئات -->
                                <div class="d-flex flex-wrap align-items-center gap-1.5 mb-3 p-2 bg-light rounded-3 border border-secondary border-opacity-10">
                                    <span class="small text-muted fw-bold me-1"><i class="fas fa-filter me-1 text-warning"></i> {{ __('تصنيف الخدمات:') }}</span>
                                    <button type="button" class="btn btn-sm btn-warning fw-bold rounded-pill px-2.5 py-0.5 extra-cat-filter-btn active shadow-xs" data-category="all" style="font-size: 11px;">
                                        {{ __('الكل') }} ({{ $availableExtraServices->count() }})
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-0.5 extra-cat-filter-btn" data-category="medical" style="font-size: 11px;">
                                        <i class="fas fa-heartbeat text-danger me-1"></i> {{ __('فحوصات وسريرية') }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-0.5 extra-cat-filter-btn" data-category="accommodation" style="font-size: 11px;">
                                        <i class="fas fa-bed text-primary me-1"></i> {{ __('فندقية ومرافق') }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-0.5 extra-cat-filter-btn" data-category="administrative" style="font-size: 11px;">
                                        <i class="fas fa-file-invoice text-info me-1"></i> {{ __('إدارية وطبلة') }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-0.5 extra-cat-filter-btn" data-category="decorating" style="font-size: 11px;">
                                        <i class="fas fa-ribbon me-1" style="color: #e91e63;"></i> {{ __('تزيين الغرف') }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-0.5 extra-cat-filter-btn" data-category="fine" style="font-size: 11px;">
                                        <i class="fas fa-exclamation-triangle text-danger me-1"></i> {{ __('غرامات ومخالفات') }}
                                    </button>
                                </div>

                                <form action="{{ route('cashier.surgeries.extra-services.add', $surgery) }}" method="POST" id="addExtraServiceForm">
                                    @csrf
                                    <div class="row g-2 align-items-end">
                                        <div class="col-lg-5 col-md-6">
                                            <label class="form-label small text-dark mb-1 fw-bold">
                                                <i class="fas fa-search text-warning me-1"></i>
                                                {{ __('ابحث أو اختر الخدمة الإضافية') }} <span class="text-danger">*</span>
                                            </label>
                                            <div class="position-relative icd10-autocomplete-wrapper extra-service-autocomplete-wrapper">
                                                <div class="input-group input-group-sm shadow-xs">
                                                    <span class="input-group-text bg-warning text-dark border-warning px-2.5">
                                                        <i class="fas fa-search" id="extra-service-search-icon"></i>
                                                    </span>
                                                    <input type="text"
                                                           class="form-control form-control-sm fw-bold border-warning"
                                                           id="service_name_input"
                                                           name="service_name"
                                                           placeholder="{{ __('انقر لعرض الخدمات أو اكتب للبحث (سريرية، فندقية، تزيين...)...') }}"
                                                           required
                                                           autocomplete="off">
                                                    <button type="button" class="btn btn-outline-secondary px-2.5 d-none" id="btn-clear-extra-service" title="{{ __('مسح الحقل') }}">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </div>
                                                <input type="hidden" name="service_id" id="service_id_hidden">
                                                <input type="hidden" name="service_category" id="service_category_hidden" value="general">

                                                <!-- القائمة المنسدلة الذكية المرتبة المطابقة تماماً لتصميم ICD-10 -->
                                                <div id="extra_services_dropdown" class="icd10-autocomplete-dropdown shadow-lg d-none"></div>
                                            </div>
                                        </div>
                                        <div class="col-lg-3 col-md-3 col-sm-6">
                                            <label class="form-label small text-dark mb-1 fw-bold">
                                                <i class="fas fa-coins text-success me-1"></i>
                                                {{ __('السعر للوحدة (IQD)') }} <span class="text-danger">*</span>
                                            </label>
                                            <div class="input-group input-group-sm shadow-xs">
                                                <span class="input-group-text bg-light text-success fw-bold">IQD</span>
                                                <input type="number" class="form-control form-control-sm fw-bold text-success fs-6 text-end" id="service_price_input" name="service_price" min="0" step="any" placeholder="0" required>
                                            </div>
                                        </div>
                                        <div class="col-lg-1 col-md-2 col-sm-6">
                                            <label class="form-label small text-dark mb-1 fw-bold text-center d-block">
                                                <i class="fas fa-cubes text-secondary me-1"></i>
                                                {{ __('العدد') }}
                                            </label>
                                            <input type="number" class="form-control form-control-sm text-center fw-bold shadow-xs" id="service_qty_input" name="service_quantity" min="1" value="1">
                                        </div>
                                        <div class="col-lg-2 col-md-8 col-sm-8">
                                            <label class="form-label small text-muted mb-1 fw-bold">
                                                <i class="fas fa-comment-alt text-muted me-1"></i>
                                                {{ __('ملاحظات أو تفاصيل') }}
                                            </label>
                                            <input type="text" class="form-control form-control-sm shadow-xs" name="service_notes" placeholder="{{ __('تفاصيل اختيارية...') }}">
                                        </div>
                                        <div class="col-lg-2 col-md-4 col-sm-4">
                                            <button type="submit" class="btn btn-warning btn-sm w-100 fw-bold text-dark shadow-xs d-flex align-items-center justify-content-center gap-1 py-1.5" id="btnAddExtraService">
                                                <i class="fas fa-plus-circle"></i>
                                                <span>{{ __('إضافة الخدمة') }}</span>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- بطاقة تأكيد الخدمة المختارة النشطة -->
                                    <div id="selected_extra_service_card" class="mt-2.5 p-2 px-3 rounded-3 border bg-warning bg-opacity-10 border-warning border-opacity-25 d-flex align-items-center justify-content-between d-none">
                                        <div class="d-flex align-items-center gap-2.5">
                                            <span class="badge bg-warning text-dark font-monospace px-2.5 py-1" id="selected_extra_cat_badge">{{ __('خدمة إضافية') }}</span>
                                            <div>
                                                <strong class="text-dark small d-block" id="selected_extra_name_text">{{ __('اسم الخدمة') }}</strong>
                                                <span class="text-muted small" style="font-size: 11px;">{{ __('السعر المعتمد بالدليل:') }} <strong class="text-success" id="selected_extra_price_text">0 {{ __('د.ع') }}</strong></span>
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none p-0 d-flex align-items-center gap-1" id="btn_change_extra_service">
                                            <i class="fas fa-times-circle"></i>
                                            <span style="font-size: 11px;">{{ __('تغيير أو اختيار خدمة أخرى') }}</span>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    @endif


                    @if(!$isCancelled && is_null($surgery->room_id))
                        <div class="alert alert-warning border-warning shadow-sm mb-3 d-flex align-items-center gap-2">
                            <i class="fas fa-bed text-warning-emphasis fs-5"></i>
                            <div>
                                <strong>{{ __('تنبيه تسكين:') }}</strong>
                                {{ __('هذا المريض في قائمة الانتظار ولم تُخصص له غرفة بعد. يمكنك تسديد مستحقات العملية والفحوصات الآن (أجرة الغرفة = 0 د.ع حالياً، وعند تخصيص غرفة لاحقاً سيتم احتسابها تلقائياً).') }}
                            </div>
                        </div>
                    @endif

                    @if(!$isCancelled && $surgery->billing_status === 'pending_review')
                        <div class="alert alert-warning border-warning shadow-sm mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <i class="fas fa-calculator me-2"></i>
                                <strong>{{ __('تنبيه تسعير:') }}</strong>
                                {{ __('تم تعديل نوع أو عمليات هذه العملية وهي بانتظار اعتماد السعر الجديد من قسم الحسابات. يمكنك تسديد أجور الغرفة والفحوصات والاستشارات الآن.') }}
                            </div>
                            @can('review surgery prices')
                                <a href="{{ route('accountant.surgeries.review', $surgery) }}" class="btn btn-sm btn-warning fw-bold text-dark">
                                    <i class="fas fa-coins me-1"></i> {{ __('فتح شاشة تسعير العملية') }}
                                </a>
                            @endcan
                        </div>
                    @endif

                    @if((!$isCancelled || $isRefundMode) && ($pendingAmount > 0 || $hasPendingItems))
                    <!-- نموذج الدفع للعناصر المعلقة / استرجاع وتسوية العملية -->
                    <form action="{{ $isRefundMode ? route('cashier.surgeries.payment.refund', $surgery->id) : route('cashier.surgeries.payment.process', $surgery->id) }}" method="POST" id="paymentForm" novalidate>
                        @csrf
                        <input type="hidden" name="additional_operations_rendered" value="1">
                        <input type="hidden" name="package_included_submitted" value="1">

                        <div class="row g-3 align-items-start">
                            <div class="col-lg-8">

                        <div class="collapse mb-3" id="coverageDiscountCollapse">
                        @if($defaultInsurance !== 'none')
                            <!-- قسم الضمان الصحي ونسبة التحمل التلقائية المحمية للعمليات -->
                            <div class="p-3 mb-4 rounded-3 border" style="background-color: #f8fafc;">
                                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                    <h6 class="fw-bold text-primary mb-0 d-flex align-items-center gap-2">
                                        <i class="fas fa-shield-alt"></i>
                                        {{ __('تغطية الضمان ونسبة التحمل (Co-payment)') }} {{ __('للعملية الجراحية') }}
                                    </h6>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-success" id="copayBadge">
                                            {{ $defaultInsurance === 'hi' ? __('مشمول بالضمان الصحي الوطني') : __('مشمول بضمان قوى الأمن') }}
                                        </span>
                                        <span class="badge bg-secondary-subtle text-secondary border small py-1 px-2 rounded-pill">
                                            <i class="fas fa-lock me-1"></i>{{ __('مثبتة آلياً ومحمية') }}
                                        </span>
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <!-- جهة الضمان -->
                                    <div class="col-md-6" id="insurance_type_wrapper">
                                        <label class="form-label fw-bold small text-muted">{{ __('جهة الضمان / التأمين') }}</label>
                                        <div class="p-2 rounded bg-white border d-flex align-items-center justify-content-between">
                                            <span class="fw-bold text-dark">
                                                <i class="fas fa-check-circle text-success me-1"></i>
                                                {{ $defaultInsurance === 'hi' ? __('هيئة الضمان الصحي الوطني (HI)') : __('ضمان قوى الأمن الداخلي (وزارة الداخلية)') }}
                                            </span>
                                            <input type="hidden" name="insurance_type" id="insurance_type" value="{{ $defaultInsurance }}">
                                        </div>
                                    </div>

                                    <!-- رقم بطاقة الضمان -->
                                    <div class="col-md-6" id="insurance_card_col">
                                        <label class="form-label fw-bold small text-muted">{{ __('رقم بطاقة / دفتر الضمان') }}</label>
                                        <input type="text" class="form-control" id="insurance_card_no" name="insurance_card_no" 
                                               value="{{ old('insurance_card_no', $defaultCardNo) }}" placeholder="{{ __('أدخل رقم الهوية أو الدفتر') }}" readonly>
                                    </div>

                                    @if($hiCategory)
                                    <div class="col-12" id="patient_hi_category_badge">
                                        <div class="p-2 rounded bg-white border d-flex align-items-center justify-content-between flex-wrap gap-2">
                                            <div>
                                                <span class="badge bg-info text-dark me-1"><i class="fas fa-layer-group me-1"></i>{{ $hiCategory->name }} ({{ __('الفئة') }} {{ $hiCategory->code }})</span>
                                                <small class="text-muted">{{ __('نسبة استقطاع العمليات الجراحية:') }} <strong class="text-primary">{{ (float)$hiCategory->surgery_copay }}%</strong></small>
                                            </div>
                                            @if($hiCategory->requires_thermal_stamp)
                                                <span class="badge bg-danger text-white"><i class="fas fa-stamp me-1"></i>{{ __('شرط الختم الحراري (0%)') }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    @endif

                                    <!-- نسبة التحمل -->
                                    <div class="col-12" id="copay_section">
                                        @php
                                            $canEditCopay = auth()->user() && auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
                                        @endphp
                                        <div class="p-2.5 rounded-3 bg-white border d-flex align-items-center justify-content-between flex-wrap gap-2 shadow-xs">
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="fas fa-percentage text-primary fs-5"></i>
                                                <div>
                                                    <span class="small text-muted d-block">{{ __('نسبة استقطاع رسوم العملية الجراحية على المريض:') }}</span>
                                                    <strong class="text-primary fs-6" id="display_copay_badge">{{ (float)$defaultCopay }}%</strong>
                                                </div>
                                            </div>
                                            
                                            @if($canEditCopay)
                                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                                    <span class="badge bg-warning-subtle text-dark border border-warning px-2.5 py-1 small fw-bold">
                                                        <i class="fas fa-user-shield me-1 text-warning"></i>{{ __('صلاحية الأدمن: تعديل استثنائي لنسبة العملية') }}
                                                    </span>
                                                    <div class="input-group input-group-sm" style="width: 130px;">
                                                        <span class="input-group-text bg-light fw-bold text-primary">%</span>
                                                        <input type="number" 
                                                               class="form-control form-control-sm fw-bold text-center text-primary" 
                                                               id="copay_percentage" 
                                                               name="copay_percentage" 
                                                               value="{{ (float)$defaultCopay }}" 
                                                               min="0" 
                                                               max="100" 
                                                               step="1" 
                                                               title="{{ __('تعديل نسبة العملية استثنائياً (مثل ناظور المعدة)') }}">
                                                    </div>
                                                    <button type="button" 
                                                            class="btn btn-sm btn-primary rounded-pill px-3 fw-bold d-inline-flex align-items-center gap-1 shadow-xs" 
                                                            id="btn_save_copay_permanently"
                                                            data-url="{{ route('cashier.surgeries.copay.update', $surgery->id) }}"
                                                            title="{{ __('حفظ النسبة في سجل العملية ليتمكن موظف الكاشير من فتحها وتسديدها فوراً بهذه النسبة') }}">
                                                        <i class="fas fa-save"></i>
                                                        <span>{{ __('حفظ وتثبيت النسبة') }}</span>
                                                    </button>
                                                </div>
                                            @else
                                                <div class="text-end">
                                                    <span class="badge bg-light text-dark border px-2.5 py-1 small fw-bold d-inline-flex align-items-center gap-1">
                                                        <i class="fas fa-lock text-success"></i>
                                                        {{ __('مقفلة ومثبتة رسمياً للعملية: ') }} <strong class="text-primary">{{ (float)$defaultCopay }}%</strong>
                                                    </span>
                                                    <input type="hidden" id="copay_percentage" name="copay_percentage" value="{{ (float)$defaultCopay }}">
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <!-- بطاقة معاينة الحسبة المالية المباشرة للضمان -->
                                <div class="row g-2 mt-3 pt-3 border-top text-center" id="live_pricing_summary">
                                    <div class="col-4">
                                        <div class="bg-white p-2 rounded border">
                                            <small class="text-muted d-block">{{ __('إجمالي المبلغ المحدد') }}</small>
                                            <strong class="text-dark fs-6" id="display_approved_price">{{ number_format($pendingAmount, 0) }} {{ __('د.ع') }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white p-2 rounded border border-success">
                                            <small class="text-success d-block fw-bold">{{ __('حصة المريض (المستلم نقداً)') }}</small>
                                            <strong class="text-success fs-6" id="display_patient_share">{{ number_format($pendingAmount, 0) }} {{ __('د.ع') }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white p-2 rounded border border-info">
                                            <small class="text-info d-block fw-bold">{{ __('حصة الضمان') }} ({{ __('مطالبة') }})</small>
                                            <strong class="text-info fs-6" id="display_insurance_share">0 {{ __('د.ع') }}</strong>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @else
                            <!-- قسم الدفع النقدي والخصم الخاص (عمليات خارج الضمان 100%) -->
                            <input type="hidden" name="insurance_type" id="insurance_type" value="none">
                            <input type="hidden" id="copay_percentage" name="copay_percentage" value="100">

                            <div class="p-3 mb-4 rounded-3 border" style="background-color: #f8fafc;">
                                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                    <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                        <i class="fas fa-wallet text-success"></i>
                                        {{ __('حساب الدفع النقدي والخصم الخاص') }} ({{ __('عمليات جراحية') }})
                                    </h6>
                                    <span class="badge bg-secondary-subtle text-secondary border px-3 py-1 rounded-pill">
                                        {{ __('دفع نقدي كامل (خارج الضمان)') }}
                                    </span>
                                </div>

                                <!-- صندوق الخصم المالي بكتابة ومقترحات -->
                                <div class="p-3 rounded-3 bg-white border border-danger border-opacity-25 shadow-2xs mb-3" id="discount_section">
                                    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="fas fa-tags text-danger"></i>
                                            <label class="form-label fw-bold small text-dark mb-0">
                                                {{ __('خصم خاص / إداري للمريض:') }}
                                            </label>
                                            <span class="badge bg-danger fs-6 px-3 py-1" id="display_discount_badge">
                                                0%
                                            </span>
                                        </div>
                                        <span class="text-muted small">
                                            <i class="fas fa-keyboard text-secondary me-1"></i>
                                            {{ __('اكتب النسبة مباشرة أو اختر من المقترحات') }}
                                        </span>
                                    </div>
                                    <div class="row g-2 align-items-center">
                                        <div class="col-md-3">
                                            <label class="form-label small text-muted mb-1 fw-bold">{{ __('نسبة الخصم %') }}</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-danger fw-bold">%</span>
                                                <input type="number" 
                                                       class="form-control form-control-sm fw-bold text-danger" 
                                                       id="discount_percentage" 
                                                       name="discount_percentage" 
                                                       min="0" 
                                                       max="100" 
                                                       step="5" 
                                                       value="0" 
                                                       placeholder="0" 
                                                       list="surgery_discount_percentage_suggestions">
                                                <datalist id="surgery_discount_percentage_suggestions">
                                                    <option value="0">0% ({{ __('بدون خصم') }})</option>
                                                    <option value="5">5%</option>
                                                    <option value="10">10%</option>
                                                    <option value="15">15%</option>
                                                    <option value="20">20%</option>
                                                    <option value="25">25%</option>
                                                    <option value="30">30%</option>
                                                    <option value="35">35%</option>
                                                    <option value="40">40%</option>
                                                    <option value="45">45%</option>
                                                    <option value="50">50%</option>
                                                    <option value="55">55%</option>
                                                    <option value="60">60%</option>
                                                    <option value="70">70%</option>
                                                    <option value="75">75%</option>
                                                    <option value="80">80%</option>
                                                    <option value="90">90%</option>
                                                    <option value="100">100% ({{ __('إعفاء كامل') }})</option>
                                                </datalist>
                                            </div>
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label small text-muted mb-1 fw-bold">{{ __('سبب الخصم أو التوجيه') }}</label>
                                            <input type="text" class="form-control form-control-sm" id="discount_reason" name="discount_reason" 
                                                   placeholder="{{ __('سبب الخصم أو الجهة المخولة (إدارة / طبيب / إنساني)...') }}" 
                                                   list="surgery_discount_reason_suggestions">
                                            <datalist id="surgery_discount_reason_suggestions">
                                                <option value="{{ __('خصم إدارة') }}"></option>
                                                <option value="{{ __('إعفاء بتوجيه الطبيب') }}"></option>
                                                <option value="{{ __('تخفيض إنساني') }}"></option>
                                                <option value="{{ __('حالة عملية خاصة') }}"></option>
                                                <option value="{{ __('خصم موظف / ذوي موظف') }}"></option>
                                                <option value="{{ __('موافقة المدير التنفيذي') }}"></option>
                                            </datalist>
                                        </div>
                                        <div class="col-md-4 text-md-end pt-md-3">
                                            <span class="text-danger fw-bold small" id="display_discount_amount">
                                                {{ __('قيمة الخصم:') }} 0 {{ __('د.ع') }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- بطاقة معاينة الحسبة المالية المباشرة للنقدي -->
                                <div class="row g-2 pt-2 border-top text-center" id="live_pricing_summary">
                                    <div class="col-6">
                                        <div class="bg-white p-2 rounded border">
                                            <small class="text-muted d-block">{{ __('إجمالي المبلغ المحدد') }}</small>
                                            <strong class="text-dark fs-6" id="display_approved_price">{{ number_format($pendingAmount, 0) }} {{ __('د.ع') }}</strong>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="bg-white p-2 rounded border border-success">
                                            <small class="text-success d-block fw-bold">{{ __('الصافي المطلوب قبضه نقداً') }}</small>
                                            <strong class="text-success fs-6" id="display_patient_share">{{ number_format($pendingAmount, 0) }} {{ __('د.ع') }}</strong>
                                            <div id="summary_discount_note" class="text-danger small mt-1 fw-bold d-none">
                                                <i class="fas fa-tag me-1"></i>{{ __('خصم:') }} <span id="summary_discount_val">0 {{ __('د.ع') }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                        </div>

                        <!-- العناصر المعلقة للدفع -->
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="text-warning mb-0">
                                    <i class="fas fa-clock me-2"></i>
                                    {{ __('العناصر المعلقة - اختر ما تريد دفعه الآن مع ضبط الشمولية بالباقة') }}
                                </h6>
                                <div>
                                    <button type="button" class="btn btn-sm btn-outline-success me-2" id="selectAllBtn">
                                        <i class="fas fa-check-double me-1"></i>
                                        {{ __('تحديد الكل للدفع') }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="deselectAllBtn">
                                        <i class="fas fa-times me-1"></i>
                                        {{ __('إلغاء تحديد الكل') }}
                                    </button>
                                </div>
                            </div>

                            @php
                                $surgeryAddedPendingExtras = $pendingExtraServices->where('added_from', 'surgery');
                            @endphp
                            @if($surgeryAddedPendingExtras->count() > 0)
                                <div class="alert alert-success border-success border-opacity-50 d-flex align-items-center justify-content-between flex-wrap gap-2 py-2 px-3 mb-3 rounded-3 shadow-xs">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="fas fa-bell text-success"></i>
                                        <span class="fw-bold text-success">{{ __('تنبيه: توجد خدمات إضافية مضافة من قسم العمليات بانتظار القبض:') }}</span>
                                        <span class="small text-dark fw-semibold">{{ $surgeryAddedPendingExtras->pluck('name')->join('، ') }}</span>
                                    </div>
                                    <span class="badge bg-success text-white rounded-pill px-2.5">{{ $surgeryAddedPendingExtras->count() }} {{ __('جديدة') }}</span>
                                </div>
                            @endif

                            <div class="table-responsive">
                                <table class="table table-bordered align-middle table-hover shadow-2xs rounded-3 overflow-hidden" id="surgeryItemsTable">
                                    <thead class="table-primary text-dark" style="background: linear-gradient(135deg, #e0e7ff 0%, #ede9fe 100%);">
                                        <tr>
                                            <th style="width: 45px;" class="text-center">
                                                <i class="fas fa-check-square"></i>
                                            </th>
                                            <th>{{ __('البند والخدمة') }}</th>
                                            <th class="text-end" style="width: 150px;">{{ __('السعر المعتمد') }}</th>
                                            <th class="text-end" style="width: 150px;">{{ __('تحمل المريض (نقداً)') }}</th>
                                            <th class="text-end" style="width: 140px;">{{ __('حصة الضمان (ذمة)') }}</th>
                                            <th class="text-center" style="width: 220px;">{{ __('الإجراء والشمول بالباقة') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <!-- 1. رسوم العملية الأساسية (إذا لم تُدفع بالكامل) -->
                                        @php $lockSurgeryPayForReview = ($surgery->billing_status === 'pending_review'); @endphp
                                        @if(!$primarySurgeryFeePaid && ($remainingPrimarySurgeryFee > 0 || ($isInsurance && $primarySurgeryFee > 0)))
                                        <tr class="table-light align-middle">
                                            <td class="text-center">
                                                <input type="checkbox" 
                                                       class="form-check-input payment-item" 
                                                       id="pay_surgery_checkbox"
                                                       name="pay_surgery" 
                                                       value="1"
                                                       data-is-custom="true"
                                                       {{ $lockSurgeryPayForReview ? 'disabled' : 'checked' }}>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <i class="fas fa-procedures text-danger fs-5"></i>
                                                    <div>
                                                        <strong class="text-dark fs-6">{{ $surgery->surgery_type ?? __('عملية جراحية') }}</strong>
                                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle ms-1">{{ __('العملية الأساسية') }}</span>
                                                        @if($lockSurgeryPayForReview)
                                                            <span class="badge bg-warning text-dark ms-1">{{ __('معلقة لحين اعتماد الحسابات') }}</span>
                                                        @endif
                                                        <div class="small text-muted mt-1">
                                                            {{ __('أجور الجراحة الأساسية:') }} {{ number_format($primarySurgeryFee, 0) }} {{ __('د.ع') }}
                                                        </div>
                                                        @if($primarySurgeryPaidAmount > 0)
                                                            <span class="badge bg-warning text-dark mt-1">{{ __('تم دفع') }} {{ number_format($primarySurgeryPaidAmount, 0) }} {{ __('سابقاً') }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-end fw-bold">
                                                {{ number_format($primarySurgeryFee, 0) }} {{ __('د.ع') }}
                                            </td>
                                            <td class="text-end fw-bold text-success fs-6">
                                                <div class="input-group input-group-sm justify-content-end" id="custom_surgery_fee_group" style="max-width: 170px; margin-right: auto;">
                                                    <input type="number"
                                                           name="custom_surgery_fee"
                                                           id="custom_surgery_fee_input"
                                                           class="form-control form-control-sm text-end fw-bold text-success"
                                                           value="{{ (float) $remainingPrimarySurgeryFee }}"
                                                           data-default-value="{{ (float) $remainingPrimarySurgeryFee }}"
                                                           min="0"
                                                           step="any"
                                                           autocomplete="off">
                                                    <span class="input-group-text bg-light text-muted small">{{ __('د.ع') }}</span>
                                                </div>
                                                <div id="surgery_fee_override_reason_wrap" class="mt-1 d-none">
                                                    <input type="text"
                                                           name="surgery_fee_override_reason"
                                                           id="surgery_fee_override_reason"
                                                           class="form-control form-control-sm border-warning"
                                                           placeholder="{{ __('سبب تعديل رسوم العملية (مطلوب)...') }}"
                                                           maxlength="500"
                                                           autocomplete="off">
                                                </div>
                                                <strong id="surgery_fee_display" class="d-none">{{ number_format($remainingPrimarySurgeryFee, 0) }}</strong>
                                                <input type="hidden" id="surgery_fee_value" value="{{ $remainingPrimarySurgeryFee }}">
                                            </td>
                                            <td class="text-end text-muted fw-bold" id="surgery_insurance_display">
                                                {{ number_format(max(0, $primarySurgeryFee - $primaryTargetPatientFee), 0) }} {{ __('د.ع') }}
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-1.5 fw-bold" style="font-size: 0.82rem;">
                                                    <i class="fas fa-procedures me-1"></i>{{ __('أصل العملية الجراحية') }}
                                                </span>
                                                <input type="hidden" name="surgery_payment_type" value="full">
                                            </td>
                                        </tr>
                                        @endif

                                        <!-- 1.1 العمليات الإضافية (كل عملية بسطر رئيسي مستقل تحت العملية الأولى وبنفس حجمها) -->
                                        @if(!$isCancelled && $surgery->additionalOperations->isNotEmpty())
                                            @foreach($surgery->additionalOperations as $idx => $addOp)
                                                @php
                                                    $addBd = $addOp->calculatePricingBreakdown($surgery, $defaultInsurance, (float) $defaultCopay);
                                                @endphp
                                                @if(!$addBd['is_paid'] && ($addBd['remaining_patient_share'] > 0 || $addBd['gross_fee'] > 0))
                                                <tr class="table-light align-middle additional-op-row" data-add-op-id="{{ $addOp->id }}">
                                                    <td class="text-center">
                                                        <input type="checkbox"
                                                               class="form-check-input payment-item pay-additional-op-checkbox"
                                                               id="pay_add_op_{{ $addOp->id }}"
                                                               name="pay_additional_operations[]"
                                                               value="{{ $addOp->id }}"
                                                               data-fee="{{ (float) $addOp->fee }}"
                                                               data-paid="{{ (float) ($addOp->paid_amount ?? 0) }}"
                                                               data-coverage-type="{{ $addOp->coverage_type ?? 'insurance' }}"
                                                               data-copay-pct="{{ $addOp->copay_percentage !== null ? (float) $addOp->copay_percentage : '' }}"
                                                               {{ $lockSurgeryPayForReview ? 'disabled' : 'checked' }}>
                                                    </td>
                                                    <td>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <i class="fas fa-procedures text-primary fs-5"></i>
                                                            <div>
                                                                <strong class="text-dark fs-6">{{ $addOp->surgicalOperation?->name ?? __('عملية جراحية إضافية') }}</strong>
                                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1">{{ __('عملية إضافية') }} #{{ $idx + 2 }}</span>
                                                                @if($lockSurgeryPayForReview)
                                                                    <span class="badge bg-warning text-dark ms-1">{{ __('معلقة لحين اعتماد الحسابات') }}</span>
                                                                @endif
                                                                <div class="small text-muted mt-1">
                                                                    {{ __('أجور العملية الإضافية:') }} {{ number_format($addBd['gross_fee'], 0) }} {{ __('د.ع') }}
                                                                    @if(!empty($addOp->notes))
                                                                        — <span class="text-secondary">{{ $addOp->notes }}</span>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="text-end fw-bold">
                                                        {{ number_format($addBd['gross_fee'], 0) }} {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-end fw-bold text-success fs-6">
                                                        <strong class="add-op-patient-display">{{ number_format($addBd['remaining_patient_share'], 0) }}</strong> {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-end text-muted fw-bold add-op-insurance-display">
                                                        {{ number_format($addBd['insurance_share'], 0) }} {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-center">
                                                        @if($addBd['is_cash'])
                                                            <span class="badge bg-secondary text-white px-3 py-1.5 fw-bold" style="font-size: 0.82rem;">
                                                                <i class="fas fa-coins me-1"></i>{{ __('كاش نقدي (100%)') }}
                                                            </span>
                                                        @else
                                                            <span class="badge bg-info-subtle text-info border border-info-subtle px-3 py-1.5 fw-bold" style="font-size: 0.82rem;">
                                                                <i class="fas fa-shield-alt me-1"></i>{{ __('تأمين / داخلية') }} ({{ $addBd['effective_copay_pct'] }}%)
                                                            </span>
                                                        @endif
                                                    </td>
                                                </tr>
                                                @endif
                                            @endforeach
                                        @endif

                                        <!-- رسوم العملية (في وضع الاسترجاع للعملية الملغاة) -->
                                        @if($isRefundMode && $surgeryFeePaidAmount > 0)
                                        <tr class="table-danger align-middle">
                                            <td class="text-center">
                                                <input type="checkbox" class="form-check-input" checked disabled title="{{ __('أجور العملية مسترجعة بالكامل لأن العملية ملغاة') }}">
                                                <input type="hidden" name="refund_surgery_fee" value="1">
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <i class="fas fa-undo text-danger fs-5"></i>
                                                    <div>
                                                        <strong class="text-dark fs-6">{{ $surgery->surgery_type ?? __('عملية جراحية') }}</strong>
                                                        <span class="badge bg-danger text-white ms-1">{{ __('أجور العملية الجراحية (مسترجعة للمريض - عملية ملغاة)') }}</span>
                                                        <div class="small text-muted mt-1">
                                                            {{ __('المبلغ المسدد من المريض:') }} {{ number_format($surgeryFeePaidAmount, 0) }} {{ __('د.ع') }} ({{ __('سيتم إرجاعه كاملاً لعدم إجراء العملية') }})
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-end fw-bold text-muted text-decoration-line-through">
                                                {{ number_format($surgeryFeePaidAmount, 0) }} {{ __('د.ع') }}
                                            </td>
                                            <td class="text-end fw-bold text-danger fs-6">
                                                -{{ number_format($surgeryFeePaidAmount, 0) }} {{ __('د.ع') }}
                                            </td>
                                            <td class="text-end text-muted">-</td>
                                            <td class="text-center">
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-1.5 fw-bold">
                                                    <i class="fas fa-arrow-down me-1"></i> {{ __('مسترجع للمريض بالكامل') }}
                                                </span>
                                            </td>
                                        </tr>
                                        @endif

                                        <!-- رسوم الغرفة (إذا كانت محجوزة للعملية ولم تُدفع بالكامل أو مشمولة بالعملية) -->
                                        @if($surgery->room && (!$roomFeePaid || $remainingRoomFee > 0 || ($isStayIns && $roomFeePaidAmount == 0)))
                                        <tr class="table-primary align-middle">
                                            <td class="text-center">
                                                <input type="checkbox" 
                                                       class="form-check-input payment-item" 
                                                       id="pay_room_checkbox"
                                                       name="pay_room" 
                                                       value="1"
                                                       data-is-custom="true"
                                                       checked>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <i class="fas fa-door-open text-primary fs-5"></i>
                                                    <div class="w-100">
                                                        <div class="d-flex align-items-center flex-wrap gap-1">
                                                            <strong class="text-dark">{{ __('أجور إقامة الغرفة') }} ({{ $surgery->room->room_number ?? __('غير محدد') }})</strong>
                                                            @if($surgery->room && $surgery->room->room_type === 'vvip')
                                                                <span class="badge bg-dark text-white"><i class="fas fa-gem text-warning me-1"></i>VVIP</span>
                                                            @elseif($surgery->room && $surgery->room->room_type === 'vip')
                                                                <span class="badge bg-warning text-dark"><i class="fas fa-crown me-1"></i>VIP</span>
                                                            @else
                                                                <span class="badge bg-light text-secondary border">{{ __('عادية') }}</span>
                                                            @endif

                                                            @if($isStayIns)
                                                                <span class="badge bg-primary text-white"><i class="fas fa-shield-alt me-1"></i>{{ __('استقطاع متدرج (ضمان)') }}</span>
                                                            @endif
                                                        </div>

                                                        <small class="text-muted d-block mt-1">
                                                            @if($remainingRoomFee == 0 && $isStayIns)
                                                                {{ __('أجرة الليلة الأولى: مشمولة بالكامل ضمن باقة وتكلفة العملية (0 د.ع)') }}
                                                            @else
                                                                {{ __('أجرة الليلة الأولى:') }} {{ number_format($stayDetails['initial_fee'], 0) }} {{ __('د.ع') }}
                                                            @endif
                                                            @if($stayDetails['extra_nights'] > 0)
                                                                + {{ $stayDetails['extra_nights'] }} {{ __('ليال إضافية') }} ({{ number_format($stayDetails['extra_nights_fee'], 0) }} {{ __('د.ع') }})
                                                            @endif
                                                            ({{ __('نظام فندقي 12:00 ظهراً - إجمالي') }} {{ $stayDetails['total_nights'] }} {{ __('ليال') }})
                                                        </small>

                                                        @if($roomFeePaidAmount > 0)
                                                            <span class="badge bg-warning text-dark mt-1">{{ __('تم دفع') }} {{ number_format($roomFeePaidAmount, 0) }} {{ __('سابقاً') }}</span>
                                                        @endif

                                                        <div id="room_package_badge_container" class="mt-1">
                                                            @if($remainingRoomFee == 0 || $isStayIns)
                                                                @if(!$isInsurance)
                                                                    <span class="package-status-badge badge bg-warning-subtle text-danger border border-danger border-opacity-25 rounded-pill px-2 py-1 d-inline-flex align-items-center gap-1">
                                                                        <i class="fas fa-cut"></i> {{ __('استقطاع من حصة الجراح:') }} <strong id="room_deduction_val">{{ number_format($roomFee, 0) }}</strong> {{ __('د.ع') }}
                                                                    </span>
                                                                @else
                                                                    <span class="package-status-badge badge bg-info-subtle text-info border border-info border-opacity-25 rounded-pill px-2 py-1 d-inline-flex align-items-center gap-1">
                                                                        <i class="fas fa-shield-alt"></i> {{ __('مشمول بعقد الضمان') }}
                                                                    </span>
                                                                @endif
                                                            @else
                                                                <span class="package-status-badge badge bg-secondary-subtle text-secondary border rounded-pill px-2 py-1">
                                                                    <i class="fas fa-coins me-1"></i>{{ __('أجور الإقامة منفصلة') }}
                                                                </span>
                                                            @endif
                                                        </div>

                                                        @if(!empty($stayDetails['nights_breakdown']))
                                                            <div class="mt-2">
                                                                <a class="btn btn-xs btn-outline-info py-0 px-2 rounded-pill small" data-bs-toggle="collapse" href="#stayNightsCollapse" role="button" aria-expanded="false" style="font-size: 0.75rem;">
                                                                    <i class="fas fa-table-list me-1"></i>{{ __('عرض تفكيك استقطاع الليالي') }} ({{ count($stayDetails['nights_breakdown']) }})
                                                                </a>
                                                                <div class="collapse mt-2" id="stayNightsCollapse">
                                                                    <div class="card card-body p-2 bg-light border-0 small">
                                                                        <div class="table-responsive">
                                                                            <table class="table table-sm table-bordered bg-white mb-0 text-center align-middle" style="font-size: 0.72rem;">
                                                                                <thead class="table-light">
                                                                                    <tr>
                                                                                        <th>{{ __('الليلة') }}</th>
                                                                                        <th>{{ __('الشريحة') }}</th>
                                                                                        <th>{{ __('نسبة التحمل') }}</th>
                                                                                        <th>{{ __('سعر العادية') }}</th>
                                                                                        <th>{{ __('فرق الترقية') }}</th>
                                                                                        <th>{{ __('تحمل المريض') }}</th>
                                                                                        <th>{{ __('مطالبة الضمان') }}</th>
                                                                                    </tr>
                                                                                </thead>
                                                                                <tbody>
                                                                                    @foreach($stayDetails['nights_breakdown'] as $nb)
                                                                                        <tr>
                                                                                            <td class="fw-bold">{{ $nb['night_number'] }}</td>
                                                                                            <td>{{ $nb['tier_name'] }}</td>
                                                                                            <td><span class="badge bg-secondary">{{ $nb['copay_percentage'] }}%</span></td>
                                                                                            <td>{{ number_format($nb['standard_price'], 0) }}</td>
                                                                                            <td class="{{ $nb['upgrade_diff'] > 0 ? 'text-danger fw-bold' : 'text-muted' }}">
                                                                                                {{ $nb['upgrade_diff'] > 0 ? '+'.number_format($nb['upgrade_diff'], 0) : '0' }}
                                                                                            </td>
                                                                                            <td class="text-success fw-bold">{{ number_format($nb['patient_share'], 0) }}</td>
                                                                                            <td class="text-primary fw-bold">{{ number_format($nb['insurance_share'], 0) }}</td>
                                                                                        </tr>
                                                                                    @endforeach
                                                                                </tbody>
                                                                                <tfoot class="table-secondary fw-bold">
                                                                                    <tr>
                                                                                        <td colspan="5" class="text-end">{{ __('المجموع الكلي للإقامة:') }}</td>
                                                                                        <td class="text-success">{{ number_format($stayDetails['patient_stay_share'], 0) }} {{ __('د.ع') }}</td>
                                                                                        <td class="text-primary">{{ number_format($stayDetails['insurance_stay_share'], 0) }} {{ __('د.ع') }}</td>
                                                                                    </tr>
                                                                                </tfoot>
                                                                            </table>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-end fw-bold">
                                                {{ number_format($roomFee, 0) }} {{ __('د.ع') }}
                                            </td>
                                            <td class="text-end fw-bold text-success fs-6">
                                                <div class="input-group input-group-sm justify-content-end" id="custom_room_fee_group" style="max-width: 170px; margin-right: auto;">
                                                    <input type="number"
                                                           name="custom_room_fee"
                                                           id="custom_room_fee_input"
                                                           class="form-control form-control-sm text-end fw-bold text-success"
                                                           value="{{ (float) $remainingRoomFee }}"
                                                           data-default-value="{{ (float) $remainingRoomFee }}"
                                                           min="0"
                                                           step="any"
                                                           autocomplete="off">
                                                    <span class="input-group-text bg-light text-muted small">{{ __('د.ع') }}</span>
                                                </div>
                                                <div id="room_fee_included_zero" class="d-none">
                                                    <strong id="room_fee_display">0</strong> {{ __('د.ع') }}
                                                </div>
                                                <div id="room_fee_override_reason_wrap" class="mt-1 d-none">
                                                    <input type="text"
                                                           name="room_fee_override_reason"
                                                           id="room_fee_override_reason"
                                                           class="form-control form-control-sm border-warning"
                                                           placeholder="{{ __('سبب تعديل أجور الغرفة (مطلوب)...') }}"
                                                           maxlength="500"
                                                           autocomplete="off">
                                                </div>
                                                <input type="hidden" id="room_fee_value" value="{{ $remainingRoomFee }}">
                                            </td>
                                            <td class="text-end text-muted fw-bold" id="room_insurance_display">
                                                {{ number_format($isStayIns ? $stayInsuranceShare : 0, 0) }} {{ __('د.ع') }}
                                            </td>
                                            <td class="text-center">
                                                <div class="segmented-control-pills" style="max-width: 170px; margin: 0 auto;">
                                                    <input type="radio" class="segmented-pill-input room-inclusion-radio inclusion-pill-radio" 
                                                           name="pkg_radio_room" 
                                                           id="rad_inc_room" 
                                                           value="1" 
                                                           autocomplete="off">
                                                    <label class="segmented-pill-label pill-included" for="rad_inc_room" title="{{ __('مشمول ضمن باقة وتكلفة العملية (0 د.ع)') }}">
                                                        <i class="fas fa-box-open"></i>
                                                        <span>{{ __('مشمول') }}</span>
                                                    </label>

                                                    <input type="radio" class="segmented-pill-input room-inclusion-radio inclusion-pill-radio" 
                                                           name="pkg_radio_room" 
                                                           id="rad_sep_room" 
                                                           value="0" 
                                                           checked autocomplete="off">
                                                    <label class="segmented-pill-label pill-unbundled" for="rad_sep_room" title="{{ __('غير مشمول - أجور الإقامة منفصلة') }}">
                                                        <i class="fas fa-coins"></i>
                                                        <span>{{ __('منفصل') }}</span>
                                                    </label>
                                                    <input type="checkbox" class="package-inclusion-switch d-none" 
                                                           name="package_included[room]" 
                                                           id="pkg_incl_room" 
                                                           value="1">
                                                </div>
                                                <input type="hidden" name="room_payment_type" value="full">
                                            </td>
                                        </tr>
                                        @endif

                                        <!-- التحاليل المعلقة -->
                                        @if($pendingLabTests->count() > 0)
                                            <tr class="table-info">
                                                <td class="text-center">
                                                    <input type="checkbox" class="form-check-input" id="selectAllLab">
                                                </td>
                                                <td colspan="5">
                                                    <div class="d-flex align-items-center justify-content-between">
                                                        <strong>
                                                            <i class="fas fa-flask me-2 text-primary"></i>
                                                            {{ __('التحاليل المخبرية للعملية') }} ({{ $pendingLabTests->count() }})
                                                        </strong>
                                                        <span class="badge bg-white text-info border small">
                                                            <i class="fas fa-info-circle me-1"></i>{{ __('يمكن شمولها ضمن باقة العملية (0 د.ع) أو تسديدها منفصلة') }}
                                                        </span>
                                                    </div>
                                                </td>
                                            </tr>
                                            @foreach($pendingLabTests as $labTest)
                                                @php
                                                    $lModel = $labTest->labTest;
                                                    $lBase = (float)($lModel->price ?? 0);
                                                    $lHi = (float)(($lModel && $lModel->hi_price > 0) ? $lModel->hi_price : $lBase);
                                                    $lMoi = (float)(($lModel && $lModel->moi_price > 0) ? $lModel->moi_price : $lBase);
                                                    $lApproved = match($defaultInsurance) {
                                                        'hi' => $lHi,
                                                        'moi' => $lMoi,
                                                        default => $lBase
                                                    };
                                                @endphp
                                                <tr class="align-middle item-row" data-item-group="lab" data-item-id="{{ $labTest->id }}">
                                                    <td class="text-center">
                                                        <input type="checkbox" 
                                                               class="form-check-input payment-item lab-test-item" 
                                                               name="pay_lab_tests[]" 
                                                               value="{{ $labTest->id }}"
                                                               data-base-price="{{ $lBase }}"
                                                               data-moi-price="{{ $lMoi }}"
                                                               data-hi-price="{{ $lHi }}"
                                                               data-is-moi-active="{{ ($lModel?->is_moi_active ?? true) ? '1' : '0' }}"
                                                               data-is-hi-active="{{ ($lModel?->is_hi_active ?? true) ? '1' : '0' }}"
                                                               data-item-type="lab"
                                                               checked>
                                                    </td>
                                                    <td>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <i class="fas fa-vial text-primary me-1"></i>
                                                            <div>
                                                                <strong class="text-dark">{{ $lModel->name ?? __('غير محدد') }}</strong> 
                                                                <small class="text-muted">({{ $lModel->code ?? '-' }})</small>
                                                                <div class="package-badge-container mt-1">
                                                                    @if(!$isInsurance)
                                                                        <span class="package-status-badge badge bg-warning-subtle text-danger border border-danger border-opacity-25 rounded-pill px-2 py-0-5 d-inline-flex align-items-center gap-1">
                                                                            <i class="fas fa-cut"></i> {{ __('استقطاع من حصة الجراح:') }} <strong>{{ number_format($lBase, 0) }}</strong> {{ __('د.ع') }}
                                                                        </span>
                                                                    @else
                                                                        <span class="package-status-badge badge bg-info-subtle text-info border border-info border-opacity-25 rounded-pill px-2 py-0-5 d-inline-flex align-items-center gap-1">
                                                                            <i class="fas fa-shield-alt"></i> {{ __('مشمول بعقد الضمان') }}
                                                                        </span>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="text-end fw-bold row-approved-price">
                                                        {{ number_format($lApproved, 0) }} {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-end fw-bold text-success row-patient-share item-price-display">
                                                        <span class="item-included-badge d-none badge bg-success-subtle text-success border border-success">0 {{ __('د.ع') }} ({{ __('مشمول') }})</span>
                                                        <div class="item-custom-fee-wrap">
                                                            <div class="input-group input-group-sm justify-content-end" style="max-width: 150px; margin-right: auto;">
                                                                <input type="number"
                                                                       name="custom_lab_fees[{{ $labTest->id }}]"
                                                                       class="form-control form-control-sm text-end fw-bold text-success item-custom-fee-input"
                                                                       value="{{ (float) $lApproved }}"
                                                                       min="0"
                                                                       step="any"
                                                                       autocomplete="off">
                                                                <span class="input-group-text bg-light text-muted small">{{ __('د.ع') }}</span>
                                                            </div>
                                                            <div class="item-override-reason-wrap mt-1 d-none">
                                                                <input type="text"
                                                                       name="lab_fee_override_reasons[{{ $labTest->id }}]"
                                                                       class="form-control form-control-sm border-warning item-override-reason-input"
                                                                       placeholder="{{ __('سبب التعديل (مطلوب)...') }}"
                                                                       maxlength="500"
                                                                       autocomplete="off">
                                                            </div>
                                                            <small class="item-copay-note text-muted d-none"></small>
                                                        </div>
                                                    </td>
                                                    <td class="text-end fw-bold text-primary row-insurance-share">
                                                        0 {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-center">
                                                        <div class="d-flex align-items-center justify-content-center gap-1.5">
                                                            <div class="segmented-control-pills" style="max-width: 170px; margin: 0 auto;">
                                                                <input type="radio" class="segmented-pill-input inclusion-pill-radio" 
                                                                       name="pkg_radio_lab_{{ $labTest->id }}" 
                                                                       id="rad_inc_lab_{{ $labTest->id }}" 
                                                                       value="1" {{ !$isPostOpLabDefault ? 'checked' : '' }} autocomplete="off">
                                                                <label class="segmented-pill-label pill-included" for="rad_inc_lab_{{ $labTest->id }}" title="{{ __('مشمول ضمن باقة العملية (0 د.ع)') }}">
                                                                    <i class="fas fa-box-open"></i>
                                                                    <span>{{ __('مشمول') }}</span>
                                                                </label>

                                                                <input type="radio" class="segmented-pill-input inclusion-pill-radio" 
                                                                       name="pkg_radio_lab_{{ $labTest->id }}" 
                                                                       id="rad_sep_lab_{{ $labTest->id }}" 
                                                                       value="0" {{ $isPostOpLabDefault ? 'checked' : '' }} autocomplete="off">
                                                                <label class="segmented-pill-label pill-unbundled" for="rad_sep_lab_{{ $labTest->id }}" title="{{ __('غير مشمول - منفصل') }}">
                                                                    <i class="fas fa-coins"></i>
                                                                    <span>{{ __('منفصل') }}</span>
                                                                </label>
                                                                <input type="checkbox" class="package-inclusion-switch d-none" 
                                                                       name="package_included[lab][{{ $labTest->id }}]" 
                                                                       id="pkg_incl_lab_{{ $labTest->id }}" 
                                                                       value="1" {{ !$isPostOpLabDefault ? 'checked' : '' }}>
                                                            </div>
                                                            <button type="button" class="btn btn-outline-danger btn-sm p-1 rounded-circle delete-surgery-item-btn d-inline-flex align-items-center justify-content-center" 
                                                                    style="width: 28px; height: 28px; flex-shrink: 0;"
                                                                    data-url="{{ route('cashier.surgeries.lab-tests.remove', [$surgery, $labTest]) }}"
                                                                    data-name="{{ $lModel->name ?? __('تحليل') }}"
                                                                    title="{{ __('حذف هذا التحليل من العملية') }}">
                                                                <i class="fas fa-trash-alt small"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            <tr class="table-light">
                                                <td></td>
                                                <td colspan="2" class="text-end"><strong>{{ __('مجموع التحاليل المعلقة:') }}</strong></td>
                                                <td class="text-end"><strong id="pending_lab_fee_display" class="text-success">0 {{ __('د.ع') }}</strong></td>
                                                <td colspan="2"></td>
                                            </tr>
                                        @endif

                                        <!-- الأشعة المعلقة -->
                                        @if($pendingRadiologyTests->count() > 0)
                                            <tr class="table-warning">
                                                <td class="text-center">
                                                    <input type="checkbox" 
                                                           class="form-check-input" 
                                                           id="selectAllRadiology">
                                                </td>
                                                <td colspan="5">
                                                    <div class="d-flex align-items-center justify-content-between">
                                                        <strong>
                                                            <i class="fas fa-x-ray me-2 text-info"></i>
                                                            {{ __('الفحوصات الإشعاعية المعلقة') }} ({{ $pendingRadiologyTests->count() }})
                                                        </strong>
                                                        <span class="badge bg-white text-secondary border small">
                                                            <i class="fas fa-info-circle me-1"></i>{{ __('يمكن جعلها مشمولة بالعملية أو منفصلة') }}
                                                        </span>
                                                    </div>
                                                </td>
                                            </tr>
                                            @foreach($pendingRadiologyTests as $radiologyTest)
                                                @php
                                                    $rModel = $radiologyTest->radiologyType;
                                                    $rBase = (float)($rModel ? $rModel->getRegularPrice() : 0);
                                                    $rMoi = (float)($rModel && $rModel->moi_price > 0 ? $rModel->moi_price : $rBase);
                                                    $rHi = (float)($rModel && $rModel->hi_price > 0 ? $rModel->hi_price : $rBase);
                                                    $rMoiActive = (bool)($rModel ? ($rModel->is_moi_active ?? true) : true);
                                                    $rHiActive = (bool)($rModel ? ($rModel->is_hi_active ?? true) : true);
                                                    $rApproved = match($defaultInsurance) {
                                                        'hi' => $rHi,
                                                        'moi' => $rMoi,
                                                        default => $rBase
                                                    };
                                                @endphp
                                                <tr class="align-middle item-row" data-item-group="radiology" data-item-id="{{ $radiologyTest->id }}">
                                                    <td class="text-center">
                                                        <input type="checkbox" 
                                                               class="form-check-input payment-item radiology-test-item" 
                                                               name="pay_radiology_tests[]" 
                                                               value="{{ $radiologyTest->id }}"
                                                               data-base-price="{{ $rBase }}"
                                                               data-moi-price="{{ $rMoi }}"
                                                               data-hi-price="{{ $rHi }}"
                                                               data-is-moi-active="{{ ($rModel?->is_moi_active ?? true) ? '1' : '0' }}"
                                                               data-is-hi-active="{{ ($rModel?->is_hi_active ?? true) ? '1' : '0' }}"
                                                               data-item-type="radiology"
                                                               checked>
                                                    </td>
                                                    <td>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <i class="fas fa-radiation text-info me-1"></i>
                                                            <div>
                                                                <strong class="text-dark">{{ $rModel->name ?? __('غير محدد') }}</strong>
                                                                <div class="package-badge-container mt-1">
                                                                    <span class="package-status-badge badge bg-secondary-subtle text-secondary border rounded-pill px-2 py-0-5">
                                                                        <i class="fas fa-coins me-1"></i>{{ __('منفصل عن العملية') }}
                                                                    </span>
                                                                    @if($radiologyTest->doctor_id && $radiologyTest->doctor?->user)
                                                                        <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2 py-0-5 font-monospace ms-1" style="font-size: 0.65rem;">
                                                                            <i class="fas fa-user-md me-1"></i>{{ __('الفاحص:') }} د. {{ $radiologyTest->doctor->user->name }}
                                                                        </span>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="text-end fw-bold row-approved-price">
                                                        {{ number_format($rApproved, 0) }} {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-end fw-bold text-success row-patient-share item-price-display">
                                                        <span class="item-included-badge d-none badge bg-success-subtle text-success border border-success">0 {{ __('د.ع') }} ({{ __('مشمول') }})</span>
                                                        <div class="item-custom-fee-wrap">
                                                            <div class="input-group input-group-sm justify-content-end" style="max-width: 150px; margin-right: auto;">
                                                                <input type="number"
                                                                       name="custom_rad_fees[{{ $radiologyTest->id }}]"
                                                                       class="form-control form-control-sm text-end fw-bold text-success item-custom-fee-input"
                                                                       value="{{ (float) $rApproved }}"
                                                                       min="0"
                                                                       step="any"
                                                                       autocomplete="off">
                                                                <span class="input-group-text bg-light text-muted small">{{ __('د.ع') }}</span>
                                                            </div>
                                                            <div class="item-override-reason-wrap mt-1 d-none">
                                                                <input type="text"
                                                                       name="rad_fee_override_reasons[{{ $radiologyTest->id }}]"
                                                                       class="form-control form-control-sm border-warning item-override-reason-input"
                                                                       placeholder="{{ __('سبب التعديل (مطلوب)...') }}"
                                                                       maxlength="500"
                                                                       autocomplete="off">
                                                            </div>
                                                            <small class="item-copay-note text-muted d-none"></small>
                                                        </div>
                                                    </td>
                                                    <td class="text-end fw-bold text-primary row-insurance-share">
                                                        0 {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-center">
                                                        <div class="d-flex align-items-center justify-content-center gap-1.5">
                                                            <div class="segmented-control-pills" style="max-width: 170px; margin: 0 auto;">
                                                                <input type="radio" class="segmented-pill-input inclusion-pill-radio" 
                                                                       name="pkg_radio_rad_{{ $radiologyTest->id }}" 
                                                                       id="rad_inc_rad_{{ $radiologyTest->id }}" 
                                                                       value="1" autocomplete="off">
                                                                <label class="segmented-pill-label pill-included" for="rad_inc_rad_{{ $radiologyTest->id }}" title="{{ __('مشمول ضمن باقة العملية (0 د.ع)') }}">
                                                                    <i class="fas fa-box-open"></i>
                                                                    <span>{{ __('مشمول') }}</span>
                                                                </label>

                                                                <input type="radio" class="segmented-pill-input inclusion-pill-radio" 
                                                                       name="pkg_radio_rad_{{ $radiologyTest->id }}" 
                                                                       id="rad_sep_rad_{{ $radiologyTest->id }}" 
                                                                       value="0" checked autocomplete="off">
                                                                <label class="segmented-pill-label pill-unbundled" for="rad_sep_rad_{{ $radiologyTest->id }}" title="{{ __('غير مشمول - منفصل') }}">
                                                                    <i class="fas fa-coins"></i>
                                                                    <span>{{ __('منفصل') }}</span>
                                                                </label>
                                                                <input type="checkbox" class="package-inclusion-switch d-none" 
                                                                       name="package_included[radiology][{{ $radiologyTest->id }}]" 
                                                                       id="pkg_incl_rad_{{ $radiologyTest->id }}" 
                                                                       value="1">
                                                            </div>
                                                            <button type="button" class="btn btn-outline-danger btn-sm p-1 rounded-circle delete-surgery-item-btn d-inline-flex align-items-center justify-content-center" 
                                                                    style="width: 28px; height: 28px; flex-shrink: 0;"
                                                                    data-url="{{ route('cashier.surgeries.radiology-tests.remove', [$surgery, $radiologyTest]) }}"
                                                                    data-name="{{ $rModel->name ?? __('فحص أشعة') }}"
                                                                    title="{{ __('حذف هذا الفحص من العملية') }}">
                                                                <i class="fas fa-trash-alt small"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            <tr class="table-light">
                                                <td></td>
                                                <td colspan="2" class="text-end"><strong>{{ __('مجموع الأشعة المعلقة:') }}</strong></td>
                                                <td class="text-end"><strong id="pending_radiology_fee_display">{{ number_format($pendingRadiologyFee, 0) }}</strong></td>
                                                <td colspan="2"></td>
                                            </tr>
                                        @endif

                                        <!-- الخدمات الإضافية والفندقية المعلقة -->
                                        @if($pendingExtraServices->count() > 0)
                                            <tr class="table-warning">
                                                <td class="text-center">
                                                    <input type="checkbox" 
                                                           class="form-check-input" 
                                                           id="selectAllExtraServices" checked>
                                                </td>
                                                <td colspan="5">
                                                    <div class="d-flex align-items-center justify-content-between">
                                                        <strong>
                                                            <i class="fas fa-concierge-bell me-2 text-warning"></i>
                                                            {{ __('الخدمات الإضافية والفندقية المعلقة') }} ({{ $pendingExtraServices->count() }})
                                                        </strong>
                                                        <span class="badge bg-white text-dark border small">
                                                            <i class="fas fa-heartbeat text-danger me-1"></i>{{ __('تخطيط القلب والخدمات قابلة للشمول بالاتفاق') }}
                                                        </span>
                                                    </div>
                                                </td>
                                            </tr>
                                            @foreach($pendingExtraServices as $extraService)
                                                @php
                                                    $eTotal = (float)$extraService->total_amount;
                                                    $isEcgOrMedical = ($extraService->service?->category === 'medical')
                                                        || str_contains($extraService->name, 'تخطيط')
                                                        || str_contains(strtolower($extraService->name), 'ecg');
                                                @endphp
                                                <tr class="align-middle item-row {{ $extraService->added_from === 'surgery' ? 'table-success' : '' }}" data-item-group="extra" data-item-id="{{ $extraService->id }}">
                                                    <td class="text-center">
                                                        <input type="checkbox" 
                                                               class="form-check-input payment-item extra-service-item" 
                                                               name="pay_extra_services[]" 
                                                               value="{{ $extraService->id }}"
                                                               data-base-price="{{ $eTotal }}"
                                                               data-moi-price="{{ $eTotal }}"
                                                               data-hi-price="{{ $eTotal }}"
                                                               data-is-medical="{{ $isEcgOrMedical ? '1' : '0' }}"
                                                               data-item-type="extra"
                                                               checked>
                                                    </td>
                                                    <td class="ps-3">
                                                        <div class="d-flex align-items-center gap-2">
                                                            <div class="rounded-circle p-2 {{ $isEcgOrMedical ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning' }} d-inline-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                                                                <i class="fas {{ $isEcgOrMedical ? 'fa-heartbeat' : 'fa-concierge-bell' }} small"></i>
                                                            </div>
                                                            <div>
                                                                <span class="fw-bold text-dark">{{ $extraService->name }}</span>
                                                                @if($extraService->added_from === 'surgery')
                                                                    <span class="badge bg-success text-white rounded-pill px-2 ms-1" style="font-size: 0.68rem;">
                                                                        <i class="fas fa-procedures me-1"></i>{{ __('مضافة من العمليات') }}
                                                                    </span>
                                                                @endif
                                                                <div class="small text-muted mt-1">
                                                                    <span class="badge bg-light text-secondary border me-1">{{ $isEcgOrMedical ? __('فحص سريري / تخطيط') : __('خدمة إضافية') }}</span>
                                                                    @if($extraService->quantity > 1)
                                                                        <span class="badge bg-secondary-subtle text-secondary me-1">×{{ $extraService->quantity }}</span>
                                                                    @endif
                                                                    @if($extraService->notes)
                                                                        <span><i class="fas fa-info-circle me-1"></i>{{ $extraService->notes }}</span>
                                                                    @endif
                                                                </div>
                                                                <div class="package-badge-container mt-1">
                                                                    @if($isEcgOrMedical)
                                                                        @if(!$isInsurance)
                                                                            <span class="package-status-badge badge bg-warning-subtle text-danger border border-danger border-opacity-25 rounded-pill px-2 py-0-5 d-inline-flex align-items-center gap-1">
                                                                                <i class="fas fa-cut"></i> {{ __('استقطاع من حصة الجراح:') }} <strong>{{ number_format($eTotal, 0) }}</strong> {{ __('د.ع') }}
                                                                            </span>
                                                                        @else
                                                                            <span class="package-status-badge badge bg-info-subtle text-info border border-info border-opacity-25 rounded-pill px-2 py-0-5 d-inline-flex align-items-center gap-1">
                                                                                <i class="fas fa-shield-alt"></i> {{ __('مشمول بعقد الضمان') }}
                                                                            </span>
                                                                        @endif
                                                                    @else
                                                                        <span class="package-status-badge badge bg-secondary-subtle text-secondary border rounded-pill px-2 py-0-5">
                                                                            <i class="fas fa-coins me-1"></i>{{ __('منفصل عن العملية') }}
                                                                        </span>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="text-end">
                                                        <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                                            <input type="number" 
                                                                   class="form-control form-control-sm text-end fw-bold extra-service-price-input" 
                                                                   name="extra_service_prices[{{ $extraService->id }}]" 
                                                                   value="{{ (int)$eTotal }}" 
                                                                   data-orig-price="{{ (int)$eTotal }}"
                                                                   min="0" 
                                                                   step="500" 
                                                                   data-id="{{ $extraService->id }}"
                                                                   data-url="{{ route('cashier.surgeries.extra-services.update', [$surgery, $extraService]) }}"
                                                                   style="width: 110px;"
                                                                   title="{{ __('سعر الخدمة (يمكن تعديله)') }}">
                                                            <span class="small text-muted">{{ __('د.ع') }}</span>
                                                        </div>
                                                        <div class="item-override-reason-wrap mt-1 d-none">
                                                            <input type="text"
                                                                   name="extra_fee_override_reasons[{{ $extraService->id }}]"
                                                                   class="form-control form-control-sm border-warning item-override-reason-input"
                                                                   placeholder="{{ __('سبب التعديل (مطلوب)...') }}"
                                                                   maxlength="500"
                                                                   autocomplete="off">
                                                        </div>
                                                    </td>
                                                    <td class="text-end fw-bold text-success fs-6 row-patient-share">
                                                        {{ number_format($isEcgOrMedical ? 0 : $eTotal, 0) }} {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-end text-muted fw-bold row-insurance-share">
                                                        0 {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-center">
                                                        <div class="d-flex align-items-center justify-content-center gap-1">
                                                            <div class="segmented-control-pills" style="max-width: 160px;">
                                                                <input type="radio" class="segmented-pill-input inclusion-pill-radio" 
                                                                       name="pkg_radio_extra_{{ $extraService->id }}" 
                                                                       id="extra_inc_{{ $extraService->id }}" 
                                                                       value="1" 
                                                                       {{ $isEcgOrMedical ? 'checked' : '' }} autocomplete="off">
                                                                <label class="segmented-pill-label pill-included" for="extra_inc_{{ $extraService->id }}" title="{{ __('مشمول ضمن باقة العملية (0 د.ع)') }}">
                                                                    <i class="fas fa-box-open"></i>
                                                                    <span>{{ __('مشمول') }}</span>
                                                                </label>

                                                                <input type="radio" class="segmented-pill-input inclusion-pill-radio" 
                                                                       name="pkg_radio_extra_{{ $extraService->id }}" 
                                                                       id="extra_sep_{{ $extraService->id }}" 
                                                                       value="0" 
                                                                       {{ !$isEcgOrMedical ? 'checked' : '' }} autocomplete="off">
                                                                <label class="segmented-pill-label pill-unbundled" for="extra_sep_{{ $extraService->id }}" title="{{ __('غير مشمول - منفصل') }}">
                                                                    <i class="fas fa-coins"></i>
                                                                    <span>{{ __('منفصل') }}</span>
                                                                </label>
                                                                
                                                                <input type="checkbox" class="package-inclusion-switch d-none" 
                                                                       name="package_included[extra][{{ $extraService->id }}]" 
                                                                       id="pkg_incl_extra_{{ $extraService->id }}" 
                                                                       value="1" 
                                                                       {{ $isEcgOrMedical ? 'checked' : '' }}>
                                                            </div>
                                                            <button type="button" class="btn btn-outline-danger btn-sm p-1 rounded-circle delete-extra-service-btn d-inline-flex align-items-center justify-content-center" 
                                                                    style="width: 28px; height: 28px;"
                                                                    data-url="{{ route('cashier.surgeries.extra-services.remove', [$surgery, $extraService]) }}"
                                                                    data-name="{{ $extraService->name }}"
                                                                    title="{{ __('حذف الخدمة المعلقة') }}">
                                                                <i class="fas fa-trash-alt small"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            <tr class="table-light">
                                                <td></td>
                                                <td colspan="2" class="text-end"><strong>{{ __('مجموع الخدمات الإضافية:') }}</strong></td>
                                                <td class="text-end"><strong id="pending_extra_services_fee_display">{{ number_format($pendingExtraFee, 0) }} {{ __('د.ع') }}</strong></td>
                                                <td colspan="2"></td>
                                            </tr>
                                        @endif

                                        <!-- استشارات الأطباء الاختصاص والسريرية المعلقة -->
                                        @if($pendingConsultations->count() > 0)
                                            <tr class="table-primary bg-opacity-25">
                                                <td class="text-center">
                                                    <input type="checkbox" 
                                                           class="form-check-input" 
                                                           id="selectAllConsultations" 
                                                           checked 
                                                           onchange="toggleSelectAllConsultations()">
                                                </td>
                                                <td colspan="5" class="py-2.5">
                                                    <div class="d-flex align-items-center justify-content-between">
                                                        <div class="d-flex align-items-center gap-2">
                                                            <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" style="width: 26px; height: 26px;">
                                                                <i class="fas fa-user-md fa-xs"></i>
                                                            </div>
                                                            <strong class="text-primary fs-6">
                                                                {{ __('استشارات الأطباء الاختصاص والسريرية') }} ({{ $pendingConsultations->count() }})
                                                            </strong>
                                                        </div>
                                                        <span class="badge bg-white text-primary border small">
                                                            <i class="fas fa-stethoscope me-1"></i>{{ __('طلب استشاري من المقيم') }}
                                                        </span>
                                                    </div>
                                                </td>
                                            </tr>
                                            @foreach($pendingConsultations as $consultation)
                                                @php
                                                    $cFee = (float)$consultation->fee;
                                                    $doctorName = $consultation->doctor?->user?->name ?? __('طبيب استشاري');
                                                    $specialtyName = $consultation->specialty ?: ($consultation->doctor?->department?->name ?? __('استشارة تخصصية'));
                                                @endphp
                                                <tr class="align-middle item-row" data-item-group="consultation" data-item-id="{{ $consultation->id }}">
                                                    <td class="text-center">
                                                        <input type="checkbox" 
                                                               class="form-check-input payment-item consultation-item" 
                                                               name="pay_consultations[]" 
                                                               value="{{ $consultation->id }}"
                                                               data-base-price="{{ $cFee }}"
                                                               data-moi-price="{{ $cFee }}"
                                                               data-hi-price="{{ $cFee }}"
                                                               data-item-type="consultation"
                                                               checked>
                                                    </td>
                                                    <td class="ps-3">
                                                        <div class="d-flex align-items-center gap-2">
                                                            <div class="rounded-circle p-2 bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                                                                <i class="fas fa-user-md small"></i>
                                                            </div>
                                                            <div>
                                                                <span class="fw-bold text-dark">{{ __('د.') }} {{ $doctorName }}</span>
                                                                <div class="small text-muted mt-1">
                                                                    <span class="badge bg-light text-primary border me-1">{{ $specialtyName }}</span>
                                                                    <span class="badge {{ $consultation->priorityBadgeClass() }} me-1">{{ $consultation->priorityLabel() }}</span>
                                                                    @if($consultation->reason)
                                                                        <span><i class="fas fa-comment-medical me-1 text-info"></i>{{ Str::limit($consultation->reason, 45) }}</span>
                                                                    @endif
                                                                </div>
                                                                <div class="package-badge-container mt-1">
                                                                    <span class="package-status-badge badge bg-secondary-subtle text-secondary border rounded-pill px-2 py-0-5">
                                                                        <i class="fas fa-coins me-1"></i>{{ __('أتعاب استشارة منفصلة') }}
                                                                    </span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="text-end">
                                                        <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                                            <input type="number" 
                                                                   class="form-control form-control-sm text-end fw-bold consultation-price-input" 
                                                                   name="consultation_prices[{{ $consultation->id }}]" 
                                                                   value="{{ (int)$cFee }}" 
                                                                   data-orig-price="{{ (int)$cFee }}"
                                                                   min="0" 
                                                                   step="1000" 
                                                                   data-id="{{ $consultation->id }}"
                                                                   style="width: 110px;"
                                                                   title="{{ __('أتعاب الاستشارة (يمكن تعديلها)') }}">
                                                            <span class="small text-muted">{{ __('د.ع') }}</span>
                                                        </div>
                                                        <div class="item-override-reason-wrap mt-1 d-none">
                                                            <input type="text"
                                                                   name="consultation_fee_override_reasons[{{ $consultation->id }}]"
                                                                   class="form-control form-control-sm border-warning item-override-reason-input"
                                                                   placeholder="{{ __('سبب التعديل (مطلوب)...') }}"
                                                                   maxlength="500"
                                                                   autocomplete="off">
                                                        </div>
                                                    </td>
                                                    <td class="text-end fw-bold text-success fs-6 row-patient-share">
                                                        {{ number_format($cFee, 0) }} {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-end text-muted fw-bold row-insurance-share">
                                                        0 {{ __('د.ع') }}
                                                    </td>
                                                    <td class="text-center">
                                                        <div class="d-flex align-items-center justify-content-center gap-1">
                                                            <div class="segmented-control-pills" style="max-width: 160px;">
                                                                <input type="radio" class="segmented-pill-input inclusion-pill-radio" 
                                                                       name="pkg_radio_consult_{{ $consultation->id }}" 
                                                                       id="consult_inc_{{ $consultation->id }}" 
                                                                       value="1" 
                                                                       autocomplete="off">
                                                                <label class="segmented-pill-label pill-included" for="consult_inc_{{ $consultation->id }}" title="{{ __('مشمول ضمن باقة العملية (0 د.ع)') }}">
                                                                    <i class="fas fa-box-open"></i>
                                                                    <span>{{ __('مشمول') }}</span>
                                                                </label>

                                                                <input type="radio" class="segmented-pill-input inclusion-pill-radio" 
                                                                       name="pkg_radio_consult_{{ $consultation->id }}" 
                                                                       id="consult_sep_{{ $consultation->id }}" 
                                                                       value="0" 
                                                                       checked autocomplete="off">
                                                                <label class="segmented-pill-label pill-unbundled" for="consult_sep_{{ $consultation->id }}" title="{{ __('غير مشمول - منفصل') }}">
                                                                    <i class="fas fa-coins"></i>
                                                                    <span>{{ __('منفصل') }}</span>
                                                                </label>
                                                                
                                                                <input type="checkbox" class="package-inclusion-switch d-none" 
                                                                       name="package_included[consultation][{{ $consultation->id }}]" 
                                                                       id="pkg_incl_consult_{{ $consultation->id }}" 
                                                                       value="1">
                                                            </div>
                                                            <button type="button" 
                                                                    class="btn btn-outline-danger btn-sm p-1 rounded-circle delete-consultation-btn d-inline-flex align-items-center justify-content-center" 
                                                                    style="width: 28px; height: 28px;"
                                                                    data-url="{{ route('cashier.surgeries.consultations.cancel', [$surgery, $consultation]) }}"
                                                                    data-name="{{ __('استشارة د.') }} {{ $doctorName }}"
                                                                    title="{{ __('إلغاء طلب الاستشارة من الكاشير') }}">
                                                                <i class="fas fa-trash-alt small"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            <tr class="table-light">
                                                <td></td>
                                                <td colspan="2" class="text-end"><strong>{{ __('مجموع استشارات الأطباء:') }}</strong></td>
                                                <td class="text-end"><strong id="pending_consultations_fee_display">{{ number_format($pendingConsultationsFee, 0) }} {{ __('د.ع') }}</strong></td>
                                                <td colspan="2"></td>
                                            </tr>
                                        @endif
                                    </tbody>
                                    <tfoot>
                                        <!-- المجموع الإجمالي المعتمد والمحدد -->
                                        <tr class="table-light border-top border-2">
                                            <td class="text-center"><i class="fas fa-calculator text-muted"></i></td>
                                            <td class="fw-bold fs-6">{{ __('إجمالي البنود والخدمات المعتمدة:') }}</td>
                                            <td class="text-end fw-bold text-dark fs-6" id="table_total_approved">{{ number_format($pendingAmount, 0) }} {{ __('د.ع') }}</td>
                                            <td class="text-end fw-bold text-success fs-5" id="selectedAmount">{{ number_format($pendingAmount, 0) }} IQD</td>
                                            <td class="text-end fw-bold text-primary fs-6" id="table_total_insurance">0 {{ __('د.ع') }}</td>
                                            <td class="text-center">
                                                <span class="badge bg-success-subtle text-success border border-success px-2 py-1" id="table_actions_summary">
                                                    <i class="fas fa-check-circle me-1"></i>{{ __('جاهز للدفع') }}
                                                </span>
                                            </td>
                                        </tr>
                                        @if(!$isInsurance)
                                            <!-- إجمالي استقطاعات الباقة المخصومة من حصة الجراح لصالح المستشفى -->
                                            <tr class="table-warning bg-opacity-10 border-top" id="doctorDeductionsRow">
                                                <td class="text-center"><i class="fas fa-cut text-danger"></i></td>
                                                <td class="fw-bold text-danger">{{ __('إجمالي استقطاعات الباقة المخصومة من حصة الجراح:') }}</td>
                                                <td class="text-end fw-bold text-danger fs-6" id="totalDoctorDeductionsDisplay">0 {{ __('د.ع') }}</td>
                                                <td colspan="3" class="small text-muted align-middle">
                                                    <span class="badge bg-danger-subtle text-danger border border-danger border-opacity-25 rounded-pill px-2 py-1">
                                                        <i class="fas fa-info-circle me-1"></i> {{ __('تُقيد كإيراد مستشفى وتُخصم من صافي أتعاب الجراح في كشوفات الحسابات') }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @endif
                                        <!-- المبلغ المؤجل إن وجد -->
                                        <tr class="table-warning" id="deferredRow" style="display: none;">
                                            <td></td>
                                            <td colspan="2" class="text-end fw-bold text-warning">
                                                <i class="fas fa-clock me-1"></i> {{ __('سيبقى معلقاً (مؤجل للدفع لاحقاً):') }}
                                            </td>
                                            <td class="text-end fw-bold text-warning fs-5" id="deferredAmount">0 IQD</td>
                                            <td colspan="2"></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <!-- حقل المبلغ المخفي -->
                        <input type="hidden" name="amount" id="amountInput" value="{{ $pendingAmount }}">
                        <input type="hidden" name="total_amount" value="{{ $totalAmount }}">
                            </div><!-- /col-lg-8 -->

                            <div class="col-lg-4" style="position: sticky; top: 14px;">
                                <div class="card border shadow-xs p-3 bg-white">

                        @if($isRefundMode)
                        <!-- بطاقة تسوية واحتساب استرجاع العملية الملغاة -->
                        <div class="p-2.5 rounded-3 border border-danger-subtle mb-3" style="background: #fff1f2;" id="refund_summary_box">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="fw-bold small text-dark"><i class="fas fa-calculator text-danger me-1"></i> {{ __('ملخص تسوية الإلغاء') }}</span>
                                <span class="badge bg-danger rounded-pill">{{ __('ملغاة') }}</span>
                            </div>
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="text-muted">{{ __('المسدد سابقاً:') }}</span>
                                <strong class="font-monospace" id="refund_original_paid_disp">{{ number_format($surgeryFeePaidAmount, 0) }} د.ع</strong>
                            </div>
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="text-muted">{{ __('(-) المستقطع:') }}</span>
                                <strong class="text-warning font-monospace" id="refund_deductions_disp">0 د.ع</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-1.5 mt-1.5 border-top">
                                <span class="fw-bold small text-danger">{{ __('صافي المسترجع:') }}</span>
                                <strong class="text-danger fs-5 font-monospace" id="refund_net_return_disp">{{ number_format($surgeryFeePaidAmount, 0) }} د.ع</strong>
                            </div>
                        </div>
                        @else
                        <!-- بطاقة اختيار نمط السداد الإجمالي -->
                        <div class="p-2.5 rounded-3 border mb-3" style="background: #f8fafc;" id="global_payment_split_card">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="fw-bold small text-dark">{{ __('صافي المطلوب قبضه') }}</span>
                                <strong class="text-success fs-5 font-monospace" id="grand_patient_total_display">{{ number_format($pendingAmount, 0) }} {{ __('د.ع') }}</strong>
                            </div>

                            <div class="segmented-control-pills w-100 mb-2" style="height: 36px;">
                                <input type="radio" class="segmented-pill-input global-payment-mode" name="payment_mode" id="pay_mode_full" value="full" checked autocomplete="off">
                                <label class="segmented-pill-label pill-included fw-bold" for="pay_mode_full" style="font-size: 0.72rem;">
                                    {{ __('دفع كامل') }} (<span id="btn_full_amount_label">{{ number_format($pendingAmount, 0) }}</span>)
                                </label>

                                <input type="radio" class="segmented-pill-input global-payment-mode" name="payment_mode" id="pay_mode_partial" value="partial" autocomplete="off">
                                <label class="segmented-pill-label pill-unbundled fw-bold" for="pay_mode_partial" style="font-size: 0.72rem;">
                                    {{ __('دفع جزئي') }}
                                </label>
                            </div>

                            <div id="partial_payment_amount_container" style="display: none;">
                                <label class="form-label small fw-bold text-dark mb-1">{{ __('المبلغ المقبوض فعلياً الآن (IQD) *') }}</label>
                                <div class="input-group input-group-sm mb-1">
                                    <span class="input-group-text bg-white text-success fw-bold">IQD</span>
                                    <input type="number" class="form-control form-control-sm fw-bolder text-success" id="custom_paid_amount" name="custom_paid_amount" min="1" step="1000" placeholder="0">
                                </div>
                                <div class="d-flex justify-content-between small">
                                    <span class="text-muted">{{ __('المتبقي مؤجل:') }}</span>
                                    <span class="badge bg-danger" id="partial_remaining_badge">0 {{ __('د.ع') }}</span>
                                </div>
                            </div>
                        </div>
                        @endif

                        <div class="mb-3">
                            <label class="form-label fw-bold small mb-2">
                                <i class="fas fa-money-bill-wave me-1 text-success"></i>
                                {{ __('طريقة الدفع') }} <span class="text-danger">*</span>
                            </label>
                            <div class="payment-methods-group d-grid gap-1.5" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                                <label class="border rounded-3 px-2.5 py-1.5 d-flex align-items-center gap-2 mb-0" style="cursor: pointer; background: #f8fafc; font-size: 0.8rem;">
                                    <input class="form-check-input mt-0" type="radio" name="payment_method" id="surgery_payment_cash" value="cash" {{ old('payment_method', 'cash') == 'cash' ? 'checked' : '' }} onchange="if(typeof updateSplitUI === 'function') updateSplitUI();" required>
                                    <span class="fw-semibold">{{ __('💵 نقدي') }}</span>
                                </label>
                                <label class="border rounded-3 px-2.5 py-1.5 d-flex align-items-center gap-2 mb-0" style="cursor: pointer; background: #f8fafc; font-size: 0.8rem;">
                                    <input class="form-check-input mt-0" type="radio" name="payment_method" id="surgery_payment_card" value="card" {{ old('payment_method') == 'card' ? 'checked' : '' }} onchange="if(typeof updateSplitUI === 'function') updateSplitUI();">
                                    <span class="fw-semibold">{{ __('💳 بطاقة') }}</span>
                                </label>
                                <label class="border rounded-3 px-2.5 py-1.5 d-flex align-items-center gap-2 mb-0" style="cursor: pointer; background: #f8fafc; font-size: 0.8rem;">
                                    <input class="form-check-input mt-0" type="radio" name="payment_method" id="surgery_payment_split" value="split" {{ old('payment_method') == 'split' ? 'checked' : '' }} onchange="if(typeof updateSplitUI === 'function') updateSplitUI();">
                                    <span class="fw-semibold text-primary">{{ __('🔄 مختلط') }}</span>
                                </label>
                                <label class="border rounded-3 px-2.5 py-1.5 d-flex align-items-center gap-2 mb-0" style="cursor: pointer; background: #f8fafc; font-size: 0.8rem;">
                                    <input class="form-check-input mt-0" type="radio" name="payment_method" id="surgery_payment_insurance" value="insurance" {{ old('payment_method') == 'insurance' ? 'checked' : '' }} onchange="if(typeof updateSplitUI === 'function') updateSplitUI();">
                                    <span class="fw-semibold">{{ __('🏥 تأمين') }}</span>
                                </label>
                            </div>

                            <!-- صندوق الدفع المركب (كاش + بطاقة) -->
                            <div id="split_payment_box" class="p-2.5 mt-2 rounded-3 border border-primary bg-primary-subtle" style="display: none;">
                                <div class="d-flex align-items-center justify-content-between mb-1.5">
                                    <span class="fw-bold text-primary small"><i class="fas fa-coins me-1"></i> {{ __('تفصيل المختلط:') }}</span>
                                    <span id="split_status_badge" class="badge bg-secondary">0 / 0 IQD</span>
                                </div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-0.5">{{ __('نقداً') }}</label>
                                        <input type="number" step="any" min="0" class="form-control form-control-sm fw-bold" id="cash_amount" name="cash_amount" value="{{ old('cash_amount', 0) }}" placeholder="0">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-0.5">{{ __('بطاقة') }}</label>
                                        <input type="number" step="any" min="0" class="form-control form-control-sm fw-bold" id="card_amount" name="card_amount" value="{{ old('card_amount', 0) }}" placeholder="0">
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-1.5 small">
                                    <span id="split_helper_text" class="text-muted" style="font-size: 0.72rem;">{{ __('يكمل الباقي آلياً') }}</span>
                                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" id="split_equal_btn" style="font-size: 0.7rem;">50/50</button>
                                </div>
                            </div>
                            @error('payment_method')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="notes" class="form-label small fw-bold mb-1">
                                <i class="fas fa-sticky-note me-1 text-muted"></i>{{ __('ملاحظات') }}
                            </label>
                            <textarea class="form-control form-control-sm @error('notes') is-invalid @enderror" id="notes" name="notes" rows="2" placeholder="{{ __('أي ملاحظات إضافية...') }}">{{ old('notes') }}</textarea>
                            @error('notes')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="d-grid gap-2">
                            <div class="text-center text-muted small" id="itemsCount">
                                <i class="fas fa-check-circle text-success me-1"></i>
                                {{ __('تم تحديد') }} <strong id="selectedItemsCount">0</strong> {{ $isRefundMode ? __('خدمة للاستقطاع') : __('عنصر للدفع') }}
                            </div>
                            <button type="submit" class="btn {{ $isRefundMode ? 'btn-danger' : 'btn-success' }} fw-bold rounded-pill py-2" id="submitBtn">
                                <i class="fas {{ $isRefundMode ? 'fa-undo' : 'fa-check-circle' }} me-1"></i>
                                <span id="submitBtnText">{{ $isRefundMode ? __('تأكيد استرجاع المبلغ') : __('تأكيد الدفع') }}</span>
                                <span id="submitAmount" class="ms-1">({{ number_format($pendingAmount, 0) }} {{ __('د.ع') }})</span>
                            </button>
                        </div>
                                </div><!-- /card -->
                            </div><!-- /col-lg-4 -->
                        </div><!-- /row -->
                    </form>
                    @elseif($totalExcess <= 0 && !$hasPendingItems)
                    <!-- تنبيه النزيل المسدد مع إمكانية إضافة خدمات إضافية فوراً -->
                    <div class="alert alert-success d-flex align-items-center justify-content-between p-3 rounded-4 shadow-sm mb-4">
                        <div class="d-flex align-items-center gap-3">
                            <i class="fas fa-check-circle fa-2x text-success"></i>
                            <div>
                                <h6 class="fw-bold mb-1 text-success">{{ __('هذه العملية مسددة بالكامل حالياً!') }}</h6>
                                <p class="mb-0 small text-muted">{{ __('يمكنك إضافة أي خدمات إضافية، فندقية، مستلزمات، أو استشارات جديدة من الصندوق أعلاه لتوليد وصل قبض جديد فوراً دون إعادة فتح الوصل القديم.') }}</p>
                            </div>
                        </div>
                        <a href="{{ route('cashier.surgeries.index', ['tab' => 'inpatient']) }}" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-bold">
                            <i class="fas fa-arrow-left me-1"></i>
                            {{ __('العودة لقائمة نزلاء الردهة') }}
                        </a>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const pendingAmount = {{ $pendingAmount }};
    const remainingSurgeryFee = {{ $remainingSurgeryFee }};
    const primarySurgeryPaidAmount = {{ (float) $primarySurgeryPaidAmount }};
    const remainingRoomFee = {{ $remainingRoomFee }};
    const remainingRoomFeeSelfPay = {{ max(0, $roomFee - $roomFeePaidAmount) }};
    const remainingRoomFeeInsurance = {{ max(0, $stayPatientShare - $roomFeePaidAmount) }};
    const roomInsuranceShareVal = {{ $stayInsuranceShare }};
    const isInsuranceStayCalculated = {{ $isStayIns ? 'true' : 'false' }};
    const inclusiveCheckbox = document.getElementById('inclusive');
    const isRefundMode = {{ $isRefundMode ? 'true' : 'false' }};
    const originalPaidForRefund = {{ (float)($netPatientPaidCash > 0 ? $netPatientPaidCash : $surgeryFeePaidAmount) }};

    const primarySurgeryFee = {{ (float) $primarySurgeryFee }};
    @php
        $addOpsJson = $surgery->additionalOperations->map(function ($o) {
            return [
                'id' => $o->id,
                'fee' => (float) $o->fee,
                'coverage_type' => $o->coverage_type ?? 'insurance',
                'copay_percentage' => $o->copay_percentage !== null ? (float) $o->copay_percentage : null,
            ];
        })->values()->all();
    @endphp
    const additionalOpsData = {!! json_encode($addOpsJson) !!};

    // عناصر الضمان
    const insuranceTypeSelect = document.getElementById('insurance_type');
    const insuranceCardCol = document.getElementById('insurance_card_col');
    const copaySection = document.getElementById('copay_section');
    const copayBadge = document.getElementById('copayBadge');
    const copayInput = document.getElementById('copay_percentage');
    const paymentInsuranceRadio = document.getElementById('surgery_payment_insurance');
    const paymentCashRadio = document.getElementById('surgery_payment_cash');

    const hiCategoryCopay = @json($patient ? (float)$patient->getCopayPercentageFor('surgery') : 15.0);
    const hiCopays = {
        surgery: @json($patient ? (float)$patient->getCopayPercentageFor('surgery') : 15.0),
        lab: @json($patient ? (float)$patient->getCopayPercentageFor('lab') : 15.0),
        radiology: @json($patient ? (float)$patient->getCopayPercentageFor('radiology') : 15.0),
        ecg: @json($patient ? (float)$patient->getCopayPercentageFor('ecg') : 10.0),
    };
    const moiCopay = @json($surgery->copay_percentage !== null ? (float)$surgery->copay_percentage : (float)($patient->copay_percentage ?? 15.0));
    const hiBadge = document.getElementById('patient_hi_category_badge');

    function numberFormat(num) {
        return Math.round(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    }

    // --- عناصر ومنطق الدفع المركب (كاش + بطاقة) ---
    const splitPaymentBox = document.getElementById('split_payment_box');
    const cashAmountInput = document.getElementById('cash_amount');
    const cardAmountInput = document.getElementById('card_amount');
    const splitStatusBadge = document.getElementById('split_status_badge');
    const splitEqualBtn = document.getElementById('split_equal_btn');
    const surgeryPaymentSplitRadio = document.getElementById('surgery_payment_split');
    const paymentMethodRadios = document.querySelectorAll('input[name="payment_method"]');

    function isSplitActive() {
        return surgeryPaymentSplitRadio && surgeryPaymentSplitRadio.checked;
    }

    function updateSplitUI() {
        if (!splitPaymentBox) return;

        const inputAmount = document.getElementById('amountInput');
        const currentTarget = parseFloat(inputAmount ? inputAmount.value : 0) || 0;

        if (isSplitActive()) {
            splitPaymentBox.style.display = 'block';

            let cashVal = parseFloat(cashAmountInput ? cashAmountInput.value : 0) || 0;
            let cardVal = parseFloat(cardAmountInput ? cardAmountInput.value : 0) || 0;

            if (cashVal === 0 && cardVal === 0 && currentTarget > 0) {
                cashVal = currentTarget;
                if (cashAmountInput) cashAmountInput.value = currentTarget;
                if (cardAmountInput) cardAmountInput.value = 0;
            }

            const totalSplit = Math.round(cashVal + cardVal);
            const targetRounded = Math.round(currentTarget);

            if (splitStatusBadge) {
                if (totalSplit === targetRounded && targetRounded > 0) {
                    splitStatusBadge.className = 'badge bg-success';
                    splitStatusBadge.innerHTML = '{{ __('<i class="fas fa-check-circle me-1"></i>متطابق: ') }}' + numberFormat(totalSplit) + ' IQD';
                } else {
                    splitStatusBadge.className = 'badge bg-danger';
                    splitStatusBadge.innerHTML = '{{ __('<i class="fas fa-exclamation-triangle me-1"></i>المجموع: ') }}' + numberFormat(totalSplit) + '{{ __(' / المطلوب: ') }}' + numberFormat(targetRounded) + ' IQD';
                }
            }
        } else {
            splitPaymentBox.style.display = 'none';
        }
    }

    function syncSplitAmounts(source) {
        const inputAmount = document.getElementById('amountInput');
        const currentTarget = parseFloat(inputAmount ? inputAmount.value : 0) || 0;
        let cashVal = parseFloat(cashAmountInput ? cashAmountInput.value : 0) || 0;
        let cardVal = parseFloat(cardAmountInput ? cardAmountInput.value : 0) || 0;

        if (source === 'cash') {
            if (cashVal > currentTarget) {
                cashVal = currentTarget;
                if (cashAmountInput) cashAmountInput.value = cashVal;
            }
            cardVal = Math.max(0, currentTarget - cashVal);
            if (cardAmountInput) cardAmountInput.value = Math.round(cardVal);
        } else if (source === 'card') {
            if (cardVal > currentTarget) {
                cardVal = currentTarget;
                if (cardAmountInput) cardAmountInput.value = cardVal;
            }
            cashVal = Math.max(0, currentTarget - cardVal);
            if (cashAmountInput) cashAmountInput.value = Math.round(cashVal);
        }

        updateSplitUI();
    }

    window.updateSplitUI = updateSplitUI;
    window.syncSplitAmounts = syncSplitAmounts;

    function calculateSelectedAmount() {
        let totalApprovedPayable = 0;
        let totalPatientShare = 0;
        let totalInsuranceShare = 0;
        let selectedCount = 0;
        let unselectedDeferredAmount = 0;
        let totalDoctorDeductions = 0;

        const currentInsType = insuranceTypeSelect ? insuranceTypeSelect.value : 'none';
        const isIns = (currentInsType === 'hi' || currentInsType === 'moi');

        // Dynamic copays:
        let surgeryCopayPct = 100;
        let labCopayPct = 100;
        let radCopayPct = 100;
        let ecgCopayPct = 100;
        let consultCopayPct = 100;

        if (currentInsType === 'hi') {
            // إذا قام الأدمن بتحديد نسبة استثنائية لرسوم العملية من الحقل
            const manualCopayInput = document.getElementById('copay_percentage');
            if (manualCopayInput && manualCopayInput.value !== '') {
                surgeryCopayPct = parseFloat(manualCopayInput.value) || 0;
            } else {
                surgeryCopayPct = hiCopays.surgery;
            }
            labCopayPct = hiCopays.lab;
            radCopayPct = hiCopays.radiology;
            ecgCopayPct = hiCopays.ecg;
            consultCopayPct = (hiCopays && hiCopays.consultation) ? hiCopays.consultation : (hiCopays.clinic || hiCopays.surgery || 15);
        } else if (currentInsType === 'moi') {
            const manualCopayInput = document.getElementById('copay_percentage');
            if (manualCopayInput && manualCopayInput.value !== '') {
                surgeryCopayPct = parseFloat(manualCopayInput.value) || 0;
            } else {
                surgeryCopayPct = moiCopay;
            }
            labCopayPct = moiCopay;
            radCopayPct = moiCopay;
            ecgCopayPct = moiCopay;
            consultCopayPct = moiCopay;
        }

        // 1. Primary Surgery Fee portion (العملية الأساسية الأولى فقط)
        const paySurgeryCheckbox = document.getElementById('pay_surgery_checkbox');
        const customSurgeryInput = document.getElementById('custom_surgery_fee_input');
        const surgeryReasonWrap = document.getElementById('surgery_fee_override_reason_wrap');
        const surgeryReasonInput = document.getElementById('surgery_fee_override_reason');
        if (paySurgeryCheckbox) {
            let pTargetPat = primarySurgeryFee;
            let pTargetIns = 0;
            if (isIns) {
                pTargetPat = Math.round(primarySurgeryFee * (surgeryCopayPct / 100));
                pTargetIns = Math.max(0, primarySurgeryFee - pTargetPat);
            }
            const pRemPat = Math.max(0, pTargetPat - primarySurgeryPaidAmount);
            const pRemIns = primarySurgeryPaidAmount > 0 ? 0 : pTargetIns;

            if (customSurgeryInput && !customSurgeryInput.dataset.userEdited) {
                customSurgeryInput.value = pRemPat;
            }

            const feeDisp = document.getElementById('surgery_fee_display');
            const insDisp = document.getElementById('surgery_insurance_display');

            if (paySurgeryCheckbox.checked) {
                if (customSurgeryInput) customSurgeryInput.disabled = false;
                const parsedCustomSurgery = (customSurgeryInput && customSurgeryInput.value !== '') ? parseFloat(customSurgeryInput.value) : NaN;
                const effectiveSurgeryPaid = !isNaN(parsedCustomSurgery) ? Math.max(0, parsedCustomSurgery) : pRemPat;
                const isSurgeryOverridden = Math.abs(effectiveSurgeryPaid - pRemPat) > 0.01;
                if (surgeryReasonWrap) surgeryReasonWrap.classList.toggle('d-none', !isSurgeryOverridden);
                if (surgeryReasonInput) surgeryReasonInput.required = isSurgeryOverridden;
                if (customSurgeryInput) customSurgeryInput.classList.toggle('border-warning', isSurgeryOverridden);

                totalApprovedPayable += (primarySurgeryPaidAmount > 0 ? (effectiveSurgeryPaid + pRemIns) : (isIns ? (effectiveSurgeryPaid + pRemIns) : effectiveSurgeryPaid));
                totalPatientShare += effectiveSurgeryPaid;
                totalInsuranceShare += pRemIns;
                if (feeDisp) feeDisp.textContent = numberFormat(effectiveSurgeryPaid);
                if (insDisp) insDisp.textContent = numberFormat(pRemIns) + '{{ __(' د.ع') }}';
                selectedCount++;
            } else {
                if (customSurgeryInput) customSurgeryInput.disabled = true;
                if (surgeryReasonWrap) surgeryReasonWrap.classList.add('d-none');
                if (surgeryReasonInput) surgeryReasonInput.required = false;
                unselectedDeferredAmount += pRemPat;
                if (feeDisp) feeDisp.textContent = '0';
                if (insDisp) insDisp.textContent = '{{ __('0 د.ع') }}';
            }
        }

        // 1.1 Additional Operations (كل عملية إضافية مستقلة بسعرها وتغطيتها)
        document.querySelectorAll('.pay-additional-op-checkbox').forEach(function(cb) {
            const row = cb.closest('.additional-op-row');
            const patDisp = row ? row.querySelector('.add-op-patient-display') : null;
            const insDisp = row ? row.querySelector('.add-op-insurance-display') : null;

            const addFee = parseFloat(cb.dataset.fee) || 0;
            const addPaid = parseFloat(cb.dataset.paid) || 0;
            const covType = cb.dataset.coverageType || 'insurance';
            const rawCopay = cb.dataset.copayPct;

            let targetPat = addFee;
            let targetIns = 0;
            if (isIns && covType !== 'cash') {
                const effPct = (rawCopay !== '' && rawCopay !== undefined) ? parseFloat(rawCopay) : surgeryCopayPct;
                targetPat = Math.round(addFee * (effPct / 100));
                targetIns = Math.max(0, addFee - targetPat);
            }

            const remPat = Math.max(0, targetPat - addPaid);
            const remIns = addPaid > 0 ? 0 : targetIns;

            if (cb.checked) {
                totalApprovedPayable += (addPaid > 0 ? (remPat + remIns) : addFee);
                totalPatientShare += remPat;
                totalInsuranceShare += remIns;
                if (patDisp) patDisp.textContent = numberFormat(remPat);
                if (insDisp) insDisp.textContent = numberFormat(remIns) + '{{ __(' د.ع') }}';
                selectedCount++;
            } else {
                unselectedDeferredAmount += remPat;
                if (patDisp) patDisp.textContent = '0';
                if (insDisp) insDisp.textContent = '{{ __('0 د.ع') }}';
            }
        });

        // 2. Room Fee portion
        const payRoomCheckbox = document.getElementById('pay_room_checkbox');
        let roomPaidThisTime = 0;
        const pkgSwitchRoom = document.getElementById('pkg_incl_room');
        const isRoomIncluded = pkgSwitchRoom ? pkgSwitchRoom.checked : false;
        const effectiveRemainingRoom = (isIns && isInsuranceStayCalculated)
            ? remainingRoomFeeInsurance
            : remainingRoomFeeSelfPay;

        const roomDeductionContainer = document.getElementById('room_package_badge_container');
        const roomFeeValue = parseFloat(document.getElementById('room_fee_value')?.value || {{ (float)$roomFee }});
        if (roomDeductionContainer) {
            if (isRoomIncluded) {
                if (!isIns) {
                    roomDeductionContainer.innerHTML = '<span class="package-status-badge badge bg-warning-subtle text-danger border border-danger border-opacity-25 rounded-pill px-2 py-1 d-inline-flex align-items-center gap-1"><i class="fas fa-cut"></i> ' + '{{ __('استقطاع من حصة الجراح:') }}' + ' <strong id="room_deduction_val">' + numberFormat(roomFeeValue) + '</strong> ' + '{{ __('د.ع') }}</span>';
                    if (payRoomCheckbox && payRoomCheckbox.checked) {
                        totalDoctorDeductions += roomFeeValue;
                    }
                } else {
                    roomDeductionContainer.innerHTML = '<span class="package-status-badge badge bg-info-subtle text-info border border-info border-opacity-25 rounded-pill px-2 py-1 d-inline-flex align-items-center gap-1"><i class="fas fa-shield-alt"></i> ' + '{{ __('مشمول بعقد الضمان') }}</span>';
                }
            } else {
                roomDeductionContainer.innerHTML = '<span class="package-status-badge badge bg-secondary-subtle text-secondary border rounded-pill px-2 py-1"><i class="fas fa-coins me-1"></i>' + '{{ __('أجور الإقامة منفصلة') }}</span>';
            }
        }

        const customRoomInput = document.getElementById('custom_room_fee_input');
        const customRoomGroup = document.getElementById('custom_room_fee_group');
        const roomIncludedZero = document.getElementById('room_fee_included_zero');
        const roomReasonWrap = document.getElementById('room_fee_override_reason_wrap');
        const roomReasonInput = document.getElementById('room_fee_override_reason');
        if (customRoomInput && !customRoomInput.dataset.userEdited) {
            customRoomInput.value = effectiveRemainingRoom;
        }

        if (payRoomCheckbox && payRoomCheckbox.checked) {
            const feeDisp = document.getElementById('room_fee_display');
            const insDisp = document.getElementById('room_insurance_display');

            if (isRoomIncluded) {
                // مشمول ضمن باقة وتكلفة العملية (0 د.ع على المريض)
                let rInsShare = isIns ? roomInsuranceShareVal : 0;
                totalApprovedPayable += rInsShare;
                totalInsuranceShare += rInsShare;
                if (customRoomGroup) customRoomGroup.classList.add('d-none');
                if (customRoomInput) customRoomInput.disabled = true;
                if (roomIncludedZero) roomIncludedZero.classList.remove('d-none');
                if (roomReasonWrap) roomReasonWrap.classList.add('d-none');
                if (roomReasonInput) roomReasonInput.required = false;
                if (feeDisp) feeDisp.textContent = '0';
                if (insDisp) insDisp.textContent = numberFormat(rInsShare) + '{{ __(' د.ع') }}';
                selectedCount++;
            } else {
                // منفصل: يحسب بالكامل (مع إمكانية التعديل اليدوي)
                if (customRoomGroup) customRoomGroup.classList.remove('d-none');
                if (customRoomInput) customRoomInput.disabled = false;
                if (roomIncludedZero) roomIncludedZero.classList.add('d-none');

                const parsedCustomRoom = (customRoomInput && customRoomInput.value !== '') ? parseFloat(customRoomInput.value) : NaN;
                roomPaidThisTime = !isNaN(parsedCustomRoom) ? Math.max(0, parsedCustomRoom) : effectiveRemainingRoom;
                const isRoomOverridden = Math.abs(roomPaidThisTime - effectiveRemainingRoom) > 0.01;
                if (roomReasonWrap) roomReasonWrap.classList.toggle('d-none', !isRoomOverridden);
                if (roomReasonInput) roomReasonInput.required = isRoomOverridden;
                if (customRoomInput) customRoomInput.classList.toggle('border-warning', isRoomOverridden);

                if (roomPaidThisTime > 0 || isRoomOverridden) {
                    let rPatShare = roomPaidThisTime;
                    let rInsShare = 0;
                    if (isIns) {
                        if (isInsuranceStayCalculated) {
                            rPatShare = roomPaidThisTime;
                            rInsShare = roomInsuranceShareVal;
                        } else {
                            rPatShare = Math.round(roomPaidThisTime * (surgeryCopayPct / 100));
                            rInsShare = Math.max(0, roomPaidThisTime - rPatShare);
                        }
                        totalApprovedPayable += (rPatShare + rInsShare);
                        totalPatientShare += rPatShare;
                        totalInsuranceShare += rInsShare;
                    } else {
                        totalApprovedPayable += roomPaidThisTime;
                        totalPatientShare += roomPaidThisTime;
                    }
                    if (feeDisp) feeDisp.textContent = numberFormat(rPatShare);
                    if (insDisp) insDisp.textContent = numberFormat(rInsShare) + '{{ __(' د.ع') }}';
                    selectedCount++;
                } else {
                    if (feeDisp) feeDisp.textContent = '0';
                    if (insDisp) insDisp.textContent = '{{ __('0 د.ع') }}';
                }
            }
        } else if (payRoomCheckbox) {
            if (customRoomGroup) customRoomGroup.classList.remove('d-none');
            if (customRoomInput) customRoomInput.disabled = true;
            if (roomIncludedZero) roomIncludedZero.classList.add('d-none');
            if (roomReasonWrap) roomReasonWrap.classList.add('d-none');
            if (roomReasonInput) roomReasonInput.required = false;
            if (!isRoomIncluded && effectiveRemainingRoom > 0) {
                let rPatShare = effectiveRemainingRoom;
                if (isIns && !isInsuranceStayCalculated) {
                    rPatShare = Math.round(effectiveRemainingRoom * (surgeryCopayPct / 100));
                }
                unselectedDeferredAmount += rPatShare;
            }
            const feeDisp = document.getElementById('room_fee_display');
            const insDisp = document.getElementById('room_insurance_display');
            if (feeDisp) feeDisp.textContent = '0';
            if (insDisp) insDisp.textContent = '{{ __('0 د.ع') }}';
        }

        // 3. Other items: Lab Tests, Radiology, Extra Services, Consultations
        let currentLabTotal = 0;
        let currentRadTotal = 0;
        let currentExtraTotal = 0;
        let currentConsultationTotal = 0;

        document.querySelectorAll('.item-row').forEach(function(row) {
            const itemCheckbox = row.querySelector('.payment-item');
            const pkgSwitch = row.querySelector('.package-inclusion-switch');
            const patShareCell = row.querySelector('.row-patient-share');
            const insShareCell = row.querySelector('.row-insurance-share');
            const approvedCell = row.querySelector('.row-approved-price');

            if (!itemCheckbox) return;

            const isCheckedForPay = itemCheckbox.checked;
            const isPkgIncluded = pkgSwitch ? pkgSwitch.checked : false;
            const itemType = itemCheckbox.dataset.itemType; // 'lab', 'radiology', 'extra', 'consultation'
            const priceInput = row.querySelector('.extra-service-price-input') || row.querySelector('.consultation-price-input');
            let basePrice = parseFloat(itemCheckbox.dataset.basePrice) || 0;
            if (priceInput && !isNaN(parseFloat(priceInput.value))) {
                basePrice = Math.max(0, parseFloat(priceInput.value));
                itemCheckbox.dataset.basePrice = basePrice;
                itemCheckbox.dataset.moiPrice = basePrice;
                itemCheckbox.dataset.hiPrice = basePrice;
            }
            const moiPrice = parseFloat(itemCheckbox.dataset.moiPrice) || basePrice;
            const hiPrice = parseFloat(itemCheckbox.dataset.hiPrice) || basePrice;
            const isMedical = itemCheckbox.dataset.isMedical === '1';

            // Update badge UI
            const badgeContainer = row.querySelector('.package-badge-container');
            if (isRefundMode) {
                if (isPkgIncluded) {
                    if (badgeContainer) {
                        badgeContainer.innerHTML = '<span class="package-status-badge badge bg-success-subtle text-success border border-success border-opacity-25 rounded-pill px-2 py-0-5 d-inline-flex align-items-center gap-1"><i class="fas fa-box-open"></i> ' + '{{ __('مشمول ومُعفى (لا يُستقطع)') }}' + '</span>';
                    }
                } else {
                    if (badgeContainer) {
                        badgeContainer.innerHTML = '<span class="package-status-badge badge bg-danger-subtle text-danger border border-danger border-opacity-25 rounded-pill px-2 py-0-5 d-inline-flex align-items-center gap-1"><i class="fas fa-coins me-1"></i>' + '{{ __('منفصل (يُستقطع من الاسترجاع)') }}' + '</span>';
                    }
                }
            } else if (isPkgIncluded) {
                if (!isIns) {
                    if (badgeContainer) {
                        badgeContainer.innerHTML = '<span class="package-status-badge badge bg-warning-subtle text-danger border border-danger border-opacity-25 rounded-pill px-2 py-0-5 d-inline-flex align-items-center gap-1"><i class="fas fa-cut"></i> ' + '{{ __('استقطاع من حصة الجراح:') }}' + ' <strong>' + numberFormat(basePrice) + '</strong> ' + '{{ __('د.ع') }}</span>';
                    }
                    if (isCheckedForPay) {
                        totalDoctorDeductions += basePrice;
                    }
                } else {
                    if (badgeContainer) {
                        badgeContainer.innerHTML = '<span class="package-status-badge badge bg-info-subtle text-info border border-info border-opacity-25 rounded-pill px-2 py-0-5 d-inline-flex align-items-center gap-1"><i class="fas fa-shield-alt"></i> ' + '{{ __('مشمول بعقد الضمان') }}</span>';
                    }
                }
            } else {
                if (badgeContainer) {
                    badgeContainer.innerHTML = '<span class="package-status-badge badge bg-secondary-subtle text-secondary border rounded-pill px-2 py-0-5"><i class="fas fa-coins me-1"></i>' + '{{ __('منفصل عن العملية') }}</span>';
                }
            }

            // Calculate item financial figures
            let itemApproved = 0;
            let itemPatientShare = 0;
            let itemInsuranceShare = 0;

            if (isPkgIncluded) {
                if (priceInput) {
                    priceInput.classList.add('bg-light', 'text-muted');
                }
                if (currentInsType === 'moi') {
                    itemApproved = basePrice;
                    itemPatientShare = 0;
                    itemInsuranceShare = basePrice;
                } else if (currentInsType === 'hi') {
                    itemApproved = hiPrice > 0 ? hiPrice : basePrice;
                    itemPatientShare = 0;
                    itemInsuranceShare = itemApproved;
                } else {
                    // كاش (نقدي خاص)
                    itemApproved = basePrice;
                    itemPatientShare = 0;
                    itemInsuranceShare = 0;
                }
            } else {
                if (priceInput) {
                    priceInput.classList.remove('bg-light', 'text-muted');
                }
                // Unbundled item (منفصل):
                if (itemType === 'lab') {
                    if (currentInsType === 'hi') {
                        itemApproved = hiPrice > 0 ? hiPrice : basePrice;
                        itemPatientShare = Math.round(itemApproved * (labCopayPct / 100));
                        itemInsuranceShare = Math.max(0, itemApproved - itemPatientShare);
                    } else {
                        // moi or cash
                        itemApproved = basePrice;
                        itemPatientShare = basePrice;
                        itemInsuranceShare = 0;
                    }
                } else if (itemType === 'radiology') {
                    if (currentInsType === 'hi') {
                        itemApproved = hiPrice > 0 ? hiPrice : basePrice;
                        itemPatientShare = Math.round(itemApproved * (radCopayPct / 100));
                        itemInsuranceShare = Math.max(0, itemApproved - itemPatientShare);
                    } else {
                        // moi or cash
                        itemApproved = basePrice;
                        itemPatientShare = basePrice;
                        itemInsuranceShare = 0;
                    }
                } else if (itemType === 'extra') {
                    if (currentInsType === 'hi' && isMedical) {
                        itemApproved = basePrice;
                        itemPatientShare = Math.round(itemApproved * (ecgCopayPct / 100));
                        itemInsuranceShare = Math.max(0, itemApproved - itemPatientShare);
                    } else {
                        // moi or cash
                        itemApproved = basePrice;
                        itemPatientShare = basePrice;
                        itemInsuranceShare = 0;
                    }
                } else if (itemType === 'consultation') {
                    if (currentInsType === 'hi') {
                        itemApproved = basePrice;
                        itemPatientShare = Math.round(itemApproved * (consultCopayPct / 100));
                        itemInsuranceShare = Math.max(0, itemApproved - itemPatientShare);
                    } else {
                        // moi or cash
                        itemApproved = basePrice;
                        itemPatientShare = basePrice;
                        itemInsuranceShare = 0;
                    }
                }
            }

            const defaultItemPatientShare = itemPatientShare;
            const customItemFeeInput = row.querySelector('.item-custom-fee-input');
            const itemIncludedBadge = row.querySelector('.item-included-badge');
            const itemCustomFeeWrap = row.querySelector('.item-custom-fee-wrap');
            const itemCopayNote = row.querySelector('.item-copay-note');
            const itemReasonWrap = row.querySelector('.item-override-reason-wrap');
            const itemReasonInput = row.querySelector('.item-override-reason-input');

            if (customItemFeeInput && !isPkgIncluded) {
                if (!customItemFeeInput.dataset.userEdited) {
                    customItemFeeInput.value = defaultItemPatientShare;
                }
                const parsedItemFee = customItemFeeInput.value !== '' ? parseFloat(customItemFeeInput.value) : NaN;
                if (!isNaN(parsedItemFee)) {
                    itemPatientShare = Math.max(0, parsedItemFee);
                }
            }

            let isItemOverridden = false;
            if (isCheckedForPay && !isPkgIncluded) {
                if (customItemFeeInput) {
                    isItemOverridden = Math.abs(itemPatientShare - defaultItemPatientShare) > 0.01;
                } else if (priceInput) {
                    const origPrice = parseFloat(priceInput.dataset.origPrice);
                    const curPrice = parseFloat(priceInput.value);
                    if (!isNaN(origPrice) && !isNaN(curPrice)) {
                        isItemOverridden = Math.abs(curPrice - origPrice) > 0.01;
                    }
                }
            }
            if (itemReasonWrap) itemReasonWrap.classList.toggle('d-none', !isItemOverridden);
            if (itemReasonInput) itemReasonInput.required = isItemOverridden;
            if (customItemFeeInput) {
                customItemFeeInput.disabled = (isPkgIncluded || !isCheckedForPay);
                customItemFeeInput.classList.toggle('border-warning', isItemOverridden);
            }
            if (priceInput) {
                priceInput.classList.toggle('border-warning', isItemOverridden);
            }

            // Update row cells
            if (approvedCell) {
                approvedCell.textContent = numberFormat(itemApproved) + ' {{ __('د.ع') }}';
            }

            if (patShareCell) {
                if (itemCustomFeeWrap && itemIncludedBadge) {
                    itemIncludedBadge.classList.toggle('d-none', !isPkgIncluded);
                    itemCustomFeeWrap.classList.toggle('d-none', isPkgIncluded);
                    if (itemCopayNote) {
                        if (!isPkgIncluded && currentInsType === 'hi' && (itemType === 'lab' || itemType === 'radiology')) {
                            let pct = (itemType === 'lab') ? labCopayPct : radCopayPct;
                            itemCopayNote.textContent = '({{ __('تحمل') }} ' + pct + '%)';
                            itemCopayNote.classList.remove('d-none');
                        } else {
                            itemCopayNote.classList.add('d-none');
                        }
                    }
                } else {
                    if (isPkgIncluded) {
                        patShareCell.innerHTML = '<span class="badge bg-success-subtle text-success border border-success">0 {{ __('د.ع') }} ({{ __('مشمول') }})</span>';
                    } else {
                        if (isRefundMode) {
                            patShareCell.innerHTML = '<strong class="text-danger">' + numberFormat(itemPatientShare) + ' {{ __('د.ع') }}</strong><br><small class="text-danger">({{ __('استقطاع') }})</small>';
                        } else if (currentInsType === 'hi' && (itemType === 'lab' || itemType === 'radiology' || (itemType === 'extra' && isMedical) || itemType === 'consultation')) {
                            let pct = (itemType === 'lab') ? labCopayPct : ((itemType === 'radiology') ? radCopayPct : ((itemType === 'extra') ? ecgCopayPct : consultCopayPct));
                            patShareCell.innerHTML = '<strong>' + numberFormat(itemPatientShare) + ' {{ __('د.ع') }}</strong><br><small class="text-muted">({{ __('تحمل') }} ' + pct + '%)</small>';
                        } else {
                            patShareCell.innerHTML = '<strong class="text-dark">' + numberFormat(itemPatientShare) + ' {{ __('د.ع') }}</strong>';
                        }
                    }
                }
            }

            if (insShareCell) {
                if (itemInsuranceShare > 0) {
                    insShareCell.innerHTML = '<strong class="text-primary">' + numberFormat(itemInsuranceShare) + ' {{ __('د.ع') }}</strong>' + (isPkgIncluded ? '<br><small class="text-info">({{ __('مطالبة بالباقة') }})</small>' : '');
                } else {
                    insShareCell.textContent = '0 {{ __('د.ع') }}';
                }
            }

            if (isCheckedForPay) {
                totalApprovedPayable += itemApproved;
                totalPatientShare += itemPatientShare;
                totalInsuranceShare += itemInsuranceShare;
                selectedCount++;

                if (itemType === 'lab') currentLabTotal += itemPatientShare;
                if (itemType === 'radiology') currentRadTotal += itemPatientShare;
                if (itemType === 'extra') currentExtraTotal += itemPatientShare;
                if (itemType === 'consultation') currentConsultationTotal += itemPatientShare;
            } else {
                if (!isPkgIncluded && itemPatientShare > 0) {
                    unselectedDeferredAmount += itemPatientShare;
                }
            }
        });

        const labTotalDisplay = document.getElementById('pending_lab_fee_display');
        if (labTotalDisplay) labTotalDisplay.textContent = numberFormat(currentLabTotal) + '{{ __(' د.ع') }}';
        const radTotalDisplay = document.getElementById('pending_radiology_fee_display');
        if (radTotalDisplay) radTotalDisplay.textContent = numberFormat(currentRadTotal) + '{{ __(' د.ع') }}';
        const extraTotalDisplay = document.getElementById('pending_extra_services_fee_display');
        if (extraTotalDisplay) extraTotalDisplay.textContent = numberFormat(currentExtraTotal) + '{{ __(' د.ع') }}';
        const consultTotalDisplay = document.getElementById('pending_consultations_fee_display');
        if (consultTotalDisplay) consultTotalDisplay.textContent = numberFormat(currentConsultationTotal) + '{{ __(' د.ع') }}';

        const doctorDeductionsDisplay = document.getElementById('totalDoctorDeductionsDisplay');
        if (doctorDeductionsDisplay) {
            doctorDeductionsDisplay.textContent = numberFormat(totalDoctorDeductions) + '{{ __(' د.ع') }}';
        }

        const doctorDeductionsRow = document.getElementById('doctorDeductionsRow');
        if (doctorDeductionsRow) {
            doctorDeductionsRow.style.display = (!isIns && totalDoctorDeductions > 0) ? '' : 'none';
        }

        // Discounts for cash
        const discountInput = document.getElementById('discount_percentage');
        const discountSection = document.getElementById('discount_section');
        const displayDiscountBadge = document.getElementById('display_discount_badge');
        const displayDiscountAmount = document.getElementById('display_discount_amount');
        const summaryDiscountNote = document.getElementById('summary_discount_note');
        const summaryDiscountVal = document.getElementById('summary_discount_val');

        let discountPct = 0;
        if (!isIns) {
            if (discountSection) discountSection.style.display = 'block';
            discountPct = parseFloat(discountInput ? discountInput.value : 0) || 0;
            if (discountPct < 0) discountPct = 0;
            if (discountPct > 100) discountPct = 100;
        } else {
            if (discountSection) discountSection.style.display = 'none';
            if (discountInput) discountInput.value = '0';
            discountPct = 0;
        }

        let discountAmount = 0;
        let netPatientShare = totalPatientShare;
        if (!isIns && discountPct > 0) {
            discountAmount = Math.round(totalPatientShare * (discountPct / 100));
            netPatientShare = Math.max(0, totalPatientShare - discountAmount);
        }

        if (displayDiscountBadge) displayDiscountBadge.textContent = discountPct + '%';
        if (displayDiscountAmount) displayDiscountAmount.textContent = '{{ __('قيمة الخصم: ') }}' + numberFormat(discountAmount) + '{{ __(' د.ع') }}';
        if (summaryDiscountNote) {
            if (discountAmount > 0) {
                summaryDiscountNote.classList.remove('d-none');
                if (summaryDiscountVal) summaryDiscountVal.textContent = '-' + numberFormat(discountAmount) + '{{ __(' د.ع') }}';
            } else {
                summaryDiscountNote.classList.add('d-none');
            }
        }

        // Global Payment Mode: Full vs Partial
        const payModePartialRadio = document.getElementById('pay_mode_partial');
        const isPayModePartial = payModePartialRadio ? payModePartialRadio.checked : false;
        const partialContainer = document.getElementById('partial_payment_amount_container');
        const customPaidInput = document.getElementById('custom_paid_amount');
        const partialRemainingBadge = document.getElementById('partial_remaining_badge');
        const grandPatientTotalDisplay = document.getElementById('grand_patient_total_display');
        const btnFullAmountLabel = document.getElementById('btn_full_amount_label');

        if (grandPatientTotalDisplay) grandPatientTotalDisplay.textContent = numberFormat(netPatientShare) + '{{ __(' د.ع') }}';
        if (btnFullAmountLabel) btnFullAmountLabel.textContent = numberFormat(netPatientShare);

        let finalActualAmountToCollect = netPatientShare;
        let partialDeferredDebt = 0;

        if (isPayModePartial) {
            if (partialContainer) partialContainer.style.display = 'block';
            if (customPaidInput) customPaidInput.disabled = false;
            let enteredPaid = parseFloat(customPaidInput ? customPaidInput.value : 0) || 0;
            if (enteredPaid > netPatientShare) {
                enteredPaid = netPatientShare;
                if (customPaidInput) customPaidInput.value = Math.round(netPatientShare);
            }
            finalActualAmountToCollect = enteredPaid;
            partialDeferredDebt = Math.max(0, netPatientShare - enteredPaid);
            if (partialRemainingBadge) {
                partialRemainingBadge.textContent = numberFormat(partialDeferredDebt) + '{{ __(' د.ع') }}';
            }
        } else {
            if (partialContainer) partialContainer.style.display = 'none';
            if (customPaidInput) {
                customPaidInput.value = Math.round(netPatientShare);
                customPaidInput.disabled = true;
            }
            finalActualAmountToCollect = netPatientShare;
            partialDeferredDebt = 0;
        }

        // Update displays
        const dispApproved = document.getElementById('display_approved_price');
        const dispPatient = document.getElementById('display_patient_share');
        const dispInsurance = document.getElementById('display_insurance_share');
        const dispSelected = document.getElementById('selectedAmount');
        const dispDeferred = document.getElementById('deferredAmount');
        const inputAmount = document.getElementById('amountInput');
        const submitAmountSpan = document.getElementById('submitAmount');
        const selectedCountSpan = document.getElementById('selectedItemsCount');
        const submitBtn = document.getElementById('submitBtn');
        const deferredRow = document.getElementById('deferredRow');

        if (isRefundMode) {
            const totalDeductions = totalPatientShare;
            const netRefundAmount = Math.max(0, originalPaidForRefund - totalDeductions);

            const dedDisp = document.getElementById('refund_deductions_disp');
            if (dedDisp) dedDisp.textContent = numberFormat(totalDeductions);

            const netDisp = document.getElementById('refund_net_return_disp');
            if (netDisp) netDisp.textContent = numberFormat(netRefundAmount);

            const grandDisp = document.getElementById('grand_patient_total_display');
            if (grandDisp) grandDisp.textContent = numberFormat(netRefundAmount) + ' {{ __('د.ع') }}';

            if (submitAmountSpan) submitAmountSpan.textContent = '(' + numberFormat(netRefundAmount) + ' {{ __('د.ع') }})';
            if (inputAmount) inputAmount.value = netRefundAmount;
            if (selectedCountSpan) selectedCountSpan.textContent = selectedCount;

            if (dispPatient) dispPatient.textContent = numberFormat(netRefundAmount) + ' {{ __('د.ع') }}';
            if (dispSelected) dispSelected.textContent = numberFormat(netRefundAmount) + ' IQD';

            const tableApproved = document.getElementById('table_total_approved');
            const tableInsurance = document.getElementById('table_total_insurance');
            if (tableApproved) tableApproved.textContent = numberFormat(totalDeductions) + ' {{ __('د.ع') }}';
            if (tableInsurance) tableInsurance.textContent = '0 {{ __('د.ع') }}';

            if (submitBtn) {
                submitBtn.classList.remove('opacity-50');
            }

            updateGroupCheckbox('lab-test-item', 'selectAllLab');
            updateGroupCheckbox('radiology-test-item', 'selectAllRadiology');
            updateGroupCheckbox('extra-service-item', 'selectAllExtraServices');
            updateGroupCheckbox('consultation-item', 'selectAllConsultations');
            updateSplitUI();
            return;
        }

        let totalDeferredToDisplay = unselectedDeferredAmount + partialDeferredDebt;

        if (dispApproved) dispApproved.textContent = numberFormat(totalApprovedPayable) + '{{ __(' د.ع') }}';
        if (dispPatient) dispPatient.textContent = numberFormat(finalActualAmountToCollect) + '{{ __(' د.ع') }}';
        if (dispInsurance) dispInsurance.textContent = numberFormat(totalInsuranceShare) + '{{ __(' د.ع') }}';
        if (dispSelected) dispSelected.textContent = numberFormat(finalActualAmountToCollect) + ' IQD';
        if (dispDeferred) dispDeferred.textContent = numberFormat(totalDeferredToDisplay) + ' IQD';
        if (inputAmount) inputAmount.value = finalActualAmountToCollect;
        if (submitAmountSpan) submitAmountSpan.textContent = '(' + numberFormat(finalActualAmountToCollect) + ' IQD)';
        if (selectedCountSpan) selectedCountSpan.textContent = selectedCount;

        const tableApproved = document.getElementById('table_total_approved');
        const tableInsurance = document.getElementById('table_total_insurance');
        if (tableApproved) tableApproved.textContent = numberFormat(totalApprovedPayable) + '{{ __(' د.ع') }}';
        if (tableInsurance) tableInsurance.textContent = numberFormat(totalInsuranceShare) + '{{ __(' د.ع') }}';

        if (deferredRow) {
            deferredRow.style.display = totalDeferredToDisplay > 0 ? '' : 'none';
        }

        if (submitBtn) {
            if (selectedCount === 0) {
                submitBtn.classList.add('opacity-50');
            } else {
                submitBtn.classList.remove('opacity-50');
            }
        }

        updateGroupCheckbox('lab-test-item', 'selectAllLab');
        updateGroupCheckbox('radiology-test-item', 'selectAllRadiology');
        updateGroupCheckbox('extra-service-item', 'selectAllExtraServices');
        updateGroupCheckbox('consultation-item', 'selectAllConsultations');
        updateSplitUI();
    }

    function updateCopayUI() {
        const insType = insuranceTypeSelect ? insuranceTypeSelect.value : 'none';
        const discountSection = document.getElementById('discount_section');
        const discountSelect = document.getElementById('discount_percentage');
        if (insType === 'moi') {
            if (insuranceCardCol) insuranceCardCol.style.display = 'block';
            if (copaySection) copaySection.style.display = 'block';
            if (hiBadge) hiBadge.style.display = 'none';
            if (discountSection) discountSection.style.display = 'none';
            if (discountSelect) discountSelect.value = '0';
            if (copayBadge) {
                copayBadge.className = 'badge bg-primary';
                copayBadge.textContent = '{{ __('ضمان الداخلية') }}';
            }
        } else if (insType === 'hi') {
            if (insuranceCardCol) insuranceCardCol.style.display = 'block';
            if (copaySection) copaySection.style.display = 'block';
            if (hiBadge) hiBadge.style.display = 'block';
            if (discountSection) discountSection.style.display = 'none';
            if (discountSelect) discountSelect.value = '0';
            if (copayBadge) {
                copayBadge.className = 'badge bg-info text-dark';
                copayBadge.textContent = '{{ __('الضمان الصحي الوطني') }}';
            }
        } else {
            if (insuranceCardCol) insuranceCardCol.style.display = 'none';
            if (copaySection) copaySection.style.display = 'none';
            if (hiBadge) hiBadge.style.display = 'none';
            if (discountSection) discountSection.style.display = 'block';
            if (copayBadge) {
                copayBadge.className = 'badge bg-secondary';
                copayBadge.textContent = '{{ __('دفع نقدي كامل (100%)') }}';
            }
        }
        calculateSelectedAmount();
    }

    const discountInputEl = document.getElementById('discount_percentage');
    if (discountInputEl) {
        discountInputEl.addEventListener('input', calculateSelectedAmount);
        discountInputEl.addEventListener('change', calculateSelectedAmount);
    }

    if (insuranceTypeSelect) {
        insuranceTypeSelect.addEventListener('change', function() {
            if (this.value === 'hi') {
                if (paymentInsuranceRadio) paymentInsuranceRadio.checked = true;
                if (copayInput) copayInput.value = hiCategoryCopay;
            } else if (this.value === 'moi') {
                if (paymentInsuranceRadio) paymentInsuranceRadio.checked = true;
                if (copayInput) copayInput.value = moiCopay;
            } else {
                if (paymentCashRadio) paymentCashRadio.checked = true;
            }
            updateCopayUI();
        });
    }

    if (copayInput) {
        copayInput.addEventListener('input', calculateSelectedAmount);
    }

    document.querySelectorAll('.copay-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const pct = this.getAttribute('data-pct');
            if (copayInput) {
                copayInput.value = pct;
                calculateSelectedAmount();
            }
            document.querySelectorAll('.copay-btn').forEach(b => b.classList.remove('active', 'btn-primary'));
            document.querySelectorAll('.copay-btn').forEach(b => b.classList.add('btn-outline-primary'));
            this.classList.remove('btn-outline-primary');
            this.classList.add('active', 'btn-primary');
        });
    });

    // الاستماع لتعديل نسبة العملية من قبل الأدمن
    const adminCopayInput = document.getElementById('copay_percentage');
    const btnSaveCopayPermanently = document.getElementById('btn_save_copay_permanently');
    if (adminCopayInput && adminCopayInput.type !== 'hidden') {
        adminCopayInput.addEventListener('input', function() {
            const dispBadge = document.getElementById('display_copay_badge');
            if (dispBadge) {
                dispBadge.textContent = (parseFloat(this.value) || 0) + '%';
            }
            calculateSelectedAmount();
        });
        adminCopayInput.addEventListener('change', function() {
            const dispBadge = document.getElementById('display_copay_badge');
            if (dispBadge) {
                dispBadge.textContent = (parseFloat(this.value) || 0) + '%';
            }
            calculateSelectedAmount();
        });
    }

    if (btnSaveCopayPermanently && adminCopayInput) {
        btnSaveCopayPermanently.addEventListener('click', function() {
            const targetUrl = this.getAttribute('data-url');
            const val = parseFloat(adminCopayInput.value);
            if (isNaN(val) || val < 0 || val > 100) {
                alert('{{ __('يرجى إدخال نسبة صحيحة بين 0 و 100%') }}');
                return;
            }

            const originalBtnHtml = this.innerHTML;
            this.disabled = true;
            this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> {{ __('جاري الحفظ...') }}';

            fetch(targetUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ copay_percentage: val })
            })
            .then(res => res.json())
            .then(data => {
                this.disabled = false;
                this.innerHTML = originalBtnHtml;
                if (data.success) {
                    alert(data.message || '{{ __('تم حفظ وتثبيت نسبة استقطاع العملية بنجاح!') }}');
                    calculateSelectedAmount();
                } else {
                    alert(data.message || '{{ __('حدث خطأ أثناء حفظ النسبة') }}');
                }
            })
            .catch(err => {
                console.error(err);
                this.disabled = false;
                this.innerHTML = originalBtnHtml;
                alert('{{ __('تعذر الاتصال بالخادم لحفظ النسبة') }}');
            });
        });
    }

    document.querySelectorAll('.package-inclusion-switch').forEach(function(sw) {
        sw.addEventListener('change', calculateSelectedAmount);
    });

    document.querySelectorAll('.inclusion-pill-radio').forEach(function(radio) {
        radio.addEventListener('change', function() {
            const container = this.closest('.segmented-control-pills');
            if (container) {
                const hiddenSwitch = container.querySelector('.package-inclusion-switch');
                if (hiddenSwitch) {
                    hiddenSwitch.checked = (this.value === '1');
                }
            }
            calculateSelectedAmount();
        });
    });

    document.querySelectorAll('.extra-service-price-input').forEach(function(input) {
        input.addEventListener('input', calculateSelectedAmount);
        input.addEventListener('change', function() {
            calculateSelectedAmount();
            const url = this.getAttribute('data-url');
            const val = parseFloat(this.value) || 0;
            if (url) {
                fetch(url, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ price: val })
                }).then(r => r.json()).catch(err => console.error(err));
            }
        });
    });

    const customRoomFeeInput = document.getElementById('custom_room_fee_input');
    if (customRoomFeeInput) {
        customRoomFeeInput.addEventListener('input', function() {
            this.dataset.userEdited = '1';
            calculateSelectedAmount();
        });
    }

    const customSurgeryFeeInput = document.getElementById('custom_surgery_fee_input');
    if (customSurgeryFeeInput) {
        customSurgeryFeeInput.addEventListener('input', function() {
            this.dataset.userEdited = '1';
            calculateSelectedAmount();
        });
    }

    document.querySelectorAll('.item-custom-fee-input').forEach(function(input) {
        input.addEventListener('input', function() {
            this.dataset.userEdited = '1';
            calculateSelectedAmount();
        });
    });

    function updateGroupCheckbox(itemClass, groupCheckboxId) {
        const items = document.querySelectorAll('.' + itemClass);
        const groupCheckbox = document.getElementById(groupCheckboxId);

        if (!groupCheckbox || items.length === 0) return;

        const checkedItems = document.querySelectorAll('.' + itemClass + ':checked');

        if (checkedItems.length === 0) {
            groupCheckbox.checked = false;
            groupCheckbox.indeterminate = false;
        } else if (checkedItems.length === items.length) {
            groupCheckbox.checked = true;
            groupCheckbox.indeterminate = false;
        } else {
            groupCheckbox.checked = false;
            groupCheckbox.indeterminate = true;
        }
    }

    function numberFormat(num) {
        return Math.round(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    }

    function selectAll() {
        document.querySelectorAll('.payment-item').forEach(function(item) {
            item.checked = true;
        });
        const selectAllLab = document.getElementById('selectAllLab');
        const selectAllRadiology = document.getElementById('selectAllRadiology');
        const selectAllExtra = document.getElementById('selectAllExtraServices');
        const selectAllConsult = document.getElementById('selectAllConsultations');
        if (selectAllLab) selectAllLab.checked = true;
        if (selectAllRadiology) selectAllRadiology.checked = true;
        if (selectAllExtra) selectAllExtra.checked = true;
        if (selectAllConsult) selectAllConsult.checked = true;
        calculateSelectedAmount();
    }

    function deselectAll() {
        document.querySelectorAll('.payment-item').forEach(function(item) {
            item.checked = false;
        });
        const selectAllLab = document.getElementById('selectAllLab');
        const selectAllRadiology = document.getElementById('selectAllRadiology');
        const selectAllExtra = document.getElementById('selectAllExtraServices');
        const selectAllConsult = document.getElementById('selectAllConsultations');
        if (selectAllLab) selectAllLab.checked = false;
        if (selectAllRadiology) selectAllRadiology.checked = false;
        if (selectAllExtra) selectAllExtra.checked = false;
        if (selectAllConsult) selectAllConsult.checked = false;
        calculateSelectedAmount();
    }

    function toggleLabTests() {
        const selectAllLab = document.getElementById('selectAllLab');
        document.querySelectorAll('.lab-test-item').forEach(function(item) {
            item.checked = selectAllLab.checked;
        });
        calculateSelectedAmount();
    }

    function toggleRadiologyTests() {
        const selectAllRadiology = document.getElementById('selectAllRadiology');
        document.querySelectorAll('.radiology-test-item').forEach(function(item) {
            item.checked = selectAllRadiology.checked;
        });
        calculateSelectedAmount();
    }

    function toggleExtraServices() {
        const selectAllExtra = document.getElementById('selectAllExtraServices');
        document.querySelectorAll('.extra-service-item').forEach(function(item) {
            item.checked = selectAllExtra.checked;
        });
        calculateSelectedAmount();
    }

    window.toggleSelectAllConsultations = function() {
        const selectAllConsult = document.getElementById('selectAllConsultations');
        if (selectAllConsult) {
            document.querySelectorAll('.consultation-item').forEach(function(item) {
                item.checked = selectAllConsult.checked;
            });
            calculateSelectedAmount();
        }
    };

    document.querySelectorAll('.consultation-price-input').forEach(function(input) {
        input.addEventListener('input', calculateSelectedAmount);
        input.addEventListener('change', calculateSelectedAmount);
    });

    // إضافة مستمعي الأحداث
    const selectAllBtnEl = document.getElementById('selectAllBtn');
    if (selectAllBtnEl) {
        selectAllBtnEl.addEventListener('click', selectAll);
    }
    const deselectAllBtnEl = document.getElementById('deselectAllBtn');
    if (deselectAllBtnEl) {
        deselectAllBtnEl.addEventListener('click', deselectAll);
    }

    // مستمعي أحداث checkboxes المجموعات
    const selectAllLab = document.getElementById('selectAllLab');
    const selectAllRadiology = document.getElementById('selectAllRadiology');
    const selectAllExtraServices = document.getElementById('selectAllExtraServices');

    if (selectAllLab) {
        selectAllLab.addEventListener('change', toggleLabTests);
    }

    if (selectAllRadiology) {
        selectAllRadiology.addEventListener('change', toggleRadiologyTests);
    }

    if (selectAllExtraServices) {
        selectAllExtraServices.addEventListener('change', toggleExtraServices);
    }

    // =========================================================================
    // محرك البحث والفرز الذكي للخدمات الإضافية (مستوحى من محرك ICD-10)
    // =========================================================================
    @php
        $extraServicesCatalogJson = $availableExtraServices->map(function($s) {
            return [
                'id' => $s->id,
                'name' => $s->name,
                'category' => $s->category ?? 'general',
                'price' => (float)$s->default_price,
                'formatted_price' => number_format($s->default_price, 0),
            ];
        })->values();
    @endphp

    const extraServicesCatalog = @json($extraServicesCatalogJson);
    const extraCategoryMap = {
        medical: { name: '{{ __('فحوصات وسريرية') }}', icon: 'fa-heartbeat', textClass: 'text-danger', badgeClass: 'bg-danger-subtle text-danger border border-danger border-opacity-25' },
        accommodation: { name: '{{ __('فندقية ومرافقين') }}', icon: 'fa-bed', textClass: 'text-primary', badgeClass: 'bg-primary-subtle text-primary border border-primary border-opacity-25' },
        administrative: { name: '{{ __('إدارية وطبلة') }}', icon: 'fa-file-invoice', textClass: 'text-info', badgeClass: 'bg-info-subtle text-info border border-info border-opacity-25' },
        decorating: { name: '{{ __('تزيين الغرف') }}', icon: 'fa-ribbon', textClass: 'text-pink', badgeClass: 'bg-pink-subtle text-pink border border-pink border-opacity-25' },
        fine: { name: '{{ __('غرامات ومخالفات') }}', icon: 'fa-exclamation-triangle', textClass: 'text-danger', badgeClass: 'bg-warning-subtle text-dark border border-warning' },
        general: { name: '{{ __('خدمات عامة') }}', icon: 'fa-tag', textClass: 'text-secondary', badgeClass: 'bg-light text-secondary border' },
    };

    let currentExtraCategory = 'all';
    const serviceNameInput = document.getElementById('service_name_input');
    const servicePriceInput = document.getElementById('service_price_input');
    const serviceIdHidden = document.getElementById('service_id_hidden');
    const serviceCategoryHidden = document.getElementById('service_category_hidden');
    const extraDropdown = document.getElementById('extra_services_dropdown');
    const clearExtraBtn = document.getElementById('btn-clear-extra-service');
    const selectedExtraCard = document.getElementById('selected_extra_service_card');
    const selectedExtraNameText = document.getElementById('selected_extra_name_text');
    const selectedExtraCatBadge = document.getElementById('selected_extra_cat_badge');
    const selectedExtraPriceText = document.getElementById('selected_extra_price_text');
    const btnChangeExtra = document.getElementById('btn_change_extra_service');
    const extraWrapper = document.querySelector('.extra-service-autocomplete-wrapper');

    function escapeExtraHtml(text) {
        if (!text) return '';
        return text.toString()
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function renderExtraServicesDropdown(query = '') {
        if (!extraDropdown) return;
        const q = (query || '').trim().toLowerCase();

        // تصفية حسب الفئة المختارة وحسب نص البحث
        let matches = extraServicesCatalog.filter(item => {
            const matchesCat = (currentExtraCategory === 'all') || (item.category === currentExtraCategory);
            if (!matchesCat) return false;
            if (!q) return true;
            const name = (item.name || '').toLowerCase();
            const catName = (extraCategoryMap[item.category]?.name || '').toLowerCase();
            return name.includes(q) || catName.includes(q);
        });

        let html = '';
        const catTitle = currentExtraCategory === 'all' ? '{{ __('دليل جميع الخدمات') }}' : (extraCategoryMap[currentExtraCategory]?.name || '{{ __('دليل الخدمات') }}');
        
        // ترويسة القائمة المنسدلة مطابقة لـ icd10-dropdown-header
        html += `
            <div class="icd10-dropdown-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-concierge-bell me-1 text-primary"></i> <strong>${escapeExtraHtml(catTitle)}</strong> (${matches.length})</span>
                <small class="text-muted">{{ __('انقر للاختيار المباشر') }}</small>
            </div>
        `;

        if (matches.length > 0) {
            matches.forEach((item, index) => {
                const catMeta = extraCategoryMap[item.category] || extraCategoryMap.general;
                html += `
                    <div class="icd10-item extra-service-item d-flex align-items-center justify-content-between" 
                         data-id="${item.id}" 
                         data-name="${escapeExtraHtml(item.name)}" 
                         data-price="${item.price}" 
                         data-formatted-price="${item.formatted_price}"
                         data-category="${item.category}">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge ${catMeta.badgeClass} icd10-category-badge">
                                <i class="fas ${catMeta.icon} me-1"></i>${catMeta.name}
                            </span>
                            <div class="icd10-title-ar">${escapeExtraHtml(item.name)}</div>
                        </div>
                        <span class="icd10-code-badge">
                            ${item.formatted_price} {{ __('د.ع') }}
                        </span>
                    </div>
                `;
            });
        } else {
            html += `
                <div class="icd10-empty-hint">
                    <div class="mb-1 text-muted"><i class="fas fa-search me-1"></i> {{ __('لا توجد خدمات مطابقة لـ') }} "<strong>${escapeExtraHtml(query)}</strong>"</div>
                    <small class="text-secondary">{{ __('يمكنك إضافتها مباشرة كخدمة جديدة بالزر أدناه') }}</small>
                </div>
            `;
        }

        // خيار إضافة خدمة مخصصة جديدة وحفظها تلقائياً بالدليل (Custom Option مثل ICD-10)
        if (q.length > 0) {
            const activeCatName = currentExtraCategory !== 'all' ? (extraCategoryMap[currentExtraCategory]?.name || '{{ __('عام') }}') : '{{ __('عام') }}';
            html += `
                <div class="icd10-item icd10-custom-option extra-service-item extra-service-custom-option d-flex align-items-center justify-content-between" 
                     data-custom="1" 
                     data-name="${escapeExtraHtml(query)}">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fas fa-plus-circle text-primary fs-5"></i>
                        <div>
                            <span class="d-block fw-bold text-dark">{{ __('إضافة كخدمة جديدة:') }} <strong>"${escapeExtraHtml(query)}"</strong></span>
                            <small class="text-muted" style="font-size: 11px;">✨ {{ __('سيتم حفظها في دليل الخدمات') }} (${escapeExtraHtml(activeCatName)}) {{ __('لتظهر تلقائياً بالمرات القادمة') }}</small>
                        </div>
                    </div>
                    <span class="badge bg-primary text-white font-monospace px-2.5 py-1" style="font-size: 11px;">{{ __('حفظ واعتماد') }}</span>
                </div>
            `;
        }

        extraDropdown.innerHTML = html;
        extraDropdown.classList.remove('d-none');
    }

    function selectExtraServiceItem(id, name, price, formattedPrice, category) {
        if (serviceNameInput) serviceNameInput.value = name;
        if (serviceIdHidden) serviceIdHidden.value = id || '';
        if (serviceCategoryHidden) serviceCategoryHidden.value = category || 'general';
        if (servicePriceInput) {
            servicePriceInput.value = price;
            servicePriceInput.classList.remove('price-flash-highlight');
            void servicePriceInput.offsetWidth; // trigger reflow
            servicePriceInput.classList.add('price-flash-highlight');
        }

        if (clearExtraBtn) clearExtraBtn.classList.remove('d-none');
        if (extraDropdown) extraDropdown.classList.add('d-none');

        if (selectedExtraCard && id) {
            const catMeta = extraCategoryMap[category] || extraCategoryMap.general;
            if (selectedExtraNameText) selectedExtraNameText.textContent = name;
            if (selectedExtraCatBadge) {
                selectedExtraCatBadge.textContent = catMeta.name;
                selectedExtraCatBadge.className = 'badge font-monospace px-2.5 py-1 ' + catMeta.badgeClass;
            }
            if (selectedExtraPriceText) selectedExtraPriceText.textContent = (formattedPrice || price) + '{{ __(' د.ع') }}';
            selectedExtraCard.classList.remove('d-none');
        }
    }

    // أزرار شرائح الفلترة السريعة
    document.querySelectorAll('.extra-cat-filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.extra-cat-filter-btn').forEach(b => {
                b.classList.remove('btn-warning', 'active', 'fw-bold');
                b.classList.add('btn-outline-secondary');
            });
            this.classList.remove('btn-outline-secondary');
            this.classList.add('btn-warning', 'active', 'fw-bold');

            currentExtraCategory = this.dataset.category || 'all';
            if (serviceCategoryHidden) {
                serviceCategoryHidden.value = (currentExtraCategory !== 'all') ? currentExtraCategory : 'general';
            }
            if (serviceNameInput) {
                renderExtraServicesDropdown(serviceNameInput.value.trim());
                serviceNameInput.focus();
            }
        });
    });

    if (serviceNameInput && extraDropdown) {
        // 1. فتح القائمة عند التركيز أو النقر
        serviceNameInput.addEventListener('focus', function() {
            renderExtraServicesDropdown(this.value.trim());
        });

        serviceNameInput.addEventListener('click', function() {
            renderExtraServicesDropdown(this.value.trim());
        });

        // 2. تصفية القائمة عند الكتابة
        serviceNameInput.addEventListener('input', function() {
            const val = this.value.trim();
            if (val.length > 0) {
                if (clearExtraBtn) clearExtraBtn.classList.remove('d-none');
                
                // فحص إذا كان المستخدم قد اختار خدمة تطابق تماماً اسماً في الكتالوج
                const exactMatch = extraServicesCatalog.find(item => item.name.toLowerCase() === val.toLowerCase());
                if (exactMatch) {
                    selectExtraServiceItem(
                        exactMatch.id,
                        exactMatch.name,
                        exactMatch.price,
                        exactMatch.formatted_price,
                        exactMatch.category
                    );
                    return;
                }
            } else {
                if (clearExtraBtn) clearExtraBtn.classList.add('d-none');
                if (serviceIdHidden) serviceIdHidden.value = '';
                if (selectedExtraCard) selectedExtraCard.classList.add('d-none');
            }
            renderExtraServicesDropdown(val);
        });

        // 3. النقر على عنصر من القائمة المنسدلة
        extraDropdown.addEventListener('click', function(e) {
            const item = e.target.closest('.extra-service-item');
            if (!item) return;

            if (item.dataset.custom === '1') {
                const customName = item.dataset.name;
                if (serviceNameInput) serviceNameInput.value = customName;
                if (serviceIdHidden) serviceIdHidden.value = '';
                if (clearExtraBtn) clearExtraBtn.classList.remove('d-none');
                if (extraDropdown) extraDropdown.classList.add('d-none');
                if (selectedExtraCard) selectedExtraCard.classList.add('d-none');
                if (servicePriceInput) {
                    servicePriceInput.focus();
                    servicePriceInput.select();
                }
                return;
            }

            selectExtraServiceItem(
                item.dataset.id,
                item.dataset.name,
                parseFloat(item.dataset.price) || 0,
                item.dataset.formattedPrice,
                item.dataset.category
            );
        });

        // 4. زر المسح (X)
        if (clearExtraBtn) {
            clearExtraBtn.addEventListener('click', function() {
                serviceNameInput.value = '';
                if (serviceIdHidden) serviceIdHidden.value = '';
                if (servicePriceInput) servicePriceInput.value = '';
                clearExtraBtn.classList.add('d-none');
                if (selectedExtraCard) selectedExtraCard.classList.add('d-none');
                serviceNameInput.focus();
                renderExtraServicesDropdown('');
            });
        }

        // 5. زر تغيير الخدمة من بطاقة التأكيد
        if (btnChangeExtra) {
            btnChangeExtra.addEventListener('click', function(e) {
                e.preventDefault();
                serviceNameInput.value = '';
                if (serviceIdHidden) serviceIdHidden.value = '';
                if (selectedExtraCard) selectedExtraCard.classList.add('d-none');
                serviceNameInput.focus();
                renderExtraServicesDropdown('');
            });
        }

        // 6. إغلاق القائمة عند النقر في الخارج
        document.addEventListener('click', function(e) {
            if (extraWrapper && !extraWrapper.contains(e.target) && !e.target.closest('.extra-cat-filter-btn')) {
                extraDropdown.classList.add('d-none');
            }
        });

        // 7. دعم أزرار لوحة المفاتيح (Escape)
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !extraDropdown.classList.contains('d-none')) {
                extraDropdown.classList.add('d-none');
            }
        });
    }

    // تأكيد وحذف العناصر المعلقة (تحاليل، أشعة، خدمات إضافية، استشارات)
    document.querySelectorAll('.delete-surgery-item-btn, .delete-extra-service-btn, .delete-consultation-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const url = this.getAttribute('data-url');
            const name = this.getAttribute('data-name');
            const row = this.closest('tr');

            const doDelete = function() {
                fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        if (row) {
                            row.style.transition = 'all 0.3s ease';
                            row.style.opacity = '0';
                            setTimeout(() => {
                                row.remove();
                                calculateSelectedAmount();
                            }, 300);
                        }
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'success',
                                title: '{{ __('تم الحذف') }}',
                                text: data.message,
                                timer: 1800,
                                showConfirmButton: false
                            });
                        }
                    } else {
                        if (typeof Swal !== 'undefined') {
                            Swal.fire('{{ __('خطأ') }}', data.message || '{{ __('تعذر الحذف') }}', 'error');
                        } else {
                            alert(data.message || '{{ __('تعذر الحذف') }}');
                        }
                    }
                })
                .catch(() => {
                    // Fallback form submit
                    const delForm = document.createElement('form');
                    delForm.method = 'POST';
                    delForm.action = url;
                    const csrf = document.createElement('input');
                    csrf.type = 'hidden';
                    csrf.name = '_token';
                    csrf.value = '{{ csrf_token() }}';
                    const method = document.createElement('input');
                    method.type = 'hidden';
                    method.name = '_method';
                    method.value = 'DELETE';
                    delForm.appendChild(csrf);
                    delForm.appendChild(method);
                    document.body.appendChild(delForm);
                    delForm.submit();
                });
            };

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: '{{ __('تأكيد الحذف') }}',
                    html: '{{ __('هل أنت متأكد من حذف <strong>') }}' + name + '{{ __('</strong> من العملية؟') }}',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#ef4444',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: '{{ __('نعم، احذف') }}',
                    cancelButtonText: '{{ __('إلغاء') }}'
                }).then((result) => {
                    if (result.isConfirmed) {
                        doDelete();
                    }
                });
            } else if (confirm('{{ __('هل أنت متأكد من حذف "') }}' + name + '{{ __('" من العملية؟') }}')) {
                doDelete();
            }
        });
    });

    // مستمعي أحداث تغيير الراديو للغرفة (مشمول / منفصل)
    document.querySelectorAll('.room-inclusion-radio').forEach(function(radio) {
        radio.addEventListener('change', function() {
            const hiddenSwitch = document.getElementById('pkg_incl_room');
            if (hiddenSwitch) {
                hiddenSwitch.checked = (this.value === '1');
            }
            calculateSelectedAmount();
        });
    });

    // مستمعي أحداث اختيار نمط الدفع الكلي (دفع كامل / دفع جزئي)
    document.querySelectorAll('.global-payment-mode').forEach(function(radio) {
        radio.addEventListener('change', calculateSelectedAmount);
    });
    const customPaidAmountInput = document.getElementById('custom_paid_amount');
    if (customPaidAmountInput) {
        customPaidAmountInput.addEventListener('input', calculateSelectedAmount);
        customPaidAmountInput.addEventListener('change', calculateSelectedAmount);
    }

    // إضافة مستمعي الأحداث لجميع checkboxes العناصر
    document.querySelectorAll('.payment-item').forEach(function(item) {
        item.addEventListener('change', calculateSelectedAmount);
    });

    if (cashAmountInput) {
        cashAmountInput.addEventListener('input', function() { syncSplitAmounts('cash'); });
        cashAmountInput.addEventListener('change', function() { syncSplitAmounts('cash'); });
    }
    if (cardAmountInput) {
        cardAmountInput.addEventListener('input', function() { syncSplitAmounts('card'); });
        cardAmountInput.addEventListener('change', function() { syncSplitAmounts('card'); });
    }
    if (splitEqualBtn) {
        splitEqualBtn.addEventListener('click', function() {
            const inputAmount = document.getElementById('amountInput');
            const currentTarget = parseFloat(inputAmount ? inputAmount.value : 0) || 0;
            const half = Math.floor(currentTarget / 2);
            const remaining = currentTarget - half;
            if (cashAmountInput) cashAmountInput.value = half;
            if (cardAmountInput) cardAmountInput.value = remaining;
            updateSplitUI();
        });
    }

    paymentMethodRadios.forEach(radio => {
        radio.addEventListener('change', updateSplitUI);
        radio.addEventListener('click', updateSplitUI);
    });

    const paymentForm = document.getElementById('paymentForm');
    const submitBtnEl = document.getElementById('submitBtn');

    function validateAndProcessPayment(e) {
        const countSpan = document.getElementById('selectedItemsCount');
        const count = parseInt(countSpan ? countSpan.textContent : '0') || 0;

        if (count === 0) {
            if (e) e.preventDefault();
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: '{{ __('تنبيه') }}',
                    text: '{{ __('يرجى تحديد عنصر واحد على الأقل للدفع قبل التأكيد.') }}',
                    confirmButtonText: '{{ __('حسناً') }}'
                });
            } else {
                alert('{{ __('يرجى تحديد عنصر واحد على الأقل للدفع قبل التأكيد.') }}');
            }
            return false;
        }

        if (typeof isSplitActive === 'function' && isSplitActive()) {
            const inputAmount = document.getElementById('amountInput');
            const currentTarget = parseFloat(inputAmount ? inputAmount.value : 0) || 0;
            const cashVal = parseFloat(cashAmountInput ? cashAmountInput.value : 0) || 0;
            const cardVal = parseFloat(cardAmountInput ? cardAmountInput.value : 0) || 0;
            const totalSplit = Math.round(cashVal + cardVal);
            const targetRounded = Math.round(currentTarget);

            if (totalSplit !== targetRounded) {
                if (e) e.preventDefault();
                alert('{{ __('تنبيه: مجموع مبالغ الدفع المركب (كاش: ') }}' + numberFormat(cashVal) + '{{ __(' + بطاقة: ') }}' + numberFormat(cardVal) + ' = ' + numberFormat(totalSplit) + '{{ __(' د.ع) لا يتطابق مع المبلغ المطلوب قبضه (') }}' + numberFormat(targetRounded) + '{{ __(' د.ع). يرجى ضبط المبالغ قبل التأكيد.') }}');
                return false;
            }
        }

        const payModePartialRadio = document.getElementById('pay_mode_partial');
        const customPaidInput = document.getElementById('custom_paid_amount');
        if (customPaidInput && payModePartialRadio && !payModePartialRadio.checked) {
            customPaidInput.disabled = true;
        } else if (customPaidInput) {
            customPaidInput.disabled = false;
        }

        if (submitBtnEl) {
            submitBtnEl.classList.add('disabled');
            submitBtnEl.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> ' + '{{ __('جاري تأكيد الدفع...') }}';
        }

        return true;
    }

    if (paymentForm) {
        paymentForm.addEventListener('submit', function(e) {
            if (!validateAndProcessPayment(e)) {
                e.preventDefault();
                return false;
            }
        });
    }

    if (submitBtnEl && paymentForm) {
        submitBtnEl.addEventListener('click', function(e) {
            e.preventDefault();
            if (validateAndProcessPayment(e)) {
                paymentForm.submit();
            }
        });
    }

    // حساب أولي
    if (typeof calculateSelectedAmount === 'function') {
        calculateSelectedAmount();
    }
});

function submitSingleSurgeryLabRefund(actionUrl, testName) {
    if (!confirm(@json(__('تأكيد استرجاع مبلغ تحليل')) + ' (' + testName + ') ' + @json(__('وتخفيض حصة الضمان إن وجدت؟')))) {
        return;
    }
    const form = document.getElementById('singleSurgeryLabRefundForm');
    form.action = actionUrl;
    form.submit();
}
</script>
<form id="singleSurgeryLabRefundForm" method="POST" class="d-none">
    @csrf
    <input type="hidden" name="payment_method" value="cash">
</form>
@endsection
