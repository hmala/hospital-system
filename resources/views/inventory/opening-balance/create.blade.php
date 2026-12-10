@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-lg" style="background: linear-gradient(135deg, #0ea5e9 0%, #3b82f6 100%); border-radius: 20px;">
                <div class="card-body p-4 text-white">
                    <div class="d-flex justify-content-between align-items-center flex-column flex-md-row gap-3">
                        <div>
                            <h2 class="mb-1 fw-bold">
                                <i class="fas fa-plus-circle me-3"></i>إضافة رصيد افتتاحي للمخزون
                            </h2>
                            <p class="mb-0 opacity-75">إثبات كميات المواد التأسيسية وأسعار التكلفة في المستودع والمخازن</p>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="{{ route('inventory.opening-balance.index') }}" class="btn btn-light text-primary px-3 py-2 rounded-pill fw-bold">
                                <i class="fas fa-arrow-right me-1"></i>رجوع لقائمة الأرصدة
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

    <form action="{{ route('inventory.opening-balance.store') }}" method="POST" id="openingBalanceForm">
        @csrf

        <!-- Location Selection Card -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius: 15px;">
            <div class="card-body p-4">
                <div class="row align-items-center">
                    <div class="col-md-3">
                        <label class="form-label fw-bold text-dark mb-0">
                            <i class="fas fa-warehouse me-2 text-primary"></i>المخزن / الموقع المستهدف <span class="text-danger">*</span>
                        </label>
                        <small class="text-muted d-block">سيتم تسجيل الرصيد التأسيسي في هذا الموقع</small>
                    </div>
                    <div class="col-md-6">
                        <select name="location_id" id="locationSelect" class="form-select form-select-lg" required>
                            @foreach($locations as $loc)
                                <option value="{{ $loc->id }}" {{ (old('location_id', $mainLocation->id) == $loc->id) ? 'selected' : '' }}>
                                    {{ $loc->name }} ({{ $loc->type === 'main' ? 'المخزن الرئيسي المركزي' : 'قسم / ردهة فرعية' }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Items Card -->
        <div class="card border-0 shadow-lg mb-4" style="border-radius: 15px;">
            <div class="card-header bg-light border-0 py-3" style="border-radius: 15px 15px 0 0;">
                <div class="d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center">
                        <div class="bg-primary rounded-circle p-2 me-3">
                            <i class="fas fa-boxes text-white"></i>
                        </div>
                        <div>
                            <h5 class="mb-0 fw-bold">بنود المواد التأسيسية</h5>
                            <small class="text-muted">أدخل المواد، الكميات الافتتاحية، وأسعار التكلفة</small>
                        </div>
                    </div>
                    <button type="button" class="btn btn-outline-primary rounded-pill px-3 py-1 fw-bold" id="addRowBtn">
                        <i class="fas fa-plus me-1"></i>إضافة سطر مادة
                    </button>
                </div>
            </div>

            <div class="card-body p-4">
                <div class="table-responsive mb-3">
                    <table class="table table-hover align-middle mb-0" id="itemsTable">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 45px;">#</th>
                                <th style="min-width: 280px;">المادة <span class="text-danger">*</span></th>
                                <th style="width: 140px;">الكمية الافتتاحية <span class="text-danger">*</span></th>
                                <th style="width: 160px;">سعر التكلفة (د.ع) <span class="text-danger">*</span></th>
                                <th style="width: 170px;">تاريخ الصلاحية</th>
                                <th style="width: 150px;">رقم التشغيلة (Lot)</th>
                                <th class="text-center" style="width: 60px;">حذف</th>
                            </tr>
                        </thead>
                        <tbody id="itemsTableBody">
                            <tr class="item-row" data-row-idx="0">
                                <td class="text-center fw-bold text-muted row-number">1</td>
                                <td>
                                    <select name="items[0][product_id]" class="form-select product-select" required>
                                        <option value="">اختر المادة...</option>
                                        @foreach($products as $p)
                                            <option value="{{ $p->id }}" data-perishable="{{ $p->is_perishable ? '1' : '0' }}">
                                                {{ $p->name }} {{ $p->code ? "({$p->code})" : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-danger perishable-warning d-none">مادة قابلة للتلف: يلزم تحديد تاريخ انتهاء</small>
                                </td>
                                <td>
                                    <input type="number" name="items[0][qty]" class="form-control item-qty" min="1" placeholder="1" required>
                                </td>
                                <td>
                                    <input type="number" step="0.01" name="items[0][cost_price]" class="form-control item-cost" min="0" placeholder="0.00" required>
                                </td>
                                <td>
                                    <input type="date" name="items[0][expiry_date]" class="form-control item-expiry">
                                </td>
                                <td>
                                    <input type="text" name="items[0][manufacturer_lot_number]" class="form-control" placeholder="اختياري">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-danger btn-sm rounded-circle remove-row-btn" title="حذف السطر">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="row align-items-center mt-3 pt-3 border-top">
                    <div class="col-md-6">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-4" id="addMultipleRowsBtn">
                            <i class="fas fa-plus me-1"></i>إضافة 5 أسطر إضافية
                        </button>
                    </div>
                    <div class="col-md-6 text-end">
                        <button type="submit" class="btn btn-primary rounded-pill px-5 py-2 fw-bold shadow">
                            <i class="fas fa-save me-2"></i>تثبيت وحفظ الرصيد الافتتاحي
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    let rowIndex = 1;
    const tableBody = document.getElementById('itemsTableBody');

    // Products template options
    const productOptionsHtml = `{!! collect($products)->map(function($p) {
        return '<option value="'.$p->id.'" data-perishable="'.($p->is_perishable ? '1' : '0').'">'.htmlspecialchars($p->name.($p->code ? ' ('.$p->code.')' : '')).'</option>';
    })->implode('') !!}`;

    function createRow(index) {
        const tr = document.createElement('tr');
        tr.className = 'item-row';
        tr.dataset.rowIdx = index;
        tr.innerHTML = `
            <td class="text-center fw-bold text-muted row-number">${index + 1}</td>
            <td>
                <select name="items[${index}][product_id]" class="form-select product-select" required>
                    <option value="">اختر المادة...</option>
                    ${productOptionsHtml}
                </select>
                <small class="text-danger perishable-warning d-none">مادة قابلة للتلف: يلزم تحديد تاريخ انتهاء</small>
            </td>
            <td>
                <input type="number" name="items[${index}][qty]" class="form-control item-qty" min="1" placeholder="1" required>
            </td>
            <td>
                <input type="number" step="0.01" name="items[${index}][cost_price]" class="form-control item-cost" min="0" placeholder="0.00" required>
            </td>
            <td>
                <input type="date" name="items[${index}][expiry_date]" class="form-control item-expiry">
            </td>
            <td>
                <input type="text" name="items[${index}][manufacturer_lot_number]" class="form-control" placeholder="اختياري">
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-outline-danger btn-sm rounded-circle remove-row-btn" title="حذف السطر">
                    <i class="fas fa-trash-alt"></i>
                </button>
            </td>
        `;
        return tr;
    }

    function reindexRows() {
        const rows = tableBody.querySelectorAll('.item-row');
        rows.forEach((row, i) => {
            row.querySelector('.row-number').textContent = i + 1;
        });
    }

    document.getElementById('addRowBtn').addEventListener('click', function () {
        const row = createRow(rowIndex++);
        tableBody.appendChild(row);
        initProductSelect2(row);
        reindexRows();
    });

    document.getElementById('addMultipleRowsBtn').addEventListener('click', function () {
        for (let k = 0; k < 5; k++) {
            const row = createRow(rowIndex++);
            tableBody.appendChild(row);
            initProductSelect2(row);
        }
        reindexRows();
    });

    tableBody.addEventListener('click', function (e) {
        if (e.target.closest('.remove-row-btn')) {
            const rows = tableBody.querySelectorAll('.item-row');
            if (rows.length > 1) {
                e.target.closest('.item-row').remove();
                reindexRows();
            } else {
                alert('يجب أن تحتوي القائمة على سطر واحد على الأقل.');
            }
        }
    });

    function syncPerishableState(selectEl) {
        const selectedOpt = selectEl.options[selectEl.selectedIndex];
        const isPerishable = selectedOpt && selectedOpt.getAttribute('data-perishable') === '1';
        const row = selectEl.closest('.item-row');
        const warning = row.querySelector('.perishable-warning');
        const expiryInput = row.querySelector('.item-expiry');

        if (isPerishable) {
            warning.classList.remove('d-none');
            expiryInput.setAttribute('required', 'required');
        } else {
            warning.classList.add('d-none');
            expiryInput.removeAttribute('required');
        }
    }

    function initProductSelect2(rowElement) {
        if (typeof window.jQuery === 'undefined' || typeof window.jQuery.fn.select2 === 'undefined') {
            return;
        }
        const $select = window.jQuery(rowElement).find('.product-select');
        if (!$select.length || $select.hasClass('select2-hidden-accessible')) {
            return;
        }

        $select.select2({
            dir: 'rtl',
            width: '100%',
            placeholder: 'ابحث باسم المادة أو الكود...',
            allowClear: true,
            language: {
                noResults: function () {
                    return 'لا توجد مادة مطابقة';
                }
            }
        });

        $select.on('select2:select select2:clear change', function () {
            syncPerishableState(this);
        });
    }

    tableBody.querySelectorAll('.item-row').forEach(initProductSelect2);

    tableBody.addEventListener('change', function (e) {
        if (e.target.classList.contains('product-select')) {
            syncPerishableState(e.target);
        }
    });
});
</script>

<style>
    .select2-container--default .select2-selection--single {
        height: 38px;
        border: 1px solid #dee2e6;
        border-radius: 0.375rem;
        display: flex;
        align-items: center;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 36px;
        padding-right: 10px;
        padding-left: 28px;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px;
    }
</style>
@endsection
