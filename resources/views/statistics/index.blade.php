@extends('layouts.app')

@section('title', 'قسم الإحصاء والتقارير الرسمية')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <!-- الهيدر العلوي وأزرار التقارير المختصرة -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 p-3 rounded-4 text-white shadow-sm" style="background: linear-gradient(135deg, #005a9c 0%, #0284c7 100%);">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-chart-pie fa-lg"></i>
            <div>
                <h5 class="fw-bold mb-0 text-white">قسم الإحصاء والتقارير الرسمية</h5>
                <small class="text-white text-opacity-75">{{ $hospital['name_ar'] }}</small>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('statistics.medical-certificate.index') }}" class="btn btn-light btn-sm fw-bold px-3 rounded-pill shadow-sm">
                <i class="fas fa-file-medical-alt text-info me-1"></i> التقرير الطبي (دخول وخروج)
            </a>
            <a href="{{ route('statistics.outpatient-report.index') }}" class="btn btn-light btn-sm fw-bold px-3 rounded-pill shadow-sm">
                <i class="fas fa-stethoscope text-primary me-1"></i> تقارير الاستشارية والطوارئ
            </a>
            <a href="{{ route('statistics.patient-account.index') }}" class="btn btn-light btn-sm fw-bold px-3 rounded-pill shadow-sm">
                <i class="fas fa-file-invoice-dollar text-success me-1"></i> قائمة حساب المرضى (العمليات)
            </a>
            @canany(['view statistics births', 'view statistics reports'])
                <a href="{{ route('statistics.births.index') }}" class="btn btn-light btn-sm fw-bold px-3 rounded-pill shadow-sm">
                    <i class="fas fa-baby text-danger me-1"></i> سجل الولادات
                </a>
            @endcanany
        </div>
    </div>

    <!-- ملخص طلبات الوصولات -->
    <div class="row g-2 mb-3">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-warning bg-opacity-10">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="small fw-bold text-dark">بانتظار الكاشير</span>
                    <span class="badge bg-warning text-dark fs-6">{{ $summary['pending_count'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-success bg-opacity-10">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="small fw-bold text-success">طلبات مسددة</span>
                    <span class="badge bg-success fs-6">{{ $summary['paid_count'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-primary bg-opacity-10">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="small fw-bold text-primary">إجمالي المسدد</span>
                    <span class="fw-bold text-primary">{{ number_format($summary['paid_total'], 0) }} د.ع</span>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm bg-secondary bg-opacity-10">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="small fw-bold text-secondary">طلبات ملغاة</span>
                    <span class="badge bg-secondary fs-6">{{ $summary['cancelled_count'] }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- فلترة السجل -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <form method="GET" action="{{ route('statistics.index') }}">
                <div class="row g-2 align-items-end">
                    <div class="col-md-8">
                        @include('statistics.partials.period-filter', ['range' => $range])
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">الحالة</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="all" {{ $status === 'all' ? 'selected' : '' }}>الكل</option>
                            <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>معلق بانتظار الكاشير</option>
                            <option value="paid" {{ $status === 'paid' ? 'selected' : '' }}>مسدد</option>
                            <option value="cancelled" {{ $status === 'cancelled' ? 'selected' : '' }}>ملغى</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold">عرض</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- جدول سجل طلبات الوصولات -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-2 px-3 fw-bold small text-dark d-flex justify-content-between align-items-center">
            <span><i class="fas fa-receipt text-warning me-1"></i> سجل طلبات الوصولات المرسلة للكاشير</span>
            <span class="text-muted">{{ $requests->total() }} سجل</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>#</th>
                        <th>المريض</th>
                        <th>الخدمة / نوع التقرير</th>
                        <th class="text-end">المبلغ</th>
                        <th class="text-center">الحالة</th>
                        <th>رقم الوصل</th>
                        <th>تاريخ الطلب</th>
                        <th class="text-center">الإجراء</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $req)
                        <tr class="small">
                            <td><strong>#{{ $req->id }}</strong></td>
                            <td class="fw-bold">{{ $req->patient?->user?->name ?? 'غير محدد' }}</td>
                            <td>{{ $req->description }}</td>
                            <td class="text-end fw-bold text-success">{{ number_format($req->amount, 0) }} د.ع</td>
                            <td class="text-center">
                                @if($req->voided_at)
                                    <span class="badge bg-secondary">ملغى</span>
                                @elseif($req->paid_at)
                                    <span class="badge bg-success">مسدد</span>
                                @else
                                    <span class="badge bg-warning text-dark">بانتظار الكاشير</span>
                                @endif
                            </td>
                            <td class="font-monospace">{{ $req->receipt_number ?: '—' }}</td>
                            <td class="font-monospace">{{ $req->created_at->format('Y-m-d H:i') }}</td>
                            <td class="text-center">
                                @if(!$req->voided_at && !$req->paid_at)
                                    <form method="POST" action="{{ route('statistics.cashier-request.cancel', $req->id) }}" onsubmit="return confirm('هل تريد إلغاء طلب الوصل المعلق؟');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">
                                            <i class="fas fa-times me-1"></i> إلغاء
                                        </button>
                                    </form>
                                @elseif($req->paid_at && !$req->voided_at)
                                    @php
                                        $meta = json_decode((string) $req->notes, true);
                                        $isPatientAccount = (is_array($meta) && ($meta['report_type'] ?? '') === 'patient_account')
                                            || str_contains((string) $req->description, 'قائمة حساب');
                                        $isOutpatientEmergency = (is_array($meta) && ($meta['report_type'] ?? '') === 'outpatient_emergency')
                                            || str_contains((string) $req->description, 'الاستشارية والطوارئ');

                                        $reportPrintUrl = null;
                                        if ($req->patient_id) {
                                            if ($isPatientAccount) {
                                                $reportPrintUrl = route('statistics.patient-account.index', [
                                                    'patient_id' => $req->patient_id,
                                                    'from' => is_array($meta) ? ($meta['from'] ?? now()->subYears(2)->toDateString()) : now()->subYears(2)->toDateString(),
                                                    'to' => is_array($meta) ? ($meta['to'] ?? now()->addYear()->toDateString()) : now()->addYear()->toDateString(),
                                                ]);
                                            } elseif ($isOutpatientEmergency) {
                                                $reportPrintUrl = route('statistics.outpatient-report.index', array_filter([
                                                    'patient_id' => $req->patient_id,
                                                    'source_type' => is_array($meta) ? ($meta['source_type'] ?? null) : null,
                                                    'source_id' => is_array($meta) ? ($meta['source_id'] ?? null) : null,
                                                    'from' => now()->subYears(2)->toDateString(),
                                                    'to' => now()->addYear()->toDateString(),
                                                ]));
                                            } else {
                                                $reportPrintUrl = route('statistics.medical-certificate.index', array_filter([
                                                    'patient_id' => $req->patient_id,
                                                    'source_type' => is_array($meta) ? ($meta['source_type'] ?? null) : null,
                                                    'source_id' => is_array($meta) ? ($meta['source_id'] ?? null) : null,
                                                    'from' => now()->subYears(2)->toDateString(),
                                                    'to' => now()->addYear()->toDateString(),
                                                ]));
                                            }
                                        }
                                    @endphp
                                    <div class="d-inline-flex align-items-center gap-1">
                                        @if($reportPrintUrl)
                                            <a href="{{ $reportPrintUrl }}" class="btn btn-primary btn-sm py-0 px-2 fw-bold">
                                                <i class="fas fa-print me-1"></i> طباعة التقرير
                                            </a>
                                        @endif
                                        <a href="{{ route('cashier.receipt.print', $req->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2">
                                            <i class="fas fa-receipt me-1"></i> الوصل
                                        </a>
                                    </div>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">لا توجد طلبات وصولات ضمن الفترة المحددة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($requests->hasPages())
            <div class="card-footer bg-white">{{ $requests->links() }}</div>
        @endif
    </div>
</div>
@endsection
