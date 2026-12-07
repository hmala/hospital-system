@extends('layouts.app')

@section('title', 'تحصيل رسوم التقارير والخدمات الإدارية')

@section('content')
<div class="container py-4" dir="rtl">
    <div class="row justify-content-center">
        <div class="col-md-7">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-primary text-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold"><i class="fas fa-cash-register me-2"></i> تحصيل رسوم تقرير / خدمة إدارية (#{{ $payment->id }})</h5>
                    <a href="{{ route('cashier.index') }}" class="btn btn-light btn-sm fw-bold">رجوع</a>
                </div>
                <div class="card-body p-4">
                    <div class="p-3 rounded-3 bg-light border mb-4">
                        <div class="row g-2 small">
                            <div class="col-6"><strong>المريض:</strong> {{ $payment->patient?->user?->name ?? 'غير محدد' }}</div>
                            <div class="col-6"><strong>الرقم الطبي:</strong> {{ $payment->patient?->medical_number ?? '—' }}</div>
                            <div class="col-12"><strong>البيان:</strong> {{ $payment->description }}</div>
                            <div class="col-12 mt-2">
                                <span class="fs-5 fw-bold text-success">المبلغ المطلوب: {{ number_format($payment->amount, 0) }} دينار عراقي</span>
                            </div>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('cashier.other.payment.process', $payment->id) }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label fw-bold">طريقة الدفع</label>
                            <select name="payment_method" id="other_payment_method" class="form-select" required>
                                <option value="cash" selected>نقدي (كاش)</option>
                                <option value="card">بطاقة / كي كارد</option>
                                <option value="split">دفع مركب (كاش + بطاقة)</option>
                            </select>
                        </div>

                        <div class="row g-2 mb-3 d-none" id="other_split_box">
                            <div class="col-6">
                                <label class="form-label small fw-bold">المبلغ النقدي</label>
                                <input type="number" step="1" name="cash_amount" class="form-control" value="{{ $payment->amount }}">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">مبلغ البطاقة</label>
                                <input type="number" step="1" name="card_amount" class="form-control" value="0">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">ملاحظات (اختياري)</label>
                            <input type="text" name="notes" class="form-control" value="{{ $payment->notes }}">
                        </div>

                        <button type="submit" class="btn btn-success w-100 fw-bold py-2">
                            <i class="fas fa-check-circle me-1"></i> تأكيد التحصيل وإصدار الوصل
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const sel = document.getElementById('other_payment_method');
    const splitBox = document.getElementById('other_split_box');
    if (sel && splitBox) {
        sel.addEventListener('change', function() {
            splitBox.classList.toggle('d-none', sel.value !== 'split');
        });
    }
});
</script>
@endsection
