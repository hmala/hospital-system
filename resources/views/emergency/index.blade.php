{{-- resources/views/emergency/index.blade.php --}}
@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <!-- Header Section -->
    <div class="card border-0 shadow-sm mb-3" style="border-radius: 16px;">
        <div class="card-body py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="rounded-circle bg-danger-subtle text-danger d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                    <i class="fas fa-ambulance fs-5"></i>
                </div>
                <div>
                    <h4 class="mb-0 fw-bold text-dark">إدارة حالات الطوارئ</h4>
                    <small class="text-muted">متابعة الترياج، الكشف الطبي، التحويلات، وحالة السداد</small>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-1.5" id="emergency-live-indicator">
                    <i class="fas fa-circle fa-xs me-1"></i> مباشر
                </span>
                <small class="text-muted" id="emergency-last-update">آخر تحديث: الآن</small>
                @can('create emergencies')
                    <a href="{{ route('emergency.create') }}" class="btn btn-danger rounded-pill px-3 fw-bold shadow-sm ms-2">
                        <i class="fas fa-plus me-1"></i> إضافة حالة طوارئ
                    </a>
                @endcan
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- تبويبات الفلترة السريعة وفلتر التاريخ -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 15px;">
        <div class="card-body p-3">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <!-- التبويبات -->
                <ul class="nav nav-pills gap-2">
                    <li class="nav-item">
                        <a class="nav-link {{ (request('filter', 'today') === 'today' && !request('date')) ? 'active bg-primary' : 'bg-light text-dark' }} fw-bold" href="{{ route('emergency.index', ['filter' => 'today']) }}">
                            <i class="fas fa-calendar-day me-1"></i> حالات اليوم 
                            <span class="badge bg-white text-primary ms-1">{{ $stats['today'] ?? 0 }}</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ (request('filter') === 'active' && !request('date')) ? 'active bg-success' : 'bg-light text-dark' }} fw-bold" href="{{ route('emergency.index', ['filter' => 'active']) }}">
                            <i class="fas fa-heartbeat me-1"></i> النشطة حالياً
                            <span class="badge bg-white text-success ms-1">{{ $stats['active'] ?? 0 }}</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ (request('filter') === 'discharged' && !request('date')) ? 'active bg-secondary' : 'bg-light text-dark' }} fw-bold" href="{{ route('emergency.index', ['filter' => 'discharged']) }}">
                            <i class="fas fa-user-check me-1"></i> المغادرين
                            <span class="badge bg-white text-secondary ms-1">{{ $stats['discharged'] ?? 0 }}</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ (request('filter') === 'transferred' && !request('date')) ? 'active bg-info text-dark' : 'bg-light text-dark' }} fw-bold" href="{{ route('emergency.index', ['filter' => 'transferred']) }}">
                            <i class="fas fa-exchange-alt me-1"></i> المحولين
                            <span class="badge bg-white text-dark ms-1">{{ $stats['transferred'] ?? 0 }}</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ (request('filter') === 'all' && !request('date')) ? 'active bg-dark' : 'bg-light text-dark' }} fw-bold" href="{{ route('emergency.index', ['filter' => 'all']) }}">
                            <i class="fas fa-archive me-1"></i> السجل الكامل
                            <span class="badge bg-white text-dark ms-1">{{ $stats['total'] ?? 0 }}</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ (request('filter') === 'nursing' && !request('date')) ? 'active bg-warning text-dark' : 'bg-light text-dark' }} fw-bold" href="{{ route('emergency.index', ['filter' => 'nursing']) }}">
                            <i class="fas fa-heartbeat me-1"></i> طلبات تمريضية
                            <span class="badge {{ ($stats['nursing'] ?? 0) > 0 ? 'bg-danger text-white' : 'bg-white text-dark' }} ms-1">{{ $stats['nursing'] ?? 0 }}</span>
                        </a>
                    </li>
                </ul>

                <!-- نموذج البحث والتاريخ -->
                <form action="{{ route('emergency.index') }}" method="GET" class="d-flex flex-wrap gap-2 align-items-center">
                    @if(request('filter') && !request('date'))
                        <input type="hidden" name="filter" value="{{ request('filter') }}">
                    @endif
                    <div class="input-group" style="min-width: 170px;">
                        <span class="input-group-text bg-white border-end-0"><i class="fas fa-calendar-alt text-primary"></i></span>
                        <input type="date" name="date" class="form-control border-start-0" value="{{ request('date') }}" title="تاريخ الحالات" onchange="this.form.submit()">
                    </div>
                    <div class="input-group" style="min-width: 220px;">
                        <input type="text" name="search" class="form-control" placeholder="بحث باسم أو رقم المريض..." value="{{ request('search') }}">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                    @if(request('date') || request('search') || (request('filter') && request('filter') !== 'today'))
                        <a href="{{ route('emergency.index') }}" class="btn btn-outline-danger" title="إعادة تعيين">
                            <i class="fas fa-times"></i>
                        </a>
                    @endif
                </form>
            </div>
        </div>
    </div>

    @if(isset($pendingClinicReferrals) && $pendingClinicReferrals->count() > 0)
        <!-- إحالات الطوارئ والتمريض الواردة من العيادات الاستشارية (المرضى العامين / كاش) -->
        <div class="row mb-3 animate__animated animate__fadeIn">
            <div class="col-12">
                <div class="card border-0 shadow-sm border-start border-4 border-danger rounded-3 bg-white">
                    <div class="card-header bg-danger bg-opacity-10 py-2 px-3 d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fas fa-ambulance text-danger fs-6"></i>
                            <h6 class="mb-0 fw-bold text-dark small">📥 إحالات الطوارئ والتمريض الواردة من العيادات الاستشارية (المرضى العامين / كاش)</h6>
                        </div>
                        <span class="badge bg-danger text-white rounded-pill px-2 py-1 small">{{ $pendingClinicReferrals->count() }} إحالة جديدة</span>
                    </div>
                    <div class="card-body p-2">
                        <div class="row g-2">
                            @foreach($pendingClinicReferrals as $pRef)
                                <div class="col-lg-6 col-12">
                                    <div class="p-2 border rounded-2 bg-light shadow-2xs d-flex justify-content-between align-items-center gap-2">
                                        <div class="text-truncate">
                                            <div class="d-flex align-items-center gap-1 flex-wrap">
                                                <strong class="text-dark small">{{ optional(optional($pRef->visit)->patient)->name ?? optional(optional(optional($pRef->visit)->patient)->user)->name ?? 'مريض' }}</strong>
                                                <span class="badge bg-warning text-dark px-1 py-0 rounded-pill" style="font-size: 0.65rem;">{{ $pRef->priority ?? 'عاجل' }}</span>
                                                <span class="badge bg-secondary text-white px-1 py-0 rounded-pill" style="font-size: 0.60rem;">
                                                    <i class="fas fa-clock me-1"></i>{{ $pRef->created_at ? $pRef->created_at->format('H:i') : '' }}
                                                </span>
                                            </div>
                                            <small class="text-muted d-block text-truncate" style="font-size: 0.72rem;">
                                                <i class="fas fa-user-md text-secondary me-1"></i>د. {{ optional(optional(optional($pRef->visit)->doctor)->user)->name ?? 'الاستشاري' }}
                                                — <span class="text-danger fw-bold">{{ $pRef->description }}</span>
                                            </small>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <a href="{{ route('emergency.create', ['patient_id' => optional($pRef->visit)->patient_id, 'from_referral_id' => $pRef->id, 'return_to' => 'emergency']) }}" class="btn btn-xs btn-danger text-white fw-bold shadow-xs py-1 px-2" style="font-size: 0.75rem;" title="فتح تذكرة وقبول الإحالة فوراً">
                                                <i class="fas fa-bolt me-1"></i> فتح تذكرة وقبول
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @php
        $actualUnpaidCount = $emergencies->filter(fn($e) => $e->hasUnpaidDues())->count();
    @endphp

    @if($actualUnpaidCount > 0)
        <div class="alert alert-warning border-0 border-start border-4 border-warning shadow-sm d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 py-2 px-3" style="border-radius: 12px;">
            <div class="small fw-semibold text-dark">
                <i class="fas fa-exclamation-triangle text-warning-emphasis me-2"></i>
                يوجد <strong>{{ $actualUnpaidCount }}</strong> حالة طوارئ عليها خدمات مستحقة لم تُسدد بعد في الكاشير (الطباعة مغلقة حتى السداد).
            </div>
        </div>
    @endif

    @if(request('filter') === 'nursing')
    <!-- قسم طلبات الخدمات التمريضية (تبويب مستقل) -->
    <div class="card border-0 shadow-sm" style="border-radius: 16px;">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center py-3 px-4" style="border-radius: 16px 16px 0 0;">
            <h5 class="mb-0 fw-bold">
                <i class="fas fa-heartbeat me-2"></i>
                طلبات الخدمات التمريضية
                <span class="badge bg-light text-success ms-2">{{ $nursingRequests->count() }}</span>
            </h5>
            <small class="text-white-50"><i class="fas fa-info-circle me-1"></i> طلبات التمريض المدفوعة المحولة من العيادات</small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="width: 70px;">رقم</th>
                            <th>المريض</th>
                            <th>الطبيب</th>
                            <th>الخدمات</th>
                            <th class="text-center" style="width: 120px;">الحالة</th>
                            <th class="text-center pe-3" style="width: 120px;">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($nursingRequests as $request)
                        <tr>
                            <td class="ps-3 fw-bold text-muted">#{{ $request->id }}</td>
                            <td>
                                <strong>{{ $request->visit->patient->user->name ?? 'غير محدد' }}</strong><br>
                                <small class="text-muted">{{ $request->visit->patient->phone ?? '' }}</small>
                            </td>
                            <td>د. {{ $request->visit->doctor->user->name ?? 'غير محدد' }}</td>
                            <td>
                                @php
                                    $nursingDetails = $request->details;
                                    if (is_string($nursingDetails)) {
                                        $nursingDetails = json_decode($nursingDetails, true);
                                    }
                                    $serviceNames = $nursingDetails['nursing_service_names'] ?? [];
                                @endphp
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach($serviceNames as $serviceName)
                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill px-2 py-1">{{ $serviceName }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="text-center">
                                @if($request->status === 'pending')
                                    <span class="badge bg-warning text-dark rounded-pill px-2.5 py-1">معلق</span>
                                @elseif($request->status === 'in_progress')
                                    <span class="badge bg-info text-dark rounded-pill px-2.5 py-1">قيد التنفيذ</span>
                                @elseif($request->status === 'completed')
                                    <span class="badge bg-success rounded-pill px-2.5 py-1">مكتمل</span>
                                @else
                                    <span class="badge bg-secondary rounded-pill px-2.5 py-1">{{ $request->status }}</span>
                                @endif
                            </td>
                            <td class="text-center pe-3">
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary rounded-pill px-3"
                                        data-bs-toggle="modal"
                                        data-bs-target="#nursingDetailsModal{{ $request->id }}"
                                        title="عرض التفاصيل">
                                    <i class="fas fa-eye me-1"></i> عرض
                                </button>
                            </td>
                        </tr>

                        <!-- modal for nursing request details -->
                        <div class="modal fade" id="nursingDetailsModal{{ $request->id }}" tabindex="-1">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header bg-success text-white">
                                        <h5 class="modal-title">تفاصيل طلب الخدمة التمريضية</h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <label class="form-label"><strong>رقم الطلب</strong></label>
                                            <p class="form-control-plaintext">#{{ $request->id }}</p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label"><strong>الخدمات المطلوبة</strong></label>
                                            <div class="d-flex flex-column gap-2">
                                                @foreach($serviceNames as $serviceName)
                                                    <span class="badge bg-info" style="width: fit-content;">{{ $serviceName }}</span>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label"><strong>الحالة الحالية</strong></label>
                                            <p class="form-control-plaintext">
                                                @if($request->status === 'pending')
                                                    <span class="badge bg-warning text-dark">معلق</span>
                                                @elseif($request->status === 'in_progress')
                                                    <span class="badge bg-info">قيد التنفيذ</span>
                                                @elseif($request->status === 'completed')
                                                    <span class="badge bg-success">مكتمل</span>
                                                @endif
                                            </p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label"><strong>تاريخ الطلب</strong></label>
                                            <p class="form-control-plaintext">{{ $request->created_at->format('d/m/Y H:i') }}</p>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        @if($request->status === 'pending')
                                            <form method="POST" action="{{ route('emergency.nursing-request.update', $request) }}" style="display: inline;">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="status" value="in_progress">
                                                <button type="submit" class="btn btn-primary" onclick="return confirm('تأكيد بدء تنفيذ الخدمة؟')">
                                                    <i class="fas fa-play me-1"></i>بدء التنفيذ
                                                </button>
                                            </form>
                                        @elseif($request->status === 'in_progress')
                                            <form method="POST" action="{{ route('emergency.nursing-request.update', $request) }}" style="display: inline;">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="status" value="completed">
                                                <button type="submit" class="btn btn-success" onclick="return confirm('تأكيد إنهاء الخدمة؟')">
                                                    <i class="fas fa-check me-1"></i>إنهاء الخدمة
                                                </button>
                                            </form>
                                        @endif
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @empty
                        <tr>
                            <td colspan="6" class="text-center py-5">
                                <i class="fas fa-heartbeat fa-3x text-muted opacity-50 mb-2"></i>
                                <p class="text-muted mb-0">لا توجد طلبات خدمات تمريضية حالياً</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @else
    <div class="card border-0 shadow-sm" style="border-radius: 16px;">
        <div class="card-body p-0">
            <div class="table-responsive" style="overflow: visible;">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="width: 50px;">#</th>
                            <th>المريض</th>
                            <th class="text-center">الأولوية</th>
                            <th class="text-center">الحالة السريرية</th>
                            <th class="text-center">الحالة المالية</th>
                            <th>الطبيب والدخول</th>
                            <th class="text-center pe-3">الإجراء</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($emergencies as $emergency)
                        @php
                            $patientRowName = $emergency->patient?->user?->name ?? $emergency->emergencyPatient?->name ?? 'مريض غير معروف';
                            $firstChar = mb_substr(trim($patientRowName), 0, 1, 'UTF-8') ?: '؟';
                            $surgeryBooking = $emergency->latestSurgery;
                            $bedBooking = $emergency->latestBedReservation;
                            $isRowUnpaid = ($emergency->payment_status !== 'paid' && $emergency->payment_status !== 'waived') && $emergency->hasUnpaidDues();

                            $priorityMap = [
                                'critical' => ['label' => 'حرج', 'class' => 'bg-danger text-white', 'icon' => 'fa-exclamation-circle'],
                                'urgent' => ['label' => 'عاجل', 'class' => 'bg-warning text-dark', 'icon' => 'fa-bolt'],
                                'high' => ['label' => 'عاجل', 'class' => 'bg-warning text-dark', 'icon' => 'fa-bolt'],
                                'semi_urgent' => ['label' => 'شبه عاجل', 'class' => 'bg-info-subtle text-info-emphasis border border-info-subtle', 'icon' => 'fa-clock'],
                                'non_urgent' => ['label' => 'عادي', 'class' => 'bg-light text-secondary border', 'icon' => 'fa-check'],
                            ];
                            $prio = $priorityMap[$emergency->priority] ?? ['label' => 'غير محدد', 'class' => 'bg-light text-muted border', 'icon' => 'fa-minus'];
                        @endphp
                        <tr class="{{ $emergency->status === 'cancelled' ? 'opacity-75 bg-light' : '' }}">
                            <td class="ps-3 text-muted fw-bold">{{ $loop->iteration }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2.5">
                                    <div class="rounded-circle {{ $emergency->priority === 'critical' ? 'bg-danger' : 'bg-primary' }} text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 36px; height: 36px; font-size: 0.9rem;">
                                        {{ $firstChar }}
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark">
                                            {{ $patientRowName }}
                                            @if(!$emergency->patient && $emergency->emergencyPatient)
                                                <small class="text-muted fw-normal">(طوارئ)</small>
                                            @endif
                                        </div>
                                        <div class="d-flex align-items-center gap-1 flex-wrap mt-0.5">
                                            <small class="text-muted font-monospace">#{{ $emergency->id }}</small>
                                            @if($emergency->patient?->healthInsuranceCategory || ($emergency->patient?->insurance_type && $emergency->patient?->insurance_type !== 'none'))
                                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-0" style="font-size: 0.68rem;">
                                                    <i class="fas fa-shield-alt me-1"></i>{{ $emergency->patient?->healthInsuranceCategory?->name ?? 'ضمان صحي' }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="badge {{ $prio['class'] }} rounded-pill px-2.5 py-1">
                                    <i class="fas {{ $prio['icon'] }} me-1"></i>{{ $prio['label'] }}
                                </span>
                            </td>
                            <td class="text-center">
                                @if($emergency->requires_surgery && $surgeryBooking)
                                    <div class="d-flex flex-column align-items-center">
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-1">
                                            <i class="fas fa-procedures me-1"></i> محول لعمليات #{{ $surgeryBooking->id }}
                                        </span>
                                        @if($surgeryBooking->room)
                                            <small class="text-muted mt-0.5" style="font-size: 0.72rem;">غ {{ $surgeryBooking->room->room_number }}</small>
                                        @endif
                                    </div>
                                @elseif($emergency->requires_admission && $bedBooking)
                                    <div class="d-flex flex-column align-items-center">
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2.5 py-1 fw-bold">
                                            <i class="fas fa-bed me-1"></i> محول لرقود
                                        </span>
                                        @if($bedBooking->room)
                                            <small class="text-muted mt-0.5" style="font-size: 0.72rem;">غ {{ $bedBooking->room->room_number }}</small>
                                        @endif
                                    </div>
                                @elseif($emergency->status === 'discharged')
                                    <div class="d-flex flex-column align-items-center">
                                        @if($emergency->discharge_type === 'recovered')
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1">
                                                <i class="fas fa-check-circle me-1"></i> خرج متعافي
                                            </span>
                                        @elseif($emergency->discharge_type === 'against_medical_advice')
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-2.5 py-1 fw-bold">
                                                <i class="fas fa-exclamation-triangle me-1"></i> على مسؤوليته
                                            </span>
                                        @elseif($emergency->discharge_type === 'transferred_to_consultation')
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill px-2.5 py-1 fw-bold">
                                                <i class="fas fa-clinic-medical me-1"></i> تحويل استشارية
                                            </span>
                                        @elseif($emergency->discharge_type === 'deceased')
                                            <span class="badge bg-dark text-white rounded-pill px-2.5 py-1 fw-bold">
                                                <i class="fas fa-heart-broken me-1 text-danger"></i> متوفي
                                            </span>
                                        @else
                                            <span class="badge bg-secondary-subtle text-secondary rounded-pill px-2.5 py-1">
                                                <i class="fas fa-sign-out-alt me-1"></i> تم الخروج
                                            </span>
                                        @endif
                                        @if($emergency->discharge_time)
                                            <small class="text-muted mt-0.5" style="font-size: 0.72rem;">خروج: {{ $emergency->discharge_time->format('H:i') }}</small>
                                        @endif
                                    </div>
                                @elseif($emergency->status === 'cancelled')
                                    <span class="badge bg-secondary text-white rounded-pill px-2.5 py-1">
                                        <i class="fas fa-ban me-1"></i> ملغاة
                                    </span>
                                @else
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill px-2.5 py-1">
                                        <i class="fas fa-notes-medical me-1"></i> قيد المتابعة
                                    </span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($emergency->status === 'cancelled')
                                    <span class="badge bg-light text-muted border rounded-pill px-2.5 py-1">ملغاة</span>
                                @elseif($emergency->payment_status === 'waived')
                                    <span class="badge bg-secondary-subtle text-secondary rounded-pill px-2.5 py-1">معفى</span>
                                @elseif(!$isRowUnpaid)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1">
                                        <i class="fas fa-check me-1"></i> مسدد
                                    </span>
                                @else
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2.5 py-1">
                                        <i class="fas fa-clock me-1"></i> غير مسدد
                                    </span>
                                @endif
                            </td>
                            <td>
                                @if($emergency->doctor)
                                    <div class="fw-semibold text-dark small"><i class="fas fa-user-md text-primary me-1"></i>{{ $emergency->doctor->user->name ?? $emergency->doctor->name ?? 'غير محدد' }}</div>
                                @else
                                    <div class="text-muted small">بدون طبيب</div>
                                @endif
                                <small class="text-muted font-monospace">{{ $emergency->created_at->format('Y-m-d H:i') }}</small>
                            </td>
                            <td class="text-center pe-3">
                                <div class="d-flex align-items-center justify-content-center gap-1">
                                    @if($emergency->status === 'cancelled')
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill disabled" disabled title="هذه الحالة ملغاة ومغلقة نهائياً">
                                            <i class="fas fa-lock me-1 text-danger"></i> ملغاة
                                        </button>
                                    @elseif($emergency->status === 'discharged')
                                        <a href="{{ route('emergency.show', $emergency) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold" title="عرض ملف الحالة وسجل الفحص">
                                            <i class="fas fa-file-medical me-1"></i> ملف الكشف
                                        </a>
                                        @if($isRowUnpaid)
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill disabled" disabled title="معلق: بانتظار تسديد الرسوم في الكاشير">
                                                <i class="fas fa-lock text-danger"></i>
                                            </button>
                                        @else
                                            <a href="{{ route('emergency.medical-report', $emergency) }}" target="_blank" class="btn btn-sm btn-outline-danger rounded-pill" title="التقرير الطبي للحالة (طباعة / PDF / QR)">
                                                <i class="fas fa-print"></i>
                                            </a>
                                        @endif
                                    @else
                                        <a href="{{ route('emergency.show', $emergency) }}" class="btn btn-sm btn-success rounded-pill px-3 fw-bold shadow-xs" title="فتح محطة كشف الطوارئ">
                                            <i class="fas fa-stethoscope me-1"></i> فتح الكشف
                                        </a>
                                        @if($isRowUnpaid)
                                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill disabled" disabled title="معلق: بانتظار تسديد الرسوم في الكاشير">
                                                <i class="fas fa-lock text-danger"></i>
                                            </button>
                                        @else
                                            <a href="{{ route('emergency.medical-report', $emergency) }}" target="_blank" class="btn btn-sm btn-outline-danger rounded-pill" title="التقرير الطبي للحالة (طباعة / PDF / QR)">
                                                <i class="fas fa-print"></i>
                                            </a>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center py-5">
                                <i class="fas fa-ambulance fa-3x text-muted opacity-50 mb-2"></i>
                                <p class="text-muted mb-0">لا توجد حالات طوارئ مطابقة حالياً</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($emergencies->hasPages())
            <div class="d-flex justify-content-center p-3 border-top">
                {{ $emergencies->links() }}
            </div>
            @endif
        </div>
    </div>
    @endif
</div>

<script>
    function updateEmergencyPaymentStatus() {
        axios.get('{{ route('cashier.emergency.payment.status') }}')
            .then(function(response) {
                var pending = response.data.pending || 0;
                var alertHolder = document.getElementById('emergency-payment-alert-holder');
                if (!alertHolder) {
                    var container = document.querySelector('.container-fluid');
                    var div = document.createElement('div');
                    div.id = 'emergency-payment-alert-holder';
                    div.className = 'row mb-3';
                    container.insertBefore(div, container.firstChild.nextSibling.nextSibling);
                    alertHolder = div;
                }

                if (pending > 0) {
                    alertHolder.innerHTML = '<div class="col-12"><div class="alert alert-danger">' +
                        '<i class="fas fa-exclamation-triangle me-2"></i>' +
                        'هناك ' + pending + ' حالة طوارئ غير مدفوعة في الكاشير. <strong>الطباعة مغلقة حتى السداد</strong>.' +
                        '</div></div>';
                } else {
                    alertHolder.innerHTML = '<div class="col-12"><div class="alert alert-success">' +
                        '<i class="fas fa-check-circle me-2"></i>' +
                        'جميع حالات الطوارئ المدعومة حتى الآن تم دفعها في الكاشير.' +
                        '</div></div>';
                }

                var indicator = document.getElementById('emergency-live-indicator');
                if (indicator) {
                    if (pending > 0) {
                        indicator.className = 'badge bg-danger';
                        indicator.innerHTML = '<i class="fas fa-circle fa-xs"></i> غير مدفوع';
                    } else {
                        indicator.className = 'badge bg-success';
                        indicator.innerHTML = '<i class="fas fa-circle fa-xs"></i> مباشر';
                    }
                }

                var lastUpdate = document.getElementById('emergency-last-update');
                if (lastUpdate) {
                    lastUpdate.textContent = 'آخر تحديث: ' + new Date().toLocaleTimeString('ar-IQ');
                }
            })
            .catch(function(error) {
                console.error('خطأ في تحديث حالة الدفع:', error);
            });
    }
</script>

<style>
    @@keyframes pulse {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.5; }
    }

    #emergency-live-indicator {
        animation: pulse 2s ease-in-out infinite;
    }

    .emergency-action-btn {
        min-width: 38px;
        padding: 0.45rem 0.55rem;
        border-radius: 0.85rem;
        border: 1px solid transparent;
        color: #ffffff;
        background: #f8fafc;
        transition: transform 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
    }

    .emergency-action-btn i {
        font-size: 0.9rem;
    }

    .emergency-action-btn:hover,
    .emergency-action-btn:focus {
        transform: translateY(-1px);
        box-shadow: 0 6px 14px rgba(15, 23, 42, 0.12);
    }

    .emergency-action-btn--red {
        background-color: #dc3545;
        border-color: #dc3545;
    }

    .emergency-action-btn--green {
        background-color: #198754;
        border-color: #198754;
    }

    .emergency-action-btn--blue {
        background-color: #0d6efd;
        border-color: #0d6efd;
    }

    .emergency-action-btn--teal {
        background-color: #20c997;
        border-color: #20c997;
    }

    .emergency-action-btn--red,
    .emergency-action-btn--yellow {
        background-color: #f59e0b;
        border-color: #f59e0b;
    }

    .emergency-action-btn--green,
    .emergency-action-btn--blue,
    .emergency-action-btn--teal,
    .emergency-action-btn--yellow {
        color: #ffffff;
    }
</style>

@endsection
