<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 px-3 rounded-3 border bg-warning bg-opacity-10 border-warning-subtle mt-2">
    <form method="POST" action="{{ route('statistics.cashier-request.store') }}" class="d-flex flex-wrap align-items-center gap-2 flex-grow-1" id="{{ $formId ?? 'stats_cashier_req_form' }}">
        @csrf
        <input type="hidden" name="patient_id" id="{{ $patientInputId ?? 'stats_cashier_patient_id' }}" value="{{ $targetPatientId ?? '' }}">
        <input type="hidden" name="report_type" value="{{ $reportType }}">
        @if(!empty($sourceTypeInputId))
            <input type="hidden" name="source_type" id="{{ $sourceTypeInputId }}" value="{{ $targetSourceType ?? '' }}">
            <input type="hidden" name="source_id" id="{{ $sourceIdInputId }}" value="{{ $targetSourceId ?? '' }}">
        @endif
        @if(!empty($fromDate))
            <input type="hidden" name="from" value="{{ $fromDate }}">
            <input type="hidden" name="to" value="{{ $toDate ?? '' }}">
        @endif
        <span class="small fw-bold text-dark"><i class="fas fa-cash-register text-warning me-1"></i> رسوم التقرير:</span>
        <select name="extra_service_id" class="form-select form-select-sm" style="width: auto; min-width: 210px;" required>
            @foreach($reportExtraServices as $srv)
                <option value="{{ $srv->id }}" {{ str_contains($srv->name, 'تقرير') ? 'selected' : '' }}>
                    {{ $srv->name }} ({{ number_format($srv->default_price, 0) }} د.ع)
                </option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-warning btn-sm fw-bold text-dark">
            <i class="fas fa-paper-plane me-1"></i> إرسال طلب وصل للكاشير
        </button>
    </form>

    @if(!empty($latestReportPayment))
        @if($latestReportPayment->paid_at)
            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                <i class="fas fa-check-circle me-1"></i> مسدد (وصل #{{ $latestReportPayment->receipt_number }})
            </span>
        @else
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-warning text-dark px-2 py-1">
                    <i class="fas fa-clock me-1"></i> بانتظار الدفع بالكاشير (#{{ $latestReportPayment->id }})
                </span>
                <form method="POST" action="{{ route('statistics.cashier-request.cancel', $latestReportPayment->id) }}" onsubmit="return confirm('هل تريد إلغاء طلب الوصل المعلق؟');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="إلغاء الطلب">
                        <i class="fas fa-times me-1"></i> إلغاء
                    </button>
                </form>
            </div>
        @endif
    @endif
</div>
@if($errors->any())
    <div class="alert alert-danger py-1 px-2 small mt-1 mb-0">{{ $errors->first() }}</div>
@endif
