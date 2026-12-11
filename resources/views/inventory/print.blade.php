<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير موجودات المخزن</title>
    @include('statistics.partials.official-print-styles')
    <style>
        .sec-card { overflow: visible !important; border: 1.5px solid #64748b !important; border-radius: 6px !important; }
        .sec-head { border-bottom: 1.5px solid #64748b !important; background: #e2e8f0 !important; color: #0f172a !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .clean-table { font-size: 9.5px !important; width: 100% !important; border-collapse: collapse !important; table-layout: auto; }
        .clean-table th, .clean-table td { padding: 4px 5px !important; text-align: center; border: 1px solid #64748b !important; overflow-wrap: anywhere; }
        .clean-table th { background: #e2e8f0 !important; color: #0f172a !important; font-weight: 800; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .clean-table tbody tr:nth-child(even) { background: #f8fafc; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .clean-table thead { display: table-header-group; }
        .clean-table tfoot { display: table-row-group !important; }
        .clean-table tbody tr { break-inside: avoid; page-break-inside: avoid; }
        .clean-table tfoot tr { break-inside: avoid; page-break-inside: avoid; }
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            margin-bottom: 12px;
        }
        .kpi-box {
            border: 1.5px solid #64748b;
            border-radius: 6px;
            padding: 7px 10px;
            background: #f8fafc;
            text-align: center;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .kpi-box .kpi-lbl { font-size: 9.5px; color: #475569; font-weight: 700; display: block; }
        .kpi-box .kpi-val { font-size: 14px; color: #0f172a; font-weight: 900; }
        @media print {
            @page { size: A4 portrait !important; margin: 18mm 10mm 18mm 10mm !important; }
            .report-page { width: 100% !important; max-width: 100% !important; padding: 0 !important; border: none !important; box-shadow: none !important; }
        }
    </style>
</head>
<body>
    @php
        $grandQty = 0;
        $grandValue = 0.0;
        foreach ($products as $pItem) {
            $grandQty += (int) $pItem->stockBatches->sum('current_qty');
            $grandValue += (float) $pItem->stockBatches->sum(fn ($b) => (float) $b->current_qty * (float) $b->cost_price);
        }
    @endphp

    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-boxes"></i> معاينة الطباعة الرسمية — تقرير موجودات المخزن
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
                    'reportTitle' => 'تقرير موجودات وأرصدة المخزن',
                    'reportTitleEn' => 'Warehouse Inventory Holdings Report',
                    'reportIcon' => 'fa-boxes',
                    'issueDate' => now()->format('Y/m/d'),
                    'issueNumber' => 'INV-' . now()->format('Ymd'),
                ])

                <div style="font-size: 10.5px; color: #334155; margin-bottom: 10px; display: flex; justify-content: space-between; border-bottom: 1px dashed #cbd5e1; padding-bottom: 6px;">
                    <span><strong>المخزن / الموقع:</strong> {{ $selectedLocation?->name ?? 'جميع المخازن' }}</span>
                    <span><strong>تاريخ الجرد:</strong> {{ now()->format('Y/m/d H:i') }}</span>
                </div>

                <div class="kpi-strip">
                    <div class="kpi-box">
                        <span class="kpi-lbl">عدد المواد</span>
                        <span class="kpi-val">{{ number_format($products->count()) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">إجمالي الكميات المتوفرة</span>
                        <span class="kpi-val" style="color: #0284c7;">{{ number_format($grandQty) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">إجمالي القيمة التقديرية</span>
                        <span class="kpi-val" style="color: #15803d;">{{ number_format($grandValue, 0) }} د.ع</span>
                    </div>
                </div>

                <div class="sec-card">
                    <div class="sec-head">
                        <span><i class="fas fa-clipboard-list"></i> جرد موجودات المخزن</span>
                    </div>
                    <table class="clean-table">
                        <thead>
                            <tr>
                                <th style="width: 5%;">#</th>
                                <th style="width: 12%;">الكود</th>
                                <th style="width: 35%; text-align: right;">اسم المادة</th>
                                <th style="width: 11%;">الوحدة</th>
                                <th style="width: 11%;">الدفعات الفعالة</th>
                                <th style="width: 12%;">الكمية المتوفرة</th>
                                <th style="width: 14%;">القيمة (د.ع)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($products as $idx => $product)
                                @php
                                    $qty = (int) $product->stockBatches->sum('current_qty');
                                    $activeBatches = $product->stockBatches->where('current_qty', '>', 0)->count();
                                    $val = (float) $product->stockBatches->sum(fn ($b) => (float) $b->current_qty * (float) $b->cost_price);
                                @endphp
                                <tr>
                                    <td>{{ $idx + 1 }}</td>
                                    <td style="font-family: monospace;">{{ $product->code ?: '-' }}</td>
                                    <td style="text-align: right; font-weight: 700;">{{ $product->name }}</td>
                                    <td>{{ $product->unit ?: '-' }}</td>
                                    <td>{{ $activeBatches }}</td>
                                    <td style="font-weight: 800; color: {{ $qty > 0 ? '#0f172a' : '#dc2626' }};">{{ number_format($qty) }}</td>
                                    <td style="font-weight: 700; color: #15803d;">{{ number_format($val, 0) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7">لا توجد مواد مطابقة في المخزن المحدد</td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if($products->isNotEmpty())
                            <tfoot>
                                <tr style="background: #f1f5f9; font-weight: 800;">
                                    <td colspan="5" style="text-align: right;">الإجمالي الكلي</td>
                                    <td style="color: #0284c7;">{{ number_format($grandQty) }}</td>
                                    <td style="color: #15803d;">{{ number_format($grandValue, 0) }} د.ع</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>

                @include('statistics.partials.official-footer', ['hospital' => $hospital])
            </div>
        </div>
    </div>
</body>
</html>
