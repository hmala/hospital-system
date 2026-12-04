@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                <span class="badge bg-primary bg-opacity-10 text-primary p-2 rounded-3">
                    <i class="fas fa-file-medical-alt"></i>
                </span>
                <span>{{ __('قوالب التشخيص والتقارير الجراحية') }}</span>
                <span class="badge bg-light text-secondary border rounded-pill" style="font-size: 0.78rem;">{{ $templates->count() }}</span>
            </h4>
            <p class="text-muted small mb-0">{{ __('إدارة القوالب الجاهزة التي يختارها الجراح لإدراجها وتعديلها داخل التشخيص الطبي للعملية.') }}</p>
        </div>
        <button type="button" class="btn btn-primary rounded-pill px-3 fw-bold shadow-sm" onclick="openCreateTemplateModal()">
            <i class="fas fa-plus me-1"></i> {{ __('إضافة قالب جديد') }}
        </button>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm" role="alert">
            <i class="fas fa-check-circle me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger rounded-3 shadow-sm">
            <ul class="mb-0 small">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- شريط البحث والتصفية --}}
    <div class="card border-0 rounded-4 shadow-sm mb-3">
        <div class="card-body p-2.5">
            <form action="{{ route('operative-report-templates.index') }}" method="GET" class="row g-2 align-items-center">
                <div class="col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                        <input type="text" name="search" value="{{ $search }}" class="form-control border-start-0" placeholder="{{ __('ابحث بالعنوان أو التصنيف أو النص...') }}">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="category" class="form-select form-select-sm">
                        <option value="">{{ __('كل التصنيفات') }}</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}" {{ $category === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select form-select-sm">
                        <option value="all" {{ $status === 'all' ? 'selected' : '' }}>{{ __('كل الحالات') }}</option>
                        <option value="active" {{ $status === 'active' ? 'selected' : '' }}>{{ __('النشطة فقط') }}</option>
                        <option value="inactive" {{ $status === 'inactive' ? 'selected' : '' }}>{{ __('المتوقفة فقط') }}</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-bold">{{ __('بحث') }}</button>
                    @if($search !== '' || $category !== '' || $status !== 'all')
                        <a href="{{ route('operative-report-templates.index') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">{{ __('إعادة ضبط') }}</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- جدول القوالب --}}
    <div class="card border-0 rounded-4 shadow-sm overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.88rem;">
                <thead class="table-light">
                    <tr>
                        <th class="px-3 py-2.5" style="width: 50px;">#</th>
                        <th class="py-2.5">{{ __('التصنيف (نوع العملية)') }}</th>
                        <th class="py-2.5">{{ __('العنوان الإنجليزي (English Title)') }}</th>
                        <th class="py-2.5">{{ __('العنوان العربي (Arabic Title)') }}</th>
                        <th class="py-2.5">{{ __('عملية محددة (اختياري)') }}</th>
                        <th class="py-2.5">{{ __('مقتطف النص') }}</th>
                        <th class="py-2.5 text-center">{{ __('الحالة') }}</th>
                        <th class="py-2.5 text-end pe-3" style="width: 170px;">{{ __('إجراءات') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($templates as $tpl)
                        <tr>
                            <td class="px-3 text-muted fw-semibold">{{ $loop->iteration }}</td>
                            <td>
                                @if($tpl->category)
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill">{{ $tpl->category }}</span>
                                @else
                                    <span class="text-muted small">{{ __('عام') }}</span>
                                @endif
                            </td>
                            <td class="fw-bold text-dark" dir="ltr" style="text-align: right;">{{ $tpl->title_en }}</td>
                            <td class="text-dark">{{ $tpl->title_ar ?: '—' }}</td>
                            <td>
                                @if($tpl->surgicalOperation)
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill">{{ $tpl->surgicalOperation->name }}</span>
                                @else
                                    <span class="text-muted small">{{ __('عام / غير محدد') }}</span>
                                @endif
                            </td>
                            <td class="text-muted small" style="max-width: 320px;">
                                <div class="text-truncate" dir="auto" title="{{ $tpl->body }}">{{ $tpl->body }}</div>
                            </td>
                            <td class="text-center">
                                <form action="{{ route('operative-report-templates.toggle', $tpl) }}" method="POST" class="d-inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="badge border-0 rounded-pill px-2.5 py-1 {{ $tpl->is_active ? 'bg-success text-white' : 'bg-secondary text-white' }}" style="cursor: pointer;">
                                        {{ $tpl->is_active ? __('نشط') : __('متوقف') }}
                                    </button>
                                </form>
                            </td>
                            <td class="text-end pe-3">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary rounded-2 px-2 py-1"
                                            data-id="{{ $tpl->id }}"
                                            data-title-en="{{ $tpl->title_en }}"
                                            data-title-ar="{{ $tpl->title_ar ?? '' }}"
                                            data-category="{{ $tpl->category ?? '' }}"
                                            data-body="{{ $tpl->body }}"
                                            data-op-id="{{ $tpl->surgical_operation_id ?? '' }}"
                                            data-op-name="{{ $tpl->surgicalOperation?->name ?? '' }}"
                                            data-active="{{ $tpl->is_active ? '1' : '0' }}"
                                            onclick="openEditTemplateModal(this)"
                                            title="{{ __('تعديل') }}">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form action="{{ route('operative-report-templates.destroy', $tpl) }}" method="POST" class="d-inline" onsubmit="return confirm(@js(__('هل أنت متأكد من حذف هذا القالب؟')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-2 px-2 py-1" title="{{ __('حذف') }}">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">{{ __('لا توجد قوالب مسجلة حالياً.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- مودال إضافة / تعديل قالب --}}
<div class="modal fade" id="operativeTemplateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <form id="operativeTemplateForm" method="POST" action="{{ route('operative-report-templates.store') }}">
                @csrf
                <input type="hidden" name="_method" id="tplFormMethod" value="POST">
                <div class="modal-header bg-light border-bottom py-2.5 px-3">
                    <h6 class="modal-title fw-bold text-dark mb-0" id="tplModalTitle">{{ __('إضافة قالب تشخيص جراحي') }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="row g-2.5">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">{{ __('العنوان الإنجليزي (English Title)') }} <span class="text-danger">*</span></label>
                            <input type="text" name="title_en" id="tplTitleEn" class="form-control form-control-sm" dir="ltr" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark mb-1">{{ __('العنوان العربي (Arabic Title)') }}</label>
                            <input type="text" name="title_ar" id="tplTitleAr" class="form-control form-control-sm">
                        </div>

                        <div class="col-md-5">
                            <label class="form-label small fw-bold text-dark mb-1">{{ __('التصنيف من دليل أنواع العمليات') }}</label>
                            <div class="position-relative" id="tplCatDropdownWrapper">
                                <input type="hidden" name="category" id="tplCategory" value="">
                                <div class="input-group input-group-sm">
                                    <input type="text" id="tplCatSearch" class="form-control form-control-sm" autocomplete="off" placeholder="{{ __('اختر أو ابحث عن التصنيف...') }}">
                                    <button type="button" class="btn btn-outline-secondary d-none" id="tplCatClearBtn"><i class="fas fa-times"></i></button>
                                    <button type="button" class="btn btn-outline-secondary" id="tplCatToggleBtn"><i class="fas fa-chevron-down"></i></button>
                                </div>
                                <div id="tplCatMenu" class="list-group position-absolute w-100 shadow mt-1" style="z-index: 1085; max-height: 200px; overflow-y: auto; display: none; font-size: 0.82rem;"></div>
                            </div>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label small fw-bold text-dark mb-1">{{ __('العملية التابعة للتصنيف (اختياري)') }}</label>
                            <div class="position-relative" id="tplOpDropdownWrapper">
                                <input type="hidden" name="surgical_operation_id" id="tplOpId" value="">
                                <div class="input-group input-group-sm">
                                    <input type="text" id="tplOpSearch" class="form-control form-control-sm" autocomplete="off" placeholder="{{ __('ابحث ضمن عمليات التصنيف...') }}">
                                    <button type="button" class="btn btn-outline-secondary d-none" id="tplOpClearBtn"><i class="fas fa-times"></i></button>
                                    <button type="button" class="btn btn-outline-secondary" id="tplOpToggleBtn"><i class="fas fa-chevron-down"></i></button>
                                </div>
                                <div id="tplOpMenu" class="list-group position-absolute w-100 shadow mt-1" style="z-index: 1080; max-height: 200px; overflow-y: auto; display: none; font-size: 0.82rem;"></div>
                            </div>
                        </div>

                        <div class="col-md-2 d-flex align-items-end">
                            <div class="form-check form-switch mb-1">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="tplIsActive" checked>
                                <label class="form-check-label small fw-bold text-dark" for="tplIsActive">{{ __('نشط') }}</label>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold text-dark mb-1">{{ __('نص القالب الجاهز (Operative / Diagnosis Text)') }} <span class="text-danger">*</span></label>
                            <textarea name="body" id="tplBody" rows="9" class="form-control form-control-sm font-monospace" dir="auto" style="unicode-bidi: plaintext;" required></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-top py-2 px-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                    <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold">{{ __('حفظ القالب') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const tplCategoriesCatalog = @json($categories->values());
    const tplOperationsCatalog = @json($surgicalOperations->map(fn ($op) => ['id' => $op->id, 'name' => $op->name, 'category' => $op->category])->values());

    function openCreateTemplateModal() {
        const form = document.getElementById('operativeTemplateForm');
        form.action = @json(route('operative-report-templates.store'));
        document.getElementById('tplFormMethod').value = 'POST';
        document.getElementById('tplModalTitle').textContent = @json(__('إضافة قالب تشخيص جراحي'));
        document.getElementById('tplTitleEn').value = '';
        document.getElementById('tplTitleAr').value = '';
        document.getElementById('tplCategory').value = '';
        document.getElementById('tplCatSearch').value = '';
        document.getElementById('tplCatClearBtn').classList.add('d-none');
        document.getElementById('tplBody').value = '';
        document.getElementById('tplOpId').value = '';
        document.getElementById('tplOpSearch').value = '';
        document.getElementById('tplOpClearBtn').classList.add('d-none');
        document.getElementById('tplIsActive').checked = true;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('operativeTemplateModal')).show();
    }

    function openEditTemplateModal(btn) {
        const id = btn.dataset.id;
        const form = document.getElementById('operativeTemplateForm');
        form.action = @json(url('/operative-report-templates')) + '/' + id;
        document.getElementById('tplFormMethod').value = 'PUT';
        document.getElementById('tplModalTitle').textContent = @json(__('تعديل قالب التشخيص الجراحي'));
        document.getElementById('tplTitleEn').value = btn.dataset.titleEn || '';
        document.getElementById('tplTitleAr').value = btn.dataset.titleAr || '';
        const cat = btn.dataset.category || '';
        document.getElementById('tplCategory').value = cat;
        document.getElementById('tplCatSearch').value = cat;
        document.getElementById('tplCatClearBtn').classList.toggle('d-none', !cat);
        document.getElementById('tplBody').value = btn.dataset.body || '';
        document.getElementById('tplOpId').value = btn.dataset.opId || '';
        document.getElementById('tplOpSearch').value = btn.dataset.opName || '';
        document.getElementById('tplOpClearBtn').classList.toggle('d-none', !btn.dataset.opId);
        document.getElementById('tplIsActive').checked = btn.dataset.active === '1';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('operativeTemplateModal')).show();
    }

    (function setupTplCascadingAutocompletes() {
        const catSearch = document.getElementById('tplCatSearch');
        const catHidden = document.getElementById('tplCategory');
        const catMenu = document.getElementById('tplCatMenu');
        const catClear = document.getElementById('tplCatClearBtn');
        const catToggle = document.getElementById('tplCatToggleBtn');
        const catWrapper = document.getElementById('tplCatDropdownWrapper');

        const opSearch = document.getElementById('tplOpSearch');
        const opHidden = document.getElementById('tplOpId');
        const opMenu = document.getElementById('tplOpMenu');
        const opClear = document.getElementById('tplOpClearBtn');
        const opToggle = document.getElementById('tplOpToggleBtn');
        const opWrapper = document.getElementById('tplOpDropdownWrapper');

        if (!catSearch || !opSearch) return;

        function clearSelectedOperationIfMismatched(selectedCat) {
            if (!opHidden.value) return;
            const currentOp = tplOperationsCatalog.find(o => String(o.id) === String(opHidden.value));
            if (selectedCat && currentOp && currentOp.category !== selectedCat) {
                opHidden.value = '';
                opSearch.value = '';
                opClear.classList.add('d-none');
            }
        }

        function renderCategories(filterText) {
            const q = (filterText || '').trim().toLowerCase();
            const items = tplCategoriesCatalog.filter(c => !q || c.toLowerCase().includes(q));
            catMenu.innerHTML = '';
            if (!items.length) {
                const empty = document.createElement('div');
                empty.className = 'p-2 text-center text-muted small';
                empty.textContent = @json(__('لا توجد تصنيفات مطابقة'));
                catMenu.appendChild(empty);
            } else {
                items.forEach(catName => {
                    const count = tplOperationsCatalog.filter(o => o.category === catName).length;
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'list-group-item list-group-item-action py-1.5 px-2.5 d-flex justify-content-between align-items-center';
                    const span = document.createElement('span');
                    span.textContent = catName;
                    b.appendChild(span);
                    const badge = document.createElement('span');
                    badge.className = 'badge bg-light text-secondary border ms-2';
                    badge.textContent = count + ' ' + @json(__('عملية'));
                    b.appendChild(badge);
                    b.addEventListener('click', () => {
                        catHidden.value = catName;
                        catSearch.value = catName;
                        catClear.classList.remove('d-none');
                        catMenu.style.display = 'none';
                        clearSelectedOperationIfMismatched(catName);
                    });
                    catMenu.appendChild(b);
                });
            }
            catMenu.style.display = 'block';
        }

        function renderOperations(filterText) {
            const q = (filterText || '').trim().toLowerCase();
            const activeCat = (catHidden.value || '').trim();
            const pool = activeCat
                ? tplOperationsCatalog.filter(o => o.category === activeCat)
                : tplOperationsCatalog;
            const items = pool.filter(o => !q || (o.name || '').toLowerCase().includes(q) || (o.category || '').toLowerCase().includes(q)).slice(0, 60);
            opMenu.innerHTML = '';
            if (!items.length) {
                const empty = document.createElement('div');
                empty.className = 'p-2 text-center text-muted small';
                empty.textContent = @json(__('لا توجد عمليات مطابقة'));
                opMenu.appendChild(empty);
            } else {
                items.forEach(item => {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'list-group-item list-group-item-action py-1.5 px-2.5 d-flex justify-content-between align-items-center';
                    const nameSpan = document.createElement('span');
                    nameSpan.textContent = item.name;
                    b.appendChild(nameSpan);
                    if (item.category) {
                        const catBadge = document.createElement('span');
                        catBadge.className = 'badge bg-light text-secondary border ms-2';
                        catBadge.textContent = item.category;
                        b.appendChild(catBadge);
                    }
                    b.addEventListener('click', () => {
                        opHidden.value = item.id;
                        opSearch.value = item.name;
                        opClear.classList.remove('d-none');
                        opMenu.style.display = 'none';
                        if (!catHidden.value && item.category) {
                            catHidden.value = item.category;
                            catSearch.value = item.category;
                            catClear.classList.remove('d-none');
                        }
                    });
                    opMenu.appendChild(b);
                });
            }
            opMenu.style.display = 'block';
        }

        catSearch.addEventListener('focus', () => renderCategories(catSearch.value));
        catSearch.addEventListener('input', () => { catHidden.value = catSearch.value.trim(); renderCategories(catSearch.value); });
        catToggle?.addEventListener('click', () => {
            if (catMenu.style.display === 'block') { catMenu.style.display = 'none'; } else { renderCategories(''); catSearch.focus(); }
        });
        catClear?.addEventListener('click', () => {
            catHidden.value = ''; catSearch.value = ''; catClear.classList.add('d-none'); catMenu.style.display = 'none';
        });

        opSearch.addEventListener('focus', () => renderOperations(opSearch.value));
        opSearch.addEventListener('input', () => { opHidden.value = ''; renderOperations(opSearch.value); });
        opToggle?.addEventListener('click', () => {
            if (opMenu.style.display === 'block') { opMenu.style.display = 'none'; } else { renderOperations(''); opSearch.focus(); }
        });
        opClear?.addEventListener('click', () => {
            opHidden.value = ''; opSearch.value = ''; opClear.classList.add('d-none'); opMenu.style.display = 'none';
        });

        document.addEventListener('click', (e) => {
            if (catWrapper && !catWrapper.contains(e.target)) catMenu.style.display = 'none';
            if (opWrapper && !opWrapper.contains(e.target)) opMenu.style.display = 'none';
        });
    })();
</script>
@endsection
