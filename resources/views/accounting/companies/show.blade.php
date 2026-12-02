@extends('accounting.layout')

@section('title', 'كشف حساب شركة: '.$company->name)

@section('accounting_content')
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="badge bg-dark font-monospace fs-6 px-3 py-1">{{ $company->account?->code ?? '232142' }}</span>
                    <h4 class="fw-bold mb-0 text-dark">{{ $company->name }}</h4>
                    @if($company->is_active)
                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">نشط</span>
                    @else
                        <span class="badge bg-secondary">موقوف</span>
                    @endif
                </div>
                <p class="text-muted small mb-0">
                    التصنيف: <strong>{{ $company->category ?: 'عام' }}</strong>
                    @if($company->contact_person) | المخول: <strong>{{ $company->contact_person }}</strong>@endif
                    @if($company->phone) | الهاتف: <strong>{{ $company->phone }}</strong>@endif
                </p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('accounting.vouchers.create', 'payment') }}" class="btn btn-danger btn-sm px-3 rounded-3">
                    <i class="fas fa-money-bill-wave me-1"></i> سند صرف للشركة
                </a>
                @if($canDelete ?? false)
                    <form method="POST" action="{{ route('accounting.companies.destroy', $company->id) }}" class="d-inline" onsubmit="return confirm('هل أنت متأكد من حذف الشركة ({{ $company->name }}) وحسابها الفرعي نهائياً؟');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm px-3 rounded-3">
                            <i class="fas fa-trash-alt me-1"></i> حذف الشركة
                        </button>
                    </form>
                @else
                    <form method="POST" action="{{ route('accounting.companies.toggle', $company->id) }}" class="d-inline">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn {{ $company->is_active ? 'btn-outline-warning' : 'btn-outline-success' }} btn-sm px-3 rounded-3">
                            <i class="fas {{ $company->is_active ? 'fa-ban' : 'fa-check' }} me-1"></i> {{ $company->is_active ? 'إيقاف الشركة' : 'تفعيل الشركة' }}
                        </button>
                    </form>
                @endif
                <a href="{{ route('accounting.companies.index') }}" class="btn btn-outline-secondary btn-sm px-3 rounded-3">
                    <i class="fas fa-arrow-right me-1"></i> عودة لواجهة الشركات
                </a>
            </div>
        </div>

        <div class="row g-3 mt-3">
            <div class="col-md-4">
                <div class="p-3 rounded-3 bg-success bg-opacity-10 border border-success border-opacity-25">
                    <div class="text-muted small">إجمالي المستحقات الدائنة (من العمليات/القيود)</div>
                    <div class="fs-4 fw-bold text-success">{{ number_format($totalCredit) }} د.ع</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded-3 bg-info bg-opacity-10 border border-info border-opacity-25">
                    <div class="text-muted small">إجمالي المدفوع والتسديدات (مدين)</div>
                    <div class="fs-4 fw-bold text-info">{{ number_format($totalDebit) }} د.ع</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 rounded-3 bg-danger bg-opacity-10 border border-danger border-opacity-25">
                    <div class="text-muted small">الرصيد المتبقي المستحق للشركة</div>
                    <div class="fs-4 fw-bold text-danger">{{ number_format($netBalance) }} د.ع</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-white border-bottom p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="fw-bold mb-0"><i class="fas fa-list-alt text-primary me-1"></i> سجل الحركات والقيود المحاسبية</h6>
        <form method="GET" action="{{ route('accounting.companies.show', $company->id) }}" class="d-flex gap-2 align-items-center">
            <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control form-control-sm">
            <span class="text-muted small">إلى</span>
            <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control form-control-sm">
            <button type="submit" class="btn btn-sm btn-primary px-3">تصفية</button>
            @if($dateFrom || $dateTo)
                <a href="{{ route('accounting.companies.show', $company->id) }}" class="btn btn-sm btn-outline-secondary">الكل</a>
            @endif
        </form>
    </div>
    <div class="card-body p-0">
        @if($lines->isEmpty())
            <div class="text-center py-5 text-muted">
                <i class="fas fa-inbox fa-3x opacity-25 mb-2"></i>
                <p class="mb-0">لا توجد حركات محاسبية مسجلة على حساب هذه الشركة حتى الآن.</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead class="table-light small fw-bold text-secondary">
                        <tr>
                            <th class="ps-3">رقم القيد</th>
                            <th>التاريخ</th>
                            <th>البيان والوصف</th>
                            <th>المريض</th>
                            <th>مركز الكلفة</th>
                            <th class="text-center">دائن (مستحق للشركة)</th>
                            <th class="text-center">مدين (مصروف للشركة)</th>
                            <th class="text-center pe-3">طباعة السند</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($lines as $line)
                            <tr>
                                <td class="ps-3 font-monospace fw-bold text-primary">{{ $line->entry?->entry_number ?? '-' }}</td>
                                <td class="small text-muted">{{ $line->entry?->date?->format('Y-m-d') ?? '-' }}</td>
                                <td>{{ $line->description ?: ($line->entry?->description ?? '-') }}</td>
                                <td class="small">{{ $line->patient?->user?->name ?? '-' }}</td>
                                <td class="small">{{ $line->costCenter?->name ?? '-' }}</td>
                                <td class="text-center fw-bold text-success">{{ (float) $line->credit > 0 ? number_format($line->credit).' د.ع' : '-' }}</td>
                                <td class="text-center fw-bold text-info">{{ (float) $line->debit > 0 ? number_format($line->debit).' د.ع' : '-' }}</td>
                                <td class="text-center pe-3">
                                    @if($line->entry)
                                        <a href="{{ route('accounting.vouchers.print', $line->entry->id) }}" target="_blank" class="btn btn-xs btn-outline-secondary">
                                            <i class="fas fa-print"></i>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
