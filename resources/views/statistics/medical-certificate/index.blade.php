@extends('layouts.app')

@section('title', 'التقرير الطبي (شهادة دخول وخروج)')

@push('styles')
<style>
    .stats-hero-bar {
        background: linear-gradient(135deg, #005a9c 0%, #0284c7 100%);
        border-radius: 12px;
        color: #ffffff;
        padding: 0.65rem 1rem;
        box-shadow: 0 6px 16px rgba(0, 90, 156, 0.16);
    }
    .stats-card {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        background: #ffffff;
    }
    .episode-item {
        border: 1px solid #f1f5f9;
        border-radius: 10px !important;
        margin-bottom: 5px;
        padding: 7px 10px;
        transition: all 0.15s ease;
        background: #ffffff;
        color: #0f172a;
        font-size: 0.84rem;
    }
    .episode-item:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
    }
    .episode-item.is-selected {
        background: linear-gradient(135deg, #eff6ff 0%, #e0f2fe 100%);
        border-color: #0284c7;
        border-right: 4px solid #005a9c !important;
        box-shadow: 0 2px 8px rgba(2, 132, 199, 0.1);
    }
    .section-pill-title {
        font-size: 0.76rem;
        font-weight: 800;
        color: #005a9c;
        background: #f0f9ff;
        border: 1px solid #bae6fd;
        padding: 2px 10px;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-bottom: 6px;
    }
    .btn-print-official {
        background: linear-gradient(135deg, #005a9c 0%, #0369a1 100%);
        color: #ffffff;
        border: none;
        border-radius: 8px;
        padding: 7px 18px;
        font-size: 0.88rem;
        font-weight: 800;
        box-shadow: 0 4px 12px rgba(0, 90, 156, 0.22);
        transition: all 0.18s ease;
    }
    .btn-print-official:hover {
        color: #ffffff;
        transform: translateY(-1px);
        box-shadow: 0 8px 20px rgba(0, 90, 156, 0.32);
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-2" dir="rtl">
    <!-- الهيدر العلوي -->
    <div class="stats-hero-bar d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
        <div class="d-flex align-items-center gap-2">
            <div class="rounded-2 bg-white bg-opacity-25 p-2 d-flex align-items-center justify-content-center">
                <i class="fas fa-file-medical-alt fa-lg text-white"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-0 text-white">التقرير الطبي (شهادة دخول وخروج)</h5>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-white text-primary px-2 py-1 rounded-pill fw-bold small">
                <i class="fas fa-layer-group me-1"></i> {{ $episodes->count() }} حالة
            </span>
            <a href="{{ route('statistics.index') }}" class="btn btn-light btn-sm fw-bold rounded-pill px-3 py-1">
                <i class="fas fa-arrow-right me-1"></i> بوابة الإحصاء
            </a>
        </div>
    </div>

    <!-- شريط البحث والفلترة -->
    <div class="stats-card mb-2">
        <div class="card-body py-2 px-3">
            <form method="GET" action="{{ route('statistics.medical-certificate.index') }}">
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        @include('statistics.partials.patient-search', ['selectedPatient' => $selectedPatient, 'patientId' => $patientId])
                    </div>
                    <div class="col-md-6">
                        @include('statistics.partials.period-filter', ['range' => $range])
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold rounded-2">
                            <i class="fas fa-search me-1"></i> عرض الحالات
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <!-- قائمة الحالات -->
        <div class="col-lg-5">
            <div class="stats-card h-100 overflow-hidden d-flex flex-column">
                <div class="py-2 px-3 border-bottom bg-light d-flex justify-content-between align-items-center gap-2">
                    <span class="fw-bold small text-dark">
                        <i class="fas fa-list-ul text-primary me-1"></i> حالات الدخول / العمليات
                    </span>
                    <span class="badge bg-primary rounded-pill">{{ $episodes->count() }}</span>
                </div>
                <div class="p-2 border-bottom bg-white">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light border-0"><i class="fas fa-filter text-muted"></i></span>
                        <input type="text" id="mc_quick_filter" class="form-control border-0 bg-light" placeholder="تصفية سريعة باسم المريض أو الطبيب...">
                    </div>
                </div>
                <div class="p-2 flex-grow-1" style="max-height: calc(100vh - 250px); min-height: 260px; overflow-y: auto;" id="mc_episodes_list">
                    @forelse($episodes as $ep)
                        @php
                            $isSelected = $certificate && $certificate['source_type'] === $ep['source_type'] && (int) $certificate['source_id'] === (int) $ep['source_id'];
                            $badgeClass = match($ep['source_type']) {
                                'surgery' => 'bg-primary-subtle text-primary border-primary-subtle',
                                'bed' => 'bg-info-subtle text-info border-info-subtle',
                                'nicu' => 'bg-purple-subtle text-dark border-secondary-subtle',
                                default => 'bg-secondary-subtle text-secondary',
                            };
                        @endphp
                        <a href="{{ route('statistics.medical-certificate.index', array_merge(request()->query(), ['source_type' => $ep['source_type'], 'source_id' => $ep['source_id']])) }}"
                           class="d-block text-decoration-none episode-item {{ $isSelected ? 'is-selected' : '' }}"
                           data-source-type="{{ $ep['source_type'] }}"
                           data-source-id="{{ $ep['source_id'] }}"
                           data-fetch-url="{{ route('statistics.medical-certificate.episode', ['sourceType' => $ep['source_type'], 'sourceId' => $ep['source_id']]) }}"
                           data-filter-text="{{ mb_strtolower($ep['patient_name'] . ' ' . $ep['doctor_name'] . ' ' . $ep['diagnosis'] . ' ' . $ep['source_label']) }}">
                            <div class="d-flex justify-content-between align-items-center mb-1 gap-2">
                                <strong class="text-dark">{{ $ep['patient_name'] }}</strong>
                                <div class="d-flex align-items-center gap-1">
                                    @if(!($ep['is_settled'] ?? true))
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill">غير مسدد</span>
                                    @endif
                                    <span class="badge border {{ $badgeClass }} rounded-pill">{{ $ep['source_label'] }}</span>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-3 small text-muted mb-1">
                                <span><i class="fas fa-sign-in-alt text-success me-1"></i> {{ $ep['entry_date'] ?: '—' }}</span>
                                <span><i class="fas fa-sign-out-alt text-danger me-1"></i> {{ $ep['exit_date'] ?: '—' }}</span>
                            </div>
                            <div class="small text-secondary text-truncate">
                                <i class="fas fa-stethoscope me-1 text-primary opacity-75"></i>
                                {{ $ep['diagnosis'] ?: 'بدون تشخيص مسجل' }} — <span class="fw-semibold">{{ $ep['doctor_name'] }}</span>
                            </div>
                        </a>
                    @empty
                        <div class="p-5 text-center text-muted">
                            <i class="fas fa-folder-open fa-2x mb-2 opacity-50"></i>
                            <p class="mb-0">لا توجد حالات دخول أو عمليات مطابقة ضمن الفترة المحددة.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- معاينة وتنقيح الشهادة -->
        <div class="col-lg-7">
            <div class="stats-card overflow-hidden">
                <div class="py-2 px-3 border-bottom d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #f8fafc 0%, #eff6ff 100%);">
                    <span class="fw-bold small text-primary">
                        <i class="fas fa-edit me-1"></i> معاينة وتنقيح الشهادة قبل الطباعة
                    </span>
                    @if($certificate)
                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 small">
                            <i class="fas fa-qrcode me-1"></i> QR موقّع
                        </span>
                    @endif
                </div>
                <div class="card-body p-3" id="mc_editor_body">
                    <form method="GET" action="{{ route('statistics.medical-certificate.print') }}" target="_blank" id="mc_certificate_form" class="{{ $certificate ? '' : 'd-none' }}">
                        <input type="hidden" name="source_type" value="{{ $certificate['source_type'] ?? '' }}">
                        <input type="hidden" name="source_id" value="{{ $certificate['source_id'] ?? '' }}">

                        <div class="section-pill-title"><i class="fas fa-hashtag"></i> التوثيق الرسمي والمريض</div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">العدد</label>
                                <input type="text" name="issue_number" class="form-control form-control-sm" value="{{ $certificate['issue_number'] ?? '' }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">التاريخ</label>
                                <input type="text" name="issue_date" class="form-control form-control-sm" value="{{ $certificate['issue_date'] ?? '' }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-secondary mb-0">اسم المريض</label>
                                <input type="text" name="patient_name" class="form-control form-control-sm fw-bold" value="{{ $certificate['patient_name'] ?? '' }}" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">تاريخ الدخول</label>
                                <input type="text" name="entry_date" class="form-control form-control-sm" value="{{ $certificate['entry_date'] ?? '' }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">تاريخ الخروج</label>
                                <input type="text" name="exit_date" class="form-control form-control-sm" value="{{ $certificate['exit_date'] ?? '' }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary mb-0">التشخيص</label>
                                <input type="text" name="diagnosis" class="form-control form-control-sm" value="{{ $certificate['diagnosis'] ?? '' }}">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold text-secondary mb-0">مدة الإجازة المرضية</label>
                                <input type="text" name="leave_days" id="mc_leave_days" class="form-control form-control-sm" placeholder="مثال: 7 أيام" value="{{ $certificate['leave_days'] ?? '' }}">
                            </div>
                            <div class="col-md-12">
                                <label class="form-label small fw-bold text-secondary mb-0">الكليشة والتفاصيل تحت التشخيص (تظهر في الشهادة)</label>
                                <textarea name="narrative" id="mc_narrative" rows="2" class="form-control form-control-sm" placeholder="تفاصيل إضافية إن وجدت...">{{ $certificate['narrative'] ?? '' }}</textarea>
                            </div>
                        </div>

                        <div class="section-pill-title"><i class="fas fa-user-md"></i> الفريق الطبي</div>
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">الطبيب المعالج</label>
                                <input type="text" name="attending_doctor" class="form-control form-control-sm" value="{{ $certificate['attending_doctor'] ?? '' }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">الاختصاص</label>
                                <input type="text" name="attending_specialty" class="form-control form-control-sm" value="{{ $certificate['attending_specialty'] ?? '' }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">الدكتور الثاني / التخدير</label>
                                <input type="text" name="secondary_doctor" class="form-control form-control-sm" value="{{ $certificate['secondary_doctor'] ?? '' }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">الاختصاص</label>
                                <input type="text" name="secondary_specialty" class="form-control form-control-sm" value="{{ $certificate['secondary_specialty'] ?? '' }}">
                            </div>
                        </div>

                        @php
                            $isCertSettled = (bool) ($certificate['is_settled'] ?? true);
                            $hasPaidCertReportFee = ! empty($latestReportPayment?->paid_at) && empty($latestReportPayment?->voided_at);
                        @endphp
                        <div class="mt-3 pt-2 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <span class="small text-muted"><i class="fas fa-info-circle me-1"></i> التعديلات للطباعة فقط.</span>
                            <div class="d-flex align-items-center gap-2">
                                @if($hasPaidCertReportFee)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                        <i class="fas fa-check-circle me-1"></i> مسدد (وصل #{{ $latestReportPayment->receipt_number }})
                                    </span>
                                @endif
                                <button type="submit" id="mc_print_submit_btn" class="btn btn-print-official {{ ($isCertSettled && $hasPaidCertReportFee) ? '' : 'd-none' }}">
                                    <i class="fas fa-print me-1"></i> طباعة الشهادة الرسمية (A4)
                                </button>
                            </div>
                        </div>
                    </form>

                    <div id="mc_unpaid_alert" class="alert alert-danger py-2 px-3 small fw-bold mt-2 mb-0 {{ $isCertSettled ? 'd-none' : '' }}">
                        <i class="fas fa-exclamation-triangle me-1"></i>
                        لا يمكن إرسال طلب إصدار تقرير أو طباعته لأن المريض غير مسدّد للمستحقات التي بذمته في الكاشير.
                    </div>

                    <div id="mc_report_fee_pending_alert" class="alert alert-warning py-2 px-3 small fw-bold mt-2 mb-0 {{ ($isCertSettled && ! $hasPaidCertReportFee) ? '' : 'd-none' }}">
                        <i class="fas fa-cash-register me-1"></i>
                        بانتظار تسديد رسوم إصدار التقرير في الكاشير لتفعيل زر الطباعة.
                    </div>

                    <div id="mc_empty_placeholder" class="text-center text-muted py-5 {{ $certificate ? 'd-none' : '' }}">
                        <div class="rounded-circle bg-light d-inline-flex p-4 mb-3">
                            <i class="fas fa-hand-pointer fa-2x text-primary opacity-50"></i>
                        </div>
                        <h6 class="fw-bold text-dark">لم يتم اختيار حالة بعد</h6>
                        <p class="small mb-0">اختر حالة من القائمة على اليمين لمعاينة الشهادة وتنقيحها وطباعتها.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const filterInput = document.getElementById('mc_quick_filter');
    if (filterInput) {
        filterInput.addEventListener('input', function() {
            const q = filterInput.value.trim().toLowerCase();
            document.querySelectorAll('#mc_episodes_list .episode-item').forEach(function(item) {
                const txt = item.getAttribute('data-filter-text') || '';
                item.classList.toggle('d-none', q !== '' && !txt.includes(q));
            });
        });
    }

    const form = document.getElementById('mc_certificate_form');
    const emptyBox = document.getElementById('mc_empty_placeholder');
    const listEl = document.getElementById('mc_episodes_list');
    const episodesMap = @json($episodes->keyBy(fn ($ep) => $ep['source_type'] . ':' . $ep['source_id']));
    const hasPaidCertReportFee = @json(! empty($latestReportPayment?->paid_at) && empty($latestReportPayment?->voided_at));

    const leaveDaysInput = document.getElementById('mc_leave_days');
    const narrativeInput = document.getElementById('mc_narrative');
    if (leaveDaysInput && narrativeInput) {
        leaveDaysInput.addEventListener('input', function() {
            const val = leaveDaysInput.value.trim() || '......';
            narrativeInput.value = narrativeInput.value.replace(/(ويُمنح له إجازة مرضية لمدة \()([^)]*)(\))/, '$1' + val + '$3');
        });
    }

    if (listEl && form) {
        listEl.addEventListener('click', function(e) {
            const item = e.target.closest('.episode-item');
            if (!item) return;

            const key = (item.getAttribute('data-source-type') || '') + ':' + (item.getAttribute('data-source-id') || '');
            const data = episodesMap[key];
            if (!data) return;

            e.preventDefault();
            listEl.querySelectorAll('.episode-item').forEach(el => el.classList.remove('is-selected'));
            item.classList.add('is-selected');

            Object.keys(data).forEach(k => {
                const field = form.elements.namedItem(k);
                if (field) field.value = data[k] ?? '';
            });
            const cashierPatInput = document.getElementById('mc_cashier_patient_id');
            if (cashierPatInput && data.patient_id) {
                cashierPatInput.value = data.patient_id;
            }
            const cashierTypeInput = document.getElementById('mc_cashier_source_type');
            const cashierIdInput = document.getElementById('mc_cashier_source_id');
            if (cashierTypeInput) cashierTypeInput.value = data.source_type ?? '';
            if (cashierIdInput) cashierIdInput.value = data.source_id ?? '';

            const isSettled = Boolean(data.is_settled);
            const unpaidAlert = document.getElementById('mc_unpaid_alert');
            const reportFeeAlert = document.getElementById('mc_report_fee_pending_alert');
            const printBtn = document.getElementById('mc_print_submit_btn');
            if (unpaidAlert) unpaidAlert.classList.toggle('d-none', isSettled);
            if (reportFeeAlert) reportFeeAlert.classList.toggle('d-none', !(isSettled && !hasPaidCertReportFee));
            if (printBtn) printBtn.classList.toggle('d-none', !(isSettled && hasPaidCertReportFee));

            form.classList.remove('d-none');
            if (emptyBox) emptyBox.classList.add('d-none');

            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, '', item.getAttribute('href'));
            }
        });
    }
});
</script>
@endpush
@endsection
