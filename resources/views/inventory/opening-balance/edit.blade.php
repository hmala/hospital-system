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
                                <i class="fas fa-edit me-3"></i>تعديل الرصيد الافتتاحي
                            </h2>
                            <p class="mb-0 opacity-75">تعديل كمية وتكلفة الرصيد التأسيسي لمادة: {{ $batch->product?->name }}</p>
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

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card border-0 shadow-lg" style="border-radius: 15px;">
                <div class="card-header bg-light border-0 py-3" style="border-radius: 15px 15px 0 0;">
                    <div class="d-flex align-items-center">
                        <div class="bg-primary rounded-circle p-2 me-3">
                            <i class="fas fa-box-open text-white"></i>
                        </div>
                        <div>
                            <h5 class="mb-0 fw-bold">{{ $batch->product?->name }}</h5>
                            <small class="text-muted">الباركود: <code>{{ $batch->internal_barcode }}</code> | الموقع: <strong>{{ $batch->location?->name }}</strong></small>
                        </div>
                    </div>
                </div>

                <div class="card-body p-4">
                    @if($committedOutside > 0)
                    <div class="alert alert-warning border-0 shadow-sm rounded-3 mb-4">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-exclamation-triangle fs-3 me-3 text-warning"></i>
                            <div>
                                <h6 class="fw-bold mb-1">تنبيه حماية حركات الأقسام</h6>
                                <p class="mb-0 small">
                                    تم تحويل أو صرف <strong>{{ $committedOutside }}</strong> قطعة من هذه الوجبة إلى الردهات أو العمليات.
                                    لذا فإن <strong>الحد الأدنى المسموح به للكمية الجديدة هو: {{ $committedOutside }}</strong> لمنع حدوث أرصدة سالبة أو كسر حركات الأقسام.
                                </p>
                            </div>
                        </div>
                    </div>
                    @endif

                    <form action="{{ route('inventory.opening-balance.update', $batch) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="row g-4 mb-4">
                            <!-- Direct Actual Warehouse Shelf Quantity -->
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-success">
                                    <i class="fas fa-warehouse me-1"></i>الرصيد الفعلي المتبقي بالمخزن الآن (الموجود على الرف) <span class="text-danger">*</span>
                                </label>
                                <input type="number" name="current_qty" id="currentQtyInput" class="form-control form-control-lg border-success fw-bold text-success fs-5" value="{{ old('current_qty', $batch->current_qty) }}" min="0" required>
                                <div class="form-text text-muted">
                                    أدخل الكمية الفعلية الموجودة على الرف بالمخزن الآن مباشرة
                                </div>
                            </div>

                            <!-- Total Initial Inflow Quantity -->
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-primary">
                                    <i class="fas fa-layer-group me-1"></i>الكمية التأسيسية الكلية للمستشفى
                                </label>
                                <input type="number" name="qty" id="initialQtyInput" class="form-control form-control-lg fw-bold" value="{{ old('qty', $batch->initial_qty) }}" min="{{ max(1, $committedOutside) }}">
                                <div class="form-text">
                                    @if($committedOutside > 0)
                                        <span class="badge bg-warning-subtle text-dark border border-warning-subtle">
                                            محول للأقسام والردهات: {{ $committedOutside }}
                                        </span>
                                    @else
                                        المحول للأقسام: 0
                                    @endif
                                    (تُحسب تلقائياً = المتبقي بالمخزن + المحول للأقسام)
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">سعر التكلفة للوحدة (د.ع) <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" name="cost_price" class="form-control form-control-lg" value="{{ old('cost_price', $batch->cost_price) }}" min="0" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">تاريخ الانتهاء والصلاحية</label>
                                <input type="date" name="expiry_date" class="form-control" value="{{ old('expiry_date', $batch->expiry_date?->format('Y-m-d')) }}" {{ $batch->product?->is_perishable ? 'required' : '' }}>
                                @if($batch->product?->is_perishable)
                                    <small class="text-danger">مادة قابلة للتلف، تاريخ الصلاحية إلزامي</small>
                                @endif
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">رقم التشغيلة / اللوت (Lot Number)</label>
                                <input type="text" name="manufacturer_lot_number" class="form-control" value="{{ old('manufacturer_lot_number', $batch->manufacturer_lot_number) }}" placeholder="اختياري">
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold">باركود الشركة المصنعة (إن وجد)</label>
                                <input type="text" name="supplier_barcode" class="form-control" value="{{ old('supplier_barcode', $batch->supplier_barcode) }}" placeholder="اختياري">
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                            <a href="{{ route('inventory.opening-balance.index') }}" class="btn btn-outline-secondary px-4 rounded-pill">
                                إلغاء
                            </a>
                            <button type="submit" class="btn btn-primary px-5 py-2 rounded-pill fw-bold shadow">
                                <i class="fas fa-check-circle me-2"></i>حفظ التعديلات وتحديث الرصيد
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const currentQtyInput = document.getElementById('currentQtyInput');
    const initialQtyInput = document.getElementById('initialQtyInput');
    const committedOutside = {{ (int) $committedOutside }};

    if (currentQtyInput && initialQtyInput) {
        currentQtyInput.addEventListener('input', function () {
            const curVal = parseInt(this.value, 10);
            if (!isNaN(curVal) && curVal >= 0) {
                initialQtyInput.value = curVal + committedOutside;
            }
        });

        initialQtyInput.addEventListener('input', function () {
            const initVal = parseInt(this.value, 10);
            if (!isNaN(initVal)) {
                currentQtyInput.value = Math.max(0, initVal - committedOutside);
            }
        });
    }
});
</script>
@endsection
