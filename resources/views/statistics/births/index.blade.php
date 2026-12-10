@extends('layouts.app')

@section('title', 'سجل وإحصائيات الولادات والتواصل مع الأهل')

@section('content')
@php
    $summary = $registry['summary'];
    $rows = $registry['rows'];
@endphp
<div class="container-fluid py-3" dir="rtl">
    <!-- الهيدر العلوي -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 p-3 rounded-4 text-white shadow-sm" style="background: linear-gradient(135deg, #be185d 0%, #db2777 100%);">
        <div class="d-flex align-items-center gap-2">
            <div class="rounded-3 bg-white bg-opacity-25 p-2 d-flex align-items-center justify-content-center">
                <i class="fas fa-baby fa-lg text-white"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-0 text-white">سجل وإحصائيات الولادات والتواصل مع الأهل</h5>
                <small class="text-white text-opacity-75">إحصاء الولادات (القيصرية والطبيعية) والمواليد مع أرقام ذويهم ومتابعة التواصل</small>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="{{ route('statistics.births.print', request()->query()) }}" target="_blank" class="btn btn-dark btn-sm fw-bold rounded-pill px-3">
                <i class="fas fa-print me-1"></i> طباعة رسمية
            </a>
            @can('export statistics')
                <a href="{{ route('statistics.births.export', request()->query()) }}" class="btn btn-light btn-sm fw-bold rounded-pill px-3 text-danger">
                    <i class="fas fa-file-excel me-1"></i> Excel
                </a>
            @endcan
            <a href="{{ route('statistics.index') }}" class="btn btn-light btn-sm fw-bold rounded-pill px-3">
                <i class="fas fa-arrow-right me-1"></i> بوابة الإحصاء
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show py-2 px-3 small fw-bold mb-3">
            <i class="fas fa-check-circle me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- بطاقات الإحصاء الفورية -->
    <div class="row g-2 mb-3">
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm h-100 bg-primary bg-opacity-10">
                <div class="card-body py-2 px-3">
                    <div class="small fw-bold text-primary">إجمالي الولادات (الأمهات)</div>
                    <div class="fs-4 fw-bold text-dark">{{ $summary['total_deliveries'] }}</div>
                    <div class="small text-muted">قيصرية: <strong>{{ $summary['cesarean_count'] }}</strong> | طبيعية: <strong>{{ $summary['natural_count'] }}</strong></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm h-100 bg-info bg-opacity-10">
                <div class="card-body py-2 px-3">
                    <div class="small fw-bold text-info">إجمالي المواليد (الأطفال)</div>
                    <div class="fs-4 fw-bold text-dark">{{ $summary['total_babies'] }}</div>
                    <div class="small text-muted">ذكور: <strong>{{ $summary['male_babies'] }}</strong> | إناث: <strong>{{ $summary['female_babies'] }}</strong> | أحياء: <strong>{{ $summary['live_babies'] }}</strong></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm h-100 bg-warning bg-opacity-10">
                <div class="card-body py-2 px-3">
                    <div class="small fw-bold text-warning">بانتظار التواصل مع الأهل</div>
                    <div class="fs-4 fw-bold text-dark">{{ $summary['pending_contact_count'] }}</div>
                    <div class="small text-muted">لا يوجد رد: <strong>{{ $summary['no_answer_count'] }}</strong></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card border-0 shadow-sm h-100 bg-success bg-opacity-10">
                <div class="card-body py-2 px-3">
                    <div class="small fw-bold text-success">تم التواصل مع الأهل</div>
                    <div class="fs-4 fw-bold text-success">{{ $summary['contacted_count'] }}</div>
                    <div class="small text-muted">موثق من قبل كادر الإحصاء</div>
                </div>
            </div>
        </div>
    </div>

    <!-- شريط الفلترة -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <form method="GET" action="{{ route('statistics.births.index') }}">
                <div class="row g-2 align-items-end">
                    <div class="col-lg-5">
                        @include('statistics.partials.period-filter', ['range' => $range])
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-bold mb-1">نوع الولادة</label>
                        <select name="delivery_mode" class="form-select form-select-sm">
                            <option value="all" {{ ($filters['delivery_mode'] ?? 'all') === 'all' ? 'selected' : '' }}>الكل</option>
                            <option value="cesarean" {{ ($filters['delivery_mode'] ?? '') === 'cesarean' ? 'selected' : '' }}>عملية قيصرية</option>
                            <option value="natural" {{ ($filters['delivery_mode'] ?? '') === 'natural' ? 'selected' : '' }}>ولادة طبيعية</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-bold mb-1">حالة التواصل</label>
                        <select name="contact_status" class="form-select form-select-sm">
                            <option value="all" {{ ($filters['contact_status'] ?? 'all') === 'all' ? 'selected' : '' }}>الكل</option>
                            <option value="pending" {{ ($filters['contact_status'] ?? '') === 'pending' ? 'selected' : '' }}>بانتظار التواصل</option>
                            <option value="contacted" {{ ($filters['contact_status'] ?? '') === 'contacted' ? 'selected' : '' }}>تم التواصل</option>
                            <option value="no_answer" {{ ($filters['contact_status'] ?? '') === 'no_answer' ? 'selected' : '' }}>لا يوجد رد</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-bold mb-1">بحث (الأم / الهاتف / الطبيب)</label>
                        <input type="text" name="q" class="form-control form-control-sm" value="{{ $filters['q'] ?? '' }}" placeholder="اسم أو رقم هاتف...">
                    </div>
                    <div class="col-lg-1 col-md-12">
                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold">عرض</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- جدول الولادات -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
            <span class="fw-bold small text-dark"><i class="fas fa-list-alt text-danger me-1"></i> سجل الولادات والمواليد</span>
            <span class="badge bg-secondary">{{ $rows->count() }} حالة</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>التاريخ والوقت</th>
                        <th>اسم الأم والطبيب</th>
                        <th class="text-center">نوع الولادة</th>
                        <th>المواليد والحالة</th>
                        <th>أرقام التواصل مع الأهل</th>
                        <th class="text-center">حالة التواصل</th>
                        <th class="text-center">إجراء</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $contactBadge = match($row['contact_status']) {
                                'contacted' => 'bg-success',
                                'no_answer' => 'bg-danger',
                                default => 'bg-warning text-dark',
                            };
                        @endphp
                        <tr class="small">
                            <td class="font-monospace">
                                <div class="fw-bold">{{ $row['delivery_date_display'] }}</div>
                                <small class="text-muted">{{ $row['delivery_time'] }}</small>
                            </td>
                            <td>
                                <div class="fw-bold text-dark">{{ $row['mother_name'] }}</div>
                                <small class="text-muted"><i class="fas fa-user-md me-1"></i>{{ $row['doctor_name'] }}</small>
                            </td>
                            <td class="text-center">
                                <span class="badge {{ $row['delivery_mode'] === 'natural' ? 'bg-info-subtle text-info border border-info-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' }}">
                                    {{ $row['delivery_mode_label'] }}
                                </span>
                                <div class="small text-muted mt-1">{{ $row['observation_status_label'] }}</div>
                            </td>
                            <td>
                                <div class="fw-bold text-dark mb-1">{{ $row['babies_count'] }} مولود</div>
                                @foreach($row['babies'] as $b)
                                    <div class="text-muted" style="font-size: 0.78rem;">
                                        • {{ $b['born_name'] }} ({{ $b['gender_label'] }}@if(!empty($b['weight_grams'])) - {{ $b['weight_grams'] }} جم@endif)
                                        <span class="badge bg-light text-dark border">{{ $b['disposition_label'] }}</span>
                                    </div>
                                @endforeach
                            </td>
                            <td>
                                @if(!empty($row['phones_list']))
                                    @foreach($row['phones_list'] as $ph)
                                        <div class="d-flex align-items-center gap-1 mb-1">
                                            <span class="badge bg-light text-secondary border">{{ $ph['label'] }}</span>
                                            <a href="tel:{{ $ph['number'] }}" class="fw-bold font-monospace text-decoration-none" dir="ltr">{{ $ph['number'] }}</a>
                                        </div>
                                    @endforeach
                                @else
                                    <span class="text-muted">لا يوجد رقم مسجل</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <span class="badge {{ $contactBadge }}">{{ $row['contact_status_label'] }}</span>
                                @if(!empty($row['contacted_at']))
                                    <div class="text-muted mt-1" style="font-size: 0.74rem;">{{ $row['contacted_at'] }}</div>
                                @endif
                                @if(!empty($row['followup_notes']))
                                    <div class="text-secondary mt-1" style="font-size: 0.76rem;">{{ $row['followup_notes'] }}</div>
                                @endif
                            </td>
                            <td class="text-center">
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm py-1 px-2 fw-bold btn-open-followup"
                                        data-source-type="{{ $row['source_type'] }}"
                                        data-source-id="{{ $row['source_id'] }}"
                                        data-patient-id="{{ $row['patient_id'] }}"
                                        data-mother="{{ $row['mother_name'] }}"
                                        data-phone="{{ $row['primary_phone'] }}"
                                        data-status="{{ $row['contact_status'] }}"
                                        data-notes="{{ $row['followup_notes'] }}">
                                    <i class="fas fa-phone-alt me-1"></i> توثيق التواصل
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">لا توجد حالات ولادة مسجلة ضمن الفترة المحددة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- مودال توثيق التواصل مع الأهل -->
<div class="modal fade" id="birthFollowupModal" tabindex="-1" aria-hidden="true" dir="rtl">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold"><i class="fas fa-phone-volume me-1"></i> توثيق التواصل مع ذوي الولادة</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('statistics.births.followup') }}">
                @csrf
                <input type="hidden" name="source_type" id="bf_source_type">
                <input type="hidden" name="source_id" id="bf_source_id">
                <input type="hidden" name="patient_id" id="bf_patient_id">
                <div class="modal-body">
                    <div class="mb-2 small">
                        <strong>الأم:</strong> <span id="bf_mother_name" class="text-primary fw-bold"></span>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">حالة التواصل</label>
                        <select name="contact_status" id="bf_contact_status" class="form-select form-select-sm" required>
                            <option value="contacted">تم التواصل مع الأهل</option>
                            <option value="no_answer">لا يوجد رد</option>
                            <option value="pending">بانتظار التواصل</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">رقم الهاتف المستخدم</label>
                        <input type="text" name="contact_phone_used" id="bf_contact_phone" class="form-control form-control-sm" dir="ltr">
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-bold">ملاحظات الإحصاء</label>
                        <textarea name="notes" id="bf_notes" rows="2" class="form-control form-control-sm" placeholder="مثال: تم تبليغ الأب بمراجعة الإحصاء لإكمال شهادة الولادة..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">إغلاق</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold">حفظ التوثيق</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const modalEl = document.getElementById('birthFollowupModal');
    if (!modalEl || typeof bootstrap === 'undefined') return;
    const modal = new bootstrap.Modal(modalEl);

    document.querySelectorAll('.btn-open-followup').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('bf_source_type').value = this.dataset.sourceType || '';
            document.getElementById('bf_source_id').value = this.dataset.sourceId || '';
            document.getElementById('bf_patient_id').value = this.dataset.patientId || '';
            document.getElementById('bf_mother_name').textContent = this.dataset.mother || '';
            document.getElementById('bf_contact_phone').value = this.dataset.phone || '';
            document.getElementById('bf_contact_status').value = this.dataset.status === 'no_answer' ? 'no_answer' : (this.dataset.status === 'pending' ? 'contacted' : this.dataset.status);
            document.getElementById('bf_notes').value = this.dataset.notes || '';
            modal.show();
        });
    });
});
</script>
@endpush
@endsection
