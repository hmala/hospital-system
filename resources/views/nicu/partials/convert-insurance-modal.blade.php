<!-- Modal تحويل وتعديل التأمين والضمان لحالات الخدج -->
<div class="modal fade" id="convertInsuranceModal" tabindex="-1" aria-labelledby="convertInsuranceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header bg-gradient bg-primary text-white py-3 border-0">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-white bg-opacity-20 rounded-circle p-2 d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                        <i class="fas fa-shield-alt fa-lg text-white"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="convertInsuranceModalLabel">
                            {{ __('تحويل وتعديل حالة التأمين والضمان الصحي') }}
                        </h5>
                        <small class="text-white-50" id="convertModalBabyTitle">{{ __('حالة الطفل الخديج') }}</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="convertInsuranceForm" action="" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <!-- 1. نوع التأمين والتغطية -->
                    <div class="mb-4">
                        <label class="form-label fw-bold text-dark d-flex align-items-center gap-1 mb-2">
                            <i class="fas fa-hand-holding-medical text-primary"></i>
                            {{ __('اختر نوع التغطية والتأمين:') }}
                            <span class="text-danger">*</span>
                        </label>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="card h-100 p-3 border rounded-3 cursor-pointer insurance-type-card text-center" for="ins_type_hi" style="cursor: pointer; transition: all 0.2s;">
                                    <input type="radio" name="insurance_type" id="ins_type_hi" value="hi" class="form-check-input d-none" onchange="handleInsuranceTypeChange(this.value)">
                                    <div class="fw-bold text-primary mb-1">
                                        <i class="fas fa-shield-alt fa-2x mb-2 d-block"></i>
                                        {{ __('الضمان الصحي الوطني') }}
                                    </div>
                                    <small class="text-muted" style="font-size: 11px;">{{ __('هيئة الضمان الصحي - وزارة الصحة') }}</small>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="card h-100 p-3 border rounded-3 cursor-pointer insurance-type-card text-center" for="ins_type_moi" style="cursor: pointer; transition: all 0.2s;">
                                    <input type="radio" name="insurance_type" id="ins_type_moi" value="moi" class="form-check-input d-none" onchange="handleInsuranceTypeChange(this.value)">
                                    <div class="fw-bold text-info mb-1">
                                        <i class="fas fa-id-badge fa-2x mb-2 d-block"></i>
                                        {{ __('ضمان قوى الأمن (الداخلية)') }}
                                    </div>
                                    <small class="text-muted" style="font-size: 11px;">{{ __('تأمين وزارة الداخلية MOI') }}</small>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="card h-100 p-3 border rounded-3 cursor-pointer insurance-type-card text-center" for="ins_type_none" style="cursor: pointer; transition: all 0.2s;">
                                    <input type="radio" name="insurance_type" id="ins_type_none" value="none" class="form-check-input d-none" onchange="handleInsuranceTypeChange(this.value)">
                                    <div class="fw-bold text-dark mb-1">
                                        <i class="fas fa-money-bill-wave fa-2x mb-2 d-block text-success"></i>
                                        {{ __('نقدي كامل (كاش)') }}
                                    </div>
                                    <small class="text-muted" style="font-size: 11px;">{{ __('حساب خاص على نفقة الأهل 100%') }}</small>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- 2. حقول بيانات الضمان الصحي (HIA) -->
                    <div id="insuranceDetailsSection" class="p-3 bg-light rounded-3 border mb-4">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="convert_policy_category" class="form-label small fw-bold text-dark">
                                    <i class="fas fa-layer-group text-primary me-1"></i> {{ __('فئة الضمان الصحي المعتمدة:') }}
                                </label>
                                <select name="policy_category" id="convert_policy_category" class="form-select form-select-sm">
                                    @if(isset($healthInsuranceCategories) && $healthInsuranceCategories->count() > 0)
                                        @foreach($healthInsuranceCategories as $cat)
                                            <option value="{{ $cat->code }}">
                                                {{ $cat->name }} ({{ $cat->code }}) - {{ $cat->copay_percentage }}% مريض
                                            </option>
                                        @endforeach
                                    @else
                                        <option value="E">الفئة E - موظفي الدولة (25% مريض / 75% ضمان)</option>
                                        <option value="H">الفئة H - القطاع الخاص والمتقاعدين (25% مريض / 75% ضمان)</option>
                                        <option value="A">الفئة A - الرعاية الاجتماعية وذوي الشهداء (معفاة 100%)</option>
                                        <option value="B">الفئة B</option>
                                        <option value="C">الفئة C</option>
                                        <option value="D">الفئة D</option>
                                    @endif
                                </select>
                                <small class="text-muted" style="font-size: 11px;">{{ __('تحدد نسب التغطية والاستقطاع المالي وفق اللائحة الوزارية.') }}</small>
                            </div>

                            <div class="col-md-6">
                                <label for="convert_insurance_card_no" class="form-label small fw-bold text-dark">
                                    <i class="fas fa-credit-card text-success me-1"></i> {{ __('رقم بطاقة / دفتر الضمان:') }}
                                </label>
                                <input type="text" name="insurance_card_no" id="convert_insurance_card_no" class="form-control form-control-sm" placeholder="مثال: HIA-987654321">
                                <small class="text-muted" style="font-size: 11px;">{{ __('الرقم التسلسلي للبطاقة الذكية أو دفتر الضمان.') }}</small>
                            </div>

                            <div class="col-md-6">
                                <label for="convert_custom_copay_percentage" class="form-label small fw-bold text-dark">
                                    <i class="fas fa-percentage text-warning me-1"></i> {{ __('نسبة استقطاع ثابتة مخصصة (%):') }}
                                </label>
                                <input type="number" step="1" min="0" max="100" name="custom_copay_percentage" id="convert_custom_copay_percentage" class="form-control form-control-sm" placeholder="اختياري (اتركه فارغاً للاعتماد التلقائي)">
                                <small class="text-muted" style="font-size: 11px;">{{ __('إذا تُرك فارغاً يُطبّق النظام نسب العمر الحملي وفئة الضمان تلقائياً.') }}</small>
                            </div>

                            <div class="col-md-6">
                                <label for="convert_encounter_number" class="form-label small fw-bold text-dark">
                                    <i class="fas fa-hashtag text-info me-1"></i> {{ __('رقم الإحالة / المطالبة الإلكترونية (Encounter):') }}
                                </label>
                                <input type="text" name="encounter_number" id="convert_encounter_number" class="form-control form-control-sm" placeholder="اختياري (رمز الإحالة في منصة الضمان)">
                            </div>
                        </div>
                    </div>

                    <!-- 2.ب حقول بيانات ضمان قوى الأمن الداخلي (MOI) -->
                    <div id="moiDetailsSection" class="p-3 bg-info bg-opacity-10 rounded-3 border border-info-subtle mb-4 d-none">
                        <h6 class="fw-bold text-info mb-3">
                            <i class="fas fa-id-badge me-2"></i> {{ __('بيانات وتغطية ضمان قوى الأمن الداخلي (وزارة الداخلية)') }}
                        </h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-dark mb-1">
                                    {{ __('نسبة تحمل المريض لحساب الداخلية:') }} <span class="text-danger">*</span>
                                </label>
                                <div class="d-flex gap-2">
                                    <div class="form-check p-2 border rounded bg-white flex-fill">
                                        <input class="form-check-input ms-1" type="radio" name="moi_copay_percentage" id="convert_moi_copay_0" value="0" checked>
                                        <label class="form-check-label small fw-bold text-success cursor-pointer" for="convert_moi_copay_0">
                                            {{ __('تحمل 0% (تغطية 100% داخلية)') }}
                                        </label>
                                    </div>
                                    <div class="form-check p-2 border rounded bg-white flex-fill">
                                        <input class="form-check-input ms-1" type="radio" name="moi_copay_percentage" id="convert_moi_copay_15" value="15">
                                        <label class="form-check-label small fw-bold text-primary cursor-pointer" for="convert_moi_copay_15">
                                            {{ __('تحمل 15% (يسدد 15% نقداً)') }}
                                        </label>
                                    </div>
                                </div>
                                <small class="text-muted d-block mt-1" style="font-size: 11px;">{{ __('تحدد نسبة استقطاع المريض من باقة خدمة الحاضنة.') }}</small>
                            </div>

                            <div class="col-md-6">
                                <label for="convert_moi_card_no" class="form-label small fw-bold text-dark">
                                    <i class="fas fa-id-card text-info me-1"></i> {{ __('رقم هوية / بطاقة قوى الأمن:') }}
                                </label>
                                <input type="text" name="moi_insurance_card_no" id="convert_moi_card_no" class="form-control form-control-sm" placeholder="رقم هوية أو بطاقة الداخلية">
                                <small class="text-muted" style="font-size: 11px;">{{ __('الرقم التعريفي للمنتسب لدى قوى الأمن الداخلي.') }}</small>
                            </div>
                        </div>
                    </div>

                    <!-- 3. نطاق التطبيق المالي والسريري -->
                    <div class="mb-4">
                        <label class="form-label fw-bold text-dark d-flex align-items-center gap-1 mb-2">
                            <i class="fas fa-calendar-alt text-primary"></i>
                            {{ __('نطاق تطبيق التحويل المالي:') }}
                            <span class="text-danger">*</span>
                        </label>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="card h-100 p-3 border rounded-3 cursor-pointer scope-card active" for="scope_retroactive" style="cursor: pointer; border-color: #0d6efd !important; background-color: #f0f7ff;">
                                    <div class="d-flex align-items-start gap-2">
                                        <input type="radio" name="conversion_scope" id="scope_retroactive" value="retroactive" class="form-check-input mt-1" checked onchange="handleScopeChange(this.value)">
                                        <div>
                                            <strong class="d-block text-primary">
                                                <i class="fas fa-history me-1"></i> {{ __('من تاريخ وساعة الدخول (بأثر رجعي كامل)') }}
                                            </strong>
                                            <small class="text-muted d-block mt-1" style="font-size: 11px;">
                                                {{ __('يُعاد احتساب كامل الإقامة والفحوصات من اليوم الأول تحت مظلة الضمان، وتحديث حصة المريض والكاشير فورياً (المعتمد عند تأخر الأهل بإحضار البطاقة).') }}
                                            </small>
                                        </div>
                                    </div>
                                </label>
                            </div>
                            <div class="col-md-6">
                                <label class="card h-100 p-3 border rounded-3 cursor-pointer scope-card" for="scope_from_now" style="cursor: pointer;">
                                    <div class="d-flex align-items-start gap-2">
                                        <input type="radio" name="conversion_scope" id="scope_from_now" value="from_now" class="form-check-input mt-1" onchange="handleScopeChange(this.value)">
                                        <div>
                                            <strong class="d-block text-dark">
                                                <i class="fas fa-bolt me-1 text-warning"></i> {{ __('بدءاً من الآن / تاريخ التفعيل') }}
                                            </strong>
                                            <small class="text-muted d-block mt-1" style="font-size: 11px;">
                                                {{ __('تُغلق الأيام السابقة كاش 100%، ويبدأ سريان الضمان ونسب التغطية للأيام والخدمات اللاحقة فقط.') }}
                                            </small>
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- 4. ملاحظات التحويل -->
                    <div class="mb-3">
                        <label for="convert_notes" class="form-label small fw-bold text-dark">
                            <i class="fas fa-comment-medical text-muted me-1"></i> {{ __('سبب التحويل / ملاحظات التدقيق:') }}
                        </label>
                        <textarea name="notes" id="convert_notes" rows="2" class="form-control form-control-sm" placeholder="مثال: أحضر الأب بطاقة الضمان الصحي المعتمدة وتم تفعيل الشمول..."></textarea>
                    </div>

                    <!-- 5. صمام الأمان السريري والمالي: الطبيب الخارجي والخدمات الفندقية -->
                    <div class="alert alert-warning border-warning-subtle py-2 px-3 small d-flex align-items-center gap-2 mb-0" style="border-radius: 8px;">
                        <i class="fas fa-exclamation-triangle text-warning fa-lg"></i>
                        <span style="font-size: 11.5px;">
                            <strong>{{ __('قاعدة مالية ثابتة:') }}</strong>
                            {{ __('استدعاء الطبيب الزائر الخارجي والخدمات الفندقية الإضافية تُحسب دائماً نقداً (كاش 100%) على ذمة المريض ولا تدخل ضمن تغطية الضمان الصحي أو ضمان قوى الأمن الداخلي.') }}
                        </span>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2 px-4 border-0 d-flex justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i> {{ __('إلغاء') }}
                    </button>
                    <button type="submit" class="btn btn-sm btn-primary fw-bold px-4 shadow-sm" id="btnSubmitConvertInsurance">
                        <i class="fas fa-check-circle me-1"></i> {{ __('تأكيد وحفظ التحويل وتحديث الكاشير') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.insurance-type-card.active {
    border-color: #0d6efd !important;
    background-color: #f0f7ff !important;
    box-shadow: 0 2px 8px rgba(13, 110, 253, 0.15);
}
.scope-card.active {
    border-color: #0d6efd !important;
    background-color: #f0f7ff !important;
    box-shadow: 0 2px 8px rgba(13, 110, 253, 0.15);
}
</style>

<script>
function openConvertInsuranceModal(data) {
    const modalEl = document.getElementById('convertInsuranceModal');
    if (!modalEl) return;

    // تعيين رابط الفورم
    const form = document.getElementById('convertInsuranceForm');
    const baseUrl = "{{ url('nicu/reservations') }}";
    form.action = `${baseUrl}/${data.id}/convert-insurance`;

    // تعيين العنوان
    document.getElementById('convertModalBabyTitle').textContent = `حالة: ${data.baby_title || 'طفل خديج'} (حجز #${data.id})`;

    // تعيين نوع التأمين
    const currentType = data.target_type || data.insurance_type || (data.is_insured ? 'hi' : 'none');
    const radioHi = document.getElementById('ins_type_hi');
    const radioMoi = document.getElementById('ins_type_moi');
    const radioNone = document.getElementById('ins_type_none');

    if (currentType === 'moi') {
        radioMoi.checked = true;
        handleInsuranceTypeChange('moi');
    } else if (currentType === 'none') {
        radioNone.checked = true;
        handleInsuranceTypeChange('none');
    } else {
        radioHi.checked = true;
        handleInsuranceTypeChange('hi');
    }

    // تعيين الفئة ورقم البطاقة
    if (data.policy_category) {
        document.getElementById('convert_policy_category').value = data.policy_category;
    }
    document.getElementById('convert_insurance_card_no').value = data.insurance_card_no || '';
    document.getElementById('convert_encounter_number').value = data.encounter_number || '';
    document.getElementById('convert_custom_copay_percentage').value = (data.custom_copay_percentage !== null && data.custom_copay_percentage !== undefined) ? data.custom_copay_percentage : '';
    if (Number(data.moi_copay_percentage) === 15) {
        document.getElementById('convert_moi_copay_15').checked = true;
    } else {
        document.getElementById('convert_moi_copay_0').checked = true;
    }
    document.getElementById('convert_moi_card_no').value = data.moi_insurance_card_no || data.insurance_card_no || '';
    document.getElementById('convert_notes').value = '';

    // فتح المودال
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();
}

function handleInsuranceTypeChange(type) {
    document.querySelectorAll('.insurance-type-card').forEach(card => card.classList.remove('active'));
    const hiDetailsSection = document.getElementById('insuranceDetailsSection');
    const moiDetailsSection = document.getElementById('moiDetailsSection');

    if (type === 'moi') {
        document.querySelector('label[for="ins_type_moi"]').classList.add('active');
        if (hiDetailsSection) hiDetailsSection.classList.add('d-none');
        if (moiDetailsSection) moiDetailsSection.classList.remove('d-none');
    } else if (type === 'none') {
        document.querySelector('label[for="ins_type_none"]').classList.add('active');
        if (hiDetailsSection) hiDetailsSection.classList.add('d-none');
        if (moiDetailsSection) moiDetailsSection.classList.add('d-none');
    } else {
        document.querySelector('label[for="ins_type_hi"]').classList.add('active');
        if (hiDetailsSection) hiDetailsSection.classList.remove('d-none');
        if (moiDetailsSection) moiDetailsSection.classList.add('d-none');
    }
}

function handleScopeChange(val) {
    document.querySelectorAll('.scope-card').forEach(card => card.classList.remove('active'));
    if (val === 'from_now') {
        document.querySelector('label[for="scope_from_now"]').classList.add('active');
    } else {
        document.querySelector('label[for="scope_retroactive"]').classList.add('active');
    }
}
</script>
