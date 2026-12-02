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
        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.82rem;
            color: #0f172a;
        }
        .report-table th,
        .report-table td {
            border: 1px solid #cbd5e1;
            padding: 7px 8px;
            text-align: center;
            vertical-align: middle;
        }
        .report-table thead th {
            background: #005a9c;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.8rem;
            border-color: #004a80;
        }
        .report-table tbody tr:nth-child(even) td {
            background: #f8fafc;
        }
        .report-table td.text-start-col {
            text-align: right;
        }
        .report-footer {
            margin-top: 16px;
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
    <div class="card border-0 shadow-sm rounded-4 mb-3 no-print" style="max-width: 1000px; margin: 0 auto;">
        <div class="card-body py-2.5 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="fw-bold text-primary d-flex align-items-center gap-2">
                <i class="fas fa-utensils"></i>
                <span>{{ __('كشف الخدمات الفندقية ووجبات الغرف (للمقيمين حالياً)') }}</span>
            </div>
            <div class="d-flex gap-2">
                <button type="button" onclick="window.print()" class="btn btn-success btn-sm rounded-pill px-3 fw-bold">
                    <i class="fas fa-print me-1"></i>{{ __('طباعة الكشف') }}
                </button>
                <a href="{{ route('cashier.surgeries.index', ['tab' => 'hospitality']) }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                    <i class="fas fa-arrow-right me-1"></i>{{ __('رجوع') }}
                </a>
            </div>
        </div>
    </div>

    {{-- Official Printable Sheet --}}
    <div class="report-sheet">
        <div class="official-header">
            <div class="header-ar">
                <h2>{{ $hospitalNameAr }}</h2>
                <p>{{ __('إدارة الكاشير والخدمات الفندقية') }}</p>
            </div>
            <div class="header-logo">
                <img src="{!! $hospitalLogoSrc !!}" alt="Hospital Logo">
            </div>
            <div class="header-en">
                <h2>{{ $hospitalNameEn }}</h2>
                <p>Cashier &amp; Hospitality Meal Roster</p>
            </div>
        </div>

        <div class="doc-title-bar">
            <h4>
                <i class="fas fa-utensils me-1"></i>
                {{ __('كشف المرضى المسددين للخدمات الفندقية (تجهيز وجبات الغرف)') }}
            </h4>
            <div class="doc-meta-badges">
                <span class="doc-badge-primary">{{ __('المقيمون بالغرف حالياً فقط') }}</span>
                <span class="doc-badge-soft">{{ __('العدد:') }} {{ $hospitalityServices->count() }}</span>
                <span class="doc-badge-soft" dir="ltr">{{ now()->format('Y-m-d H:i') }}</span>
            </div>
        </div>

        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 38px;">{{ __('ت') }}</th>
                    <th>{{ __('اسم المريض') }}</th>
                    <th style="width: 120px;">{{ __('الغرفة / الطابق') }}</th>
                    <th>{{ __('الخدمة الفندقية') }}</th>
                    <th style="width: 65px;">{{ __('الكمية') }}</th>
                    <th style="width: 125px;">{{ __('رقم الوصل') }}</th>
                    <th>{{ __('ملاحظات') }}</th>
                    <th style="width: 125px;">{{ __('توقيع التسليم') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($hospitalityServices as $idx => $hs)
                    @php
                        $hsSurgery = $hs->surgery;
                        $hsRoom = $hsSurgery?->room;
                    @endphp
                    <tr>
                        <td class="fw-bold">{{ $idx + 1 }}</td>
                        <td class="text-start-col fw-bold">{{ $hsSurgery?->patient?->user?->name ?? __('مريض') }}</td>
                        <td class="fw-bold">
                            @if($hsRoom)
                                {{ __('غرفة') }} {{ $hsRoom->room_number }}
                                @if($hsRoom->floor)
                                    <div style="font-size: 0.72rem; color: #475569; font-weight: 600;">{{ $hsRoom->floor }}</div>
                                @endif
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $hs->name }}</td>
                        <td class="fw-bold">{{ $hs->quantity }}</td>
                        <td dir="ltr" style="font-family: monospace; font-size: 0.78rem;">{{ $hs->payment?->receipt_number ?? '—' }}</td>
                        <td class="text-start-col">{{ $hs->notes ?? '—' }}</td>
                        <td></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="padding: 20px; color: #64748b;">{{ __('لا يوجد مرضى مقيمون بالغرف مسددون لخدمات فندقية حالياً') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="report-footer">
            <div>
                <strong>{{ __('أُعدّ بواسطة:') }}</strong> {{ auth()->user()?->name ?? '—' }}
                <span class="mx-2">|</span>
                <strong>{{ __('وقت الطباعة:') }}</strong> <span dir="ltr">{{ now()->format('Y-m-d H:i') }}</span>
            </div>
            <div class="signature-box">
                <div class="signature-line">{{ __('توقيع مسؤول الضيافة / التغذية') }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
