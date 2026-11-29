@extends('layouts.app')

@section('styles')
<style>
body {
    background-color: #f1f5f9 !important;
    color: #0f172a;
    font-size: 0.88rem;
}

.compact-card {
    background: #ffffff !important;
    border: 1px solid #cbd5e1 !important;
    border-radius: 8px !important;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04) !important;
    margin-bottom: 12px;
    overflow: visible;
}

/* ICD-10 Style Autocomplete for Supervising Doctor */
.icd10-autocomplete-wrapper {
    position: relative;
}
.icd10-autocomplete-dropdown {
    position: absolute;
    top: calc(100% + 4px);
    right: 0;
    left: 0;
    width: 100%;
    z-index: 1065;
    max-height: 290px;
    overflow-y: auto;
    background: #ffffff;
    border: 2px solid #005a9c;
    border-radius: 10px;
    box-shadow: 0 16px 35px rgba(0, 0, 0, 0.22);
}
.icd10-dropdown-header {
    background: linear-gradient(135deg, #f0f7ff, #e0f2fe);
    border-bottom: 2px solid #bae6fd;
    padding: 7px 14px;
    font-size: 0.8rem;
    font-weight: 700;
    color: #0369a1;
    position: sticky;
    top: 0;
    z-index: 2;
}
.icd10-item {
    padding: 10px 14px;
    border-bottom: 1px solid #e2e8f0;
    cursor: pointer;
    transition: all 0.15s ease;
    text-align: right;
    background: #ffffff;
}
.icd10-item:hover, .icd10-item.active {
    background-color: #f0f7ff !important;
    border-right: 4px solid #005a9c;
}
.icd10-item:last-child {
    border-bottom: none;
}
.icd10-code-badge {
    font-family: monospace;
    font-weight: 800;
    font-size: 0.8rem;
    background: linear-gradient(135deg, #005a9c, #0284c7);
    color: #ffffff;
    padding: 2px 8px;
    border-radius: 5px;
    display: inline-block;
}
.icd10-category-badge {
    font-size: 0.74rem;
    color: #475569;
    background-color: #f1f5f9;
    padding: 2px 7px;
    border-radius: 5px;
    font-weight: 600;
    border: 1px solid #e2e8f0;
}
.icd10-title-ar {
    font-weight: 700;
    color: #0f172a;
    font-size: 0.9rem;
}
.icd10-empty-hint {
    padding: 18px;
    text-align: center;
    color: #64748b;
    background: #ffffff;
}

.compact-card-header {
    background: #ffffff !important;
    border-bottom: 1px solid #e2e8f0 !important;
    padding: 8px 14px !important;
    cursor: pointer;
    user-select: none;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.compact-card-header:hover {
    background: #f8fafc !important;
}

.compact-card-body {
    padding: 12px 14px !important;
    background: #ffffff !important;
}

.form-label {
    color: #1e293b !important;
    font-weight: 700 !important;
    font-size: 0.82rem !important;
    margin-bottom: 3px !important;
}

#bedReservationForm .form-control,
#bedReservationForm .form-select {
    background-color: #ffffff !important;
    border: 1.5px solid #94a3b8 !important;
    border-radius: 5px !important;
    color: #0f172a !important;
    font-weight: 600 !important;
    font-size: 0.85rem !important;
    padding: 0.3rem 0.55rem !important;
    min-height: 34px !important;
    height: 34px !important;
    transition: border-color 0.2s, box-shadow 0.2s !important;
}

#bedReservationForm .form-control:focus,
#bedReservationForm .form-select:focus {
    border-color: #2563eb !important;
    box-shadow: 0 0 0 2.5px rgba(37, 99, 235, 0.15) !important;
    outline: none !important;
}

/* Room Tiles Styles */
.room-tile {
    width: 82px;
    height: 72px;
    border-width: 2.5px;
    border-style: solid;
    border-radius: 8px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    position: relative;
    background: #ffffff;
    transition: all 0.2s ease;
    margin: 2px;
    user-select: none;
}

.room-tile:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.12);
}

.room-tile.selected {
    box-shadow: 0 0 0 3px #2563eb, 0 4px 12px rgba(37, 99, 235, 0.3) !important;
    transform: scale(1.05);
}

.room-number {
    font-weight: 800;
    font-size: 1rem;
    text-align: center;
    line-height: 1.1;
    margin-bottom: 2px;
}

.room-badges {
    position: absolute;
    top: 2px;
    right: 2px;
}

.room-status {
    position: absolute;
    bottom: 3px;
    left: 4px;
}

.status-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;
}

.room-actions {
    position: absolute;
    top: 2px;
    left: 2px;
}

.room-selectable {
    cursor: pointer;
}

.room-selectable[data-available="0"] {
    cursor: not-allowed !important;
    opacity: 0.7;
}

.nav-pills .nav-link {
    font-size: 0.8rem;
    padding: 0.25rem 0.65rem;
    color: #475569;
    font-weight: 600;
    border-radius: 6px;
}

.nav-pills .nav-link.active {
    background-color: #2563eb;
    color: #ffffff;
}
</style>
@endsection

