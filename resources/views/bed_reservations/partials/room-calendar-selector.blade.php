@php
    $selectedRoomId = $selectedRoomId ?? null;
    $isEditMode = $isEditMode ?? false;
    $sortedRoomsByFloor = $roomsByFloor->sortKeys(SORT_NATURAL);
    $allFlatRooms = $sortedRoomsByFloor->flatten(1);

    $rcAvailCount = 0;
    $rcOccCount = 0;
    $rcMaintCount = 0;

    foreach ($allFlatRooms as $rItem) {
        $isCur = $isEditMode
            ? (bool) ($rItem->is_current_for_reservation ?? ($selectedRoomId && $selectedRoomId == $rItem->id))
            : false;
        $occ = $isEditMode
            ? (! $isCur && (bool) ($rItem->is_occupied_now ?? false))
            : (($rItem->status === 'occupied') || ($rItem->surgeries?->isNotEmpty() ?? false) || ($rItem->bedReservations?->isNotEmpty() ?? false));
        $maint = ($rItem->status === 'maintenance');

        if ($occ || $isCur) {
            $rcOccCount++;
        } elseif ($maint) {
            $rcMaintCount++;
        } elseif ($rItem->status === 'available') {
            $rcAvailCount++;
        }
    }
@endphp

<style>
    .sg-rc-header {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 6px 8px;
        margin-bottom: 8px;
    }
    .sg-rc-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
        margin-bottom: 8px;
    }
    .sg-rc-tabs .nav-link {
        border: 1px solid #e2e8f0;
        background: #fff;
        color: #475569;
        border-radius: 999px;
        padding: 2px 9px;
        font-size: 0.68rem;
        font-weight: 600;
        transition: all 0.15s ease;
    }
    .sg-rc-tabs .nav-link.active, .sg-rc-tabs .nav-link:hover {
        background: #0d6efd;
        color: #fff;
        border-color: #0d6efd;
    }
    .sg-rc-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(90px, 1fr));
        gap: 6px;
    }
    .sg-rc-cell.room-tile {
        width: auto !important;
        height: auto !important;
        min-height: 54px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 0 !important;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        justify-content: flex-start;
        align-items: stretch;
        transition: transform 0.12s ease, box-shadow 0.12s ease;
    }
    .sg-rc-cell.room-tile:hover {
        transform: translateY(-1px);
        box-shadow: 0 3px 8px rgba(15, 23, 42, 0.08);
    }
    .sg-rc-cell.room-tile.selected {
        border-color: #0d6efd !important;
        border-width: 2px !important;
        box-shadow: 0 0 0 2px rgba(13, 110, 253, .22) !important;
    }
    .sg-rc-cell-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 3px 6px;
        font-size: 0.68rem;
        font-weight: 700;
        border-bottom: 1px solid rgba(0, 0, 0, 0.05);
    }
    .sg-rc-cell-body {
        padding: 4px 6px;
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: center;
        font-size: 0.62rem;
        line-height: 1.2;
        position: relative;
    }
    .sg-rc-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        display: inline-block;
        flex-shrink: 0;
    }
</style>

@if($sortedRoomsByFloor->isNotEmpty())
<div class="sg-rc-header">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-1.5">
            <span class="badge bg-primary bg-opacity-10 text-primary rounded-2 p-1">
                <i class="fas fa-calendar-alt"></i>
            </span>
            <span class="fw-bold text-dark" style="font-size: 0.76rem;">{{ __('تقويم الغرف') }}</span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-1.5" style="font-size: 0.64rem;">
            <span class="d-inline-flex align-items-center gap-1 bg-white border rounded-pill px-2 py-0.5 text-success fw-semibold">
                <span class="sg-rc-dot" style="background: #16a34a;"></span>{{ __('شاغرة') }} {{ $rcAvailCount }}
            </span>
            <span class="d-inline-flex align-items-center gap-1 bg-white border rounded-pill px-2 py-0.5 text-primary fw-semibold">
                <span class="sg-rc-dot" style="background: #2563eb;"></span>{{ __('مشغولة') }} {{ $rcOccCount }}
            </span>
            <span class="d-inline-flex align-items-center gap-1 bg-white border rounded-pill px-2 py-0.5 text-secondary fw-semibold">
                <span class="sg-rc-dot" style="background: #64748b;"></span>{{ __('صيانة') }} {{ $rcMaintCount }}
            </span>
        </div>
    </div>
</div>

<ul class="nav sg-rc-tabs" id="floorPills" role="tablist">
    @foreach($sortedRoomsByFloor as $floor => $floorRooms)
    @php
        $hasCurrentRoom = $selectedRoomId ? $floorRooms->contains('id', $selectedRoomId) : false;
        $isFirst = $loop->first;
        $isActiveTab = $hasCurrentRoom || (! ($selectedRoomId && $allFlatRooms->contains('id', $selectedRoomId)) && $isFirst);
    @endphp
    <li class="nav-item" role="presentation">
        <button class="nav-link {{ $isActiveTab ? 'active' : '' }}"
                id="pills-floor-{{ $loop->index }}-tab"
                data-bs-toggle="pill"
                data-bs-target="#pills-floor-{{ $loop->index }}"
                type="button" role="tab">
            {{ $floor ?: __('أخرى') }} ({{ $floorRooms->count() }})
        </button>
    </li>
    @endforeach
</ul>

