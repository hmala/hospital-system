@extends('layouts.app')

@section('content')
@php
    $hasMultipleItems = isset($itemizedBreakdown) && count($itemizedBreakdown) > 1;
@endphp

<style>
    .void-page {
        width: 100%;
        margin: 0 auto;
        direction: rtl;
    }
    .void-topbar {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 8px 14px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 10px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .void-topbar-icon {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        background: #fef2f2;
        color: #dc2626;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9rem;
        flex-shrink: 0;
    }
    .void-panel {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 14px 16px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .void-section-title {
        font-size: 0.85rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .void-options-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 8px;
        margin-bottom: 12px;
    }
    .void-option-tile {
        position: relative;
        display: flex;
        align-items: flex-start;
        gap: 8px;
        padding: 10px;
        border: 1.5px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
        cursor: pointer;
        transition: all 0.16s ease;
        margin: 0;
    }
    .void-option-tile:hover {
        border-color: #cbd5e1;
        background: #f8fafc;
    }
    .void-option-tile input[type="radio"] {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .void-option-icon {
        width: 28px;
        height: 28px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        font-size: 0.82rem;
    }
    .void-option-title {
        font-size: 0.8rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 2px;
    }
    .void-option-desc {
        font-size: 0.7rem;
        color: #64748b;
        line-height: 1.3;
        margin: 0;
    }
    .void-option-tile.is-active-purple {
        border-color: #7c3aed;
        background: #f5f3ff;
        box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.1);
    }
    .void-option-tile.is-active-blue {
        border-color: #2563eb;
        background: #eff6ff;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
    }
    .void-option-tile.is-active-green {
        border-color: #059669;
        background: #ecfdf5;
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.1);
    }
    .void-option-tile.is-active-red {
        border-color: #dc2626;
        background: #fef2f2;
        box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1);
    }
    .void-detail-box {
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        border-radius: 12px;
        padding: 16px;
        margin-bottom: 18px;
    }
    .void-summary-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 18px;
        position: sticky;
        top: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .void-summary-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 8px 0;
        border-bottom: 1px dashed #e2e8f0;
        font-size: 0.85rem;
    }
    .void-summary-row:last-child {
        border-bottom: none;
    }
    .void-reason-chip {
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #334155;
        border-radius: 999px;
        padding: 4px 12px;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .void-reason-chip:hover {
        background: #e2e8f0;
        color: #0f172a;
    }
    .void-icd-dropdown {
        position: absolute;
        top: 100%;
        right: 0;
        left: 0;
        z-index: 1060;
        max-height: 230px;
        overflow-y: auto;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        margin-top: 4px;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.14);
    }
    .void-icd-item {
        padding: 7px 11px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 0.82rem;
    }
    .void-icd-item:hover {
        background: #fef3c7;
    }
</style>

