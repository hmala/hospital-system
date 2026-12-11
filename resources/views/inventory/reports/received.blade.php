@extends('layouts.app')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark">
                <i class="fas fa-truck-loading text-success me-2"></i>تقارير استلام المواد من المجهزين
            </h4>
            <p class="text-muted small mb-0">متابعة فواتير الشراء والمواد المستلمة من كل المجهزين أو من مجهز محدد</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('inventory.reports.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-right me-1"></i> بوابة التقارير
            </a>
            <a href="{{ route('inventory.reports.received.print', request()->query()) }}" target="_blank" class="btn btn-dark btn-sm">
                <i class="fas fa-print me-1"></i> طباعة التقرير A4
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('inventory.reports.received') }}">
                <div class="btn-group w-100 mb-3" role="group">
                    <input type="radio" class="btn-check rec-mode-radio" name="mode" id="modeAllSuppliers" value="all_suppliers" @checked($mode === 'all_suppliers')>
                    <label class="btn btn-outline-success fw-semibold" for="modeAllSuppliers">
                        <i class="fas fa-users me-1"></i> ١- من كل المجهزين (كامل)
                    </label>

                    <input type="radio" class="btn-check rec-mode-radio" name="mode" id="modeSingleSupplier" value="single_supplier" @checked($mode === 'single_supplier')>
                    <label class="btn btn-outline-success fw-semibold" for="modeSingleSupplier">
                        <i class="fas fa-user-tie me-1"></i> ٢- من مجهز واحد (مفصل بالعدد والسعر والتاريخ)
                    </label>
                </div>

                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">من تاريخ</label>
                        <input type="date" name="from_date" class="form-control form-control-sm" value="{{ $fromDate }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">إلى تاريخ</label>
                        <input type="date" name="to_date" class="form-control form-control-sm" value="{{ $toDate }}" required>
                    </div>
                    <div class="col-md-4" id="supplierFilterCol" style="{{ $mode === 'single_supplier' ? '' : 'display:none;' }}">
                        <label class="form-label small fw-semibold">المجهز</label>
                        <select name="supplier_id" class="form-select form-select-sm">
                            <option value="">-- اختر المجهز --</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" @selected($supplierId == $supplier->id)>{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-success btn-sm flex-grow-1">
                            <i class="fas fa-search me-1"></i> عرض التقرير
                        </button>
                        <a href="{{ route('inventory.reports.received') }}" class="btn btn-outline-secondary btn-sm">إعادة</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">عدد فواتير الاستلام</div>
                        <div class="fs-4 fw-bold text-primary">{{ number_format($grandInvoices) }}</div>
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
                        <div class="text-muted small">إجمالي الكميات المستلمة</div>
                        <div class="fs-4 fw-bold text-success">{{ number_format($grandQty) }}</div>
                    </div>
                    <div class="rounded-circle bg-success bg-opacity-10 p-3 text-success">
                        <i class="fas fa-boxes fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">إجمالي قيمة المشتريات</div>
                        <div class="fs-4 fw-bold text-danger">{{ number_format($grandAmount, 0) }} <small class="fs-6">د.ع</small></div>
                    </div>
                    <div class="rounded-circle bg-danger bg-opacity-10 p-3 text-danger">
                        <i class="fas fa-coins fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($mode === 'all_suppliers')
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-bold">ملخص الاستلام حسب المجهز ({{ $fromDate }} إلى {{ $toDate }})</div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>اسم المجهز</th>
                            <th class="text-center">عدد الفواتير</th>
                            <th class="text-center">عدد البنود</th>
                            <th class="text-center">إجمالي العدد</th>
                            <th class="text-center">إجمالي القيمة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($supplierSummaries as $sum)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td class="fw-semibold">
                                    <a href="{{ route('inventory.reports.received', ['mode' => 'single_supplier', 'supplier_id' => $sum['supplier_id'], 'from_date' => $fromDate, 'to_date' => $toDate]) }}" class="text-decoration-none">
                                        {{ $sum['supplier_name'] }}
                                    </a>
                                </td>
                                <td class="text-center">{{ number_format($sum['invoices_count']) }}</td>
                                <td class="text-center">{{ number_format($sum['items_count']) }}</td>
                                <td class="text-center fw-bold text-success">{{ number_format($sum['total_qty']) }}</td>
                                <td class="text-center fw-bold text-danger">{{ number_format($sum['total_amount'], 0) }} د.ع</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">لا توجد فواتير استلام في الفترة المحددة.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
            <span>
                تفاصيل المواد المستلمة
                @if($mode === 'single_supplier')
                    — {{ $selectedSupplier?->name ?? 'يرجى اختيار مجهز' }}
                @else
                    (جميع المجهزين)
                @endif
            </span>
            <span class="text-muted small">{{ $fromDate }} إلى {{ $toDate }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>تاريخ الاستلام</th>
                        <th>رقم الفاتورة</th>
                        @if($mode === 'all_suppliers')
                            <th>المجهز</th>
                        @endif
                        <th>المادة</th>
                        <th class="text-center">الوحدة</th>
                        <th class="text-center">العدد</th>
                        <th class="text-center">سعر الوحدة</th>
                        <th class="text-center">المجموع</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($itemRows as $row)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $row['received_at']?->format('Y-m-d') }}</td>
                            <td>
                                <a href="{{ route('purchases.show', $row['purchase_id']) }}" class="badge bg-light text-dark text-decoration-none border">
                                    {{ $row['invoice_number'] }}
                                </a>
                            </td>
                            @if($mode === 'all_suppliers')
                                <td>{{ $row['supplier_name'] }}</td>
                            @endif
                            <td class="fw-semibold">{{ $row['product_name'] }}</td>
                            <td class="text-center">{{ $row['unit'] }}</td>
                            <td class="text-center fw-bold text-success">{{ number_format($row['qty']) }}</td>
                            <td class="text-center">{{ number_format($row['unit_cost'], 2) }} د.ع</td>
                            <td class="text-center fw-bold text-danger">{{ number_format($row['subtotal'], 0) }} د.ع</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $mode === 'all_suppliers' ? 9 : 8 }}" class="text-center py-4 text-muted">
                                {{ ($mode === 'single_supplier' && ! $supplierId) ? 'اختر المجهز ثم اضغط عرض التقرير.' : 'لا توجد مواد مستلمة ضمن الفترة المحددة.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($itemRows->isNotEmpty())
                    <tfoot class="table-light">
                        <tr>
                            <th colspan="{{ $mode === 'all_suppliers' ? 6 : 5 }}" class="text-end">الإجمالي الكلي:</th>
                            <th class="text-center fw-bold">{{ number_format($grandQty) }}</th>
                            <th></th>
                            <th class="text-center fw-bold text-danger">{{ number_format($grandAmount, 0) }} د.ع</th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const supCol = document.getElementById('supplierFilterCol');
    function syncRecVisibility() {
        const selected = document.querySelector('input[name="mode"]:checked')?.value || 'all_suppliers';
        supCol.style.display = selected === 'single_supplier' ? '' : 'none';
    }
    document.querySelectorAll('.rec-mode-radio').forEach(r => r.addEventListener('change', syncRecVisibility));
    syncRecVisibility();
});
</script>
@endsection
