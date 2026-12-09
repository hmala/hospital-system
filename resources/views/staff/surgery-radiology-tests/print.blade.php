<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $hospital = \App\Models\Hospital::first();
        $hospitalNameAr = $hospital?->name ?: 'مستشفى الكفاءات الأهلي';
        $logoSrc = asset('images/1.jpg');
        if (is_file(public_path('images/1.jpg'))) {
            $logoSrc = 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents(public_path('images/1.jpg')));
        }
        $patientModel = $test->surgery?->patient;
        $patientUser = $patientModel?->user;
        $patientName = $patientUser?->name ?? __('غير معروف');
    @endphp
    <title>{{ __('تقرير أشعة العمليات') }} - {{ $patientName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&family=Tajawal:wght@500;700;800&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm 12mm 10mm 12mm;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Cairo', 'Tajawal', Arial, sans-serif;
            direction: {{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }};
            background: #f0f2f5;
            color: #1e293b;
            padding: 20px;
        }

        .report-page {
            width: 210mm;
            max-width: 210mm;
            min-height: 297mm;
            margin: 0 auto 20px auto;
            background: #ffffff;
            padding: 10mm 14mm 12mm 14mm;
            position: relative;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            border: 1.5px solid #005a9c;
            border-radius: 4px;
        }

        .report-page::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image: url('{{ $logoSrc }}');
            background-repeat: no-repeat;
            background-position: center 50%;
            background-size: 42% auto;
            opacity: 0.045;
            pointer-events: none;
            z-index: 0;
        }

        .report-page > * { position: relative; z-index: 1; }

        body.letterhead-mode .report-header,
        body.letterhead-mode .document-title-banner,
        body.letterhead-mode .report-footer-wrapper,
        body.letterhead-mode .report-page::before {
            display: none !important;
        }

        body.letterhead-mode .report-page {
            padding-top: 45mm !important;
            padding-bottom: 25mm !important;
            border: none !important;
        }

        .print-toolbar {
            position: fixed;
            top: 15px;
            {{ app()->getLocale() === 'en' ? 'right: 20px;' : 'left: 20px;' }}
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(15, 23, 42, 0.94);
            padding: 7px 14px;
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
            z-index: 1000;
        }

        .print-toolbar button {
            border: none;
            border-radius: 7px;
            padding: 7px 14px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            color: #fff;
        }

        .btn-print { background: #005a9c; }
        .btn-letterhead { background: #0f766e; }
        .btn-back { background: #475569; }

        .report-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 2.5px solid #005a9c;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }

        .header-ar h1 { font-size: 20px; font-weight: 800; color: #005a9c; margin-bottom: 2px; }
        .header-ar p, .header-en p { font-size: 12px; color: #475569; }
        .header-en { text-align: {{ app()->getLocale() === 'en' ? 'right' : 'left' }}; direction: ltr; }
        .header-en h2 { font-size: 15px; font-weight: 800; color: #0f172a; margin-bottom: 2px; }
        .header-logo img { height: 64px; width: auto; object-fit: contain; }

        .document-title-banner {
            background: #f0f7fc;
            border: 1px solid #bae6fd;
            border-right: 4px solid #005a9c;
            border-radius: 6px;
            padding: 8px 14px;
            margin-bottom: 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .document-title-banner h3 { font-size: 15px; font-weight: 800; color: #005a9c; }
        .doc-meta { font-size: 12px; color: #334155; font-weight: 700; }

        .section-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            margin-bottom: 14px;
            overflow: hidden;
            background: rgba(255, 255, 255, 0.9);
        }

        .section-box-title {
            background: #005a9c;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            padding: 6px 12px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px 16px;
            padding: 10px 14px;
            font-size: 12.5px;
        }

        .info-row { display: flex; gap: 6px; border-bottom: 1px dashed #e2e8f0; padding-bottom: 4px; }
        .info-label { color: #64748b; font-weight: 700; min-width: 95px; }
        .info-value { color: #0f172a; font-weight: 700; }

        .results-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .results-table th, .results-table td { border-top: 1px solid #e2e8f0; padding: 9px 12px; vertical-align: top; }
        .results-table th {
            width: 175px;
            background: #f8fafc;
            color: #005a9c;
            font-weight: 700;
            text-align: {{ app()->getLocale() === 'en' ? 'left' : 'right' }};
        }
        .results-table td { color: #0f172a; line-height: 1.7; white-space: pre-wrap; }

        .image-item {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 6px;
            background: #f8fafc;
            text-align: center;
        }
        .image-item img { max-width: 100%; max-height: 420px; object-fit: contain; border-radius: 4px; }

        .report-bottom-block { margin-top: auto; page-break-inside: avoid; break-inside: avoid; }
        .signatures {
            display: flex;
            justify-content: space-between;
            margin: 18px 0 12px 0;
            padding: 0 12px;
            font-size: 12.5px;
            font-weight: 700;
            color: #334155;
        }
        .sig-box { text-align: center; min-width: 180px; }
        .sig-line { margin-top: 28px; border-top: 1px solid #94a3b8; padding-top: 4px; font-size: 11px; color: #64748b; }

        .report-footer-wrapper {
            border-top: 2px solid #005a9c;
            padding-top: 8px;
            display: flex;
            justify-content: space-between;
            font-size: 11px;
            color: #475569;
        }

        @media print {
            body { background: #fff; padding: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .print-toolbar { display: none !important; }
            .report-page { margin: 0; box-shadow: none; width: 100%; min-height: 100vh; }
        }
    </style>
</head>
<body>
    <div class="print-toolbar">
        <button class="btn-print" onclick="window.print()">{{ __('طباعة التقرير') }}</button>
        <button class="btn-letterhead" onclick="document.body.classList.toggle('letterhead-mode')">{{ __('وضع الورق الرسمي') }}</button>
        <button class="btn-back" onclick="window.history.back()">{{ __('رجوع') }}</button>
    </div>

    <div class="report-page">
        <div class="report-main-content">
            <div class="report-header">
                <div class="header-ar">
                    <h1>{{ $hospitalNameAr }}</h1>
                    <p>{{ __('قسم الأشعة والتصوير الطبي — وحدة العمليات الجراحية') }}</p>
                </div>
                <div class="header-logo">
                    <img src="{{ $logoSrc }}" alt="Hospital Logo">
                </div>
                <div class="header-en">
                    <h2>Al-Kafaat Private Hospital</h2>
                    <p>Department of Radiology &amp; Medical Imaging</p>
                </div>
            </div>

            <div class="document-title-banner">
                <h3>{{ __('تقرير الفحص الإشعاعي للعمليات الجراحية') }}</h3>
                <div class="doc-meta">
                    {{ __('رقم الطلب:') }} #{{ $test->id }} &nbsp;|&nbsp; {{ __('التاريخ:') }} {{ optional($test->created_at)->format('Y/m/d') }}
                </div>
            </div>

            <div class="section-box">
                <div class="section-box-title">{{ __('بيانات المريض والعملية') }}</div>
                @if($test->surgery)
                    <div class="info-grid">
                        <div class="info-row"><span class="info-label">{{ __('اسم المريض:') }}</span><span class="info-value">{{ $patientName }}</span></div>
                        <div class="info-row"><span class="info-label">{{ __('العمر:') }}</span><span class="info-value">{{ $patientModel?->age ? $patientModel->age . ' ' . __('سنة') : '-' }}</span></div>
                        <div class="info-row"><span class="info-label">{{ __('الجنس:') }}</span><span class="info-value">{{ $patientModel?->gender === 'male' ? __('ذكر') : ($patientModel?->gender === 'female' ? __('أنثى') : '-') }}</span></div>
                        <div class="info-row"><span class="info-label">{{ __('الهاتف:') }}</span><span class="info-value" dir="ltr">{{ $patientUser?->phone ?? '-' }}</span></div>
                        <div class="info-row"><span class="info-label">{{ __('الجراح المشرف:') }}</span><span class="info-value">{{ optional($test->surgery->doctor?->user)->name ? 'د. ' . $test->surgery->doctor->user->name : ($test->surgery->surgeon_name ?? '-') }}</span></div>
                        <div class="info-row"><span class="info-label">{{ __('تاريخ العملية:') }}</span><span class="info-value">{{ $test->surgery->scheduled_date ? $test->surgery->scheduled_date->format('Y/m/d') : '-' }}</span></div>
                    </div>
                @else
                    <div style="padding: 12px; color: #64748b; font-size: 13px;">{{ __('معلومات العملية غير متوفرة') }}</div>
                @endif
            </div>

            <div class="section-box">
                <div class="section-box-title">{{ __('نتائج وتفاصيل الفحص الإشعاعي') }}</div>
                <table class="results-table">
                    <tr>
                        <th>{{ __('نوع الأشعة') }}</th>
                        <td><strong>{{ optional($test->radiologyType)->name ?? __('أشعة عامة') }}</strong></td>
                    </tr>
                    <tr>
                        <th>{{ __('الكود') }}</th>
                        <td dir="ltr">{{ optional($test->radiologyType)->code ?? '-' }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('الطبيب الفاحص') }}</th>
                        <td>{{ $test->doctor ? ('د. ' . optional($test->doctor->user)->name . ($test->doctor->specialization ? ' — ' . $test->doctor->specialization : '')) : __('طبيب قسم الأشعة / السونار المناوب') }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('الحالة') }}</th>
                        <td>{{ $test->status_text ?? ucfirst($test->status) }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('تاريخ الإكمال') }}</th>
                        <td dir="ltr">{{ optional($test->completed_at)->format('Y/m/d H:i') ?? '-' }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('النتيجة والتقرير') }}</th>
                        <td><strong>{{ $test->result ?: '-' }}</strong></td>
                    </tr>
                    <tr>
                        <th>{{ __('المرفق') }}</th>
                        <td>
                            @if($test->result_file)
                                @php
                                    $fileUrl = route('clinical-station.radiology-tests.attachment', $test);
                                    $ext = strtolower(pathinfo($test->result_file, PATHINFO_EXTENSION));
                                    $imageExts = ['jpg', 'jpeg', 'png', 'gif', 'tiff', 'bmp', 'webp'];
                                @endphp
                                @if(in_array($ext, $imageExts, true))
                                    <div class="image-item"><img src="{{ $fileUrl }}" alt="{{ __('مرفق الأشعة') }}"></div>
                                @else
                                    <a href="{{ $fileUrl }}" target="_blank">{{ __('عرض / تحميل الملف المرفق') }}</a>
                                @endif
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="report-bottom-block">
            <div class="signatures">
                <div class="sig-box">
                    {{ __('فني / طبيب الأشعة') }}
                    <div class="sig-line">{{ __('التوقيع والختم') }}</div>
                </div>
                <div class="sig-box">
                    {{ __('مدير قسم الأشعة') }}
                    <div class="sig-line">{{ __('الاعتماد') }}</div>
                </div>
            </div>
            <div class="report-footer-wrapper">
                <div>{{ $hospital?->address ?: __('العراق - ذي قار') }}</div>
                <div dir="ltr">{{ $hospital?->phone ?? '' }} {{ $hospital?->email ? ' | ' . $hospital->email : '' }}</div>
            </div>
        </div>
    </div>
</body>
</html>
