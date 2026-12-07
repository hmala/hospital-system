@if(!empty($verifyUrl))
<div class="auth-box" style="display: flex; flex-direction: column; align-items: center; justify-content: center;">
    <div id="{{ $qrId ?? 'stats_qr_box' }}"
         data-url="{{ $verifyUrl }}"
         style="width: 72px; height: 72px; padding: 3px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 4px; display: flex; align-items: center; justify-content: center;"></div>
    <div class="auth-sig-role" style="margin-top: 3px;">التحقق الإلكتروني (QR)</div>
</div>
@once
    @php
        $qrJsPath = public_path('js/qrcode.min.js');
    @endphp
    @if(is_file($qrJsPath))
        <script>{!! file_get_contents($qrJsPath) !!}</script>
    @else
        <script src="{{ asset('js/qrcode.min.js') }}"></script>
    @endif
@endonce
<script>
(function() {
    function renderStatsQr() {
        var el = document.getElementById('{{ $qrId ?? 'stats_qr_box' }}');
        if (!el || typeof QRCode === 'undefined' || el.dataset.qrRendered === '1') {
            return;
        }
        var url = el.getAttribute('data-url');
        if (!url) {
            return;
        }
        el.innerHTML = '';
        try {
            new QRCode(el, {
                text: url,
                width: 64,
                height: 64,
                colorDark: '#0f172a',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.L
            });
            el.dataset.qrRendered = '1';
        } catch (err) {
            // Fallback إذا كان الرابط طويلاً جداً
            try {
                new QRCode(el, {
                    text: url.split('&addressed_to=')[0],
                    width: 64,
                    height: 64,
                    colorDark: '#0f172a',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.L
                });
                el.dataset.qrRendered = '1';
            } catch (e2) {}
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderStatsQr);
    } else {
        renderStatsQr();
    }
})();
</script>
@endif
