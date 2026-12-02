<!-- resources/views/departments/index.blade.php -->
@extends('layouts.app')

@section('content')
<div class="container-fluid">
    @php
        $tab = $activeTab ?? request('tab', 'clinics');
        $orLocations = $orLocations ?? collect();
        $operationTheaters = $operationTheaters ?? collect();
        $costCenters = $costCenters ?? collect();
        $revenueAccounts = $revenueAccounts ?? collect();
        $canManageDepts = auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
    @endphp
    <div class="row mb-3">
        <div class="col-12">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="mb-1"><i class="fas fa-clinic-medical me-2"></i>إدارة العيادات والأقسام وصالات العمليات</h2>
                    <p class="text-muted small mb-0">إدارة العيادات الاستشارية وصالات العمليات الجراحية وربط كل صالة وقسم بمركز الكلفة وحساب الإيراد.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @if($canManageDepts || auth()->user()->can('create departments'))
                    <a href="{{ route('departments.create') }}" class="btn btn-primary">
                        <i class="fas fa-plus me-2"></i>إضافة عيادة / قسم
                    </a>
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addOrLocationModal">
                        <i class="fas fa-procedures me-2"></i>إضافة صالة عمليات
                    </button>
                    @endif
                    <a href="{{ route('accounting.cost-centers.index') }}" class="btn btn-outline-dark">
                        <i class="fas fa-sitemap me-1"></i>شجرة مراكز الكلفة
                    </a>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <ul class="mb-0">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <ul class="nav nav-pills mb-3 gap-2" id="departmentsAdminTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $tab !== 'theaters' ? 'active' : '' }} fw-bold" id="clinics-tab" data-bs-toggle="pill" data-bs-target="#clinics-pane" type="button" role="tab">
                <i class="fas fa-clinic-medical me-1"></i>العيادات والأقسام ({{ $departments->total() }})
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $tab === 'theaters' ? 'active' : '' }} fw-bold" id="theaters-tab" data-bs-toggle="pill" data-bs-target="#theaters-pane" type="button" role="tab">
                <i class="fas fa-procedures me-1"></i>صالات العمليات ومراكز الكلفة ({{ $orLocations->count() }})
            </button>
        </li>
    </ul>

    <div class="tab-content" id="departmentsAdminTabsContent">
        <div class="tab-pane fade {{ $tab !== 'theaters' ? 'show active' : '' }}" id="clinics-pane" role="tabpanel">
            <div class="row">
                <div class="col-12">
                    <div class="card shadow-sm">
                        <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>اسم العيادة</th>
                                    <th>مدير القسم</th>
                                    <th>النوع</th>
                                    <th>رقم الغرفة</th>
                                    <th>أجر الكشف</th>
                                    <th>أوقات العمل</th>
                                    <th>مواعيد اليوم</th>
                                    <th>الربط المالي والمحاسبي</th>
                                    <th>الحالة</th>
                                    <th>الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($departments as $department)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td><strong>{{ $department->name }}</strong></td>
                                    <td>
                                        @if($department->manager)
                                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">
                                                <i class="fas fa-user-tie me-1"></i>{{ $department->manager->name }}
                                            </span>
                                        @else
                                            <span class="text-muted small">— غير محدد —</span>
                                        @endif
                                    </td>
                                    <td><span class="badge bg-info">{{ $department->getTypeText() }}</span></td>
                                    <td>{{ $department->room_number }}</td>
                                    <td><span class="text-success">{{ number_format($department->consultation_fee) }} د.ع</span></td>
                                    <td><small>{{ $department->working_hours_start ? $department->working_hours_start->format('h:i A') : 'غير محدد' }} - {{ $department->working_hours_end ? $department->working_hours_end->format('h:i A') : 'غير محدد' }}</small></td>
                                    <td><span class="badge bg-primary">{{ $department->today_appointments_count }}</span></td>
                                    <td>
                                        <div class="d-flex flex-column gap-1">
                                            @if($department->costCenter)
                                                <span class="badge bg-secondary bg-opacity-10 text-dark border border-secondary border-opacity-25 text-start" title="مركز الكلفة">
                                                    <i class="fas fa-sitemap text-primary me-1"></i>[{{ $department->costCenter->code }}] {{ $department->costCenter->name }}
                                                </span>
                                            @else
                                                <span class="text-muted small">— مركز كلفة غير محدد —</span>
                                            @endif

                                            @if($department->revenueAccount)
                                                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 text-start" title="حساب الإيراد">
                                                    <i class="fas fa-file-invoice-dollar me-1"></i>[{{ $department->revenueAccount->code }}] {{ $department->revenueAccount->name }}
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>@if($department->is_active)<span class="badge bg-success">نشط</span>@else<span class="badge bg-danger">غير نشط</span>@endif</td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            @if(auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin']) || auth()->user()->can('view departments'))
                                            <a href="{{ route('departments.show', $department) }}" class="btn btn-info" title="عرض"><i class="fas fa-eye"></i></a>
                                            @endif
                                            @if(auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin']) || auth()->user()->can('edit departments'))
                                            <a href="{{ route('departments.edit', $department) }}" class="btn btn-warning" title="تعديل"><i class="fas fa-edit"></i></a>
                                            @endif
                                            @if(auth()->user()->hasRole(['admin', 'admin-hsop', 'hospital_admin']) || auth()->user()->can('delete departments'))
                                            <form action="{{ route('departments.destroy', $department) }}" method="POST" class="d-inline">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-danger" title="حذف" onclick="return confirm('هل أنت متأكد من حذف العيادة؟')"><i class="fas fa-trash"></i></button>
                                            </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="11" class="text-center text-muted py-4">
                                        <i class="fas fa-clinic-medical fa-3x mb-3"></i><br>لا توجد عيادات مضافة حتى الآن
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-center mt-4">{{ $departments->links() }}</div>
                </div>
            </div>
        </div>
    </div>
        </div>

        <!-- تبويب صالات العمليات ومراكز الكلفة -->
        <div class="tab-pane fade {{ $tab === 'theaters' ? 'show active' : '' }}" id="theaters-pane" role="tabpanel">
            <div class="card shadow-sm mb-4 border-primary border-opacity-25">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="fw-bold mb-1 text-dark">
                            <i class="fas fa-procedures text-primary me-2"></i>صالات العمليات الفعلية وربطها بمراكز التكلفة
                        </h5>
                        <p class="text-muted small mb-0">
                            اربط كل صالة عمليات (1 إلى 6 أو أكثر) بمركز الكلفة الخاص بها وحساب الإيراد، ليتم ترحيل قيود العمليات على مركز كلفة الصالة الفعلي تلقائياً.
                        </p>
                    </div>
                    @if($canManageDepts || auth()->user()->can('create departments'))
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addOrLocationModal">
                            <i class="fas fa-plus me-1"></i> إضافة صالة عمليات جديدة
                        </button>
                    @endif
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th class="ps-3">#</th>
                                    <th>اسم الصالة</th>
                                    <th>الكود</th>
                                    <th>مركز الكلفة المربوط</th>
                                    <th>حساب الإيراد (اختياري)</th>
                                    <th class="text-center pe-3">حفظ / حذف</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($orLocations as $orLoc)
                                    <tr>
                                        <td class="ps-3 fw-bold text-muted">{{ $loop->iteration }}</td>
                                        <td>
                                            <form id="or-loc-form-{{ $orLoc->id }}" method="POST" action="{{ route('departments.or-locations.update', $orLoc->id) }}" class="d-none">
                                                @csrf
                                                @method('PATCH')
                                            </form>
                                            <input type="text" name="name" form="or-loc-form-{{ $orLoc->id }}" value="{{ $orLoc->name }}" class="form-control form-control-sm fw-bold" required>
                                        </td>
                                        <td style="width: 120px;">
                                            <input type="text" name="code" form="or-loc-form-{{ $orLoc->id }}" value="{{ $orLoc->code }}" class="form-control form-control-sm font-monospace" placeholder="OR-1">
                                        </td>
                                        <td>
                                            <select name="cost_center_id" form="or-loc-form-{{ $orLoc->id }}" class="form-select form-select-sm">
                                                <option value="">-- بدون مركز كلفة محدد --</option>
                                                @foreach($costCenters as $cc)
                                                    <option value="{{ $cc->id }}" {{ (int) $orLoc->cost_center_id === (int) $cc->id ? 'selected' : '' }}>
                                                        [{{ $cc->code }}] {{ $cc->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <select name="revenue_account_id" form="or-loc-form-{{ $orLoc->id }}" class="form-select form-select-sm">
                                                <option value="">-- الافتراضي (4312111 صالات العمليات) --</option>
                                                @foreach($revenueAccounts as $revAcc)
                                                    <option value="{{ $revAcc->id }}" {{ (int) $orLoc->revenue_account_id === (int) $revAcc->id ? 'selected' : '' }}>
                                                        [{{ $revAcc->code }}] {{ $revAcc->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="text-center pe-3">
                                            <div class="d-flex justify-content-center gap-1">
                                                @if($canManageDepts || auth()->user()->can('edit departments'))
                                                    <button type="submit" form="or-loc-form-{{ $orLoc->id }}" class="btn btn-sm btn-primary" title="حفظ الربط">
                                                        <i class="fas fa-save me-1"></i>حفظ
                                                    </button>
                                                @endif
                                                @if($canManageDepts || auth()->user()->can('delete departments'))
                                                    <form method="POST" action="{{ route('departments.or-locations.destroy', $orLoc->id) }}" onsubmit="return confirm('هل أنت متأكد من حذف الصالة؟');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="حذف">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">لا توجد صالات عمليات مسجلة بعد.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- صالات قائمة انتظار العمليات -->
            <div class="card shadow-sm border-secondary border-opacity-25">
                <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold small text-dark">
                        <i class="fas fa-clock text-secondary me-1"></i>صالات جدول انتظار العمليات (Operational Waiting Board Theaters)
                    </span>
                    @if($canManageDepts || auth()->user()->can('create departments'))
                        <button type="button" class="btn btn-outline-primary btn-xs" data-bs-toggle="modal" data-bs-target="#addWaitingTheaterModal">
                            <i class="fas fa-plus me-1"></i> إضافة صالة انتظار
                        </button>
                    @endif
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th class="ps-3">#</th>
                                    <th>الاسم</th>
                                    <th>الكود</th>
                                    <th>مركز الكلفة</th>
                                    <th>الحالة</th>
                                    <th class="text-center pe-3">إجراء</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($operationTheaters as $th)
                                    <tr>
                                        <td class="ps-3 text-muted">{{ $loop->iteration }}</td>
                                        <td>
                                            <form id="th-form-{{ $th->id }}" method="POST" action="{{ route('departments.theaters.update', $th->id) }}" class="d-none">
                                                @csrf
                                                @method('PATCH')
                                            </form>
                                            <input type="text" name="name" form="th-form-{{ $th->id }}" value="{{ $th->name }}" class="form-control form-control-sm" required>
                                        </td>
                                        <td style="width: 110px;">
                                            <input type="text" name="code" form="th-form-{{ $th->id }}" value="{{ $th->code }}" class="form-control form-control-sm font-monospace">
                                        </td>
                                        <td>
                                            <select name="cost_center_id" form="th-form-{{ $th->id }}" class="form-select form-select-sm">
                                                <option value="">-- غير محدد --</option>
                                                @foreach($costCenters as $cc)
                                                    <option value="{{ $cc->id }}" {{ (int) $th->cost_center_id === (int) $cc->id ? 'selected' : '' }}>
                                                        [{{ $cc->code }}] {{ $cc->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="is_active" value="1" form="th-form-{{ $th->id }}" {{ $th->is_active ? 'checked' : '' }}>
                                                <label class="form-check-label small">{{ $th->is_active ? 'نشط' : 'معطل' }}</label>
                                            </div>
                                        </td>
                                        <td class="text-center pe-3">
                                            <div class="d-flex justify-content-center gap-1">
                                                @if($canManageDepts || auth()->user()->can('edit departments'))
                                                    <button type="submit" form="th-form-{{ $th->id }}" class="btn btn-xs btn-primary">حفظ</button>
                                                @endif
                                                @if($canManageDepts || auth()->user()->can('delete departments'))
                                                    <form method="POST" action="{{ route('departments.theaters.destroy', $th->id) }}" onsubmit="return confirm('تأكيد حذف/تعطيل الصالة؟');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-xs btn-outline-danger"><i class="fas fa-trash"></i></button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-3 small">لا توجد صالات انتظار مسجلة.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Add New OR Location -->
<div class="modal fade" id="addOrLocationModal" tabindex="-1" aria-hidden="true" dir="rtl">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form method="POST" action="{{ route('departments.or-locations.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="fas fa-procedures text-primary me-1"></i> إضافة صالة عمليات جديدة</h5>
                    <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">اسم صالة العمليات <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" placeholder="مثلاً: صالة العمليات 7" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">كود الصالة</label>
                        <input type="text" name="code" class="form-control font-monospace" placeholder="OR-7">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">مركز الكلفة الخاص بالصالة</label>
                        <select name="cost_center_id" class="form-select">
                            <option value="">-- اختر مركز الكلفة --</option>
                            @foreach($costCenters as $cc)
                                <option value="{{ $cc->id }}">[{{ $cc->code }}] {{ $cc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">حساب الإيراد (اختياري)</label>
                        <select name="revenue_account_id" class="form-select">
                            <option value="">-- الافتراضي (4312111 صالات العمليات) --</option>
                            @foreach($revenueAccounts as $revAcc)
                                <option value="{{ $revAcc->id }}">[{{ $revAcc->code }}] {{ $revAcc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="sync_waiting_theater" value="1" id="syncWaitingCheck" checked>
                        <label class="form-check-label small" for="syncWaitingCheck">إضافتها أيضاً لقائمة انتظار العمليات</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">حفظ الصالة</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Add New Waiting Theater -->
<div class="modal fade" id="addWaitingTheaterModal" tabindex="-1" aria-hidden="true" dir="rtl">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form method="POST" action="{{ route('departments.theaters.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="fas fa-clock text-primary me-1"></i> إضافة صالة لجدول الانتظار</h5>
                    <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">اسم الصالة <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" placeholder="صالة رقم 2" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">الكود</label>
                        <input type="text" name="code" class="form-control font-monospace" placeholder="TH-2">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">مركز الكلفة</label>
                        <select name="cost_center_id" class="form-select">
                            <option value="">-- غير محدد --</option>
                            @foreach($costCenters as $cc)
                                <option value="{{ $cc->id }}">[{{ $cc->code }}] {{ $cc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">حفظ</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection