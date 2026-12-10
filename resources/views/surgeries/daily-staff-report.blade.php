@extends('layouts.app')

@section('content')
@php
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
@endphp

<div class="container-fluid py-3" dir="rtl">
    <style>
        @page {
            size: A4 landscape;
            margin: 8mm 10mm;
        }
        .report-sheet {
            background: #ffffff;
            padding: 18px 22px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            max-width: 1200px;
            margin: 0 auto;
            font-family: 'Cairo', 'Tajawal', Arial, sans-serif;
            color: #0f172a;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        /* Official Hospital Header (matches surgeries/print & lab reports) */
        .official-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #005a9c;
            padding-bottom: 8px;
            margin-bottom: 10px;
            gap: 12px;
        }
        .header-ar {
            flex: 1;
            text-align: right;
        }
        .header-ar h2 {
            font-size: 1.05rem;
            font-weight: 800;
            color: #005a9c;
            margin: 0 0 2px 0;
        }
        .header-ar p {
            font-size: 0.78rem;
            color: #475569;
            margin: 0;
            font-weight: 600;
        }
        .header-logo {
            text-align: center;
        }
        .header-logo img {
            max-height: 54px;
            max-width: 90px;
            object-fit: contain;
        }
        .header-en {
            flex: 1;
            text-align: left;
            direction: ltr;
        }
        .header-en h2 {
            font-size: 0.98rem;
            font-weight: 800;
            color: #005a9c;
            margin: 0 0 2px 0;
        }
        .header-en p {
            font-size: 0.74rem;
            color: #475569;
            margin: 0;
            font-weight: 600;
        }
        /* Document Title Bar */
        .doc-title-bar {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            padding: 7px 12px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .doc-title-bar h4 {
            margin: 0;
            font-size: 0.96rem;
            font-weight: 800;
            color: #005a9c;
        }
        .doc-meta-badges {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .doc-badge-primary {
            background: #005a9c;
            color: #ffffff;
            padding: 3px 10px;
            border-radius: 4px;
            font-size: 0.78rem;
            font-weight: 700;
        }
        .doc-badge-soft {
            background: #e2e8f0;
            color: #1e293b;
            padding: 3px 10px;
            border-radius: 4px;
            font-size: 0.78rem;
            font-weight: 700;
        }
        /* Anesthesia Summary Grid */
        .anesthesia-strip {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 10px;
        }
        .anesthesia-box {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-right: 3px solid #005a9c;
            border-radius: 4px;
            padding: 6px 10px;
            font-size: 0.8rem;
        }
        .anesthesia-box strong {
            color: #005a9c;
        }
        /* Report Table */
        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.81rem;
            color: #0f172a;
        }
        .report-table th,
        .report-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: center;
            vertical-align: middle;
        }
        .report-table thead th {
            background: #005a9c;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.79rem;
            border-color: #004a80;
        }
        .report-table tbody tr:nth-child(even) td {
            background: #f8fafc;
        }
        .report-table td.text-start-col {
            text-align: right;
        }
        .badge-external {
            display: inline-block;
            background: #fff1f2;
            color: #be123c;
            border: 1px solid #fecdd3;
            border-radius: 999px;
            padding: 1px 8px;
            font-size: 0.75rem;
            font-weight: 700;
        }
        /* Footer */
        .report-footer {
            margin-top: 14px;
            padding-top: 10px;
            border-top: 1px dashed #cbd5e1;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            font-size: 0.78rem;
            color: #475569;
        }
        .signature-box {
            min-width: 180px;
            text-align: center;
        }
        .signature-line {
            margin-top: 22px;
            border-top: 1px solid #94a3b8;
            padding-top: 3px;
            font-weight: 700;
            color: #1e293b;
        }
        @media print {
            body * {
                visibility: hidden;
            }
            .report-sheet, .report-sheet * {
                visibility: visible;
            }
            .report-sheet {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                max-width: 100%;
                border: none;
                box-shadow: none;
                padding: 4mm;
                margin: 0;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>

    {{-- Control Bar --}}
    <div class="card border-0 shadow-sm rounded-4 mb-3 no-print" style="max-width: 1200px; margin: 0 auto;">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('surgeries.daily-staff-report') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label for="reportDateInput" class="form-label small fw-bold mb-1">{{ __('تاريخ التقرير') }}</label>
                    <input type="date" id="reportDateInput" name="date" class="form-control form-control-sm" value="{{ $reportDate }}">
                </div>
                <div class="col-md-8 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-sm btn-primary fw-bold px-3">
                        <i class="fas fa-sync-alt me-1"></i> {{ __('عرض') }}
                    </button>
                    <button type="button" class="btn btn-sm btn-success fw-bold px-3" onclick="window.print()">
                        <i class="fas fa-print me-1"></i> {{ __('طباعة') }}
                    </button>
                    <a href="{{ route('surgeries.index', ['date' => $reportDate]) }}" class="btn btn-sm btn-outline-secondary fw-bold">
                        <i class="fas fa-arrow-right me-1"></i> {{ __('رجوع') }}
                    </a>
                </div>
            </form>
        </div>
    </div>

    {{-- Official Printable Sheet --}}
    <div class="report-sheet">
        <div class="official-header">
            <div class="header-ar">
                <h2>{{ $hospitalNameAr }}</h2>
                <p>{{ __('قسم العمليات الجراحية — وحدة صالات العمليات') }}</p>
            </div>
            <div class="header-logo">
                <img src="{{ $hospitalLogoSrc }}" alt="{{ $hospitalNameAr }}">
            </div>
            <div class="header-en">
                <h2>{{ $hospitalNameEn }}</h2>
                <p>Operating Theater Department</p>
            </div>
        </div>

        <div class="doc-title-bar">
            <h4><i class="fas fa-procedures me-1"></i> {{ __('التقرير اليومي لعمل كادر قسم العمليات') }}</h4>
            <div class="doc-meta-badges">
                <span class="doc-badge-soft">{{ $dayName }} — {{ $carbonDate->format('Y-m-d') }}</span>
                <span class="doc-badge-primary">{{ __('المجموع:') }} {{ $surgeries->count() }} {{ __('عملية') }}</span>
            </div>
        </div>

        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 4%;">#</th>
                    <th style="width: 19%;">{{ __('اسم المريض') }}</th>
                    <th style="width: 19%;">{{ __('العملية') }}</th>
                    <th style="width: 10%;">{{ __('الصالة') }}</th>
                    <th style="width: 14%;">{{ __('الطبيب الجراح') }}</th>
                    <th style="width: 12%;">{{ __('مساعد الجراح') }}</th>
                    <th style="width: 12%;">{{ __('مساعد التخدير') }}</th>
                    <th style="width: 10%;">{{ __('المعين') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($surgeries as $index => $surgery)
                    @php
                        $patientName = $surgery->patient?->user?->name ?? __('غير محدد');
                        $opName = $surgery->surgicalOperation?->name ?: ($surgery->surgery_type ?: '—');
                        $theaterName = $surgery->operationTheater?->name
                            ?: ($surgery->operationTheater?->code
                                ?: ($surgery->location?->name
                                    ?: ($surgery->operationTheaterStation?->theater_number ? __('صالة') . ' ' . $surgery->operationTheaterStation->theater_number : '—')));
                        $surgeon = $surgery->doctor?->user?->name ?? $surgery->surgeon_name ?? '—';
                        $surgicalAssistant = trim((string) ($surgery->surgical_assistant_name ?? ''));
                        $isExternalAssistant = $surgicalAssistant !== '' && (str_contains($surgicalAssistant, 'خارجي') || str_contains(mb_strtolower($surgicalAssistant), 'external'));

                        $anesthesiaAssistant = trim((string) ($surgery->anesthesia_assistant_name ?? ''));
                        if ($anesthesiaAssistant === '' && in_array($surgery->anesthesia_type, ['local', 'موضعي'], true)) {
                            $anesthesiaAssistant = __('موضعي');
                        }

                        $attendant = trim((string) ($surgery->theater_attendant_name ?? ''));
                    @endphp
                    <tr>
                        <td class="fw-bold">{{ $index + 1 }}</td>
                        <td class="text-start-col fw-bold">{{ $patientName }}</td>
                        <td class="text-start-col">{{ $opName }}</td>
                        <td>{{ $theaterName }}</td>
                        <td>{{ $surgeon }}</td>
                        <td>
                            @if($isExternalAssistant)
                                <span class="badge-external">{{ $surgicalAssistant }}</span>
                            @else
                                {{ $surgicalAssistant !== '' ? $surgicalAssistant : '—' }}
                            @endif
                        </td>
                        <td>{{ $anesthesiaAssistant !== '' ? $anesthesiaAssistant : '—' }}</td>
                        <td>{{ $attendant !== '' ? $attendant : '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="py-4 text-muted">{{ __('لا توجد عمليات جراحية مسجلة لهذا اليوم') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="report-footer">
            <div>
                <strong>{{ __('مجموع العمليات الجراحية:') }}</strong> {{ $surgeries->count() }} {{ __('عملية') }}
                <span class="mx-2">|</span>
                <span>{{ __('طُبع بواسطة:') }} {{ auth()->user()?->name ?? '—' }}</span>
                <span class="mx-2">|</span>
                <span dir="ltr">{{ now()->format('Y-m-d H:i') }}</span>
            </div>
            <div class="signature-box">
                <div class="signature-line">{{ __('توقيع مسؤول صالة العمليات') }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
