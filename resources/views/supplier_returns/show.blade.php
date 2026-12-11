@extends('layouts.app')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark">
                <i class="fas fa-file-invoice text-danger me-2"></i>تفاصيل سند الإرجاع: {{ $supplierReturn->return_number }}
            </h4>
            <p class="text-muted small mb-0">تاريخ الإرجاع: {{ $supplierReturn->return_date?->format('Y-m-d') }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('supplier-returns.print', $supplierReturn) }}" target="_blank" class="btn btn-primary btn-sm">
                <i class="fas fa-print me-1"></i> طباعة A4
            </a>
            <a href="{{ route('supplier-returns.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-right me-1"></i> العودة للسجل
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <div class="text-muted small">المجهز</div>
                    <div class="fw-bold">{{ $supplierReturn->supplier?->name ?? '-' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">المخزن المصدر</div>
                    <div class="fw-bold">{{ $supplierReturn->location?->name ?? '-' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">رقم فاتورة الشراء</div>
                    <div class="fw-bold">{{ $supplierReturn->purchase?->invoice_number ?? '-' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">المسؤول</div>
                    <div class="fw-bold">{{ $supplierReturn->user?->name ?? '-' }}</div>
                </div>
                @if($supplierReturn->reason)
                    <div class="col-12">
                        <div class="text-muted small">سبب الإرجاع / ملاحظات</div>
                        <div class="fw-semibold">{{ $supplierReturn->reason }}</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>المادة</th>
                        <th class="text-center">رقم الوجبة / الصلاحية</th>
                        <th class="text-center">العدد المرتجع</th>
                        <th class="text-center">سعر الوحدة</th>
                        <th class="text-center">المجموع</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($supplierReturn->items as $item)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td class="fw-semibold">{{ $item->product?->name ?? '-' }}</td>
                            <td class="text-center small">
                                #{{ $item->stock_batch_id }}
                                @if($item->stockBatch?->expiry_date)
                                    ({{ \Carbon\Carbon::parse($item->stockBatch->expiry_date)->format('Y-m-d') }})
                                @endif
                            </td>
                            <td class="text-center fw-bold">{{ number_format($item->qty) }}</td>
                            <td class="text-center">{{ number_format((float) $item->unit_cost, 2) }} د.ع</td>
                            <td class="text-center fw-bold text-danger">{{ number_format((float) $item->subtotal, 2) }} د.ع</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="table-light">
                    <tr>
                        <th colspan="3" class="text-end">الإجمالي الكلي:</th>
                        <th class="text-center fw-bold">{{ number_format($supplierReturn->items->sum('qty')) }}</th>
                        <th></th>
                        <th class="text-center fw-bold text-danger">{{ number_format((float) $supplierReturn->total_amount, 2) }} د.ع</th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
