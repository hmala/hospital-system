@extends('layouts.app')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark">
                <i class="fas fa-chart-bar text-primary me-2"></i>تقارير المواد المصروفة من المخزن الرئيسي
            </h4>
            <p class="text-muted small mb-0">
                المصدر: {{ $mainLocation?->name ?? 'المخزن الرئيسي' }} — متابعة المصروفات حسب كل قسم أو لقسم محدد أو لمادة محددة
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('inventory.reports.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-right me-1"></i> بوابة التقارير
            </a>
            <a href="{{ route('inventory.reports.issued.print', request()->query()) }}" target="_blank" class="btn btn-dark btn-sm">
                <i class="fas fa-print me-1"></i> طباعة التقرير A4
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('inventory.reports.issued') }}" id="issuedReportFilterForm">
                <div class="btn-group w-100 mb-3" role="group">
                    <input type="radio" class="btn-check mode-radio" name="mode" id="modeByDepts" value="by_departments" @checked($mode === 'by_departments')>
                    <label class="btn btn-outline-primary fw-semibold" for="modeByDepts">
                        <i class="fas fa-sitemap me-1"></i> ١- حسب كل قسم (كامل)
                    </label>

                    <input type="radio" class="btn-check mode-radio" name="mode" id="modeSingleDept" value="single_department" @checked($mode === 'single_department')>
                    <label class="btn btn-outline-primary fw-semibold" for="modeSingleDept">
                        <i class="fas fa-clinic-medical me-1"></i> ٢- إلى قسم معين
                    </label>

                    <input type="radio" class="btn-check mode-radio" name="mode" id="modeSingleProd" value="single_product" @checked($mode === 'single_product')>
                    <label class="btn btn-outline-primary fw-semibold" for="modeSingleProd">
                        <i class="fas fa-pills me-1"></i> ٣- لمادة معينة
                    </label>
                </div>

                <div class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">من تاريخ</label>
                        <input type="date" name="from_date" class="form-control form-control-sm" value="{{ $fromDate }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">إلى تاريخ</label>
                        <input type="date" name="to_date" class="form-control form-control-sm" value="{{ $toDate }}" required>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">حالة الصرف والاستلام</label>
                        <select name="receipt_status" class="form-select form-select-sm">
                            <option value="all" @selected($receiptStatus === 'all')>كل المصروف (تأكيد الصرف)</option>
                            <option value="received" @selected($receiptStatus === 'received')>مؤكد الاستلام فقط</option>
                            <option value="pending_receipt" @selected($receiptStatus === 'pending_receipt')>مصروف بانتظار الاستلام</option>
                        </select>
                    </div>

                    <div class="col-md-3" id="locationFilterCol" style="{{ $mode === 'by_departments' ? 'display:none;' : '' }}">
                        <label class="form-label small fw-semibold">
                            القسم المستلم
                            <span id="locationAllHint" class="text-muted fw-normal" style="{{ $mode === 'single_product' ? '' : 'display:none;' }}">(اختياري: كل الأقسام)</span>
                        </label>
                        <select name="to_location_id" class="form-select form-select-sm" id="toLocationSelect">
                            <option value="">{{ $mode === 'single_product' ? 'كل الأقسام' : '-- اختر القسم --' }}</option>
                            @foreach($locations as $loc)
                                <option value="{{ $loc->id }}" @selected($locationId == $loc->id)>{{ $loc->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3" id="productFilterCol" style="{{ $mode === 'single_product' ? '' : 'display:none;' }}">
                        <label class="form-label small fw-semibold">المادة</label>
                        <select name="product_id" class="form-select form-select-sm" id="productSelect">
                            <option value="">-- اختر المادة --</option>
                            @foreach($products as $prod)
                                <option value="{{ $prod->id }}" @selected($productId == $prod->id)>{{ $prod->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                            <i class="fas fa-search me-1"></i> عرض التقرير
                        </button>
                        <a href="{{ route('inventory.reports.issued') }}" class="btn btn-outline-secondary btn-sm">إعادة</a>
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
                        <div class="text-muted small">عدد الأقسام المستفيدة</div>
                        <div class="fs-4 fw-bold text-primary">{{ number_format($departmentGroups->count()) }}</div>
                    </div>
                    <div class="rounded-circle bg-primary bg-opacity-10 p-3 text-primary">
                        <i class="fas fa-hospital-alt fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">إجمالي الكميات المصروفة</div>
                        <div class="fs-4 fw-bold text-dark">{{ number_format($grandQty) }}</div>
                    </div>
                    <div class="rounded-circle bg-info bg-opacity-10 p-3 text-info">
                        <i class="fas fa-boxes fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">إجمالي القيمة المصروفة</div>
                        <div class="fs-4 fw-bold text-danger">{{ number_format($grandValue, 0) }} <small class="fs-6">د.ع</small></div>
                    </div>
                    <div class="rounded-circle bg-danger bg-opacity-10 p-3 text-danger">
                        <i class="fas fa-coins fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($mode === 'by_departments')
        @forelse($departmentGroups as $dept)
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="fw-bold text-primary fs-6">
                        <i class="fas fa-building me-1"></i> {{ $dept['location_name'] }}
                    </div>
                    <div class="d-flex gap-3 small">
                        <span>عدد المواد: <strong>{{ number_format($dept['items_count']) }}</strong></span>
                        <span>إجمالي العدد: <strong>{{ number_format($dept['total_qty']) }}</strong></span>
                        <span class="text-danger">إجمالي القيمة: <strong>{{ number_format($dept['total_value'], 0) }} د.ع</strong></span>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 5%">#</th>
                                <th style="width: 28%">المادة</th>
                                <th class="text-center" style="width: 10%">الوحدة</th>
                                <th class="text-center" style="width: 10%">العدد المصروف</th>
                                <th class="text-center" style="width: 12%">متوسط السعر</th>
                                <th class="text-center" style="width: 13%">القيمة</th>
                                <th style="width: 22%">تفاصيل الصرف (التاريخ / الكمية / الحالة)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($dept['items'] as $item)
                                <tr>
                                    <td class="text-center">{{ $loop->iteration }}</td>
                                    <td class="fw-semibold">{{ $item['product_name'] }}</td>
                                    <td class="text-center">{{ $item['unit'] }}</td>
                                    <td class="text-center fw-bold text-primary">{{ number_format($item['total_qty']) }}</td>
                                    <td class="text-center">{{ number_format($item['avg_cost'], 2) }}</td>
                                    <td class="text-center fw-bold text-danger">{{ number_format($item['total_value'], 0) }} د.ع</td>
                                    <td class="small">
                                        @foreach($item['movements'] as $mv)
                                            <div class="border-bottom py-1 last:border-0">
                                                <span class="fw-semibold">{{ $mv['issued_at']?->format('Y-m-d H:i') }}</span>
                                                — عدد: <strong>{{ number_format($mv['qty']) }}</strong>
                                                <span class="badge bg-light text-dark border">{{ $mv['status_label'] }}</span>
                                            </div>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center py-5 text-muted">لا توجد مصروفات من المخزن الرئيسي ضمن الفترة المحددة.</div>
            </div>
        @endforelse
    @elseif($mode === 'single_department')
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>المواد المصروفة إلى: {{ $selectedLocation?->name ?? 'يرجى اختيار قسم' }}</span>
                <span class="text-muted small">{{ $fromDate }} إلى {{ $toDate }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>المادة</th>
                            <th class="text-center">الوحدة</th>
                            <th class="text-center">العدد المصروف</th>
                            <th class="text-center">سعر الوحدة</th>
                            <th class="text-center">الإجمالي</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($singleDeptItems as $item)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td class="fw-semibold">{{ $item['product_name'] }}</td>
                                <td class="text-center">{{ $item['unit'] }}</td>
                                <td class="text-center fw-bold text-primary">{{ number_format($item['total_qty']) }}</td>
                                <td class="text-center">{{ number_format($item['avg_cost'], 2) }} د.ع</td>
                                <td class="text-center fw-bold text-danger">{{ number_format($item['total_value'], 0) }} د.ع</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    {{ $locationId ? 'لا توجد مصروفات لهذا القسم في الفترة المحددة.' : 'اختر القسم ثم اضغط عرض التقرير.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($singleDeptItems->isNotEmpty())
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="3" class="text-end">الإجمالي الكلي:</th>
                                <th class="text-center fw-bold">{{ number_format($grandQty) }}</th>
                                <th></th>
                                <th class="text-center fw-bold text-danger">{{ number_format($grandValue, 0) }} د.ع</th>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @else
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>
                    حركة صرف المادة: {{ $selectedProduct?->name ?? 'يرجى اختيار مادة' }}
                    ({{ $selectedLocation?->name ?? 'كل الأقسام' }})
                </span>
                <span class="text-muted small">{{ $fromDate }} إلى {{ $toDate }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>تاريخ الصرف</th>
                            <th>القسم المستلم</th>
                            <th class="text-center">العدد المصروف</th>
                            <th class="text-center">سعر الوحدة</th>
                            <th class="text-center">القيمة</th>
                            <th>الحالة / الملاحظات</th>
                            <th>المسؤول</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $row['issued_at']?->format('Y-m-d H:i') }}</td>
                                <td class="fw-semibold">{{ $row['to_location_name'] }}</td>
                                <td class="text-center fw-bold text-primary">{{ number_format($row['qty']) }}</td>
                                <td class="text-center">{{ number_format($row['unit_cost'], 2) }} د.ع</td>
                                <td class="text-center fw-bold text-danger">{{ number_format($row['total_value'], 0) }} د.ع</td>
                                <td class="small">{{ $row['status_label'] }}</td>
                                <td class="small">{{ $row['user_name'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    {{ $productId ? 'لا توجد حركات صرف لهذه المادة في الفترة المحددة.' : 'اختر المادة ثم اضغط عرض التقرير.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($rows->isNotEmpty())
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="3" class="text-end">الإجمالي الكلي:</th>
                                <th class="text-center fw-bold">{{ number_format($grandQty) }}</th>
                                <th></th>
                                <th class="text-center fw-bold text-danger">{{ number_format($grandValue, 0) }} د.ع</th>
                                <th colspan="2"></th>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const locCol = document.getElementById('locationFilterCol');
    const prodCol = document.getElementById('productFilterCol');
    const locHint = document.getElementById('locationAllHint');
    const locSelect = document.getElementById('toLocationSelect');

    function syncFilterVisibility() {
        const selectedMode = document.querySelector('input[name="mode"]:checked')?.value || 'by_departments';
        if (selectedMode === 'by_departments') {
            locCol.style.display = 'none';
            prodCol.style.display = 'none';
        } else if (selectedMode === 'single_department') {
            locCol.style.display = '';
            prodCol.style.display = 'none';
            locHint.style.display = 'none';
            if (locSelect.options[0]) locSelect.options[0].textContent = '-- اختر القسم --';
        } else {
            locCol.style.display = '';
            prodCol.style.display = '';
            locHint.style.display = '';
            if (locSelect.options[0]) locSelect.options[0].textContent = 'كل الأقسام';
        }
    }

    document.querySelectorAll('.mode-radio').forEach(radio => {
        radio.addEventListener('change', syncFilterVisibility);
    });
    syncFilterVisibility();
});
</script>
@endsection
