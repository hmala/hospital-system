<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سند إرجاع مواد للمجهز - {{ $supplierReturn->return_number }}</title>
    @include('statistics.partials.official-print-styles')
    <style>
        .clean-table { font-size: 10.5px !important; width: 100% !important; border-collapse: collapse !important; }
        .clean-table th, .clean-table td { padding: 5px 7px !important; text-align: center; border: 1px solid #64748b !important; }
        .clean-table th { background: #e2e8f0 !important; color: #0f172a !important; font-weight: 800; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .clean-table thead { display: table-header-group; }
        .clean-table tfoot { display: table-row-group !important; }
        .meta-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 6px 14px; margin-bottom: 12px; font-size: 11px; border: 1px solid #cbd5e1; padding: 8px 10px; border-radius: 6px; background: #f8fafc; }
        @media print {
            @page { size: A4 portrait !important; margin: 18mm 10mm 18mm 10mm !important; }
            .report-page { width: 100% !important; max-width: 100% !important; padding: 0 !important; border: none !important; box-shadow: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-reply-all"></i> معاينة الطباعة — سند إرجاع مواد للمجهز
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-print"><i class="fas fa-print"></i> طباعة السند</button>
            <button onclick="window.close()" class="btn btn-back"><i class="fas fa-times"></i> إغلاق</button>
        </div>
    </div>

    <div class="sheet-container">
        <div class="report-page">
            <div class="report-content-wrapper">
                @include('statistics.partials.official-header', [
                    'hospital' => $hospital,
                    'reportTitle' => 'سند إرجاع مواد من المخزن الرئيسي إلى المجهز',
                    'reportTitleEn' => 'Supplier Return Voucher',
                    'reportIcon' => 'fa-reply-all',
                    'issueDate' => $supplierReturn->return_date?->format('Y/m/d') ?? now()->format('Y/m/d'),
                    'issueNumber' => $supplierReturn->return_number,
                ])

                <div class="meta-grid">
                    <div><strong>رقم السند:</strong> {{ $supplierReturn->return_number }}</div>
                    <div><strong>تاريخ الإرجاع:</strong> {{ $supplierReturn->return_date?->format('Y/m/d') }}</div>
                    <div><strong>اسم المجهز:</strong> {{ $supplierReturn->supplier?->name ?? '-' }}</div>
                    <div><strong>المخزن المصدر:</strong> {{ $supplierReturn->location?->name ?? '-' }}</div>
                    <div><strong>فاتورة الشراء المرتبطة:</strong> {{ $supplierReturn->purchase?->invoice_number ?? '-' }}</div>
                    <div><strong>الموظف المسؤول:</strong> {{ $supplierReturn->user?->name ?? '-' }}</div>
                    @if($supplierReturn->reason)
                        <div style="grid-column: span 2;"><strong>سبب الإرجاع:</strong> {{ $supplierReturn->reason }}</div>
                    @endif
                </div>

                <table class="clean-table">
                    <thead>
                        <tr>
                            <th style="width: 6%">#</th>
                            <th style="width: 38%">اسم المادة</th>
                            <th style="width: 16%">تاريخ الصلاحية</th>
                            <th style="width: 12%">العدد</th>
                            <th style="width: 14%">سعر الوحدة</th>
                            <th style="width: 14%">المجموع</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($supplierReturn->items as $item)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td style="text-align: right; font-weight: 600;">{{ $item->product?->name ?? '-' }}</td>
                                <td>{{ $item->stockBatch?->expiry_date ? \Carbon\Carbon::parse($item->stockBatch->expiry_date)->format('Y-m-d') : '-' }}</td>
                                <td style="font-weight: 700;">{{ number_format($item->qty) }}</td>
                                <td>{{ number_format((float) $item->unit_cost, 2) }}</td>
                                <td style="font-weight: 700;">{{ number_format((float) $item->subtotal, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3" style="text-align: left;">الإجمالي الكلي</th>
                            <th>{{ number_format($supplierReturn->items->sum('qty')) }}</th>
                            <th></th>
                            <th>{{ number_format((float) $supplierReturn->total_amount, 2) }} د.ع</th>
                        </tr>
                    </tfoot>
                </table>

                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 32px; text-align: center; font-size: 11px;">
                    <div><strong>أمين المخزن الرئيسي</strong><br><br>....................</div>
                    <div><strong>مندوب المجهز المستلم</strong><br><br>....................</div>
                    <div><strong>المدقق / الحسابات</strong><br><br>....................</div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
