@extends('layouts.app')

@section('content')
<div class="container-fluid px-3 px-md-4 py-3" id="orScheduleApp">
    {{-- Ultra-Modern Hospital EHR Flight Board Styles --}}
    <style>
        :root {
            --or-navy: #0f172a;
            --or-slate-dark: #1e293b;
            --or-primary: #0284c7;
            --or-primary-dark: #0369a1;
            --or-primary-light: #f0f9ff;
            --or-emerald: #10b981;
            --or-amber: #f59e0b;
            --or-rose: #f43f5e;
            --or-border: #e2e8f0;
            --or-card-bg: #ffffff;
        }

        /* Canvas Card Container */
        .or-canvas-card {
            background-color: #ffffff;
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 10px 30px -5px rgba(15, 23, 42, 0.04), 0 4px 6px -2px rgba(15, 23, 42, 0.02);
            border: 1px solid var(--or-border);
        }

        /* Top Executive Header */
        .or-header-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 22px;
        }
        .or-header-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-size: 20px;
            box-shadow: 0 4px 14px rgba(2, 132, 199, 0.25);
            flex-shrink: 0;
        }

        /* Fullscreen Flight Board - Hide System Sidebar & Maximize Space */
        .sidebar,
        .sidebar-backdrop {
            display: none !important;
        }
        .main-content {
            margin-right: 0 !important;
            margin-left: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
            padding: 16px 20px !important;
        }

        /* Modern Table Styling */
        .or-table-shell {
            border: 1px solid var(--or-border);
            border-radius: 16px;
            background: #ffffff;
        }
        .or-master-table {
            border-collapse: collapse;
            width: 100%;
            margin-bottom: 0;
            table-layout: fixed;
        }
        .or-master-table thead th {
            background: #f1f5f9;
            color: #1e293b;
            font-weight: 800;
            font-size: 0.95rem;
            letter-spacing: 0.2px;
            padding: 12px 10px;
            border-bottom: 2px solid var(--or-border);
            white-space: nowrap;
        }
        .or-master-table tbody tr {
            transition: all 0.15s ease;
            border-bottom: 1px solid #e2e8f0;
        }
        .or-master-table tbody tr:last-child {
            border-bottom: none;
        }
        .or-master-table tbody tr:hover {
            background-color: #f8fafc;
        }
        .or-master-table tbody td {
            padding: 12px 10px;
            vertical-align: middle;
            font-size: 0.95rem;
            line-height: 1.4;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        /* Patient Name Typography */
        .or-patient-title {
            font-size: 1.15rem !important;
            font-weight: 800 !important;
            color: #0f172a !important;
            letter-spacing: -0.2px;
            line-height: 1.35;
            display: inline-block;
            word-break: break-word;
        }
        .or-doctor-title {
            font-size: 0.95rem !important;
            font-weight: 700 !important;
            color: #1e293b !important;
            line-height: 1.3;
            display: inline-block;
            word-break: break-word;
        }
        .or-patient-meta {
            font-size: 0.85rem;
            font-weight: 700;
        }

        /* Patient Avatar */
        .patient-avatar-box {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 15px;
            color: #ffffff;
            background: linear-gradient(135deg, #0284c7 0%, #1e40af 100%);
            box-shadow: 0 2px 8px rgba(2, 132, 199, 0.2);
            flex-shrink: 0;
        }

        /* Status & Timer Badges */
        .badge-stage-pill {
            font-size: 0.78rem;
            padding: 5px 12px;
            border-radius: 30px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }
        .live-pulse-dot {
            width: 8px;
            height: 8px;
            background-color: #10b981;
            border-radius: 50%;
            display: inline-block;
            box-shadow: 0 0 0 rgba(16, 185, 129, 0.7);
            animation: pulse-ring 1.8s infinite;
        }
        @keyframes pulse-ring {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        /* Stopwatch Live Capsule */
        .live-stopwatch-capsule {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, monospace;
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
            padding: 3px 8px;
            border-radius: 8px;
            font-size: 0.76rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        /* Success save highlight */
        .inline-save-success {
            animation: highlight-green 1.5s ease-out;
        }
        @keyframes highlight-green {
            0% { background-color: #dcfce7; border-color: #10b981; }
            100% { background-color: transparent; }
        }

        /* Modern Form Controls Inside Table */
        .or-inline-select {
            border: 1.5px solid var(--or-border);
            border-radius: 10px;
            font-size: 0.82rem;
            font-weight: 600;
            color: #1e293b;
            background-color: #f8fafc;
            padding: 6px 10px;
            transition: all 0.2s;
        }
        .or-inline-select:focus {
            background-color: #ffffff;
            border-color: var(--or-primary);
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.12);
        }
        .or-inline-time {
            border: 1.5px solid var(--or-border);
            border-radius: 10px;
            font-size: 0.83rem;
            font-weight: 700;
            color: #0f172a;
            background-color: #f8fafc;
            padding: 5px 8px;
            text-align: center;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, monospace;
            transition: all 0.2s;
        }
        .or-inline-time:focus {
            background-color: #ffffff;
            border-color: var(--or-primary);
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.12);
        }

        /* Quick action buttons */
        .btn-action-stage {
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 700;
            padding: 6px 14px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.2s;
        }
        .btn-action-stage:hover {
            transform: translateY(-1px);
        }

        /* Room badges */
        .room-badge-pill {
            padding: 3px 9px;
            border-radius: 8px;
            font-weight: 800;
            font-size: 0.78rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }
        .room-badge-regular {
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
        }
        .room-badge-vip {
            background: #fefce8;
            color: #854d0e;
            border: 1px solid #fde047;
        }
        .room-badge-vvip {
            background: #0f172a;
            color: #fef08a;
            border: 1px solid #334155;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.15);
        }
        .sg-pulse-dot {
            width: 7px;
            height: 7px;
            background-color: #10b981;
            border-radius: 50%;
            display: inline-block;
            box-shadow: 0 0 0 rgba(16, 185, 129, 0.5);
            animation: sgPulse 1.8s infinite;
            margin-left: 4px;
        }
        @keyframes sgPulse {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.6); }
            70% { box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        /* Fullscreen TV Flight Board Display */
        body.tv-display-active .sidebar,
        body.tv-display-active .app-header,
        body.tv-display-active .sidebar-backdrop,
        body.tv-display-active footer {
            display: none !important;
        }
        body.tv-display-active main,
        body.tv-display-active #orScheduleApp {
            margin: 0 !important;
            padding: 8px !important;
            max-width: 100vw !important;
            width: 100vw !important;
        }
        body.tv-display-active .or-canvas-card {
            border-radius: 12px;
            padding: 16px;
        }
    </style>

    {{-- Main Container Card --}}
    <div class="or-canvas-card mb-4">
        {{-- Header Section: Title & Actions --}}
        <div class="or-header-box">
            <div class="d-flex align-items-center gap-3">
                <div class="or-header-icon">
                    <i class="fas fa-procedures"></i>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <h4 class="mb-0 fw-bolder text-dark" style="font-size: 1.35rem; color: #0f172a;">{{ __('جدول وقائمة انتظار العمليات الجراحية') }}</h4>
                        <span class="badge bg-light text-primary border border-primary-subtle rounded-pill px-2.5 py-1 small fw-bold">OR Flight Board</span>
                    </div>
                    <div class="text-muted small mt-1">
                        {{ __('متابعة وتحديث حالات العمليات، الصالات المخصصة، والمواعيد') }}
                        <span class="mx-1">•</span>
                        <span class="text-dark fw-semibold"><i class="far fa-clock text-primary me-0.5"></i> {{ __('التوقيت المباشر للمركز') }}</span>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                @can('create surgeries')
                <a href="{{ route('surgeries.create') }}" class="btn rounded-pill px-3 py-2 fw-bold text-white shadow-sm" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); border: none;">
                    <i class="fas fa-plus me-1"></i> {{ __('حجز عملية جديدة') }}
                </a>
                @endcan

                <div class="d-inline-flex align-items-center gap-1.5 px-3 py-2 rounded-pill bg-white border shadow-sm text-nowrap" style="font-size: 0.8rem;" title="{{ __('حالة الاتصال والمزامنة اللحظية') }}">
                    <span class="sg-pulse-dot" id="liveSyncPulseIndicator" style="width: 7px; height: 7px; background: #10b981;"></span>
                    <span class="fw-bold text-success" id="liveSyncStatusText">{{ __('مزامنة حية') }}</span>
                </div>

                <button type="button" class="btn btn-outline-dark bg-white rounded-pill px-3 py-2 shadow-sm fw-semibold" id="btnToggleTvMode" onclick="toggleTvDisplayMode()" title="{{ __('عرض مخصص لشاشات الـ TV وممرات العمليات') }}">
                    <i class="fas fa-tv me-1 text-primary"></i> <span id="tvModeText">{{ __('شاشة العرض (TV)') }}</span>
                </button>

                <button type="button" class="btn btn-light border rounded-pill px-3 py-2 shadow-sm text-dark fw-bold" onclick="refreshFlightBoardLive(true);" title="{{ __('تحديث فوري لجدول العمليات') }}">
                    <i class="fas fa-rotate me-1 text-primary"></i> {{ __('تحديث') }}
                </button>
            </div>
        </div>

        @php
            $waitingSurgeriesList = $daySurgeries->filter(function($s) {
                $otStation = $s->operationTheaterStation;
                $isOtCompleted = ($s->status === 'completed') || ($otStation && $otStation->status === 'completed');
                $isOtInProgress = ($s->status === 'in_progress') || ($otStation && $otStation->status === 'in_progress');
                return !$isOtCompleted && !$isOtInProgress && $s->status !== 'cancelled';
            })->values();

            $inProgressSurgeriesList = $daySurgeries->filter(function($s) {
                $otStation = $s->operationTheaterStation;
                $isOtCompleted = ($s->status === 'completed') || ($otStation && $otStation->status === 'completed');
                $isOtInProgress = ($s->status === 'in_progress') || ($otStation && $otStation->status === 'in_progress');
                return !$isOtCompleted && $isOtInProgress;
            })->values();
        @endphp

        {{-- 2-Column Live Flight Boards: Waiting (Before OR) vs In Progress (Inside OR) --}}
        <div class="row g-3" id="liveFlightBoardContainer">
            {{-- العمود الأول: قبل دخول الصالة (بالانتظار) --}}
            <div class="col-xl-6">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100" style="background: #ffffff; border: 1px solid #fde68a !important;">
                    <div class="card-header py-3 px-3 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); border-bottom: 2px solid #f59e0b;">
                        <div class="d-flex align-items-center gap-2">
                            <span class="rounded-circle d-flex align-items-center justify-content-center text-white shadow-xs" style="width: 32px; height: 32px; background: #f59e0b;">
                                <i class="fas fa-clock" style="font-size: 0.9rem;"></i>
                            </span>
                            <div>
                                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.98rem;">{{ __('1. قبل دخول الصالة (بالانتظار)') }}</h6>
                                <small class="text-muted" style="font-size: 0.74rem;">{{ __('المرضى المجدولون وبانتظار الدخول لصالة العمليات') }}</small>
                            </div>
                        </div>
                        <span class="badge rounded-pill px-3 py-1.5 fw-bold shadow-xs" style="background: #f59e0b; color: #1e293b; font-size: 0.82rem;">
                            {{ $waitingSurgeriesList->count() }} {{ __('بالانتظار') }}
                        </span>
                    </div>
                    <div class="card-body p-0">
                        <div class="or-table-shell table-responsive mb-0" style="border: none; box-shadow: none;">
                            <table class="or-master-table mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width: 11%;" title="{{ __('حالة المريض في الصالة') }}">{{ __('الحالة') }}</th>
                                        <th style="width: 25%;">{{ __('المريض') }}</th>
                                        <th class="text-center" style="width: 14%;">{{ __('العمر / الجنس') }}</th>
                                        <th style="width: 23%;">{{ __('نوع العملية') }}</th>
                                        <th style="width: 15%;">{{ __('الطبيب الجراح') }}</th>
                                        <th class="text-center" style="width: 12%;">{{ __('الغرفة') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($waitingSurgeriesList as $surgery)
                                    @php
                                        $patientName = optional(optional($surgery->patient)->user)->name ?? 'غير محدد';
                                        $phone = optional(optional($surgery->patient)->user)->phone;
                                        $fileNumber = $surgery->patient->file_number ?? '-';
                                        $doctorName = $surgery->doctor->user->name ?? $surgery->surgeon_name ?? 'غير محدد';
                                        $room = $surgery->room;
                                        $rtype = $room ? $room->room_type : null;

                                        $searchData = strtolower(
                                            $patientName . ' ' .
                                            $fileNumber . ' ' .
                                            $surgery->surgery_type . ' ' .
                                            $doctorName . ' ' .
                                            ($room ? $room->room_number : '')
                                        );

                                        $rowTheme = 'row-status-waiting';
                                        $rowStyle = 'background-color: rgba(245, 158, 11, 0.05); border-right: 4px solid #f59e0b;';
                                        $patientIcon = 'fas fa-user-clock text-warning';
                                        $patientColor = 'text-dark';
                                        $badgeHtml = '<span class="badge py-1 px-2 rounded-pill fw-bold d-inline-flex align-items-center" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; font-size: 0.72rem; letter-spacing: 0.2px;" title="Pre-Op (بالانتظار)"><i class="fas fa-clock me-1 text-warning" style="font-size: 0.65rem;"></i>Pre-Op</span>';
                                    @endphp
                                    <tr class="surgery-row {{ $rowTheme }}" style="{{ $rowStyle }}" data-search="{{ $searchData }}" data-status="waiting" id="surgeryRow-{{ $surgery->id }}">
                                        <td class="text-center">
                                            {!! $badgeHtml !!}
                                        </td>
                                        <td>
                                            <a href="{{ route('surgeries.show', $surgery) }}" class="d-inline-flex align-items-center gap-1.5 fw-bold text-decoration-none" title="{{ __('فتح ملف وتفاصيل العملية') }}" style="max-width: 100%;">
                                                <i class="{{ $patientIcon }} fs-5 flex-shrink-0"></i>
                                                <span class="or-patient-title">{{ $patientName }}</span>
                                            </a>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-inline-flex flex-column align-items-center gap-1">
                                                @if($surgery->patient && $surgery->patient->age)
                                                    <span class="badge bg-white text-dark border px-2 py-0.5 fw-bold shadow-xs" style="font-size: 0.85rem;">{{ $surgery->patient->age }} س</span>
                                                @else
                                                    <span class="text-muted small">-</span>
                                                @endif
                                                @if($surgery->patient && $surgery->patient->gender)
                                                    <span class="badge bg-light text-secondary border px-2 py-0.5 fw-semibold" style="font-size: 0.75rem;">
                                                        {{ in_array($surgery->patient->gender, ['male', 'ذكر']) ? __('ذكر') : __('أنثى') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-column gap-1">
                                                <span class="fw-bold text-dark" style="font-size: 0.95rem; line-height: 1.3;" title="{{ $surgery->surgery_type }}">
                                                    {{ $surgery->surgery_type }}
                                                </span>
                                                <div>
                                                    @if($surgery->insurance_type && $surgery->insurance_type !== 'none')
                                                        <span class="badge bg-success-subtle text-success border py-0.5 px-2 rounded-pill fw-bold" style="font-size: 0.72rem;">{{ __('ضمان') }}</span>
                                                    @else
                                                        <span class="badge bg-light text-secondary border py-0.5 px-2 rounded-pill fw-bold" style="font-size: 0.72rem;">{{ __('كاش') }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-inline-flex align-items-center gap-1.5" style="max-width: 100%;">
                                                <i class="fas fa-user-md text-success fs-5 flex-shrink-0"></i>
                                                <span class="or-doctor-title">
                                                    @if($surgery->doctor && $surgery->doctor->user)
                                                        {{ __('د.') }} {{ $surgery->doctor->user->name }}
                                                    @elseif($surgery->surgeon_name)
                                                        {{ $surgery->surgeon_name }}
                                                    @else
                                                        <span class="text-muted">{{ __('غير محدد') }}</span>
                                                    @endif
                                                </span>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            @if($room)
                                                <span class="room-badge-pill {{ $rtype === 'vvip' ? 'room-badge-vvip' : ($rtype === 'vip' ? 'room-badge-vip' : 'room-badge-regular') }}" style="font-size: 0.88rem; padding: 4px 8px; font-weight: 800;">
                                                    @if($rtype === 'vvip')
                                                        <i class="fas fa-gem text-warning"></i> VVIP {{ $room->room_number }}
                                                    @elseif($rtype === 'vip')
                                                        <i class="fas fa-crown text-warning"></i> VIP {{ $room->room_number }}
                                                    @else
                                                        <i class="fas fa-bed text-primary"></i> {{ $room->room_number }}
                                                    @endif
                                                </span>
                                            @else
                                                <span class="badge bg-warning-subtle text-dark border border-warning px-2 py-1 fw-bold" style="font-size: 0.78rem;"><i class="fas fa-hourglass-half me-1 text-warning"></i>{{ __('انتظار الغرفة') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="6" class="text-center py-5 text-muted">
                                            <div class="py-3">
                                                <i class="fas fa-check-circle fa-2x mb-2 text-warning opacity-50 d-block"></i>
                                                <div class="fw-bold fs-6 text-dark">{{ __('لا يوجد مرضى بانتظار الدخول حالياً') }}</div>
                                                <div class="small text-muted mt-1">{{ __('جميع المرضى إما داخل الصالة أو اكتملت عملياتهم') }}</div>
                                            </div>
                                        </td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- العمود الثاني: داخل صالة العمليات (جارية الآن) --}}
            <div class="col-xl-6">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100" style="background: #ffffff; border: 1px solid #bae6fd !important;">
                    <div class="card-header py-3 px-3 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); border-bottom: 2px solid #0284c7;">
                        <div class="d-flex align-items-center gap-2">
                            <span class="rounded-circle d-flex align-items-center justify-content-center text-white shadow-xs" style="width: 32px; height: 32px; background: #0284c7;">
                                <i class="fas fa-procedures" style="font-size: 0.9rem;"></i>
                            </span>
                            <div>
                                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.98rem;">{{ __('2. داخل صالة العمليات (جارية الآن)') }}</h6>
                                <small class="text-muted" style="font-size: 0.74rem;">{{ __('العمليات الجراحية النشطة الجارية داخل الصالات حالياً') }}</small>
                            </div>
                        </div>
                        <span class="badge rounded-pill px-3 py-1.5 fw-bold shadow-xs d-inline-flex align-items-center gap-1" style="background: #0284c7; color: #fff; font-size: 0.82rem;">
                            <span class="sg-pulse-dot me-1"></span>
                            {{ $inProgressSurgeriesList->count() }} {{ __('جارية بالصالة') }}
                        </span>
                    </div>
                    <div class="card-body p-0">
                        <div class="or-table-shell table-responsive mb-0" style="border: none; box-shadow: none;">
                            <table class="or-master-table mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width: 11%;" title="{{ __('حالة المريض في الصالة') }}">{{ __('الحالة') }}</th>
                                        <th style="width: 25%;">{{ __('المريض') }}</th>
                                        <th class="text-center" style="width: 14%;">{{ __('العمر / الجنس') }}</th>
                                        <th style="width: 23%;">{{ __('نوع العملية') }}</th>
                                        <th style="width: 15%;">{{ __('الطبيب الجراح') }}</th>
                                        <th class="text-center" style="width: 12%;">{{ __('الغرفة') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($inProgressSurgeriesList as $surgery)
                                    @php
                                        $patientName = optional(optional($surgery->patient)->user)->name ?? 'غير محدد';
                                        $phone = optional(optional($surgery->patient)->user)->phone;
                                        $fileNumber = $surgery->patient->file_number ?? '-';
                                        $doctorName = $surgery->doctor->user->name ?? $surgery->surgeon_name ?? 'غير محدد';
                                        $room = $surgery->room;
                                        $rtype = $room ? $room->room_type : null;

                                        $searchData = strtolower(
                                            $patientName . ' ' .
                                            $fileNumber . ' ' .
                                            $surgery->surgery_type . ' ' .
                                            $doctorName . ' ' .
                                            ($room ? $room->room_number : '')
                                        );

                                        $rowTheme = 'row-status-in-progress';
                                        $rowStyle = 'background-color: rgba(2, 132, 199, 0.05); border-right: 4px solid #0284c7;';
                                        $patientIcon = 'fas fa-procedures text-primary';
                                        $patientColor = 'text-primary';
                                        $badgeHtml = '<span class="badge py-1 px-2 rounded-pill fw-bold d-inline-flex align-items-center" style="background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; font-size: 0.72rem; letter-spacing: 0.2px;" title="Intra-Op (داخل الصالة)"><span class="sg-pulse-dot me-1" style="width: 5px; height: 5px;"></span>Intra-Op</span>';
                                    @endphp
                                    <tr class="surgery-row {{ $rowTheme }}" style="{{ $rowStyle }}" data-search="{{ $searchData }}" data-status="in_progress" id="surgeryRow-{{ $surgery->id }}">
                                        <td class="text-center">
                                            {!! $badgeHtml !!}
                                        </td>
                                        <td>
                                            <div class="d-flex flex-column gap-1">
                                                <a href="{{ route('surgeries.show', $surgery) }}" class="d-inline-flex align-items-center gap-1.5 fw-bold text-decoration-none" title="{{ __('فتح ملف وتفاصيل العملية') }}" style="max-width: 100%;">
                                                    <i class="{{ $patientIcon }} fs-5 flex-shrink-0"></i>
                                                    <span class="or-patient-title">{{ $patientName }}</span>
                                                </a>
                                                @if($surgery->operationTheater)
                                                    <div>
                                                        <span class="badge bg-info-subtle text-info border py-0.5 px-2 rounded-pill fw-bold" style="font-size: 0.75rem;" title="{{ $surgery->operationTheater->name }}">
                                                            <i class="fas fa-door-closed me-0.5"></i>{{ $surgery->operationTheater->name }}
                                                        </span>
                                                    </div>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-inline-flex flex-column align-items-center gap-1">
                                                @if($surgery->patient && $surgery->patient->age)
                                                    <span class="badge bg-white text-dark border px-2 py-0.5 fw-bold shadow-xs" style="font-size: 0.85rem;">{{ $surgery->patient->age }} س</span>
                                                @else
                                                    <span class="text-muted small">-</span>
                                                @endif
                                                @if($surgery->patient && $surgery->patient->gender)
                                                    <span class="badge bg-light text-secondary border px-2 py-0.5 fw-semibold" style="font-size: 0.75rem;">
                                                        {{ in_array($surgery->patient->gender, ['male', 'ذكر']) ? __('ذكر') : __('أنثى') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-column gap-1">
                                                <span class="fw-bold text-dark" style="font-size: 0.95rem; line-height: 1.3;" title="{{ $surgery->surgery_type }}">
                                                    {{ $surgery->surgery_type }}
                                                </span>
                                                <div>
                                                    @if($surgery->insurance_type && $surgery->insurance_type !== 'none')
                                                        <span class="badge bg-success-subtle text-success border py-0.5 px-2 rounded-pill fw-bold" style="font-size: 0.72rem;">{{ __('ضمان') }}</span>
                                                    @else
                                                        <span class="badge bg-light text-secondary border py-0.5 px-2 rounded-pill fw-bold" style="font-size: 0.72rem;">{{ __('كاش') }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-inline-flex align-items-center gap-1.5" style="max-width: 100%;">
                                                <i class="fas fa-user-md text-success fs-5 flex-shrink-0"></i>
                                                <span class="or-doctor-title">
                                                    @if($surgery->doctor && $surgery->doctor->user)
                                                        {{ __('د.') }} {{ $surgery->doctor->user->name }}
                                                    @elseif($surgery->surgeon_name)
                                                        {{ $surgery->surgeon_name }}
                                                    @else
                                                        <span class="text-muted">{{ __('غير محدد') }}</span>
                                                    @endif
                                                </span>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            @if($room)
                                                <span class="room-badge-pill {{ $rtype === 'vvip' ? 'room-badge-vvip' : ($rtype === 'vip' ? 'room-badge-vip' : 'room-badge-regular') }}" style="font-size: 0.88rem; padding: 4px 8px; font-weight: 800;">
                                                    @if($rtype === 'vvip')
                                                        <i class="fas fa-gem text-warning"></i> VVIP {{ $room->room_number }}
                                                    @elseif($rtype === 'vip')
                                                        <i class="fas fa-crown text-warning"></i> VIP {{ $room->room_number }}
                                                    @else
                                                        <i class="fas fa-bed text-primary"></i> {{ $room->room_number }}
                                                    @endif
                                                </span>
                                            @else
                                                <span class="badge bg-warning-subtle text-dark border border-warning px-2 py-1 fw-bold" style="font-size: 0.78rem;"><i class="fas fa-hourglass-half me-1 text-warning"></i>{{ __('انتظار الغرفة') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="6" class="text-center py-5 text-muted">
                                            <div class="py-3">
                                                <i class="fas fa-procedures fa-2x mb-2 text-primary opacity-50 d-block"></i>
                                                <div class="fw-bold fs-6 text-dark">{{ __('لا توجد عمليات جارية داخل الصالة حالياً') }}</div>
                                                <div class="small text-muted mt-1">{{ __('عند بدء أي عملية من تفاصيلها ستظهر هنا مباشرة') }}</div>
                                            </div>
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

{{-- Small Modal ONLY for adding a new Operation Theater (فقط ل{{ __('إضافة صالة جديدة') }}) --}}
<div class="modal fade" id="newTheaterModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom-0 pb-1 pt-3 px-3">
                <h6 class="modal-title fw-bold text-dark d-flex align-items-center gap-1.5">
                    <i class="fas fa-door-closed text-primary"></i>
                    {{ __('إضافة صالة جديدة') }}
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-1 px-3 pb-3">
                <input type="hidden" id="activeSurgeryIdForNewTheater">
                <div class="mb-3">
                    <label class="form-label small text-muted mb-1 fw-semibold">{{ __('اسم الصالة') }}</label>
                    <input type="text" id="newTheaterNameModalInput" class="form-control form-control-sm rounded-3 py-1.5" placeholder="{{ __('مثلاً: صالة 4، صالة القسطرة...') }}">
                    <div id="newTheaterModalError" class="text-danger small mt-1 d-none"></div>
                </div>
                <div class="d-flex justify-content-end gap-1.5 pt-2 border-top">
                    <button type="button" class="btn btn-sm btn-light rounded-pill px-3" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold shadow-sm" id="btnSaveTheaterFromModal">
                        <i class="fas fa-check me-1"></i> {{ __('حفظ الصالة') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
let newTheaterModalInstance = null;
let currentActiveFilter = 'all';

// Open New Theater Modal
function openNewTheaterModal(surgeryId) {
    document.getElementById('activeSurgeryIdForNewTheater').value = surgeryId || '';
    document.getElementById('newTheaterNameModalInput').value = '';
    document.getElementById('newTheaterModalError').classList.add('d-none');

    const modalEl = document.getElementById('newTheaterModal');
    if (!newTheaterModalInstance) {
        newTheaterModalInstance = new bootstrap.Modal(modalEl);
    }
    newTheaterModalInstance.show();
    setTimeout(() => {
        document.getElementById('newTheaterNameModalInput').focus();
    }, 300);
}

// Inline Save Theater directly from select
function inlineSaveTheater(selectEl, surgeryId) {
    const theaterId = selectEl.value;
    const msgEl = document.getElementById('saveTheaterMsg-' + surgeryId);

    selectEl.classList.remove('inline-save-success');

    fetch("{{ url('/surgeries') }}/" + surgeryId + "/quick-update-schedule", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": "{{ csrf_token() }}",
            "Accept": "application/json"
        },
        body: JSON.stringify({
            operation_theater_id: theaterId || null
        })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            selectEl.classList.add('inline-save-success');
            if (msgEl) {
                msgEl.classList.remove('d-none');
                setTimeout(() => msgEl.classList.add('d-none'), 2500);
            }
        } else {
            alert(data.message || @json(__('حدث خطأ أثناء حفظ الصالة')));
        }
    })
    .catch(() => alert('تعذر الاتصال بالسيرفر'));
}

// Inline Save Time directly from input
function inlineSaveTime(inputEl, surgeryId) {
    const scheduledTime = inputEl.value;
    const msgEl = document.getElementById('saveTimeMsg-' + surgeryId);

    inputEl.classList.remove('inline-save-success');

    fetch("{{ url('/surgeries') }}/" + surgeryId + "/quick-update-schedule", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": "{{ csrf_token() }}",
            "Accept": "application/json"
        },
        body: JSON.stringify({
            scheduled_time: scheduledTime || null
        })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            inputEl.classList.add('inline-save-success');
            if (msgEl) {
                msgEl.classList.remove('d-none');
                setTimeout(() => msgEl.classList.add('d-none'), 2500);
            }
        } else {
            alert(data.message || @json(__('حدث خطأ أثناء حفظ الوقت')));
        }
    })
    .catch(() => alert('تعذر الاتصال بالسيرفر'));
}

function applyFilters() {
    const searchInput = document.getElementById('surgerySearchInput');
    const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
    const rows = document.querySelectorAll('.surgery-row');
    let visibleCount = 0;

    rows.forEach(row => {
        const searchData = (row.getAttribute('data-search') || '').toLowerCase();
        const matchesSearch = !query || searchData.includes(query);

        if (matchesSearch) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    const counterEl = document.getElementById('visibleRowCount');
    if (counterEl) {
        counterEl.textContent = visibleCount;
    }
}

document.addEventListener('DOMContentLoaded', function () {
    // Search Filter
    const searchInput = document.getElementById('surgerySearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    // Save New Theater from modal
    const btnSaveTheater = document.getElementById('btnSaveTheaterFromModal');
    if (btnSaveTheater) {
        btnSaveTheater.addEventListener('click', function () {
            const nameInput = document.getElementById('newTheaterNameModalInput');
            const errDiv = document.getElementById('newTheaterModalError');
            const name = nameInput.value.trim();
            const targetSurgeryId = document.getElementById('activeSurgeryIdForNewTheater').value;

            if (!name) {
                errDiv.textContent = @json(__('يرجى كتابة اسم الصالة'));
                errDiv.classList.remove('d-none');
                return;
            }

            btnSaveTheater.disabled = true;
            btnSaveTheater.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> حفظ...';

            fetch("{{ route('surgeries.theaters.quick-store') }}", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": "{{ csrf_token() }}",
                    "Accept": "application/json"
                },
                body: JSON.stringify({ name: name })
            })
            .then(res => res.json())
            .then(data => {
                btnSaveTheater.disabled = false;
                btnSaveTheater.innerHTML = '<i class="fas fa-check me-1"></i> {{ __('حفظ الصالة') }}';

                if (data.success && data.theater) {
                    // Append option to all theater selects on the page
                    document.querySelectorAll('.or-theater-select').forEach(select => {
                        const opt = document.createElement('option');
                        opt.value = data.theater.id;
                        opt.textContent = data.theater.name;
                        select.appendChild(opt);

                        // If this select belongs to the surgery where '+' was clicked, select it & save
                        if (targetSurgeryId && select.getAttribute('data-surgery-id') === targetSurgeryId) {
                            select.value = data.theater.id;
                            inlineSaveTheater(select, targetSurgeryId);
                        }
                    });

                    if (newTheaterModalInstance) newTheaterModalInstance.hide();
                } else {
                    errDiv.textContent = data.message || @json(__('حدث خطأ أثناء إضافة الصالة'));
                    errDiv.classList.remove('d-none');
                }
            })
            .catch(() => {
                btnSaveTheater.disabled = false;
                btnSaveTheater.innerHTML = '<i class="fas fa-check me-1"></i> {{ __('حفظ الصالة') }}';
                errDiv.textContent = @json(__('تعذر الاتصال بالسيرفر'));
                errDiv.classList.remove('d-none');
            });
        });
    }

    // Realtime Stopwatch for in-progress operations
    function updateTimers() {
        const now = new Date();
        const liveTimerEls = document.querySelectorAll('[data-live-timer="true"]');
        liveTimerEls.forEach(el => {
            const startAttr = el.getAttribute('data-start');
            if (!startAttr) return;
            const startTime = new Date(startAttr);
            if (isNaN(startTime.getTime())) return;

            let diffMs = now - startTime;
            if (diffMs < 0) diffMs = 0;

            const totalSec = Math.floor(diffMs / 1000);
            const hrs = String(Math.floor(totalSec / 3600)).padStart(2, '0');
            const mins = String(Math.floor((totalSec % 3600) / 60)).padStart(2, '0');
            const secs = String(totalSec % 60).padStart(2, '0');

            const spanText = el.querySelector('span');
            if (spanText) {
                spanText.textContent = `${hrs}:${mins}:${secs}`;
            }
        });
    }
    updateTimers();
    setInterval(updateTimers, 1000);

    // ==========================================
    // Realtime Live Sync Across Screens & Tabs
    // ==========================================
    let isRefreshingLiveBoard = false;
    let liveSyncDebounceTimer = null;

    function triggerLiveSync() {
        clearTimeout(liveSyncDebounceTimer);
        liveSyncDebounceTimer = setTimeout(() => {
            refreshFlightBoardLive(false);
        }, 150);
    }

    window.triggerLiveSync = triggerLiveSync;

    async function refreshFlightBoardLive(isManual = false) {
        if (isRefreshingLiveBoard) return;
        if (!isManual && document.querySelector('.modal.show')) return;

        isRefreshingLiveBoard = true;
        const pulseIndicator = document.getElementById('liveSyncPulseIndicator');
        const statusText = document.getElementById('liveSyncStatusText');

        if (isManual && statusText) {
            statusText.textContent = @json(__('جاري التحديث...'));
        }

        try {
            const fetchUrl = window.location.href;
            const response = await fetch(fetchUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html'
                }
            });

            if (response.ok) {
                const htmlText = await response.text();
                const parser = new DOMParser();
                const doc = parser.parseFromString(htmlText, 'text/html');

                const newBoard = doc.getElementById('liveFlightBoardContainer');
                const currentBoard = document.getElementById('liveFlightBoardContainer');

                if (newBoard && currentBoard) {
                    if (isManual || currentBoard.innerHTML.trim() !== newBoard.innerHTML.trim()) {
                        currentBoard.innerHTML = newBoard.innerHTML;
                        applyFilters();
                        updateTimers();

                        // Flash pulse indicator
                        if (pulseIndicator) {
                            pulseIndicator.style.background = '#0284c7';
                            pulseIndicator.style.transform = 'scale(1.4)';
                            setTimeout(() => {
                                pulseIndicator.style.background = '#10b981';
                                pulseIndicator.style.transform = 'scale(1)';
                            }, 800);
                        }
                    }
                }
            }
        } catch (e) {
            console.warn('Flight board live sync error:', e);
        } finally {
            isRefreshingLiveBoard = false;
            if (statusText) {
                statusText.textContent = @json(__('مزامنة حية'));
            }
        }
    }

    window.refreshFlightBoardLive = refreshFlightBoardLive;

    // 1. Cross-tab BroadcastChannel (0ms instant trigger)
    if (typeof BroadcastChannel !== 'undefined') {
        try {
            const liveChannel = new BroadcastChannel('hospital_surgery_live_channel');
            liveChannel.onmessage = function (event) {
                if (event.data && (event.data.action === 'surgery_updated' || event.data.action === 'surgery_status_changed')) {
                    triggerLiveSync();
                }
            };
        } catch (err) {
            console.warn('BroadcastChannel error:', err);
        }
    }

    // 2. Cross-tab localStorage fallback (0ms instant trigger)
    window.addEventListener('storage', function(e) {
        if (e.key === 'hospital_surgery_live_trigger') {
            triggerLiveSync();
        }
    });

    // 3. Laravel Echo WebSocket broadcast listener
    if (window.Echo) {
        try {
            window.Echo.channel('surgeries')
                .listen('.surgery.updated', function() {
                    triggerLiveSync();
                });
        } catch (e) {
            console.warn('Echo listener warning:', e);
        }
    }

    // 4. Background heartbeat poll (every 4s) for TV screens & multi-device LAN displays
    setInterval(function () {
        const searchInput = document.getElementById('surgerySearchInput');
        const isSearching = searchInput && searchInput.value.trim().length > 0;
        const isModalOpen = document.querySelector('.modal.show');
        if (!isSearching && !isModalOpen) {
            refreshFlightBoardLive(false);
        }
    }, 4000);
});

// Toggle TV Flight Board Fullscreen Display
function toggleTvDisplayMode() {
    document.body.classList.toggle('tv-display-active');
    const isTv = document.body.classList.contains('tv-display-active');
    const tvText = document.getElementById('tvModeText');
    if (tvText) {
        tvText.textContent = isTv ? @json(__('خروج من وضع الـ TV')) : @json(__('شاشة العرض (TV)'));
    }
    if (isTv && document.documentElement.requestFullscreen) {
        document.documentElement.requestFullscreen().catch(() => {});
    } else if (!isTv && document.exitFullscreen && document.fullscreenElement) {
        document.exitFullscreen().catch(() => {});
    }
}
</script>
@endsection