@section('content')
<div class="container-fluid px-3 py-2">
    @php
        $pUser = $selectedPatient?->user;
        $pName = $pUser?->name ?? __('غير محدد');
        $pNatId = $selectedPatient?->national_id ?? '-';
        $pPhone = $selectedPatient?->phone_number ?? '-';
        $pAge = $selectedPatient?->age ? ($selectedPatient->age . ' سنة') : '-';
        $pInsType = $selectedPatient?->insurance_type ?? 'none';
        $pCardNo = $selectedPatient?->insurance_card_number;
    @endphp

    <!-- الشريط العلوي الاحترافي لإضبارة المريض ومسار الرقود -->
    <div class="card border-0 shadow-xs mb-3 rounded-3" style="background: linear-gradient(135deg, #1e293b 0%, #334155 100%); color: #fff;">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-primary px-2.5 py-1.5 fs-7 rounded-pill">
                    <i class="fas fa-bed me-1"></i> {{ __('حجز رقود سريري مبدئي') }}
                </span>
                <span class="text-white-50">|</span>
                <div class="d-flex align-items-center gap-1.5">
                    <i class="fas fa-user-circle text-info fs-5"></i>
                    <strong class="fs-6 text-white" id="bannerPatientName">{{ $pName }}</strong>
                </div>
                <span class="text-white-50">|</span>
                <span class="small text-light">
                    {{ __('الهوية:') }} <strong class="text-white" id="bannerPatientNatId">{{ $pNatId }}</strong>
                </span>
                <span class="text-white-50">|</span>
                <span class="small text-light">
                    {{ __('الهاتف:') }} <strong class="text-white" id="bannerPatientPhone">{{ $pPhone }}</strong>
                </span>
                <span class="text-white-50">|</span>
                <span class="small text-light">
                    {{ __('العمر:') }} <strong class="text-white" id="bannerPatientAge">{{ $pAge }}</strong>
                </span>
                <span class="text-white-50">|</span>
                <span class="badge {{ $pInsType === 'none' ? 'bg-secondary' : ($pInsType === 'moi' ? 'bg-primary' : 'bg-success') }} px-2 py-1 rounded-pill" id="bannerInsuranceBadge">
                    <i class="fas {{ $pInsType === 'none' ? 'fa-money-bill-wave' : 'fa-shield-alt' }} me-1"></i>
                    {{ $pInsType === 'none' ? __('نقد خاص (كاش)') : ($pInsType === 'moi' ? __('ضمان قوى الأمن الداخلي') : __('الضمان الصحي الوطني')) }}
                </span>
            </div>

            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('bed-reservations.index') }}" class="btn btn-sm btn-outline-light rounded-pill px-3 py-1 shadow-xs" style="font-size: 0.82rem;">
                    <i class="fas fa-list me-1"></i> {{ __('قائمة الحجوزات') }}
                </a>
                <a href="{{ $selectedPatient ? route('inquiry.patients.dossier.print', $selectedPatient->id) : '#' }}" target="_blank" class="btn btn-sm btn-outline-info rounded-pill px-3 py-1 shadow-xs" id="bannerDossierBtn" style="font-size: 0.82rem; {{ $selectedPatient ? '' : 'display: none;' }}">
                    <i class="fas fa-print me-1"></i> {{ __('طباعة الإضبارة') }}
                </a>
            </div>
        </div>
    </div>

    <!-- نموذج حجز الرقود المبدئي بتقسيم ثنائي مطابق للعمليات -->
    <form action="{{ route('bed-reservations.store') }}" method="POST" id="bedReservationForm" enctype="multipart/form-data">
        @csrf

        <div class="row g-3">
            <!-- العمود الأيمن (col-lg-5): بيانات المريض، الطبيب، القسم، والمستندات -->
            <div class="col-lg-5 col-xl-5">

                <!-- الكارت 1: بيانات المريض، الطبيب المعالج، القسم، والمستندات -->
                <div class="compact-card mb-3">
                    <div class="compact-card-header" data-bs-toggle="collapse" data-bs-target="#collapseStayInfo" aria-expanded="true">
                        <div class="d-flex align-items-center">
                            <span class="badge bg-primary rounded-circle p-1 me-2" style="width:20px;height:20px;display:inline-flex;align-items:center;justify-content:center;font-size:0.7rem;">1</span>
                            <h6 class="mb-0 fw-bold text-dark" style="font-size:0.9rem;">
                                <i class="fas fa-notes-medical text-primary me-1"></i>
                                {{ __('بيانات المريض، الطبيب، ومسار التغطية') }}
                            </h6>
                        </div>
                        <i class="fas fa-chevron-down text-muted"></i>
                    </div>

                    <div id="collapseStayInfo" class="collapse show">
                        <div class="compact-card-body">

                            <!-- قسم تحديد مسار التغطية (ضمان أم كاش) -->
                            <div id="patientInsuranceSection" style="{{ ($selectedPatient && $pInsType !== 'none') ? '' : 'display: none;' }}" class="mb-3">
                                <div class="p-2.5 border rounded-3 bg-light border-primary shadow-2xs">
                                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2 pb-1.5 border-bottom">
                                        <span class="badge bg-success px-2 py-1">
                                            <i class="fas fa-shield-alt me-1"></i>
                                            <span id="patientInsuranceBadgeLabel">{{ $pInsType === 'moi' ? __('مشمول بضمان قوى الأمن الداخلي') : __('مشمول بالضمان الصحي الوطني') }}</span>
                                        </span>
                                        <span class="text-muted small" id="patientInsuranceCardSpan" style="{{ $pCardNo ? '' : 'display: none;' }}">
                                            <i class="fas fa-id-card me-1 text-primary"></i> {{ __('الهوية:') }} <b id="patientInsuranceCardNo">{{ $pCardNo ?: '-' }}</b>
                                        </span>
                                    </div>

                                    <div class="d-flex flex-column gap-1.5 p-2 bg-white rounded border">
                                        <div class="form-check m-0">
                                            <input class="form-check-input" type="radio" name="apply_insurance" id="stay_apply_insurance_yes" value="1" {{ old('apply_insurance', '1') == '1' ? 'checked' : '' }}>
                                            <label class="form-check-label fw-bold text-success cursor-pointer" for="stay_apply_insurance_yes">
                                                <i class="fas fa-check-circle me-1"></i>
                                                <span id="stay_insurance_option_text">{{ $pInsType === 'moi' ? __('🛡️ حجز تحت مظلة ضمان قوى الأمن الداخلي (MOI)') : __('🛡️ حجز تحت مظلة هيئة الضمان الصحي الوطني') }}</span>
                                            </label>
                                        </div>
                                        <div class="form-check m-0">
                                            <input class="form-check-input" type="radio" name="apply_insurance" id="stay_apply_insurance_no" value="0" {{ old('apply_insurance') === '0' ? 'checked' : '' }}>
                                            <label class="form-check-label fw-bold text-secondary cursor-pointer" for="stay_apply_insurance_no">
                                                <i class="fas fa-money-bill-wave me-1"></i>
                                                {{ __('💵 حجز نقدي خاص (كاش كامل خارج الضمان)') }}
                                            </label>
                                        </div>
                                    </div>
                                    <small class="text-muted d-block mt-1" style="font-size:0.75rem;"><i class="fas fa-info-circle me-1"></i>{{ __('يعتمد لدى الكاشير عند تسديد الحساب واحتساب المطالبات.') }}</small>
                                </div>
                            </div>

                            <!-- المريض (محدد مسبقاً ومعروض في الشريط العلوي، أو قائمة اختيار إذا لم يُحدد مسبقاً) -->
                            @if($selectedPatient)
                                <input type="hidden" name="patient_id" id="patient_id" value="{{ $selectedPatient->id }}">
                            @else
                                <div class="mb-2.5">
                                    <label for="patient_id" class="form-label">
                                        {{ __('المريض') }} <span class="text-danger">*</span>
                                    </label>
                                    <select name="patient_id" id="patient_id" class="form-select @error('patient_id') is-invalid @enderror" required>
                                        <option value="">{{ __('اختر المريض') }}</option>
                                        @foreach($patients as $patient)
                                            @php
                                                $userName = optional($patient->user)->name ?? __('غير معروف');
                                                $insType = $patient->insurance_type ?? 'none';
                                            @endphp
                                            <option value="{{ $patient->id }}"
                                                    data-name="{{ $userName }}"
                                                    data-national-id="{{ $patient->national_id ?? '-' }}"
                                                    data-phone="{{ $patient->phone_number ?? '-' }}"
                                                    data-age="{{ $patient->age ? ($patient->age . ' سنة') : '-' }}"
                                                    data-insurance-type="{{ $insType }}"
                                                    data-card-no="{{ $patient->insurance_card_number ?? '' }}"
                                                    data-dossier-url="{{ route('inquiry.patients.dossier.print', $patient->id) }}"
                                                    {{ old('patient_id', request('patient_id')) == $patient->id ? 'selected' : '' }}>
                                                {{ $userName }} ({{ $patient->national_id ?? $patient->phone_number }})
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('patient_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endif

                            <!-- الطبيب المعالج / المشرف (بحث فوري مطابق لـ ICD-10) -->
                            @php
                                $selectedDocId = old('doctor_id', request('doctor_id'));
                                $selectedDoc = $selectedDocId ? $doctors->firstWhere('id', (int)$selectedDocId) : null;
                                $selectedDocName = $selectedDoc ? ('د. ' . (optional($selectedDoc->user)->name ?? 'غير معروف')) : '';
                                $doctorsJson = $doctors->map(fn ($d) => [
                                    'id' => $d->id,
                                    'name' => 'د. ' . (optional($d->user)->name ?? 'غير معروف'),
                                    'specialization' => $d->specialization ?: 'عام',
                                    'department' => optional($d->department)->name ?? '',
                                ])->values();
                            @endphp
                            <div class="mb-2.5">
                                <label for="doctor_search_input" class="form-label">
                                    {{ __('الطبيب المعالج / المشرف') }} <span class="text-danger">*</span>
                                </label>
                                <div class="icd10-autocomplete-wrapper">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white border-end-0" style="border: 1.5px solid #94a3b8; border-left: 0 !important;">
                                            <i class="fas fa-user-md text-primary"></i>
                                        </span>
                                        <input type="text"
                                               id="doctor_search_input"
                                               class="form-control border-start-0 @error('doctor_id') is-invalid @enderror"
                                               autocomplete="off"
                                               placeholder="{{ __('اكتب اسم الطبيب المشرف أو التخصص للبحث...') }}"
                                               value="{{ $selectedDocName }}">
                                        <button type="button"
                                                id="doctor_clear_btn"
                                                class="btn btn-outline-secondary {{ $selectedDocId ? '' : 'd-none' }}"
                                                title="{{ __('مسح') }}"
                                                style="height: 34px;">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                    <input type="hidden" name="doctor_id" id="doctor_id" value="{{ $selectedDocId }}" required>
                                    <div id="doctor_autocomplete_dropdown" class="icd10-autocomplete-dropdown shadow-lg d-none"></div>
                                </div>
                                @error('doctor_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>

                            <!-- تاريخ ووقت الرقود -->
                            <div class="row g-2 mb-2.5">
                                <div class="col-md-6">
                                    <label for="scheduled_date" class="form-label">
                                        {{ __('تاريخ الرقود') }} <span class="text-danger">*</span>
                                    </label>
                                    <input type="date" name="scheduled_date" id="scheduled_date"
                                           class="form-control @error('scheduled_date') is-invalid @enderror"
                                           value="{{ old('scheduled_date', date('Y-m-d')) }}" required>
                                    @error('scheduled_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                    <label for="scheduled_time" class="form-label">
                                        {{ __('وقت الرقود') }} <span class="text-danger">*</span>
                                    </label>
                                    <input type="time" name="scheduled_time" id="scheduled_time"
                                           class="form-control @error('scheduled_time') is-invalid @enderror"
                                           value="{{ old('scheduled_time', date('H:i')) }}" required>
                                    @error('scheduled_time') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <!-- سبب الإدخال / التشخيص المبدئي -->
                            <div class="mb-2.5">
                                <label for="admission_reason" class="form-label">
                                    {{ __('سبب الإدخال / الملاحظات') }}
                                </label>
                                <input type="text" name="admission_reason" id="admission_reason"
                                       class="form-control @error('admission_reason') is-invalid @enderror"
                                       value="{{ old('admission_reason') }}"
                                       placeholder="{{ __('سبب الرقود أو التشخيص المبدئي...') }}">
                                @error('admission_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <!-- قسم المستندات والسكانر الموحد -->
                            @include('surgeries.partials.documents-section')

                        </div>
                    </div>
                </div>

            </div>

            <!-- العمود الأيسر (col-lg-7): اختيار الغرفة والإقامة السريرية -->
            <div class="col-lg-7 col-xl-7">

                <!-- الكارت 2: اختيار الغرفة والإقامة السريرية بالطوابق -->
                <div class="compact-card mb-3">
                    <div class="compact-card-header" data-bs-toggle="collapse" data-bs-target="#collapseRoomStay" aria-expanded="true">
                        <div class="d-flex align-items-center">
                            <span class="badge bg-warning text-dark rounded-circle p-1 me-2" style="width:20px;height:20px;display:inline-flex;align-items:center;justify-content:center;font-size:0.7rem;">2</span>
                            <h6 class="mb-0 fw-bold text-dark" style="font-size:0.9rem;">
                                <i class="fas fa-door-open text-warning me-1"></i>
                                {{ __('اختيار الغرفة والإقامة السريرية') }} <span class="text-danger">*</span>
                            </h6>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span id="header_room_badge" class="badge bg-light text-muted border" style="font-size:0.75rem;">{{ __('لم يتم الاختيار') }}</span>
                            <i class="fas fa-chevron-down text-muted"></i>
                        </div>
                    </div>

                    <div id="collapseRoomStay" class="collapse show">
                        <div class="compact-card-body">

                            <input type="hidden" name="room_waiting_mode" id="room_waiting_mode" value="{{ old('room_waiting_mode', '0') }}">
                            <input type="hidden" name="room_id" id="room_id" value="{{ old('room_id', '') }}">

                            <!-- زر التبديل بين التخصيص المباشر ووضع الانتظار -->
                            <div class="d-flex flex-wrap gap-2 mb-2 p-2 bg-light rounded border">
                                <button type="button" class="btn btn-sm btn-primary fw-bold rounded-pill px-3" id="btnRoomDirectMode">
                                    <i class="fas fa-bed me-1"></i> {{ __('تخصيص غرفة مباشرة الآن') }}
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-warning text-dark fw-bold rounded-pill px-3" id="btnRoomWaitingMode">
                                    <i class="fas fa-hourglass-half me-1"></i> {{ __('وضع الانتظار (بدون غرفة حالياً — تُخصص لاحقاً)') }}
                                </button>
                            </div>

                            <div id="room_waiting_banner" class="alert alert-warning py-2 px-3 mb-2 d-none small fw-bold border-warning">
                                <i class="fas fa-hourglass-half me-1"></i>
                                {{ __('المريض في وضع انتظار الغرفة: سيتم حجز الرقود بدون إشغال غرفة حالياً (0 د.ع أجور غرفة مبدئياً) وتُخصص له الغرفة عند توفرها.') }}
                            </div>

                            <!-- شريط تفاصيل الغرفة المختارة -->
                            <div class="row g-2 mb-2 align-items-center" id="room_selection_bar">
                                <div class="col-md-9">
                                    <div class="px-3 py-2 bg-light rounded border d-flex justify-content-between align-items-center small flex-wrap gap-2">
                                        <div>
                                            <span class="text-muted">{{ __('الغرفة:') }}</span> <b id="selected_room_name" class="text-dark">{{ __('لم يتم الاختيار') }}</b>
                                            <span class="mx-2 text-muted">|</span>
                                            <span class="text-muted">{{ __('الحالة:') }}</span> <b id="selected_room_status" class="text-success">-</b>
                                        </div>
                                        <div>
                                            <span class="text-muted">{{ __('أجرة اليوم الأول (تثبيت الحجز):') }}</span>
                                            <b id="selected_room_fee_disp" class="badge bg-success fs-6 ms-1">0 {{ __('د.ع') }}</b>
                                        </div>
                                    </div>
                                    <div class="mt-1 text-muted small" style="font-size: 0.76rem;">
                                        <i class="fas fa-info-circle text-primary me-1"></i>
                                        <strong>{{ __('النظام الفندقي للرقود:') }}</strong> {{ __('لا توجد ليلة أولى مجانية؛ يبدأ عداد الأيام تلقائياً من لحظة إتمام الحجز وتُحسب كل ليلة بسعر الغرفة حتى التخريج.') }}
                                    </div>
                                </div>
                                <div class="col-md-3 text-end" id="clear_room_section" style="display: none;">
                                    <button type="button" class="btn btn-sm btn-outline-danger w-100" id="clear_room_btn" style="height:38px;">
                                        <i class="fas fa-times me-1"></i> {{ __('إلغاء الاختيار') }}
                                    </button>
                                </div>
                            </div>

                            <!-- دليل ألوان الغرف -->
                            <div class="d-flex gap-3 py-1 mb-2 small text-muted border-top border-bottom" style="font-size:0.75rem;">
                                <div><span class="badge bg-success me-1" style="width:7px;height:7px;display:inline-block;padding:0;"></span> {{ __('متاحة') }}</div>
                                <div><span class="badge bg-danger me-1" style="width:7px;height:7px;display:inline-block;padding:0;"></span> {{ __('محجوزة') }}</div>
                                <div><span class="badge bg-warning me-1" style="width:7px;height:7px;display:inline-block;padding:0;"></span> {{ __('صيانة') }}</div>
                                <div><span class="badge bg-warning text-dark me-1" style="width:7px;height:7px;display:inline-block;padding:0;"></span> VIP</div>
                            </div>

                            <!-- رسالة خطأ عند عدم اختيار غرفة -->
                            <div id="room_validation_error" class="alert alert-danger py-1.5 mb-2 d-none fw-bold" style="border-right: 4px solid #dc3545; font-size:0.82rem;">
                                <i class="fas fa-exclamation-triangle me-1"></i> {{ __('يرجى النقر على إحدى الغرف المتاحة (باللون الأخضر) لاختيارها للمريض، أو تفعيل وضع الانتظار.') }}
                            </div>

                            <!-- تبويبات الطوابق المدمجة -->
                            @php $roomsByFloor = $rooms->groupBy('floor'); @endphp
                            @if($roomsByFloor->isNotEmpty())
                            <div class="d-flex align-items-center justify-content-between mb-1.5" id="floorNavContainer">
                                <ul class="nav nav-pills gap-1" id="floorPills" role="tablist">
                                    @foreach($roomsByFloor as $floor => $floorRooms)
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link {{ $loop->first ? 'active' : '' }}"
                                                id="pills-floor-{{ $loop->index }}-tab"
                                                data-bs-toggle="pill"
                                                data-bs-target="#pills-floor-{{ $loop->index }}"
                                                type="button" role="tab">
                                            <i class="fas fa-layer-group me-1"></i> {{ $floor ?: 'عام' }}
                                            <span class="badge bg-secondary bg-opacity-75 ms-1" style="font-size:0.65rem;">{{ $floorRooms->count() }}</span>
                                        </button>
                                    </li>
                                    @endforeach
                                </ul>
                            </div>

                            <div class="tab-content" id="floorPillsContent">
                                @foreach($roomsByFloor as $floor => $floorRooms)
                                <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="pills-floor-{{ $loop->index }}" role="tabpanel">
                                    <div class="d-flex flex-wrap gap-1.5 p-2 bg-light rounded border">
                                        @foreach($floorRooms as $room)
                                        @php
                                            $activeSurgery = $room->surgeries->first();
                                            $activeBed = $room->bedReservations->first();
                                            $isOccupied = ($room->status === 'occupied') || $activeSurgery || $activeBed;
                                            $isMaintenance = ($room->status === 'maintenance');
                                            $isAvailable = ! $isOccupied && ! $isMaintenance && ($room->status === 'available');

                                            $borderHex = $isAvailable ? '#16a34a' : ($isMaintenance ? '#d97706' : '#dc2626');
                                            $typeBg = $room->room_type === 'vvip' ? 'bg-dark bg-opacity-10 border-dark' : ($room->room_type === 'vip' ? 'bg-warning bg-opacity-10' : '');
                                            $occupantName = $activeSurgery?->patient?->user?->name ?? $activeBed?->patient?->user?->name ?? null;

                                            $tooltipText = 'غرفة ' . $room->room_number . ' (' . $room->room_type_name . ') - ' . number_format($room->daily_fee) . ' د.ع/يوم';
                                            if ($isOccupied) {
                                                $tooltipText .= ' | ' . __('محجوزة') . ($occupantName ? ' للمريض: ' . $occupantName : '');
                                            } elseif ($isMaintenance) {
                                                $tooltipText .= ' | ' . __('صيانة');
                                            } else {
                                                $tooltipText .= ' | ' . __('متاحة للحجز');
                                            }
                                        @endphp
                                        <div class="room-tile room-selectable {{ $typeBg }}"
                                             data-room-id="{{ $room->id }}"
                                             data-room-fee="{{ (float)$room->daily_fee }}"
                                             data-room-type="{{ $room->room_type_name }}"
                                             data-room-number="{{ $room->room_number }}"
                                             data-available="{{ $isAvailable ? '1' : '0' }}"
                                             data-status-color="{{ $borderHex }}"
                                             data-bs-toggle="tooltip"
                                             data-bs-html="true"
                                             title="{{ $tooltipText }}"
                                             style="border-color: {{ $borderHex }}; {{ ! $isAvailable ? 'pointer-events: none; opacity: 0.65;' : 'cursor: pointer;' }}">

                                            <div class="room-number" style="color: {{ $borderHex }};">{{ $room->room_number }}</div>

                                            <div class="room-badges">
                                                @if($room->room_type === 'vip' || $room->room_type === 'vvip')
                                                    <span class="badge bg-warning text-dark" style="font-size: 0.6rem;">{{ strtoupper($room->room_type) }}</span>
                                                @endif
                                            </div>

                                            <div class="room-status">
                                                <span class="status-dot" style="background-color: {{ $borderHex }};"></span>
                                            </div>

                                            @if($isAvailable)
                                            <div class="room-actions" style="display: none;">
                                                <i class="fas fa-check-circle text-success" style="font-size: 0.85rem;"></i>
                                            </div>
                                            @endif
                                        </div>
                                        @endforeach
                                    </div>
                                </div>
                                @endforeach
                            </div>
                            @endif

                        </div>
                    </div>
                </div>

                <!-- أزرار الحفظ والإلغاء تحت الغرف -->
                <div class="d-flex flex-column gap-2 mb-3">
                    <button type="submit" class="btn btn-success btn-lg w-100 fw-bold shadow-sm" id="btnSubmitReservation" style="font-size: 1rem; border-radius: 8px;">
                        <i class="fas fa-save me-1"></i> {{ __('تأكيد وحفظ حجز الرقود السريري') }}
                    </button>
                    <a href="{{ route('bed-reservations.index') }}" class="btn btn-outline-danger w-100 btn-sm" style="border-radius: 6px;">
                        <i class="fas fa-times me-1"></i> {{ __('إلغاء والعودة لقائمة الحجوزات') }}
                    </a>
                </div>

                <div class="alert alert-info py-2 px-3 small border-0 rounded-3 shadow-2xs mb-0" style="font-size: 0.8rem; background: #e0f2fe; color: #0369a1;">
                    <i class="fas fa-lightbulb me-1"></i>
                    <strong>{{ __('ملاحظة للمسؤول:') }}</strong> {{ __('بمجرد الحجز، تنتقل الحالة لقوائم المقيم والتمريض والمختبر والأشعة والكاشير.') }}
                </div>

            </div>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const roomInput = document.getElementById('room_id');
    const waitingModeInput = document.getElementById('room_waiting_mode');
    const btnDirect = document.getElementById('btnRoomDirectMode');
    const btnWaiting = document.getElementById('btnRoomWaitingMode');
    const waitingBanner = document.getElementById('room_waiting_banner');
    const clearRoomBtn = document.getElementById('clear_room_btn');
    const clearRoomSec = document.getElementById('clear_room_section');
    const roomValError = document.getElementById('room_validation_error');
    const selectedRoomName = document.getElementById('selected_room_name');
    const selectedRoomStatus = document.getElementById('selected_room_status');
    const selectedRoomFeeDisp = document.getElementById('selected_room_fee_disp');
    const headerRoomBadge = document.getElementById('header_room_badge');
    const patientSelect = document.getElementById('patient_id');

    const roomTiles = document.querySelectorAll('.room-selectable[data-available="1"]');
    roomTiles.forEach(tile => {
        tile.addEventListener('click', function() {
            if (tile.getAttribute('data-available') !== '1') return;

            roomTiles.forEach(t => {
                t.classList.remove('selected');
                const chk = t.querySelector('.room-actions');
                if (chk) chk.style.display = 'none';
            });

            tile.classList.add('selected');
            const chk = tile.querySelector('.room-actions');
            if (chk) chk.style.display = 'block';

            const rId = tile.getAttribute('data-room-id');
            const rFee = parseFloat(tile.getAttribute('data-room-fee')) || 0;
            const rNum = tile.getAttribute('data-room-number');
            const rType = tile.getAttribute('data-room-type');

            roomInput.value = rId;
            waitingModeInput.value = '0';

            selectedRoomName.textContent = 'غرفة ' + rNum + ' (' + rType + ')';
            selectedRoomStatus.textContent = 'متاحة للحجز';
            selectedRoomFeeDisp.textContent = new Intl.NumberFormat().format(rFee) + ' د.ع';
            headerRoomBadge.className = 'badge bg-success';
            headerRoomBadge.textContent = 'غرفة ' + rNum;

            clearRoomSec.style.display = 'block';
            roomValError.classList.add('d-none');
            waitingBanner.classList.add('d-none');

            btnDirect.className = 'btn btn-sm btn-primary fw-bold rounded-pill px-3';
            btnWaiting.className = 'btn btn-sm btn-outline-warning text-dark fw-bold rounded-pill px-3';
        });
    });

    clearRoomBtn.addEventListener('click', function() {
        resetRoomSelection();
    });

    function resetRoomSelection() {
        roomTiles.forEach(t => {
            t.classList.remove('selected');
            const chk = t.querySelector('.room-actions');
            if (chk) chk.style.display = 'none';
        });

        roomInput.value = '';
        selectedRoomName.textContent = 'لم يتم الاختيار';
        selectedRoomStatus.textContent = '-';
        selectedRoomFeeDisp.textContent = '0 د.ع';
        headerRoomBadge.className = 'badge bg-light text-muted border';
        headerRoomBadge.textContent = 'لم يتم الاختيار';
        clearRoomSec.style.display = 'none';
    }

    btnWaiting.addEventListener('click', function() {
        resetRoomSelection();
        waitingModeInput.value = '1';
        btnWaiting.className = 'btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3 shadow-xs';
        btnDirect.className = 'btn btn-sm btn-outline-primary fw-bold rounded-pill px-3';
        waitingBanner.classList.remove('d-none');
        headerRoomBadge.className = 'badge bg-warning text-dark';
        headerRoomBadge.textContent = 'وضع الانتظار';
        roomValError.classList.add('d-none');
    });

    btnDirect.addEventListener('click', function() {
        waitingModeInput.value = '0';
        btnDirect.className = 'btn btn-sm btn-primary fw-bold rounded-pill px-3 shadow-xs';
        btnWaiting.className = 'btn btn-sm btn-outline-warning text-dark fw-bold rounded-pill px-3';
        waitingBanner.classList.add('d-none');
        if (!roomInput.value) {
            headerRoomBadge.className = 'badge bg-light text-muted border';
            headerRoomBadge.textContent = 'لم يتم الاختيار';
        }
    });

    if (patientSelect && patientSelect.tagName === 'SELECT') {
        patientSelect.addEventListener('change', function() {
            const opt = patientSelect.selectedOptions[0];
            if (!opt || !opt.value) return;

            document.getElementById('bannerPatientName').textContent = opt.getAttribute('data-name');
            document.getElementById('bannerPatientNatId').textContent = opt.getAttribute('data-national-id');
            document.getElementById('bannerPatientPhone').textContent = opt.getAttribute('data-phone');
            document.getElementById('bannerPatientAge').textContent = opt.getAttribute('data-age');

            const dossierBtn = document.getElementById('bannerDossierBtn');
            if (dossierBtn) {
                dossierBtn.href = opt.getAttribute('data-dossier-url');
                dossierBtn.style.display = 'inline-flex';
            }

            const pIns = opt.getAttribute('data-insurance-type');
            const insBadge = document.getElementById('bannerInsuranceBadge');
            const insSec = document.getElementById('patientInsuranceSection');

            if (pIns === 'hi') {
                insBadge.className = 'badge bg-success px-2 py-1 rounded-pill';
                insBadge.innerHTML = '<i class="fas fa-shield-alt me-1"></i> الضمان الصحي الوطني';
                if (insSec) insSec.style.display = 'block';
            } else if (pIns === 'moi') {
                insBadge.className = 'badge bg-primary px-2 py-1 rounded-pill';
                insBadge.innerHTML = '<i class="fas fa-shield-alt me-1"></i> ضمان قوى الأمن الداخلي';
                if (insSec) insSec.style.display = 'block';
            } else {
                insBadge.className = 'badge bg-secondary px-2 py-1 rounded-pill';
                insBadge.innerHTML = '<i class="fas fa-money-bill-wave me-1"></i> نقد خاص (كاش)';
                if (insSec) insSec.style.display = 'none';
            }
        });
    }

    document.getElementById('bedReservationForm').addEventListener('submit', function(e) {
        const docIdInput = document.getElementById('doctor_id');
        if (!docIdInput.value) {
            e.preventDefault();
            const docSearch = document.getElementById('doctor_search_input');
            docSearch.classList.add('is-invalid');
            docSearch.focus();
            docSearch.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        const isWaiting = waitingModeInput.value === '1';
        const hasRoom = roomInput.value !== '';

        if (!isWaiting && !hasRoom) {
            e.preventDefault();
            roomValError.classList.remove('d-none');
            roomValError.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    // نظام البحث الفوري للطبيب المشرف (ICD-10 Autocomplete Pattern)
    const doctorsData = @json($doctorsJson);
    const docSearchInput = document.getElementById('doctor_search_input');
    const docHiddenInput = document.getElementById('doctor_id');
    const docDropdown = document.getElementById('doctor_autocomplete_dropdown');
    const docClearBtn = document.getElementById('doctor_clear_btn');
    let docActiveIdx = -1;

    function renderDoctorsDropdown(query) {
        const q = (query || '').trim().toLowerCase();
        const matches = q === ''
            ? doctorsData
            : doctorsData.filter(d =>
                d.name.toLowerCase().includes(q) ||
                d.specialization.toLowerCase().includes(q) ||
                d.department.toLowerCase().includes(q)
            );

        let html = `<div class="icd10-dropdown-header d-flex justify-content-between align-items-center">
            <span><i class="fas fa-user-md me-1"></i> الأطباء المشرفون (${matches.length})</span>
            <span class="text-muted" style="font-size:0.72rem;">انقر للاختيار</span>
        </div>`;

        if (matches.length === 0) {
            html += `<div class="icd10-empty-hint"><i class="fas fa-search mb-1 d-block"></i> لا توجد نتائج مطابقة للبحث "${query}"</div>`;
        } else {
            matches.forEach((doc, idx) => {
                html += `<div class="icd10-item d-flex align-items-center justify-content-between" data-doc-id="${doc.id}" data-doc-name="${doc.name}" data-idx="${idx}">
                    <div>
                        <div class="icd10-title-ar">${doc.name}</div>
                        ${doc.department ? `<small class="text-muted">${doc.department}</small>` : ''}
                    </div>
                    <span class="icd10-category-badge">${doc.specialization}</span>
                </div>`;
            });
        }

        docDropdown.innerHTML = html;
        docDropdown.classList.remove('d-none');
        docActiveIdx = -1;

        docDropdown.querySelectorAll('.icd10-item').forEach(item => {
            item.addEventListener('mousedown', function(e) {
                e.preventDefault();
                selectDoctor(this.getAttribute('data-doc-id'), this.getAttribute('data-doc-name'));
            });
        });
    }

    function selectDoctor(id, name) {
        docHiddenInput.value = id;
        docSearchInput.value = name;
        docSearchInput.classList.remove('is-invalid');
        docClearBtn.classList.remove('d-none');
        docDropdown.classList.add('d-none');
    }

    docSearchInput.addEventListener('focus', function() {
        renderDoctorsDropdown(this.value);
    });

    docSearchInput.addEventListener('input', function() {
        docHiddenInput.value = '';
        if (this.value.trim() === '') {
            docClearBtn.classList.add('d-none');
        } else {
            docClearBtn.classList.remove('d-none');
        }
        renderDoctorsDropdown(this.value);
    });

    docSearchInput.addEventListener('keydown', function(e) {
        const items = docDropdown.querySelectorAll('.icd10-item');
        if (docDropdown.classList.contains('d-none') || items.length === 0) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            docActiveIdx = Math.min(docActiveIdx + 1, items.length - 1);
            items.forEach((el, i) => el.classList.toggle('active', i === docActiveIdx));
            items[docActiveIdx]?.scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            docActiveIdx = Math.max(docActiveIdx - 1, 0);
            items.forEach((el, i) => el.classList.toggle('active', i === docActiveIdx));
            items[docActiveIdx]?.scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter' && docActiveIdx >= 0) {
            e.preventDefault();
            const sel = items[docActiveIdx];
            selectDoctor(sel.getAttribute('data-doc-id'), sel.getAttribute('data-doc-name'));
        } else if (e.key === 'Escape') {
            docDropdown.classList.add('d-none');
        }
    });

    docClearBtn.addEventListener('click', function() {
        docHiddenInput.value = '';
        docSearchInput.value = '';
        docClearBtn.classList.add('d-none');
        docSearchInput.focus();
        renderDoctorsDropdown('');
    });

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.icd10-autocomplete-wrapper')) {
            docDropdown.classList.add('d-none');
        }
    });

    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function(el) {
        return new bootstrap.Tooltip(el);
    });
});
</script>
@endsection
