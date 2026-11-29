<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف حساب ومستحقات - {{ $staffType === 'doctor' ? ($staff->user?->name ?? 'طبيب') : $staff->name }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            color: #212529;
            font-size: 13px;
        }
        .statement-sheet {
            max-width: 1050px;
            margin: 20px auto;
            background: #fff;
            padding: 35px;
            box-shadow: 0 0 15px rgba(0,0,0,0.08);
            border-radius: 8px;
        }
        @media print {
            body {
                background: #fff;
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
        }
    </style>
</head>
<body>
<div class="statement-sheet">
    <!-- Toolbar -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print pb-2 border-bottom">
        <div>
            <button onclick="window.close()" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-times me-1"></i> إغلاق النافذة
            </button>
        </div>
        <div>
            <button onclick="window.print()" class="btn btn-primary btn-sm px-4 shadow-sm">
                <i class="fas fa-print me-1"></i> طباعة كشف الحساب
            </button>
        </div>
    </div>

    <!-- Hospital Official Header -->
    <div class="row align-items-center mb-4 pb-3 border-bottom border-2 border-dark">
        <div class="col-8">
            <h4 class="fw-bold mb-1">مستشفى الكفاءات الأهلي</h4>
            <div class="text-muted small">قسم الحسابات والمالية - تدقيق مستحقات الكوادر الطبية</div>
            <div class="text-muted small font-monospace">AL-KAFAAT SPECIALIZED HOSPITAL - MEDICAL LEDGER</div>
        </div>
        <div class="col-4 text-start">
            <div class="border rounded p-2 text-center bg-light">
                <div class="fw-bold small text-muted">تاريخ الطباعة:</div>
                <div class="fw-bold font-monospace">{{ now()->format('Y-m-d H:i') }}</div>
                <div class="small text-muted mt-1">كشف للمراجعة والتدقيق فقط</div>
            </div>
        </div>
    </div>

    <!-- Staff Identity & Summary Box -->
    <div class="row g-3 mb-4 bg-light p-3 rounded border">
        <div class="col-md-6">
            <table class="table table-sm table-borderless mb-0">
                <tr>
                    <td class="text-muted" style="width: 120px;">اسم الكادر الطبي:</td>
                    <td class="fw-bold text-dark fs-6">
                        {{ $staffType === 'doctor' ? ($staff->user?->name ?? 'طبيب #'.$staff->id) : $staff->name }}
                    </td>
                </tr>
                <tr>
                    <td class="text-muted">الصفة / التخصص:</td>
                    <td class="fw-semibold">
                        @if($staffType === 'doctor')
                            {{ $staff->specialization ?? ($staff->department?->name ?? 'طبيب استشاري/جراح') }}
                        @else
                            {{ $staff->type === 'anesthesia' ? 'مساعد تخدير' : ($staff->type === 'theater_attendant' ? 'معين صالة / قابلة' : 'مساعد جراح') }}
                        @endif
                    </td>
                </tr>
            </table>
        </div>
        <div class="col-md-6">
            <div class="row g-2 text-center">
                <div class="col-4">
                    <div class="bg-white p-2 rounded border">
                        <div class="small text-muted">المستحق غير المسدد</div>
                        <div class="fw-bold text-warning-emphasis font-monospace fs-6">{{ number_format($unsettledAmount, 0) }}</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="bg-white p-2 rounded border">
                        <div class="small text-muted">المسدد سابقاً</div>
                        <div class="fw-bold text-success font-monospace fs-6">{{ number_format($settledAmount, 0) }}</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="bg-white p-2 rounded border">
                        <div class="small text-muted">إجمالي الحركات</div>
                        <div class="fw-bold text-dark font-monospace fs-6">{{ number_format($totalAmount, 0) }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Detail Table -->
    <table class="table table-bordered table-striped table-sm text-center align-middle mb-4" style="font-size: 12px;">
        <thead class="table-dark">
            <tr>
                <th style="width: 40px;">#</th>
                <th style="width: 90px;">التاريخ</th>
                <th style="width: 80px;">رقم السجل</th>
                <th class="text-start" style="width: 160px;">اسم المريض</th>
                <th class="text-start">الخدمة الطبية / الإجراء</th>
                <th style="width: 90px;">التغطية</th>
                <th style="width: 120px;">المستحق (د.ع)</th>
                <th style="width: 140px;">حالة السداد</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td class="font-monospace">{{ $item['service_date'] }}</td>
                    <td class="font-monospace fw-bold">{{ $item['reference_number'] }}</td>
                    <td class="text-start fw-bold">{{ $item['patient_name'] }}</td>
                    <td class="text-start">{{ $item['service_title'] }}</td>
                    <td>
                        @if($item['coverage_type'] === 'health_insurance')
                            ضمان صحي
                        @elseif($item['coverage_type'] === 'moi')
                            قوى الأمن
                        @else
                            نقدي (كاش)
                        @endif
                    </td>
                    <td class="font-monospace fw-bold">{{ number_format($item['amount'], 0) }}</td>
                    <td>
                        @if($item['is_settled'])
                            <span class="text-success fw-bold">مسدد [{{ $item['settlement_number'] }}]</span>
                        @else
                            <span class="text-warning-emphasis fw-bold">مستحق معلق</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="py-4 text-muted">لا توجد حركات مسجلة.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot class="table-secondary fw-bold">
            <tr>
                <td colspan="6" class="text-start ps-3">الإجمالي العام للحركات المعروضة:</td>
                <td class="font-monospace fs-6 text-primary">{{ number_format($totalAmount, 0) }} د.ع</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <!-- Signature Section -->
    <div class="row text-center mt-5 pt-4 border-top">
        <div class="col-4">
            <div class="fw-bold mb-4">مدقق الحسابات الطبية</div>
            <div class="text-muted">...................................</div>
        </div>
        <div class="col-4">
            <div class="fw-bold mb-4">أمين الصندوق / الخزينة</div>
            <div class="text-muted">...................................</div>
        </div>
        <div class="col-4">
            <div class="fw-bold mb-4">توقيع الكادر الطبي المستفيد</div>
            <div class="text-muted">...................................</div>
        </div>
    </div>
</div>
</body>
</html>
