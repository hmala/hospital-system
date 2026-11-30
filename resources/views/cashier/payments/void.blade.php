@extends('layouts.app')

@section('content')
<div class="container py-4">
    <!-- رأس الصفحة الرقابي الفاخر -->
    <div class="rounded-4 p-4 mb-4 text-white shadow-sm" style="background: linear-gradient(135deg, #b02a37 0%, #842029 100%);">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <span class="badge bg-white text-danger fw-bold px-3 py-2 rounded-pill mb-2 shadow-sm">
                    <i class="fas fa-shield-alt me-1"></i> {{ __('وحدة الرقابة المالية والتدقيق الإداري') }}
                </span>
                <h3 class="fw-bold mb-1">{{ __('إبطال الوصل المالي وإعادة فتحه للتصحيح') }}</h3>
                <p class="mb-0 text-white-50 small">
                    {{ __('يتيح هذا الإجراء تصحيح أخطاء فئات الضمان أو التكرار وإعادة فتح القيد في الكاشير للدفع بالرقم والنسبة الصحيحين.') }}
                </p>
            </div>
            <div>
                <a href="{{ route('cashier.receipt', $payment->id) }}" class="btn btn-outline-light px-4 rounded-pill">
                    <i class="fas fa-arrow-right me-1"></i> {{ __('تراجع والعودة للوصل') }}
                </a>
            </div>
        </div>
    </div>

    <!-- بطاقات المعلومات الثلاثية -->
    <div class="row g-3 mb-4">
        <!-- 1. بيانات الوصل -->
        <div class="col-md-4">
            <div class="card border-0 rounded-4 shadow-sm h-100 p-3 bg-white border-top border-4 border-danger">
                <span class="text-muted small d-block mb-1">
                    <i class="fas fa-receipt text-danger me-1"></i> {{ __('بيانات الوصل الحالي') }}
                </span>
                <div class="fs-4 fw-bold text-dark mb-1">{{ $payment->receipt_number }}</div>
                <div class="small text-muted">
                    {{ __('تاريخ القبض:') }} <strong class="text-dark">{{ $payment->paid_at?->format('Y-m-d H:i') }}</strong><br>
                    {{ __('أمين الصندوق:') }} <strong class="text-dark">{{ $payment->cashier?->name ?? __('غير محدد') }}</strong>
                </div>
            </div>
        </div>

        <!-- 2. بيانات المريض -->
        <div class="col-md-4">
            <div class="card border-0 rounded-4 shadow-sm h-100 p-3 bg-white border-top border-4 border-primary">
                <span class="text-muted small d-block mb-1">
                    <i class="fas fa-user-injured text-primary me-1"></i> {{ __('المريض والتغطية') }}
                </span>
                <div class="fs-5 fw-bold text-primary mb-1 text-truncate">{{ $pname }}</div>
                <div class="small text-muted">
                    {{ __('رقم الهوية:') }} <strong class="text-dark">{{ $pid }}</strong><br>
                    {{ __('نوع الدفع:') }} <span class="badge bg-primary-subtle text-primary border border-primary-subtle">{{ __($payment->payment_type_name) }}</span>
                    @if($payment->insurance_type && $payment->insurance_type !== 'none')
                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                            {{ __('ضمان (تحمل :pct%)', ['pct' => (float)$payment->copay_percentage]) }}
                        </span>
                    @endif
                </div>
            </div>
        </div>

        <!-- 3. المبالغ المالية -->
        <div class="col-md-4">
            <div class="card border-0 rounded-4 shadow-sm h-100 p-3 bg-white border-top border-4 border-success">
                <span class="text-muted small d-block mb-1">
                    <i class="fas fa-money-bill-wave text-success me-1"></i> {{ __('المبلغ المقبوض نقداً') }}
                </span>
                <div class="fs-3 fw-bold text-success mb-1">{{ number_format($totalPatientSum) }} <small class="fs-6">{{ __('د.ع') }}</small></div>
                <div class="small text-muted">
                    @if($payment->insurance_type && $payment->insurance_type !== 'none')
                        {{ __('حصة الضمان:') }} <strong class="text-primary">{{ number_format($payment->insurance_share ?? 0) }} {{ __('د.ع') }}</strong>
                    @else
                        {{ __('تسديد نقدي كامل 100%') }}
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- استمارة الإبطال والتصحيح -->
    <div class="card border-0 rounded-4 shadow-sm bg-white overflow-hidden">
        <div class="p-3 px-4 border-bottom bg-light d-flex align-items-center gap-2">
            <i class="fas fa-cogs text-danger fs-5"></i>
            <h5 class="fw-bold mb-0 text-dark">{{ __('خيارات الإبطال والتوثيق المالي الإلزامي') }}</h5>
        </div>

        <form action="{{ route('cashier.payments.void', $payment->id) }}" method="POST" id="voidPaymentForm" class="p-4">
            @csrf

            @if($errors->any())
                <div class="alert alert-danger rounded-3 mb-4">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- تحديد نوع الإجراء -->
            <label class="form-label fw-bold text-dark fs-6 mb-3">
                <i class="fas fa-tasks text-primary me-1"></i> {{ __('اختر نوع الإجراء الرقابي المطلوب تنفيذه:') }}
            </label>
            @php
                $hasMultipleItems = isset($itemizedBreakdown) && count($itemizedBreakdown) > 1;
                $defaultAction = $hasMultipleItems ? 'partial_refund' : 'rebill';
            @endphp
            <div class="row g-3 mb-4">
                @if($hasMultipleItems)
                <!-- 1. تسوية واسترجاع جزئي ذكي -->
                <div class="col-md-4">
                    <label class="card border-2 p-3 rounded-4 cursor-pointer h-100 transition-all option-card" id="card_partial_refund" style="border-color: #0d6efd !important; background-color: #f0f7ff;">
                        <div class="d-flex gap-3 align-items-start">
                            <input type="radio" name="void_type" value="partial_refund" checked class="form-check-input mt-1 fs-5" onchange="highlightOption('partial_refund')">
                            <div>
                                <h6 class="fw-bold text-primary mb-1">
                                    <i class="fas fa-list-check me-1"></i> {{ __('تسوية واسترجاع جزئي للبنود (Smart Partial Refund) — موصى به') }}
                                </h6>
                                <p class="text-muted small mb-0">
                                    {{ __('يتيح تفكيك بنود الوصل واسترجاع رسوم الخدمات الملغاة فقط (كالعملية الجراحية) مع استبقاء قيمة الخدمات المنفذة فعلياً (كالتحاليل المخبرية والأشعة وفتح الطبلة) دون المساس بإيرادها.') }}
                                </p>
                            </div>
                        </div>
                    </label>
                </div>
                @endif

                <div class="{{ $hasMultipleItems ? 'col-md-4' : 'col-md-6' }}">
                    <label class="card border p-3 rounded-4 cursor-pointer h-100 transition-all option-card" id="card_rebill" style="border-color: {{ !$hasMultipleItems ? '#198754 !important; background-color: #f8fff9;' : '#dee2e6; background-color: #ffffff;' }}">
                        <div class="d-flex gap-3 align-items-start">
                            <input type="radio" name="void_type" value="rebill" {{ !$hasMultipleItems ? 'checked' : '' }} class="form-check-input mt-1 fs-5" onchange="highlightOption('rebill')">
                            <div>
                                <h6 class="fw-bold text-success mb-1">
                                    <i class="fas fa-sync-alt me-1"></i> {{ __('إعادة فتح القيد للتسديد والتصحيح بالكامل (Re-bill)') }}
                                </h6>
                                <p class="text-muted small mb-0">
                                    {{ __('يتم تصفير حالة الدفع للوصل وتفريغ رقم الوصل وتاريخ القبض، وإعادة القيد إلى طابور الكاشير فوراً لتعديل فئة الضمان أو النسبة وسداد المبلغ الصحيح وإصدار وصل رسمي جديد.') }}
                                </p>
                            </div>
                        </div>
                    </label>
                </div>

                <div class="{{ $hasMultipleItems ? 'col-md-4' : 'col-md-6' }}">
                    <label class="card border p-3 rounded-4 cursor-pointer h-100 transition-all option-card" id="card_refund" style="border-color: #dee2e6; background-color: #ffffff;">
                        <div class="d-flex gap-3 align-items-start">
                            <input type="radio" name="void_type" value="refund" class="form-check-input mt-1 fs-5" onchange="highlightOption('refund')">
                            <div>
                                <h6 class="fw-bold text-danger mb-1">
                                    <i class="fas fa-hand-holding-usd me-1"></i> {{ __('إبطال نهائي واسترداد كامل المبلغ (Full Refund)') }}
                                </h6>
                                <p class="text-muted small mb-0">
                                    {{ __('تسجيل سند صرف استرجاع نقدي لكامل المبلغ المقبوض للمريض من الصندوق وإلغاء الطلب الطبي أو الموعد المرتبط نهائياً مع إغلاق قيد المطالبة.') }}
                                </p>
                            </div>
                        </div>
                    </label>
                </div>
            </div>

            @if($hasMultipleItems)
            <!-- تفكيك بنود الوصل للتسوية والاسترجاع الجزئي -->
            <div id="itemizedBreakdownSection" class="card border-2 border-primary rounded-4 shadow-sm mb-4 overflow-hidden">
                <div class="card-header bg-primary bg-opacity-10 py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary text-white p-2 rounded-circle">
                            <i class="fas fa-balance-scale"></i>
                        </span>
                        <div>
                            <h6 class="fw-bold text-dark mb-0">{{ __('تحديد بنود الاسترجاع والخدمات المنفذة المستبقاة') }}</h6>
                            <small class="text-muted">{{ __('حدد البنود التي سيتم استرجاع قيمتها للمريض، والبنود التي تم تنفيذها بالفعل وستبقى مسددة في إيرادات المستشفى.') }}</small>
                        </div>
                    </div>
                    <div class="d-flex gap-1 flex-wrap">
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="selectSurgeryOnly()">
                            <i class="fas fa-procedures me-1"></i> {{ __('استرجاع رسوم العملية فقط') }}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="selectAllRefund()">
                            <i class="fas fa-check-double me-1"></i> {{ __('استرجاع الكل') }}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="deselectAllRefund()">
                            <i class="fas fa-ban me-1"></i> {{ __('استبقاء الكل') }}
                        </button>
                    </div>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light text-muted small">
                                <tr>
                                    <th style="width: 60px;" class="text-center">{{ __('استرجاع؟') }}</th>
                                    <th style="width: 140px;">{{ __('التصنيف') }}</th>
                                    <th>{{ __('اسم الخدمة / البند التفصيلي') }}</th>
                                    <th style="width: 160px;" class="text-end">{{ __('المبلغ المسدد') }}</th>
                                    <th style="width: 150px;" class="text-center">{{ __('الحالة بعد التسوية') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($itemizedBreakdown as $idx => $item)
                                    @php
                                        $isRefund = $item['default_refund'];
                                        $catColor = match($item['category']) {
                                            'surgery_fee' => 'danger',
                                            'room_fee' => 'info',
                                            'lab_test' => 'primary',
                                            'radiology' => 'warning',
                                            'extra_service' => 'secondary',
                                            default => 'dark'
                                        };
                                    @endphp
                                    <tr id="row_{{ $item['id'] }}" class="{{ $isRefund ? 'table-danger table-opacity-25' : '' }}">
                                        <td class="text-center">
                                            <input type="checkbox" 
                                                   name="refund_item_checkbox[]" 
                                                   value="{{ $item['id'] }}" 
                                                   id="chk_{{ $item['id'] }}"
                                                   class="form-check-input item-refund-chk fs-5 cursor-pointer"
                                                   data-price="{{ $item['price'] }}"
                                                   data-name="{{ $item['name'] }}"
                                                   data-type="{{ $item['category'] }}"
                                                   {{ $isRefund ? 'checked' : '' }}
                                                   onchange="recalculateSettlement()">
                                        </td>
                                        <td>
                                            <span class="badge bg-{{ $catColor }}-subtle text-{{ $catColor }} border border-{{ $catColor }}-subtle px-2 py-1 rounded-pill small">
                                                {{ $item['category_name'] }}
                                            </span>
                                        </td>
                                        <td>
                                            <strong class="text-dark d-block">{{ $item['name'] }}</strong>
                                        </td>
                                        <td class="text-end fw-bold fs-6">
                                            {{ number_format($item['price'], 0) }} <small class="text-muted">{{ __('د.ع') }}</small>
                                        </td>
                                        <td class="text-center">
                                            <span id="badge_{{ $item['id'] }}" class="badge {{ $isRefund ? 'bg-danger text-white' : 'bg-success text-white' }} px-3 py-1.5 rounded-pill shadow-xs">
                                                {{ $isRefund ? __('⚠️ يُسترجع للمواطن') : __('✅ منفذة (مستبقاة)') }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <!-- صندوق الحاسبة التفاعلية لصافي التسوية -->
                    <div class="p-3 bg-light border-top">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-3">
                                <div class="p-2.5 rounded-3 bg-white border text-center">
                                    <span class="text-muted small d-block mb-1">{{ __('إجمالي الوصل المقبوض') }}</span>
                                    <strong class="text-dark fs-5">{{ number_format($totalPatientSum, 0) }} {{ __('د.ع') }}</strong>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="p-2.5 rounded-3 bg-white border border-success border-opacity-50 text-center">
                                    <span class="text-success small fw-bold d-block mb-1">
                                        <i class="fas fa-check-circle me-1"></i> {{ __('الخدمات المنفذة (المستبقاة)') }}
                                    </span>
                                    <strong class="text-success fs-5" id="retainedTotalDisplay">0 {{ __('د.ع') }}</strong>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="p-2.5 rounded-3 bg-white border border-danger border-opacity-75 text-center shadow-xs">
                                    <span class="text-danger small fw-bold d-block mb-1">
                                        <i class="fas fa-hand-holding-usd me-1"></i> {{ __('المبلغ المسترجع للمواطن') }}
                                    </span>
                                    <strong class="text-danger fs-4 fw-bold" id="refundTotalDisplay">0 {{ __('د.ع') }}</strong>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="p-2.5 rounded-3 bg-white border text-center">
                                    <span class="text-muted small d-block mb-1">{{ __('طريقة صرف الاسترجاع') }}</span>
                                    <div class="d-flex justify-content-center gap-3">
                                        <div class="form-check form-check-inline mb-0">
                                            <input class="form-check-input" type="radio" name="refund_payment_method" id="refund_method_cash" value="cash" checked>
                                            <label class="form-check-label fw-bold small" for="refund_method_cash">{{ __('💵 كاش') }}</label>
                                        </div>
                                        <div class="form-check form-check-inline mb-0">
                                            <input class="form-check-input" type="radio" name="refund_payment_method" id="refund_method_card" value="card">
                                            <label class="form-check-label fw-bold small" for="refund_method_card">{{ __('💳 بطاقة') }}</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- حقول الإرسال المخفية للمحرك المحاسبي -->
                        <input type="hidden" name="refund_amount" id="hidden_refund_amount" value="0">
                        <div id="hidden_items_container"></div>
                    </div>
                </div>
            </div>
            @endif

            <!-- سبب الإلغاء -->
            <div class="mb-4">
                <label for="voidQuickReason" class="form-label fw-bold text-dark fs-6 mb-2">
                    <i class="fas fa-comment-dots text-danger me-1"></i> {{ __('سبب الإلغاء والتصحيح (إلزامي للرقابة والتدقيق المالي):') }}
                </label>
                
                <div class="d-flex gap-2 flex-wrap mb-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" onclick="applyReason('{{ __('خطأ في تحديد فئة الضمان الصحي أو نسبة التحمل الرسمية') }}')">
                        {{ __('خطأ في فئة الضمان ونسبة التحمل') }}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" onclick="applyReason('{{ __('تكرار طلب الفحص أو الخدمة بالخطأ') }}')">
                        {{ __('تكرار الفحص بالخطأ') }}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" onclick="applyReason('{{ __('رغبة المريض في إلغاء الخدمة واسترداد المبلغ') }}')">
                        {{ __('رغبة المريض بالإلغاء') }}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" onclick="applyReason('{{ __('طلب تصحيح إداري صادر من الطبيب المعالج أو الإدارة') }}')">
                        {{ __('تصحيح إداري / طبي') }}
                    </button>
                </div>

                <textarea name="void_reason" id="void_reason" class="form-control rounded-4 p-3 fs-6" rows="3" required minlength="5" placeholder="{{ __('اكتب سبب الإلغاء والتصحيح بالتفصيل هنا (إلزامي، 5 أحرف على الأقل)...') }}">{{ old('void_reason') }}</textarea>
                <small class="text-muted">{{ __('يرجى توثيق السبب بدقة حيث يظهر هذا البيان في كشف الحسابات الختامية وسجل التدقيق الإداري.') }}</small>
            </div>

            <!-- تنبيه رقابي أمني -->
            <div class="alert alert-warning border-2 border-warning rounded-4 p-3 mb-4 d-flex align-items-center gap-3">
                <div class="rounded-circle bg-warning text-dark p-2 d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                    <i class="fas fa-user-shield fs-5"></i>
                </div>
                <div>
                    <strong class="d-block text-dark">{{ __('مسؤولية التدقيق والرقابة المالية:') }}</strong>
                    <span class="small text-muted">
                        {{ __('هذه العملية مسجلة بالثانية باسمك الرسمي (:name) في سجل الرقابة المالي (Audit Trail) غير القابل للحذف.', ['name' => auth()->user()->name]) }}
                    </span>
                </div>
            </div>

            <!-- أزرار الإجراء -->
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 border-top">
                <a href="{{ route('cashier.receipt', $payment->id) }}" class="btn btn-outline-secondary px-4 py-2 rounded-pill">
                    <i class="fas fa-times me-1"></i> {{ __('إلغاء والتراجع') }}
                </a>
                <button type="submit" class="btn btn-danger px-5 py-2 fs-6 fw-bold rounded-pill shadow" id="submitVoidBtn">
                    <i class="fas fa-check-circle me-1"></i> {{ __('تأكيد إبطال الوصل وتنفيذ الإجراء') }}
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function applyReason(text) {
        const textarea = document.getElementById('void_reason');
        textarea.value = text;
        textarea.focus();
    }

    function highlightOption(type) {
        const cardPartial = document.getElementById('card_partial_refund');
        const cardRebill = document.getElementById('card_rebill');
        const cardRefund = document.getElementById('card_refund');
        const sectionBreakdown = document.getElementById('itemizedBreakdownSection');
        const submitBtn = document.getElementById('submitVoidBtn');

        // إعادة ضبط الألوان
        if (cardPartial) {
            cardPartial.style.borderColor = '#dee2e6';
            cardPartial.style.backgroundColor = '#ffffff';
        }
        if (cardRebill) {
            cardRebill.style.borderColor = '#dee2e6';
            cardRebill.style.backgroundColor = '#ffffff';
        }
        if (cardRefund) {
            cardRefund.style.borderColor = '#dee2e6';
            cardRefund.style.backgroundColor = '#ffffff';
        }

        if (type === 'partial_refund') {
            if (cardPartial) {
                cardPartial.style.borderColor = '#0d6efd';
                cardPartial.style.backgroundColor = '#f0f7ff';
            }
            if (sectionBreakdown) sectionBreakdown.style.display = 'block';
            if (submitBtn) {
                submitBtn.className = 'btn btn-primary px-5 py-2 fs-6 fw-bold rounded-pill shadow';
            }
            recalculateSettlement();
        } else if (type === 'rebill') {
            if (cardRebill) {
                cardRebill.style.borderColor = '#198754';
                cardRebill.style.backgroundColor = '#f8fff9';
            }
            if (sectionBreakdown) sectionBreakdown.style.display = 'none';
            if (submitBtn) {
                submitBtn.className = 'btn btn-success px-5 py-2 fs-6 fw-bold rounded-pill shadow';
                submitBtn.innerHTML = '<i class="fas fa-sync-alt me-1"></i> ' + @json(__('تأكيد إعادة فتح الوصل للتصحيح'));
            }
        } else {
            if (cardRefund) {
                cardRefund.style.borderColor = '#dc3545';
                cardRefund.style.backgroundColor = '#fff8f8';
            }
            if (sectionBreakdown) sectionBreakdown.style.display = 'none';
            if (submitBtn) {
                submitBtn.className = 'btn btn-danger px-5 py-2 fs-6 fw-bold rounded-pill shadow';
                submitBtn.innerHTML = '<i class="fas fa-hand-holding-usd me-1"></i> ' + @json(__('تأكيد استرداد كامل المبلغ للمريض'));
            }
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
            const row = document.getElementById('row_' + chk.value);
            const badge = document.getElementById('badge_' + chk.value);

            if (chk.checked) {
                refundTotal += price;
                if (row) row.classList.add('table-danger', 'table-opacity-25');
                if (badge) {
                    badge.className = 'badge bg-danger text-white px-3 py-1.5 rounded-pill shadow-xs';
                    badge.innerHTML = @json(__('⚠️ يُسترجع للمواطن'));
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
                if (row) row.classList.remove('table-danger', 'table-opacity-25');
                if (badge) {
                    badge.className = 'badge bg-success text-white px-3 py-1.5 rounded-pill shadow-xs';
                    badge.innerHTML = @json(__('✅ منفذة (مستبقاة)'));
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
                    @json(__('تأكيد تسوية الوصل واسترجاع')) + ' ' + Number(refundTotal).toLocaleString('en-US') + ' ' + @json(__('د.ع للمريض'));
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

    document.addEventListener('DOMContentLoaded', function() {
        const checkedType = document.querySelector('input[name="void_type"]:checked')?.value || 'rebill';
        highlightOption(checkedType);
    });

    document.getElementById('voidPaymentForm')?.addEventListener('submit', function(e) {
        const btn = document.getElementById('submitVoidBtn');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> ' + @json(__('جاري تنفيذ التسوية...'));
    });
</script>
@endsection
