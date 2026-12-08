@extends('layouts.app')

@section('title', 'قائمة حساب المرضى')

@push('styles')
<style>
    .acct-hero-bar {
        background: linear-gradient(135deg, #047857 0%, #059669 100%);
        border-radius: 12px;
        color: #ffffff;
        padding: 0.65rem 1rem;
        box-shadow: 0 6px 16px rgba(4, 120, 87, 0.16);
    }
    .acct-card {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        background: #ffffff;
    }
    .acct-patient-item {
        border: 1px solid #f1f5f9;
        border-radius: 10px !important;
        margin-bottom: 5px;
        padding: 7px 10px;
        transition: all 0.15s ease;
        background: #ffffff;
        color: #0f172a;
        font-size: 0.84rem;
    }
    .acct-patient-item:hover { background: #f8fafc; border-color: #cbd5e1; }
    .acct-patient-item.is-selected {
        background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
        border-color: #10b981;
        border-right: 4px solid #047857 !important;
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-2" dir="rtl">
    <div class="acct-hero-bar d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
        <div class="d-flex align-items-center gap-2">
            <div class="rounded-2 bg-white bg-opacity-25 p-2 d-flex align-items-center justify-content-center">
                <i class="fas fa-file-invoice-dollar fa-lg text-white"></i>
            </div>
            <h5 class="fw-bold mb-0 text-white">قائمة حساب المرضى (العمليات الجراحية)</h5>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-white text-success px-2 py-1 rounded-pill fw-bold small">
                {{ $patientsList->count() }} مريض عمليات ضمن الفترة
            </span>
            <a href="{{ route('statistics.index') }}" class="btn btn-light btn-sm fw-bold rounded-pill px-3 py-1">
                <i class="fas fa-arrow-right me-1"></i> بوابة الإحصاء
            </a>
        </div>
    </div>

    <div class="acct-card mb-2">
        <div class="card-body py-2 px-3">
            <form method="GET" action="{{ route('statistics.patient-account.index') }}">
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        @include('statistics.partials.patient-search', ['selectedPatient' => $selectedPatient, 'patientId' => $patientId])
                    </div>
                    <div class="col-md-6">
                        @include('statistics.partials.period-filter', ['range' => $range])
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-success btn-sm w-100 fw-bold">عرض</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <!-- قائمة المرضى أصحاب الحركات -->
        <div class="col-lg-4">
            <div class="acct-card h-100 overflow-hidden d-flex flex-column">
                <div class="py-2 px-3 border-bottom bg-light d-flex justify-content-between align-items-center">
                    <span class="fw-bold small text-dark"><i class="fas fa-users text-success me-1"></i> المرضى ضمن الفترة</span>
                    <span class="badge bg-success rounded-pill">{{ $patientsList->count() }}</span>
                </div>
                <div class="p-2 border-bottom bg-white">
                    <input type="text" id="acct_quick_filter" class="form-control form-control-sm border-0 bg-light" placeholder="تصفية سريعة باسم المريض أو الرقم الطبي...">
                </div>
                <div class="p-2 flex-grow-1" style="max-height: calc(100vh - 250px); min-height: 260px; overflow-y: auto;" id="acct_patients_list">
                    @forelse($patientsList as $pItem)
                        @php $isSel = (int)$patientId === (int)$pItem['patient_id']; @endphp
                        <a href="{{ route('statistics.patient-account.index', array_merge(request()->query(), ['patient_id' => $pItem['patient_id']])) }}"
                           class="d-block text-decoration-none acct-patient-item {{ $isSel ? 'is-selected' : '' }}"
                           data-filter-text="{{ mb_strtolower($pItem['patient_name'] . ' ' . $pItem['medical_number']) }}">
                            <div class="d-flex justify-content-between align-items-center">
                                <strong class="text-dark">{{ $pItem['patient_name'] }}</strong>
                                <div class="d-flex align-items-center gap-1">
                                    @if(!($pItem['is_settled'] ?? true))
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill">غير مسدد</span>
                                    @endif
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">{{ number_format($pItem['total_paid'], 0) }} د.ع</span>
                                </div>
                            </div>
                            <div class="small text-muted d-flex justify-content-between mt-1">
                                <span>{{ $pItem['receipts_count'] }} وصل</span>
                                <span>{{ $pItem['last_paid_at'] }}</span>
                            </div>
                        </a>
                    @empty
                        <div class="p-4 text-center text-muted small">لا توجد مدفوعات ضمن هذه الفترة.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- تفاصيل كشف الحساب -->
        <div class="col-lg-8">
            @if($statement)
                <div class="acct-card overflow-hidden">
                    <div class="py-2 px-3 border-bottom bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small">
                            <strong>المريض:</strong> {{ $statement['patient_name'] }} |
                            <strong>الطبيب:</strong> {{ $statement['specialist_doctor'] }} |
                            <strong>الدخول:</strong> {{ $statement['entry_date'] }} |
                            <strong>الخروج:</strong> {{ $statement['exit_date'] }}
                        </div>
                        @php
                            $isAcctSettled = (bool) ($statement['is_settled'] ?? true);
                            $hasPaidReportFee = ! empty($latestReportPayment?->paid_at) && empty($latestReportPayment?->voided_at);
                        @endphp
                        @if($isAcctSettled)
                            <div class="d-flex gap-2">
                                @if($hasPaidReportFee)
                                    <button type="submit" form="acct_print_form" class="btn btn-primary btn-sm fw-bold">
                                        <i class="fas fa-print me-1"></i> طباعة الكشف (A4)
                                    </button>
                                @endif
                                @can('export statistics')
                                    <a href="{{ route('statistics.patient-account.export', array_merge(request()->query(), ['patient_id' => $patientId])) }}" class="btn btn-outline-success btn-sm fw-bold">
                                        <i class="fas fa-file-excel me-1"></i> Excel
                                    </a>
                                @endcan
                            </div>
                        @endif
                    </div>

                    <div class="p-3">
                        <form id="acct_print_form" method="GET" action="{{ route('statistics.patient-account.print') }}" target="_blank" class="row g-2 mb-3">
                            <input type="hidden" name="patient_id" value="{{ $patientId }}">
                            <input type="hidden" name="period_type" value="{{ $range['period_type'] }}">
                            <input type="hidden" name="from" value="{{ $range['from']->toDateString() }}">
                            <input type="hidden" name="to" value="{{ $range['to']->toDateString() }}">
                            <input type="hidden" name="month" value="{{ $range['month'] }}">
                            <input type="hidden" name="year" value="{{ $range['year'] }}">
                            <input type="hidden" name="payment_type" value="{{ $paymentType }}">
                            <div class="col-md-3">
                                <input type="text" name="issue_number" class="form-control form-control-sm" value="{{ $statement['issue_number'] }}" placeholder="العدد (اختياري)">
                            </div>
                            <div class="col-md-3">
                                <input type="text" name="issue_date" class="form-control form-control-sm" value="{{ $statement['issue_date'] }}" placeholder="التاريخ">
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="addressed_to" class="form-control form-control-sm" value="{{ $statement['addressed_to'] }}" placeholder="إلى / (الجهة الموجه لها الكشف)">
                            </div>
                        </form>

                        @if(!$isAcctSettled)
                            <div class="alert alert-danger py-2 px-3 small fw-bold mb-2">
                                <i class="fas fa-exclamation-triangle me-1"></i>
                                لا يمكن إرسال طلب إصدار تقرير أو طباعته لأن المريض غير مسدّد للمستحقات التي بذمته في الكاشير.
                            </div>
                        @elseif($reportExtraServices->isNotEmpty())
                            <div class="mb-2">
                                @include('statistics.partials.cashier-request-bar', [
                                    'reportExtraServices' => $reportExtraServices,
                                    'targetPatientId' => $patientId,
                                    'reportType' => 'patient_account',
                                    'latestReportPayment' => $latestReportPayment,
                                    'patientInputId' => 'acct_cashier_patient_id',
                                    'fromDate' => $range['from']->toDateString(),
                                    'toDate' => $range['to']->toDateString(),
                                ])
                            </div>
                        @endif

                        @if(empty($statement['receipts']))
                            <div class="text-center text-muted py-4">لا توجد حركات مالية غير ملغاة لهذا المريض ضمن الفترة المحددة.</div>
                        @else
                            <div class="table-responsive" style="max-height: calc(100vh - 340px); overflow-y: auto;">
                                <table class="table table-sm table-bordered table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr class="text-center small">
                                            <th style="width: 45px;">#</th>
                                            <th style="width: 110px;">رقم الوصل</th>
                                            <th style="width: 135px;">التاريخ والوقت</th>
                                            <th style="width: 115px;">نوع الخدمة</th>
                                            <th>البيان الرئيسي</th>
                                            <th>الخدمات المسددة بالوصل</th>
                                            <th style="width: 95px;">طريقة الدفع</th>
                                            <th style="width: 120px;">المحصل</th>
                                            <th style="width: 135px;">المبلغ (د.ع)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($statement['receipts'] as $idx => $receipt)
                                            <tr class="small">
                                                <td class="text-center text-muted">{{ $idx + 1 }}</td>
                                                <td class="text-center font-monospace fw-bold text-dark">{{ $receipt['receipt_number'] }}</td>
                                                <td class="text-center" dir="ltr">{{ $receipt['paid_at'] }}</td>
                                                <td class="text-center">
                                                    <span class="badge bg-info-subtle text-dark border">{{ $receipt['payment_type_label'] }}</span>
                                                </td>
                                                <td>
                                                    <div class="fw-bold text-primary">{{ $receipt['service_name'] }}</div>
                                                    @if($receipt['notes'] !== '')
                                                        <div class="text-secondary fst-italic" style="font-size: 0.75rem;">ملاحظة: {{ $receipt['notes'] }}</div>
                                                    @endif
                                                </td>
                                                <td>
                                                    <ul class="mb-0 ps-3" style="font-size: 0.78rem;">
                                                        @foreach($receipt['paid_services'] as $svc)
                                                            <li>{{ $svc }}</li>
                                                        @endforeach
                                                    </ul>
                                                </td>
                                                <td class="text-center">{{ $receipt['payment_method_label'] }}</td>
                                                <td class="text-center">{{ $receipt['cashier_name'] }}</td>
                                                <td class="text-end fw-bold">{{ number_format($receipt['amount'], 0) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr class="table-dark fw-bold">
                                            <td colspan="8" class="text-center">المجموع الكلي المدفوع ({{ $statement['payments_count'] }} وصل)</td>
                                            <td class="text-end">{{ number_format($statement['grand_total'], 0) }}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            @else
                <div class="acct-card p-5 text-center text-muted">
                    <i class="fas fa-user-check fa-2x mb-2 opacity-50"></i>
                    <p class="mb-0">لا توجد حركات مالية ضمن الفترة المحددة — اختر فترة أخرى أو ابحث عن مريض.</p>
                </div>
            @endif
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const f = document.getElementById('acct_quick_filter');
    if (!f) return;
    f.addEventListener('input', function() {
        const q = f.value.trim().toLowerCase();
        document.querySelectorAll('#acct_patients_list .acct-patient-item').forEach(el => {
            el.classList.toggle('d-none', q !== '' && !(el.getAttribute('data-filter-text') || '').includes(q));
        });
    });
});
</script>
@endpush
@endsection
