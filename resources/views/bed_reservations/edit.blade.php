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
}

.compact-card-header:hover {
    background: #f8fafc !important;
}

.compact-card-body {
    padding: 12px 14px !important;
}

.form-label {
    font-size: 0.82rem;
    font-weight: 700;
    color: #334155;
    margin-bottom: 4px;
}

.form-control, .form-select {
    font-size: 0.84rem;
    height: 34px;
    border: 1.5px solid #94a3b8 !important;
    border-radius: 6px;
    background-color: #ffffff;
    color: #0f172a;
}

.form-control:focus, .form-select:focus {
    border-color: #005a9c !important;
    box-shadow: 0 0 0 3px rgba(0, 90, 156, 0.2) !important;
    background-color: #ffffff;
}

/* Floor & Room Mini Tiles matching Surgery */
.room-tile {
    position: relative;
    border: 2px solid;
    border-radius: 6px;
    padding: 6px 4px 4px 4px;
    background-color: #ffffff;
    text-align: center;
    min-width: 62px;
    max-width: 78px;
    flex: 1 1 68px;
    min-height: 54px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    transition: all 0.15s ease-in-out;
}

.room-tile:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.12);
}

.room-tile.selected {
    outline: 3px solid #005a9c;
    box-shadow: 0 0 0 4px rgba(0,90,156,0.3) !important;
    background-color: #f0f7ff !important;
}

.room-number {
    font-weight: 800;
    font-size: 0.86rem;
    line-height: 1.1;
}

