<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'التحقق الإلكتروني' }}</title>
    @include('statistics.partials.official-print-styles')
</head>
<body>
    <div class="sheet-container">
        <div class="report-page" style="min-height: auto;">
            <div>
                @include('statistics.partials.official-header', [
                    'hospital' => $hospital,
                    'reportTitle' => $title ?? 'التحقق الإلكتروني من الوثيقة',
                    'reportTitleEn' => 'Electronic Document Verification',
                    'reportIcon' => 'fa-shield-alt',
                    'issueDate' => $rows['التاريخ'] ?? '',
                    'issueNumber' => $rows['العدد'] ?? '',
                ])

                <div style="background: #dcfce7; border: 1px solid #16a34a; color: #166534; padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; font-weight: 800; font-size: 13px; text-align: center;">
                    <i class="fas fa-check-circle"></i> وثيقة رسمية معتمدة وموثقة إلكترونياً (التوقيع الرقمي سليم)
                </div>

                <div class="sec-card">
                    <div class="sec-head">
                        <span><i class="fas fa-file-contract"></i> البيانات الموثقة</span>
                    </div>
                    <div class="sec-body" style="padding: 0;">
                        <table class="demographic-table">
                            @foreach($rows as $label => $value)
                                <tr>
                                    <td class="lbl" style="width: 170px;">{{ $label }}:</td>
                                    <td class="val val-highlight">{{ $value }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                </div>
            </div>

            @include('statistics.partials.official-footer', ['hospital' => $hospital])
        </div>
    </div>
</body>
</html>
