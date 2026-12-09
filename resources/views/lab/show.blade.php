@extends('layouts.app')

@php
use App\Models\LabTestResult;
use App\Models\LabTest;

// الحصول على نتائج التحاليل المرتبطة بهذا الطلب
$labTest = LabTestResult::where('visit_id', $request->visit_id)
    ->where('test_name', $request->description)
    ->first();

// الحصول على جميع التحاليل النشطة للاستخدام في JavaScript
$labTests = LabTest::active()->get()->keyBy('name');

if (!function_exists('getTestIcon')) {
    function getTestIcon($testName) {
        $name = strtolower($testName);

        if (strpos($name, 'سكر') !== false || strpos($name, 'glucose') !== false) {
            return 'fas fa-tint text-danger';
        } elseif (strpos($name, 'ضغط') !== false || strpos($name, 'pressure') !== false) {
            return 'fas fa-heartbeat text-danger';
        } elseif (strpos($name, 'كوليسترول') !== false || strpos($name, 'cholesterol') !== false) {
            return 'fas fa-oil-can text-warning';
        } elseif (strpos($name, 'دم') !== false || strpos($name, 'blood') !== false || strpos($name, 'cbc') !== false) {
            return 'fas fa-tint text-danger';
        } elseif (strpos($name, 'بول') !== false || strpos($name, 'urine') !== false) {
            return 'fas fa-flask text-warning';
        } elseif (strpos($name, 'كبد') !== false || strpos($name, 'liver') !== false || strpos($name, 'sgot') !== false || strpos($name, 'sgpt') !== false) {
            return 'fas fa-lungs text-success';
        } elseif (strpos($name, 'كلى') !== false || strpos($name, 'kidney') !== false || strpos($name, 'urea') !== false || strpos($name, 'creatinine') !== false) {
            return 'fas fa-kidney text-info';
        } elseif (strpos($name, 'هرمون') !== false || strpos($name, 'hormone') !== false || strpos($name, 'tsh') !== false) {
            return 'fas fa-atom text-purple';
        } elseif (strpos($name, 'فيروس') !== false || strpos($name, 'virus') !== false) {
            return 'fas fa-virus text-danger';
        } elseif (strpos($name, 'بكتيريا') !== false || strpos($name, 'bacteria') !== false) {
            return 'fas fa-bacterium text-success';
        } else {
            return 'fas fa-vial text-primary';
        }
    }
}

if (!function_exists('getTestUnit')) {
    function getTestUnit($testName, $labTests) {
        if (isset($labTests[$testName]) && !empty($labTests[$testName]->unit)) {
            return $labTests[$testName]->unit;
        }
        $name = strtolower($testName);
        if (strpos($name, 'سكر') !== false || strpos($name, 'glucose') !== false) return 'mg/dL';
        if (strpos($name, 'كوليسترول') !== false || strpos($name, 'cholesterol') !== false) return 'mg/dL';
        if (strpos($name, 'بيليروبين') !== false || strpos($name, 'bilirubin') !== false) return 'mg/dL';
        if (strpos($name, 'كرياتينين') !== false || strpos($name, 'creatinine') !== false) return 'mg/dL';
        if (strpos($name, 'يوريا') !== false || strpos($name, 'urea') !== false) return 'mg/dL';
        if (strpos($name, 'sgot') !== false || strpos($name, 'ast') !== false || strpos($name, 'sgpt') !== false || strpos($name, 'alt') !== false) return 'U/L';
        if (strpos($name, 'هيموغلوبين') !== false || strpos($name, 'hemoglobin') !== false || strpos($name, 'hb') !== false) return 'g/dL';
        if (strpos($name, 'wbc') !== false || strpos($name, 'platelets') !== false) return '/µL';
        return '';
    }
}

if (!function_exists('normalizeTestIds')) {
    function normalizeTestIds($testIds) {
        if (empty($testIds)) return [];
        if (is_string($testIds)) {
            $decoded = json_decode($testIds, true);
            if (is_array($decoded)) return $decoded;
            return array_filter(array_map('trim', explode(',', $testIds)), fn($item) => $item !== '');
        }
        if (is_array($testIds)) return $testIds;
        return [];
    }
}

if (!function_exists('normalizeTestsField')) {
    function normalizeTestsField($tests) {
        if (empty($tests)) return [];
        if (is_string($tests)) {
            $decoded = json_decode($tests, true);
            if (is_array($decoded)) return $decoded;
            return array_filter(array_map('trim', explode(',', $tests)), fn($item) => $item !== '');
        }
        if (is_array($tests)) return $tests;
        return [];
    }
}

if (!function_exists('buildSelectedLabTests')) {
    function buildSelectedLabTests($requestDetails) {
        $testsList = [];
        if (!is_array($requestDetails)) return $testsList;

        if (!empty($requestDetails['package_id'])) {
            $pkg = \App\Models\Package::find($requestDetails['package_id']);
            if ($pkg) {
                $pkgTests = $pkg->labTests()->where('is_active', true)->pluck('name')->toArray();
                if (empty($pkgTests)) {
                    $pkgTests = $pkg->labTests->pluck('name')->toArray();
                }
                $testsList = array_merge($testsList, $pkgTests);
            }
        }

        if (!empty($requestDetails['lab_test_ids'])) {
            $ids = normalizeTestIds($requestDetails['lab_test_ids']);
            foreach ($ids as $testId) {
                if ($testId === '') continue;
                $labTest = \App\Models\LabTest::find($testId);
                if ($labTest && $labTest->is_active) {
                    $testsList[] = trim($labTest->name);
                }
            }
        }

        if (isset($requestDetails['tests'])) {
            $tests = normalizeTestsField($requestDetails['tests']);
            foreach ($tests as $tName) {
                $trimmed = trim((string)$tName);
                if ($trimmed === '') continue;
                $lt = \App\Models\LabTest::where('name', $trimmed)->orWhere('code', $trimmed)->first();
                if ($lt && !$lt->is_active) {
                    continue;
                }
                $testsList[] = $trimmed;
            }
        }

        $testsList = array_filter($testsList, fn($item) => !is_null($item) && trim((string) $item) !== '');

        // منع التكرار مع مراعاة الحروف الكبيرة والصغيرة والمسافات
        $uniqueTests = [];
        $seen = [];
        foreach ($testsList as $item) {
            $key = mb_strtolower(trim((string)$item));
            if ($key === '') continue;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $uniqueTests[] = trim((string)$item);
            }
        }

        return array_values($uniqueTests);
    }
}

$requestDetails = is_string($request->details) ? json_decode($request->details, true) : ($request->details ?? []);
if (!is_array($requestDetails)) $requestDetails = [];
$isBloodBankRequest = $request->type === 'blood_bank' || ($requestDetails['blood_bank'] ?? false);
$hasAttachment = !empty($requestDetails['attachment']);
$attachmentUrl = $hasAttachment ? asset('storage/' . $requestDetails['attachment']) : '';
$isImageAttachment = $hasAttachment && str_starts_with($requestDetails['attachment_mime'] ?? '', 'image/');
$testAttachments = is_array($requestDetails['test_attachments'] ?? null) ? $requestDetails['test_attachments'] : [];
$hasAnyAttachment = $hasAttachment || count($testAttachments) > 0;

$testsList = buildSelectedLabTests($requestDetails);
$nicuRes = $request->incubatorReservation;
$patient = $request->visit?->patient ?? $nicuRes?->patient;
$patientUser = $patient?->user;
$patientName = $nicuRes ? $nicuRes->baby_title : ($patientUser?->name ?? __('غير محدد'));
$patientPhone = $patientUser?->phone ?: ($patient?->phone ?? ($requestDetails['patient_phone'] ?? ($request->visit?->emergency?->emergencyPatient?->phone ?? null)));
$gender = $patientUser?->gender ?? ($patient?->gender ?? 'male');
$age = $nicuRes ? ($nicuRes->days_count . ' ' . __('يوم (حاضنة)')) : ($patient?->age ?? null);
@endphp

@section('content')
<div class="container-fluid py-2">

    <!-- 1. شريط العنوان والإجراءات العلوي المدمج -->
    <div class="row mb-3">
        <div class="col-12">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 bg-transparent pb-3 border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <div class="bg-primary-subtle text-primary p-2 rounded-circle d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                        <i class="fas fa-microscope fs-5"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h5 class="mb-0 fw-bold text-dark">
                                {{ __("طلب المختبر #") }}{{ $request->id }}
                            </h5>
                            @if($request->status === 'in_progress')
                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle py-1 px-2" title="{{ __("الطلب محفوظ كمسودة قيد الفحص بالمختبر ولم يُرسل للطبيب بعد") }}">
                                    <i class="fas fa-edit me-1 text-warning"></i> {{ __("مسودة قيد الفحص") }}
                                </span>
                            @else
                                <span class="badge bg-{{ $request->status_color }}">{{ $request->status_text }}</span>
                            @endif
                        </div>
                        <small class="text-muted">
                            <i class="fas fa-calendar-alt me-1"></i> {{ $request->created_at->format('Y-m-d H:i') }}
                        </small>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    @if(count($testsList) > 0 || !empty($request->result) || $request->status === 'completed')
                        <a href="{{ route('lab.print', $request) }}" target="_blank" class="btn btn-outline-dark fw-bold shadow-sm px-3" title="{{ __("طباعة قائمة التحاليل المطلوبة / تقرير النتائج") }}">
                            <i class="fas fa-print me-1 text-primary"></i> {{ __("طباعة") }} {{ $request->status === 'completed' ? __('التقرير') : __('طلب التحاليل') }}
                        </a>
                    @can('send lab whatsapp')
                        @php
                            $waShareUrl = method_exists($request, 'getWhatsAppShareUrl') ? $request->getWhatsAppShareUrl() : null;
                        @endphp
                        @if($waShareUrl)
                            <a href="{{ $waShareUrl }}" target="_blank" class="btn fw-bold shadow-sm px-3 text-white" style="background-color: #25d366; border-color: #20ba5a;" title="{{ __("إرسال رابط التقرير الطبي المعتمد للمريض عبر واتساب") }}">
                                <i class="fab fa-whatsapp me-1"></i> {{ __("إرسال النتيجة عبر واتساب") }}
                            </a>
                        @endif
                    @endcan
                    @endif

                    @if(!$isBloodBankRequest)
                        <button type="submit" form="labResultForm" name="action" value="draft" onclick="submitLabForm('draft')" class="btn btn-warning text-dark fw-bold shadow-sm px-3 border-warning" title="{{ __("حفظ النتائج والمدخلات كمسودة في المختبر دون إرسالها للطبيب") }}">
                            <i class="fas fa-save me-1"></i> {{ __("حفظ مؤقت (مسودة)") }}
                        </button>

                        <button type="submit" form="labResultForm" name="action" value="complete" onclick="submitLabForm('complete')" class="btn btn-success fw-bold shadow-sm px-3" title="{{ __("اعتماد النتائج نهائياً وإرسالها لعيادة الطبيب") }}">
                            <i class="fas fa-paper-plane me-1"></i> {{ __("اعتماد نهائي وإرسال للطبيب") }}
                        </button>
                    @endif

                    @if(!$isBloodBankRequest && in_array($request->status, ['pending_service_selection', 'pending', 'in_progress', 'completed']))
                        <a href="{{ route('lab.show', ['request' => $request, 'append' => 1]) }}#appendTestsSection" class="btn btn-outline-secondary" title="{{ __("إضافة تحاليل إضافية") }}">
                            <i class="fas fa-plus-circle me-1"></i> {{ __("إضافة تحاليل") }}
                        </a>
                    @endif

                    @if(!in_array($request->status, ['completed', 'cancelled']))
                        <button type="button" class="btn btn-outline-danger fw-bold shadow-sm px-3" data-bs-toggle="modal" data-bs-target="#cancelExternalLabModal">
                            <i class="fas fa-ban me-1"></i> {{ __("إلغاء الطلب") }}
                        </button>
                    @endif

                    <a href="{{ route('lab.index') }}" class="btn btn-outline-secondary">
                        <i class="fas {{ app()->getLocale() === 'en' ? 'fa-arrow-right' : 'fa-arrow-left' }} me-1"></i> {{ __("القائمة") }}
                    </a>
                </div>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger shadow-sm">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 2. بطاقة معلومات المريض والطلب الموحدة -->
    <div class="row mb-3">
        <div class="col-12">
            <div class="card shadow-sm border-0 bg-transparent">
                <div class="card-header bg-transparent text-dark border-bottom d-flex justify-content-between align-items-center py-2 px-3">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fas fa-id-card text-primary"></i>
                        <h6 class="mb-0 fw-bold">{{ __("بيانات المريض والطلب") }}</h6>
                    </div>
                    <div>
                        <span class="badge bg-primary-subtle text-primary font-monospace fw-bold">
                            {{ __("ملف:") }} #{{ $patient?->national_id ?: ($patient?->id ?? $request->visit?->patient_id) }}
                        </span>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="row g-3 align-items-center">
                        <!-- اسم المريض -->
                        <div class="col-xl-3 col-md-6">
                            <div class="d-flex align-items-center gap-2">
                                <div class="bg-primary-subtle text-primary rounded-circle p-2 text-center" style="width: 38px; height: 38px;">
                                    <i class="fas {{ $nicuRes ? 'fa-baby text-success' : 'fa-user' }}"></i>
                                </div>
                                <div>
                                    <small class="text-muted d-block">{{ $nicuRes ? __("اسم الطفل الخديج") : __("اسم المريض") }}</small>
                                    <strong class="text-dark fs-6">{{ $patientName }}</strong>
                                    @if($nicuRes)
                                        <div class="small mt-0.5">
                                            <span class="badge bg-secondary-subtle text-dark border" style="font-size: 0.7rem;">
                                                <i class="fas fa-procedures me-1"></i> {{ $nicuRes->incubator?->name ?? (__("حاضنة #") . $nicuRes->incubator_id) }}
                                            </span>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- {{ __("رقم الهاتف") }} -->
                        <div class="col-xl-2 col-md-6 col-6">
                            <div class="d-flex align-items-center gap-2">
                                <div class="bg-success-subtle text-success rounded-circle p-2 text-center" style="width: 38px; height: 38px;">
                                    <i class="fas fa-phone-alt"></i>
                                </div>
                                <div>
                                    <small class="text-muted d-block">{{ __("رقم الهاتف") }}</small>
                                    @if($patientPhone)
                                        <div class="d-flex align-items-center gap-1">
                                            <a href="tel:{{ $patientPhone }}" class="text-dark fw-bold text-decoration-none font-monospace fs-6" dir="ltr" title="{{ __("انقر للاتصال") }}">
                                                {{ $patientPhone }}
                                            </a>
                                            @can('send lab whatsapp')
                                                @php
                                                    $waDirectUrl = method_exists($request, 'getWhatsAppShareUrl') ? $request->getWhatsAppShareUrl() : null;
                                                @endphp
                                                @if($waDirectUrl)
                                                    <a href="{{ $waDirectUrl }}" target="_blank" class="badge rounded-pill text-white text-decoration-none px-2 py-1 ms-1 shadow-2xs" style="background-color: #25d366; font-size: 0.70rem;" title="{{ __("مراسلة المريض عبر واتساب") }}">
                                                        <i class="fab fa-whatsapp"></i> {{ __("واتساب") }}
                                                    </a>
                                                @endif
                                            @endcan
                                        </div>
                                    @else
                                        <span class="text-muted small">{{ __("غير مسجل") }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- العمر والجنس -->
                        <div class="col-xl-2 col-md-4 col-6">
                            <div class="d-flex align-items-center gap-2">
                                <div class="bg-info-subtle text-info rounded-circle p-2 text-center" style="width: 38px; height: 38px;">
                                    <i class="fas {{ $gender === 'female' ? 'fa-venus text-danger' : 'fa-mars text-primary' }}"></i>
                                </div>
                                <div>
                                    <small class="text-muted d-block">{{ __("العمر / الجنس") }}</small>
                                    <strong class="text-dark">
                                        {{ $nicuRes ? $age : ($age ? ($age . ' ' . __('سنة')) : __('غير محدد')) }} / 
                                        {{ $gender === 'male' ? __('ذكر') : ($gender === 'female' ? __('أنثى') : __('غير محدد')) }}
                                    </strong>
                                </div>
                            </div>
                        </div>

                        <!-- فصيلة الدم -->
                        <div class="col-xl-1 col-md-2 col-6">
                            <div class="d-flex align-items-center gap-2">
                                <div class="bg-danger-subtle text-danger rounded-circle p-2 text-center" style="width: 38px; height: 38px;">
                                    <i class="fas fa-tint"></i>
                                </div>
                                <div>
                                    <small class="text-muted d-block">{{ __("الفصيلة") }}</small>
                                    <strong class="text-danger fw-bold">{{ $patient?->blood_type ?: '—' }}</strong>
                                </div>
                            </div>
                        </div>

                        <!-- الطبيب المرسل -->
                        <div class="col-xl-2 col-md-6">
                            <div class="d-flex align-items-center gap-2">
                                <div class="bg-primary-subtle text-primary rounded-circle p-2 text-center" style="width: 38px; height: 38px;">
                                    <i class="fas fa-user-md"></i>
                                </div>
                                <div>
                                    <small class="text-muted d-block">{{ $nicuRes ? __("طبيب الخدج المشرف") : __("الطبيب والعيادة") }}</small>
                                    <strong class="text-dark">
                                        {{ $request->doctor?->user?->name ? __('د.') . ' ' . $request->doctor->user->name : ($nicuRes?->doctor?->user?->name ? __('د.') . ' ' . $nicuRes->doctor->user->name : ($request->visit?->doctor?->user?->name ? __('د.') . ' ' . $request->visit->doctor->user->name : __('غير محدد'))) }}
                                    </strong>
                                    <small class="text-muted d-block">{{ $nicuRes ? __("قسم الخدج والحاضنات") : ($request->visit?->doctor?->specialization ?? "") }}</small>
                                </div>
                            </div>
                        </div>

                        <!-- حالة السداد المالي -->
                        <div class="col-xl-2 col-md-6">
                            <div class="d-flex align-items-center gap-2">
                                <div class="bg-warning-subtle text-warning rounded-circle p-2 text-center" style="width: 38px; height: 38px;">
                                    <i class="fas fa-cash-register"></i>
                                </div>
                                <div>
                                    <small class="text-muted d-block">{{ __("حالة الدفع") }}</small>
                                    @if($nicuRes)
                                        <span class="badge bg-info-subtle text-primary border border-info-subtle fw-bold">
                                            <i class="fas fa-file-invoice-dollar me-1"></i> {{ __("حساب الحاضنة (كاشير الخدج)") }}
                                        </span>
                                    @elseif(($request->payment_status ?? 'pending') == 'paid')
                                        <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold">
                                            <i class="fas fa-check-circle me-1"></i> {{ __("مسدد بالكامل") }}
                                        </span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle fw-bold">
                                            <i class="fas fa-clock me-1"></i> {{ __("غير مسدد ⚠️") }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- إمكانية حذف وتعديل التحاليل قبل الدفع -->
                    @if($request->status !== 'pending_service_selection' && $request->payment_status != 'paid' && $request->type == 'lab')
                        @php
                            $selectedTests = collect([]);
                            $testIds = normalizeTestIds($requestDetails['lab_test_ids'] ?? []);
                            $testNames = normalizeTestsField($requestDetails['tests'] ?? []);
                            if (!empty($testIds) || !empty($testNames)) {
                                $selectedTests = \App\Models\LabTest::where(function($q) use ($testIds, $testNames) {
                                    if (!empty($testIds)) {
                                        $q->whereIn('id', $testIds);
                                    }
                                    if (!empty($testNames)) {
                                        $q->orWhereIn('name', $testNames)
                                          ->orWhereIn('code', $testNames);
                                    }
                                })->get();
                            }
                        @endphp
                        @if($selectedTests->count() > 0)
                            <div class="mt-3 pt-2 border-top d-flex flex-wrap gap-2 align-items-center">
                                <span class="badge bg-secondary py-1 px-2 small">{{ __("التحاليل المحددة (قبل الدفع):") }}</span>
                                @foreach($selectedTests as $test)
                                    <form action="{{ route('staff.lab-requests.remove-test', [$request, $test]) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2 d-inline-flex align-items-center gap-1" title="{{ __("حذف هذا التحليل من الفاتورة") }}" onclick="return confirm('{{ __("هل أنت متأكد من حذف هذا الفحص من طلب المريض؟ سيتم تحديث الفاتورة فورياً.") }}');">
                                            <span style="font-size: 0.75rem;">{{ $test->name }}</span>
                                            <i class="fas fa-times" style="font-size: 0.7rem;"></i>
                                        </button>
                                    </form>
                                @endforeach
                                <a href="{{ route('lab.show', [$request, 'append' => 1]) }}#appendTestsSection" class="btn btn-xs btn-outline-primary py-0 px-2 d-inline-flex align-items-center gap-1 ms-auto" title="{{ __("إضافة فحص إضافي إلى الطلب") }}">
                                    <i class="fas fa-plus-circle"></i>
                                    <span style="font-size: 0.75rem;">{{ __("إضافة فحص للطلب") }}</span>
                                </a>
                            </div>
                        @else
                            <div class="mt-3 pt-2 border-top d-flex align-items-center justify-content-between">
                                <span class="text-muted small">{{ __("لم يتم تسجيل أي فحوصات في هذا الطلب بعد.") }}</span>
                                <a href="{{ route('lab.show', [$request, 'append' => 1]) }}#appendTestsSection" class="btn btn-xs btn-outline-primary py-0 px-2 d-inline-flex align-items-center gap-1">
                                    <i class="fas fa-plus-circle"></i>
                                    <span style="font-size: 0.75rem;">{{ __("إضافة فحص للطلب") }}</span>
                                </a>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if(!empty($request->doctor_notes))
        <div class="alert alert-warning bg-warning bg-opacity-10 border-warning border-opacity-25 rounded-3 mb-3 p-3 shadow-xs">
            <div class="d-flex align-items-center gap-2">
                <div class="badge bg-warning text-dark p-2 rounded-circle fs-6">
                    <i class="fas fa-sticky-note"></i>
                </div>
                <div>
                    <h6 class="fw-bold text-dark mb-1">
                        <i class="fas fa-user-md text-warning me-1"></i> {{ __("ملاحظات وتوجيهات الطبيب المحول:") }}
                    </h6>
                    <div class="text-dark fw-semibold fs-6">
                        {{ $request->doctor_notes }}
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- 3. قسم إضافة تحاليل إضافية (Append Tests Collapsible) -->
    @php
        $showAppendSection = request()->query('append') == '1';
        $currentTestIds = array_map('intval', $requestDetails['lab_test_ids'] ?? []);
        $favorites = \App\Models\UserLabTestStat::getFavoritesForUser(auth()->id());
        $packages = $packages ?? \App\Models\Package::where('is_active', true)->with('labTests')->orderBy('name')->get();
        $userGroups = $userGroups ?? \App\Models\UserLabTestGroup::where('user_id', auth()->id())->with('labTests')->orderBy('name')->get();
    @endphp

    @if(!$isBloodBankRequest && in_array($request->status, ['pending_service_selection', 'pending', 'in_progress', 'completed']) && ($showAppendSection || count($testsList) == 0))
    <div class="row mb-3" id="appendTestsSection">
        <div class="col-12">
            <div class="card shadow-sm border border-primary-subtle bg-white">
                <div class="card-header bg-primary-subtle text-primary border-bottom d-flex justify-content-between align-items-center py-2 px-3">
                    <h6 class="mb-0 fw-bold"><i class="fas fa-plus-circle text-primary me-2"></i>{{ count($testsList) == 0 ? __("تحديد واختيار التحاليل المطلوبة لهذا الطلب") : __("إضافة تحاليل إضافية إلى هذا الطلب") }}</h6>
                    @if(count($testsList) > 0)
                        <a href="{{ route('lab.show', $request) }}" class="btn btn-outline-secondary btn-sm py-0 px-2">
                            <i class="fas fa-times me-1"></i> {{ __("إغلاق") }}
                        </a>
                    @endif
                </div>
                <div class="card-body p-3">
                    <form action="{{ route('staff.lab-requests.append-tests', $request) }}" method="POST" id="appendLabTestsForm">
                        @csrf
                        <input type="hidden" name="package_id" id="selectedPackageId" value="">

                        <div class="alert alert-info py-2 px-3 mb-3 small">
                            <i class="fas fa-info-circle me-1"></i>
                            {{ count($testsList) == 0 ? __("هذا الطلب بانتظار تحديد الفحوصات. يمكنك اختيار باقة طبية كاملة (بكج) أو اختيار من مجموعات المفضلات أو تحديد الفحوصات يدوياً ثم الضغط على زر الحفظ.") : __("سيتم إدراج التحاليل المختارة أو الباقة الطبية إلى الطلب الحالي مباشرة دون حذف أي من التحاليل المسجلة مسبقاً.") }}
                        </div>

                        {{-- 1. قسم باقات المختبر الطبية (البكجات Packages) --}}
                        @if(isset($packages) && $packages->count() > 0)
                        <div class="mb-3 p-3 bg-light rounded border border-primary border-opacity-25 shadow-xs">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-bold small text-primary d-flex align-items-center gap-1">
                                    <i class="fas fa-boxes text-primary"></i> {{ __("باقات المختبر الطبية (البكجات Packages):") }}
                                </span>
                                <span class="text-muted small" style="font-size: 0.72rem;">{{ __("اختر باقة لإضافة تحاليلها وسعرها دفعة واحدة") }}</span>
                            </div>
                            <!-- عرض الباقات في صف واحد أفقي أنيق -->
                            <div class="d-flex flex-nowrap gap-2 overflow-auto py-1 px-1 mb-2" style="scrollbar-width: thin;">
                                @foreach($packages as $pkg)
                                    @php
                                        $pkgTestIds = $pkg->labTests->pluck('id')->toArray();
                                    @endphp
                                    <div class="card flex-shrink-0 border package-card p-2 position-relative bg-white shadow-xs"
                                         data-package-id="{{ $pkg->id }}"
                                         data-package-name="{{ $pkg->name }}"
                                         data-test-ids="{{ json_encode($pkgTestIds) }}"
                                         style="width: 230px; cursor: pointer; transition: all 0.2s ease; border-radius: 8px;">
                                        <div class="d-flex justify-content-between align-items-start mb-1">
                                            <strong class="text-dark small text-truncate" title="{{ $pkg->name }}" style="max-width: 140px;">
                                                <i class="fas fa-box text-primary me-1"></i>{{ $pkg->name }}
                                            </strong>
                                            <span class="badge bg-primary text-white" style="font-size: 0.68rem;">{{ count($pkgTestIds) }} {{ __("تحاليل") }}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-auto pt-1 border-top">
                                            <span class="fw-bold text-success small" style="font-size: 0.8rem;">{{ number_format($pkg->price) }} IQD</span>
                                            <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 fw-bold select-package-btn" style="font-size: 0.7rem;">
                                                <i class="fas fa-check me-1"></i> {{ __("اختيار") }}
                                            </button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div id="selectedPackageAlert" class="alert alert-success py-1 px-3 mt-1 mb-2 small d-none d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-check-circle me-1"></i> {{ __("تم اختيار باقة:") }} <strong id="selectedPackageName"></strong> {{ __("وتم تفعيل تحاليلها في القائمة.") }}</span>
                                <button type="button" class="btn btn-xs btn-outline-danger py-0 px-2" id="clearSelectedPackage">{{ __("إلغاء الباقة") }}</button>
                            </div>
                        </div>
                        @endif

                        {{-- 2. قسم مجموعات المفضلات (User Lab Test Groups) --}}
                        @if(isset($userGroups) && $userGroups->count() > 0)
                        <div class="mb-3">
                            <span class="fw-bold small text-dark d-block mb-1">
                                <i class="fas fa-layer-group text-warning me-1"></i> {{ __("مجموعات المفضلات الخاصة بي:") }}
                            </span>
                            <div class="d-flex flex-wrap gap-1">
                                @foreach($userGroups as $group)
                                    @php
                                        $grpTestIds = $group->labTests->pluck('id')->toArray();
                                    @endphp
                                    <button type="button" class="btn btn-sm btn-outline-warning text-dark py-1 px-2 group-select-btn" 
                                            data-test-ids="{{ json_encode($grpTestIds) }}" 
                                            style="font-size: 0.8rem;" 
                                            title="{{ __("تحديد كافة تحاليل هذه المجموعة") }}">
                                        <i class="fas fa-star text-warning me-1"></i>{{ $group->name }}
                                        <span class="badge bg-secondary-subtle text-dark ms-1">({{ count($grpTestIds) }})</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        @endif

                        @php
                            $favoriteIds = $favorites->pluck('lab_test_id')->toArray();
                        @endphp

                        @if($favorites->isNotEmpty())
                        <div class="mb-3">
                            <span class="fw-bold small text-dark d-block mb-1"><i class="fas fa-star text-warning me-1"></i> {{ __("مفضلاتي الفردية:") }}</span>
                            <div class="d-flex flex-wrap gap-1">
                                @foreach($favorites as $stat)
                                    @php
                                        $test = $stat->labTest;
                                        if (!$test || !$test->is_active) continue;
                                    @endphp
                                    <label class="btn btn-sm {{ in_array($test->id, $currentTestIds) ? 'btn-secondary disabled' : 'btn-outline-primary' }} mb-0 py-1 px-2" style="font-size: 0.8rem;">
                                        <input type="checkbox" name="extra_lab_test_ids[]" value="{{ $test->id }}" class="d-none" {{ in_array($test->id, $currentTestIds) ? 'disabled' : '' }}>
                                        {{ $test->name }}
                                        @if($test->code) <small class="text-muted font-monospace">({{ $test->code }})</small> @endif
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        @endif

                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                            <input type="text" class="form-control" id="appendTestSearch" placeholder="{{ __("ابحث عن تحليل لإضافته...") }}">
                            <button class="btn btn-outline-secondary" type="button" id="clearAppendSearch"><i class="fas fa-times"></i></button>
                        </div>

                        <div class="border rounded p-2 mb-3 bg-light" style="max-height: 250px; overflow-y: auto;" id="appendTestsContainer">
                            @php
                                $allLabTests = \App\Models\LabTest::where('is_active', true)
                                    ->orderBy('main_category')->orderBy('name')
                                    ->get()->groupBy('main_category');
                            @endphp
                            @foreach($allLabTests as $cat => $tests)
                                <div class="mb-2 append-test-group">
                                    <h6 class="text-primary border-bottom pb-1 small fw-bold">
                                        <i class="fas fa-folder-open me-1"></i>{{ $cat }}
                                    </h6>
                                    <div class="row g-1">
                                        @foreach($tests as $t)
                                            <div class="col-md-4 col-sm-6 append-test-item">
                                                <div class="form-check small">
                                                    <input class="form-check-input append-test-cb" type="checkbox"
                                                           name="extra_lab_test_ids[]" value="{{ $t->id }}"
                                                           id="append_{{ $t->id }}"
                                                           {{ in_array($t->id, $currentTestIds) ? 'disabled' : '' }}>
                                                    <label class="form-check-label {{ in_array($t->id, $currentTestIds) ? 'text-muted' : '' }}"
                                                           for="append_{{ $t->id }}">
                                                        {{ $t->name }}
                                                        @if(in_array($t->id, $currentTestIds))
                                                            <span class="badge bg-secondary ms-1" style="font-size: 0.65rem;">{{ __("موجود") }}</span>
                                                        @endif
                                                    </label>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold">
                            <i class="fas fa-save me-1"></i> {{ __("إضافة التحاليل المختارة") }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    @endif

    <!-- 4. النموذج الرئيسي لإدخال ومعالجة النتائج ورفع التقارير -->
    @if($isBloodBankRequest)
        {{-- نموذج مصرف الدم --}}
        <div class="card border-0 bg-transparent shadow-sm mb-4">
            <div class="card-header bg-transparent text-dark border-bottom py-2 px-3">
                <h6 class="mb-0 fw-bold"><i class="fas fa-tint text-danger me-2"></i>{{ __("تفاصيل طلب مصرف الدم") }}</h6>
            </div>
            <div class="card-body p-3">
                <form method="POST" action="{{ route('lab.update', $request) }}">
                    @csrf
                    @method('PUT')
                    @php
                        $bb = $bloodBankRequest ?? (object) [
                            'room_no' => $requestDetails['room_no'] ?? null,
                            'donor_group' => $requestDetails['donor_group'] ?? null,
                            'patient_group' => $requestDetails['patient_group'] ?? null,
                            'at_room_temp' => $requestDetails['at_room_temp'] ?? null,
                            'bovine_albumin' => $requestDetails['bovine_albumin'] ?? null,
                            'anti_human_globulin' => $requestDetails['anti_human_globulin'] ?? null,
                            'compatibility' => $requestDetails['compatibility'] ?? null,
                            'bottle_no' => $requestDetails['bottle_no'] ?? null,
                            'operative_date' => $requestDetails['operative_date'] ?? null,
                            'exp_date' => $requestDetails['exp_date'] ?? null,
                            'doctor_in_charge' => $requestDetails['doctor_in_charge'] ?? null,
                            'total_amount' => $requestDetails['total_amount'] ?? 0,
                            'notes' => $requestDetails['summary'] ?? null,
                        ];
                    @endphp
                    <div class="row g-2">
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ __("رقم الغرفة / السرير") }}</label>
                            <input type="text" name="room_no" class="form-control form-control-sm" value="{{ old('room_no', $bb->room_no) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ __("فصيلة المتبرع") }}</label>
                            <input type="text" name="donor_group" class="form-control form-control-sm" value="{{ old('donor_group', $bb->donor_group) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ __("فصيلة المريض") }}</label>
                            <input type="text" name="patient_group" class="form-control form-control-sm" value="{{ old('patient_group', $bb->patient_group) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ __("التوافق") }}</label>
                            <input type="text" name="compatibility" class="form-control form-control-sm" value="{{ old('compatibility', $bb->compatibility) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ __("رقم العبوة") }}</label>
                            <input type="text" name="bottle_no" class="form-control form-control-sm" value="{{ old('bottle_no', $bb->bottle_no) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ __("تاريخ العملية") }}</label>
                            <input type="date" name="operative_date" class="form-control form-control-sm" value="{{ old('operative_date', optional($bb->operative_date)->format('Y-m-d')) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ __("تاريخ الانتهاء") }}</label>
                            <input type="date" name="exp_date" class="form-control form-control-sm" value="{{ old('exp_date', optional($bb->exp_date)->format('Y-m-d')) }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ __("طبيب المسؤول") }}</label>
                            <input type="text" name="doctor_in_charge" class="form-control form-control-sm" value="{{ old('doctor_in_charge', $bb->doctor_in_charge) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">{{ __("ملاحظات إضافية") }}</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="2">{{ old('notes', $bb->notes) }}</textarea>
                        </div>
                    </div>
                    <div class="mt-3 text-end">
                        <button type="submit" class="btn btn-danger btn-sm px-4 fw-bold">{{ __("حفظ بيانات مصرف الدم") }}</button>
                    </div>
                </form>
            </div>
        </div>
    @else
        {{-- نموذج إدخال وإرفاق نتائج المختبر الذكي --}}
        @php
            $patientGender = $gender ?? 'both';
            $patientAge    = (int) ($age ?? 0);
            $testsList = buildSelectedLabTests($requestDetails);
            
            // خريطة أسماء بديلة واختصارات شائعة لربط التحاليل بدقة
            $codeAliases = [
                'CBC' => 'CBC_3DIFF',
            ];
            $normalizedSearchTerms = array_values(array_unique(array_merge(
                $testsList,
                array_map(fn($t) => $codeAliases[$t] ?? $t, $testsList)
            )));

            $rawLabTests = \App\Models\LabTest::with(['subTests' => function($q) {
                $q->orderBy('sort_order')->orderBy('id');
            }, 'references'])->where(function($query) use ($normalizedSearchTerms) {
                $query->whereIn('name', $normalizedSearchTerms)
                      ->orWhereIn('code', $normalizedSearchTerms);
            })
            ->orderByRaw('is_active DESC')
            ->get();

            $labTestMap = collect();
            foreach ($rawLabTests as $ltItem) {
                if (!isset($labTestMap[$ltItem->name]) || $ltItem->is_active) {
                    $labTestMap[$ltItem->name] = $ltItem;
                }
                if ($ltItem->code && (!isset($labTestMap[$ltItem->code]) || $ltItem->is_active)) {
                    $labTestMap[$ltItem->code] = $ltItem;
                }
            }
            foreach ($codeAliases as $alias => $targetCode) {
                if (isset($labTestMap[$targetCode]) && !isset($labTestMap[$alias])) {
                    $labTestMap[$alias] = $labTestMap[$targetCode];
                }
            }
            $allDbResults = \App\Models\LabResult::where('request_id', $request->id)->get();
            $dbResultsBySubId = $allDbResults->whereNotNull('sub_test_id')->keyBy('sub_test_id');
            $dbResultsByParentAndName = $allDbResults->keyBy(function($r) {
                return ($r->parent_test_name ? $r->parent_test_name . '__' : '') . $r->test_name;
            });
            $dbResults = $allDbResults->keyBy('test_name');
            
            $resultData = is_string($request->result) ? json_decode($request->result, true) : ($request->result ?? []);
            $savedTestResults = is_array($resultData) ? ($resultData['test_results'] ?? []) : [];
            
            // استخراج الملاحظات النصية الصافية وتجنب ظهور كود JSON الخام
            $savedNotes = '';
            if (is_array($resultData) && isset($resultData['notes']) && is_string($resultData['notes'])) {
                $trimmed = trim($resultData['notes']);
                if (!str_starts_with($trimmed, '{') && !str_starts_with($trimmed, '[')) {
                    $savedNotes = $trimmed;
                }
            } elseif (is_string($request->result)) {
                $trimmed = trim($request->result);
                if (!str_starts_with($trimmed, '{') && !str_starts_with($trimmed, '[')) {
                    $savedNotes = $trimmed;
                }
            }
        @endphp

        <form action="{{ route('lab.update', $request) }}" method="POST" enctype="multipart/form-data" id="labResultForm">
            @csrf
            @method('PUT')
            <input type="hidden" name="status" value="completed" id="labFormStatus">
            <input type="hidden" name="action" value="complete" id="labFormAction">

            <div class="row g-3 mb-3">
                <!-- العمود الأيمن (8 أعمدة): جدول النتائج الرقمية والمديات المرجعية -->
                <div class="col-12">
                    <div class="card shadow-sm border-0 bg-transparent h-100 rounded-3 overflow-hidden d-flex flex-column">
                        <div class="card-header bg-transparent text-dark border-bottom d-flex justify-content-between align-items-center py-2 px-3">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fas fa-table fs-5 text-primary"></i>
                                <h6 class="mb-0 fw-bold">{{ __("جدول النتائج والمديات المرجعية") }} ({{ count($testsList) }} {{ __("فحص") }})</h6>
                            </div>
                            <div>
                                <span class="badge bg-primary-subtle text-primary fw-bold font-monospace">{{ count($testsList) }} {{ __("فحوصات") }}</span>
                            </div>
                        </div>

                        <div class="card-body p-0 flex-grow-1">
                            <div class="table-responsive">
                                <table class="table table-hover table-bordered align-middle mb-0" id="resultsTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-center" style="width: 40px;">#</th>
                                            <th>{{ __("اسم الفحص الطبي") }}</th>
                                            <th style="width: 200px;">{{ __("النتيجة (Value)") }}</th>
                                            <th style="width: 80px;">{{ __("الوحدة") }}</th>
                                            <th style="width: 150px;">{{ __("المدى المرجعي") }}</th>
                                            <th style="width: 90px;" class="text-center">{{ __("الحالة (Flag)") }}</th>
                                            <th style="width: 250px;" class="text-center">
                                                <i class="fas fa-paperclip text-primary me-1"></i> {{ __("تقرير الجهاز / المرفق") }}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($testsList as $index => $test)
                                            @php
                                                $testIcon   = getTestIcon($test);
                                                $labTestObj = $labTestMap[$test] ?? null;
                                                $hasSubTests = $labTestObj && $labTestObj->subTests->count() > 0;
                                                $hasSpecificAttachment = !empty($testAttachments[$test]);
                                                
                                                // تحديد نمط إدخال النتائج (افتراضياً: فحص رقمي فردي إلا إذا كان له قيم فرعية فيكون فحص مركب ما لم يحدد خلاف ذلك)
                                                $entryType = $labTestObj?->result_entry_type;
                                                if (empty($entryType)) {
                                                    $entryType = $hasSubTests ? \App\Models\LabTest::ENTRY_TYPE_SUBTESTS : \App\Models\LabTest::ENTRY_TYPE_SINGLE;
                                                }
                                            @endphp

                                            @if($entryType === \App\Models\LabTest::ENTRY_TYPE_ATTACHMENT || ($entryType === \App\Models\LabTest::ENTRY_TYPE_SUBTESTS && !$hasSubTests))
                                                {{-- فحص يعتمد حصراً على تقرير الجهاز المرفق --}}
                                                <tr class="table-info bg-opacity-10">
                                                    <td class="text-center text-muted small fw-bold">{{ $index + 1 }}</td>
                                                    <td>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <i class="{{ $testIcon }}"></i>
                                                            <strong class="text-dark">{{ $test }}</strong>
                                                            @if($hasSubTests)
                                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1" style="font-size: 0.72rem;">
                                                                    <i class="fas fa-layer-group me-1"></i> {{ __("فحص مركب") }} ({{ $labTestObj->subTests->count() }} {{ __("فرعي") }})
                                                                </span>
                                                            @else
                                                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle ms-1" style="font-size: 0.72rem;">
                                                                    <i class="fas fa-file-medical-alt me-1"></i> {{ __("مرفق تقرير جهاز") }}
                                                                </span>
                                                            @endif
                                                            @if(!in_array($request->status, ['completed', 'cancelled']) && auth()->user()?->hasAnyRole(['lab_staff', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                                                                <button type="button" class="btn btn-xs btn-outline-danger py-0 px-1.5 ms-auto" title="{{ __('إلغاء هذا التحليل فقط') }}" onclick="cancelSingleLabTest(@js($test), {{ $labTestObj?->id ?? 'null' }})">
                                                                    <i class="fas fa-ban me-1"></i>{{ __('إلغاء') }}
                                                                </button>
                                                            @endif
                                                        </div>
                                                        <small class="text-muted d-block mt-1">
                                                            <i class="fas fa-info-circle me-1"></i> {{ __("تعتمد قراءة نتائج هذا الفحص على التقرير أو الرسم البياني المرفق") }}
                                                        </small>
                                                    </td>
                                                    <td colspan="4">
                                                        <div class="d-flex align-items-center gap-2 text-muted small">
                                                            <i class="fas {{ app()->getLocale() === 'en' ? 'fa-arrow-right' : 'fa-arrow-left' }}"></i> {{ __("يرجى إرفاق تقرير الجهاز الخاص بهذا الفحص في الخانة المجاورة") }}
                                                        </div>
                                                    </td>
                                                    <td class="text-center">
                                                        @if($hasSpecificAttachment)
                                                            <div class="d-inline-flex align-items-center gap-1 bg-white border border-primary-subtle rounded-pill p-1 shadow-sm">
                                                                <a href="{{ route('lab.attachment', ['request' => $request, 'test' => $test]) }}" target="_blank" class="btn btn-xs btn-primary-subtle text-primary rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1 text-decoration-none fw-bold" style="font-size: 0.72rem;" title="{{ __("معاينة التقرير المرفق") }}">
                                                                    <i class="fas fa-paperclip"></i>
                                                                    <span>{{ __("معاينة التقرير") }}</span>
                                                                </a>
                                                                <label class="btn btn-xs btn-outline-danger rounded-circle p-0 mb-0 d-inline-flex align-items-center justify-content-center" style="width: 22px; height: 22px; cursor: pointer;" title="{{ __("حذف هذا المرفق عند الحفظ") }}">
                                                                    <input type="checkbox" name="remove_test_attachment[{{ $test }}]" value="1" class="d-none" onchange="this.checked ? (this.closest('label').classList.add('active', 'btn-danger', 'text-white'), this.closest('.d-inline-flex').classList.add('border-danger', 'bg-danger-subtle')) : (this.closest('label').classList.remove('active', 'btn-danger', 'text-white'), this.closest('.d-inline-flex').classList.remove('border-danger', 'bg-danger-subtle'))">
                                                                    <i class="fas fa-times" style="font-size: 0.65rem;"></i>
                                                                </label>
                                                            </div>
                                                        @elseif($hasAttachment)
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1">
                                                                <i class="fas fa-check-circle me-1"></i> {{ __("ضمن التقرير العام") }}
                                                            </span>
                                                        @else
                                                            <div class="pill-upload-wrapper d-inline-block">
                                                                <label class="btn btn-sm btn-outline-primary rounded-pill py-1 px-2.5 mb-0 d-inline-flex align-items-center gap-1.5 shadow-sm pill-upload-btn" style="cursor: pointer; font-size: 0.75rem; border-width: 1.5px;" title="{{ __("اضغط لاختيار تقرير هذا الفحص") }}">
                                                                    <i class="fas fa-paperclip"></i>
                                                                    <span class="pill-text fw-semibold">{{ __("إرفاق تقرير") }}</span>
                                                                    <input type="file" name="test_attachments[{{ $test }}]" class="d-none pill-file-input" accept=".pdf,image/*" onchange="handlePillUpload(this)">
                                                                </label>
                                                                <div class="pill-chosen-badge d-none align-items-center gap-1 bg-success-subtle text-success border border-success-subtle rounded-pill py-1 px-2 shadow-sm" style="font-size: 0.74rem;">
                                                                    <i class="fas fa-check-circle"></i>
                                                                    <span class="pill-filename text-truncate fw-bold" style="max-width: 110px;"></span>
                                                                    <button type="button" class="btn-close p-0 ms-1" style="font-size: 0.55rem;" title="{{ __("إلغاء الملف") }}" onclick="cancelPillUpload(this)"></button>
                                                                </div>
                                                            </div>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @elseif(($entryType === \App\Models\LabTest::ENTRY_TYPE_SUBTESTS || $entryType === \App\Models\LabTest::ENTRY_TYPE_FLEXIBLE) && $hasSubTests)
                                                {{-- فحص يحتوي قيماً فرعية مفصلة (أو نمط مرن: قيم فرعية + إمكانية إرفاق تقرير) --}}
                                                <tr class="table-secondary bg-opacity-25 border-top border-bottom">
                                                    <td class="text-center fw-bold">{{ $index + 1 }}</td>
                                                    <td colspan="5">
                                                        <div class="d-flex align-items-center gap-2">
                                                            <i class="{{ $testIcon }} text-primary"></i>
                                                            <strong class="text-dark fs-6">{{ $test }}</strong>
                                                            <span class="badge" style="background-color: #6f42c1; color: white; font-size: 0.72rem;">
                                                                <i class="fas fa-list-ol me-1"></i> {{ __("قيم فرعية") }} ({{ $labTestObj->subTests->count() }} {{ __("باراميتر") }})
                                                            </span>
                                                            @if($entryType === \App\Models\LabTest::ENTRY_TYPE_FLEXIBLE)
                                                                <span class="badge bg-success-subtle text-success border border-success ms-1" style="font-size: 0.7rem;">
                                                                    <i class="fas fa-random me-1"></i> {{ __("نمط مرن (إدخال قيم + مرفق تقرير)") }}
                                                                </span>
                                                            @endif
                                                            @if(!in_array($request->status, ['completed', 'cancelled']) && auth()->user()?->hasAnyRole(['lab_staff', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                                                                <button type="button" class="btn btn-xs btn-outline-danger py-0 px-1.5 ms-auto" title="{{ __('إلغاء هذا التحليل فقط') }}" onclick="cancelSingleLabTest(@js($test), {{ $labTestObj?->id ?? 'null' }})">
                                                                    <i class="fas fa-ban me-1"></i>{{ __('إلغاء') }}
                                                                </button>
                                                            @endif
                                                        </div>
                                                    </td>
                                                    <td class="text-center">
                                                        {{-- في النمط المرن أو مع وجود تقرير مخصص --}}
                                                        @if($hasSpecificAttachment)
                                                            <div class="d-inline-flex align-items-center gap-1 bg-white border border-primary-subtle rounded-pill p-1 shadow-sm">
                                                                <a href="{{ route('lab.attachment', ['request' => $request, 'test' => $test]) }}" target="_blank" class="btn btn-xs btn-primary-subtle text-primary rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1 text-decoration-none fw-bold" style="font-size: 0.72rem;" title="{{ __("معاينة التقرير المرفق") }}">
                                                                    <i class="fas fa-paperclip"></i>
                                                                    <span>{{ __("معاينة التقرير") }}</span>
                                                                </a>
                                                                <label class="btn btn-xs btn-outline-danger rounded-circle p-0 mb-0 d-inline-flex align-items-center justify-content-center" style="width: 22px; height: 22px; cursor: pointer;" title="{{ __("حذف هذا المرفق عند الحفظ") }}">
                                                                    <input type="checkbox" name="remove_test_attachment[{{ $test }}]" value="1" class="d-none" onchange="this.checked ? (this.closest('label').classList.add('active', 'btn-danger', 'text-white'), this.closest('.d-inline-flex').classList.add('border-danger', 'bg-danger-subtle')) : (this.closest('label').classList.remove('active', 'btn-danger', 'text-white'), this.closest('.d-inline-flex').classList.remove('border-danger', 'bg-danger-subtle'))">
                                                                    <i class="fas fa-times" style="font-size: 0.65rem;"></i>
                                                                </label>
                                                            </div>
                                                        @elseif($entryType === \App\Models\LabTest::ENTRY_TYPE_FLEXIBLE)
                                                            <div class="pill-upload-wrapper d-inline-block">
                                                                <label class="btn btn-sm btn-outline-primary rounded-pill py-1 px-2.5 mb-0 d-inline-flex align-items-center gap-1.5 shadow-sm pill-upload-btn" style="cursor: pointer; font-size: 0.75rem; border-width: 1.5px;" title="{{ __("إرفاق تقرير الجهاز الخاص بهذا الفحص") }}">
                                                                    <i class="fas fa-paperclip"></i>
                                                                    <span class="pill-text fw-semibold">{{ __("إرفاق تقرير") }}</span>
                                                                    <input type="file" name="test_attachments[{{ $test }}]" class="d-none pill-file-input" accept=".pdf,image/*" onchange="handlePillUpload(this)">
                                                                </label>
                                                                <div class="pill-chosen-badge d-none align-items-center gap-1 bg-success-subtle text-success border border-success-subtle rounded-pill py-1 px-2 shadow-sm" style="font-size: 0.74rem;">
                                                                    <i class="fas fa-check-circle"></i>
                                                                    <span class="pill-filename text-truncate fw-bold" style="max-width: 110px;"></span>
                                                                    <button type="button" class="btn-close p-0 ms-1" style="font-size: 0.55rem;" title="{{ __("إلغاء الملف") }}" onclick="cancelPillUpload(this)"></button>
                                                                </div>
                                                            </div>
                                                        @else
                                                            <span class="text-muted small">—</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                                {{-- صفوف الباراميترات الفرعية --}}
                                                @foreach($labTestObj->subTests as $subIdx => $subTest)
                                                    @php
                                                        $subKey = 'sub_' . $subTest->id;
                                                        $savedSubVal = $dbResultsBySubId[$subTest->id]->value
                                                            ?? ($dbResultsByParentAndName[$test . '__' . $subTest->name]->value
                                                            ?? null);
                                                        if ($savedSubVal === null) {
                                                            if (isset($savedTestResults[$subKey])) {
                                                                $savedSubVal = is_array($savedTestResults[$subKey]) ? ($savedTestResults[$subKey]['value'] ?? '') : $savedTestResults[$subKey];
                                                            } elseif (isset($savedTestResults[$subTest->name])) {
                                                                $resItem = $savedTestResults[$subTest->name];
                                                                if (is_array($resItem)) {
                                                                    if (empty($resItem['parent_test_name']) || $resItem['parent_test_name'] === $test) {
                                                                        $savedSubVal = $resItem['value'] ?? '';
                                                                    }
                                                                } else {
                                                                    $savedSubVal = $resItem;
                                                                }
                                                            }
                                                        }
                                                        if ($savedSubVal === null) {
                                                            $savedSubVal = $dbResults[$subTest->name]->value ?? '';
                                                        }
                                                    @endphp
                                                    <tr class="test-row subtest-item-row" data-test="{{ $subTest->name }}"
                                                        data-ref-min="{{ $subTest->ref_min }}"
                                                        data-ref-max="{{ $subTest->ref_max }}"
                                                        style="background-color: rgba(248, 249, 250, 0.7);">
                                                        <td class="text-center text-muted small font-monospace" style="font-size: 0.75rem;">
                                                            {{ $index + 1 }}.{{ $subIdx + 1 }}
                                                        </td>
                                                        <td class="ps-4">
                                                            <div class="d-flex align-items-center gap-2">
                                                                <span class="text-muted small"><i class="fas fa-level-down-alt fa-rotate-90 text-primary"></i></span>
                                                                <span class="fw-semibold text-dark">{{ $subTest->name }}</span>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <input type="text"
                                                                   class="form-control form-control-sm test-value font-monospace fw-bold"
                                                                   name="test_results[{{ $subKey }}][value]"
                                                                   value="{{ old('test_results.' . $subKey . '.value', old('test_results.' . $subTest->name . '.value', $savedSubVal)) }}"
                                                                   placeholder="{{ __("أدخل النتيجة...") }}"
                                                                   data-test="{{ $subTest->name }}">
                                                            <input type="hidden" name="test_results[{{ $subKey }}][test_name]" value="{{ $subTest->name }}">
                                                            <input type="hidden" name="test_results[{{ $subKey }}][parent_test_name]" value="{{ $test }}">
                                                            <input type="hidden" name="test_results[{{ $subKey }}][sub_test_id]" value="{{ $subTest->id }}">
                                                            <input type="hidden" name="test_results[{{ $subKey }}][lab_test_id]" value="{{ $labTestObj->id }}">
                                                            <input type="hidden" name="test_results[{{ $subKey }}][unit]" value="{{ $subTest->unit }}">
                                                            <input type="hidden" name="test_results[{{ $subKey }}][reference_range]" value="{{ $subTest->reference_range }}">
                                                        </td>
                                                        <td class="text-muted small fw-semibold">{{ $subTest->unit ?: '-' }}</td>
                                                        <td>
                                                            @if(!empty($subTest->reference_range))
                                                                <span class="badge bg-white text-dark border font-monospace">{{ $subTest->reference_range }}</span>
                                                            @else
                                                                <span class="text-muted small">—</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-center">
                                                            <span class="result-flag">
                                                                <i class="fas fa-circle text-muted small"></i>
                                                            </span>
                                                        </td>
                                                        <td class="text-center text-muted small" style="font-size: 0.72rem;">
                                                            —
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            @else
                                                {{-- فحص رقمي فردي --}}
                                                @php
                                                    $refObj = $labTestObj
                                                        ? \App\Models\LabTestReference::forPatient($labTestObj->id, $patientGender, $patientAge)
                                                        : null;
                                                    $refDisplay  = $refObj ? $refObj->range_display : '—';
                                                    $refMin      = $refObj?->ref_min;
                                                    $refMax      = $refObj?->ref_max;
                                                    $unitDisplay = $refObj?->unit ?? getTestUnit($test, $labTests);
                                                    
                                                    // القيمة المحفوظة مسبقاً
                                                    $savedVal = $dbResults[$test]->value ?? '';
                                                    if ($savedVal === '' && isset($savedTestResults[$test])) {
                                                        $savedVal = is_array($savedTestResults[$test]) ? ($savedTestResults[$test]['value'] ?? '') : $savedTestResults[$test];
                                                    }
                                                @endphp
                                                <tr class="test-row" data-test="{{ $test }}"
                                                    data-ref-min="{{ $refMin }}"
                                                    data-ref-max="{{ $refMax }}">
                                                    <td class="text-center text-muted small fw-bold">{{ $index + 1 }}</td>
                                                    <td>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <i class="{{ $testIcon }}"></i>
                                                            <strong class="text-dark">{{ $test }}</strong>
                                                            @if($labTestObj?->code)
                                                                <span class="badge bg-light text-muted border font-monospace" style="font-size: 0.7rem;">{{ $labTestObj->code }}</span>
                                                            @endif
                                                            @if($hasSpecificAttachment)
                                                                <a href="{{ route('lab.attachment', ['request' => $request, 'test' => $test]) }}" target="_blank" class="badge bg-info-subtle text-info border border-info ms-1 text-decoration-none" title="{{ __("يوجد تقرير منفصل لهذا الفحص") }}">
                                                                    <i class="fas fa-paperclip"></i>
                                                                </a>
                                                            @endif
                                                            @if(!in_array($request->status, ['completed', 'cancelled']) && auth()->user()?->hasAnyRole(['lab_staff', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin']))
                                                                <button type="button" class="btn btn-xs btn-outline-danger py-0 px-1.5 ms-auto" title="{{ __('إلغاء هذا التحليل فقط') }}" onclick="cancelSingleLabTest(@js($test), {{ $labTestObj?->id ?? 'null' }})">
                                                                    <i class="fas fa-ban me-1"></i>{{ __('إلغاء') }}
                                                                </button>
                                                            @endif
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <input type="text"
                                                               class="form-control form-control-sm test-value font-monospace fw-bold"
                                                               name="test_results[{{ $test }}][value]"
                                                               value="{{ old('test_results.' . $test . '.value', $savedVal) }}"
                                                               placeholder="{{ __("أدخل القيمة...") }}"
                                                               tabindex="{{ $index + 1 }}"
                                                               data-test="{{ $test }}">
                                                        <input type="hidden" name="test_results[{{ $test }}][test_name]" value="{{ $test }}">
                                                        <input type="hidden" name="test_results[{{ $test }}][lab_test_id]" value="{{ $labTestObj?->id }}">
                                                        <input type="hidden" name="test_results[{{ $test }}][unit]" value="{{ $unitDisplay }}">
                                                        <input type="hidden" name="test_results[{{ $test }}][reference_range]" value="{{ $refDisplay }}">
                                                    </td>
                                                    <td class="text-muted small fw-semibold">{{ $unitDisplay ?: '-' }}</td>
                                                    <td>
                                                        @if($refObj && $refDisplay !== '—')
                                                            <span class="badge bg-light text-primary border font-monospace">{{ $refDisplay }}</span>
                                                        @else
                                                            <span class="text-muted small">{{ $refDisplay }}</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-center">
                                                        <span class="result-flag" id="flag-{{ $index }}">
                                                            <i class="fas fa-circle text-muted small"></i>
                                                        </span>
                                                    </td>
                                                    <td class="text-center">
                                                        @if($hasSpecificAttachment)
                                                            <div class="d-inline-flex align-items-center gap-1 bg-white border border-primary-subtle rounded-pill p-1 shadow-sm">
                                                                <a href="{{ route('lab.attachment', ['request' => $request, 'test' => $test]) }}" target="_blank" class="btn btn-xs btn-primary-subtle text-primary rounded-pill py-1 px-2.5 d-inline-flex align-items-center gap-1 text-decoration-none fw-bold" style="font-size: 0.72rem;" title="{{ __("معاينة التقرير المرفق") }}">
                                                                    <i class="fas fa-paperclip"></i>
                                                                    <span>{{ __("معاينة التقرير") }}</span>
                                                                </a>
                                                                <label class="btn btn-xs btn-outline-danger rounded-circle p-0 mb-0 d-inline-flex align-items-center justify-content-center" style="width: 22px; height: 22px; cursor: pointer;" title="{{ __("حذف هذا المرفق عند الحفظ") }}">
                                                                    <input type="checkbox" name="remove_test_attachment[{{ $test }}]" value="1" class="d-none" onchange="this.checked ? (this.closest('label').classList.add('active', 'btn-danger', 'text-white'), this.closest('.d-inline-flex').classList.add('border-danger', 'bg-danger-subtle')) : (this.closest('label').classList.remove('active', 'btn-danger', 'text-white'), this.closest('.d-inline-flex').classList.remove('border-danger', 'bg-danger-subtle'))">
                                                                    <i class="fas fa-times" style="font-size: 0.65rem;"></i>
                                                                </label>
                                                            </div>
                                                        @elseif($entryType === \App\Models\LabTest::ENTRY_TYPE_FLEXIBLE)
                                                            <div class="pill-upload-wrapper d-inline-block">
                                                                <label class="btn btn-sm btn-outline-primary rounded-pill py-1 px-2.5 mb-0 d-inline-flex align-items-center gap-1.5 shadow-sm pill-upload-btn" style="cursor: pointer; font-size: 0.75rem; border-width: 1.5px;" title="{{ __("اضغط لاختيار تقرير هذا الفحص") }}">
                                                                    <i class="fas fa-paperclip"></i>
                                                                    <span class="pill-text fw-semibold">{{ __("إرفاق تقرير") }}</span>
                                                                    <input type="file" name="test_attachments[{{ $test }}]" class="d-none pill-file-input" accept=".pdf,image/*" onchange="handlePillUpload(this)">
                                                                </label>
                                                                <div class="pill-chosen-badge d-none align-items-center gap-1 bg-success-subtle text-success border border-success-subtle rounded-pill py-1 px-2 shadow-sm" style="font-size: 0.74rem;">
                                                                    <i class="fas fa-check-circle"></i>
                                                                    <span class="pill-filename text-truncate fw-bold" style="max-width: 110px;"></span>
                                                                    <button type="button" class="btn-close p-0 ms-1" style="font-size: 0.55rem;" title="{{ __("إلغاء الملف") }}" onclick="cancelPillUpload(this)"></button>
                                                                </div>
                                                            </div>
                                                        @else
                                                            <span class="text-muted small">—</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endif
                                        @empty
                                            <tr>
                                                <td colspan="7" class="text-center py-5 text-muted">
                                                    <i class="fas fa-flask fa-3x mb-3 text-primary opacity-50"></i>
                                                    <h6 class="fw-bold text-dark mb-1">{{ __("لا توجد تحاليل محددة في هذا الطلب بعد") }}</h6>
                                                    <p class="text-muted small mb-3">{{ __("يمكنك اختيار وتحديد التحاليل المطلوبة للمريض الآن للبدء بإدخال النتائج.") }}</p>
                                                    <a href="{{ route('lab.show', ['request' => $request, 'append' => 1]) }}#appendTestsSection" class="btn btn-primary btn-sm px-3 shadow-sm fw-bold">
                                                        <i class="fas fa-plus-circle me-1"></i> {{ __("اختيار وتحديد التحاليل الآن") }}
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- شريط الإحصاء الحي للنتائج -->
                        <div class="p-3 bg-light border-top d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div class="d-flex align-items-center gap-2">
                                <i class="fas fa-chart-pie text-primary fs-5"></i>
                                <strong class="text-dark small">{{ __("ملخص تقييم النتائج:") }}</strong>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <span class="badge bg-success-subtle text-success border border-success-subtle py-2 px-3">
                                    <i class="fas fa-check-circle me-1"></i> {{ __("طبيعي:") }} <strong id="normal-count" class="ms-1 fs-6">0</strong>
                                </span>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle py-2 px-3">
                                    <i class="fas fa-arrow-up me-1"></i> {{ __("مرتفع:") }} <strong id="high-count" class="ms-1 fs-6">0</strong>
                                </span>
                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle py-2 px-3">
                                    <i class="fas fa-arrow-down me-1 text-warning"></i> {{ __("منخفض:") }} <strong id="low-count" class="ms-1 fs-6">0</strong>
                                </span>
                                <span class="badge bg-secondary-subtle text-secondary border py-2 px-3">
                                    <i class="fas fa-clock me-1"></i> {{ __("غير مدخل:") }} <strong id="pending-count" class="ms-1 fs-6">{{ count($testsList) }}</strong>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- البطاقة ج: الملاحظات والتوصيات المخبرية (منسدلة اختيارية لتوفير المساحة) -->
            @php
                $hasNotes = !empty(trim($savedNotes ?? ''));
            @endphp
            <div class="mb-3">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <button class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-2 fw-semibold" 
                            type="button" 
                            data-bs-toggle="collapse" 
                            data-bs-target="#labNotesCollapse" 
                            aria-expanded="{{ $hasNotes ? 'true' : 'false' }}">
                        <i class="fas fa-comment-medical text-primary"></i>
                        <span>{{ $hasNotes ? __('تعديل الملاحظات والتوصيات المخبرية') : __('+ إضافة ملاحظة أو توصية مخبرية (اختياري)') }}</span>
                        @if($hasNotes)
                            <span class="badge bg-primary-subtle text-primary rounded-pill px-2">{{ __("يوجد ملاحظة") }}</span>
                        @endif
                    </button>
                </div>
                <div class="collapse {{ $hasNotes ? 'show' : '' }}" id="labNotesCollapse">
                    <div class="card shadow-sm border-0 bg-white rounded-3 p-3">
                        <label for="result" class="form-label small fw-bold text-muted mb-1">
                            <i class="fas fa-edit me-1"></i> {{ __("نص الملاحظات والتوصيات (يظهر أسفل تقرير النتائج المطبوع):") }}
                        </label>
                        <textarea class="form-control form-control-sm" id="result" name="result" rows="2" placeholder="{{ __("اكتب أي ملاحظات فنية (مثل: عينة متحللة، توصية بإعادة الفحص...)") }}">{{ old('result', $savedNotes) }}</textarea>
                    </div>
                </div>
            </div>

            <!-- شريط أزرار الحفظ والاعتماد السفلي -->
            <div class="card shadow-sm border-0 bg-white rounded-3 p-3 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="d-flex align-items-center gap-2">
                        @if($request->status === 'in_progress')
                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle py-2 px-3 fs-6">
                                <i class="fas fa-info-circle me-1 text-warning"></i> {{ __("هذا الطلب محفوظ كـ") }} <strong>{{ __("مسودة قيد الفحص بالمختبر") }}</strong> {{ __("(لم يُرسل للطبيب بعد)") }}
                            </span>
                        @elseif($request->status === 'completed')
                            <span class="badge bg-success-subtle text-success border border-success-subtle py-2 px-3 fs-6">
                                <i class="fas fa-check-double me-1 text-success"></i> {{ __("هذا الطلب") }} <strong>{{ __("معتمد ومكتمل ومُرسل للطبيب") }}</strong>
                            </span>
                        @else
                            <span class="badge bg-secondary-subtle text-secondary py-2 px-3 fs-6">
                                <i class="fas fa-clock me-1"></i> {{ __("حالة الطلب الحالية:") }} {{ $request->status_text }}
                            </span>
                        @endif
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" name="action" value="draft" onclick="submitLabForm('draft')" class="btn btn-warning text-dark fw-bold shadow-sm px-4 py-2 border-warning" title="{{ __("حفظ النتائج والمدخلات كمسودة في المختبر دون إرسالها للطبيب") }}">
                            <i class="fas fa-save me-1"></i> {{ __("حفظ مؤقت (مسودة)") }}
                        </button>

                        <button type="submit" name="action" value="complete" onclick="submitLabForm('complete')" class="btn btn-success fw-bold shadow-sm px-4 py-2" title="{{ __("اعتماد النتائج نهائياً وإرسالها لعيادة الطبيب") }}">
                            <i class="fas fa-paper-plane me-1"></i> {{ __("اعتماد نهائي وإرسال للطبيب") }}
                        </button>
                    </div>
                </div>
            </div>

        </form>
    @endif

</div>

<script>
// ──────────────── دالة ضبط نوع الإجراء (مسودة أو اعتماد نهائي) ────────────────
function submitLabForm(actionType) {
    const actionInput = document.getElementById('labFormAction');
    const statusInput = document.getElementById('labFormStatus');
    
    if (actionType === 'draft') {
        if (actionInput) actionInput.value = 'draft';
        if (statusInput) statusInput.value = 'in_progress';
    } else {
        if (actionInput) actionInput.value = 'complete';
        if (statusInput) statusInput.value = 'completed';
    }
}

// ──────────────── دوال رفع المرفقات بنمط الكبسولة الأنيقة ────────────────
function handlePillUpload(input) {
    const wrapper = input.closest('.pill-upload-wrapper');
    if (!wrapper) return;
    const btn = wrapper.querySelector('.pill-upload-btn');
    const badge = wrapper.querySelector('.pill-chosen-badge');
    const nameSpan = wrapper.querySelector('.pill-filename');
    
    if (input.files && input.files[0]) {
        nameSpan.textContent = input.files[0].name;
        nameSpan.title = input.files[0].name;
        btn.classList.add('d-none');
        badge.classList.remove('d-none');
        badge.classList.add('d-inline-flex');
    }
}

function cancelPillUpload(button) {
    const wrapper = button.closest('.pill-upload-wrapper');
    if (!wrapper) return;
    const btn = wrapper.querySelector('.pill-upload-btn');
    const badge = wrapper.querySelector('.pill-chosen-badge');
    const input = wrapper.querySelector('.pill-file-input');
    
    if (input) input.value = '';
    badge.classList.add('d-none');
    badge.classList.remove('d-inline-flex');
    btn.classList.remove('d-none');
}

// ──────────────── تلوين وتحديد نتائج التحاليل تلقائياً ────────────────
function parseRangeValues(row) {
    let min = null;
    let max = null;

    if (row.dataset.refMin && row.dataset.refMin.trim() !== '') {
        min = parseFloat(row.dataset.refMin);
        if (isNaN(min)) min = null;
    }
    if (row.dataset.refMax && row.dataset.refMax.trim() !== '') {
        max = parseFloat(row.dataset.refMax);
        if (isNaN(max)) max = null;
    }

    if (min === null && max === null) {
        const refCell = row.querySelector('td:nth-child(5)');
        const refText = refCell ? refCell.textContent.replace(/,/g, '').trim() : '';
        if (refText) {
            let m = refText.match(/([\d\.]+)\s*-\s*([\d\.]+)/);
            if (m) {
                min = parseFloat(m[1]);
                max = parseFloat(m[2]);
            } else {
                m = refText.match(/<\s*=?\s*([\d\.]+)/);
                if (m) max = parseFloat(m[1]);
                m = refText.match(/>\s*=?\s*([\d\.]+)/);
                if (m) min = parseFloat(m[1]);
            }
        }
    }
    return { min, max };
}

function evaluateRow(row) {
    const input = row.querySelector('.test-value');
    if (!input) return null;

    const flag = row.querySelector('.result-flag');
    const val  = input.value.trim();

    row.style.backgroundColor = '';
    row.classList.remove('table-success', 'table-danger', 'table-warning', 'result-normal', 'result-high', 'result-low');
    row.querySelectorAll('td').forEach(td => td.style.backgroundColor = '');
    if (flag) flag.innerHTML = '<i class="fas fa-circle text-muted small"></i>';

    if (val === '') {
        return null;
    }

    const lower = val.toLowerCase();
    if (lower === 'positive' || lower === 'موجب' || lower === 'pos' || lower === '+') {
        row.classList.add('table-danger', 'result-high');
        row.querySelectorAll('td').forEach(td => td.style.backgroundColor = '#f8d7da');
        if (flag) flag.innerHTML = '<span class="badge bg-danger">↑ {{ __("موجب (غير طبيعي)") }}</span>';
        return 'high';
    }
    if (lower === 'negative' || lower === 'سالب' || lower === 'neg' || lower === '-' || lower === 'normal' || lower === 'طبيعي') {
        row.classList.add('table-success', 'result-normal');
        row.querySelectorAll('td').forEach(td => td.style.backgroundColor = '#d1e7dd');
        if (flag) flag.innerHTML = '<span class="badge bg-success">✓ {{ __("سالب (طبيعي)") }}</span>';
        return 'normal';
    }

    const numeric = parseFloat(val.replace(/,/g, ''));
    const { min: refMin, max: refMax } = parseRangeValues(row);

    if (isNaN(numeric) || (refMin === null && refMax === null)) {
        return 'unknown';
    }

    if (refMin !== null && numeric < refMin) {
        row.classList.add('table-warning', 'result-low');
        row.querySelectorAll('td').forEach(td => td.style.backgroundColor = '#fff3cd');
        if (flag) flag.innerHTML = '<span class="badge bg-warning text-dark">↓ {{ __("منخفض") }}</span>';
        return 'low';
    }
    if (refMax !== null && numeric > refMax) {
        row.classList.add('table-danger', 'result-high');
        row.querySelectorAll('td').forEach(td => td.style.backgroundColor = '#f8d7da');
        if (flag) flag.innerHTML = '<span class="badge bg-danger">↑ {{ __("مرتفع") }}</span>';
        return 'high';
    }
    row.classList.add('table-success', 'result-normal');
    row.querySelectorAll('td').forEach(td => td.style.backgroundColor = '#d1e7dd');
    if (flag) flag.innerHTML = '<span class="badge bg-success">✓ {{ __("طبيعي") }}</span>';
    return 'normal';
}

function updateSummary() {
    let normal = 0, high = 0, low = 0, pending = 0;
    document.querySelectorAll('.test-row').forEach(row => {
        const r = evaluateRow(row);
        if (r === 'normal') normal++;
        else if (r === 'high') high++;
        else if (r === 'low') low++;
        else pending++;
    });
    const n = document.getElementById('normal-count');
    const h = document.getElementById('high-count');
    const l = document.getElementById('low-count');
    const p = document.getElementById('pending-count');
    if (n) n.textContent = normal;
    if (h) h.textContent = high;
    if (l) l.textContent = low;
    if (p) p.textContent = pending;
}

// ──────────────── الحساب الآلي الذكي لمعادلات باقة الدهون (Lipid Profile - Friedewald Eq) ────────────────
function getNormalizedTestName(row) {
    if (!row) return '';
    const input = row.querySelector('.test-value');
    let name = (row.dataset.test || (input ? input.dataset.test : '') || '').toLowerCase().trim();
    if (!name) {
        const titleEl = row.querySelector('td:nth-child(2)');
        name = (titleEl ? titleEl.textContent : '').toLowerCase().trim();
    }
    return name;
}

function attachCalculatedBadge(row, text, type = 'info') {
    if (!row) return;
    const titleCell = row.querySelector('td:nth-child(2) .d-flex');
    if (!titleCell) return;
    let badge = titleCell.querySelector('.lipid-calc-badge');
    if (!badge) {
        badge = document.createElement('span');
        badge.className = `badge bg-${type}-subtle text-${type} border border-${type}-subtle rounded-pill ms-2 lipid-calc-badge shadow-xs`;
        badge.style.fontSize = '0.70rem';
        badge.style.fontWeight = 'bold';
        titleCell.appendChild(badge);
    }
    badge.className = `badge bg-${type}-subtle text-${type} border border-${type}-subtle rounded-pill ms-2 lipid-calc-badge shadow-xs`;
    badge.innerHTML = `<i class="fas fa-calculator me-1"></i> ${text}`;
}

function runLipidProfileCalculations() {
    let tgRow = null, tcRow = null, hdlRow = null, ldlRow = null, vldlRow = null;

    document.querySelectorAll('.test-row').forEach(row => {
        const name = getNormalizedTestName(row);
        if (!name) return;

        // مطابقة الدهون الثلاثية Triglycerides
        if (name.includes('triglyceride') || name === 'tg' || name.includes('دهون ثلاثية')) {
            tgRow = row;
        }
        // مطابقة الكوليسترول الكلي Total Cholesterol (مع استبعاد HDL, LDL, VLDL)
        else if ((name.includes('cholesterol') || name === 'tc' || name.includes('كوليسترول') || name.includes('كولسترول')) 
                 && !name.includes('hdl') && !name.includes('ldl') && !name.includes('vldl') 
                 && !name.includes('high') && !name.includes('low') && !name.includes('عالي') && !name.includes('منخفض')) {
            tcRow = row;
        }
        // مطابقة الكوليسترول عالي الكثافة HDL
        else if (name.includes('hdl') || (name.includes('high') && name.includes('density')) || name.includes('عالي الكثافة') || name.includes('عالية الكثافة') || name.includes('نافع')) {
            hdlRow = row;
        }
        // مطابقة VLDL
        else if (name.includes('vldl') || (name.includes('very') && name.includes('low')) || name.includes('منخفض الكثافة جدا') || name.includes('منخفضة الكثافة جدا')) {
            vldlRow = row;
        }
        // مطابقة LDL (مع استبعاد VLDL)
        else if ((name.includes('ldl') || (name.includes('low') && name.includes('density')) || name.includes('منخفض الكثافة') || name.includes('منخفضة الكثافة') || name.includes('ضار')) 
                 && !name.includes('vldl') && !name.includes('very') && !name.includes('جدا')) {
            ldlRow = row;
        }
    });

    const tgInput = tgRow ? tgRow.querySelector('.test-value') : null;
    const tcInput = tcRow ? tcRow.querySelector('.test-value') : null;
    const hdlInput = hdlRow ? hdlRow.querySelector('.test-value') : null;
    const ldlInput = ldlRow ? ldlRow.querySelector('.test-value') : null;
    const vldlInput = vldlRow ? vldlRow.querySelector('.test-value') : null;

    const tgVal = tgInput && tgInput.value.trim() !== '' ? parseFloat(tgInput.value.replace(/,/g, '')) : NaN;
    const tcVal = tcInput && tcInput.value.trim() !== '' ? parseFloat(tcInput.value.replace(/,/g, '')) : NaN;
    const hdlVal = hdlInput && hdlInput.value.trim() !== '' ? parseFloat(hdlInput.value.replace(/,/g, '')) : NaN;

    // 1. حساب VLDL المحسوب: VLDL = TG / 5
    if (vldlInput && !isNaN(tgVal) && tgVal >= 0) {
        if (vldlInput.dataset.manual !== '1' || vldlInput.value.trim() === '') {
            const calculatedVLDL = Math.round((tgVal / 5) * 10) / 10;
            vldlInput.value = calculatedVLDL;
            vldlInput.dataset.autoCalc = '1';
            attachCalculatedBadge(vldlRow, '{{ __('محسوب: TG / 5') }}', 'primary');
            evaluateRow(vldlRow);
        }
    }

    // 2. التحقق من تنبيه فريدوالد السريري (TG >= 400 mg/dL)
    let alertBanner = document.getElementById('lipid-friedewald-alert');
    if (!isNaN(tgVal) && tgVal >= 400) {
        if (!alertBanner && (ldlRow || tgRow)) {
            const targetRow = ldlRow || tgRow;
            alertBanner = document.createElement('tr');
            alertBanner.id = 'lipid-friedewald-alert';
            alertBanner.className = 'table-warning border-warning';
            alertBanner.innerHTML = `
                <td colspan="7" class="py-2.5 px-3 bg-warning-subtle text-dark">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-warning text-dark fs-6 px-2 py-1 shadow-xs"><i class="fas fa-exclamation-triangle"></i> {{ __("تنبيه سريري") }}</span>
                            <strong class="text-dark small">
                                {{ __("نسبة الدهون الثلاثية مرتفعة وتساوي أو تتجاوز 400 mg/dL:") }} (${tgVal} mg/dL):
                            </strong>
                            <span class="text-muted small">
                                {{ __("تصبح معادلة فريدوالد (Friedewald) غير دقيقة علمياً في حساب LDL، ويُفضّل الاعتماد على القياس المخبري المباشر (Direct LDL).") }}
                            </span>
                        </div>
                        <span class="badge bg-white text-secondary border font-monospace small">Friedewald: TG ≥ 400 mg/dL</span>
                    </div>
                </td>
            `;
            targetRow.parentNode.insertBefore(alertBanner, targetRow.nextSibling);
        } else if (alertBanner) {
            alertBanner.style.display = '';
            const strongEl = alertBanner.querySelector('strong');
            if (strongEl) strongEl.textContent = `{{ __("نسبة الدهون الثلاثية مرتفعة وتساوي أو تتجاوز 400 mg/dL:") }} (${tgVal} mg/dL):`;
        }
    } else if (alertBanner) {
        alertBanner.style.display = 'none';
    }

    // 3. حساب LDL المحسوب: LDL = TC - HDL - (TG / 5)
    if (ldlInput && !isNaN(tcVal) && !isNaN(hdlVal) && !isNaN(tgVal) && tcVal > 0 && hdlVal > 0 && tgVal >= 0) {
        if (ldlInput.dataset.manual !== '1' || ldlInput.value.trim() === '') {
            if (tgVal < 400) {
                const calculatedLDL = Math.round((tcVal - hdlVal - (tgVal / 5)) * 10) / 10;
                ldlInput.value = calculatedLDL;
                ldlInput.dataset.autoCalc = '1';
                attachCalculatedBadge(ldlRow, '{{ __('محسوب: TC - HDL - (TG/5)') }}', 'primary');
                evaluateRow(ldlRow);
            } else {
                attachCalculatedBadge(ldlRow, '{{ __('⚠️ TG ≥ 400: يفضل Direct LDL') }}', 'warning');
            }
        }
    }
}

function initializeLabResults() {
    document.querySelectorAll('.test-row .test-value').forEach((input) => {
        input.addEventListener('input', function () {
            if (this.dataset.autoCalc === '1' && document.activeElement === this) {
                this.dataset.manual = '1';
                this.dataset.autoCalc = '0';
                attachCalculatedBadge(this.closest('.test-row'), '{{ __('مدخل يدوياً') }}', 'secondary');
            }
            evaluateRow(this.closest('.test-row'));
            runLipidProfileCalculations();
            updateSummary();
        });
        input.addEventListener('change', function () {
            evaluateRow(this.closest('.test-row'));
            runLipidProfileCalculations();
            updateSummary();
        });
        input.addEventListener('keyup', function () {
            evaluateRow(this.closest('.test-row'));
            runLipidProfileCalculations();
            updateSummary();
        });
        if (input.value.trim() !== '') {
            evaluateRow(input.closest('.test-row'));
        }
    });

    // تشغيل الحساب التلقائي للدهون عند فتح الصفحة
    runLipidProfileCalculations();
    updateSummary();
}

document.addEventListener('DOMContentLoaded', function() {
    initializeLabResults();

    // بحث سريع متقدم في إضافة التحاليل مع دعم الحروف العربية وإخفاء المجموعات الفارغة
    const appendSearch = document.getElementById('appendTestSearch');
    const clearAppend = document.getElementById('clearAppendSearch');

    function normalizeArabic(text) {
        if (!text) return '';
        return text
            .toString()
            .toLowerCase()
            .replace(/[أإآ]/g, 'ا')
            .replace(/ة/g, 'ه')
            .replace(/ى/g, 'ي')
            .trim();
    }

    if (appendSearch) {
        appendSearch.addEventListener('input', function() {
            const term = normalizeArabic(this.value);

            document.querySelectorAll('.append-test-group').forEach(group => {
                let hasVisible = false;
                group.querySelectorAll('.append-test-item').forEach(item => {
                    const label = normalizeArabic(item.textContent);
                    const match = !term || label.includes(term);
                    item.style.display = match ? '' : 'none';
                    if (match) hasVisible = true;
                });
                group.style.display = hasVisible ? '' : 'none';
            });
        });
    }

    if (clearAppend && appendSearch) {
        clearAppend.addEventListener('click', function() {
            appendSearch.value = '';
            appendSearch.dispatchEvent(new Event('input'));
            appendSearch.focus();
        });
    }

    // تفاعل اختيار الباقات الطبية (Packages)
    document.querySelectorAll('.package-card').forEach(card => {
        card.addEventListener('click', function() {
            const pkgId = this.getAttribute('data-package-id');
            const pkgName = this.getAttribute('data-package-name');
            const testIds = JSON.parse(this.getAttribute('data-test-ids') || '[]');

            document.querySelectorAll('.package-card').forEach(c => {
                c.classList.remove('border-primary', 'bg-primary-subtle', 'shadow');
                const btn = c.querySelector('.select-package-btn');
                if (btn) {
                    btn.classList.remove('btn-primary', 'text-white');
                    btn.classList.add('btn-outline-primary');
                    btn.innerHTML = '<i class="fas fa-check me-1"></i> {{ __("اختيار الباقة") }}';
                }
            });

            this.classList.add('border-primary', 'bg-primary-subtle', 'shadow');
            const btn = this.querySelector('.select-package-btn');
            if (btn) {
                btn.classList.add('btn-primary', 'text-white');
                btn.classList.remove('btn-outline-primary');
                btn.innerHTML = '<i class="fas fa-check-circle me-1"></i> {{ __('تم اختيارها') }}';
            }

            document.getElementById('selectedPackageId').value = pkgId;
            const alertBox = document.getElementById('selectedPackageAlert');
            if (alertBox) {
                document.getElementById('selectedPackageName').textContent = pkgName;
                alertBox.classList.remove('d-none');
            }

            // تصفير أي تحديد سابق لضمان اقتصار التحديد على تحاليل الباقة المختارة بدقة
            document.querySelectorAll('input[name="extra_lab_test_ids[]"]').forEach(cb => {
                if (!cb.disabled) cb.checked = false;
            });

            // تفعيل وتحديد كافة تحاليل هذه الباقة في القائمة
            let activatedCount = 0;
            testIds.forEach(id => {
                const cb = document.getElementById('append_' + id);
                if (cb && !cb.disabled) {
                    cb.checked = true;
                    activatedCount++;
                }
            });
        });
    });

    // زر إلغاء اختيار الباقة
    const clearPkgBtn = document.getElementById('clearSelectedPackage');
    if (clearPkgBtn) {
        clearPkgBtn.addEventListener('click', function() {
            document.getElementById('selectedPackageId').value = '';
            document.querySelectorAll('.package-card').forEach(c => {
                c.classList.remove('border-primary', 'bg-primary-subtle', 'shadow');
                const btn = c.querySelector('.select-package-btn');
                if (btn) {
                    btn.classList.remove('btn-primary', 'text-white');
                    btn.classList.add('btn-outline-primary');
                    btn.innerHTML = '<i class="fas fa-check me-1"></i> {{ __("اختيار الباقة") }}';
                }
            });
            document.getElementById('selectedPackageAlert').classList.add('d-none');
        });
    }

    // تفاعل اختيار مجموعات المفضلات (User Lab Test Groups)
    document.querySelectorAll('.group-select-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const testIds = JSON.parse(this.getAttribute('data-test-ids') || '[]');
            testIds.forEach(id => {
                const cb = document.getElementById('append_' + id);
                if (cb && !cb.disabled) {
                    cb.checked = true;
                }
            });
            this.classList.toggle('btn-warning');
            this.classList.toggle('btn-outline-warning');
        });
    });
});
</script>

<!-- مودال إلغاء طلب المختبر -->
<div class="modal fade" id="cancelExternalLabModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-exclamation-triangle me-2"></i> {{ __("تأكيد إلغاء طلب المختبر") }}
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('lab.cancel', $request) }}" method="POST">
                @csrf
                <div class="modal-body p-4 text-end">
                    <p class="fs-6 text-dark mb-2">
                        {{ __("هل أنت متأكد من رغبتك في إلغاء طلب المختبر للمريض") }} <strong class="text-danger">{{ $patientUser?->name ?? ($request->incubatorReservation?->baby_name ?? __("المريض")) }}</strong>{{ app()->getLocale() === "en" ? "?" : "؟" }}
                    </p>
                    <div class="alert alert-warning py-2 px-3 small border-0 mb-3">
                        <i class="fas fa-info-circle me-1"></i> {{ __("سيتم إلغاء الطلب فوراً وإزالته من طابور المختبر والكاشير. في حال كان الطلب مسدداً مالياً، سيتم توجيه المريض للكاشير لاسترداد المبلغ.") }}
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-muted">{{ __("سبب الإلغاء (اختياري):") }}</label>
                        <input type="text" name="cancel_reason" class="form-control form-control-sm" placeholder="{{ __("مثال: رغبة المريض، عدم توفر المادة، مغادرة المستشفى...") }}" value="{{ __("إلغاء الطلب بطلب من المريض أو الطبيب") }}">
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">{{ __("تراجع") }}</button>
                    <button type="submit" class="btn btn-danger fw-bold px-4">
                        <i class="fas fa-check me-1"></i> {{ __("نعم، إلغاء الطلب الآن") }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<form id="cancelSingleLabTestForm" action="{{ route('lab.cancel-test', $request) }}" method="POST" class="d-none">
    @csrf
    <input type="hidden" name="test_name" id="cancelSingleTestName">
    <input type="hidden" name="lab_test_id" id="cancelSingleTestId">
    <input type="hidden" name="cancel_reason" id="cancelSingleTestReason">
</form>
<script>
function cancelSingleLabTest(testName, labTestId) {
    const reason = prompt(@json(__('سبب إلغاء التحليل')) + ' (' + testName + '):', @json(__('إلغاء تحليل مفرد بطلب المريض أو الطبيب')));
    if (reason === null) return;
    document.getElementById('cancelSingleTestName').value = testName;
    document.getElementById('cancelSingleTestId').value = labTestId || '';
    document.getElementById('cancelSingleTestReason').value = reason.trim();
    document.getElementById('cancelSingleLabTestForm').submit();
}
</script>
@endsection
