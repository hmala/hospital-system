<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير استلام المواد من المجهزين</title>
    @include('statistics.partials.official-print-styles')
    <style>
        .clean-table { font-size: 9.5px !important; width: 100% !important; border-collapse: collapse !important; margin-bottom: 10px; }
        .clean-table th, .clean-table td { padding: 4px 6px !important; text-align: center; border: 1px solid #64748b !important; overflow-wrap: anywhere; }
        .clean-table th { background: #e2e8f0 !important; color: #0f172a !important; font-weight: 800; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .clean-table thead { display: table-header-group; }
        .clean-table tfoot { display: table-row-group !important; }
        .clean-table tbody tr { break-inside: avoid; page-break-inside: avoid; }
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
    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-truck-loading"></i> معاينة الطباعة — تقرير استلام المواد من المجهزين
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
                    'reportTitle' => 'تقرير استلام المواد من المجهزين',
                    'reportTitleEn' => 'Suppliers Materials Receipt Report',
                    'reportIcon' => 'fa-truck-loading',
                    'issueDate' => now()->format('Y/m/d'),
                    'issueNumber' => 'REC-' . now()->format('Ymd'),
                ])

                <div style="font-size: 10.5px; color: #334155; margin-bottom: 10px; display: flex; justify-content: space-between; border-bottom: 1px dashed #cbd5e1; padding-bottom: 6px;">
                    <span>
                        <strong>النطاق:</strong>
                        {{ $mode === 'single_supplier' ? ('مجهز: ' . ($selectedSupplier?->name ?? 'غير محدد')) : 'جميع المجهزين' }}
                    </span>
                    <span><strong>الفترة:</strong> {{ $fromDate }} إلى {{ $toDate }}</span>
                </div>

                <div class="kpi-strip">
                    <div class="kpi-box">
                        <span class="kpi-lbl">عدد الفواتير</span>
                        <span class="kpi-val">{{ number_format($grandInvoices) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">إجمالي الكميات المستلمة</span>
                        <span class="kpi-val">{{ number_format($grandQty) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">إجمالي المبلغ</span>
                        <span class="kpi-val">{{ number_format($grandAmount, 0) }} د.ع</span>
                    </div>
                </div>

                @if($mode === 'all_suppliers' && $supplierSummaries->isNotEmpty())
                    <table class="clean-table">
                        <thead>
                            <tr>
                                <th style="width: 6%">#</th>
                                <th style="width: 40%">المجهز</th>
                                <th style="width: 14%">عدد الفواتير</th>
                                <th style="width: 18%">إجمالي العدد</th>
                                <th style="width: 22%">إجمالي القيمة</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($supplierSummaries as $sum)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td style="text-align: right; font-weight: 700;">{{ $sum['supplier_name'] }}</td>
                                    <td>{{ number_format($sum['invoices_count']) }}</td>
                                    <td style="font-weight: 700;">{{ number_format($sum['total_qty']) }}</td>
                                    <td style="font-weight: 700;">{{ number_format($sum['total_amount'], 0) }} د.ع</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif

                <table class="clean-table">
                    <thead>
                        <tr>
                            <th style="width: 5%">#</th>
                            <th style="width: 12%">التاريخ</th>
                            <th style="width: 12%">الفاتورة</th>
                            @if($mode === 'all_suppliers')
                                <th style="width: 18%">المجهز</th>
                            @endif
                            <th style="width: {{ $mode === 'all_suppliers' ? '23%' : '35%' }}">المادة</th>
                            <th style="width: 8%">العدد</th>
                            <th style="width: 10%">السعر</th>
                            <th style="width: 12%">المجموع</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($itemRows as $row)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $row['received_at']?->format('Y-m-d') }}</td>
                                <td>{{ $row['invoice_number'] }}</td>
                                @if($mode === 'all_suppliers')
                                    <td style="text-align: right;">{{ $row['supplier_name'] }}</td>
                                @endif
                                <td style="text-align: right; font-weight: 700;">{{ $row['product_name'] }}</td>
                                <td style="font-weight: 700;">{{ number_format($row['qty']) }}</td>
                                <td>{{ number_format($row['unit_cost'], 2) }}</td>
                                <td style="font-weight: 700;">{{ number_format($row['subtotal'], 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="{{ $mode === 'all_suppliers' ? 5 : 4 }}" style="text-align: left;">الإجمالي الكلي</th>
                            <th>{{ number_format($grandQty) }}</th>
                            <th></th>
                            <th>{{ number_format($grandAmount, 0) }} د.ع</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
