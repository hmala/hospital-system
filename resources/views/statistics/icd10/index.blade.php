@extends('layouts.app')

@section('title', 'التصنيف الدولي للأمراض (ICD-10) — الإحصاء')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <!-- الهيدر العلوي -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 p-3 rounded-4 text-white shadow-sm" style="background: linear-gradient(135deg, #005a9c 0%, #0284c7 100%);">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-book-medical fa-lg"></i>
            <div>
                <h5 class="fw-bold mb-0 text-white">دليل التصنيف الدولي للأمراض (ICD-10)</h5>
                <small class="text-white text-opacity-75">بحث فوري بدون زر مع فلترة نطاق الكودات ونسخ مباشر</small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-white text-primary px-3 py-2 rounded-pill fw-bold" id="icd_visible_count_badge">
                {{ number_format($codes->count()) }} / {{ number_format($totalCodes) }} رمز
            </span>
            <a href="{{ route('statistics.index') }}" class="btn btn-light btn-sm fw-bold rounded-pill px-3">
                <i class="fas fa-arrow-right me-1"></i> التقارير الطبية
            </a>
        </div>
    </div>

    <!-- شريط البحث الفوري والفلترة بنطاق الكودات -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-7">
                    <label class="form-label small fw-bold mb-1">بحث فوري بالكود أو الوصف (عربي / إنجليزي)</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input type="text" id="icd_live_search" class="form-control" value="{{ $q }}" placeholder="ابدأ الكتابة للبحث الفوري: J00 أو التهاب أو Gastritis..." autocomplete="off">
                        <button type="button" id="icd_clear_btn" class="btn btn-outline-secondary {{ $q === '' && $range === '' ? 'd-none' : '' }}" title="مسح">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold mb-1">نطاق الكودات (Range)</label>
                    <select id="icd_range_select" class="form-select form-select-sm">
                        <option value="">جميع النطاقات (A00 - Z99)</option>
                        @foreach($ranges as $letter => $label)
                            <option value="{{ $letter }}" {{ $range === $letter ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- جدول الرموز -->
    <div class="card border-0 shadow-sm">
        <div class="table-responsive" style="max-height: calc(100vh - 260px); overflow-y: auto;">
            <table class="table table-hover table-bordered align-middle mb-0">
                <thead class="table-light sticky-top small">
                    <tr>
                        <th style="width: 55px;" class="text-center">#</th>
                        <th style="width: 140px;">الكود (ICD-10)</th>
                        <th>الوصف العربي</th>
                        <th>الوصف الإنجليزي</th>
                        <th style="width: 160px;">الفئة</th>
                        <th style="width: 110px;" class="text-center">نسخ كامل</th>
                    </tr>
                </thead>
                <tbody id="icd_table_body">
                    @forelse($codes->take(150) as $idx => $item)
                        @php
                            $fullCopy = trim($item->code . ' - ' . ($item->description_ar ?: $item->description) . ($item->description ? ' (' . $item->description . ')' : ''));
                        @endphp
                        <tr class="small">
                            <td class="text-center text-muted">{{ $idx + 1 }}</td>
                            <td>
                                <div class="d-flex align-items-center justify-content-between gap-1">
                                    <span class="badge bg-primary font-monospace fs-6">{{ $item->code }}</span>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 icd-copy-btn" data-copy="{{ $item->code }}" title="نسخ الكود">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <span class="fw-bold text-dark">{{ $item->description_ar ?: '—' }}</span>
                                    @if($item->description_ar)
                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 icd-copy-btn flex-shrink-0" data-copy="{{ $item->description_ar }}" title="نسخ الوصف العربي">
                                            <i class="fas fa-copy"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                            <td dir="ltr" class="text-start">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <span class="text-secondary">{{ $item->description ?: '—' }}</span>
                                    @if($item->description)
                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 icd-copy-btn flex-shrink-0" data-copy="{{ $item->description }}" title="Copy English">
                                            <i class="fas fa-copy"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if($item->category)
                                    <span class="badge bg-light text-dark border text-wrap text-end">{{ $item->category }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 icd-copy-btn" data-copy="{{ $fullCopy }}">
                                    <i class="fas fa-clipboard me-1"></i> نسخ
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">لا توجد رموز مطابقة للبحث.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const allCodes = @json($allCodes);
    const totalCodes = allCodes.length;
    const searchInput = document.getElementById('icd_live_search');
    const rangeSelect = document.getElementById('icd_range_select');
    const clearBtn = document.getElementById('icd_clear_btn');
    const tbody = document.getElementById('icd_table_body');
    const countBadge = document.getElementById('icd_visible_count_badge');

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    }

    function renderRows() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const r = (rangeSelect?.value || '').trim().toUpperCase();

        if (clearBtn) clearBtn.classList.toggle('d-none', q === '' && r === '');

        const filtered = allCodes.filter(item => {
            if (r !== '' && String(item.code || '').charAt(0).toUpperCase() !== r) return false;
            if (q !== '') {
                const hay = ((item.code || '') + ' ' + (item.description_ar || '') + ' ' + (item.description || '') + ' ' + (item.category || '')).toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        if (countBadge) {
            countBadge.textContent = `${filtered.length.toLocaleString()} / ${totalCodes.toLocaleString()} رمز`;
        }

        const slice = filtered.slice(0, 150);
        if (!slice.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">لا توجد رموز مطابقة للبحث.</td></tr>';
            return;
        }

        let html = '';
        slice.forEach((item, idx) => {
            const code = escapeHtml(item.code);
            const ar = escapeHtml(item.description_ar || '');
            const en = escapeHtml(item.description || '');
            const cat = escapeHtml(item.category || '');
            const full = escapeHtml(`${item.code} - ${item.description_ar || item.description || ''}${item.description ? ' (' + item.description + ')' : ''}`);

            html += `<tr class="small">
                <td class="text-center text-muted">${idx + 1}</td>
                <td>
                    <div class="d-flex align-items-center justify-content-between gap-1">
                        <span class="badge bg-primary font-monospace fs-6">${code}</span>
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 icd-copy-btn" data-copy="${code}" title="نسخ الكود"><i class="fas fa-copy"></i></button>
                    </div>
                </td>
                <td>
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <span class="fw-bold text-dark">${ar || '—'}</span>
                        ${ar ? `<button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 icd-copy-btn flex-shrink-0" data-copy="${ar}" title="نسخ الوصف العربي"><i class="fas fa-copy"></i></button>` : ''}
                    </div>
                </td>
                <td dir="ltr" class="text-start">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <span class="text-secondary">${en || '—'}</span>
                        ${en ? `<button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 icd-copy-btn flex-shrink-0" data-copy="${en}" title="Copy English"><i class="fas fa-copy"></i></button>` : ''}
                    </div>
                </td>
                <td>${cat ? `<span class="badge bg-light text-dark border text-wrap text-end">${cat}</span>` : '<span class="text-muted">—</span>'}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 icd-copy-btn" data-copy="${full}"><i class="fas fa-clipboard me-1"></i> نسخ</button>
                </td>
            </tr>`;
        });
        tbody.innerHTML = html;
    }

    if (searchInput) searchInput.addEventListener('input', renderRows);
    if (rangeSelect) rangeSelect.addEventListener('change', renderRows);
    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            if (searchInput) searchInput.value = '';
            if (rangeSelect) rangeSelect.value = '';
            renderRows();
            if (searchInput) searchInput.focus();
        });
    }

    function fallbackCopy(text, onDone) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        onDone();
    }

    function copyText(text, btn) {
        function markDone() {
            const orig = btn.innerHTML;
            btn.classList.remove('btn-outline-secondary', 'btn-outline-primary');
            btn.classList.add('btn-success', 'text-white');
            btn.innerHTML = '<i class="fas fa-check"></i>';
            setTimeout(() => {
                btn.classList.remove('btn-success', 'text-white');
                btn.classList.add(orig.includes('fa-clipboard') ? 'btn-outline-primary' : 'btn-outline-secondary');
                btn.innerHTML = orig;
            }, 900);
        }

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(markDone).catch(() => fallbackCopy(text, markDone));
        } else {
            fallbackCopy(text, markDone);
        }
    }

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.icd-copy-btn');
        if (!btn) return;
        const val = btn.getAttribute('data-copy') || '';
        if (val) copyText(val, btn);
    });
});
</script>
@endpush
@endsection