<div class="tab-content" id="floorPillsContent">
    @foreach($sortedRoomsByFloor as $floor => $floorRooms)
    @php
        $hasCurrentRoom = $selectedRoomId ? $floorRooms->contains('id', $selectedRoomId) : false;
        $isFirst = $loop->first;
        $isActivePane = $hasCurrentRoom || (! ($selectedRoomId && $allFlatRooms->contains('id', $selectedRoomId)) && $isFirst);
    @endphp
    <div class="tab-pane fade {{ $isActivePane ? 'show active' : '' }}" id="pills-floor-{{ $loop->index }}" role="tabpanel">
        <div class="sg-rc-grid">
            @foreach($floorRooms as $room)
            @php
                $isCurrent = $isEditMode
                    ? (bool) ($room->is_current_for_reservation ?? ($selectedRoomId && $selectedRoomId == $room->id))
                    : false;
                $activeSurgery = $room->surgeries?->first();
                $activeBed = $room->bedReservations?->first();
                $isMaintenance = ($room->status === 'maintenance');
                $isOccupied = $isEditMode
                    ? (! $isCurrent && (bool) ($room->is_occupied_now ?? false))
                    : (($room->status === 'occupied') || $activeSurgery || $activeBed);
                $isAvailable = $isEditMode
                    ? (! $isOccupied && ! $isMaintenance)
                    : (! $isOccupied && ! $isMaintenance && ($room->status === 'available'));

                $occupantName = $activeSurgery?->patient?->user?->name
                    ?? $activeSurgery?->patient?->name
                    ?? $activeBed?->patient?->user?->name
                    ?? $activeBed?->patient?->name
                    ?? null;

                $topBg = $isCurrent ? '#dbeafe' : ($isOccupied ? '#dbeafe' : ($isMaintenance ? '#f1f5f9' : '#dcfce7'));
                $topColor = $isCurrent ? '#1e40af' : ($isOccupied ? '#1e40af' : ($isMaintenance ? '#475569' : '#166534'));
                $borderHex = $isCurrent ? '#0d6efd' : ($isOccupied ? '#93c5fd' : ($isMaintenance ? '#cbd5e1' : '#86efac'));

                $tooltipText = 'غرفة ' . $room->room_number . ' (' . ($room->room_type_name ?? $room->room_type) . ') - ' . number_format($room->daily_fee) . ' د.ع/يوم';
                if ($isCurrent) {
                    $tooltipText .= ' | ' . __('الغرفة الحالية للحجز');
                } elseif ($isOccupied) {
                    $tooltipText .= ' | ' . __('محجوزة') . ($occupantName ? ' (' . $occupantName . ')' : '');
                } elseif ($isMaintenance) {
                    $tooltipText .= ' | ' . __('صيانة');
                } else {
                    $tooltipText .= ' | ' . ($isEditMode ? __('متاحة للنقل') : __('متاحة للحجز'));
                }
            @endphp
            <div class="sg-rc-cell room-tile room-selectable {{ $isCurrent ? 'selected' : '' }} {{ !$room->is_active ? 'opacity-50' : '' }}"
                 data-room-id="{{ $room->id }}"
                 data-room-fee="{{ (float) $room->daily_fee }}"
                 data-room-type="{{ $room->room_type_name ?? $room->room_type }}"
                 data-room-number="{{ $room->room_number }}"
                 data-available="{{ $isAvailable ? '1' : '0' }}"
                 data-is-current="{{ $isCurrent ? '1' : '0' }}"
                 data-status-color="{{ $isCurrent ? '#0d6efd' : ($isOccupied ? '#2563eb' : '#16a34a') }}"
                 data-bs-toggle="tooltip"
                 data-bs-html="true"
                 title="{{ $tooltipText }}"
                 style="border-color: {{ $borderHex }}; border-width: {{ $isCurrent ? '2px' : '1px' }}; {{ ! $isAvailable ? 'pointer-events: none; cursor: not-allowed;' : 'cursor: pointer;' }}">
                <div class="sg-rc-cell-top" style="background: {{ $topBg }}; color: {{ $topColor }};">
                    <span>{{ $room->room_number }}</span>
                    @if($isCurrent)
                        <span class="badge bg-primary text-white px-1 py-0" style="font-size: 0.5rem;">{{ __('الحالية') }}</span>
                    @elseif($room->room_type === 'vvip')
                        <span class="badge bg-white text-dark border px-1 py-0" style="font-size: 0.5rem;">VVIP</span>
                    @elseif($room->room_type === 'vip')
                        <span class="badge bg-white text-dark border px-1 py-0" style="font-size: 0.5rem;">VIP</span>
                    @endif
                </div>
                <div class="sg-rc-cell-body">
                    @if($isCurrent)
                        <div class="text-truncate fw-bold text-primary text-center" style="font-size: 0.62rem;">{{ __('الحالية') }}</div>
                    @elseif($occupantName)
                        <div class="text-truncate fw-bold text-dark text-center" style="font-size: 0.62rem;">{{ $occupantName }}</div>
                    @else
                        <div class="text-center fw-semibold {{ $isMaintenance ? 'text-secondary' : ($isOccupied ? 'text-primary' : 'text-success') }}" style="font-size: 0.62rem;">
                            {{ $isMaintenance ? __('صيانة') : ($isOccupied ? __('مشغولة') : __('شاغرة')) }}
                        </div>
                    @endif
                    <div class="room-actions text-center mt-0.5" style="{{ $isCurrent ? 'display: block;' : 'display: none;' }}">
                        <i class="fas fa-check-circle text-primary" style="font-size: 0.72rem;"></i>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endforeach
</div>
@else
<div class="alert alert-info py-1 small text-center mb-0">{{ __('لا توجد غرف متاحة') }}</div>
@endif
