<!-- مودال الساعة الدائرية لاختيار وقت الولادة (Circular Clock Picker) -->
<div class="modal fade" id="circularClockModal" tabindex="-1" aria-labelledby="circularClockModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 580px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <!-- رأس المودال وشاشة العرض الرقمي للوقت -->
            <div class="modal-header bg-primary text-white border-0 py-3 px-4">
                <div class="d-flex align-items-center justify-content-between w-100">
                    <div class="d-flex align-items-center gap-2">
                        <span class="p-2 bg-white bg-opacity-25 rounded-circle fs-6">
                            <i class="far fa-clock"></i>
                        </span>
                        <div>
                            <h5 class="modal-title fw-bold mb-0 fs-6" id="circularClockModalLabel">{{ __('اختيار وقت الولادة') }}</h5>
                            <small class="text-white-50">{{ __('اختر الساعة والدقيقة والفترة (صباحاً / مساءً)') }}</small>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>

            <div class="modal-body p-4 bg-light">
                <!-- شاشة العرض الرقمية التفاعلية (Digital Header) -->
                <div class="d-flex align-items-center justify-content-center gap-2 mb-4 bg-white p-3 rounded-3 shadow-xs border">
                    <div class="d-flex align-items-center gap-1 font-monospace">
                        <!-- زر الساعة -->
                        <button type="button" 
                                id="clockDisplayHourBtn" 
                                class="btn btn-lg fw-bolder px-3 py-1 fs-2 rounded-3 border-2 border-primary bg-primary text-white shadow-xs clock-display-unit" 
                                onclick="setClockPickerMode('hours')">
                            12
                        </button>
                        <span class="fs-2 fw-bolder text-muted">:</span>
                        <!-- زر الدقيقة -->
                        <button type="button" 
                                id="clockDisplayMinuteBtn" 
                                class="btn btn-lg fw-bolder px-3 py-1 fs-2 rounded-3 border border-secondary bg-light text-dark clock-display-unit" 
                                onclick="setClockPickerMode('minutes')">
                            00
                        </button>
                    </div>

                    <div class="ms-3 d-flex flex-column gap-1">
                        <span id="clockPeriodBadge" class="badge bg-warning text-dark fs-6 px-3 py-1-5 fw-bold rounded-pill">
                            <i class="fas fa-sun me-1"></i> AM صباحاً
                        </span>
                    </div>
                </div>

                <!-- تخطيط الصفحة: الساعة الدائرية على اليسار وبجانبها أزرار التحكم وصباحاً / مساءً -->
                <div class="row g-3 align-items-center justify-content-center">
                    <!-- عمود الساعة الدائرية (Circular Dial) -->
                    <div class="col-sm-7 col-12 d-flex flex-column align-items-center justify-content-center">
                        <div class="d-flex align-items-center justify-content-between w-100 mb-2 px-3">
                            <span class="small fw-bold text-muted" id="clockModeLabel">
                                <i class="fas fa-hand-pointer me-1 text-primary"></i> انقر لاختيار الساعات:
                            </span>
                            <div class="btn-group btn-group-sm" role="group">
                                <button type="button" class="btn btn-outline-primary active py-0 px-2 small" id="modeHourToggleBtn" onclick="setClockPickerMode('hours')">الساعة</button>
                                <button type="button" class="btn btn-outline-primary py-0 px-2 small" id="modeMinuteToggleBtn" onclick="setClockPickerMode('minutes')">الدقيقة</button>
                            </div>
                        </div>

                        <!-- حاوية قرص الساعة الدائرية -->
                        <div class="circular-clock-face-container position-relative user-select-none shadow-sm rounded-circle" id="circularClockFace">
                            <!-- مركز الساعة (Pivot) -->
                            <div class="clock-pivot"></div>
                            <!-- عقرب الساعة (Hand) -->
                            <div class="clock-hand" id="clockHand">
                                <div class="clock-hand-line"></div>
                                <div class="clock-hand-circle"></div>
                            </div>
                            <!-- دائرة الأرقام (تتولد بالجافاسكربت) -->
                            <div id="clockNumbersContainer" class="w-100 h-100 position-relative"></div>
                        </div>
                    </div>

                    <!-- عمود التحكم الجانبي: صباحاً لو مساءً مباشرة بجانب الساعة الدائرية -->
                    <div class="col-sm-5 col-12 d-flex flex-column gap-2 justify-content-center">
                        <div class="p-3 bg-white rounded-3 border shadow-xs">
                            <label class="form-label small fw-bold text-dark mb-2 d-block">
                                <i class="fas fa-adjust text-primary me-1"></i> فترة الوقت:
                            </label>
                            <div class="d-flex flex-column gap-2">
                                <!-- زر صباحاً AM -->
                                <button type="button" 
                                        id="btnPeriodAM" 
                                        class="btn btn-outline-warning border-2 fw-bold py-2 px-3 d-flex align-items-center justify-content-between rounded-3 shadow-xs clock-period-btn active"
                                        onclick="setClockPeriod('am')">
                                    <span><i class="fas fa-sun text-warning me-2 fs-5"></i> <strong>صباحاً (AM)</strong></span>
                                    <i class="fas fa-check-circle period-check-icon"></i>
                                </button>

                                <!-- زر مساءً PM -->
                                <button type="button" 
                                        id="btnPeriodPM" 
                                        class="btn btn-outline-secondary border-2 fw-bold py-2 px-3 d-flex align-items-center justify-content-between rounded-3 shadow-xs clock-period-btn"
                                        onclick="setClockPeriod('pm')">
                                    <span><i class="fas fa-moon text-primary me-2 fs-5"></i> <strong>مساءً (PM)</strong></span>
                                    <i class="fas fa-check-circle period-check-icon d-none"></i>
                                </button>
                            </div>
                        </div>

                        <!-- أزرار سريعة -->
                        <div class="p-2 bg-white rounded-3 border shadow-xs d-flex flex-column gap-1.5">
                            <button type="button" class="btn btn-sm btn-light border text-dark fw-bold text-start py-1.5" onclick="setClockToNow()">
                                <i class="fas fa-magic text-primary me-1"></i> الوقت الحالي (Now)
                            </button>
                            <button type="button" class="btn btn-sm btn-light border text-muted small text-start py-1" onclick="setClockQuickPreset(12, 0, 'pm')">
                                <i class="far fa-clock me-1"></i> 12:00 ظهراً (Noon)
                            </button>
                            <button type="button" class="btn btn-sm btn-light border text-muted small text-start py-1" onclick="setClockQuickPreset(12, 0, 'am')">
                                <i class="far fa-moon me-1"></i> 12:00 منتصف الليل (Midnight)
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- أسفل المودال: تأكيد وإلغاء -->
            <div class="modal-footer bg-white border-top py-2 px-4 d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-light border px-3" data-bs-dismiss="modal">{{ __('إلغاء') }}</button>
                <button type="button" class="btn btn-success fw-bold px-4 py-2 shadow-xs" onclick="confirmClockSelection()">
                    <i class="fas fa-check me-1"></i> {{ __('تأكيد واختيار الوقت') }}
                </button>
            </div>
        </div>
    </div>
