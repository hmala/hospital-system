<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>قائمة العمليات - {{ $range['from']->format('d/m/Y') }}</title>
    @include('statistics.partials.official-print-styles')
    <style>
        .ds-print-table th, .ds-print-table td {
            border: 1px solid #64748b !important;
            padding: 4px 7px;
            font-size: 10.5px;
            vertical-align: middle;
        }
        .ds-print-table thead th {
            background: #e2e8f0;
            font-weight: 800;
            text-align: center;
        }
        .ds-sub-banner {
            background: #f1f5f9;
            border: 1px solid #64748b;
            font-weight: 800;
            font-size: 11px;
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-procedures"></i> معاينة الطباعة الرسمية — قائمة العمليات
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-print"><i class="fas fa-print"></i> طباعة</button>
            <button onclick="window.close()" class="btn btn-back"><i class="fas fa-times"></i> إغلاق</button>
        </div>
    </div>

    <div class="sheet-container">
        <div class="report-page">
            <div class="report-content-wrapper">
                @php
                    $titleRange = $range['from']->isSameDay($range['to'])
                        ? 'قائمة العمليات ليوم ' . $range['from']->format('d/m/Y')
                        : 'قائمة العمليات للفترة ' . $range['from']->format('d/m/Y') . ' - ' . $range['to']->format('d/m/Y');
                @endphp

                @include('statistics.partials.official-header', [
                    'hospital' => $hospital,
                    'reportTitle' => $titleRange,
                    'reportTitleEn' => 'Daily Surgeries Schedule & Log',
                    'reportIcon' => 'fa-procedures',
                    'issueDate' => $range['from']->format('d/m/Y'),
                    'issueNumber' => (string) $report['total_count'],
                ])

                <table class="table table-sm ds-print-table w-100 mb-2">
                    <thead>
                        <tr class="ds-sub-banner">
                            <th colspan="2">تاريخ الدخول</th>
                            <th colspan="2">{{ $range['from']->format('d/m/Y') }}</th>
                            <th colspan="2">العمليات الجراحية</th>
                        </tr>
                        <tr>
                            <th style="width: 78px;">ت الخروج</th>
                            <th style="width: 155px;">اسم المريض</th>
                            <th style="width: 48px;">العمر</th>
                            <th style="width: 60px;">الغرفة</th>
                            <th style="width: 145px;">الطبيب الجراح</th>
                            <th>اسم العملية</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['rows'] as $row)
                            <tr>
                                <td style="text-align: center; font-family: monospace;">{{ $row['exit_date'] }}</td>
                                <td style="font-weight: 700;">{{ $row['patient_name'] }}</td>
                                <td style="text-align: center; font-family: monospace;">{{ $row['age_gender'] }}</td>
                                <td style="text-align: center;">{{ $row['room'] }}</td>
                                <td>{{ $row['surgeon'] }}</td>
                                <td>
                                    @foreach($row['procedures'] as $idx => $proc)
                                        <div style="{{ $idx === 0 ? 'font-weight: 700;' : 'padding-right: 6px; color: #334155;' }}">{{ $proc }}</div>
                                    @endforeach
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 16px;">لا توجد عمليات مسجلة ضمن الفترة المحددة.</td>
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
