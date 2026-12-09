@extends('layouts.app')

@section('content')
<div class="container-fluid px-3 px-md-4 py-3" id="surgeriesIndexApp">
    {{-- Modern Executive Surgery Logbook Styles --}}
    <style>
        :root {
            --sg-navy: #0f172a;
            --sg-slate: #1e293b;
            --sg-primary: #0284c7;
            --sg-primary-dark: #0369a1;
            --sg-emerald: #10b981;
            --sg-amber: #f59e0b;
            --sg-rose: #f43f5e;
            --sg-border: #e2e8f0;
            --sg-card-bg: #ffffff;
        }

        .sg-canvas-card {
            background-color: #ffffff;
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 10px 30px -5px rgba(15, 23, 42, 0.04), 0 4px 6px -2px rgba(15, 23, 42, 0.02);
            border: 1px solid var(--sg-border);
        }

        .sg-header-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 22px;
        }
        .sg-header-icon {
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
        .sg-title-main {
            font-weight: 800;
            font-size: 1.35rem;
            color: var(--sg-navy);
            margin: 0;
            line-height: 1.25;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .sg-badge-registry {
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            padding: 4px 10px;
            border-radius: 20px;
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
            text-transform: uppercase;
        }
        .sg-subtitle {
            font-size: 0.84rem;
            color: #64748b;
            margin: 3px 0 0 0;
        }

        .sg-btn-create {
            background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
            color: #ffffff !important;
            font-weight: 700;
            font-size: 0.86rem;
            padding: 9px 18px;
            border-radius: 12px;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 4px 12px rgba(2, 132, 199, 0.28);
            transition: all 0.2s ease;
            text-decoration: none;
        }
        .sg-btn-create:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(2, 132, 199, 0.38);
            color: #ffffff !important;
        }
        .sg-btn-link-action {
            background: #ffffff;
            color: #334155;
            font-weight: 700;
            font-size: 0.84rem;
            padding: 8px 15px;
            border-radius: 12px;
            border: 1px solid var(--sg-border);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s ease;
            text-decoration: none;
            cursor: pointer;
        }
        .sg-btn-link-action:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #0f172a;
            transform: translateY(-1px);
        }

        /* KPI Cards */
        .sg-kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }
        .sg-kpi-card {
            background: #ffffff;
            border: 1px solid var(--sg-border);
            border-radius: 14px;
            padding: 13px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.2s ease;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.02);
            position: relative;
            overflow: hidden;
            cursor: pointer;
            text-align: right;
            width: 100%;
        }
        .sg-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.06);
            border-color: #94a3b8;
        }
        .sg-kpi-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 4px;
            height: 100%;
        }
        .kpi-total::before { background: #64748b; }
        .kpi-active::before { background: #10b981; }
        .kpi-waiting::before { background: #0284c7; }
        .kpi-completed::before { background: #3b82f6; }
        .kpi-discharged::before { background: #475569; }
        .kpi-cancelled::before { background: #ef4444; }
        .sg-kpi-title {
            font-size: 0.77rem;
            font-weight: 700;
            color: #64748b;
            margin-bottom: 4px;
        }
        .sg-kpi-num {
            font-size: 1.45rem;
            font-weight: 800;
            color: var(--sg-navy);
            line-height: 1;
        }
        .sg-kpi-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            background: #f8fafc;
            color: #475569;
            flex-shrink: 0;
        }
        .sg-pulse-dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10b981;
            margin-right: 6px;
            animation: sgPulse 1.8s infinite;
        }
        @keyframes sgPulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(1.25); }
        }

        /* Filter Bar */
        .sg-filter-card {
            background: #f8fafc;
            border: 1px solid var(--sg-border);
            border-radius: 14px;
            padding: 14px 16px;
            margin-bottom: 18px;
        }
        .sg-form-label {
            font-size: 0.76rem;
            font-weight: 700;
            color: #475569;
            margin-bottom: 4px;
        }
        .sg-input {
            border-radius: 10px;
            border: 1px solid #cbd5e1;
            font-size: 0.85rem;
            padding: 7px 11px;
        }
        .sg-input:focus {
            border-color: var(--sg-primary);
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.12);
        }

        /* Right Date Tree */
        .sg-tree-card {
            background: #f8fafc;
            border: 1px solid var(--sg-border);
            border-radius: 14px;
            padding: 14px;
            position: sticky;
            top: 14px;
        }
        .sg-tree-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
            font-size: 0.9rem;
        }
        .sg-tree-pinned-btn {
            width: 100%;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            border-radius: 10px;
            padding: 8px 11px;
            font-size: 0.82rem;
            font-weight: 700;
            color: #1e293b;
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .sg-tree-pinned-btn:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }
        .sg-tree-pinned-btn.active {
            background: #e0f2fe;
            border-color: #38bdf8;
            color: #0369a1;
            box-shadow: 0 2px 6px rgba(2, 132, 199, 0.12);
        }
        .sg-tree-scroll {
            max-height: 540px;
            overflow-y: auto;
            padding-left: 2px;
        }
        .sg-tree-row {
            display: flex;
            align-items: center;
            gap: 4px;
            border-radius: 8px;
            padding: 2px 4px;
            transition: background 0.15s ease;
        }
        .sg-tree-row:hover {
            background: #e2e8f0;
        }
        .sg-tree-row.active {
            background: #0284c7;
            color: #ffffff;
        }
        .sg-tree-row.active .sg-tree-label-btn,
        .sg-tree-row.active .sg-tree-toggle,
        .sg-tree-row.active i {
            color: #ffffff !important;
        }
        .sg-tree-row.active .sg-tree-count {
            background: rgba(255, 255, 255, 0.22);
            color: #ffffff;
            border-color: transparent;
        }
        .sg-tree-toggle {
            border: none;
            background: transparent;
            color: #64748b;
            width: 22px;
            height: 24px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.72rem;
            cursor: pointer;
            flex-shrink: 0;
        }
        .sg-tree-label-btn {
            border: none;
            background: transparent;
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 5px 6px;
            font-size: 0.82rem;
            color: #1e293b;
            cursor: pointer;
            text-align: right;
        }
        .sg-tree-children {
            padding-right: 16px;
            border-right: 1px dashed #cbd5e1;
            margin-right: 10px;
            margin-top: 2px;
            margin-bottom: 4px;
        }
        .sg-tree-count {
            font-size: 0.7rem;
            font-weight: 800;
            background: #ffffff;
            color: #475569;
            border: 1px solid #cbd5e1;
            border-radius: 20px;
            padding: 1px 7px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, monospace;
        }

        /* Tables */
        .sg-table-container {
            border: 1px solid var(--sg-border);
            border-radius: 14px;
            overflow: hidden;
            background: #ffffff;
        }
        .sg-table {
            width: 100%;
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        .sg-table thead th {
            background: #f8fafc;
            color: #475569;
            font-weight: 800;
            font-size: 0.8rem;
            padding: 10px 12px;
            border-bottom: 1px solid var(--sg-border);
            white-space: nowrap;
            text-align: right;
        }
        .sg-table tbody td {
            padding: 9px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.85rem;
            color: #1e293b;
            background: #ffffff;
            white-space: nowrap;
            line-height: 1.25;
            transition: background 0.15s ease;
        }
        .sg-table tbody tr:hover td {
            background: #f8fafc;
        }
        .patient-title-btn {
            font-weight: 800;
            color: #0f172a;
            text-decoration: none;
            font-size: 0.91rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .patient-title-btn:hover {
            color: #0284c7;
        }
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
        .room-badge-regular { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
        .room-badge-vip { background: #fefce8; color: #854d0e; border: 1px solid #fde047; }
        .room-badge-vvip { background: #0f172a; color: #fef08a; border: 1px solid #334155; }

        .sg-table-loading {
            opacity: 0.55;
            pointer-events: none;
            transition: opacity 0.15s ease;
        }
    </style>

    <div class="sg-canvas-card">
        {{-- 1. Executive Top Header --}}
        <div class="sg-header-box">
            <div class="d-flex align-items-center gap-3">
                <div class="sg-header-icon">
                    <i class="fas fa-procedures"></i>
                </div>
                <div>
                    <h1 class="sg-title-main">
                        {{ __('سجل العمليات الجراحية') }}
                        <span class="sg-badge-registry">Surgery Registry</span>
                    </h1>
                    <p class="sg-subtitle">{{ __('متابعة كافة العمليات الجراحية عبر شجرة التواريخ والحالات النشطة والنزلاء') }}</p>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <a href="{{ route('surgeries.daily-staff-report', ['date' => $selectedDate ?: now()->format('Y-m-d')]) }}"
                   id="btnDailyStaffReport"
                   class="sg-btn-link-action">
                    <i class="fas fa-file-alt text-primary"></i>
                    <span>{{ __('التقرير اليومي للكادر') }}</span>
                </a>

                @if($canViewOrStoreTab && $orCurrentLocation)
                <button type="button" class="sg-btn-link-action" data-bs-toggle="modal" data-bs-target="#orStoreModal">
                    <i class="fas fa-warehouse text-warning"></i>
                    <span>{{ __('مخزن وعُهدة العمليات') }}</span>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill">{{ $orStockBatches->count() }}</span>
                </button>
                @endif
            </div>
        </div>

        {{-- Alerts --}}
        @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 border-0 shadow-sm d-flex align-items-center justify-content-center text-center px-5 position-relative mb-3" role="alert">
            <i class="fas fa-check-circle fa-lg me-2"></i>
            <div>{{ session('success') }}</div>
            <button type="button" class="btn-close" style="left: 1rem; right: auto;" data-bs-dismiss="alert"></button>
        </div>
        @endif

        @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 border-0 shadow-sm d-flex align-items-center justify-content-center text-center px-5 position-relative mb-3" role="alert">
            <i class="fas fa-exclamation-circle fa-lg me-2"></i>
            <div>{{ session('error') }}</div>
            <button type="button" class="btn-close" style="left: 1rem; right: auto;" data-bs-dismiss="alert"></button>
        </div>
        @endif

        {{-- 2. Search & Filter Bar --}}
        <div class="sg-filter-card">
            <form id="sgFilterForm" method="GET" action="{{ route('surgeries.index') }}" class="row g-2 align-items-end">
                <div class="col-lg-4 col-md-6">
                    <label for="search" class="sg-form-label">
                        <i class="fas fa-search me-1 text-primary"></i> {{ __('البحث السريع') }}
                    </label>
                    <input type="text" class="form-control sg-input" id="search" name="search"
                           value="{{ $search }}"
                           placeholder="{{ __('ابحث بالمريض، الهاتف، الطبيب، العملية، أو #رقم الحجز...') }}">
                </div>

                <div class="col-lg-2 col-md-3 col-6">
                    <label for="status_filter" class="sg-form-label">
                        <i class="fas fa-filter me-1 text-primary"></i> {{ __('الحالة') }}
                    </label>
                    <select class="form-select sg-input" id="status_filter" name="status">
                        <option value="">{{ __('جميع الحالات') }}</option>
                        <option value="scheduled" {{ $selectedStatus === 'scheduled' ? 'selected' : '' }}>{{ __('مجدولة') }}</option>
                        <option value="waiting" {{ $selectedStatus === 'waiting' ? 'selected' : '' }}>{{ __('في الانتظار') }}</option>
                        <option value="in_progress" {{ $selectedStatus === 'in_progress' ? 'selected' : '' }}>{{ __('جارية بالصالة') }}</option>
                        <option value="completed" {{ $selectedStatus === 'completed' ? 'selected' : '' }}>{{ __('مكتملة (بالردهة)') }}</option>
                        <option value="discharged" {{ $selectedStatus === 'discharged' ? 'selected' : '' }}>{{ __('مخرّج') }}</option>
                        <option value="cancelled" {{ $selectedStatus === 'cancelled' ? 'selected' : '' }}>{{ __('ملغاة') }}</option>
                    </select>
                </div>

                <div class="col-lg-2 col-md-3 col-6">
                    <label for="coverage_filter" class="sg-form-label">
                        <i class="fas fa-shield-alt me-1 text-primary"></i> {{ __('التغطية') }}
                    </label>
                    <select class="form-select sg-input" id="coverage_filter" name="coverage">
                        <option value="">{{ __('الكل') }}</option>
                        <option value="cash" {{ $selectedCoverage === 'cash' ? 'selected' : '' }}>{{ __('كاش') }}</option>
                        <option value="hi" {{ $selectedCoverage === 'hi' ? 'selected' : '' }}>{{ __('ضمان صحي') }}</option>
                        <option value="moi" {{ $selectedCoverage === 'moi' ? 'selected' : '' }}>{{ __('قوى الأمن الداخلي') }}</option>
                    </select>
                </div>

                <div class="col-lg-2 col-md-4 col-6">
                    <label for="room_state_filter" class="sg-form-label">
                        <i class="fas fa-bed me-1 text-primary"></i> {{ __('الغرفة') }}
                    </label>
                    <select class="form-select sg-input" id="room_state_filter" name="room_state">
                        <option value="">{{ __('الكل') }}</option>
                        <option value="occupied" {{ $selectedRoomState === 'occupied' ? 'selected' : '' }}>{{ __('بغرفة') }}</option>
                        <option value="waiting_room" {{ $selectedRoomState === 'waiting_room' ? 'selected' : '' }}>{{ __('انتظار غرفة') }}</option>
                    </select>
                </div>

                <div class="col-lg-2 col-md-8 col-6">
                    <div class="d-flex gap-1 flex-wrap">
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 fw-bold" onclick="selectQuickDate('{{ now()->format('Y-m-d') }}')">
                            {{ __('اليوم') }}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 fw-bold" onclick="selectQuickDate('{{ now()->addDay()->format('Y-m-d') }}')">
                            {{ __('غداً') }}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2" onclick="resetAllFilters()" title="{{ __('إعادة تعيين') }}">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        {{-- 4. Two-Column Layout: Right Date Tree + Left Unified Table --}}
        <div class="row g-3 align-items-start">
            <div class="col-lg-3">
                @include('surgeries.partials.date-tree')
            </div>

            <div class="col-lg-9">
                <div id="registryTableWrapper">
                    @include('surgeries.partials.registry-table')
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Hidden Form for Cancellation --}}
<form id="cancelSurgeryConfirmForm" method="POST" style="display: none;">
    @csrf
    <input type="hidden" name="cancellation_reason" id="cancel_reason_input" value="">
</form>

{{-- Swap / Transfer Room Modal --}}
<div class="modal fade" id="swapRoomModal" tabindex="-1" aria-labelledby="swapRoomModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form id="swapRoomForm" method="POST" action="">
                @csrf
                <div class="modal-header bg-light border-0 py-3">
                    <h5 class="modal-title fs-6 fw-bold text-dark d-flex align-items-center gap-2" id="swapRoomModalLabel">
                        <i class="fas fa-exchange-alt text-primary"></i>
                        <span>{{ __('إدارة ونقل غرفة المريض') }}</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="p-3 bg-light rounded-3 mb-3 border">
                        <div class="small text-muted mb-1">{{ __('المريض الحالي:') }}</div>
                        <div class="fw-bold text-dark fs-6" id="swapCurrentPatientName">-</div>
                        <div class="small text-muted mt-1">
                            {{ __('الغرفة الحالية:') }}
                            <span class="badge bg-primary text-white font-monospace px-2 py-1 ms-1" id="swapCurrentRoomNumber">-</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark small mb-2 d-block">
                            <i class="fas fa-sliders-h text-primary me-1"></i>{{ __('نوع إجراء الغرفة:') }}
                        </label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="room_action_mode" id="modeSwapPatient" value="swap" checked autocomplete="off" onchange="toggleRoomActionMode('swap')">
                            <label class="btn btn-outline-primary btn-sm py-2 fw-semibold" for="modeSwapPatient">
                                <i class="fas fa-exchange-alt me-1"></i> {{ __('تبديل مع مريض آخر') }}
                            </label>

                            <input type="radio" class="btn-check" name="room_action_mode" id="modeTransferVacant" value="transfer" autocomplete="off" onchange="toggleRoomActionMode('transfer')">
                            <label class="btn btn-outline-success btn-sm py-2 fw-semibold" for="modeTransferVacant">
                                <i class="fas fa-door-open me-1"></i> {{ __('نقل لغرفة شاغرة') }}
                            </label>
                        </div>
                    </div>

                    <div id="swapPatientSection" class="mb-3">
                        <label for="swapTargetSurgerySelect" class="form-label fw-bold text-dark small">
                            <i class="fas fa-bed text-primary me-1"></i>{{ __('اختر المريض / الغرفة المراد التبديل معها:') }}
                        </label>
                        <select name="target_surgery_id" id="swapTargetSurgerySelect" class="form-select form-select-sm" required>
                            <option value="">{{ __('-- اختر المريض أو الغرفة --') }}</option>
                        </select>
                    </div>

                    <div id="transferVacantSection" class="mb-3 d-none">
                        <label for="transferTargetRoomSelect" class="form-label fw-bold text-dark small">
                            <i class="fas fa-door-open text-success me-1"></i>{{ __('اختر الغرفة الشاغرة المتاحة:') }}
                        </label>
                        <select name="room_id" id="transferTargetRoomSelect" class="form-select form-select-sm" disabled>
                            <option value="">{{ __('-- اختر الغرفة الشاغرة --') }}</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 py-2.5">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" id="swapRoomSubmitBtn" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold">
                        <i class="fas fa-exchange-alt me-1"></i> <span>{{ __('تأكيد التبديل المباشر') }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Quick Archived Documents Preview Modal --}}
<div class="modal fade" id="surgeryDocsQuickModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-primary text-white py-2.5 px-4">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="fas fa-folder-open me-2"></i>{{ __('المستمسكات والمرفقات المؤرشفة:') }} <span id="surgeryDocsModalPatient"></span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="{{ __('إغلاق') }}"></button>
            </div>
            <div class="modal-body p-3" id="surgeryDocsModalBody"></div>
        </div>
    </div>
</div>
<script>
window.openSurgeryDocsModal = function(surgeryId, patientName) {
    const jsonEl = document.getElementById('surgery-docs-json-' + surgeryId);
    const bodyEl = document.getElementById('surgeryDocsModalBody');
    const titleEl = document.getElementById('surgeryDocsModalPatient');
    if (!jsonEl || !bodyEl) return;
    if (titleEl) titleEl.textContent = patientName || '';

    let docs = [];
    try { docs = JSON.parse(jsonEl.textContent || '[]'); } catch (e) { docs = []; }

    if (!docs.length) {
        bodyEl.innerHTML = '<div class="text-center text-muted py-4">{{ __("لا توجد مستمسكات مؤرشفة") }}</div>';
    } else {
        window._activeQuickDocs = docs;
        let rowsHtml = '<div class="table-responsive rounded border"><table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.85rem;">'
            + '<thead class="table-light"><tr><th class="text-center" width="6%">#</th><th>{{ __("اسم المستمسك") }}</th><th>{{ __("التصنيف") }}</th><th>{{ __("المصدر") }}</th><th class="text-center" width="15%">{{ __("عرض") }}</th></tr></thead><tbody>';
        docs.forEach(function(doc, idx) {
            const safeTitle = (doc.title || '').replace(/</g, '&lt;');
            const safeCat = (doc.category || '').replace(/</g, '&lt;');
            const safeSrc = (doc.source || '').replace(/</g, '&lt;');
            rowsHtml += '<tr>'
                + '<td class="text-center text-muted">' + (idx + 1) + '</td>'
                + '<td class="fw-semibold text-dark">' + safeTitle + '</td>'
                + '<td><span class="badge bg-primary-subtle text-primary border border-primary-subtle">' + safeCat + '</span></td>'
                + '<td><span class="badge bg-light text-secondary border">' + safeSrc + '</span></td>'
                + '<td class="text-center"><button type="button" class="btn btn-xs btn-outline-primary rounded-pill px-2.5 fw-bold" onclick="previewQuickSurgeryDoc(' + idx + ')"><i class="fas fa-eye me-1"></i>{{ __("عرض") }}</button></td>'
                + '</tr>';
        });
        rowsHtml += '</tbody></table></div><div id="quickDocPreviewPane" class="mt-3 d-none text-center bg-light p-2.5 rounded border"></div>';
        bodyEl.innerHTML = rowsHtml;
    }

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('surgeryDocsQuickModal'));
    modal.show();
};

window.previewQuickSurgeryDoc = function(idx) {
    const doc = (window._activeQuickDocs || [])[idx];
    const pane = document.getElementById('quickDocPreviewPane');
    if (!doc || !pane) return;
    pane.classList.remove('d-none');
    const safeTitle = (doc.title || '').replace(/</g, '&lt;');
    let content = '<div class="d-flex justify-content-between align-items-center mb-2">'
        + '<strong class="small text-primary">' + safeTitle + '</strong>'
        + '<a href="' + doc.url + '" target="_blank" class="btn btn-xs btn-primary rounded-pill px-2.5"><i class="fas fa-external-link-alt me-1"></i>{{ __("فتح بتبويب جديد") }}</a>'
        + '</div>';
    if (doc.is_image) {
        content += '<img src="' + doc.url + '" class="img-fluid rounded border" style="max-height: 420px; object-fit: contain;">';
    } else if (doc.is_pdf) {
        content += '<iframe src="' + doc.url + '" class="w-100 rounded border" style="height: 420px;"></iframe>';
    } else {
        content += '<a href="' + doc.url + '" target="_blank" class="btn btn-outline-primary rounded-pill px-4 my-3">{{ __("فتح الملف") }}</a>';
    }
    pane.innerHTML = content;
};
</script>

{{-- OR Store Modal --}}
@include('surgeries.partials.or-store-modal')

<script>
    const registryState = {
        scope: @json($selectionMode === 'all' ? 'all' : ($selectionMode === 'active_now' ? 'active_now' : '')),
        date: @json($selectedDate ?? ''),
        month: @json($selectedMonth ?? ''),
        year: @json($selectedYear ?? ''),
        page: 1
    };

    function buildRegistryQueryParams(includeAjax = true) {
        const params = new URLSearchParams();
        const searchVal = document.getElementById('search')?.value.trim() || '';
        const statusVal = document.getElementById('status_filter')?.value || '';
        const coverageVal = document.getElementById('coverage_filter')?.value || '';
        const roomStateVal = document.getElementById('room_state_filter')?.value || '';

        if (registryState.date) params.set('date', registryState.date);
        else if (registryState.month) params.set('month', registryState.month);
        else if (registryState.year) params.set('year', registryState.year);
        else if (registryState.scope) params.set('scope', registryState.scope);

        if (searchVal) params.set('search', searchVal);
        if (statusVal) params.set('status', statusVal);
        if (coverageVal) params.set('coverage', coverageVal);
        if (roomStateVal) params.set('room_state', roomStateVal);
        if (registryState.page > 1) params.set('page', String(registryState.page));
        if (includeAjax) params.set('ajax', '1');

        return params;
    }

    async function fetchRegistryData(pushHistory = true) {
        const wrapper = document.getElementById('registryTableWrapper');
        if (!wrapper) return;

        wrapper.classList.add('sg-table-loading');
        try {
            const ajaxParams = buildRegistryQueryParams(true);
            const url = @json(route('surgeries.index')) + '?' + ajaxParams.toString();
            const response = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            if (response.ok) {
                const data = await response.json();
                wrapper.innerHTML = data.html;
                const activeBadge = document.getElementById('treeActiveNowBadge');
                if (activeBadge && typeof data.activeNowCount !== 'undefined') {
                    activeBadge.textContent = data.activeNowCount;
                }
                const reportBtn = document.getElementById('btnDailyStaffReport');
                if (reportBtn) {
                    const targetReportDate = registryState.date || @json(now()->format('Y-m-d'));
                    reportBtn.href = @json(route('surgeries.daily-staff-report')) + '?date=' + encodeURIComponent(targetReportDate);
                }
                bindAjaxPagination();

                if (pushHistory && window.history && window.history.replaceState) {
                    const cleanParams = buildRegistryQueryParams(false);
                    const cleanUrl = @json(route('surgeries.index')) + (cleanParams.toString() ? '?' + cleanParams.toString() : '');
                    window.history.replaceState({}, '', cleanUrl);
                }
            }
        } catch (err) {
            console.warn('Surgeries AJAX fetch failed:', err);
        } finally {
            wrapper.classList.remove('sg-table-loading');
        }
    }

    function clearActiveTreeHighlights() {
        document.querySelectorAll('.sg-tree-pinned-btn.active, .sg-tree-row.active').forEach(el => el.classList.remove('active'));
    }

    window.toggleTreeBranch = function(branchId, btn) {
        const el = document.getElementById(branchId);
        if (!el) return;
        const isHidden = el.classList.toggle('d-none');
        if (btn) {
            btn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isHidden ? 'fas fa-chevron-left' : 'fas fa-chevron-down';
            }
        }
    };

    window.selectTreeNode = function(target, btnEl) {
        registryState.date = target.date || '';
        registryState.month = target.month || '';
        registryState.year = target.year || '';
        registryState.scope = target.scope || '';
        registryState.page = 1;

        clearActiveTreeHighlights();
        if (btnEl) {
            const row = btnEl.closest('.sg-tree-row');
            if (row) row.classList.add('active');
            else btnEl.classList.add('active');
        }

        fetchRegistryData(true);
    };

    window.selectQuickDate = function(dateStr) {
        registryState.date = dateStr;
        registryState.month = '';
        registryState.year = '';
        registryState.scope = '';
        registryState.page = 1;
        clearActiveTreeHighlights();
        const matchingBtn = document.querySelector('[data-tree-date="' + dateStr + '"]');
        if (matchingBtn) {
            matchingBtn.closest('.sg-tree-row')?.classList.add('active');
        }
        fetchRegistryData(true);
    };

    window.applyKpiFilter = function(scope, status) {
        registryState.date = '';
        registryState.month = '';
        registryState.year = '';
        registryState.scope = scope;
        registryState.page = 1;

        const statusSelect = document.getElementById('status_filter');
        if (statusSelect) statusSelect.value = status || '';

        clearActiveTreeHighlights();
        const pinnedBtn = document.querySelector('[data-tree-action="' + scope + '"]');
        if (pinnedBtn) pinnedBtn.classList.add('active');

        fetchRegistryData(true);
    };

    window.resetAllFilters = function() {
        const form = document.getElementById('sgFilterForm');
        if (form) form.reset();
        const searchInput = document.getElementById('search');
        if (searchInput) searchInput.value = '';
        applyKpiFilter('active_now', '');
    };

    function bindAjaxPagination() {
        document.querySelectorAll('.sg-ajax-pagination a.page-link').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                const url = new URL(this.href);
                registryState.page = Number(url.searchParams.get('page') || 1);
                fetchRegistryData(true);
            });
        });
    }

    window.confirmCancelSurgery = function(event, route, title) {
        if (event) event.preventDefault();
        const message = @js(__('هل أنت متأكد من إلغاء العملية الجراحية للمريض:')) + ' ' + title + '؟';
        if (!window.confirm(message)) return false;

        const reason = window.prompt(@js(__('يرجى إدخال سبب إلغاء العملية (اختياري):')), '');
        if (reason === null) return false;

        const form = document.getElementById('cancelSurgeryConfirmForm');
        const reasonInput = document.getElementById('cancel_reason_input');
        if (form && route) {
            form.action = route;
            if (reasonInput) reasonInput.value = reason.trim();
            form.submit();
        }
        return true;
    };

    document.addEventListener('DOMContentLoaded', function () {
        bindAjaxPagination();

        let searchTimer = null;
        const searchInput = document.getElementById('search');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => {
                    registryState.page = 1;
                    fetchRegistryData(true);
                }, 320);
            });
        }

        ['status_filter', 'coverage_filter', 'room_state_filter'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('change', function() {
                    registryState.page = 1;
                    fetchRegistryData(true);
                });
            }
        });

        const filterForm = document.getElementById('sgFilterForm');
        if (filterForm) {
            filterForm.addEventListener('submit', function(e) {
                e.preventDefault();
                registryState.page = 1;
                fetchRegistryData(true);
            });
        }

        // OR Store Modal Live Search & Filters
        const orSearchInput = document.getElementById('orStockSearchInput');
        const orClearBtn = document.getElementById('clearOrStockSearch');
        const orFilterBtns = document.querySelectorAll('.or-stock-filter-btn');
        const orRows = document.querySelectorAll('#orStockTableBody .or-stock-row');
        const orNoMatchRow = document.getElementById('noMatchingOrStockRow');
        const orCountBadge = document.getElementById('orStockItemsCountBadge');
        let currentOrFilter = 'all';

        function filterOrStockTable() {
            const query = (orSearchInput ? orSearchInput.value : '').trim().toLowerCase();
            let visibleCount = 0;

            if (orClearBtn) {
                orClearBtn.style.display = query.length > 0 ? 'inline-block' : 'none';
            }

            orRows.forEach(row => {
                const name = row.getAttribute('data-name') || '';
                const barcode = row.getAttribute('data-barcode') || '';
                const isSupply = row.getAttribute('data-is-supply') === '1';
                const isMedicine = row.getAttribute('data-is-medicine') === '1';
                const isLow = row.getAttribute('data-is-low') === '1';
                const isExpiring = row.getAttribute('data-is-expiring') === '1';

                const matchesText = !query || name.includes(query) || barcode.includes(query);
                let matchesFilter = true;
                if (currentOrFilter === 'supplies') matchesFilter = isSupply;
                else if (currentOrFilter === 'medicines') matchesFilter = isMedicine;
                else if (currentOrFilter === 'low') matchesFilter = isLow;
                else if (currentOrFilter === 'expiring') matchesFilter = isExpiring;

                if (matchesText && matchesFilter) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            if (orNoMatchRow) {
                orNoMatchRow.style.display = (visibleCount === 0 && orRows.length > 0) ? '' : 'none';
            }
            if (orCountBadge) {
                orCountBadge.textContent = visibleCount + ' ' + @json(__('مادة'));
            }
        }

        if (orSearchInput) orSearchInput.addEventListener('input', filterOrStockTable);
        if (orClearBtn) {
            orClearBtn.addEventListener('click', function () {
                orSearchInput.value = '';
                filterOrStockTable();
                orSearchInput.focus();
            });
        }
        orFilterBtns.forEach(btn => {
            btn.addEventListener('click', function () {
                orFilterBtns.forEach(b => b.classList.remove('active', 'btn-dark'));
                this.classList.add('active', 'btn-dark');
                currentOrFilter = this.getAttribute('data-filter');
                filterOrStockTable();
            });
        });

        // Realtime Sync
        if (typeof BroadcastChannel !== 'undefined') {
            try {
                const liveChannel = new BroadcastChannel('hospital_surgery_live_channel');
                liveChannel.onmessage = function (event) {
                    if (event.data && event.data.action === 'surgery_updated') {
                        fetchRegistryData(false);
                    }
                };
            } catch (err) {}
        }

        window.addEventListener('storage', function(e) {
            if (e.key === 'hospital_surgery_live_trigger') {
                fetchRegistryData(false);
            }
        });

        if (window.Echo) {
            try {
                window.Echo.channel('surgeries').listen('.surgery.updated', function() {
                    fetchRegistryData(false);
                });
            } catch (e) {}
        }
    });

    window.occupiedSurgeriesForSwap = {!! json_encode(collect($occupiedSurgeriesForSwap ?? [])->map(function($s) {
        return [
            'id' => $s->id,
            'patient_name' => $s->patient?->user?->name ?? $s->patient?->name ?? __('غير محدد'),
            'room_number' => $s->room?->room_number ?? '',
            'room_type' => strtoupper($s->room?->room_type ?? 'عادية'),
            'surgery_type' => $s->surgery_type ?? '',
        ];
    })->values(), JSON_UNESCAPED_UNICODE) !!};

    window.availableRoomsForTransfer = {!! json_encode(collect($availableRoomsForTransfer ?? [])->map(function($r) {
        return [
            'id' => $r->id,
            'room_number' => $r->room_number,
            'room_type' => strtoupper($r->room_type ?? 'عادية'),
            'daily_fee' => (float) ($r->daily_fee ?? 0),
        ];
    })->values(), JSON_UNESCAPED_UNICODE) !!};

    let activeSwapSurgeryId = null;

    function toggleRoomActionMode(mode) {
        const form = document.getElementById('swapRoomForm');
        const swapSection = document.getElementById('swapPatientSection');
        const transferSection = document.getElementById('transferVacantSection');
        const swapSelect = document.getElementById('swapTargetSurgerySelect');
        const transferSelect = document.getElementById('transferTargetRoomSelect');
        const submitBtn = document.getElementById('swapRoomSubmitBtn');

        if (!form || !activeSwapSurgeryId) return;

        if (mode === 'transfer') {
            form.action = '{{ url("/surgeries") }}/' + activeSwapSurgeryId + '/assign-room';
            if (swapSection) swapSection.classList.add('d-none');
            if (transferSection) transferSection.classList.remove('d-none');
            if (swapSelect) {
                swapSelect.removeAttribute('required');
                swapSelect.setAttribute('disabled', 'disabled');
            }
            if (transferSelect) {
                transferSelect.removeAttribute('disabled');
                transferSelect.setAttribute('required', 'required');
            }
            if (submitBtn) {
                submitBtn.className = 'btn btn-sm btn-success rounded-pill px-4 fw-bold';
                submitBtn.innerHTML = '<i class="fas fa-door-open me-1"></i> <span>' + @json(__('تأكيد النقل للغرفة الشاغرة')) + '</span>';
            }
        } else {
            form.action = '{{ url("/surgeries") }}/' + activeSwapSurgeryId + '/swap-room';
            if (swapSection) swapSection.classList.remove('d-none');
            if (transferSection) transferSection.classList.add('d-none');
            if (transferSelect) {
                transferSelect.removeAttribute('required');
                transferSelect.setAttribute('disabled', 'disabled');
            }
            if (swapSelect) {
                swapSelect.removeAttribute('disabled');
                swapSelect.setAttribute('required', 'required');
            }
            if (submitBtn) {
                submitBtn.className = 'btn btn-sm btn-primary rounded-pill px-4 fw-bold';
                submitBtn.innerHTML = '<i class="fas fa-exchange-alt me-1"></i> <span>' + @json(__('تأكيد التبديل المباشر')) + '</span>';
            }
        }
    }
    window.toggleRoomActionMode = toggleRoomActionMode;

    function openSwapRoomModal(currentSurgeryId, currentPatientName, currentRoomNumber) {
        activeSwapSurgeryId = currentSurgeryId;
        const form = document.getElementById('swapRoomForm');
        const pNameEl = document.getElementById('swapCurrentPatientName');
        const rNumEl = document.getElementById('swapCurrentRoomNumber');
        const swapSelect = document.getElementById('swapTargetSurgerySelect');
        const transferSelect = document.getElementById('transferTargetRoomSelect');
        const modeSwapRadio = document.getElementById('modeSwapPatient');

        if (!form || !swapSelect || !transferSelect) return;

        if (pNameEl) pNameEl.textContent = currentPatientName;
        if (rNumEl) rNumEl.textContent = currentRoomNumber;

        if (modeSwapRadio) modeSwapRadio.checked = true;
        toggleRoomActionMode('swap');

        swapSelect.innerHTML = '<option value="">-- ' + @json(__('اختر المريض أو الغرفة للتبديل')) + ' --</option>';
        const list = window.occupiedSurgeriesForSwap || [];
        let countOccupied = 0;
        list.forEach(item => {
            if (Number(item.id) !== Number(currentSurgeryId)) {
                countOccupied++;
                const opt = document.createElement('option');
                opt.value = item.id;
                opt.textContent = 'غرفة ' + item.room_number + ' (' + item.room_type + ') — ' + item.patient_name + (item.surgery_type ? ' [' + item.surgery_type + ']' : '');
                swapSelect.appendChild(opt);
            }
        });
        if (countOccupied === 0) {
            swapSelect.innerHTML = '<option value="">' + @json(__('لا يوجد مرضى آخرون في غرف حالياً للتبديل معهم')) + '</option>';
        }

        transferSelect.innerHTML = '<option value="">-- ' + @json(__('اختر الغرفة الشاغرة للنقل إليها')) + ' --</option>';
        const vacantList = window.availableRoomsForTransfer || [];
        let countVacant = 0;
        vacantList.forEach(room => {
            if (String(room.room_number).trim() !== String(currentRoomNumber).trim()) {
                countVacant++;
                const opt = document.createElement('option');
                opt.value = room.id;
                opt.textContent = 'غرفة ' + room.room_number + ' (' + room.room_type + ')' + (room.daily_fee > 0 ? ' — ' + Number(room.daily_fee).toLocaleString() + ' د.ع' : ' — مجانية');
                transferSelect.appendChild(opt);
            }
        });
        if (countVacant === 0) {
            transferSelect.innerHTML = '<option value="">' + @json(__('لا توجد غرف شاغرة ومتاحة حالياً')) + '</option>';
        }

        const modal = new bootstrap.Modal(document.getElementById('swapRoomModal'));
        modal.show();
    }
    window.openSwapRoomModal = openSwapRoomModal;
</script>
@endsection
