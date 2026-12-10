<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقرير الطبي - {{ $report['patient_name'] ?? '' }}</title>
    @include('statistics.partials.official-print-styles')
    <style>
        .official-form-page {
            width: 210mm;
            min-height: 280mm;
            margin: 0 auto 20px auto;
            background: #ffffff;
            padding: 10mm 14mm 9mm 14mm;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.12);
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }
        .form-top-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 10px;
            margin-bottom: 18px;
        }
        .form-meta-col {
            width: 30%;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.9;
        }
        .form-meta-col.en {
            text-align: left;
            direction: ltr;
        }
        .form-brand-center {
            width: 40%;
            text-align: center;
        }
        .form-brand-center img {
            max-height: 62px;
            max-width: 110px;
            object-fit: contain;
            margin-bottom: 4px;
        }
        .form-brand-center h2 {
            font-size: 17px;
            font-weight: 900;
            color: #0f172a;
            margin-bottom: 1px;
        }
        .form-brand-center p {
            font-size: 11px;
            font-weight: 700;
            color: #475569;
        }
        .main-doc-heading {
            text-align: center;
            margin: 10px 0 24px 0;
        }
        .main-doc-heading span {
            font-size: 20px;
            font-weight: 900;
            color: #0f172a;
            border-bottom: 2px solid #0f172a;
            padding: 0 28px 4px 28px;
            display: inline-block;
        }
        .report-body-block {
            padding: 6px 8px;
            font-size: 15px;
            line-height: 2.15;
            color: #0f172a;
        }
        .patient-line {
            font-size: 16px;
            font-weight: 800;
            margin-bottom: 12px;
        }
        .diag-heading {
            font-size: 15px;
            font-weight: 900;
            text-decoration: underline;
            margin-bottom: 8px;
        }
        .narrative-block {
            font-size: 15px;
            font-weight: 700;
            white-space: pre-line;
            line-height: 2.25;
            min-height: 130px;
        }
        .signatures-area {
            margin-top: 34px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
        }
        .attending-doc-block {
            flex: 1.3;
            font-size: 14px;
            font-weight: 800;
            line-height: 2;
        }
        .director-sign-block {
            flex: 1;
            text-align: center;
            font-size: 14px;
            font-weight: 800;
            line-height: 1.9;
        }
        .director-sign-line {
            margin-top: 38px;
            border-top: 1px dashed #64748b;
            padding-top: 4px;
            display: inline-block;
            min-width: 170px;
        }
        @media print {
            @page { size: A4 portrait; margin: 6mm 8mm !important; }
            .official-form-page {
                box-shadow: none !important;
                border: none !important;
                margin: 0 !important;
                width: 100% !important;
                min-height: 280mm !important;
                padding: 4mm 6mm !important;
            }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-stethoscope"></i> معاينة الطباعة الرسمية — التقرير الطبي (الاستشارية والطوارئ)
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-print"><i class="fas fa-print"></i> طباعة التقرير</button>
            <button onclick="window.close()" class="btn btn-back"><i class="fas fa-times"></i> إغلاق</button>
        </div>
    </div>

    <div class="sheet-container">
        <div class="official-form-page">
            <div class="report-content-wrapper">
                <!-- ترويسة مطابقة لنموذج مستشفى الكفاءات الأهلي -->
                <div class="form-top-header">
                    <div class="form-meta-col">
                        <div>التاريخ : <span class="font-monospace">{{ $report['issue_date'] ?: now()->format('Y/n/j') }}</span></div>
                        <div>العدد : <span class="font-monospace">{{ $report['issue_number'] ?: '—' }}</span></div>
                    </div>
                    <div class="form-brand-center">
                        <img src="{!! $hospital['logo_src'] ?? asset('images/1.jpg') !!}"
                             alt="Hospital Logo"
                             onerror="this.onerror=null; this.src='{{ asset('images/1.jpg') }}';">
                        <h2>{{ $hospital['name_ar'] ?? 'مستشفى الكفاءات الأهلي' }}</h2>
                        <p>{{ $hospital['name_en'] ?? 'Al-Kafaat Private Hospital' }}</p>
                    </div>
                    <div class="form-meta-col en">
                        <div>Date: <span class="font-monospace">{{ $report['issue_date'] ?: now()->format('Y/n/j') }}</span></div>
                        <div>No: <span class="font-monospace">{{ $report['issue_number'] ?: '—' }}</span></div>
                    </div>
                </div>

                <!-- العنوان الرئيسي -->
                <div class="main-doc-heading">
                    <span>التــقــريــر الطــبــي</span>
                </div>

                <!-- متن التقرير -->
                <div class="report-body-block">
                    <div class="patient-line">
                        اسم المريض : {{ $report['patient_name'] }}
                    </div>

                    <div class="diag-heading">التشخيص:</div>

                    <div class="narrative-block">{{ $report['narrative'] }}</div>
                </div>

                <!-- الطبيب المعالج والاختصاص + توقيع مدير المستشفى (توقيع واحد فقط) -->
                <div class="signatures-area">
                    <div class="attending-doc-block">
                        @if(!empty($report['attending_doctor']))
                            <div>الطبيب المعالج : {{ $report['attending_doctor'] }}</div>
                        @endif
                        @if(!empty($report['attending_specialty']))
                            <div>الاختصاص : {{ $report['attending_specialty'] }}</div>
                        @endif
                    </div>

                    <div class="director-sign-block">
                        <div class="director-sign-line">
                            <div>مدير المستشفى</div>
                            <div style="font-size: 12px; color: #475569;">{{ $report['issue_date'] ?: now()->format('Y/n/j') }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="report-bottom-wrapper">
                <div style="display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; margin-bottom: 6px;">
                    <div style="font-size: 10px; color: #64748b;">
                        @if(!empty($report['receipt_number']))
                            رقم وصل المتفرقات: <strong class="font-monospace">#{{ $report['receipt_number'] }}</strong>
                        @endif
                    </div>
                    @include('statistics.partials.qr-box', ['verifyUrl' => $verifyUrl ?? null, 'qrId' => 'qr_outpatient_report'])
                </div>

                @include('statistics.partials.official-footer', ['hospital' => $hospital])
            </div>
        </div>
    </div>

    @if(request()->boolean('autoprint'))
        <script>
            window.addEventListener('load', function() {
                setTimeout(function() { window.print(); }, 250);
            });
        </script>
    @endif
</body>
</html>
