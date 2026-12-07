@extends('layouts.app')

@section('content')
<div class="container-fluid py-4" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h4 class="fw-bold mb-1">
                <i class="fas fa-file-excel text-success me-2"></i>
                استمارة الطوارئ الرسمية — وزارة الصحة (2026)
            </h4>
            <p class="text-muted mb-0 small">
                {{ $report['directorate'] }} — {{ $report['hospital_name'] }} | الفترة: {{ $report['month_name'] }} {{ $report['year'] }}
            </p>
        </div>

        <div class="d-flex gap-2">
            <a href="{{ route('statistics.index') }}" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-right me-1"></i> العودة للإحصاء
            </a>
            <a href="{{ route('statistics.emergency-form.export', ['year' => $selectedYear, 'month' => $selectedMonth ?? 'all']) }}"
               class="btn btn-success fw-bold">
                <i class="fas fa-download me-1"></i> تصدير استمارة الطوارئ 2026 (Excel)
            </a>
        </div>
    </div>

    {{-- فلاتر الشهر والسنة --}}
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('statistics.emergency-form.index') }}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold">السنة</label>
                    <select name="year" class="form-select">
                        @for($y = now()->year + 1; $y >= 2023; $y--)
                            <option value="{{ $y }}" @selected($selectedYear === $y)>{{ $y }}</option>
                        @endfor
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold">الشهر</label>
                    <select name="month" class="form-select">
                        <option value="all" @selected($selectedMonth === null)>كافة الأشهر (تقرير سنوي)</option>
                        @foreach($arabicMonths as $mNum => $mName)
                            <option value="{{ $mNum }}" @selected($selectedMonth === $mNum)>{{ $mNum }} - {{ $mName }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter me-1"></i> عرض المعاينة
                    </button>
                </div>
            </form>
        </div>
    </div>

    @php
        $sumMatrix = function (array $matrix): array {
            $m = 0; $f = 0;
            foreach ($matrix as $g) {
                $m += (int) ($g['male'] ?? 0);
                $f += (int) ($g['female'] ?? 0);
            }
            return ['male' => $m, 'female' => $f, 'total' => $m + $f];
        };
        $visitsSum = $sumMatrix($report['cover_indicators']['total_visits']);
        $inTableSum = $sumMatrix($report['cover_indicators']['in_table']);
        $policeSum = $sumMatrix($report['cover_indicators']['police_cases']);
        $deathsSum = $sumMatrix($report['cover_indicators']['deaths']);
    @endphp

    {{-- بطاقات المؤشرات --}}
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-primary shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">العدد الكلي للمراجعين</div>
                    <div class="fs-3 fw-bold text-primary">{{ number_format($visitsSum['total']) }}</div>
                    <div class="small text-muted">ذكر: {{ $visitsSum['male'] }} | أنثى: {{ $visitsSum['female'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-success shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">الحالات المصنفة داخل الجدول</div>
                    <div class="fs-3 fw-bold text-success">{{ number_format($inTableSum['total']) }}</div>
                    <div class="small text-muted">ذكر: {{ $inTableSum['male'] }} | أنثى: {{ $inTableSum['female'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-warning shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">قضايا الشرطة</div>
                    <div class="fs-3 fw-bold text-warning">{{ number_format($policeSum['total']) }}</div>
                    <div class="small text-muted">ذكر: {{ $policeSum['male'] }} | أنثى: {{ $policeSum['female'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-danger shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">الوفيات</div>
                    <div class="fs-3 fw-bold text-danger">{{ number_format($deathsSum['total']) }}</div>
                    <div class="small text-muted">ذكر: {{ $deathsSum['male'] }} | أنثى: {{ $deathsSum['female'] }}</div>
                </div>
            </div>
        </div>
    </div>

    @if($report['unclassified_count'] > 0)
        <div class="alert alert-warning d-flex align-items-center mb-4">
            <i class="fas fa-exclamation-triangle me-2 fs-5"></i>
            <div>
                يوجد <strong>{{ $report['unclassified_count'] }}</strong> حالة طوارئ بدون رمز تصنيف دولي (ICD-10) مطابق للجدول الوزاري في هذه الفترة، وتظهر ضمن «العدد الكلي للمراجعين» في ورقة الغلاف فقط.
            </div>
        </div>
    @endif

    {{-- معاينة جدول الطوارئ (77 بند) --}}
    <div class="card shadow-sm">
        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
            <span>معاينة جدول الأمراض والإصابات (77 بنداً — مطابق لورقة جدول الطوارىء)</span>
            <span class="badge bg-secondary">الفئات العمرية × الجنس</span>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-sm table-hover align-middle text-center mb-0" style="font-size: 0.8rem;">
                <thead class="table-light">
                    <tr>
                        <th rowspan="2">ت</th>
                        <th rowspan="2" class="text-end">الفئة</th>
                        <th rowspan="2" class="text-end">المرض / الحالة</th>
                        <th rowspan="2">ICD-10</th>
                        @foreach($ageBrackets as $bracket)
                            <th colspan="2">{{ $bracket['label'] }}</th>
                        @endforeach
                        <th colspan="2">المجموع</th>
                    </tr>
                    <tr>
                        @foreach($ageBrackets as $bracket)
                            <th>ذ</th>
                            <th>أ</th>
                        @endforeach
                        <th>ذ</th>
                        <th>أ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($report['disease_rows'] as $row)
                        @php
                            $rowM = 0; $rowF = 0;
                            foreach ($ageBrackets as $bKey => $bMeta) {
                                $rowM += $row['counts'][$bKey]['male'];
                                $rowF += $row['counts'][$bKey]['female'];
                            }
                        @endphp
                        <tr class="{{ ($rowM + $rowF) > 0 ? 'table-success' : '' }}">
                            <td>{{ $row['number'] }}</td>
                            <td class="text-end text-muted">{{ $row['category'] }}</td>
                            <td class="text-end fw-semibold">{{ $row['name'] }}</td>
                            <td dir="ltr" class="font-monospace small">{{ $row['icd_label'] }}</td>
                            @foreach($ageBrackets as $bKey => $bMeta)
                                <td>{{ $row['counts'][$bKey]['male'] ?: '' }}</td>
                                <td>{{ $row['counts'][$bKey]['female'] ?: '' }}</td>
                            @endforeach
                            <td class="fw-bold">{{ $rowM }}</td>
                            <td class="fw-bold">{{ $rowF }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