.room-status {
    margin-top: 2px;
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
        $patient = $reservation->patient;
        $pUser = $patient?->user;
        $pName = $pUser?->name ?? __('غير محدد');
        $pNatId = $patient?->national_id ?? '-';
        $pPhone = $patient?->phone_number ?? '-';
        $pAge = $patient?->age ? ($patient->age . ' سنة') : '-';
        $pInsType = $patient?->insurance_type ?? 'none';
        $pCardNo = $patient?->insurance_card_number;
    @endphp

    <!-- الشريط العلوي الاحترافي لإضبارة المريض ومسار الرقود -->
    <div class="card border-0 shadow-xs mb-3 rounded-3" style="background: linear-gradient(135deg, #1e293b 0%, #334155 100%); color: #fff;">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-warning text-dark px-2.5 py-1.5 fs-7 rounded-pill">
                    <i class="fas fa-edit me-1"></i> {{ __('تعديل حجز رقود سريري #') }}{{ $reservation->id }}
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
                <a href="{{ $patient ? route('inquiry.patients.dossier.print', $patient->id) : '#' }}" target="_blank" class="btn btn-sm btn-outline-info rounded-pill px-3 py-1 shadow-xs" id="bannerDossierBtn" style="font-size: 0.82rem;">
                    <i class="fas fa-print me-1"></i> {{ __('طباعة الإضبارة') }}
                </a>
            </div>
        </div>
    </div>

    <!-- نموذج تعديل الرقود بنفس هيكل وتصميم شاشة الحجز تماماً -->
    <form action="{{ route('bed-reservations.update', $reservation) }}" method="POST" id="bedReservationForm">
        @csrf
        @method('PUT')

        <div class="row g-3">
            <!-- العمود الأيمن (col-lg-5): بيانات المريض، الطبيب، القسم، والمستندات -->
            <div class="col-lg-5 col-xl-5">

                <!-- الكارت 1: بيانات المريض، الطبيب المعالج، القسم -->
                <div class="compact-card mb-3">
                    <div class="compact-card-header" data-bs-toggle="collapse" data-bs-target="#collapseStayInfo" aria-expanded="true">
                        <div class="d-flex align-items-center">
                            <span class="badge bg-primary rounded-circle p-1 me-2" style="width:20px;height:20px;display:inline-flex;align-items:center;justify-content:center;font-size:0.7rem;">1</span>
                            <h6 class="mb-0 fw-bold text-dark" style="font-size:0.9rem;">
                                <i class="fas fa-notes-medical text-primary me-1"></i>
                                {{ __('بيانات المريض، الطبيب، وتوقيت الرقود') }}
                            </h6>
                        </div>
                        <i class="fas fa-chevron-down text-muted"></i>
                    </div>

                    <div id="collapseStayInfo" class="collapse show">
                        <div class="compact-card-body">

                            <!-- الطبيب المعالج / المشرف (بحث فوري مطابق لـ ICD-10) -->
                            @php
                                $selectedDocId = old('doctor_id', $reservation->doctor_id);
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
                                           value="{{ old('scheduled_date', $reservation->scheduled_date?->format('Y-m-d') ?? date('Y-m-d')) }}" required>
                                    @error('scheduled_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                    <label for="scheduled_time" class="form-label">
                                        {{ __('وقت الرقود') }} <span class="text-danger">*</span>
                                    </label>
                                    <input type="time" name="scheduled_time" id="scheduled_time"
                                           class="form-control @error('scheduled_time') is-invalid @enderror"
                                           value="{{ old('scheduled_time', $reservation->scheduled_time?->format('H:i') ?? date('H:i')) }}" required>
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
                                       value="{{ old('admission_reason', $reservation->admission_reason ?? $reservation->surgery?->admission_reason) }}"
                                       placeholder="{{ __('سبب الرقود أو التشخيص المبدئي...') }}">
                                @error('admission_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <!-- ملاحظات وتوجيهات للتمريض -->
                            <div class="mb-2.5">
                                <label for="notes" class="form-label">{{ __('ملاحظات وتوجيهات للتمريض') }}</label>
                                <textarea name="notes" id="notes" rows="2" class="form-control" style="height: auto;" placeholder="أي إرشادات خاصة بالدخول...">{{ old('notes', $reservation->notes) }}</textarea>
                            </div>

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
                                {{ __('تحديد / نقل الغرفة والإقامة السريرية') }} <span class="text-danger">*</span>
                            </h6>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span id="header_room_badge" class="badge bg-primary" style="font-size:0.75rem;">
                                @if($reservation->room)
                                    غرفة {{ $reservation->room->room_number }} (الحالية)
                                @else
                                    {{ __('لم يتم الاختيار') }}
                                @endif
                            </span>
                            <i class="fas fa-chevron-down text-muted"></i>
                        </div>
                    </div>

                    <div id="collapseRoomStay" class="collapse show">
                        <div class="compact-card-body">

                            <input type="hidden" name="room_waiting_mode" id="room_waiting_mode" value="{{ old('room_waiting_mode', $reservation->room_waiting_mode ? '1' : '0') }}">
                            <input type="hidden" name="room_id" id="room_id" value="{{ old('room_id', $reservation->room_id) }}">

                            <!-- زر التبديل بين التخصيص المباشر ووضع الانتظار -->
                            <div class="d-flex flex-wrap gap-2 mb-2 p-2 bg-light rounded border">
                                <button type="button" class="btn btn-sm {{ $reservation->room_waiting_mode ? 'btn-outline-primary' : 'btn-primary' }} fw-bold rounded-pill px-3" id="btnRoomDirectMode">
                                    <i class="fas fa-bed me-1"></i> {{ __('تخصيص غرفة مباشرة الآن') }}
                                </button>
                                <button type="button" class="btn btn-sm {{ $reservation->room_waiting_mode ? 'btn-warning text-dark' : 'btn-outline-warning text-dark' }} fw-bold rounded-pill px-3" id="btnRoomWaitingMode">
                                    <i class="fas fa-hourglass-half me-1"></i> {{ __('وضع الانتظار (بدون غرفة حالياً — تُخصص لاحقاً)') }}
                                </button>
                            </div>

                            <div id="room_waiting_banner" class="alert alert-warning py-2 px-3 mb-2 {{ $reservation->room_waiting_mode ? '' : 'd-none' }} small fw-bold border-warning">
                                <i class="fas fa-hourglass-half me-1"></i>
                                {{ __('المريض في وضع انتظار الغرفة: سيتم حجز الرقود بدون إشغال غرفة حالياً (0 د.ع أجور غرفة مبدئياً) وتُخصص له الغرفة عند توفرها.') }}
                            </div>

                            <!-- شريط تفاصيل الغرفة المختارة -->
                            <div class="row g-2 mb-2 align-items-center" id="room_selection_bar" style="{{ $reservation->room_waiting_mode ? 'display: none;' : '' }}">
                                <div class="col-md-9">
                                    <div class="px-3 py-2 bg-light rounded border d-flex justify-content-between align-items-center small flex-wrap gap-2">
                                        <div>
                                            <span class="text-muted">{{ __('الغرفة:') }}</span> 
                                            <b id="selected_room_name" class="text-dark">
                                                @if($reservation->room)
                                                    غرفة {{ $reservation->room->room_number }} ({{ $reservation->room->room_type }})
                                                @else
                                                    {{ __('لم يتم الاختيار') }}
                                                @endif
                                            </b>
                                            <span class="mx-2 text-muted">|</span>
                                            <span class="text-muted">{{ __('الحالة:') }}</span> 
                                            <b id="selected_room_status" class="text-primary">
                                                {{ $reservation->room ? __('الغرفة الحالية للحجز') : '-' }}
                                            </b>
                                        </div>
                                        <div>
                                            <span class="text-muted">{{ __('أجرة اليوم:') }}</span>
                                            <b id="selected_room_fee_disp" class="badge bg-success fs-6 ms-1">
                                                {{ $reservation->room ? number_format($reservation->room->daily_fee) : 0 }} {{ __('د.ع') }}
                                            </b>
                                        </div>
                                    </div>
                                    <div class="mt-1 text-muted small" style="font-size: 0.76rem;">
                                        <i class="fas fa-info-circle text-primary me-1"></i>
                                        <strong>{{ __('النقل بين الغرف:') }}</strong> {{ __('عند اختيار غرفة جديدة شاغرة سيتم نقل المريض إليها وتحرير الغرفة السابقة تلقائياً.') }}
                                    </div>
                                </div>
                                <div class="col-md-3 text-end" id="clear_room_section" style="{{ $reservation->room_id ? '' : 'display: none;' }}">
                                    <button type="button" class="btn btn-sm btn-outline-danger w-100" id="clear_room_btn" style="height:38px;">
                                        <i class="fas fa-times me-1"></i> {{ __('إلغاء الاختيار') }}
                                    </button>
                                </div>
                            </div>

                            <!-- دليل ألوان الغرف -->
                            <div class="d-flex gap-3 py-1 mb-2 small text-muted border-top border-bottom" style="font-size:0.75rem;">
                                <div><span class="badge bg-primary me-1" style="width:7px;height:7px;display:inline-block;padding:0;"></span> {{ __('الحالية') }}</div>
                                <div><span class="badge bg-success me-1" style="width:7px;height:7px;display:inline-block;padding:0;"></span> {{ __('متاحة') }}</div>
                                <div><span class="badge bg-danger me-1" style="width:7px;height:7px;display:inline-block;padding:0;"></span> {{ __('محجوزة') }}</div>
                                <div><span class="badge bg-warning text-dark me-1" style="width:7px;height:7px;display:inline-block;padding:0;"></span> VIP</div>
                            </div>

                            <!-- رسالة خطأ عند عدم اختيار غرفة -->
                            <div id="room_validation_error" class="alert alert-danger py-1.5 mb-2 d-none fw-bold" style="border-right: 4px solid #dc3545; font-size:0.82rem;">
                                <i class="fas fa-exclamation-triangle me-1"></i> {{ __('يرجى النقر على إحدى الغرف المتاحة (باللون الأخضر) لاختيارها للمريض، أو تفعيل وضع الانتظار.') }}
                            </div>

                            <!-- تبويبات الطوابق المدمجة -->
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
                                            $isCurrent = $room->is_current_for_reservation;
                                            $isBusy = $room->is_occupied_now && ! $isCurrent;
                                            $isAvailable = ! $isBusy;

                                            $borderHex = $isCurrent ? '#0d6efd' : ($isAvailable ? '#16a34a' : '#dc2626');
                                            $typeBg = $room->room_type === 'vvip' ? 'bg-dark bg-opacity-10 border-dark' : ($room->room_type === 'vip' ? 'bg-warning bg-opacity-10' : '');
                                            if ($isCurrent) {
                                                $typeBg = 'bg-primary bg-opacity-10';
                                            }

                                            $tooltipText = 'غرفة ' . $room->room_number . ' (' . ($room->room_type_name ?? $room->room_type) . ') - ' . number_format($room->daily_fee) . ' د.ع/يوم';
                                            if ($isCurrent) {
                                                $tooltipText .= ' | ' . __('الغرفة الحالية للحجز');
                                            } elseif ($isBusy) {
                                                $tooltipText .= ' | ' . __('مشغولة حالياً');
                                            } else {
                                                $tooltipText .= ' | ' . __('متاحة للنقل');
                                            }
                                        @endphp
                                        <div class="room-tile room-selectable {{ $typeBg }} {{ $isCurrent ? 'selected' : '' }}"
                                             data-room-id="{{ $room->id }}"
                                             data-room-fee="{{ (float)$room->daily_fee }}"
                                             data-room-type="{{ $room->room_type_name ?? $room->room_type }}"
                                             data-room-number="{{ $room->room_number }}"
                                             data-available="{{ $isAvailable ? '1' : '0' }}"
                                             data-is-current="{{ $isCurrent ? '1' : '0' }}"
                                             data-status-color="{{ $borderHex }}"
                                             data-bs-toggle="tooltip"
                                             data-bs-html="true"
                                             title="{{ $tooltipText }}"
                                             style="border-color: {{ $borderHex }}; {{ ! $isAvailable ? 'pointer-events: none; opacity: 0.65;' : 'cursor: pointer;' }}">

                                            <div class="room-number" style="color: {{ $borderHex }};">{{ $room->room_number }}</div>

                                            <div class="room-badges">
                                                @if($isCurrent)
                                                    <span class="badge bg-primary text-white" style="font-size: 0.58rem;">الحالية</span>
                                                @elseif($room->room_type === 'vip' || $room->room_type === 'vvip')
                                                    <span class="badge bg-warning text-dark" style="font-size: 0.6rem;">{{ strtoupper($room->room_type) }}</span>
                                                @endif
                                            </div>

                                            <div class="room-status">
                                                <span class="status-dot" style="background-color: {{ $borderHex }};"></span>
                                            </div>

                                            <div class="room-actions" style="{{ $isCurrent ? 'display: block;' : 'display: none;' }}">
                                                <i class="fas fa-check-circle text-primary" style="font-size: 0.85rem;"></i>
                                            </div>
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

                <!-- أزرار الحفظ والإلغاء تحت الغرف مباشرة -->
                <div class="d-flex flex-column gap-2 mb-3">
                    <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold shadow-sm" id="btnSubmitReservation" style="font-size: 1rem; border-radius: 8px;">
                        <i class="fas fa-save me-1"></i> {{ __('حفظ تعديلات حجز الرقود السريري') }}
                    </button>
                    <a href="{{ route('bed-reservations.index') }}" class="btn btn-outline-danger w-100 btn-sm" style="border-radius: 6px;">
                        <i class="fas fa-times me-1"></i> {{ __('إلغاء والعودة لقائمة الحجوزات') }}
                    </a>
                </div>

            </div>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. منطق البحث الذكي ICD-10 للأطباء
    const doctorsData = @json($doctorsJson);
    const doctorInput = document.getElementById('doctor_search_input');
    const doctorHidden = document.getElementById('doctor_id');
    const doctorClearBtn = document.getElementById('doctor_clear_btn');
    const doctorDropdown = document.getElementById('doctor_autocomplete_dropdown');

    function renderDoctorDropdown(filtered) {
        if (!doctorDropdown) return;
        if (filtered.length === 0) {
            doctorDropdown.innerHTML = `<div class="icd10-empty-hint"><i class="fas fa-search me-1"></i> {{ __('لا توجد نتائج مطابقة') }}</div>`;
            doctorDropdown.classList.remove('d-none');
            return;
        }

        let html = `<div class="icd10-dropdown-header d-flex justify-content-between align-items-center">
            <span><i class="fas fa-user-md me-1"></i> {{ __('نتائج الأطباء') }}</span>
            <span class="badge bg-primary text-white">${filtered.length}</span>
        </div>`;

        filtered.forEach(doc => {
            const codeBadge = `DR-${String(doc.id).padStart(3, '0')}`;
            html += `<div class="icd10-item" data-id="${doc.id}" data-name="${doc.name}">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="icd10-code-badge">${codeBadge}</span>
                    <span class="icd10-category-badge">${doc.specialization} - ${doc.department}</span>
                </div>
                <div class="icd10-title-ar"><i class="fas fa-user-doctor text-primary me-1"></i> ${doc.name}</div>
            </div>`;
        });

        doctorDropdown.innerHTML = html;
        doctorDropdown.classList.remove('d-none');

        doctorDropdown.querySelectorAll('.icd10-item').forEach(item => {
            item.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                doctorHidden.value = id;
                doctorInput.value = name;
                doctorClearBtn.classList.remove('d-none');
                doctorDropdown.classList.add('d-none');
            });
        });
    }

    if (doctorInput) {
        doctorInput.addEventListener('input', function() {
            const query = this.value.trim().toLowerCase();
            if (query.length === 0) {
                renderDoctorDropdown(doctorsData.slice(0, 30));
            } else {
                const filtered = doctorsData.filter(d =>
                    d.name.toLowerCase().includes(query) ||
                    d.specialization.toLowerCase().includes(query) ||
                    d.department.toLowerCase().includes(query)
                );
                renderDoctorDropdown(filtered);
            }
        });

        doctorInput.addEventListener('focus', function() {
            const query = this.value.trim().toLowerCase();
            if (query.length === 0) {
                renderDoctorDropdown(doctorsData.slice(0, 30));
            } else {
                doctorInput.dispatchEvent(new Event('input'));
            }
        });

        document.addEventListener('click', function(e) {
            if (!doctorInput.contains(e.target) && !doctorDropdown.contains(e.target)) {
                doctorDropdown.classList.add('d-none');
            }
        });
    }

    if (doctorClearBtn) {
        doctorClearBtn.addEventListener('click', function() {
            doctorHidden.value = '';
            doctorInput.value = '';
            doctorClearBtn.classList.add('d-none');
            doctorInput.focus();
        });
    }

    // 2. منطق اختيار ونقل الغرف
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
            const isCur = tile.getAttribute('data-is-current') === '1';

            roomInput.value = rId;
            waitingModeInput.value = '0';

            selectedRoomName.textContent = 'غرفة ' + rNum + ' (' + rType + ')';
            selectedRoomStatus.textContent = isCur ? 'الغرفة الحالية للحجز' : 'متاحة للنقل إليها';
            selectedRoomStatus.className = isCur ? 'text-primary' : 'text-success';
            selectedRoomFeeDisp.textContent = new Intl.NumberFormat().format(rFee) + ' د.ع';
            headerRoomBadge.className = isCur ? 'badge bg-primary' : 'badge bg-success';
            headerRoomBadge.textContent = 'غرفة ' + rNum + (isCur ? ' (الحالية)' : ' (مختارة)');

            clearRoomSec.style.display = 'block';
            roomValError.classList.add('d-none');
            waitingBanner.classList.add('d-none');

            btnDirect.className = 'btn btn-sm btn-primary fw-bold rounded-pill px-3';
            btnWaiting.className = 'btn btn-sm btn-outline-warning text-dark fw-bold rounded-pill px-3';
        });
    });

    if (clearRoomBtn) {
        clearRoomBtn.addEventListener('click', function() {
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
        });
    }

    if (btnWaiting) {
        btnWaiting.addEventListener('click', function() {
            if (clearRoomBtn) clearRoomBtn.click();
            waitingModeInput.value = '1';
            waitingBanner.classList.remove('d-none');
            roomValError.classList.add('d-none');
            btnDirect.className = 'btn btn-sm btn-outline-primary fw-bold rounded-pill px-3';
            btnWaiting.className = 'btn btn-sm btn-warning text-dark fw-bold rounded-pill px-3';
            headerRoomBadge.className = 'badge bg-warning text-dark';
            headerRoomBadge.textContent = 'وضع الانتظار';
        });
    }

    if (btnDirect) {
        btnDirect.addEventListener('click', function() {
            waitingModeInput.value = '0';
            waitingBanner.classList.add('d-none');
            btnDirect.className = 'btn btn-sm btn-primary fw-bold rounded-pill px-3';
            btnWaiting.className = 'btn btn-sm btn-outline-warning text-dark fw-bold rounded-pill px-3';
        });
    }

    // التحقق عند الإرسال
    const form = document.getElementById('bedReservationForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            if (waitingModeInput.value !== '1' && !roomInput.value) {
                e.preventDefault();
                roomValError.classList.remove('d-none');
                roomValError.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    }
});
</script>
@endsection
