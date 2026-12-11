@extends('layouts.app')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark">
                <i class="fas fa-reply-all text-danger me-2"></i>سند إرجاع مواد من المخزن الرئيسي إلى المجهز
            </h4>
            <p class="text-muted small mb-0">المصدر: {{ $mainLocation->name }} (يتم خصم الكمية مباشرة من الوجبة المختارة)</p>
        </div>
        <a href="{{ route('supplier-returns.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-right me-1"></i> العودة للسجل
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('supplier-returns.store') }}" id="supplierReturnForm">
        @csrf
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-bold">بيانات الإرجاع الأساسية</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">المجهز <span class="text-danger">*</span></label>
                        <select name="supplier_id" class="form-select" required>
                            <option value="">-- اختر المجهز --</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">فاتورة الشراء (اختياري)</label>
                        <select name="purchase_id" class="form-select">
                            <option value="">-- بدون ربط بفاتورة --</option>
                            @foreach($purchases as $purchase)
                                <option value="{{ $purchase->id }}" @selected(old('purchase_id') == $purchase->id)>
                                    {{ $purchase->invoice_number ?: ('#' . $purchase->id) }} — {{ $purchase->supplier?->name }} ({{ $purchase->received_at?->format('Y-m-d') }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">تاريخ الإرجاع <span class="text-danger">*</span></label>
                        <input type="date" name="return_date" class="form-control" value="{{ old('return_date', now()->format('Y-m-d')) }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">سبب الإرجاع / ملاحظات</label>
                        <input type="text" name="reason" class="form-control" value="{{ old('reason') }}" placeholder="مثال: قرب انتهاء الصلاحية، تلف تغليف، فائض عن الحاجة...">
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-bold">المواد المراد إرجاعها من {{ $mainLocation->name }}</span>
                <button type="button" class="btn btn-sm btn-outline-primary" id="addReturnRow">
                    <i class="fas fa-plus me-1"></i> إضافة مادة
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0" id="returnItemsTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 44%">المادة / الوجبة المتوفرة</th>
                            <th class="text-center" style="width: 12%">المتاح</th>
                            <th class="text-center" style="width: 14%">العدد المرتجع</th>
                            <th class="text-center" style="width: 15%">سعر الوحدة</th>
                            <th class="text-center" style="width: 15%">الإجمالي</th>
                            <th style="width: 5%"></th>
                        </tr>
                    </thead>
                    <tbody id="returnItemsBody"></tbody>
                    <tfoot class="table-light">
                        <tr>
                            <th colspan="2" class="text-end">الإجمالي الكلي:</th>
                            <th class="text-center fw-bold" id="grandTotalQty">0</th>
                            <th></th>
                            <th class="text-center fw-bold text-danger" id="grandTotalAmount">0 د.ع</th>
                            <th></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('supplier-returns.index') }}" class="btn btn-light border">إلغاء</a>
            <button type="submit" class="btn btn-danger px-4">
                <i class="fas fa-save me-1"></i> حفظ وتثبيت الإرجاع للمجهز
            </button>
        </div>
    </form>
</div>

<template id="batchOptionsTemplate">
    <option value="">-- اختر المادة والوجبة --</option>
    @foreach($batches as $batch)
        <option
            value="{{ $batch->id }}"
            data-available="{{ $batch->current_qty }}"
            data-cost="{{ (float) $batch->cost_price }}"
        >
            {{ $batch->product?->name ?? 'مادة' }} | متاح: {{ $batch->current_qty }} | كلفة: {{ number_format((float) $batch->cost_price, 2) }} | صلاحية: {{ $batch->expiry_date ? \Carbon\Carbon::parse($batch->expiry_date)->format('Y-m-d') : 'بدون' }}
        </option>
    @endforeach
</template>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tbody = document.getElementById('returnItemsBody');
    const templateHtml = document.getElementById('batchOptionsTemplate').innerHTML;
    let rowIndex = 0;

    function recalcTotals() {
        let totalQty = 0;
        let totalAmount = 0;
        tbody.querySelectorAll('tr').forEach(tr => {
            const qty = parseFloat(tr.querySelector('.qty-input').value) || 0;
            const cost = parseFloat(tr.querySelector('.cost-input').value) || 0;
            const sub = qty * cost;
            tr.querySelector('.subtotal-cell').textContent = sub.toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' د.ع';
            totalQty += qty;
            totalAmount += sub;
        });
        document.getElementById('grandTotalQty').textContent = totalQty.toLocaleString('en-US');
        document.getElementById('grandTotalAmount').textContent = totalAmount.toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' د.ع';
    }

    function addRow() {
        const idx = rowIndex++;
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <select name="items[${idx}][stock_batch_id]" class="form-select form-select-sm batch-select" required>
                    ${templateHtml}
                </select>
            </td>
            <td class="text-center fw-bold text-primary available-cell">-</td>
            <td>
                <input type="number" name="items[${idx}][qty]" class="form-control form-control-sm text-center qty-input" min="1" value="1" required>
            </td>
            <td>
                <input type="number" step="0.01" min="0" name="items[${idx}][unit_cost]" class="form-control form-control-sm text-center cost-input" value="0" required>
            </td>
            <td class="text-center fw-semibold subtotal-cell">0 د.ع</td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger remove-row"><i class="fas fa-trash"></i></button>
            </td>
        `;

        const select = tr.querySelector('.batch-select');
        const qtyInput = tr.querySelector('.qty-input');
        const costInput = tr.querySelector('.cost-input');
        const availableCell = tr.querySelector('.available-cell');

        select.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            const avail = parseInt(opt?.dataset?.available || '0', 10);
            const cost = parseFloat(opt?.dataset?.cost || '0');
            availableCell.textContent = avail > 0 ? avail : '-';
            if (avail > 0) {
                qtyInput.max = avail;
                if ((parseInt(qtyInput.value, 10) || 1) > avail) qtyInput.value = avail;
            } else {
                qtyInput.removeAttribute('max');
            }
            costInput.value = cost.toFixed(2);
            recalcTotals();
        });

        qtyInput.addEventListener('input', recalcTotals);
        costInput.addEventListener('input', recalcTotals);
        tr.querySelector('.remove-row').addEventListener('click', function () {
            if (tbody.querySelectorAll('tr').length > 1) {
                tr.remove();
                recalcTotals();
            }
        });

        tbody.appendChild(tr);
    }

    document.getElementById('addReturnRow').addEventListener('click', addRow);
    addRow();
});
</script>
@endsection
