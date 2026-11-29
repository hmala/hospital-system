@extends('layouts.app')

@section('content')
<div class="container-fluid px-4 py-3">
    <!-- Header Bar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h3 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-file-invoice-dollar text-primary me-2"></i>
                    شيت محاسبة وتصفية العملية الجراحية #{{ $surgery->id }}
                </h3>
                @if($surgery->settlement)
                    <span class="badge bg-primary px-3 py-2 fs-6">
                        <i class="fas fa-lock me-1"></i>تمت التصفية
                        @if($surgery->settlement->journal_entry_id)
                            (قيد #{{ $surgery->settlement->journal_entry_id }})
                        @endif
                    </span>
                @else
                    <span class="badge bg-warning text-dark px-3 py-2 fs-6">
                        <i class="fas fa-hourglass-half me-1"></i>قيد المراجعة والتسوية
                    </span>
                @endif
            </div>
            <p class="text-muted small mb-0 mt-1">
                المريض: <strong class="text-dark">{{ $surgery->patient?->user?->name ?? 'غير محدد' }}</strong> |
                رقم الإضبارة / الهوية: <strong class="text-dark">{{ $surgery->patient?->national_id ?? $surgery->patient?->medical_number ?? '-' }}</strong> |
                العملية: <strong class="text-primary">{{ $surgery->surgery_type }}</strong>
            </p>
        </div>
        <div class="d-flex gap-2 mt-2 mt-md-0">
            @if($surgery->settlement)
                <a href="{{ route('accountant.surgeries.print_sheet', $surgery->id) }}" target="_blank" class="btn btn-outline-dark shadow-sm">
                    <i class="fas fa-print me-1"></i> طباعة شيت التصفية
                </a>
            @endif
            <a href="{{ route('accountant.surgeries.index') }}" class="btn btn-outline-secondary shadow-sm">
                <i class="fas fa-arrow-right me-1"></i> العودة للقائمة
            </a>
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

    <form method="POST" action="{{ route('accountant.surgeries.settle', $surgery->id) }}" id="settlementForm">
        @csrf

        <!-- 1. Operative Header Card (بيانات الكادر، التخدير، التوقيتات) -->
        <div class="card border-0 shadow-sm rounded-3 mb-4">
            <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold small">
                    <i class="fas fa-user-md me-1 text-warning"></i> بيانات الكادر الجراحي، التخدير، والتوقيتات (Surgery Operative Review)
                </span>
                <span class="badge bg-light text-dark small">
                    {{ !is_null($surgery->discharged_at) ? 'المريض مخرّج (OUT)' : 'المريض راقد بالردهة (IN)' }}
                </span>
            </div>
            <div class="card-body p-3 bg-light bg-opacity-25">
                <div class="row g-3">
                    <!-- الجراح -->
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">
                            الطبيب الجراح <span class="text-danger">*</span>
                            <small class="text-muted fw-normal">(يمكن تعديله للتسوية)</small>
                        </label>
                        <select name="surgeon_id" id="surgeon_id" class="form-select form-select-sm border-primary" required>
                            @foreach($allDoctors as $doc)
                                <option value="{{ $doc->id }}" {{ (old('surgeon_id', $surgery->doctor_id) == $doc->id) ? 'selected' : '' }}>
                                    {{ $doc->user?->name ?? $doc->name }} ({{ $doc->specialization ?? 'جراحة' }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- طبيب التخدير -->
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">طبيب التخدير</label>
                        <select name="anesthesiologist_id" id="anesthesiologist_id" class="form-select form-select-sm">
                            <option value="">-- غير محدد --</option>
                            @foreach($anesthesiologists as $doc)
                                <option value="{{ $doc->id }}" {{ (old('anesthesiologist_id', $surgery->anesthesiologist_id) == $doc->id) ? 'selected' : '' }}>
                                    {{ $doc->user?->name ?? $doc->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- نوع التخدير -->
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">نوع التخدير</label>
                        <select name="anesthesia_type" class="form-select form-select-sm">
                            <option value="تخدير عام" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير عام') ? 'selected' : '' }}>تخدير عام (General)</option>
                            <option value="تخدير نصفي" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير نصفي') ? 'selected' : '' }}>تخدير نصفي (Spinal/Epidural)</option>
                            <option value="تخدير موضعي" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير موضعي') ? 'selected' : '' }}>تخدير موضعي (Local)</option>
                            <option value="تخدير كتلي/إحصاري" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير كتلي/إحصاري') ? 'selected' : '' }}>تخدير كتلي (Block / TAP Block)</option>
                            <option value="تسكين ومراقبة" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تسكين ومراقبة') ? 'selected' : '' }}>تسكين ومراقبة (Sedation)</option>
                        </select>
                    </div>

                    <!-- مساعد الجراح -->
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark mb-1">مساعد الجراح</label>
                        <input type="text" name="surgical_assistant_name" class="form-control form-control-sm"
                               value="{{ old('surgical_assistant_name', $surgery->surgical_assistant_name) }}" placeholder="اسم مساعد الجراح...">
                    </div>

                    <!-- مساعد التخدير -->
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark mb-1">مساعد التخدير</label>
                        <input type="text" name="anesthesia_assistant_name" class="form-control form-control-sm"
                               value="{{ old('anesthesia_assistant_name', $surgery->anesthesia_assistant_name) }}" placeholder="اسم مساعد التخدير...">
                    </div>

                    <!-- معاون الصالة / التمريض -->
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark mb-1">معاون الصالة / القابلة</label>
                        <input type="text" name="theater_attendant_name" class="form-control form-control-sm"
                               value="{{ old('theater_attendant_name', $surgery->theater_attendant_name) }}" placeholder="معاون الصالة / القابلة...">
                    </div>

                    <!-- تصنيف العملية -->
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark mb-1">تصنيف العملية والدرجة</label>
                        <input type="text" class="form-control form-control-sm bg-white" readonly
                               value="{{ $surgery->surgery_classification ?? 'عمليات كبرى' }}">
                    </div>

                    <!-- توقيتات العملية والوقت الكلي -->
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark mb-1">وقت البدء (ساعة:دقيقة)</label>
                        <input type="time" name="start_time" id="start_time" class="form-control form-control-sm"
                               value="{{ old('start_time', $surgery->start_time) }}" onchange="calculateDuration()">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark mb-1">وقت الانتهاء (ساعة:دقيقة)</label>
                        <input type="time" name="end_time" id="end_time" class="form-control form-control-sm"
                               value="{{ old('end_time', $surgery->end_time) }}" onchange="calculateDuration()">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark mb-1">الوقت الكلي المستغرق</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="calculated_duration_display" class="form-control form-control-sm bg-white fw-bold text-primary" readonly
                                   value="{{ floor($durationMinutes / 60) }} ساعة و {{ ($durationMinutes % 60) }} دقيقة">
                            <span class="input-group-text bg-light text-muted">({{ $durationMinutes }} دقيقة)</span>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-dark mb-1">تاريخ الدخول والخروج</label>
                        <div class="small text-muted mt-1">
                            دخول: <strong>{{ $surgery->room_checkin_at ? \Carbon\Carbon::parse($surgery->room_checkin_at)->format('Y-m-d H:i') : '-' }}</strong> |
                            خروج: <strong>{{ $surgery->discharged_at ? \Carbon\Carbon::parse($surgery->discharged_at)->format('Y-m-d H:i') : 'ما زال راقداً' }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Services, Devices & Ancillary Items (الخدمات، الأجهزة، المشمول وغير المشمول) -->
        <div class="card border-0 shadow-sm rounded-3 mb-4">
            <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                <span class="fw-bold small text-dark">
                    <i class="fas fa-list-check me-1 text-primary"></i> الخدمات، الأجهزة والملحقات المضافة (مشمولة بالباقة vs غير مشمولة)
                </span>
                <span class="text-muted small">
                    إجمالي المسدد بالكاشير: <strong class="text-success fs-6">{{ number_format($totalPaidInCashier) }} د.ع</strong>
                </span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0 text-nowrap">
                        <thead class="table-light text-secondary small">
                            <tr>
                                <th class="ps-3">البند / الخدمة / الإجراء</th>
                                <th>النوع / القسم</th>
                                <th>المبلغ (د.ع)</th>
                                <th>المسدد بالكاشير</th>
                                <th class="text-center">حالة الباقة</th>
                                <th>تحمل الاستقطاع</th>
                                <th class="text-center">حالة الدفع</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <!-- العملية الرئيسية -->
                            <tr class="table-primary bg-opacity-10 fw-bold">
                                <td class="ps-3">
                                    <i class="fas fa-procedures text-primary me-1"></i>
                                    أجور العملية الجراحية الأساسية ({{ $surgery->surgery_type }})
                                </td>
                                <td>صالة العمليات</td>
                                <td class="text-dark">{{ number_format($surgery->surgery_fee) }}</td>
                                <td class="text-success">{{ number_format($surgery->surgery_fee_paid_amount) }}</td>
                                <td class="text-center">
                                    <span class="badge bg-primary">أساس العملية</span>
                                </td>
                                <td>-</td>
                                <td class="text-center">
                                    <span class="badge {{ $surgery->surgery_fee_paid_amount >= $surgery->surgery_fee ? 'bg-success' : 'bg-warning text-dark' }}">
                                        {{ $surgery->surgery_fee_paid_amount >= $surgery->surgery_fee ? 'مسددة بالكامل' : 'مسددة جزئياً' }}
                                    </span>
                                </td>
                            </tr>

                            <!-- العمليات الإضافية -->
                            @foreach($surgery->additionalOperations as $addOp)
                                <tr>
                                    <td class="ps-3">
                                        <i class="fas fa-plus-circle text-info me-1"></i>
                                        عملية إضافية: {{ $addOp->surgicalOperation?->name ?? $addOp->operation_name ?? 'إجراء إضافي' }}
                                    </td>
                                    <td>صالة العمليات</td>
                                    <td>{{ number_format($addOp->fee) }}</td>
                                    <td class="text-success">{{ number_format($addOp->fee) }}</td>
                                    <td class="text-center"><span class="badge bg-info bg-opacity-25 text-info">إضافية</span></td>
                                    <td>-</td>
                                    <td class="text-center"><span class="badge bg-success">مسددة</span></td>
                                </tr>
                            @endforeach

                            <!-- الأجهزة الطبية المستخدمة (ناظور، PCA، تاب بلوك...) -->
                            @foreach($surgery->medicalDevices as $device)
                                @php
                                    $devPrice = (float) ($device->pivot->price ?? $device->usage_price ?? 0);
                                @endphp
                                <tr class="table-warning bg-opacity-10">
                                    <td class="ps-3">
                                        <i class="fas fa-microscope text-warning me-1"></i>
                                        جهاز تخصصي: <strong>{{ $device->name ?? $device->device_name }}</strong>
                                        <small class="text-muted">({{ $device->code ?? 'جهاز' }})</small>
                                    </td>
                                    <td>أجهزة صالة العمليات</td>
                                    <td class="fw-bold">{{ number_format($devPrice) }}</td>
                                    <td class="text-muted">-</td>
                                    <td class="text-center">
                                        <span class="badge bg-dark">تصفية مع الجراح/المستشفى</span>
                                    </td>
                                    <td>حساب الجراح</td>
                                    <td class="text-center"><span class="badge bg-secondary">تصفية شيت</span></td>
                                </tr>
                            @endforeach

                            <!-- الخدمات الإضافية (فتح طبلة، فندقة...) -->
                            @foreach($surgery->extraServices as $extra)
                                <tr>
                                    <td class="ps-3">
                                        <i class="fas fa-receipt text-secondary me-1"></i>
                                        {{ $extra->service_name }}
                                    </td>
                                    <td>خدمات وإضافات الكاشير</td>
                                    <td>{{ number_format($extra->price) }}</td>
                                    <td class="text-success">{{ number_format($extra->paid_amount) }}</td>
                                    <td class="text-center">
                                        @if($extra->is_package_included)
                                            <span class="badge bg-success bg-opacity-25 text-success">مشمول بالباقة</span>
                                        @else
                                            <span class="badge bg-secondary bg-opacity-25 text-secondary">غير مشمول (منفصل)</span>
                                        @endif
                                    </td>
                                    <td>{{ $extra->deduction_bearer === 'doctor' ? 'يستقطع من الجراح' : ($extra->deduction_bearer === 'insurance' ? 'مطالبة تأمين' : 'المريض') }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $extra->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">
                                            {{ $extra->payment_status === 'paid' ? 'مدفوعة' : 'معلقة' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach

                            <!-- التحاليل الطبية -->
                            @foreach($surgery->labTests as $lt)
                                <tr>
                                    <td class="ps-3">
                                        <i class="fas fa-vial text-danger me-1"></i>
                                        تحليل: {{ $lt->labTest?->name ?? 'تحليل مختبري' }}
                                    </td>
                                    <td>المختبر</td>
                                    <td>{{ number_format($lt->price) }}</td>
                                    <td class="text-success">{{ number_format($lt->paid_amount) }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $lt->is_package_included ? 'bg-success bg-opacity-25 text-success' : 'bg-secondary bg-opacity-25 text-secondary' }}">
                                            {{ $lt->is_package_included ? 'مشمول بالباقة' : 'منفصل' }}
                                        </span>
                                    </td>
                                    <td>{{ $lt->deduction_bearer === 'doctor' ? 'يستقطع من الجراح' : 'المريض' }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $lt->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">
                                            {{ $lt->payment_status === 'paid' ? 'مدفوعة' : 'معلقة' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach

                            <!-- الفحوصات الشعاعية -->
                            @foreach($surgery->radiologyTests as $rt)
                                <tr>
                                    <td class="ps-3">
                                        <i class="fas fa-x-ray text-primary me-1"></i>
                                        أشعة/سونار: {{ $rt->radiologyType?->name ?? 'فحص شعاعي' }}
                                    </td>
                                    <td>الأشعة والتصوير</td>
                                    <td>{{ number_format($rt->price) }}</td>
                                    <td class="text-success">{{ number_format($rt->paid_amount) }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $rt->is_package_included ? 'bg-success bg-opacity-25 text-success' : 'bg-secondary bg-opacity-25 text-secondary' }}">
                                            {{ $rt->is_package_included ? 'مشمول بالباقة' : 'منفصل' }}
                                        </span>
                                    </td>
                                    <td>{{ $rt->deduction_bearer === 'doctor' ? 'يستقطع من الجراح' : 'المريض' }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $rt->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">
                                            {{ $rt->payment_status === 'paid' ? 'مدفوعة' : 'معلقة' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach

                            <!-- الاستشارات الطبية -->
                            @foreach($surgery->consultations as $cons)
                                <tr>
                                    <td class="ps-3">
                                        <i class="fas fa-stethoscope text-info me-1"></i>
                                        استشارة: {{ $cons->specialty }} ({{ $cons->doctor?->user?->name ?? 'طبيب' }})
                                    </td>
                                    <td>استشارات طبية</td>
                                    <td>{{ number_format($cons->fee) }}</td>
                                    <td class="text-success">{{ number_format($cons->paid_amount) }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $cons->is_package_included ? 'bg-success bg-opacity-25 text-success' : 'bg-secondary bg-opacity-25 text-secondary' }}">
                                            {{ $cons->is_package_included ? 'مشمولة بالباقة' : 'منفصلة' }}
                                        </span>
                                    </td>
                                    <td>{{ $cons->deduction_bearer === 'doctor' ? 'يستقطع من الجراح' : 'المريض' }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $cons->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">
                                            {{ $cons->payment_status === 'paid' ? 'مدفوعة' : 'معلقة' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach

                            <!-- أجور الغرفة والإقامة -->
                            @if($surgery->room)
                                <tr>
                                    <td class="ps-3">
                                        <i class="fas fa-door-open text-secondary me-1"></i>
                                        أجور الإقامة: غرفة {{ $surgery->room->room_number }} ({{ $roomDays }} يوم)
                                    </td>
                                    <td>الردهات والإقامة</td>
                                    <td>{{ number_format($roomFee) }}</td>
                                    <td class="text-success">{{ number_format($surgery->room_fee_paid_amount) }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $surgery->is_room_package_included ? 'bg-success bg-opacity-25 text-success' : 'bg-secondary bg-opacity-25 text-secondary' }}">
                                            {{ $surgery->is_room_package_included ? 'مشمول بالباقة' : 'منفصل' }}
                                        </span>
                                    </td>
                                    <td>{{ $surgery->room_deduction_bearer === 'doctor' ? 'يستقطع من الجراح' : 'المريض' }}</td>
                                    <td class="text-center">
                                        <span class="badge {{ $surgery->room_fee_paid_amount >= $roomFee ? 'bg-success' : 'bg-warning text-dark' }}">
                                            {{ $surgery->room_fee_paid_amount >= $roomFee ? 'مدفوعة' : 'معلقة' }}
                                        </span>
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- 3. Consumables Section (كشف استهلاك المواد: صالة العمليات vs مواد الرقود) -->
        <div class="row g-3 mb-4">
            <!-- مواد صالة العمليات -->
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm rounded-3 h-100">
                    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                        <span class="fw-bold small text-dark">
                            <i class="fas fa-boxes-stacked text-primary me-1"></i>
                            1. مواد ومستلزمات صالة العمليات (OR Consumables)
                        </span>
                        <span class="badge bg-primary fs-7">
                            كلفة: {{ number_format($totalOrConsumablesCost) }} د.ع
                        </span>
                    </div>
                    <div class="card-body p-0">
                        @if($orConsumables->isEmpty())
                            <div class="text-center py-4 text-muted small">
                                <i class="fas fa-box-open fa-2x opacity-25 mb-1 d-block"></i>
                                لم يتم تسجيل صرف مواد من مخزن صالة العمليات لهذه العملية
                            </div>
                        @else
                            <div class="table-responsive" style="max-height: 240px;">
                                <table class="table table-sm table-striped align-middle mb-0 text-nowrap small">
                                    <thead class="table-light text-secondary">
                                        <tr>
                                            <th class="ps-3">المادة / المستلزم</th>
                                            <th>الكمية</th>
                                            <th>سعر التكلفة</th>
                                            <th class="pe-3">إجمالي الكلفة</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($orConsumables as $item)
                                            <tr>
                                                <td class="ps-3">
                                                    <strong>{{ $item['name'] }}</strong>
                                                    <small class="text-muted d-block">باركود: {{ $item['barcode'] }}</small>
                                                </td>
                                                <td>{{ $item['quantity'] }} {{ $item['unit'] }}</td>
                                                <td>{{ number_format($item['cost_price']) }} د.ع</td>
                                                <td class="pe-3 fw-bold text-dark">{{ number_format($item['total_cost']) }} د.ع</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- مواد الرقود والردهات -->
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm rounded-3 h-100">
                    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                        <span class="fw-bold small text-dark">
                            <i class="fas fa-pills text-info me-1"></i>
                            2. أدوية ومستلزمات الرقود والردهات (Ward Supplies)
                        </span>
                        <span class="badge bg-info text-white fs-7">
                            كلفة: {{ number_format($totalWardConsumablesCost) }} د.ع
                        </span>
                    </div>
                    <div class="card-body p-0">
                        @if($wardConsumables->isEmpty())
                            <div class="text-center py-4 text-muted small">
                                <i class="fas fa-prescription-bottle fa-2x opacity-25 mb-1 d-block"></i>
                                لم يتم صرف علاجات أو مستلزمات ردهة مسجلة على هذه العملية
                            </div>
                        @else
                            <div class="table-responsive" style="max-height: 240px;">
                                <table class="table table-sm table-striped align-middle mb-0 text-nowrap small">
                                    <thead class="table-light text-secondary">
                                        <tr>
                                            <th class="ps-3">العلاج / المستلزم</th>
                                            <th>التاريخ</th>
                                            <th>الكمية</th>
                                            <th class="pe-3">إجمالي الكلفة</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($wardConsumables as $item)
                                            <tr>
                                                <td class="ps-3">
                                                    <strong>{{ $item['name'] }}</strong>
                                                    <small class="text-muted d-block">{{ $item['location_name'] }}</small>
                                                </td>
                                                <td>{{ $item['date'] }}</td>
                                                <td>{{ $item['quantity'] }} {{ $item['unit'] }}</td>
                                                <td class="pe-3 fw-bold text-dark">{{ number_format($item['total_cost']) }} د.ع</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Financial Distribution Sheet (طبق الأصل لشيت الـ ERP المرفق) -->
        @php
            $settlement = $surgery->settlement;
            $defaultTotalPaid = $totalPaidInCashier > 0 ? $totalPaidInCashier : $totalSurgeryFee;

            // قيم الحصص الافتراضية إذا لم تكن مسواة مسبقاً
            $initSurgeonShare = $settlement ? $settlement->surgeon_share : max(0, $surgery->surgery_fee * 0.50);
            $initAnesthesiaShare = $settlement ? $settlement->anesthesiologist_share : max(0, $surgery->surgery_fee * 0.15);
            $initAssistantShare = $settlement ? $settlement->surgical_assistant_share : 30000;
            $initAnesAssistantShare = $settlement ? $settlement->anesthesia_assistant_share : 20000;
            $initDevicesCost = $settlement ? $settlement->devices_cost : $devicesTotal;
            $initOrFee = $settlement ? $settlement->or_fee : max(0, $surgery->surgery_fee * 0.25);
            $initRoomFee = $settlement ? $settlement->room_fee : $roomFee;
            $initOrConsumables = $settlement ? $settlement->or_consumables_cost : $totalOrConsumablesCost;
            $initHospitalShare = $settlement ? $settlement->hospital_share : 0;
            $initOtherFees = $settlement ? $settlement->other_fees : 0;
        @endphp

        <div class="card border-0 shadow-sm rounded-3 mb-4 border-top border-primary border-3">
            <div class="card-header bg-white py-3 px-3 d-flex flex-wrap justify-content-between align-items-center">
                <div>
                    <h5 class="fw-bold mb-0 text-dark">
                        <i class="fas fa-coins text-warning me-2"></i>
                        شيت الاحتساب والتوزيع المالي للعملية (بالدينار العراقي)
                    </h5>
                    <small class="text-muted">
                        مطابق لنموذج شجرة الحسابات ومراكز الكلفة الرسمية (مجموع الحصص = المبلغ المستلم بالوصل)
                    </small>
                </div>
                <div class="d-flex align-items-center gap-2 mt-2 mt-md-0">
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="autoSuggestDistribution()">
                        <i class="fas fa-magic me-1"></i> احتساب مقترح تلقائي
                    </button>
                    <span class="badge bg-dark px-3 py-2 fs-6">
                        المبلغ المستلم بالوصل: <span id="display_total_paid">{{ number_format($defaultTotalPaid) }}</span> د.ع
                    </span>
                </div>
            </div>

            <div class="card-body p-0">
                <input type="hidden" name="total_patient_fee" value="{{ $totalSurgeryFee }}">
                <input type="hidden" name="total_paid_amount" id="total_paid_amount" value="{{ $defaultTotalPaid }}">

                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0 text-nowrap text-center">
                        <thead class="table-dark text-white small">
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th class="text-start ps-3">الوصف وبند التوزيع</th>
                                <th>رقم الحساب (الشجرة)</th>
                                <th>اسم الحساب / المستفيد</th>
                                <th>مركز الكلفة</th>
                                <th style="width: 200px;">المبلغ بالدينار (د.ع)</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <!-- 1. حصة الطبيب الجراح -->
                            <tr class="table-primary bg-opacity-10">
                                <td class="fw-bold">1</td>
                                <td class="text-start ps-3 fw-bold text-primary">
                                    <i class="fas fa-user-md me-1"></i> حصة الطبيب الجراح
                                </td>
                                <td><span class="badge bg-secondary font-monospace">23214</span></td>
                                <td class="text-start ps-2" id="surgeon_account_display">
                                    {{ $surgery->doctor?->user?->name ?? $surgery->surgeon_name ?? 'الجراح' }}
                                </td>
                                <td>-</td>
                                <td>
                                    <input type="number" step="any" min="0" name="surgeon_share" id="surgeon_share"
                                           class="form-control form-control-sm text-center fw-bold text-primary sheet-input"
                                           value="{{ $initSurgeonShare }}" oninput="recalcSheet()">
                                </td>
                            </tr>

                            <!-- 2. حصة المخدر -->
                            <tr>
                                <td class="fw-bold">2</td>
                                <td class="text-start ps-3 fw-bold text-info">
                                    <i class="fas fa-syringe me-1"></i> حصة طبيب التخدير
                                </td>
                                <td><span class="badge bg-secondary font-monospace">23214</span></td>
                                <td class="text-start ps-2" id="anesthesia_account_display">
                                    {{ $surgery->anesthesiologist?->user?->name ?? 'طبيب التخدير' }}
                                </td>
                                <td>-</td>
                                <td>
                                    <input type="number" step="any" min="0" name="anesthesiologist_share" id="anesthesiologist_share"
                                           class="form-control form-control-sm text-center fw-bold text-info sheet-input"
                                           value="{{ $initAnesthesiaShare }}" oninput="recalcSheet()">
                                </td>
                            </tr>

                            <!-- 3. حصة مساعد الجراح -->
                            <tr>
                                <td class="fw-bold">3</td>
                                <td class="text-start ps-3">حصة مساعد الجراح</td>
                                <td><span class="badge bg-secondary font-monospace">23214</span></td>
                                <td class="text-start ps-2">سلة مساعد الجراح</td>
                                <td>-</td>
                                <td>
                                    <input type="number" step="any" min="0" name="surgical_assistant_share" id="surgical_assistant_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initAssistantShare }}" oninput="recalcSheet()">
                                </td>
                            </tr>

                            <!-- 4. حصة مساعد التخدير -->
                            <tr>
                                <td class="fw-bold">4</td>
                                <td class="text-start ps-3">حصة مساعد التخدير</td>
                                <td><span class="badge bg-secondary font-monospace">23214</span></td>
                                <td class="text-start ps-2">سلة مساعد التخدير</td>
                                <td>-</td>
                                <td>
                                    <input type="number" step="any" min="0" name="anesthesia_assistant_share" id="anesthesia_assistant_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initAnesAssistantShare }}" oninput="recalcSheet()">
                                </td>
                            </tr>

                            <!-- 5. الناظور الجراحي والأجهزة التخصصية -->
                            <tr>
                                <td class="fw-bold">5</td>
                                <td class="text-start ps-3 fw-semibold">
                                    <i class="fas fa-microscope text-warning me-1"></i> الناظور الجراحي / أجهزة تخصصية (PCA / TAP)
                                </td>
                                <td><span class="badge bg-secondary font-monospace">4312112</span></td>
                                <td class="text-start ps-2">إيراد استخدام الأجهزة التخصصية</td>
                                <td>113 (قسم النواظير)</td>
                                <td>
                                    <input type="number" step="any" min="0" name="devices_cost" id="devices_cost"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initDevicesCost }}" oninput="recalcSheet()">
                                </td>
                            </tr>

                            <!-- 6. كلفة المواد المستخدمة بالصالة -->
                            <tr>
                                <td class="fw-bold">6</td>
                                <td class="text-start ps-3">كلفة المواد والمستلزمات المستخدمة (الصالة)</td>
                                <td><span class="badge bg-secondary font-monospace">3263 / 4312111</span></td>
                                <td class="text-start ps-2">مصروف واسترداد مواد الصالة</td>
                                <td>111 (صالة العمليات)</td>
                                <td>
                                    <input type="number" step="any" min="0" name="or_consumables_cost" id="or_consumables_cost"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initOrConsumables }}" oninput="recalcSheet()">
                                </td>
                            </tr>

                            <!-- 7. سعر الغرفة والإقامة -->
                            <tr>
                                <td class="fw-bold">7</td>
                                <td class="text-start ps-3">سعر الغرفة والإقامة الفندقية</td>
                                <td><span class="badge bg-secondary font-monospace">431214</span></td>
                                <td class="text-start ps-2">إيرادات الرقود والإقامة</td>
                                <td>12 (أجنحة الرقود)</td>
                                <td>
                                    <input type="number" step="any" min="0" name="room_fee" id="room_fee"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initRoomFee }}" oninput="recalcSheet()">
                                </td>
                            </tr>

                            <!-- 8. أجور صالة العمليات للمستشفى -->
                            <tr class="table-success bg-opacity-10">
                                <td class="fw-bold">8</td>
                                <td class="text-start ps-3 fw-bold text-success">
                                    <i class="fas fa-hospital me-1"></i> صالة العمليات (حصة المستشفى)
                                </td>
                                <td><span class="badge bg-secondary font-monospace">4312111</span></td>
                                <td class="text-start ps-2">إيراد أجور صالات العمليات الجراحية</td>
                                <td>111 (صالة العمليات)</td>
                                <td>
                                    <input type="number" step="any" min="0" name="or_fee" id="or_fee"
                                           class="form-control form-control-sm text-center fw-bold text-success sheet-input"
                                           value="{{ $initOrFee }}" oninput="recalcSheet()">
                                </td>
                            </tr>

                            <!-- 9. أخرى للمستشفى (فتح طبلة / تمريض / فندقة) -->
                            <tr>
                                <td class="fw-bold">9</td>
                                <td class="text-start ps-3">أخرى للمستشفى (فتح طبلة / تمريض / خدمات)</td>
                                <td><span class="badge bg-secondary font-monospace">431218</span></td>
                                <td class="text-start ps-2">إيرادات وخدمات طبية أخرى</td>
                                <td>111 (صالة العمليات)</td>
                                <td>
                                    <input type="number" step="any" min="0" name="other_fees" id="other_fees"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initOtherFees }}" oninput="recalcSheet()">
                                </td>
                            </tr>
                        </tbody>

                        <!-- شريط المطابقة والمتبقي -->
                        <tfoot class="table-light fs-6">
                            <tr class="border-top border-2">
                                <th colspan="5" class="text-end pe-3 fw-bold">مجموع المبالغ الموزعة بالشيت:</th>
                                <th class="text-center fw-bold text-dark" id="display_sum_allocated">0 د.ع</th>
                            </tr>
                            <tr id="balance_row">
                                <th colspan="5" class="text-end pe-3 fw-bold">احتساب المتبقي للطبيب / الفارق:</th>
                                <th class="text-center fw-bold" id="display_remaining_balance">0 د.ع</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- خيارات الحفظ والترحيل المحاسبي -->
                <div class="p-3 bg-light border-top">
                    <div class="row align-items-center g-3">
                        <div class="col-md-7">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="post_journal_entry" id="post_journal_entry" value="1" checked>
                                <label class="form-check-label fw-bold small text-dark" for="post_journal_entry">
                                    <i class="fas fa-book-journal-whills text-primary me-1"></i>
                                    ترحيل القيد المحاسبي تلقائياً لشجرة الحسابات (إقفال الوسيط 2326111 وتوزيع الحصص إلى 23214 و 4312111)
                                </label>
                            </div>
                            <div class="text-muted small mt-1">
                                سيتم إقفال حساب مقبوضات المرضى وتغذية الحسابات الدائنة للجراح والمخدر وإيراد صالة العمليات.
                            </div>
                        </div>

                        <div class="col-md-5 text-md-end d-flex justify-content-md-end gap-2">
                            <button type="submit" class="btn btn-primary px-4 shadow-sm fw-bold">
                                <i class="fas fa-save me-1"></i>
                                اعتماد وحفظ شيت التصفية
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
    function recalcSheet() {
        const totalPaid = parseFloat(document.getElementById('total_paid_amount').value) || 0;
        
        const inputs = document.querySelectorAll('.sheet-input');
        let sumAllocated = 0;
        inputs.forEach(input => {
            sumAllocated += parseFloat(input.value) || 0;
        });

        const remaining = totalPaid - sumAllocated;

        document.getElementById('display_sum_allocated').innerText = new Intl.NumberFormat().format(sumAllocated) + ' د.ع';
        
        const balanceDisplay = document.getElementById('display_remaining_balance');
        const balanceRow = document.getElementById('balance_row');

        if (Math.abs(remaining) < 0.01) {
            balanceDisplay.innerHTML = '<span class="badge bg-success px-3 py-1 fs-6"><i class="fas fa-check-circle me-1"></i>مطابق تماماً (0 د.ع)</span>';
            balanceRow.className = 'table-success bg-opacity-25';
        } else if (remaining > 0) {
            balanceDisplay.innerHTML = '<span class="badge bg-warning text-dark px-3 py-1 fs-6"><i class="fas fa-exclamation-circle me-1"></i>متبقي للتوزيع: ' + new Intl.NumberFormat().format(remaining) + ' د.ع</span>';
            balanceRow.className = 'table-warning bg-opacity-25';
        } else {
            balanceDisplay.innerHTML = '<span class="badge bg-danger px-3 py-1 fs-6"><i class="fas fa-times-circle me-1"></i>عجز / زيادة بالتوزيع: ' + new Intl.NumberFormat().format(Math.abs(remaining)) + ' د.ع</span>';
            balanceRow.className = 'table-danger bg-opacity-25';
        }
    }

    function calculateDuration() {
        const start = document.getElementById('start_time').value;
        const end = document.getElementById('end_time').value;
        if (!start || !end) return;

        const [sH, sM] = start.split(':').map(Number);
        const [eH, eM] = end.split(':').map(Number);

        let startMinutes = sH * 60 + sM;
        let endMinutes = eH * 60 + eM;
        if (endMinutes < startMinutes) {
            endMinutes += 24 * 60;
        }

        const diff = endMinutes - startMinutes;
        const hours = Math.floor(diff / 60);
        const mins = diff % 60;

        document.getElementById('calculated_duration_display').value = hours + ' ساعة و ' + mins + ' دقيقة';
    }

    function autoSuggestDistribution() {
        const totalPaid = parseFloat(document.getElementById('total_paid_amount').value) || 0;
        if (totalPaid <= 0) return;

        const devCost = parseFloat(document.getElementById('devices_cost').value) || 0;
        const roomFee = parseFloat(document.getElementById('room_fee').value) || 0;
        const orConsumables = parseFloat(document.getElementById('or_consumables_cost').value) || 0;
        const asstShare = 30000;
        const anesAsstShare = 20000;

        // ما تبقى بعد الخصومات الثابتة
        const basePool = Math.max(0, totalPaid - devCost - roomFee - orConsumables - asstShare - anesAsstShare);

        // النسب: 55% للجراح، 15% للمخدر، 30% للمستشفى والصالة
        const surgeon = Math.round(basePool * 0.55);
        const anesthesia = Math.round(basePool * 0.15);
        const orFee = Math.max(0, totalPaid - (surgeon + anesthesia + asstShare + anesAsstShare + devCost + roomFee + orConsumables));

        document.getElementById('surgeon_share').value = surgeon;
        document.getElementById('anesthesiologist_share').value = anesthesia;
        document.getElementById('surgical_assistant_share').value = asstShare;
        document.getElementById('anesthesia_assistant_share').value = anesAsstShare;
        document.getElementById('or_fee').value = orFee;

        recalcSheet();
    }

    document.addEventListener('DOMContentLoaded', function() {
        recalcSheet();

        // تحديث اسم الطبيب في جدول الشيت عند تغيير القائمة
        const surgeonSelect = document.getElementById('surgeon_id');
        if (surgeonSelect) {
            surgeonSelect.addEventListener('change', function() {
                const text = this.options[this.selectedIndex].text;
                document.getElementById('surgeon_account_display').innerText = text;
            });
        }

        const anesthesiaSelect = document.getElementById('anesthesiologist_id');
        if (anesthesiaSelect) {
            anesthesiaSelect.addEventListener('change', function() {
                const text = this.options[this.selectedIndex].text;
                document.getElementById('anesthesia_account_display').innerText = text;
            });
        }
    });
</script>
@endsection
