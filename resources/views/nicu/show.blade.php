@extends('layouts.app')

@section('title', 'ملف رعاية الخديج - ' . $reservation->baby_name)

@section('content')
@php
    $isDischarged = $reservation->status === 'discharged';
    $consentAttachment = $reservation->admissionConsentAttachment
        ?? $reservation->attachments->firstWhere('document_type', \App\Models\NicuAttachment::TYPE_ADMISSION_CONSENT);
@endphp
<div class="container-fluid py-3">
    <!-- رأس ملف الطفل -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 14px; background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%);">
        <div class="card-body p-4 text-white">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="p-3 bg-white bg-opacity-20 rounded-circle text-white">
                        <i class="fas fa-baby fa-3x"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                            <h3 class="mb-0 fw-bold">{{ $reservation->baby_name }}</h3>
                            @if($reservation->is_independent_patient)
                                <span class="badge bg-success text-white fw-bold px-2 py-1 shadow-xs">
                                    <i class="fas fa-baby me-1"></i> ملف طفل مستقل
                                </span>
                            @endif
                            <span class="badge bg-white text-primary fw-bold px-2 py-1">
                                حاضنة رقم {{ $reservation->incubator->incubator_number }}
                            </span>
                            <span class="badge bg-warning text-dark fw-bold px-2 py-1">
                                {{ $reservation->status_name }}
                            </span>
                            @if($reservation->birth_certificate_no)
                                <span class="badge bg-info text-dark fw-bold px-2 py-1">
                                    <i class="fas fa-certificate me-1"></i> بيان ولادة: {{ $reservation->birth_certificate_no }}
                                </span>
                            @endif
                        </div>
                        <p class="mb-0 opacity-75 small flex-wrap">
                            <span class="me-3"><i class="fas fa-female me-1"></i> الأم: {{ $reservation->mother_display_name }}</span>
                            @if($reservation->birth_certificate_date)
                                <span class="me-3"><i class="fas fa-calendar-alt me-1"></i> تاريخ البيان: {{ $reservation->birth_certificate_date->format('Y-m-d') }}</span>
                            @endif
                            <span class="me-3"><i class="fas fa-calendar me-1"></i> تاريخ الدخول: {{ $reservation->admission_date->format('Y-m-d') }} ({{ $reservation->admission_time ? $reservation->admission_time->format('H:i') : '' }})</span>
                            <span><i class="fas fa-user-md me-1"></i> الطبيب المشرف: {{ optional($reservation->doctor?->user)->name ?? 'غير محدد' }}</span>
                        </p>
                    </div>
                </div>

                <!-- إحصائيات سريعة وأزرار -->
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="p-2 bg-white bg-opacity-10 rounded text-center" style="min-width: 85px;">
                        <span class="small opacity-75 d-block">عداد الساعات</span>
                        <h5 class="mb-0 fw-bold">{{ $stayDetails['total_hours'] }} س</h5>
                    </div>
                    <div class="p-2 bg-white bg-opacity-10 rounded text-center" style="min-width: 85px;">
                        <span class="small opacity-75 d-block">الأيام الفندقية</span>
                        <h5 class="mb-0 fw-bold">{{ $stayDetails['calculated_days'] }} يوم</h5>
                    </div>
                    @if($stayDetails['is_insured'])
                        <div class="p-2 bg-success bg-opacity-20 rounded text-center border border-success" style="min-width: 110px;" title="المبلغ الذي تطلبه المستشفى من هيئة الضمان الصحي">
                            <span class="small opacity-90 d-block text-white"><i class="fas fa-shield-alt me-1"></i>مطالبة الضمان</span>
                            <h5 class="mb-0 fw-bold" style="color: #6ee7b7;">{{ number_format($stayDetails['insurance_grand_total'] ?? 0) }} د.ع</h5>
                        </div>
                    @endif
                    <div class="p-2 bg-white bg-opacity-10 rounded text-center" style="min-width: 110px;">
                        <span class="small opacity-75 d-block">{{ $stayDetails['is_insured'] ? 'حصة المريض' : 'الحساب التراكمي' }}</span>
                        <h5 class="mb-0 fw-bold">{{ number_format($stayDetails['patient_grand_total'] ?? $stayDetails['grand_total']) }} د.ع</h5>
                    </div>
                    <div class="p-2 bg-white bg-opacity-10 rounded text-center" style="min-width: 100px;">
                        <span class="small opacity-75 d-block">المسدد (أمانات)</span>
                        <h5 class="mb-0 fw-bold" style="color: #86efac;">{{ number_format($stayDetails['total_paid'] ?? 0) }} د.ع</h5>
                    </div>
                    <div class="p-2 bg-white bg-opacity-10 rounded text-center" style="min-width: 100px;">
                        <span class="small opacity-75 d-block">الرصيد المتبقي</span>
                        <h5 class="mb-0 fw-bold {{ ($stayDetails['net_balance'] ?? 0) > 0 ? 'text-warning' : 'text-white' }}">{{ number_format($stayDetails['net_balance'] ?? 0) }} د.ع</h5>
                    </div>
                </div>
            </div>

            <!-- أزرار الإجراءات العلوية السريعة -->
            <div class="mt-3 pt-3 border-top border-white border-opacity-25 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex gap-2 flex-wrap">
                    <a href="{{ route('nicu.index') }}" class="btn btn-sm btn-light text-primary shadow-sm">
                        <i class="fas fa-arrow-right me-1"></i> العودة للوحة الحاضنات
                    </a>
                    <a href="{{ route('nicu.statement', $reservation) }}" class="btn btn-sm btn-outline-light shadow-sm">
                        <i class="fas fa-receipt me-1"></i> كشف الحساب التراكمي
                    </a>
                    <a href="{{ route('nicu.print.crib-card', $reservation) }}" target="_blank" class="btn btn-sm btn-outline-light shadow-sm">
                        <i class="fas fa-id-card me-1"></i> طباعة كارت الحاضنة
                    </a>
                    <a href="{{ route('nicu.print.wristband', $reservation) }}" target="_blank" class="btn btn-sm btn-outline-light shadow-sm">
                        <i class="fas fa-barcode me-1"></i> طباعة أسورة المعصم
                    </a>
                    <a href="{{ route('nicu.print.prescription', $reservation) }}" target="_blank" class="btn btn-sm btn-outline-light shadow-sm">
                        <i class="fas fa-prescription me-1"></i> طباعة الوصفة (RX)
                    </a>
                    <a href="{{ route('nicu.print.admission-consent', $reservation) }}" target="_blank" class="btn btn-sm btn-outline-light shadow-sm">
                        <i class="fas fa-file-signature me-1"></i> طباعة تعهد الخدج
                    </a>
                    @if($consentAttachment)
                        <button type="button" class="btn btn-sm btn-success shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#admissionConsentModal">
                            <i class="fas fa-check-circle me-1"></i> التعهد مؤرشف
                        </button>
                    @elseif(! $isDischarged)
                        <button type="button" class="btn btn-sm btn-warning text-dark shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#admissionConsentModal">
                            <i class="fas fa-print me-1"></i> مسح/رفع التعهد (اختياري)
                        </button>
                    @endif

                    @if(auth()->check() && (auth()->user()->hasAnyRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->can('convert nicu insurance')))
                        @if(!$isDischarged)
                            @php
                                $nicuConvertPayload = [
                                    'id' => $reservation->id,
                                    'baby_title' => $reservation->baby_title,
                                    'insurance_type' => $reservation->insurance_type,
                                    'policy_category' => $reservation->policy_category ?: 'E',
                                    'insurance_card_no' => $reservation->insurance_card_no,
                                    'moi_insurance_card_no' => $reservation->insurance_card_no,
                                    'encounter_number' => $reservation->encounter_number,
                                    'moi_copay_percentage' => $reservation->moi_copay_percentage ?? 0,
                                    'custom_copay_percentage' => $reservation->custom_copay_percentage,
                                    'is_insured' => $reservation->is_insured,
                                ];
                            @endphp
                            @if($reservation->is_insured)
                                @if($reservation->insurance_type === 'moi')
                                    <button type="button"
                                            class="btn btn-sm btn-info text-white shadow-sm fw-bold"
                                            onclick="openConvertInsuranceModal({{ json_encode($nicuConvertPayload) }})">
                                        <i class="fas fa-id-badge me-1"></i> {{ __('تعديل ضمان الداخلية') }} ({{ (int)($reservation->moi_copay_percentage ?? 0) }}%)
                                    </button>
                                @else
                                    <button type="button"
                                            class="btn btn-sm btn-success shadow-sm fw-bold"
                                            onclick="openConvertInsuranceModal({{ json_encode($nicuConvertPayload) }})">
                                        <i class="fas fa-shield-alt me-1"></i> {{ __('تعديل بيانات الضمان') }} ({{ $reservation->policy_category ?: 'E' }})
                                    </button>
                                @endif
                            @else
                                <button type="button"
                                        class="btn btn-sm btn-warning text-dark shadow-sm fw-bold"
                                        onclick="openConvertInsuranceModal({{ json_encode(array_merge($nicuConvertPayload, ['target_type' => 'hi'])) }})">
                                    <i class="fas fa-shield-alt me-1"></i> {{ __('تحويل إلى الضمان الصحي') }}
                                </button>
                                <button type="button"
                                        class="btn btn-sm btn-info text-white shadow-sm fw-bold"
                                        onclick="openConvertInsuranceModal({{ json_encode(array_merge($nicuConvertPayload, ['target_type' => 'moi'])) }})">
                                    <i class="fas fa-id-badge me-1"></i> {{ __('تحويل إلى ضمان الداخلية') }}
                                </button>
                            @endif
                        @endif
                    @endif
                </div>
                <div>
                    @if($reservation->status === 'admitted')
                        @if($reservation->medical_discharged_at)
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-warning text-dark fw-bold px-3 py-2 shadow-xs">
                                    <i class="fas fa-stethoscope me-1"></i>
                                    صادر إذن خروج طبي ({{ \Carbon\Carbon::parse($reservation->medical_discharged_at)->format('Y-m-d H:i') }})
                                </span>
                                <form action="{{ route('nicu.undo-medical-discharge', $reservation) }}" method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من إلغاء إذن الخروج الطبي واستئناف إشغال الحاضنة؟');">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-danger fw-bold shadow-xs">
                                        <i class="fas fa-undo me-1"></i> تراجع عن الخروج الطبي
                                    </button>
                                </form>
                                <a href="{{ route('cashier.nicu.payment.form', $reservation) }}" class="btn btn-sm btn-success fw-bold shadow-sm" target="_blank">
                                    <i class="fas fa-cash-register me-1"></i> كاشير وبراءة ذمة
                                </a>
                            </div>
                        @else
                            <button type="button" class="btn btn-sm btn-primary shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#medicalDischargeModal">
                                <i class="fas fa-stethoscope me-1"></i> إذن خروج طبي وتفريغ الحاضنة
                            </button>
                        @endif
                    @elseif($isDischarged)
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-light text-dark fw-bold px-3 py-2 shadow-xs">
                                <i class="fas fa-check-circle text-success me-1"></i>
                                تم إجراء براءة الذمة والتخريج النهائي ({{ $reservation->discharge_date ? $reservation->discharge_date->format('Y-m-d') : 'مؤرشف' }})
                            </span>
                            <a href="{{ route('nicu.reservations.index', ['view' => 'archived', 'status' => 'discharged']) }}" class="btn btn-sm btn-warning text-dark fw-bold shadow-sm">
                                <i class="fas fa-archive me-1"></i> السجلات وأرشفة المرضى
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if($reservation->medical_discharged_at && ! $isDischarged)
        <div class="alert alert-info border-2 border-info shadow-sm d-flex align-items-center justify-content-between p-3 mb-4 flex-wrap gap-3" style="border-radius: 12px; background: linear-gradient(135deg, #f0fdf4 0%, #e0f2fe 100%);">
            <div class="d-flex align-items-center gap-3">
                <div class="p-3 bg-info bg-opacity-25 rounded-circle text-info-emphasis">
                    <i class="fas fa-stethoscope fa-2x"></i>
                </div>
                <div>
                    <h5 class="fw-bold text-dark mb-1">
                        🩺 صادر إذن خروج طبي وتفريغ الحاضنة (العداد المالي مجمد)
                    </h5>
                    <p class="mb-0 text-muted small">
                        أصدر الطبيب المشرف ({{ optional($reservation->medicalDischargedBy)->name ?? 'طبيب الخدج' }}) إذن الخروج الطبي للطفل بتاريخ: <strong>{{ \Carbon\Carbon::parse($reservation->medical_discharged_at)->format('Y-m-d H:i') }}</strong>. تم تفريغ الحاضنة لتصبح متاحة لمريض آخر، وتجميد العداد المالي وحساب الأيام الفندقية، والحالة الآن بانتظار تسوية الكاشير وبراءة الذمة النهائية.
                    </p>
                </div>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('cashier.nicu.payment.form', $reservation) }}" class="btn btn-success fw-bold shadow-sm" target="_blank">
                    <i class="fas fa-door-open me-1"></i> تسوية وبراءة ذمة بالكاشير
                </a>
            </div>
        </div>
    @endif

    @if($isDischarged)
        <!-- تنبيه الإضبارة المؤرشفة والمغلقة للمطالعة فقط -->
        <div class="alert alert-warning border-2 border-warning shadow-sm d-flex align-items-center gap-3 p-3 mb-4" style="border-radius: 12px; background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);">
            <div class="p-3 bg-warning bg-opacity-25 rounded-circle text-warning-emphasis">
                <i class="fas fa-lock fa-2x"></i>
            </div>
            <div class="flex-grow-1">
                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                    <h5 class="fw-bold text-dark mb-0">إضبارة سريرية مؤرشفة ومغلقة (تم تسجيل الخروج الطبي)</h5>
                    <span class="badge bg-secondary">أرشيف السجلات الطبية</span>
                    @if($reservation->discharge_type)
                        <span class="badge bg-info text-dark">{{ $reservation->discharge_type_name }}</span>
                    @endif
                </div>
                <p class="mb-0 text-muted small">
                    تم تسجيل الخروج الطبي للطفل بتاريخ <strong>{{ $reservation->discharge_date ? $reservation->discharge_date->format('Y-m-d') : '—' }}</strong>
                    الساعة <strong>{{ $reservation->discharge_time ? (is_string($reservation->discharge_time) ? $reservation->discharge_time : $reservation->discharge_time->format('h:i A')) : '—' }}</strong>.
                    الإضبارة مغلقة ومتاحة <strong>للاطلاع والمطالعة والطباعة فقط</strong>، ولا يمكن إرسال تحاليل مخبرية أو طلبات أشعة أو توثيق علامات حيوية وأدوية جديدة.
                </p>
            </div>
            <div>
                <a href="{{ route('nicu.reservations.index', ['view' => 'archived', 'status' => 'discharged']) }}" class="btn btn-outline-dark btn-sm shadow-sm fw-bold">
                    <i class="fas fa-archive me-1"></i> السجلات وأرشفة المرضى
                </a>
            </div>
        </div>
    @endif

    <!-- التنبيهات -->
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @php
        $pinnedNotes = $reservation->doctorNotes->where('is_pinned', true);
    @endphp
    @if($pinnedNotes->isNotEmpty())
        <div class="card border-0 shadow-sm mb-4 border-start border-4 border-danger" style="border-radius: 12px; background: #fff5f5;">
            <div class="card-body p-3">
                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom border-danger-subtle">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-danger text-white p-2 rounded-circle">
                            <i class="fas fa-thumbtack"></i>
                        </span>
                        <div>
                            <h6 class="fw-bold text-danger mb-0">توجيهات وملاحظات الطبيب الاختصاص المثبتة (Pinned Clinical Orders)</h6>
                            <small class="text-muted" style="font-size: 11px;">توجيهات مشددة ذات أولوية عليا واجبة التطبيق الفوري</small>
                        </div>
                    </div>
                    <span class="badge bg-danger text-white rounded-pill px-2.5 py-1">{{ $pinnedNotes->count() }} مثبت</span>
                </div>
                <div class="d-flex flex-column gap-2">
                    @foreach($pinnedNotes as $pNote)
                        <div class="p-2.5 rounded-3 bg-white border border-danger-subtle d-flex justify-content-between align-items-start gap-3">
                            <div class="flex-grow-1">
                                <div class="text-dark fw-bold mb-1" style="font-size: 13.5px;">{{ $pNote->content }}</div>
                                <div class="d-flex align-items-center gap-2 text-muted" style="font-size: 11px;">
                                    <span><i class="fas fa-user-md me-1 text-primary"></i>{{ optional($pNote->doctor)->name ?? 'طبيب اختصاص' }}</span>
                                    <span>•</span>
                                    <span><i class="fas fa-clock me-1"></i>{{ $pNote->created_at->format('Y-m-d H:i') }} ({{ $pNote->created_at->diffForHumans() }})</span>
                                    @if($pNote->is_urgent)
                                        <span class="badge bg-danger text-white"><i class="fas fa-bolt me-1"></i>عاجل جداً</span>
                                    @endif
                                </div>
                            </div>
                            <form action="{{ route('nicu.doctor-notes.toggle-pin', $pNote) }}" method="POST" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-xs btn-outline-secondary py-1 px-2" title="إلغاء التثبيت من رأس الصفحة">
                                    <i class="fas fa-thumbtack me-1 text-muted"></i> إلغاء التثبيت
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <!-- تبويبات المركز السريري -->
    @php
        $currentActiveTab = session('active_tab', request()->query('tab', request()->get('_active_tab', 'servicePane')));
        $currentActivePill = session('active_pill', request()->query('pill', request()->get('_active_pill', 'pill-feeding')));
    @endphp
    <div class="card border-0 shadow-sm" style="border-radius: 14px;">
        <div class="card-header bg-white border-0 pt-3 px-4">
            <ul class="nav nav-tabs card-header-tabs" id="nicuTabs" role="tablist">
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'servicePane' ? 'active' : '' }}" id="service-tab" data-bs-toggle="tab" data-bs-target="#servicePane" type="button">
                        <i class="fas fa-cogs text-primary me-1"></i> باقة الخدمة والتبديل ومعلومات الدخول
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'vitalsPane' ? 'active' : '' }}" id="vitals-tab" data-bs-toggle="tab" data-bs-target="#vitalsPane" type="button">
                        <i class="fas fa-heartbeat text-danger me-1"></i> محطة التمريض وإعطاء العلاج (MAR)
                        @if($reservation->medicationAdministrations->count() > 0)
                            <span class="badge bg-danger rounded-pill ms-1">{{ $reservation->medicationAdministrations->count() }}</span>
                        @endif
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'growthPane' ? 'active' : '' }}" id="growth-tab" data-bs-toggle="tab" data-bs-target="#growthPane" type="button">
                        <i class="fas fa-chart-line text-success me-1"></i> 📈 معدلات النمو والوزن
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'careSchedulesPane' ? 'active' : '' }}" id="care-schedules-tab" data-bs-toggle="tab" data-bs-target="#careSchedulesPane" type="button">
                        <i class="fas fa-clipboard-list text-warning me-1"></i> 📋 التوصيات وخطة الرعاية
                        @php $activeSchedulesCount = $reservation->careSchedules->where('is_active', true)->count(); @endphp
                        @if($activeSchedulesCount > 0)
                            <span class="badge bg-warning text-dark rounded-pill ms-1">{{ $activeSchedulesCount }}</span>
                        @endif
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'consultationsPane' ? 'active' : '' }}" id="consultations-tab" data-bs-toggle="tab" data-bs-target="#consultationsPane" type="button">
                        <i class="fas fa-user-md text-info me-1"></i> استشارات الأطباء (داخلي / خارجي)
                        @if($reservation->consultations->count() > 0)
                            <span class="badge bg-info rounded-pill ms-1">{{ $reservation->consultations->count() }}</span>
                        @endif
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'labPane' ? 'active' : '' }}" id="lab-tab" data-bs-toggle="tab" data-bs-target="#labPane" type="button">
                        <i class="fas fa-microscope text-primary me-1"></i> 🧪 تحاليل المختبر
                        @php $labCount = $reservation->medicalOrders->where('order_type', 'lab')->count(); @endphp
                        @if($labCount > 0)
                            <span class="badge bg-primary rounded-pill ms-1">{{ $labCount }}</span>
                        @endif
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'radiologyPane' ? 'active' : '' }}" id="radiology-tab" data-bs-toggle="tab" data-bs-target="#radiologyPane" type="button">
                        <i class="fas fa-x-ray text-info me-1"></i> 🩻 الأشعة والتصوير
                        @php $radCount = $reservation->medicalOrders->where('order_type', 'radiology')->count(); @endphp
                        @if($radCount > 0)
                            <span class="badge bg-info rounded-pill ms-1">{{ $radCount }}</span>
                        @endif
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'prescriptionsPane' ? 'active' : '' }}" id="prescriptions-tab" data-bs-toggle="tab" data-bs-target="#prescriptionsPane" type="button">
                        <i class="fas fa-pills text-success me-1"></i> 💊 الوصفة والعلاج
                        @php $medCount = $reservation->medicalOrders->where('order_type', 'medication')->count(); @endphp
                        @if($medCount > 0)
                            <span class="badge bg-success rounded-pill ms-1">{{ $medCount }}</span>
                        @endif
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'storeSuppliesPane' ? 'active' : '' }}" id="store-supplies-tab" data-bs-toggle="tab" data-bs-target="#storeSuppliesPane" type="button">
                        <i class="fas fa-boxes text-warning me-1"></i> 📦 صرفيات ومستلزمات المخزن
                        @if($reservation->stockMovements->count() > 0)
                            <span class="badge bg-warning text-dark rounded-pill ms-1">{{ $reservation->stockMovements->count() }}</span>
                        @endif
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link fw-bold text-dark {{ $currentActiveTab === 'attachmentsPane' ? 'active' : '' }}" id="attachments-tab" data-bs-toggle="tab" data-bs-target="#attachmentsPane" type="button">
                        <i class="fas fa-folder-open text-primary me-1"></i> 📁 الأرشيف والمرفقات
                        @if($reservation->attachments->count() > 0)
                            <span class="badge bg-primary text-white rounded-pill ms-1">{{ $reservation->attachments->count() }}</span>
                        @endif
                    </button>
                </li>
            </ul>
        </div>

        <div class="card-body p-4">
            <div class="tab-content" id="nicuTabsContent">
                
                <!-- تبويب 1: باقة الخدمة والتبديل اليومي -->
                <div class="tab-pane fade {{ $currentActiveTab === 'servicePane' ? 'show active' : '' }}" id="servicePane">
                    
                    <!-- بطاقة بيانات الولادة وعمر الحمل السريرية (عمر الحمل ووزن الدخول) -->
                    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; border-right: 4px solid #0d6efd !important;">
                        <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-primary bg-opacity-10 text-primary p-2 rounded-circle fs-6">
                                    <i class="fas fa-baby"></i>
                                </span>
                                <div>
                                    <h5 class="mb-0 fw-bold text-dark">بيانات الولادة وعمر الحمل السريرية</h5>
                                    <small class="text-muted">توثيق عمر الحمل ووزن الدخول المعتمد للرعاية السريرية وتطبيق مصفوفة الضمان</small>
                                </div>
                            </div>
                            @if($isDischarged)
                                <span class="badge bg-secondary px-3 py-2">
                                    <i class="fas fa-lock me-1"></i> إضبارة مؤرشفة ومقفلة (للاطلاع فقط)
                                </span>
                            @elseif($reservation->gestational_age || $reservation->birth_weight)
                                <button type="button" class="btn btn-sm btn-outline-warning fw-bold px-3 shadow-xs" id="btnEditClinicalProfile" onclick="confirmEditClinicalProfile()">
                                    <i class="fas fa-edit me-1"></i> تعديل البيانات السريرية
                                </button>
                            @endif
                        </div>
                        <div class="card-body pt-0 pb-3">
                            @php
                                $hasClinicalData = !empty($reservation->gestational_age) || !empty($reservation->birth_weight);
                            @endphp

                            <!-- 1. شاشة العرض المقفلة للبيانات -->
                            <div id="clinicalProfileDisplayCard" class="{{ $hasClinicalData ? '' : 'd-none' }}">
                                <div class="row g-3 align-items-center bg-light p-3 rounded-3 border">
                                    <div class="col-md-5">
                                        <span class="small text-muted d-block mb-1"><i class="fas fa-weight-hanging text-primary me-1"></i> وزن الدخول (الولادة):</span>
                                        <div class="d-flex align-items-center gap-2">
                                            <h4 class="mb-0 fw-bold text-dark">
                                                {{ $reservation->birth_weight ? number_format($reservation->birth_weight) . ' جرام' : 'غير مسجل' }}
                                            </h4>
                                            @if($reservation->current_weight && $reservation->current_weight != $reservation->birth_weight)
                                                <span class="badge bg-light text-muted border small">الوزن الحالي: {{ number_format($reservation->current_weight) }} جم</span>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-5">
                                        <span class="small text-muted d-block mb-1"><i class="fas fa-baby text-info me-1"></i> عمر الحمل المعتمد:</span>
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <h4 class="mb-0 fw-bold text-primary">
                                                {{ $reservation->gestational_age ?: 'غير مسجل' }}
                                            </h4>
                                            @if($reservation->gestational_weeks)
                                                <span class="badge bg-primary text-white">
                                                    {{ $reservation->gestational_weeks >= 37 ? 'كامل النمو' : ($reservation->gestational_weeks >= 34 ? 'خداجة متأخرة' : ($reservation->gestational_weeks >= 32 ? 'خداجة متوسطة' : 'خداجة مبكرة')) }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-2 text-md-end">
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success px-2 py-1 small">
                                            <i class="fas fa-lock me-1"></i> مقفلة للحماية
                                        </span>
                                    </div>
                                </div>

                                @php
                                    $stripConvertPayload = [
                                        'id' => $reservation->id,
                                        'baby_title' => $reservation->baby_title,
                                        'insurance_type' => $reservation->insurance_type,
                                        'policy_category' => $reservation->policy_category ?: 'E',
                                        'insurance_card_no' => $reservation->insurance_card_no,
                                        'moi_insurance_card_no' => $reservation->insurance_card_no,
                                        'encounter_number' => $reservation->encounter_number,
                                        'moi_copay_percentage' => $reservation->moi_copay_percentage ?? 0,
                                        'custom_copay_percentage' => $reservation->custom_copay_percentage,
                                        'is_insured' => $reservation->is_insured,
                                    ];
                                    $canConvertNicuInsurance = auth()->check() && (auth()->user()->hasAnyRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->can('convert nicu insurance'));
                                @endphp
                                @if($reservation->is_insured)
                                    <div class="mt-2 p-2 bg-info bg-opacity-10 rounded border border-info small text-info-emphasis d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="fas {{ $reservation->insurance_type === 'moi' ? 'fa-id-badge text-info' : 'fa-shield-alt text-primary' }} fa-lg"></i>
                                            <div>
                                                @if($reservation->insurance_type === 'moi')
                                                    <strong>{{ __('تغطية ضمان قوى الأمن الداخلي (الداخلية):') }}</strong>
                                                    <span>{{ __('نسبة تحمل المريض') }} ({{ (int)($reservation->moi_copay_percentage ?? 0) }}%) - {{ $reservation->insurance_card_no ? __('هوية رقم: ') . $reservation->insurance_card_no : __('هوية قيد التوثيق') }}</span>
                                                    <small class="text-muted d-block">{{ __('يتم احتساب الإقامة والأوامر الطبية حسب تسعيرة الداخلية ونسبة التحمل المعتمدة.') }}</small>
                                                @else
                                                    <strong>{{ __('تغطية الضمان الصحي:') }}</strong>
                                                    <span>{{ __('الفئة') }} ({{ $reservation->policy_category ?: 'E' }}) - {{ $reservation->insurance_card_no ? __('بطاقة رقم: ') . $reservation->insurance_card_no : __('بطاقة قيد التوثيق') }}</span>
                                                    <small class="text-muted d-block">{{ $reservation->gestational_weeks ? __('مربوط آلياً بمصفوفة الضمان لعمر: ') . $reservation->gestational_weeks . __(' أسبوعاً') : __('يرجى توثيق عمر الحمل لتفعيل شرائح التحمل') }}</small>
                                                @endif
                                            </div>
                                        </div>
                                        @if($canConvertNicuInsurance && !$isDischarged)
                                            <button type="button" class="btn btn-sm {{ $reservation->insurance_type === 'moi' ? 'btn-outline-info' : 'btn-outline-primary' }} px-3 shadow-xs"
                                                    onclick="openConvertInsuranceModal({{ json_encode($stripConvertPayload) }})">
                                                <i class="fas fa-edit me-1"></i> {{ $reservation->insurance_type === 'moi' ? __('تعديل ضمان الداخلية') : __('تعديل بيانات الضمان') }}
                                            </button>
                                        @endif
                                    </div>
                                @else
                                    <div class="mt-2 p-2 bg-light rounded border small text-muted d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="fas fa-money-bill-wave text-success fa-lg"></i>
                                            <div>
                                                <strong class="text-dark">{{ __('الحالة المالية الحالية:') }}</strong>
                                                <span>{{ __('نقدي كامل (كاش) - الحساب على نفقة الأهل 100%') }}</span>
                                            </div>
                                        </div>
                                        @if($canConvertNicuInsurance && !$isDischarged)
                                            <div class="d-flex gap-2 flex-wrap">
                                                <button type="button" class="btn btn-sm btn-outline-primary px-3 shadow-xs fw-bold"
                                                        onclick="openConvertInsuranceModal({{ json_encode(array_merge($stripConvertPayload, ['target_type' => 'hi'])) }})">
                                                    <i class="fas fa-shield-alt me-1"></i> {{ __('تحويل إلى الضمان الصحي') }}
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-info px-3 shadow-xs fw-bold"
                                                        onclick="openConvertInsuranceModal({{ json_encode(array_merge($stripConvertPayload, ['target_type' => 'moi'])) }})">
                                                    <i class="fas fa-id-badge me-1"></i> {{ __('تحويل إلى ضمان الداخلية') }}
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            <!-- 2. نموذج الإدخال والتعديل (يظهر مباشرة إن لم تكن هناك بيانات، أو عند النقر على تعديل مع التأكيد) -->
                            @if(! $isDischarged)
                                <div id="clinicalProfileEditForm" class="{{ $hasClinicalData ? 'd-none' : '' }} mt-2">
                                    <form action="{{ route('nicu.clinical-profile.update', $reservation) }}" method="POST">
                                        @csrf
                                        <div class="p-3 bg-white rounded-3 border border-warning shadow-xs">
                                            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                                                <h6 class="fw-bold text-warning-emphasis mb-0">
                                                    <i class="fas fa-edit me-1"></i>
                                                    {{ $hasClinicalData ? 'تعديل البيانات السريرية (عمر الحمل ووزن الدخول)' : 'توثيق وتثبيت البيانات السريرية الأولى للطفل' }}
                                                </h6>
                                                @if($hasClinicalData)
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="cancelEditClinicalProfile()">
                                                        <i class="fas fa-times me-1"></i> إلغاء
                                                    </button>
                                                @endif
                                            </div>

                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label for="input_birth_weight" class="form-label small fw-bold">
                                                        <i class="fas fa-weight-hanging text-primary me-1"></i> وزن الدخول (بالجرام):
                                                    </label>
                                                    <input type="number" name="birth_weight" id="input_birth_weight" class="form-control" placeholder="مثال: 1500" value="{{ old('birth_weight', $reservation->birth_weight) }}" min="300" max="10000">
                                                    <small class="text-muted" style="font-size: 11px;">الوزن المعتمد عند لحظة استقبال الرضيع بالحاضنة</small>
                                                </div>

                                                <div class="col-md-6">
                                                    <label for="input_gestational_age" class="form-label small fw-bold">
                                                        <i class="fas fa-baby text-info me-1"></i> عمر الحمل (بالأسابيع):
                                                    </label>
                                                    <select name="gestational_age" id="input_gestational_age" class="form-select">
                                                        <option value="">-- اختر عمر الحمل --</option>
                                                        <option value="أقل من 28 أسبوع" {{ old('gestational_age', $reservation->gestational_age) == 'أقل من 28 أسبوع' ? 'selected' : '' }}>أقل من 28 أسبوعاً (&lt;28 - شديد الخداجة)</option>
                                                        @for($w = 28; $w <= 40; $w++)
                                                            <option value="{{ $w }} أسبوع" {{ old('gestational_age', $reservation->gestational_age) == ($w . ' أسبوع') ? 'selected' : '' }}>
                                                                {{ $w }} أسبوعاً {{ $w >= 37 ? '(كامل النمو)' : ($w >= 34 ? '(خداجة متأخرة)' : ($w >= 32 ? '(خداجة متوسطة)' : '(خداجة مبكرة)')) }}
                                                            </option>
                                                        @endfor
                                                    </select>
                                                    <small class="text-muted" style="font-size: 11px;">محدد أساسي لمعادلة نمو الطفل وشرائح تغطية الضمان الصحي</small>
                                                </div>

                                                <div class="col-12 text-end pt-2">
                                                    @if($hasClinicalData)
                                                        <button type="button" class="btn btn-outline-secondary me-2" onclick="cancelEditClinicalProfile()">إلغاء</button>
                                                    @endif
                                                    <button type="submit" class="btn btn-primary fw-bold shadow-sm px-4">
                                                        <i class="fas fa-save me-1"></i> حفظ وتثبيت البيانات
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </div>

                    @php
                        $currentUser = Auth::user();
                        $canEditAdmissionHistory = $currentUser && (
                            $currentUser->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
                            || $currentUser->can('manage nicu admission history')
                            || $currentUser->hasRole(['nicu_doctor', 'doctor', 'resident'])
                        );
                    @endphp

                    <!-- بطاقة معلومات الدخول والتاريخ المرضي (سبب الدخول، التاريخ المرضي للطفل، التاريخ المرضي للأم) -->
                    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px; border-right: 4px solid #0dcaf0 !important;">
                        <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-info bg-opacity-10 text-info p-2 rounded-circle fs-6">
                                    <i class="fas fa-notes-medical"></i>
                                </span>
                                <div>
                                    <h5 class="mb-0 fw-bold text-dark">معلومات الدخول والتاريخ المرضي</h5>
                                    <small class="text-muted">توثيق سبب دخول الحاضنة، التاريخ المرضي للطفل، والتاريخ المرضي للأم</small>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                @if($reservation->admission_info_updated_at)
                                    <span class="badge bg-light text-dark border px-2.5 py-1.5 small">
                                        <i class="fas fa-user-md text-info me-1"></i>
                                        آخر تحديث: {{ $reservation->admissionInfoUpdatedBy?->name ?? 'طبيب' }} ({{ $reservation->admission_info_updated_at->format('Y-m-d H:i') }})
                                    </span>
                                @endif
                                @if($isDischarged)
                                    <span class="badge bg-secondary px-2.5 py-1.5">
                                        <i class="fas fa-lock me-1"></i> للقراءة فقط
                                    </span>
                                @elseif(! $canEditAdmissionHistory)
                                    <span class="badge bg-light text-muted border px-2.5 py-1.5">
                                        <i class="fas fa-eye me-1"></i> عرض فقط (صلاحية الطبيب)
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div class="card-body pt-0 pb-3">
                            <!-- شريط ملخص معلومات الدخول الأساسية -->
                            <div class="row g-2 mb-3 p-2.5 bg-light rounded-3 border small">
                                <div class="col-md-3 col-6">
                                    <span class="text-muted d-block">تاريخ ووقت الدخول:</span>
                                    <strong class="text-dark font-monospace">
                                        {{ $reservation->admission_date ? $reservation->admission_date->format('Y-m-d') : '—' }}
                                        {{ $reservation->admission_time ? \Carbon\Carbon::parse($reservation->admission_time)->format('H:i') : '' }}
                                    </strong>
                                </div>
                                <div class="col-md-3 col-6">
                                    <span class="text-muted d-block">مصدر الدخول:</span>
                                    <strong class="text-dark">{{ $reservation->admission_source_name }}</strong>
                                </div>
                                <div class="col-md-3 col-6">
                                    <span class="text-muted d-block">الطبيب المشرف:</span>
                                    <strong class="text-primary">{{ $reservation->doctor?->user?->name ?? 'غير محدد' }}</strong>
                                </div>
                                <div class="col-md-3 col-6">
                                    <span class="text-muted d-block">ملاحظات الاستعلامات عند الدخول:</span>
                                    <strong class="text-dark">{{ $reservation->admission_notes ?: '—' }}</strong>
                                </div>
                            </div>

                            @if(! $isDischarged && $canEditAdmissionHistory)
                                <form action="{{ route('nicu.admission-history.update', $reservation) }}" method="POST">
                                    @csrf
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label for="input_admission_reason" class="form-label small fw-bold text-dark">
                                                <i class="fas fa-stethoscope text-danger me-1"></i> سبب الدخول للحاضنة:
                                            </label>
                                            <textarea name="admission_reason" id="input_admission_reason" rows="3" class="form-control" style="resize: vertical;" placeholder="اكتب سبب دخول الطفل للحاضنة والحالة السريرية عند الاستقبال...">{{ old('admission_reason', $reservation->admission_reason) }}</textarea>
                                        </div>

                                        <div class="col-md-6">
                                            <label for="input_medical_history" class="form-label small fw-bold text-dark">
                                                <i class="fas fa-file-medical text-primary me-1"></i> التاريخ المرضي للطفل:
                                            </label>
                                            <textarea name="medical_history" id="input_medical_history" rows="4" class="form-control" style="resize: vertical;" placeholder="اكتب التاريخ المرضي للطفل، تفاصيل الولادة والإنعاش، أو أي حالات وعلاجات سابقة...">{{ old('medical_history', $reservation->medical_history) }}</textarea>
                                        </div>

                                        <div class="col-md-6">
                                            <label for="input_maternal_history" class="form-label small fw-bold text-dark">
                                                <i class="fas fa-female text-info me-1"></i> التاريخ المرضي للأم:
                                            </label>
                                            <textarea name="maternal_history" id="input_maternal_history" rows="4" class="form-control" style="resize: vertical;" placeholder="اكتب التاريخ المرضي للأم، أمراض الحمل، طريقة الولادة، فصيلة الدم، أو أي مضاعفات...">{{ old('maternal_history', $reservation->maternal_history) }}</textarea>
                                        </div>

                                        <div class="col-12 d-flex justify-content-end pt-1">
                                            <button type="submit" class="btn btn-info text-white fw-bold shadow-sm px-4">
                                                <i class="fas fa-save me-1"></i> حفظ معلومات الدخول والتاريخ المرضي
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            @else
                                <div class="row g-3">
                                    <div class="col-12">
                                        <div class="p-3 bg-light rounded-3 border">
                                            <span class="small fw-bold text-muted d-block mb-1">
                                                <i class="fas fa-stethoscope text-danger me-1"></i> سبب الدخول للحاضنة:
                                            </span>
                                            <div class="text-dark" style="white-space: pre-line;">{{ $reservation->admission_reason ?: 'لم يتم التدوين بعد.' }}</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="p-3 bg-light rounded-3 border h-100">
                                            <span class="small fw-bold text-muted d-block mb-1">
                                                <i class="fas fa-file-medical text-primary me-1"></i> التاريخ المرضي للطفل:
                                            </span>
                                            <div class="text-dark" style="white-space: pre-line;">{{ $reservation->medical_history ?: 'لم يتم التدوين بعد.' }}</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="p-3 bg-light rounded-3 border h-100">
                                            <span class="small fw-bold text-muted d-block mb-1">
                                                <i class="fas fa-female text-info me-1"></i> التاريخ المرضي للأم:
                                            </span>
                                            <div class="text-dark" style="white-space: pre-line;">{{ $reservation->maternal_history ?: 'لم يتم التدوين بعد.' }}</div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="row g-4">
                        <div class="col-lg-5">
                            <div class="card border-0 bg-light p-4 rounded-3 h-100">
                                <h5 class="fw-bold text-dark mb-3">
                                    <i class="fas fa-shield-alt text-primary me-2"></i>
                                    الباقة السريرية الحالية
                                </h5>
                                <div class="p-3 bg-white rounded shadow-sm border mb-3">
                                    <span class="small text-muted d-block mb-1">نوع الرعاية المسجل:</span>
                                    <h4 class="fw-bold text-primary mb-1">
                                        {{ $reservation->nicuService?->name ?? 'حاضنة رعاية الخدج' }}
                                    </h4>
                                    <p class="small text-muted mb-2">{{ $reservation->nicuService?->description }}</p>
                                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                        <span class="text-muted small">الأجرة اليومية:</span>
                                        <strong class="fs-5 text-success">{{ number_format($reservation->nicuService?->daily_fee ?? $reservation->incubator->daily_fee) }} د.ع/يوم</strong>
                                    </div>
                                </div>

                                <!-- فورم تبديل وتعديل الخدمة السريرية -->
                                @if($reservation->status === 'admitted')
                                    @php
                                        $activeLog = $reservation->serviceLogs->whereNull('end_time')->first();
                                    @endphp
                                    <div class="p-3 bg-white rounded shadow-sm border">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <h6 class="fw-bold text-dark mb-0">
                                                <i class="fas fa-sync-alt text-warning me-1"></i>
                                                تبديل / تعديل الباقة السريرية
                                            </h6>
                                            @if($activeLog)
                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editServiceLogModal{{ $activeLog->id }}">
                                                    <i class="fas fa-edit me-1"></i> تعديل الباقة الحالية
                                                </button>
                                            @endif
                                        </div>
                                        <p class="small text-muted mb-2">
                                            يمكن تعديل الباقة السريرية (مثلاً: التحويل من فنتليتر إلى CPAP أو أكسجين). التبديل في نفس اليوم الفندقي يُعدّل الباقة الحالية مباشرة دون مضاعفة اليوم الفندقي.
                                        </p>

                                        <form action="{{ route('nicu.switch-service', $reservation) }}" method="POST">
                                            @csrf
                                            <div class="mb-3">
                                                <label class="form-label small fw-bold">اختر الباقة الجديدة:</label>
                                                <select name="nicu_service_id" class="form-select" required>
                                                    @foreach($nicuServices as $service)
                                                        <option value="{{ $service->id }}" {{ $reservation->nicu_service_id == $service->id ? 'selected' : '' }}>
                                                            {{ $service->name }} ({{ number_format($service->daily_fee) }} د.ع)
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label small fw-bold">سبب التحويل / الملاحظات الطبية:</label>
                                                <input type="text" name="reason" class="form-control" placeholder="مثال: تحسن التنفس وفصل الأنبوب الرغامي أو تصحيح الباقة" required>
                                            </div>
                                            <button type="submit" class="btn btn-warning w-100 fw-bold shadow-sm">
                                                <i class="fas fa-check me-1"></i> حفظ وتفعيل الباقة
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- جدول سجل تبديل الخدمات -->
                        <div class="col-lg-7">
                            <h5 class="fw-bold text-dark mb-3">
                                <i class="fas fa-history text-secondary me-2"></i>
                                السجل الزمني للخدمات والباقات (Timeline)
                            </h5>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle border text-center">
                                    <thead class="table-light small">
                                        <tr>
                                            <th class="text-start">الخدمة السريرية</th>
                                            <th>الأجرة اليومية</th>
                                            <th>الأيام</th>
                                            <th>المجموع</th>
                                            <th>الفترة</th>
                                            <th>السبب</th>
                                            <th>المغير</th>
                                            <th>إجراءات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($reservation->serviceLogs as $log)
                                            @php
                                                $isActive = is_null($log->end_time);
                                                $days = (int)$log->days_count;
                                                $cost = (float)($log->total_cost ?? ($days * $log->daily_fee));
                                            @endphp
                                            <tr>
                                                <td class="text-start fw-bold text-primary">
                                                    {{ $log->nicuService?->name }}
                                                    @if($isActive)
                                                        <span class="badge bg-success ms-1" style="font-size: 10px;">نشطة حالياً</span>
                                                    @endif
                                                </td>
                                                <td class="text-dark fw-bold">{{ number_format($log->daily_fee) }} د.ع</td>
                                                <td>
                                                    @if($days > 0)
                                                        <span class="badge bg-info text-white">{{ $days }} يوم</span>
                                                    @else
                                                        <span class="badge bg-secondary" title="دُمج مع باقة نفس اليوم">0 (مدمج)</span>
                                                    @endif
                                                </td>
                                                <td class="text-success fw-bold">
                                                    {{ number_format($cost) }} د.ع
                                                </td>
                                                <td class="small text-muted">
                                                    <div>من: {{ $log->start_time?->format('Y-m-d H:i') }}</div>
                                                    <div>إلى: {{ $log->end_time ? $log->end_time->format('Y-m-d H:i') : 'مستمر' }}</div>
                                                </td>
                                                <td class="small text-start">{{ $log->reason_for_switch ?? 'دخول أولي' }}</td>
                                                <td class="small text-muted">{{ optional($log->switchedByUser)->name ?? 'النظام' }}</td>
                                                <td>
                                                    <div class="d-flex justify-content-center gap-1">
                                                        @if($isActive && ! $isDischarged)
                                                            <!-- زر تعديل الباقة النشطة -->
                                                            <button type="button" class="btn btn-sm btn-outline-primary" title="تعديل الباقة الحالية" data-bs-toggle="modal" data-bs-target="#editServiceLogModal{{ $log->id }}">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                        @endif

                                                        @if($reservation->serviceLogs->count() > 1 && $isActive && ! $isDischarged)
                                                            <!-- زر تراجع وحذف التبديل -->
                                                            <form action="{{ route('nicu.service-logs.destroy', [$reservation, $log]) }}" method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من حذف هذا التبديل والتراجع عنه للباقة السابقة؟');">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="حذف وتراجع عن التبديل">
                                                                    <i class="fas fa-trash-alt"></i>
                                                                </button>
                                                            </form>
                                                        @endif
                                                    </div>

                                                    <!-- Modal تعديل السجل المفتوح -->
                                                    @if($isActive && ! $isDischarged)
                                                        <div class="modal fade text-start" id="editServiceLogModal{{ $log->id }}" tabindex="-1" aria-hidden="true">
                                                            <div class="modal-dialog modal-dialog-centered">
                                                                <div class="modal-content border-0 shadow">
                                                                    <div class="modal-header bg-primary text-white">
                                                                        <h5 class="modal-title fw-bold">
                                                                            <i class="fas fa-edit me-2"></i> تعديل باقة الخدمة السريرية
                                                                        </h5>
                                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                                    </div>
                                                                    <form action="{{ route('nicu.service-logs.update', [$reservation, $log]) }}" method="POST">
                                                                        @csrf
                                                                        @method('PUT')
                                                                        <div class="modal-body p-4">
                                                                            <div class="mb-3">
                                                                                <label class="form-label small fw-bold">اختر باقة الخدمة:</label>
                                                                                <select name="nicu_service_id" class="form-select" required>
                                                                                    @foreach($nicuServices as $service)
                                                                                        <option value="{{ $service->id }}" {{ $log->nicu_service_id == $service->id ? 'selected' : '' }}>
                                                                                            {{ $service->name }} ({{ number_format($service->daily_fee) }} د.ع)
                                                                                        </option>
                                                                                    @endforeach
                                                                                </select>
                                                                            </div>
                                                                            <div class="mb-3">
                                                                                <label class="form-label small fw-bold">سبب التعديل / الملاحظات:</label>
                                                                                <input type="text" name="reason" class="form-control" value="{{ $log->reason_for_switch }}" required>
                                                                            </div>
                                                                        </div>
                                                                        <div class="modal-footer bg-light">
                                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                                                                            <button type="submit" class="btn btn-primary fw-bold">
                                                                                <i class="fas fa-save me-1"></i> حفظ التعديل
                                                                            </button>
                                                                        </div>
                                                                    </form>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="text-center py-4 text-muted">
                                                    لا توجد سجلات تبديل بعد، الخدمة الحالية هي الخدمة الأساسية منذ الدخول.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- تبويب 2: محطة التمريض (العلامات والوزن والرضاعة) -->
                <div class="tab-pane fade {{ $currentActiveTab === 'vitalsPane' ? 'show active' : '' }}" id="vitalsPane">
                    <div class="row g-4">
                        @if(! $isDischarged)
                        <!-- نموذج إضافة قراءة جديدة -->
                        <div class="col-lg-4">
                            <div class="card border-0 bg-light p-3 rounded-3">
                                <h6 class="fw-bold text-dark mb-3">
                                    <i class="fas fa-plus-circle text-danger me-1"></i>
                                    تسجيل قراءة سريرية وتمريضية
                                </h6>
                                <form action="{{ route('nicu.vitals.store', $reservation) }}" method="POST">
                                    @csrf
                                    <div class="row g-2 mb-2">
                                        <div class="col-6">
                                            <label class="form-label small">حرارة الطفل (°C):</label>
                                            <input type="number" step="0.1" name="temperature" class="form-control form-control-sm" placeholder="37.0">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small">حرارة الحاضنة (°C):</label>
                                            <input type="number" step="0.1" name="incubator_temperature" class="form-control form-control-sm" placeholder="34.5">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small">نبض القلب HR (bpm):</label>
                                            <input type="number" name="heart_rate" class="form-control form-control-sm" placeholder="140">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small">التنفس RR (cpm):</label>
                                            <input type="number" name="respiratory_rate" class="form-control form-control-sm" placeholder="45">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small">الأكسجين SpO2 (%):</label>
                                            <input type="number" name="spo2" class="form-control form-control-sm" placeholder="96">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small">ضغط الدم BP:</label>
                                            <input type="text" name="blood_pressure" class="form-control form-control-sm" placeholder="70/45">
                                        </div>
                                    </div>

                                    <hr class="my-2">
                                    <h6 class="fw-bold text-dark small mb-2"><i class="fas fa-weight me-1 text-success"></i> الوزن والتغذية:</h6>
                                    
                                    <div class="mb-2">
                                        <label class="form-label small fw-bold text-success">الوزن الحالي (جرام):</label>
                                        <input type="number" name="weight" class="form-control form-control-sm" value="{{ $reservation->current_weight }}" placeholder="مثال: 1450">
                                    </div>

                                    @php
                                        $activeFeedingSched = $reservation->activeFeedingSchedule();
                                        $defaultFeedingAmount = null;
                                        if ($activeFeedingSched && preg_match('/(\d+(\.\d+)?)/', $activeFeedingSched->dose_or_amount ?? '', $fMatches)) {
                                            $defaultFeedingAmount = $fMatches[1];
                                        }
                                    @endphp
                                    @if($activeFeedingSched)
                                        <div class="alert alert-warning py-1.5 px-2 mb-2 small d-flex justify-content-between align-items-center border-0 bg-warning bg-opacity-10 text-dark">
                                            <div>
                                                <i class="fas fa-baby-bottle text-warning me-1"></i>
                                                <strong>الخطة المعتمدة:</strong> {{ $activeFeedingSched->title }} ({{ $activeFeedingSched->dose_or_amount }})
                                            </div>
                                            <span class="badge {{ $activeFeedingSched->is_due ? 'bg-danger text-white' : 'bg-secondary' }}">
                                                {{ $activeFeedingSched->due_human }}
                                            </span>
                                        </div>
                                    @endif

                                    <div class="row g-2 mb-2">
                                        <div class="col-6">
                                            <label class="form-label small">نوع الرضاعة:</label>
                                            <input type="text" name="feeding_type" class="form-control form-control-sm" list="quickVitalsFeedingTypes" value="{{ $activeFeedingSched ? $activeFeedingSched->title : 'حليب أم (EBM)' }}">
                                            <datalist id="quickVitalsFeedingTypes">
                                                @if(isset($milkTypes) && $milkTypes->isNotEmpty())
                                                    @foreach($milkTypes as $mType)
                                                        <option value="{{ $mType->name }}">{{ $mType->category ? "({$mType->category})" : '' }}</option>
                                                    @endforeach
                                                @else
                                                    <option value="حليب أم (EBM)">
                                                    <option value="حليب خدج صناعي">
                                                    <option value="تغذية وريدية TPN">
                                                    <option value="صيام NPO">
                                                @endif
                                            </datalist>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small">كمية الرضعة (مل/CC):</label>
                                            <input type="number" step="0.5" name="feeding_amount_ml" class="form-control form-control-sm" value="{{ $defaultFeedingAmount }}" placeholder="15">
                                        </div>
                                    </div>

                                    <div class="mb-2">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <label class="form-label small fw-bold text-dark mb-0">
                                                <i class="fas fa-notes-medical text-primary me-1"></i>
                                                ملاحظات الطبيب والتمريض السريرية:
                                            </label>
                                            <span class="text-muted" style="font-size: 10.5px;">مساحة واسعة للتدوين (حتى 5000 حرف)</span>
                                        </div>
                                        <textarea name="clinical_notes" rows="5" class="form-control form-control-sm" style="min-height: 115px; resize: vertical;" placeholder="اكتب ملاحظاتك السريرية، تقييم الطبيب، تحمل الرضاعة، لون الجلد، استجابة العلاج، أو أي توجيهات متابعة..."></textarea>
                                    </div>

                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" name="pin_as_doctor_note" value="1" id="vitalsPinDoctorNote">
                                        <label class="form-check-label small fw-semibold text-dark" for="vitalsPinDoctorNote">
                                            <i class="fas fa-thumbtack text-warning me-1"></i> تثبيت الملاحظة في رأس ملف الطفل أيضاً
                                        </label>
                                    </div>

                                    <div class="d-grid gap-2">
                                        <button type="submit" name="save_mode" value="full" class="btn btn-sm btn-danger w-100 fw-bold shadow-sm">
                                            <i class="fas fa-save me-1"></i> حفظ وتوثيق القراءة الكاملة
                                        </button>
                                        <button type="submit" name="save_mode" value="note_only" class="btn btn-sm btn-outline-primary w-100 fw-bold">
                                            <i class="fas fa-comment-medical me-1"></i> حفظ الملاحظة السريرية فقط
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        @else
                            <div class="col-12 mb-2">
                                <div class="alert alert-secondary py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                                    <i class="fas fa-lock text-secondary"></i>
                                    <span><strong>سجل العلامات الحيوية مقفل:</strong> تم تسجيل خروج الطفل وأرشفة إضبارته الطبية. سجل القراءات والمخططات السريرية السابقة متاح للمطالعة والتدقيق فقط.</span>
                                </div>
                            </div>
                        @endif

                        <!-- جدول السجلات السريرية والتمريضية -->
                        <div class="{{ $isDischarged ? 'col-12' : 'col-lg-8' }}">
                            <h6 class="fw-bold text-dark mb-3">
                                <i class="fas fa-table me-1 text-primary"></i>
                                سجل العلامات الحيوية والوزن والرضاعة
                            </h6>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle text-center small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>الوقت</th>
                                            <th>حرارة الطفل</th>
                                            <th>الحاضنة</th>
                                            <th>النبض HR</th>
                                            <th>التنفس RR</th>
                                            <th>SpO2</th>
                                            <th>الوزن (جم)</th>
                                            <th>الرضاعة</th>
                                            <th>الممرض</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($reservation->vitals as $v)
                                            @php
                                                $vitalNote = trim((string) ($v->clinical_notes ?: $v->feeding_notes));
                                                $isNoteOnlyRow = is_null($v->temperature) && is_null($v->incubator_temperature) && is_null($v->heart_rate) && is_null($v->respiratory_rate) && is_null($v->spo2) && is_null($v->weight) && is_null($v->feeding_amount_ml);
                                            @endphp
                                            <tr class="{{ $isNoteOnlyRow ? 'table-info bg-opacity-25' : '' }}">
                                                <td>{{ $v->recorded_at->format('d/m H:i') }}</td>
                                                @if($isNoteOnlyRow)
                                                    <td colspan="7" class="text-start px-3">
                                                        <span class="badge bg-primary me-1"><i class="fas fa-comment-medical me-1"></i> ملاحظة سريرية</span>
                                                        <span class="text-dark fw-medium" style="white-space: pre-line;">{{ $vitalNote ?: '—' }}</span>
                                                    </td>
                                                @else
                                                    <td class="{{ $v->temperature > 37.5 || $v->temperature < 36.5 ? 'text-danger fw-bold' : '' }}">{{ $v->temperature ?? '—' }}</td>
                                                    <td>{{ $v->incubator_temperature ?? '—' }}</td>
                                                    <td>{{ $v->heart_rate ?? '—' }}</td>
                                                    <td>{{ $v->respiratory_rate ?? '—' }}</td>
                                                    <td class="{{ $v->spo2 < 92 ? 'text-danger fw-bold' : 'text-success' }}">{{ $v->spo2 ? $v->spo2 . '%' : '—' }}</td>
                                                    <td class="fw-bold text-success">{{ $v->weight ? number_format($v->weight) : '—' }}</td>
                                                    <td>{{ $v->feeding_type ? $v->feeding_type . ' (' . ($v->feeding_amount_ml ? $v->feeding_amount_ml . ' مل' : '—') . ')' : '—' }}</td>
                                                @endif
                                                <td class="text-muted">{{ optional($v->nurse)->name ?? 'كادر الخدج' }}</td>
                                            </tr>
                                            @if(! $isNoteOnlyRow && $vitalNote !== '')
                                                <tr class="bg-light">
                                                    <td colspan="9" class="text-start py-1.5 px-3 text-dark small">
                                                        <i class="fas fa-sticky-note text-warning me-1"></i>
                                                        <strong>ملاحظة:</strong>
                                                        <span style="white-space: pre-line;">{{ $vitalNote }}</span>
                                                    </td>
                                                </tr>
                                            @endif
                                        @empty
                                            <tr>
                                                <td colspan="9" class="py-4 text-muted">لم يتم توثيق علامات حيوية بعد.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- فاصل أنيق بين العلامات الحيوية وجدول إعطاء العلاج MAR -->
                    <hr class="my-4 border-2">

                    <!-- قسم سجل إعطاء وتطبيق العلاج التمريضي (MAR) -->
                    <div class="row g-4">
                        @if(! $isDischarged)
                        <!-- نموذج توثيق إعطاء الجرعة -->
                        <div class="col-lg-4">
                            <div class="card border-0 bg-light p-3 rounded-3 shadow-xs">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <h6 class="fw-bold text-dark mb-0">
                                        <i class="fas fa-syringe text-danger me-1"></i>
                                        توثيق إعطاء جرعة علاجية (MAR)
                                    </h6>
                                    <span class="badge bg-danger text-white small">تمريض الحاضنة</span>
                                </div>
                                <div class="alert alert-info py-2 px-3 small mb-3 border-0 bg-info bg-opacity-10 text-info-emphasis" style="font-size: 11px;">
                                    <i class="fas fa-info-circle me-1"></i>
                                    <strong>توثيق سريري مباشر:</strong> يُسجل هذا النموذج وقت وطريقة إعطاء الجرعة للطفل بالحاضنة ولا يرتبط بطلب المخزون أو الصيدلية.
                                </div>

                                @php $activeMedSchedules = $reservation->activeMedicationSchedules(); @endphp
                                @if($activeMedSchedules->count() > 0)
                                    <div class="card border-0 bg-white p-2.5 rounded-3 mb-3 border border-warning-subtle shadow-xs">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <span class="fw-bold small text-dark"><i class="fas fa-bell text-warning me-1"></i> أدوية مجدولة مستحقة / نشطة:</span>
                                            <span class="badge bg-warning text-dark">{{ $activeMedSchedules->count() }} مجدول</span>
                                        </div>
                                        <div class="d-flex flex-column gap-2">
                                            @foreach($activeMedSchedules as $aMed)
                                                <div class="d-flex justify-content-between align-items-center bg-light p-2 rounded border small">
                                                    <div>
                                                        <strong class="text-dark">{{ $aMed->title }}</strong>
                                                        <span class="badge {{ $aMed->therapy_day_badge_class }} ms-1 font-monospace" style="font-size: 10px;">
                                                            {{ $aMed->therapy_day_label }}
                                                        </span>
                                                        <small class="text-muted d-block">{{ $aMed->dose_or_amount ?: 'جرعة موصوفة' }} • {{ $aMed->route ?: 'وريدي' }} (كل {{ $aMed->interval_hours }} س)</small>
                                                    </div>
                                                    <div class="d-flex align-items-center gap-1">
                                                        <span class="badge {{ $aMed->is_overdue ? 'bg-danger' : ($aMed->is_due ? 'bg-warning text-dark' : 'bg-light text-dark border') }} font-monospace" style="font-size: 10px;">
                                                            {{ $aMed->due_human }}
                                                        </span>
                                                        <form action="{{ route('nicu.care-schedules.administer-quick', $aMed) }}" method="POST" class="d-inline">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm btn-success fw-bold py-0.5 px-2" style="font-size: 11px;" title="توثيق الإعطاء الآن وتحديث الموعد القادم">
                                                                <i class="fas fa-check me-1"></i> إعطاء
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                <form action="{{ route('nicu.medications-admin.store', $reservation) }}" method="POST">
                                    @csrf
                                    <div class="mb-2">
                                        <label class="form-label small fw-bold">اسم الدواء أو المادة المعطاة:</label>
                                        <input type="text" name="medication_name" list="prescribedMedsDatalist" class="form-control form-control-sm" placeholder="اكتب اسم العلاج أو اختر من الوصفة..." required>
                                        <datalist id="prescribedMedsDatalist">
                                            @foreach($reservation->medicalOrders->where('order_type', 'medication') as $pMed)
                                                <option value="{{ $pMed->item_name }}"></option>
                                            @endforeach
                                        </datalist>
                                        <small class="text-muted" style="font-size: 10.5px;">اختر من قائمة أدوية الطفل الموصوفة أو اكتب أي محلول/علاج حر.</small>
                                    </div>

                                    <div class="row g-2 mb-2">
                                        <div class="col-6">
                                            <label class="form-label small fw-bold">الجرعة المعطاة:</label>
                                            <input type="text" name="dose" class="form-control form-control-sm" placeholder="مثال: 50 mg أو 1 ml" required>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small fw-bold">طريقة الإعطاء (Route):</label>
                                            <select name="route" class="form-select form-select-sm" required>
                                                <option value="iv">حقن وريدي (IV)</option>
                                                <option value="infusion">تسريب وريدي مستمر (IV Infusion)</option>
                                                <option value="oral">فموي / أنبوب تغذية (Oral / NG)</option>
                                                <option value="im">حقن عضلي (IM)</option>
                                                <option value="nebulizer">استنشاق / رذاذ (Nebulizer)</option>
                                                <option value="drops">قطرات (Drops)</option>
                                                <option value="sc">تحت الجلد (SC)</option>
                                                <option value="pr">شرجي (PR)</option>
                                                <option value="topical">موضعي / دهان (Topical)</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="mb-2">
                                        <label class="form-label small fw-bold">وقت وتاريخ الإعطاء:</label>
                                        <input type="datetime-local" name="given_at" class="form-control form-control-sm" value="{{ now()->format('Y-m-d\TH:i') }}">
                                        <small class="text-muted" style="font-size: 10.5px;">محدد تلقائياً على اللحظة الحالية.</small>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small">ملاحظات التمريض واستجابة الطفل:</label>
                                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="مثال: تم إعطاؤه ببطء، استجابة جيدة، سلامة الكانيولا...">
                                    </div>

                                    <button type="submit" class="btn btn-sm btn-danger w-100 fw-bold shadow-sm">
                                        <i class="fas fa-check-circle me-1"></i> توثيق إعطاء الجرعة
                                    </button>
                                </form>
                            </div>
                        </div>

                        @else
                            <div class="col-12 mb-2">
                                <div class="alert alert-secondary py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                                    <i class="fas fa-lock text-secondary"></i>
                                    <span><strong>سجل إعطاء الأدوية (MAR) مقفل:</strong> تم تسجيل خروج الطفل وأرشفة إضبارته الطبية. سجل الجرعات المطبقة سابقاً متاح للمطالعة والتدقيق فقط.</span>
                                </div>
                            </div>
                        @endif

                        <!-- جدول سجل إعطاء الأدوية MAR -->
                        <div class="{{ $isDischarged ? 'col-12' : 'col-lg-8' }}">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h6 class="fw-bold text-dark mb-0">
                                    <i class="fas fa-history text-danger me-1"></i>
                                    سجل إعطاء وتطبيق الأدوية التمريضي (MAR Timeline)
                                </h6>
                                <span class="badge bg-light text-dark border">
                                    إجمالي الجرعات المنفذة: {{ $reservation->medicationAdministrations->count() }}
                                </span>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-hover align-middle border text-center small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>وقت الإعطاء</th>
                                            <th class="text-start">العلاج الممنوح</th>
                                            <th>الجرعة</th>
                                            <th>مسار الإعطاء</th>
                                            <th>ملاحظات التمريض</th>
                                            <th>الممرض المنفذ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($reservation->medicationAdministrations->sortByDesc('given_at') as $adm)
                                            <tr>
                                                <td class="fw-bold text-dark">
                                                    {{ $adm->given_at ? $adm->given_at->format('Y-m-d H:i') : '—' }}
                                                </td>
                                                <td class="text-start fw-bold text-primary">
                                                    <i class="fas fa-capsules me-1 text-muted"></i>
                                                    {{ $adm->medication_name }}
                                                </td>
                                                <td class="fw-bold text-dark">{{ $adm->dose }}</td>
                                                <td>
                                                    <span class="badge bg-{{ $adm->route_badge_color }}">
                                                        {{ $adm->route_name }}
                                                    </span>
                                                </td>
                                                <td class="text-start small text-muted">
                                                    {{ $adm->notes ?? '—' }}
                                                </td>
                                                <td>
                                                    <span class="badge bg-light text-secondary border">
                                                        <i class="fas fa-user-nurse me-1 text-danger"></i>
                                                        {{ optional($adm->nurse)->name ?? 'ممرض الحاضنة' }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="6" class="py-4 text-muted">
                                                    <i class="fas fa-clipboard-list fa-2x mb-2 d-block opacity-25"></i>
                                                    لم يتم توثيق أي جرعة علاجية معطاة للطفل بعد.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- تبويب مستقل: معدلات النمو ومنحنى الوزن (Growth & Weight Curve) -->
                <div class="tab-pane fade {{ $currentActiveTab === 'growthPane' ? 'show active' : '' }}" id="growthPane">
                    @php
                        $weightVitals = $reservation->vitals->whereNotNull('weight')->sortBy('recorded_at');
                        $initialWeight = ($reservation->birth_weight && is_numeric($reservation->birth_weight)) 
                            ? (float)$reservation->birth_weight 
                            : ($weightVitals->first()?->weight ?? null);
                        $latestWeight = $weightVitals->last()?->weight ?? $reservation->current_weight ?? $initialWeight;
                        $netWeightGain = ($latestWeight && $initialWeight) ? ($latestWeight - $initialWeight) : 0;
                        $netWeightPct = ($initialWeight && $initialWeight > 0) ? round(($netWeightGain / $initialWeight) * 100, 1) : 0;
                        $daysInNicu = max($stayDetails['calculated_days'] ?? ($stayDetails['days_count'] ?? ($reservation->days_count ?? 1)), 1);
                        $dailyGrowthRate = ($latestWeight && $initialWeight && $daysInNicu > 0) ? round($netWeightGain / $daysInNicu, 1) : 0;
                    @endphp

                    <!-- بطاقات المؤشرات الحيوية للنمو والوزن (Growth KPIs) -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-2 col-sm-6 col-12">
                            <div class="card border-0 bg-light p-3 rounded-3 h-100 shadow-xs border-start border-4 border-secondary">
                                <span class="text-muted small d-block mb-1"><i class="fas fa-baby me-1"></i> وزن الولادة / الدخول</span>
                                <h4 class="fw-bold text-dark mb-0 font-monospace">
                                    {{ $initialWeight ? number_format($initialWeight) : '—' }}
                                    <small class="fs-6 fw-normal text-muted">جم</small>
                                </h4>
                                <small class="text-muted" style="font-size: 10px;">خط الأساس (Baseline)</small>
                            </div>
                        </div>
                        <div class="col-md-2 col-sm-6 col-12">
                            <div class="card border-0 bg-light p-3 rounded-3 h-100 shadow-xs border-start border-4 border-success">
                                <span class="text-muted small d-block mb-1"><i class="fas fa-weight-scale me-1 text-success"></i> الوزن الحالي</span>
                                <h4 class="fw-bold text-success mb-0 font-monospace">
                                    {{ $latestWeight ? number_format($latestWeight) : '—' }}
                                    <small class="fs-6 fw-normal text-muted">جم</small>
                                </h4>
                                <small class="text-muted" style="font-size: 10px;">آخر قراءة موثقة</small>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 col-12">
                            <div class="card border-0 bg-light p-3 rounded-3 h-100 shadow-xs border-start border-4 {{ $netWeightGain >= 0 ? 'border-success' : 'border-danger' }}">
                                <span class="text-muted small d-block mb-1"><i class="fas fa-chart-line me-1 {{ $netWeightGain >= 0 ? 'text-success' : 'text-danger' }}"></i> صافي التغير التراكمي</span>
                                <h4 class="fw-bold {{ $netWeightGain >= 0 ? 'text-success' : 'text-danger' }} mb-0 font-monospace">
                                    {{ $netWeightGain >= 0 ? '+' : '' }}{{ number_format($netWeightGain) }}
                                    <small class="fs-6 fw-normal text-muted">جم</small>
                                    <span class="badge {{ $netWeightGain >= 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} fs-6 ms-1">
                                        {{ $netWeightGain >= 0 ? '+' : '' }}{{ $netWeightPct }}%
                                    </span>
                                </h4>
                                <small class="text-muted" style="font-size: 10px;">مقارنة بوزن البداية</small>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 col-12">
                            <div class="card border-0 bg-light p-3 rounded-3 h-100 shadow-xs border-start border-4 border-info">
                                <span class="text-muted small d-block mb-1"><i class="fas fa-tachometer-alt me-1 text-info"></i> معدل النمو اليومي</span>
                                <h4 class="fw-bold text-info mb-0 font-monospace">
                                    {{ $dailyGrowthRate >= 0 ? '+' : '' }}{{ $dailyGrowthRate }}
                                    <small class="fs-6 fw-normal text-muted">جم/يوم</small>
                                </h4>
                                <small class="text-muted" style="font-size: 10px;">المعدل الطبيعي: 15 - 30 جم/يوم</small>
                            </div>
                        </div>
                        <div class="col-md-2 col-sm-6 col-12">
                            <div class="card border-0 bg-light p-3 rounded-3 h-100 shadow-xs border-start border-4 border-primary">
                                <span class="text-muted small d-block mb-1"><i class="fas fa-calendar-day me-1 text-primary"></i> مدة الحضانة</span>
                                <h4 class="fw-bold text-primary mb-0 font-monospace">
                                    {{ $daysInNicu }}
                                    <small class="fs-6 fw-normal text-muted">يوم</small>
                                </h4>
                                <small class="text-muted" style="font-size: 10px;">{{ $weightVitals->count() }} قراءات مسجلة</small>
                            </div>
                        </div>
                    </div>

                    <!-- بطاقة الرسم البياني لمنحنى النمو -->
                    <div class="card border-0 bg-white shadow-xs rounded-3 mb-4">
                        <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-success-subtle text-success p-2 rounded-circle fs-6">
                                    <i class="fas fa-chart-area"></i>
                                </span>
                                <div>
                                    <h6 class="fw-bold text-dark mb-0">المخطط البياني لتتبع وزن ونمو الطفل الخديج (Weight & Growth Curve)</h6>
                                    <small class="text-muted">مقارنة القراءات المسجلة مع خط الأساس لوزن الدخول (Baseline)</small>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-light text-dark border">
                                    <i class="fas fa-circle text-success me-1"></i> وزن الطفل
                                </span>
                                <span class="badge bg-light text-muted border">
                                    <i class="fas fa-minus text-warning me-1"></i> خط البداية
                                </span>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <div class="position-relative" style="height: 320px;">
                                <canvas id="nicuWeightGrowthChart"></canvas>
                            </div>
                        </div>
                        <div class="card-footer bg-light border-0 py-2 px-3 small text-muted d-flex align-items-center justify-content-between">
                            <div>
                                <i class="fas fa-info-circle text-primary me-1"></i>
                                <strong>إرشاد سريري:</strong> نزول وزن الخديج حتى 10% خلال الأيام الأولى فسيولوجي طبيعي، ثم يستعيد وزن الولادة ويبدأ بالنمو المتسارع بمعدل 15-20 جم/كجم/يوم.
                            </div>
                            <a href="javascript:void(0);" onclick="document.getElementById('vitals-tab').click();" class="text-decoration-none fw-semibold">
                                <i class="fas fa-plus-circle me-1"></i> تسجيل وزن جديد في محطة التمريض &larr;
                            </a>
                        </div>
                    </div>

                    <!-- جدول تاريخ وسجل قياسات الوزن للطفل -->
                    <div class="card border-0 bg-white shadow-xs rounded-3">
                        <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
                            <h6 class="fw-bold text-dark mb-0">
                                <i class="fas fa-list-ol text-success me-1"></i>
                                سجل القياسات التفصيلي وتدرج الوزن (Weight Progression Log)
                            </h6>
                            <span class="badge bg-light text-success border">{{ $weightVitals->count() }} تسجيلات</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover table-bordered align-middle text-center mb-0 small">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>التاريخ والوقت</th>
                                        <th>الوزن المسجل (جم)</th>
                                        <th>التغير عن القراءة السابقة</th>
                                        <th>التغير التراكمي عن البداية</th>
                                        <th>العلامات الحيوية المرافقة (حرارة / نبض / SpO2)</th>
                                        <th>التغذية والرضاعة</th>
                                        <th>القائم بالتوثيق</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php 
                                        $prevWeight = $initialWeight; 
                                        $rowIdx = 1;
                                    @endphp
                                    @if($initialWeight)
                                        <tr class="table-secondary bg-opacity-25">
                                            <td>—</td>
                                            <td class="fw-semibold">وزن الدخول / الولادة</td>
                                            <td class="fw-bold text-dark font-monospace">{{ number_format($initialWeight) }} جم</td>
                                            <td class="text-muted">— (نقطة الأساس)</td>
                                            <td class="text-muted">—</td>
                                            <td class="text-muted">—</td>
                                            <td class="text-muted">—</td>
                                            <td class="text-muted">ملف الدخول</td>
                                        </tr>
                                    @endif
                                    @forelse($weightVitals as $wv)
                                        @php
                                            $diffFromPrev = $prevWeight ? ($wv->weight - $prevWeight) : 0;
                                            $diffFromInit = $initialWeight ? ($wv->weight - $initialWeight) : 0;
                                            $prevWeight = $wv->weight;
                                        @endphp
                                        <tr>
                                            <td>{{ $rowIdx++ }}</td>
                                            <td>{{ $wv->recorded_at->format('Y-m-d H:i') }}</td>
                                            <td class="fw-bold text-success font-monospace fs-6">{{ number_format($wv->weight) }} جم</td>
                                            <td>
                                                @if($diffFromPrev > 0)
                                                    <span class="badge bg-success-subtle text-success">+{{ number_format($diffFromPrev) }} جم</span>
                                                @elseif($diffFromPrev < 0)
                                                    <span class="badge bg-danger-subtle text-danger">{{ number_format($diffFromPrev) }} جم</span>
                                                @else
                                                    <span class="badge bg-light text-muted border">0 جم</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if($diffFromInit > 0)
                                                    <span class="text-success fw-bold">+{{ number_format($diffFromInit) }} جم</span>
                                                @elseif($diffFromInit < 0)
                                                    <span class="text-danger fw-bold">{{ number_format($diffFromInit) }} جم</span>
                                                @else
                                                    <span class="text-muted">0 جم</span>
                                                @endif
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark border me-1">{{ $wv->temperature ? $wv->temperature . '°C' : '—' }}</span>
                                                <span class="badge bg-light text-dark border me-1">{{ $wv->heart_rate ? $wv->heart_rate . ' bpm' : '—' }}</span>
                                                <span class="badge bg-light {{ $wv->spo2 < 92 ? 'text-danger' : 'text-success' }} border">{{ $wv->spo2 ? $wv->spo2 . '%' : '—' }}</span>
                                            </td>
                                            <td>{{ $wv->feeding_type ?: '—' }} {{ $wv->feeding_amount_ml ? '(' . $wv->feeding_amount_ml . ' مل)' : '' }}</td>
                                            <td class="text-muted">{{ optional($wv->nurse)->name ?? 'ممرض' }}</td>
                                        </tr>
                                    @empty
                                        @if(!$initialWeight)
                                            <tr>
                                                <td colspan="8" class="py-4 text-muted">
                                                    <i class="fas fa-weight-scale fa-2x mb-2 text-secondary opacity-50 d-block"></i>
                                                    لم يتم توثيق أي قراءات وزن للطفل حتى الآن. يمكنك إدخال وزن الطفل عبر تبويب محطة التمريض.
                                                </td>
                                            </tr>
                                        @endif
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- تبويب 3: استشارات الأطباء (داخلي / خارجي) -->
                <div class="tab-pane fade {{ $currentActiveTab === 'consultationsPane' ? 'show active' : '' }}" id="consultationsPane">
                    <div class="row g-4">
                        @if(! $isDischarged)
                        <div class="col-lg-4">
                            <div class="card border-0 bg-light p-3 rounded-3">
                                <h6 class="fw-bold text-dark mb-3">
                                    <i class="fas fa-stethoscope text-info me-1"></i>
                                    طلب استشارة طبيب أخصائي
                                </h6>
                                <form action="{{ route('nicu.consultations.store', $reservation) }}" method="POST">
                                    @csrf
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">نوع الاستشارة:</label>
                                        <select name="consultation_type" id="consultationTypeSelect" class="form-select form-select-sm" required onchange="toggleDoctorField(this.value)">
                                            <option value="internal">استشارة داخلية (طبيب من داخل المستشفى)</option>
                                            <option value="external">استشارة خارجية (طبيب زائر من خارج المستشفى)</option>
                                        </select>
                                    </div>

                                    <div class="mb-3" id="internalDoctorDiv">
                                        <label class="form-label small fw-bold">
                                            <i class="fas fa-user-md text-info me-1"></i> اختر طبيب المستشفى الداخلي:
                                        </label>
                                        
                                        <!-- مربع البحث الفوري بدلاً من القائمة المنسدلة -->
                                        <div id="doctorSearchWrapper" class="position-relative">
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                                <input type="text" 
                                                       id="internalDoctorSearchInput" 
                                                       class="form-control form-control-sm" 
                                                       placeholder="اكتب اسم الطبيب للبحث بالمقترحات..." 
                                                       autocomplete="off">
                                                <button class="btn btn-outline-secondary" type="button" id="toggleAllDoctorsBtn" title="عرض جميع الأطباء">
                                                    <i class="fas fa-chevron-down"></i>
                                                </button>
                                            </div>

                                            <!-- قائمة مقترحات الأطباء المنسدلة -->
                                            <div id="doctorSearchResults" class="list-group position-absolute w-100 shadow-lg mt-1" 
                                                 style="z-index: 1060; max-height: 220px; overflow-y: auto; display: none;">
                                            </div>
                                        </div>

                                        <!-- بطاقة الطبيب المختار -->
                                        <div id="selectedDoctorCard" class="card border-info bg-white shadow-sm mt-2 p-2" style="display: none;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div class="d-flex align-items-center gap-2">
                                                    <div class="bg-info bg-opacity-10 text-info rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                                        <i class="fas fa-user-md fa-lg"></i>
                                                    </div>
                                                    <div>
                                                        <strong class="d-block text-dark small" id="selectedDoctorName"></strong>
                                                        <span class="text-muted" style="font-size: 11px;" id="selectedDoctorSpecialty"></span>
                                                    </div>
                                                </div>
                                                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" id="clearSelectedDoctorBtn" title="تغيير الطبيب">
                                                    <i class="fas fa-times me-1"></i> تغيير
                                                </button>
                                            </div>
                                        </div>

                                        <input type="hidden" name="doctor_id" id="selectedDoctorId" value="{{ old('doctor_id') }}">
                                        @error('doctor_id')
                                            <div class="text-danger small mt-1">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="mb-3 d-none" id="externalDoctorDiv">
                                        <label class="form-label small fw-bold">اسم الطبيب الزائر الخارجي:</label>
                                        <input type="text" name="external_doctor_name" id="externalDoctorNameInput" class="form-control form-control-sm" placeholder="د. فلان الفلاني" value="{{ old('external_doctor_name') }}">
                                    </div>

                                    <div class="mb-3 d-none" id="specialtyDiv">
                                        <label class="form-label small fw-bold">التخصص الدقيق:</label>
                                        <input type="text" name="specialty" id="specialtyInput" class="form-control form-control-sm" placeholder="مثال: جراحة أطفال، قلب أطفال، عيون خدج..." value="{{ old('specialty') }}">
                                    </div>

                                    <!-- تنبيه مالي خاص بالطبيب الخارجي الزائر -->
                                    <div id="externalDoctorNotice" class="alert alert-warning py-2 px-3 small border-warning d-none mb-3" style="border-radius: 8px;">
                                        <i class="fas fa-exclamation-triangle text-warning me-1"></i>
                                        <strong>تنبيه مالي:</strong> أجور استدعاء الطبيب الزائر الخارجي غير مشمولة بالضمان الصحي، وتُحسب نقداً (كاش 100%) على ذمة المريض دائماً حتى وإن كان الطفل مشمولاً بالضمان.
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">أجرة الاستشارة (د.ع):</label>
                                        <input type="number" step="1000" name="fee" class="form-control form-control-sm" value="35000" required>
                                        <small class="text-muted" style="font-size: 11px;">تضاف تلقائياً إلى كشف الحساب التراكمي للطفل.</small>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">سبب ومبررات الاستشارة:</label>
                                        <textarea name="reason" rows="2" class="form-control form-control-sm" placeholder="الأعراض السريرية وموضوع الفحص المطلوب..." required></textarea>
                                    </div>

                                    <button type="submit" class="btn btn-sm btn-info w-100 text-white fw-bold shadow-sm">
                                        <i class="fas fa-paper-plane me-1"></i> إرسال طلب الاستشارة
                                    </button>
                                </form>
                            </div>
                        </div>

                        @else
                            <div class="col-12 mb-2">
                                <div class="alert alert-secondary py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                                    <i class="fas fa-lock text-secondary"></i>
                                    <span><strong>طلب الاستشارات الطبية مقفل:</strong> تم تسجيل خروج الطفل وأرشفة إضبارته الطبية. تقارير وفحوصات الاستشارات الطبية السابقة معروضة أدناه.</span>
                                </div>
                            </div>
                        @endif

                        <div class="{{ $isDischarged ? 'col-12' : 'col-lg-8' }}">
                            <h6 class="fw-bold text-dark mb-3">
                                <i class="fas fa-clipboard-check text-success me-1"></i>
                                سجل استشارات الأطباء التخصصية
                            </h6>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle border small">
                                    <thead class="table-light">
                                        <tr>
                                            <th>النوع</th>
                                            <th>الطبيب والتخصص</th>
                                            <th>الأجرة</th>
                                            <th>السبب</th>
                                            <th>التقرير والتوصيات</th>
                                            <th>الحالة والإجراء</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($reservation->consultations as $c)
                                            <tr>
                                                <td>
                                                    @if($c->consultation_type == 'external')
                                                        <span class="badge bg-danger text-white">
                                                            <i class="fas fa-user-md me-1"></i> خارجي
                                                        </span>
                                                        <small class="text-danger d-block fw-bold" style="font-size: 10px;">(كاش 100% خارج الضمان)</small>
                                                    @else
                                                        <span class="badge bg-primary text-white">
                                                            <i class="fas fa-hospital me-1"></i> داخلي
                                                        </span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <strong>{{ $c->doctor_display_name }}</strong>
                                                    <small class="text-muted d-block">{{ $c->specialty }}</small>
                                                </td>
                                                <td>
                                                    <div class="text-success fw-bold">{{ number_format($c->fee) }} د.ع</div>
                                                    @if($c->consultation_type == 'external')
                                                        <small class="text-danger d-block" style="font-size: 10px;">(نقدي كامل)</small>
                                                    @endif
                                                </td>
                                                <td class="text-muted">{{ $c->reason }}</td>
                                                <td>
                                                    @if($c->findings)
                                                        <div class="text-dark"><strong>فحص:</strong> {{ $c->findings }}</div>
                                                        <div class="text-muted"><strong>توصيات:</strong> {{ $c->recommendations }}</div>
                                                    @else
                                                        <span class="text-muted fst-italic">بانتظار حضور وكتابة تقرير المستشار</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($c->status === 'requested')
                                                        <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#completeConsultationModal_{{ $c->id }}">
                                                            <i class="fas fa-check"></i> تدوين التقرير
                                                        </button>

                                                        <!-- Modal تدوين تقرير الاستشارة -->
                                                        <div class="modal fade" id="completeConsultationModal_{{ $c->id }}" tabindex="-1">
                                                            <div class="modal-dialog">
                                                                <div class="modal-content">
                                                                    <div class="modal-header bg-info text-white">
                                                                        <h6 class="modal-title fw-bold">تقرير فحص الاستشارة: {{ $c->doctor_display_name }}</h6>
                                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                                    </div>
                                                                    <form action="{{ route('nicu.consultations.complete', $c) }}" method="POST">
                                                                        @csrf
                                                                        @method('PATCH')
                                                                        <div class="modal-body p-3">
                                                                            <div class="mb-3">
                                                                                <label class="form-label small fw-bold">فحص الطبيب المستشار (Clinical Findings):</label>
                                                                                <textarea name="findings" rows="3" class="form-control" required></textarea>
                                                                            </div>
                                                                            <div class="mb-3">
                                                                                <label class="form-label small fw-bold">التوصيات وخطة العلاج (Recommendations):</label>
                                                                                <textarea name="recommendations" rows="3" class="form-control"></textarea>
                                                                            </div>
                                                                        </div>
                                                                        <div class="modal-footer">
                                                                            <button type="submit" class="btn btn-sm btn-success fw-bold">حفظ التقرير واعتماده</button>
                                                                        </div>
                                                                    </form>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @else
                                                        <span class="badge bg-success">مكتملة</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="6" class="text-center py-4 text-muted">لم يتم طلب استشارات تخصصية لهذا الطفل.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- تبويب 4: التحاليل والفحوصات المخبرية (Lab Workstation) -->
                <div class="tab-pane fade {{ $currentActiveTab === 'labPane' ? 'show active' : '' }}" id="labPane">
                    <div class="row g-4">
                        @if(! $isDischarged)
                        <!-- عمود تقديم طلب التحاليل المخبرية بنمط الطبيب الاستشاري -->
                        <div class="col-xl-6 col-lg-12">
                            <div class="card border-0 bg-light p-3 rounded-3 shadow-xs">
                                <form action="{{ route('nicu.lab-orders.store', $reservation) }}" method="POST" id="nicuLabOrderForm">
                                    @csrf

                                    <!-- رأس محطة طلب التحاليل (مطابق للاستشاري) -->
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-primary-subtle text-primary p-2 rounded-circle fs-6">
                                                <i class="fas fa-microscope"></i>
                                            </span>
                                            <div>
                                                <h5 class="mb-0 fw-bold text-primary">طلب فحوصات المختبر</h5>
                                                <small class="text-muted">ابحث واضغط Enter أو اختر من الباقات والمجموعات التخصصية</small>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <a href="{{ route('lab-tests.groups.index', ['department' => 'nicu']) }}" target="_blank" class="btn btn-sm btn-outline-info text-dark" title="إدارة باقات ومفضلات قسم الخدج">
                                                <i class="fas fa-baby me-1 text-primary"></i> إدارة باقات الخدج
                                            </a>
                                            <button type="submit" id="btnSubmitNicuLabTop" class="btn btn-primary btn-sm px-3 shadow-sm fw-bold">
                                                <i class="fas fa-paper-plane me-1"></i> إرسال الطلب (<span class="doc-lab-selected-count">0</span>)
                                            </button>
                                        </div>
                                    </div>

                                    <!-- 1. شريط باقات المفضلات السريعة بنقر واحدة (UserLabTestGroup) - مخفي بطلب الإدارة دون مسح الكود -->
                                    @if(isset($labTestGroups) && $labTestGroups->isNotEmpty())
                                        <div class="mb-3 p-2 bg-white rounded-3 border d-none" id="nicuQuickLabPackagesBar">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <span class="small fw-bold text-dark">
                                                    <i class="fas fa-baby text-primary me-1"></i> باقات الخدج السريعة (نقرة واحدة للإضافة):
                                                </span>
                                                <a href="{{ route('lab-tests.groups.index', ['department' => 'nicu']) }}" target="_blank" class="small text-decoration-none">
                                                    <i class="fas fa-cog me-1"></i> إدارة باقات الخدج
                                                </a>
                                            </div>
                                            <div class="d-flex flex-wrap gap-2">
                                                @foreach($labTestGroups as $pkg)
                                                    @php
                                                        $pkgTestIds = $pkg->labTests->pluck('id')->values()->all();
                                                        $pkgTestNames = $pkg->labTests->pluck('name')->values()->all();
                                                    @endphp
                                                    <button type="button" 
                                                            class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 doc-lab-quick-pkg-btn" 
                                                            data-test-ids="{{ json_encode($pkgTestIds) }}"
                                                            data-tests="{{ json_encode($pkgTestNames) }}"
                                                            data-pkg-name="{{ $pkg->name }}">
                                                        <i class="fas fa-baby me-1 opacity-75"></i>
                                                        <strong>{{ $pkg->name }}</strong>
                                                        <span class="badge bg-primary-subtle text-primary rounded-pill ms-1">{{ count($pkgTestIds) }}</span>
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>
                                    @else
                                        <div class="mb-3 p-2 bg-white rounded-3 border d-flex align-items-center justify-content-between flex-wrap gap-2 d-none" id="nicuQuickLabPackagesEmptyBar">
                                            <span class="small text-muted">
                                                <i class="fas fa-baby text-primary me-1"></i> يمكنك إنشاء باقات تحاليل خاصة بقسم الخدج لتسهيل طلبها بنقرة واحدة
                                            </span>
                                            <a href="{{ route('lab-tests.groups.index', ['department' => 'nicu']) }}" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill py-0 px-2" style="font-size: 0.78rem;">
                                                <i class="fas fa-plus me-1"></i> إنشاء وإدارة باقات الخدج
                                            </a>
                                        </div>
                                    @endif

                                    <!-- شريط إشعار فلترة الباقة النشطة (مطابق للاستشاري) -->
                                    <div id="docLabActiveFilterNotice" class="d-none alert alert-info py-2 px-3 mb-2 rounded-3 border-info d-flex align-items-center justify-content-between shadow-xs">
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="bg-primary text-white rounded-circle p-1 d-flex align-items-center justify-content-center" style="width: 24px; height: 24px; font-size: 0.75rem;">
                                                <i class="fas fa-layer-group"></i>
                                            </div>
                                            <span class="small fw-semibold text-dark">
                                                يتم الآن عرض تحاليل باقة: <strong id="docLabActivePkgTitle" class="text-primary"></strong> (<span id="docLabActivePkgCount">0</span> تحليل)
                                            </span>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-pill small" id="docLabResetPkgFilterBtn">
                                            <i class="fas fa-times me-1"></i> إلغاء الفلترة وعرض الكل
                                        </button>
                                    </div>

                                    <!-- 2. حقل البحث الذكي بنمط Tag Autocomplete -->
                                    <div class="mb-3 position-relative">
                                        <div class="input-group shadow-sm">
                                            <span class="input-group-text bg-primary text-white">
                                                <i class="fas fa-search"></i>
                                            </span>
                                            <input type="text" 
                                                   id="docLabSearchInput" 
                                                   class="form-control form-control-lg fs-6" 
                                                   placeholder="اكتب اسم التحليل (مثل: CBC, TSH, Lipid, Glucose...) واضغط Enter..."
                                                   autocomplete="off">
                                            <button type="button" class="btn btn-outline-secondary d-none" id="docLabClearSearchBtn" title="مسح البحث">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                        <div id="docLabAutocompleteMenu" class="dropdown-menu w-100 shadow-lg p-1 border-0" style="max-height: 280px; overflow-y: auto; display: none; position: absolute; z-index: 1050;"></div>
                                    </div>

                                    <!-- 3. صينية التحاليل المختارة حالياً (Selected Chips Tray) -->
                                    <div id="docLabSelectedTray" class="mb-3 p-3 bg-white rounded-3 border d-none">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="small fw-bold text-primary">
                                                <i class="fas fa-check-circle me-1"></i> التحاليل المختارة للإرسال (<span class="doc-lab-selected-count">0</span>):
                                            </span>
                                            <button type="button" class="btn btn-link btn-sm text-danger p-0 text-decoration-none" id="docLabClearAllBtn">
                                                <i class="fas fa-trash-alt me-1"></i> إفراغ الكل
                                            </button>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2" id="docLabChipsContainer"></div>
                                    </div>

                                    <!-- 3.5 حقل ملاحظات وتوجيهات الطبيب للمختبر -->
                                    <div class="mb-3 p-2 bg-light bg-opacity-75 rounded-3 border">
                                        <div class="d-flex align-items-center justify-content-between mb-1">
                                            <label for="docLabDoctorNotes" class="form-label small fw-bold text-dark mb-0">
                                                <i class="fas fa-comment-medical text-primary me-1"></i> ملاحظات وتوجيهات الطبيب للمختبر (اختياري):
                                            </label>
                                            <span class="text-muted" style="font-size: 0.72rem;"><i class="fas fa-info-circle me-1"></i>تظهر مباشرة لفني التحاليل في شاشة الفحص وقائمة العمل</span>
                                        </div>
                                        <textarea class="form-control form-control-sm bg-white" 
                                                  id="docLabDoctorNotes" 
                                                  name="doctor_notes" 
                                                  rows="2" 
                                                  placeholder="اكتب أي ملاحظة سريرية أو توجيه لفني التحاليل (مثل: عينة كعب قدم دقيقة، فحص عاجل قبل العلاج الضوئي)..." 
                                                  style="resize: vertical;"></textarea>
                                    </div>

                                    <!-- الأولوية المطلوبة -->
                                    <div class="mb-3 p-2 bg-white rounded-3 border">
                                        <label class="form-label small fw-bold text-dark mb-1">
                                            <i class="fas fa-stopwatch me-1 text-warning"></i> أولوية وسرعة الفحص المخبري:
                                        </label>
                                        <div class="d-flex gap-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="priority" id="labPriNormal" value="normal">
                                                <label class="form-check-label small" for="labPriNormal">عادي (Normal)</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="priority" id="labPriUrgent" value="urgent" checked>
                                                <label class="form-check-label small text-warning fw-bold" for="labPriUrgent">عاجل (Urgent)</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="priority" id="labPriStat" value="stat">
                                                <label class="form-check-label small text-danger fw-bold" for="labPriStat">🚨 فوري طارئ (STAT)</label>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- 4. تبويبات تصفية الأقسام حسب المجموعات الطبية -->
                                    @php
                                        $catMap = [
                                            'biochemistry' => '🧪 كيمياء حيوية',
                                            'hormone' => '🧬 هرمونات',
                                            'hematology' => '🩸 أمراض الدم',
                                            'haematology' => '🩸 أمراض الدم',
                                            'immunity' => '🛡️ المناعة',
                                            'immunology' => '🛡️ المناعة',
                                            'serology' => '💉 الأمصال',
                                            'infectious disease' => '🦠 أمراض معدية',
                                            'microbiology' => '🔬 أحياء مجهرية',
                                            'virology' => '🧫 فيروسات',
                                        ];

                                        $labGrouped = $labTests->groupBy(function($t) use ($catMap) {
                                            $sub = strtolower(trim($t->subcategory ?? ''));
                                            return $catMap[$sub] ?? ($t->subcategory ?: ($t->main_category ?: 'تحاليل عامة'));
                                        });
                                    @endphp

                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom">
                                        <div class="d-flex align-items-center gap-1 overflow-x-auto" id="docLabCategoryPills" style="white-space: nowrap;">
                                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1 doc-cat-pill active" data-category="ALL">
                                                الكل <span class="badge bg-white text-primary ms-1">{{ $labTests->count() }}</span>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 py-1 doc-cat-pill" data-category="SELECTED_ONLY" id="docLabFilterSelectedBtn">
                                                <i class="fas fa-check-circle me-1"></i> المختارة فقط <span class="badge bg-success-subtle text-success ms-1 doc-lab-selected-count">0</span>
                                            </button>
                                            @foreach($labGrouped as $category => $tests)
                                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 py-1 doc-cat-pill" data-category="{{ $category }}">
                                                    {{ $category }} <span class="badge bg-secondary-subtle text-secondary ms-1">{{ $tests->count() }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>

                                    <!-- 5. شبكة بطاقات التحاليل (Compact Grid) -->
                                    <div id="docLabTestsGridContainer" style="max-height: 420px; overflow-y: auto; padding-right: 4px;">
                                        <div class="row g-2" id="docLabItemsGrid">
                                            <div id="docLabNoFilterResults" class="col-12 text-center py-4 text-muted d-none">
                                                <i class="fas fa-filter fa-2x mb-2 text-secondary opacity-50"></i>
                                                <p class="mb-0 fw-semibold">لا توجد تحاليل مطابقة للفلتر المحدد.</p>
                                            </div>
                                            @foreach($labTests as $test)
                                                @php
                                                    $testCat = $catMap[strtolower(trim($test->subcategory ?? ''))] ?? ($test->subcategory ?: ($test->main_category ?: 'تحاليل عامة'));
                                                @endphp
                                                <div class="col-md-6 col-12 doc-lab-col" 
                                                     data-test-name="{{ strtolower($test->name) }}"
                                                     data-test-code="{{ strtolower($test->code ?? '') }}"
                                                     data-category="{{ $testCat }}"
                                                     data-id="{{ $test->id }}">
                                                    <label for="nicu_inline_test_{{ $test->id }}" 
                                                           class="doc-lab-card p-2 rounded-3 border bg-white d-flex align-items-center justify-content-between h-100 mb-0 w-100 user-select-none" 
                                                           style="cursor: pointer; transition: all 0.15s ease;">
                                                        <div class="d-flex align-items-center gap-2 flex-grow-1 overflow-hidden">
                                                            <input class="form-check-input doc-lab-chk flex-shrink-0 m-0" 
                                                                   type="checkbox" 
                                                                   name="tests[]" 
                                                                   value="{{ $test->name }}" 
                                                                   id="nicu_inline_test_{{ $test->id }}" 
                                                                   data-test-id="{{ $test->id }}"
                                                                   data-test-name="{{ $test->name }}"
                                                                   data-test-code="{{ $test->code ?? '' }}"
                                                                   data-test-category="{{ $testCat }}"
                                                                   data-test-price="{{ (float)$test->price }}"
                                                                   style="cursor: pointer; width: 1.1em; height: 1.1em;">
                                                            <div class="text-truncate">
                                                                <div class="d-flex align-items-center gap-1">
                                                                    <span class="fw-semibold text-dark small text-truncate d-block" title="{{ $test->name }}">{{ $test->name }}</span>
                                                                </div>
                                                                <div class="d-flex align-items-center gap-1">
                                                                    @if($test->code)
                                                                        <span class="badge bg-light text-muted border px-1 py-0 font-monospace" style="font-size: 0.68rem;">{{ $test->code }}</span>
                                                                    @endif
                                                                    <span class="text-muted" style="font-size: 0.68rem;">{{ Str::limit($testCat, 20) }}</span>
                                                                    <span class="badge bg-light text-primary border px-1 py-0" style="font-size: 0.68rem;">{{ number_format((float)$test->price) }} د.ع</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <span class="doc-lab-check-icon text-primary ms-1 d-none">
                                                            <i class="fas fa-check-circle"></i>
                                                        </span>
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <div class="mt-3">
                                        <button type="submit" id="btnSubmitNicuLabBottom" class="btn btn-primary w-100 fw-bold shadow-sm py-2">
                                            <i class="fas fa-paper-plane me-1"></i> إرسال طلب التحاليل للمختبر (<span class="doc-lab-selected-count">0</span>)
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        @else
                            <div class="col-12 mb-2">
                                <div class="alert alert-secondary py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                                    <i class="fas fa-lock text-secondary"></i>
                                    <span><strong>طلب التحاليل المخبرية مقفل:</strong> تم تسجيل خروج الطفل وأرشفة إضبارته الطبية. نتائج التحاليل السابقة وإيصالاتها وتقارير الطباعة متاحة أدناه.</span>
                                </div>
                            </div>
                        @endif

                        <!-- سجل ومتابعة طلبات المختبر والتحاليل بنمط محطة الطبيب -->
                        <div class="{{ $isDischarged ? 'col-12' : 'col-xl-6 col-lg-12' }}">
                            @php
                                $labRequests = $reservation->medicalRequests->where('type', 'lab')->sortByDesc('id');
                                $legacyLabOrders = $reservation->medicalOrders->where('order_type', 'lab')->filter(function($o) {
                                    return empty($o->order_group_id) || !str_starts_with($o->order_group_id, 'REQ-');
                                });
                            @endphp
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h6 class="fw-bold text-dark mb-0">
                                    <i class="fas fa-vial text-primary me-1"></i>
                                    سجل ومتابعة طلبات المختبر والتحاليل (Laboratory Requests & Results)
                                </h6>
                                <span class="badge bg-light text-primary border">
                                    الطلبات: {{ $labRequests->count() + ($legacyLabOrders->count() > 0 ? $legacyLabOrders->count() : 0) }}
                                </span>
                            </div>

                            @forelse($labRequests as $medRequest)
                                @php
                                    $reqDetails = is_string($medRequest->details) ? json_decode($medRequest->details, true) : ($medRequest->details ?? []);
                                    $isCompleted = ($medRequest->status === 'completed');
                                    $isInProgress = ($medRequest->status === 'in_progress');
                                    $isCancelled = ($medRequest->status === 'cancelled' || $medRequest->payment_status === 'cancelled');
                                    $isPaid = true; // الخدج: الحساب موحد وتراكمي لدى كاشير الخدج
                                    $priority = $medRequest->priority ?? ($reqDetails['priority'] ?? 'normal');
                                    $doctorNotes = $reqDetails['doctor_notes'] ?? null;
                                    $labItems = $reqDetails['tests'] ?? [];
                                    if (empty($labItems) && !empty($medRequest->description)) {
                                        $labItems = [str_replace('تحاليل خديج: ', '', $medRequest->description)];
                                    }
                                    
                                    // النتيجة وبيانات المختبر
                                    $resultData = is_string($medRequest->result) ? json_decode($medRequest->result, true) : ($medRequest->result ?? []);
                                    $testResults = $resultData['test_results'] ?? [];
                                    
                                    // إذا لم توجد في حقل النتيجة مباشرة، نتفقد نتائج labResults المرتبطة
                                    if (empty($testResults) && $medRequest->labResults->isNotEmpty()) {
                                        $latestLabRes = $medRequest->labResults->first();
                                        $testResults = is_string($latestLabRes->results) ? json_decode($latestLabRes->results, true) : ($latestLabRes->results ?? []);
                                    }

                                    $technicianNotes = $resultData['notes'] ?? null;
                                    $technicianName = $resultData['technician'] ?? null;
                                    $completedAt = $resultData['completed_at'] ?? null;
                                    $hasAttachment = !empty($reqDetails['attachment_path']);
                                    $testAttachments = $reqDetails['test_attachments'] ?? [];
                                @endphp

                                <div class="card border {{ $isCancelled ? 'border-danger-subtle bg-light bg-opacity-50' : '' }} rounded-3 mb-3 shadow-xs overflow-hidden">
                                    <!-- رأس الطلب -->
                                    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge {{ $isCancelled ? 'bg-secondary' : 'bg-primary' }} text-white font-monospace">طلب #{{ $medRequest->id }}</span>
                                            <span class="text-muted small">
                                                <i class="fas fa-clock me-1"></i>{{ $medRequest->created_at->format('Y-m-d H:i') }}
                                            </span>
                                        </div>
                                        <div class="d-flex align-items-center gap-1.5 flex-wrap">
                                            @if($priority === 'stat')
                                                <span class="badge bg-danger text-white"><i class="fas fa-bolt me-1"></i>STAT طارئ جداً</span>
                                            @elseif($priority === 'urgent')
                                                <span class="badge bg-warning text-dark"><i class="fas fa-exclamation-triangle me-1"></i>عاجل</span>
                                            @else
                                                <span class="badge bg-secondary text-white">عادي</span>
                                            @endif

                                            <span class="badge bg-success-subtle text-success border border-success-subtle" title="مضمن ضمن الحساب المالي الموحد للحاضنة">
                                                <i class="fas fa-check-circle me-1"></i>حساب الحاضنة
                                            </span>

                                            @if($isCancelled)
                                                <span class="badge bg-danger text-white"><i class="fas fa-times-circle me-1"></i>ملغي</span>
                                            @elseif($isCompleted)
                                                <span class="badge bg-success text-white"><i class="fas fa-check-double me-1"></i>مكتمل ومعتمد</span>
                                            @elseif($isInProgress)
                                                <span class="badge bg-info text-dark"><i class="fas fa-spinner fa-spin me-1"></i>قيد التحليل</span>
                                            @else
                                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle"><i class="fas fa-hourglass-half me-1"></i>بانتظار المختبر</span>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- شريط مسار ومراحل الطلب التفاعلي (Status Progress Stepper) -->
                                    <div class="px-3 py-2 bg-light-subtle border-bottom">
                                        <div class="d-flex align-items-center justify-content-between position-relative" style="font-size: 0.72rem;">
                                            <div class="position-absolute start-0 end-0 top-50 translate-middle-y border-top border-2" style="border-color: #dee2e6 !important; z-index: 1;"></div>
                                            
                                            <!-- المرحلة 1: طلب الطبيب -->
                                            <div class="position-relative text-center d-flex flex-column align-items-center bg-light-subtle px-1" style="z-index: 2;">
                                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                    <i class="fas fa-check"></i>
                                                </span>
                                                <span class="fw-semibold text-dark" style="font-size: 0.7rem;">طلب الطبيب</span>
                                            </div>

                                            <!-- المرحلة 2: القيد المالي -->
                                            <div class="position-relative text-center d-flex flex-column align-items-center bg-light-subtle px-1" style="z-index: 2;">
                                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                    <i class="fas fa-check"></i>
                                                </span>
                                                <span class="fw-semibold text-success" style="font-size: 0.7rem;">حساب الحاضنة</span>
                                            </div>

                                            <!-- المرحلة 3: المختبر المركزي -->
                                            <div class="position-relative text-center d-flex flex-column align-items-center bg-light-subtle px-1" style="z-index: 2;">
                                                @if($isCompleted)
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-check"></i>
                                                    </span>
                                                    <span class="fw-semibold text-success" style="font-size: 0.7rem;">أُنجز بالمختبر</span>
                                                @elseif($isInProgress)
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-primary text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-spinner fa-spin"></i>
                                                    </span>
                                                    <span class="fw-bold text-primary" style="font-size: 0.7rem;">قيد التحليل</span>
                                                @else
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-white text-muted mb-1 border" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-hourglass-start"></i>
                                                    </span>
                                                    <span class="text-muted" style="font-size: 0.7rem;">بانتظار العينة</span>
                                                @endif
                                            </div>

                                            <!-- المرحلة 4: النتيجة -->
                                            <div class="position-relative text-center d-flex flex-column align-items-center bg-light-subtle px-1" style="z-index: 2;">
                                                @if($isCompleted)
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-file-medical"></i>
                                                    </span>
                                                    <span class="fw-bold text-success" style="font-size: 0.7rem;">النتيجة جاهزة</span>
                                                @else
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-white text-muted mb-1 border" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-file"></i>
                                                    </span>
                                                    <span class="text-muted" style="font-size: 0.7rem;">التقرير</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <!-- محتوى جسم البطاقة -->
                                    <div class="card-body p-3">
                                        <!-- جدول الفحوصات السريري المصغر -->
                                        <div class="table-responsive rounded-2 border bg-white mb-2 shadow-2xs">
                                            <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.8rem;">
                                                <thead class="table-light text-muted" style="font-size: 0.72rem;">
                                                    <tr>
                                                        <th class="py-1 px-2 text-center" style="width: 28px;">#</th>
                                                        <th class="py-1 px-2">اسم التحليل المخبري</th>
                                                        <th class="py-1 px-2 text-center" style="width: 110px;">الحالة</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($labItems as $itemIdx => $lItem)
                                                        <tr>
                                                            <td class="text-muted font-monospace text-center py-1 px-2">{{ $itemIdx + 1 }}</td>
                                                            <td class="fw-semibold text-dark py-1 px-2">
                                                                <i class="fas fa-vial text-primary me-1 opacity-75"></i> {{ $lItem }}
                                                            </td>
                                                            <td class="text-center py-1 px-2">
                                                                @if($isCancelled)
                                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 0.68rem;">ملغي</span>
                                                                @elseif($isCompleted)
                                                                    <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">مكتمل</span>
                                                                @elseif($isInProgress)
                                                                    <span class="badge bg-info-subtle text-primary border border-info-subtle" style="font-size: 0.68rem;">قيد التحليل</span>
                                                                @else
                                                                    <span class="badge bg-warning-subtle text-dark border border-warning-subtle" style="font-size: 0.68rem;">بالمختبر</span>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>

                                        @if($isCancelled)
                                            <div class="alert alert-danger py-2 px-3 small border-0 mb-2">
                                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-1">
                                                    <span><i class="fas fa-ban me-1"></i> <strong>الطلب ملغي:</strong> {{ $reqDetails['cancel_reason'] ?? 'تم إلغاء طلب التحاليل' }}</span>
                                                    <span class="text-muted" style="font-size: 0.72rem;">
                                                        بواسطة: {{ $reqDetails['cancelled_by_name'] ?? 'المستخدم' }} • {{ $reqDetails['cancelled_at'] ?? '' }}
                                                    </span>
                                                </div>
                                            </div>
                                        @endif

                                        @if($doctorNotes)
                                            <div class="small text-muted bg-light p-2 rounded mb-2 border">
                                                <i class="fas fa-comment-medical text-primary me-1"></i> <strong>ملاحظات الطبيب:</strong> {{ $doctorNotes }}
                                            </div>
                                        @endif

                                        <!-- عرض النتائج التفصيلية للفحوصات عند اكتمالها -->
                                        @if($isCompleted)
                                            @if(!empty($testResults) && is_array($testResults) && count($testResults) > 0)
                                                <div class="table-responsive rounded-2 border bg-white mb-2 shadow-2xs mt-2">
                                                    <table class="table table-sm table-bordered align-middle mb-0" style="font-size: 0.8rem;">
                                                        <thead class="table-light text-muted" style="font-size: 0.72rem;">
                                                            <tr>
                                                                <th class="py-1.5 px-2">الفحص / المكون</th>
                                                                <th class="py-1.5 px-2 text-center">النتيجة</th>
                                                                <th class="py-1.5 px-2 text-center">الوحدة</th>
                                                                <th class="py-1.5 px-2 text-center">المرجع الطبيعي</th>
                                                                <th class="py-1.5 px-2 text-center">التقييم السريري</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($testResults as $tName => $tData)
                                                                @php
                                                                    $val = is_array($tData) ? ($tData['value'] ?? '-') : $tData;
                                                                    $unit = is_array($tData) ? ($tData['unit'] ?? '-') : '-';
                                                                    $ref = is_array($tData) ? ($tData['reference_range'] ?? ($tData['reference'] ?? '-')) : '-';
                                                                    $status = is_array($tData) ? ($tData['status'] ?? ($tData['result_status'] ?? 'normal')) : 'normal';
                                                                    $isCritical = in_array(strtolower($status), ['critical', 'danger']);
                                                                    $isHigh = in_array(strtolower($status), ['high', 'h']);
                                                                    $isLow = in_array(strtolower($status), ['low', 'l']);
                                                                    $isAbnormal = $isCritical || $isHigh || $isLow || $status === 'abnormal';
                                                                @endphp
                                                                <tr class="{{ $isCritical ? 'table-danger' : ($isAbnormal ? 'table-warning' : '') }}">
                                                                    <td class="fw-semibold py-1.5 px-2">
                                                                        <i class="fas fa-flask text-primary me-1 opacity-75"></i> {{ $tName }}
                                                                    </td>
                                                                    <td class="text-center fw-bold font-monospace py-1.5 px-2 {{ $isCritical ? 'text-danger fs-6' : ($isAbnormal ? 'text-dark' : 'text-success') }}">
                                                                        {{ $val }}
                                                                    </td>
                                                                    <td class="text-center text-muted py-1.5 px-2">{{ $unit }}</td>
                                                                    <td class="text-center text-muted font-monospace py-1.5 px-2"><small>{{ $ref }}</small></td>
                                                                    <td class="text-center py-1.5 px-2">
                                                                        @if($isCritical)
                                                                            <span class="badge bg-danger text-white"><i class="fas fa-exclamation-circle me-1"></i>حرج 🚨</span>
                                                                        @elseif($isHigh)
                                                                            <span class="badge bg-warning text-dark"><i class="fas fa-arrow-up me-1"></i>مرتفع (H)</span>
                                                                        @elseif($isLow)
                                                                            <span class="badge bg-warning text-dark"><i class="fas fa-arrow-down me-1"></i>منخفض (L)</span>
                                                                        @else
                                                                            <span class="badge bg-success-subtle text-success border border-success-subtle">طبيعي</span>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            @endif

                                            @if($technicianNotes)
                                                <div class="small bg-light p-2 rounded mb-2 border text-muted">
                                                    <i class="fas fa-user-check text-success me-1"></i> <strong>ملاحظات فني المختبر:</strong> {{ $technicianNotes }}
                                                </div>
                                            @endif

                                            <!-- مرفقات وتقارير أجهزة الفحص المخبري -->
                                            @if(!empty($reqDetails['attachment']) || !empty($reqDetails['test_attachments']))
                                                <div class="mt-2 p-2 bg-light rounded border">
                                                    <strong class="small text-dark d-block mb-1"><i class="fas fa-paperclip me-1 text-primary"></i> المرفقات وتقارير الأجهزة المخبرية:</strong>
                                                    @if(!empty($reqDetails['attachment']))
                                                        <div class="d-flex align-items-center gap-2 mb-1">
                                                            <i class="fas fa-file-pdf text-danger"></i>
                                                            <span class="small fw-semibold">{{ $reqDetails['attachment_name'] ?? basename($reqDetails['attachment']) }}</span>
                                                            <a href="{{ asset('storage/' . $reqDetails['attachment']) }}" target="_blank" class="btn btn-xs btn-outline-primary py-0 px-2" style="font-size: 11px;">
                                                                <i class="fas fa-eye me-1"></i> معاينة المرفق
                                                            </a>
                                                        </div>
                                                    @endif
                                                    @if(!empty($reqDetails['test_attachments']) && is_array($reqDetails['test_attachments']))
                                                        @foreach($reqDetails['test_attachments'] as $tName => $tAtt)
                                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                                <i class="fas fa-image text-info"></i>
                                                                <span class="small">{{ $tAtt['name'] ?? basename($tAtt['path']) }}</span>
                                                                <a href="{{ asset('storage/' . $tAtt['path']) }}" target="_blank" class="btn btn-xs btn-outline-info py-0 px-2" style="font-size: 11px;">
                                                                    <i class="fas fa-eye me-1"></i> معاينة المرفق
                                                                </a>
                                                            </div>
                                                        @endforeach
                                                    @endif
                                                </div>
                                            @endif

                                            <!-- شريط الإجراءات والطباعة الرسمية -->
                                            <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top flex-wrap gap-2">
                                                <div>
                                                    <a href="{{ route('lab.print', $medRequest->id) }}" target="_blank" class="btn btn-sm btn-success fw-bold shadow-xs">
                                                        <i class="fas fa-print me-1"></i> طباعة النتيجة الرسمية (A5)
                                                    </a>
                                                    <a href="{{ route('lab.show', $medRequest->id) }}" class="btn btn-sm btn-outline-secondary ms-1">
                                                        <i class="fas fa-external-link-alt me-1"></i> فتح في المختبر المركزي
                                                    </a>
                                                </div>
                                                @if($technicianName)
                                                    <span class="text-muted small">
                                                        <i class="fas fa-user-tie me-1"></i> الفني المنفذ: <strong class="text-dark">{{ $technicianName }}</strong>
                                                    </span>
                                                @endif
                                            </div>
                                        @elseif($isCancelled)
                                            <!-- شريط الحالة عند الإلغاء -->
                                            <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top flex-wrap gap-2 text-danger">
                                                <span class="small fw-semibold">
                                                    <i class="fas fa-ban me-1"></i> أُلغي هذا الطلب وأُزيل نهائياً من طابور فحص المختبر ومطالبات الكاشير.
                                                </span>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">ملغي</span>
                                            </div>
                                        @else
                                            <!-- شريط الحالة أثناء الانتظار -->
                                            <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top flex-wrap gap-2">
                                                <span class="text-muted small">
                                                    <i class="fas fa-clock me-1 text-warning"></i> الطلب مرسل وبانتظار سحب العينات والتحليل في المختبر المركزي
                                                </span>
                                                <div class="d-flex align-items-center gap-1.5">
                                                    <a href="{{ route('lab.show', $medRequest->id) }}" class="btn btn-xs btn-outline-primary py-1 px-2.5 shadow-xs" style="font-size: 0.75rem;">
                                                        <i class="fas fa-microscope me-1"></i> فتح محطة إدخال نتائج المختبر ↗
                                                    </a>
                                                    @if(! $isDischarged)
                                                        <button type="button" 
                                                                class="btn btn-xs btn-outline-danger py-1 px-2 shadow-xs fw-semibold" 
                                                                style="font-size: 0.75rem;"
                                                                onclick="openCancelNicuReqModal({{ $medRequest->id }}, '{{ addslashes($medRequest->description) }}')">
                                                            <i class="fas fa-times me-1"></i> إلغاء الطلب
                                                        </button>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                @if($legacyLabOrders->isEmpty())
                                    <div class="card border-0 bg-light p-4 text-center rounded-3">
                                        <i class="fas fa-microscope fa-3x mb-2 text-muted opacity-25"></i>
                                        <p class="text-muted mb-0">لا توجد طلبات تحاليل مخبرية مسجلة بعد لهذا الطفل الخديج.</p>
                                    </div>
                                @endif
                            @endforelse

                            <!-- عرض السجلات القديمة السابقة إن وجدت لحفظ الأرشيف -->
                            @if($legacyLabOrders->isNotEmpty())
                                <div class="mt-3 pt-3 border-top">
                                    <h6 class="text-muted small fw-bold mb-2">
                                        <i class="fas fa-history me-1"></i> سجلات التحاليل الفردية السابقة (الأرشيف):
                                    </h6>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle border text-center small mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th class="text-start">اسم التحليل</th>
                                                    <th>الأولوية</th>
                                                    <th>النتيجة</th>
                                                    <th>الحالة</th>
                                                    <th>إجراء</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($legacyLabOrders as $ord)
                                                    <tr>
                                                        <td class="text-start fw-semibold text-primary">{{ $ord->item_name }}</td>
                                                        <td><span class="badge bg-secondary">{{ $ord->priority }}</span></td>
                                                        <td>{{ $ord->result ?? 'بانتظار النتيجة' }}</td>
                                                        <td><span class="badge bg-{{ $ord->status == 'completed' ? 'success' : 'secondary' }}">{{ $ord->status == 'completed' ? 'تم الفحص' : 'قيد الانتظار' }}</span></td>
                                                        <td>
                                                            @if($ord->result)
                                                                <a href="{{ route('lab.nicu-orders.print', $ord) }}" target="_blank" class="btn btn-xs btn-outline-success py-0 px-2" style="font-size: 11px;">
                                                                    <i class="fas fa-print me-1"></i> طباعة
                                                                </a>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- تبويب 5: الفحوصات الشعاعية والتصوير والسونار (Radiology Workstation) -->
                <div class="tab-pane fade {{ $currentActiveTab === 'radiologyPane' ? 'show active' : '' }}" id="radiologyPane">
                    <div class="row g-4">
                        @if(! $isDischarged)
                        <!-- عمود تقديم طلب الأشعة والسونار بنمط الطبيب الاستشاري -->
                        <div class="col-xl-6 col-lg-12">
                            <div class="card border-0 bg-light p-3 rounded-3 shadow-xs">
                                <form action="{{ route('nicu.radiology-orders.store', $reservation) }}" method="POST" id="nicuRadOrderForm">
                                    @csrf

                                    <!-- رأس محطة طلب الأشعة (مطابق للاستشاري) -->
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-info-subtle text-info p-2 rounded-circle fs-6">
                                                <i class="fas fa-x-ray"></i>
                                            </span>
                                            <div>
                                                <h5 class="mb-0 fw-bold text-info">طلب فحوصات الأشعة والتصوير</h5>
                                                <small class="text-muted">ابحث واضغط Enter أو اختر من الأقسام والتصنيفات (أشعة، سونار، رنين، مفراس)</small>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="submit" id="btnSubmitNicuRadTop" class="btn btn-info text-white btn-sm px-3 shadow-sm fw-bold">
                                                <i class="fas fa-paper-plane me-1"></i> إرسال الطلب (<span class="doc-rad-selected-count">0</span>)
                                            </button>
                                        </div>
                                    </div>

                                    <!-- 1. شريط فحوصات التصوير الشائعة لحديثي الولادة - مخفي بطلب الإدارة دون مسح الكود -->
                                    <div class="mb-3 p-2 bg-white rounded-3 border d-none" id="nicuQuickRadiologyBar">
                                        <div class="d-flex align-items-center justify-content-between mb-1">
                                            <span class="small fw-bold text-dark">
                                                <i class="fas fa-bolt text-warning me-1"></i> تصوير الخدج الشائع (نقرة واحدة للإضافة):
                                            </span>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3 py-1 doc-rad-quick-pkg-btn"
                                                    data-type-names='["Portable Chest X-Ray (Incubator)", "Chest X-Ray", "أشعة صدر"]'>
                                                <i class="fas fa-lungs me-1 opacity-75"></i>
                                                <strong>أشعة صدر نقالة بالحاضنة</strong>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 doc-rad-quick-pkg-btn"
                                                    data-type-names='["Cranial Ultrasound (Neurosonogram)", "Brain Ultrasound", "سونار الدماغ واليافوخ"]'>
                                                <i class="fas fa-brain me-1 opacity-75"></i>
                                                <strong>سونار الدماغ واليافوخ</strong>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 py-1 doc-rad-quick-pkg-btn"
                                                    data-type-names='["Pediatric Echocardiogram (PDA Screen)", "Echocardiogram", "إيكو قلب"]'>
                                                <i class="fas fa-heart me-1 opacity-75"></i>
                                                <strong>إيكو قلب أطفال وتفقد PDA</strong>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-3 py-1 doc-rad-quick-pkg-btn text-dark"
                                                    data-type-names='["Portable Abdominal X-Ray (NEC Evaluation)", "Abdominal X-Ray", "أشعة بطن"]'>
                                                <i class="fas fa-circle-notch me-1 opacity-75"></i>
                                                <strong>أشعة بطن نقالة (NEC)</strong>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 py-1 doc-rad-quick-pkg-btn"
                                                    data-type-names='["Babygram (Whole Body X-Ray)", "Babygram", "تصوير كامل"]'>
                                                <i class="fas fa-child me-1 opacity-75"></i>
                                                <strong>تصوير كامل Babygram</strong>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- 2. حقل البحث الذكي بنمط الفلترة الفورية المباشرة -->
                                    <div class="mb-3 position-relative">
                                        <div class="input-group shadow-sm">
                                            <span class="input-group-text bg-info text-white">
                                                <i class="fas fa-search"></i>
                                            </span>
                                            <input type="text" 
                                                   id="docRadSearchInput" 
                                                   class="form-control form-control-lg fs-6" 
                                                   placeholder="ابحث عن فحص الأشعة أو السونار لتصفية القائمة فوراً..."
                                                   autocomplete="off">
                                            <button type="button" class="btn btn-outline-secondary d-none" id="docRadClearSearchBtn" title="مسح البحث">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- 3. صينية الفحوصات المختارة حالياً (Selected Chips Tray) -->
                                    <div id="docRadSelectedTray" class="mb-3 p-3 bg-white rounded-3 border d-none">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="small fw-bold text-info">
                                                <i class="fas fa-check-circle me-1"></i> الفحوصات المختارة للإرسال (<span class="doc-rad-selected-count">0</span>):
                                            </span>
                                            <button type="button" class="btn btn-link btn-sm text-danger p-0 text-decoration-none" id="docRadClearAllBtn">
                                                <i class="fas fa-trash-alt me-1"></i> إفراغ الكل
                                            </button>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2" id="docRadChipsContainer"></div>
                                    </div>

                                    <!-- 3.5 حقل ملاحظات وتوجيهات الطبيب لقسم الأشعة -->
                                    <div class="mb-3 p-2 bg-light bg-opacity-75 rounded-3 border border-info-subtle">
                                        <div class="d-flex align-items-center justify-content-between mb-1">
                                            <label for="docRadDoctorNotes" class="form-label small fw-bold text-dark mb-0">
                                                <i class="fas fa-comment-medical text-info me-1"></i> ملاحظات وتوجيهات الطبيب لقسم الأشعة:
                                            </label>
                                            <span class="text-muted" style="font-size: 0.72rem;"><i class="fas fa-info-circle me-1"></i>تظهر مباشرة لفني الأشعة في شاشة الفحص وطابور العمل</span>
                                        </div>
                                        <textarea class="form-control form-control-sm bg-white" 
                                                  id="docRadDoctorNotes" 
                                                  name="doctor_notes" 
                                                  rows="2" 
                                                  placeholder="اكتب التوجيه السريري أو سبب الفحص (مثل: أشعة نقالة داخل الحاضنة، تفقد أنبوب التنفس ETT، الشك بـ NEC، إلخ)..." 
                                                  style="resize: vertical;"></textarea>
                                    </div>

                                    <!-- الأولوية المطلوبة -->
                                    <div class="mb-3 p-2 bg-white rounded-3 border">
                                        <label class="form-label small fw-bold text-dark mb-1">
                                            <i class="fas fa-stopwatch me-1 text-warning"></i> أولوية وسرعة الفحص الشعاعي:
                                        </label>
                                        <div class="d-flex gap-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="priority" id="radPriNormal" value="normal">
                                                <label class="form-check-label small" for="radPriNormal">عادي (Normal)</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="priority" id="radPriUrgent" value="urgent" checked>
                                                <label class="form-check-label small text-warning fw-bold" for="radPriUrgent">عاجل (Urgent)</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="priority" id="radPriStat" value="stat">
                                                <label class="form-check-label small text-danger fw-bold" for="radPriStat">🚨 فوري طارئ (STAT)</label>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- 4. تبويبات تصفية الأقسام والتصوير -->
                                    @php
                                        $radCatMap = [
                                            'xray' => '🩻 أشعة سينية (X-Ray)',
                                            'x-ray' => '🩻 أشعة سينية (X-Ray)',
                                            'x_ray' => '🩻 أشعة سينية (X-Ray)',
                                            'أشعة' => '🩻 أشعة سينية (X-Ray)',
                                            'اشعة' => '🩻 أشعة سينية (X-Ray)',
                                            'mri' => '🧲 رنين مغناطيسي (MRI)',
                                            'رنين' => '🧲 رنين مغناطيسي (MRI)',
                                            'رنين مغناطيسي' => '🧲 رنين مغناطيسي (MRI)',
                                            'ct' => '🌀 مفراس حلزوني (CT Scan)',
                                            'ct scan' => '🌀 مفراس حلزوني (CT Scan)',
                                            'ct_scan' => '🌀 مفراس حلزوني (CT Scan)',
                                            'مفراس' => '🌀 مفراس حلزوني (CT Scan)',
                                            'ultrasound' => '🔊 السونار والدوبلر (Ultrasound & Doppler)',
                                            'u/s' => '🔊 السونار والدوبلر (Ultrasound & Doppler)',
                                            'us' => '🔊 السونار والدوبلر (Ultrasound & Doppler)',
                                            'سونار' => '🔊 السونار والدوبلر (Ultrasound & Doppler)',
                                            'doppler' => '🔊 السونار والدوبلر (Ultrasound & Doppler)',
                                            'دوبلر' => '🔊 السونار والدوبلر (Ultrasound & Doppler)',
                                            'echo' => '❤️ إيكو قلب (Echo)',
                                            'إيكو' => '❤️ إيكو قلب (Echo)',
                                            'ايكو' => '❤️ إيكو قلب (Echo)',
                                        ];

                                        $radGrouped = $radiologyTypes->groupBy(function($r) use ($radCatMap) {
                                            $rawCat = mb_strtolower(trim($r->main_category ?? ''));
                                            $rawSub = mb_strtolower(trim($r->subcategory ?? ''));
                                            $rawName = mb_strtolower(trim($r->name ?? ''));

                                            if (str_contains($rawCat, 'سونار') || str_contains($rawSub, 'سونار') || str_contains($rawName, 'سونار') || 
                                                str_contains($rawCat, 'ultrasound') || str_contains($rawName, 'ultrasound') || 
                                                str_contains($rawCat, 'doppler') || str_contains($rawName, 'doppler') || 
                                                str_contains($rawCat, 'دوبلر') || str_contains($rawName, 'دوبلر') || 
                                                str_contains($rawName, 'u/s') || str_contains($rawName, 'sonar')) {
                                                return '🔊 السونار والدوبلر (Ultrasound & Doppler)';
                                            }

                                            if (str_contains($rawCat, 'رنين') || str_contains($rawSub, 'رنين') || str_contains($rawName, 'رنين') || str_contains($rawCat, 'mri') || str_contains($rawName, 'mri')) {
                                                return '🧲 رنين مغناطيسي (MRI)';
                                            }

                                            if (str_contains($rawCat, 'مفراس') || str_contains($rawSub, 'مفراس') || str_contains($rawName, 'مفراس') || str_contains($rawCat, 'ct') || str_contains($rawName, 'ct')) {
                                                return '🌀 مفراس حلزوني (CT Scan)';
                                            }

                                            if (str_contains($rawCat, 'إيكو') || str_contains($rawSub, 'إيكو') || str_contains($rawName, 'إيكو') || str_contains($rawCat, 'echo') || str_contains($rawName, 'echo')) {
                                                return '❤️ إيكو قلب (Echo)';
                                            }

                                            return $radCatMap[$rawCat] ?? ($r->main_category ?: ($r->subcategory ?: '🩻 أشعة سينية (X-Ray)'));
                                        });
                                    @endphp

                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom">
                                        <div class="d-flex align-items-center gap-1 overflow-x-auto" id="docRadCategoryPills" style="white-space: nowrap;">
                                            <button type="button" class="btn btn-sm btn-info text-white rounded-pill px-3 py-1 doc-rad-cat-pill active" data-category="ALL">
                                                الكل <span class="badge bg-white text-info ms-1">{{ $radiologyTypes->count() }}</span>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 py-1 doc-rad-cat-pill" data-category="SELECTED_ONLY" id="docRadFilterSelectedBtn">
                                                <i class="fas fa-check-circle me-1"></i> المختارة فقط <span class="badge bg-success-subtle text-success ms-1 doc-rad-selected-count">0</span>
                                            </button>
                                            @foreach($radGrouped as $category => $types)
                                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 py-1 doc-rad-cat-pill" data-category="{{ $category }}">
                                                    {{ $category }} <span class="badge bg-secondary-subtle text-secondary ms-1">{{ $types->count() }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>

                                    <!-- 5. شبكة بطاقات فحوصات الأشعة (Compact Grid) -->
                                    <div id="docRadTestsGridContainer" style="max-height: 420px; overflow-y: auto; padding-right: 4px;">
                                        <div class="row g-2" id="docRadItemsGrid">
                                            <div id="docRadNoFilterResults" class="col-12 text-center py-4 text-muted d-none">
                                                <i class="fas fa-filter fa-2x mb-2 text-secondary opacity-50"></i>
                                                <p class="mb-0 fw-semibold">لا توجد فحوصات مطابقة للفلتر المحدد.</p>
                                            </div>
                                            @foreach($radiologyTypes as $type)
                                                @php
                                                    $rawCat = mb_strtolower(trim($type->main_category ?? ''));
                                                    $rawSub = mb_strtolower(trim($type->subcategory ?? ''));
                                                    $rawName = mb_strtolower(trim($type->name ?? ''));

                                                    if (str_contains($rawCat, 'سونار') || str_contains($rawSub, 'سونار') || str_contains($rawName, 'سونار') || 
                                                        str_contains($rawCat, 'ultrasound') || str_contains($rawName, 'ultrasound') || 
                                                        str_contains($rawCat, 'doppler') || str_contains($rawName, 'doppler') || 
                                                        str_contains($rawCat, 'دوبلر') || str_contains($rawName, 'دوبلر') || 
                                                        str_contains($rawName, 'u/s') || str_contains($rawName, 'sonar')) {
                                                        $radCat = '🔊 السونار والدوبلر (Ultrasound & Doppler)';
                                                    } elseif (str_contains($rawCat, 'رنين') || str_contains($rawSub, 'رنين') || str_contains($rawName, 'رنين') || str_contains($rawCat, 'mri') || str_contains($rawName, 'mri')) {
                                                        $radCat = '🧲 رنين مغناطيسي (MRI)';
                                                    } elseif (str_contains($rawCat, 'مفراس') || str_contains($rawSub, 'مفراس') || str_contains($rawName, 'مفراس') || str_contains($rawCat, 'ct') || str_contains($rawName, 'ct')) {
                                                        $radCat = '🌀 مفراس حلزوني (CT Scan)';
                                                    } elseif (str_contains($rawCat, 'إيكو') || str_contains($rawSub, 'إيكو') || str_contains($rawName, 'إيكو') || str_contains($rawCat, 'echo') || str_contains($rawName, 'echo')) {
                                                        $radCat = '❤️ إيكو قلب (Echo)';
                                                    } else {
                                                        $radCat = $radCatMap[$rawCat] ?? ($type->main_category ?: ($type->subcategory ?: '🩻 أشعة سينية (X-Ray)'));
                                                    }
                                                @endphp
                                                <div class="col-md-6 col-12 doc-rad-col" 
                                                     data-type-name="{{ strtolower($type->name) }}"
                                                     data-type-code="{{ strtolower($type->code ?? '') }}"
                                                     data-category="{{ $radCat }}"
                                                     data-id="{{ $type->id }}">
                                                    <label for="nicu_inline_rad_{{ $type->id }}" 
                                                           class="doc-rad-card p-2 rounded-3 border bg-white d-flex align-items-center justify-content-between h-100 mb-0 w-100 user-select-none" 
                                                           style="cursor: pointer; transition: all 0.15s ease;">
                                                        <div class="d-flex align-items-center gap-2 flex-grow-1 overflow-hidden">
                                                            <input class="form-check-input doc-rad-chk flex-shrink-0 m-0" 
                                                                   type="checkbox" 
                                                                   name="radiology_types[]" 
                                                                   value="{{ $type->name }}" 
                                                                   id="nicu_inline_rad_{{ $type->id }}" 
                                                                   data-type-id="{{ $type->id }}"
                                                                   data-type-name="{{ $type->name }}"
                                                                   data-type-code="{{ $type->code ?? '' }}"
                                                                   data-type-category="{{ $radCat }}"
                                                                   data-type-price="{{ (float)$type->price }}"
                                                                   style="cursor: pointer; width: 1.1em; height: 1.1em;">
                                                            <div class="text-truncate">
                                                                <div class="d-flex align-items-center gap-1">
                                                                    <span class="fw-semibold text-dark small text-truncate d-block" title="{{ $type->name }}">{{ $type->name }}</span>
                                                                </div>
                                                                <div class="d-flex align-items-center gap-1">
                                                                    @if($type->code)
                                                                        <span class="badge bg-light text-muted border px-1 py-0 font-monospace" style="font-size: 0.68rem;">{{ $type->code }}</span>
                                                                    @endif
                                                                    <span class="text-muted" style="font-size: 0.68rem;">{{ Str::limit($radCat, 20) }}</span>
                                                                    <span class="badge bg-light text-info border px-1 py-0" style="font-size: 0.68rem;">{{ number_format((float)$type->price) }} د.ع</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <span class="doc-rad-check-icon text-info ms-1 d-none">
                                                            <i class="fas fa-check-circle"></i>
                                                        </span>
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <div class="mt-3">
                                        <button type="submit" id="btnSubmitNicuRadBottom" class="btn btn-info text-white w-100 fw-bold shadow-sm py-2">
                                            <i class="fas fa-paper-plane me-1"></i> إرسال طلب الفحوصات الشعاعية (<span class="doc-rad-selected-count">0</span>)
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        @else
                            <div class="col-12 mb-2">
                                <div class="alert alert-secondary py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                                    <i class="fas fa-lock text-secondary"></i>
                                    <span><strong>طلب فحوصات الأشعة مقفل:</strong> تم تسجيل خروج الطفل وأرشفة إضبارته الطبية. تقارير الأشعة والتصوير السابقة متاحة أدناه.</span>
                                </div>
                            </div>
                        @endif

                        <!-- عمود عرض ومتابعة تقارير الأشعة والسونار بنمط محطة الطبيب -->
                        <div class="{{ $isDischarged ? 'col-12' : 'col-xl-6 col-lg-12' }}">
                            @php
                                $radRequests = $reservation->medicalRequests->where('type', 'radiology')->sortByDesc('id');
                                $legacyRadOrders = $reservation->medicalOrders->where('order_type', 'radiology')->filter(function($o) {
                                    return empty($o->order_group_id) || !str_starts_with($o->order_group_id, 'REQ-');
                                });
                            @endphp
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h6 class="fw-bold text-dark mb-0">
                                    <i class="fas fa-x-ray text-info me-1"></i>
                                    سجل ومتابعة طلبات الأشعة والسونار (Radiology & Ultrasound)
                                </h6>
                                <span class="badge bg-light text-info border">
                                    الطلبات: {{ $radRequests->count() + ($legacyRadOrders->count() > 0 ? $legacyRadOrders->count() : 0) }}
                                </span>
                            </div>

                            @forelse($radRequests as $medRequest)
                                @php
                                    $reqDetails = is_string($medRequest->details) ? json_decode($medRequest->details, true) : ($medRequest->details ?? []);
                                    $isCompleted = ($medRequest->status === 'completed');
                                    $isInProgress = ($medRequest->status === 'in_progress');
                                    $isCancelled = ($medRequest->status === 'cancelled' || $medRequest->payment_status === 'cancelled');
                                    $priority = $medRequest->priority ?? ($reqDetails['priority'] ?? 'normal');
                                    $doctorNotes = $reqDetails['doctor_notes'] ?? null;
                                    
                                    // استخراج مسميات الفحوصات المطلوبة
                                    $radNames = $medRequest->radiology_names;
                                    if (empty($radNames) && !empty($reqDetails['radiology_names'])) {
                                        $radNames = $reqDetails['radiology_names'];
                                    }
                                    if (empty($radNames) && !empty($medRequest->description)) {
                                        $radNames = [str_replace('طلب أشعة وسونار خديج: ', '', $medRequest->description)];
                                    }

                                    // نتيجة وتقرير الأشعة
                                    $radResult = is_string($medRequest->result) ? json_decode($medRequest->result, true) : ($medRequest->result ?? []);
                                    if (!is_array($radResult) && !empty($medRequest->result)) {
                                        $radResult = ['findings' => (string)$medRequest->result];
                                    }
                                    $radFindings = $radResult['findings'] ?? $radResult['result_text'] ?? null;
                                    $radImpression = $radResult['impression'] ?? null;
                                    $radRecommendations = $radResult['recommendations'] ?? null;
                                    $radImages = $radResult['images'] ?? [];
                                    $radiologist = $radResult['radiologist'] ?? null;
                                    $radReportedAt = $radResult['reported_at'] ?? null;
                                @endphp

                                <div class="card border {{ $isCancelled ? 'border-danger-subtle bg-light bg-opacity-50' : '' }} rounded-3 mb-3 shadow-xs overflow-hidden">
                                    <!-- رأس الطلب -->
                                    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge {{ $isCancelled ? 'bg-secondary' : 'bg-info' }} text-white font-monospace">طلب #{{ $medRequest->id }}</span>
                                            <span class="badge bg-light text-dark border">{{ $medRequest->type_text }} ({{ $medRequest->subtype ?? 'عام' }})</span>
                                            <span class="text-muted small">
                                                <i class="fas fa-clock me-1"></i>{{ $medRequest->created_at->format('Y-m-d H:i') }}
                                            </span>
                                        </div>
                                        <div class="d-flex align-items-center gap-1.5 flex-wrap">
                                            @if($priority === 'stat')
                                                <span class="badge bg-danger text-white"><i class="fas fa-bolt me-1"></i>STAT طارئ جداً</span>
                                            @elseif($priority === 'urgent')
                                                <span class="badge bg-warning text-dark"><i class="fas fa-exclamation-triangle me-1"></i>عاجل</span>
                                            @else
                                                <span class="badge bg-secondary text-white">عادي</span>
                                            @endif

                                            <span class="badge bg-success-subtle text-success border border-success-subtle" title="مضمن ضمن الحساب المالي الموحد للحاضنة">
                                                <i class="fas fa-check-circle me-1"></i>حساب الحاضنة
                                            </span>

                                            @if($isCancelled)
                                                <span class="badge bg-danger text-white"><i class="fas fa-times-circle me-1"></i>ملغي</span>
                                            @elseif($isCompleted)
                                                <span class="badge bg-success text-white"><i class="fas fa-check-double me-1"></i>مكتمل ومعتمد</span>
                                            @elseif($isInProgress)
                                                <span class="badge bg-info text-dark"><i class="fas fa-spinner fa-spin me-1"></i>قيد الفحص</span>
                                            @else
                                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle"><i class="fas fa-hourglass-half me-1"></i>بانتظار الأشعة</span>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- شريط مسار ومراحل الطلب التفاعلي (Status Progress Stepper) -->
                                    <div class="px-3 py-2 bg-light-subtle border-bottom">
                                        <div class="d-flex align-items-center justify-content-between position-relative" style="font-size: 0.72rem;">
                                            <div class="position-absolute start-0 end-0 top-50 translate-middle-y border-top border-2" style="border-color: #dee2e6 !important; z-index: 1;"></div>
                                            
                                            <!-- المرحلة 1: طلب الطبيب -->
                                            <div class="position-relative text-center d-flex flex-column align-items-center bg-light-subtle px-1" style="z-index: 2;">
                                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                    <i class="fas fa-check"></i>
                                                </span>
                                                <span class="fw-semibold text-dark" style="font-size: 0.7rem;">طلب الطبيب</span>
                                            </div>

                                            <!-- المرحلة 2: القيد المالي -->
                                            <div class="position-relative text-center d-flex flex-column align-items-center bg-light-subtle px-1" style="z-index: 2;">
                                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                    <i class="fas fa-check"></i>
                                                </span>
                                                <span class="fw-semibold text-success" style="font-size: 0.7rem;">حساب الحاضنة</span>
                                            </div>

                                            <!-- المرحلة 3: قسم الأشعة والسونار -->
                                            <div class="position-relative text-center d-flex flex-column align-items-center bg-light-subtle px-1" style="z-index: 2;">
                                                @if($isCompleted)
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-check"></i>
                                                    </span>
                                                    <span class="fw-semibold text-success" style="font-size: 0.7rem;">أُنجز بالأشعة</span>
                                                @elseif($isInProgress)
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-info text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-spinner fa-spin"></i>
                                                    </span>
                                                    <span class="fw-bold text-info" style="font-size: 0.7rem;">قيد التصوير</span>
                                                @else
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-white text-muted mb-1 border" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-hourglass-start"></i>
                                                    </span>
                                                    <span class="text-muted" style="font-size: 0.7rem;">بالانتظار</span>
                                                @endif
                                            </div>

                                            <!-- المرحلة 4: التقرير الطبي -->
                                            <div class="position-relative text-center d-flex flex-column align-items-center bg-light-subtle px-1" style="z-index: 2;">
                                                @if($isCompleted)
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-success text-white mb-1 shadow-xs" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-file-medical-alt"></i>
                                                    </span>
                                                    <span class="fw-bold text-success" style="font-size: 0.7rem;">التقرير جاهز</span>
                                                @else
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center bg-white text-muted mb-1 border" style="width: 22px; height: 22px; font-size: 0.7rem;">
                                                        <i class="fas fa-file"></i>
                                                    </span>
                                                    <span class="text-muted" style="font-size: 0.7rem;">التقرير</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <!-- محتوى جسم البطاقة -->
                                    <div class="card-body p-3">
                                        <!-- جدول الفحوصات المطلوبة -->
                                        <div class="table-responsive rounded-2 border bg-white mb-2 shadow-2xs">
                                            <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.8rem;">
                                                <thead class="table-light text-muted" style="font-size: 0.72rem;">
                                                    <tr>
                                                        <th class="py-1 px-2 text-center" style="width: 28px;">#</th>
                                                        <th class="py-1 px-2">الفحص الشعاعي المطلوب</th>
                                                        <th class="py-1 px-2 text-center" style="width: 110px;">الحالة</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($radNames as $itemIdx => $rItem)
                                                        <tr>
                                                            <td class="text-muted font-monospace text-center py-1 px-2">{{ $itemIdx + 1 }}</td>
                                                            <td class="fw-semibold text-dark py-1 px-2">
                                                                <i class="fas fa-x-ray text-info me-1 opacity-75"></i> {{ $rItem }}
                                                            </td>
                                                            <td class="text-center py-1 px-2">
                                                                @if($isCancelled)
                                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 0.68rem;">ملغي</span>
                                                                @elseif($isCompleted)
                                                                    <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">مكتمل</span>
                                                                @elseif($isInProgress)
                                                                    <span class="badge bg-info-subtle text-dark border border-info-subtle" style="font-size: 0.68rem;">قيد التصوير</span>
                                                                @else
                                                                    <span class="badge bg-warning-subtle text-dark border border-warning-subtle" style="font-size: 0.68rem;">بالأشعة</span>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>

                                        @if($isCancelled)
                                            <div class="alert alert-danger py-2 px-3 small border-0 mb-2">
                                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-1">
                                                    <span><i class="fas fa-ban me-1"></i> <strong>الطلب ملغي:</strong> {{ $reqDetails['cancel_reason'] ?? 'تم إلغاء طلب الأشعة' }}</span>
                                                    <span class="text-muted" style="font-size: 0.72rem;">
                                                        بواسطة: {{ $reqDetails['cancelled_by_name'] ?? 'المستخدم' }} • {{ $reqDetails['cancelled_at'] ?? '' }}
                                                    </span>
                                                </div>
                                            </div>
                                        @endif

                                        @if($doctorNotes)
                                            <div class="small text-muted bg-light p-2 rounded mb-2 border">
                                                <i class="fas fa-comment-medical text-info me-1"></i> <strong>توجيهات الطبيب:</strong> {{ $doctorNotes }}
                                            </div>
                                        @endif

                                        <!-- تقرير الأشعة والسونار عند اكتماله -->
                                        @if($isCompleted && (!empty($radFindings) || !empty($radImpression) || count($radImages) > 0))
                                            <div class="card border border-info-subtle bg-info-subtle bg-opacity-10 rounded-3 mt-2 mb-0 shadow-xs">
                                                <div class="card-header bg-white py-1.5 px-3 border-bottom d-flex justify-content-between align-items-center">
                                                    <div class="d-flex align-items-center gap-1.5 text-info-emphasis">
                                                        <i class="fas fa-file-medical-alt fs-6"></i>
                                                        <strong class="small">تقرير نتائج الأشعة والتصوير السريري</strong>
                                                    </div>
                                                    @if($radiologist)
                                                        <span class="badge bg-light text-muted border" style="font-size: 0.7rem;">
                                                            <i class="fas fa-user-md me-1 text-primary"></i> أخصائي الأشعة: {{ $radiologist }}
                                                        </span>
                                                    @endif
                                                </div>
                                                <div class="card-body p-3 small">
                                                    @if(!empty($radFindings))
                                                        <div class="mb-2">
                                                            <span class="fw-bold text-dark d-block mb-1">
                                                                <i class="fas fa-microscope text-info me-1"></i> المشاهدات والنتائج (Findings):
                                                            </span>
                                                            <div class="p-2 bg-white rounded border text-dark" style="white-space: pre-line; line-height: 1.6;">{{ $radFindings }}</div>
                                                        </div>
                                                    @endif

                                                    @if(!empty($radImpression))
                                                        <div class="mb-2">
                                                            <span class="fw-bold text-primary d-block mb-1">
                                                                <i class="fas fa-clipboard-check me-1"></i> الانطباع التشخيصي (Impression):
                                                            </span>
                                                            <div class="p-2 bg-primary-subtle text-primary-emphasis rounded border border-primary-subtle fw-semibold" style="white-space: pre-line;">{{ $radImpression }}</div>
                                                        </div>
                                                    @endif

                                                    @if(!empty($radRecommendations))
                                                        <div class="mb-2">
                                                            <span class="fw-bold text-secondary d-block mb-1">
                                                                <i class="fas fa-comment-medical me-1"></i> التوصيات والملاحظات الإضافية:
                                                            </span>
                                                            <div class="p-2 bg-white rounded border text-muted" style="white-space: pre-line;">{{ $radRecommendations }}</div>
                                                        </div>
                                                    @endif

                                                    @if(is_array($radImages) && count($radImages) > 0)
                                                        <div class="mt-2 pt-2 border-top">
                                                            <span class="fw-bold text-dark d-block mb-1.5">
                                                                <i class="fas fa-images text-info me-1"></i> الصور والمرفقات الإشعاعية ({{ count($radImages) }}):
                                                            </span>
                                                            <div class="d-flex flex-wrap gap-2">
                                                                @foreach($radImages as $imgIndex => $imgPath)
                                                                    @php
                                                                        $imgUrl = asset('storage/' . $imgPath);
                                                                        $isPdf = str_ends_with(strtolower($imgPath), '.pdf');
                                                                    @endphp
                                                                    @if($isPdf)
                                                                        <a href="{{ $imgUrl }}" target="_blank" class="btn btn-xs btn-outline-info rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1">
                                                                            <i class="fas fa-file-pdf text-danger"></i>
                                                                            <span>ملف PDF #{{ $imgIndex + 1 }} ↗</span>
                                                                        </a>
                                                                    @else
                                                                        <a href="{{ $imgUrl }}" target="_blank" class="position-relative d-inline-block border rounded overflow-hidden shadow-xs" style="width: 75px; height: 75px;">
                                                                            <img src="{{ $imgUrl }}" alt="Radiology Image" style="width: 100%; height: 100%; object-fit: cover;">
                                                                            <span class="position-absolute bottom-0 start-0 w-100 bg-dark bg-opacity-75 text-white text-center py-0.5" style="font-size: 0.6rem;">معاينة ↗</span>
                                                                        </a>
                                                                    @endif
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>

                                            <!-- شريط الإجراءات والطباعة الرسمية للأشعة -->
                                            <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top flex-wrap gap-2">
                                                <div>
                                                    <a href="{{ route('radiology-staff.print', $medRequest->id) }}" target="_blank" class="btn btn-sm btn-info text-white fw-bold shadow-xs">
                                                        <i class="fas fa-print me-1"></i> طباعة التقرير الشعاعي الرسمي (A5)
                                                    </a>
                                                    <a href="{{ route('radiology-staff.show', $medRequest->id) }}" class="btn btn-sm btn-outline-secondary ms-1">
                                                        <i class="fas fa-external-link-alt me-1"></i> فتح في قسم الأشعة
                                                    </a>
                                                </div>
                                                @if($radReportedAt)
                                                    <span class="text-muted small">
                                                        <i class="fas fa-calendar-check me-1"></i> تاريخ التقرير: {{ $radReportedAt }}
                                                    </span>
                                                @endif
                                            </div>
                                        @elseif($isCompleted)
                                            <!-- تقرير منجز بدون حقول مفصلة -->
                                            <div class="alert alert-success mt-2 mb-0 py-2 px-3 small">
                                                <i class="fas fa-check-circle me-1"></i> تم إنجاز الفحص الشعاعي من قبل الكادر المركزي.
                                                <a href="{{ route('radiology-staff.print', $medRequest->id) }}" target="_blank" class="btn btn-xs btn-outline-success ms-2">
                                                    <i class="fas fa-print me-1"></i> طباعة التقرير
                                                </a>
                                            </div>
                                        @elseif($isCancelled)
                                            <!-- شريط الحالة عند الإلغاء -->
                                            <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top flex-wrap gap-2 text-danger">
                                                <span class="small fw-semibold">
                                                    <i class="fas fa-ban me-1"></i> أُلغي هذا الطلب وأُزيل نهائياً من طابور فحص الأشعة ومطالبات الكاشير.
                                                </span>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">ملغي</span>
                                            </div>
                                        @else
                                            <!-- شريط الحالة أثناء الانتظار -->
                                            <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top flex-wrap gap-2">
                                                <span class="text-muted small">
                                                    <i class="fas fa-clock me-1 text-warning"></i> الطلب مرسل وبانتظار إجراء الفحص وكتابة التقرير في قسم الأشعة والسونار
                                                </span>
                                                <div class="d-flex align-items-center gap-1.5">
                                                    <a href="{{ route('radiology-staff.show', $medRequest->id) }}" class="btn btn-xs btn-outline-info py-1 px-2.5 shadow-xs" style="font-size: 0.75rem;">
                                                        <i class="fas fa-x-ray me-1"></i> فتح محطة التقرير الشعاعي ↗
                                                    </a>
                                                    @if(! $isDischarged)
                                                        <button type="button" 
                                                                class="btn btn-xs btn-outline-danger py-1 px-2 shadow-xs fw-semibold" 
                                                                style="font-size: 0.75rem;"
                                                                onclick="openCancelNicuReqModal({{ $medRequest->id }}, '{{ addslashes($medRequest->description) }}')">
                                                            <i class="fas fa-times me-1"></i> إلغاء الطلب
                                                        </button>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                @if($legacyRadOrders->isEmpty())
                                    <div class="card border-0 bg-light p-4 text-center rounded-3">
                                        <i class="fas fa-x-ray fa-3x mb-2 text-muted opacity-25"></i>
                                        <p class="text-muted mb-0">لا توجد طلبات أشعة أو سونار مسجلة بعد لهذا الطفل الخديج.</p>
                                    </div>
                                @endif
                            @endforelse

                            <!-- عرض السجلات القديمة السابقة إن وجدت لحفظ الأرشيف -->
                            @if($legacyRadOrders->isNotEmpty())
                                <div class="mt-3 pt-3 border-top">
                                    <h6 class="text-muted small fw-bold mb-2">
                                        <i class="fas fa-history me-1"></i> سجلات الأشعة الفردية السابقة (الأرشيف):
                                    </h6>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle border text-center small mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th class="text-start">اسم الفحص الشعاعي</th>
                                                    <th>الأولوية</th>
                                                    <th>التقرير</th>
                                                    <th>الحالة</th>
                                                    <th>إجراء</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($legacyRadOrders as $ord)
                                                    <tr>
                                                        <td class="text-start fw-semibold text-info">{{ $ord->item_name }}</td>
                                                        <td><span class="badge bg-secondary">{{ $ord->priority }}</span></td>
                                                        <td>{{ Str::limit($ord->result, 40) ?? 'بانتظار التقرير' }}</td>
                                                        <td><span class="badge bg-{{ $ord->status == 'completed' ? 'success' : 'secondary' }}">{{ $ord->status == 'completed' ? 'تم الإنجاز' : 'قيد الانتظار' }}</span></td>
                                                        <td>
                                                            @if($ord->result)
                                                                <a href="{{ route('radiology-staff.nicu-orders.print', $ord) }}" target="_blank" class="btn btn-xs btn-outline-success py-0 px-2" style="font-size: 11px;">
                                                                    <i class="fas fa-print me-1"></i> طباعة
                                                                </a>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- تبويب 6: الوصفة والعلاج الدوائي (E-Prescriptions & Clinical RX) -->
                <div class="tab-pane fade {{ $currentActiveTab === 'prescriptionsPane' ? 'show active' : '' }}" id="prescriptionsPane">
                    <div class="row g-4">
                        @if(! $isDischarged)
                        <!-- عمود إنشاء وصياغة الوصفة الطبية -->
                        <div class="col-lg-5">
                            <div class="card border-0 bg-light p-3 rounded-3 shadow-xs">
                                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="bg-success text-white p-2 rounded-circle d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                            <i class="fas fa-prescription"></i>
                                        </div>
                                        <div>
                                            <h6 class="fw-bold text-success mb-0">الوصفة الطبية والعلاج</h6>
                                            <small class="text-muted" style="font-size: 11px;">تحديد الجرعات، التكرار، والمسار للخديج</small>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-1 flex-wrap">
                                        <button type="button" class="btn btn-sm btn-warning text-dark fw-bold" onclick="window.openNicuSavePkgModal()" title="حفظ الأدوية المكتوبة حالياً كباقة سريعة للخدج">
                                            <i class="fas fa-save me-1"></i> حفظ كباقة سريعة
                                        </button>
                                        <a href="{{ route('medicine-groups.index', ['department' => 'nicu']) }}" target="_blank" class="btn btn-sm btn-outline-primary" title="إدارة باقات أدوية الخدج">
                                            <i class="fas fa-cog me-1"></i> إدارة الباقات
                                        </a>
                                        <a href="{{ route('nicu.print.prescription', $reservation) }}" target="_blank" class="btn btn-sm btn-outline-success">
                                            <i class="fas fa-print me-1"></i> طباعة RX
                                        </a>
                                    </div>
                                </div>

                                <!-- شريط باقات أدوية الخدج المفضلة والسريعة (عامة للقسم + خاصة بالطبيب/المقيم) -->
                                <div id="nicuQuickPkgWrapper" class="mb-3 p-2 bg-white rounded-3 border" style="{{ (isset($nicuMedicineGroups) && $nicuMedicineGroups->isNotEmpty()) ? '' : 'display:none;' }}">
                                    <div class="d-flex align-items-center justify-content-between mb-1.5 flex-wrap gap-1">
                                        <span class="small fw-bold text-dark d-flex align-items-center gap-1">
                                            <i class="fas fa-bolt text-warning"></i> باقاتي السريعة للخدج (⭐ تثبيت بالصدارة | نقرة لإدراج الباقة بالوصفة 🔥)
                                        </span>
                                        <a href="{{ route('medicine-groups.index', ['department' => 'nicu']) }}" target="_blank" class="text-decoration-none small text-muted">
                                            <i class="fas fa-cog me-1"></i> إدارة الباقات
                                        </a>
                                    </div>
                                    <div id="nicuQuickPkgContainer" class="d-flex flex-wrap gap-2 py-1 align-items-center">
                                        @if(isset($nicuMedicineGroups) && $nicuMedicineGroups->isNotEmpty())
                                            @foreach($nicuMedicineGroups as $pkg)
                                                @php $pkgMeds = $pkg->formatted_medications; @endphp
                                                <div class="nicu-pkg-chip-item d-inline-flex align-items-center btn btn-sm {{ $pkg->is_starred ? 'btn-warning border-warning text-dark fw-bold shadow-sm' : ($pkg->is_public ? 'btn-outline-primary border-primary' : 'btn-outline-success border-success') }} rounded-pill p-1 pe-3 transition-all"
                                                     data-id="{{ $pkg->id }}"
                                                     data-is-starred="{{ $pkg->is_starred ? '1' : '0' }}"
                                                     data-usage="{{ $pkg->usage_count ?? 0 }}"
                                                     data-meds='@json($pkgMeds)'
                                                     data-pkg-name="{{ $pkg->name }}"
                                                     title="نقرة لإدراج أدوية الباقة | اضغط النجمة للتثبيت بالصدارة ⭐">
                                                    <button type="button"
                                                            class="btn btn-sm btn-link p-0 me-2 text-decoration-none nicu-pkg-star-btn {{ $pkg->is_starred ? 'text-warning' : 'text-muted opacity-50' }}"
                                                            onclick="event.stopPropagation(); window.toggleNicuPkgStar(this, {{ $pkg->id }});"
                                                            title="{{ $pkg->is_starred ? 'إلغاء التثبيت' : 'تثبيت في الصدارة ⭐' }}">
                                                        <i class="{{ $pkg->is_starred ? 'fas fa-star text-dark' : 'far fa-star' }} fs-6"></i>
                                                    </button>
                                                    <span class="nicu-pkg-content-click d-inline-flex align-items-center cursor-pointer" onclick="window.applyNicuMedPkg(this.closest('.nicu-pkg-chip-item'), {{ $pkg->id }})">
                                                        @if($pkg->is_public)
                                                            <i class="fas fa-hospital {{ $pkg->is_starred ? 'text-dark' : 'text-primary' }} me-1"></i>
                                                            <strong>{{ $pkg->name }}</strong>
                                                            <span class="badge {{ $pkg->is_starred ? 'bg-dark text-white' : 'bg-primary text-white' }} rounded-pill ms-1">{{ $pkgMeds->count() }} (عامة)</span>
                                                        @else
                                                            <i class="fas fa-layer-group {{ $pkg->is_starred ? 'text-dark' : 'text-success' }} me-1 opacity-75"></i>
                                                            <strong>{{ $pkg->name }}</strong>
                                                            <span class="badge {{ $pkg->is_starred ? 'bg-dark text-white' : 'bg-success-subtle text-success' }} rounded-pill ms-1">{{ $pkgMeds->count() }}</span>
                                                        @endif
                                                        @if(($pkg->usage_count ?? 0) > 0)
                                                            <span class="badge bg-light text-dark border rounded-pill ms-1 pkg-usage-badge font-monospace" style="font-size: 0.7rem;">
                                                                <i class="fas fa-fire text-danger"></i> <span class="usage-num">{{ $pkg->usage_count }}</span>
                                                            </span>
                                                        @endif
                                                    </span>
                                                </div>
                                            @endforeach
                                        @endif
                                    </div>
                                </div>

                                <form action="{{ route('nicu.prescriptions.store', $reservation) }}" method="POST" id="nicuPrescriptionForm">
                                    @csrf

                                    <!-- أدوية الوصفة الحالية ديناميكية -->
                                    <div id="prescriptionRowsContainer">
                                        <div class="card border bg-white p-2 mb-2 rounded-3 prescription-row" data-row="0">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <strong class="text-success small"><i class="fas fa-pills me-1"></i> الدواء #<span class="row-number">1</span></strong>
                                            </div>

                                            <div class="mb-2 position-relative">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label class="form-label small fw-bold text-dark mb-0">اسم الدواء:</label>
                                                    <span class="text-muted" style="font-size: 11px;">(اختر من الصيدلية أو اكتب أي دواء مخصص بحرية)</span>
                                                </div>
                                                <div class="input-group input-group-sm">
                                                    <span class="input-group-text bg-white"><i class="fas fa-capsules text-success"></i></span>
                                                    <input type="text" name="medications[0][name]" class="form-control med-name-input" placeholder="اكتب اسم الدواء التجاري أو العلمي أو التركيبة المخصصة..." autocomplete="off" required>
                                                </div>
                                                <div class="list-group position-absolute w-100 shadow-lg mt-1 med-autocomplete-menu" style="max-height: 200px; overflow-y: auto; display: none; z-index: 1060;"></div>
                                            </div>

                                            <div class="row g-2 mb-2">
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold mb-1">الجرعة (Dose):</label>
                                                    <input type="text" name="medications[0][dose]" class="form-control form-control-sm" placeholder="مثال: 50 mg أو 0.5 ml" required>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold mb-1">مسار الإعطاء:</label>
                                                    <select name="medications[0][route]" class="form-select form-select-sm">
                                                        <option value="وريدي IV">وريدي (IV)</option>
                                                        <option value="تسريب وريدي مستمر Infusion">تسريب وريدي مستمر</option>
                                                        <option value="فموي Oral">فموي (Oral)</option>
                                                        <option value="عضلي IM">عضلي (IM)</option>
                                                        <option value="استنشاق Nebulizer">استنشاق / رذاذ (Nebulizer)</option>
                                                        <option value="قطرات Drops">قطرات (Drops)</option>
                                                        <option value="موضعي Topical">موضعي (Topical)</option>
                                                    </select>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold mb-1">التكرار (Frequency):</label>
                                                    <select name="medications[0][frequency]" class="form-select form-select-sm">
                                                        <option value="كل 8 ساعات (TID)">كل 8 ساعات (TID)</option>
                                                        <option value="كل 12 ساعة (BID)">كل 12 ساعة (BID)</option>
                                                        <option value="مرة يومياً (OD)">مرة يومياً (OD)</option>
                                                        <option value="كل 6 ساعات (QID)">كل 6 ساعات (QID)</option>
                                                        <option value="عند اللزوم (PRN)">عند اللزوم (PRN)</option>
                                                        <option value="جرعة وحيدة Stat">جرعة وحيدة (Single Dose)</option>
                                                    </select>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold mb-1">عدد الأيام (لعداد Day X of Y):</label>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" name="medications[0][duration_days]" min="1" max="365" class="form-control form-control-sm med-duration-days-input" placeholder="مثال: 3 أو فارغ لمستمر">
                                                        <span class="input-group-text">يوم</span>
                                                    </div>
                                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, 3)">3</button>
                                                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, 5)">5</button>
                                                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, 7)">7</button>
                                                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, 10)">10</button>
                                                        <button type="button" class="btn btn-xs btn-outline-info py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, '')">مستمر</button>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mb-1">
                                                <label class="form-label small mb-1">تعليمات وتوجيهات الطبيب:</label>
                                                <input type="text" name="medications[0][instructions]" class="form-control form-control-sm" placeholder="مثال: يُعطى ببطء عبر مضخة المحاليل، يُحفظ بعيداً عن الضوء...">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <button type="button" class="btn btn-outline-success btn-sm fw-bold" id="btnAddMedicationRow">
                                            <i class="fas fa-plus me-1"></i> إضافة دواء آخر للوصفة
                                        </button>
                                        <span class="text-muted small" id="prescriptionRowsCount">دواء واحد مضاف</span>
                                    </div>

                                    <button type="submit" class="btn btn-success w-100 fw-bold shadow-sm">
                                        <i class="fas fa-save me-1"></i> اعتماد وحفظ الوصفة الطبية
                                    </button>
                                </form>
                            </div>
                        </div>
                        @else
                            <div class="col-12 mb-2">
                                <div class="alert alert-secondary py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                                    <i class="fas fa-lock text-secondary"></i>
                                    <span><strong>صرف وتعديل الوصفات مقفل:</strong> تم تسجيل خروج الطفل وأرشفة إضبارته الطبية. الوصفات الدوائية السابقة معروضة أدناه مع إمكانية طباعتها.</span>
                                </div>
                            </div>
                        @endif

                        <!-- جدول الأدوية الموصوفة للطفل -->
                        <div class="{{ $isDischarged ? 'col-12' : 'col-lg-7' }}">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h6 class="fw-bold text-dark mb-0">
                                    <i class="fas fa-pills text-success me-1"></i>
                                    سجل الأدوية الموصوفة للطفل (Active Prescriptions)
                                </h6>
                                <div class="d-flex gap-2">
                                    <span class="badge bg-light text-success border">
                                        الموصوف: {{ $reservation->medicalOrders->where('order_type', 'medication')->count() }}
                                    </span>
                                    <a href="{{ route('nicu.print.prescription', $reservation) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-print me-1"></i> طباعة الوصفة (RX)
                                    </a>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-hover align-middle border text-center small">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-start">اسم الدواء والعلاج</th>
                                            <th class="text-start">تفاصيل الجرعة والمسار والتعليمات</th>
                                            <th>أيام الاستخدام</th>
                                            <th>الحالة</th>
                                            <th>الطبيب الموصي</th>
                                            <th>وقت الوصف</th>
                                            @if(! $isDischarged)
                                                <th>إجراء</th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($reservation->medicalOrders->where('order_type', 'medication') as $ord)
                                            <tr>
                                                <td class="text-start fw-bold text-success">
                                                    <i class="fas fa-capsules text-muted me-1"></i>
                                                    {{ $ord->item_name }}
                                                </td>
                                                <td class="text-start small text-dark">
                                                    {{ $ord->instructions ?? '—' }}
                                                </td>
                                                <td>
                                                    <span class="badge {{ $ord->therapy_day_badge_class }} rounded-pill px-2.5 py-1 font-monospace">
                                                        {{ $ord->therapy_day_label }}
                                                        @if($ord->is_therapy_overdue)
                                                            ⚠️
                                                        @endif
                                                    </span>
                                                    <small class="d-block text-muted mt-0.5" style="font-size: 10px;">
                                                        {{ $ord->therapy_day_arabic }}
                                                    </small>
                                                </td>
                                                <td>
                                                    @if($ord->stopped_at)
                                                        <span class="badge bg-secondary">
                                                            <i class="fas fa-stop-circle me-1"></i> متوقف
                                                        </span>
                                                        <small class="d-block text-muted" style="font-size: 10px;">{{ $ord->stopped_at->format('d/m H:i') }}</small>
                                                    @else
                                                        <span class="badge bg-success">
                                                            <i class="fas fa-check me-1"></i> جاري / موصوف
                                                        </span>
                                                    @endif
                                                </td>
                                                <td class="text-muted small">
                                                    {{ optional($ord->orderedByUser)->name ?? 'طبيب الحاضنة' }}
                                                </td>
                                                <td class="text-muted small">
                                                    {{ $ord->ordered_at ? $ord->ordered_at->format('d/m H:i') : $ord->created_at->format('d/m H:i') }}
                                                </td>
                                                @if(! $isDischarged)
                                                <td>
                                                    <form action="{{ route('nicu.orders.stop', $ord) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-xs {{ $ord->stopped_at ? 'btn-outline-success' : 'btn-outline-danger' }} py-0.5 px-2" style="font-size: 11px;">
                                                            <i class="fas {{ $ord->stopped_at ? 'fa-play' : 'fa-stop' }} me-1"></i>
                                                            {{ $ord->stopped_at ? 'استئناف' : 'إيقاف' }}
                                                        </button>
                                                    </form>
                                                </td>
                                                @endif
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="{{ $isDischarged ? 6 : 7 }}" class="py-4 text-muted">
                                                    <i class="fas fa-pills fa-2x mb-2 d-block opacity-25"></i>
                                                    لا توجد وصفات أو أدوية مسجلة بعد لهذا الطفل.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- تبويب 7: التوصيات وخطة الرعاية وجداول المواعيد (Care Plan & Schedules) -->
                <div class="tab-pane fade {{ $currentActiveTab === 'careSchedulesPane' ? 'show active' : '' }}" id="careSchedulesPane">
                    <div class="row g-4">
                        @if(! $isDischarged)
                        <!-- نموذج إضافة التوصيات -->
                        <div class="col-lg-5">
                            <div class="card border-0 bg-light p-3 rounded-3 shadow-xs mb-3">
                                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="bg-warning text-dark p-2 rounded-circle d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                            <i class="fas fa-clipboard-list"></i>
                                        </div>
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0">إضافة توصية / جدول رعاية جديد</h6>
                                            <small class="text-muted" style="font-size: 11px;">جدولة مواعيد الرضاعة أو إعطاء العلاج الدوري</small>
                                        </div>
                                    </div>
                                    <span class="badge bg-warning text-dark small">طبيب / تمريض</span>
                                </div>

                                <div class="alert alert-info py-2 px-3 small mb-3 border-0 bg-info bg-opacity-10 text-info-emphasis" style="font-size: 11px;">
                                    <i class="fas fa-shield-alt me-1"></i>
                                    <strong>إجراء سريري داخلي للحاضنة:</strong> هذا النظام خاص بمواعيد رعاية الطفل والتنبيهات الحية فقط، ولا ينشئ أي التزامات على الصيدلية أو المخزن.
                                </div>

                                <!-- أزرار الاختيار السريع للنوع -->
                                <ul class="nav nav-pills nav-fill mb-3" id="scheduleTypePill" role="tablist">
                                    <li class="nav-item">
                                        <button class="nav-link {{ $currentActivePill === 'pill-feeding' ? 'active' : '' }} btn-sm fw-bold py-1" id="pill-feeding-tab" data-bs-toggle="pill" data-bs-target="#pill-feeding" type="button">
                                            <i class="fas fa-baby-bottle me-1"></i> جدول رضاعة
                                        </button>
                                    </li>
                                    <li class="nav-item">
                                        <button class="nav-link {{ $currentActivePill === 'pill-medication' ? 'active' : '' }} btn-sm fw-bold py-1" id="pill-medication-tab" data-bs-toggle="pill" data-bs-target="#pill-medication" type="button">
                                            <i class="fas fa-pills me-1"></i> جدول علاج دوائي
                                        </button>
                                    </li>
                                    <li class="nav-item">
                                        <button class="nav-link {{ $currentActivePill === 'pill-doctor-note' ? 'active' : '' }} btn-sm fw-bold py-1" id="pill-doctor-note-tab" data-bs-toggle="pill" data-bs-target="#pill-doctor-note" type="button">
                                            <i class="fas fa-user-md me-1 text-danger"></i> ملاحظة الاختصاص
                                        </button>
                                    </li>
                                </ul>

                                <div class="tab-content" id="scheduleTypeContent">
                                    <!-- نموذج الرضاعة -->
                                    <div class="tab-pane fade {{ $currentActivePill === 'pill-feeding' ? 'show active' : '' }}" id="pill-feeding">
                                        <form action="{{ route('nicu.care-schedules.store', $reservation) }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="type" value="feeding">

                                            <div class="mb-2">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label class="form-label small fw-bold mb-0">نوع الرضاعة / التغذية:</label>
                                                    @canany(['manage nicu services', 'manage nicu care plans'])
                                                        <a href="{{ route('nicu.milk-types.index') }}" target="_blank" class="small text-decoration-none text-muted" title="إدارة وإضافة أنواع الحليب">
                                                            <i class="fas fa-cog text-warning"></i> <span class="text-xs">إدارة أنواع الحليب</span>
                                                        </a>
                                                    @endcanany
                                                </div>
                                                <input type="text" name="title" class="form-control form-control-sm" placeholder="مثلاً: حليب أم EBM، حليب سيميلاك نيوشور..." list="quickFeedingTypes" required>
                                                <datalist id="quickFeedingTypes">
                                                    @if(isset($milkTypes) && $milkTypes->isNotEmpty())
                                                        @foreach($milkTypes as $mType)
                                                            <option value="{{ $mType->name }}">{{ $mType->category ? "({$mType->category})" : '' }}</option>
                                                        @endforeach
                                                    @else
                                                        <option value="حليب أم طبيعي (EBM)">
                                                        <option value="حليب خدج صناعي (Pre-term Formula)">
                                                        <option value="حليب سيميلاك نيوشور (Neosure)">
                                                        <option value="حليب ببتي جونيور قليل التحسس">
                                                        <option value="تغذية وريدية كاملة (TPN)">
                                                    @endif
                                                </datalist>
                                            </div>

                                            <div class="row g-2 mb-2">
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold">كمية الوجبة (مل):</label>
                                                    <input type="text" name="dose_or_amount" class="form-control form-control-sm" placeholder="مثال: 20 مل أو 35 CC" required>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold">طريقة الإعطاء (Route):</label>
                                                    <select name="route" class="form-select form-select-sm">
                                                        <option value="رضاعة بالزجاجة / المصاصة (Oral / Bottle)">رضاعة بالزجاجة (Oral)</option>
                                                        <option value="أنبوب أنفي معدي (NG Tube)">أنبوب أنفي معدي (NG Tube)</option>
                                                        <option value="أنبوب فموي معدي (OG Tube)">أنبوب فموي معدي (OG Tube)</option>
                                                        <option value="مضخة تغذية مستمرة (Infusion)">مضخة تغذية مستمرة</option>
                                                        <option value="وريدي (IV / TPN)">وريدي (IV / TPN)</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="row g-2 mb-2">
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold text-danger">التكرار (كل كم ساعة؟):</label>
                                                    <select name="interval_hours" class="form-select form-select-sm fw-bold border-danger-subtle" required>
                                                        <option value="2">كل ساعتين (q2h - 12 وجبة/يوم)</option>
                                                        <option value="3" selected>كل 3 ساعات (q3h - 8 وجبات/يوم)</option>
                                                        <option value="4">كل 4 ساعات (q4h - 6 وجبات/يوم)</option>
                                                        <option value="6">كل 6 ساعات (q6h - 4 وجبات/يوم)</option>
                                                    </select>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold">وقت أول وجبة:</label>
                                                    <input type="datetime-local" name="start_time" class="form-control form-control-sm" value="{{ now()->format('Y-m-d\TH:i') }}">
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label small">تعليمات سريرية وملاحظات الطبيب:</label>
                                                <textarea name="instructions" rows="2" class="form-control form-control-sm" placeholder="مثال: فحص بقايا المعدة قبل الوجبة، رفع الرأس 30 درجة، تجشؤ بعد الرضعة..."></textarea>
                                            </div>

                                            <button type="submit" class="btn btn-warning btn-sm w-100 fw-bold shadow-sm">
                                                <i class="fas fa-save me-1"></i> اعتماد جدول الرضاعة والتنبيهات
                                            </button>
                                        </form>
                                    </div>

                                    <!-- نموذج العلاج الدوائي -->
                                    <div class="tab-pane fade {{ $currentActivePill === 'pill-medication' ? 'show active' : '' }}" id="pill-medication">
                                        <form action="{{ route('nicu.care-schedules.store', $reservation) }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="type" value="medication">

                                            <div class="mb-2">
                                                <label class="form-label small fw-bold">اسم الدواء:</label>
                                                <input type="text" name="title" class="form-control form-control-sm" placeholder="اكتب اسم الدواء أو اختر من القائمة..." list="quickMedScheduleList" required>
                                                <datalist id="quickMedScheduleList">
                                                    @foreach($reservation->medicalOrders->where('order_type', 'medication') as $pMed)
                                                        <option value="{{ $pMed->item_name }}">من وصفة الطفل</option>
                                                    @endforeach
                                                    @foreach($medicines->take(200) as $med)
                                                        <option value="{{ $med->name }}">{{ $med->strength }}</option>
                                                    @endforeach
                                                </datalist>
                                            </div>

                                            <div class="row g-2 mb-2">
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold">الجرعة المحددة:</label>
                                                    <input type="text" name="dose_or_amount" class="form-control form-control-sm" placeholder="مثال: 50 mg أو 0.5 ml" required>
                                                </div>
                                                <div class="col-6">
                                                    <label class="form-label small fw-bold">مسار الإعطاء (Route):</label>
                                                    <select name="route" class="form-select form-select-sm">
                                                        <option value="وريدي (IV)">حقن وريدي (IV)</option>
                                                        <option value="تسريب وريدي مستمر (IV Infusion)">تسريب وريدي مستمر</option>
                                                        <option value="عضلي (IM)">حقن عضلي (IM)</option>
                                                        <option value="فموي (PO / Oral)">فموي (Oral / NG)</option>
                                                        <option value="استنشاق (Nebulizer)">استنشاق (Nebulizer)</option>
                                                        <option value="قطرات (Drops)">قطرات (Drops)</option>
                                                        <option value="تحت الجلد (SC)">تحت الجلد (SC)</option>
                                                        <option value="موضعي (Topical)">موضعي (Topical)</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="row g-2 mb-2">
                                                <div class="col-4">
                                                    <label class="form-label small fw-bold text-danger">التكرار (كل كم ساعة؟):</label>
                                                    <select name="interval_hours" class="form-select form-select-sm fw-bold border-danger-subtle" required>
                                                        <option value="4">كل 4 ساعات (q4h - 6 مرات/يوم)</option>
                                                        <option value="6">كل 6 ساعات (q6h - 4 مرات/يوم)</option>
                                                        <option value="8" selected>كل 8 ساعات (q8h - 3 مرات/يوم)</option>
                                                        <option value="12">كل 12 ساعة (q12h - مرتان/يوم)</option>
                                                        <option value="24">كل 24 ساعة (q24h - مرة يومياً)</option>
                                                        <option value="48">كل 48 ساعة (q48h - كل يومين)</option>
                                                    </select>
                                                </div>
                                                <div class="col-4">
                                                    <label class="form-label small fw-bold">المدة (أيام):</label>
                                                    <input type="number" name="duration_days" min="1" max="365" class="form-control form-control-sm" placeholder="مثال: 5">
                                                </div>
                                                <div class="col-4">
                                                    <label class="form-label small fw-bold">وقت أول جرعة:</label>
                                                    <input type="datetime-local" name="start_time" class="form-control form-control-sm" value="{{ now()->format('Y-m-d\TH:i') }}">
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label small">تعليمات سريرية وملاحظات الطبيب:</label>
                                                <textarea name="instructions" rows="2" class="form-control form-control-sm" placeholder="مثال: إعطاء المحلول ببطء خلال 30 دقيقة، مراقبة الكانيولا..."></textarea>
                                            </div>

                                            <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold shadow-sm">
                                                <i class="fas fa-save me-1"></i> اعتماد جدول الدواء والتنبيهات
                                            </button>
                                        </form>
                                    </div>

                                    <!-- نموذج ملاحظة وتوجيهات الطبيب الاختصاص -->
                                    <div class="tab-pane fade {{ $currentActivePill === 'pill-doctor-note' ? 'show active' : '' }}" id="pill-doctor-note">
                                        <form action="{{ route('nicu.doctor-notes.store', $reservation) }}" method="POST">
                                            @csrf
                                            <div class="alert alert-danger py-2 px-3 small mb-3 border-0 bg-danger bg-opacity-10 text-danger" style="font-size: 11px;">
                                                <i class="fas fa-exclamation-triangle me-1"></i>
                                                <strong>توجيهات الطبيب الاختصاص:</strong> يتم توثيق الملاحظة باسمك مع تاريخ وتوقيت فوري، وتثبيتها كأمر عاجل في رأس ملف الحاضنة.
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label small fw-bold text-dark">
                                                    <i class="fas fa-comment-medical text-danger me-1"></i> نص الملاحظة والتوجيه السريري: <span class="text-danger">*</span>
                                                </label>
                                                <textarea name="content" rows="4" class="form-control form-control-sm" placeholder="اكتب ملاحظتك السريرية أو الأوامر التمريضية المشددة هنا..." required></textarea>
                                            </div>

                                            <div class="row g-2 mb-3">
                                                <div class="col-6">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" name="is_urgent" id="chkUrgentNote" value="1" checked>
                                                        <label class="form-check-label small fw-bold text-danger" for="chkUrgentNote">
                                                            <i class="fas fa-bolt me-1"></i> أمر عاجل جداً (Urgent)
                                                        </label>
                                                    </div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" name="is_pinned" id="chkPinnedNote" value="1" checked>
                                                        <label class="form-check-label small fw-bold text-dark" for="chkPinnedNote">
                                                            <i class="fas fa-thumbtack me-1 text-warning"></i> تثبيت في رأس الملف
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>

                                            <button type="submit" class="btn btn-danger btn-sm w-100 fw-bold shadow-sm">
                                                <i class="fas fa-save me-1"></i> حفظ وتعميم ملاحظة الاختصاص
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @else
                            <div class="col-12 mb-2">
                                <div class="alert alert-secondary py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                                    <i class="fas fa-lock text-secondary"></i>
                                    <span><strong>توصيات وملاحظات الرعاية مقفلة:</strong> تم تسجيل خروج الطفل وأرشفة إضبارته الطبية. جداول الرعاية والتوجيهات السابقة متاحة للمطالعة فقط.</span>
                                </div>
                            </div>
                        @endif

                        <!-- جدول وقائمة التوصيات وجداول الرعاية الحالية -->
                        <div class="{{ $isDischarged ? 'col-12' : 'col-lg-7' }}">
                            <!-- قسم ملاحظات الطبيب الاختصاص السريرية -->
                            <div class="card border-0 bg-white shadow-xs rounded-3 p-3 mb-3 border border-danger-subtle">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <h6 class="fw-bold text-dark mb-0">
                                        <i class="fas fa-user-md text-danger me-1"></i>
                                        ملاحظات وتوجيهات الطبيب الاختصاص السريرية
                                    </h6>
                                    <span class="badge bg-danger text-white rounded-pill">{{ $reservation->doctorNotes->count() }} ملاحظة</span>
                                </div>
                                <div class="d-flex flex-column gap-2">
                                    @forelse($reservation->doctorNotes as $dNote)
                                        <div class="p-2.5 rounded-3 bg-light border d-flex justify-content-between align-items-start gap-2">
                                            <div class="flex-grow-1">
                                                <div class="d-flex align-items-center gap-1 mb-1">
                                                    <strong class="text-dark small">{{ optional($dNote->doctor)->name ?? 'طبيب اختصاص' }}</strong>
                                                    <span class="text-muted" style="font-size: 10px;">• {{ $dNote->created_at->format('Y-m-d H:i') }}</span>
                                                    @if($dNote->is_urgent)
                                                        <span class="badge bg-danger text-white" style="font-size: 10px;">عاجل</span>
                                                    @endif
                                                    @if($dNote->is_pinned)
                                                        <span class="badge bg-warning text-dark" style="font-size: 10px;"><i class="fas fa-thumbtack me-1"></i>مثبت</span>
                                                    @endif
                                                </div>
                                                <p class="text-dark small mb-0">{{ $dNote->content }}</p>
                                            </div>
                                            @if(! $isDischarged)
                                            <div class="d-flex align-items-center gap-1">
                                                <form action="{{ route('nicu.doctor-notes.toggle-pin', $dNote) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-xs btn-outline-secondary py-0.5 px-1.5" title="{{ $dNote->is_pinned ? 'إلغاء التثبيت' : 'تثبيت في رأس الملف' }}" style="font-size: 10px;">
                                                        <i class="fas fa-thumbtack {{ $dNote->is_pinned ? 'text-danger' : 'text-muted' }}"></i>
                                                    </button>
                                                </form>
                                                <form action="{{ route('nicu.doctor-notes.destroy', $dNote) }}" method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من حذف هذه الملاحظة؟');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-xs btn-outline-danger py-0.5 px-1.5" title="حذف" style="font-size: 10px;">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </form>
                                            </div>
                                            @endif
                                        </div>
                                    @empty
                                        <p class="text-muted small mb-0 text-center py-2">لا توجد ملاحظات اختصاص مسجلة حتى الآن.</p>
                                    @endforelse
                                </div>
                            </div>
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h6 class="fw-bold text-dark mb-0">
                                    <i class="fas fa-tasks text-primary me-1"></i>
                                    الجداول والتوصيات المعتمدة للطفل
                                </h6>
                                <span class="badge bg-light text-dark border">
                                    إجمالي التوصيات: {{ $reservation->careSchedules->count() }}
                                </span>
                            </div>

                            @forelse($reservation->careSchedules as $sched)
                                @php
                                    $isFeeding = $sched->type === 'feeding';
                                    $isDue = $sched->is_due;
                                    $isOverdue = $sched->is_overdue;
                                @endphp
                                <div class="card mb-3 border-0 shadow-xs {{ !$sched->is_active ? 'opacity-50 bg-light' : ($isOverdue ? 'border-start border-danger border-4' : ($isDue ? 'border-start border-warning border-4' : 'border-start border-success border-4')) }}">
                                    <div class="card-body p-3">
                                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="{{ $isFeeding ? 'bg-warning-subtle text-warning' : 'bg-primary-subtle text-primary' }} p-2 rounded-circle" style="width: 38px; height: 38px; text-align: center;">
                                                    <i class="{{ $sched->icon }}"></i>
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-dark fs-6">
                                                        {{ $sched->title }}
                                                        @if(! $isFeeding)
                                                            <span class="badge {{ $sched->therapy_day_badge_class }} ms-1 font-monospace" style="font-size: 11px;">
                                                                {{ $sched->therapy_day_label }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                    <small class="text-muted">
                                                        <span class="badge {{ $isFeeding ? 'bg-warning-subtle text-dark border border-warning-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' }} me-1">
                                                            {{ $sched->type_arabic }}
                                                        </span>
                                                        @if($sched->dose_or_amount)
                                                            <strong class="text-dark">{{ $sched->dose_or_amount }}</strong> •
                                                        @endif
                                                        <span>{{ $sched->route ?: 'مسار موصوف' }}</span>
                                                    </small>
                                                </div>
                                            </div>

                                            <div class="text-end">
                                                @if(!$sched->is_active)
                                                    <span class="badge bg-secondary">متوقف / ملغى</span>
                                                @elseif($isOverdue)
                                                    <span class="badge bg-danger py-1 px-2">
                                                        <i class="fas fa-exclamation-circle me-1"></i> متأخر ({{ $sched->due_human }})
                                                    </span>
                                                @elseif($isDue)
                                                    <span class="badge bg-warning text-dark py-1 px-2">
                                                        <i class="fas fa-bell me-1"></i> مستحق الآن
                                                    </span>
                                                @else
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle py-1 px-2">
                                                        <i class="fas fa-clock me-1"></i> القادم: {{ $sched->due_human }}
                                                    </span>
                                                @endif
                                                <div class="small text-muted font-monospace mt-1">كل {{ $sched->interval_hours }} ساعة</div>
                                            </div>
                                        </div>

                                        @if($sched->instructions)
                                            <div class="bg-light p-2 rounded mb-2 small text-dark border">
                                                <i class="fas fa-stethoscope text-primary me-1"></i>
                                                <strong>ملاحظات:</strong> {{ $sched->instructions }}
                                            </div>
                                        @endif

                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2 border-top">
                                            <small class="text-muted" style="font-size: 11px;">
                                                <i class="fas fa-calendar-alt me-1"></i>
                                                الموعد القادم: <strong>{{ $sched->next_due_at ? $sched->next_due_at->format('Y-m-d H:i') : '—' }}</strong>
                                                @if($sched->last_administered_at)
                                                    • آخر إعطاء: {{ $sched->last_administered_at->format('H:i') }}
                                                @endif
                                            </small>

                                            @if(! $isDischarged)
                                            <div class="d-flex gap-1 align-items-center">
                                                @if($sched->is_active)
                                                    <form action="{{ route('nicu.care-schedules.administer-quick', $sched) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-success fw-bold px-2 py-1 shadow-xs" title="توثيق الإعطاء الآن وتحديث الموعد القادم تلقائياً">
                                                            <i class="fas fa-check-circle me-1"></i> توثيق الإعطاء الآن
                                                        </button>
                                                    </form>
                                                @endif

                                                <form action="{{ route('nicu.care-schedules.toggle', $sched) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary px-2 py-1" title="{{ $sched->is_active ? 'إيقاف التوصية' : 'إعادة تفعيل التوصية' }}">
                                                        <i class="fas {{ $sched->is_active ? 'fa-pause' : 'fa-play' }}"></i>
                                                    </button>
                                                </form>

                                                <form action="{{ route('nicu.care-schedules.destroy', $sched) }}" method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من حذف هذه التوصية؟');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger px-2 py-1" title="حذف التوصية">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </form>
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="card border-0 bg-light p-4 text-center text-muted rounded-3">
                                    <i class="fas fa-clipboard-list fa-3x mb-2 text-secondary opacity-50"></i>
                                    <h6>لا توجد خطة رعاية أو توصيات مجدولة للطفل حتى الآن</h6>
                                    <p class="small mb-0">يمكن للطبيب أو التمريض إضافة جدول الرضاعة أو جداول إعطاء العلاجات بالأوقات المحددة من النموذج المقابل.</p>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>

                <!-- تبويب الأرشيف والمرفقات الطبية للطفل (NICU Patient Attachments) -->
                <div class="tab-pane fade {{ $currentActiveTab === 'attachmentsPane' ? 'show active' : '' }}" id="attachmentsPane">
                    <div class="row g-4">
                        <!-- بطاقة حالة تعهد دخول الخدج الموقّع (ولي الأمر) -->
                        <div class="col-12">
                            <div class="card border-0 shadow-xs rounded-3 {{ $consentAttachment ? 'bg-success bg-opacity-10 border border-success-subtle' : 'bg-light border' }}">
                                <div class="card-body p-3 d-flex justify-content-between align-items-center flex-wrap gap-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded-circle d-flex align-items-center justify-content-center {{ $consentAttachment ? 'bg-success text-white' : 'bg-warning text-dark' }}" style="width: 44px; height: 44px;">
                                            <i class="fas {{ $consentAttachment ? 'fa-file-signature' : 'fa-print' }} fa-lg"></i>
                                        </div>
                                        <div>
                                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                                <h6 class="fw-bold mb-0 text-dark">تعهد دخول الخدج الموقّع (ولي أمر المريض)</h6>
                                                @if($consentAttachment)
                                                    <span class="badge bg-success">✓ مؤرشف وموقّع</span>
                                                @else
                                                    <span class="badge bg-secondary">غير مرفوع بعد (اختياري)</span>
                                                @endif
                                            </div>
                                            <small class="text-muted">
                                                ولي الأمر المعتمد: <strong>{{ $reservation->consent_guardian_name ?: 'غير محدد' }}</strong>
                                                @if($consentAttachment)
                                                    • رُفع بتاريخ {{ $consentAttachment->created_at->format('Y-m-d H:i') }}
                                                @endif
                                            </small>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <a href="{{ route('nicu.print.admission-consent', $reservation) }}" target="_blank" class="btn btn-sm btn-primary fw-bold shadow-xs">
                                            <i class="fas fa-print me-1"></i> طباعة التعهد (A4)
                                        </a>
                                        @if($consentAttachment)
                                            <button type="button" class="btn btn-sm btn-outline-success fw-bold" data-bs-toggle="modal" data-bs-target="#previewAttModal{{ $consentAttachment->id }}">
                                                <i class="fas fa-eye me-1"></i> معاينة التعهد
                                            </button>
                                            <a href="{{ route('nicu.attachments.download', $consentAttachment) }}" class="btn btn-sm btn-outline-secondary">
                                                <i class="fas fa-download me-1"></i> تحميل
                                            </a>
                                        @endif
                                        @if(! $isDischarged)
                                            <button type="button" class="btn btn-sm {{ $consentAttachment ? 'btn-outline-primary' : 'btn-warning text-dark fw-bold' }}" data-bs-toggle="modal" data-bs-target="#admissionConsentModal">
                                                <i class="fas fa-print me-1"></i> {{ $consentAttachment ? 'تحديث / مسح نسخة جديدة' : 'مسح بالسكانر / رفع ملف' }}
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if(! $isDischarged)
                        <!-- نموذج رفع مستند جديد -->
                        <div class="col-lg-4">
                            <div class="card border-0 bg-light p-3 rounded-3 shadow-xs mb-3">
                                <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="bg-primary text-white p-2 rounded-circle d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                            <i class="fas fa-file-upload"></i>
                                        </div>
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0">أرشفة ورفع مستند جديد</h6>
                                            <small class="text-muted" style="font-size: 11px;">إرفاق مستندات، تقارير، وصور للسجل الطبي</small>
                                        </div>
                                    </div>
                                    <span class="badge bg-primary text-white small">أرشيف</span>
                                </div>

                                <div class="alert alert-info py-2 px-3 small mb-3 border-0 bg-info bg-opacity-10 text-info-emphasis" style="font-size: 11px;">
                                    <i class="fas fa-info-circle me-1"></i>
                                    يتم حفظ المرفق في الإضبارة الطبية الدائمة للطفل، ويكون متاحاً للمعاينة والتحميل في أي وقت.
                                </div>

                                <form action="{{ route('nicu.attachments.store', $reservation) }}" method="POST" enctype="multipart/form-data">
                                    @csrf
                                    <input type="hidden" name="_active_tab" value="attachmentsPane">

                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-dark">
                                            <i class="fas fa-tag text-primary me-1"></i> اسم أو وصف المستند المرفق: <span class="text-danger">*</span>
                                        </label>
                                        <input type="text" name="title" class="form-control form-control-sm" placeholder="مثلاً: بيان الولادة، إحالة طبية، تخطيط قلب، تعهد الأب..." required>
                                        <small class="text-muted" style="font-size: 10px;">اكتب اسماً واضحاً يسهل التعرف عليه لاحقاً</small>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-dark">
                                            <i class="fas fa-paperclip text-primary me-1"></i> المسح بالسكانر أو اختيار ملف: <span class="text-danger">*</span>
                                        </label>
                                        <div class="d-flex gap-2 mb-2">
                                            <button type="button" class="btn btn-sm btn-primary flex-grow-1" id="scan_general_attachment_btn" onclick="scanNicuDocument('general_attachment')">
                                                <i class="fas fa-print me-1"></i> مسح بالسكانر
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary flex-grow-1" onclick="document.getElementById('general_attachment_file').click()">
                                                <i class="fas fa-upload me-1"></i> اختيار ملف
                                            </button>
                                        </div>
                                        <input type="file" name="file" id="general_attachment_file" class="d-none" accept=".pdf,.jpg,.jpeg,.png,.webp,.bmp" onchange="previewNicuUploadFile(this, 'general_attachment')">
                                        <textarea name="scanned_attachment" id="scanned_general_attachment" class="d-none"></textarea>
                                        <div id="preview_general_attachment" style="display: none;">
                                            <div class="alert alert-success py-1 px-2 d-flex justify-content-between align-items-center mb-1 small">
                                                <span id="text_general_attachment"><i class="fas fa-check-circle me-1"></i> تم تجهيز الملف</span>
                                                <button type="button" class="btn btn-xs btn-outline-danger py-0" onclick="clearNicuScan('general_attachment')"><i class="fas fa-times"></i></button>
                                            </div>
                                        </div>
                                        <small class="text-muted" style="font-size: 10px;">الملفات المسموحة: PDF، صور JPG/PNG (الحد الأقصى 10 ميجابايت)</small>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-dark">ملاحظات توضيحية (اختياري):</label>
                                        <textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="أي تفاصيل أو ملاحظات حول هذا المستند..."></textarea>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold shadow-sm">
                                        <i class="fas fa-cloud-upload-alt me-1"></i> رفع وأرشفة المستند الآن
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- جدول وقائمة المستندات والمرفقات المؤرشفة -->
                        @else
                            <div class="col-12 mb-2">
                                <div class="alert alert-secondary py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                                    <i class="fas fa-lock text-secondary"></i>
                                    <span><strong>رفع المرفقات مقفل:</strong> تم تسجيل خروج الطفل وأرشفة إضبارته الطبية. المستندات المرفقة السابقة متاحة للمعاينة والتحميل أدناه.</span>
                                </div>
                            </div>
                        @endif

                        <div class="{{ $isDischarged ? 'col-12' : 'col-lg-8' }}">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h6 class="fw-bold text-dark mb-0">
                                    <i class="fas fa-folder-open text-primary me-1"></i>
                                    أرشيف مستندات وملفات الطفل الخديج
                                </h6>
                                <span class="badge bg-light text-primary border">
                                    إجمالي المستندات: {{ $reservation->attachments->count() }}
                                </span>
                            </div>

                            @forelse($reservation->attachments as $att)
                                @php
                                    $isPdf = $att->isPdf();
                                    $isImg = $att->isImage();
                                    $attUrl = asset('storage/' . $att->file_path);
                                @endphp
                                <div class="card mb-3 border-0 shadow-xs">
                                    <div class="card-body p-3">
                                        <div class="d-flex justify-content-between align-items-start gap-3">
                                            <div class="d-flex align-items-start gap-3">
                                                <div class="p-2.5 rounded-3 {{ $isPdf ? 'bg-danger bg-opacity-10 text-danger' : ($isImg ? 'bg-info bg-opacity-10 text-info' : 'bg-primary bg-opacity-10 text-primary') }} d-flex align-items-center justify-content-center" style="width: 48px; height: 48px;">
                                                    @if($isPdf)
                                                        <i class="fas fa-file-pdf fa-2x"></i>
                                                    @elseif($isImg)
                                                        <i class="fas fa-file-image fa-2x"></i>
                                                    @else
                                                        <i class="fas fa-file fa-2x"></i>
                                                    @endif
                                                </div>
                                                <div>
                                                    <h6 class="fw-bold text-dark mb-1">{{ $att->title }}</h6>
                                                    <div class="d-flex align-items-center gap-2 small text-muted mb-1" style="font-size: 11px;">
                                                        <span class="font-monospace text-secondary"><i class="fas fa-paperclip me-1"></i>{{ $att->file_name }}</span>
                                                        <span>•</span>
                                                        <span>{{ $att->formattedSize() }}</span>
                                                        <span>•</span>
                                                        <span><i class="fas fa-clock me-1"></i>{{ $att->created_at->format('Y-m-d H:i') }}</span>
                                                        <span>•</span>
                                                        <span><i class="fas fa-user me-1"></i>{{ optional($att->uploader)->name ?? 'مستخدم' }}</span>
                                                    </div>
                                                    @if($att->notes)
                                                        <p class="small text-muted mb-0 bg-light p-1.5 px-2 rounded">{{ $att->notes }}</p>
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                                <button type="button" class="btn btn-sm btn-outline-primary py-1 px-2.5" data-bs-toggle="modal" data-bs-target="#previewAttModal{{ $att->id }}" title="معاينة المستند">
                                                    <i class="fas fa-eye me-1"></i> معاينة
                                                </button>
                                                <a href="{{ route('nicu.attachments.download', $att) }}" class="btn btn-sm btn-outline-success py-1 px-2.5" title="تحميل الملف">
                                                    <i class="fas fa-download me-1"></i> تحميل
                                                </a>
                                                @if(! $isDischarged)
                                                <form action="{{ route('nicu.attachments.destroy', $att) }}" method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من حذف هذا المستند المرفق نهائياً؟');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger py-1 px-2" title="حذف">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </form>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Modal معاينة المستند -->
                                <div class="modal fade" id="previewAttModal{{ $att->id }}" tabindex="-1">
                                    <div class="modal-dialog modal-xl modal-dialog-centered">
                                        <div class="modal-content" style="border-radius: 12px;">
                                            <div class="modal-header py-2.5 bg-light">
                                                <h6 class="modal-title fw-bold text-dark">
                                                    <i class="fas {{ $isPdf ? 'fa-file-pdf text-danger' : 'fa-file-image text-info' }} me-2"></i>
                                                    معاينة: {{ $att->title }}
                                                </h6>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body p-2 text-center bg-dark bg-opacity-10" style="min-height: 480px;">
                                                @if($isPdf)
                                                    <iframe src="{{ $attUrl }}" style="width: 100%; height: 600px; border: none; border-radius: 8px;"></iframe>
                                                @elseif($isImg)
                                                    <img src="{{ $attUrl }}" alt="{{ $att->title }}" class="img-fluid rounded shadow-sm" style="max-height: 600px;">
                                                @else
                                                    <div class="py-5 text-muted">
                                                        <i class="fas fa-file-download fa-4x mb-3 text-secondary"></i>
                                                        <h6>لا يمكن معاينة هذا النوع من الملفات مباشرة</h6>
                                                        <a href="{{ route('nicu.attachments.download', $att) }}" class="btn btn-primary">
                                                            <i class="fas fa-download me-1"></i> تحميل الملف
                                                        </a>
                                                    </div>
                                                @endif
                                            </div>
                                            <div class="modal-footer py-2 justify-content-between">
                                                <div class="small text-muted">
                                                    {{ $att->file_name }} • {{ $att->formattedSize() }} • رُفِع بواسطة: {{ optional($att->uploader)->name ?? 'مستخدم' }}
                                                </div>
                                                <div>
                                                    <a href="{{ $attUrl }}" target="_blank" class="btn btn-sm btn-outline-primary me-1">
                                                        <i class="fas fa-external-link-alt me-1"></i> فتح في علامة تبويب جديدة
                                                    </a>
                                                    <a href="{{ route('nicu.attachments.download', $att) }}" class="btn btn-sm btn-success me-1">
                                                        <i class="fas fa-download me-1"></i> تحميل
                                                    </a>
                                                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">إغلاق</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="card border-0 bg-light p-4 text-center text-muted rounded-3">
                                    <i class="fas fa-folder-open fa-3x mb-2 text-secondary opacity-50"></i>
                                    <h6>لا توجد مستندات أو ملفات مؤرشفة بعد لهذا الطفل الخديج</h6>
                                    <p class="small mb-0">يمكنك رفع أي مستندات مثل بيان الولادة، الإحالات الطبية، التقارير الخارجية، أو التعهدات من النموذج المقابل.</p>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>

                <!-- تبويب صرفيات ومستلزمات مخزن الخدج الفرعي (بدون أثر مالي على الفاتورة) -->
                <div class="tab-pane fade {{ $currentActiveTab === 'storeSuppliesPane' ? 'show active' : '' }}" id="storeSuppliesPane">
                    <div class="row g-4">
                        @if(! $isDischarged)
                        <div class="col-lg-5">
                            <div class="card border-0 bg-light p-3 rounded-3 shadow-xs">
                                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="bg-warning text-dark p-2 rounded-circle d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                                            <i class="fas fa-boxes"></i>
                                        </div>
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0">صرف مستلزمات من مخزن الخدج</h6>
                                            <small class="text-muted" style="font-size: 11px;">
                                                {{ $nicuStoreLocation?->name ?? 'مخزن الخدج' }} (مربوط بالمخزن الرئيسي)
                                            </small>
                                        </div>
                                    </div>
                                    <a href="{{ route('nicu-store.index') }}" target="_blank" class="btn btn-xs btn-outline-primary py-1 px-2">
                                        <i class="fas fa-warehouse me-1"></i> إدارة المخزن
                                    </a>
                                </div>

                                <div class="alert alert-success py-2 px-3 small mb-3 border-0 bg-success bg-opacity-10 text-success-emphasis" style="font-size: 11.5px;">
                                    <i class="fas fa-shield-alt me-1"></i>
                                    <strong>توثيق عهدة فقط بدون أثر مالي:</strong> يُخصم المستلزم المصروف من رصيد مخزن الخدج الفرعي ويُوثق في سجل الطفل دون إضافة أي مبالغ على فاتورة كاشير الخدج.
                                </div>

                                @if($nicuStockBatches->isNotEmpty())
                                    <form action="{{ route('nicu.store-dispense.store', $reservation) }}" method="POST">
                                        @csrf
                                        <div class="mb-2">
                                            <label class="form-label small fw-bold">المادة / المستلزم المتوفر بعهدة الخدج: <span class="text-danger">*</span></label>
                                            <select name="batch_id" class="form-select form-select-sm" required>
                                                <option value="">-- اختر المستلزم من مخزن الخدج --</option>
                                                @foreach($nicuStockBatches as $nBatch)
                                                    <option value="{{ $nBatch->id }}">
                                                        {{ $nBatch->product?->name ?? 'مادة' }} — متاح: {{ $nBatch->current_qty }} {{ $nBatch->product?->unit ?? 'وحدة' }} {{ $nBatch->expiry_date ? ' (صلاحية: '.\Carbon\Carbon::parse($nBatch->expiry_date)->format('Y-m-d').')' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="row g-2 mb-2">
                                            <div class="col-4">
                                                <label class="form-label small fw-bold">الكمية: <span class="text-danger">*</span></label>
                                                <input type="number" name="quantity" min="1" value="1" class="form-control form-control-sm" required>
                                            </div>
                                            <div class="col-8">
                                                <label class="form-label small fw-bold">ملاحظات الصرف (اختياري):</label>
                                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="مثال: تبديل كانيولا، أنبوب تغذية...">
                                            </div>
                                        </div>
                                        <button type="submit" class="btn btn-warning text-dark btn-sm w-100 fw-bold shadow-sm mt-1">
                                            <i class="fas fa-check-circle me-1"></i> صرف المستلزم وتوثيقه على الطفل
                                        </button>
                                    </form>
                                @else
                                    <div class="text-center py-4 bg-white rounded-3 border">
                                        <i class="fas fa-box-open fa-2x text-muted opacity-50 mb-2"></i>
                                        <p class="small text-muted mb-2">لا توجد مستلزمات متوفرة حالياً في رصيد مخزن الخدج.</p>
                                        @if($nicuStoreLocation)
                                            <a href="{{ route('stock-transfers.create', ['to_location_id' => $nicuStoreLocation->id]) }}" target="_blank" class="btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3">
                                                <i class="fas fa-plus-circle me-1"></i> طلب تعزيز من المخزن الرئيسي
                                            </a>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
                        @else
                            <div class="col-12 mb-2">
                                <div class="alert alert-secondary py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                                    <i class="fas fa-lock text-secondary"></i>
                                    <span><strong>صرف المستلزمات مقفل:</strong> تم تسجيل خروج الطفل وأرشفة إضبارته الطبية.</span>
                                </div>
                            </div>
                        @endif

                        <div class="{{ $isDischarged ? 'col-12' : 'col-lg-7' }}">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h6 class="fw-bold text-dark mb-0">
                                    <i class="fas fa-history text-warning me-1"></i>
                                    سجل المستلزمات المصروفة للطفل من مخزن الخدج
                                </h6>
                                <span class="badge bg-light text-dark border">إجمالي الحركات: {{ $reservation->stockMovements->count() }}</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle border text-center small">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-start">المادة / المستلزم</th>
                                            <th>الكمية</th>
                                            <th>المسؤول الصارف</th>
                                            <th class="text-start">الملاحظات</th>
                                            <th>وقت الصرف</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($reservation->stockMovements as $mv)
                                            <tr>
                                                <td class="text-start fw-bold text-dark">
                                                    {{ $mv->batch?->product?->name ?? 'مستلزم' }}
                                                    <small class="text-muted d-block font-monospace">{{ $mv->batch?->internal_barcode ?: '' }}</small>
                                                </td>
                                                <td><span class="badge bg-danger-subtle text-danger fw-bold px-2.5">-{{ $mv->quantity }}</span></td>
                                                <td class="text-muted">{{ $mv->user?->name ?? 'كادر الخدج' }}</td>
                                                <td class="text-start text-muted">{{ $mv->notes ?: '—' }}</td>
                                                <td class="text-muted font-monospace">{{ $mv->created_at?->format('d/m H:i') }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="py-4 text-muted">
                                                    <i class="fas fa-boxes fa-2x mb-2 d-block opacity-25"></i>
                                                    لم يتم صرف أي مستلزمات مخزنية لهذا الطفل بعد.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<!-- Modal حفظ وصفة الخدج الحالية كباقة سريعة -->
<div class="modal fade" id="nicuSaveRxPkgModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-success text-white rounded-top-4">
                <h5 class="modal-title fw-bold fs-6">
                    <i class="fas fa-layer-group me-2"></i> حفظ الوصفة الحالية كباقة سريعة للخدج
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-danger py-2 px-3 small d-none" id="nicuSaveRxPkgError"></div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">اسم الباقة: <span class="text-danger">*</span></label>
                    <input type="text" id="nicuSavePkgName" class="form-control form-control-sm" placeholder="مثال: بروتوكول التهاب الدم المبكر، باقة الخديج الافتراضية...">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">وصف مختصر (اختياري):</label>
                    <textarea id="nicuSavePkgDesc" rows="2" class="form-control form-control-sm" placeholder="ملاحظات حول متى تُستخدم هذه الباقة..."></textarea>
                </div>
                <div class="form-check form-switch p-3 bg-light rounded-3 border">
                    <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="nicuSavePkgIsPublic" value="1">
                    <label class="form-check-label small fw-bold text-primary" for="nicuSavePkgIsPublic">
                        <i class="fas fa-hospital me-1"></i> مشاركة كباقة عامة لكل قسم الخدج (NICU)
                    </label>
                    <small class="text-muted d-block mt-1">إذا تُرك غير مفعل، ستُحفظ كباقة خاصة بك فقط.</small>
                </div>
            </div>
            <div class="modal-footer bg-light rounded-bottom-4">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                <button type="button" class="btn btn-sm btn-success fw-bold px-4" onclick="window.submitNicuSavePkg(this)">
                    <i class="fas fa-save me-1"></i> حفظ الباقة
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal إذن الخروج الطبي وتفريغ الحاضنة (المرحلة الأولى) -->
<div class="modal fade" id="medicalDischargeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 12px;">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="fas fa-stethoscope me-2"></i> إذن الخروج الطبي وتفريغ الحاضنة</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="{{ route('nicu.medical-discharge', $reservation) }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <div class="alert alert-info small mb-3">
                        <i class="fas fa-info-circle me-1"></i>
                        عند تسجيل إذن الخروج الطبي، سيتم <strong>تفريغ الحاضنة فوراً</strong> لتصبح شاغرة لاستقبال طفل جديد، و<strong>تجميد العداد المالي</strong> للأيام الفندقية حتى لحظة الخروج، وتتحول الحالة إلى بانتظار تصفية الكاشير.
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">حالة الطفل ومسار الخروج الطبي:</label>
                        <select name="discharge_type" class="form-select" required>
                            <option value="improved">خروج تحسن واستقرار (بصحة وعافية لحضن الأم)</option>
                            <option value="step_down">تنزيل إلى ردهة الأطفال العادية (رقود عادي)</option>
                            <option value="transferred_out">تحويل إلى مستشفى خارجي تخصصي</option>
                            <option value="dama">خروج على مسؤولية الأهل (DAMA)</option>
                            <option value="expired">وفاة المولود (Expired)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">تقرير وتوصيات الطبيب السريرية:</label>
                        <textarea name="discharge_notes" rows="3" class="form-control" placeholder="حالة الطفل السريرية، وزن الخروج، تعليمات الرضاعة والعلاج المنزلي..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary fw-bold">🩺 تأكيد إذن الخروج وتفريغ الحاضنة</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal أمر الخروج الطبي وتصفية الحساب -->
<div class="modal fade" id="dischargeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius: 12px;">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold"><i class="fas fa-sign-out-alt me-2"></i> أمر الخروج الطبي للطفل</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="{{ route('nicu.discharge', $reservation) }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <div class="alert alert-warning small mb-3">
                        <i class="fas fa-exclamation-triangle me-1"></i>
                        عند تأكيد الخروج، سيتم حساب التكلفة الإجمالية التراكمية، وتتحول الحاضنة تلقائياً إلى <strong>«قيد التعقيم والتطهير 🟡»</strong> لحين تأكيد تعقيمها.
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">نوع ومسار الخروج:</label>
                        <select name="discharge_type" class="form-select" required>
                            <option value="improved">خروج تحسن واستقرار (عادي لحضن الأم)</option>
                            <option value="step_down">تنزيل إلى ردهة الأطفال العادية (رقود عادي)</option>
                            <option value="transferred_out">تحويل إلى مستشفى خارجي تخصصي</option>
                            <option value="dama">خروج على مسؤولية الأهل (DAMA)</option>
                            <option value="expired">وفاة المولود (Expired)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">تقرير وتوصيات الخروج الطبي:</label>
                        <textarea name="discharge_notes" rows="3" class="form-control" placeholder="حالة الطفل عند الخروج، العلاج المنزلي، موعد المراجعة..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-danger fw-bold">تأكيد الخروج وتوليد الفاتورة</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal تعهد دخول الخدج (طباعة + مسح بالسكانر اختياري) -->
<div class="modal fade" id="admissionConsentModal" tabindex="-1" aria-labelledby="admissionConsentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 14px;">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold" id="admissionConsentModalLabel">
                    <i class="fas fa-file-signature me-2"></i>
                    تعهد ولي أمر المريض بدخول الخدج
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="إغلاق"></button>
            </div>
            <div class="modal-body p-4">
                @if(session('show_consent_prompt'))
                    <div class="alert alert-success border-0 shadow-xs mb-3 d-flex align-items-center gap-2">
                        <i class="fas fa-check-circle fa-lg text-success"></i>
                        <div>
                            <strong>تم حجز الحاضنة للطفل بنجاح!</strong>
                            <div class="small">اطبع استمارة التعهد ليوقّع عليها ولي الأمر، ويمكنك مسحها بالسكانر الآن أو لاحقاً (اختياري).</div>
                        </div>
                    </div>
                @endif

                <div class="card border-0 bg-light p-3 mb-3 rounded-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <div class="fw-bold text-dark">1) طباعة استمارة التعهد الخطي (A4)</div>
                            <small class="text-muted">تتضمن بيانات المستشفى، اسم ولي الأمر، الطبيب المعالج، وتوقيع وبصمة ولي الأمر.</small>
                        </div>
                        <a href="{{ route('nicu.print.admission-consent', $reservation) }}" target="_blank" id="modalPrintConsentLink" class="btn btn-primary fw-bold shadow-sm">
                            <i class="fas fa-print me-1"></i> طباعة التعهد الآن
                        </a>
                    </div>
                </div>

                @if($consentAttachment)
                    <div class="alert alert-success py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <div class="small">
                            <i class="fas fa-check-circle me-1"></i>
                            <strong>توجد نسخة مؤرشفة حالياً:</strong> {{ $consentAttachment->file_name }}
                            <span class="text-muted">({{ $consentAttachment->created_at->format('Y-m-d H:i') }})</span>
                        </div>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-xs btn-outline-success" data-bs-dismiss="modal" data-bs-toggle="modal" data-bs-target="#previewAttModal{{ $consentAttachment->id }}">
                                <i class="fas fa-eye me-1"></i> معاينة
                            </button>
                            <a href="{{ route('nicu.attachments.download', $consentAttachment) }}" class="btn btn-xs btn-outline-primary">
                                <i class="fas fa-download me-1"></i> تحميل
                            </a>
                        </div>
                    </div>
                @endif

                @if(! $isDischarged)
                    <form action="{{ route('nicu.admission-consent.upload', $reservation) }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="_active_tab" value="attachmentsPane">

                        <div class="border rounded-3 p-3 bg-white">
                            <div class="fw-bold text-dark mb-2">
                                <i class="fas fa-camera text-info me-1"></i>
                                2) أرشفة التعهد الموقّع بالسكانر أو رفع ملف <span class="badge bg-secondary-subtle text-secondary fw-normal ms-1">اختياري</span>
                            </div>

                            <div class="mb-3">
                                <label for="modalGuardianNameInput" class="form-label small fw-bold">اسم ولي أمر المريض (الأب / الأم):</label>
                                <input type="text" name="guardian_name" id="modalGuardianNameInput" class="form-control form-control-sm" value="{{ $reservation->consent_guardian_name }}" placeholder="اسم ولي الأمر الموقّع على التعهد...">
                            </div>

                            <div class="d-flex gap-2 mb-3 flex-wrap">
                                <button type="button" class="btn btn-info text-white fw-bold flex-grow-1" id="scan_consent_btn" onclick="scanNicuDocument('consent')">
                                    <i class="fas fa-print me-1"></i> مسح التعهد بالسكانر
                                </button>
                                <button type="button" class="btn btn-outline-secondary flex-grow-1" onclick="document.getElementById('consent_file').click()">
                                    <i class="fas fa-upload me-1"></i> اختيار ملف (صورة / PDF)
                                </button>
                                <input type="file" name="consent_file" id="consent_file" class="d-none" accept=".pdf,.jpg,.jpeg,.png,.webp" onchange="previewNicuUploadFile(this, 'consent')">
                                <textarea name="scanned_consent" id="scanned_consent" class="d-none"></textarea>
                            </div>

                            <div id="preview_consent" style="display: none;" class="mb-3">
                                <div class="alert alert-success py-2 px-3 d-flex justify-content-between align-items-center mb-2 small">
                                    <span id="text_consent"><i class="fas fa-check-circle me-1"></i> تم تجهيز نسخة التعهد</span>
                                    <button type="button" class="btn btn-xs btn-outline-danger py-0" onclick="clearNicuScan('consent')"><i class="fas fa-times"></i></button>
                                </div>
                                <div class="text-center d-none" id="img_wrap_consent">
                                    <img id="img_preview_consent" src="" alt="معاينة التعهد" class="img-fluid rounded border shadow-xs" style="max-height: 220px;">
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center pt-2 border-top flex-wrap gap-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">
                                    إغلاق والمتابعة بدون رفع الآن
                                </button>
                                <button type="submit" class="btn btn-success fw-bold shadow-sm">
                                    <i class="fas fa-cloud-upload-alt me-1"></i> حفظ وأرشفة التعهد الموقّع
                                </button>
                            </div>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
function normalizeText(text) {
    if (!text) return '';
    return String(text).toLowerCase().trim()
        .replace(/[أإآ]/g, 'ا')
        .replace(/ة/g, 'ه')
        .replace(/ى/g, 'ي');
}

// ==================== رسم منحنى النمو وتتبع الوزن البياني للخدج (Chart.js) ====================
let nicuGrowthChartInstance = null;

function initNicuGrowthChart() {
    const canvas = document.getElementById('nicuWeightGrowthChart');
    if (!canvas || typeof Chart === 'undefined') return;

    if (nicuGrowthChartInstance) {
        nicuGrowthChartInstance.resize();
        return;
    }

    const growthLabels = [
        @if($initialWeight)
            @json($reservation->start_date ? \Carbon\Carbon::parse($reservation->start_date)->format('m-d H:i') : 'الدخول'),
        @endif
        @foreach($weightVitals as $wv)
            @json($wv->recorded_at->format('m-d H:i')),
        @endforeach
    ];

    const recordedWeights = [
        @if($initialWeight)
            {{ (float)$initialWeight }},
        @endif
        @foreach($weightVitals as $wv)
            {{ (float)$wv->weight }},
        @endforeach
    ];

    const baselineWeights = [
        @if($initialWeight)
            {{ (float)$initialWeight }},
        @endif
        @foreach($weightVitals as $wv)
            {{ (float)$initialWeight ?: 'null' }},
        @endforeach
    ];

    const ctx = canvas.getContext('2d');
    nicuGrowthChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: growthLabels.length > 0 ? growthLabels : ['لا توجد قراءات مسجلة بعد'],
            datasets: [
                {
                    label: 'وزن الطفل الفعلي (جم)',
                    data: recordedWeights.length > 0 ? recordedWeights : [0],
                    borderColor: '#198754',
                    backgroundColor: 'rgba(25, 135, 84, 0.12)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 3,
                    pointRadius: 6,
                    pointBackgroundColor: '#198754',
                    pointHoverRadius: 8
                },
                {
                    label: 'خط الأساس لوزن الدخول (Baseline)',
                    data: baselineWeights.length > 0 ? baselineWeights : [0],
                    borderColor: '#f59e0b',
                    borderDash: [6, 4],
                    borderWidth: 2,
                    fill: false,
                    pointRadius: 0
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        font: { family: 'inherit', size: 12, weight: 'bold' }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.dataset.label + ': ' + Number(context.parsed.y).toLocaleString() + ' جم';
                        }
                    }
                }
            },
            scales: {
                y: {
                    title: {
                        display: true,
                        text: 'الوزن (جرام)',
                        font: { family: 'inherit', weight: 'bold' }
                    },
                    ticks: {
                        callback: function(value) {
                            return Number(value).toLocaleString() + ' جم';
                        }
                    }
                },
                x: {
                    title: {
                        display: true,
                        text: 'تاريخ وتوقيت القياس',
                        font: { family: 'inherit', weight: 'bold' }
                    }
                }
            }
        }
    });
}
const internalDoctors = [
    @foreach($doctors as $doc)
    {
        id: {{ $doc->id }},
        name: @json(optional($doc->user)->name ?? 'طبيب'),
        specialty: @json($doc->specialization ?? 'أخصائي')
    },
    @endforeach
];

