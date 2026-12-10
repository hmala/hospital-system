@extends('layouts.app')

@section('content')
<div class="container-fluid px-3 px-md-4 py-3">
    <!-- Header Bar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h3 class="fw-bold mb-0 text-dark">
                    <i class="fas fa-book-journal-whills text-primary me-2"></i>
                    واجهة الترحيل الحسابي المالي لشيت تصفية العملية #{{ $surgery->id }}
                </h3>
                @if($settlement->status === 'posted' && $settlement->journal_entry_id)
                    <span class="badge bg-success px-3 py-2 fs-6">
                        <i class="fas fa-check-double me-1"></i>تم الترحيل رسمياً (سند قيد #{{ $settlement->journalEntry?->entry_number ?? $settlement->journal_entry_id }})
                    </span>
                @else
                    <span class="badge bg-primary px-3 py-2 fs-6">
                        <i class="fas fa-hourglass-half me-1"></i>بانتظار الترحيل لشجرة الحسابات العامة
                    </span>
                @endif
            </div>
            <p class="text-muted small mb-0 mt-1">
                المريض: <strong class="text-dark">{{ $surgery->patient?->user?->name ?? $surgery->patient?->name ?? 'غير محدد' }}</strong> |
                الجراح: <strong class="text-dark">{{ $surgeonDisplayName ?? ($settlement->surgeon?->user?->name ?? $settlement->surgeon?->name ?? $surgery->surgeon_name) }}</strong> |
                العملية: <strong class="text-primary">{{ $activeOperationTitle ?? $surgery->surgery_type }}</strong>
                @if(isset($resolvedOrCostCenter) && $resolvedOrCostCenter)
                    | الصالة ومركز الكلفة: <span class="badge bg-dark font-monospace">[{{ $resolvedOrCostCenter->code }}] {{ $resolvedOrCostCenter->name }}</span>
                @endif
            </p>
        </div>
        <div class="d-flex gap-2 mt-2 mt-md-0 flex-wrap">
            <a href="{{ route('accountant.surgeries.print_sheet', array_filter(['surgery' => $surgery->id, 'op_id' => $activeAdditionalOp?->id])) }}" target="_blank" class="btn btn-outline-dark shadow-sm">
                <i class="fas fa-print me-1"></i> طباعة شيت التصفية
            </a>
            <a href="{{ route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $activeAdditionalOp?->id, 'extra_id' => $activeExtraService?->id])) }}" class="btn btn-outline-secondary shadow-sm">
                <i class="fas fa-arrow-right me-1"></i> العودة لشيت التقسيم
            </a>
        </div>
    </div>

    @if($surgery->additionalOperations->isNotEmpty() || ($splittableExtraServices ?? collect())->isNotEmpty())
    <!-- 🔀 شريط التبديل بين العمليات الجراحية وشيتات الخدمات المستقلة داخل نفس الحجز -->
    <div class="card border-primary border-opacity-25 shadow-sm rounded-3 mb-3 bg-light">
        <div class="card-body p-2">
            <div class="small fw-bold text-muted mb-2 px-1">
                <i class="fas fa-layer-group text-primary me-1"></i> يحتوي هذا الحجز على عدة شيتات مستقلة — اختر الشيت المطلوب معاينته وترحيله:
            </div>
            <div class="row g-2">
                <div class="col-md-6 col-xl-4">
                    <a href="{{ route('accountant.surgeries.posting', $surgery->id) }}"
                       class="btn w-100 text-start p-2 border {{ (! $activeAdditionalOp && ! $activeExtraService) ? 'btn-primary text-white shadow-sm' : 'btn-white bg-white text-dark' }}">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold"><i class="fas fa-procedures me-1"></i> العملية الأولى (الأساسية): {{ $surgery->surgery_type }}</span>
                            <span class="badge {{ $surgery->settlement ? ($surgery->settlement->status === 'posted' ? 'bg-success' : 'bg-info text-dark') : 'bg-warning text-dark' }}">
                                {{ $surgery->settlement ? ($surgery->settlement->status === 'posted' ? 'مرحلة' : 'مقسمة') : 'بانتظار التقسيم' }}
                            </span>
                        </div>
                    </a>
                </div>
                @foreach($surgery->additionalOperations as $idx => $addOpItem)
                    @php
                        $isThisActive = $activeAdditionalOp && (int) $activeAdditionalOp->id === (int) $addOpItem->id;
                        $addOpSettled = $addOpItem->settlement;
                    @endphp
                    <div class="col-md-6 col-xl-4">
                        <a href="{{ route('accountant.surgeries.posting', ['surgery' => $surgery->id, 'op_id' => $addOpItem->id]) }}"
                           class="btn w-100 text-start p-2 border {{ $isThisActive ? 'btn-primary text-white shadow-sm' : 'btn-white bg-white text-dark' }}">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-bold"><i class="fas fa-plus-circle me-1"></i> العملية الإضافية #{{ $idx + 2 }}: {{ $addOpItem->surgicalOperation?->name ?? 'عملية إضافية' }}</span>
                                <span class="badge {{ $addOpSettled ? ($addOpSettled->status === 'posted' ? 'bg-success' : 'bg-info text-dark') : 'bg-warning text-dark' }}">
                                    {{ $addOpSettled ? ($addOpSettled->status === 'posted' ? 'مرحلة' : 'مقسمة') : 'بانتظار التقسيم' }}
                                </span>
                            </div>
                        </a>
                    </div>
                @endforeach
                @foreach($splittableExtraServices ?? collect() as $esItem)
                    @php
                        $isThisEsActive = $activeExtraService && (int) $activeExtraService->id === (int) $esItem->id;
                        $esSettled = $esItem->settlement;
                        $esName = $esItem->name ?: ($esItem->service?->name ?? 'خدمة متفرقة');
                    @endphp
                    <div class="col-md-6 col-xl-4">
                        <a href="{{ route('accountant.surgeries.posting', ['surgery' => $surgery->id, 'extra_id' => $esItem->id]) }}"
                           class="btn w-100 text-start p-2 border {{ $isThisEsActive ? 'btn-info text-dark shadow-sm border-info' : 'btn-white bg-white text-dark' }}">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-bold"><i class="fas fa-columns me-1"></i> خدمة: {{ $esName }}</span>
                                <span class="badge {{ $esSettled ? ($esSettled->status === 'posted' ? 'bg-success' : 'bg-primary') : 'bg-warning text-dark' }}">
                                    {{ $esSettled ? ($esSettled->status === 'posted' ? 'مرحلة' : 'مقسمة') : 'بانتظار التقسيم' }}
                                </span>
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    <!-- Alerts -->
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 d-flex align-items-center" role="alert">
            <i class="fas fa-check-circle fa-lg me-2"></i>
            <div>{{ session('success') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 d-flex align-items-center" role="alert">
            <i class="fas fa-exclamation-triangle fa-lg me-2"></i>
            <div>{{ session('error') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show shadow-sm border-0 d-flex align-items-center" role="alert">
            <i class="fas fa-exclamation-circle fa-lg me-2"></i>
            <div>{{ session('warning') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- Cards Row -->
    <div class="row g-3 mb-4">
        <!-- ملخص المبالغ والاعتماد -->
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-3 h-100">
                <div class="card-header bg-white py-2 px-3 border-bottom fw-bold text-dark small">
                    <i class="fas fa-info-circle text-primary me-1"></i> تفاصيل الاعتماد والتصفية
                </div>
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                        <span class="text-muted">إجمالي مبلغ الشيت:</span>
                        <strong class="text-dark fs-6">{{ number_format($totalDebit) }} د.ع</strong>
                    </div>
                    <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                        <span class="text-muted">صافي أتعاب الجراح:</span>
                        <strong class="text-primary">{{ number_format($settlement->surgeon_share) }} د.ع</strong>
                    </div>
                    <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                        <span class="text-muted">صافي أتعاب المخدر:</span>
                        <strong class="text-info">{{ number_format($settlement->anesthesiologist_share) }} د.ع</strong>
                    </div>
                    <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                        <span class="text-muted">حصة المستشفى والصالة:</span>
                        <strong class="text-success">{{ number_format($hospitalTotalShare ?? $settlement->or_fee) }} د.ع</strong>
                    </div>
                    <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                        <span class="text-muted">المحاسب المعتمد:</span>
                        <span>{{ $settlement->settledBy?->name ?? 'المحاسب' }}</span>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">تاريخ الاعتماد:</span>
                        <span class="small">{{ $settlement->settled_at ? \Carbon\Carbon::parse($settlement->settled_at)->format('Y-m-d H:i') : '-' }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- حالة القيد وتوازنه -->
        <div class="col-md-8">
            <div class="card border-0 shadow-sm rounded-3 h-100 {{ $isBalanced ? 'border-start border-success border-4' : 'border-start border-danger border-4' }}">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark small">
                        <i class="fas fa-scale-balanced text-success me-1"></i> ميزان القيد المحاسبي المزدوج (Double-Entry Balance)
                    </span>
                    @if($isBalanced)
                        <span class="badge bg-success px-3 py-1">
                            <i class="fas fa-check-circle me-1"></i> القيد متوازن تماماً (0 د.ع فارق)
                        </span>
                    @else
                        <span class="badge bg-danger px-3 py-1">
                            <i class="fas fa-times-circle me-1"></i> يوجد فارق بالتوازن
                        </span>
                    @endif
                </div>
                <div class="card-body p-3 d-flex flex-column justify-content-between">
                    <div class="row g-3 text-center my-auto">
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded">
                                <span class="text-muted small d-block mb-1">إجمالي الطرف المدين (2326111)</span>
                                <span class="fs-4 fw-bold text-primary font-monospace">{{ number_format($totalDebit) }}</span>
                                <small class="text-muted d-block">دينار عراقي</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-light rounded">
                                <span class="text-muted small d-block mb-1">إجمالي الطرف الدائن (الحصص)</span>
                                <span class="fs-4 fw-bold text-success font-monospace">{{ number_format($totalCredit) }}</span>
                                <small class="text-muted d-block">دينار عراقي</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded {{ $isBalanced ? 'bg-success bg-opacity-10 text-success' : 'bg-danger bg-opacity-10 text-danger' }}">
                                <span class="small d-block mb-1 fw-bold">الفارق الحسابي</span>
                                <span class="fs-4 fw-bold font-monospace">{{ number_format(abs($totalDebit - $totalCredit)) }}</span>
                                <small class="d-block">{{ $isBalanced ? 'مطابق بنسبة 100%' : 'غير متطابق' }}</small>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3 p-2 bg-light rounded border text-muted small">
                        <i class="fas fa-shield-halved text-primary me-1"></i>
                        سيقوم النظام بإقفال حساب وسيط مقبوضات المرضى (2326111) في الجانب المدين، وتغذية الحسابات الدائنة للجراح والمخدر (232141) وإيرادات المستشفى وأقسامها في الجانب الدائن.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Double-Entry Journal Lines Preview Table -->
    <div class="card border-0 shadow-sm rounded-3 mb-4">
        <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
            <span class="fw-bold small">
                <i class="fas fa-table-list me-1 text-warning"></i> جدول أسطر القيد المحاسبي المفصل (Journal Voucher Lines)
            </span>
            <span class="badge bg-secondary font-monospace">دليل الحسابات الموحد</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0 text-nowrap small">
                    <thead class="table-light text-secondary">
                        <tr class="text-center">
                            <th style="width: 50px;">#</th>
                            <th style="width: 80px;">الطرف</th>
                            <th style="width: 110px;">رقم الحساب</th>
                            <th class="text-start ps-3">اسم الحساب في شجرة الحسابات</th>
                            <th>مركز الكلفة</th>
                            <th class="text-start ps-3">البيان والشرح التدقيقي</th>
                            <th style="width: 150px;">مدين (IQD)</th>
                            <th style="width: 150px;">دائن (IQD)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($proposedLines as $idx => $line)
                            <tr class="{{ $line['type'] === 'debit' ? 'table-primary bg-opacity-10' : '' }}">
                                <td class="text-center fw-bold text-muted">{{ $idx + 1 }}</td>
                                <td class="text-center">
                                    @if($line['type'] === 'debit')
                                        <span class="badge bg-primary">مدين</span>
                                    @else
                                        <span class="badge bg-success">دائن</span>
                                    @endif
                                </td>
                                <td class="text-center"><span class="badge bg-dark font-monospace">{{ $line['code'] }}</span></td>
                                <td class="text-start ps-3 fw-bold text-dark">{{ $line['name'] }}</td>
                                <td class="text-center text-muted">{{ $line['cost_center'] }}</td>
                                <td class="text-start ps-3 text-muted">{{ $line['note'] }}</td>
                                <td class="text-center font-monospace fw-bold {{ $line['debit'] > 0 ? 'text-primary' : 'text-muted' }}">
                                    {{ $line['debit'] > 0 ? number_format($line['debit']) : '-' }}
                                </td>
                                <td class="text-center font-monospace fw-bold {{ $line['credit'] > 0 ? 'text-success' : 'text-muted' }}">
                                    {{ $line['credit'] > 0 ? number_format($line['credit']) : '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-light fw-bold fs-6">
                        <tr class="border-top border-2 text-center">
                            <td colspan="6" class="text-end pe-3">الإجمالي العام لسند القيد:</td>
                            <td class="text-primary font-monospace fs-5">{{ number_format($totalDebit) }} د.ع</td>
                            <td class="text-success font-monospace fs-5">{{ number_format($totalCredit) }} د.ع</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- أزرار الترحيل النهائي -->
        <div class="card-footer bg-white p-3 border-top">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    @if($settlement->status === 'posted')
                        <div class="text-success fw-bold">
                            <i class="fas fa-check-circle me-1"></i> تم ترحيل هذا القيد بنجاح إلى شجرة الحسابات ودفتر الأستاذ العام.
                        </div>
                    @else
                        <div class="text-muted small">
                            <i class="fas fa-info-circle text-primary me-1"></i> بالضغط على زر الترحيل، سيتم توليد وتثبيت القيد رسمياً وإقفال وسيط المقبوضات وتغذية حسابات الأطباء والمستشفى.
                        </div>
                    @endif
                </div>

                <div class="d-flex gap-2">
                    @if($settlement->status !== 'posted')
                        @if($isBalanced)
                            <form method="POST" action="{{ route('accountant.surgeries.post_journal', $surgery->id) }}" onsubmit="return confirm('هل أنت متأكد من ترحيل القيد المحاسبي رسمياً لشجرة الحسابات العامة؟');">
                                @csrf
                                <input type="hidden" name="additional_operation_id" value="{{ $activeAdditionalOp?->id }}">
                                <input type="hidden" name="surgery_extra_service_id" value="{{ $activeExtraService?->id }}">
                                <button type="submit" class="btn btn-success px-4 py-2 shadow-sm fw-bold fs-6">
                                    <i class="fas fa-paper-plane me-1"></i> ترحيل القيد رسمياً لشجرة الحسابات
                                </button>
                            </form>
                        @else
                            @if(($canReopen ?? false) && $settlement->status !== 'posted')
                                <form method="POST" action="{{ route('accountant.surgeries.reopen', $surgery->id) }}" onsubmit="return confirm('هل أنت متأكد من إعادة فتح شيت التصفية لموازنة المبالغ؟');">
                                    @csrf
                                    <input type="hidden" name="additional_operation_id" value="{{ $activeAdditionalOp?->id }}">
                                    <input type="hidden" name="surgery_extra_service_id" value="{{ $activeExtraService?->id }}">
                                    <button type="submit" class="btn btn-outline-warning text-dark px-4 py-2 shadow-sm fw-bold">
                                        <i class="fas fa-unlock me-1"></i> إعادة فتح التقسيم لموازنة الشيت
                                    </button>
                                </form>
                            @endif
                            <button type="button" class="btn btn-danger px-4 py-2 shadow-sm fw-bold disabled" disabled>
                                <i class="fas fa-ban me-1"></i> لا يمكن الترحيل (القيد غير متوازن)
                            </button>
                        @endif
                    @else
                        <button type="button" class="btn btn-outline-success px-4 py-2 fw-bold" disabled>
                            <i class="fas fa-check-double me-1"></i> تم الترحيل مسبقاً
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
