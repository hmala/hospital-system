@extends('layouts.app')

@section('styles')
<style>
body {
    background-color: #f1f5f9 !important;
    color: #0f172a;
}
.table-hover tbody tr:hover {
    background-color: #f8fafc;
}
</style>
@endsection

@section('content')
<div class="container-fluid px-3 py-3">
    <!-- الترويسة وأزرار التحكم -->
    <div class="card border-0 shadow-xs mb-3 rounded-3" style="background: linear-gradient(135deg, #1e293b 0%, #334155 100%); color: #fff;">
        <div class="card-body py-3 px-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-circle d-flex align-items-center justify-content-center bg-primary text-white shadow-xs" style="width: 48px; height: 48px;">
                    <i class="fas fa-bed fa-lg"></i>
                </div>
                <div>
                    <h4 class="fw-bold mb-0 text-white">{{ __('حجوزات الرقود السريري المبدئي') }}</h4>
                    <p class="text-white-50 small mb-0">{{ __('إدارة ومتابعة حجوزات الإقامة الفندقية والأسرّة ومزامنتها مع المحطات التشخيصية') }}</p>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('bed-reservations.create') }}" class="btn btn-primary rounded-pill px-3.5 py-1.5 shadow-sm fw-bold">
                    <i class="fas fa-plus-circle me-1"></i> {{ __('حجز رقود جديد') }}
                </a>
            </div>
        </div>
    </div>

    <!-- بطاقة البحث والجدول -->
    <div class="card border-0 shadow-xs rounded-3 overflow-hidden">
        <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
            <form method="GET" action="{{ route('bed-reservations.index') }}" class="d-flex align-items-center gap-2 flex-grow-1" style="max-width: 450px;">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control border-start-0" value="{{ request('search') }}" placeholder="{{ __('ابحث باسم المريض...') }}">
                    <button class="btn btn-primary" type="submit">{{ __('بحث') }}</button>
                    @if(request('search'))
                        <a href="{{ route('bed-reservations.index') }}" class="btn btn-outline-secondary">{{ __('إلغاء') }}</a>
                    @endif
                </div>
            </form>

            <span class="text-muted small">
                {{ __('إجمالي الحجوزات:') }} <strong>{{ $reservations->total() }}</strong>
            </span>
        </div>

        <div class="card-body p-0">
            @if($reservations->count())
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size: 0.86rem;">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="width: 50px;">#</th>
                            <th>{{ __('المريض') }}</th>
                            <th>{{ __('الطبيب المعالج / المرسل') }}</th>
                            <th>{{ __('القسم / الردهة') }}</th>
                            <th>{{ __('الغرفة') }}</th>
                            <th class="text-center">{{ __('الإقامة') }}</th>
                            <th>{{ __('الأجور والتغطية') }}</th>
                            <th>{{ __('الموعد المجدول') }}</th>
                            <th class="text-center">{{ __('الحالة') }}</th>
                            <th class="text-center pe-3">{{ __('إجراءات') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($reservations as $r)
                        @php
                            $p = $r->patient;
                            $u = $p?->user;
                            $room = $r->room;
                            $stayDays = $r->expected_stay_days ?: 1;
                            $insType = $r->insurance_type ?: 'none';
                        @endphp
                        <tr>
                            <td class="ps-3 text-muted fw-bold">{{ $r->id }}</td>
                            <td>
                                <strong class="text-dark d-block">{{ $u?->name ?? __('غير معروف') }}</strong>
                                <span class="text-muted text-xs"><i class="fas fa-id-card me-1"></i>{{ $p?->national_id ?? '-' }}</span>
                            </td>
                            <td>
                                @if($r->doctor)
                                    <span class="text-dark fw-bold">د. {{ optional($r->doctor->user)->name }}</span>
                                @elseif($r->referring_doctor_name)
                                    <span class="text-dark">{{ $r->referring_doctor_name }}</span>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">{{ optional($r->department)->name ?? '-' }}</span>
                            </td>
                            <td>
                                @if($room)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold px-2 py-1">
                                        <i class="fas fa-door-open me-1"></i> غرفة {{ $room->room_number }} ({{ $room->room_type_name }})
                                    </span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle fw-bold px-2 py-1">
                                        <i class="fas fa-hourglass-half me-1"></i> {{ __('وضع الانتظار') }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-center">
                                <span class="badge bg-info-subtle text-info border border-info-subtle fw-bold">
                                    {{ $stayDays }} {{ __('أيام') }}
                                </span>
                            </td>
                            <td>
                                @if($r->total_fee > 0)
                                    <strong class="text-success d-block fs-7">{{ number_format($r->total_fee) }} د.ع</strong>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                                <span class="badge {{ $insType === 'none' ? 'bg-secondary' : ($insType === 'moi' ? 'bg-primary' : 'bg-success') }} text-xs">
                                    {{ $insType === 'none' ? __('كاش') : ($insType === 'moi' ? __('قوى الأمن') : __('ضمان صحي')) }}
                                </span>
                            </td>
                            <td>
                                <span class="text-dark fw-bold d-block">{{ $r->scheduled_date ? $r->scheduled_date->format('Y-m-d') : '-' }}</span>
                                <span class="text-muted text-xs">{{ $r->scheduled_time ? $r->scheduled_time->format('H:i') : '-' }}</span>
                            </td>
                            <td class="text-center">
                                @if($r->status == 'pending')
                                    <span class="badge bg-warning text-dark px-2.5 py-1 rounded-pill">
                                        <i class="fas fa-clock me-1"></i> {{ __('قيد الانتظار') }}
                                    </span>
                                @elseif($r->status == 'confirmed')
                                    <span class="badge bg-success px-2.5 py-1 rounded-pill">
                                        <i class="fas fa-check-circle me-1"></i> {{ __('دخول الغرفة') }}
                                    </span>
                                @elseif($r->status == 'completed')
                                    <span class="badge bg-secondary px-2.5 py-1 rounded-pill">
                                        {{ __('مكتملة') }}
                                    </span>
                                @elseif($r->status == 'cancelled')
                                    <span class="badge bg-danger px-2.5 py-1 rounded-pill">
                                        {{ __('ملغاة') }}
                                    </span>
                                @else
                                    <span class="badge bg-light text-dark border">{{ $r->status }}</span>
                                @endif
                            </td>
                            <td class="text-center pe-3">
                                <div class="d-inline-flex align-items-center gap-1">
                                    @if($r->status == 'pending')
                                        <form action="{{ route('bed-reservations.confirm', $r) }}" method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من تأكيد دخول المريض للغرفة؟');">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success rounded-pill px-2.5 py-1" title="{{ __('تأكيد دخول الغرفة') }}">
                                                <i class="fas fa-check me-1"></i> {{ __('دخول') }}
                                            </button>
                                        </form>
                                    @endif

                                    @canany(['edit bed reservations', 'manage rooms'])
                                        <a href="{{ route('bed-reservations.edit', $r) }}" class="btn btn-sm btn-outline-primary rounded-pill px-2 py-1" title="{{ __('تعديل الحجز ونقل الغرفة') }}">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    @endcanany

                                    @canany(['delete bed reservations', 'manage rooms'])
                                        <form action="{{ route('bed-reservations.destroy', $r) }}" method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من رغبتك في حذف/إلغاء حجز السرير هذا وتحرير الغرفة؟');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2 py-1" title="{{ __('حذف / إلغاء الحجز') }}">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    @endcanany

                                    @if($p)
                                        <a href="{{ route('inquiry.patients.dossier.print', $p->id) }}" target="_blank" class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-1" title="{{ __('طباعة الإضبارة') }}">
                                            <i class="fas fa-print"></i>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-3 border-top d-flex justify-content-end">
                {{ $reservations->links() }}
            </div>
            @else
            <div class="text-center py-5">
                <i class="fas fa-bed text-muted fa-3x mb-3 d-block"></i>
                <h5 class="text-secondary">{{ __('لا توجد حجوزات رقود حالياً') }}</h5>
                <p class="text-muted small mb-3">{{ __('يمكنك البدء بحجز رقود جديد للمريض واختيار الغرفة والفحوصات المطلوبة') }}</p>
                <a href="{{ route('bed-reservations.create') }}" class="btn btn-primary rounded-pill px-4">
                    <i class="fas fa-plus me-1"></i> {{ __('حجز رقود سريري جديد') }}
                </a>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
