@extends('layouts.app')

@section('content')
<div class="container-fluid px-4 py-3">
    <!-- Header -->
    <div class="row align-items-center mb-4">
        <div class="col-md-7">
            <h3 class="fw-bold mb-1 text-dark">
                <i class="fas fa-file-invoice-dollar text-primary me-2"></i>
                محاسبة وتصفية العمليات الجراحية
            </h3>
            <p class="text-muted small mb-0">
                مراجعة وتوزيع الحصص المالية للجراحين والمخدرين، كلف مستلزمات الصالة والردهات، واحتساب إيرادات المستشفى والترحيل المحاسبي
            </p>
        </div>
        <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex justify-content-md-end gap-2">
            <a href="{{ route('cashier.surgeries.index') }}" class="btn btn-outline-secondary shadow-sm">
                <i class="fas fa-cash-register me-1"></i> كاشير العمليات
            </a>
            <a href="{{ route('surgeries.index') }}" class="btn btn-outline-primary shadow-sm">
                <i class="fas fa-procedures me-1"></i> سجل العمليات
            </a>
        </div>
    </div>

    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm border-start border-success border-4 rounded-3 h-100 {{ $activeTab === 'ready' ? 'bg-success bg-opacity-10' : '' }}">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small fw-semibold d-block">جاهزة للتسوية النهائية</span>
                            <h3 class="fw-bold mb-0 text-success mt-1">{{ number_format($counts['ready']) }}</h3>
                            <span class="badge bg-success bg-opacity-25 text-success small mt-1">مخرجة / مكتملة بالصالة</span>
                        </div>
                        <div class="rounded-circle bg-success bg-opacity-10 p-3 text-success">
                            <i class="fas fa-check-double fa-lg"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm border-start border-info border-4 rounded-3 h-100 {{ $activeTab === 'inpatient' ? 'bg-info bg-opacity-10' : '' }}">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small fw-semibold d-block">قيد الإقامة بالردهة</span>
                            <h3 class="fw-bold mb-0 text-info mt-1">{{ number_format($counts['inpatient']) }}</h3>
                            <span class="badge bg-info bg-opacity-25 text-info small mt-1">حساب مفتوح للمتابعة</span>
                        </div>
                        <div class="rounded-circle bg-info bg-opacity-10 p-3 text-info">
                            <i class="fas fa-bed fa-lg"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm border-start border-primary border-4 rounded-3 h-100 {{ $activeTab === 'settled' ? 'bg-primary bg-opacity-10' : '' }}">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small fw-semibold d-block">شيتات مسواة ومرحلة</span>
                            <h3 class="fw-bold mb-0 text-primary mt-1">{{ number_format($counts['settled']) }}</h3>
                            <span class="badge bg-primary bg-opacity-25 text-primary small mt-1">أرشيف التصفية المعتمد</span>
                        </div>
                        <div class="rounded-circle bg-primary bg-opacity-10 p-3 text-primary">
                            <i class="fas fa-lock fa-lg"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm border-start border-warning border-4 rounded-3 h-100 {{ $activeTab === 'pending_price' ? 'bg-warning bg-opacity-10' : '' }}">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <span class="text-muted small fw-semibold d-block">معلقة لمراجعة الأسعار</span>
                            <h3 class="fw-bold mb-0 text-warning mt-1">{{ number_format($counts['pending_price']) }}</h3>
                            <span class="badge bg-warning bg-opacity-25 text-warning small mt-1">تعديل سعر / أجهزة</span>
                        </div>
                        <div class="rounded-circle bg-warning bg-opacity-10 p-3 text-warning">
                            <i class="fas fa-tags fa-lg"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Alerts -->
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 d-flex align-items-center" role="alert">
            <i class="fas fa-check-circle fa-lg me-2"></i>
            <div>{{ session('success') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 d-flex align-items-center" role="alert">
            <i class="fas fa-exclamation-triangle fa-lg me-2"></i>
            <div>{{ session('error') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- Main Container Card -->
    <div class="card border-0 shadow-sm rounded-3">
        <!-- Navigation Tabs & Search Toolbar -->
        <div class="card-header bg-white border-bottom p-3">
            <div class="row g-3 align-items-center">
                <!-- Tabs -->
                <div class="col-lg-7">
                    <ul class="nav nav-pills flex-nowrap overflow-auto pb-1" style="white-space: nowrap;">
                        <li class="nav-item me-2">
                            <a class="nav-link px-3 py-2 fw-semibold {{ $activeTab === 'ready' ? 'active bg-success' : 'text-dark bg-light' }}"
                               href="{{ route('accountant.surgeries.index', array_merge(request()->except('page'), ['tab' => 'ready'])) }}">
                                <i class="fas fa-check-circle me-1"></i>
                                جاهزة للتسوية
                                <span class="badge bg-white text-dark ms-1">{{ $counts['ready'] }}</span>
                            </a>
                        </li>
                        <li class="nav-item me-2">
                            <a class="nav-link px-3 py-2 fw-semibold {{ $activeTab === 'inpatient' ? 'active bg-info text-white' : 'text-dark bg-light' }}"
                               href="{{ route('accountant.surgeries.index', array_merge(request()->except('page'), ['tab' => 'inpatient'])) }}">
                                <i class="fas fa-bed me-1"></i>
                                قيد الرقود والمتابعة
                                <span class="badge bg-white text-dark ms-1">{{ $counts['inpatient'] }}</span>
                            </a>
                        </li>
                        <li class="nav-item me-2">
                            <a class="nav-link px-3 py-2 fw-semibold {{ $activeTab === 'settled' ? 'active bg-primary' : 'text-dark bg-light' }}"
                               href="{{ route('accountant.surgeries.index', array_merge(request()->except('page'), ['tab' => 'settled'])) }}">
                                <i class="fas fa-lock me-1"></i>
                                شيتات مسواة
                                <span class="badge bg-white text-dark ms-1">{{ $counts['settled'] }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link px-3 py-2 fw-semibold {{ $activeTab === 'pending_price' ? 'active bg-warning text-dark' : 'text-dark bg-light' }}"
                               href="{{ route('accountant.surgeries.index', array_merge(request()->except('page'), ['tab' => 'pending_price'])) }}">
                                <i class="fas fa-tag me-1"></i>
                                معلقة للتسعير
                                <span class="badge bg-white text-dark ms-1">{{ $counts['pending_price'] }}</span>
                            </a>
                        </li>
                    </ul>
                </div>

                <!-- Filter / Search Form -->
                <div class="col-lg-5">
                    <form method="GET" action="{{ route('accountant.surgeries.index') }}" class="d-flex gap-2">
                        <input type="hidden" name="tab" value="{{ $activeTab }}">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0">
                                <i class="fas fa-search text-muted"></i>
                            </span>
                            <input type="text" name="search" value="{{ $search }}" class="form-control border-start-0"
                                   placeholder="بحث بالاسم، رقم الملف، الجراح، أو نوع العملية..." autocomplete="off">
                            @if($search)
                                <a href="{{ route('accountant.surgeries.index', ['tab' => $activeTab]) }}" class="btn btn-outline-secondary">
                                    <i class="fas fa-times"></i>
                                </a>
                            @endif
                            <button type="submit" class="btn btn-primary px-3">بحث</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Surgeries Table -->
        <div class="card-body p-0">
            @if($surgeries->isEmpty())
                <div class="text-center py-5">
                    <div class="mb-3 text-muted">
                        <i class="fas fa-file-invoice fa-4x opacity-25"></i>
                    </div>
                    <h5 class="fw-bold text-secondary">لا توجد عمليات في هذا التبويب حالياً</h5>
                    <p class="text-muted small mb-0">يمكنك التنقل بين التبويبات الأخرى أو تغيير معايير البحث.</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-nowrap">
                        <thead class="table-light text-secondary small fw-bold">
                            <tr>
                                <th class="ps-3" style="width: 70px;">#</th>
                                <th>المريض ورقم الإضبارة</th>
                                <th>نوع العملية وتاريخها</th>
                                <th>الجراح والمخدر</th>
                                <th>الغرفة وحالة الرقود</th>
                                <th>المبالغ المسددة</th>
                                <th>حالة التصفية</th>
                                <th class="text-center pe-3" style="width: 140px;">الإجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($surgeries as $surgery)
                                @php
                                    $patientUser = $surgery->patient?->user;
                                    $isDischarged = !is_null($surgery->discharged_at);
                                    $isSettled = ($surgery->billing_status === 'settled') || !is_null($surgery->settlement);
                                    $totalPaid = (float) $surgery->payments->sum('amount');
                                    $patientFee = (float) $surgery->getTotalSurgeryPatientFee();
                                @endphp
                                <tr>
                                    <td class="ps-3 fw-bold text-primary">
                                        #{{ $surgery->id }}
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $patientUser?->name ?? 'غير محدد' }}</div>
                                        <div class="text-muted small">
                                            <span><i class="fas fa-id-card-alt me-1"></i>{{ $surgery->patient?->national_id ?? $surgery->patient?->medical_record_number ?? 'لا يوجد' }}</span>
                                            @if($patientUser?->phone)
                                                <span class="ms-2"><i class="fas fa-phone-alt me-1"></i>{{ $patientUser->phone }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $surgery->surgery_type }}</div>
                                        @if($surgery->additionalOperations->isNotEmpty())
                                            <div class="mt-1 d-flex flex-column gap-1">
                                                @foreach($surgery->additionalOperations as $idx => $addOp)
                                                    <div class="d-flex align-items-center gap-1 flex-wrap small">
                                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">+ عملية #{{ $idx + 2 }}: {{ $addOp->surgicalOperation?->name ?? 'إضافية' }} ({{ number_format($addOp->fee, 0) }} د.ع)</span>
                                                        <a href="{{ route('accountant.surgeries.review', ['surgery' => $surgery->id, 'op_id' => $addOp->id]) }}" class="badge {{ $addOp->settlement ? 'bg-primary' : 'bg-warning text-dark' }} text-decoration-none">
                                                            {{ $addOp->settlement ? 'تم تقسيمها' : 'شيت #'.($idx + 2) }}
                                                        </a>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                        @php
                                            $rowSplitExtras = $surgery->extraServices->filter(fn ($es) => ! $es->is_package_included && $es->actual_paid_amount > 0 && ($es->service?->requires_settlement_split || $es->settlement));
                                        @endphp
                                        @if($rowSplitExtras->isNotEmpty())
                                            <div class="mt-1 d-flex flex-column gap-1">
                                                @foreach($rowSplitExtras as $esRow)
                                                    <div class="d-flex align-items-center gap-1 flex-wrap small">
                                                        <span class="badge bg-light text-dark border">+ خدمة: {{ $esRow->name ?: ($esRow->service?->name ?? 'متفرقة') }} ({{ number_format($esRow->actual_paid_amount, 0) }} د.ع)</span>
                                                        <a href="{{ route('accountant.surgeries.review', ['surgery' => $surgery->id, 'extra_id' => $esRow->id]) }}" class="badge {{ $esRow->settlement ? 'bg-primary' : 'bg-warning text-dark' }} text-decoration-none">
                                                            {{ $esRow->settlement ? ($esRow->settlement->status === 'posted' ? 'مرحلة' : 'تم تقسيمها') : 'شيت خدمة' }}
                                                        </a>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                        <div class="text-muted small mt-1">
                                            <i class="far fa-calendar-alt me-1"></i>{{ $surgery->scheduled_date ? \Carbon\Carbon::parse($surgery->scheduled_date)->format('Y-m-d') : '-' }}
                                            @if($surgery->operationTheater)
                                                <span class="badge bg-light text-secondary border ms-1">{{ $surgery->operationTheater->name }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark">
                                            <i class="fas fa-user-md text-primary me-1"></i>
                                            {{ $surgery->doctor?->user?->name ?? $surgery->surgeon_name ?? 'غير محدد' }}
                                        </div>
                                        @if($surgery->anesthesiologist)
                                            <div class="text-muted small">
                                                <i class="fas fa-syringe text-info me-1"></i>
                                                {{ $surgery->anesthesiologist->user?->name ?? 'مخدر' }}
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($surgery->room)
                                            <div class="fw-semibold text-dark">
                                                <i class="fas fa-door-open text-secondary me-1"></i>
                                                غرفة {{ $surgery->room->room_number }} ({{ $surgery->room->type }})
                                            </div>
                                        @else
                                            <span class="text-muted small">بدون حجز غرفة</span>
                                        @endif

                                        @if($isDischarged)
                                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 small mt-1">
                                                <i class="fas fa-check-circle me-1"></i>مخرّج: {{ \Carbon\Carbon::parse($surgery->discharged_at)->format('m/d H:i') }}
                                            </span>
                                        @else
                                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 small mt-1">
                                                <i class="fas fa-clock me-1"></i>نزيل بالردهة (قيد المتابعة)
                                            </span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ number_format($totalPaid) }} <small class="text-muted">د.ع</small></div>
                                        <div class="text-muted small">
                                            من إجمالي: {{ number_format($patientFee) }} د.ع
                                        </div>
                                    </td>
                                    <td>
                                        @if($isSettled)
                                            <span class="badge bg-primary px-2 py-1">
                                                <i class="fas fa-lock me-1"></i>تمت التصفية
                                            </span>
                                            @if($surgery->settlement?->journal_entry_id)
                                                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 ms-1">
                                                    قيد #{{ $surgery->settlement->journal_entry_id }}
                                                </span>
                                            @endif
                                        @elseif($surgery->billing_status === 'pending_review' || $surgery->devices_billing_status === 'pending_review')
                                            <span class="badge bg-warning text-dark px-2 py-1">
                                                <i class="fas fa-exclamation-circle me-1"></i>بانتظار التسعير
                                            </span>
                                        @else
                                            <span class="badge bg-secondary bg-opacity-10 text-secondary px-2 py-1">
                                                <i class="fas fa-hourglass-half me-1"></i>بانتظار التصفية
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center pe-3">
                                        <div class="btn-group btn-group-sm">
                                            <a href="{{ route('accountant.surgeries.review', $surgery->id) }}" class="btn btn-primary px-3 shadow-sm" title="فتح شيت التصفية والمحاسبة">
                                                <i class="fas fa-calculator me-1"></i>
                                                {{ $isSettled ? 'عرض الشيت' : 'شيت التصفية' }}
                                            </a>
                                            @if($isSettled)
                                                <a href="{{ route('accountant.surgeries.posting', $surgery->id) }}" class="btn btn-outline-primary" title="واجهة الترحيل الحسابي">
                                                    <i class="fas fa-book-journal-whills"></i>
                                                </a>
                                                <a href="{{ route('accountant.surgeries.print_sheet', $surgery->id) }}" target="_blank" class="btn btn-outline-secondary" title="طباعة شيت التصفية">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                @if($surgeries->hasPages())
                    <div class="card-footer bg-white border-top p-3 d-flex justify-content-between align-items-center">
                        <div class="text-muted small">
                            عرض {{ $surgeries->firstItem() }} إلى {{ $surgeries->lastItem() }} من إجمالي {{ $surgeries->total() }} عملية
                        </div>
                        <div>
                            {{ $surgeries->links() }}
                        </div>
                    </div>
                @endif
            @endif
        </div>
    </div>
</div>
@endsection
