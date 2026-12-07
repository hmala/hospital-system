@extends('accounting.layout')

@section('title', 'إنشاء سند محاسبي جديد (T-Account)')

@section('accounting_content')
<div class="bg-white rounded-4 shadow-sm border border-slate-200 p-3 p-md-4">
    <!-- Header with Type Switcher -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h5 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                @if($type === 'receipt')
                    <span class="badge bg-success fs-6"><i class="fas fa-hand-holding-usd me-1"></i> سند قبض (Receipt Voucher)</span>
                @elseif($type === 'payment')
                    <span class="badge bg-danger fs-6"><i class="fas fa-money-bill-wave me-1"></i> سند صرف (Payment Voucher)</span>
                @else
                    <span class="badge bg-primary fs-6"><i class="fas fa-file-invoice me-1"></i> قيد يومية عام وتسويات (Journal Voucher)</span>
                @endif
                <span class="badge bg-light text-primary border border-primary border-opacity-25 fs-6">
                    <i class="fas fa-columns me-1"></i> T-Account + Omni-Search
                </span>
            </h5>
            <p class="text-muted small mb-0">تسجيل السندات بأسلوب T-Account المتوازن مع البحث الشامل الفوري (رقم الحساب + اسم الطبيب والكادر)</p>
        </div>

        <!-- Switcher Pills -->
        <div class="btn-group rounded-pill p-1 bg-light border shadow-sm">
            <a href="{{ route('accounting.vouchers.create', 'receipt') }}" class="btn btn-sm rounded-pill px-3 {{ $type === 'receipt' ? 'btn-success fw-bold' : 'btn-light text-muted' }}">
                سند قبض (RV)
            </a>
            <a href="{{ route('accounting.vouchers.create', 'payment') }}" class="btn btn-sm rounded-pill px-3 {{ $type === 'payment' ? 'btn-danger fw-bold' : 'btn-light text-muted' }}">
                سند صرف (PV)
            </a>
            <a href="{{ route('accounting.vouchers.create', 'journal') }}" class="btn btn-sm rounded-pill px-3 {{ $type === 'journal' ? 'btn-primary fw-bold' : 'btn-light text-muted' }}">
                قيد يومية (JV)
            </a>
        </div>
    </div>

    <!-- The Form -->
    <form action="{{ route('accounting.vouchers.store') }}" method="POST" enctype="multipart/form-data" id="voucherForm">
        @csrf
        <input type="hidden" name="voucher_type" value="{{ $type }}">

        <!-- Top Metadata Row -->
        <div class="row g-3 mb-4 bg-light p-3 rounded-4 border">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-dark">تاريخ السند المحاسبي: <span class="text-danger">*</span></label>
                <input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" class="form-control" required>
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-semibold text-dark">العملة وسعر الصرف:</label>
                <div class="input-group">
                    <select name="currency_id" id="currencySelect" class="form-select">
                        @foreach($currencies as $curr)
                            <option value="{{ $curr->id }}" data-rate="{{ $curr->exchange_rate }}" {{ $curr->is_default ? 'selected' : '' }}>
                                {{ $curr->code }} - {{ $curr->name }}
                            </option>
                        @endforeach
                    </select>
                    <input type="number" step="0.0001" name="exchange_rate" id="exchangeRateInput" value="1.0000" class="form-control font-monospace text-center" style="max-width: 100px;" title="سعر الصرف مقابل الدينار">
                </div>
            </div>

            <div class="col-md-6">
                <label class="form-label small fw-semibold text-dark">الأرشفة الضوئية (مرفق الوصل / الفاتورة الورقية):</label>
                <input type="file" name="attachment" class="form-control" accept="application/pdf,image/*">
            </div>

            <div class="col-12">
                <label class="form-label small fw-semibold text-dark">البيان العام للسند: <span class="text-danger">*</span></label>
                <input type="text" name="description" id="voucherDescription" value="{{ old('description') }}" class="form-control" placeholder="اكتب بياناً واضحاً ومفصلاً لسبب إجراء هذا السند..." required>
            </div>
        </div>

        <!-- Real-Time Tafqeet Box -->
        <div class="alert alert-info border border-info border-opacity-25 rounded-4 p-3 mb-4 d-flex align-items-center gap-3">
            <div class="bg-info bg-opacity-20 text-info p-2 rounded-circle fs-4">
                <i class="fas fa-spell-check"></i>
            </div>
            <div>
                <span class="text-muted small d-block">التفقيط الآلي المعتمد بالدينار العراقي:</span>
                <span class="fw-bold text-dark fs-6" id="tafqeetDisplay">فقط صفر دينار عراقي لا غير</span>
            </div>
        </div>

        <!-- T-ACCOUNT BALANCED TWO COLUMNS (مدين / دائن) -->
        <div class="row g-4 mb-4">
            <!-- DEBIT SIDE (الطرف المدين - من حـ/) -->
            <div class="col-lg-6">
                <div class="card h-100 border-primary border-opacity-25 shadow-sm rounded-4">
                    <div class="card-header bg-primary bg-opacity-10 py-3 border-bottom border-primary border-opacity-25 d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-primary fs-6 d-flex align-items-center gap-2">
                            <i class="fas fa-arrow-down text-primary"></i>
                            الطرف المدين (Debit) - من حـ/
                        </span>
                        <span class="badge bg-primary font-monospace fs-6" id="debitSideTotalBadge">0.00 د.ع</span>
                    </div>
                    <div class="card-body p-3">
                        <p class="text-muted small mb-3">ابحث في الحقل أدناه برقم الحساب أو باسم الطبيب / الكادر (Omni-Search):</p>
                        
                        <!-- Debit Entry Row 1 -->
                        <div class="p-3 bg-light rounded-3 border mb-3 entry-side-card" data-side="debit">
                            <input type="hidden" name="lines[0][debit]" class="side-amount-input" value="0.00">
                            <input type="hidden" name="lines[0][credit]" value="0.00">
                            <input type="hidden" name="lines[0][account_id]" class="side-account-id" value="{{ $type === 'receipt' ? ($cashAccounts->first()?->id ?? '') : '' }}" required>
                            <input type="hidden" name="lines[0][doctor_id]" class="side-doctor-id" value="">

                            <!-- Omni-Search Autocomplete Input -->
                            <div class="mb-2 position-relative">
                                <label class="form-label small fw-bold text-dark d-flex justify-content-between">
                                    <span>الحساب أو المستفيد: <span class="text-danger">*</span></span>
                                    <span class="text-primary small omni-balance-indicator"></span>
                                </label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                    <input type="text" class="form-control omni-search-input" 
                                           placeholder="اكتب كود الحساب أو اسم الطبيب/المساعد..."
                                           value="{{ $type === 'receipt' ? ($cashAccounts->first()?->code.' - '.$cashAccounts->first()?->name) : '' }}"
                                           autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary omni-clear-btn" title="مسح"><i class="fas fa-times"></i></button>
                                    <button type="button" class="btn btn-outline-secondary omni-toggle-btn" title="فتح القائمة"><i class="fas fa-chevron-down"></i></button>
                                </div>
                                <div class="omni-dropdown-results shadow border rounded-3 bg-white position-absolute w-100 mt-1 d-none" style="z-index: 1050; max-height: 250px; overflow-y: auto;"></div>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-md-6">
                                    <label class="form-label small text-muted mb-1">المبلغ المدين (د.ع): <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="0" class="form-control form-control-sm font-monospace fw-bold text-primary amount-visual-input" placeholder="0.00" value="0.00" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small text-muted mb-1">مركز التكلفة (القسم):</label>
                                    <select name="lines[0][cost_center_id]" class="form-select form-select-sm">
                                        <option value="">-- بدون مركز --</option>
                                        @foreach($costCenters as $cc)
                                            <option value="{{ $cc->id }}">{{ $cc->code }} - {{ $cc->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="form-label small text-muted mb-1">بيان الطرف:</label>
                                <input type="text" name="lines[0][description]" class="form-control form-control-sm side-desc-input" placeholder="بيان تفصيلي لهذا الطرف...">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- CREDIT SIDE (الطرف الدائن - إلى حـ/) -->
            <div class="col-lg-6">
                <div class="card h-100 border-danger border-opacity-25 shadow-sm rounded-4">
                    <div class="card-header bg-danger bg-opacity-10 py-3 border-bottom border-danger border-opacity-25 d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-danger fs-6 d-flex align-items-center gap-2">
                            <i class="fas fa-arrow-up text-danger"></i>
                            الطرف الدائن (Credit) - إلى حـ/
                        </span>
                        <span class="badge bg-danger font-monospace fs-6" id="creditSideTotalBadge">0.00 د.ع</span>
                    </div>
                    <div class="card-body p-3">
                        <p class="text-muted small mb-3">اختر صندوق الصرف/البنك أو ابحث بالحساب الدائن (Omni-Search):</p>
                        
                        <!-- Credit Entry Row 1 -->
                        <div class="p-3 bg-light rounded-3 border mb-3 entry-side-card" data-side="credit">
                            <input type="hidden" name="lines[1][debit]" value="0.00">
                            <input type="hidden" name="lines[1][credit]" class="side-amount-input" value="0.00">
                            <input type="hidden" name="lines[1][account_id]" class="side-account-id" value="{{ $type === 'payment' ? ($cashAccounts->first()?->id ?? '') : '' }}" required>
                            <input type="hidden" name="lines[1][doctor_id]" class="side-doctor-id" value="">

                            <!-- Omni-Search Autocomplete Input -->
                            <div class="mb-2 position-relative">
                                <label class="form-label small fw-bold text-dark d-flex justify-content-between">
                                    <span>الحساب أو الصندوق الصارف: <span class="text-danger">*</span></span>
                                    <span class="text-danger small omni-balance-indicator"></span>
                                </label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                    <input type="text" class="form-control omni-search-input" 
                                           placeholder="اكتب كود الحساب أو اختر صندوق النقدية..."
                                           value="{{ $type === 'payment' ? ($cashAccounts->first()?->code.' - '.$cashAccounts->first()?->name) : '' }}"
                                           autocomplete="off">
                                    <button type="button" class="btn btn-outline-secondary omni-clear-btn" title="مسح"><i class="fas fa-times"></i></button>
                                    <button type="button" class="btn btn-outline-secondary omni-toggle-btn" title="فتح القائمة"><i class="fas fa-chevron-down"></i></button>
                                </div>
                                <div class="omni-dropdown-results shadow border rounded-3 bg-white position-absolute w-100 mt-1 d-none" style="z-index: 1050; max-height: 250px; overflow-y: auto;"></div>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-md-6">
                                    <label class="form-label small text-muted mb-1">المبلغ الدائن (د.ع): <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="0" class="form-control form-control-sm font-monospace fw-bold text-danger amount-visual-input" placeholder="0.00" value="0.00" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small text-muted mb-1">مركز التكلفة (القسم):</label>
                                    <select name="lines[1][cost_center_id]" class="form-select form-select-sm">
                                        <option value="">-- بدون مركز --</option>
                                        @foreach($costCenters as $cc)
                                            <option value="{{ $cc->id }}">{{ $cc->code }} - {{ $cc->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="form-label small text-muted mb-1">بيان الطرف:</label>
                                <input type="text" name="lines[1][description]" class="form-control form-control-sm side-desc-input" placeholder="بيان تفصيلي لهذا الطرف...">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- T-Account Balance Strip -->
        <div class="card bg-light border-0 rounded-4 p-3 mb-4 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <span class="fw-bold text-dark">ميزان المطابقة اللحظي:</span>
                    <span class="small text-muted">إجمالي المدين: <strong class="text-primary font-monospace" id="totalDebitText">0.00 د.ع</strong></span>
                    <span class="small text-muted">إجمالي الدائن: <strong class="text-danger font-monospace" id="totalCreditText">0.00 د.ع</strong></span>
                </div>
                <div>
                    <span class="badge bg-danger fs-6 px-3 py-2 rounded-pill shadow-sm" id="balanceStatusBadge">
                        <i class="fas fa-exclamation-triangle me-1"></i> غير متوازن (فرق: 0.00)
                    </span>
                </div>
            </div>
        </div>

        <!-- Submit & Actions -->
        <div class="d-flex justify-content-between align-items-center pt-3 border-top">
            <a href="{{ route('accounting.vouchers.index') }}" class="btn btn-light rounded-3 px-3">
                <i class="fas fa-times me-1"></i> إلغاء ورجوع
            </a>
            <button type="submit" class="btn btn-primary rounded-3 px-5 py-2 fw-bold shadow" id="btnSubmitVoucher" disabled>
                <i class="fas fa-check-circle me-1"></i> حفظ وترحيل القيد للأستاذ العام
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
    // Omni-Search Master Data passed from Controller
    const omniDataset = @json($omniSearchData ?? [], JSON_UNESCAPED_UNICODE);

    function getOppositeSelectedKey(card) {
        const thisSide = card.dataset.side;
        const oppositeSide = thisSide === 'debit' ? 'credit' : 'debit';
        const oppositeCard = document.querySelector(`.entry-side-card[data-side="${oppositeSide}"]`);
        if (!oppositeCard) return null;
        const oppAccId = (oppositeCard.querySelector('.side-account-id')?.value || '').trim();
        if (!oppAccId) return null;
        const oppDocId = (oppositeCard.querySelector('.side-doctor-id')?.value || '').trim();
        return `${oppAccId}:${oppDocId}`;
    }

    function escapeOmniHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function setupOmniSearch() {
        document.querySelectorAll('.entry-side-card').forEach(card => {
            const searchInput = card.querySelector('.omni-search-input');
            const dropdown = card.querySelector('.omni-dropdown-results');
            const accountIdInput = card.querySelector('.side-account-id');
            const doctorIdInput = card.querySelector('.side-doctor-id');
            const balanceIndicator = card.querySelector('.omni-balance-indicator');
            const descInput = card.querySelector('.side-desc-input');
            const voucherDesc = document.getElementById('voucherDescription');
            const clearBtn = card.querySelector('.omni-clear-btn');
            const toggleBtn = card.querySelector('.omni-toggle-btn');

            if (!searchInput || !dropdown) return;

            function renderMatches(query, showAllWhenEmpty = false) {
                if (!showAllWhenEmpty && query.length < 1) {
                    dropdown.classList.add('d-none');
                    dropdown.innerHTML = '';
                    return;
                }

                const matches = (query.length === 0 && showAllWhenEmpty
                    ? omniDataset
                    : omniDataset.filter(item => {
                        return item.search_text.toLowerCase().includes(query) ||
                               item.name.toLowerCase().includes(query) ||
                               item.code.includes(query);
                    })
                ).slice(0, 20);

                if (matches.length === 0) {
                    dropdown.innerHTML = '<div class="p-2 text-muted small text-center">لا توجد نتائج مطابقة</div>';
                    dropdown.classList.remove('d-none');
                    return;
                }

                const oppKey = getOppositeSelectedKey(card);

                let html = '<div class="list-group list-group-flush small">';
                matches.forEach(m => {
                    let badgeClass = 'bg-secondary';
                    let badgeIcon = 'fa-file-invoice';
                    let typeLabel = 'شجرة';

                    if (m.type === 'doctor') {
                        badgeClass = 'bg-primary';
                        badgeIcon = 'fa-user-md';
                        typeLabel = 'طبيب';
                    } else if (m.type === 'assistant') {
                        badgeClass = 'bg-info text-dark';
                        badgeIcon = 'fa-hands-helping';
                        typeLabel = 'مساعد';
                    } else if (m.type === 'company') {
                        badgeClass = 'bg-success';
                        badgeIcon = 'fa-building';
                        typeLabel = 'شركة';
                    } else if (m.type === 'supplier') {
                        badgeClass = 'bg-warning text-dark';
                        badgeIcon = 'fa-truck';
                        typeLabel = 'مورد';
                    }

                    const itemKey = `${m.account_id}:${m.doctor_id || ''}`;
                    const isOppositeSelected = oppKey !== null && oppKey === itemKey;
                    const formattedBal = new Intl.NumberFormat('en-US').format(m.balance) + ' د.ع';

                    html += `
                        <a href="javascript:void(0)" class="list-group-item list-group-item-action p-2 omni-item ${isOppositeSelected ? 'disabled bg-light opacity-50' : ''}"
                           data-disabled="${isOppositeSelected ? '1' : '0'}"
                           data-account-id="${m.account_id}"
                           data-doctor-id="${m.doctor_id || ''}"
                           data-code="${escapeOmniHtml(m.code)}"
                           data-name="${escapeOmniHtml(m.name)}"
                           data-balance="${m.balance}">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge ${badgeClass} me-1"><i class="fas ${badgeIcon} me-1"></i>${typeLabel}</span>
                                    <strong class="text-dark">${escapeOmniHtml(m.name)}</strong>
                                    <span class="text-muted font-monospace ms-1">[${escapeOmniHtml(m.code)}]</span>
                                    ${isOppositeSelected ? '<span class="badge bg-danger ms-1">مختار في الطرف المقابل</span>' : ''}
                                    <div class="text-muted" style="font-size: 11px;">${escapeOmniHtml(m.subtitle)}</div>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold font-monospace text-primary">${formattedBal}</div>
                                </div>
                            </div>
                        </a>
                    `;
                });
                html += '</div>';

                dropdown.innerHTML = html;
                dropdown.classList.remove('d-none');

                dropdown.querySelectorAll('.omni-item').forEach(itemBtn => {
                    itemBtn.addEventListener('click', function () {
                        if (this.dataset.disabled === '1') {
                            return;
                        }

                        const accId = this.dataset.accountId;
                        const docId = this.dataset.doctorId;
                        const name = this.dataset.name;
                        const code = this.dataset.code;
                        const bal = parseFloat(this.dataset.balance || 0);

                        accountIdInput.value = accId;
                        doctorIdInput.value = docId;
                        searchInput.value = `${code} - ${name}`;
                        dropdown.classList.add('d-none');

                        if (balanceIndicator) {
                            balanceIndicator.innerHTML = `رصيد الحساب: <strong>${new Intl.NumberFormat('en-US').format(bal)} د.ع</strong>`;
                        }

                        if (!descInput.value) {
                            descInput.value = `حساب (${name})`;
                        }

                        if (voucherDesc && !voucherDesc.value) {
                            voucherDesc.value = `سند محاسبي لصالح (${name})`;
                        }

                        recalculateTAccount();
                    });
                });
            }

            searchInput.addEventListener('input', function () {
                const query = this.value.trim().toLowerCase();
                if (query === '') {
                    accountIdInput.value = '';
                    doctorIdInput.value = '';
                    if (balanceIndicator) balanceIndicator.innerHTML = '';
                    recalculateTAccount();
                }
                renderMatches(query, false);
            });

            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    searchInput.value = '';
                    accountIdInput.value = '';
                    doctorIdInput.value = '';
                    if (balanceIndicator) balanceIndicator.innerHTML = '';
                    dropdown.classList.add('d-none');
                    recalculateTAccount();
                    searchInput.focus();
                });
            }

            if (toggleBtn) {
                toggleBtn.addEventListener('click', function () {
                    if (!dropdown.classList.contains('d-none')) {
                        dropdown.classList.add('d-none');
                    } else {
                        renderMatches(searchInput.value.trim().toLowerCase(), true);
                        searchInput.focus();
                    }
                });
            }

            // Close dropdown when clicking outside
            document.addEventListener('click', function (e) {
                if (!card.contains(e.target)) {
                    dropdown.classList.add('d-none');
                }
            });
        });
    }

    // T-Account Balancing Logic
    function recalculateTAccount() {
        let totalDebit = 0.0;
        let totalCredit = 0.0;

        document.querySelectorAll('.entry-side-card').forEach(card => {
            const side = card.dataset.side;
            const visualInput = card.querySelector('.amount-visual-input');
            const hiddenAmount = card.querySelector('.side-amount-input');

            const val = parseFloat(visualInput.value) || 0;
            hiddenAmount.value = val.toFixed(2);

            if (side === 'debit') {
                totalDebit += val;
            } else {
                totalCredit += val;
            }
        });

        const debitCard = document.querySelector('.entry-side-card[data-side="debit"]');
        const creditCard = document.querySelector('.entry-side-card[data-side="credit"]');
        const debitAccId = (debitCard?.querySelector('.side-account-id')?.value || '').trim();
        const debitDocId = (debitCard?.querySelector('.side-doctor-id')?.value || '').trim();
        const creditAccId = (creditCard?.querySelector('.side-account-id')?.value || '').trim();
        const creditDocId = (creditCard?.querySelector('.side-doctor-id')?.value || '').trim();

        const hasBothAccounts = debitAccId !== '' && creditAccId !== '';
        const isSameAccountSelected = hasBothAccounts && (`${debitAccId}:${debitDocId}` === `${creditAccId}:${creditDocId}`);

        const debitBadge = document.getElementById('debitSideTotalBadge');
        const creditBadge = document.getElementById('creditSideTotalBadge');
        const totalDebitText = document.getElementById('totalDebitText');
        const totalCreditText = document.getElementById('totalCreditText');
        const balanceBadge = document.getElementById('balanceStatusBadge');
        const submitBtn = document.getElementById('btnSubmitVoucher');

        const formattedDebit = new Intl.NumberFormat('en-US', {minimumFractionDigits: 2}).format(totalDebit) + ' د.ع';
        const formattedCredit = new Intl.NumberFormat('en-US', {minimumFractionDigits: 2}).format(totalCredit) + ' د.ع';

        debitBadge.innerText = formattedDebit;
        creditBadge.innerText = formattedCredit;
        totalDebitText.innerText = formattedDebit;
        totalCreditText.innerText = formattedCredit;

        const diff = Math.abs(totalDebit - totalCredit);

        if (isSameAccountSelected) {
            balanceBadge.className = 'badge bg-danger fs-6 px-3 py-2 rounded-pill shadow-sm';
            balanceBadge.innerHTML = '<i class="fas fa-ban me-1"></i> لا يمكن اختيار نفس الحساب في الطرفين';
            submitBtn.setAttribute('disabled', 'disabled');
        } else if (!hasBothAccounts) {
            balanceBadge.className = 'badge bg-warning text-dark fs-6 px-3 py-2 rounded-pill shadow-sm';
            balanceBadge.innerHTML = '<i class="fas fa-exclamation-circle me-1"></i> يرجى اختيار الحساب في الطرفين';
            submitBtn.setAttribute('disabled', 'disabled');
        } else if (totalDebit > 0 && diff < 0.005) {
            balanceBadge.className = 'badge bg-success fs-6 px-3 py-2 rounded-pill shadow-sm';
            balanceBadge.innerHTML = '<i class="fas fa-check-circle me-1"></i> متوازن 100% وجاهز للترحيل';
            submitBtn.removeAttribute('disabled');
        } else {
            balanceBadge.className = 'badge bg-danger fs-6 px-3 py-2 rounded-pill shadow-sm';
            balanceBadge.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i> غير متوازن (فرق: ${new Intl.NumberFormat('en-US', {minimumFractionDigits: 2}).format(diff)})`;
            submitBtn.setAttribute('disabled', 'disabled');
        }

        if (totalDebit > 0) {
            fetchTafqeet(totalDebit);
        } else {
            document.getElementById('tafqeetDisplay').textContent = 'فقط صفر دينار عراقي لا غير';
        }
    }

    // Quick Sync between sides: when typing debit, suggest or mirror on credit
    document.querySelectorAll('.amount-visual-input').forEach(input => {
        input.addEventListener('input', recalculateTAccount);
        
        // Auto-fill opposite side if 0
        input.addEventListener('change', function () {
            const thisCard = this.closest('.entry-side-card');
            const thisSide = thisCard.dataset.side;
            const oppositeSide = thisSide === 'debit' ? 'credit' : 'debit';
            const oppositeCard = document.querySelector(`.entry-side-card[data-side="${oppositeSide}"]`);

            if (oppositeCard) {
                const oppositeInput = oppositeCard.querySelector('.amount-visual-input');
                if (parseFloat(oppositeInput.value || 0) === 0) {
                    oppositeInput.value = this.value;
                    recalculateTAccount();
                }
            }
        });
    });

    function fetchTafqeet(amount) {
        fetch(`{{ route('accounting.vouchers.tafqeet') }}?amount=${amount}`)
            .then(res => res.json())
            .then(data => {
                if (data.words) {
                    document.getElementById('tafqeetDisplay').textContent = data.words;
                }
            })
            .catch(() => {});
    }

    document.addEventListener('DOMContentLoaded', function () {
        setupOmniSearch();
        recalculateTAccount();
    });
</script>
@endpush
@endsection
