@php
    $currentYear = now()->format('Y');
    $currentMonthKey = now()->format('Y-m');
    $expandedYear = $selectedDate ? substr($selectedDate, 0, 4) : ($selectedMonth ? substr($selectedMonth, 0, 4) : ($selectedYear ?: $currentYear));
    $expandedMonth = $selectedDate ? substr($selectedDate, 0, 7) : ($selectedMonth ?: $currentMonthKey);
@endphp

<div class="sg-tree-card">
    <div class="sg-tree-header">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-sitemap text-primary"></i>
            <span class="fw-bold text-dark">{{ __('شجرة التواريخ والحجوزات') }}</span>
        </div>
        <button type="button" class="btn btn-xs btn-light border rounded-pill px-2 py-0 d-lg-none" data-bs-toggle="collapse" data-bs-target="#sgTreeCollapseBody" aria-expanded="true">
            <i class="fas fa-chevron-down"></i>
        </button>
    </div>

    <div class="collapse show d-lg-block" id="sgTreeCollapseBody">
        {{-- عقدة ثابتة: العمليات النشطة والنزلاء حالياً --}}
        <button type="button"
                class="sg-tree-pinned-btn {{ $selectionMode === 'active_now' ? 'active' : '' }}"
                data-tree-action="active_now"
                onclick="selectTreeNode({ scope: 'active_now' }, this)">
            <span class="d-flex align-items-center gap-2">
                <i class="fas fa-heartbeat text-success"></i>
                <span>{{ __('النشطة والنزلاء حالياً') }}</span>
            </span>
            <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle" id="treeActiveNowBadge">
                {{ $activeNowCount }}
            </span>
        </button>

        {{-- عقدة كل العمليات --}}
        <button type="button"
                class="sg-tree-pinned-btn mt-1 {{ $selectionMode === 'all' ? 'active' : '' }}"
                data-tree-action="all"
                onclick="selectTreeNode({ scope: 'all' }, this)">
            <span class="d-flex align-items-center gap-2">
                <i class="fas fa-layer-group text-primary"></i>
                <span>{{ __('جميع السجلات') }}</span>
            </span>
            <span class="badge rounded-pill bg-light text-secondary border">
                {{ $stats->total ?? 0 }}
            </span>
        </button>

        <hr class="my-2 border-light-subtle">

        {{-- شجرة السنوات > الأشهر > الأيام --}}
        <div class="sg-tree-scroll" id="sgDateTreeContainer">
            @forelse($dateTree as $year => $yearData)
                @php
                    $isYearOpen = ((string) $year === (string) $expandedYear) || $loop->first && ! isset($dateTree[$expandedYear]);
                    $isYearSelected = ($selectionMode === 'year' && (string) $selectedYear === (string) $year);
                @endphp
                <div class="sg-tree-year-group mb-1">
                    <div class="sg-tree-row sg-tree-year {{ $isYearSelected ? 'active' : '' }}">
                        <button type="button"
                                class="sg-tree-toggle"
                                onclick="toggleTreeBranch('year-branch-{{ $year }}', this)"
                                aria-expanded="{{ $isYearOpen ? 'true' : 'false' }}"
                                title="{{ __('فتح / طي السنة') }}">
                            <i class="fas {{ $isYearOpen ? 'fa-chevron-down' : 'fa-chevron-left' }}"></i>
                        </button>
                        <button type="button"
                                class="sg-tree-label-btn"
                                data-tree-year="{{ $year }}"
                                onclick="selectTreeNode({ year: '{{ $year }}' }, this)">
                            <span class="d-flex align-items-center gap-1.5">
                                <i class="far fa-calendar text-primary"></i>
                                <span class="fw-bold">{{ $year }}</span>
                            </span>
                            <span class="sg-tree-count">{{ $yearData['count'] }}</span>
                        </button>
                    </div>

                    <div class="sg-tree-children {{ $isYearOpen ? '' : 'd-none' }}" id="year-branch-{{ $year }}">
                        @foreach($yearData['months'] as $monthKey => $monthData)
                            @php
                                $isMonthOpen = ($monthKey === $expandedMonth) || ($isYearOpen && $loop->first && ! isset($yearData['months'][$expandedMonth]));
                                $isMonthSelected = ($selectionMode === 'month' && $selectedMonth === $monthKey);
                            @endphp
                            <div class="sg-tree-month-group">
                                <div class="sg-tree-row sg-tree-month {{ $isMonthSelected ? 'active' : '' }}">
                                    <button type="button"
                                            class="sg-tree-toggle"
                                            onclick="toggleTreeBranch('month-branch-{{ $monthKey }}', this)"
                                            aria-expanded="{{ $isMonthOpen ? 'true' : 'false' }}"
                                            title="{{ __('فتح / طي الشهر') }}">
                                        <i class="fas {{ $isMonthOpen ? 'fa-chevron-down' : 'fa-chevron-left' }}"></i>
                                    </button>
                                    <button type="button"
                                            class="sg-tree-label-btn"
                                            data-tree-month="{{ $monthKey }}"
                                            onclick="selectTreeNode({ month: '{{ $monthKey }}' }, this)">
                                        <span class="d-flex align-items-center gap-1.5">
                                            <i class="far fa-folder-open text-warning"></i>
                                            <span class="fw-semibold">{{ $monthData['name'] }}</span>
                                        </span>
                                        <span class="sg-tree-count">{{ $monthData['count'] }}</span>
                                    </button>
                                </div>

                                <div class="sg-tree-children {{ $isMonthOpen ? '' : 'd-none' }}" id="month-branch-{{ $monthKey }}">
                                    @foreach($monthData['days'] as $dayItem)
                                        @php
                                            $isDaySelected = ($selectionMode === 'date' && $selectedDate === $dayItem['date']);
                                            $isToday = $dayItem['date'] === now()->format('Y-m-d');
                                        @endphp
                                        <div class="sg-tree-row sg-tree-day {{ $isDaySelected ? 'active' : '' }}">
                                            <button type="button"
                                                    class="sg-tree-label-btn w-100"
                                                    data-tree-date="{{ $dayItem['date'] }}"
                                                    onclick="selectTreeNode({ date: '{{ $dayItem['date'] }}' }, this)">
                                                <span class="d-flex align-items-center gap-1.5">
                                                    <i class="far fa-calendar-check {{ $isToday ? 'text-success' : 'text-secondary' }}"></i>
                                                    <span>
                                                        {{ __('يوم') }} {{ $dayItem['day_num'] }}
                                                        @if($isToday)
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-1 py-0 ms-1" style="font-size: 0.64rem;">{{ __('اليوم') }}</span>
                                                        @endif
                                                    </span>
                                                </span>
                                                <span class="sg-tree-count">{{ $dayItem['count'] }}</span>
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="text-center text-muted small py-3">
                    <i class="far fa-calendar-times mb-1 d-block fs-5"></i>
                    {{ __('لا توجد حجوزات مؤرخة') }}
                </div>
            @endforelse
        </div>
    </div>
</div>
