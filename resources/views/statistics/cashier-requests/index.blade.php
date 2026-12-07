@extends('layouts.app')

@section('title', 'سجل طلبات الوصولات — قسم الإحصاء')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1"><i class="fas fa-receipt text-warning me-2"></i>سجل طلبات الوصولات (المعلقة والمسددة والملغاة)</h4>
            <p class="text-muted small mb-0">متابعة كافة طلبات رسوم التقارير المرسلة للكاشير مع إمكانية إلغاء الطلبات المعلقة</p>
        </div>
        <a href="{{ route('statistics.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-right me-1"></i> بوابة الإحصاء
        </a>
    </div>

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

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <form method="GET" action="{{ route('statistics.cashier-request.index') }}">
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

    <div class="card border-0 shadow-sm">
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
                                    <a href="{{ route('cashier.receipt.print', $req->id) }}" target="_blank" class="btn btn-outline-primary btn-sm py-0 px-2">
                                        <i class="fas fa-print me-1"></i> الوصل
                                    </a>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">لا توجد طلبات ضمن الفترة المحددة.</td>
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
