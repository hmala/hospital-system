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

    <!-- خريطة الغرف (كالندر) مباشرة بدون تبويبات -->
    <div class="card border-0 shadow-sm" style="border-radius: 12px;">
        <div class="card-body p-3">
            @include('inquiry.partials.room-calendar-grid', ['roomCalendar' => $roomCalendar, 'showActions' => true, 'largeCards' => true, 'readOnlyWaiting' => true])
        </div>
    </div>
</div>
@endsection