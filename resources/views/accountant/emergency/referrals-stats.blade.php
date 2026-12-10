@extends('layouts.app')

@section('content')
<style>
    .ref-stat-card {
        border: none;
        border-radius: 14px;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .ref-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.07) !important;
    }
    .ref-icon-box {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.3rem;
    }
    @media print {
        .no-print, .sidebar, nav.navbar {
            display: none !important;
        }
        .main-content, .container-fluid {
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
        }
        .card {
            box-shadow: none !important;
            border: 1px solid #dee2e6 !important;
        }
    }
</style>

<div class="container-fluid py-4">
    <!-- Header & Filters -->
    <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div class="d-flex align-items-center gap-3">
                <div class="bg-danger bg-opacity-10 text-danger p-3 rounded-4">
                    <i class="fas fa-exchange-alt fs-3"></i>
                </div>
                <div>
                    <h2 class="h4 fw-bold text-dark mb-1">إحصائية تحويلات الطوارئ للعمليات والرقود</h2>
                    <p class="text-muted small mb-0">تتبع عدد الحالات المحولة من قسم الطوارئ إلى صالة العمليات أو الرقود السريري حسب كل طبيب</p>
                </div>
            </div>
            <div class="d-flex gap-2 no-print">
                <a href="{{ route('accountant.emergency.referrals-stats', array_merge(request()->query(), ['print' => 1])) }}" target="_blank" class="btn btn-outline-primary rounded-pill px-3">
                    <i class="fas fa-print me-1"></i> طباعة التقرير
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('accountant.emergency.referrals-stats') }}" class="row g-2 align-items-end bg-light p-3 rounded-3 border no-print">
            <div class="col-md-3">
                <label class="form-label small fw-bold text-muted mb-1">من تاريخ</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="{{ $fromDate }}">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold text-muted mb-1">إلى تاريخ</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="{{ $toDate }}">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold text-muted mb-1">طبيب الطوارئ</label>
                <select name="doctor_id" class="form-select form-select-sm">
                    <option value="">كافة الأطباء</option>
                    @foreach($doctors as $doc)
                        <option value="{{ $doc->id }}" {{ (string) $doctorId === (string) $doc->id ? 'selected' : '' }}>
                            {{ $doc->user?->name ?? ('طبيب #' . $doc->id) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold text-muted mb-1">جهة التحويل</label>
                <select name="destination" class="form-select form-select-sm">
                    <option value="all" {{ $destination === 'all' ? 'selected' : '' }}>الكل (عمليات + رقود)</option>
                    <option value="surgery" {{ $destination === 'surgery' ? 'selected' : '' }}>العمليات فقط</option>
                    <option value="admission" {{ $destination === 'admission' ? 'selected' : '' }}>الرقود فقط</option>
                </select>
            </div>
            <div class="col-md-1 d-grid">
                <button type="submit" class="btn btn-sm btn-primary fw-bold">
                    <i class="fas fa-filter me-1"></i> عرض
                </button>
            </div>
        </form>
    </div>

    <!-- Summary KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card ref-stat-card shadow-sm bg-white p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-bold">إجمالي حالات الطوارئ</span>
                        <h3 class="fw-bold text-dark mt-1 mb-0">{{ number_format($totalEmergencyCases) }}</h3>
                    </div>
                    <div class="ref-icon-box bg-secondary bg-opacity-10 text-secondary">
                        <i class="fas fa-ambulance"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card ref-stat-card shadow-sm bg-white p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-bold">محوّل للعمليات</span>
                        <h3 class="fw-bold text-primary mt-1 mb-0">{{ number_format($totalSurgeryReferrals) }}</h3>
                    </div>
                    <div class="ref-icon-box bg-primary bg-opacity-10 text-primary">
                        <i class="fas fa-procedures"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card ref-stat-card shadow-sm bg-white p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-bold">محوّل للرقود السريري</span>
                        <h3 class="fw-bold text-info mt-1 mb-0">{{ number_format($totalAdmissionReferrals) }}</h3>
                    </div>
                    <div class="ref-icon-box bg-info bg-opacity-10 text-info">
                        <i class="fas fa-bed"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card ref-stat-card shadow-sm bg-white p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-bold">إجمالي الحالات المحولة</span>
                        <h3 class="fw-bold text-success mt-1 mb-0">
                            {{ number_format($totalReferredCases) }}
                            <small class="fs-6 text-muted fw-normal">
                                ({{ $totalEmergencyCases > 0 ? round(($totalReferredCases / $totalEmergencyCases) * 100, 1) : 0 }}%)
                            </small>
                        </h3>
                    </div>
                    <div class="ref-icon-box bg-success bg-opacity-10 text-success">
                        <i class="fas fa-share-square"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Doctor Summary Table -->
    <div class="card border-0 shadow-sm rounded-4 mb-4 bg-white overflow-hidden">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <h5 class="fw-bold text-dark mb-0 fs-6">
                <i class="fas fa-user-md text-danger me-2"></i> ملخص التحويلات حسب كل طبيب
            </h5>
            <span class="badge bg-light text-dark border">الفترة: {{ $fromDate }} إلى {{ $toDate }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 55px;">#</th>
                        <th>اسم الطبيب</th>
                        <th class="text-center">إجمالي الحالات</th>
                        <th class="text-center">محوّل للعمليات</th>
                        <th class="text-center">محوّل للرقود</th>
                        <th class="text-center">إجمالي المحولين</th>
                        <th class="text-center">نسبة التحويل</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($doctorStats as $idx => $row)
                        <tr>
                            <td class="text-center text-muted fw-bold">{{ $idx + 1 }}</td>
                            <td class="fw-bold text-dark">{{ $row['doctor_name'] }}</td>
                            <td class="text-center"><span class="badge bg-light text-dark border px-3">{{ $row['total_cases'] }}</span></td>
                            <td class="text-center"><span class="badge bg-primary bg-opacity-10 text-primary border border-primary px-3">{{ $row['surgery_count'] }}</span></td>
                            <td class="text-center"><span class="badge bg-info bg-opacity-10 text-info border border-info px-3">{{ $row['admission_count'] }}</span></td>
                            <td class="text-center"><span class="badge bg-success bg-opacity-10 text-success border border-success px-3">{{ $row['referred_total'] }}</span></td>
                            <td class="text-center fw-bold text-secondary">{{ $row['referral_rate'] }}%</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">لا توجد بيانات أطباء أو حالات في الفترة المحددة</td>
                        </tr>
                    @endforelse
                </tbody>
                @if($doctorStats->isNotEmpty())
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td colspan="2" class="text-end">الإجمالي الكلي:</td>
                            <td class="text-center">{{ $doctorStats->sum('total_cases') }}</td>
                            <td class="text-center text-primary">{{ $doctorStats->sum('surgery_count') }}</td>
                            <td class="text-center text-info">{{ $doctorStats->sum('admission_count') }}</td>
                            <td class="text-center text-success">{{ $doctorStats->sum('referred_total') }}</td>
                            <td class="text-center">
                                @php $sumCases = $doctorStats->sum('total_cases'); @endphp
                                {{ $sumCases > 0 ? round(($doctorStats->sum('referred_total') / $sumCases) * 100, 1) : 0 }}%
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    <!-- Detailed Referred Cases Table -->
    <div class="card border-0 shadow-sm rounded-4 bg-white overflow-hidden">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <h5 class="fw-bold text-dark mb-0 fs-6">
                <i class="fas fa-list-ul text-primary me-2"></i> تفاصيل الحالات المحولة ({{ $referredCases->count() }})
            </h5>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 70px;">رقم الحالة</th>
                        <th>اسم المريض</th>
                        <th>طبيب الطوارئ</th>
                        <th class="text-center">جهة التحويل</th>
                        <th>الأعراض / التشخيص</th>
                        <th class="text-center">التاريخ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($referredCases as $case)
                        <tr>
                            <td class="text-center font-monospace fw-bold">
                                <a href="{{ route('emergency.show', $case) }}" class="text-decoration-none">#{{ $case->id }}</a>
                            </td>
                            <td class="fw-semibold">{{ $case->patient_name }}</td>
                            <td>{{ $case->doctor?->user?->name ?? 'بدون طبيب محدد' }}</td>
                            <td class="text-center">
                                @if($case->requires_surgery)
                                    <span class="badge bg-primary"><i class="fas fa-procedures me-1"></i> للعمليات</span>
                                @endif
                                @if($case->requires_admission)
                                    <span class="badge bg-info text-dark"><i class="fas fa-bed me-1"></i> للرقود</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ $case->diagnosis ?: ($case->symptoms ?: '-') }}</td>
                            <td class="text-center font-monospace small">{{ $case->created_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">لا توجد حالات محولة ضمن الفلاتر الحالية</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
