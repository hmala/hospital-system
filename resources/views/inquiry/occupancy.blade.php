@extends('layouts.app')

@section('title', 'المرضى المقيمين وإشغال الغرف')

@section('content')
<div class="container-fluid py-3">
    <!-- رأس الصفحة -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="mb-1 fw-bold text-dark">
                        <i class="fas fa-bed text-primary me-2"></i>
                        المرضى المقيمين في المستشفى (إشغال الغرف)
                    </h2>
                    <p class="text-muted mb-0">متابعة النزلاء في غرف الرقود ومواعيد العمليات الجراحية</p>
                </div>
                <div class="d-flex gap-2">
                    <button onclick="window.print()" class="btn btn-outline-primary shadow-sm">
                        <i class="fas fa-print me-1"></i> طباعة الكشف
                    </button>
                    <a href="{{ route('inquiry.index') }}" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> العودة للاستعلامات
                    </a>
                </div>
            </div>
        </div>
    </div>

    @php
        $bedReservations = collect($allOccupancies)->where('type_en', 'bed_reservation');
        $surgeries = collect($allOccupancies)->where('type_en', 'surgery');
        $waitingRoomList = $waitingRoomSurgeries ?? collect();
        $canAssignSurgeryRoom = auth()->user() && (auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']) || auth()->user()->can('assign surgery room'));
    @endphp

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-times-circle me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- كروت الإحصائيات السريعة -->
    <div class="row mb-4 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm text-white bg-primary bg-gradient h-100" style="border-radius: 12px;">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="small opacity-75 d-block mb-1">إجمالي المقيمين حالياً</span>
                            <h3 class="mb-0 fw-bold">{{ $allOccupancies ? count($allOccupancies) : 0 }}</h3>
                        </div>
                        <i class="fas fa-users-line fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm text-white bg-info bg-gradient h-100" style="border-radius: 12px;">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="small opacity-75 d-block mb-1">حالات الرقود المباشر</span>
                            <h3 class="mb-0 fw-bold">{{ $bedReservations->count() }}</h3>
                        </div>
                        <i class="fas fa-bed fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm text-white bg-danger bg-gradient h-100" style="border-radius: 12px;">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="small opacity-75 d-block mb-1">عمليات لها غرف مخصصة</span>
                            <h3 class="mb-0 fw-bold">{{ $surgeries->count() }}</h3>
                        </div>
                        <i class="fas fa-procedures fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm text-dark bg-warning bg-gradient h-100" style="border-radius: 12px;">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="small opacity-75 d-block mb-1 fw-bold">بوضع انتظار الغرفة</span>
                            <h3 class="mb-0 fw-bold">{{ $waitingRoomList->count() }}</h3>
                        </div>
                        <i class="fas fa-hourglass-half fa-2x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- كرت الفلاتر والبحث -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 12px;">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('inquiry.occupancy') }}">
                <div class="row g-2 align-items-end">
                    <!-- البحث النصي -->
                    <div class="col-lg-4 col-md-6 col-sm-12">
                        <label class="form-label small fw-bold text-muted mb-1">
                            <i class="fas fa-search me-1"></i>بحث فوري (اسم المريض، الغرفة، الطبيب، الهاتف)
                        </label>
                        <input type="text" name="search" id="liveSearchInput" class="form-control form-control-sm" placeholder="اكتب للبحث..." value="{{ $search ?? '' }}">
                    </div>

                    <!-- نوع الغرفة -->
                    <div class="col-lg-2 col-md-3 col-sm-6">
                        <label class="form-label small fw-bold text-muted mb-1">
                            <i class="fas fa-door-open me-1"></i>نوع الغرفة
                        </label>
                        <select name="room_type" class="form-select form-select-sm">
                            <option value="">كافة الغرف</option>
                            <option value="vvip" {{ ($roomType ?? '') == 'vvip' ? 'selected' : '' }}>غرف VVIP</option>
                            <option value="vip" {{ ($roomType ?? '') == 'vip' ? 'selected' : '' }}>غرف VIP</option>
                            <option value="regular" {{ ($roomType ?? '') == 'regular' ? 'selected' : '' }}>غرف عادية</option>
                        </select>
                    </div>

                    <!-- من تاريخ -->
                    <div class="col-lg-2 col-md-3 col-sm-6">
                        <label class="form-label small fw-bold text-muted mb-1">
                            <i class="fas fa-calendar-day me-1"></i>من تاريخ
                        </label>
                        <input type="date" name="from_date" class="form-control form-control-sm" value="{{ $fromDate ?? '' }}">
                    </div>

                    <!-- إلى تاريخ -->
                    <div class="col-lg-2 col-md-3 col-sm-6">
                        <label class="form-label small fw-bold text-muted mb-1">
                            <i class="fas fa-calendar-day me-1"></i>إلى تاريخ
                        </label>
                        <input type="date" name="to_date" class="form-control form-control-sm" value="{{ $toDate ?? '' }}">
                    </div>

                    <!-- أزرار الفلترة -->
                    <div class="col-lg-2 col-md-3 col-sm-6 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                            <i class="fas fa-filter me-1"></i> تصفية
                        </button>
                        <a href="{{ route('inquiry.occupancy') }}" class="btn btn-outline-secondary btn-sm" title="إعادة تعيين">
                            <i class="fas fa-undo"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- خريطة الغرف (كالندر) مباشرة بدون تبويبات -->
    <div class="card border-0 shadow-sm" style="border-radius: 12px;">
        <div class="card-body p-3">
            @include('inquiry.partials.room-calendar-grid', ['roomCalendar' => $roomCalendar, 'showActions' => true, 'largeCards' => true, 'readOnlyWaiting' => true])
        </div>
    </div>
</div>

<script>
// بحث فوري لحظي في الجداول
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('liveSearchInput');
    if (!searchInput) return;

    searchInput.addEventListener('input', function() {
        const query = this.value.toLowerCase().trim();
        document.querySelectorAll('.table-row-item').forEach(row => {
            const text = row.innerText.toLowerCase();
            if (text.includes(query)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    });
});
</script>
@endsection