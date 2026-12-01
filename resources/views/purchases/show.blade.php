@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
            <div>
                <h4 class="mb-1">تفاصيل فاتورة الشراء</h4>
                <p class="text-muted mb-0">عرض بيانات الفاتورة والمحتويات المرتبطة بها.</p>
            </div>
            <div class="d-flex flex-column flex-sm-row gap-2 text-md-end">
                @if(!$purchase->received_at)
                <form action="{{ route('purchases.receive', $purchase) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من استلام وتوريد كافة المواد إلى المخزن الرئيسي الآن؟');" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-success fw-bold shadow-sm rounded-pill px-3">
                        <i class="fas fa-boxes me-1"></i>استلام وتوريد للمخزن
                    </button>
                </form>
                @endif
                <a href="{{ route('purchases.edit', $purchase) }}" class="btn btn-warning text-dark fw-semibold">
                    <i class="fas fa-edit me-1"></i>تعديل الفاتورة
                </a>
                @if($purchase->received_at)
                <a href="{{ route('barcodes.purchase', $purchase) }}" class="btn btn-outline-info">
                    <i class="fas fa-barcode me-1"></i>طباعة الباركودات
                </a>
                <a href="{{ route('stock-transfers.returns.create', ['purchase_id' => $purchase->id]) }}" class="btn btn-outline-primary">
                    <i class="fas fa-undo-alt me-1"></i>إرجاع للمخزن الرئيسي
                </a>
                @endif
                <a href="{{ route('purchases.index') }}" class="btn btn-outline-secondary">رجوع إلى القائمة</a>
            </div>
        </div>
        <div class="card-body p-4">
            @if(session('success'))
            <div class="alert alert-success border-0 shadow-sm rounded-3 mb-4">
                <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
            </div>
            @endif

            @if(session('error'))
            <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-4">
                <i class="fas fa-exclamation-circle me-2"></i>{{ session('error') }}
            </div>
            @endif

            @if(!$purchase->received_at)
            <div class="alert alert-warning border-0 shadow-sm rounded-4 mb-4 p-4 d-flex flex-column flex-md-row justify-content-between align-items-center gap-3" style="background: #fffbeb;">
                <div>
                    <h5 class="fw-bold mb-1 text-warning-emphasis">
                        <i class="fas fa-boxes me-2"></i>فاتورة مشتريات معلقة (لم يتم إيداع المواد بالمخزن بعد)
                    </h5>
                    <p class="mb-0 text-muted">
                        تم تسجيل بيانات الفاتورة بنجاح. بعد وصول الشحنة إلى المستودع ومطابقة البضاعة، اضغط الزر الأخضر لإيداع المواد في المخزن الرئيسي وتوليد باركوداتها.
                    </p>
                </div>
                <form action="{{ route('purchases.receive', $purchase) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من استلام الشحنة وتوريد كافة المواد إلى المخزن الرئيسي الآن؟');">
                    @csrf
                    <button type="submit" class="btn btn-success btn-lg px-4 py-2 rounded-pill fw-bold shadow text-nowrap">
                        <i class="fas fa-dolly-flatbed me-2"></i>إيداع المواد في المخزن الرئيسي الآن
                    </button>
                </form>
            </div>
            @endif
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="border rounded-4 p-3">
                        <small class="text-muted">رقم الفاتورة</small>
                        <div class="fw-semibold">{{ $purchase->invoice_number }}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded-4 p-3">
                        <small class="text-muted">المورد</small>
                        <div class="fw-semibold">{{ $purchase->supplier->name ?? '-' }}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded-4 p-3">
                        <small class="text-muted">المسؤول</small>
                        <div class="fw-semibold">{{ $purchase->user->name ?? '-' }}</div>
                    </div>
                </div>
            </div>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="border rounded-4 p-3">
                        <small class="text-muted">تاريخ الاستلام</small>
                        <div class="fw-semibold">{{ $purchase->received_at?->format('Y-m-d H:i') ?? '-' }}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded-4 p-3">
                        <small class="text-muted">عدد البنود</small>
                        <div class="fw-semibold">{{ $purchase->items->count() }}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded-4 p-3">
                        <small class="text-muted">الإجمالي</small>
                        <div class="fw-semibold">{{ number_format($purchase->total_amount, 2) }}</div>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 50px;">#</th>
                            <th>المادة</th>
                            <th>الكمية</th>
                            <th>سعر التكلفة للوحدة</th>
                            <th>الاجمالي</th>
                            <th>باركود داخلي</th>
                            <th>تاريخ الانتهاء</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($purchase->items as $idx => $item)
                            <tr>
                                <td class="text-center fw-bold">{{ $idx + 1 }}</td>
                                <td>{{ $item->product->name ?? '-' }}</td>
                                <td>{{ $item->qty }}</td>
                                <td>{{ number_format($item->unit_cost, 2) }}</td>
                                <td>{{ number_format($item->subtotal, 2) }}</td>
                                <td>{{ $item->stockBatch->internal_barcode ?? '-' }}</td>
                                <td>{{ $item->expiry_date?->format('Y-m-d') ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection