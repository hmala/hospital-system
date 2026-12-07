<div class="position-relative">
    <label class="form-label small fw-bold mb-1">بحث عن المريض (الاسم / الرقم الطبي / الهاتف)</label>
    <div class="input-group input-group-sm">
        <span class="input-group-text"><i class="fas fa-user-injured"></i></span>
        <input type="text"
               id="stats_patient_search_input"
               class="form-control"
               placeholder="اكتب اسم المريض أو الرقم الطبي..."
               value="{{ $selectedPatient ? (($selectedPatient->user?->name ?? '') . ' (' . $selectedPatient->medical_number . ')') : '' }}"
               autocomplete="off">
        <button type="button" class="btn btn-outline-secondary {{ $patientId ? '' : 'd-none' }}" id="stats_patient_clear_btn" title="مسح">
            <i class="fas fa-times"></i>
        </button>
    </div>
    <input type="hidden" name="patient_id" id="stats_patient_id_hidden" value="{{ $patientId }}">
    <div id="stats_patient_dropdown" class="list-group position-absolute w-100 shadow d-none" style="z-index: 1050; max-height: 240px; overflow-y: auto;"></div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('stats_patient_search_input');
    const hidden = document.getElementById('stats_patient_id_hidden');
    const dropdown = document.getElementById('stats_patient_dropdown');
    const clearBtn = document.getElementById('stats_patient_clear_btn');
    if (!input || !hidden || !dropdown) return;

    let timer = null;
    input.addEventListener('input', function() {
        const q = input.value.trim();
        if (q.length < 1) {
            hidden.value = '';
            dropdown.classList.add('d-none');
            if (clearBtn) clearBtn.classList.add('d-none');
            return;
        }
        clearTimeout(timer);
        timer = setTimeout(function() {
            fetch(`{{ route('statistics.patients.search') }}?q=${encodeURIComponent(q)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.json())
            .then(items => {
                dropdown.innerHTML = '';
                if (!items.length) {
                    dropdown.innerHTML = '<div class="list-group-item text-muted small">لا توجد نتائج</div>';
                } else {
                    items.forEach(p => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'list-group-item list-group-item-action text-end small';
                        btn.textContent = `${p.name} — ${p.medical_number}`;
                        btn.addEventListener('click', function() {
                            hidden.value = p.id;
                            input.value = `${p.name} (${p.medical_number})`;
                            dropdown.classList.add('d-none');
                            if (clearBtn) clearBtn.classList.remove('d-none');
                        });
                        dropdown.appendChild(btn);
                    });
                }
                dropdown.classList.remove('d-none');
            });
        }, 220);
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            input.value = '';
            hidden.value = '';
            clearBtn.classList.add('d-none');
            dropdown.classList.add('d-none');
        });
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('#stats_patient_search_input') && !e.target.closest('#stats_patient_dropdown')) {
            dropdown.classList.add('d-none');
        }
    });
});
</script>
