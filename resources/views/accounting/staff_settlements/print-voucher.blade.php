<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سند صرف رسمي #{{ $settlement->settlement_number }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            color: #212529;
            font-size: 13px;
        }
        .voucher-sheet {
            max-width: 900px;
            margin: 20px auto;
            background: #fff;
            padding: 35px;
            box-shadow: 0 0 15px rgba(0,0,0,0.08);
            border-radius: 8px;
            border: 2px solid #0d6efd;
        }
        @media print {
            body {
                background: #fff;
                margin: 0;
                padding: 0;
            }
            .voucher-sheet {
                box-shadow: none;
                margin: 0;
                width: 100%;
                max-width: 100%;
                padding: 15px;
                border: 2px solid #000;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
<div class="voucher-sheet">
    <!-- Toolbar -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print pb-2 border-bottom">
        <div>
            <button onclick="window.close()" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-times me-1"></i> إغلاق النافذة
            </button>
        </div>
        <div>
            <button onclick="window.print()" class="btn btn-success btn-sm px-4 shadow-sm fw-bold">
                <i class="fas fa-print me-1"></i> طباعة سند الصرف
            </button>
        </div>
    </div>

    <!-- Hospital Official Header -->
    <div class="row align-items-center mb-4 pb-3 border-bottom border-2 border-primary">
        <div class="col-7">
            <h4 class="fw-bold text-primary mb-1">مستشفى الكفاءات الأهلي</h4>
            <div class="text-muted small fw-semibold">المنظومة المالية المحاسبية - سند صرف نقدي رسمي (Payment Voucher)</div>
            <div class="text-muted small font-monospace">AL-KAFAAT HOSPITAL - OFFICIAL PAYMENT VOUCHER</div>
        </div>
        <div class="col-5 text-start">
            <div class="border border-2 border-primary rounded p-2 text-center bg-light">
                <div class="fw-bold small text-muted">رقم سند الصرف:</div>
                <div class="fw-bold fs-5 font-monospace text-danger">{{ $settlement->settlement_number }}</div>
                @if($settlement->journalEntry)
                    <div class="small font-monospace text-muted">رقم القيد: {{ $settlement->journalEntry->entry_number }}</div>
                @endif
                <div class="small text-muted">التاريخ: {{ $settlement->paid_at ? $settlement->paid_at->format('Y-m-d H:i') : now()->format('Y-m-d') }}</div>
            </div>
        </div>
    </div>

    <!-- Beneficiary Details Table -->
    <table class="table table-bordered mb-4">
        <tbody>
            <tr>
                <th class="bg-light" style="width: 160px;">المستفيد من الصرف:</th>
                <td class="fw-bold fs-6 text-dark">{{ $settlement->staff_name }}</td>
                <th class="bg-light" style="width: 140px;">الصفة / الفئة:</th>
                <td class="fw-semibold">{{ $settlement->staff_type === 'doctor' ? 'طبيب استشاري / جراح' : 'مساعد صالة العمليات والتخدير' }}</td>
            </tr>
            <tr>
                <th class="bg-light">المبلغ المدفوع رقماً:</th>
                <td class="fw-bold fs-5 font-monospace text-primary">{{ number_format($settlement->total_amount, 0) }} دينار عراقي</td>
                <th class="bg-light">حساب الصندوق الصارف:</th>
                <td class="fw-semibold">{{ $settlement->cashBoxAccount ? $settlement->cashBoxAccount->code.' - '.$settlement->cashBoxAccount->name : 'صندوق المقبوضات النقدية العامة (134111)' }}</td>
            </tr>
            <tr>
                <th class="bg-light">المبلغ كتابة (تفقيط):</th>
                <td colspan="3" class="fw-bold text-success fs-6">
                    فقط {{ \App\Services\Accounting\TafqeetService::inIraqiDinars((float)$settlement->total_amount) }} لا غير
                </td>
            </tr>
            <tr>
                <th class="bg-light">البيان وملاحظات السند:</th>
                <td colspan="3">
                    {{ $settlement->notes ?: 'صرف مستحقات أتعاب طبية عن ('.$settlement->items_count.') خدمات وعمليات مسددة بموجب هذه التسوية.' }}
                </td>
            </tr>
        </tbody>
    </table>

    <!-- Accounting Journal Entry Mirror -->
    <div class="mb-4">
        <h6 class="fw-bold text-dark border-bottom pb-1 mb-2 small"><i class="fas fa-balance-scale text-primary me-1"></i> القيد المحاسبي المزدوج في شجرة الحسابات:</h6>
        <table class="table table-bordered table-sm text-center mb-0 font-monospace" style="font-size: 12px;">
            <thead class="table-light">
                <tr>
                    <th class="text-start">الحساب المالي</th>
                    <th style="width: 130px;">مدين (Debit)</th>
                    <th style="width: 130px;">دائن (Credit)</th>
                    <th class="text-start">البيان التفصيلي</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="text-start fw-bold">23214 - دائنون قطاع خاص (أتعاب الأطباء)</td>
                    <td class="fw-bold text-primary">{{ number_format($settlement->total_amount, 0) }}</td>
                    <td>0.00</td>
                    <td class="text-start">إقفال مستحقات ({{ $settlement->staff_name }})</td>
                </tr>
                <tr>
                    <td class="text-start fw-bold">{{ $settlement->cashBoxAccount?->code ?? '134111' }} - {{ $settlement->cashBoxAccount?->name ?? 'نقدية بالصندوق' }}</td>
                    <td>0.00</td>
                    <td class="fw-bold text-danger">{{ number_format($settlement->total_amount, 0) }}</td>
                    <td class="text-start">خروج نقدية لصالح السند [{{ $settlement->settlement_number }}]</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Settlement Breakdown Items -->
    @if($settlement->items->isNotEmpty())
        <div class="mb-4">
            <h6 class="fw-bold text-dark border-bottom pb-1 mb-2 small"><i class="fas fa-list-check text-success me-1"></i> الخدمات المشمولة بهذا السند ({{ $settlement->items->count() }}):</h6>
            <table class="table table-bordered table-sm text-center mb-0" style="font-size: 11px;">
                <thead class="table-light">
                    <tr>
                        <th style="width: 30px;">#</th>
                        <th style="width: 80px;">التاريخ</th>
                        <th style="width: 75px;">رقم السجل</th>
                        <th class="text-start" style="width: 140px;">اسم المريض</th>
                        <th style="width: 70px;">التغطية</th>
                        <th style="width: 110px;">المبلغ (د.ع)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($settlement->items as $idx => $it)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td class="font-monospace">{{ $it->service_date ? $it->service_date->format('Y-m-d') : '-' }}</td>
                            <td class="font-monospace fw-bold">{{ $it->reference_number }}</td>
                            <td class="text-start fw-bold">{{ $it->patient_name ?? '-' }}</td>
                            <td>{{ $it->coverage_type === 'health_insurance' ? 'ضمان' : ($it->coverage_type === 'moi' ? 'أمن' : 'كاش') }}</td>
                            <td class="font-monospace fw-bold">{{ number_format($it->amount, 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <!-- Signatures Section -->
    <div class="row text-center mt-5 pt-3 border-top border-2 border-secondary">
        <div class="col-4">
            <div class="fw-bold mb-4">منظم السند / المحاسب</div>
            <div class="small text-muted">{{ $settlement->createdBy?->name ?? 'المحاسب المالي' }}</div>
            <div class="text-muted">...................................</div>
        </div>
        <div class="col-4">
            <div class="fw-bold mb-4">أمين الصندوق (الصارف)</div>
            <div class="small text-muted">{{ $settlement->paidBy?->name ?? 'الخزينة' }}</div>
            <div class="text-muted">...................................</div>
        </div>
        <div class="col-4">
            <div class="fw-bold mb-4">توقيع المستلم (الكادر الطبي)</div>
            <div class="small text-muted">{{ $settlement->staff_name }}</div>
            <div class="text-muted">...................................</div>
        </div>
    </div>
</div>
</body>
</html>
