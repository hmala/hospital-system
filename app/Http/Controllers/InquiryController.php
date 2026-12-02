<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\LabTest;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\RadiologyType;
use App\Models\Request;
use App\Models\ServiceType;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Inquiry Controller
 *
 * يدير عملية استقبال المرضى في قسم الاستعلامات
 * ويسمح بإنشاء طلبات جديدة وتحويل المرضى للأقسام المناسبة
 */
class InquiryController extends Controller
{
    /**
     * عرض صفحة الاستعلامات الرئيسية
     */
    public function index()
    {
        $user = Auth::user();

        // التحقق من الصلاحيات
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view inquiries'))) {
            abort(403, 'غير مصرح لك بالوصول إلى صفحة الاستعلامات');
        }

        // موظف استعلامات الاستشارية فقط لا تظهر له تحويلات الطوارئ للعمليات أو الرقود أو الجداول العامة
        $isConsultationReceptionistOnly = $user->hasRole('consultation_receptionist') && ! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'receptionist', 'staff', 'inquiry_staff']);

        // جلب المرضى المحولين من الطوارئ بانتظار حجز العمليات الجراحية
        $pendingTransfers = $isConsultationReceptionistOnly ? collect() : \App\Models\Emergency::with(['patient.user', 'doctor.user'])
            ->where('status', 'transferred')
            ->where('requires_surgery', true)
            ->whereNotNull('patient_id')
            ->whereNotIn('patient_id', function ($q) {
                $q->select('patient_id')
                    ->from('surgeries')
                    ->whereIn('status', ['scheduled', 'waiting', 'in_progress']);
            })
            ->latest()
            ->get();

        // جلب المرضى المحولين من الطوارئ بانتظار حجز الرقود
        $pendingAdmissionTransfers = $isConsultationReceptionistOnly ? collect() : \App\Models\Emergency::with(['patient.user', 'doctor.user'])
            ->where('status', 'transferred')
            ->where('requires_admission', true)
            ->whereNotNull('patient_id')
            ->whereNotIn('patient_id', function ($q) {
                $q->select('patient_id')
                    ->from('bed_reservations')
                    ->whereIn('status', ['confirmed', 'active']);
            })
            ->latest()
            ->get();

        // جلب المرضى المحولين من العيادات الاستشارية بانتظار حجز العمليات الجراحية
        $consultantSurgeryTransfers = $isConsultationReceptionistOnly ? collect() : Visit::with(['patient.user', 'doctor.user', 'department'])
            ->where('needs_surgery', true)
            ->whereDoesntHave('surgery')
            ->latest('updated_at')
            ->get();

        // جلب إحالات الطوارئ المشمولة بالضمان الصحي الواردة من العيادات الاستشارية
        $pendingInsuranceEmergencyReferrals = $isConsultationReceptionistOnly ? collect() : \App\Models\Request::where('type', 'nursing')
            ->where('status', 'pending')
            ->where('insurance_type', '!=', 'none')
            ->whereDate('created_at', Carbon::today())
            ->with(['visit.patient.user', 'visit.doctor.user', 'visit.department'])
            ->latest()
            ->get();

        return view('inquiry.index', compact('pendingTransfers', 'pendingAdmissionTransfers', 'consultantSurgeryTransfers', 'pendingInsuranceEmergencyReferrals', 'isConsultationReceptionistOnly'));
    }

    /**
     * عرض نموذج إنشاء طلب جديد للمريض
     */
    public function create(HttpRequest $httpRequest)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $canBookAny = $isAdmin || (
            $user && (
                $user->can('create inquiries') ||
                $user->can('create emergencies') ||
                $user->can('create surgeries') ||
                $user->can('create bed reservations') ||
                $user->can('create incubator reservations') ||
                $user->can('admit icu patients') ||
                $user->can('view icu radar') ||
                $user->can('inquiry.create.checkup') ||
                $user->can('inquiry.create.radiology.general') ||
                $user->can('inquiry.create.radiology.ultrasound') ||
                $user->can('inquiry.create.radiology.mri') ||
                $user->can('inquiry.create.radiology.echo') ||
                $user->can('inquiry.create.lab') ||
                $user->can('inquiry.create.pharmacy') ||
                $user->can('inquiry.create.blood_bank')
            )
        );

        if (! $canBookAny) {
            abort(403, 'غير مصرح لك بإنشاء وحجز طلبات الاستعلامات');
        }

        // البحث عن المريض (اختياري عند الدخول المباشر للشاشة)
        $patientId = $httpRequest->query('patient_id');
        $patient = null;

        if ($patientId) {
            $patient = Patient::with(['user', 'healthInsuranceCategory'])->find($patientId);

            if (! $patient || ! $patient->user) {
                return redirect()->route('inquiry.create')->with('error', 'المريض غير موجود أو بياناته غير مكتملة');
            }
        }

        // جلب أنواع الخدمات النشطة مع التحقق من الصلاحيات
        $serviceTypes = ServiceType::active()->ordered()->get();

        $requestTypes = [];
        foreach ($serviceTypes as $serviceType) {
            // التحقق من الصلاحية إذا كانت محددة
            $isAdmin = $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
            if ($serviceType->name === 'radiology') {
                // للأشعة: تظهر فقط إذا كان لدى المستخدم صلاحية نوع واحد على الأقل من الفحوصات الأربعة
                $hasRadiologyModality = $isAdmin ||
                                       $user->can('inquiry.create.radiology.general') ||
                                       $user->can('inquiry.create.radiology.ultrasound') ||
                                       $user->can('inquiry.create.radiology.mri') ||
                                       $user->can('inquiry.create.radiology.echo');

                if (! $hasRadiologyModality) {
                    continue;
                }
            } else {
                if ($serviceType->required_permission && ! $isAdmin && ! $user->can($serviceType->required_permission)) {
                    continue;
                }
            }

            // تحديد الأقسام بناءً على نوع الخدمة
            $departments = $this->getDepartmentsForServiceType($serviceType->name);

            $requestTypes[$serviceType->name] = [
                'label' => $serviceType->label,
                'icon' => $serviceType->icon,
                'color' => $serviceType->color,
                'departments' => $departments,
            ];
        }

        $daysMap = [
            'Saturday' => 'السبت',
            'Sunday' => 'الأحد',
            'Monday' => 'الإثنين',
            'Tuesday' => 'الثلاثاء',
            'Wednesday' => 'الأربعاء',
            'Thursday' => 'الخميس',
            'Friday' => 'الجمعة',
        ];

        $todayArabic = $daysMap[date('l')] ?? 'السبت';

        $doctors = Doctor::with(['user', 'department'])
            ->whereHas('user', function ($query) {
                $query->where('is_active', true);
            })
            ->where('is_active', true)
            ->where('type', 'consultant')
            ->orderByDesc('is_available_today')
            ->orderBy('specialization')
            ->orderBy('user_id')
            ->get();

        $doctorsJson = $doctors->map(function ($doc) {
            return [
                'id' => $doc->id,
                'name' => 'د. '.(optional($doc->user)->name ?? 'طبيب'),
                'raw_name' => optional($doc->user)->name ?? '',
                'specialization' => $doc->specialization ?? 'استشاري',
                'department_id' => $doc->department_id,
                'department_name' => optional($doc->department)->name ?? '',
                'is_available' => (bool) $doc->is_available_today,
            ];
        })->values();

        // جلب أطباء الطوارئ المتاحين
        $emergencyDoctors = Doctor::with(['user', 'department'])
            ->whereHas('user', function ($query) {
                $query->where('is_active', true);
            })
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('specialization', 'LIKE', '%طوارئ%')
                    ->orWhere('specialization', 'LIKE', '%emergency%')
                    ->orWhere('type', 'emergency')
                    ->orWhereHas('department', function ($q) {
                        $q->where('name', 'LIKE', '%طوارئ%')
                            ->orWhere('name', 'LIKE', '%emergency%');
                    });
            })
            ->get();

        // جلب أنواع التحاليل والأشعة
        $labTests = LabTest::where('is_active', true)->orderBy('main_category')->orderBy('name')->get();
        $radiologyTypes = RadiologyType::where('is_active', true)->orderBy('main_category')->orderBy('name')->get();

        // جلب موظفي وأطباء السونار من جدول المستخدمين حسب الدور أو التخصص
        $ultrasoundStaff = User::where(function ($query) {
            $query->whereHas('roles', function ($q) {
                $q->where('name', 'radiology_ultrasound');
            })->orWhereHas('doctor', function ($q) {
                $q->where('specialization', 'LIKE', '%سونار%')
                    ->where('is_active', true);
            });
        })->get();

        if ($ultrasoundStaff->isEmpty()) {
            try {
                $ultrasoundStaff = User::role('radiology_ultrasound')->get();
            } catch (\Throwable $e) {
                $ultrasoundStaff = collect();
            }
        }

        // جلب موظفي الإيكو من جدول المستخدمين حسب الدور
        try {
            $echoStaff = User::role('radiology_echo')->get();
        } catch (\Throwable $e) {
            $echoStaff = collect();
        }

        // قيود خاصة بدور موظف الاستعلامات الاستشارية
        // السلوك القديم: كان يسمح له فقط بالكشف الطبي
        // السلوك الجديد: يسمح له بأي خدمة لديه صلاحية عليها (بما فيها أنواع الأشعة المحددة)
        $isConsultationReceptionist = $user->hasRole('consultation_receptionist');

        // لا نحتاج لتقييد requestTypes هنا - الصلاحيات تم التحقق منها مسبقاً في السطر 83-96

        // التحقق من صلاحيات حجز أنواع الأشعة المحددة بدقة
        $isAdmin = $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $radiologyPermissions = [
            'general' => $isAdmin || $user->can('inquiry.create.radiology.general'),
            'ultrasound' => $isAdmin || $user->can('inquiry.create.radiology.ultrasound'),
            'mri' => $isAdmin || $user->can('inquiry.create.radiology.mri'),
            'echo' => $isAdmin || $user->can('inquiry.create.radiology.echo'),
        ];

        $roomCalendar = $this->buildRoomCalendarSummary();

        return view('inquiry.create', compact('patient', 'requestTypes', 'doctors', 'doctorsJson', 'labTests', 'radiologyTypes', 'emergencyDoctors', 'isConsultationReceptionist', 'ultrasoundStaff', 'echoStaff', 'radiologyPermissions', 'roomCalendar'));
    }

    /**
     * حفظ الطلب الجديد وإنشاء زيارة في قسم الاستعلامات
     */
    public function store(HttpRequest $httpRequest)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $canBookAny = $isAdmin || (
            $user && (
                $user->can('create inquiries') ||
                $user->can('inquiry.create.checkup') ||
                $user->can('inquiry.create.radiology.general') ||
                $user->can('inquiry.create.radiology.ultrasound') ||
                $user->can('inquiry.create.radiology.mri') ||
                $user->can('inquiry.create.radiology.echo') ||
                $user->can('inquiry.create.lab') ||
                $user->can('inquiry.create.pharmacy') ||
                $user->can('inquiry.create.blood_bank')
            )
        );

        if (! $canBookAny) {
            abort(403, 'غير مصرح لك بإنشاء وحجز طلبات الاستعلامات');
        }

        // جلب أنواع الخدمات المتاحة للمستخدم للتحقق من الصلاحيات
        $availableServiceTypes = ServiceType::active()->get()->pluck('name')->toArray();

        $httpRequest->validate([
            'patient_id' => 'required|exists:patients,id',
            'request_type' => 'required|array|min:1',
            'request_type.*' => 'required|in:'.implode(',', $availableServiceTypes),
            'description' => 'nullable|string|max:1000',
            'blood_bank_room_no' => 'nullable|string|max:50',
            'blood_bank_donor_group' => 'nullable|string|max:20',
            'blood_bank_patient_group' => 'nullable|string|max:20',
            'blood_bank_donor_weight' => 'nullable|numeric|min:0',
            'blood_bank_recipient_weight' => 'nullable|numeric|min:0',
            'blood_bank_at_room_temp' => 'nullable|string|max:50',
            'blood_bank_bovine_albumin' => 'nullable|string|max:50',
            'blood_bank_anti_human_globulin' => 'nullable|string|max:50',
            'blood_bank_compatibility' => 'nullable|string|max:50',
            'blood_bank_bottle_no' => 'nullable|string|max:50',
            'blood_bank_operative_date' => 'nullable|date',
            'blood_bank_exp_date' => 'nullable|date',
            'blood_bank_doctor_in_charge' => 'nullable|string|max:100',
            'doctor_id' => 'nullable|exists:doctors,id',
            'department_id' => 'nullable|exists:departments,id',
            'appointment_date' => 'nullable|date',
            'lab_test_ids' => 'nullable|array',  // اختياري - سيحدده موظف المختبر لاحقاً
            'lab_test_ids.*' => 'exists:lab_tests,id',
            'radiology_type_ids' => 'nullable|array',  // اختياري - سيحدده موظف الأشعة لاحقاً
            'radiology_type_ids.*' => 'exists:radiology_types,id',
            'radiology_category' => 'nullable|in:radiology,echo,ultrasound,mri',
            'ultrasound_type_id' => 'required_if:radiology_category,ultrasound|nullable|exists:radiology_types,id',  // نوع فحص السونار المحدد - مطلوب إذا كانت الفئة ultrasound
            'ultrasound_staff_id' => 'required_if:radiology_category,ultrasound|nullable|exists:users,id',  // الموظف المسؤول عن السونار - مطلوب إذا كانت الفئة ultrasound
            'echo_type_id' => 'required_if:radiology_category,echo|nullable|exists:radiology_types,id',  // نوع الإيكو المحدد - مطلوب إذا كانت الفئة echo
            'echo_staff_id' => 'required_if:radiology_category,echo|nullable|exists:users,id',  // الموظف المسؤول عن الإيكو - مطلوب إذا كانت الفئة echo
            'auto_refer' => 'nullable|boolean',
            // حقول الطوارئ
            'emergency_priority' => 'nullable|in:critical,urgent,semi_urgent,non_urgent',
            'emergency_type' => 'nullable|in:trauma,cardiac,respiratory,neurological,poisoning,burns,allergic,pediatric,obstetric,general',
            'emergency_symptoms' => 'nullable|string|max:2000',
            'emergency_doctor_id' => 'nullable|exists:doctors,id',
            'vital_signs' => 'nullable|string|max:500',
        ]);

        $patient = Patient::find($httpRequest->patient_id);
        $requestTypes = $httpRequest->request_type;
        $applyInsurance = $httpRequest->input('apply_insurance', '1') == '1';

        // قفل رقابي: منع إتمام الحجز على حساب الضمان الصحي في حال وجود أي نقص بالبيانات الأساسية
        if ($applyInsurance && $patient && $patient->insurance_type && $patient->insurance_type !== 'none') {
            $missingFields = $patient->getMissingInsuranceFields();
            if (! empty($missingFields)) {
                return redirect()->back()
                    ->withInput()
                    ->with('error', '⛔ لا يمكن إتمام الحجز بنظام الضمان الصحي: بيانات المريض غير مكتملة لدى شعبة الضمان (مفقود: '.implode('، ', $missingFields).'). يرجى توجيه المريض لمكتب التسجيل والضمان لإكمال بياناته أولاً، أو اختيار الحجز النقدي (كاش).');
            }
        }

        $bookingInsuranceType = ($applyInsurance && $patient && $patient->insurance_type !== 'none') ? $patient->insurance_type : 'none';

        // التحقق من الصلاحيات لكل نوع طلب
        $isAdmin = $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        foreach ($requestTypes as $requestType) {
            $serviceType = ServiceType::where('name', $requestType)->first();
            if (! $serviceType || ! $serviceType->is_active) {
                abort(403, 'نوع الخدمة غير متاح: '.$requestType);
            }

            if ($requestType === 'radiology') {
                $radiologyCategory = $httpRequest->radiology_category ?? 'radiology';
                $categoryPerm = match ($radiologyCategory) {
                    'ultrasound' => 'inquiry.create.radiology.ultrasound',
                    'mri' => 'inquiry.create.radiology.mri',
                    'echo' => 'inquiry.create.radiology.echo',
                    default => 'inquiry.create.radiology.general',
                };

                if (! $isAdmin && ! $user->can($categoryPerm)) {
                    $categoryNames = [
                        'general' => 'الأشعة العامة (X-Ray)',
                        'ultrasound' => 'السونار (Ultrasound)',
                        'mri' => 'الرنين المغناطيسي (MRI)',
                        'echo' => 'إيكو القلب (Echocardiogram)',
                        'radiology' => 'الأشعة العامة (X-Ray)',
                    ];
                    $categoryName = $categoryNames[$radiologyCategory] ?? 'هذا النوع من الفحوصات';
                    abort(403, 'ليس لديك صلاحية حجز '.$categoryName);
                }
            } else {
                if ($serviceType->required_permission && ! $isAdmin && ! $user->can($serviceType->required_permission)) {
                    abort(403, 'ليس لديك صلاحية إنشاء طلب من نوع: '.$serviceType->label);
                }
            }
        }

        // تم إزالة القيد القديم على موظف الاستعلامات الاستشارية
        // السلوك الجديد: يتحقق من صلاحياته الفعلية (بما فيها صلاحيات الأشعة المحددة)
        // التحقق من الصلاحيات تم في السطر 217-252 أعلاه

        $messages = [];
        $totalRequests = 0;

        // معالجة كل نوع طلب على حدة
        foreach ($requestTypes as $requestType) {
            $totalRequests++;

            // ========================================
            // إذا كان النوع "كشف طبي" → إنشاء موعد
            // ========================================
            if ($requestType === 'checkup') {
                // التحقق من البيانات المطلوبة للموعد
                if (! $httpRequest->doctor_id) {
                    $messages[] = '❌ فشل في إنشاء موعد الكشف الطبي: يجب تحديد الطبيب';

                    continue;
                }

                $doctor = Doctor::find($httpRequest->doctor_id);
                if (! $doctor) {
                    $messages[] = '❌ فشل في إنشاء موعد الكشف الطبي: الطبيب المحدد غير موجود';

                    continue;
                }

                $department = null;
                if ($httpRequest->department_id) {
                    $department = Department::find($httpRequest->department_id);
                }
                if (! $department && $doctor->department_id) {
                    $department = Department::find($doctor->department_id);
                }

                if (! $department) {
                    $messages[] = '❌ فشل في إنشاء موعد الكشف الطبي: لم يتم العثور على العيادة المرتبطة بالطبيب';

                    continue;
                }

                // تحديد تاريخ الموعد (إما من النموذج أو اليوم)
                $appointmentDate = $httpRequest->appointment_date ? Carbon::parse($httpRequest->appointment_date) : Carbon::today();

                // منع تكرار الحجز لنفس المريض عند نفس الطبيب في نفس اليوم نهائياً (حتى لو بمبلغ 0)
                $apptDateStr = $appointmentDate->toDateString();
                $existingSameDayAppt = Appointment::where('patient_id', $patient->id)
                    ->where('doctor_id', $doctor->id)
                    ->whereDate('appointment_date', $apptDateStr)
                    ->whereNotIn('status', ['cancelled', 'no_show'])
                    ->first();

                $existingSameDayVisit = Visit::where('patient_id', $patient->id)
                    ->where('doctor_id', $doctor->id)
                    ->whereDate('visit_date', $apptDateStr)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if ($existingSameDayAppt || $existingSameDayVisit) {
                    $docName = $doctor->user?->name ?? 'الطبيب';

                    return redirect()->back()
                        ->withInput()
                        ->with('error', "⚠️ غير مسموح بتكرار الحجز لنفس اليوم نهائياً! المريض مسجل اليوم بالفعل لدى د. {$docName}. لا داعي لقطع أي حجز جديد، حيث يدخل المريض للعيادة مباشرة لمتابعة الفحوصات أو المراجعة.");
                }

                // فحص ما إذا كان للمريض موعد مراجعة مجانية مجدول مسبقاً أو زيارة سابقة حدد فيها الطبيب صراحة موعد مراجعة وما زالت صالحة
                $validityDays = $doctor->recheck_validity_days ?: 7;

                // 1. هل يوجد موعد مراجعة مجانية مجدول مسبقاً من محطة الطبيب لدى نفس الطبيب؟
                $scheduledRecheckAppt = Appointment::where('patient_id', $patient->id)
                    ->where('doctor_id', $doctor->id)
                    ->where('is_free_recheck', true)
                    ->whereIn('status', ['scheduled', 'confirmed'])
                    ->latest()
                    ->first();

                // 2. هل توجد زيارة سابقة مكتملة حدد فيها الطبيب صراحة موعد مراجعة (follow_up_date) وما زالت ضمن الصلاحية ولم تُستهلك بعد؟
                $recentVisitWithFollowUp = null;
                if (! $scheduledRecheckAppt) {
                    $recentVisitWithFollowUp = Visit::where('patient_id', $patient->id)
                        ->where('doctor_id', $doctor->id)
                        ->where('status', 'completed')
                        ->whereNotNull('follow_up_date')
                        ->where(function ($q) use ($validityDays) {
                            $q->where('follow_up_date', '>=', Carbon::today())
                                ->orWhere('visit_date', '>=', Carbon::today()->subDays($validityDays));
                        })
                        ->whereDoesntHave('recheckAppointments', function ($q) {
                            $q->whereIn('status', ['completed', 'in_consultation']);
                        })
                        ->latest('visit_date')
                        ->first();
                }

                $parentVisit = $scheduledRecheckAppt?->recheckParentVisit ?: $recentVisitWithFollowUp;
                $isFreeRecheck = ($scheduledRecheckAppt !== null || $recentVisitWithFollowUp !== null);

                $fee = $isFreeRecheck ? 0 : ($doctor->consultation_fee ?? $department->consultation_fee ?? 0);
                $payStatus = $isFreeRecheck ? 'paid' : 'pending';
                $reasonText = $isFreeRecheck
                    ? 'مراجعة مجانية'
                    : ($httpRequest->description ?? 'كشف طبي عام');
                $noteText = $isFreeRecheck
                    ? ('مراجعة مجانية صالحة حتى '.Carbon::parse($parentVisit?->visit_date ?? now())->addDays($validityDays)->format('Y-m-d').($parentVisit ? " (مرتبطة بالزيارة #{$parentVisit->id})" : ''))
                    : 'تم الحجز من الاستعلامات - بانتظار الدفع';

                if ($httpRequest->boolean('confirm_duplicate_booking')) {
                    $noteText = ($noteText ? $noteText.' | ' : '').'حجز إضافي مؤكد من الاستعلامات';
                }

                // إنشاء أو تحديث الموعد
                if ($scheduledRecheckAppt) {
                    $appointment = $scheduledRecheckAppt;
                    $appointment->update([
                        'department_id' => $department->id,
                        'appointment_date' => $appointmentDate,
                        'reason' => $reasonText,
                        'notes' => $noteText,
                        'status' => 'confirmed',
                        'payment_status' => 'paid',
                        'insurance_type' => $bookingInsuranceType,
                    ]);
                } else {
                    $maxQueue = Appointment::where('doctor_id', $doctor->id)
                        ->whereDate('appointment_date', $appointmentDate)
                        ->max('queue_number') ?? 0;

                    $appointment = Appointment::create([
                        'patient_id' => $patient->id,
                        'doctor_id' => $doctor->id,
                        'department_id' => $department->id,
                        'appointment_date' => $appointmentDate,
                        'queue_number' => $maxQueue + 1,
                        'reason' => $reasonText,
                        'notes' => $noteText,
                        'consultation_fee' => $fee,
                        'is_free_recheck' => $isFreeRecheck,
                        'recheck_parent_visit_id' => $parentVisit?->id,
                        'duration' => 30,
                        'status' => $isFreeRecheck ? 'confirmed' : 'scheduled',
                        'payment_status' => $payStatus,
                        'insurance_type' => $bookingInsuranceType,
                    ]);
                }

                if ($isFreeRecheck) {
                    $messages[] = '✨ تم تسجيل المريض كمراجعة مجانية صالحة لدى د. '.($doctor->user?->name ?? '').' برسم (0 د.ع) ودخوله لطابور الطبيب مباشرة.';
                } else {
                    $messages[] = '✅ تم حجز الموعد بنجاح! رقم الموعد: #'.$appointment->id.' - كشف طبي';
                }

                continue;
            }
            // ========================================
            // إذا كان النوع "طوارئ" → إنشاء زيارة طوارئ فورية
            // ========================================
            if ($requestType === 'emergency') {
                // البحث عن قسم الطوارئ
                $emergencyDept = Department::where('name', 'LIKE', '%طوارئ%')
                    ->orWhere('name', 'LIKE', '%emergency%')
                    ->first();

                if (! $emergencyDept) {
                    // إنشاء قسم طوارئ إذا لم يوجد
                    $hospital = \App\Models\Hospital::first();
                    $emergencyDept = Department::create([
                        'name' => 'الطوارئ',
                        'hospital_id' => $hospital->id ?? 1,
                        'type' => 'emergency',
                        'room_number' => 'ER-001',
                        'consultation_fee' => 50.00, // رسوم طوارئ
                        'working_hours_start' => '00:00:00',
                        'working_hours_end' => '23:59:59',
                        'is_active' => true,
                    ]);
                }

                // تحديد طبيب الطوارئ
                $emergencyDoctor = null;
                if ($httpRequest->emergency_doctor_id) {
                    $emergencyDoctor = Doctor::find($httpRequest->emergency_doctor_id);
                } else {
                    // البحث عن طبيب طوارئ متاح تلقائياً
                    $emergencyDoctor = Doctor::whereHas('user', function ($query) {
                        $query->where('is_active', true);
                    })
                        ->where('is_active', true)
                        ->where('is_available_today', true)
                        ->where(function ($query) {
                            $query->where('specialization', 'LIKE', '%طوارئ%')
                                ->orWhere('specialization', 'LIKE', '%emergency%')
                                ->orWhere('type', 'emergency');
                        })
                        ->first();
                }

                // تحديد الأولوية بناءً على تصنيف الحالة
                $priorityWeight = [
                    'critical' => 1,    // أولوية عليا
                    'urgent' => 2,      // أولوية عالية
                    'semi_urgent' => 3, // أولوية متوسطة
                    'non_urgent' => 4,   // أولوية منخفضة
                ];

                // إنشاء زيارة طوارئ
                $visit = Visit::create([
                    'patient_id' => $patient->id,
                    'department_id' => $emergencyDept->id,
                    'doctor_id' => $emergencyDoctor ? $emergencyDoctor->id : null,
                    'visit_date' => Carbon::now(),
                    'visit_time' => Carbon::now(),
                    'visit_type' => 'emergency',
                    'chief_complaint' => $httpRequest->emergency_symptoms,
                    'status' => ($httpRequest->emergency_priority === 'critical') ? 'active' : 'pending_payment',
                    'priority' => $priorityWeight[$httpRequest->emergency_priority] ?? 4,
                    'notes' => "طوارئ - {$httpRequest->emergency_type} - تصنيف: {$httpRequest->emergency_priority}",
                ]);

                // إنشاء طلب طوارئ
                $details = [
                    'emergency_priority' => $httpRequest->emergency_priority,
                    'emergency_type' => $httpRequest->emergency_type,
                    'vital_signs' => $httpRequest->vital_signs,
                    'symptoms_description' => $httpRequest->emergency_symptoms,
                    'assigned_doctor' => $emergencyDoctor ? $emergencyDoctor->user->name : 'سيتم التخصيص',
                    'admission_time' => Carbon::now()->format('H:i:s'),
                ];

                $request = Request::create([
                    'patient_id' => $patient->id,
                    'visit_id' => $visit->id,
                    'type' => 'emergency',
                    'description' => $httpRequest->emergency_symptoms,
                    'status' => ($httpRequest->emergency_priority === 'critical') ? 'approved' : 'pending',
                    'priority' => $priorityWeight[$httpRequest->emergency_priority] ?? 4,
                    'details' => json_encode($details),
                    'requested_by' => $user->id,
                    'payment_status' => ($httpRequest->emergency_priority === 'critical') ? 'paid' : 'pending',
                    'insurance_type' => 'none', // حجز الطوارئ المباشر من الاستعلامات كاش 100% خارج مظلة الضمان
                ]);

                // للحالات الحرجة: تسجيل دخول فوري بدون انتظار دفع
                if ($httpRequest->emergency_priority === 'critical') {
                    // إنشاء سجل طوارئ مباشرة للحالات الحرجة
                    \App\Models\Emergency::create([
                        'patient_id' => $patient->id,
                        'doctor_id' => $emergencyDoctor ? $emergencyDoctor->id : null,
                        'priority' => $details['emergency_priority'],
                        'emergency_type' => $details['emergency_type'],
                        'symptoms' => $details['symptoms_description'],
                        'vital_signs' => $details['vital_signs'] ?? [],
                        'admission_time' => now(),
                        'status' => 'waiting',
                        'is_active' => true,
                        'is_insured' => false,
                        'insurance_type' => 'none',
                    ]);

                    $messages[] = "تم تسجيل حالة طوارئ حرجة! رقم الزيارة: #{$visit->id} - سيتم التعامل معها فوراً في قسم الطوارئ.";
                } else {
                    $messages[] = "تم تسجيل حالة الطوارئ بنجاح! رقم الطلب: #{$request->id} - يرجى توجيه المريض للكاشير أولاً لتسديد الرسوم ثم التوجه لقسم الطوارئ.";
                }

                continue;
            }

            // ========================================
            // طلب مصرف الدم
            // ========================================
            if ($requestType === 'blood_bank') {
                $inquiryDept = Department::where('name', 'LIKE', '%مصرف دم%')
                    ->orWhere('name', 'LIKE', '%دم%')
                    ->first();

                if (! $inquiryDept) {
                    $hospital = \App\Models\Hospital::first();
                    if (! $hospital) {
                        $hospital = \App\Models\Hospital::create([
                            'name' => 'مستشفى افتراضي',
                            'address' => 'غير محدد',
                            'phone' => 'غير محدد',
                            'email' => 'admin@example.com',
                        ]);
                    }
                    $inquiryDept = Department::create([
                        'name' => 'مصرف الدم',
                        'hospital_id' => $hospital->id ?? 1,
                        'type' => 'laboratory', // لتجنب enum error وقبول النوع الموجود في الجدول
                        'room_number' => 'BB-001',
                        'consultation_fee' => 0.00,
                        'working_hours_start' => '00:00:00',
                        'working_hours_end' => '23:59:59',
                        'is_active' => true,
                    ]);
                }

                $visit = Visit::create([
                    'patient_id' => $patient->id,
                    'department_id' => $inquiryDept->id,
                    'doctor_id' => $httpRequest->doctor_id,
                    'visit_date' => Carbon::now(),
                    'visit_time' => Carbon::now(),
                    'visit_type' => 'lab', // استخدم lab لتجنب التحذير في حال enum القديم
                    'chief_complaint' => 'طلب مصرف الدم',
                    'status' => 'pending_payment',
                    'notes' => 'طلب مصرف الدم من الاستعلامات',
                ]);

                $details = [
                    'created_by' => $user->id,
                    'created_at_inquiry' => true,
                    'blood_bank' => true,
                    'summary' => 'تم إنشاء طلب مصرف الدم عبر الاستعلامات. التفاصيل ستتم في المختبر.',
                    'requested_at' => Carbon::now()->toDateTimeString(),
                ];

                $medicalRequest = Request::create([
                    'visit_id' => $visit->id,
                    'patient_id' => $patient->id,
                    'type' => 'blood_bank',
                    'description' => 'طلب مصرف الدم',
                    'status' => 'pending',
                    'payment_status' => 'pending',
                    'details' => json_encode($details),
                    'requested_by' => $user->id,
                    'insurance_type' => $bookingInsuranceType,
                ]);

                // إنشاء جدول منفصل لتفاصيل مصارف الدم (سعر وبيانات عملية)
                \App\Models\BloodBankRequest::create([
                    'request_id' => $medicalRequest->id,
                    'visit_id' => $visit->id,
                    'patient_id' => $patient->id,
                    'department_id' => $inquiryDept->id,
                    'doctor_id' => $httpRequest->doctor_id,
                    'room_no' => $httpRequest->blood_bank_room_no,
                    'donor_group' => $httpRequest->blood_bank_donor_group,
                    'patient_group' => $httpRequest->blood_bank_patient_group,
                    'donor_weight' => $httpRequest->blood_bank_donor_weight,
                    'recipient_weight' => $httpRequest->blood_bank_recipient_weight,
                    'at_room_temp' => $httpRequest->blood_bank_at_room_temp,
                    'bovine_albumin' => $httpRequest->blood_bank_bovine_albumin,
                    'anti_human_globulin' => $httpRequest->blood_bank_anti_human_globulin,
                    'compatibility' => $httpRequest->blood_bank_compatibility,
                    'bottle_no' => $httpRequest->blood_bank_bottle_no,
                    'operative_date' => $httpRequest->blood_bank_operative_date,
                    'exp_date' => $httpRequest->blood_bank_exp_date,
                    'doctor_in_charge' => $httpRequest->blood_bank_doctor_in_charge,
                    'total_amount' => $httpRequest->blood_bank_total_amount ?? 0,
                    'status' => 'pending',
                    'notes' => $details['summary'] ?? 'طلب مصرف الدم من الاستعلامات',
                ]);

                $messages[] = "✅ تم إنشاء طلب مصرف الدم بنجاح! رقم الطلب: #{$medicalRequest->id} في قسم المختبر";

                continue;
            }

            // ========================================
            // باقي الأنواع (تحاليل، أشعة، صيدلية) → طلب مباشر
            // ========================================

            // البحث عن قسم الاستعلامات
            $inquiryDept = Department::where('name', 'LIKE', '%استعلامات%')
                ->orWhere('name', 'LIKE', '%استقبال%')
                ->first();

            if (! $inquiryDept) {
                $hospital = \App\Models\Hospital::first();

                if (! $hospital) {
                    // إنشاء مستشفى افتراضي إذا لم يوجد
                    $hospital = \App\Models\Hospital::create([
                        'name' => 'مستشفى افتراضي',
                        'address' => 'غير محدد',
                        'phone' => 'غير محدد',
                        'email' => 'admin@example.com',
                    ]);
                }

                $inquiryDept = Department::create([
                    'name' => 'الاستعلامات',
                    'hospital_id' => $hospital->id,
                    'type' => 'other',
                    'room_number' => 'Reception-001',
                    'consultation_fee' => 0.00,
                    'working_hours_start' => '08:00:00',
                    'working_hours_end' => '17:00:00',
                    'is_active' => true,
                ]);
            }

            // فئة الأشعة يجب أن تُحَدَّد قبل استخدامها في الوصف
            $radiologyCategory = $httpRequest->radiology_category ?? 'general';

            // إنشاء زيارة في قسم الاستعلامات
            $radiologyDescription = 'أشعة';
            if ($requestType === 'radiology') {
                if ($radiologyCategory === 'echo') {
                    $radiologyDescription = 'إيكو';
                } elseif ($radiologyCategory === 'ultrasound') {
                    $radiologyDescription = 'سونار';
                } elseif ($radiologyCategory === 'mri') {
                    $radiologyDescription = 'رنين مغناطيسي';
                }
            }
            $description = $httpRequest->description ?? 'طلب '.($requestType === 'lab' ? 'تحاليل' : ($requestType === 'radiology' ? $radiologyDescription : 'خدمة'));

            // تحديد حالة الزيارة بناءً على ما إذا تم تحديد الخدمات أم لا
            $hasServices = ($requestType === 'lab' && $httpRequest->lab_test_ids) ||
                           ($requestType === 'radiology' && $httpRequest->radiology_type_ids) ||
                           ($requestType === 'radiology' && $radiologyCategory === 'echo' && $httpRequest->echo_type_id) ||
                           ($requestType === 'radiology' && $radiologyCategory === 'ultrasound' && $httpRequest->ultrasound_type_id);

            $visitStatus = $hasServices ? 'pending_payment' : 'pending_service_selection';

            // فحص تكرار الحجز النشط للسونار في نفس اليوم
            if ($requestType === 'radiology' && ($radiologyCategory === 'ultrasound' || $httpRequest->radiology_category === 'ultrasound')) {
                if (! $httpRequest->boolean('confirm_duplicate_booking')) {
                    $existingActiveSonarReq = \App\Models\Request::where('type', 'radiology')
                        ->where('subtype', 'ultrasound')
                        ->whereDate('created_at', Carbon::today())
                        ->whereNotIn('status', ['completed', 'cancelled'])
                        ->whereHas('visit', function ($q) use ($patient) {
                            $q->where('patient_id', $patient->id);
                        })
                        ->first();

                    if (! $existingActiveSonarReq) {
                        $existingActiveSonarReq = Appointment::where('patient_id', $patient->id)
                            ->whereDate('appointment_date', Carbon::today())
                            ->whereNotIn('status', ['completed', 'cancelled'])
                            ->where(function ($q) {
                                $q->where('reason', 'LIKE', '%سونار%')
                                    ->orWhere('notes', 'LIKE', '%سونار%');
                            })
                            ->first();
                    }

                    if ($existingActiveSonarReq) {
                        return redirect()->back()
                            ->withInput()
                            ->with('duplicate_booking_warning', [
                                'type' => 'ultrasound',
                                'message' => 'المريض لديه حجز فحص سونار نشط اليوم لم يكتمل بعد. يرجى تأكيد الرغبة بإنشاء حجز فحص سونار إضافي جديد لنفس اليوم.',
                            ]);
                    }
                }
            }

            $visit = Visit::create([
                'patient_id' => $patient->id,
                'department_id' => $inquiryDept->id,
                'doctor_id' => $httpRequest->doctor_id,
                'visit_date' => Carbon::now(),
                'visit_time' => Carbon::now(),
                'visit_type' => $requestType,
                'chief_complaint' => $description,
                'status' => $visitStatus,
                'notes' => 'طلب من الاستعلامات - نوع: '.$requestType.($hasServices ? ' - تم تحديد الخدمات' : ' - بانتظار تحديد الخدمات'),
            ]);

            // إنشاء الطلب الطبي
            $details = [
                'created_by' => $user->id,
                'created_at_inquiry' => true,
                'auto_refer' => $httpRequest->auto_refer ?? false,
                'services_selected' => $hasServices,  // هل تم تحديد الخدمات؟
            ];

            // إضافة تفاصيل التحاليل أو الأشعة إذا كانت موجودة
            if ($requestType === 'lab' && $httpRequest->lab_test_ids) {
                $details['lab_test_ids'] = $httpRequest->lab_test_ids;
            }

            if ($requestType === 'radiology' && $httpRequest->radiology_type_ids) {
                $details['radiology_type_ids'] = $httpRequest->radiology_type_ids;

                // تحديد subtype تلقائياً بناءً على أنواع الأشعة المختارة
                $selectedTypes = \App\Models\RadiologyType::whereIn('id', $httpRequest->radiology_type_ids)->get();
                $subcategories = $selectedTypes->pluck('subcategory')->unique();

                if ($subcategories->count() === 1) {
                    $subcategory = $subcategories->first();
                    if ($subcategory === 'سونار') {
                        $radiologyCategory = 'ultrasound';
                    } elseif ($subcategory === 'الرنين') {
                        $radiologyCategory = 'mri';
                    } elseif ($subcategory === 'إيكو') {
                        $radiologyCategory = 'echo';
                    } else {
                        $radiologyCategory = 'general';
                    }
                }
            }

            // معلومات خاصة بالسونار
            if ($requestType === 'radiology' && $radiologyCategory === 'ultrasound') {
                $sonarDoc = null;
                if ($httpRequest->ultrasound_staff_id) {
                    $details['ultrasound_staff_id'] = $httpRequest->ultrasound_staff_id;
                    // تعيين الطبيب المسؤول إن وجد سجل طبيب مرتبط بالمستخدم المختار
                    $sonarDoc = \App\Models\Doctor::where('user_id', $httpRequest->ultrasound_staff_id)->first();
                    if (! $sonarDoc) {
                        $staffUser = \App\Models\User::find($httpRequest->ultrasound_staff_id);
                        if ($staffUser) {
                            $doctorData = [
                                'phone' => $staffUser->phone ?? '07700000000',
                                'department_id' => $inquiryDept->id,
                                'type' => 'consultant',
                                'specialization' => 'سونار',
                                'consultation_fee' => 0,
                                'is_active' => true,
                                'is_available_today' => true,
                            ];
                            if (\Illuminate\Support\Facades\Schema::hasColumn('doctors', 'qualification')) {
                                $doctorData['qualification'] = 'أخصائي سونار';
                            }
                            if (\Illuminate\Support\Facades\Schema::hasColumn('doctors', 'license_number')) {
                                $doctorData['license_number'] = 'SONAR-'.$staffUser->id;
                            }
                            $sonarDoc = \App\Models\Doctor::firstOrCreate(
                                ['user_id' => $staffUser->id],
                                $doctorData
                            );
                        }
                    }
                }
                // إذا لم يتم العثور على سجل طبيب، البحث عن طبيب استشاري سونار
                if (! $sonarDoc) {
                    $sonarDoc = \App\Models\Doctor::where('specialization', 'LIKE', '%سونار%')->where('is_active', true)->first();
                }
                if (! $sonarDoc) {
                    $sonarDoc = \App\Models\Doctor::where('type', 'consultant')->where('is_active', true)->first();
                }
                if (! $sonarDoc) {
                    $defaultUser = \App\Models\User::where('role', 'doctor')->first() ?? $user;
                    $defaultDocData = [
                        'phone' => $defaultUser->phone ?? '07700000000',
                        'department_id' => $inquiryDept->id,
                        'type' => 'consultant',
                        'specialization' => 'سونار',
                        'consultation_fee' => 0,
                        'is_active' => true,
                        'is_available_today' => true,
                    ];
                    if (\Illuminate\Support\Facades\Schema::hasColumn('doctors', 'qualification')) {
                        $defaultDocData['qualification'] = 'أخصائي سونار';
                    }
                    if (\Illuminate\Support\Facades\Schema::hasColumn('doctors', 'license_number')) {
                        $defaultDocData['license_number'] = 'DOC-DEF-'.$defaultUser->id;
                    }
                    $sonarDoc = \App\Models\Doctor::firstOrCreate(
                        ['user_id' => $defaultUser->id],
                        $defaultDocData
                    );
                }

                if ($sonarDoc) {
                    $visit->doctor_id = $sonarDoc->id;
                }

                $sonarTypeObj = null;
                if ($httpRequest->ultrasound_type_id) {
                    $details['ultrasound_type_id'] = $httpRequest->ultrasound_type_id;
                    $sonarTypeObj = \App\Models\RadiologyType::find($httpRequest->ultrasound_type_id);
                    // إضافة نوع السونار إلى radiology_type_ids ليتم تسعيره فوراً في الكاشير
                    if (! isset($details['radiology_type_ids'])) {
                        $details['radiology_type_ids'] = [];
                    }
                    if (! in_array($httpRequest->ultrasound_type_id, $details['radiology_type_ids'])) {
                        $details['radiology_type_ids'][] = $httpRequest->ultrasound_type_id;
                    }
                    $details['services_selected'] = true; // تم تحديد نوع الفحص بنجاح
                    $hasServices = true; // مؤهل للدفع الفوري
                    $visit->status = 'pending_payment'; // تحويل الزيارة مباشرة للكاشير للدفع قبل الدخول
                }

                // إنشاء موعد في طابور الأطباء الاستشاريين ليظهر في شاشة توفر الاستشاريين
                $sonarTypeName = $sonarTypeObj ? $sonarTypeObj->name : 'فحص سونار';

                $maxQueue = \App\Models\Appointment::where('doctor_id', $sonarDoc?->id)
                    ->whereDate('appointment_date', today())
                    ->max('queue_number') ?? 0;

                $sonarAppointment = \App\Models\Appointment::create([
                    'patient_id' => $patient->id,
                    'doctor_id' => $sonarDoc?->id,
                    'department_id' => $sonarDoc?->department_id ?? $inquiryDept->id,
                    'appointment_date' => Carbon::today(),
                    'queue_number' => $maxQueue + 1,
                    'reason' => 'حجز سونار - '.$sonarTypeName,
                    'notes' => 'حجز سونار من الاستعلامات'.($sonarTypeObj ? ' (كود: '.$sonarTypeObj->code.')' : '').($httpRequest->boolean('confirm_duplicate_booking') ? ' | حجز إضافي مؤكد من الاستعلامات' : ''),
                    'consultation_fee' => 0, // الرسوم مسجلة ومسعرة بالكامل على الطلب الطبي للفحص
                    'duration' => 20,
                    'status' => 'scheduled',
                    'payment_status' => 'pending',
                    'insurance_type' => 'none', // حجز عادي نقدي دائماً للسونار المباشر من الاستعلامات
                ]);

                $visit->appointment_id = $sonarAppointment->id;
                $visit->save();
            }

            // معلومات خاصة بالإيكو
            if ($requestType === 'radiology' && $radiologyCategory === 'echo') {
                if ($httpRequest->echo_type_id) {
                    $details['echo_type_id'] = $httpRequest->echo_type_id;
                    // إضافة نوع الإيكو إلى radiology_type_ids
                    if (! isset($details['radiology_type_ids'])) {
                        $details['radiology_type_ids'] = [];
                    }
                    if (! in_array($httpRequest->echo_type_id, $details['radiology_type_ids'])) {
                        $details['radiology_type_ids'][] = $httpRequest->echo_type_id;
                    }
                    $details['services_selected'] = true; // تم تحديد الخدمة
                    $hasServices = true; // تحديث المتغير
                    $visit->status = 'pending_payment'; // تحديث حالة الزيارة للدفع
                }
                if ($httpRequest->echo_staff_id) {
                    $details['echo_staff_id'] = $httpRequest->echo_staff_id;
                    // تعيين الطبيب المسؤول عن الإيكو إن وجد سجل طبيب مرتبط
                    $echoDoc = \App\Models\Doctor::where('user_id', $httpRequest->echo_staff_id)->first();
                    if ($echoDoc) {
                        $visit->doctor_id = $echoDoc->id;
                    }
                }
                // حفظ التغييرات على الزيارة
                $visit->save();
            }

            // تحديد الحالة: إذا تم تحديد الخدمات -> pending للدفع، وإلا -> pending_service_selection
            $requestStatus = $hasServices ? 'pending' : 'pending_service_selection';

            // الطلبات الطبية المباشرة من الاستعلامات (المختبر والأشعة والسونار والرنين والمفراس والإيكو) غير مشمولة بالضمان وتحاسب كاش نقدي 100%
            $requestInsuranceType = 'none';

            $medicalRequest = Request::create([
                'visit_id' => $visit->id,
                'type' => $requestType,
                'subtype' => $requestType === 'radiology' ? $radiologyCategory : null,
                'description' => $description,
                'status' => $requestStatus,
                'payment_status' => $hasServices ? 'pending' : 'not_applicable',
                'details' => json_encode($details),
                'insurance_type' => $requestInsuranceType,
            ]);

            // رسالة نجاح مفصلة
            $radiologyLabel = 'أشعة';
            if ($requestType === 'radiology') {
                if ($radiologyCategory === 'echo') {
                    $radiologyLabel = 'إيكو';
                } elseif ($radiologyCategory === 'ultrasound') {
                    $radiologyLabel = 'سونار';
                } elseif ($radiologyCategory === 'mri') {
                    $radiologyLabel = 'رنين مغناطيسي';
                }
            }
            $typeArabic = [
                'lab' => 'تحاليل طبية',
                'radiology' => $radiologyLabel,
                'pharmacy' => 'صيدلية',
            ];

            $message = '✅ تم إنشاء طلب '.($typeArabic[$requestType] ?? $requestType).' بنجاح!<br>';
            $message .= '📋 رقم الطلب: <strong>#'.$medicalRequest->id.'</strong><br>';
            $message .= '👤 المريض: <strong>'.(optional($patient->user)->name ?? 'غير معروف').'</strong><br>';

            if ($requestType === 'lab' && isset($details['lab_test_ids'])) {
                $labCount = count($details['lab_test_ids']);
                $message .= "🧪 عدد التحاليل: <strong>{$labCount}</strong><br>";
            }

            if ($requestType === 'radiology' && isset($details['radiology_type_ids'])) {
                $radiologyCount = count($details['radiology_type_ids']);
                $message .= "📷 عدد الأشعة: <strong>{$radiologyCount}</strong><br>";
            }

            $message .= '<br>💰 <strong>يرجى توجيه المريض للكاشير لدفع الأجور</strong>';

            $messages[] = $message;
        }

        // تحديث حالة الإحالة إلى مكتملة إن وجدت
        $refId = $httpRequest->input('referral_request_id', $httpRequest->input('from_referral_id'));
        if ($refId) {
            $ref = \App\Models\Request::find($refId);
            if ($ref) {
                $ref->update([
                    'status' => 'completed',
                    'notes' => 'تم قبول إحالة الضمان وتأكيد حجز الطوارئ بنجاح',
                ]);
            }
        }

        // إذا كان الحجز لسونار أو المستخدم موظف استعلامات استشارية، تحويله إلى شاشة توفر الاستشاريين
        $hasUltrasound = in_array('radiology', $requestTypes) && (($httpRequest->radiology_category ?? '') === 'ultrasound');
        if ($hasUltrasound || $user->hasRole('consultation_receptionist')) {
            return redirect()->route('consultant-availability.index')
                ->with('success', 'تم حجز السونار بنجاح وإدراجه في طابور اليوم! يرجى توجيه المريض للكاشير لدفع الأجور.');
        }

        // تجميع الرسائل النهائية
        $finalMessage = ! empty($messages) ? implode('<br>', $messages) : 'تم إنشاء وحجز الطلب بنجاح! يرجى توجيه المريض للكاشير لدفع الأجور.';

        // إرجاع إلى صفحة الاستعلامات مع الرسالة
        return redirect()->route('inquiry.index')
            ->with('success', $finalMessage);
    }

    /**
     * البحث عن مريض (إعادة توجيه فورية إلى شاشة الحجز المباشر)
     */
    public function search()
    {
        return redirect()->route('inquiry.create');
    }

    /**
     * البحث عن المرضى (AJAX) - يدعم الاسم ورقم الهاتف ورقم الملف والرقم الوطني والبطاقة
     */
    public function searchPatients(HttpRequest $httpRequest)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $canBookAny = $isAdmin || (
            $user && (
                $user->can('create inquiries') ||
                $user->can('create emergencies') ||
                $user->can('create surgeries') ||
                $user->can('create bed reservations') ||
                $user->can('create incubator reservations') ||
                $user->can('admit icu patients') ||
                $user->can('view icu radar') ||
                $user->can('inquiry.create.checkup') ||
                $user->can('inquiry.create.radiology.general') ||
                $user->can('inquiry.create.radiology.ultrasound') ||
                $user->can('inquiry.create.radiology.mri') ||
                $user->can('inquiry.create.radiology.echo') ||
                $user->can('inquiry.create.lab') ||
                $user->can('inquiry.create.pharmacy') ||
                $user->can('inquiry.create.blood_bank')
            )
        );

        if (! $canBookAny) {
            abort(403, 'غير مصرح لك بالبحث لإنشاء طلبات استعلامات');
        }

        $query = trim($httpRequest->get('query', ''));

        if (empty($query)) {
            return response()->json([]);
        }

        $patients = Patient::with(['user', 'healthInsuranceCategory'])
            ->where(function ($q) use ($query) {
                if (is_numeric($query)) {
                    $q->where('id', $query)
                        ->orWhere('national_id', 'LIKE', "%{$query}%")
                        ->orWhere('insurance_card_no', 'LIKE', "%{$query}%")
                        ->orWhere('insurance_booklet_number', 'LIKE', "%{$query}%");
                }
                $q->orWhereHas('user', function ($uq) use ($query) {
                    $uq->where('name', 'LIKE', "%{$query}%")
                        ->orWhere('phone', 'LIKE', "%{$query}%");
                });
            })
            ->limit(15)
            ->get();

        $data = $patients->map(function ($p) {
            $isInsured = $p->insurance_type && $p->insurance_type !== 'none';
            $missing = $isInsured ? $p->getMissingInsuranceFields() : [];

            return [
                'id' => $p->id,
                'name' => optional($p->user)->name ?? 'غير معروف',
                'phone' => optional($p->user)->phone ?? 'بدون هاتف',
                'gender' => optional($p->user)->gender ?? 'male',
                'address' => optional($p->user)->address ?? 'العنوان غير مدخل',
                'age' => $p->age,
                'national_id' => $p->national_id,
                'blood_type' => $p->blood_type,
                'insurance_type' => $p->insurance_type,
                'insurance_card_no' => $p->insurance_card_no ?: $p->insurance_booklet_number,
                'insurance_category_code' => optional($p->healthInsuranceCategory)->code,
                'is_insured' => $isInsured,
                'missing_insurance_fields' => $missing,
                'is_insurance_locked' => count($missing) > 0,
                'history_url' => route('inquiry.patients.history', $p->id),
                'edit_url' => route('patients.edit', $p->id),
                'dossier_url' => route('inquiry.patients.dossier.print', $p->id),
            ];
        });

        return response()->json($data);
    }

    /**
     * عرض تفاصيل الاستعلام
     */
    public function show($id)
    {
        $user = Auth::user();

        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view inquiries') && ! $user->can('manage inquiries')))) {
            abort(403, 'غير مصرح لك بالوصول إلى تفاصيل الاستعلام');
        }

        // البحث عن الزيارة في قسم الاستعلامات
        $inquiryDept = Department::where('name', 'LIKE', '%استعلامات%')
            ->orWhere('name', 'LIKE', '%استقبال%')
            ->first();

        if (! $inquiryDept) {
            abort(404, 'قسم الاستعلامات غير موجود');
        }

        $visit = Visit::where('id', $id)
            ->where('department_id', $inquiryDept->id)
            ->with(['patient.user', 'doctor.user', 'department', 'requests'])
            ->first();

        if (! $visit) {
            abort(404, 'الاستعلام غير موجود');
        }

        return view('inquiry.show', compact('visit'));
    }

    /**
     * عرض نموذج تعديل الاستعلام
     */
    public function edit($id)
    {
        $user = Auth::user();

        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('manage inquiries'))) {
            abort(403, 'غير مصرح لك بتعديل بيانات الاستعلام');
        }

        // البحث عن الزيارة في قسم الاستعلامات
        $inquiryDept = Department::where('name', 'LIKE', '%استعلامات%')
            ->orWhere('name', 'LIKE', '%استقبال%')
            ->first();

        if (! $inquiryDept) {
            abort(404, 'قسم الاستعلامات غير موجود');
        }

        $visit = Visit::where('id', $id)
            ->where('department_id', $inquiryDept->id)
            ->with(['patient.user', 'doctor.user', 'department', 'requests'])
            ->first();

        if (! $visit) {
            abort(404, 'الاستعلام غير موجود');
        }

        // أنواع الطلبات مع الأقسام المناسبة
        $requestTypes = [
            'lab' => [
                'label' => 'تحاليل طبية',
                'icon' => 'flask',
                'color' => 'primary',
                'departments' => Department::where('name', 'LIKE', '%مختبر%')->where('is_active', true)->get(),
            ],
            'radiology' => [
                'label' => 'أشعة',
                'icon' => 'x-ray',
                'color' => 'info',
                'departments' => Department::where('name', 'LIKE', '%أشعة%')->orWhere('name', 'LIKE', '%راديولوجي%')->where('is_active', true)->get(),
            ],
            'pharmacy' => [
                'label' => 'صيدلية',
                'icon' => 'pills',
                'color' => 'success',
                'departments' => Department::where('name', 'LIKE', '%صيدلية%')->where('is_active', true)->get(),
            ],
            'checkup' => [
                'label' => 'كشف طبي',
                'icon' => 'stethoscope',
                'color' => 'warning',
                'departments' => Department::whereNotIn('name', ['مختبر', 'أشعة', 'صيدلية'])->where('is_active', true)->get(),
            ],
        ];

        $doctors = Doctor::with(['user', 'department'])
            ->whereHas('user', function ($query) {
                $query->where('is_active', true);
            })
            ->where('is_active', true)
            ->get();

        return view('inquiry.edit', compact('visit', 'requestTypes', 'doctors'));
    }

    /**
     * تحديث الاستعلام
     */
    public function update(HttpRequest $httpRequest, $id)
    {
        $user = Auth::user();

        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('manage inquiries'))) {
            abort(403, 'غير مصرح لك بتحديث بيانات الاستعلام');
        }

        $httpRequest->validate([
            'chief_complaint' => 'required|string|max:1000',
            'notes' => 'nullable|string|max:1000',
            'status' => 'required|in:pending,in_progress,completed,cancelled',
            'doctor_id' => 'nullable|exists:doctors,id',
        ]);

        // البحث عن الزيارة في قسم الاستعلامات
        $inquiryDept = Department::where('name', 'LIKE', '%استعلامات%')
            ->orWhere('name', 'LIKE', '%استقبال%')
            ->first();

        if (! $inquiryDept) {
            abort(404, 'قسم الاستعلامات غير موجود');
        }

        $visit = Visit::where('id', $id)
            ->where('department_id', $inquiryDept->id)
            ->first();

        if (! $visit) {
            abort(404, 'الاستعلام غير موجود');
        }

        // تحديث الزيارة
        $visit->update([
            'chief_complaint' => $httpRequest->chief_complaint,
            'notes' => $httpRequest->notes,
            'status' => $httpRequest->status,
            'doctor_id' => $httpRequest->doctor_id,
        ]);

        return redirect()->route('inquiry.show', $visit->id)
            ->with('success', 'تم تحديث الاستعلام بنجاح!');
    }

    /**
     * حذف الاستعلام
     */
    public function destroy($id)
    {
        $user = Auth::user();

        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('manage inquiries'))) {
            abort(403, 'غير مصرح لك بحذف الاستعلام');
        }

        // البحث عن الزيارة في قسم الاستعلامات
        $inquiryDept = Department::where('name', 'LIKE', '%استعلامات%')
            ->orWhere('name', 'LIKE', '%استقبال%')
            ->first();

        if (! $inquiryDept) {
            abort(404, 'قسم الاستعلامات غير موجود');
        }

        $visit = Visit::where('id', $id)
            ->where('department_id', $inquiryDept->id)
            ->first();

        if (! $visit) {
            abort(404, 'الاستعلام غير موجود');
        }

        // حذف الطلبات المرتبطة أولاً
        if ($visit->requests) {
            $visit->requests()->delete();
        }

        // حذف الزيارة
        $visit->delete();

        return redirect()->route('inquiry.index')
            ->with('success', 'تم حذف الاستعلام بنجاح!');
    }

    /**
     * عرض المرضى المقيمين في المستشفى والغرف المحجوزة
     */
    public function occupancy(HttpRequest $request)
    {
        $user = Auth::user();

        // التحقق من الصلاحيات
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view occupancy'))) {
            abort(403, 'غير مصرح لك بعرض المرضى المقيمين');
        }

        $search = $request->query('search');
        $roomType = $request->query('room_type');
        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');

        // جلب حجوزات الرقود المباشر المستقلة فقط (غير المرتبطة بعملية لمنع التكرار)
        $bedQuery = \App\Models\BedReservation::with(['patient.user', 'room', 'doctor.user', 'department'])
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereNotNull('room_id')
            ->whereNull('surgery_id');

        // جلب العمليات الجراحية التي تشغل الغرف فعلياً (غير مخرجة طبياً أو نهائياً)
        $surgeryQuery = \App\Models\Surgery::with(['patient.user', 'room', 'doctor.user', 'department'])
            ->whereNotNull('room_id')
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
            ->whereNull('discharged_at')
            ->whereNull('medical_discharged_at');

        // جلب العمليات التي في وضع انتظار الغرفة (لم تُخصص لها غرفة بعد)
        $waitingRoomQuery = \App\Models\Surgery::with(['patient.user', 'doctor.user', 'department'])
            ->whereNull('room_id')
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
            ->whereNull('discharged_at')
            ->whereNull('medical_discharged_at');

        // تطبيق الفلاتر المشتركة
        if ($search) {
            $bedQuery->where(function ($q) use ($search) {
                $q->whereHas('patient.user', function ($pq) use ($search) {
                    $pq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%");
                })->orWhereHas('doctor.user', function ($dq) use ($search) {
                    $dq->where('name', 'like', "%{$search}%");
                })->orWhereHas('room', function ($rq) use ($search) {
                    $rq->where('room_number', 'like', "%{$search}%");
                })->orWhere('notes', 'like', "%{$search}%");
            });

            $surgeryQuery->where(function ($q) use ($search) {
                $q->whereHas('patient.user', function ($pq) use ($search) {
                    $pq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%");
                })->orWhereHas('doctor.user', function ($dq) use ($search) {
                    $dq->where('name', 'like', "%{$search}%");
                })->orWhereHas('room', function ($rq) use ($search) {
                    $rq->where('room_number', 'like', "%{$search}%");
                })->orWhere('surgery_type', 'like', "%{$search}%");
            });

            $waitingRoomQuery->where(function ($q) use ($search) {
                $q->whereHas('patient.user', function ($pq) use ($search) {
                    $pq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%");
                })->orWhereHas('doctor.user', function ($dq) use ($search) {
                    $dq->where('name', 'like', "%{$search}%");
                })->orWhere('surgery_type', 'like', "%{$search}%");
            });
        }

        if ($roomType) {
            $bedQuery->whereHas('room', function ($rq) use ($roomType) {
                $rq->where('room_type', $roomType);
            });
            $surgeryQuery->whereHas('room', function ($rq) use ($roomType) {
                $rq->where('room_type', $roomType);
            });
        }

        if ($fromDate) {
            $bedQuery->whereDate('scheduled_date', '>=', $fromDate);
            $surgeryQuery->whereDate('scheduled_date', '>=', $fromDate);
            $waitingRoomQuery->whereDate('scheduled_date', '>=', $fromDate);
        }

        if ($toDate) {
            $bedQuery->whereDate('scheduled_date', '<=', $toDate);
            $surgeryQuery->whereDate('scheduled_date', '<=', $toDate);
            $waitingRoomQuery->whereDate('scheduled_date', '<=', $toDate);
        }

        $bedReservations = $bedQuery->orderBy('scheduled_date', 'desc')->orderBy('scheduled_time', 'desc')->get();
        $surgeries = $surgeryQuery->orderBy('scheduled_date', 'desc')->get();
        $waitingRoomSurgeries = $waitingRoomQuery->orderBy('scheduled_date')->orderBy('scheduled_time')->get();
        $availableRooms = \App\Models\Room::availableBeds()
            ->orderBy('room_type')
            ->orderBy('room_number')
            ->get();

        // تجميع البيانات حسب الغرفة
        $roomsData = [];
        $allOccupancies = [];

        // إضافة حجوزات الرقود المباشر
        foreach ($bedReservations as $reservation) {
            $roomId = $reservation->room_id;
            if (! isset($roomsData[$roomId])) {
                $roomsData[$roomId] = [
                    'room' => $reservation->room,
                    'patients' => [],
                ];
            }
            $occupancyData = [
                'type' => 'رقود',
                'type_en' => 'bed_reservation',
                'data' => $reservation,
                'badge_class' => 'bg-info',
                'icon' => 'fa-bed',
            ];
            $roomsData[$roomId]['patients'][] = $occupancyData;
            $allOccupancies[] = $occupancyData;
        }

        // إضافة العمليات الجراحية
        foreach ($surgeries as $surgery) {
            $roomId = $surgery->room_id;
            if (! isset($roomsData[$roomId])) {
                $roomsData[$roomId] = [
                    'room' => $surgery->room,
                    'patients' => [],
                ];
            }
            $occupancyData = [
                'type' => 'عملية جراحية',
                'type_en' => 'surgery',
                'data' => $surgery,
                'badge_class' => 'bg-danger',
                'icon' => 'fa-procedures',
            ];
            $roomsData[$roomId]['patients'][] = $occupancyData;
            $allOccupancies[] = $occupancyData;
        }

        $roomCalendar = $this->buildRoomCalendarSummary();
        $occupiedSurgeriesForSwap = $surgeries;

        return view('inquiry.occupancy', compact('roomsData', 'allOccupancies', 'waitingRoomSurgeries', 'availableRooms', 'search', 'roomType', 'fromDate', 'toDate', 'roomCalendar', 'occupiedSurgeriesForSwap'));
    }

    /**
     * بناء خريطة/كالندر حالة الغرف الفعلي للاستعلامات (شاغر / مشغول / مخرج طبياً / انتظار)
     */
    private function buildRoomCalendarSummary(): array
    {
        $floorRank = static function (?string $floor): array {
            $raw = trim((string) $floor);
            if ($raw === '') {
                return [9999, ''];
            }
            $normalized = str_replace(['أ', 'إ', 'آ'], 'ا', mb_strtolower($raw));
            $ordinals = [
                'سرداب' => -1, 'القبو' => -1, 'قبو' => -1,
                'ارضي' => 0, 'الارضي' => 0, 'ground' => 0,
                'اول' => 1, 'الاول' => 1, 'first' => 1,
                'ثاني' => 2, 'الثاني' => 2, 'second' => 2,
                'ثالث' => 3, 'الثالث' => 3, 'third' => 3,
                'رابع' => 4, 'الرابع' => 4, 'fourth' => 4,
                'خامس' => 5, 'الخامس' => 5, 'fifth' => 5,
                'سادس' => 6, 'السادس' => 6, 'sixth' => 6,
                'سابع' => 7, 'السابع' => 7, 'seventh' => 7,
                'ثامن' => 8, 'الثامن' => 8, 'eighth' => 8,
                'تاسع' => 9, 'التاسع' => 9, 'ninth' => 9,
                'عاشر' => 10, 'العاشر' => 10, 'tenth' => 10,
            ];
            foreach ($ordinals as $word => $rank) {
                if (str_contains($normalized, $word)) {
                    return [$rank, $raw];
                }
            }
            if (preg_match('/-?\d+/', $normalized, $m)) {
                return [(int) $m[0], $raw];
            }

            return [999, $raw];
        };

        $rooms = \App\Models\Room::where('is_active', true)
            ->get()
            ->sort(function ($a, $b) use ($floorRank) {
                $ra = $floorRank($a->floor);
                $rb = $floorRank($b->floor);
                if ($ra[0] !== $rb[0]) {
                    return $ra[0] <=> $rb[0];
                }
                if ($ra[1] !== $rb[1]) {
                    return strcmp($ra[1], $rb[1]);
                }

                return strnatcasecmp((string) $a->room_number, (string) $b->room_number);
            })
            ->values();

        $activeSurgeries = \App\Models\Surgery::with(['patient.user', 'doctor.user'])
            ->whereNotNull('room_id')
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
            ->whereNull('discharged_at')
            ->whereNull('medical_discharged_at')
            ->get()
            ->groupBy('room_id');

        $medicallyClearedSurgeries = \App\Models\Surgery::with(['patient.user', 'doctor.user'])
            ->whereNotNull('room_id')
            ->whereNotNull('medical_discharged_at')
            ->whereNull('discharged_at')
            ->where('status', '!=', 'cancelled')
            ->get()
            ->groupBy('room_id');

        $standaloneBeds = \App\Models\BedReservation::with(['patient.user', 'doctor.user'])
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereNotNull('room_id')
            ->whereNull('surgery_id')
            ->get()
            ->groupBy('room_id');

        $waitingSurgeries = \App\Models\Surgery::with(['patient.user', 'doctor.user', 'department'])
            ->whereNull('room_id')
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
            ->whereNull('discharged_at')
            ->whereNull('medical_discharged_at')
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->get();

        $cards = $rooms->map(function ($room) use ($activeSurgeries, $medicallyClearedSurgeries, $standaloneBeds) {
            $roomSurgeries = $activeSurgeries->get($room->id, collect());
            $roomBeds = $standaloneBeds->get($room->id, collect());
            $clearedSurgeries = $medicallyClearedSurgeries->get($room->id, collect());

            $occupantSurgery = $roomSurgeries->first();
            $occupantBed = $roomBeds->first();
            $clearedSurgery = $clearedSurgeries->first();

            if ($occupantSurgery || $occupantBed) {
                $state = 'occupied';
                $patientName = $occupantSurgery
                    ? ($occupantSurgery->patient?->user?->name ?? 'مريض')
                    : ($occupantBed->patient?->user?->name ?? 'مريض');
                $subtitle = $occupantSurgery
                    ? ($occupantSurgery->is_inpatient ? 'رقود سريري' : $occupantSurgery->surgery_type)
                    : 'رقود مباشر';
                $doctorName = $occupantSurgery
                    ? ($occupantSurgery->doctor?->user?->name ?? $occupantSurgery->surgeon_name ?? null)
                    : ($occupantBed->doctor?->user?->name ?? null);
            } elseif ($room->status === 'maintenance') {
                $state = 'maintenance';
                $patientName = null;
                $subtitle = 'صيانة / تنظيف';
                $doctorName = null;
            } elseif ($clearedSurgery) {
                $state = 'medically_cleared';
                $patientName = $clearedSurgery->patient?->user?->name ?? 'مريض';
                $subtitle = 'مخرج طبياً — بانتظار الكاشير';
                $doctorName = $clearedSurgery->doctor?->user?->name ?? null;
            } else {
                $state = 'available';
                $patientName = null;
                $subtitle = 'شاغرة وجاهزة';
                $doctorName = null;
            }

            return [
                'room' => $room,
                'state' => $state,
                'patient_name' => $patientName,
                'subtitle' => $subtitle,
                'doctor_name' => $doctorName,
                'surgery' => $occupantSurgery,
                'cleared_surgery' => $clearedSurgery,
            ];
        });

        return [
            'rooms_by_floor' => $cards->groupBy(fn ($c) => $c['room']->floor ?: 'أخرى'),
            'available_count' => $cards->where('state', 'available')->count(),
            'occupied_count' => $cards->where('state', 'occupied')->count(),
            'medically_cleared_count' => $cards->where('state', 'medically_cleared')->count(),
            'waiting_surgeries' => $waitingSurgeries,
            'waiting_count' => $waitingSurgeries->count(),
            'available_rooms' => $cards->where('state', 'available')->pluck('room')->values(),
        ];
    }

    /**
     * الحصول على الأقسام المناسبة لنوع الخدمة
     */
    private function getDepartmentsForServiceType($serviceTypeName)
    {
        switch ($serviceTypeName) {
            case 'lab':
                return Department::where('name', 'LIKE', '%مختبر%')->where('is_active', true)->orderBy('name')->get();
            case 'radiology':
                return Department::where('name', 'LIKE', '%أشعة%')->orWhere('name', 'LIKE', '%راديولوجي%')->where('is_active', true)->orderBy('name')->get();
            case 'pharmacy':
                return Department::where('name', 'LIKE', '%صيدلية%')->where('is_active', true)->orderBy('name')->get();
            case 'checkup':
                return Department::whereNotIn('name', ['مختبر', 'أشعة', 'صيدلية'])->where('is_active', true)->orderBy('name')->get();
            case 'blood_bank':
                return Department::where('name', 'LIKE', '%مصرف دم%')
                    ->orWhere('name', 'LIKE', '%دم%')
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get();
            default:
                return collect(); // مجموعة فارغة إذا لم يكن نوع معروف
        }
    }

    /**
     * عرض السجل الطبي الشامل والأرشيف للمريض
     */
    public function patientHistory(HttpRequest $request, ?Patient $patient = null)
    {
        $user = Auth::user();
        if (! $user || (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']) && ! $user->can('view patient history'))) {
            abort(403, 'غير مصرح لك بالوصول إلى سجل وأرشيف المرضى الشامل');
        }

        $search = $request->input('search');
        $searchPatients = collect();

        if ($search) {
            $searchPatients = Patient::with('user')
                ->where('national_id', 'LIKE', "%{$search}%")
                ->orWhereHas('user', function ($q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                        ->orWhere('phone', 'LIKE', "%{$search}%")
                        ->orWhere('email', 'LIKE', "%{$search}%");
                })
                ->take(15)
                ->get();

            // إذا لم يتم تحديد مريض ووجدنا مريضاً مطابقاً تماماً
            if (! $patient && $searchPatients->count() === 1 && ! $request->has('list')) {
                $patient = $searchPatients->first();
            }
        }

        if ($patient && $patient->exists) {
            // مزامنة تلقائية لأي أوراق تحويل عمليات سابقة لم يتم إدراجها في جدول المستندات
            foreach ($patient->surgeries as $surgery) {
                if ($surgery->referral_letter_path && ! PatientDocument::where('file_path', $surgery->referral_letter_path)->exists()) {
                    PatientDocument::create([
                        'patient_id' => $patient->id,
                        'title' => 'ورقة تحويل / مستند عملية: '.($surgery->surgery_type ?? 'عملية جراحية'),
                        'category' => 'surgery_consent',
                        'file_path' => $surgery->referral_letter_path,
                        'file_type' => 'image/jpeg',
                        'notes' => 'مرفق من حجز العملية #'.$surgery->id,
                        'uploaded_by' => $surgery->created_by ?? null,
                    ]);
                }
            }

            $patient->load([
                'user',
                'visits' => function ($q) {
                    $q->with(['department', 'doctor.user'])->latest();
                },
                'emergencies' => function ($q) {
                    $q->with([
                        'doctor.user',
                        'nurse.user',
                        'labRequests.labTests',
                        'radiologyRequests.radiologyTypes',
                    ])->latest();
                },
                'surgeries' => function ($q) {
                    $q->with([
                        'doctor.user',
                        'room',
                        'anesthesiologist.user',
                        'labTests.labTest',
                        'radiologyTests.radiologyType',
                        'documents',
                    ])->latest();
                },
                'requests' => function ($q) {
                    $q->with(['visit.doctor.user', 'visit.department'])->latest();
                },
                'radiologyRequests' => function ($q) {
                    $q->with(['radiologyType', 'doctor.user', 'performer', 'result'])->latest();
                },
                'documents' => function ($q) {
                    $q->with('uploader')->latest();
                },
                'surgeryDocuments' => function ($q) {
                    $q->with(['surgery', 'documentType'])->latest();
                },
            ]);
        }

        $categories = PatientDocument::categories();

        return view('inquiry.patient_history', compact('patient', 'search', 'searchPatients', 'categories'));
    }

    /**
     * رفع أو أرشفة مستند للمريض (ملف عادي أو سحب ماسح ضوئي)
     */
    public function uploadPatientDocument(HttpRequest $request, Patient $patient)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:50',
            'notes' => 'nullable|string|max:1000',
            'document_file' => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,pdf,doc,docx|max:20480',
            'scanned_image_base64' => 'nullable|string',
        ]);

        $filePath = null;
        $fileName = null;
        $fileType = null;
        $fileSize = null;

        // الحالة 1: تم رفع ملف عادي من النموذج
        if ($request->hasFile('document_file')) {
            $file = $request->file('document_file');
            $fileName = $file->getClientOriginalName();
            $fileType = $file->getClientMimeType();
            $fileSize = $file->getSize();
            $storedName = time().'_'.uniqid().'.'.$file->getClientOriginalExtension();
            $filePath = $file->storeAs('patient_documents/'.$patient->id, $storedName, 'public');
        }
        // الحالة 2: تم إرسال صورة مسحوبة مباشرة من الماسح الضوئي عبر Base64
        elseif ($request->filled('scanned_image_base64')) {
            $base64Data = $request->input('scanned_image_base64');
            // تنظيف رأس Base64 إن وجد
            if (preg_match('/^data:image\/(\w+);base64,/', $base64Data, $type)) {
                $base64Data = substr($base64Data, strpos($base64Data, ',') + 1);
                $ext = strtolower($type[1]);
            } else {
                $ext = 'jpg';
            }
            $base64Data = base64_decode($base64Data);

            if ($base64Data !== false) {
                $storedName = 'scan_'.time().'_'.uniqid().'.'.$ext;
                $relativePath = 'patient_documents/'.$patient->id.'/'.$storedName;
                Storage::disk('public')->put($relativePath, $base64Data);

                $filePath = $relativePath;
                $fileName = 'سحب_سكنر_'.date('Y-m-d_H-i').'.'.$ext;
                $fileType = 'image/'.$ext;
                $fileSize = strlen($base64Data);
            }
        }

        if (! $filePath) {
            return back()->with('error', 'يرجى اختيار ملف لرفعه أو سحب مستند من الماسح الضوئي.');
        }

        PatientDocument::create([
            'patient_id' => $patient->id,
            'title' => $request->input('title'),
            'category' => $request->input('category'),
            'file_path' => $filePath,
            'file_name' => $fileName,
            'file_type' => $fileType,
            'file_size' => $fileSize,
            'notes' => $request->input('notes'),
            'uploaded_by' => Auth::id(),
        ]);

        return redirect()->route('inquiry.patients.history', $patient->id)
            ->with('success', 'تم حفظ المستند في أرشيف المريض بنجاح.');
    }

    /**
     * حذف مستند من أرشيف المريض
     */
    public function deletePatientDocument(PatientDocument $document)
    {
        $patientId = $document->patient_id;

        if ($document->file_path && Storage::disk('public')->exists($document->file_path)) {
            Storage::disk('public')->delete($document->file_path);
        }

        $document->delete();

        return redirect()->route('inquiry.patients.history', $patientId)
            ->with('success', 'تم حذف المستند من الأرشيف بنجاح.');
    }

    /**
     * طباعة الإضبارة والملف الطبي الشامل للمريض
     */
    public function printPatientDossier(Patient $patient)
    {
        $patient->load([
            'user',
            'visits.department',
            'visits.doctor.user',
            'emergencies.doctor.user',
            'emergencies.nurse.user',
            'surgeries.doctor.user',
            'surgeries.room',
            'surgeries.anesthesiologist.user',
            'requests.visit.doctor.user',
            'radiologyRequests.radiologyType',
            'radiologyRequests.doctor.user',
            'radiologyRequests.performer',
            'radiologyRequests.result',
            'documents.uploader',
        ]);

        return view('inquiry.patient_dossier_print', compact('patient'));
    }

    /**
     * عرض / تحميل ملف المستند بأمان عبر Laravel بدلاً من التوجيه المباشر
     */
    public function serveDocumentFile(PatientDocument $document)
    {
        $user = Auth::user();
        if (! $user || (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']) && ! $user->can('view patient history'))) {
            abort(403, 'غير مصرح لك بالوصول إلى هذا المستند');
        }

        if (! $document->file_path) {
            abort(404, 'مسار الملف غير مسجل');
        }

        $cleanPath = ltrim($document->file_path, '/');
        if (str_starts_with($cleanPath, 'public/')) {
            $cleanPath = substr($cleanPath, 7);
        }
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, 8);
        }

        $fullPath = storage_path('app/public/'.$cleanPath);

        if (! file_exists($fullPath)) {
            $fullPath = storage_path('app/'.$cleanPath);
        }

        if (! file_exists($fullPath)) {
            $fullPath = public_path('storage/'.$cleanPath);
        }

        if (! file_exists($fullPath)) {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="350" viewBox="0 0 600 350">
                <rect width="100%" height="100%" fill="#f8fafc" rx="15"/>
                <rect x="1" y="1" width="598" height="348" fill="none" stroke="#e2e8f0" stroke-width="2" rx="15"/>
                <circle cx="300" cy="130" r="35" fill="#fee2e2"/>
                <path d="M300 110 v25 M300 148 v4" stroke="#ef4444" stroke-width="4" stroke-linecap="round"/>
                <text x="300" y="200" font-family="Arial, sans-serif" font-size="20" font-weight="bold" fill="#1e293b" text-anchor="middle">الملف الأصلي غير موجود على التخزين</text>
                <text x="300" y="235" font-family="Arial, sans-serif" font-size="14" fill="#64748b" text-anchor="middle">الملف غير موجود في قرص السيرفر (قد يكون بيانات تجريبية أو تم حذفه)</text>
                <text x="300" y="265" font-family="Arial, sans-serif" font-size="13" fill="#3b82f6" text-anchor="middle">يرجى إعـادة رفع المستنـد أو سحبه بالماسح الضوئي (Scanner)</text>
            </svg>';

            return response($svg, 200, [
                'Content-Type' => 'image/svg+xml',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
            ]);
        }

        $mimeType = $document->file_type;
        if (! $mimeType || $mimeType === 'binary/octet-stream') {
            $mimeType = mime_content_type($fullPath) ?: 'application/octet-stream';
        }

        return response()->file($fullPath, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.($document->file_name ?? basename($fullPath)).'"',
        ]);
    }

    /**
     * التحقق اللحظي من وجود حجز نشط (غير مكتمل) للمريض اليوم (كشفية أو سونار)
     */
    public function checkActiveBooking(HttpRequest $request)
    {
        $patientId = $request->input('patient_id');
        $type = $request->input('type'); // 'checkup', 'radiology', etc.
        $doctorId = $request->input('doctor_id');
        $radiologyCategory = $request->input('radiology_category');

        if (! $patientId) {
            return response()->json(['has_active' => false]);
        }

        // 1. فحص كشفية الطبيب الاستشاري (Checkup)
        if ($type === 'checkup' || $doctorId) {
            if (! $doctorId) {
                return response()->json(['has_active' => false]);
            }

            $activeAppt = Appointment::where('patient_id', $patientId)
                ->where('doctor_id', $doctorId)
                ->whereDate('appointment_date', Carbon::today())
                ->whereNotIn('status', ['cancelled', 'no_show'])
                ->with(['doctor.user', 'department'])
                ->latest()
                ->first();

            $sameDayVisit = Visit::where('patient_id', $patientId)
                ->where('doctor_id', $doctorId)
                ->whereDate('visit_date', Carbon::today())
                ->where('status', '!=', 'cancelled')
                ->latest()
                ->first();

            if ($activeAppt || $sameDayVisit) {
                $statusMap = [
                    'scheduled' => 'مجدول (بانتظار الدخول)',
                    'confirmed' => 'مؤكد في الطابور',
                    'waiting' => 'في غرفة الانتظار',
                    'in_consultation' => 'جاري الكشف حالياً في العيادة',
                    'in_progress' => 'جاري الكشف حالياً في العيادة',
                    'completed' => 'تم الكشف ومكتمل',
                ];
                $payMap = [
                    'paid' => 'مسدد نقداً (كاش)',
                    'pending' => 'بانتظار التسديد في الكاشير',
                    'refunded' => 'مسترجع',
                    'not_applicable' => 'غير مطلوب',
                ];

                $docName = $activeAppt?->doctor?->user?->name ?? $sameDayVisit?->doctor?->user?->name ?? 'الطبيب';
                $curStatus = $activeAppt?->status ?? $sameDayVisit?->status ?? 'in_progress';
                $curPayment = $activeAppt?->payment_status ?? 'paid';
                $queueNo = $activeAppt?->queue_number ?? '-';

                $statusLabel = $statusMap[$curStatus] ?? $curStatus;
                $payLabel = $payMap[$curPayment] ?? $curPayment;

                return response()->json([
                    'has_active' => true,
                    'is_blocked' => true,
                    'type' => 'checkup',
                    'doctor_name' => $docName,
                    'queue_number' => $queueNo,
                    'status' => $curStatus,
                    'status_label' => $statusLabel,
                    'payment_status' => $curPayment,
                    'payment_label' => $payLabel,
                    'message' => "المريض لديه كشفية مسجلة اليوم بالفعل لدى د. {$docName} برقم تسلسل #{$queueNo} (الحالة: {$statusLabel} - الدفع: {$payLabel}).",
                ]);
            }
        }

        // 2. فحص السونار المباشر (Ultrasound)
        if ($type === 'radiology' && $radiologyCategory === 'ultrasound') {
            $activeSonarReq = \App\Models\Request::where('type', 'radiology')
                ->where('subtype', 'ultrasound')
                ->whereDate('created_at', Carbon::today())
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->whereHas('visit', function ($q) use ($patientId) {
                    $q->where('patient_id', $patientId);
                })
                ->with(['visit.doctor.user', 'visit.appointment'])
                ->latest()
                ->first();

            $activeSonarAppt = null;
            if ($activeSonarReq && $activeSonarReq->visit?->appointment) {
                $activeSonarAppt = $activeSonarReq->visit->appointment;
            } else {
                $activeSonarAppt = Appointment::where('patient_id', $patientId)
                    ->whereDate('appointment_date', Carbon::today())
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->where(function ($q) {
                        $q->where('reason', 'LIKE', '%سونار%')
                            ->orWhere('notes', 'LIKE', '%سونار%');
                    })
                    ->with('doctor.user')
                    ->latest()
                    ->first();
            }

            if ($activeSonarReq || $activeSonarAppt) {
                $statusMap = [
                    'pending' => 'بانتظار الفحص / التسديد',
                    'pending_payment' => 'بانتظار دفع الأجور في الكاشير',
                    'scheduled' => 'مجدول في طابور السونار',
                    'confirmed' => 'مؤكد في الطابور',
                    'in_progress' => 'جاري الفحص الآن في غرفة السونار',
                ];
                $payMap = [
                    'paid' => 'تم الدفع في الكاشير',
                    'pending' => 'بانتظار الدفع في الكاشير',
                    'refunded' => 'مسترجع',
                ];

                $currentStatus = $activeSonarReq?->status ?? $activeSonarAppt?->status ?? 'pending';
                $currentPayment = $activeSonarReq?->payment_status ?? $activeSonarAppt?->payment_status ?? 'pending';
                $queueNo = $activeSonarAppt?->queue_number ?? '-';
                $docName = $activeSonarAppt?->doctor?->user?->name ?? 'طبيب السونار';

                $statusLabel = $statusMap[$currentStatus] ?? $currentStatus;
                $payLabel = $payMap[$currentPayment] ?? $currentPayment;

                return response()->json([
                    'has_active' => true,
                    'type' => 'ultrasound',
                    'doctor_name' => $docName,
                    'queue_number' => $queueNo,
                    'status' => $currentStatus,
                    'status_label' => $statusLabel,
                    'payment_status' => $currentPayment,
                    'payment_label' => $payLabel,
                    'message' => "المريض لديه حجز فحص سونار نشط اليوم لم يكتمل بعد (التسلسل: #{$queueNo} - الحالة: {$statusLabel} - الدفع: {$payLabel}).",
                ]);
            }
        }

        return response()->json(['has_active' => false]);
    }

    /**
     * إرسال تنبيه عاجل لموظفي شعبة الضمان والتسجيل لإكمال نواقص مريض الضمان
     */
    public function notifyInsuranceIncomplete(HttpRequest $request)
    {
        $request->validate([
            'patient_id' => 'required|exists:patients,id',
        ]);

        $patient = Patient::with('user')->findOrFail($request->patient_id);
        $missing = $patient->getMissingInsuranceFields();

        if (empty($missing)) {
            return response()->json([
                'success' => false,
                'message' => 'بيانات المريض مكتملة بالفعل ولا توجد نواقص مسجلة.',
            ]);
        }

        // المستلمون: موظفو الضمان وموظفو الاستقبال والتسجيل والمدراء
        $targetRoles = \Spatie\Permission\Models\Role::whereIn('name', ['thaman', 'receptionist'])->pluck('name')->toArray();
        $recipients = ! empty($targetRoles) ? User::role($targetRoles)->get() : collect();
        $adminRoles = \Spatie\Permission\Models\Role::whereIn('name', ['admin', 'admin-hsop'])->pluck('name')->toArray();
        $admins = ! empty($adminRoles) ? User::role($adminRoles)->get() : collect();
        $recipients = $recipients->concat($admins)->unique('id');

        $sender = Auth::user();
        $notification = new \App\Notifications\InsuranceIncompleteAlertNotification($patient, $missing, $sender);

        foreach ($recipients as $recipient) {
            try {
                $recipient->notify($notification);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('Failed sending insurance notification to user '.$recipient->id.': '.$e->getMessage());
            }
        }

        $missingText = implode('، ', $missing);
        $patientName = $patient->user?->name ?? 'المريض';

        return response()->json([
            'success' => true,
            'message' => "تم إرسال التنبيه العاجل بنجاح لشعبة الضمان والتسجيل للمريض ({$patientName}) والنواقص ({$missingText}). يرجى توجيه المريض لمكتبهم الآن.",
        ]);
    }
}