</div>

<style>
/* تنسيقات الساعة الدائرية */
.circular-clock-face-container {
    width: 250px;
    height: 250px;
    background: radial-gradient(circle at center, #ffffff 0%, #f4f6f9 100%);
    border: 3px solid #dee2e6;
    touch-action: none;
    position: relative;
}

.circular-clock-face-container:hover {
    border-color: #0d6efd;
}

.clock-pivot {
    position: absolute;
    width: 12px;
    height: 12px;
    background-color: #0d6efd;
    border-radius: 50%;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    z-index: 10;
    box-shadow: 0 0 4px rgba(0,0,0,0.3);
}

.clock-hand {
    position: absolute;
    width: 100%;
    height: 100%;
    top: 0;
    left: 0;
    pointer-events: none;
    z-index: 5;
    transition: transform 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}

.clock-hand-line {
    position: absolute;
    width: 2px;
    height: 90px;
    background-color: #0d6efd;
    top: 35px;
    left: 50%;
    transform: translateX(-50%);
}

.clock-hand-circle {
    position: absolute;
    width: 32px;
    height: 32px;
    background-color: rgba(13, 110, 253, 0.25);
    border: 2px solid #0d6efd;
    border-radius: 50%;
    top: 19px;
    left: 50%;
    transform: translateX(-50%);
}

.clock-number-item {
    position: absolute;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    font-size: 0.95rem;
    font-weight: 700;
    color: #495057;
    cursor: pointer;
    user-select: none;
    transition: all 0.15s ease;
    z-index: 8;
}

.clock-number-item:hover {
    background-color: rgba(13, 110, 253, 0.15);
    color: #0d6efd;
    transform: scale(1.15);
}

.clock-number-item.selected {
    background-color: #0d6efd !important;
    color: #ffffff !important;
    font-weight: 800;
    box-shadow: 0 2px 6px rgba(13, 110, 253, 0.4);
}

/* حالة أزرار AM / PM */
.clock-period-btn.active {
    background-color: #fff3cd !important;
    border-color: #ffc107 !important;
    color: #664d03 !important;
}
.clock-period-btn#btnPeriodPM.active {
    background-color: #cfe2ff !important;
    border-color: #0d6efd !important;
    color: #084298 !important;
}
.clock-period-btn.active .period-check-icon {
    display: inline-block !important;
}
.clock-period-btn:not(.active) .period-check-icon {
    display: none !important;
}
</style>

