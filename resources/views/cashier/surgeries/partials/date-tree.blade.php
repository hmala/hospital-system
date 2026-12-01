@php
    $currentYear = now()->format('Y');
    $currentMonthKey = now()->format('Y-m');
    $todayDate = now()->format('Y-m-d');
    $expandedYear = $selectedDate ? substr($selectedDate, 0, 4) : ($selectedMonth ? substr($selectedMonth, 0, 4) : ($selectedYear ?: $currentYear));
    $expandedMonth = $selectedDate ? substr($selectedDate, 0, 7) : ($selectedMonth ?: $currentMonthKey);
    $preserveQuery = request()->except(['date', 'month', 'year', 'scope', 'page', 'from_date', 'to_date']);
@endphp

<style>
    .csg-tree-card {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 14px;
        position: sticky;
        top: 14px;
    }
    .csg-tree-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 10px;
        font-size: 0.9rem;
    }
    .csg-tree-pinned-btn {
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
        text-decoration: none;
        transition: all 0.15s ease;
    }
    .csg-tree-pinned-btn:hover {
        background: #f1f5f9;
        border-color: #cbd5e1;
        color: #0f172a;
    }
    .csg-tree-pinned-btn.active {
        background: #e0f2fe;
        border-color: #38bdf8;
        color: #0369a1;
        box-shadow: 0 2px 6px rgba(2, 132, 199, 0.12);
    }
    .csg-tree-scroll {
        max-height: 540px;
        overflow-y: auto;
        padding-left: 2px;
    }
    .csg-tree-row {
        display: flex;
        align-items: center;
        gap: 4px;
        border-radius: 8px;
        padding: 2px 4px;
        transition: background 0.15s ease;
    }
    .csg-tree-row:hover {
        background: #e2e8f0;
    }
    .csg-tree-row.active {
        background: #0284c7;
        color: #ffffff;
    }
    .csg-tree-row.active .csg-tree-label-link,
    .csg-tree-row.active .csg-tree-toggle,
    .csg-tree-row.active i {
        color: #ffffff !important;
    }
    .csg-tree-row.active .csg-tree-count {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
        border-color: transparent;
    }
    .csg-tree-toggle {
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
    .csg-tree-label-link {
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 5px 6px;
        font-size: 0.82rem;
        color: #1e293b;
        text-decoration: none;
        text-align: right;
    }
    .csg-tree-children {
        padding-right: 16px;
        border-right: 1px dashed #cbd5e1;
        margin-right: 10px;
        margin-top: 2px;
        margin-bottom: 4px;
    }
    .csg-tree-count {
        font-size: 0.7rem;
        font-weight: 800;
        background: #ffffff;
        color: #475569;
        border: 1px solid #cbd5e1;
        border-radius: 20px;
        padding: 1px 7px;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, monospace;
    }
</style>

<div class="csg-tree-card shadow-xs">
    <div class="csg-tree-header">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-sitemap text-primary"></i>
            <span class="fw-bold text-dark">{{ $treeTitle ?? __('شجرة التواريخ') }}</span>
        </div>
        <button type="button" class="btn btn-xs btn-light border rounded-pill px-2 py-0 d-lg-none" data-bs-toggle="collapse" data-bs-target="#csgTreeCollapseBody" aria-expanded="true">
            <i class="fas fa-chevron-down"></i>
        </button>
    </div>

    <div class="collapse show d-lg-block" id="csgTreeCollapseBody">
        {{-- زر اليوم --}}
        <a href="{{ route($treeRouteName, array_merge($preserveQuery, ['date' => $todayDate])) }}"
           class="csg-tree-pinned-btn {{ $selectionMode === 'date' && $selectedDate === $todayDate ? 'active' : '' }}">
            <span class="d-flex align-items-center gap-2">
                <i class="fas fa-calendar-day text-success"></i>
                <span>{{ __('اليوم') }} ({{ $todayDate }})</span>
            </span>
        </a>

        {{-- زر جميع السجلات --}}
        <a href="{{ route($treeRouteName, array_merge($preserveQuery, ['scope' => 'all'])) }}"
           class="csg-tree-pinned-btn mt-1 {{ $selectionMode === 'all' ? 'active' : '' }}">
            <span class="d-flex align-items-center gap-2">
                <i class="fas fa-layer-group text-primary"></i>
                <span>{{ $allLabel ?? __('جميع السجلات') }}</span>
            </span>
            <span class="badge rounded-pill bg-light text-secondary border">
                {{ $allCount ?? 0 }}
            </span>
        </a>

        <hr class="my-2 border-light-subtle">

        {{-- شجرة السنوات > الأشهر > الأيام --}}
        <div class="csg-tree-scroll">
            @forelse($dateTree as $year => $yearData)
                @php
                    $isYearOpen = ((string) $year === (string) $expandedYear) || ($loop->first && ! isset($dateTree[$expandedYear]));
                    $isYearSelected = ($selectionMode === 'year' && (string) $selectedYear === (string) $year);
                @endphp
                <div class="mb-1">
                    <div class="csg-tree-row {{ $isYearSelected ? 'active' : '' }}">
                        <button type="button"
                                class="csg-tree-toggle"
                                onclick="toggleCashierTreeBranch('csg-year-{{ $year }}', this)"
                                aria-expanded="{{ $isYearOpen ? 'true' : 'false' }}"
                                title="{{ __('فتح / طي السنة') }}">
                            <i class="fas {{ $isYearOpen ? 'fa-chevron-down' : 'fa-chevron-left' }}"></i>
                        </button>
                        <a href="{{ route($treeRouteName, array_merge($preserveQuery, ['year' => $year])) }}"
                           class="csg-tree-label-link">
                            <span class="d-flex align-items-center gap-1.5">
                                <i class="far fa-calendar text-primary"></i>
                                <span class="fw-bold">{{ $year }}</span>
                            </span>
                            <span class="csg-tree-count">{{ $yearData['count'] }}</span>
                        </a>
                    </div>

                    <div class="csg-tree-children {{ $isYearOpen ? '' : 'd-none' }}" id="csg-year-{{ $year }}">
                        @foreach($yearData['months'] as $monthKey => $monthData)
                            @php
                                $isMonthOpen = ($monthKey === $expandedMonth) || ($isYearOpen && $loop->first && ! isset($yearData['months'][$expandedMonth]));
                                $isMonthSelected = ($selectionMode === 'month' && $selectedMonth === $monthKey);
                            @endphp
                            <div>
                                <div class="csg-tree-row {{ $isMonthSelected ? 'active' : '' }}">
                                    <button type="button"
                                            class="csg-tree-toggle"
                                            onclick="toggleCashierTreeBranch('csg-month-{{ $monthKey }}', this)"
                                            aria-expanded="{{ $isMonthOpen ? 'true' : 'false' }}"
                                            title="{{ __('فتح / طي الشهر') }}">
                                        <i class="fas {{ $isMonthOpen ? 'fa-chevron-down' : 'fa-chevron-left' }}"></i>
                                    </button>
                                    <a href="{{ route($treeRouteName, array_merge($preserveQuery, ['month' => $monthKey])) }}"
                                       class="csg-tree-label-link">
                                        <span class="d-flex align-items-center gap-1.5">
                                            <i class="far fa-folder-open text-warning"></i>
                                            <span class="fw-semibold">{{ $monthData['name'] }}</span>
                                        </span>
                                        <span class="csg-tree-count">{{ $monthData['count'] }}</span>
                                    </a>
                                </div>

                                <div class="csg-tree-children {{ $isMonthOpen ? '' : 'd-none' }}" id="csg-month-{{ $monthKey }}">
                                    @foreach($monthData['days'] as $dayItem)
                                        @php
                                            $isDaySelected = ($selectionMode === 'date' && $selectedDate === $dayItem['date']);
                                            $isToday = $dayItem['date'] === $todayDate;
                                        @endphp
                                        <div class="csg-tree-row {{ $isDaySelected ? 'active' : '' }}">
                                            <a href="{{ route($treeRouteName, array_merge($preserveQuery, ['date' => $dayItem['date']])) }}"
                                               class="csg-tree-label-link w-100">
                                                <span class="d-flex align-items-center gap-1.5">
                                                    <i class="far fa-calendar-check {{ $isToday ? 'text-success' : 'text-secondary' }}"></i>
                                                    <span>
                                                        {{ __('يوم') }} {{ $dayItem['day_num'] }}
                                                        @if($isToday)
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-1 py-0 ms-1" style="font-size: 0.64rem;">{{ __('اليوم') }}</span>
                                                        @endif
                                                    </span>
                                                </span>
                                                <span class="csg-tree-count">{{ $dayItem['count'] }}</span>
                                            </a>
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
                    {{ __('لا توجد قيود مؤرخة') }}
                </div>
            @endforelse
        </div>
    </div>
</div>

<script>
    function toggleCashierTreeBranch(branchId, btn) {
        const el = document.getElementById(branchId);
        if (!el) return;
        const isHidden = el.classList.contains('d-none');
        el.classList.toggle('d-none', !isHidden);
        const icon = btn?.querySelector('i');
        if (icon) {
            icon.className = isHidden ? 'fas fa-chevron-down' : 'fas fa-chevron-left';
        }
    }
</script>
