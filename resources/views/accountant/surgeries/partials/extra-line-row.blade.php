@php
    $catMeta = [
        'devices' => ['code' => '4312112', 'cc' => '113 (قسم النواظير)', 'title' => 'جهاز / تقنية إضافية'],
        'lab' => ['code' => '4312121', 'cc' => '21 (المختبر الطبي)', 'title' => 'تحليل مختبري إضافي'],
        'radiology' => ['code' => '4312131', 'cc' => '22 (الأشعة والسونار)', 'title' => 'فحص أشعة / سونار إضافي'],
        'consumables' => ['code' => '3263', 'cc' => $orCostCenterText, 'title' => 'مواد مستهلكة إضافية'],
        'other_fees' => ['code' => '431218', 'cc' => $orCostCenterText, 'title' => 'متفرقات / خدمة إضافية'],
        'room' => ['code' => '4312141', 'cc' => '12 (الردهات)', 'title' => 'أجور إقامة إضافية'],
        'or_fee' => ['code' => '4312111', 'cc' => $orCostCenterText, 'title' => 'حصة صالة إضافية'],
        'hospital_share' => ['code' => '431218', 'cc' => $orCostCenterText, 'title' => 'تسوية مستشفى إضافية'],
    ];
    $cat = $row['category'] ?? 'other_fees';
    $meta = $catMeta[$cat] ?? $catMeta['other_fees'];
@endphp
<tr class="dynamic-extra-line-row bg-light">
    <td class="fw-bold text-secondary">+</td>
    <td class="text-start ps-3 position-relative">
        <span class="badge bg-secondary-subtle text-dark border mb-1">{{ $meta['title'] }}</span>
        <input type="hidden" name="extra_line_items[{{ $idx }}][category]" value="{{ $cat }}">
        <input type="hidden" name="extra_line_items[{{ $idx }}][device_id]" class="extra-line-device-id" value="{{ $row['device_id'] ?? '' }}">
        <input type="text" name="extra_line_items[{{ $idx }}][label]"
               class="form-control form-control-sm {{ $cat === 'devices' ? 'extra-device-search-input' : '' }}"
               value="{{ $row['label'] ?? '' }}"
               placeholder="{{ $cat === 'devices' ? 'ابحث باسم الجهاز أو اكتب البيان...' : 'اكتب البيان / التفصيل...' }}"
               autocomplete="off" {{ $isLocked ? 'readonly' : '' }}>
        @if($cat === 'devices')
            <div class="list-group position-absolute w-100 shadow border mt-1 d-none extra-device-dropdown" style="z-index: 1060; max-height: 200px; overflow-y: auto;"></div>
        @endif
    </td>
    <td class="text-start ps-2 text-muted fs-7">{{ $meta['title'] }}</td>
    <td><span class="badge bg-secondary font-monospace">{{ $meta['code'] }}</span></td>
    <td>{{ $meta['cc'] }}</td>
    <td>
        @if(!$isLocked)
            <button type="button" class="btn btn-xs btn-outline-danger py-0 px-2" onclick="removeDynamicSubRow(this)">
                <i class="fas fa-trash-alt me-1"></i> حذف
            </button>
        @else
            <span class="badge bg-secondary">مقفل</span>
        @endif
    </td>
    <td>
        <input type="number" step="any" min="0" name="extra_line_items[{{ $idx }}][amount]"
               class="form-control form-control-sm text-center fw-bold sheet-input extra-line-amount"
               value="{{ $row['amount'] ?? 0 }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
    </td>
</tr>