function toggleDoctorField(val) {
    const internalDiv = document.getElementById('internalDoctorDiv');
    const externalDiv = document.getElementById('externalDoctorDiv');
    const specialtyDiv = document.getElementById('specialtyDiv');
    const specialtyInput = document.getElementById('specialtyInput');
    const externalDoctorNameInput = document.getElementById('externalDoctorNameInput');
    const externalNotice = document.getElementById('externalDoctorNotice');

    if(val === 'internal') {
        if (internalDiv) internalDiv.classList.remove('d-none');
        if (externalDiv) externalDiv.classList.add('d-none');
        if (specialtyDiv) specialtyDiv.classList.add('d-none');
        if (externalNotice) externalNotice.classList.add('d-none');
        if (specialtyInput) {
            specialtyInput.removeAttribute('required');
        }
        if (externalDoctorNameInput) {
            externalDoctorNameInput.removeAttribute('required');
        }
    } else {
        if (internalDiv) internalDiv.classList.add('d-none');
        if (externalDiv) externalDiv.classList.remove('d-none');
        if (specialtyDiv) specialtyDiv.classList.remove('d-none');
        if (externalNotice) externalNotice.classList.remove('d-none');
        if (specialtyInput) {
            specialtyInput.setAttribute('required', 'required');
        }
        if (externalDoctorNameInput) {
            externalDoctorNameInput.setAttribute('required', 'required');
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    // ==================== الحفاظ التام على التبويب النشط وموضع التمرير ====================
    const resId = @json($reservation->id);
    const scrollKey = 'nicu_scroll_' + resId;
    const tabKey = 'nicu_tab_' + resId;
    const pillKey = 'nicu_pill_' + resId;

    // استعادة موضع التمرير إن وُجد
    try {
        const savedScroll = sessionStorage.getItem(scrollKey);
        if (savedScroll !== null) {
            sessionStorage.removeItem(scrollKey);
            const targetY = parseInt(savedScroll, 10);
            if (!isNaN(targetY) && targetY > 0) {
                window.scrollTo({ top: targetY, behavior: 'instant' });
                requestAnimationFrame(function() {
                    window.scrollTo({ top: targetY, behavior: 'instant' });
                });
                setTimeout(function() {
                    window.scrollTo({ top: targetY, behavior: 'instant' });
                }, 100);
            }
        }
    } catch (e) {}

    // استخراج التبويب الرئيسي النشط حالياً
    function getCurrentActiveTab() {
        const activeTabBtn = document.querySelector('#nicuTabs button.nav-link.active, #nicuTabs a.nav-link.active');
        if (activeTabBtn) {
            const target = activeTabBtn.getAttribute('data-bs-target') || activeTabBtn.getAttribute('href');
            if (target) return target.replace('#', '');
        }
        return '{{ $currentActiveTab }}' || 'servicePane';
    }

    // استخراج التبويب الفرعي النشط حالياً (في خطة الرعاية)
    function getCurrentActivePill() {
        const activePillBtn = document.querySelector('#scheduleTypePill button.nav-link.active, #scheduleTypePill a.nav-link.active');
        if (activePillBtn) {
            const target = activePillBtn.getAttribute('data-bs-target') || activePillBtn.getAttribute('href');
            if (target) return target.replace('#', '');
        }
        return '{{ $currentActivePill }}' || 'pill-feeding';
    }

    // حفظ التبويب عند النقر والتنقل وتحديث Hash
    document.querySelectorAll('#nicuTabs [data-bs-toggle="tab"]').forEach(function(tabBtn) {
        tabBtn.addEventListener('shown.bs.tab', function(e) {
            const target = e.target.getAttribute('data-bs-target') || e.target.getAttribute('href');
            if (target) {
                const tabId = target.replace('#', '');
                try {
                    localStorage.setItem(tabKey, tabId);
                    sessionStorage.setItem(tabKey, tabId);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, null, '#' + tabId);
                    }
                } catch (err) {}
            }
        });
    });

    // حفظ التبويب الفرعي عند النقر
    document.querySelectorAll('#scheduleTypePill [data-bs-toggle="pill"]').forEach(function(pillBtn) {
        pillBtn.addEventListener('shown.bs.tab', function(e) {
            const target = e.target.getAttribute('data-bs-target') || e.target.getAttribute('href');
            if (target) {
                const pillId = target.replace('#', '');
                try {
                    localStorage.setItem(pillKey, pillId);
                    sessionStorage.setItem(pillKey, pillId);
                } catch (err) {}
            }
        });
    });

    // اعتراض أي نقرة على أزرار الحفظ والإرسال لتسجيل موضع التمرير فوراً
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('button[type="submit"], input[type="submit"], .btn-submit-action');
        if (btn) {
            try {
                sessionStorage.setItem(scrollKey, window.scrollY || window.pageYOffset || 0);
            } catch (err) {}
        }
    }, true);

    // اعتراض إرسال أي فورم في الصفحة لتمرير _active_tab و _active_pill وتثبيت موضع التمرير
    document.addEventListener('submit', function(e) {
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;

        try {
            sessionStorage.setItem(scrollKey, window.scrollY || window.pageYOffset || 0);
        } catch (err) {}

        const activeTab = getCurrentActiveTab();
        const activePill = getCurrentActivePill();

        let tabInput = form.querySelector('input[name="_active_tab"]');
        if (!tabInput) {
            tabInput = document.createElement('input');
            tabInput.type = 'hidden';
            tabInput.name = '_active_tab';
            form.appendChild(tabInput);
        }
        tabInput.value = activeTab;

        let pillInput = form.querySelector('input[name="_active_pill"]');
        if (!pillInput) {
            pillInput = document.createElement('input');
            pillInput.type = 'hidden';
            pillInput.name = '_active_pill';
            form.appendChild(pillInput);
        }
        pillInput.value = activePill;
    }, true);

    // تفعيل التبويب من الـ Hash إن وجد ولم يكن مفعل مسبقاً
    if (window.location.hash) {
        const hashTarget = window.location.hash.replace('#', '');
        const targetBtn = document.querySelector(`#nicuTabs [data-bs-target="#${hashTarget}"], #nicuTabs [href="#${hashTarget}"]`);
        if (targetBtn && !targetBtn.classList.contains('active')) {
            const bsTab = bootstrap.Tab.getOrCreateInstance(targetBtn);
            if (bsTab) bsTab.show();
        }
    }

    const searchInput = document.getElementById('internalDoctorSearchInput');
    const resultsDiv = document.getElementById('doctorSearchResults');
    const toggleBtn = document.getElementById('toggleAllDoctorsBtn');
    const selectedDoctorId = document.getElementById('selectedDoctorId');
    const selectedDoctorCard = document.getElementById('selectedDoctorCard');
    const searchWrapper = document.getElementById('doctorSearchWrapper');
    const selectedDoctorName = document.getElementById('selectedDoctorName');
    const selectedDoctorSpecialty = document.getElementById('selectedDoctorSpecialty');
    const clearBtn = document.getElementById('clearSelectedDoctorBtn');
    const consultationTypeSelect = document.getElementById('consultationTypeSelect');

    // تفعيل الحالة الأولية لنوع الاستشارة (إخفاء التخصص الدقيق في الداخلي)
    if (consultationTypeSelect) {
        toggleDoctorField(consultationTypeSelect.value);
    }

    function renderResults(list) {
        if (!resultsDiv) return;
        resultsDiv.innerHTML = '';
        if (!list || list.length === 0) {
            resultsDiv.innerHTML = '<div class="list-group-item text-muted text-center py-2 small"><i class="fas fa-search me-1"></i> لا توجد نتائج مطابقة</div>';
            resultsDiv.style.display = 'block';
            return;
        }

        list.forEach(doc => {
            const item = document.createElement('a');
            item.href = 'javascript:void(0);';
            item.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2';
            item.innerHTML = `
                <div>
                    <strong class="text-dark small d-block">${doc.name}</strong>
                    <span class="text-muted" style="font-size: 11px;"><i class="fas fa-stethoscope me-1 text-info"></i>${doc.specialty}</span>
                </div>
                <span class="badge bg-light text-primary border" style="font-size: 10px;">اختيار</span>
            `;
            item.addEventListener('click', function(e) {
                e.preventDefault();
                chooseDoctor(doc);
            });
            resultsDiv.appendChild(item);
        });
        resultsDiv.style.display = 'block';
    }

    function chooseDoctor(doc) {
        if (!doc) return;
        selectedDoctorId.value = doc.id;
        selectedDoctorName.textContent = doc.name;
        selectedDoctorSpecialty.textContent = doc.specialty;
        selectedDoctorCard.style.display = 'block';
        searchWrapper.style.display = 'none';
        resultsDiv.style.display = 'none';
    }

    function clearDoctor() {
        selectedDoctorId.value = '';
        selectedDoctorCard.style.display = 'none';
        searchWrapper.style.display = 'block';
        if (searchInput) {
            searchInput.value = '';
            searchInput.focus();
        }
        resultsDiv.style.display = 'none';
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', clearDoctor);
    }

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const query = this.value.trim().toLowerCase();
            if (query.length === 0) {
                resultsDiv.style.display = 'none';
                return;
            }
            const filtered = internalDoctors.filter(d => 
                (d.name && d.name.toLowerCase().includes(query)) || 
                (d.specialty && d.specialty.toLowerCase().includes(query))
            );
            renderResults(filtered);
        });

        searchInput.addEventListener('focus', function() {
            if (this.value.trim().length > 0) {
                const query = this.value.trim().toLowerCase();
                const filtered = internalDoctors.filter(d => 
                    (d.name && d.name.toLowerCase().includes(query)) || 
                    (d.specialty && d.specialty.toLowerCase().includes(query))
                );
                renderResults(filtered);
            }
        });
    }

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            if (resultsDiv.style.display === 'block') {
                resultsDiv.style.display = 'none';
            } else {
                renderResults(internalDoctors);
            }
        });
    }

    // إخفاء القائمة عند النقر خارجها
    document.addEventListener('click', function(e) {
        if (!e.target.closest('#doctorSearchWrapper')) {
            if (resultsDiv) resultsDiv.style.display = 'none';
        }
    });

    // استرجاع الطبيب المختار مسبقاً إن وجد (مثل old('doctor_id'))
    if (selectedDoctorId && selectedDoctorId.value) {
        const found = internalDoctors.find(d => String(d.id) === String(selectedDoctorId.value));
        if (found) {
            chooseDoctor(found);
        }
    }

    // التحقق عند إرسال النموذج في حالة الاستشارة الداخلية
    const consultationForm = selectedDoctorId ? selectedDoctorId.closest('form') : null;
    if (consultationForm) {
        consultationForm.addEventListener('submit', function(e) {
            if (consultationTypeSelect && consultationTypeSelect.value === 'internal') {
                if (!selectedDoctorId.value) {
                    e.preventDefault();
                    alert('يرجى اختيار طبيب المستشفى الداخلي أولاً عبر البحث وكتابة الاسم.');
                    if (searchInput) {
                        searchInput.focus();
                        searchInput.classList.add('is-invalid');
                    }
                }
            }
        });
    }

    // ==================== 1. مختبر الخدج بنمط الطبيب الاستشاري ====================
    function setupFastDoctorLabSelection() {
        const searchInput = document.getElementById('docLabSearchInput');
        const clearSearchBtn = document.getElementById('docLabClearSearchBtn');
        const searchDropdown = document.getElementById('docLabAutocompleteMenu');
        const categoryPills = document.querySelectorAll('.doc-cat-pill');
        const labCols = Array.from(document.querySelectorAll('.doc-lab-col'));
        const labCheckboxes = Array.from(document.querySelectorAll('.doc-lab-chk'));
        const selectedTray = document.getElementById('docLabSelectedTray');
        const selectedChipsContainer = document.getElementById('docLabChipsContainer');
        const countBadges = document.querySelectorAll('.doc-lab-selected-count');
        const clearAllBtn = document.getElementById('docLabClearAllBtn');
        const pkgBtns = document.querySelectorAll('.doc-lab-quick-pkg-btn');
        const labForm = document.getElementById('nicuLabOrderForm');

        if (!labForm) return;

        let activeCategory = 'ALL';
        let activePackageTestIds = null;
        let activePackageNames = null;
        let activePackageBtn = null;
        const customTests = new Set();

        function updateCardVisual(chk) {
            const card = chk.closest('.doc-lab-card');
            if (!card) return;
            const icon = card.querySelector('.doc-lab-check-icon');
            if (chk.checked) {
                card.classList.add('border-primary', 'bg-primary-subtle');
                card.classList.remove('bg-white');
                if (icon) icon.classList.remove('d-none');
            } else {
                card.classList.remove('border-primary', 'bg-primary-subtle');
                card.classList.add('bg-white');
                if (icon) icon.classList.add('d-none');
            }
        }

        function renderSelectedChips() {
            const checkedBoxes = labCheckboxes.filter(cb => cb.checked);
            const totalCount = checkedBoxes.length + customTests.size;

            countBadges.forEach(b => b.textContent = totalCount);

            if (totalCount === 0) {
                if (selectedTray) selectedTray.classList.add('d-none');
                if (selectedChipsContainer) selectedChipsContainer.innerHTML = '';
                return;
            }

            if (selectedTray) selectedTray.classList.remove('d-none');
            if (selectedChipsContainer) {
                selectedChipsContainer.innerHTML = '';

                // البطاقات المفحوصة من الكتالوج
                checkedBoxes.forEach(chk => {
                    const name = chk.getAttribute('data-test-name') || chk.value;
                    const code = chk.getAttribute('data-test-code') || '';

                    const chip = document.createElement('span');
                    chip.className = 'badge bg-white text-dark border p-1 px-2 d-inline-flex align-items-center gap-1 shadow-xs';
                    chip.style.fontSize = '0.8rem';
                    chip.innerHTML = `
                        <i class="fas fa-vial text-primary me-1"></i>
                        <span class="fw-semibold text-primary">${name}</span>
                        ${code ? `<span class="text-muted small">(${code})</span>` : ''}
                        <button type="button" class="btn-close btn-close-sm ms-1" style="font-size: 0.55rem;" aria-label="إزالة"></button>
                    `;

                    chip.querySelector('.btn-close').addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        chk.checked = false;
                        updateCardVisual(chk);
                        renderSelectedChips();
                        filterGrid();
                    });

                    selectedChipsContainer.appendChild(chip);
                });

                // التحاليل المخصصة المضافة يدوياً
                customTests.forEach(testName => {
                    const chip = document.createElement('span');
                    chip.className = 'badge bg-white text-dark border border-primary p-1 px-2 d-inline-flex align-items-center gap-1 shadow-xs';
                    chip.style.fontSize = '0.8rem';
                    chip.innerHTML = `
                        <i class="fas fa-flask text-primary me-1"></i>
                        <span class="fw-semibold text-dark">${testName}</span>
                        <span class="badge bg-primary-subtle text-primary" style="font-size: 9px;">مخصص</span>
                        <input type="hidden" name="tests[]" value="${testName}">
                        <button type="button" class="btn-close btn-close-sm ms-1" style="font-size: 0.55rem;" aria-label="إزالة"></button>
                    `;

                    chip.querySelector('.btn-close').addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        customTests.delete(testName);
                        renderSelectedChips();
                    });

                    selectedChipsContainer.appendChild(chip);
                });
            }

            // تحديث حالة أزرار الباقات السريعة
            pkgBtns.forEach(btn => {
                let testIds = [];
                let testNames = [];
                try { testIds = JSON.parse(btn.getAttribute('data-test-ids') || '[]') || []; } catch(e) { testIds = []; }
                try { testNames = JSON.parse(btn.getAttribute('data-tests') || '[]') || []; } catch(e) { testNames = []; }
                const targetIds = (Array.isArray(testIds) ? testIds : []).map(id => String(id));
                const targetNames = (Array.isArray(testNames) ? testNames : []).map(s => normalizeText(typeof s === 'string' ? s : (s.name || s.test_name || ''))).filter(Boolean);

                const matches = labCheckboxes.filter(cb => {
                    const cbId = String(cb.getAttribute('data-test-id') || '');
                    const cbName = normalizeText(cb.getAttribute('data-test-name') || cb.value || '');
                    return (cbId && targetIds.includes(cbId)) || (cbName && targetNames.includes(cbName));
                });

                if (matches.length > 0 && matches.every(cb => cb.checked)) {
                    btn.classList.remove('btn-outline-primary');
                    btn.classList.add('btn-primary', 'active');
                } else {
                    btn.classList.remove('btn-primary', 'active');
                    btn.classList.add('btn-outline-primary');
                }
            });
        }

        labCheckboxes.forEach(chk => {
            chk.addEventListener('change', function() {
                updateCardVisual(this);
                renderSelectedChips();
            });
        });

        function filterGrid() {
            const q = searchInput ? normalizeText(searchInput.value) : '';
            let visibleCount = 0;

            labCols.forEach(col => {
                const id = String(col.getAttribute('data-id') || '');
                const name = normalizeText(col.getAttribute('data-test-name') || '');
                const code = normalizeText(col.getAttribute('data-test-code') || '');
                const cat = col.getAttribute('data-category') || '';
                const chk = col.querySelector('.doc-lab-chk');
                const isChecked = chk && chk.checked;

                // 1. فلترة الباقة النشطة
                let matchesPkg = true;
                if (activePackageTestIds !== null) {
                    matchesPkg = activePackageTestIds.includes(id) || (activePackageNames && activePackageNames.includes(name));
                }

                // 2. فلترة التصنيف الطبي أو المختارة فقط
                let matchesCat = true;
                if (activeCategory === 'SELECTED_ONLY') {
                    matchesCat = isChecked;
                } else if (activeCategory !== 'ALL') {
                    matchesCat = (cat === activeCategory);
                }

                const matchesSearch = (!q || name.includes(q) || code.includes(q));
                const isVisible = matchesPkg && matchesCat && matchesSearch;
                col.style.display = isVisible ? '' : 'none';
                if (isVisible) visibleCount++;
            });

            const noResultsEl = document.getElementById('docLabNoFilterResults');
            if (noResultsEl) {
                noResultsEl.classList.toggle('d-none', visibleCount > 0);
            }
        }

        function resetPackageFilter() {
            activePackageTestIds = null;
            activePackageNames = null;
            activePackageBtn = null;
            pkgBtns.forEach(b => {
                b.classList.remove('btn-primary', 'shadow', 'active');
                b.classList.add('btn-outline-primary');
            });
            const filterNotice = document.getElementById('docLabActiveFilterNotice');
            if (filterNotice) filterNotice.classList.add('d-none');
            filterGrid();
        }

        const resetPkgBtn = document.getElementById('docLabResetPkgFilterBtn');
        if (resetPkgBtn) {
            resetPkgBtn.addEventListener('click', function(e) {
                e.preventDefault();
                resetPackageFilter();
            });
        }

        function renderSearchDropdown(q) {
            if (!searchDropdown) return;
            if (!q || q.length < 1) {
                searchDropdown.style.display = 'none';
                searchDropdown.innerHTML = '';
                return;
            }

            const matches = labCheckboxes.filter(chk => {
                const name = normalizeText(chk.getAttribute('data-test-name') || '');
                const code = normalizeText(chk.getAttribute('data-test-code') || '');
                return name.includes(q) || code.includes(q);
            }).slice(0, 8);

            searchDropdown.innerHTML = '';

            if (matches.length === 0) {
                const customBtn = document.createElement('a');
                customBtn.href = 'javascript:void(0);';
                customBtn.className = 'list-group-item list-group-item-action text-primary small py-2 px-3';
                customBtn.innerHTML = `<i class="fas fa-plus-circle me-1"></i> إضافة "${searchInput.value.trim()}" كتحليل مخصص`;
                customBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    addCustomLabTest(searchInput.value.trim());
                });
                searchDropdown.appendChild(customBtn);
            } else {
                matches.forEach(chk => {
                    const isChecked = chk.checked;
                    const name = chk.getAttribute('data-test-name') || chk.value;
                    const code = chk.getAttribute('data-test-code') || '';
                    const cat = chk.getAttribute('data-test-category') || '';
                    const price = chk.getAttribute('data-test-price') || 0;

                    const item = document.createElement('a');
                    item.href = 'javascript:void(0);';
                    item.className = `list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-3 ${isChecked ? 'bg-light' : ''}`;
                    item.innerHTML = `
                        <div>
                            <span class="fw-bold text-dark small">${name}</span>
                            ${code ? `<span class="badge bg-light text-muted border ms-1 font-monospace" style="font-size: 10px;">${code}</span>` : ''}
                            <small class="text-muted d-block" style="font-size: 0.72rem;">${cat}</small>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-light text-primary border" style="font-size: 10px;">${Number(price).toLocaleString()} د.ع</span>
                            ${isChecked 
                                ? `<span class="badge bg-success-subtle text-success"><i class="fas fa-check"></i></span>` 
                                : `<span class="badge bg-primary-subtle text-primary">+ إضافة</span>`}
                        </div>
                    `;

                    item.addEventListener('click', function(e) {
                        e.preventDefault();
                        chk.checked = !chk.checked;
                        updateCardVisual(chk);
                        renderSelectedChips();
                        searchInput.value = '';
                        if (clearSearchBtn) clearSearchBtn.classList.add('d-none');
                        searchDropdown.style.display = 'none';
                        filterGrid();
                        searchInput.focus();
                    });

                    searchDropdown.appendChild(item);
                });
            }

            searchDropdown.style.display = 'block';
        }

        function addCustomLabTest(name) {
            const clean = (name || '').trim();
            if (!clean) return;
            customTests.add(clean);
            if (searchInput) {
                searchInput.value = '';
                if (clearSearchBtn) clearSearchBtn.classList.add('d-none');
            }
            if (searchDropdown) searchDropdown.style.display = 'none';
            renderSelectedChips();
        }

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const val = this.value.trim();
                if (clearSearchBtn) {
                    clearSearchBtn.classList.toggle('d-none', val.length === 0);
                }
                renderSearchDropdown(normalizeText(val));
                filterGrid();
            });

            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const rawVal = this.value.trim();
                    const q = normalizeText(rawVal);
                    if (!q) return;

                    const firstMatch = labCheckboxes.find(chk => {
                        const name = normalizeText(chk.getAttribute('data-test-name') || '');
                        const code = normalizeText(chk.getAttribute('data-test-code') || '');
                        return name.includes(q) || code.includes(q);
                    });

                    if (firstMatch) {
                        firstMatch.checked = true;
                        updateCardVisual(firstMatch);
                        renderSelectedChips();
                        this.value = '';
                        if (clearSearchBtn) clearSearchBtn.classList.add('d-none');
                        if (searchDropdown) searchDropdown.style.display = 'none';
                        filterGrid();
                    } else {
                        addCustomLabTest(rawVal);
                    }
                } else if (e.key === 'Escape') {
                    if (searchDropdown) searchDropdown.style.display = 'none';
                }
            });
        }

        if (clearSearchBtn && searchInput) {
            clearSearchBtn.addEventListener('click', function() {
                searchInput.value = '';
                clearSearchBtn.classList.add('d-none');
                if (searchDropdown) searchDropdown.style.display = 'none';
                filterGrid();
                searchInput.focus();
            });
        }

        categoryPills.forEach(pill => {
            pill.addEventListener('click', function() {
                if (activePackageBtn) {
                    activePackageTestIds = null;
                    activePackageNames = null;
                    activePackageBtn = null;
                    pkgBtns.forEach(b => {
                        b.classList.remove('btn-primary', 'shadow', 'active');
                        b.classList.add('btn-outline-primary');
                    });
                    const filterNotice = document.getElementById('docLabActiveFilterNotice');
                    if (filterNotice) filterNotice.classList.add('d-none');
                }

                categoryPills.forEach(p => {
                    p.classList.remove('btn-primary', 'btn-success', 'active', 'text-white');
                    p.classList.add('btn-outline-secondary');
                    const b = p.querySelector('.badge');
                    if (b) {
                        b.classList.remove('bg-white', 'text-primary', 'text-success');
                        b.classList.add('bg-secondary-subtle', 'text-secondary');
                    }
                });

                const isSelectedBtn = this.getAttribute('data-category') === 'SELECTED_ONLY';
                this.classList.remove('btn-outline-secondary');
                this.classList.add(isSelectedBtn ? 'btn-success' : 'btn-primary', 'active', 'text-white');
                const badge = this.querySelector('.badge');
                if (badge) {
                    badge.classList.remove('bg-secondary-subtle', 'text-secondary');
                    badge.classList.add('bg-white', isSelectedBtn ? 'text-success' : 'text-primary');
                }

                activeCategory = this.getAttribute('data-category');
                filterGrid();
            });
        });

        // باقات المفضلات السريعة (UserLabTestGroup) - اختيار الفحوصات وتصفية الشبكة فورياً
        pkgBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                let testIds = [];
                let testNames = [];
                try {
                    testIds = JSON.parse(this.getAttribute('data-test-ids') || '[]') || [];
                } catch(e) { testIds = []; }
                try {
                    testNames = JSON.parse(this.getAttribute('data-tests') || '[]') || [];
                } catch(e) { testNames = []; }

                const targetIds = (Array.isArray(testIds) ? testIds : []).map(id => String(id));
                const targetNames = (Array.isArray(testNames) ? testNames : [])
                    .map(s => normalizeText(typeof s === 'string' ? s : (s.name || s.test_name || '')))
                    .filter(Boolean);

                const matchingCheckboxes = labCheckboxes.filter(cb => {
                    const cbId = String(cb.getAttribute('data-test-id') || '');
                    const cbName = normalizeText(cb.getAttribute('data-test-name') || cb.value || '');
                    return (cbId && targetIds.includes(cbId)) || (cbName && targetNames.includes(cbName));
                });

                if (matchingCheckboxes.length === 0) {
                    alert('لم يتم العثور على أي تحاليل مفعلة لهذه الباقة في القائمة الحالية.');
                    return;
                }

                const isCurrentActive = (activePackageBtn === this);
                const allAlreadyChecked = matchingCheckboxes.length > 0 && matchingCheckboxes.every(cb => cb.checked);

                if (isCurrentActive || allAlreadyChecked) {
                    matchingCheckboxes.forEach(cb => {
                        cb.checked = false;
                        updateCardVisual(cb);
                    });
                    this.classList.remove('btn-primary', 'shadow', 'active');
                    this.classList.add('btn-outline-primary');
                    if (isCurrentActive) {
                        resetPackageFilter();
                    } else {
                        filterGrid();
                    }
                    renderSelectedChips();
                    return;
                }

                pkgBtns.forEach(b => {
                    b.classList.remove('btn-primary', 'shadow', 'active');
                    b.classList.add('btn-outline-primary');
                });

                matchingCheckboxes.forEach(cb => {
                    cb.checked = true;
                    updateCardVisual(cb);
                });

                this.classList.remove('btn-outline-primary');
                this.classList.add('btn-primary', 'shadow', 'active');
                activePackageBtn = this;
                activePackageTestIds = targetIds;
                activePackageNames = targetNames;

                const filterNotice = document.getElementById('docLabActiveFilterNotice');
                const pkgTitle = document.getElementById('docLabActivePkgTitle');
                const pkgCount = document.getElementById('docLabActivePkgCount');
                if (filterNotice) {
                    if (pkgTitle) pkgTitle.textContent = this.getAttribute('data-pkg-name') || 'الباقة';
                    if (pkgCount) pkgCount.textContent = matchingCheckboxes.length;
                    filterNotice.classList.remove('d-none');
                }

                categoryPills.forEach(p => {
                    p.classList.remove('btn-primary', 'btn-success', 'active', 'text-white');
                    p.classList.add('btn-outline-secondary');
                });
                const allPill = document.querySelector('.doc-cat-pill[data-category="ALL"]');
                if (allPill) {
                    allPill.classList.remove('btn-outline-secondary');
                    allPill.classList.add('btn-primary', 'active');
                }
                activeCategory = 'ALL';

                filterGrid();
                renderSelectedChips();

                const gridContainer = document.getElementById('docLabTestsGridContainer');
                if (gridContainer) gridContainer.scrollTop = 0;
            });
        });

        if (clearAllBtn) {
            clearAllBtn.addEventListener('click', function() {
                labCheckboxes.forEach(chk => {
                    chk.checked = false;
                    updateCardVisual(chk);
                });
                customTests.clear();
                resetPackageFilter();
                renderSelectedChips();
            });
        }

        labForm.addEventListener('submit', function(e) {
            const checkedBoxes = labCheckboxes.filter(cb => cb.checked);
            if (checkedBoxes.length === 0 && customTests.size === 0) {
                e.preventDefault();
                alert('يرجى اختيار تحليل واحد على الأقل قبل إرسال الطلب للمختبر.');
                if (searchInput) searchInput.focus();
                return;
            }

            const submitBtns = labForm.querySelectorAll('button[type="submit"]');
            submitBtns.forEach(btn => {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> جارٍ الإرسال...';
            });
        });

        renderSelectedChips();
    }

    // ==================== 2. أشعة وسونار الخدج بنمط الطبيب الاستشاري ====================
    function setupFastDoctorRadiologySelection() {
        const radForm = document.getElementById('nicuRadOrderForm');
        if (!radForm) return;

        const searchInput = document.getElementById('docRadSearchInput');
        const clearSearchBtn = document.getElementById('docRadClearSearchBtn');
        const selectedTray = document.getElementById('docRadSelectedTray');
        const selectedChipsContainer = document.getElementById('docRadChipsContainer');
        const clearAllBtn = document.getElementById('docRadClearAllBtn');
        const countBadges = document.querySelectorAll('.doc-rad-selected-count');
        const categoryPills = document.querySelectorAll('.doc-rad-cat-pill');
        const radCols = Array.from(document.querySelectorAll('.doc-rad-col'));
        const radCheckboxes = Array.from(document.querySelectorAll('.doc-rad-chk'));
        const pkgBtns = document.querySelectorAll('.doc-rad-quick-pkg-btn');

        let activeCategory = 'ALL';
        const customRadExams = new Set();

        function updateCardVisual(chk) {
            const card = chk.closest('.doc-rad-card');
            if (!card) return;
            const icon = card.querySelector('.doc-rad-check-icon');
            if (chk.checked) {
                card.classList.add('border-info', 'bg-info-subtle');
                card.classList.remove('bg-white');
                if (icon) icon.classList.remove('d-none');
            } else {
                card.classList.remove('border-info', 'bg-info-subtle');
                card.classList.add('bg-white');
                if (icon) icon.classList.add('d-none');
            }
        }

        function renderSelectedChips() {
            const checkedBoxes = radCheckboxes.filter(cb => cb.checked);
            const totalCount = checkedBoxes.length + customRadExams.size;

            countBadges.forEach(b => b.textContent = totalCount);

            if (totalCount === 0) {
                if (selectedTray) selectedTray.classList.add('d-none');
                if (selectedChipsContainer) selectedChipsContainer.innerHTML = '';
                return;
            }

            if (selectedTray) selectedTray.classList.remove('d-none');
            if (selectedChipsContainer) {
                selectedChipsContainer.innerHTML = '';

                checkedBoxes.forEach(chk => {
                    const name = chk.getAttribute('data-type-name') || chk.value;
                    const code = chk.getAttribute('data-type-code') || '';

                    const chip = document.createElement('span');
                    chip.className = 'badge bg-white text-dark border p-1 px-2 d-inline-flex align-items-center gap-1 shadow-xs';
                    chip.style.fontSize = '0.8rem';
                    chip.innerHTML = `
                        <i class="fas fa-x-ray text-info me-1"></i>
                        <span class="fw-semibold text-info">${name}</span>
                        ${code ? `<span class="text-muted small">(${code})</span>` : ''}
                        <button type="button" class="btn-close btn-close-sm ms-1" style="font-size: 0.55rem;" aria-label="إزالة"></button>
                    `;

                    chip.querySelector('.btn-close').addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        chk.checked = false;
                        updateCardVisual(chk);
                        renderSelectedChips();
                        filterGrid();
                    });

                    selectedChipsContainer.appendChild(chip);
                });

                customRadExams.forEach(examName => {
                    const chip = document.createElement('span');
                    chip.className = 'badge bg-white text-dark border border-info p-1 px-2 d-inline-flex align-items-center gap-1 shadow-xs';
                    chip.style.fontSize = '0.8rem';
                    chip.innerHTML = `
                        <i class="fas fa-radiation text-info me-1"></i>
                        <span class="fw-semibold text-dark">${examName}</span>
                        <span class="badge bg-info-subtle text-info" style="font-size: 9px;">مخصص</span>
                        <input type="hidden" name="radiology_types[]" value="${examName}">
                        <button type="button" class="btn-close btn-close-sm ms-1" style="font-size: 0.55rem;" aria-label="إزالة"></button>
                    `;

                    chip.querySelector('.btn-close').addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        customRadExams.delete(examName);
                        renderSelectedChips();
                    });

                    selectedChipsContainer.appendChild(chip);
                });
            }
        }

        radCheckboxes.forEach(chk => {
            chk.addEventListener('change', function() {
                updateCardVisual(this);
                renderSelectedChips();
            });
        });

        function filterGrid() {
            const q = searchInput ? normalizeText(searchInput.value) : '';
            let visibleCount = 0;

            radCols.forEach(col => {
                const name = normalizeText(col.getAttribute('data-type-name') || '');
                const code = normalizeText(col.getAttribute('data-type-code') || '');
                const cat = col.getAttribute('data-category') || '';
                const chk = col.querySelector('.doc-rad-chk');
                const isChecked = chk && chk.checked;

                let matchesCat = true;
                if (activeCategory === 'SELECTED_ONLY') {
                    matchesCat = isChecked;
                } else if (activeCategory !== 'ALL') {
                    matchesCat = (cat === activeCategory);
                }

                const matchesSearch = (!q || name.includes(q) || code.includes(q));
                const isVisible = matchesCat && matchesSearch;
                col.style.display = isVisible ? '' : 'none';
                if (isVisible) visibleCount++;
            });

            const noResultsEl = document.getElementById('docRadNoFilterResults');
            if (noResultsEl) {
                noResultsEl.classList.toggle('d-none', visibleCount > 0);
            }
        }

        function addCustomRadExam(name) {
            const clean = (name || '').trim();
            if (!clean) return;
            customRadExams.add(clean);
            if (searchInput) {
                searchInput.value = '';
                if (clearSearchBtn) clearSearchBtn.classList.add('d-none');
            }
            renderSelectedChips();
        }

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const val = this.value.trim();
                if (clearSearchBtn) {
                    clearSearchBtn.classList.toggle('d-none', val.length === 0);
                }
                filterGrid();
            });

            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const rawVal = this.value.trim();
                    const q = normalizeText(rawVal);
                    if (!q) return;

                    const firstMatch = radCheckboxes.find(chk => {
                        const name = normalizeText(chk.getAttribute('data-type-name') || '');
                        const code = normalizeText(chk.getAttribute('data-type-code') || '');
                        return name.includes(q) || code.includes(q);
                    });

                    if (firstMatch) {
                        firstMatch.checked = true;
                        updateCardVisual(firstMatch);
                        renderSelectedChips();
                        this.value = '';
                        if (clearSearchBtn) clearSearchBtn.classList.add('d-none');
                        filterGrid();
                    } else {
                        addCustomRadExam(rawVal);
                    }
                }
            });
        }

        if (clearSearchBtn && searchInput) {
            clearSearchBtn.addEventListener('click', function() {
                searchInput.value = '';
                clearSearchBtn.classList.add('d-none');
                filterGrid();
                searchInput.focus();
            });
        }

        categoryPills.forEach(pill => {
            pill.addEventListener('click', function() {
                categoryPills.forEach(p => {
                    p.classList.remove('btn-info', 'text-white', 'active');
                    p.classList.add('btn-outline-secondary');
                    const b = p.querySelector('.badge');
                    if (b) {
                        b.classList.remove('bg-white', 'text-info');
                        b.classList.add('bg-secondary-subtle', 'text-secondary');
                    }
                });

                const isSelectedBtn = this.getAttribute('data-category') === 'SELECTED_ONLY';
                this.classList.remove('btn-outline-secondary');
                this.classList.add(isSelectedBtn ? 'btn-success' : 'btn-info', 'text-white', 'active');
                const badge = this.querySelector('.badge');
                if (badge) {
                    badge.classList.remove('bg-secondary-subtle', 'text-secondary');
                    badge.classList.add('bg-white', isSelectedBtn ? 'text-success' : 'text-info');
                }

                activeCategory = this.getAttribute('data-category');
                filterGrid();
            });
        });

        // تصوير الخدج الشائع
        pkgBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                let typeNames = [];
                try {
                    typeNames = JSON.parse(this.getAttribute('data-type-names') || '[]');
                } catch(e) { typeNames = []; }

                const targetNames = typeNames.map(s => normalizeText(s)).filter(Boolean);

                const matchingCheckboxes = radCheckboxes.filter(cb => {
                    const cbName = normalizeText(cb.getAttribute('data-type-name') || cb.value || '');
                    const cbCode = normalizeText(cb.getAttribute('data-type-code') || '');
                    return targetNames.some(t => cbName.includes(t) || t.includes(cbName) || (cbCode && cbCode === t));
                });

                if (matchingCheckboxes.length > 0) {
                    const allAlreadyChecked = matchingCheckboxes.every(cb => cb.checked);
                    matchingCheckboxes.forEach(cb => {
                        cb.checked = !allAlreadyChecked;
                        updateCardVisual(cb);
                    });
                } else if (typeNames.length > 0) {
                    addCustomRadExam(typeNames[0]);
                }

                renderSelectedChips();
            });
        });

        if (clearAllBtn) {
            clearAllBtn.addEventListener('click', function() {
                radCheckboxes.forEach(chk => {
                    chk.checked = false;
                    updateCardVisual(chk);
                });
                customRadExams.clear();
                renderSelectedChips();
            });
        }

        radForm.addEventListener('submit', function(e) {
            const checkedBoxes = radCheckboxes.filter(cb => cb.checked);
            if (checkedBoxes.length === 0 && customRadExams.size === 0) {
                e.preventDefault();
                alert('يرجى اختيار فحص أشعة واحد على الأقل قبل إرسال الطلب.');
                if (searchInput) searchInput.focus();
                return;
            }

            const submitBtns = radForm.querySelectorAll('button[type="submit"]');
            submitBtns.forEach(btn => {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> جارٍ الإرسال...';
            });
        });

        renderSelectedChips();
    }

    // تشغيل أنظمة الاختيار والمخططات السريرية
    setupFastDoctorLabSelection();
    setupFastDoctorRadiologySelection();

    const growthTab = document.getElementById('growth-tab');
    if (growthTab) {
        growthTab.addEventListener('shown.bs.tab', function() {
            setTimeout(initNicuGrowthChart, 50);
        });
        if (growthTab.classList.contains('active')) {
            setTimeout(initNicuGrowthChart, 100);
        }
    }

    // ==================== 3. وصفة أدوية الخدج (Prescription Workstation + أدوية الخدج المضافة + الباقات السريعة) ====================
    const nicuMedicines = [
        @foreach($nicuCustomMedicines ?? [] as $cm)
        {
            id: 'custom_{{ $cm->id }}',
            name: @json($cm->name),
            form: @json($cm->dosage_form ?? ''),
            strength: @json($cm->strength ?? ''),
            source: 'nicu_custom',
            default_dose: @json($cm->default_dose ?? ''),
            default_route: @json($cm->default_route ?? ''),
            default_frequency: @json($cm->default_frequency ?? ''),
            default_duration_days: @json($cm->default_duration_days ?? '')
        },
        @endforeach
        @foreach($medicines as $m)
        { id: {{ $m->id }}, name: @json($m->name), form: @json($m->dosage_form ?? ''), strength: @json($m->strength ?? ''), source: 'pharmacy' },
        @endforeach
    ];

    let prescriptionRowIndex = 1;
    const btnAddMedRow = document.getElementById('btnAddMedicationRow');
    const prescriptionContainer = document.getElementById('prescriptionRowsContainer');
    const prescriptionCountSpan = document.getElementById('prescriptionRowsCount');

    window.setNicuRowDurationDays = function(btn, daysVal) {
        const row = btn.closest('.prescription-row');
        if (!row) return;
        const input = row.querySelector('.med-duration-days-input');
        if (input) input.value = daysVal;
    };

    function updatePrescriptionCount() {
        if (!prescriptionContainer || !prescriptionCountSpan) return;
        const rows = prescriptionContainer.querySelectorAll('.prescription-row');
        rows.forEach((row, idx) => {
            const numSpan = row.querySelector('.row-number');
            if (numSpan) numSpan.textContent = idx + 1;
        });
        prescriptionCountSpan.textContent = `${rows.length} أدوية مضافة`;
    }

    function applyMedicineDefaultsToRow(row, m) {
        if (!row || !m) return;
        if (m.default_dose) {
            const dIn = row.querySelector('input[name*="[dose]"]');
            if (dIn && !dIn.value) dIn.value = m.default_dose;
        }
        if (m.default_route) {
            const rSel = row.querySelector('select[name*="[route]"]');
            if (rSel) {
                const matchOpt = Array.from(rSel.options).find(o => o.value === m.default_route || o.text.includes(m.default_route));
                if (matchOpt) rSel.value = matchOpt.value;
            }
        }
        if (m.default_frequency) {
            const fSel = row.querySelector('select[name*="[frequency]"]');
            if (fSel) {
                const matchOpt = Array.from(fSel.options).find(o => o.value === m.default_frequency || o.text.includes(m.default_frequency));
                if (matchOpt) fSel.value = matchOpt.value;
            }
        }
        if (m.default_duration_days) {
            const daysIn = row.querySelector('.med-duration-days-input');
            if (daysIn && !daysIn.value) daysIn.value = m.default_duration_days;
        }
    }

    function attachMedAutocomplete(row) {
        const input = row.querySelector('.med-name-input');
        const menu = row.querySelector('.med-autocomplete-menu');
        if (!input || !menu) return;

        input.addEventListener('input', function() {
            const rawVal = this.value.trim();
            const query = rawVal.toLowerCase();
            if (!query) {
                menu.style.display = 'none';
                return;
            }
            const matches = nicuMedicines.filter(m =>
                m.name && m.name.toLowerCase().includes(query)
            ).slice(0, 18);

            menu.innerHTML = '';

            matches.forEach(m => {
                const item = document.createElement('a');
                item.href = 'javascript:void(0);';
                item.className = 'list-group-item list-group-item-action py-2';
                const badgeHtml = m.source === 'nicu_custom'
                    ? '<span class="badge bg-info-subtle text-info border border-info-subtle" style="font-size: 10px;">🍼 مضاف بالخدج</span>'
                    : '<span class="badge bg-light text-primary border" style="font-size: 10px;">صيدلية المستشفى</span>';
                item.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center">
                        <strong class="text-dark small">${m.name}</strong>
                        ${badgeHtml}
                    </div>
                    <small class="text-muted" style="font-size: 10px;">${m.form || ''} ${m.strength ? '• ' + m.strength : ''} ${m.default_dose ? '• جرعة معتادة: ' + m.default_dose : ''}</small>
                `;
                item.addEventListener('click', function(e) {
                    e.preventDefault();
                    input.value = m.name;
                    applyMedicineDefaultsToRow(row, m);
                    menu.style.display = 'none';
                });
                menu.appendChild(item);
            });

            const customItem = document.createElement('a');
            customItem.href = 'javascript:void(0);';
            customItem.className = 'list-group-item list-group-item-action py-2 bg-light border-top text-primary';
            customItem.innerHTML = `
                <div class="d-flex align-items-center">
                    <i class="fas fa-plus-circle me-2 text-success"></i>
                    <div>
                        <strong class="small d-block text-dark">اعتماد وإضافة الدواء المكتوب: "${rawVal}"</strong>
                        <small class="text-muted" style="font-size: 10px;">(سيُحفظ تلقائياً في دليل أدوية الخدج ليظهر بالبحث لاحقاً)</small>
                    </div>
                </div>
            `;
            customItem.addEventListener('click', function(e) {
                e.preventDefault();
                input.value = rawVal;
                menu.style.display = 'none';
            });
            menu.appendChild(customItem);

            menu.style.display = 'block';
        });

        document.addEventListener('click', function(e) {
            if (!row.contains(e.target)) {
                menu.style.display = 'none';
            }
        });

        input.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                menu.style.display = 'none';
            }
        });
    }

    function createNicuMedicationRow(prefill = null, pkgId = null) {
        if (!prescriptionContainer) return null;
        const idx = prescriptionRowIndex++;
        const newRow = document.createElement('div');
        newRow.className = 'card border bg-white p-2 mb-2 rounded-3 prescription-row';
        newRow.setAttribute('data-row', idx);
        if (pkgId) newRow.setAttribute('data-pkg-id', pkgId);

        newRow.innerHTML = `
            <div class="d-flex justify-content-between align-items-center mb-1">
                <strong class="text-success small"><i class="fas fa-pills me-1"></i> الدواء #<span class="row-number">${idx + 1}</span></strong>
                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 border-0 btn-remove-med-row" title="حذف الدواء"><i class="fas fa-times"></i></button>
            </div>

            <div class="mb-2 position-relative">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label class="form-label small fw-bold text-dark mb-0">اسم الدواء:</label>
                    <span class="text-muted" style="font-size: 11px;">(اختر من الصيدلية أو اكتب أي دواء مخصص بحرية)</span>
                </div>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="fas fa-capsules text-success"></i></span>
                    <input type="text" name="medications[${idx}][name]" class="form-control med-name-input" placeholder="اكتب اسم الدواء التجاري أو العلمي أو التركيبة المخصصة..." autocomplete="off" required>
                </div>
                <div class="list-group position-absolute w-100 shadow-lg mt-1 med-autocomplete-menu" style="max-height: 200px; overflow-y: auto; display: none; z-index: 1060;"></div>
            </div>

            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label small fw-bold mb-1">الجرعة (Dose):</label>
                    <input type="text" name="medications[${idx}][dose]" class="form-control form-control-sm" placeholder="مثال: 50 mg أو 0.5 ml" required>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-bold mb-1">مسار الإعطاء:</label>
                    <select name="medications[${idx}][route]" class="form-select form-select-sm">
                        <option value="وريدي IV">وريدي (IV)</option>
                        <option value="تسريب وريدي مستمر Infusion">تسريب وريدي مستمر</option>
                        <option value="فموي Oral">فموي (Oral)</option>
                        <option value="عضلي IM">عضلي (IM)</option>
                        <option value="استنشاق Nebulizer">استنشاق / رذاذ (Nebulizer)</option>
                        <option value="قطرات Drops">قطرات (Drops)</option>
                        <option value="موضعي Topical">موضعي (Topical)</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-bold mb-1">التكرار (Frequency):</label>
                    <select name="medications[${idx}][frequency]" class="form-select form-select-sm">
                        <option value="كل 8 ساعات (TID)">كل 8 ساعات (TID)</option>
                        <option value="كل 12 ساعة (BID)">كل 12 ساعة (BID)</option>
                        <option value="مرة يومياً (OD)">مرة يومياً (OD)</option>
                        <option value="كل 6 ساعات (QID)">كل 6 ساعات (QID)</option>
                        <option value="عند اللزوم (PRN)">عند اللزوم (PRN)</option>
                        <option value="جرعة وحيدة Stat">جرعة وحيدة (Single Dose)</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-bold mb-1">عدد الأيام (لعداد Day X of Y):</label>
                    <div class="input-group input-group-sm">
                        <input type="number" name="medications[${idx}][duration_days]" min="1" max="365" class="form-control form-control-sm med-duration-days-input" placeholder="مثال: 3 أو فارغ لمستمر">
                        <span class="input-group-text">يوم</span>
                    </div>
                    <div class="d-flex flex-wrap gap-1 mt-1">
                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, 3)">3</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, 5)">5</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, 7)">7</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, 10)">10</button>
                        <button type="button" class="btn btn-xs btn-outline-info py-0 px-1.5" style="font-size: 10px;" onclick="setNicuRowDurationDays(this, '')">مستمر</button>
                    </div>
                </div>
            </div>

            <div class="mb-1">
                <label class="form-label small mb-1">تعليمات وتوجيهات الطبيب:</label>
                <input type="text" name="medications[${idx}][instructions]" class="form-control form-control-sm" placeholder="مثال: يُعطى ببطء عبر مضخة المحاليل، يُحفظ بعيداً عن الضوء...">
            </div>
        `;

        newRow.querySelector('.btn-remove-med-row').addEventListener('click', function() {
            newRow.remove();
            updatePrescriptionCount();
        });

        if (prefill) {
            const nameIn = newRow.querySelector('.med-name-input');
            if (nameIn) nameIn.value = prefill.name || '';
            const doseIn = newRow.querySelector('input[name*="[dose]"]');
            if (doseIn) doseIn.value = prefill.dosage || prefill.dose || '';
            const routeSel = newRow.querySelector('select[name*="[route]"]');
            if (routeSel && prefill.route) {
                const opt = Array.from(routeSel.options).find(o => o.value === prefill.route || o.text.includes(prefill.route));
                if (opt) routeSel.value = opt.value;
            }
            const freqSel = newRow.querySelector('select[name*="[frequency]"]');
            if (freqSel && prefill.frequency) {
                const opt = Array.from(freqSel.options).find(o => o.value === prefill.frequency || o.text.includes(prefill.frequency));
                if (opt) freqSel.value = opt.value;
            }
            const daysIn = newRow.querySelector('.med-duration-days-input');
            if (daysIn) {
                if (prefill.duration_days) daysIn.value = prefill.duration_days;
                else if (prefill.duration) {
                    const m = String(prefill.duration).match(/(\d+)/);
                    if (m) daysIn.value = m[1];
                }
            }
            const instrIn = newRow.querySelector('input[name*="[instructions]"]');
            if (instrIn && prefill.instructions) instrIn.value = prefill.instructions;
        }

        prescriptionContainer.appendChild(newRow);
        attachMedAutocomplete(newRow);
        updatePrescriptionCount();
        return newRow;
    }

    if (prescriptionContainer) {
        prescriptionContainer.querySelectorAll('.prescription-row').forEach(row => {
            attachMedAutocomplete(row);
        });
    }

    if (btnAddMedRow && prescriptionContainer) {
        btnAddMedRow.addEventListener('click', function() {
            const newRow = createNicuMedicationRow(null, null);
            if (newRow) newRow.querySelector('.med-name-input').focus();
        });
    }

    // ==================== باقات أدوية الخدج السريعة والمفضلة (مثل الطبيب الاستشاري) ====================
    window.sortNicuQuickPkgChips = function() {
        const container = document.getElementById('nicuQuickPkgContainer');
        if (!container) return;
        const chips = Array.from(container.querySelectorAll('.nicu-pkg-chip-item'));
        if (chips.length <= 1) return;
        chips.sort((a, b) => {
            const sA = parseInt(a.getAttribute('data-is-starred') || '0', 10);
            const sB = parseInt(b.getAttribute('data-is-starred') || '0', 10);
            if (sB !== sA) return sB - sA;
            const uA = parseInt(a.getAttribute('data-usage') || '0', 10);
            const uB = parseInt(b.getAttribute('data-usage') || '0', 10);
            if (uB !== uA) return uB - uA;
            return (a.getAttribute('data-pkg-name') || '').localeCompare(b.getAttribute('data-pkg-name') || '', 'ar');
        });
        chips.forEach(c => container.appendChild(c));
    };

    window.toggleNicuPkgStar = function(btn, groupId) {
        if (!groupId) return;
        const chip = btn.closest('.nicu-pkg-chip-item');
        btn.disabled = true;
        fetch(`{{ url('medicine-groups') }}/${groupId}/toggle-star`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            if (data.success && chip) {
                const isStarred = data.is_starred;
                chip.setAttribute('data-is-starred', isStarred ? '1' : '0');
                btn.innerHTML = isStarred ? '<i class="fas fa-star text-dark fs-6"></i>' : '<i class="far fa-star fs-6"></i>';
                window.sortNicuQuickPkgChips();
            }
        }).catch(() => { btn.disabled = false; });
    };

    window.applyNicuMedPkg = function(chip, groupId) {
        if (!chip || !prescriptionContainer) return;
        const isApplied = chip.getAttribute('data-applied') === '1';

        if (isApplied) {
            prescriptionContainer.querySelectorAll(`.prescription-row[data-pkg-id="${groupId}"]`).forEach(r => r.remove());
            updatePrescriptionCount();
            chip.setAttribute('data-applied', '0');
            chip.classList.remove('active');
            const chk = chip.querySelector('.pkg-check-indicator');
            if (chk) chk.remove();
            fetch(`{{ url('medicine-groups') }}/${groupId}/decrement-usage`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
            }).then(r => r.json()).then(d => {
                if (d.success) {
                    chip.setAttribute('data-usage', d.usage_count);
                    const n = chip.querySelector('.usage-num');
                    if (n) n.textContent = d.usage_count;
                    window.sortNicuQuickPkgChips();
                }
            });
            return;
        }

        const meds = JSON.parse(chip.getAttribute('data-meds') || '[]');
        // إذا كان السطر الأول فارغاً تماماً نحذفه قبل إدراج الباقة لتبقى القائمة نظيفة
        const existingRows = prescriptionContainer.querySelectorAll('.prescription-row');
        if (existingRows.length === 1) {
            const firstName = existingRows[0].querySelector('.med-name-input')?.value?.trim();
            if (!firstName) existingRows[0].remove();
        }
        meds.forEach(med => createNicuMedicationRow(med, groupId));

        chip.setAttribute('data-applied', '1');
        chip.classList.add('active');
        const clickArea = chip.querySelector('.nicu-pkg-content-click');
        if (clickArea && !chip.querySelector('.pkg-check-indicator')) {
            const check = document.createElement('span');
            check.className = 'badge bg-success text-white rounded-pill ms-1 pkg-check-indicator';
            check.style.fontSize = '0.65rem';
            check.innerHTML = '<i class="fas fa-check"></i>';
            clickArea.appendChild(check);
        }

        fetch(`{{ url('medicine-groups') }}/${groupId}/increment-usage`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        }).then(r => r.json()).then(d => {
            if (d.success) {
                chip.setAttribute('data-usage', d.usage_count);
                const n = chip.querySelector('.usage-num');
                if (n) n.textContent = d.usage_count;
                window.sortNicuQuickPkgChips();
            }
        });
    };

    window.openNicuSavePkgModal = function() {
        if (!prescriptionContainer) return;
        const rows = prescriptionContainer.querySelectorAll('.prescription-row');
        const meds = [];
        rows.forEach(row => {
            const name = (row.querySelector('.med-name-input')?.value || '').trim();
            if (!name) return;
            meds.push({
                name: name,
                dosage: row.querySelector('input[name*="[dose]"]')?.value || '',
                route: row.querySelector('select[name*="[route]"]')?.value || '',
                frequency: row.querySelector('select[name*="[frequency]"]')?.value || '',
                duration_days: row.querySelector('.med-duration-days-input')?.value || null,
                instructions: row.querySelector('input[name*="[instructions]"]')?.value || ''
            });
        });

        if (meds.length === 0) {
            alert('يرجى كتابة دواء واحد على الأقل في الوصفة قبل الحفظ كباقة.');
            return;
        }
        window._pendingNicuPkgMeds = meds;
        document.getElementById('nicuSavePkgName').value = '';
        document.getElementById('nicuSavePkgDesc').value = '';
        document.getElementById('nicuSaveRxPkgError').classList.add('d-none');
        new bootstrap.Modal(document.getElementById('nicuSaveRxPkgModal')).show();
    };

    window.submitNicuSavePkg = function(btn) {
        const name = (document.getElementById('nicuSavePkgName').value || '').trim();
        const err = document.getElementById('nicuSaveRxPkgError');
        if (!name) {
            err.textContent = 'يرجى إدخال اسم الباقة.';
            err.classList.remove('d-none');
            return;
        }
        err.classList.add('d-none');
        btn.disabled = true;

        fetch("{{ route('medicine-groups.save-from-visit') }}", {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            body: JSON.stringify({
                department: 'nicu',
                name: name,
                description: document.getElementById('nicuSavePkgDesc').value || '',
                is_public: document.getElementById('nicuSavePkgIsPublic').checked ? 1 : 0,
                medications: window._pendingNicuPkgMeds || []
            })
        })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            if (data.success && data.group) {
                const wrapper = document.getElementById('nicuQuickPkgWrapper');
                const container = document.getElementById('nicuQuickPkgContainer');
                if (wrapper) wrapper.style.display = 'block';
                if (container) {
                    const isPub = data.group.is_public;
                    const chip = document.createElement('div');
                    chip.className = `nicu-pkg-chip-item d-inline-flex align-items-center btn btn-sm ${isPub ? 'btn-outline-primary border-primary' : 'btn-outline-success border-success'} rounded-pill p-1 pe-3 transition-all`;
                    chip.setAttribute('data-id', data.group.id);
                    chip.setAttribute('data-is-starred', '0');
                    chip.setAttribute('data-usage', '0');
                    chip.setAttribute('data-meds', JSON.stringify(data.group.meds || []));
                    chip.setAttribute('data-pkg-name', data.group.name);
                    chip.innerHTML = `
                        <button type="button" class="btn btn-sm btn-link p-0 me-2 text-decoration-none nicu-pkg-star-btn text-muted opacity-50" onclick="event.stopPropagation(); window.toggleNicuPkgStar(this, ${data.group.id});"><i class="far fa-star fs-6"></i></button>
                        <span class="nicu-pkg-content-click d-inline-flex align-items-center cursor-pointer" onclick="window.applyNicuMedPkg(this.closest('.nicu-pkg-chip-item'), ${data.group.id})">
                            <i class="${isPub ? 'fas fa-hospital text-primary' : 'fas fa-layer-group text-success'} me-1"></i>
                            <strong>${data.group.name}</strong>
                            <span class="badge ${isPub ? 'bg-primary text-white' : 'bg-success-subtle text-success'} rounded-pill ms-1">${data.group.medicines_count}${isPub ? ' (عامة)' : ''}</span>
                        </span>
                    `;
                    container.appendChild(chip);
                }
                const modalEl = document.getElementById('nicuSaveRxPkgModal');
                const modalInst = bootstrap.Modal.getInstance(modalEl);
                if (modalInst) modalInst.hide();
            } else {
                err.textContent = data.message || 'حدث خطأ أثناء الحفظ.';
                err.classList.remove('d-none');
            }
        }).catch(() => {
            btn.disabled = false;
            err.textContent = 'تعذر الاتصال بالخادم.';
            err.classList.remove('d-none');
        });
    };

    // إغلاق أي قائمة منسدلة عند النقر خارجها
    document.addEventListener('click', function(e) {
        if (!e.target.closest('#docLabSearchInput') && !e.target.closest('#docLabAutocompleteMenu')) {
            const labMenu = document.getElementById('docLabAutocompleteMenu');
            if (labMenu) labMenu.style.display = 'none';
        }
        if (!e.target.closest('.med-name-input') && !e.target.closest('.med-autocomplete-menu')) {
            document.querySelectorAll('.med-autocomplete-menu').forEach(m => m.style.display = 'none');
        }
    });
});

// دوال إدارة وتأكيد تعديل البيانات السريرية (عمر الحمل ووزن الطفل)
function confirmEditClinicalProfile() {
    const doEdit = () => {
        const displayCard = document.getElementById('clinicalProfileDisplayCard');
        const editForm = document.getElementById('clinicalProfileEditForm');
        if (displayCard) displayCard.classList.add('d-none');
        if (editForm) {
            editForm.classList.remove('d-none');
            const inputWeight = document.getElementById('input_birth_weight');
            if (inputWeight) inputWeight.focus();
        }
    };

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: 'هل أنت متأكد من تعديل هذه البيانات؟',
            text: 'يؤثر تعديل عمر الحمل ووزن الطفل على الحسابات السريرية، جرعات الأدوية، وشرائح تغطية الضمان الصحي للطفل.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#e0a800',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="fas fa-edit me-1"></i> نعم، أريد التعديل',
            cancelButtonText: 'إلغاء'
        }).then((result) => {
            if (result.isConfirmed) {
                doEdit();
            }
        });
    } else {
        if (confirm('هل أنت متأكد من تعديل هذه البيانات؟')) {
            doEdit();
        }
    }
}

function cancelEditClinicalProfile() {
    const displayCard = document.getElementById('clinicalProfileDisplayCard');
    const editForm = document.getElementById('clinicalProfileEditForm');
    if (displayCard) displayCard.classList.remove('d-none');
    if (editForm) editForm.classList.add('d-none');
}

// ==================== السكانر المباشر وأرشفة تعهد الخدج والمرفقات ====================
const nicuScanTargets = {
    consent: {
        btn: 'scan_consent_btn',
        scanInput: 'scanned_consent',
        fileInput: 'consent_file',
        previewBox: 'preview_consent',
        previewText: 'text_consent',
        imgWrap: 'img_wrap_consent',
        imgEl: 'img_preview_consent'
    },
    general_attachment: {
        btn: 'scan_general_attachment_btn',
        scanInput: 'scanned_general_attachment',
        fileInput: 'general_attachment_file',
        previewBox: 'preview_general_attachment',
        previewText: 'text_general_attachment'
    }
};

window.scanNicuDocument = async function(targetKey) {
    const cfg = nicuScanTargets[targetKey];
    if (!cfg) return;

    const btn = document.getElementById(cfg.btn);
    const scanInput = document.getElementById(cfg.scanInput);
    const fileInput = document.getElementById(cfg.fileInput);
    const previewBox = document.getElementById(cfg.previewBox);
    const previewText = document.getElementById(cfg.previewText);
    const imgWrap = cfg.imgWrap ? document.getElementById(cfg.imgWrap) : null;
    const imgEl = cfg.imgEl ? document.getElementById(cfg.imgEl) : null;

    if (!btn) return;
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> جاري المسح...';

    const endpoints = ['http://127.0.0.1:5000/scan', 'http://127.0.0.1:37426/scan'];
    let response = null;
    let lastError = null;

    for (const endpoint of endpoints) {
        try {
            const res = await fetch(endpoint, { method: 'POST', mode: 'cors' });
            if (res.ok) {
                response = res;
                break;
            }
        } catch (err) {
            lastError = err;
        }
    }

    try {
        if (!response) {
            throw lastError || new Error('تعذر الاتصال بالسكانر');
        }
        const blob = await response.blob();
        const reader = new FileReader();
        reader.onloadend = function() {
            const base64data = reader.result;
            if (fileInput) fileInput.value = '';
            if (scanInput) scanInput.value = base64data;
            if (previewText) previewText.innerHTML = '<i class="fas fa-camera me-1"></i> تم سحب الصورة من السكانر بنجاح';
            if (previewBox) previewBox.style.display = 'block';
            if (imgWrap && imgEl) {
                imgEl.src = base64data;
                imgWrap.classList.remove('d-none');
            }
        };
        reader.readAsDataURL(blob);
    } catch (err) {
        console.error('NICU Scanner error:', err);
        alert('برنامج السكانر غير مشغل أو غير متصل. تأكد من تشغيل (تشغيل_السكانر_التلقائي.bat) أو استخدم زر "اختيار ملف".');
    } finally {
        btn.disabled = false;
        btn.innerHTML = origHtml;
    }
};

window.previewNicuUploadFile = function(input, targetKey) {
    const cfg = nicuScanTargets[targetKey];
    if (!cfg || !input.files || !input.files[0]) return;

    const scanInput = document.getElementById(cfg.scanInput);
    const previewBox = document.getElementById(cfg.previewBox);
    const previewText = document.getElementById(cfg.previewText);
    const imgWrap = cfg.imgWrap ? document.getElementById(cfg.imgWrap) : null;
    const imgEl = cfg.imgEl ? document.getElementById(cfg.imgEl) : null;

    if (scanInput) scanInput.value = '';
    if (previewText) previewText.innerHTML = '<i class="fas fa-file-alt me-1"></i> تم اختيار ملف: ' + input.files[0].name;
    if (previewBox) previewBox.style.display = 'block';

    if (imgWrap && imgEl) {
        if (input.files[0].type && input.files[0].type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = e => {
                imgEl.src = e.target.result;
                imgWrap.classList.remove('d-none');
            };
            reader.readAsDataURL(input.files[0]);
        } else {
            imgWrap.classList.add('d-none');
            imgEl.src = '';
        }
    }
};

window.clearNicuScan = function(targetKey) {
    const cfg = nicuScanTargets[targetKey];
    if (!cfg) return;
    const scanInput = document.getElementById(cfg.scanInput);
    const fileInput = document.getElementById(cfg.fileInput);
    const previewBox = document.getElementById(cfg.previewBox);
    const imgWrap = cfg.imgWrap ? document.getElementById(cfg.imgWrap) : null;
    const imgEl = cfg.imgEl ? document.getElementById(cfg.imgEl) : null;

    if (scanInput) scanInput.value = '';
    if (fileInput) fileInput.value = '';
    if (previewBox) previewBox.style.display = 'none';
    if (imgWrap) imgWrap.classList.add('d-none');
    if (imgEl) imgEl.src = '';
};

window.openCancelNicuReqModal = function(reqId, description) {
    const modalEl = document.getElementById('cancelNicuReqModal');
    const form = document.getElementById('cancelNicuReqForm');
    const descEl = document.getElementById('cancelNicuReqDesc');
    
    if (descEl) descEl.textContent = description || ('طلب #' + reqId);
    if (form) form.action = `{{ url('nicu/reservations/' . $reservation->id . '/requests') }}/${reqId}/cancel`;
    
    if (typeof bootstrap !== 'undefined' && modalEl) {
        new bootstrap.Modal(modalEl).show();
    }
};

document.addEventListener('DOMContentLoaded', function() {
    const modalGuardianInput = document.getElementById('modalGuardianNameInput');
    const modalPrintLink = document.getElementById('modalPrintConsentLink');
    if (modalGuardianInput && modalPrintLink) {
        const basePrintUrl = @json(route('nicu.print.admission-consent', $reservation));
        const syncConsentPrintUrl = () => {
            const gName = modalGuardianInput.value.trim();
            modalPrintLink.href = gName ? `${basePrintUrl}?guardian_name=${encodeURIComponent(gName)}` : basePrintUrl;
        };
        modalGuardianInput.addEventListener('input', syncConsentPrintUrl);
        syncConsentPrintUrl();
    }

    @if(session('show_consent_prompt'))
        const consentModalEl = document.getElementById('admissionConsentModal');
        if (consentModalEl && typeof bootstrap !== 'undefined') {
            new bootstrap.Modal(consentModalEl).show();
        }
    @endif

    @if(session('auto_open_consent_print'))
        window.open(@json(route('nicu.print.admission-consent', $reservation)), '_blank');
    @endif
});
</script>
@endpush

<!-- مودال إلغاء طلب الفحص في الخدج -->
<div class="modal fade" id="cancelNicuReqModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-exclamation-triangle me-2"></i> {{ __("تأكيد إلغاء طلب الفحص") }}
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="cancelNicuReqForm" method="POST">
                @csrf
                <div class="modal-body p-4 text-end">
                    <p class="fs-6 text-dark mb-2">
                        {{ __("هل أنت متأكد من رغبتك في إلغاء الطلب:") }} <strong id="cancelNicuReqDesc" class="text-danger"></strong>{{ app()->getLocale() === 'en' ? '?' : '؟' }}
                    </p>
                    <div class="alert alert-warning py-2 px-3 small border-0 mb-3">
                        <i class="fas fa-info-circle me-1"></i> {{ __("سيتم وسم الطلب كـ [ملغي] داخل إضبارة الطفل، وإزالته فوراً وتلقائياً من طابور الفحص في المختبر / الأشعة ومن كاشير التحاليل لمنع تكرار القيود.") }}
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-muted">{{ __("سبب الإلغاء (اختياري):") }}</label>
                        <input type="text" name="cancel_reason" class="form-control form-control-sm" placeholder="{{ __("مثال: تحسن حالة الطفل، طلب الطبيب، عدم الحاجة...") }}" value="{{ __("إلغاء الطلب من قسم الخدج") }}">
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">{{ __("تراجع") }}</button>
                    <button type="submit" class="btn btn-danger fw-bold px-4">
                        <i class="fas fa-check me-1"></i> {{ __("نعم، إلغاء الطلب الآن") }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('nicu.partials.convert-insurance-modal')
@endsection
