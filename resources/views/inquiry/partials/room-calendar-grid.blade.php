@php
    $rc = $roomCalendar ?? [];
    $roomsByFloor = $rc['rooms_by_floor'] ?? collect();
    $waitingList = $rc['waiting_surgeries'] ?? collect();
    $canAssignRoom = auth()->user() && (auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->can('assign surgery room') || auth()->user()->can('edit surgeries'));
    $canDragAssign = empty($readOnlyWaiting) && $canAssignRoom;
    $isLargeCards = !empty($largeCards);
    $stationMode = $stationMode ?? null;
    $activeFloorKey = (!empty($initialFloor) && $roomsByFloor->has($initialFloor)) ? md5($initialFloor) : ($roomsByFloor->keys()->first() ? md5($roomsByFloor->keys()->first()) : null);
@endphp

<div class="room-calendar-shell {{ $isLargeCards ? 'rc-cal-large' : '' }}">
    <style>
        .rc-cal-header {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 6px 8px;
            margin-bottom: 8px;
        }
        .rc-cal-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
            margin-bottom: 8px;
        }
        .rc-cal-tab {
            border: 1px solid #e2e8f0;
            background: #fff;
            color: #475569;
            border-radius: 999px;
            padding: 2px 8px;
            font-size: 0.65rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .rc-cal-tab.active, .rc-cal-tab:hover {
            background: #0d6efd;
            color: #fff;
            border-color: #0d6efd;
        }
        .rc-cal-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(84px, 1fr));
            gap: 6px;
        }
        .rc-cal-cell {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            overflow: hidden;
            min-height: 54px;
            display: flex;
            flex-direction: column;
            transition: transform 0.12s ease, box-shadow 0.12s ease;
        }
        .rc-cal-cell:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 8px rgba(15, 23, 42, 0.08);
        }
        .rc-cal-cell-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 3px 6px;
            font-size: 0.66rem;
            font-weight: 700;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        .rc-cal-cell-body {
            padding: 4px 6px;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            font-size: 0.6rem;
            line-height: 1.2;
        }
        .rc-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            display: inline-block;
            flex-shrink: 0;
        }
        .rc-waiting-col {
            position: relative;
            width: 100%;
            background: #fef2f2;
            border: 2px solid #ef4444;
            border-radius: 10px;
            padding: 8px;
            flex-shrink: 0;
        }
        .rc-waiting-flash {
            animation: rcPaidFlash 1.2s ease-out;
        }
        @keyframes rcPaidFlash {
            0% { box-shadow: 0 0 0 4px rgba(225, 29, 72, 0.55); transform: scale(1.03); }
            100% { box-shadow: none; transform: scale(1); }
        }
        @media (min-width: 768px) {
            .rc-waiting-col {
                width: 195px;
            }
        }
        .rc-waiting-item[draggable="true"] {
            cursor: grab;
        }
        .rc-waiting-item.rc-dragging {
            opacity: 0.5;
            cursor: grabbing;
        }
        .rc-cal-cell.rc-drop-ready {
            border: 2px dashed #16a34a !important;
        }
        .rc-cal-cell.rc-drop-over {
            border: 2px solid #0d6efd !important;
            background: #eff6ff;
            transform: scale(1.03);
            box-shadow: 0 4px 12px rgba(13, 110, 253, 0.18);
        }
        /* وضع الكارتات الكبيرة لشاشة الإشغال الكاملة */
        .rc-cal-large .rc-cal-header {
            padding: 10px 14px;
            margin-bottom: 12px;
        }
        .rc-cal-large .rc-cal-tabs {
            gap: 8px;
            margin-bottom: 12px;
        }
        .rc-cal-large .rc-cal-tab {
            padding: 6px 16px;
            font-size: 0.85rem;
        }
        .rc-cal-large .rc-cal-grid {
            grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
            gap: 12px;
        }
        .rc-cal-large .rc-cal-cell {
            min-height: 112px;
            border-radius: 12px;
            border-width: 1.5px;
        }
        .rc-cal-large .rc-cal-cell-top {
            padding: 7px 10px;
            font-size: 0.92rem;
        }
        .rc-cal-large .rc-cal-cell-body {
            padding: 10px 10px;
            font-size: 0.82rem;
            line-height: 1.45;
        }
        .rc-cal-large .rc-dot {
            width: 9px;
            height: 9px;
        }
        @media (min-width: 768px) {
            .rc-cal-large .rc-waiting-col {
                width: 265px;
                padding: 12px;
            }
        }
        .rc-cal-large .rc-waiting-item {
            padding: 8px 10px !important;
            font-size: 0.82rem !important;
        }
    </style>

    {{-- Calendar Top Bar --}}
    <div class="rc-cal-header">
        <div class="d-flex align-items-center justify-content-between gap-2 mb-1.5">
            <div class="d-flex align-items-center gap-1.5">
                <span class="badge bg-primary bg-opacity-10 text-primary rounded-2 p-1">
                    <i class="fas fa-calendar-alt"></i>
                </span>
                <span class="fw-bold text-dark" style="font-size: 0.76rem;">{{ __('تقويم الغرف') }}</span>
                <span class="text-muted" style="font-size: 0.64rem;">• {{ now()->translatedFormat('d M') }}</span>
            </div>
            @if(!$isLargeCards)
                <a href="{{ route('inquiry.occupancy') }}" class="btn btn-outline-primary rounded-pill px-2 py-0 fw-semibold" style="font-size: 0.64rem;">
                    <i class="fas fa-expand-arrows-alt me-1"></i>{{ __('الشاشة الكاملة') }}
                </a>
            @endif
        </div>
        <div class="d-flex flex-wrap align-items-center gap-1.5" style="font-size: 0.63rem;">
            <span class="d-inline-flex align-items-center gap-1 bg-white border rounded-pill px-2 py-0.5 text-success fw-semibold">
                <span class="rc-dot" style="background: #16a34a;"></span>{{ __('شاغرة') }} {{ $rc['available_count'] ?? 0 }}
            </span>
            <span class="d-inline-flex align-items-center gap-1 bg-white border rounded-pill px-2 py-0.5 text-primary fw-semibold">
                <span class="rc-dot" style="background: #2563eb;"></span>{{ __('مشغولة') }} {{ $rc['occupied_count'] ?? 0 }}
            </span>
            <span class="d-inline-flex align-items-center gap-1 bg-white border rounded-pill px-2 py-0.5 text-warning-emphasis fw-semibold">
                <span class="rc-dot" style="background: #d97706;"></span>{{ __('مخرج') }} {{ $rc['medically_cleared_count'] ?? 0 }}
            </span>
            <span class="d-inline-flex align-items-center gap-1 bg-white border rounded-pill px-2 py-0.5 text-danger fw-semibold">
                <span class="rc-dot" style="background: #dc2626;"></span>{{ __('انتظار') }} {{ $rc['waiting_count'] ?? 0 }}
            </span>
        </div>
    </div>

    {{-- Main Calendar + Side Waiting Queue Column --}}
    <div class="d-flex flex-column flex-md-row align-items-start gap-2">
        <div class="flex-grow-1 w-100" style="min-width: 0;">

    {{-- Floor Filter Tabs (Only One Floor Shown At A Time) --}}
    @if($roomsByFloor->isNotEmpty())
        <div class="rc-cal-tabs" id="rcCalFloorTabs">
            @foreach($roomsByFloor as $floorName => $floorCards)
                <button type="button" class="rc-cal-tab {{ md5($floorName) === $activeFloorKey ? 'active' : '' }}" onclick="filterRcCalFloor('{{ md5($floorName) }}', this)">
                    {{ $floorName }} ({{ $floorCards->count() }})
                </button>
            @endforeach
        </div>
    @endif

    {{-- Calendar Day-Box Grid Per Floor --}}
    @forelse($roomsByFloor as $floorName => $floorCards)
        <div class="rc-cal-floor-section mb-1" data-floor-key="{{ md5($floorName) }}" style="{{ md5($floorName) === $activeFloorKey ? '' : 'display: none;' }}">
            <div class="d-flex align-items-center justify-content-between mb-1 px-1">
                <span class="fw-bold text-secondary" style="font-size: 0.68rem;">
                    <i class="fas fa-layer-group text-primary me-1"></i>{{ $floorName }}
                </span>
                <span class="text-muted" style="font-size: 0.6rem;">{{ $floorCards->count() }} {{ __('غرف') }}</span>
            </div>
            <div class="rc-cal-grid">
                @foreach($floorCards as $card)
                    @php
                        $rm = $card['room'];
                        $st = $card['state'];
                        $rType = strtolower($rm->room_type ?? 'regular');
                        $typeTag = $rType === 'vvip' ? 'VVIP' : ($rType === 'vip' ? 'VIP' : '');
                        $topBg = match ($st) {
                            'occupied' => '#dbeafe',
                            'medically_cleared' => '#fef3c7',
                            'maintenance' => '#f1f5f9',
                            default => '#dcfce7',
                        };
                        $topColor = match ($st) {
                            'occupied' => '#1e40af',
                            'medically_cleared' => '#92400e',
                            'maintenance' => '#475569',
                            default => '#166534',
                        };
                        $borderColor = match ($st) {
                            'occupied' => '#93c5fd',
                            'medically_cleared' => '#fcd34d',
                            'maintenance' => '#cbd5e1',
                            default => '#86efac',
                        };
                    @endphp
                    <div class="rc-cal-cell"
                         style="border-color: {{ $borderColor }};"
                         @if($canDragAssign && $st === 'available')
                             data-drop-room-id="{{ $rm->id }}"
                             data-drop-room-number="{{ $rm->room_number }}"
                             ondragover="rcRoomDragOver(event)"
                             ondragleave="rcRoomDragLeave(event)"
                             ondrop="rcRoomDrop(event, this)"
                         @endif
                         title="{{ $card['patient_name'] ? ($card['patient_name'] . ' — ' . $card['subtitle']) : $card['subtitle'] }}">
                        <div class="rc-cal-cell-top" style="background: {{ $topBg }}; color: {{ $topColor }};">
                            <span>{{ $rm->room_number }}</span>
                            @if($typeTag)
                                <span class="badge bg-white text-dark border px-1 py-0" style="font-size: 0.5rem;">{{ $typeTag }}</span>
                            @endif
                        </div>
                        <div class="rc-cal-cell-body">
                            @if($card['patient_name'])
                                <div class="text-truncate fw-bold text-dark" style="font-size: 0.62rem;">
                                    {{ $card['patient_name'] }}
                                </div>
                                @if($stationMode && $card['surgery'])
                                    <div class="text-truncate text-muted" style="font-size: 0.56rem;">
                                        {{ $card['subtitle'] }}
                                    </div>
                                    <div class="d-flex align-items-center justify-content-between gap-1 mt-1">
                                        <a href="{{ route('clinical-station.show', ['surgery' => $card['surgery']->id, 'from' => $stationMode]) }}"
                                           class="btn btn-primary btn-sm rounded-pill px-2 py-0 fw-bold text-white"
                                           style="font-size: 0.62rem;">
                                            <i class="fas fa-stethoscope me-1"></i>{{ __('فتح الملف') }}
                                        </a>
                                    </div>
                                @elseif(! empty($showActions) && $card['surgery'])
                                    <div class="d-flex align-items-center gap-1 mt-0.5">
                                        <a href="{{ route('surgeries.show', $card['surgery']->id) }}" class="text-primary text-decoration-none fw-bold" style="font-size: 0.57rem;">{{ __('ملف') }}</a>
                                        @if($st === 'occupied' && $canAssignRoom)
                                            <span class="text-muted" style="font-size: 0.52rem;">•</span>
                                            <form action="{{ route('surgeries.move-to-waiting-zone', $card['surgery']->id) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('إخلاء الغرفة؟') }}')">
                                                @csrf
                                                <button type="submit" class="btn btn-link p-0 text-warning text-decoration-none fw-bold" style="font-size: 0.57rem;">{{ __('إخلاء') }}</button>
                                            </form>
                                        @endif
                                    </div>
                                @elseif(! $stationMode && ! empty($showActions) && $card['cleared_surgery'])
                                    <a href="{{ route('cashier.surgeries.payment.form', $card['cleared_surgery']->id) }}" class="text-warning-emphasis text-decoration-none fw-bold d-block mt-0.5" style="font-size: 0.57rem;">
                                        {{ __('كاشير') }}
                                    </a>
                                @endif
                            @else
                                <div class="text-center fw-semibold {{ $st === 'maintenance' ? 'text-secondary' : 'text-success' }}" style="font-size: 0.6rem;">
                                    {{ $st === 'maintenance' ? __('صيانة') : __('شاغرة') }}
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="text-center text-muted py-3 small">{{ __('لا توجد غرف مسجلة') }}</div>
    @endforelse
        </div>

        {{-- Waiting Queue Side Column --}}
        @if($waitingList->isNotEmpty())
            @php
                $paidWaitingList = $waitingList->filter(fn ($ws) => in_array($ws->payment_status, ['paid', 'partial'], true));
            @endphp
            <div class="rc-waiting-col" id="rcWaitingCol">
                <svg id="rcPaidArrowsSvg" style="position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: 6; overflow: visible;">
                    <defs>
                        <marker id="rcPaidArrowHead" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                            <path d="M 0 1 L 10 5 L 0 9 z" fill="#be123c" />
                        </marker>
                    </defs>
                </svg>
                <div class="d-flex align-items-center justify-content-between gap-1 mb-2 pb-1.5 border-bottom border-warning border-opacity-50">
                    <strong class="text-danger d-flex align-items-center gap-1" style="font-size: 0.74rem;">
                        <i class="fas fa-exclamation-triangle text-danger"></i>
                        <span>{{ __('بلا غرفة') }} ({{ $waitingList->count() }})</span>
                    </strong>
                    @if(! $stationMode)
                        <a href="{{ route('inquiry.occupancy', ['tab' => 'waiting_room']) }}" class="badge bg-warning text-dark text-decoration-none rounded-pill px-2 py-0.5 fw-bold" style="font-size: 0.64rem;">
                            {{ __('تخصيص') }}
                        </a>
                    @endif
                </div>
                @if($paidWaitingList->isNotEmpty())
                    <div id="rcPaidNoRoomBanner" class="p-2 mb-2 rounded-3 text-white shadow-sm" style="position: relative; z-index: 7; background: linear-gradient(135deg, #be123c 0%, #9f1239 100%); border: 1.5px solid #fecdd3;">
                        <div class="d-flex align-items-center justify-content-between gap-1 fw-bold" style="font-size: 0.68rem;">
                            <span><i class="fas fa-bell me-1"></i>{{ __('مسددون بدون غرفة') }}</span>
                            <span class="badge bg-white text-danger rounded-pill px-1.5">{{ $paidWaitingList->count() }}</span>
                        </div>
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            @foreach($paidWaitingList as $pws)
                                @php $pwName = $pws->patient?->user?->name ?? __('مريض'); @endphp
                                <button type="button"
                                        onclick="focusRcPaidPatient({{ $pws->id }})"
                                        class="btn btn-xs bg-white text-danger fw-bold rounded-pill px-2 py-0 border-0 shadow-xs text-truncate"
                                        style="font-size: 0.6rem; max-width: 100%;"
                                        title="{{ __('الانتقال إلى') }} {{ $pwName }}">
                                    <i class="fas fa-arrow-down me-1"></i>{{ $pwName }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @else
                    <div class="px-2 py-1.5 mb-1.5 rounded-2 text-white fw-bold d-flex align-items-center gap-1.5 shadow-xs" style="background: #dc2626; font-size: 0.66rem;">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>{{ __('تنبيه: لم تُخصص لهم غرفة بعد') }}</span>
                    </div>
                @endif
                <div class="mb-1.5">
                    <div class="input-group input-group-sm bg-white border border-danger border-opacity-50 rounded-pill overflow-hidden">
                        <span class="input-group-text bg-transparent border-0 text-danger ps-2 pe-1 py-0" style="font-size: 0.68rem;">
                            <i class="fas fa-search"></i>
                        </span>
                        <input type="text"
                               id="rcWaitingSearchInput"
                               class="form-control border-0 bg-transparent px-1 py-1"
                               style="font-size: 0.7rem; box-shadow: none;"
                               placeholder="{{ __('بحث مريض...') }}"
                               oninput="filterRcWaitingList(this.value)"
                               autocomplete="off">
                    </div>
                </div>
                <div id="rcWaitingListItems" class="d-flex flex-column gap-1.5" style="max-height: 340px; overflow-y: auto; padding-inline-end: 2px;">
                    @foreach($waitingList as $ws)
                        @php
                            $wName = $ws->patient?->user?->name ?? __('مريض');
                            $isPaidNoRoom = in_array($ws->payment_status, ['paid', 'partial'], true);
                        @endphp
                        <div id="rcWaitingItem-{{ $ws->id }}"
                             class="rc-waiting-item d-flex flex-column gap-1 text-dark rounded-2 px-2 py-1.5 fw-bold shadow-sm"
                             style="position: relative; z-index: 4; font-size: 0.74rem; line-height: 1.25; user-select: none; background: {{ $isPaidNoRoom ? '#ffe4e6' : '#fef3c7' }}; border: 1.5px solid {{ $isPaidNoRoom ? '#e11d48' : '#d97706' }}; border-right: 5px solid {{ $isPaidNoRoom ? '#be123c' : '#b45309' }};"
                             data-paid-no-room="{{ $isPaidNoRoom ? '1' : '0' }}"
                             data-search-name="{{ mb_strtolower($wName) }}"
                             @if($canDragAssign)
                                 draggable="true"
                                 data-surgery-id="{{ $ws->id }}"
                                 data-patient-name="{{ $wName }}"
                                 ondragstart="rcPatientDragStart(event, this)"
                                 ondragend="rcPatientDragEnd(event, this)"
                             @endif
                             title="{{ $wName }} — {{ __('لم تُخصص له غرفة بعد') }}{{ $canDragAssign ? ' (اسحب للغرفة الشاغرة)' : '' }}">
                            <div class="d-flex align-items-center gap-1.5">
                                @if($canDragAssign)
                                    <i class="fas fa-grip-vertical text-muted opacity-50 shrink-0" style="font-size: 0.62rem;"></i>
                                @endif
                                <i class="fas fa-exclamation-triangle {{ $isPaidNoRoom ? 'text-danger' : 'text-warning-emphasis' }} shrink-0" style="font-size: 0.72rem;"></i>
                                @if($stationMode)
                                    <a href="{{ route('clinical-station.show', ['surgery' => $ws->id, 'from' => $stationMode]) }}" class="text-truncate text-dark text-decoration-none flex-grow-1">
                                        {{ $wName }}
                                    </a>
                                @else
                                    <span class="text-truncate">{{ $wName }}</span>
                                @endif
                            </div>
                            <div class="d-flex align-items-center justify-content-between gap-1">
                                <span class="badge rounded-pill px-2 py-0.5 {{ $isPaidNoRoom ? 'bg-danger text-white' : 'bg-warning text-dark border border-warning-subtle' }}" style="font-size: 0.6rem;">
                                    {{ $isPaidNoRoom ? __('مسدد • لم تُخصص غرفة') : __('لم تُخصص غرفة') }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div id="rcWaitingNoMatch" class="text-center text-muted py-2" style="display: none; font-size: 0.68rem;">
                    {{ __('لا توجد نتائج مطابقة') }}
                </div>
            </div>
        @endif
    </div>

    @if($canDragAssign)
        <form id="rcQuickAssignForm" method="POST" style="display: none;">
            @csrf
            <input type="hidden" name="room_id" id="rcQuickAssignRoomId" value="">
        </form>

        {{-- مودال تأكيد تسكين المريض في الغرفة --}}
        <div class="modal fade" id="rcAssignConfirmModal" tabindex="-1" aria-hidden="true" style="z-index: 10999;">
            <div class="modal-dialog modal-dialog-centered" style="max-width: 370px;">
                <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
                    <div class="modal-body p-4 text-center">
                        <div class="mx-auto mb-3 rounded-circle bg-success bg-opacity-10 text-success d-flex align-items-center justify-content-center" style="width: 52px; height: 52px;">
                            <i class="fas fa-bed fs-4"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-2">{{ __('تأكيد تسكين الغرفة') }}</h6>
                        <p class="text-muted small mb-3">
                            {{ __('هل تريد تسكين المريض') }}
                            <strong class="text-dark d-block mt-1 fs-6" id="rcModalPatientName"></strong>
                            <span class="d-inline-flex align-items-center gap-1 mt-2 badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1" style="font-size: 0.78rem;">
                                <i class="fas fa-door-open"></i>
                                <span>{{ __('الغرفة:') }} <span id="rcModalRoomNumber"></span></span>
                            </span>
                        </p>
                        <div class="d-flex gap-2 justify-content-center">
                            <button type="button" class="btn btn-light border rounded-pill px-3 fw-semibold flex-fill" data-bs-dismiss="modal">
                                {{ __('إلغاء') }}
                            </button>
                            <button type="button" class="btn btn-success rounded-pill px-3 fw-bold flex-fill shadow-sm" id="rcModalConfirmBtn" onclick="submitRcQuickAssign()">
                                <i class="fas fa-check me-1"></i>{{ __('تأكيد التسكين') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

<script>
    if (typeof window.filterRcCalFloor !== 'function') {
        window.filterRcCalFloor = function (key, btn) {
            document.querySelectorAll('#rcCalFloorTabs .rc-cal-tab').forEach(el => el.classList.remove('active'));
            if (btn) btn.classList.add('active');
            document.querySelectorAll('.rc-cal-floor-section').forEach(sec => {
                sec.style.display = (key === 'all' || sec.dataset.floorKey === key) ? '' : 'none';
            });
        };
    }

    if (typeof window.rcPatientDragStart !== 'function') {
        window._rcDraggedPatient = null;
        window._rcPendingAssign = null;

        window.rcPatientDragStart = function (e, el) {
            window._rcDraggedPatient = {
                surgeryId: el.dataset.surgeryId,
                patientName: el.dataset.patientName || ''
            };
            el.classList.add('rc-dragging');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', el.dataset.surgeryId || '');
            }
            document.querySelectorAll('.rc-cal-cell[data-drop-room-id]').forEach(cell => {
                cell.classList.add('rc-drop-ready');
            });
        };

        window.rcPatientDragEnd = function (e, el) {
            el.classList.remove('rc-dragging');
            document.querySelectorAll('.rc-cal-cell[data-drop-room-id]').forEach(cell => {
                cell.classList.remove('rc-drop-ready', 'rc-drop-over');
            });
        };

        window.rcRoomDragOver = function (e) {
            if (!window._rcDraggedPatient) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            const cell = e.currentTarget;
            if (cell) cell.classList.add('rc-drop-over');
        };

        window.rcRoomDragLeave = function (e) {
            const cell = e.currentTarget;
            if (cell) cell.classList.remove('rc-drop-over');
        };

        window.rcRoomDrop = function (e, cell) {
            e.preventDefault();
            cell.classList.remove('rc-drop-over', 'rc-drop-ready');
            const dragged = window._rcDraggedPatient;
            window._rcDraggedPatient = null;
            if (!dragged || !dragged.surgeryId) return;

            const roomId = cell.dataset.dropRoomId;
            const roomNumber = cell.dataset.dropRoomNumber || '';
            if (!roomId) return;

            window._rcPendingAssign = {
                surgeryId: dragged.surgeryId,
                roomId: roomId
            };

            const modalEl = document.getElementById('rcAssignConfirmModal');
            const nameEl = document.getElementById('rcModalPatientName');
            const roomEl = document.getElementById('rcModalRoomNumber');
            if (nameEl) nameEl.textContent = dragged.patientName;
            if (roomEl) roomEl.textContent = roomNumber;

            if (modalEl && typeof bootstrap !== 'undefined') {
                if (modalEl.parentElement !== document.body) {
                    document.body.appendChild(modalEl);
                }
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        };

        window.submitRcQuickAssign = function () {
            const pending = window._rcPendingAssign;
            if (!pending) return;

            const btn = document.getElementById('rcModalConfirmBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>جارٍ التسكين...';
            }

            const form = document.getElementById('rcQuickAssignForm');
            const roomInput = document.getElementById('rcQuickAssignRoomId');
            if (!form || !roomInput) return;

            form.action = `{{ url('/surgeries') }}/${pending.surgeryId}/assign-room`;
            roomInput.value = pending.roomId;
            form.submit();
        };
    }

    if (typeof window.filterRcWaitingList !== 'function') {
        window.filterRcWaitingList = function (query) {
            const q = (query || '').trim().toLowerCase();
            const items = document.querySelectorAll('#rcWaitingListItems .rc-waiting-item');
            let visibleCount = 0;
            items.forEach(item => {
                const name = (item.dataset.searchName || item.textContent || '').toLowerCase();
                const match = !q || name.includes(q);
                item.classList.toggle('d-none', !match);
                item.classList.toggle('d-flex', match);
                if (match) visibleCount++;
            });
            const emptyEl = document.getElementById('rcWaitingNoMatch');
            if (emptyEl) {
                emptyEl.style.display = (items.length > 0 && visibleCount === 0) ? 'block' : 'none';
            }
            if (typeof window.updateRcPaidArrows === 'function') {
                window.updateRcPaidArrows();
            }
        };
    }

    if (typeof window.updateRcPaidArrows !== 'function') {
        window.updateRcPaidArrows = function () {
            const col = document.getElementById('rcWaitingCol');
            const banner = document.getElementById('rcPaidNoRoomBanner');
            const list = document.getElementById('rcWaitingListItems');
            const svg = document.getElementById('rcPaidArrowsSvg');
            if (!col || !banner || !list || !svg) {
                if (svg) svg.querySelectorAll('path.rc-arrow-line').forEach(p => p.remove());
                return;
            }

            svg.querySelectorAll('path.rc-arrow-line').forEach(p => p.remove());

            const colRect = col.getBoundingClientRect();
            const bannerRect = banner.getBoundingClientRect();
            const listRect = list.getBoundingClientRect();
            if (!colRect.width || !bannerRect.height) return;

            const sx = (bannerRect.left + bannerRect.width / 2) - colRect.left;
            const sy = bannerRect.bottom - colRect.top;

            list.querySelectorAll('.rc-waiting-item[data-paid-no-room="1"]').forEach(item => {
                if (item.classList.contains('d-none')) return;
                const itemRect = item.getBoundingClientRect();
                if (itemRect.bottom <= listRect.top + 4 || itemRect.top >= listRect.bottom - 4) return;

                const tx = (itemRect.left - colRect.left) + 2;
                const ty = (itemRect.top - colRect.top) + (itemRect.height / 2);
                const c1x = sx - 18;
                const c1y = sy + Math.max(18, (ty - sy) * 0.35);
                const c2x = tx - 22;
                const c2y = ty;

                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('class', 'rc-arrow-line');
                path.setAttribute('d', `M ${sx} ${sy} C ${c1x} ${c1y}, ${c2x} ${c2y}, ${tx} ${ty}`);
                path.setAttribute('fill', 'none');
                path.setAttribute('stroke', '#be123c');
                path.setAttribute('stroke-width', '1.8');
                path.setAttribute('stroke-opacity', '0.82');
                path.setAttribute('marker-end', 'url(#rcPaidArrowHead)');
                svg.appendChild(path);
            });
        };

        window.focusRcPaidPatient = function (surgeryId) {
            const el = document.getElementById('rcWaitingItem-' + surgeryId);
            if (!el) return;
            el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            el.classList.remove('rc-waiting-flash');
            void el.offsetWidth;
            el.classList.add('rc-waiting-flash');
            setTimeout(window.updateRcPaidArrows, 250);
        };

        const rcBindArrows = () => {
            window.updateRcPaidArrows();
            const list = document.getElementById('rcWaitingListItems');
            if (list && !list.dataset.rcArrowsBound) {
                list.dataset.rcArrowsBound = '1';
                list.addEventListener('scroll', window.updateRcPaidArrows, { passive: true });
            }
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', rcBindArrows);
        } else {
            rcBindArrows();
        }
        window.addEventListener('resize', window.updateRcPaidArrows);
    }
</script>
