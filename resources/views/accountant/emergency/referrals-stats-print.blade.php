<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إحصائية تحويلات الطوارئ للعمليات والرقود</title>
    @include('statistics.partials.official-print-styles')
    <style>
        .no-print { max-width: 210mm !important; }
        .sheet-container { max-width: 210mm !important; }
        .report-page { width: 210mm !important; min-height: 290mm !important; padding: 10mm 12mm !important; }
        .sec-card { overflow: visible !important; }
        .clean-table { font-size: 10.5px !important; width: 100%; table-layout: auto; }
        .clean-table th, .clean-table td { padding: 5px 6px !important; text-align: center; }
        .clean-table thead { display: table-header-group; }
        .clean-table tfoot { display: table-row-group !important; }
        .clean-table tbody tr { break-inside: avoid; page-break-inside: avoid; }
        .clean-table tfoot tr { break-inside: avoid; page-break-inside: avoid; }
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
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
        .kpi-box .kpi-val { font-size: 15px; color: #0f172a; font-weight: 900; }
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
            <i class="fas fa-exchange-alt"></i> معاينة الطباعة الرسمية — إحصائية تحويلات الطوارئ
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
                    'reportTitle' => 'إحصائية تحويلات الطوارئ للعمليات والرقود',
                    'reportTitleEn' => 'Emergency Referrals to Surgery & Admission Statistics',
                    'reportIcon' => 'fa-exchange-alt',
                    'issueDate' => now()->format('Y/m/d'),
                    'issueNumber' => 'EMG-REF-' . now()->format('Ymd'),
                ])

                <div style="font-size: 10.5px; color: #334155; margin-bottom: 10px; display: flex; justify-content: space-between; border-bottom: 1px dashed #cbd5e1; padding-bottom: 6px;">
                    <span><strong>الفترة:</strong> من {{ $fromDate }} إلى {{ $toDate }}</span>
                    <span>
                        <strong>جهة التحويل:</strong>
                        {{ $destination === 'surgery' ? 'العمليات فقط' : ($destination === 'admission' ? 'الرقود فقط' : 'الكل (عمليات + رقود)') }}
                    </span>
                </div>

                <div class="kpi-strip">
                    <div class="kpi-box">
                        <span class="kpi-lbl">إجمالي حالات الطوارئ</span>
                        <span class="kpi-val">{{ number_format($totalEmergencyCases) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">محوّل للعمليات</span>
                        <span class="kpi-val" style="color: #1d4ed8;">{{ number_format($totalSurgeryReferrals) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">محوّل للرقود</span>
                        <span class="kpi-val" style="color: #0284c7;">{{ number_format($totalAdmissionReferrals) }}</span>
                    </div>
                    <div class="kpi-box">
                        <span class="kpi-lbl">إجمالي المحولين</span>
                        <span class="kpi-val" style="color: #15803d;">
                            {{ number_format($totalReferredCases) }}
                            ({{ $totalEmergencyCases > 0 ? round(($totalReferredCases / $totalEmergencyCases) * 100, 1) : 0 }}%)
                        </span>
                    </div>
                </div>

                <div class="sec-card">
                    <div class="sec-head">
                        <span><i class="fas fa-user-md"></i> ملخص التحويلات حسب كل طبيب</span>
                    </div>
                    <table class="clean-table">
                        <thead>
                            <tr>
                                <th style="width: 40px;">#</th>
                                <th style="text-align: right;">اسم الطبيب</th>
                                <th>إجمالي الحالات</th>
                                <th>محوّل للعمليات</th>
                                <th>محوّل للرقود</th>
                                <th>إجمالي المحولين</th>
                                <th>نسبة التحويل</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($doctorStats as $idx => $row)
                                <tr>
                                    <td>{{ $idx + 1 }}</td>
                                    <td style="text-align: right; font-weight: 700;">{{ $row['doctor_name'] }}</td>
                                    <td>{{ $row['total_cases'] }}</td>
                                    <td style="font-weight: 700; color: #1d4ed8;">{{ $row['surgery_count'] }}</td>
                                    <td style="font-weight: 700; color: #0284c7;">{{ $row['admission_count'] }}</td>
                                    <td style="font-weight: 800; color: #15803d;">{{ $row['referred_total'] }}</td>
                                    <td>{{ $row['referral_rate'] }}%</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7">لا توجد بيانات في الفترة المحددة</td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if($doctorStats->isNotEmpty())
                            <tfoot>
                                <tr style="background: #f1f5f9; font-weight: 800;">
                                    <td colspan="2" style="text-align: right;">الإجمالي الكلي</td>
                                    <td>{{ $doctorStats->sum('total_cases') }}</td>
                                    <td style="color: #1d4ed8;">{{ $doctorStats->sum('surgery_count') }}</td>
                                    <td style="color: #0284c7;">{{ $doctorStats->sum('admission_count') }}</td>
                                    <td style="color: #15803d;">{{ $doctorStats->sum('referred_total') }}</td>
                                    <td>
                                        @php $sumCases = $doctorStats->sum('total_cases'); @endphp
                                        {{ $sumCases > 0 ? round(($doctorStats->sum('referred_total') / $sumCases) * 100, 1) : 0 }}%
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>

                <div class="sec-card" style="margin-top: 10px;">
                    <div class="sec-head">
                        <span><i class="fas fa-list-ul"></i> تفاصيل الحالات المحولة ({{ $referredCases->count() }})</span>
                    </div>
                    <table class="clean-table">
                        <thead>
                            <tr>
                                <th style="width: 55px;">الحالة</th>
                                <th style="text-align: right;">اسم المريض</th>
                                <th style="text-align: right;">طبيب الطوارئ</th>
                                <th>جهة التحويل</th>
                                <th style="text-align: right;">التشخيص / الأعراض</th>
                                <th>التاريخ</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($referredCases as $case)
                                <tr>
                                    <td>#{{ $case->id }}</td>
                                    <td style="text-align: right; font-weight: 600;">{{ $case->patient_name }}</td>
                                    <td style="text-align: right;">{{ $case->doctor?->user?->name ?? 'بدون طبيب محدد' }}</td>
                                    <td>
                                        {{ collect([$case->requires_surgery ? 'عمليات' : null, $case->requires_admission ? 'رقود' : null])->filter()->implode(' + ') }}
                                    </td>
                                    <td style="text-align: right;">{{ $case->diagnosis ?: ($case->symptoms ?: '-') }}</td>
                                    <td>{{ $case->created_at?->format('Y/m/d H:i') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">لا توجد حالات محولة ضمن الفلاتر الحالية</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @include('statistics.partials.official-footer', ['hospital' => $hospital])
            </div>
        </div>
    </div>
</body>
</html>
