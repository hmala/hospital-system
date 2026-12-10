@extends('layouts.app')

@section('title', 'تقارير الاستشارية والطوارئ')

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
    .smart-dropdown-list {
        z-index: 1055;
        max-height: 240px;
        overflow-y: auto;
    }
</style>
@endpush

@section('content')
<div class="container-fluid py-2" dir="rtl">
    <!-- الهيدر العلوي -->
    <div class="stats-hero-bar d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
        <div class="d-flex align-items-center gap-2">
            <div class="rounded-2 bg-white bg-opacity-25 p-2 d-flex align-items-center justify-content-center">
                <i class="fas fa-stethoscope fa-lg text-white"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-0 text-white">تقارير الاستشارية والطوارئ</h5>
                <small class="text-white text-opacity-75">التقرير الطبي لمراجعي العيادات الاستشارية وقسم الطوارئ</small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-white text-primary px-2 py-1 rounded-pill fw-bold small">
                <i class="fas fa-layer-group me-1"></i> {{ $episodes->count() }} مراجعة
            </span>
            <a href="{{ route('statistics.index') }}" class="btn btn-light btn-sm fw-bold rounded-pill px-3 py-1">
                <i class="fas fa-arrow-right me-1"></i> التقارير الطبية
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show py-2 px-3 small fw-bold mb-2">
            <i class="fas fa-check-circle me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show py-2 px-3 small fw-bold mb-2">
            <i class="fas fa-exclamation-triangle me-1"></i> {{ session('error') }}
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- شريط البحث والفلترة -->
    <div class="stats-card mb-2">
        <div class="card-body py-2 px-3">
            <form method="GET" action="{{ route('statistics.outpatient-report.index') }}">
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        @include('statistics.partials.patient-search', ['selectedPatient' => $selectedPatient, 'patientId' => $patientId])
                    </div>
                    <div class="col-md-6">
                        @include('statistics.partials.period-filter', ['range' => $range])
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold rounded-2">
                            <i class="fas fa-search me-1"></i> عرض المراجعات
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <!-- قائمة مراجعات الاستشارية والطوارئ -->
        <div class="col-lg-5">
            <div class="stats-card h-100 overflow-hidden d-flex flex-column">
                <div class="py-2 px-3 border-bottom bg-light d-flex justify-content-between align-items-center gap-2">
                    <span class="fw-bold small text-dark">
                        <i class="fas fa-notes-medical text-primary me-1"></i> مراجعات الاستشارية والطوارئ
                    </span>
                    <span class="badge bg-primary rounded-pill">{{ $episodes->count() }}</span>
                </div>
                <div class="p-2 border-bottom bg-white">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light border-0"><i class="fas fa-filter text-muted"></i></span>
                        <input type="text" id="or_quick_filter" class="form-control border-0 bg-light" placeholder="تصفية سريعة باسم المريض أو الطبيب أو القسم...">
                    </div>
                </div>
                <div class="p-2 flex-grow-1" style="max-height: calc(100vh - 260px); min-height: 260px; overflow-y: auto;" id="or_episodes_list">
                    @forelse($episodes as $ep)
                        @php
                            $isSelected = $report
                                && ($report['source_type'] ?? '') === $ep['source_type']
                                && (int) ($report['source_id'] ?? 0) === (int) $ep['source_id'];
                            $badgeClass = $ep['clinic_type'] === 'emergency'
                                ? 'bg-danger-subtle text-danger border-danger-subtle'
                                : 'bg-primary-subtle text-primary border-primary-subtle';
                        @endphp
                        <a href="{{ route('statistics.outpatient-report.index', array_merge(request()->query(), ['patient_id' => $ep['patient_id'], 'source_type' => $ep['source_type'], 'source_id' => $ep['source_id']])) }}"
                           class="d-block text-decoration-none episode-item {{ $isSelected ? 'is-selected' : '' }}"
                           data-source-type="{{ $ep['source_type'] }}"
                           data-source-id="{{ $ep['source_id'] }}"
                           data-fetch-url="{{ route('statistics.outpatient-report.episode', ['sourceType' => $ep['source_type'], 'sourceId' => $ep['source_id']]) }}"
                           data-filter-text="{{ mb_strtolower($ep['patient_name'].' '.$ep['doctor_name'].' '.$ep['clinic_name'].' '.$ep['diagnosis']) }}">
                            <div class="d-flex justify-content-between align-items-center mb-1 gap-2">
                                <strong class="text-dark">{{ $ep['patient_name'] }}</strong>
                                <span class="badge border {{ $badgeClass }} rounded-pill">{{ $ep['source_label'] }}</span>
                            </div>
                            <div class="d-flex flex-wrap gap-3 small text-muted mb-1">
                                <span><i class="fas fa-calendar-day text-primary me-1"></i> {{ $ep['arabic_day'] }} {{ $ep['visit_date_display'] }}</span>
                                <span><i class="fas fa-hospital text-info me-1"></i> {{ $ep['clinic_name'] }}</span>
                            </div>
                            <div class="small text-secondary text-truncate">
                                <i class="fas fa-user-md me-1 text-primary opacity-75"></i>
                                {{ $ep['doctor_name'] ?: 'طبيب غير محدد' }}
                                @if(!empty($ep['diagnosis']))
                                    — {{ $ep['diagnosis'] }}
                                @endif
                            </div>
                        </a>
                    @empty
                        <div class="p-4 text-center text-muted">
                            <i class="fas fa-folder-open fa-2x mb-2 opacity-50"></i>
                            <p class="mb-0 small">لا توجد مراجعات استشارية أو طوارئ ضمن الفترة المحددة.</p>
                            @if($selectedPatient)
                                <p class="small text-primary mt-1 mb-0">يمكنك تعبئة التقرير للمريض المختار مباشرة من النموذج المجاور.</p>
                            @endif
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- معاينة وإعداد التقرير -->
        <div class="col-lg-7">
            <div class="stats-card overflow-hidden">
                <div class="py-2 px-3 border-bottom d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #f8fafc 0%, #eff6ff 100%);">
                    <span class="fw-bold small text-primary">
                        <i class="fas fa-edit me-1"></i> تحرير ومعاينة التقرير الطبي قبل الطباعة
                    </span>
                    @if($report)
                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 small">
                            <i class="fas fa-qrcode me-1"></i> QR موقّع + توقيع مدير المستشفى
                        </span>
                    @endif
                </div>
                <div class="card-body p-3">
                    @php
                        $hasPaidFee = ! empty($latestPaidReportPayment?->paid_at) && empty($latestPaidReportPayment?->voided_at);
                        $hasPendingFee = ! $hasPaidFee && ! empty($latestPendingReportPayment);
                    @endphp

                    <form method="GET" action="{{ route('statistics.outpatient-report.print') }}" target="_blank" id="or_report_form" class="{{ $report ? '' : 'd-none' }}">
                        <input type="hidden" name="patient_id" id="or_patient_id" value="{{ $report['patient_id'] ?? $patientId ?? '' }}">
                        <input type="hidden" name="source_type" id="or_source_type" value="{{ $report['source_type'] ?? 'manual' }}">
                        <input type="hidden" name="source_id" id="or_source_id" value="{{ $report['source_id'] ?? '' }}">

                        <div class="section-pill-title"><i class="fas fa-hashtag"></i> التوثيق الرسمي وبيانات المريض</div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-2">
                                <label class="form-label small fw-bold text-secondary mb-0">العدد</label>
                                <input type="text" name="issue_number" id="or_issue_number" class="form-control form-control-sm" value="{{ $report['issue_number'] ?? '' }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">تاريخ الإصدار</label>
                                <input type="text" name="issue_date" id="or_issue_date" class="form-control form-control-sm" value="{{ $report['issue_date'] ?? now()->format('Y/n/j') }}">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-bold text-secondary mb-0">اسم المريض</label>
                                <input type="text" name="patient_name" id="or_patient_name" class="form-control form-control-sm fw-bold" value="{{ $report['patient_name'] ?? '' }}" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold text-secondary mb-0">الجنس</label>
                                <select name="patient_gender" id="or_patient_gender" class="form-select form-select-sm fw-bold">
                                    <option value="male" {{ ($report['patient_gender'] ?? 'male') === 'male' ? 'selected' : '' }}>ذكر (راجع)</option>
                                    <option value="female" {{ ($report['patient_gender'] ?? 'male') === 'female' ? 'selected' : '' }}>أنثى (راجعت)</option>
                                </select>
                            </div>
                        </div>

                        <div class="section-pill-title mt-1"><i class="fas fa-hospital-user"></i> العيادة والموعد والتشخيص</div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-5">
                                <label class="form-label small fw-bold text-secondary mb-0">العيادة / القسم</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" name="clinic_name" id="or_clinic_name" class="form-control fw-semibold" value="{{ $report['clinic_name'] ?? 'العيادة الاستشارية' }}" required>
                                    <button type="button" class="btn btn-outline-primary quick-clinic-btn" data-clinic="العيادة الاستشارية">استشارية</button>
                                    <button type="button" class="btn btn-outline-danger quick-clinic-btn" data-clinic="الطوارئ">طوارئ</button>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary mb-0">تاريخ المراجعة</label>
                                <input type="date" name="visit_date_iso" id="or_visit_date_iso" class="form-control form-control-sm" value="{{ $report['visit_date_iso'] ?? now()->format('Y-m-d') }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary mb-0">اليوم (تلقائي)</label>
                                <input type="text" name="arabic_day" id="or_arabic_day" class="form-control form-control-sm fw-bold bg-light" value="{{ $report['arabic_day'] ?? '' }}">
                            </div>
                        </div>

                        <div class="section-pill-title mt-1"><i class="fas fa-user-md"></i> الطبيب المعالج والاختصاص (من النظام)</div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-5 position-relative">
                                <label class="form-label small fw-bold text-secondary mb-0">اختيار الطبيب (بحث ذكي)</label>
                                <div class="input-group input-group-sm">
                                    <input type="text"
                                           id="or_doctor_search_input"
                                           name="attending_doctor"
                                           class="form-control fw-bold"
                                           placeholder="ابحث عن الطبيب أو التخصص..."
                                           value="{{ $report['attending_doctor'] ?? ($report['doctor_name'] ?? '') }}"
                                           autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary {{ !empty($report['doctor_name']) ? '' : 'd-none' }}" id="or_doctor_clear_btn" title="مسح">×</button>
                                    <button type="button" class="btn btn-outline-primary" id="or_doctor_toggle_btn" title="عرض الأطباء">▼</button>
                                </div>
                                <input type="hidden" name="doctor_id" id="or_doctor_id_hidden" value="{{ $report['doctor_id'] ?? '' }}">
                                <div id="or_doctor_dropdown" class="list-group position-absolute w-100 shadow d-none smart-dropdown-list"></div>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold text-secondary mb-0">اللقب</label>
                                <select name="doctor_gender" id="or_doctor_gender" class="form-select form-select-sm">
                                    <option value="male" {{ ($report['doctor_gender'] ?? 'male') === 'male' ? 'selected' : '' }}>الدكتور</option>
                                    <option value="female" {{ ($report['doctor_gender'] ?? 'male') === 'female' ? 'selected' : '' }}>الدكتورة</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-bold text-secondary mb-0">الاختصاص</label>
                                <input type="text" name="attending_specialty" id="or_attending_specialty" class="form-control form-control-sm" value="{{ $report['doctor_specialty'] ?? '' }}" placeholder="اختصاص الطبيب">
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-8">
                                <label class="form-label small fw-bold text-secondary mb-0">التشخيص (كتابة يدوية أو تعديل)</label>
                                <input type="text" name="diagnosis" id="or_diagnosis" class="form-control form-control-sm fw-bold" placeholder="اكتب التشخيص الطبي للمريض هنا..." value="{{ $report['diagnosis'] ?? '' }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary mb-0">مدة الإجازة المرضية (اختياري)</label>
                                <input type="text" name="leave_days" id="or_leave_days" class="form-control form-control-sm" placeholder="مثال: 3 أيام" value="{{ $report['leave_days'] ?? '' }}">
                            </div>
                            <div class="col-md-12">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label small fw-bold text-secondary mb-0">النص النهائي للتقرير (يتحدّث تلقائياً وقابل للتعديل)</label>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small" id="or_rebuild_narrative_btn">
                                        <i class="fas fa-sync-alt me-1"></i> إعادة صياغة تلقائية
                                    </button>
                                </div>
                                <textarea name="narrative" id="or_narrative" rows="4" class="form-control form-control-sm" style="line-height: 1.8;">{{ $report['narrative'] ?? '' }}</textarea>
                            </div>
                        </div>

                        <div class="mt-3 pt-2 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <span class="small text-muted"><i class="fas fa-signature me-1"></i> يظهر في التذييل توقيع واحد لمدير المستشفى.</span>
                            <div class="d-flex align-items-center gap-2">
                                <span id="or_paid_badge" class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 {{ $hasPaidFee ? '' : 'd-none' }}">
                                    <i class="fas fa-check-circle me-1"></i> مسدد في المتفرقات (وصل #<span id="or_paid_receipt_no">{{ $latestPaidReportPayment?->receipt_number }}</span>)
                                </span>
                                <button type="submit" id="or_print_submit_btn" class="btn btn-print-official {{ $hasPaidFee ? '' : 'd-none' }}">
                                    <i class="fas fa-print me-1"></i> طباعة التقرير الرسمي (A4)
                                </button>
                            </div>
                        </div>
                    </form>

                    {{-- شريط رسوم المتفرقات عند عدم السداد --}}
                    @if($report)
                        <div id="or_fee_pending_box" class="mt-3 {{ $hasPaidFee ? 'd-none' : '' }}">
                            @if($hasPendingFee)
                                <div class="alert alert-info py-2 px-3 small fw-bold mb-0">
                                    <i class="fas fa-clock me-1"></i>
                                    تم إرسال طلب الوصل #{{ $latestPendingReportPayment->id }} لقسم المتفرقات في الكاشير (الطابق الأرضي). يرجى مراجعة المريض للكاشير لتسديد الرسوم ثم تحديث هذه الصفحة للطباعة.
                                </div>
                            @elseif($reportExtraServices->isNotEmpty())
                                <div class="alert alert-warning py-2 px-3 small mb-2 fw-bold">
                                    <i class="fas fa-cash-register me-1"></i>
                                    يشترط تسديد رسم التقرير في الكاشير (قسم المتفرقات — الطابق الأرضي) قبل الطباعة.
                                    إذا لم يدفع المريض في الكاشير مسبقاً، يمكنك إرسال طلب وصل له من هنا:
                                </div>
                                <form method="POST" action="{{ route('statistics.cashier-request.store') }}" class="row g-2 align-items-end p-2 rounded-3 bg-light border">
                                    @csrf
                                    <input type="hidden" name="patient_id" id="or_cashier_patient_id" value="{{ $report['patient_id'] ?? $patientId }}">
                                    <input type="hidden" name="report_type" value="outpatient_emergency">
                                    <input type="hidden" name="source_type" id="or_cashier_source_type" value="{{ $report['source_type'] ?? 'manual' }}">
                                    <input type="hidden" name="source_id" id="or_cashier_source_id" value="{{ $report['source_id'] ?? '' }}">
                                    <div class="col-md-5">
                                        <label class="form-label small fw-bold mb-0">خدمة التقرير (المتفرقات)</label>
                                        <select name="extra_service_id" class="form-select form-select-sm" required>
                                            @foreach($reportExtraServices as $srv)
                                                <option value="{{ $srv->id }}">{{ $srv->name }} ({{ number_format($srv->default_price, 0) }} د.ع)</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small fw-bold mb-0">تعديل المبلغ (اختياري)</label>
                                        <input type="number" name="custom_amount" min="0" step="250" class="form-control form-control-sm" placeholder="السعر الافتراضي">
                                    </div>
                                    <div class="col-md-4">
                                        <button type="submit" class="btn btn-warning text-dark btn-sm w-100 fw-bold">
                                            <i class="fas fa-paper-plane me-1"></i> إرسال طلب للكاشير (المتفرقات)
                                        </button>
                                    </div>
                                </form>
                            @else
                                <div class="alert alert-warning py-2 px-3 small fw-bold mb-0">
                                    <i class="fas fa-cash-register me-1"></i>
                                    بانتظار تسديد رسوم التقرير في الكاشير (قسم المتفرقات) لتفعيل زر الطباعة.
                                </div>
                            @endif
                        </div>
                    @endif

                    <div id="or_empty_placeholder" class="text-center text-muted py-5 {{ $report ? 'd-none' : '' }}">
                        <div class="rounded-circle bg-light d-inline-flex p-4 mb-3">
                            <i class="fas fa-hand-pointer fa-2x text-primary opacity-50"></i>
                        </div>
                        <h6 class="fw-bold text-dark">اختر مريضاً أو مراجعة للبدء</h6>
                        <p class="small mb-0">ابحث عن اسم المريض من الأعلى أو اختر مراجعة من قائمة الاستشارية والطوارئ على اليمين.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const doctors = @json($doctors);
    const arabicDaysMap = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

    const filterInput = document.getElementById('or_quick_filter');
    if (filterInput) {
        filterInput.addEventListener('input', function() {
            const q = filterInput.value.trim().toLowerCase();
            document.querySelectorAll('#or_episodes_list .episode-item').forEach(function(item) {
                const txt = item.getAttribute('data-filter-text') || '';
                item.classList.toggle('d-none', q !== '' && !txt.includes(q));
            });
        });
    }

    const patientNameEl = document.getElementById('or_patient_name');
    const patientGenderEl = document.getElementById('or_patient_gender');
    const clinicNameEl = document.getElementById('or_clinic_name');
    const visitDateEl = document.getElementById('or_visit_date_iso');
    const arabicDayEl = document.getElementById('or_arabic_day');
    const doctorSearchEl = document.getElementById('or_doctor_search_input');
    const doctorIdEl = document.getElementById('or_doctor_id_hidden');
    const doctorGenderEl = document.getElementById('or_doctor_gender');
    const specialtyEl = document.getElementById('or_attending_specialty');
    const doctorDropdownEl = document.getElementById('or_doctor_dropdown');
    const doctorClearBtn = document.getElementById('or_doctor_clear_btn');
    const doctorToggleBtn = document.getElementById('or_doctor_toggle_btn');
    const diagnosisEl = document.getElementById('or_diagnosis');
    const leaveDaysEl = document.getElementById('or_leave_days');
    const narrativeEl = document.getElementById('or_narrative');
    const rebuildBtn = document.getElementById('or_rebuild_narrative_btn');

    let narrativeManuallyEdited = false;

    function formatDisplayDate(iso) {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso || '';
        const parts = iso.split('-');
        return `${parts[0]}/${parseInt(parts[1], 10)}/${parseInt(parts[2], 10)}`;
    }

    function computeArabicDay(iso) {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
        const d = new Date(iso + 'T12:00:00');
        if (isNaN(d.getTime())) return '';
        return arabicDaysMap[d.getDay()] || '';
    }

    function buildNarrativeText() {
        const pName = (patientNameEl?.value || '').trim();
        const isFemale = (patientGenderEl?.value || 'male') === 'female';
        const clinic = (clinicNameEl?.value || '').trim();
        const docRaw = (doctorSearchEl?.value || '').trim().replace(/^(د\.|د|الدكتور|الدكتورة)\s+/u, '');
        const docPrefix = (doctorGenderEl?.value || 'male') === 'female' ? 'الدكتورة' : 'الدكتور';
        const docPhrase = docRaw ? `${docPrefix} ${docRaw}` : '';
        const dayName = (arabicDayEl?.value || '').trim();
        const dateDisplay = formatDisplayDate(visitDateEl?.value || '');
        const diag = (diagnosisEl?.value || '').trim() || '......';
        const leave = (leaveDaysEl?.value || '').trim();

        const visitVerb = isFemale ? 'راجعت المريضة' : 'راجع المريض';
        const sufferPhrase = isFemale ? 'وكانت تعاني من' : 'وكان يعاني من';
        const leaveVerb = isFemale ? 'وتمنح' : 'ويمنح';
        const clinicPhrase = clinic ? `مستشفانا ${clinic}` : 'مستشفانا';
        const datePhrase = dayName ? `يوم ${dayName} المصادف ${dateDisplay}` : `المصادف ${dateDisplay}`;

        const line1 = `${visitVerb} ${pName} ${clinicPhrase}`.trim();
        const line2 = [docPhrase, datePhrase, sufferPhrase, diag].filter(Boolean).join(' ');
        let text = `${line1}\n${line2}`;
        if (leave) {
            text += `\n${leaveVerb} إجازة لمدة ( ${leave} ) من تاريخ المراجعة`;
        }
        return text;
    }

    function syncNarrativeIfAuto() {
        if (!narrativeEl || narrativeManuallyEdited) return;
        narrativeEl.value = buildNarrativeText();
    }

    if (narrativeEl) {
        narrativeEl.addEventListener('input', function() {
            narrativeManuallyEdited = true;
        });
    }

    if (rebuildBtn && narrativeEl) {
        rebuildBtn.addEventListener('click', function() {
            narrativeManuallyEdited = false;
            narrativeEl.value = buildNarrativeText();
        });
    }

    if (visitDateEl && arabicDayEl) {
        visitDateEl.addEventListener('change', function() {
            const dName = computeArabicDay(visitDateEl.value);
            if (dName) arabicDayEl.value = dName;
            syncNarrativeIfAuto();
        });
    }

    [patientNameEl, patientGenderEl, clinicNameEl, arabicDayEl, doctorSearchEl, doctorGenderEl, diagnosisEl, leaveDaysEl].forEach(el => {
        if (!el) return;
        const evt = el.tagName === 'SELECT' ? 'change' : 'input';
        el.addEventListener(evt, syncNarrativeIfAuto);
    });

    document.querySelectorAll('.quick-clinic-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            if (clinicNameEl) {
                clinicNameEl.value = this.getAttribute('data-clinic') || '';
                syncNarrativeIfAuto();
            }
        });
    });

    // ICD-10 Style Searchable Doctor Selector
    function renderDoctorList(query) {
        if (!doctorDropdownEl) return;
        const q = (query || '').trim().toLowerCase();
        const filtered = doctors.filter(d => {
            if (!q) return true;
            return (d.name || '').toLowerCase().includes(q) || (d.specialization || '').toLowerCase().includes(q);
        }).slice(0, 30);

        doctorDropdownEl.innerHTML = '';
        if (!filtered.length) {
            doctorDropdownEl.innerHTML = '<div class="list-group-item small text-muted">لا توجد نتائج مطابقة</div>';
        } else {
            filtered.forEach(doc => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'list-group-item list-group-item-action text-end small d-flex justify-content-between align-items-center';
                btn.innerHTML = `<strong>${doc.name}</strong><span class="badge bg-light text-secondary border">${doc.specialization || 'عام'}</span>`;
                btn.addEventListener('click', function() {
                    if (doctorIdEl) doctorIdEl.value = doc.id;
                    if (doctorSearchEl) doctorSearchEl.value = doc.name;
                    if (doctorGenderEl) doctorGenderEl.value = doc.gender || 'male';
                    if (specialtyEl) specialtyEl.value = doc.specialization || '';
                    if (doctorClearBtn) doctorClearBtn.classList.remove('d-none');
                    doctorDropdownEl.classList.add('d-none');
                    syncNarrativeIfAuto();
                });
                doctorDropdownEl.appendChild(btn);
            });
        }
        doctorDropdownEl.classList.remove('d-none');
    }

    if (doctorSearchEl && doctorDropdownEl) {
        doctorSearchEl.addEventListener('input', function() {
            if (doctorIdEl) doctorIdEl.value = '';
            if (doctorClearBtn) doctorClearBtn.classList.toggle('d-none', !this.value.trim());
            renderDoctorList(this.value);
        });
        doctorSearchEl.addEventListener('focus', function() {
            renderDoctorList(this.value);
        });
    }

    if (doctorToggleBtn && doctorDropdownEl) {
        doctorToggleBtn.addEventListener('click', function() {
            if (doctorDropdownEl.classList.contains('d-none')) {
                renderDoctorList(doctorSearchEl?.value || '');
            } else {
                doctorDropdownEl.classList.add('d-none');
            }
        });
    }

    if (doctorClearBtn && doctorSearchEl) {
        doctorClearBtn.addEventListener('click', function() {
            doctorSearchEl.value = '';
            if (doctorIdEl) doctorIdEl.value = '';
            if (specialtyEl) specialtyEl.value = '';
            doctorClearBtn.classList.add('d-none');
            doctorDropdownEl?.classList.add('d-none');
            syncNarrativeIfAuto();
        });
    }

    document.addEventListener('click', function(e) {
        if (doctorDropdownEl && !e.target.closest('#or_doctor_search_input') && !e.target.closest('#or_doctor_dropdown') && !e.target.closest('#or_doctor_toggle_btn')) {
            doctorDropdownEl.classList.add('d-none');
        }
    });
});
</script>
@endpush
@endsection
