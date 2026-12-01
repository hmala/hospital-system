@extends('layouts.app')

@section('content')
<div class="container-fluid py-3" dir="rtl">
    <style>
        .report-sheet {
            background: #ffffff;
            padding: 20px 24px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            max-width: 1150px;
            margin: 0 auto;
            font-family: 'Cairo', 'Tahoma', Arial, sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .report-main-title {
            text-align: center;
            font-weight: 800;
            font-size: 1.05rem;
            color: #000000;
            margin-bottom: 12px;
        }
        .report-yellow-bar {
            background-color: #ffff00;
            color: #000000;
            font-weight: 800;
            font-size: 0.9rem;
            padding: 3px 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 6px;
        }
        .report-yellow-inline {
            background-color: #ffff00;
            color: #000000;
            font-weight: 800;
            font-size: 0.9rem;
            padding: 3px 10px;
            display: inline-block;
            margin-bottom: 10px;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.86rem;
            color: #000000;
        }
        .report-table th,
        .report-table td {
            border: 1px solid #000000;
            padding: 4px 8px;
            text-align: center;
            vertical-align: middle;
        }
        .report-table thead th {
            background-color: #2f75b5;
            color: #000000;
            font-weight: 800;
        }
        .report-table tbody td {
            font-weight: 600;
            background-color: #ffffff;
        }
        .report-external-assistant {
            background-color: #ef4444 !important;
            color: #000000 !important;
            font-weight: 800 !important;
        }
        .report-footer-wrap {
            text-align: center;
            margin-top: 10px;
        }
        .report-footer-badge {
            background-color: #ffff00;
            color: #000000;
            font-weight: 800;
            font-size: 0.92rem;
            padding: 3px 14px;
            display: inline-block;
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
                padding: 8px;
                margin: 0;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>

    {{-- Control Bar --}}
    <div class="card border-0 shadow-sm rounded-4 mb-3 no-print" style="max-width: 1150px; margin: 0 auto;">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('surgeries.daily-staff-report') }}" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label for="reportDateInput" class="form-label small fw-bold mb-1">{{ __('تاريخ التقرير') }}</label>
                    <input type="date" id="reportDateInput" name="date" class="form-control form-control-sm" value="{{ $reportDate }}">
                </div>
                <div class="col-md-3">
                    <label for="morningAnesthesiaInput" class="form-label small fw-bold mb-1">{{ __('أطباء التخدير الصباحي (اختياري)') }}</label>
                    <input type="text" id="morningAnesthesiaInput" name="morning_anesthesia" class="form-control form-control-sm" value="{{ $morningAnesthesiologistsText }}" placeholder="{{ __('مثال: د عمار حامد + د ريما') }}">
                </div>
                <div class="col-md-3">
                    <label for="eveningAnesthesiaInput" class="form-label small fw-bold mb-1">{{ __('أطباء التخدير المسائي (اختياري)') }}</label>
                    <input type="text" id="eveningAnesthesiaInput" name="evening_anesthesia" class="form-control form-control-sm" value="{{ $eveningAnesthesiologistsText }}" placeholder="{{ __('مثال: د وسام عدنان') }}">
                </div>
                <div class="col-md-3 d-flex gap-2 flex-wrap">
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

    {{-- Printable Sheet --}}
    <div class="report-sheet">
        <div class="report-main-title">
            {{ __('التقرير اليومي لعمل كادر قسم العمليات في صالات العمليات') }}
        </div>

        <div class="report-yellow-bar">
            <div>
                {{ __('أطباء التخدير الصباحي :') }} ( {{ $morningAnesthesiologistsText ?: '—' }} )
            </div>
            <div>
                {{ __('يوم /') }} {{ $dayName }} {{ $carbonDate->format('d/ m /Y') }}
            </div>
        </div>

        <div class="report-yellow-inline">
            {{ __('أطباء التخدير المسائي :') }} ( {{ $eveningAnesthesiologistsText ?: '—' }} )
        </div>

        <table class="report-table">
            <thead>
                <tr>
                    <th style="width: 7%;">{{ __('العمليات') }}</th>
                    <th style="width: 19%;">{{ __('الطبيب') }}</th>
                    <th style="width: 19%;">{{ __('مساعد الجراح') }}</th>
                    <th style="width: 19%;">{{ __('مساعد التخدير') }}</th>
                    <th style="width: 15%;">{{ __('المعين') }}</th>
                    <th style="width: 21%;">{{ __('الملاحظات') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($surgeries as $index => $surgery)
                    @php
                        $surgeon = $surgery->doctor?->user?->name ?? $surgery->surgeon_name ?? '—';
                        $surgicalAssistant = trim((string) ($surgery->surgical_assistant_name ?? ''));
                        $isExternalAssistant = $surgicalAssistant !== '' && (str_contains($surgicalAssistant, 'خارجي') || str_contains(mb_strtolower($surgicalAssistant), 'external'));

                        $anesthesiaAssistant = trim((string) ($surgery->anesthesia_assistant_name ?? ''));
                        if ($anesthesiaAssistant === '' && in_array($surgery->anesthesia_type, ['local', 'موضعي'], true)) {
                            $anesthesiaAssistant = __('موضعي');
                        }

                        $attendant = trim((string) ($surgery->theater_attendant_name ?? ''));
                        $notes = trim((string) ($surgery->surgical_notes ?: $surgery->notes ?: ''));
                    @endphp
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $surgeon }}</td>
                        <td class="{{ $isExternalAssistant ? 'report-external-assistant' : '' }}">
                            {{ $surgicalAssistant !== '' ? $surgicalAssistant : '—' }}
                        </td>
                        <td>{{ $anesthesiaAssistant !== '' ? $anesthesiaAssistant : '—' }}</td>
                        <td>{{ $attendant !== '' ? $attendant : '—' }}</td>
                        <td>{{ $notes }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-4 text-muted">{{ __('لا توجد عمليات مسجلة لهذا اليوم') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="report-footer-wrap">
            <span class="report-footer-badge">
                {{ __('مجموع العمليات الجراحية في قسم العمليات ( :count عملية )', ['count' => $surgeries->count()]) }}
            </span>
        </div>
    </div>
</div>
@endsection
