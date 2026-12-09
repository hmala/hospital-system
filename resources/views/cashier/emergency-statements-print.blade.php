<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشوفات حسابات الطوارئ</title>
    @include('statistics.partials.official-print-styles')
</head>
<body>
    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-file-invoice-dollar"></i> معاينة الطباعة الرسمية — كشوفات حسابات الطوارئ
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-print"><i class="fas fa-print"></i> طباعة الكشف</button>
            <button onclick="window.close()" class="btn btn-back"><i class="fas fa-times"></i> إغلاق</button>
        </div>
    </div>

    <div class="sheet-container">
        <div class="report-page">
            <div class="report-content-wrapper">
                @include('statistics.partials.official-header', [
                    'hospital' => $hospital,
                    'reportTitle' => 'كشوفات حسابات الطوارئ',
                    'reportTitleEn' => 'Emergency Accounts & Revenue Statement',
                    'reportIcon' => 'fa-file-invoice-dollar',
                    'issueDate' => now()->format('Y/m/d'),
                    'issueNumber' => 'EMG-' . now()->format('Ymd'),
                ])

                <div class="sec-card">
                    <div class="sec-head">
                        <span><i class="fas fa-calendar-check"></i> ملخص الفترة والإيرادات</span>
                    </div>
                    <div class="sec-body" style="padding: 0;">
                        <table class="demographic-table">
                            <tr>
                                <td class="lbl">من تاريخ:</td>
                                <td class="val">{{ $fromDate ?: 'من البداية' }}</td>
                                <td class="lbl">إلى تاريخ:</td>
                                <td class="val">{{ $toDate ?: 'حتى الآن' }}</td>
                            </tr>
                            <tr>
                                <td class="lbl">إجمالي الخدمات:</td>
                                <td class="val">{{ number_format($totalServices, 0) }} د.ع</td>
                                <td class="lbl">إجمالي التحاليل:</td>
                                <td class="val">{{ number_format($totalLabs, 0) }} د.ع</td>
                            </tr>
                            <tr>
                                <td class="lbl">إجمالي الأشعة:</td>
                                <td class="val">{{ number_format($totalRadiology, 0) }} د.ع</td>
                                <td class="lbl">أجور المتابعة:</td>
                                <td class="val">{{ number_format($totalFollowUps, 0) }} د.ع</td>
                            </tr>
                            <tr>
                                <td class="lbl">الصافي الكلي المقبوض:</td>
                                <td class="val val-highlight" colspan="3">{{ number_format($totalCollected, 0) }} د.ع</td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="sec-card">
                    <div class="sec-head">
                        <span><i class="fas fa-list-alt"></i> تفاصيل الإيصالات والخدمات</span>
                    </div>
                    <div class="sec-body" style="padding: 0;">
                        <table class="clean-table">
                            <thead>
                                <tr>
                                    <th style="width: 30px;">#</th>
                                    <th>التاريخ</th>
                                    <th>المريض</th>
                                    <th>الخدمات</th>
                                    <th>التحاليل</th>
                                    <th>الأشعة</th>
                                    <th>المتابعة</th>
                                    <th>المقبوض</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($statements as $idx => $item)
                                    @php $p = $item['payment']; @endphp
                                    <tr>
                                        <td>{{ $idx + 1 }}</td>
                                        <td>{{ $p->paid_at ? $p->paid_at->format('Y-m-d H:i') : '-' }}</td>
                                        <td style="text-align: right; font-weight: 700;">{{ $p->emergency?->patient?->user?->name ?? $p->emergency?->emergencyPatient?->name ?? $p->patient?->user?->name ?? 'غير معروف' }}</td>
                                        <td>{{ number_format($item['services_sum'], 0) }}</td>
                                        <td>{{ number_format($item['labs_sum'], 0) }}</td>
                                        <td>{{ number_format($item['radiology_sum'], 0) }}</td>
                                        <td>{{ number_format($item['follow_up_sum'], 0) }}</td>
                                        <td style="font-weight: 800; color: #005a9c;">{{ number_format($item['total'], 0) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8">لا توجد سجلات كشوفات مالية للطوارئ.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" style="text-align: left; font-weight: 800;">الإجمالي الكلي:</td>
                                    <td style="font-weight: 800;">{{ number_format($totalServices, 0) }}</td>
                                    <td style="font-weight: 800;">{{ number_format($totalLabs, 0) }}</td>
                                    <td style="font-weight: 800;">{{ number_format($totalRadiology, 0) }}</td>
                                    <td style="font-weight: 800;">{{ number_format($totalFollowUps, 0) }}</td>
                                    <td style="font-weight: 800; color: #005a9c;">{{ number_format($totalCollected, 0) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                @if(count($groupedRevenues) > 0)
                    <div class="sec-card">
                        <div class="sec-head">
                            <span><i class="fas fa-user-md"></i> ملخص الطوارئ حسب الطبيب</span>
                        </div>
                        <div class="sec-body" style="padding: 0;">
                            <table class="clean-table">
                                <thead>
                                    <tr>
                                        <th style="width: 30px;">#</th>
                                        <th>اسم الطبيب</th>
                                        <th>أول تاريخ حركة</th>
                                        <th>عدد الحالات</th>
                                        <th>المبلغ المسدد</th>
                                        <th>حصة الطبيب (متابعة)</th>
                                        <th>ربح المستشفى (الصافي)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($groupedRevenues as $group)
                                        <tr>
                                            <td>{{ $loop->iteration }}</td>
                                            <td style="text-align: right; font-weight: 700;">{{ $group->doctor?->user?->name ?? '-' }}</td>
                                            <td>{{ $group->first_appointment_date ? $group->first_appointment_date->format('Y-m-d H:i') : '-' }}</td>
                                            <td>{{ $group->examination_count }}</td>
                                            <td>{{ number_format($group->total_amount, 0) }}</td>
                                            <td>{{ number_format($group->doctor_share, 0) }}</td>
                                            <td style="font-weight: 800;">{{ number_format($group->hospital_share, 0) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>

            <div class="report-bottom-wrapper">
                <div class="auth-container">
                    <div class="auth-box">
                        <div class="auth-sig-role">إعداد قسم الكاشير</div>
                        <div class="auth-sig-line">
                            <div class="auth-sig-name">{{ auth()->user()?->name ?? 'أمين الصندوق' }}</div>
                            <div class="auth-sig-role">التوقيع</div>
                        </div>
                    </div>
                    <div class="auth-box">
                        <div class="auth-sig-role">اعتماد الإدارة</div>
                        <div class="auth-sig-line">
                            <div class="auth-sig-name">مدير المستشفى</div>
                            <div class="auth-sig-role">التوقيع والختم الرسمي</div>
                        </div>
                    </div>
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
