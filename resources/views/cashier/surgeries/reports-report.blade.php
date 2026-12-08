@extends('layouts.app')

@section('content')
@php
    $hospital = $hospital ?? \App\Models\Hospital::first();
    $hospitalNameAr = $hospital?->name ?: config('app.name', 'مستشفى الكفائات الأهلي');
    $hospitalNameEn = $hospital?->name_en ?: 'Al-Kafaat Private Hospital';
    $hospitalLogoSrc = $hospital?->logo_url ?: asset('images/1.jpg');
    $logoCandidates = [];
    if (! empty($hospital?->logo)) {
        $logoRel = ltrim($hospital->logo, '/');
        $logoCandidates[] = public_path($logoRel);
        $logoCandidates[] = storage_path('app/public/'.$logoRel);
    }
    $logoCandidates[] = public_path('images/1.jpg');
    $logoCandidates[] = base_path('public/images/1.jpg');
    $logoCandidates[] = public_path('images/logo.png');
    $logoCandidates[] = base_path('public/images/logo.png');
    $logoCandidates[] = public_path('images/hospital-logo.svg');
    $logoCandidates[] = base_path('public/images/hospital-logo.svg');
    foreach ($logoCandidates as $candidatePath) {
        if ($candidatePath && file_exists($candidatePath) && is_file($candidatePath)) {
            $ext = strtolower(pathinfo($candidatePath, PATHINFO_EXTENSION));
            $mime = ($ext === 'svg') ? 'image/svg+xml' : (($ext === 'png') ? 'image/png' : 'image/jpeg');
            $hospitalLogoSrc = 'data:'.$mime.';base64,'.base64_encode(file_get_contents($candidatePath));
            break;
        }
    }
    $totalAmount = (float) $paidReportPayments->sum('amount');
@endphp

<div class="container-fluid py-3" dir="rtl">
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm 10mm;
        }
        .report-sheet {
            background: #ffffff;
            padding: 18px 22px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            max-width: 1000px;
            margin: 0 auto;
            font-family: 'Cairo', 'Tajawal', Arial, sans-serif;
            color: #0f172a;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .official-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #005a9c;
            padding-bottom: 8px;
            margin-bottom: 10px;
            gap: 12px;
        }
        .header-ar { flex: 1; text-align: right; }
        .header-ar h2 { font-size: 1.05rem; font-weight: 800; color: #005a9c; margin: 0 0 2px 0; }
        .header-ar p { font-size: 0.78rem; color: #475569; margin: 0; font-weight: 600; }
        .header-logo { text-align: center; }
        .header-logo img { max-height: 54px; max-width: 90px; object-fit: contain; }
        .header-en { flex: 1; text-align: left; direction: ltr; }
        .header-en h3 { font-size: 0.92rem; font-weight: 800; color: #005a9c; margin: 0 0 2px 0; }
        .header-en p { font-size: 0.75rem; color: #475569; margin: 0; font-weight: 600; }
        .report-title-bar {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-right: 4px solid #005a9c;
            padding: 8px 12px;
            border-radius: 4px;
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .report-table { width: 100%; border-collapse: collapse; font-size: 0.82rem; }
        .report-table th, .report-table td { border: 1px solid #cbd5e1; padding: 6px 8px; }
        .report-table th { background: #f1f5f9; font-weight: 800; color: #0f172a; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
            .report-sheet { border: none; box-shadow: none; padding: 0; max-width: 100%; }
        }
    </style>

    <div class="d-flex justify-content-between align-items-center mb-3 no-print" style="max-width: 1000px; margin: 0 auto;">
        <a href="{{ route('cashier.surgeries.index', ['tab' => 'reports']) }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
            <i class="fas fa-arrow-right me-1"></i> {{ __('العودة لكاشير العمليات') }}
        </a>
        <button type="button" onclick="window.print()" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold">
            <i class="fas fa-print me-1"></i> {{ __('طباعة الكشف (A4)') }}
        </button>
    </div>

    <div class="report-sheet">
        <div class="official-header">
            <div class="header-ar">
                <h2>{{ $hospitalNameAr }}</h2>
                <p>{{ $hospital?->address ?: 'بغداد - العراق' }}</p>
            </div>
            <div class="header-logo">
                <img src="{{ $hospitalLogoSrc }}" alt="Logo">
            </div>
            <div class="header-en">
                <h3>{{ $hospitalNameEn }}</h3>
                <p>Cashier &amp; Statistics Department</p>
            </div>
        </div>

        <div class="report-title-bar">
            <div>
                <div class="fw-bold" style="font-size: 0.95rem; color: #005a9c;">{{ __('كشف وصولات التقارير الطبية المدفوعة') }}</div>
                @if(!empty($from) || !empty($to))
                    <small class="text-muted d-block">{{ __('الفترة:') }} {{ $from ?: '...' }} {{ __('إلى') }} {{ $to ?: '...' }}</small>
                @endif
                @if(!empty($q))
                    <small class="text-muted d-block">{{ __('تصفية البحث:') }} {{ $q }}</small>
                @endif
            </div>
            <div class="text-start small">
                <div><strong>{{ __('التاريخ:') }}</strong> {{ now()->format('Y-m-d H:i') }}</div>
                <div><strong>{{ __('العدد:') }}</strong> {{ $paidReportPayments->count() }} | <strong>{{ __('الإجمالي:') }}</strong> {{ number_format($totalAmount, 0) }} د.ع</div>
            </div>
        </div>

        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 40px;">#</th>
                    <th>{{ __('رقم الوصل') }}</th>
                    <th>{{ __('اسم المريض') }}</th>
                    <th>{{ __('البيان / نوع التقرير') }}</th>
                    <th class="text-end">{{ __('المبلغ (د.ع)') }}</th>
                    <th class="text-center">{{ __('الدفع') }}</th>
                    <th>{{ __('المحصل') }}</th>
                    <th>{{ __('تاريخ الدفع') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($paidReportPayments as $idx => $pPay)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td class="font-monospace fw-bold">#{{ $pPay->receipt_number ?: $pPay->id }}</td>
                        <td class="fw-bold">{{ optional(optional($pPay->patient)->user)->name ?? 'غير محدد' }}</td>
                        <td>{{ $pPay->description }}</td>
                        <td class="text-end fw-bold">{{ number_format($pPay->amount, 0) }}</td>
                        <td class="text-center">{{ $pPay->payment_method === 'card' ? 'بطاقة' : ($pPay->payment_method === 'split' ? 'مركب' : 'كاش') }}</td>
                        <td>{{ $pPay->cashier?->name ?? '—' }}</td>
                        <td class="font-monospace">{{ $pPay->paid_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">{{ __('لا توجد وصولات تقارير مدفوعة') }}</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="4" class="text-end">{{ __('المجموع الكلي:') }}</th>
                    <th class="text-end text-success">{{ number_format($totalAmount, 0) }} د.ع</th>
                    <th colspan="3"></th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
