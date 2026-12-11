<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير المواد المصروفة من المخزن الرئيسي</title>
    @include('statistics.partials.official-print-styles')
    <style>
        .clean-table { font-size: 9.5px !important; width: 100% !important; border-collapse: collapse !important; margin-bottom: 10px; }
        .clean-table th, .clean-table td { padding: 4px 6px !important; text-align: center; border: 1px solid #64748b !important; overflow-wrap: anywhere; }
        .clean-table th { background: #e2e8f0 !important; color: #0f172a !important; font-weight: 800; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .clean-table thead { display: table-header-group; }
        .clean-table tfoot { display: table-row-group !important; }
        .clean-table tbody tr { break-inside: avoid; page-break-inside: avoid; }
        .dept-heading { background: #f1f5f9; border: 1px solid #64748b; border-bottom: none; padding: 5px 8px; font-size: 11px; font-weight: 800; display: flex; justify-content: space-between; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .kpi-strip { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 10px; }
        .kpi-box { border: 1.5px solid #64748b; border-radius: 6px; padding: 6px 10px; background: #f8fafc; text-align: center; }
        .kpi-box .kpi-lbl { font-size: 9.5px; color: #475569; font-weight: 700; display: block; }
        .kpi-box .kpi-val { font-size: 13px; color: #0f172a; font-weight: 900; }
        @media print {
            @page { size: A4 portrait !important; margin: 18mm 10mm 18mm 10mm !important; }
            .report-page { width: 100% !important; max-width: 100% !important; padding: 0 !important; border: none !important; box-shadow: none !important; }
        }
    </style>
</head>
<body>
    @php
        $modeLabel = match ($mode) {
            'single_department' => 'إلى قسم: ' . ($selectedLocation?->name ?? 'غير محدد'),
            'single_product' => 'لمادة: ' . ($selectedProduct?->name ?? 'غير محددة') . ' (' . ($selectedLocation?->name ?? 'كل الأقسام') . ')',
            default => 'تفصيلي حسب كل قسم',
        };
        $receiptLabel = match ($receiptStatus) {
            'received' => 'مؤكد الاستلام فقط',
            'pending_receipt' => 'مصروف بانتظار تأكيد الاستلام',
            default => 'كل المصروف (تأكيد الصرف)',
        };
    @endphp

    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-chart-bar"></i> معاينة الطباعة — تقرير المواد المصروفة من المخزن الرئيسي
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
                    'reportTitle' => 'تقرير المواد المصروفة من المخزن الرئيسي',
                    'reportTitleEn' => 'Main Store Issued Materials Report',
                    'reportIcon' => 'fa-chart-bar',
                    'issueDate' => now()->format('Y/m/d'),
                    'issueNumber' => 'ISS-' . now()->format('Ymd'),
                ])

                <div style="font-size: 10.5px; color: #334155; margin-bottom: 10px; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px; border-bottom: 1px dashed #cbd5e1; padding-bottom: 6px;">
                    <span><strong>نوع التقرير:</strong> {{ $modeLabel }}</span>
                    <span><strong>الحالة:</strong> {{ $receiptLabel }}</span>
                    <span><strong>الفترة:</strong> {{ $fromDate }} إلى {{ $toDate }}</span>
                </div>

                <div class="kpi-strip">
                    <div class="kpi-box">
                        <span class="kpi-lbl">عدد الأقسام</span>
                        <span class="kpi-val">{{ number_format($departmentGroups->count()) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">إجمالي الكميات المصروفة</span>
                        <span class="kpi-val">{{ number_format($grandQty) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">إجمالي القيمة المصروفة</span>
                        <span class="kpi-val">{{ number_format($grandValue, 0) }} د.ع</span>
                    </div>
                </div>

                @if($mode === 'by_departments')
                    @forelse($departmentGroups as $dept)
                        <div class="dept-heading">
                            <span>القسم: {{ $dept['location_name'] }}</span>
                            <span>العدد: {{ number_format($dept['total_qty']) }} | القيمة: {{ number_format($dept['total_value'], 0) }} د.ع</span>
                        </div>
                        <table class="clean-table">
                            <thead>
                                <tr>
                                    <th style="width: 5%">#</th>
                                    <th style="width: 30%">المادة</th>
                                    <th style="width: 10%">الوحدة</th>
                                    <th style="width: 10%">العدد</th>
                                    <th style="width: 12%">السعر</th>
                                    <th style="width: 13%">القيمة</th>
                                    <th style="width: 20%">تفاصيل الصرف</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($dept['items'] as $item)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td style="text-align: right; font-weight: 700;">{{ $item['product_name'] }}</td>
                                        <td>{{ $item['unit'] }}</td>
                                        <td style="font-weight: 700;">{{ number_format($item['total_qty']) }}</td>
                                        <td>{{ number_format($item['avg_cost'], 2) }}</td>
                                        <td style="font-weight: 700;">{{ number_format($item['total_value'], 0) }}</td>
                                        <td style="text-align: right; font-size: 8.5px;">
                                            @foreach($item['movements'] as $mv)
                                                <div>{{ $mv['issued_at']?->format('Y-m-d') }} ({{ number_format($mv['qty']) }})</div>
                                            @endforeach
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @empty
                        <p style="text-align: center; color: #64748b;">لا توجد مصروفات ضمن الفترة المحددة.</p>
                    @endforelse
                @elseif($mode === 'single_department')
                    <table class="clean-table">
                        <thead>
                            <tr>
                                <th style="width: 6%">#</th>
                                <th style="width: 40%">المادة</th>
                                <th style="width: 12%">الوحدة</th>
                                <th style="width: 12%">العدد</th>
                                <th style="width: 15%">سعر الوحدة</th>
                                <th style="width: 15%">القيمة</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($singleDeptItems as $item)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td style="text-align: right; font-weight: 700;">{{ $item['product_name'] }}</td>
                                    <td>{{ $item['unit'] }}</td>
                                    <td style="font-weight: 700;">{{ number_format($item['total_qty']) }}</td>
                                    <td>{{ number_format($item['avg_cost'], 2) }}</td>
                                    <td style="font-weight: 700;">{{ number_format($item['total_value'], 0) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="3" style="text-align: left;">الإجمالي الكلي</th>
                                <th>{{ number_format($grandQty) }}</th>
                                <th></th>
                                <th>{{ number_format($grandValue, 0) }} د.ع</th>
                            </tr>
                        </tfoot>
                    </table>
                @else
                    <table class="clean-table">
                        <thead>
                            <tr>
                                <th style="width: 6%">#</th>
                                <th style="width: 18%">تاريخ الصرف</th>
                                <th style="width: 24%">القسم المستلم</th>
                                <th style="width: 10%">العدد</th>
                                <th style="width: 13%">سعر الوحدة</th>
                                <th style="width: 14%">القيمة</th>
                                <th style="width: 15%">الحالة</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $row['issued_at']?->format('Y-m-d H:i') }}</td>
                                    <td style="text-align: right; font-weight: 700;">{{ $row['to_location_name'] }}</td>
                                    <td style="font-weight: 700;">{{ number_format($row['qty']) }}</td>
                                    <td>{{ number_format($row['unit_cost'], 2) }}</td>
                                    <td style="font-weight: 700;">{{ number_format($row['total_value'], 0) }}</td>
                                    <td>{{ $row['status_label'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="3" style="text-align: left;">الإجمالي الكلي</th>
                                <th>{{ number_format($grandQty) }}</th>
                                <th></th>
                                <th>{{ number_format($grandValue, 0) }} د.ع</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                @endif
            </div>
        </div>
    </div>
</body>
</html>
