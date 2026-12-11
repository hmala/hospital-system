@extends('layouts.app')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <div class="card border-0 shadow-sm mb-4" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%); border-radius: 16px;">
        <div class="card-body p-4 text-white d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h4 class="fw-bold mb-1">
                    <i class="fas fa-chart-pie me-2"></i>بوابة تقارير المخزن الرئيسي والمجهزين
                </h4>
                <p class="mb-0 opacity-75 small">اختر التقرير المطلوب للمعاينة الفورية أو الطباعة الرسمية A4</p>
            </div>
            <a href="{{ route('inventory.index') }}" class="btn btn-light btn-sm rounded-pill px-3 fw-semibold">
                <i class="fas fa-warehouse me-1"></i> العودة للمخزون
            </a>
        </div>
    </div>

    <div class="row g-4">
        {{-- 1. تقارير المواد المصروفة --}}
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-header bg-white border-0 pt-3 pb-0">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle bg-primary bg-opacity-10 text-primary p-3">
                            <i class="fas fa-dolly-flatbed fa-lg"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold mb-0">تقارير المواد المصروفة من المخزن الرئيسي</h5>
                            <small class="text-muted">تشمل فلتر حالة الصرف والاستلام وطباعة A4</small>
                        </div>
                    </div>
                </div>
                <div class="card-body d-flex flex-column gap-2 pt-3">
                    <a href="{{ route('inventory.reports.issued', ['mode' => 'by_departments']) }}" class="btn btn-outline-primary text-end d-flex justify-content-between align-items-center py-2 px-3">
                        <span><strong>١- المصروف حسب كل قسم:</strong> المواد وقيمتها وكيفية صرفها لكل الأقسام</span>
                        <i class="fas fa-arrow-left"></i>
                    </a>
                    <a href="{{ route('inventory.reports.issued', ['mode' => 'single_department']) }}" class="btn btn-outline-primary text-end d-flex justify-content-between align-items-center py-2 px-3">
                        <span><strong>٢- المصروف لقسم معين:</strong> عدد كل مادة وسعرها ضمن فترة محددة</span>
                        <i class="fas fa-arrow-left"></i>
                    </a>
                    <a href="{{ route('inventory.reports.issued', ['mode' => 'single_product']) }}" class="btn btn-outline-primary text-end d-flex justify-content-between align-items-center py-2 px-3">
                        <span><strong>٣- صرف مادة معينة:</strong> حركة المادة لكل الأقسام أو لقسم معين بالتاريخ والعدد</span>
                        <i class="fas fa-arrow-left"></i>
                    </a>
                </div>
            </div>
        </div>

        {{-- 2. تقارير استلام المواد من المجهزين --}}
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-header bg-white border-0 pt-3 pb-0">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle bg-success bg-opacity-10 text-success p-3">
                            <i class="fas fa-truck-loading fa-lg"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold mb-0">تقارير استلام المواد من المجهزين</h5>
                            <small class="text-muted">فواتير الشراء والاستلام من المجهزين بالعدد والسعر والتاريخ</small>
                        </div>
                    </div>
                </div>
                <div class="card-body d-flex flex-column gap-2 pt-3">
                    <a href="{{ route('inventory.reports.received', ['mode' => 'all_suppliers']) }}" class="btn btn-outline-success text-end d-flex justify-content-between align-items-center py-2 px-3">
                        <span><strong>١- الاستلام من كل المجهزين:</strong> تقرير شامل لكل المجهزين ضمن فترة محددة</span>
                        <i class="fas fa-arrow-left"></i>
                    </a>
                    <a href="{{ route('inventory.reports.received', ['mode' => 'single_supplier']) }}" class="btn btn-outline-success text-end d-flex justify-content-between align-items-center py-2 px-3">
                        <span><strong>٢- الاستلام من مجهز واحد:</strong> مفصل بالعدد والسعر والتاريخ</span>
                        <i class="fas fa-arrow-left"></i>
                    </a>
                </div>
            </div>
        </div>

        {{-- 3. إرجاع المواد للمجهز + جرد المخزون --}}
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle bg-danger bg-opacity-10 text-danger p-3">
                            <i class="fas fa-reply-all fa-lg"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-1">استرجاع المواد للمجهز</h6>
                            <small class="text-muted">سجل سندات الإرجاع بالعدد والسعر والتاريخ</small>
                        </div>
                    </div>
                    <a href="{{ route('supplier-returns.index') }}" class="btn btn-danger btn-sm px-3">دخول</a>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle bg-dark bg-opacity-10 text-dark p-3">
                            <i class="fas fa-boxes fa-lg"></i>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-1">تقرير موجودات وأرصدة المخزن (A4)</h6>
                            <small class="text-muted">طباعة رسمية للأرصدة الحالية وقيمتها</small>
                        </div>
                    </div>
                    <a href="{{ route('inventory.print') }}" target="_blank" class="btn btn-dark btn-sm px-3">طباعة</a>
                </div>
            </div>
        </div>

        {{-- 4. روابط عمليات وإدارة المخزن --}}
        <div class="col-12">
            <div class="card border-0 shadow-sm" style="border-radius: 14px;">
                <div class="card-header bg-white border-0 pt-3 pb-2">
                    <h6 class="fw-bold mb-0"><i class="fas fa-th-large text-primary me-2"></i>روابط عمليات وإدارة المخزن</h6>
                </div>
                <div class="card-body pt-2">
                    <div class="row g-2">
                        @canany(['manage inventory', 'view products'])
                        <div class="col-md-3 col-sm-6">
                            <a href="{{ route('products.index') }}" class="btn btn-light border w-100 text-end d-flex justify-content-between align-items-center py-2">
                                <span><i class="fas fa-box text-primary me-2"></i>المواد</span>
                                <i class="fas fa-chevron-left small text-muted"></i>
                            </a>
                        </div>
                        @endcanany
                        @canany(['manage inventory', 'view suppliers'])
                        <div class="col-md-3 col-sm-6">
                            <a href="{{ route('suppliers.index') }}" class="btn btn-light border w-100 text-end d-flex justify-content-between align-items-center py-2">
                                <span><i class="fas fa-truck text-primary me-2"></i>الموردون</span>
                                <i class="fas fa-chevron-left small text-muted"></i>
                            </a>
                        </div>
                        @endcanany
                        @canany(['manage inventory', 'view inventory', 'create purchases', 'view purchases'])
                        <div class="col-md-3 col-sm-6">
                            <a href="{{ route('inventory.index') }}" class="btn btn-light border w-100 text-end d-flex justify-content-between align-items-center py-2">
                                <span><i class="fas fa-warehouse text-primary me-2"></i>المخزون</span>
                                <i class="fas fa-chevron-left small text-muted"></i>
                            </a>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <a href="{{ route('inventory.expiring') }}" class="btn btn-light border w-100 text-end d-flex justify-content-between align-items-center py-2">
                                <span><i class="fas fa-calendar-times text-warning me-2"></i>تنبيهات الصلاحية</span>
                                <i class="fas fa-chevron-left small text-muted"></i>
                            </a>
                        </div>
                        @endcanany
                        @canany(['manage inventory', 'manage locations'])
                        <div class="col-md-3 col-sm-6">
                            <a href="{{ route('locations.index') }}" class="btn btn-light border w-100 text-end d-flex justify-content-between align-items-center py-2">
                                <span><i class="fas fa-map-marker-alt text-primary me-2"></i>الأقسام</span>
                                <i class="fas fa-chevron-left small text-muted"></i>
                            </a>
                        </div>
                        @endcanany
                        @canany(['view stock transfers', 'view stock transfer requests'])
                        <div class="col-md-3 col-sm-6">
                            <a href="{{ route('stock-transfers.create') }}" class="btn btn-light border w-100 text-end d-flex justify-content-between align-items-center py-2">
                                <span><i class="fas fa-exchange-alt text-success me-2"></i>نقل المخزون</span>
                                <i class="fas fa-chevron-left small text-muted"></i>
                            </a>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <a href="{{ route('stock-transfers.requests.index') }}" class="btn btn-light border w-100 text-end d-flex justify-content-between align-items-center py-2">
                                <span><i class="fas fa-clipboard-list text-info me-2"></i>طلبات النقل</span>
                                <i class="fas fa-chevron-left small text-muted"></i>
                            </a>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <a href="{{ route('stock-transfers.returns.create') }}" class="btn btn-light border w-100 text-end d-flex justify-content-between align-items-center py-2">
                                <span><i class="fas fa-undo text-warning me-2"></i>إرجاع المخزون</span>
                                <i class="fas fa-chevron-left small text-muted"></i>
                            </a>
                        </div>
                        @endcanany
                        @canany(['manage inventory', 'create purchases', 'view purchases'])
                        <div class="col-md-3 col-sm-6">
                            <a href="{{ route('purchases.index') }}" class="btn btn-light border w-100 text-end d-flex justify-content-between align-items-center py-2">
                                <span><i class="fas fa-list-alt text-primary me-2"></i>قائمة المشتريات</span>
                                <i class="fas fa-chevron-left small text-muted"></i>
                            </a>
                        </div>
                        @endcanany
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
