<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>قائمة حساب المرضى - {{ $statement['patient_name'] ?? '' }}</title>
    @include('statistics.partials.official-print-styles')
</head>
<body>
    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-file-invoice-dollar"></i> معاينة الطباعة الرسمية — قائمة حساب المرضى
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-print"><i class="fas fa-print"></i> طباعة القائمة</button>
            <button onclick="window.close()" class="btn btn-back"><i class="fas fa-times"></i> إغلاق</button>
        </div>
    </div>

    <div class="sheet-container">
        <div class="report-page">
            <div class="report-content-wrapper">
                @include('statistics.partials.official-header', [
                    'hospital' => $hospital,
                    'reportTitle' => 'قائمة حساب المرضى',
                    'reportTitleEn' => 'Patient Account Statement',
                    'reportIcon' => 'fa-file-invoice-dollar',
                    'issueDate' => $statement['issue_date'] ?? '',
                    'issueNumber' => $statement['issue_number'] ?? '',
                ])

                <div class="sec-card">
                    <div class="sec-head">
                        <span><i class="fas fa-user-circle"></i> بيانات المريض والإقامة</span>
                    </div>
                    <div class="sec-body" style="padding: 0;">
                        <table class="demographic-table">
                            <tr>
                                <td class="lbl">اسم المريض:</td>
                                <td class="val val-highlight">{{ $statement['patient_name'] }}</td>
                                <td class="lbl">الطبيب الأخصائي:</td>
                                <td class="val">{{ $statement['specialist_doctor'] }}</td>
                            </tr>
                            <tr>
                                <td class="lbl">تاريخ الدخول:</td>
                                <td class="val">{{ $statement['entry_date'] }}</td>
                                <td class="lbl">تاريخ الخروج:</td>
                                <td class="val">{{ $statement['exit_date'] }}</td>
                            </tr>
                            <tr>
                                <td class="lbl">إلى /:</td>
                                <td class="val val-highlight" colspan="3">{{ $statement['addressed_to'] ?: '........................................' }}</td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="sec-card">
                    <div class="sec-head">
                        <span><i class="fas fa-list-alt"></i> تفاصيل الفحوصات والإجراءات المالية</span>
                    </div>
                    <div class="sec-body" style="padding: 0;">
                        <table class="clean-table">
                            <thead>
                                <tr>
                                    <th style="width: 120px;">التاريخ</th>
                                    <th>اسم العملية (الفحص / الإجراء)</th>
                                    <th style="width: 160px;">المبلغ المدفوع بالدينار</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($statement['groups'] as $group)
                                    <tr>
                                        <td style="text-align: center;">{{ $group['date'] }}</td>
                                        <td style="font-weight: 700;">{{ $group['service_name'] }}</td>
                                        <td style="text-align: left; font-weight: 700;">{{ number_format($group['subtotal'], 0) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="grand-row">
                                    <td colspan="2" style="text-align: center;">المجموع الكلي المدفوع</td>
                                    <td style="text-align: left;">{{ number_format($statement['grand_total'], 0) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <div class="report-bottom-wrapper">
                <div class="auth-container">
                    <div class="auth-box">
                        <div class="auth-sig-role">التدقيق المالي</div>
                        <div class="auth-sig-line">
                            <div class="auth-sig-name">مدير الحسابات</div>
                            <div class="auth-sig-role">التوقيع والختم الرسمي</div>
                        </div>
                    </div>

                    @include('statistics.partials.qr-box', ['verifyUrl' => $verifyUrl ?? null, 'qrId' => 'qr_patient_acct'])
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
