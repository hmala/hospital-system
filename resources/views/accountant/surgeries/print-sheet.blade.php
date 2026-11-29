<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>شيت تصفية العملية الجراحية #{{ $surgery->id }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            color: #212529;
            font-size: 13px;
        }
        .print-sheet {
            max-width: 960px;
            margin: 20px auto;
            background: #fff;
            padding: 30px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            border-radius: 6px;
        }
        @media print {
            body {
                background: #fff;
                margin: 0;
                padding: 0;
            }
            .print-sheet {
                box-shadow: none;
                margin: 0;
                width: 100%;
                max-width: 100%;
                padding: 15px;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
<div class="print-sheet">
    <!-- Toolbar (No Print) -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print pb-2 border-bottom">
        <div>
            <a href="{{ route('accountant.surgeries.review', $surgery->id) }}" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-right me-1"></i> العودة لشيت التصفية
            </a>
        </div>
        <div>
            <button onclick="window.print()" class="btn btn-primary btn-sm px-4 shadow-sm">
                <i class="fas fa-print me-1"></i> طباعة الشيت
            </button>
        </div>
    </div>

    <!-- Hospital Header -->
    <div class="row align-items-center mb-4 pb-3 border-bottom border-2 border-dark">
        <div class="col-8">
            <h4 class="fw-bold mb-1">مستشفى الفيحاء الأهلي الجراحي</h4>
            <div class="text-muted small">قسم الحسابات والمالية — شيت تصفية واحتساب العمليات الجراحية</div>
            <div class="small mt-1">
                رقم الشيت المالي: <strong>#SET-{{ $surgery->settlement?->id ?? $surgery->id }}</strong> |
                تاريخ التسوية: <strong>{{ $surgery->settlement?->settled_at ? \Carbon\Carbon::parse($surgery->settlement->settled_at)->format('Y-m-d H:i') : now()->format('Y-m-d H:i') }}</strong>
            </div>
        </div>
        <div class="col-4 text-start">
            <div class="border p-2 rounded text-center bg-light">
                <div class="small fw-bold">رقم العملية الجراحية</div>
                <div class="fs-4 fw-bold text-primary">#{{ $surgery->id }}</div>
            </div>
        </div>
    </div>

    <!-- Patient & Surgery Info -->
    <div class="row g-2 mb-3 bg-light p-3 rounded border small">
        <div class="col-4">
            <span class="text-muted">اسم المريض:</span>
            <strong>{{ $surgery->patient?->user?->name ?? 'غير محدد' }}</strong>
        </div>
        <div class="col-4">
            <span class="text-muted">رقم الهوية / الإضبارة:</span>
            <strong>{{ $surgery->patient?->national_id ?? $surgery->patient?->medical_number ?? '-' }}</strong>
        </div>
        <div class="col-4">
            <span class="text-muted">نوع العملية:</span>
            <strong class="text-primary">{{ $surgery->surgery_type }}</strong>
        </div>
        <div class="col-4">
            <span class="text-muted">الطبيب الجراح:</span>
            <strong>{{ $surgery->settlement?->surgeon?->name ?? $surgery->doctor?->user?->name ?? $surgery->surgeon_name }}</strong>
        </div>
        <div class="col-4">
            <span class="text-muted">طبيب التخدير:</span>
            <strong>{{ $surgery->settlement?->anesthesiologist?->name ?? $surgery->anesthesiologist?->user?->name ?? 'غير محدد' }}</strong>
        </div>
        <div class="col-4">
            <span class="text-muted">نوع التخدير:</span>
            <strong>{{ $surgery->anesthesia_type ?? 'تخدير عام' }}</strong>
        </div>
        <div class="col-4">
            <span class="text-muted">مساعد الجراح:</span>
            <span>{{ $surgery->surgical_assistant_name ?? '-' }}</span>
        </div>
        <div class="col-4">
            <span class="text-muted">مساعد التخدير:</span>
            <span>{{ $surgery->anesthesia_assistant_name ?? '-' }}</span>
        </div>
        <div class="col-4">
            <span class="text-muted">مدة العملية:</span>
            <span>{{ $surgery->settlement?->total_duration_minutes ?? 0 }} دقيقة ({{ $surgery->start_time ?? '-' }} إلى {{ $surgery->end_time ?? '-' }})</span>
        </div>
    </div>

    <!-- Distribution Table -->
    @php
        $st = $surgery->settlement;
    @endphp
    <h6 class="fw-bold mb-2">جدول توزيع وتصفية المستحقات المالية (بالدينار العراقي):</h6>
    <table class="table table-bordered table-sm align-middle text-center mb-4">
        <thead class="table-dark text-white">
            <tr>
                <th style="width: 40px;">#</th>
                <th class="text-start ps-3">الوصف وبند الاستحقاق</th>
                <th>رقم الحساب</th>
                <th>المستفيد / مركز الكلفة</th>
                <th style="width: 170px;">المبلغ (د.ع)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td class="text-start ps-3 fw-bold">حصة الطبيب الجراح</td>
                <td><span class="font-monospace">23214</span></td>
                <td>{{ $st?->surgeon?->name ?? $surgery->doctor?->user?->name ?? $surgery->surgeon_name }}</td>
                <td class="fw-bold">{{ number_format($st?->surgeon_share ?? 0) }}</td>
            </tr>
            <tr>
                <td>2</td>
                <td class="text-start ps-3 fw-bold">حصة طبيب التخدير</td>
                <td><span class="font-monospace">23214</span></td>
                <td>{{ $st?->anesthesiologist?->name ?? $surgery->anesthesiologist?->user?->name ?? 'طبيب التخدير' }}</td>
                <td class="fw-bold">{{ number_format($st?->anesthesiologist_share ?? 0) }}</td>
            </tr>
            <tr>
                <td>3</td>
                <td class="text-start ps-3">حصة مساعد الجراح</td>
                <td><span class="font-monospace">23214</span></td>
                <td>{{ $st?->surgical_assistant_name ?? 'سلة مساعد الجراح' }}</td>
                <td>{{ number_format($st?->surgical_assistant_share ?? 0) }}</td>
            </tr>
            <tr>
                <td>4</td>
                <td class="text-start ps-3">حصة مساعد التخدير</td>
                <td><span class="font-monospace">23214</span></td>
                <td>{{ $st?->anesthesia_assistant_name ?? 'سلة مساعد التخدير' }}</td>
                <td>{{ number_format($st?->anesthesia_assistant_share ?? 0) }}</td>
            </tr>
            <tr>
                <td>5</td>
                <td class="text-start ps-3">أجور الناظور والأجهزة التخصصية</td>
                <td><span class="font-monospace">4312112</span></td>
                <td>مركز كلفة 113 (قسم النواظير)</td>
                <td>{{ number_format($st?->devices_cost ?? 0) }}</td>
            </tr>
            <tr>
                <td>6</td>
                <td class="text-start ps-3">كلفة المواد والمستلزمات المستهلكة (الصالة)</td>
                <td><span class="font-monospace">3263 / 4312111</span></td>
                <td>مركز كلفة 111 (صالة العمليات)</td>
                <td>{{ number_format($st?->or_consumables_cost ?? 0) }}</td>
            </tr>
            <tr>
                <td>7</td>
                <td class="text-start ps-3">أجور الإقامة والغرفة</td>
                <td><span class="font-monospace">431214</span></td>
                <td>مركز كلفة 12 (الردهات)</td>
                <td>{{ number_format($st?->room_fee ?? 0) }}</td>
            </tr>
            <tr>
                <td>8</td>
                <td class="text-start ps-3 fw-bold">أجور صالة العمليات (حصة المستشفى)</td>
                <td><span class="font-monospace">4312111</span></td>
                <td>مركز كلفة 111 (صالة العمليات)</td>
                <td class="fw-bold">{{ number_format($st?->or_fee ?? 0) }}</td>
            </tr>
            @if(($st?->other_fees ?? 0) > 0)
                <tr>
                    <td>9</td>
                    <td class="text-start ps-3">أخرى للمستشفى (خدمات وإدارية)</td>
                    <td><span class="font-monospace">431218</span></td>
                    <td>مركز كلفة 111</td>
                    <td>{{ number_format($st->other_fees) }}</td>
                </tr>
            @endif
        </tbody>
        <tfoot class="table-light fs-6">
            <tr class="fw-bold border-top border-2">
                <th colspan="4" class="text-end pe-3">إجمالي المبلغ المحصّل والموزع:</th>
                <th class="text-center text-primary">{{ number_format($st?->total_paid_amount ?? 0) }} د.ع</th>
            </tr>
        </tfoot>
    </table>

    <!-- Notes & Posting Info -->
    @if($st?->journal_entry_id)
        <div class="alert alert-success py-2 px-3 small d-flex justify-content-between align-items-center mb-4">
            <div>
                <i class="fas fa-check-circle me-1"></i>
                تم ترحيل القيد المحاسبي بنجاح برقم: <strong>#{{ $st->journal_entry_id }}</strong>
            </div>
            <div>
                حساب الوسيط: <strong>2326111</strong> &rarr; حسابات الأطباء: <strong>23214</strong>
            </div>
        </div>
    @endif

    <!-- Signatures -->
    <div class="row text-center mt-5 pt-4">
        <div class="col-4">
            <div class="fw-bold">منظم الشيت (المحاسب)</div>
            <div class="text-muted small mt-1">{{ $st?->settledBy?->name ?? auth()->user()->name }}</div>
            <div class="mt-4 text-muted">____________________</div>
        </div>
        <div class="col-4">
            <div class="fw-bold">مدير الحسابات والمالية</div>
            <div class="text-muted small mt-1">التدقيق والاعتماد</div>
            <div class="mt-4 text-muted">____________________</div>
        </div>
        <div class="col-4">
            <div class="fw-bold">إدارة المستشفى</div>
            <div class="text-muted small mt-1">المصادقة الرسمية</div>
            <div class="mt-4 text-muted">____________________</div>
        </div>
    </div>
</div>
</body>
</html>
