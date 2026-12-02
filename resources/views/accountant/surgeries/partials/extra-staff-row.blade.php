@php
    $roleLabels = [
        'surgeon' => 'جراح إضافي',
        'anesthesiologist' => 'طبيب تخدير إضافي',
        'surgical_assistant' => 'مساعد جراح إضافي',
        'anesthesia_assistant' => 'مساعد تخدير إضافي',
        'theater_attendant' => 'معين صالة / قابلة إضافية',
    ];
    $role = $row['role'] ?? 'surgeon';
    $roleLabel = $roleLabels[$role] ?? 'كادر طبي إضافي';
@endphp
<tr class="dynamic-extra-staff-row bg-primary bg-opacity-10">
    <td class="fw-bold text-primary">+</td>
    <td class="text-start ps-3">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-1">{{ $roleLabel }}</span>
        <input type="hidden" name="extra_staff[{{ $idx }}][role]" value="{{ $role }}">
        <input type="text" name="extra_staff[{{ $idx }}][note]" class="form-control form-control-sm"
               value="{{ $row['note'] ?? '' }}" placeholder="صفة / ملاحظة (اختياري)..." {{ $isLocked ? 'readonly' : '' }}>
    </td>
    <td class="text-start ps-2 position-relative">
        <input type="hidden" name="extra_staff[{{ $idx }}][doctor_id]" class="extra-staff-doc-id" value="{{ $row['doctor_id'] ?? '' }}">
        <input type="hidden" name="extra_staff[{{ $idx }}][assistant_id]" class="extra-staff-asst-id" value="{{ $row['assistant_id'] ?? '' }}">
        <input type="text" name="extra_staff[{{ $idx }}][name]" class="form-control form-control-sm fw-bold extra-staff-search-input"
               data-role="{{ $role }}" value="{{ $row['name'] ?? '' }}"
               placeholder="ابحث بالاسم..." autocomplete="off" {{ $isLocked ? 'readonly' : '' }}>
        <div class="list-group position-absolute w-100 shadow border mt-1 d-none extra-staff-dropdown" style="z-index: 1060; max-height: 200px; overflow-y: auto;"></div>
    </td>
    <td><span class="badge bg-secondary font-monospace">232141</span></td>
    <td>{{ $orCostCenterText }}</td>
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
        <input type="number" step="any" min="0" name="extra_staff[{{ $idx }}][amount]"
               class="form-control form-control-sm text-center fw-bold text-primary sheet-input extra-staff-amount"
               value="{{ $row['amount'] ?? 0 }}" oninput="recalcSheet()" {{ $isLocked ? 'readonly' : '' }}>
    </td>
</tr>
