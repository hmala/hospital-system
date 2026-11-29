@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    {{-- Header Card --}}
    <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" style="background: linear-gradient(135deg, #ffffff 0%, #fff1f2 100%); border: 1px solid #fecdd3 !important;">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-4 d-flex align-items-center justify-content-center shadow-xs" 
                         style="width: 52px; height: 52px; background: linear-gradient(135deg, #e11d48 0%, #be123c 100%); color: #fff;">
                        <i class="fas fa-trash-alt fa-lg"></i>
                    </div>
                    <div>
                        <h3 class="fw-bold mb-1 text-slate-800" style="font-size: 1.35rem;">
                            {{ __("سلة محذوفات طلبات الأشعة (العمليات الجراحية)") }}
                        </h3>
                        <p class="text-muted small mb-0">
                            {{ __("استعراض طلبات الأشعة المحذوفة مع إمكانية استعادتها فورياً أو حذفها نهائياً") }}
                        </p>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <a href="{{ route('staff.surgery-radiology-tests.index') }}" class="btn btn-outline-secondary rounded-pill px-3.5 py-2 fw-semibold shadow-2xs d-inline-flex align-items-center gap-1.5">
                        <i class="fas {{ app()->getLocale() === 'en' ? 'fa-arrow-right' : 'fa-arrow-left' }}"></i>
                        <span>{{ __("العودة لطلبات الأشعة") }}</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-xs" role="alert">
            <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-xs" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Search Form --}}
    <div class="card shadow-sm mb-4 border-0 rounded-4">
        <div class="card-body">
            <form method="GET" action="{{ route('staff.surgery-radiology-tests.trash') }}" class="row g-3">
                <div class="col-md-9">
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                        <input type="text" class="form-control border-start-0" id="search" name="search" value="{{ request('search') }}" placeholder="{{ __("ابحث باسم المريض، نوع العملية، أو اسم الفحص الإشعاعي...") }}">
                    </div>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold w-100">
                        <i class="fas fa-search me-1"></i>{{ __("بحث") }}
                    </button>
                    @if(request('search'))
                    <a href="{{ route('staff.surgery-radiology-tests.trash') }}" class="btn btn-light border rounded-pill px-3">
                        <i class="fas fa-undo"></i>
                    </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- Table Card --}}
    <div class="card shadow-sm border-0 rounded-4 overflow-hidden">
        <div class="card-header bg-danger text-white py-3 px-4 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold">
                <i class="fas fa-trash-restore me-2"></i>
                {{ __("قائمة الطلبات المحذوفة مؤقتاً") }} ({{ $trashedTests->total() }})
            </h6>
        </div>
        <div class="card-body p-0">
            @if($trashedTests->count() > 0)
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 60px;">#</th>
                            <th>{{ __("المريض") }}</th>
                            <th>{{ __("نوع العملية") }}</th>
                            <th>{{ __("الفحص الإشعاعي") }}</th>
                            <th>{{ __("تاريخ الحذف") }}</th>
                            <th class="text-center" style="width: 220px;">{{ __("الإجراءات") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($trashedTests as $test)
                        <tr>
                            <td class="text-center">{{ $loop->iteration }}</td>
                            <td>
                                <div class="fw-bold text-dark">{{ optional($test->surgery?->patient?->user)->name ?? __('غير محدد') }}</div>
                                <small class="text-muted">ID: {{ $test->surgery?->patient_id ?? '-' }}</small>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">{{ $test->surgery?->surgery_type ?? '-' }}</span>
                            </td>
                            <td>
                                @if($test->radiologyType)
                                    <div class="fw-semibold text-primary">{{ $test->radiologyType->name }}</div>
                                    <small class="text-muted">{{ $test->radiologyType->category ?? '' }}</small>
                                @else
                                    <span class="badge bg-warning-subtle text-warning border">{{ __('غير محدد بعد') }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="small fw-semibold text-danger">{{ optional($test->deleted_at)->format('Y-m-d H:i') }}</div>
                                <small class="text-muted">{{ optional($test->deleted_at)->diffForHumans() }}</small>
                            </td>
                            <td class="text-center">
                                <div class="d-inline-flex align-items-center gap-1.5">
                                    {{-- استعادة --}}
                                    <form action="{{ route('staff.surgery-radiology-tests.restore', $test->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-success rounded-pill px-3 fw-bold shadow-xs" title="{{ __('استعادة الفحص لقائمة العمليات النشطة') }}">
                                            <i class="fas fa-undo-alt me-1"></i>{{ __("استعادة") }}
                                        </button>
                                    </form>

                                    {{-- حذف نهائي --}}
                                    @hasrole('admin|super_admin')
                                    <form action="{{ route('staff.surgery-radiology-tests.force-delete', $test->id) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ __('تحذير شديد: هل أنت متأكد من الحذف النهائي لهذا الفحص؟ لا يمكن التراجع عن هذه الخطوة إطلاقاً.') }}');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-2.5 fw-semibold shadow-2xs" title="{{ __('حذف نهائي من قاعدة البيانات') }}">
                                            <i class="fas fa-times-circle me-1"></i>{{ __("حذف نهائي") }}
                                        </button>
                                    </form>
                                    @endhasrole
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3">
                {{ $trashedTests->links() }}
            </div>
            @else
            <div class="text-center py-5 text-muted">
                <i class="fas fa-trash fa-3x mb-3 text-secondary opacity-50"></i>
                <div class="fw-bold fs-6">{{ __("سلة المحذوفات فارغة حالياً") }}</div>
                <small class="text-muted">{{ __("لا توجد أي طلبات أشعة محذوفة مؤقتاً") }}</small>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
