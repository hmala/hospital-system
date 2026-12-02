@extends('accounting.layout')

@section('title', 'واجهة الشركات الدائنة والمجهزين (232142)')

@section('accounting_content')
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 border-start border-primary border-4 h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold d-block">الشركات المسجلة</span>
                        <h3 class="fw-bold text-primary mb-0 mt-1">{{ number_format($stats['total_companies']) }}</h3>
                        <span class="badge bg-primary bg-opacity-10 text-primary small mt-1">نشطة: {{ number_format($stats['active_companies']) }}</span>
                    </div>
                    <div class="rounded-circle bg-primary bg-opacity-10 p-3 text-primary">
                        <i class="fas fa-building fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 border-start border-success border-4 h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold d-block">إجمالي المستحقات (دائن)</span>
                        <h4 class="fw-bold text-success mb-0 mt-1">{{ number_format($stats['total_credited']) }}</h4>
                        <span class="text-muted small">د.ع</span>
                    </div>
                    <div class="rounded-circle bg-success bg-opacity-10 p-3 text-success">
                        <i class="fas fa-arrow-circle-down fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 border-start border-info border-4 h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold d-block">إجمالي المدفوع (مدين)</span>
                        <h4 class="fw-bold text-info mb-0 mt-1">{{ number_format($stats['total_debited']) }}</h4>
                        <span class="text-muted small">د.ع</span>
                    </div>
                    <div class="rounded-circle bg-info bg-opacity-10 p-3 text-info">
                        <i class="fas fa-money-check-alt fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm rounded-4 border-start border-danger border-4 h-100">
            <div class="card-body p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold d-block">رصيد الحساب الأب ({{ $parentAccount->code }})</span>
                        <h4 class="fw-bold text-danger mb-0 mt-1">{{ number_format($stats['net_payable_balance']) }}</h4>
                        <span class="text-muted small">د.ع (صافي الالتزام)</span>
                    </div>
                    <div class="rounded-circle bg-danger bg-opacity-10 p-3 text-danger">
                        <i class="fas fa-balance-scale-right fa-lg"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-white border-bottom p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold mb-1 text-dark">
                    <i class="fas fa-building text-primary me-2"></i>
                    دليل وحسابات الشركات المتعاملة (فرع {{ $parentAccount->code }} - {{ $parentAccount->name }})
                </h5>
                <p class="text-muted small mb-0">
                    كل شركة تُضاف هنا تحصل تلقائياً على رقم حساب فرعي مستقل تحت <span class="badge bg-secondary font-monospace">{{ $parentAccount->code }}</span> وتظهر مباشرة في شيت تصفية العمليات والسندات.
                </p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-primary rounded-3 px-4 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#addCompanyModal">
                    <i class="fas fa-plus-circle me-1"></i> إضافة شركة جديدة
                </button>
            </div>
        </div>

        <form method="GET" action="{{ route('accounting.companies.index') }}" class="row g-2 mt-3">
            <div class="col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="بحث باسم الشركة، رقم الحساب (232142...)، الهاتف أو المخول...">
                </div>
            </div>
            <div class="col-md-3">
                <select name="category" class="form-select form-select-sm">
                    <option value="">كل التصنيفات</option>
                    @foreach(['أجهزة طبية ومناظير', 'مستلزمات جراحية', 'أدوية ومذاخر', 'مختبر وأشعة', 'صيانة وخدمات', 'أخرى'] as $cat)
                        <option value="{{ $cat }}" {{ $category === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                    @endforeach
                    @foreach($categories as $extraCat)
                        @if(!in_array($extraCat, ['أجهزة طبية ومناظير', 'مستلزمات جراحية', 'أدوية ومذاخر', 'مختبر وأشعة', 'صيانة وخدمات', 'أخرى'], true))
                            <option value="{{ $extraCat }}" {{ $category === $extraCat ? 'selected' : '' }}>{{ $extraCat }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>الكل</option>
                    <option value="active" {{ $status === 'active' ? 'selected' : '' }}>الفعالة فقط</option>
                    <option value="inactive" {{ $status === 'inactive' ? 'selected' : '' }}>الموقوفة فقط</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">تصفية</button>
                @if($search !== '' || $category !== '' || $status !== 'all')
                    <a href="{{ route('accounting.companies.index') }}" class="btn btn-sm btn-outline-secondary" title="إلغاء الفلاتر">
                        <i class="fas fa-times"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>

    <div class="card-body p-0">
        @if($companies->isEmpty())
            <div class="text-center py-5">
                <div class="mb-3 text-muted">
                    <i class="fas fa-building fa-4x opacity-25"></i>
                </div>
                <h5 class="fw-bold text-secondary">لا توجد شركات مضافة حتى الآن</h5>
                <p class="text-muted small mb-3">اضغط على زر "إضافة شركة جديدة" لفتح حساب دائن فرعي تلقائي لها تحت {{ $parentAccount->code }}.</p>
                <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addCompanyModal">
                    <i class="fas fa-plus me-1"></i> إضافة أول شركة
                </button>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-nowrap">
                    <thead class="table-light text-secondary small fw-bold">
                        <tr>
                            <th class="ps-3">#</th>
                            <th>اسم الشركة</th>
                            <th>رقم الحساب (الشجرة)</th>
                            <th>التصنيف</th>
                            <th>المخول والهاتف</th>
                            <th class="text-center">المستحقات (دائن)</th>
                            <th class="text-center">المدفوع (مدين)</th>
                            <th class="text-center">الرصيد المتبقي</th>
                            <th class="text-center">الحالة</th>
                            <th class="text-center pe-3">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($companies as $idx => $company)
                            <tr>
                                <td class="ps-3 text-muted fw-semibold">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="fw-bold text-dark">{{ $company->name }}</div>
                                    @if($company->notes)
                                        <small class="text-muted d-block text-truncate" style="max-width: 240px;">{{ $company->notes }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if($company->account)
                                        <span class="badge bg-dark font-monospace fs-7 px-2 py-1">{{ $company->account->code }}</span>
                                    @else
                                        <span class="badge bg-secondary">غير مربوط</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">{{ $company->category ?: 'عام' }}</span>
                                </td>
                                <td class="small">
                                    <div>{{ $company->contact_person ?: '-' }}</div>
                                    @if($company->phone)
                                        <div class="text-muted"><i class="fas fa-phone-alt me-1"></i>{{ $company->phone }}</div>
                                    @endif
                                </td>
                                <td class="text-center fw-semibold text-success">{{ number_format($company->total_credit) }} د.ع</td>
                                <td class="text-center fw-semibold text-info">{{ number_format($company->total_debit) }} د.ع</td>
                                <td class="text-center">
                                    <span class="fw-bold {{ $company->net_balance > 0 ? 'text-danger' : 'text-secondary' }}">
                                        {{ number_format($company->net_balance) }} د.ع
                                    </span>
                                </td>
                                <td class="text-center">
                                    @if($company->is_active)
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">نشط</span>
                                    @else
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary border">موقوف</span>
                                    @endif
                                </td>
                                <td class="text-center pe-3">
                                    <div class="btn-group btn-group-sm">
                                        <a href="{{ route('accounting.companies.show', $company->id) }}" class="btn btn-outline-primary" title="كشف حساب الشركة والحركات">
                                            <i class="fas fa-file-invoice-dollar me-1"></i> كشف حساب
                                        </a>
                                        <button type="button"
                                                class="btn btn-outline-secondary edit-company-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editCompanyModal"
                                                data-action="{{ route('accounting.companies.update', $company->id) }}"
                                                data-name="{{ $company->name }}"
                                                data-category="{{ $company->category }}"
                                                data-contact="{{ $company->contact_person }}"
                                                data-phone="{{ $company->phone }}"
                                                data-email="{{ $company->email }}"
                                                data-address="{{ $company->address }}"
                                                data-notes="{{ $company->notes }}"
                                                title="تعديل بيانات الشركة">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        @if(!$company->is_active || !$company->can_delete)
                                            <form method="POST" action="{{ route('accounting.companies.toggle', $company->id) }}" class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn {{ $company->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}" title="{{ $company->is_active ? 'إيقاف الشركة (لوجود مبالغ/قيود مسجلة عليها)' : 'إعادة تفعيل الشركة' }}">
                                                    <i class="fas {{ $company->is_active ? 'fa-ban' : 'fa-check' }}"></i>
                                                </button>
                                            </form>
                                        @endif
                                        @if($company->can_delete)
                                            <form method="POST" action="{{ route('accounting.companies.destroy', $company->id) }}" class="d-inline" onsubmit="return confirm('هل أنت متأكد من حذف الشركة ({{ $company->name }}) وحسابها الفرعي ({{ $company->account?->code }}) نهائياً؟');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger" title="حذف نهائي (الحساب فارغ بدون أي حركات مالية)">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<!-- Modal: إضافة شركة جديدة -->
<div class="modal fade" id="addCompanyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form method="POST" action="{{ route('accounting.companies.store') }}">
                @csrf
                <div class="modal-header bg-primary text-white rounded-top-4">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-plus-circle me-2"></i> إضافة شركة دائنة جديدة (تحت حساب {{ $parentAccount->code }})
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-info border-0 bg-info bg-opacity-10 small mb-3">
                        <i class="fas fa-sitemap me-1"></i>
                        سيقوم النظام تلقائياً بتوليد رقم حساب فرعي مستقل لهذه الشركة تحت <strong>{{ $parentAccount->code }} ({{ $parentAccount->name }})</strong> وربطه بشيت تصفية العمليات وسندات الصرف.
                    </div>
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label fw-bold">اسم الشركة <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" required placeholder="مثال: شركة النخبة للأجهزة والمستلزمات الطبية">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-bold">التصنيف / النشاط</label>
                            <select name="category" class="form-select">
                                <option value="">اختر التصنيف...</option>
                                <option value="أجهزة طبية ومناظير">أجهزة طبية ومناظير</option>
                                <option value="مستلزمات جراحية">مستلزمات جراحية</option>
                                <option value="أدوية ومذاخر">أدوية ومذاخر</option>
                                <option value="مختبر وأشعة">مختبر وأشعة</option>
                                <option value="صيانة وخدمات">صيانة وخدمات</option>
                                <option value="أخرى">أخرى</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">اسم المخول / المندوب</label>
                            <input type="text" name="contact_person" class="form-control" placeholder="اسم مسؤول التواصل">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">رقم الهاتف</label>
                            <input type="text" name="phone" class="form-control" placeholder="077xxxxxxxx">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">البريد الإلكتروني</label>
                            <input type="email" name="email" class="form-control" placeholder="info@company.com">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">العنوان</label>
                            <input type="text" name="address" class="form-control" placeholder="بغداد - ...">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">ملاحظات</label>
                            <textarea name="notes" rows="2" class="form-control" placeholder="أي شروط تعامل أو تفاصيل إضافية..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary px-4 fw-bold">
                        <i class="fas fa-save me-1"></i> حفظ الشركة وإنشاء الحساب
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: تعديل بيانات الشركة -->
<div class="modal fade" id="editCompanyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form method="POST" id="editCompanyForm" action="">
                @csrf
                @method('PUT')
                <div class="modal-header bg-dark text-white rounded-top-4">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-edit me-2"></i> تعديل بيانات الشركة
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label fw-bold">اسم الشركة <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="edit_company_name" class="form-control" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-bold">التصنيف / النشاط</label>
                            <input type="text" name="category" id="edit_company_category" class="form-control" placeholder="أجهزة طبية ومناظير...">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">اسم المخول / المندوب</label>
                            <input type="text" name="contact_person" id="edit_company_contact" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">رقم الهاتف</label>
                            <input type="text" name="phone" id="edit_company_phone" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">البريد الإلكتروني</label>
                            <input type="email" name="email" id="edit_company_email" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">العنوان</label>
                            <input type="text" name="address" id="edit_company_address" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">ملاحظات</label>
                            <textarea name="notes" id="edit_company_notes" rows="2" class="form-control"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-dark px-4 fw-bold">
                        <i class="fas fa-save me-1"></i> حفظ التعديلات
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.querySelectorAll('.edit-company-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.getElementById('editCompanyForm').action = this.dataset.action;
        document.getElementById('edit_company_name').value = this.dataset.name || '';
        document.getElementById('edit_company_category').value = this.dataset.category || '';
        document.getElementById('edit_company_contact').value = this.dataset.contact || '';
        document.getElementById('edit_company_phone').value = this.dataset.phone || '';
        document.getElementById('edit_company_email').value = this.dataset.email || '';
        document.getElementById('edit_company_address').value = this.dataset.address || '';
        document.getElementById('edit_company_notes').value = this.dataset.notes || '';
    });
});
</script>
@endpush
@endsection
