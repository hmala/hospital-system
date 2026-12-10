<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف الوصولات الملغاة والمسترجعة - كاشير العمليات</title>
    @include('statistics.partials.official-print-styles')
    <style>
        .no-print { max-width: 210mm !important; }
        .sheet-container { max-width: 210mm !important; }
        .report-page { width: 210mm !important; min-height: 290mm !important; padding: 10mm 12mm !important; }
        .sec-card { overflow: visible !important; }
        .clean-table { font-size: 10px !important; width: 100%; table-layout: auto; }
        .clean-table th, .clean-table td { padding: 5px 6px !important; text-align: center; }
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
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 7px 10px;
            background: #f8fafc;
            text-align: center;
        }
        .kpi-box .kpi-lbl { font-size: 9.5px; color: #475569; font-weight: 700; display: block; }
        .kpi-box .kpi-val { font-size: 14px; color: #0f172a; font-weight: 900; }
        @media print {
            @page { size: A4 portrait !important; margin: 8mm 10mm !important; }
            .sheet-container { width: 100% !important; max-width: none !important; }
            .report-page { width: 100% !important; min-height: 270mm !important; padding: 0 !important; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div style="font-weight: 800; color: #005a9c;">
            <i class="fas fa-ban"></i> معاينة الطباعة الرسمية — كشف الوصولات الملغاة والمسترجعة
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
                    'reportTitle' => 'كشف الوصولات الملغاة والمسترجعة — كاشير العمليات',
                    'reportTitleEn' => 'Surgery Cashier Voided & Refunded Receipts Report',
                    'reportIcon' => 'fa-ban',
                    'issueDate' => now()->format('Y/m/d'),
                    'issueNumber' => 'SRG-VOID-' . now()->format('Ymd'),
                ])

                <div style="font-size: 10.5px; color: #334155; margin-bottom: 10px; display: flex; justify-content: space-between; border-bottom: 1px dashed #cbd5e1; padding-bottom: 6px;">
                    <span><strong>النطاق الزمني:</strong> {{ $periodLabel }}</span>
                    <span><strong>تاريخ الطباعة:</strong> {{ now()->format('Y/m/d H:i') }}</span>
                </div>

                <div class="kpi-strip">
                    <div class="kpi-box">
                        <span class="kpi-lbl">عدد السجلات</span>
                        <span class="kpi-val">{{ number_format($voidedLogs->count()) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">إجمالي المبالغ المسترجعة / الملغاة</span>
                        <span class="kpi-val" style="color: #dc2626;">{{ number_format($totalAmount, 0) }} د.ع</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">حالات الاسترجاع المالي</span>
                        <span class="kpi-val" style="color: #0284c7;">
                            {{ number_format($voidedLogs->whereIn('void_type', ['refund', 'partial_refund', 'discount_refund'])->count()) }}
                        </span>
                    </div>
                </div>

                <div class="sec-card">
                    <div class="sec-head">
                        <span><i class="fas fa-list-alt"></i> تفاصيل الوصولات الملغاة والمسترجعة</span>
                    </div>
                    <table class="clean-table">
                        <thead>
                            <tr>
                                <th style="width: 35px;">#</th>
                                <th>رقم الإيصال</th>
                                <th style="text-align: right;">اسم المريض</th>
                                <th>العملية</th>
                                <th>نوع الإجراء</th>
                                <th>المبلغ (د.ع)</th>
                                <th style="text-align: right;">السبب</th>
                                <th>بواسطة</th>
                                <th>التاريخ والوقت</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($voidedLogs as $idx => $vLog)
                                @php
                                    $vPatientName = $vLog->patient?->user?->name ?? 'غير محدد';
                                    $vByName = $vLog->voidedBy?->name ?? 'غير محدد';
                                    $vTypeLabel = match($vLog->void_type) {
                                        'discount_refund' => 'خصم طبيب',
                                        'partial_refund' => 'استرجاع جزئي',
                                        'rebill' => 'إعادة فتح',
                                        default => 'إلغاء كامل',
                                    };
                                @endphp
                                <tr>
                                    <td>{{ $idx + 1 }}</td>
                                    <td style="font-weight: 700;">{{ $vLog->receipt_number }}</td>
                                    <td style="text-align: right; font-weight: 600;">{{ $vPatientName }}</td>
                                    <td>{{ $vLog->payment?->surgery_id ? ('#' . $vLog->payment->surgery_id) : '-' }}</td>
                                    <td>{{ $vTypeLabel }}</td>
                                    <td style="font-weight: 800; color: #dc2626;">{{ number_format($vLog->amount, 0) }}</td>
                                    <td style="text-align: right;">{{ $vLog->void_reason ?: '-' }}</td>
                                    <td>{{ $vByName }}</td>
                                    <td dir="ltr">{{ $vLog->created_at?->format('Y/m/d H:i') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9">لا توجد وصولات ملغاة أو مسترجعة في النطاق المحدد</td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if($voidedLogs->isNotEmpty())
                            <tfoot>
                                <tr style="background: #f1f5f9; font-weight: 800;">
                                    <td colspan="5" style="text-align: right;">الإجمالي الكلي</td>
                                    <td style="color: #dc2626;">{{ number_format($totalAmount, 0) }} د.ع</td>
                                    <td colspan="3"></td>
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