<script>
// حالة الساعة الدائرية الحالية
let clockState = {
    hour: 11,
    minute: 45,
    period: 'am', // 'am' or 'pm'
    mode: 'hours', // 'hours' or 'minutes'
    targetInput: null
};

// فتح مودال الساعة وربطه بالحقل الهدف
function openCircularClockPicker(targetInputOrSelector) {
    let target = null;
    if (typeof targetInputOrSelector === 'string') {
        target = document.querySelector(targetInputOrSelector);
    } else if (targetInputOrSelector instanceof HTMLElement) {
        target = targetInputOrSelector;
    }
    
    clockState.targetInput = target;
    
    // محاولة قراءة القيمة الحالية من الحقل (مثل 11:45 am أو 02:15 pm)
    if (target && target.value) {
        parseTimeToClockState(target.value);
    } else {
        // افتراض الوقت الحالي
        const now = new Date();
        let h = now.getHours();
        const m = now.getMinutes();
        const p = h >= 12 ? 'pm' : 'am';
        h = h % 12;
        if (h === 0) h = 12;
        clockState.hour = h;
        clockState.minute = m;
        clockState.period = p;
    }
    
    clockState.mode = 'hours';
    updateClockUI();
    
    const modalEl = document.getElementById('circularClockModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modal.show();
    }
}

// قراءة النص إلى حالة الساعة
function parseTimeToClockState(val) {
    const str = String(val).trim().toLowerCase();
    const isPm = str.includes('pm') || str.includes('مساء');
    const clean = str.replace(/[^\d:]/g, '');
    const parts = clean.split(':');
    
    if (parts.length >= 2) {
        let h = parseInt(parts[0], 10) || 12;
        let m = parseInt(parts[1], 10) || 0;
        if (h > 12) h = h % 12;
        if (h === 0) h = 12;
        clockState.hour = h;
        clockState.minute = Math.min(59, Math.max(0, m));
        clockState.period = isPm ? 'pm' : 'am';
    }
}

// ضبط وضع العرض (ساعات أو دقائق)
function setClockPickerMode(mode) {
    clockState.mode = mode;
    updateClockUI();
}

