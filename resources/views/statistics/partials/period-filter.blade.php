<div class="row g-2 align-items-end">
    <div class="col-md-2">
        <label class="form-label small fw-bold mb-1">نوع الفترة</label>
        <select name="period_type" id="stats_period_type" class="form-select form-select-sm">
            <option value="range" {{ ($range['period_type'] ?? 'range') === 'range' ? 'selected' : '' }}>من - إلى</option>
            <option value="monthly" {{ ($range['period_type'] ?? '') === 'monthly' ? 'selected' : '' }}>شهري</option>
            <option value="yearly" {{ ($range['period_type'] ?? '') === 'yearly' ? 'selected' : '' }}>سنوي</option>
        </select>
    </div>
    <div class="col-md-2 stats-period-range">
        <label class="form-label small fw-bold mb-1">من تاريخ</label>
        <input type="date" name="from" class="form-control form-control-sm" value="{{ $range['from']->toDateString() }}">
    </div>
    <div class="col-md-2 stats-period-range">
        <label class="form-label small fw-bold mb-1">إلى تاريخ</label>
        <input type="date" name="to" class="form-control form-control-sm" value="{{ $range['to']->toDateString() }}">
    </div>
    <div class="col-md-2 stats-period-monthly d-none">
        <label class="form-label small fw-bold mb-1">الشهر</label>
        <input type="month" name="month" class="form-control form-control-sm" value="{{ $range['month'] ?? now()->format('Y-m') }}">
    </div>
    <div class="col-md-2 stats-period-yearly d-none">
        <label class="form-label small fw-bold mb-1">السنة</label>
        <input type="number" name="year" min="2000" max="2100" class="form-control form-control-sm" value="{{ $range['year'] ?? now()->year }}">
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const sel = document.getElementById('stats_period_type');
    if (!sel) return;
    function syncPeriodFields() {
        const val = sel.value;
        document.querySelectorAll('.stats-period-range').forEach(el => el.classList.toggle('d-none', val !== 'range'));
        document.querySelectorAll('.stats-period-monthly').forEach(el => el.classList.toggle('d-none', val !== 'monthly'));
        document.querySelectorAll('.stats-period-yearly').forEach(el => el.classList.toggle('d-none', val !== 'yearly'));
    }
    sel.addEventListener('change', syncPeriodFields);
    syncPeriodFields();
});
</script>
