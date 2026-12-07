@extends('layouts.app')

@section('title', 'قائمة العمليات اليومية — الإحصاء')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <!-- الهيدر العلوي -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 p-3 rounded-4 text-white shadow-sm" style="background: linear-gradient(135deg, #047857 0%, #059669 100%);">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-procedures fa-lg"></i>
            <div>
                <h5 class="fw-bold mb-0 text-white">
                    قائمة العمليات
                    @if($range['from']->isSameDay($range['to']))
                        ليوم {{ $range['from']->format('d/m/Y') }}
                    @else
                        للفترة {{ $range['from']->format('d/m/Y') }} — {{ $range['to']->format('d/m/Y') }}
                    @endif
                </h5>
                <small class="text-white text-opacity-75">العمليات الجراحية والإجراءات المرفقة (إنعاش / PCA / عمليات إضافية)</small>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge bg-white text-success px-3 py-2 rounded-pill fw-bold">
                عدد العمليات: {{ $report['total_count'] }}
            </span>
            <a href="{{ route('statistics.daily-surgeries.print', request()->query()) }}" target="_blank" class="btn btn-dark btn-sm fw-bold rounded-pill px-3">
                <i class="fas fa-print me-1"></i> طباعة رسمية
            </a>
            @can('export statistics')
                <a href="{{ route('statistics.daily-surgeries.export', request()->query()) }}" class="btn btn-light btn-sm fw-bold rounded-pill px-3 text-success">
                    <i class="fas fa-file-excel me-1"></i> Excel
                </a>
            @endcan
        </div>
    </div>

    <!-- الفلتر -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <form method="GET" action="{{ route('statistics.daily-surgeries.index') }}">
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        @include('statistics.partials.period-filter', ['range' => $range])
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold mb-1">الطبيب الجراح</label>
                        <select name="doctor_id" class="form-select form-select-sm">
                            <option value="">جميع الأطباء</option>
                            @foreach($report['doctors'] as $doc)
                                <option value="{{ $doc->id }}" {{ (int)$doctorId === (int)$doc->id ? 'selected' : '' }}>
                                    {{ $doc->user?->name ?? 'طبيب #'.$doc->id }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">بحث سريع بالجدول</label>
                        <input type="text" id="ds_quick_search" class="form-control form-control-sm" placeholder="مريض / غرفة / عملية...">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-success btn-sm w-100 fw-bold">عرض</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- جدول العمليات -->
    <div class="card border-0 shadow-sm">
        <div class="table-responsive" style="max-height: calc(100vh - 265px); overflow-y: auto;">
            <table class="table table-bordered table-hover align-middle mb-0">
                <thead class="table-light sticky-top small text-center">
                    <tr>
                        <th style="width: 100px;">ت الخروج</th>
                        <th>اسم المريض</th>
                        <th style="width: 70px;">العمر</th>
                        <th style="width: 85px;">الغرفة</th>
                        <th>الطبيب الجراح</th>
                        <th>اسم العملية</th>
                    </tr>
                </thead>
                <tbody id="ds_table_body">
                    @forelse($report['rows'] as $row)
                        <tr class="small ds-row" data-search="{{ mb_strtolower($row['patient_name'] . ' ' . $row['room'] . ' ' . $row['surgeon'] . ' ' . implode(' ', $row['procedures'])) }}">
                            <td class="text-center font-monospace">{{ $row['exit_date'] }}</td>
                            <td class="fw-bold text-dark">{{ $row['patient_name'] }}</td>
                            <td class="text-center font-monospace">{{ $row['age_gender'] }}</td>
                            <td class="text-center fw-semibold">{{ $row['room'] }}</td>
                            <td>{{ $row['surgeon'] }}</td>
                            <td>
                                @foreach($row['procedures'] as $idx => $proc)
                                    <div class="{{ $idx === 0 ? 'fw-bold text-primary' : 'text-secondary ps-2' }}">{{ $proc }}</div>
                                @endforeach
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">لا توجد عمليات مسجلة ضمن الفترة المحددة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const inp = document.getElementById('ds_quick_search');
    if (!inp) return;
    inp.addEventListener('input', function() {
        const q = inp.value.trim().toLowerCase();
        document.querySelectorAll('#ds_table_body .ds-row').forEach(row => {
            row.classList.toggle('d-none', q !== '' && !(row.getAttribute('data-search') || '').includes(q));
        });
    });
});
</script>
@endpush
@endsection