// ضبط الفترة (صباحاً لو مساءً)
function setClockPeriod(period) {
    clockState.period = period.toLowerCase();
    updateClockUI();
}

// تعيين للوقت الحالي
function setClockToNow() {
    const now = new Date();
    let h = now.getHours();
    const m = now.getMinutes();
    const p = h >= 12 ? 'pm' : 'am';
    h = h % 12;
    if (h === 0) h = 12;
    clockState.hour = h;
    clockState.minute = m;
    clockState.period = p;
    updateClockUI();
}

// تعيين سريع لقيمة جاهزة
function setClockQuickPreset(h, m, p) {
    clockState.hour = h;
    clockState.minute = m;
    clockState.period = p;
    updateClockUI();
}

// تحديث واجهة الساعة ورسم الأرقام
function updateClockUI() {
    // 1. تحديث الأزرار الرقمية العلوية
    const hourBtn = document.getElementById('clockDisplayHourBtn');
    const minuteBtn = document.getElementById('clockDisplayMinuteBtn');
    const periodBadge = document.getElementById('clockPeriodBadge');
    const modeLabel = document.getElementById('clockModeLabel');
    const modeHourToggle = document.getElementById('modeHourToggleBtn');
    const modeMinuteToggle = document.getElementById('modeMinuteToggleBtn');
    
    const formattedHour = String(clockState.hour).padStart(2, '0');
    const formattedMinute = String(clockState.minute).padStart(2, '0');
    
    if (hourBtn) hourBtn.textContent = formattedHour;
    if (minuteBtn) minuteBtn.textContent = formattedMinute;
    
    if (clockState.mode === 'hours') {
        if (hourBtn) {
            hourBtn.className = 'btn btn-lg fw-bolder px-3 py-1 fs-2 rounded-3 border-2 border-primary bg-primary text-white shadow-xs clock-display-unit';
        }
        if (minuteBtn) {
            minuteBtn.className = 'btn btn-lg fw-bolder px-3 py-1 fs-2 rounded-3 border border-secondary bg-light text-dark clock-display-unit';
        }
        if (modeHourToggle) modeHourToggle.classList.add('active');
        if (modeMinuteToggle) modeMinuteToggle.classList.remove('active');
        if (modeLabel) modeLabel.innerHTML = '<i class="fas fa-hand-pointer me-1 text-primary"></i> انقر لاختيار <strong>الساعة (1-12)</strong>:';
    } else {
        if (hourBtn) {
            hourBtn.className = 'btn btn-lg fw-bolder px-3 py-1 fs-2 rounded-3 border border-secondary bg-light text-dark clock-display-unit';
        }
        if (minuteBtn) {
            minuteBtn.className = 'btn btn-lg fw-bolder px-3 py-1 fs-2 rounded-3 border-2 border-primary bg-primary text-white shadow-xs clock-display-unit';
        }
        if (modeHourToggle) modeHourToggle.classList.remove('active');
        if (modeMinuteToggle) modeMinuteToggle.classList.add('active');
        if (modeLabel) modeLabel.innerHTML = '<i class="fas fa-hand-pointer me-1 text-primary"></i> انقر لاختيار <strong>الدقيقة (00-55)</strong>:';
    }
    
    // 2. تحديث فترة صباحاً ومساءً
    const btnAm = document.getElementById('btnPeriodAM');
    const btnPm = document.getElementById('btnPeriodPM');
    if (clockState.period === 'am') {
        if (btnAm) btnAm.classList.add('active');
        if (btnPm) btnPm.classList.remove('active');
        if (periodBadge) {
            periodBadge.className = 'badge bg-warning text-dark fs-6 px-3 py-1-5 fw-bold rounded-pill';
            periodBadge.innerHTML = '<i class="fas fa-sun me-1"></i> AM صباحاً';
        }
    } else {
        if (btnAm) btnAm.classList.remove('active');
        if (btnPm) btnPm.classList.add('active');
        if (periodBadge) {
            periodBadge.className = 'badge bg-primary text-white fs-6 px-3 py-1-5 fw-bold rounded-pill';
            periodBadge.innerHTML = '<i class="fas fa-moon me-1"></i> PM مساءً';
        }
    }
    
    // 3. رسم قرص الساعة الدائرية
    renderClockNumbers();
    
    // 4. تدوير عقرب الساعة
    rotateClockHand();
}

