<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $mode === 'balances' ? 'كشف الأرصدة التدرجي' : 'كشف الحساب والحركات التفصيلي' }} - {{ $account->code }} {{ $account->name }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            font-size: 13px;
        }
        .statement-sheet {
            max-width: 1080px;
            margin: 20px auto;
            background: #ffffff;
            padding: 32px;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.08);
            border-radius: 10px;
        }
        .table-custom thead th {
            background-color: #f1f5f9;
            color: #1e293b;
            font-weight: 700;
            border-bottom: 2px solid #cbd5e1;
            white-space: nowrap;
        }
        .tree-parent-row {
            background-color: #f8fafc;
            font-weight: 700;
        }
        @media print {
            body {
                background: #ffffff;
                margin: 0;
                padding: 0;
            }
            .statement-sheet {
                box-shadow: none;
                margin: 0;
                width: 100%;
                max-width: 100%;
                padding: 10px;
            }
            .no-print {
                display: none !important;
            }
            @page {
                size: A4 portrait;
                margin: 12mm;
            }
        }
    </style>
</head>
<body>
<div class="statement-sheet">
    <!-- Action Toolbar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 pb-3 border-bottom no-print">
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('accounting.chart.index') }}" class="btn btn-outline-secondary btn-sm rounded-3">
                <i class="fas fa-sitemap me-1"></i> العودة لشجرة الحسابات
            </a>
            <button onclick="window.close()" class="btn btn-outline-dark btn-sm rounded-3">
                <i class="fas fa-times me-1"></i> إغلاق
            </button>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('accounting.chart.statement', array_filter(['account' => $account->id, 'mode' => 'balances', 'from_date' => $fromDate, 'to_date' => $toDate])) }}"
               class="btn btn-sm rounded-3 {{ $mode === 'balances' ? 'btn-primary' : 'btn-outline-primary' }}">
                <i class="fas fa-layer-group me-1"></i> كشف الأرصدة التدرجي
            </a>
            <a href="{{ route('accounting.chart.statement', array_filter(['account' => $account->id, 'mode' => 'statement', 'from_date' => $fromDate, 'to_date' => $toDate])) }}"
               class="btn btn-sm rounded-3 {{ $mode === 'statement' ? 'btn-primary' : 'btn-outline-primary' }}">
                <i class="fas fa-list-alt me-1"></i> كشف الحركات التفصيلي
            </a>
            <a href="{{ route('accounting.chart.export-ledger', array_filter(['account' => $account->id, 'mode' => $mode, 'from_date' => $fromDate, 'to_date' => $toDate])) }}"
               class="btn btn-sm btn-success rounded-3">
                <i class="fas fa-file-excel me-1"></i> تصدير Excel
            </a>
            <button onclick="window.print()" class="btn btn-sm btn-dark rounded-3 px-3">
                <i class="fas fa-print me-1"></i> طباعة (A4)
            </button>
        </div>
    </div>

    <!-- Official Header -->
    <div class="text-center mb-3">
        <h4 class="fw-bold mb-1">مستشفى الكفائات الأهلي</h4>
        <div class="text-muted small">النظام المحاسبي الموحد العراقي</div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center border-top border-bottom py-2 mb-3 gap-2">
        <div>
            <span class="text-muted small">عنوان التقرير:</span>
            <span class="fw-bold fs-6 text-primary">
                {{ $mode === 'balances' ? 'كشف أرصدة الحسابات التدرجي (من الفرع إلى آخر مستوى)' : 'كشف حساب وحركات تفصيلي' }}
            </span>
        </div>
        <div class="small text-muted">
            تاريخ الطباعة: <strong class="font-monospace text-dark">{{ now()->format('Y-m-d H:i') }}</strong>
        </div>
    </div>

    <!-- Account & Period Metadata -->
    <div class="row g-2 bg-light rounded-3 p-3 border mb-4 small">
        <div class="col-md-3">
            <span class="text-muted d-block">كود الحساب / الأصل:</span>
            <strong class="font-monospace fs-6 text-primary">{{ $account->code }}</strong>
        </div>
        <div class="col-md-5">
            <span class="text-muted d-block">اسم الحساب / الفرع:</span>
            <strong class="fs-6 text-dark">{{ $account->name }}</strong>
        </div>
        <div class="col-md-2">
            <span class="text-muted d-block">الطبيعة:</span>
            <strong>{{ $account->nature === 'debit' ? 'مدين' : 'دائن' }}</strong>
        </div>
        <div class="col-md-2">
            <span class="text-muted d-block">الفترة الزمنية:</span>
            <strong class="font-monospace">
                @if($fromDate || $toDate)
                    {{ $fromDate ?: 'البداية' }} ← {{ $toDate ?: 'اليوم' }}
                @else
                    كافة الفترات
                @endif
            </strong>
        </div>
    </div>

    <!-- Summary KPI Cards -->
    <div class="row g-2 mb-4 text-center">
        <div class="col-6 col-md-3">
            <div class="border rounded-3 p-2 bg-white">
                <div class="text-muted small">رصيد أول المدة</div>
                <div class="fw-bold font-monospace fs-6 text-secondary">{{ number_format($summary['opening_balance'], 2) }} د.ع</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="border rounded-3 p-2 bg-white">
                <div class="text-muted small">إجمالي المدين</div>
                <div class="fw-bold font-monospace fs-6 text-dark">{{ number_format($summary['period_debit'], 2) }} د.ع</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="border rounded-3 p-2 bg-white">
                <div class="text-muted small">إجمالي الدائن</div>
                <div class="fw-bold font-monospace fs-6 text-dark">{{ number_format($summary['period_credit'], 2) }} د.ع</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="border border-primary border-opacity-50 rounded-3 p-2 bg-primary bg-opacity-10">
                <div class="text-primary small fw-semibold">الرصيد الختامي</div>
                <div class="fw-bold font-monospace fs-6 text-primary">{{ number_format($summary['closing_balance'], 2) }} د.ع</div>
            </div>
        </div>
    </div>

    @if($mode === 'balances')
        <!-- Hierarchical Subtree Balances Table -->
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle table-custom mb-0">
                <thead>
                    <tr>
                        <th>كود الحساب</th>
                        <th>اسم الحساب (التدرج الشجري)</th>
                        <th class="text-center">المستوى</th>
                        <th class="text-center">النوع</th>
                        <th class="text-end">رصيد أول المدة</th>
                        <th class="text-end">إجمالي المدين</th>
                        <th class="text-end">إجمالي الدائن</th>
                        <th class="text-end">الرصيد الختامي</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($subtreeData['rows'] as $row)
                        <tr class="{{ $row['has_children'] ? 'tree-parent-row' : '' }}">
                            <td class="font-monospace fw-bold text-primary">{{ $row['code'] }}</td>
                            <td style="padding-right: {{ 10 + ((int) $row['depth'] * 20) }}px;">
                                @if($row['depth'] > 0)
                                    <span class="text-muted me-1">↳</span>
                                @endif
                                {{ $row['name'] }}
                            </td>
                            <td class="text-center">{{ $row['level'] }}</td>
                            <td class="text-center small">
                                @if($row['has_children'])
                                    <span class="badge bg-primary bg-opacity-10 text-primary border">أصل ({{ $row['children_count'] }})</span>
                                @elseif($row['is_postable'])
                                    <span class="badge bg-success bg-opacity-10 text-success border">فرع نهائي</span>
                                @else
                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border">تجميعي</span>
                                @endif
                            </td>
                            <td class="text-end font-monospace">{{ number_format($row['opening_balance'], 2) }}</td>
                            <td class="text-end font-monospace">{{ number_format($row['period_debit'], 2) }}</td>
                            <td class="text-end font-monospace">{{ number_format($row['period_credit'], 2) }}</td>
                            <td class="text-end font-monospace fw-bold text-primary">{{ number_format($row['closing_balance'], 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">لا توجد حسابات تابعة للعرض.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <!-- Detailed Chronological Statement Table -->
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle table-custom mb-0">
                <thead>
                    <tr>
                        <th>رقم القيد</th>
                        <th>التاريخ</th>
                        <th>الفرع</th>
                        <th>البيان / الوصف</th>
                        <th>مركز التكلفة</th>
                        <th class="text-end">مدين (د.ع)</th>
                        <th class="text-end">دائن (د.ع)</th>
                        <th class="text-end">الرصيد التراكمي</th>
                    </tr>
                </thead>
                <tbody>
                    @if($fromDate || (float) $statementData['opening_balance'] != 0.0)
                        <tr class="table-light fw-semibold">
                            <td class="text-center">-</td>
                            <td class="font-monospace">{{ $fromDate ?: '-' }}</td>
                            <td class="font-monospace">{{ $account->code }}</td>
                            <td colspan="2">رصيد أول المدة (ما قبل الفترة المحددة)</td>
                            <td class="text-end font-monospace">-</td>
                            <td class="text-end font-monospace">-</td>
                            <td class="text-end font-monospace fw-bold">{{ number_format($statementData['opening_balance'], 2) }}</td>
                        </tr>
                    @endif

                    @forelse($statementData['lines'] as $line)
                        <tr>
                            <td class="font-monospace fw-semibold">{{ $line['entry_number'] }}</td>
                            <td class="font-monospace">{{ $line['date'] }}</td>
                            <td class="small">
                                <span class="font-monospace fw-bold">{{ $line['account_code'] }}</span>
                                <span class="text-muted d-block" style="font-size: 11px;">{{ $line['account_name'] }}</span>
                            </td>
                            <td>{{ $line['description'] }}</td>
                            <td class="small text-muted">{{ $line['cost_center'] }}</td>
                            <td class="text-end font-monospace text-dark">{{ $line['debit'] > 0 ? number_format($line['debit'], 2) : '-' }}</td>
                            <td class="text-end font-monospace text-dark">{{ $line['credit'] > 0 ? number_format($line['credit'], 2) : '-' }}</td>
                            <td class="text-end font-monospace fw-bold text-primary">{{ number_format($line['running_balance'], 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">لا توجد حركات محاسبية مسجلة خلال هذه الفترة.</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="5" class="text-end">إجمالي الحركات والرصيد الختامي:</td>
                        <td class="text-end font-monospace">{{ number_format($statementData['period_debit'], 2) }}</td>
                        <td class="text-end font-monospace">{{ number_format($statementData['period_credit'], 2) }}</td>
                        <td class="text-end font-monospace text-primary">{{ number_format($statementData['closing_balance'], 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif

    <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top small text-muted">
        <span>أعدّ التقرير: {{ auth()->user()->name ?? 'النظام المحاسبي' }}</span>
        <span>مستشفى الكفائات الأهلي — تقرير صادر آلياً من شجرة الحسابات</span>
    </div>
</div>
</body>
</html>
