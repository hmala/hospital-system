<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقرير الطبي (شهادة دخول وخروج) - {{ $certificate['patient_name'] ?? '' }}</title>
    @include('statistics.partials.official-print-styles')
</head>
<body>
    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-file-medical-alt"></i> معاينة الطباعة الرسمية — شهادة دخول وخروج
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-print"><i class="fas fa-print"></i> طباعة التقرير</button>
            <button onclick="window.close()" class="btn btn-back"><i class="fas fa-times"></i> إغلاق</button>
        </div>
    </div>

    <div class="sheet-container">
        <div class="report-page">
            <div class="report-content-wrapper">
                @include('statistics.partials.official-header', [
                    'hospital' => $hospital,
                    'reportTitle' => 'التقرير الطبي (شهادة دخول وخروج)',
                    'reportTitleEn' => 'Medical Entry & Discharge Certificate',
                    'reportIcon' => 'fa-file-medical-alt',
                    'issueDate' => $certificate['issue_date'] ?? '',
                    'issueNumber' => $certificate['issue_number'] ?? '',
                ])

                <div class="sec-card">
                    <div class="sec-head">
                        <span><i class="fas fa-user-circle"></i> بيانات المريض والإقامة الطبية</span>
                    </div>
                    <div class="sec-body" style="padding: 0;">
                        <table class="demographic-table">
                            <tr>
                                <td class="lbl">اسم المريض:</td>
                                <td class="val val-highlight" colspan="3">{{ $certificate['patient_name'] }}</td>
                            </tr>
                            <tr>
                                <td class="lbl">تاريخ الدخول:</td>
                                <td class="val" colspan="3">{{ $certificate['entry_date'] ?: '—' }}</td>
                            </tr>
                            <tr>
                                <td class="lbl">تاريخ الخروج:</td>
                                <td class="val" colspan="3">{{ $certificate['exit_date'] ?: '—' }}</td>
                            </tr>
                            <tr>
                                <td class="lbl">التشخيص:</td>
                                <td class="val val-highlight" colspan="3">{{ $certificate['diagnosis'] ?: '—' }}</td>
                            </tr>
                            @if(!empty(trim($certificate['narrative'] ?? '')))
                                <tr>
                                    <td class="lbl">تفاصيل الإجراء والإجازة:</td>
                                    <td class="val" colspan="3" style="white-space: pre-line; line-height: 1.9;">{{ $certificate['narrative'] }}</td>
                                </tr>
                            @endif
                        </table>
                    </div>
                </div>

                @if(!empty($certificate['attending_doctor']) || !empty($certificate['secondary_doctor']))
                    <div class="sec-card" style="margin-top: 10px;">
                        <div class="sec-head">
                            <span><i class="fas fa-user-md"></i> الكادر الطبي والتوقيع</span>
                        </div>
                        <div class="sec-body" style="padding: 0;">
                            <table class="demographic-table">
                                @if(!empty($certificate['attending_doctor']))
                                    <tr>
                                        <td class="lbl" style="width: 18%;">الطبيب المعالج:</td>
                                        <td class="val val-highlight" style="width: 42%;">
                                            {{ $certificate['attending_doctor'] }}
                                            @if(!empty($certificate['attending_specialty']))
                                                <div style="font-size: 11px; color: #64748b; font-weight: 500;">{{ $certificate['attending_specialty'] }}</div>
                                            @endif
                                        </td>
                                        <td class="lbl" style="width: 14%;">التوقيع:</td>
                                        <td class="val" style="width: 26%; padding: 6px 8px;">
                                            <div style="border: 1.5px dashed #94a3b8; border-radius: 6px; height: 46px; width: 100%; background: #f8fafc;"></div>
                                        </td>
                                    </tr>
                                @endif
                                @if(!empty($certificate['secondary_doctor']))
                                    <tr>
                                        <td class="lbl" style="width: 18%;">الدكتور / التخدير:</td>
                                        <td class="val val-highlight" style="width: 42%;">
                                            {{ $certificate['secondary_doctor'] }}
                                            @if(!empty($certificate['secondary_specialty']))
                                                <div style="font-size: 11px; color: #64748b; font-weight: 500;">{{ $certificate['secondary_specialty'] }}</div>
                                            @endif
                                        </td>
                                        <td class="lbl" style="width: 14%;">التوقيع:</td>
                                        <td class="val" style="width: 26%; padding: 6px 8px;">
                                            <div style="border: 1.5px dashed #94a3b8; border-radius: 6px; height: 46px; width: 100%; background: #f8fafc;"></div>
                                        </td>
                                    </tr>
                                @endif
                            </table>
                        </div>
                    </div>
                @endif
            </div>

            <div class="report-bottom-wrapper">
                <div class="auth-container">
                    <div class="auth-box">
                        <div class="auth-sig-role">اعتماد الإدارة</div>
                        <div class="auth-sig-line">
                            <div class="auth-sig-name">مدير المستشفى</div>
                            <div class="auth-sig-role">التوقيع والختم الرسمي</div>
                        </div>
                    </div>

                    @include('statistics.partials.qr-box', ['verifyUrl' => $verifyUrl ?? null, 'qrId' => 'qr_med_cert'])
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
