<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف الولادات والمواليد - الإحصاء</title>
    @include('statistics.partials.official-print-styles')
</head>
<body>
    @php
        $summary = $registry['summary'];
        $rows = $registry['rows'];
    @endphp
    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-baby"></i> معاينة الطباعة — سجل الولادات والمواليد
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
                    'reportTitle' => 'سجل وإحصائيات الولادات والمواليد',
                    'reportTitleEn' => 'Births & Deliveries Registry',
                    'reportIcon' => 'fa-baby',
                    'issueDate' => now()->format('Y/m/d'),
                    'issueNumber' => $range['from']->format('Y/m/d').' - '.$range['to']->format('Y/m/d'),
                ])

                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 10px;">
                    <div style="border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 8px; text-align: center; background: #f8fafc;">
                        <div style="font-size: 9.5px; color: #475569; font-weight: 700;">إجمالي الولادات</div>
                        <div style="font-size: 14px; font-weight: 900; color: #005a9c;">{{ $summary['total_deliveries'] }}</div>
                    </div>
                    <div style="border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 8px; text-align: center; background: #f8fafc;">
                        <div style="font-size: 9.5px; color: #475569; font-weight: 700;">إجمالي المواليد</div>
                        <div style="font-size: 14px; font-weight: 900; color: #0f172a;">{{ $summary['total_babies'] }} (ذكور {{ $summary['male_babies'] }} / إناث {{ $summary['female_babies'] }})</div>
                    </div>
                    <div style="border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 8px; text-align: center; background: #f8fafc;">
                        <div style="font-size: 9.5px; color: #475569; font-weight: 700;">قيصرية / طبيعية</div>
                        <div style="font-size: 14px; font-weight: 900; color: #0369a1;">{{ $summary['cesarean_count'] }} / {{ $summary['natural_count'] }}</div>
                    </div>
                    <div style="border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 8px; text-align: center; background: #f8fafc;">
                        <div style="font-size: 9.5px; color: #475569; font-weight: 700;">حالة التواصل مع الأهل</div>
                        <div style="font-size: 12px; font-weight: 900; color: #166534;">تم: {{ $summary['contacted_count'] }} | منتظر: {{ $summary['pending_contact_count'] }}</div>
                    </div>
                </div>

                <table class="clean-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>التاريخ</th>
                            <th>اسم الأم</th>
                            <th>الطبيب</th>
                            <th>نوع الولادة</th>
                            <th>المواليد</th>
                            <th>أرقام التواصل</th>
                            <th>حالة التواصل</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $idx => $row)
                            <tr>
                                <td style="text-align: center;">{{ $idx + 1 }}</td>
                                <td style="text-align: center;">{{ $row['delivery_date_display'] }}</td>
                                <td style="font-weight: 700;">{{ $row['mother_name'] }}</td>
                                <td>{{ $row['doctor_name'] }}</td>
                                <td style="text-align: center;">{{ $row['delivery_mode_label'] }}</td>
                                <td style="text-align: center;">{{ $row['babies_count'] }}</td>
                                <td dir="ltr" style="text-align: center;">
                                    {{ collect($row['phones_list'])->pluck('number')->implode(' / ') ?: '—' }}
                                </td>
                                <td style="text-align: center;">{{ $row['contact_status_label'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 14px;">لا توجد حالات ولادة ضمن الفترة المحددة.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="report-bottom-wrapper">
                @include('statistics.partials.official-footer', ['hospital' => $hospital])
            </div>
        </div>
    </div>
</body>
</html>
