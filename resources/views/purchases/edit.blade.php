@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-lg" style="background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); border-radius: 20px;">
                <div class="card-body p-4 text-white">
                    <div class="d-flex justify-content-between align-items-center flex-column flex-md-row gap-3">
                        <div>
                            <h2 class="mb-1 fw-bold">
                                <i class="fas fa-edit me-3"></i>تعديل فاتورة المشتريات
                            </h2>
                            <p class="mb-0 opacity-75">تعديل بيانات الفاتورة والمواد الواردة للمخزن الرئيسي.</p>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-light text-primary px-3 py-2 rounded-pill fw-bold">
                                <i class="fas fa-eye me-1"></i>عرض الفاتورة
                            </a>
                            <a href="{{ route('purchases.index') }}" class="btn btn-outline-light px-3 py-2 rounded-pill fw-bold">
                                <i class="fas fa-arrow-right me-1"></i>رجوع للقائمة
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-4">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Form -->
    <div class="row">
        <div class="col-12">
            <form action="{{ route('purchases.update', $purchase) }}" method="POST" id="purchaseForm">
                @csrf
                @method('PUT')

                <div class="card border-0 shadow-lg mb-4" style="border-radius: 15px;">
                    <div class="card-header bg-light border-0" style="border-radius: 15px 15px 0 0;">
                        <div class="d-flex align-items-center gap-3">
                            <div class="bg-primary rounded-circle p-2">
                                <i class="fas fa-info-circle text-white"></i>
                            </div>
                            <div>
                                <h5 class="mb-0 fw-bold">بيانات الفاتورة</h5>
                                <small class="text-muted">تعديل المورد ورقم الفاتورة</small>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-4">
                            <div class="col-md-6">
                                <div class="form-floating">
                                    <select name="supplier_id" id="supplierSelect" class="form-select" required>
                                        <option value="">اختر المورد</option>
                                        @foreach($suppliers as $supplier)
                                            <option value="{{ $supplier->id }}" {{ (old('supplier_id', $purchase->supplier_id) == $supplier->id) ? 'selected' : '' }}>
                                                {{ $supplier->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <label for="supplierSelect">المورد <span class="text-danger">*</span></label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-floating">
                                    <input type="text" name="invoice_number" class="form-control" id="invoiceNumber" value="{{ old('invoice_number', $purchase->invoice_number) }}" placeholder="رقم الفاتورة" required>
                                    <label for="invoiceNumber">رقم الفاتورة الورقية <span class="text-danger">*</span></label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-lg mb-4" style="border-radius: 15px;">
                    <div class="card-header bg-light border-0" style="border-radius: 15px 15px 0 0;">
                        <div class="d-flex align-items-center gap-3">
                            <div class="bg-success rounded-circle p-2">
                                <i class="fas fa-boxes text-white"></i>
                            </div>
                            <div>
                                <h5 class="mb-0 fw-bold">عناصر الفاتورة</h5>
                                <small class="text-muted">تعديل المواد، الكميات، وسعر التكلفة</small>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        @php
                            $optionsBuffer = '';
                            foreach ($products as $p) {
                                $optionsBuffer .= '<option value="' . $p->id . '" data-is-perishable="' . ($p->is_perishable ? '1' : '0') . '">' . e($p->name) . '</option>';
                            }
                        @endphp
                        <div class="row mb-3 align-items-center">
                            <div class="col-md-6">
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0 text-primary" style="border-radius: 10px 0 0 10px;"><i class="fas fa-search"></i></span>
                                    <input type="text" id="tableItemSearch" class="form-control border-start-0" placeholder="بحث سريع في أسطر الفاتورة (اسم المادة، الباركود، أو السعر)..." style="border-radius: 0 10px 10px 0;">
                                </div>
                            </div>
                            <div class="col-md-6 text-end">
                                <small class="text-muted fw-bold" id="filteredRowCount"></small>
                            </div>
                        </div>

                        <div class="table-responsive mb-3">
                            <table class="table table-hover align-middle mb-0" id="itemsTable">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width: 50px;">#</th>
                                        <th>المادة</th>
                                        <th style="width: 130px;">الكمية</th>
                                        <th style="width: 160px;">سعر التكلفة (د.ع)</th>
                                        <th style="width: 170px;">تاريخ الانتهاء</th>
                                        <th class="text-center" style="width: 90px;">حذف</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($purchase->items as $idx => $item)
                                    <tr id="row{{ $idx }}">
                                        <td class="text-center fw-bold row-index">{{ $idx + 1 }}</td>
                                        <td>
                                            <input type="hidden" name="items[{{ $idx }}][item_id]" value="{{ $item->id }}">
                                            <select name="items[{{ $idx }}][product_id]" class="form-control item-product" required>
                                                <option value="" data-is-perishable="0">اختر المادة...</option>
                                                {!! str_replace('value="' . $item->product_id . '"', 'value="' . $item->product_id . '" selected', $optionsBuffer) !!}
                                            </select>
                                            @php
                                                $itemMainQty = $item->stockBatches->where('location_id', $mainLocation->id)->sum('current_qty');
                                                $itemDisplacedQty = $item->stockBatches->where('location_id', '!=', $mainLocation->id)->sum('current_qty');
                                            @endphp
                                            <div class="d-flex flex-wrap gap-1 mt-1 align-items-center">
                                                @if($item->stockBatch)
                                                    <small class="text-muted">الباركود: <code>{{ $item->stockBatch->internal_barcode }}</code></small>
                                                @endif
                                                <span class="badge {{ $itemMainQty > 0 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-dark border border-warning-subtle' }}">
                                                    المتبقي بالمخزن الرئيسي: {{ $itemMainQty }}
                                                </span>
                                                @if($itemDisplacedQty > 0 && $itemMainQty == 0)
                                                    <small class="text-muted">(منقولة للأقسام — أي زيادة ستضاف للمخزن الرئيسي)</small>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <input type="number" name="items[{{ $idx }}][qty]" class="form-control" value="{{ $item->qty }}" min="1" required>
                                        </td>
                                        <td>
                                            <input type="number" step="0.01" name="items[{{ $idx }}][cost_price]" class="form-control" value="{{ $item->unit_cost }}" required>
                                        </td>
                                        <td>
                                            <input type="date" name="items[{{ $idx }}][expiry_date]" class="form-control expiry-date" value="{{ $item->expiry_date ? $item->expiry_date->format('Y-m-d') : '' }}">
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-danger btn-sm remove-row" title="حذف المادة">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex flex-column flex-sm-row gap-2 justify-content-between">
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-4" id="addRow">
                                <i class="fas fa-plus me-2"></i>إضافة مادة فارغة
                            </button>
                            <button type="submit" class="btn btn-primary rounded-pill px-5 fw-bold">
                                <i class="fas fa-save me-2"></i>حفظ التعديلات وتحديث المخزون
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
let rowIdx = {{ $purchase->items->count() }};
const productOptionsTemplate = `{!! $optionsBuffer !!}`;

const addRowButton = document.getElementById('addRow');
const itemsTableBody = document.querySelector('#itemsTable tbody');

function updateRowIndices() {
    document.querySelectorAll('#itemsTable tbody tr').forEach((tr, i) => {
        const indexCell = tr.querySelector('.row-index');
        if (indexCell) {
            indexCell.textContent = i + 1;
        }
    });
}

function filterItemsTable(query) {
    const term = (query || '').toLowerCase().trim();
    const rows = document.querySelectorAll('#itemsTable tbody tr');
    let visibleCount = 0;

    rows.forEach(function(row) {
        if (!term) {
            row.style.display = '';
            visibleCount++;
            return;
        }

        let textParts = [];

        // 1. Text inside inputs (qty, cost_price, expiry_date)
        row.querySelectorAll('input').forEach(function(input) {
            if (input.value) textParts.push(input.value);
        });

        // 2. Selected option text ONLY
        row.querySelectorAll('select.item-product').forEach(function(select) {
            if (select.value && select.selectedIndex >= 0) {
                const opt = select.options[select.selectedIndex];
                if (opt && opt.text && opt.value) {
                    textParts.push(opt.text);
                }
            }
        });

        // 3. Rendered Select2 text label
        row.querySelectorAll('.select2-selection__rendered').forEach(function(s2) {
            const title = s2.getAttribute('title') || s2.textContent;
            if (title && !title.includes('اختر')) {
                textParts.push(title);
            }
        });

        // 4. Badges / codes inside cells
        row.querySelectorAll('code, small, .badge').forEach(function(el) {
            if (el.textContent) textParts.push(el.textContent);
        });

        const combinedText = textParts.join(' ').toLowerCase();

        if (combinedText.includes(term)) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    const countElem = document.getElementById('filteredRowCount');
    if (countElem) {
        countElem.textContent = term !== '' ? `عناصر معروضة: ${visibleCount} من ${rows.length}` : '';
    }
}

function createRow(index) {
    return `
        <tr id="row${index}">
            <td class="text-center fw-bold row-index"></td>
            <td>
                <select name="items[${index}][product_id]" class="form-control item-product" required>
                    <option value=""></option>
                    ${productOptionsTemplate}
                </select>
            </td>
            <td><input type="number" name="items[${index}][qty]" class="form-control" min="1" required></td>
            <td><input type="number" step="0.01" name="items[${index}][cost_price]" class="form-control" required></td>
            <td><input type="date" name="items[${index}][expiry_date]" class="form-control expiry-date"></td>
            <td class="text-center">
                <button type="button" class="btn btn-danger btn-sm remove-row" title="حذف">
                    <i class="fas fa-trash-alt"></i>
                </button>
            </td>
        </tr>
    `;
}

function initSelect2OnRow(rowElement) {
    const select = $(rowElement).find('.item-product');
    if (select.length && typeof $.fn.select2 !== 'undefined') {
        select.select2({
            dir: 'rtl',
            width: '100%',
            placeholder: 'ادخل اسم المادة للبحث...',
            minimumInputLength: 1,
            language: {
                inputTooShort: function() {
                    return 'اكتب حرفاً أو أكثر للبحث عن المادة...';
                }
            },
            allowClear: true
        });
        select.on('select2:select select2:clear change', function() {
            const tr = $(this).closest('tr');
            const selectedVal = this.value;

            // التحقق من عدم تكرار المادة في سطر آخر
            if (selectedVal) {
                let duplicateTr = null;
                $('#itemsTable tbody tr').not(tr).each(function() {
                    const otherVal = $(this).find('.item-product').val();
                    if (otherVal && otherVal === selectedVal) {
                        duplicateTr = $(this);
                        return false;
                    }
                });

                if (duplicateTr) {
                    const rowNumber = duplicateTr.find('.row-index').text().trim() || 'آخر';
                    if (!confirm(`⚠️ تنبيه: هذه المادة مضافة مسبقاً في السطر رقم (${rowNumber})!\n\nهل تريد الاستمرار بإضافتها كسطر منفصل (لوجبة أو سعر مختلف)؟`)) {
                        $(this).val('').trigger('change.select2');
                        return;
                    }
                }
            }

            const expiryInput = tr.find('.expiry-date');
            const selectedOpt = this.options[this.selectedIndex];
            const isPerishable = selectedOpt ? selectedOpt.dataset.isPerishable === '1' : false;
            expiryInput.prop('required', isPerishable);
            if (!isPerishable) expiryInput.val('');

            // إعادة تفعيل الفلترة الفورية
            const searchInput = document.getElementById('tableItemSearch');
            if (searchInput && searchInput.value) {
                filterItemsTable(searchInput.value);
            }
        });
    }
}

$(document).ready(function() {
    if (typeof $.fn.select2 !== 'undefined') {
        $('#supplierSelect').select2({
            dir: 'rtl',
            width: '100%',
            placeholder: 'اختر أو ابحث عن المورد...',
            allowClear: true
        });
    }

    const searchInput = document.getElementById('tableItemSearch');
    if (searchInput) {
        ['input', 'keyup', 'change', 'paste'].forEach(function(evt) {
            searchInput.addEventListener(evt, function() {
                filterItemsTable(this.value);
            });
        });
    }

    // تفعيل البحث والتحقق للأسطر الموجودة مسبقاً
    document.querySelectorAll('#itemsTable tbody tr').forEach((tr) => {
        initSelect2OnRow(tr);
    });

    addRowButton.addEventListener('click', function() {
        itemsTableBody.insertAdjacentHTML('beforeend', createRow(rowIdx));
        const newRow = itemsTableBody.lastElementChild;
        initSelect2OnRow(newRow);
        rowIdx++;
        updateRowIndices();
    });

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.remove-row');
        if (btn) {
            btn.closest('tr').remove();
            updateRowIndices();
            if (searchInput && searchInput.value) {
                filterItemsTable(searchInput.value);
            }
        }
    });
});
</script>

<style>
    .card {
        transition: all 0.3s ease;
    }
    .form-control, .form-select {
        border-radius: 10px;
    }
    .select2-container--default .select2-selection--single {
        height: 48px;
        border-radius: 10px;
        border: 1px solid #ced4da;
        display: flex;
        align-items: center;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 46px;
    }
</style>
@endsection
