@if(!empty($verifyUrl))
<div class="auth-box" style="display: flex; flex-direction: column; align-items: center; justify-content: center;">
    <div id="{{ $qrId ?? 'stats_qr_box' }}"
         data-url="{{ $verifyUrl }}"
         style="width: 72px; height: 72px; padding: 3px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 4px; display: flex; align-items: center; justify-content: center;"></div>
    <div class="auth-sig-role" style="margin-top: 3px;">التحقق الإلكتروني (QR)</div>
</div>
<script src="{{ asset('js/qrcode.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var el = document.getElementById('{{ $qrId ?? 'stats_qr_box' }}');
    if (el && typeof QRCode !== 'undefined') {
        new QRCode(el, {
            text: el.getAttribute('data-url'),
            width: 64,
            height: 64,
            colorDark: '#0f172a',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
    }
});
</script>
@endif
