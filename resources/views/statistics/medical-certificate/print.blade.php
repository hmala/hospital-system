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
                                <td class="val">{{ $certificate['entry_date'] ?: '—' }}</td>
                                <td class="lbl">تاريخ الخروج:</td>
                                <td class="val">{{ $certificate['exit_date'] ?: '—' }}</td>
                            </tr>
                            <tr>
                                <td class="lbl">التشخيص:</td>
                                <td class="val val-highlight" colspan="3">{{ $certificate['diagnosis'] ?: '—' }}</td>
                            </tr>
                        </table>
                    </div>
                </div>

                @if(!empty(trim($certificate['narrative'] ?? '')))
                    <div class="sec-card">
                        <div class="sec-head">
                            <span><i class="fas fa-notes-medical"></i> تفاصيل الإجراء الطبي والعملية</span>
                        </div>
                        <div class="sec-body" style="font-size: 13px; line-height: 2; min-height: 75px;">
                            {{ $certificate['narrative'] }}
                        </div>
                    </div>
                @endif
            </div>

            <div class="report-bottom-wrapper">
                <div class="auth-container">
                    @if(!empty($certificate['attending_doctor']))
                        <div class="auth-box">
                            <div class="auth-sig-role">الطبيب المعالج</div>
                            <div class="auth-sig-line">
                                <div class="auth-sig-name">{{ $certificate['attending_doctor'] }}</div>
                                @if(!empty($certificate['attending_specialty']))
                                    <div class="auth-sig-role">{{ $certificate['attending_specialty'] }}</div>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if(!empty($certificate['secondary_doctor']))
                        <div class="auth-box">
                            <div class="auth-sig-role">الدكتور</div>
                            <div class="auth-sig-line">
                                <div class="auth-sig-name">{{ $certificate['secondary_doctor'] }}</div>
                                @if(!empty($certificate['secondary_specialty']))
                                    <div class="auth-sig-role">{{ $certificate['secondary_specialty'] }}</div>
                                @endif
                            </div>
                        </div>
                    @endif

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
