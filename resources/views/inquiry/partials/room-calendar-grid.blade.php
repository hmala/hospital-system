@php
    $rc = $roomCalendar ?? [];
    $roomsByFloor = $rc['rooms_by_floor'] ?? collect();
    $waitingList = $rc['waiting_surgeries'] ?? collect();
    $canAssignRoom = auth()->user() && (auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->can('assign surgery room') || auth()->user()->can('edit surgeries'));
@endphp

<div class="room-calendar-shell">
    <style>
        .rc-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(92px, 1fr));
            gap: 4px;
        }
        .rc-tile {
            border-radius: 6px;
            padding: 3px 6px;
            font-size: 0.66rem;
            line-height: 1.2;
            transition: transform 0.12s ease;
        }
        .rc-tile:hover {
            transform: translateY(-1px);
        }
        .rc-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            display: inline-block;
            flex-shrink: 0;
        }
    </style>

    {{-- Compact Summary Bar --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom">
        <div class="d-flex flex-wrap align-items-center gap-1.5" style="font-size: 0.74rem;">
            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0.5">
                {{ __('شاغرة:') }} {{ $rc['available_count'] ?? 0 }}
            </span>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-0.5">
                {{ __('مشغولة:') }} {{ $rc['occupied_count'] ?? 0 }}
            </span>
            <span class="badge bg-warning-subtle text-dark border border-warning rounded-pill px-2 py-0.5">
                {{ __('مخرج طبياً:') }} {{ $rc['medically_cleared_count'] ?? 0 }}
            </span>
            <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-0.5">
                {{ __('انتظار:') }} {{ $rc['waiting_count'] ?? 0 }}
            </span>
        </div>
        <a href="{{ route('inquiry.occupancy') }}" class="btn btn-outline-primary rounded-pill px-2.5 py-0.5 fw-semibold" style="font-size: 0.72rem;">
            <i class="fas fa-expand-arrows-alt me-1"></i>{{ __('الشاشة الكاملة') }}
        </a>
    </div>

    {{-- Waiting Queue Strip --}}
    @if($waitingList->isNotEmpty())
        <div class="d-flex flex-wrap align-items-center gap-1.5 bg-warning bg-opacity-10 border border-warning border-opacity-50 rounded-3 px-2.5 py-1.5 mb-2" style="font-size: 0.73rem;">
            <strong class="text-dark"><i class="fas fa-hourglass-half text-warning me-1"></i>{{ __('انتظار:') }}</strong>
            @foreach($waitingList->take(8) as $ws)
                <a href="{{ route('surgeries.show', $ws->id) }}" class="badge bg-white text-dark border border-warning text-decoration-none rounded-pill px-2 py-0.5">
                    {{ $ws->patient?->user?->name ?? __('مريض') }}
                </a>
            @endforeach
            <a href="{{ route('inquiry.occupancy', ['tab' => 'waiting_room']) }}" class="ms-auto fw-bold text-decoration-none">
                {{ __('تخصيص') }} <i class="fas fa-arrow-left"></i>
            </a>
        </div>
    @endif

    {{-- Mini Calendar Tiles Grouped By Floor --}}
    @forelse($roomsByFloor as $floorName => $floorCards)
        <div class="mb-2">
            <div class="d-flex align-items-center gap-1.5 mb-1">
                <span class="fw-bold text-dark" style="font-size: 0.74rem;">
                    <i class="fas fa-layer-group text-muted me-1"></i>{{ $floorName }}
                </span>
                <span class="text-muted" style="font-size: 0.68rem;">({{ $floorCards->count() }})</span>
            </div>
            <div class="rc-grid">
                @foreach($floorCards as $card)
                    @php
                        $rm = $card['room'];
                        $st = $card['state'];
                        $rType = strtolower($rm->room_type ?? 'regular');
                        $typeTag = $rType === 'vvip' ? 'VVIP' : ($rType === 'vip' ? 'VIP' : '');
                        $tileStyle = match ($st) {
                            'occupied' => 'border: 1px solid #93c5fd; background: #eff6ff;',
                            'medically_cleared' => 'border: 1px solid #fcd34d; background: #fffbeb;',
                            'maintenance' => 'border: 1px solid #cbd5e1; background: #f8fafc; opacity: 0.75;',
                            default => 'border: 1px solid #86efac; background: #f0fdf4;',
                        };
                        $dotColor = match ($st) {
                            'occupied' => '#2563eb',
                            'medically_cleared' => '#d97706',
                            'maintenance' => '#64748b',
                            default => '#16a34a',
                        };
                    @endphp
                    <div class="rc-tile" style="{{ $tileStyle }}" title="{{ $card['patient_name'] ? ($card['patient_name'] . ' — ' . $card['subtitle']) : $card['subtitle'] }}">
                        <div class="d-flex align-items-center justify-content-between gap-1">
                            <span class="fw-bold text-dark text-nowrap">
                                <span class="rc-dot me-1" style="background: {{ $dotColor }};"></span>{{ $rm->room_number }}
                            </span>
                            @if($typeTag)
                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle px-1 py-0" style="font-size: 0.6rem;">{{ $typeTag }}</span>
                            @endif
                        </div>
                        @if($card['patient_name'])
                            <div class="text-truncate fw-semibold text-dark mt-0.5" style="font-size: 0.7rem;">
                                {{ $card['patient_name'] }}
                            </div>
                            @if(! empty($showActions) && $card['surgery'])
                                <div class="d-flex align-items-center gap-1 mt-1">
                                    <a href="{{ route('surgeries.show', $card['surgery']->id) }}" class="text-primary text-decoration-none fw-bold" style="font-size: 0.65rem;">{{ __('ملف') }}</a>
                                    @if($st === 'occupied' && $canAssignRoom)
                                        <span class="text-muted" style="font-size: 0.6rem;">•</span>
                                        <form action="{{ route('surgeries.move-to-waiting-zone', $card['surgery']->id) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('إخلاء الغرفة؟') }}')">
                                            @csrf
                                            <button type="submit" class="btn btn-link p-0 text-warning text-decoration-none fw-bold" style="font-size: 0.65rem;">{{ __('إخلاء') }}</button>
                                        </form>
                                    @endif
                                </div>
                            @elseif(! empty($showActions) && $card['cleared_surgery'])
                                <a href="{{ route('cashier.surgeries.payment.form', $card['cleared_surgery']->id) }}" class="text-warning-emphasis text-decoration-none fw-bold d-block mt-0.5" style="font-size: 0.65rem;">
                                    {{ __('كاشير') }}
                                </a>
                            @endif
                        @else
                            <div class="text-success text-truncate mt-0.5" style="font-size: 0.68rem;">
                                {{ $st === 'maintenance' ? __('صيانة') : __('شاغرة') }}
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="text-center text-muted py-3 small">{{ __('لا توجد غرف مسجلة') }}</div>
    @endforelse
</div>