<div class="container-fluid py-2 px-3 void-page">
    <!-- الشريط العلوي -->
    <div class="void-topbar">
        <div class="d-flex align-items-center gap-3">
            <span class="void-topbar-icon">
                <i class="fas fa-file-invoice-dollar"></i>
            </span>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h5 class="fw-bold mb-0 text-dark">{{ __('إدارة وتسوية الوصل المالي') }}</h5>
                    <span class="badge bg-light text-dark border font-monospace">{{ $payment->receipt_number }}</span>
                </div>
                <small class="text-muted">{{ __('إصدار خصم بعد الدفع، استرجاع بنود، أو إبطال الوصل للتصحيح') }}</small>
            </div>
        </div>
        <a href="{{ route('cashier.surgeries.index', ['tab' => 'paid']) }}" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
            <i class="fas fa-arrow-right me-1"></i> {{ __('رجوع لأرشيف المقبوضات') }}
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger rounded-3 border-0 shadow-sm mb-3">
            <ul class="mb-0 small">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('cashier.payments.void', $payment->id) }}" method="POST" id="voidPaymentForm">
        @csrf
        <input type="hidden" name="refund_amount" id="hidden_refund_amount" value="0">

        <div class="row g-3 align-items-start">
            <!-- العمود الأيمن: نموذج الإجراء -->
            <div class="col-lg-8">
                <div class="void-panel">
                    <div class="void-section-title">
                        <span class="badge bg-primary rounded-circle" style="width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center;">1</span>
                        <span>{{ __('اختر نوع الإجراء المطلوب') }}</span>
                    </div>

                    <div class="void-options-grid">
                        <!-- 1. خصم بأمر الطبيب -->
                        <label class="void-option-tile is-active-purple" id="card_discount_refund">
                            <input type="radio" name="void_type" value="discount_refund" checked onchange="highlightOption('discount_refund')">
                            <span class="void-option-icon" style="background: #ede9fe; color: #7c3aed;">
                                <i class="fas fa-percent"></i>
                            </span>
                            <div>
                                <div class="void-option-title">{{ __('خصم بأمر الطبيب / مبلغ مخصص') }}</div>
                                <p class="void-option-desc">{{ __('يبقى الوصل الأصلي سليماً ويصدر سند استرجاع سالب بالمبلغ المخصوم فقط.') }}</p>
                            </div>
                        </label>

                        @if($hasMultipleItems)
                        <!-- 2. استرجاع بنود محددة -->
                        <label class="void-option-tile" id="card_partial_refund">
                            <input type="radio" name="void_type" value="partial_refund" onchange="highlightOption('partial_refund')">
                            <span class="void-option-icon" style="background: #dbeafe; color: #2563eb;">
                                <i class="fas fa-list-check"></i>
                            </span>
                            <div>
                                <div class="void-option-title">{{ __('استرجاع بنود محددة') }}</div>
                                <p class="void-option-desc">{{ __('اختيار خدمات غير منفذة للاسترجاع مع استبقاء المنفذة.') }}</p>
                            </div>
                        </label>
                        @endif

                        <!-- 3. إلغاء واسترداد كامل -->
                        <label class="void-option-tile" id="card_refund">
                            <input type="radio" name="void_type" value="refund" onchange="highlightOption('refund')">
                            <span class="void-option-icon" style="background: #fee2e2; color: #dc2626;">
                                <i class="fas fa-hand-holding-usd"></i>
                            </span>
                            <div>
                                <div class="void-option-title">{{ __('إلغاء واسترداد كامل') }}</div>
                                <p class="void-option-desc">{{ __('استرجاع كامل المبلغ للمريض وإلغاء الطلب أو العملية نهائياً.') }}</p>
                            </div>
                        </label>

                        @if($payment->surgery_id)
                        <!-- 5. إضافة خدمة جديدة للعملية -->
                        <label class="void-option-tile" id="card_add_service">
                            <input type="radio" name="void_type" value="add_service" onchange="highlightOption('add_service')">
                            <span class="void-option-icon" style="background: #fef3c7; color: #d97706;">
                                <i class="fas fa-plus-circle"></i>
                            </span>
                            <div>
                                <div class="void-option-title">{{ __('إضافة خدمة جديدة للعملية') }}</div>
                                <p class="void-option-desc">{{ __('إضافة خدمة (مشمولة بالباقة أو مدفوعة بوصل مستقل) مع بقاء الوصل الأصلي سليماً.') }}</p>
                            </div>
                        </label>
                        @endif
                    </div>

                    <!-- تفاصيل خصم الطبيب -->
                    <div id="discountRefundSection" class="void-detail-box" style="border-color: #ddd6fe; background: #faf5ff;">
                        <div class="void-section-title mb-3" style="color: #5b21b6;">
                            <i class="fas fa-percent"></i>
                            <span>{{ __('تفاصيل الخصم / الاسترجاع المخصص') }}</span>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label for="custom_discount_amount" class="form-label fw-bold small">{{ __('مبلغ الخصم (د.ع)') }} <span class="text-danger">*</span></label>
                                <input type="number" step="1000" min="1000" max="{{ (float) $totalPatientSum }}" id="custom_discount_amount" class="form-control fw-bold text-danger" placeholder="مثلاً: 1000000" oninput="syncDiscountAmount()">
                                <small class="text-muted">{{ __('الحد الأقصى:') }} {{ number_format($totalPatientSum, 0) }} {{ __('د.ع') }}</small>
                            </div>
                            <div class="col-md-4">
                                <label for="discount_doctor_name" class="form-label fw-bold small">{{ __('الطبيب / الموافق') }} <span class="text-danger">*</span></label>
                                <input type="text" name="discount_doctor_name" id="discount_doctor_name" class="form-control" value="{{ old('discount_doctor_name') }}" placeholder="{{ __('اسم الطبيب أو المدير...') }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold small d-block">{{ __('طريقة الصرف') }}</label>
                                <div class="d-flex gap-3 pt-1">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="refund_payment_method" id="disc_method_cash" value="cash" checked>
                                        <label class="form-check-label small fw-bold" for="disc_method_cash">{{ __('كاش') }}</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="refund_payment_method" id="disc_method_card" value="card">
                                        <label class="form-check-label small fw-bold" for="disc_method_card">{{ __('بطاقة') }}</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($hasMultipleItems)
                    <!-- تفاصيل استرجاع بنود محددة -->
                    <div id="itemizedBreakdownSection" class="void-detail-box" style="display: none; border-color: #bfdbfe; background: #f8fafc;">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <div class="void-section-title mb-0 text-primary">
                                <i class="fas fa-list-check"></i>
                                <span>{{ __('حدد البنود المسترجعة للمريض') }}</span>
                            </div>
                            <div class="d-flex gap-1">
                                <button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2 py-1" style="font-size: 0.75rem;" onclick="selectSurgeryOnly()">{{ __('رسوم العملية فقط') }}</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-1" style="font-size: 0.75rem;" onclick="selectAllRefund()">{{ __('الكل') }}</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-1" style="font-size: 0.75rem;" onclick="deselectAllRefund()">{{ __('إلغاء الكل') }}</button>
                            </div>
                        </div>

                        <div class="table-responsive bg-white rounded-3 border mb-3">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead class="table-light small">
                                    <tr>
                                        <th style="width: 50px;" class="text-center">{{ __('إرجاع') }}</th>
                                        <th>{{ __('البند') }}</th>
                                        <th class="text-end">{{ __('المبلغ') }}</th>
                                        <th class="text-center">{{ __('الحالة') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($itemizedBreakdown as $item)
                                        @php $isRefund = $item['default_refund']; @endphp
                                        <tr id="row_{{ $item['id'] }}">
                                            <td class="text-center">
                                                <input type="checkbox"
                                                       name="refund_item_checkbox[]"
                                                       value="{{ $item['id'] }}"
                                                       id="chk_{{ $item['id'] }}"
                                                       class="form-check-input item-refund-chk"
                                                       data-price="{{ $item['price'] }}"
                                                       data-name="{{ $item['name'] }}"
                                                       data-type="{{ $item['category'] }}"
                                                       {{ $isRefund ? 'checked' : '' }}
                                                       onchange="recalculateSettlement()">
                                            </td>
                                            <td>
                                                <div class="fw-semibold small text-dark">{{ $item['name'] }}</div>
                                                <small class="text-muted">{{ $item['category_name'] }}</small>
                                            </td>
                                            <td class="text-end fw-bold small">{{ number_format($item['price'], 0) }} {{ __('د.ع') }}</td>
                                            <td class="text-center">
                                                <span id="badge_{{ $item['id'] }}" class="badge {{ $isRefund ? 'bg-danger' : 'bg-success' }} rounded-pill">
                                                    {{ $isRefund ? __('يُسترجع') : __('منفذ') }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="row g-2 align-items-center">
                            <div class="col-md-4">
                                <div class="bg-white border rounded-3 p-2 text-center">
                                    <small class="text-muted d-block">{{ __('المستبقى') }}</small>
                                    <strong class="text-success" id="retainedTotalDisplay">0 {{ __('د.ع') }}</strong>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="bg-white border border-danger rounded-3 p-2 text-center">
                                    <small class="text-danger d-block">{{ __('المسترجع') }}</small>
                                    <strong class="text-danger" id="refundTotalDisplay">0 {{ __('د.ع') }}</strong>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="bg-white border rounded-3 p-2 d-flex justify-content-around">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="radio" name="refund_payment_method" id="refund_method_cash" value="cash" checked>
                                        <label class="form-check-label small fw-bold" for="refund_method_cash">{{ __('كاش') }}</label>
                                    </div>
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="radio" name="refund_payment_method" id="refund_method_card" value="card">
                                        <label class="form-check-label small fw-bold" for="refund_method_card">{{ __('بطاقة') }}</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div id="hidden_items_container"></div>
                    </div>
                    @endif

                    @if($payment->surgery_id)
                    <!-- تفاصيل إضافة خدمة جديدة للعملية (بنفس تصميم ICD-10) -->
                    <div id="addServiceSection" class="void-detail-box" style="display: none; border-color: #fde68a; background: #fffbeb; padding: 12px;">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div class="void-section-title mb-0" style="color: #b45309;">
                                <i class="fas fa-plus-circle"></i>
                                <span>{{ __('إضافة خدمة إضافية للعملية #:id', ['id' => $payment->surgery_id]) }}</span>
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-xs btn-warning fw-bold rounded-pill px-2 py-0 void-svc-cat-btn active" data-cat="all" style="font-size: 0.72rem;">{{ __('الكل') }}</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0 void-svc-cat-btn" data-cat="medical" style="font-size: 0.72rem;">{{ __('سريرية') }}</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0 void-svc-cat-btn" data-cat="accommodation" style="font-size: 0.72rem;">{{ __('فندقية') }}</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0 void-svc-cat-btn" data-cat="administrative" style="font-size: 0.72rem;">{{ __('إدارية') }}</button>
                            </div>
                        </div>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label fw-bold small mb-1">{{ __('ابحث أو اختر الخدمة') }} <span class="text-danger">*</span></label>
                                <div class="position-relative">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-warning text-dark border-warning"><i class="fas fa-search"></i></span>
                                        <input type="text" name="service_name" id="void_service_name" class="form-control form-control-sm fw-bold border-warning" placeholder="{{ __('انقر أو اكتب للبحث عن الخدمة...') }}" autocomplete="off">
                                        <button type="button" class="btn btn-outline-secondary d-none" id="void_clear_service_btn"><i class="fas fa-times"></i></button>
                                    </div>
                                    <input type="hidden" name="service_id" id="void_service_id">
                                    <div id="void_service_dropdown" class="void-icd-dropdown d-none"></div>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label fw-bold small mb-1">{{ __('السعر (د.ع)') }}</label>
                                <input type="number" step="500" min="0" name="service_price" id="void_service_price" class="form-control form-control-sm fw-bold text-success" placeholder="0" oninput="updateAddServiceBtn()">
                            </div>
                            <div class="col-md-1">
                                <label class="form-label fw-bold small mb-1">{{ __('العدد') }}</label>
                                <input type="number" min="1" value="1" name="service_quantity" id="void_service_qty" class="form-control form-control-sm" oninput="updateAddServiceBtn()">
                            </div>
                            <div class="col-md-2">
                                <div class="form-check pt-1">
                                    <input class="form-check-input" type="checkbox" name="service_is_package" value="1" id="void_service_is_package" onchange="toggleAddServicePackage()">
                                    <label class="form-check-label small fw-bold text-primary" for="void_service_is_package">{{ __('مشمولة (0)') }}</label>
                                </div>
                            </div>
                            <div class="col-md-2" id="void_add_service_method_wrap">
                                <div class="d-flex gap-2 pt-1">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="radio" name="refund_payment_method" id="add_svc_cash" value="cash" checked>
                                        <label class="form-check-label small fw-bold" for="add_svc_cash">{{ __('كاش') }}</label>
                                    </div>
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="radio" name="refund_payment_method" id="add_svc_card" value="card">
                                        <label class="form-check-label small fw-bold" for="add_svc_card">{{ __('بطاقة') }}</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif

                    <!-- سبب الإجراء -->
                    <div class="mb-3">
                        <div class="void-section-title">
                            <span class="badge bg-primary rounded-circle" style="width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center;">2</span>
                            <span>{{ __('السبب والتوثيق الرقابي (إلزامي)') }}</span>
                        </div>
                        <div class="d-flex flex-wrap gap-1 mb-2">
                            <button type="button" class="void-reason-chip" onclick="applyReason('{{ __('خصم بأمر الطبيب المعالج بعد التسديد') }}')">{{ __('خصم بأمر الطبيب') }}</button>
                            <button type="button" class="void-reason-chip" onclick="applyReason('{{ __('خطأ في تحديد فئة الضمان الصحي أو نسبة التحمل') }}')">{{ __('خطأ نسبة الضمان') }}</button>
                            <button type="button" class="void-reason-chip" onclick="applyReason('{{ __('تكرار طلب الفحص أو الخدمة بالخطأ') }}')">{{ __('تكرار بالخطأ') }}</button>
                            <button type="button" class="void-reason-chip" onclick="applyReason('{{ __('رغبة المريض في إلغاء الخدمة واسترداد المبلغ') }}')">{{ __('إلغاء بطلب المريض') }}</button>
                            <button type="button" class="void-reason-chip" onclick="applyReason('{{ __('خطأ إداري') }}')">{{ __('خطأ إداري') }}</button>
                            <button type="button" class="void-reason-chip" onclick="applyReason('{{ __('خطأ في حجز العملية أو البيانات') }}')">{{ __('خطأ في الحجز') }}</button>
                        </div>
                        <textarea name="void_reason" id="void_reason" class="form-control form-control-sm" rows="1" required minlength="5" placeholder="{{ __('اكتب سبب الإجراء بالتفصيل...') }}">{{ old('void_reason') }}</textarea>
                    </div>

                    <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                        <small class="text-muted">
                            <i class="fas fa-user-shield text-warning me-1"></i>
                            {{ __('مسجل باسم:') }} <strong>{{ auth()->user()->name }}</strong>
                        </small>
                        <button type="submit" class="btn text-white fw-bold px-4 py-2 rounded-pill shadow-sm" id="submitVoidBtn" style="background-color: #7c3aed;">
                            <i class="fas fa-check-circle me-1"></i> {{ __('تأكيد وتنفيذ الإجراء') }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- العمود الأيسر: بطاقة ملخص الوصل -->
            <div class="col-lg-4">
                <div class="void-summary-card">
                    <div class="void-section-title mb-2">
                        <i class="fas fa-receipt text-primary"></i>
                        <span>{{ __('ملخص الوصل الأصلي') }}</span>
                    </div>

                    <div class="void-summary-row">
                        <span class="text-muted">{{ __('رقم الإيصال') }}</span>
                        <strong class="font-monospace text-dark">{{ $payment->receipt_number }}</strong>
                    </div>
                    <div class="void-summary-row">
                        <span class="text-muted">{{ __('المريض') }}</span>
                        <strong class="text-primary text-truncate" style="max-width: 190px;">{{ $pname }}</strong>
                    </div>
                    <div class="void-summary-row">
                        <span class="text-muted">{{ __('تاريخ القبض') }}</span>
                        <span class="font-monospace small" dir="ltr">{{ $payment->paid_at?->format('Y-m-d H:i') }}</span>
                    </div>
                    <div class="void-summary-row">
                        <span class="text-muted">{{ __('الكاشير') }}</span>
                        <span>{{ $payment->cashier?->name ?? __('غير محدد') }}</span>
                    </div>
                    <div class="void-summary-row">
                        <span class="text-muted">{{ __('التغطية') }}</span>
                        <span>
                            @if($payment->insurance_type && $payment->insurance_type !== 'none')
                                <span class="badge bg-info-subtle text-info border">{{ __('ضمان') }} ({{ (float)$payment->copay_percentage }}%)</span>
                            @else
                                <span class="badge bg-light text-secondary border">{{ __('نقدي / بطاقة') }}</span>
                            @endif
                        </span>
                    </div>
                    <div class="void-summary-row">
                        <span class="text-muted">{{ __('المبلغ المقبوض') }}</span>
                        <strong class="text-success fs-5">{{ number_format($totalPatientSum) }} <small class="fs-6 fw-normal">{{ __('د.ع') }}</small></strong>
                    </div>
                    @if($payment->insurance_type && $payment->insurance_type !== 'none')
                    <div class="void-summary-row">
                        <span class="text-muted">{{ __('مطالبة الضمان') }}</span>
                        <strong class="text-primary">{{ number_format($payment->insurance_share ?? 0) }} {{ __('د.ع') }}</strong>
                    </div>
                    @endif

                    <div class="mt-3 p-2 rounded-3 small" id="impactHintBox" style="background: #f5f3ff; color: #5b21b6; border: 1px solid #ddd6fe;">
                        <i class="fas fa-info-circle me-1"></i>
                        <span id="impactHintText">{{ __('سيبقى الوصل الأصلي سليماً ومسجلاً بتاريخه، ويصدر سند خصم سالب مستقل.') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
    function applyReason(text) {
        const textarea = document.getElementById('void_reason');
        textarea.value = text;
        textarea.focus();
    }

    function syncDiscountAmount() {
        const input = document.getElementById('custom_discount_amount');
        const hiddenAmount = document.getElementById('hidden_refund_amount');
        const submitBtn = document.getElementById('submitVoidBtn');
        const val = parseFloat(input?.value) || 0;
        const currentVoidType = document.querySelector('input[name="void_type"]:checked')?.value;

        if (currentVoidType === 'discount_refund') {
            if (hiddenAmount) hiddenAmount.value = val;
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-percent me-1"></i> ' +
                    @json(__('إصدار سند خصم واسترجاع')) + (val > 0 ? ' (' + Number(val).toLocaleString('en-US') + ' ' + @json(__('د.ع')) + ')' : '');
            }
        }
    }

    function highlightOption(type) {
        const cards = {
            discount_refund: { el: document.getElementById('card_discount_refund'), cls: 'is-active-purple' },
            partial_refund: { el: document.getElementById('card_partial_refund'), cls: 'is-active-blue' },
            refund: { el: document.getElementById('card_refund'), cls: 'is-active-red' },
            add_service: { el: document.getElementById('card_add_service'), cls: 'is-active-purple' }
        };

        Object.values(cards).forEach(c => {
            if (c.el) c.el.classList.remove('is-active-purple', 'is-active-blue', 'is-active-green', 'is-active-red');
        });
        if (cards[type]?.el) cards[type].el.classList.add(cards[type].cls);

        const sectionDiscount = document.getElementById('discountRefundSection');
        const sectionBreakdown = document.getElementById('itemizedBreakdownSection');
        const sectionAddService = document.getElementById('addServiceSection');
        const submitBtn = document.getElementById('submitVoidBtn');
        const hintBox = document.getElementById('impactHintBox');
        const hintText = document.getElementById('impactHintText');

        if (sectionDiscount) sectionDiscount.style.display = (type === 'discount_refund') ? 'block' : 'none';
        if (sectionBreakdown) sectionBreakdown.style.display = (type === 'partial_refund') ? 'block' : 'none';
        if (sectionAddService) sectionAddService.style.display = (type === 'add_service') ? 'block' : 'none';

        document.querySelectorAll('#discountRefundSection input[name="refund_payment_method"]').forEach(el => el.disabled = (type !== 'discount_refund'));
        document.querySelectorAll('#itemizedBreakdownSection input[name="refund_payment_method"]').forEach(el => el.disabled = (type !== 'partial_refund'));
        document.querySelectorAll('#addServiceSection input[name="refund_payment_method"]').forEach(el => el.disabled = (type !== 'add_service'));
        const docInput = document.getElementById('discount_doctor_name');
        const discAmtInput = document.getElementById('custom_discount_amount');
        if (docInput) docInput.required = (type === 'discount_refund');
        if (discAmtInput) discAmtInput.required = (type === 'discount_refund');

        if (type === 'discount_refund') {
            if (submitBtn) {
                submitBtn.className = 'btn text-white fw-bold px-4 py-2 rounded-pill shadow-sm';
                submitBtn.style.backgroundColor = '#7c3aed';
            }
            if (hintBox && hintText) {
                hintBox.style.cssText = 'background: #f5f3ff; color: #5b21b6; border: 1px solid #ddd6fe;';
                hintText.textContent = @json(__('سيبقى الوصل الأصلي سليماً ومسجلاً بتاريخه، ويصدر سند خصم سالب مستقل.'));
            }
            syncDiscountAmount();
        } else if (type === 'partial_refund') {
            if (submitBtn) {
                submitBtn.style.backgroundColor = '';
                submitBtn.className = 'btn btn-primary fw-bold px-4 py-2 rounded-pill shadow-sm';
            }
            if (hintBox && hintText) {
                hintBox.style.cssText = 'background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe;';
                hintText.textContent = @json(__('يُسترجع مبلغ البنود المحددة بسند سالب وتبقى البنود المنفذة مسددة.'));
            }
            recalculateSettlement();
        } else if (type === 'add_service') {
            if (submitBtn) {
                submitBtn.style.backgroundColor = '';
                submitBtn.className = 'btn btn-warning text-dark fw-bold px-4 py-2 rounded-pill shadow-sm';
            }
            if (hintBox && hintText) {
                hintBox.style.cssText = 'background: #fffbeb; color: #92400e; border: 1px solid #fde68a;';
                hintText.textContent = @json(__('يبقى الوصل الأصلي سليماً، وتُضاف الخدمة الجديدة للعملية (مشمولة أو بوصل قبض مستقل).'));
            }
            updateAddServiceBtn();
        } else {
            if (submitBtn) {
                submitBtn.style.backgroundColor = '';
                submitBtn.className = 'btn btn-danger fw-bold px-4 py-2 rounded-pill shadow-sm';
                submitBtn.innerHTML = '<i class="fas fa-hand-holding-usd me-1"></i> ' + @json(__('تأكيد استرداد كامل المبلغ للمريض'));
            }
            if (hintBox && hintText) {
                hintBox.style.cssText = 'background: #fef2f2; color: #991b1b; border: 1px solid #fecaca;';
                hintText.textContent = @json(__('سيتم إلغاء الطلب/العملية نهائياً وإصدار سند استرجاع كامل المبلغ.'));
            }
        }
    }

    function toggleAddServicePackage() {
        const isPkg = document.getElementById('void_service_is_package')?.checked;
        const wrap = document.getElementById('void_add_service_method_wrap');
        if (wrap) wrap.style.display = isPkg ? 'none' : 'block';
        updateAddServiceBtn();
    }

    function updateAddServiceBtn() {
        const currentVoidType = document.querySelector('input[name="void_type"]:checked')?.value;
        if (currentVoidType !== 'add_service') return;
        const isPkg = document.getElementById('void_service_is_package')?.checked;
        const price = parseFloat(document.getElementById('void_service_price')?.value) || 0;
        const qty = Math.max(1, parseInt(document.getElementById('void_service_qty')?.value || '1', 10));
        const total = isPkg ? 0 : (price * qty);
        const submitBtn = document.getElementById('submitVoidBtn');
        if (submitBtn) {
            submitBtn.innerHTML = isPkg
                ? '<i class="fas fa-plus-circle me-1"></i> ' + @json(__('إضافة الخدمة كمشمولة بالباقة (0 د.ع)'))
                : '<i class="fas fa-plus-circle me-1"></i> ' + @json(__('إضافة وقبض الخدمة')) + (total > 0 ? ' (' + Number(total).toLocaleString('en-US') + ' ' + @json(__('د.ع')) + ')' : '');
        }
    }

    function recalculateSettlement() {
        const checkboxes = document.querySelectorAll('.item-refund-chk');
        let refundTotal = 0;
        let retainedTotal = 0;
        const container = document.getElementById('hidden_items_container');
        if (container) container.innerHTML = '';

        checkboxes.forEach(chk => {
            const price = parseFloat(chk.dataset.price) || 0;
            const name = chk.dataset.name || '';
            const badge = document.getElementById('badge_' + chk.value);

            if (chk.checked) {
                refundTotal += price;
                if (badge) {
                    badge.className = 'badge bg-danger rounded-pill';
                    badge.textContent = @json(__('يُسترجع'));
                }
                if (container) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'refunded_items[]';
                    input.value = name + ' (' + Number(price).toLocaleString('en-US') + ' د.ع)';
                    container.appendChild(input);
                }
            } else {
                retainedTotal += price;
                if (badge) {
                    badge.className = 'badge bg-success rounded-pill';
                    badge.textContent = @json(__('منفذ'));
                }
                if (container) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'retained_items[]';
                    input.value = name + ' (' + Number(price).toLocaleString('en-US') + ' د.ع)';
                    container.appendChild(input);
                }
            }
        });

        const retainedElem = document.getElementById('retainedTotalDisplay');
        const refundElem = document.getElementById('refundTotalDisplay');
        const hiddenAmount = document.getElementById('hidden_refund_amount');

        if (retainedElem) retainedElem.innerText = Number(retainedTotal).toLocaleString('en-US') + ' ' + @json(__('د.ع'));
        if (refundElem) refundElem.innerText = Number(refundTotal).toLocaleString('en-US') + ' ' + @json(__('د.ع'));
        if (hiddenAmount) hiddenAmount.value = refundTotal;

        const currentVoidType = document.querySelector('input[name="void_type"]:checked')?.value;
        if (currentVoidType === 'partial_refund') {
            const submitBtn = document.getElementById('submitVoidBtn');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-check-circle me-1"></i> ' +
                    @json(__('تأكيد استرجاع')) + ' ' + Number(refundTotal).toLocaleString('en-US') + ' ' + @json(__('د.ع'));
            }
        }
    }

    function selectSurgeryOnly() {
        document.querySelectorAll('.item-refund-chk').forEach(chk => {
            const type = chk.dataset.type;
            chk.checked = (type === 'surgery_fee' || type === 'room_fee');
        });
        recalculateSettlement();
    }

    function selectAllRefund() {
        document.querySelectorAll('.item-refund-chk').forEach(chk => chk.checked = true);
        recalculateSettlement();
    }

    function deselectAllRefund() {
        document.querySelectorAll('.item-refund-chk').forEach(chk => chk.checked = false);
        recalculateSettlement();
    }

    @php
        $voidCatalogJson = ($availableExtraServices ?? collect())->map(function ($s) {
            return [
                'id' => $s->id,
                'name' => $s->name,
                'category' => $s->category ?? 'general',
                'price' => (float) $s->default_price,
            ];
        })->values();
    @endphp
    const voidExtraServicesCatalog = @json($voidCatalogJson);
    let voidActiveCat = 'all';

    function renderVoidServiceDropdown(query = '') {
        const dd = document.getElementById('void_service_dropdown');
        if (!dd) return;
        const q = query.trim().toLowerCase();
        const filtered = voidExtraServicesCatalog.filter(s => {
            const catMatch = voidActiveCat === 'all' || s.category === voidActiveCat;
            const textMatch = !q || s.name.toLowerCase().includes(q);
            return catMatch && textMatch;
        }).slice(0, 40);

        if (filtered.length === 0) {
            dd.innerHTML = '<div class="p-2 text-muted small text-center">' + @json(__('لا توجد نتائج — اكتب السعر لإضافتها كخدمة مخصصة')) + '</div>';
        } else {
            dd.innerHTML = filtered.map(s =>
                `<div class="void-icd-item" data-id="${s.id}" data-name="${s.name.replace(/"/g, '&quot;')}" data-price="${s.price}">
                    <span class="fw-semibold text-dark">${s.name}</span>
                    <span class="badge bg-success-subtle text-success border font-monospace">${Number(s.price).toLocaleString('en-US')} د.ع</span>
                </div>`
            ).join('');
        }
        dd.classList.remove('d-none');
    }

    document.addEventListener('DOMContentLoaded', function() {
        const checkedType = document.querySelector('input[name="void_type"]:checked')?.value || 'discount_refund';
        highlightOption(checkedType);

        const svcInput = document.getElementById('void_service_name');
        const svcDd = document.getElementById('void_service_dropdown');
        const svcClear = document.getElementById('void_clear_service_btn');

        if (svcInput && svcDd) {
            svcInput.addEventListener('focus', () => renderVoidServiceDropdown(svcInput.value));
            svcInput.addEventListener('input', () => {
                document.getElementById('void_service_id').value = '';
                if (svcClear) svcClear.classList.toggle('d-none', !svcInput.value);
                renderVoidServiceDropdown(svcInput.value);
            });
            svcDd.addEventListener('click', (e) => {
                const item = e.target.closest('.void-icd-item');
                if (!item) return;
                document.getElementById('void_service_id').value = item.dataset.id;
                svcInput.value = item.dataset.name;
                document.getElementById('void_service_price').value = item.dataset.price;
                if (svcClear) svcClear.classList.remove('d-none');
                svcDd.classList.add('d-none');
                updateAddServiceBtn();
            });
            if (svcClear) {
                svcClear.addEventListener('click', () => {
                    document.getElementById('void_service_id').value = '';
                    svcInput.value = '';
                    document.getElementById('void_service_price').value = '';
                    svcClear.classList.add('d-none');
                    renderVoidServiceDropdown('');
                    updateAddServiceBtn();
                });
            }
            document.addEventListener('click', (e) => {
                if (!e.target.closest('#addServiceSection')) svcDd.classList.add('d-none');
            });
            document.querySelectorAll('.void-svc-cat-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    document.querySelectorAll('.void-svc-cat-btn').forEach(b => b.classList.remove('active', 'btn-warning', 'fw-bold'));
                    btn.classList.add('active', 'btn-warning', 'fw-bold');
                    voidActiveCat = btn.dataset.cat;
                    renderVoidServiceDropdown(svcInput.value);
                });
            });
        }
    });

    document.getElementById('voidPaymentForm')?.addEventListener('submit', function() {
        const btn = document.getElementById('submitVoidBtn');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> ' + @json(__('جاري التنفيذ...'));
        }
    });
</script>
@endsection