// رسم الأرقام الدائرية على القرص
function renderClockNumbers() {
    const container = document.getElementById('clockNumbersContainer');
    if (!container) return;
    container.innerHTML = '';
    
    const centerX = 125; // نصف قطر الحاوية 250px
    const centerY = 125;
    const radius = 90; // المسافة من المركز
    
    if (clockState.mode === 'hours') {
        // رسم الساعات من 1 إلى 12
        for (let h = 1; h <= 12; h++) {
            const angle = (h * 30 - 90) * (Math.PI / 180);
            const x = centerX + radius * Math.cos(angle) - 16;
            const y = centerY + radius * Math.sin(angle) - 16;
            
            const numEl = document.createElement('div');
            numEl.className = 'clock-number-item' + (clockState.hour === h ? ' selected' : '');
            numEl.style.left = `${x}px`;
            numEl.style.top = `${y}px`;
            numEl.textContent = h;
            numEl.onclick = function() {
                selectHour(h);
            };
            container.appendChild(numEl);
        }
    } else {
        // رسم الدقائق بمضاعفات 5 (00, 05, 10, ... 55)
        for (let m = 0; m < 60; m += 5) {
            const angle = (m * 6 - 90) * (Math.PI / 180);
            const x = centerX + radius * Math.cos(angle) - 16;
            const y = centerY + radius * Math.sin(angle) - 16;
            
            const numEl = document.createElement('div');
            // إذا كانت الدقيقة المختارة تقع ضمن أقرب مضاعف لـ 5
            const isSel = Math.round(clockState.minute / 5) * 5 % 60 === m;
            numEl.className = 'clock-number-item' + (isSel ? ' selected' : '');
            numEl.style.left = `${x}px`;
            numEl.style.top = `${y}px`;
            numEl.textContent = String(m).padStart(2, '0');
            numEl.onclick = function() {
                selectMinute(m);
            };
            container.appendChild(numEl);
        }
    }
}

// تدوير العقرب حسب القيمة الحالية
function rotateClockHand() {
    const hand = document.getElementById('clockHand');
    if (!hand) return;
    
    let deg = 0;
    if (clockState.mode === 'hours') {
        deg = (clockState.hour % 12) * 30;
    } else {
        deg = clockState.minute * 6;
    }
    hand.style.transform = `rotate(${deg}deg)`;
}

// اختيار الساعة
function selectHour(h) {
    clockState.hour = h;
    // الانتقال التلقائي للدقائق بعد اختيار الساعة لتجربة استخدام فائقة السلاسة
    clockState.mode = 'minutes';
    updateClockUI();
}

// اختيار الدقيقة
function selectMinute(m) {
    clockState.minute = m;
    updateClockUI();
}

// تأكيد الاختيار وكتابة الوقت في الحقل
function confirmClockSelection() {
    const formattedHour = String(clockState.hour).padStart(2, '0');
    const formattedMinute = String(clockState.minute).padStart(2, '0');
    const formattedTime = `${formattedHour}:${formattedMinute} ${clockState.period}`;
    
    if (clockState.targetInput) {
        clockState.targetInput.value = formattedTime;
        // إطلاق حدث التغيير
        clockState.targetInput.dispatchEvent(new Event('change', { bubbles: true }));
        clockState.targetInput.dispatchEvent(new Event('input', { bubbles: true }));
    }
    
    const modalEl = document.getElementById('circularClockModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        const modal = bootstrap.Modal.getInstance(modalEl);
        if (modal) modal.hide();
    }
}
</script>
