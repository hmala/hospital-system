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
            <a href="{{ route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $surgery->settlement?->additional_operation_id, 'extra_id' => $surgery->settlement?->surgery_extra_service_id])) }}" class="btn btn-outline-secondary btn-sm">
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
            <span class="text-muted">{{ ($activeExtraService ?? null) ? 'الخدمة المستقلة:' : 'نوع العملية:' }}</span>
            @if($activeExtraService ?? null)
                <strong class="text-primary">{{ $activeExtraService->name ?: ($activeExtraService->service?->name ?? 'خدمة متفرقة') }}</strong>
                <div class="small text-muted">ضمن حجز: {{ $surgery->surgery_type }}</div>
            @else
                <strong class="text-primary">{{ ($activeAdditionalOp ?? null) ? ($activeAdditionalOp->surgicalOperation?->name ?? $surgery->surgery_type) : $surgery->surgery_type }}</strong>
            @endif
            @php
                $printIncludedOps = $surgery->settlement ? ($surgery->settlement->getNormalizedDistribution()['included_additional_op_ids'] ?? []) : [];
                $printCombinedAddOps = !empty($printIncludedOps)
                    ? $surgery->additionalOperations->whereIn('id', $printIncludedOps)
                    : collect();
            @endphp
            @if($printCombinedAddOps->isNotEmpty())
                <div class="small text-dark">+ {{ $printCombinedAddOps->pluck('surgicalOperation.name')->filter()->join(' + ') }}</div>
            @endif
        </div>
        @if($surgery->location || $surgery->operationTheater)
            @php $printOrCc = $surgery->resolveOrCostCenter(); @endphp
            <div class="col-12">
                <span class="text-muted">صالة العمليات ومركز الكلفة:</span>
                <strong>{{ $surgery->location?->name ?? $surgery->operationTheater?->name }}</strong>
                @if($printOrCc)
                    — <span class="badge bg-secondary font-monospace">[{{ $printOrCc->code }}] {{ $printOrCc->name }}</span>
                @endif
                @if($surgery->medicalDevices->isNotEmpty())
                    | <span class="text-muted">الأجهزة:</span>
                    <strong>{{ $surgery->medicalDevices->pluck('name')->join('، ') }}</strong>
                @endif
            </div>
        @endif
        <div class="col-4">
            <span class="text-muted">{{ ($activeExtraService ?? null) ? 'الطبيب المسؤول:' : 'الطبيب الجراح:' }}</span>
            <strong>{{ $surgery->settlement?->surgeon?->user?->name ?? $surgery->settlement?->surgeon?->name ?? (($activeExtraService ?? null) ? 'غير محدد' : ($surgery->doctor?->user?->name ?? $surgery->surgeon_name)) }}</strong>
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
        $dist = $st ? $st->getNormalizedDistribution() : [];
        $printCc = $surgery->resolveOrCostCenter();
        $printCcLabel = $printCc ? ('مركز كلفة '.$printCc->code.' ('.$printCc->name.')') : 'مركز كلفة 111 (صالة العمليات)';
        $rowIndex = 1;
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
                <td>{{ $rowIndex++ }}</td>
                <td class="text-start ps-3 fw-bold">{{ ($activeExtraService ?? null) ? 'حصة الطبيب المسؤول' : 'حصة الطبيب الجراح' }}</td>
                <td><span class="font-monospace">232141</span></td>
                <td>{{ $st?->surgeon?->user?->name ?? $st?->surgeon?->name ?? (($activeExtraService ?? null) ? 'الطبيب المسؤول' : ($surgery->doctor?->user?->name ?? $surgery->surgeon_name)) }}</td>
                <td class="fw-bold">{{ number_format($dist['surgeon_share'] ?? 0) }}</td>
            </tr>
            <tr>
                <td>{{ $rowIndex++ }}</td>
                <td class="text-start ps-3 fw-bold">حصة طبيب التخدير</td>
                <td><span class="font-monospace">232141</span></td>
                <td>{{ $st?->anesthesiologist?->user?->name ?? $st?->anesthesiologist?->name ?? $surgery->anesthesiologist?->user?->name ?? 'طبيب التخدير' }}</td>
                <td class="fw-bold">{{ number_format($dist['anesthesiologist_share'] ?? 0) }}</td>
            </tr>
            <tr>
                <td>{{ $rowIndex++ }}</td>
                <td class="text-start ps-3">حصة مساعد الجراح</td>
                <td><span class="font-monospace">232141</span></td>
                <td>{{ $st?->surgical_assistant_name ?? 'سلة مساعد الجراح' }}</td>
                <td>{{ number_format($dist['surgical_assistant_share'] ?? 0) }}</td>
            </tr>
            <tr>
                <td>{{ $rowIndex++ }}</td>
                <td class="text-start ps-3">حصة مساعد التخدير</td>
                <td><span class="font-monospace">232141</span></td>
                <td>{{ $st?->anesthesia_assistant_name ?? 'سلة مساعد التخدير' }}</td>
                <td>{{ number_format($dist['anesthesia_assistant_share'] ?? 0) }}</td>
            </tr>
            @if(($dist['theater_attendant_share'] ?? 0) > 0)
                <tr>
                    <td>{{ $rowIndex++ }}</td>
                    <td class="text-start ps-3">حصة معين الصالة / القابلة</td>
                    <td><span class="font-monospace">232141</span></td>
                    <td>{{ $st?->theater_attendant_name ?? 'سلة معين الصالة' }}</td>
                    <td>{{ number_format($dist['theater_attendant_share']) }}</td>
                </tr>
            @endif
            @php
                $printRoleLabels = [
                    'surgeon' => 'جراح إضافي',
                    'anesthesiologist' => 'طبيب تخدير إضافي',
                    'surgical_assistant' => 'مساعد جراح إضافي',
                    'anesthesia_assistant' => 'مساعد تخدير إضافي',
                    'theater_attendant' => 'معين صالة / قابلة إضافية',
                ];
            @endphp
            @foreach($dist['extra_staff'] ?? [] as $staffItem)
                @if(($staffItem['amount'] ?? 0) > 0)
                    <tr>
                        <td>{{ $rowIndex++ }}</td>
                        <td class="text-start ps-3 fw-bold">
                            {{ $printRoleLabels[$staffItem['role'] ?? 'surgeon'] ?? 'كادر إضافي' }}
                            @if(!empty($staffItem['note']))
                                <small class="text-muted">({{ $staffItem['note'] }})</small>
                            @endif
                        </td>
                        <td><span class="font-monospace">232141</span></td>
                        <td>{{ $staffItem['name'] }}</td>
                        <td class="fw-bold">{{ number_format($staffItem['amount']) }}</td>
                    </tr>
                @endif
            @endforeach
            <tr>
                <td>{{ $rowIndex++ }}</td>
                <td class="text-start ps-3">أجور الناظور والأجهزة التخصصية</td>
                <td><span class="font-monospace">4312112</span></td>
                <td>مركز كلفة 113 (قسم النواظير)</td>
                <td>{{ number_format($dist['devices_cost'] ?? 0) }}</td>
            </tr>
            @if(($dist['lab_cost_share'] ?? 0) > 0)
                <tr>
                    <td>{{ $rowIndex++ }}</td>
                    <td class="text-start ps-3">التحاليل والفحوصات المخبرية</td>
                    <td><span class="font-monospace">4312121</span></td>
                    <td>مركز كلفة 21 (المختبر الطبي)</td>
                    <td>{{ number_format($dist['lab_cost_share']) }}</td>
                </tr>
            @endif
            @if(($dist['radiology_cost_share'] ?? 0) > 0)
                <tr>
                    <td>{{ $rowIndex++ }}</td>
                    <td class="text-start ps-3">الفحوصات الإشعاعية والسونار</td>
                    <td><span class="font-monospace">4312131</span></td>
                    <td>مركز كلفة 22 (الأشعة والسونار)</td>
                    <td>{{ number_format($dist['radiology_cost_share']) }}</td>
                </tr>
            @endif
            <tr>
                <td>{{ $rowIndex++ }}</td>
                <td class="text-start ps-3">كلفة المواد والمستلزمات المستهلكة (الصالة والردهة)</td>
                <td><span class="font-monospace">3263</span></td>
                <td>مركز كلفة 111 (صالة العمليات)</td>
                <td>{{ number_format($dist['consumables_cost'] ?? 0) }}</td>
            </tr>
            <tr>
                <td>{{ $rowIndex++ }}</td>
                <td class="text-start ps-3">أجور الإقامة والغرفة</td>
                <td><span class="font-monospace">4312141</span></td>
                <td>مركز كلفة 12 (الردهات)</td>
                <td>{{ number_format($dist['room_fee'] ?? 0) }}</td>
            </tr>
            @if(($dist['other_fees'] ?? 0) > 0)
                <tr>
                    <td>{{ $rowIndex++ }}</td>
                    <td class="text-start ps-3">متفرقات الكاشير وإضافات المستشفى</td>
                    <td><span class="font-monospace">431218</span></td>
                    <td>مركز كلفة 111</td>
                    <td>{{ number_format($dist['other_fees']) }}</td>
                </tr>
            @endif
            @if(($dist['hi_bank_loan_interest'] ?? 0) > 0)
                <tr>
                    <td>{{ $rowIndex++ }}</td>
                    <td class="text-start ps-3">فائدة قرض المصرف (تمويل مستحقات الضمان)</td>
                    <td><span class="font-monospace">2321431</span></td>
                    <td>{{ $printCcLabel }}</td>
                    <td>{{ number_format($dist['hi_bank_loan_interest']) }}</td>
                </tr>
            @endif
            @if(($dist['hi_insurance_profit'] ?? 0) > 0)
                <tr>
                    <td>{{ $rowIndex++ }}</td>
                    <td class="text-start ps-3">ربح هيئة الضمان الصحي (5%)</td>
                    <td><span class="font-monospace">384731</span></td>
                    <td>{{ $printCcLabel }}</td>
                    <td>{{ number_format($dist['hi_insurance_profit']) }}</td>
                </tr>
            @endif
            @if(($dist['hi_misc_revenue'] ?? 0) > 0)
                <tr>
                    <td>{{ $rowIndex++ }}</td>
                    <td class="text-start ps-3">ايرادات عرضية خدمات الضمان</td>
                    <td><span class="font-monospace">49211</span></td>
                    <td>{{ $printCcLabel }}</td>
                    <td>{{ number_format($dist['hi_misc_revenue']) }}</td>
                </tr>
            @endif
            @if(($dist['moi_fee_amount'] ?? 0) > 0)
                <tr>
                    <td>{{ $rowIndex++ }}</td>
                    <td class="text-start ps-3">رسوم ضمان قوى الأمن الداخلي (2%)</td>
                    <td><span class="font-monospace">384732</span></td>
                    <td>{{ $printCcLabel }}</td>
                    <td>{{ number_format($dist['moi_fee_amount']) }}</td>
                </tr>
            @endif
            @foreach($dist['company_creditors'] ?? [] as $compItem)
                @if(($compItem['amount'] ?? 0) > 0)
                    <tr>
                        <td>{{ $rowIndex++ }}</td>
                        <td class="text-start ps-3 fw-bold">
                            دائنون — {{ $compItem['company_name'] }}
                            @if(!empty($compItem['note']))
                                <small class="text-muted">({{ $compItem['note'] }})</small>
                            @endif
                        </td>
                        <td><span class="font-monospace">{{ $compItem['account_code'] ?: '232142' }}</span></td>
                        <td>مركز كلفة 111 (صالة العمليات)</td>
                        <td class="fw-bold">{{ number_format($compItem['amount']) }}</td>
                    </tr>
                @endif
            @endforeach
            <tr>
                <td>{{ $rowIndex++ }}</td>
                <td class="text-start ps-3 fw-bold">أجور صالة العمليات (حصة المستشفى)</td>
                <td><span class="font-monospace">4312111</span></td>
                <td>{{ $printCcLabel }}</td>
                <td class="fw-bold">{{ number_format($dist['or_fee'] ?? 0) }}</td>
            </tr>
            @if(($dist['hospital_share'] ?? 0) > 0)
                <tr>
                    <td>{{ $rowIndex++ }}</td>
                    <td class="text-start ps-3">أخرى للمستشفى / إيرادات إضافية متنوعة</td>
                    <td><span class="font-monospace">431218</span></td>
                    <td>{{ $printCcLabel }}</td>
                    <td>{{ number_format($dist['hospital_share']) }}</td>
                </tr>
            @endif
            @php
                $printLineMeta = [
                    'devices' => ['code' => '4312112', 'cc' => 'مركز كلفة 113 (قسم النواظير)', 'title' => 'أجهزة تخصصية إضافية'],
                    'lab' => ['code' => '4312121', 'cc' => 'مركز كلفة 21 (المختبر الطبي)', 'title' => 'تحاليل مخبرية إضافية'],
                    'radiology' => ['code' => '4312131', 'cc' => 'مركز كلفة 22 (الأشعة والسونار)', 'title' => 'أشعة إضافية'],
                    'consumables' => ['code' => '3263', 'cc' => $printCcLabel, 'title' => 'مواد مستهلكة إضافية'],
                    'room' => ['code' => '4312141', 'cc' => 'مركز كلفة 12 (الردهات)', 'title' => 'إقامة إضافية'],
                    'or_fee' => ['code' => '4312111', 'cc' => $printCcLabel, 'title' => 'حصة صالة إضافية'],
                    'other_fees' => ['code' => '431218', 'cc' => $printCcLabel, 'title' => 'متفرقات إضافية'],
                    'hospital_share' => ['code' => '431218', 'cc' => $printCcLabel, 'title' => 'تسوية مستشفى إضافية'],
                ];
            @endphp
            @foreach($dist['extra_line_items'] ?? [] as $lItem)
                @if(($lItem['amount'] ?? 0) > 0)
                    @php $lMeta = $printLineMeta[$lItem['category'] ?? 'other_fees'] ?? $printLineMeta['other_fees']; @endphp
                    <tr>
                        <td>{{ $rowIndex++ }}</td>
                        <td class="text-start ps-3">{{ $lItem['label'] !== '' ? $lItem['label'] : $lMeta['title'] }}</td>
                        <td><span class="font-monospace">{{ $lMeta['code'] }}</span></td>
                        <td>{{ $lMeta['cc'] }}</td>
                        <td>{{ number_format($lItem['amount']) }}</td>
                    </tr>
                @endif
            @endforeach
        </tbody>
        <tfoot class="table-light fs-6">
            <tr class="fw-bold border-top border-2">
                <th colspan="4" class="text-end pe-3">إجمالي المبلغ المحصّل والموزع:</th>
                <th class="text-center text-primary">{{ number_format($dist['total_amount'] ?? ($st?->total_paid_amount ?? 0)) }} د.ع</th>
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
                حساب الوسيط: <strong>2326111</strong> &rarr; حسابات الأطباء: <strong>232141</strong>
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
