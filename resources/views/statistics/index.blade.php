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
            <a href="{{ route('statistics.patient-account.index') }}" class="btn btn-light btn-sm fw-bold px-3 rounded-pill shadow-sm">
                <i class="fas fa-file-invoice-dollar text-success me-1"></i> قائمة حساب المرضى (العمليات)
            </a>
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
                                        $reportPrintUrl = null;
                                        if (is_array($meta) && ($meta['report_type'] ?? '') === 'medical_certificate' && !empty($meta['source_type']) && !empty($meta['source_id'])) {
                                            $reportPrintUrl = route('statistics.medical-certificate.print', [
                                                'source_type' => $meta['source_type'],
                                                'source_id' => $meta['source_id'],
                                                'issue_number' => $req->receipt_number ?: $meta['source_id'],
                                                'autoprint' => 1,
                                            ]);
                                        } elseif (is_array($meta) && ($meta['report_type'] ?? '') === 'patient_account' && $req->patient_id) {
                                            $reportPrintUrl = route('statistics.patient-account.print', array_filter([
                                                'patient_id' => $req->patient_id,
                                                'from' => $meta['from'] ?? null,
                                                'to' => $meta['to'] ?? null,
                                                'issue_number' => $req->receipt_number ?: null,
                                                'autoprint' => 1,
                                            ]));
                                        } elseif (str_contains((string) $req->description, 'قائمة حساب') && $req->patient_id) {
                                            $reportPrintUrl = route('statistics.patient-account.print', [
                                                'patient_id' => $req->patient_id,
                                                'issue_number' => $req->receipt_number ?: null,
                                                'autoprint' => 1,
                                            ]);
                                        } elseif ($req->patient_id) {
                                            $reportPrintUrl = route('statistics.medical-certificate.print', [
                                                'patient_id' => $req->patient_id,
                                                'issue_number' => $req->receipt_number ?: null,
                                                'autoprint' => 1,
                                            ]);
                                        }
                                    @endphp
                                    <div class="d-inline-flex align-items-center gap-1">
                                        @if($reportPrintUrl)
                                            <a href="{{ $reportPrintUrl }}" target="_blank" class="btn btn-primary btn-sm py-0 px-2 fw-bold">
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
