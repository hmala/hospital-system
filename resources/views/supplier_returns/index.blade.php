@extends('layouts.app')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark">
                <i class="fas fa-reply-all text-danger me-2"></i>استرجاع المواد من المخزن الرئيسي إلى المجهز
            </h4>
            <p class="text-muted small mb-0">سجل سندات إرجاع المواد للمجهزين بالعدد والسعر والتاريخ</p>
        </div>
        <a href="{{ route('supplier-returns.create') }}" class="btn btn-danger">
            <i class="fas fa-plus me-1"></i> إنشاء سند إرجاع لمجهز
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">عدد سندات الإرجاع</div>
                        <div class="fs-4 fw-bold text-dark">{{ number_format($totalReturns) }}</div>
                    </div>
                    <div class="rounded-circle bg-primary bg-opacity-10 p-3 text-primary">
                        <i class="fas fa-file-invoice fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">إجمالي الكميات المسترجعة</div>
                        <div class="fs-4 fw-bold text-warning">{{ number_format($totalQty) }}</div>
                    </div>
                    <div class="rounded-circle bg-warning bg-opacity-10 p-3 text-warning">
                        <i class="fas fa-boxes fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">إجمالي قيمة المرتجعات</div>
                        <div class="fs-4 fw-bold text-danger">{{ number_format($totalAmount, 0) }} <small class="fs-6">د.ع</small></div>
                    </div>
                    <div class="rounded-circle bg-danger bg-opacity-10 p-3 text-danger">
                        <i class="fas fa-coins fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('supplier-returns.index') }}" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">بحث (رقم السند / المجهز)</label>
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="SR-... أو اسم المجهز">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">المجهز</label>
                    <select name="supplier_id" class="form-select form-select-sm">
                        <option value="">كل المجهزين</option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected(request('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">من تاريخ</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="{{ request('from_date') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">إلى تاريخ</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="{{ request('to_date') }}">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                        <i class="fas fa-search me-1"></i> بحث
                    </button>
                    <a href="{{ route('supplier-returns.index') }}" class="btn btn-outline-secondary btn-sm">إعادة</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>رقم السند</th>
                        <th>المجهز</th>
                        <th>تاريخ الإرجاع</th>
                        <th>فاتورة الشراء</th>
                        <th class="text-center">عدد المواد</th>
                        <th class="text-center">إجمالي العدد</th>
                        <th class="text-center">المبلغ الإجمالي</th>
                        <th>المسؤول</th>
                        <th class="text-center">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($returns as $ret)
                        <tr>
                            <td>{{ $loop->iteration + ($returns->currentPage() - 1) * $returns->perPage() }}</td>
                            <td class="fw-bold text-primary">{{ $ret->return_number }}</td>
                            <td>{{ $ret->supplier?->name ?? '-' }}</td>
                            <td>{{ $ret->return_date?->format('Y-m-d') }}</td>
                            <td>
                                @if($ret->purchase)
                                    <a href="{{ route('purchases.show', $ret->purchase) }}" class="badge bg-light text-dark text-decoration-none border">
                                        {{ $ret->purchase->invoice_number ?: ('#' . $ret->purchase->id) }}
                                    </a>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                            </td>
                            <td class="text-center">{{ $ret->items->count() }}</td>
                            <td class="text-center fw-semibold">{{ number_format($ret->items->sum('qty')) }}</td>
                            <td class="text-center fw-bold text-danger">{{ number_format((float) $ret->total_amount, 0) }} د.ع</td>
                            <td class="small">{{ $ret->user?->name ?? '-' }}</td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <a href="{{ route('supplier-returns.show', $ret) }}" class="btn btn-outline-primary" title="عرض">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ route('supplier-returns.print', $ret) }}" target="_blank" class="btn btn-outline-secondary" title="طباعة A4">
                                        <i class="fas fa-print"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">لا توجد سندات إرجاع مسجلة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($returns->hasPages())
            <div class="card-footer bg-white">
                {{ $returns->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
