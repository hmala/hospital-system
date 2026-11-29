@extends('layouts.app')

@section('content')
<div class="container-fluid px-3 px-md-4 py-3">
    <!-- Header Bar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h3 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-file-invoice-dollar text-primary me-2"></i>
                    شيت محاسبة وتصفية العملية الجراحية #{{ $surgery->id }}
                </h3>
                @if($surgery->settlement)
                    @if($surgery->settlement->status === 'posted')
                        <span class="badge bg-success px-3 py-2 fs-6">
                            <i class="fas fa-check-double me-1"></i>تم الترحيل المحاسبي (قيد #{{ $surgery->settlement->journal_entry_id ?? '-' }})
                        </span>
                    @elseif($surgery->settlement->status === 'distributed')
                        <span class="badge bg-primary px-3 py-2 fs-6">
                            <i class="fas fa-lock me-1"></i>تم التقسيم (بانتظار الترحيل الحسابي)
                        </span>
                    @else
                        <span class="badge bg-warning text-dark px-3 py-2 fs-6">
                            <i class="fas fa-hourglass-half me-1"></i>قيد المراجعة والتقسيم
                        </span>
                    @endif
                @else
                    <span class="badge bg-warning text-dark px-3 py-2 fs-6">
                        <i class="fas fa-hourglass-half me-1"></i>قيد المراجعة والتقسيم
                    </span>
                @endif
            </div>
            <p class="text-muted small mb-0 mt-1">
                المريض: <strong class="text-dark">{{ $surgery->patient?->user?->name ?? $surgery->patient?->name ?? 'غير محدد' }}</strong> |
                رقم الإضبارة / الهوية: <strong class="text-dark">{{ $surgery->patient?->national_id ?? $surgery->patient?->medical_number ?? '-' }}</strong> |
                العملية: <strong class="text-primary">{{ $surgery->surgery_type }}</strong>
            </p>
        </div>
        <div class="d-flex gap-2 mt-2 mt-md-0 flex-wrap">
            @if($surgery->settlement)
                <a href="{{ route('accountant.surgeries.posting', $surgery->id) }}" class="btn btn-primary shadow-sm fw-bold">
                    <i class="fas fa-book-journal-whills me-1"></i> واجهة الترحيل الحسابي
                </a>
                <a href="{{ route('accountant.surgeries.print_sheet', $surgery->id) }}" target="_blank" class="btn btn-outline-dark shadow-sm">
                    <i class="fas fa-print me-1"></i> طباعة شيت التصفية
                </a>
            @endif
            @if($isLocked && $canReopen && $surgery->settlement?->status !== 'posted')
                <form method="POST" action="{{ route('accountant.surgeries.reopen', $surgery->id) }}" class="d-inline" onsubmit="return confirm('هل أنت متأكد من إعادة فتح شيت التصفية لإعادة التقسيم والتعديل؟');">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger shadow-sm fw-bold">
                        <i class="fas fa-unlock me-1"></i> إعادة فتح التقسيم للتعديل
                    </button>
                </form>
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

    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show shadow-sm border-0 d-flex align-items-center" role="alert">
            <i class="fas fa-exclamation-circle fa-lg me-2"></i>
            <div>{{ session('warning') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($totalPaidInCashier <= 0)
        <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center mb-3 py-3" role="alert">
            <i class="fas fa-exclamation-triangle fa-2x text-warning me-3"></i>
            <div>
                <strong class="d-block fs-6">⚠️ تنبيه مالي: لا توجد وصولات مقبوضة سارية لهذه العملية بالكاشير (المبلغ المقبوض: 0 د.ع)</strong>
                <span class="small text-muted">
                    إما لم يتم تسديد الوصل لدى الكاشير بعد، أو تم إبطال/استرجاع الوصل المالي. تم احتساب المبلغ المقبوض صفراً لعكس الواقع المالي بدقة ومنع توزيع أموال لم تُقبض في الصندوق.
                </span>
            </div>
        </div>
    @endif

    <!-- Top Summary Banner (مطابق لترويسة نظام الـ ERP) -->
    <div class="card border-0 shadow-sm rounded-3 mb-3 bg-white">
        <div class="card-body p-3">
            <div class="row g-2 align-items-center">
                <div class="col-md-3">
                    <div class="p-2 border rounded bg-warning bg-opacity-10 text-center">
                        <small class="text-muted d-block fw-bold">المبلغ المستلم بالوصل (الكاشير)</small>
                        <span class="fs-4 fw-bold text-dark font-monospace" id="header_paid_display">{{ number_format($totalPaidInCashier) }}</span>
                        <small class="text-muted">د.ع</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-2 border rounded bg-light text-center">
                        <small class="text-muted d-block">الطبيب الجراح</small>
                        <strong class="text-primary fs-6" id="header_surgeon_display">
                            {{ $surgery->doctor?->user?->name ?? $surgery->surgeon_name ?? 'غير محدد' }}
                        </strong>
                        <small class="text-muted d-block">كود: {{ $surgery->doctor_id ? 'DOC-'.$surgery->doctor_id : '-' }}</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-2 border rounded bg-light text-center">
                        <small class="text-muted d-block">اسم المريض</small>
                        <strong class="text-dark fs-6">{{ $surgery->patient?->user?->name ?? $surgery->patient?->name ?? 'غير محدد' }}</strong>
                        <small class="text-muted d-block">إضبارة: {{ $surgery->patient?->medical_number ?? $surgery->patient?->national_id ?? '-' }}</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="p-2 border rounded bg-info bg-opacity-10 text-center">
                        <small class="text-muted d-block fw-bold">الوقت المستغرق بالصالة</small>
                        <span class="fs-5 fw-bold text-info">
                            {{ floor($durationMinutes / 60) }} س و {{ ($durationMinutes % 60) }} د
                        </span>
                        <small class="text-muted d-block">({{ $durationMinutes }} دقيقة مسجلة)</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('accountant.surgeries.settle', $surgery->id) }}" id="settlementForm">
        @csrf
        <input type="hidden" name="total_duration_minutes" value="{{ $durationMinutes }}">

        <!-- 1. Operative Header Card (بيانات الكادر، التخدير، المساعدين مع البحث اللحظي) -->
        <div class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold small">
                    <i class="fas fa-users-gear me-1 text-warning"></i> كادر الصالة والعملية الجراحية (Surgery Operative Team)
                </span>
                <span class="badge bg-light text-dark small">
                    {{ !is_null($surgery->discharged_at) ? 'المريض مخرّج (OUT)' : 'المريض راقد بالردهة (IN)' }}
                </span>
            </div>
            <div class="card-body p-3 bg-light bg-opacity-25">
                <div class="row g-3">
                    <!-- الطبيب الجراح (بحث فوري ذكي) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-dark mb-1">
                            الطبيب الجراح <span class="text-danger">*</span>
                            <small class="text-muted fw-normal">(بحث فوري ذكي)</small>
                        </label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" id="surgeon_search_input" class="form-control form-control-sm border-primary"
                                   placeholder="ابحث باسم الجراح..." autocomplete="off"
                                   value="{{ $surgery->doctor?->user?->name ?? $surgery->surgeon_name }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <input type="hidden" name="surgeon_id" id="surgeon_id" value="{{ old('surgeon_id', $surgery->doctor_id) }}">
                        </div>
                        <div id="surgeon_dropdown" class="dropdown-menu shadow border-0 w-100 mt-1" style="max-height: 220px; overflow-y: auto; display: none;">
                            @foreach($allDoctors as $doc)
                                <a href="javascript:void(0)" class="dropdown-item py-2 px-3 small doctor-opt"
                                   data-id="{{ $doc->id }}"
                                   data-name="{{ $doc->user?->name ?? $doc->name }}"
                                   data-spec="{{ $doc->specialization ?? 'جراحة' }}">
                                    <div class="fw-bold text-dark">{{ $doc->user?->name ?? $doc->name }}</div>
                                    <div class="text-muted fs-7">{{ $doc->specialization ?? 'جراحة' }}</div>
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- طبيب التخدير (بحث فوري ذكي) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-dark mb-1">
                            طبيب التخدير
                            <small class="text-muted fw-normal">(بحث فوري ذكي)</small>
                        </label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" id="anesthesia_search_input" class="form-control form-control-sm"
                                   placeholder="ابحث باسم طبيب التخدير..." autocomplete="off"
                                   value="{{ $surgery->anesthesiologist?->user?->name ?? $surgery->anesthesiologist?->name }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <input type="hidden" name="anesthesiologist_id" id="anesthesiologist_id" value="{{ old('anesthesiologist_id', $surgery->anesthesiologist_id) }}">
                        </div>
                        <div id="anesthesia_dropdown" class="dropdown-menu shadow border-0 w-100 mt-1" style="max-height: 220px; overflow-y: auto; display: none;">
                            <a href="javascript:void(0)" class="dropdown-item py-2 px-3 small text-muted anes-opt" data-id="" data-name="">
                                -- غير محدد --
                            </a>
                            @foreach($anesthesiologists as $doc)
                                <a href="javascript:void(0)" class="dropdown-item py-2 px-3 small anes-opt"
                                   data-id="{{ $doc->id }}"
                                   data-name="{{ $doc->user?->name ?? $doc->name }}"
                                   data-spec="{{ $doc->specialization ?? 'تخدير' }}">
                                    <div class="fw-bold text-dark">{{ $doc->user?->name ?? $doc->name }}</div>
                                    <div class="text-muted fs-7">{{ $doc->specialization ?? 'تخدير' }}</div>
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- نوع التخدير -->
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-dark mb-1">نوع التخدير</label>
                        <select name="anesthesia_type" class="form-select form-select-sm" {{ $isLocked ? 'disabled' : '' }}>
                            <option value="تخدير عام" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير عام') ? 'selected' : '' }}>تخدير عام (General)</option>
                            <option value="تخدير نصفي" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير نصفي') ? 'selected' : '' }}>تخدير نصفي (Spinal/Epidural)</option>
                            <option value="تخدير موضعي" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير موضعي') ? 'selected' : '' }}>تخدير موضعي (Local)</option>
                            <option value="تخدير كتلي/إحصاري" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تخدير كتلي/إحصاري') ? 'selected' : '' }}>تخدير كتلي (Block / TAP Block)</option>
                            <option value="تسكين ومراقبة" {{ (old('anesthesia_type', $surgery->anesthesia_type) == 'تسكين ومراقبة') ? 'selected' : '' }}>تسكين ومراقبة (Sedation)</option>
                        </select>
                    </div>

                    <!-- مساعد الجراح (من قائمة surgical-assistants مع بحث ذكي) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-dark mb-1">
                            مساعد الجراح
                            <a href="{{ url('/surgical-assistants') }}" target="_blank" class="text-decoration-none fs-7 ms-1" title="إدارة المساعدين">
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="surgical_assistant_name" id="surgical_assistant_input" class="form-control form-control-sm"
                                   placeholder="اختر أو اكتب مساعد الجراح..." autocomplete="off"
                                   value="{{ old('surgical_assistant_name', $surgery->surgical_assistant_name) }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" {{ $isLocked ? 'disabled' : '' }}></button>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0" style="max-height: 200px; overflow-y: auto;">
                                @php
                                    $surgAssts = $surgicalAssistants->where('type', 'surgical');
                                @endphp
                                @forelse($surgAssts as $sa)
                                    <li><a class="dropdown-item small" href="javascript:void(0)" onclick="selectAssistant('surgical', '{{ $sa->name }}')">{{ $sa->name }}</a></li>
                                @empty
                                    <li><span class="dropdown-item small text-muted">لا يوجد مساعدون مسجلون</span></li>
                                @endforelse
                            </ul>
                        </div>
                    </div>

                    <!-- مساعد التخدير (من قائمة surgical-assistants) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-dark mb-1">
                            مساعد التخدير
                            <a href="{{ url('/surgical-assistants') }}" target="_blank" class="text-decoration-none fs-7 ms-1">
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="anesthesia_assistant_name" id="anesthesia_assistant_input" class="form-control form-control-sm"
                                   placeholder="اختر أو اكتب مساعد التخدير..." autocomplete="off"
                                   value="{{ old('anesthesia_assistant_name', $surgery->anesthesia_assistant_name) }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" {{ $isLocked ? 'disabled' : '' }}></button>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0" style="max-height: 200px; overflow-y: auto;">
                                @php
                                    $anesAssts = $surgicalAssistants->where('type', 'anesthesia');
                                @endphp
                                @forelse($anesAssts as $sa)
                                    <li><a class="dropdown-item small" href="javascript:void(0)" onclick="selectAssistant('anesthesia', '{{ $sa->name }}')">{{ $sa->name }}</a></li>
                                @empty
                                    <li><span class="dropdown-item small text-muted">لا يوجد مساعدون مسجلون</span></li>
                                @endforelse
                            </ul>
                        </div>
                    </div>

                    <!-- معين الصالة / القابلة (من قائمة surgical-assistants) -->
                    <div class="col-md-4 position-relative">
                        <label class="form-label small fw-bold text-dark mb-1">
                            معين الصالة / القابلة
                            <a href="{{ url('/surgical-assistants') }}" target="_blank" class="text-decoration-none fs-7 ms-1">
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        </label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="theater_attendant_name" id="theater_attendant_input" class="form-control form-control-sm"
                                   placeholder="اختر أو اكتب معين الصالة / القابلة..." autocomplete="off"
                                   value="{{ old('theater_attendant_name', $surgery->theater_attendant_name) }}"
                                   {{ $isLocked ? 'readonly' : '' }}>
                            <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" {{ $isLocked ? 'disabled' : '' }}></button>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0" style="max-height: 200px; overflow-y: auto;">
                                @php
                                    $attendants = $surgicalAssistants->where('type', 'theater_attendant');
                                @endphp
                                @forelse($attendants as $sa)
                                    <li><a class="dropdown-item small" href="javascript:void(0)" onclick="selectAssistant('attendant', '{{ $sa->name }}')">{{ $sa->name }}</a></li>
                                @empty
                                    <li><span class="dropdown-item small text-muted">لا يوجد مسجلون</span></li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. The Unified ERP Financial Settlement Sheet (شيت الاحتساب والتوزيع المالي الموحد) -->
        @php
            $defaultTotalPaid = $totalPaidInCashier;

            // القيم الافتراضية للحصص
            $initSurgeonShare = $settlement ? $settlement->surgeon_share : ($defaultTotalPaid > 0 ? max(0, $defaultTotalPaid * 0.45) : 0);
            $initAnesthesiaShare = $settlement ? $settlement->anesthesiologist_share : ($defaultTotalPaid > 0 ? max(0, $defaultTotalPaid * 0.15) : 0);
            $initAssistantShare = $settlement ? $settlement->surgical_assistant_share : ($defaultTotalPaid > 0 ? 30000 : 0);
            $initAnesAssistantShare = $settlement ? $settlement->anesthesia_assistant_share : ($defaultTotalPaid > 0 ? 20000 : 0);
            $initAttendantShare = $settlement ? ($settlement->theater_attendant_share ?? 0) : ($defaultTotalPaid > 0 ? 10000 : 0);
            $initDevicesCost = $settlement ? $settlement->devices_cost : $devicesTotal;
            $initOrFee = $settlement ? $settlement->or_fee : ($defaultTotalPaid > 0 ? max(0, $defaultTotalPaid * 0.20) : 0);
            $initRoomFee = $settlement ? $settlement->room_fee : $roomFee;
            $initOrConsumables = $settlement ? $settlement->or_consumables_cost : ($totalOrConsumablesCost + $totalWardConsumablesCost);
            $initHospitalShare = $settlement ? $settlement->hospital_share : 0;
            $initOtherFees = $settlement ? $settlement->other_fees : 0;

            // حساب مبالغ التحاليل والأشعة والخدمات الإضافية المسددة بالكاشير
            $paidLabTotal = (float) $surgery->labTests->where('payment_status', 'paid')->sum('paid_amount')
                ?: (float) $surgery->labTests->sum('price');
            $paidRadTotal = (float) $surgery->radiologyTests->where('payment_status', 'paid')->sum('paid_amount')
                ?: (float) $surgery->radiologyTests->sum('price');
            $paidExtraServicesTotal = (float) $surgery->extraServices->where('payment_status', 'paid')->sum('paid_amount')
                ?: (float) $surgery->extraServices->sum('price');
        @endphp

        <div class="card border-0 shadow-sm rounded-3 mb-4 border-top border-primary border-3">
            <div class="card-header bg-white py-3 px-3 d-flex flex-wrap justify-content-between align-items-center">
                <div>
                    <h5 class="fw-bold mb-0 text-dark">
                        <i class="fas fa-coins text-warning me-2"></i>
                        شيت الاحتساب والتوزيع المالي للعملية (طبق الأصل لنموذج الـ ERP الموحد)
                    </h5>
                    <small class="text-muted">
                        جميع الحسابات ومراكز الكلفة والخدمات الإضافية والتحاليل مدمجة في شيت واحد - الأسعار والحصص قابلة للتعديل
                    </small>
                </div>
                <div class="d-flex align-items-center gap-2 mt-2 mt-md-0">
                    @if(!$isLocked)
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="autoSuggestDistribution()">
                            <i class="fas fa-magic me-1"></i> احتساب مقترح تلقائي
                        </button>
                    @endif
                    <span class="badge bg-dark px-3 py-2 fs-6">
                        المستلم بالوصل: <span id="display_total_paid">{{ number_format($defaultTotalPaid) }}</span> د.ع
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
                                <th style="width: 45px;">#</th>
                                <th class="text-start ps-3">الوصف وبند التوزيع المالي</th>
                                <th>الحساب / المستفيد</th>
                                <th>رقم الحساب (الشجرة)</th>
                                <th>مركز الكلفة</th>
                                <th style="width: 140px;">التفاصيل والملحقات</th>
                                <th style="width: 220px;">المبلغ بالدينار (د.ع)</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <!-- 1. حصة الطبيب الجراح -->
                            <tr class="table-primary bg-opacity-10">
                                <td class="fw-bold">1</td>
                                <td class="text-start ps-3 fw-bold text-primary">
                                    <i class="fas fa-user-md me-1"></i> حصة الطبيب الجراح
                                </td>
                                <td class="text-start ps-2" id="surgeon_account_display">
                                    {{ $surgery->doctor?->user?->name ?? $surgery->surgeon_name ?? 'الجراح' }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">23214</span></td>
                                <td>641 (صالة العمليات)</td>
                                <td class="text-muted fs-7">صافي أتعاب الجراح</td>
                                <td>
                                    <input type="number" step="any" min="0" name="surgeon_share" id="surgeon_share"
                                           class="form-control form-control-sm text-center fw-bold text-primary sheet-input"
                                           value="{{ $initSurgeonShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>

                            <!-- 2. حصة المخدر -->
                            <tr>
                                <td class="fw-bold">2</td>
                                <td class="text-start ps-3 fw-bold text-info">
                                    <i class="fas fa-syringe me-1"></i> حصة طبيب التخدير
                                </td>
                                <td class="text-start ps-2" id="anesthesia_account_display">
                                    {{ $surgery->anesthesiologist?->user?->name ?? $surgery->anesthesiologist?->name ?? 'طبيب التخدير' }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">23214</span></td>
                                <td>641 (صالة العمليات)</td>
                                <td class="text-muted fs-7">صافي أتعاب التخدير</td>
                                <td>
                                    <input type="number" step="any" min="0" name="anesthesiologist_share" id="anesthesiologist_share"
                                           class="form-control form-control-sm text-center fw-bold text-info sheet-input"
                                           value="{{ $initAnesthesiaShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>

                            <!-- 3. حصة مساعد الجراح -->
                            <tr>
                                <td class="fw-bold">3</td>
                                <td class="text-start ps-3">حصة مساعد الجراح</td>
                                <td class="text-start ps-2" id="surg_asst_display">
                                    {{ $surgery->surgical_assistant_name ?: 'سلة مساعد الجراح' }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">23214</span></td>
                                <td>641 (صالة العمليات)</td>
                                <td class="text-muted fs-7">مساعد الصالة</td>
                                <td>
                                    <input type="number" step="any" min="0" name="surgical_assistant_share" id="surgical_assistant_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initAssistantShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>

                            <!-- 4. حصة مساعد التخدير -->
                            <tr>
                                <td class="fw-bold">4</td>
                                <td class="text-start ps-3">حصة مساعد التخدير</td>
                                <td class="text-start ps-2" id="anes_asst_display">
                                    {{ $surgery->anesthesia_assistant_name ?: 'سلة مساعد التخدير' }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">23214</span></td>
                                <td>641 (صالة العمليات)</td>
                                <td class="text-muted fs-7">مساعد تخدير</td>
                                <td>
                                    <input type="number" step="any" min="0" name="anesthesia_assistant_share" id="anesthesia_assistant_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initAnesAssistantShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>

                            <!-- 5. حصة معين الصالة / القابلة -->
                            <tr>
                                <td class="fw-bold">5</td>
                                <td class="text-start ps-3">معين الصالة / القابلة المأذونة</td>
                                <td class="text-start ps-2" id="attendant_display">
                                    {{ $surgery->theater_attendant_name ?: 'سلة معين الصالة / القابلات' }}
                                </td>
                                <td><span class="badge bg-secondary font-monospace">23214</span></td>
                                <td>641 (صالة العمليات)</td>
                                <td class="text-muted fs-7">تمريض الصالة</td>
                                <td>
                                    <input type="number" step="any" min="0" name="theater_attendant_share" id="theater_attendant_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initAttendantShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>

                            <!-- 6. الناظور الجراحي، التاب بلوك والأجهزة التخصصية (قابلة للتعديل والتقسيم) -->
                            <tr class="table-warning bg-opacity-10">
                                <td class="fw-bold">6</td>
                                <td class="text-start ps-3 fw-bold text-dark">
                                    <i class="fas fa-microscope text-warning me-1"></i> الأجهزة والتقنيات التخصصية (ناظور / TAP Block / PCA)
                                </td>
                                <td class="text-start ps-2">إيراد استخدام أجهزة العمليات</td>
                                <td><span class="badge bg-secondary font-monospace">4312112</span></td>
                                <td>641 (قسم العمليات)</td>
                                <td>
                                    @if($surgery->medicalDevices->isNotEmpty())
                                        <button class="btn btn-xs btn-outline-warning text-dark py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#devicesCollapse">
                                            <i class="fas fa-sliders me-1"></i> الأجهزة ({{ $surgery->medicalDevices->count() }})
                                        </button>
                                    @else
                                        <span class="text-muted fs-7">لا توجد ملحقات</span>
                                    @endif
                                </td>
                                <td>
                                    <input type="number" step="any" min="0" name="devices_cost" id="devices_cost"
                                           class="form-control form-control-sm text-center fw-bold sheet-input"
                                           value="{{ $initDevicesCost }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @if($surgery->medicalDevices->isNotEmpty())
                                <tr class="collapse" id="devicesCollapse">
                                    <td colspan="7" class="p-2 bg-warning bg-opacity-10">
                                        <div class="table-responsive">
                                            <table class="table table-xs table-bordered bg-white mb-0 text-start small">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>اسم الجهاز / الإجراء التخصصي</th>
                                                        <th>الكود</th>
                                                        <th>السعر المسجل</th>
                                                        <th>حالة الباقة</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($surgery->medicalDevices as $dev)
                                                        @php
                                                            $devFee = (float) ($dev->pivot->price ?? $dev->usage_price ?? 0);
                                                        @endphp
                                                        <tr>
                                                            <td class="fw-bold">{{ $dev->name ?? $dev->device_name }}</td>
                                                            <td><code>{{ $dev->code ?? 'DEV' }}</code></td>
                                                            <td class="text-primary fw-bold">{{ number_format($devFee) }} د.ع</td>
                                                            <td><span class="badge bg-info">أجهزة تخصصية</span></td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 7. التحاليل والفحوصات المخبرية (مجموع مدمج مع Collapse وقابل لتعديل السعر) -->
                            <tr>
                                <td class="fw-bold">7</td>
                                <td class="text-start ps-3 fw-bold text-danger">
                                    <i class="fas fa-vial text-danger me-1"></i> التحاليل والفحوصات المخبرية
                                </td>
                                <td class="text-start ps-2">إيراد قسم المختبر المركزي</td>
                                <td><span class="badge bg-secondary font-monospace">431212</span></td>
                                <td>642 (المختبر)</td>
                                <td>
                                    @if($surgery->labTests->isNotEmpty())
                                        <button class="btn btn-xs btn-outline-danger py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#labCollapse">
                                            <i class="fas fa-list me-1"></i> الفحوصات ({{ $surgery->labTests->count() }})
                                        </button>
                                    @else
                                        <span class="text-muted fs-7">لا توجد تحاليل</span>
                                    @endif
                                </td>
                                <td>
                                    <!-- سعر المختبر مدمج وقابل للتعديل حسب الاتفاق -->
                                    <input type="number" step="any" min="0" name="other_fees_lab" id="lab_cost_input"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $paidLabTotal }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @if($surgery->labTests->isNotEmpty())
                                <tr class="collapse" id="labCollapse">
                                    <td colspan="7" class="p-2 bg-light">
                                        <div class="table-responsive">
                                            <table class="table table-xs table-bordered bg-white mb-0 text-start small">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>اسم الفحص المختبري</th>
                                                        <th>السعر</th>
                                                        <th>المسدد بالكاشير</th>
                                                        <th>حالة الدفع</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($surgery->labTests as $lt)
                                                        <tr>
                                                            <td>{{ $lt->labTest?->name ?? 'تحليل مختبري' }}</td>
                                                            <td>{{ number_format($lt->price) }} د.ع</td>
                                                            <td class="text-success fw-bold">{{ number_format($lt->paid_amount) }} د.ع</td>
                                                            <td>
                                                                <span class="badge {{ $lt->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">
                                                                    {{ $lt->payment_status === 'paid' ? 'مسدد' : 'معلق' }}
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 8. الفحوصات الإشعاعية والسونار (مجموع مدمج مع Collapse) -->
                            @if($surgery->radiologyTests->isNotEmpty() || $paidRadTotal > 0)
                                <tr>
                                    <td class="fw-bold">8</td>
                                    <td class="text-start ps-3 fw-bold text-primary">
                                        <i class="fas fa-x-ray text-primary me-1"></i> الفحوصات الإشعاعية والسونار (الأشعة)
                                    </td>
                                    <td class="text-start ps-2">إيراد قسم الأشعة والتصوير</td>
                                    <td><span class="badge bg-secondary font-monospace">431213</span></td>
                                    <td>644 (الأشعة)</td>
                                    <td>
                                        <button class="btn btn-xs btn-outline-primary py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#radCollapse">
                                            <i class="fas fa-list me-1"></i> الأشعة ({{ $surgery->radiologyTests->count() }})
                                        </button>
                                    </td>
                                    <td>
                                        <input type="number" step="any" min="0" name="radiology_cost_share" id="radiology_cost_input"
                                               class="form-control form-control-sm text-center sheet-input"
                                               value="{{ $paidRadTotal }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                    </td>
                                </tr>
                                <tr class="collapse" id="radCollapse">
                                    <td colspan="7" class="p-2 bg-light">
                                        <div class="table-responsive">
                                            <table class="table table-xs table-bordered bg-white mb-0 text-start small">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>نوع الفحص الشعاعي</th>
                                                        <th>السعر</th>
                                                        <th>المسدد بالكاشير</th>
                                                        <th>الحالة</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($surgery->radiologyTests as $rt)
                                                        <tr>
                                                            <td>{{ $rt->radiologyType?->name ?? 'فحص أشعة' }}</td>
                                                            <td>{{ number_format($rt->price) }} د.ع</td>
                                                            <td class="text-success fw-bold">{{ number_format($rt->paid_amount) }} د.ع</td>
                                                            <td><span class="badge bg-success">مسدد</span></td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 9. كلفة المواد والمستلزمات الطبية المستهلكة (صالة وردهات مع Collapse) -->
                            <tr>
                                <td class="fw-bold">9</td>
                                <td class="text-start ps-3">
                                    <i class="fas fa-boxes-stacked text-secondary me-1"></i> كلفة المواد والمستلزمات المستخدمة (الصالة والردهة)
                                </td>
                                <td class="text-start ps-2">استرداد كلفة مواد العمليات</td>
                                <td><span class="badge bg-secondary font-monospace">3263 / 4312111</span></td>
                                <td>641 (صالة العمليات)</td>
                                <td>
                                    @php
                                        $totalConsCount = $orConsumables->count() + $wardConsumables->count();
                                    @endphp
                                    @if($totalConsCount > 0)
                                        <button class="btn btn-xs btn-outline-secondary py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#consumablesCollapse">
                                            <i class="fas fa-box-archive me-1"></i> المواد ({{ $totalConsCount }})
                                        </button>
                                    @else
                                        <span class="text-muted fs-7">لم تسجل مواد</span>
                                    @endif
                                </td>
                                <td>
                                    <input type="number" step="any" min="0" name="or_consumables_cost" id="or_consumables_cost"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initOrConsumables }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @if($totalConsCount > 0)
                                <tr class="collapse" id="consumablesCollapse">
                                    <td colspan="7" class="p-2 bg-light">
                                        <div class="row g-2 text-start">
                                            <div class="col-md-6">
                                                <div class="border rounded p-2 bg-white">
                                                    <span class="fw-bold small text-primary d-block mb-1">مواد صالة العمليات (كلفة: {{ number_format($totalOrConsumablesCost) }} د.ع)</span>
                                                    <div style="max-height: 150px; overflow-y: auto;">
                                                        @foreach($orConsumables as $item)
                                                            <div class="d-flex justify-content-between border-bottom py-1 fs-7">
                                                                <span>{{ $item['name'] }} ({{ $item['quantity'] }} {{ $item['unit'] }})</span>
                                                                <span class="fw-bold">{{ number_format($item['total_cost']) }} د.ع</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="border rounded p-2 bg-white">
                                                    <span class="fw-bold small text-info d-block mb-1">علاجات ومستلزمات الردهة (كلفة: {{ number_format($totalWardConsumablesCost) }} د.ع)</span>
                                                    <div style="max-height: 150px; overflow-y: auto;">
                                                        @foreach($wardConsumables as $item)
                                                            <div class="d-flex justify-content-between border-bottom py-1 fs-7">
                                                                <span>{{ $item['name'] }} ({{ $item['quantity'] }} {{ $item['unit'] }})</span>
                                                                <span class="fw-bold">{{ number_format($item['total_cost']) }} د.ع</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 10. الإضافات ومتفرقات الكاشير (فتح طبلة، مفرش، خدمات إضافية من /admin/extra-services) -->
                            <tr class="table-info bg-opacity-10">
                                <td class="fw-bold">10</td>
                                <td class="text-start ps-3 fw-bold text-dark">
                                    <i class="fas fa-receipt text-info me-1"></i> متفرقات الكاشير وإضافات المستشفى (فتح طبلة / خدمات)
                                </td>
                                <td class="text-start ps-2">إيرادات وخدمات طبية أخرى</td>
                                <td><span class="badge bg-secondary font-monospace">431218</span></td>
                                <td>641 (صالة العمليات)</td>
                                <td>
                                    @if($surgery->extraServices->isNotEmpty())
                                        <button class="btn btn-xs btn-outline-info text-dark py-0 px-2 fs-7" type="button" data-bs-toggle="collapse" data-bs-target="#extraServicesCollapse">
                                            <i class="fas fa-list-check me-1"></i> البنود ({{ $surgery->extraServices->count() }})
                                        </button>
                                    @else
                                        <span class="text-muted fs-7">لا توجد خدمات</span>
                                    @endif
                                </td>
                                <td>
                                    <!-- حقل إجمالي المتفرقات قابل للتعديل بالكامل -->
                                    <input type="number" step="any" min="0" name="other_fees" id="other_fees"
                                           class="form-control form-control-sm text-center fw-bold sheet-input"
                                           value="{{ $initOtherFees > 0 ? $initOtherFees : $paidExtraServicesTotal }}"
                                           oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                            @if($surgery->extraServices->isNotEmpty())
                                <tr class="collapse" id="extraServicesCollapse">
                                    <td colspan="7" class="p-2 bg-info bg-opacity-10">
                                        <div class="table-responsive">
                                            <table class="table table-xs table-bordered bg-white mb-0 text-start small">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>الخدمة الإضافية / المتفرقات</th>
                                                        <th>السعر المسجل</th>
                                                        <th>المسدد بالكاشير</th>
                                                        <th>حالة الدفع</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($surgery->extraServices as $extra)
                                                        <tr>
                                                            <td class="fw-bold">{{ $extra->service_name }}</td>
                                                            <td>{{ number_format($extra->price) }} د.ع</td>
                                                            <td class="text-success fw-bold">{{ number_format($extra->paid_amount) }} د.ع</td>
                                                            <td>
                                                                <span class="badge {{ $extra->payment_status === 'paid' ? 'bg-success' : 'bg-warning text-dark' }}">
                                                                    {{ $extra->payment_status === 'paid' ? 'مدفوعة' : 'معلقة' }}
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <!-- 11. سعر الغرفة والإقامة الفندقية -->
                            <tr>
                                <td class="fw-bold">11</td>
                                <td class="text-start ps-3">
                                    <i class="fas fa-door-open text-secondary me-1"></i> سعر الغرفة والإقامة الفندقية
                                </td>
                                <td class="text-start ps-2">إيرادات الرقود والإقامة</td>
                                <td><span class="badge bg-secondary font-monospace">431214</span></td>
                                <td>651 (أجنحة الرقود)</td>
                                <td class="text-muted fs-7">
                                    غرفة: {{ $surgery->room?->room_number ?? '-' }} ({{ $roomDays }} يوم)
                                </td>
                                <td>
                                    <input type="number" step="any" min="0" name="room_fee" id="room_fee"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initRoomFee }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>

                            <!-- 12. صالة العمليات (حصة المستشفى الأساسية) -->
                            <tr class="table-success bg-opacity-10">
                                <td class="fw-bold">12</td>
                                <td class="text-start ps-3 fw-bold text-success">
                                    <i class="fas fa-hospital me-1"></i> صالة العمليات الجراحية (حصة المستشفى)
                                </td>
                                <td class="text-start ps-2">إيراد أجور صالات العمليات الجراحية</td>
                                <td><span class="badge bg-secondary font-monospace">4312111</span></td>
                                <td>641 (صالة العمليات)</td>
                                <td class="text-success fs-7 fw-bold">إيراد الصالة</td>
                                <td>
                                    <input type="number" step="any" min="0" name="or_fee" id="or_fee"
                                           class="form-control form-control-sm text-center fw-bold text-success sheet-input"
                                           value="{{ $initOrFee }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>

                            <!-- 13. أخرى للمستشفى / تسويات متنوعة -->
                            <tr>
                                <td class="fw-bold">13</td>
                                <td class="text-start ps-3">أخرى للمستشفى / إيرادات إضافية متنوعة</td>
                                <td class="text-start ps-2">إيرادات وخدمات طبية أخرى</td>
                                <td><span class="badge bg-secondary font-monospace">431218</span></td>
                                <td>641 (صالة العمليات)</td>
                                <td class="text-muted fs-7">تسوية إضافية</td>
                                <td>
                                    <input type="number" step="any" min="0" name="hospital_share" id="hospital_share"
                                           class="form-control form-control-sm text-center sheet-input"
                                           value="{{ $initHospitalShare }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
                                </td>
                            </tr>
                        </tbody>

                        <!-- شريط المطابقة والمتبقي (Footer المطابق للصورة) -->
                        <tfoot class="table-light fs-6">
                            <tr class="border-top border-2">
                                <th colspan="6" class="text-end pe-3 fw-bold">مجموع المبالغ الموزعة بالشيت:</th>
                                <th class="text-center fw-bold text-dark font-monospace fs-5" id="display_sum_allocated">0 د.ع</th>
                            </tr>
                            <tr id="balance_row">
                                <th colspan="6" class="text-end pe-3 fw-bold">احتساب المتبقي للطبيب / الفارق:</th>
                                <th class="text-center fw-bold" id="display_remaining_balance">0 د.ع</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- أزرار الإجراءات والحفظ والمرحلة القادمة -->
                <div class="p-3 bg-light border-top">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            @if($isLocked)
                                <div class="text-danger fw-bold small">
                                    <i class="fas fa-lock me-1"></i> الشيت مقفل وموزع. لا يمكن التعديل إلا بواسطة مستخدم يحمل صلاحية "إعادة فتح التقسيم".
                                </div>
                            @else
                                <div class="text-muted small">
                                    <i class="fas fa-info-circle text-primary me-1"></i> عند الحفظ، سيتم تثبيت الحصص وقفل الشيت، والانتقال لواجهة الترحيل الحسابي لترحيل القيد لشجرة الحسابات.
                                </div>
                            @endif
                        </div>

                        <div class="d-flex gap-2">
                            @if(!$isLocked)
                                <button type="submit" class="btn btn-primary px-4 shadow-sm fw-bold">
                                    <i class="fas fa-save me-1"></i> حفظ واعتماد شيت التصفية والتقسيم
                                </button>
                            @else
                                <a href="{{ route('accountant.surgeries.posting', $surgery->id) }}" class="btn btn-primary px-4 shadow-sm fw-bold">
                                    <i class="fas fa-arrow-left me-1"></i> الانتقال لواجهة الترحيل الحسابي
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<!-- JavaScript للبحث الذكي اللحظي وإعادة الاحتساب الديناميكي -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        setupDoctorSearch('surgeon_search_input', 'surgeon_dropdown', 'surgeon_id', 'surgeon_account_display', 'header_surgeon_display');
        setupDoctorSearch('anesthesia_search_input', 'anesthesia_dropdown', 'anesthesiologist_id', 'anesthesia_account_display', null);
        recalcSheet();
    });

    function setupDoctorSearch(inputId, dropdownId, hiddenId, displayId, headerDisplayId) {
        const input = document.getElementById(inputId);
        const dropdown = document.getElementById(dropdownId);
        const hidden = document.getElementById(hiddenId);
        const display = document.getElementById(displayId);
        const headerDisplay = headerDisplayId ? document.getElementById(headerDisplayId) : null;

        if (!input || !dropdown) return;

        input.addEventListener('focus', function () {
            filterOptions(input.value);
            dropdown.style.display = 'block';
        });

        input.addEventListener('input', function () {
            filterOptions(input.value);
            dropdown.style.display = 'block';
        });

        function filterOptions(query) {
            const q = query.trim().toLowerCase();
            const items = dropdown.querySelectorAll('.dropdown-item');
            items.forEach(item => {
                const text = item.innerText.toLowerCase();
                if (text.includes(q)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        dropdown.querySelectorAll('.dropdown-item').forEach(item => {
            item.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                if (hidden) hidden.value = id;
                input.value = name;
                if (display) display.innerText = name || 'غير محدد';
                if (headerDisplay) headerDisplay.innerText = name || 'غير محدد';
                dropdown.style.display = 'none';
            });
        });

        document.addEventListener('click', function (e) {
            if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.style.display = 'none';
            }
        });
    }

    function selectAssistant(type, name) {
        if (type === 'surgical') {
            document.getElementById('surgical_assistant_input').value = name;
            document.getElementById('surg_asst_display').innerText = name;
        } else if (type === 'anesthesia') {
            document.getElementById('anesthesia_assistant_input').value = name;
            document.getElementById('anes_asst_display').innerText = name;
        } else if (type === 'attendant') {
            document.getElementById('theater_attendant_input').value = name;
            document.getElementById('attendant_display').innerText = name;
        }
    }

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

    function autoSuggestDistribution() {
        const totalPaid = parseFloat(document.getElementById('total_paid_amount').value) || 0;
        if (totalPaid <= 0) {
            alert('لا يمكن عمل توزيع تلقائي لأن المبلغ المستلم بالوصل هو 0 د.ع');
            return;
        }

        const surgeon = Math.round(totalPaid * 0.45);
        const anesthesia = Math.round(totalPaid * 0.15);
        const surgAsst = totalPaid >= 300000 ? 30000 : 15000;
        const anesAsst = totalPaid >= 300000 ? 20000 : 10000;
        const attendant = totalPaid >= 300000 ? 10000 : 5000;

        const devices = parseFloat(document.getElementById('devices_cost')?.value) || 0;
        const lab = parseFloat(document.getElementById('lab_cost_input')?.value) || 0;
        const rad = parseFloat(document.getElementById('radiology_cost_input')?.value) || 0;
        const consumables = parseFloat(document.getElementById('or_consumables_cost')?.value) || 0;
        const extra = parseFloat(document.getElementById('other_fees')?.value) || 0;
        const room = parseFloat(document.getElementById('room_fee')?.value) || 0;

        const subtotalOther = devices + lab + rad + consumables + extra + room + surgeon + anesthesia + surgAsst + anesAsst + attendant;
        const remainingForOr = Math.max(0, totalPaid - subtotalOther);

        document.getElementById('surgeon_share').value = surgeon;
        document.getElementById('anesthesiologist_share').value = anesthesia;
        document.getElementById('surgical_assistant_share').value = surgAsst;
        document.getElementById('anesthesia_assistant_share').value = anesAsst;
        document.getElementById('theater_attendant_share').value = attendant;
        document.getElementById('or_fee').value = remainingForOr;
        if (document.getElementById('hospital_share')) document.getElementById('hospital_share').value = 0;

        recalcSheet();
    }
</script>
@endsection
