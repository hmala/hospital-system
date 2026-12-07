<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Emergency;
use App\Models\EmergencyPatient;
use App\Models\EmergencyService;
use App\Models\EmergencyTreatment;
use App\Models\ICD10Code;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EmergencyController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['verifyReport']);
    }

    /**
     * عرض قائمة حالات الطوارئ
     */
    public function index()
    {
        $user = Auth::user();

        $isAdmin = $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super-admin']) || $user->can('manage emergencies');
        $doctor = $user->doctor ?? Doctor::where('user_id', $user->id)->first();
        $isDoctor = $user->hasRole('doctor') || ($doctor !== null);

        // التحقق من الصلاحيات: جدول الطوارئ مخصص حصراً للمدير ولأطباء الطوارئ
        if (! $isAdmin && ! $isDoctor) {
            abort(403, 'غير مصرح لك بالوصول إلى جدول حالات الطوارئ.');
        }

        $query = Emergency::with([
            'patient.user',
            'emergencyPatient',
            'doctor.user',
            'nurse',
            'icd10',
            'services',
            'labRequests.labTests',
            'radiologyRequests.radiologyTypes',
            'treatments',
            'latestSurgery.room',
            'latestBedReservation.room',
            'prescriptions' => function ($q) {
                $q->where('status', 'pending')->with('items');
            },
            'vitalSignReadings' => function ($query) {
                $query->latest()->with('recordedBy')->limit(5);
            },
        ]);

        // إذا كان المستخدم طبيباً وغير مدير: يرى مرضاه فقط
        if (! $isAdmin && $isDoctor && $doctor) {
            $query->where(function ($q) use ($doctor) {
                $q->where('doctor_id', $doctor->id)
                    ->orWhere('consultant_doctor_id', $doctor->id);
            });
        }

        $filter = request('filter', 'today');
        $date = request('date');

        if ($date) {
            $query->whereDate('admission_time', $date)
                ->where('status', '!=', 'cancelled');
        } else {
            if ($filter === 'today') {
                $query->whereDate('admission_time', today())
                    ->where('status', '!=', 'cancelled');
            } elseif ($filter === 'active') {
                $query->whereIn('status', ['waiting', 'in_progress']);
            } elseif ($filter === 'discharged') {
                $query->where('status', 'discharged');
            } elseif ($filter === 'transferred') {
                $query->where('status', 'transferred');
            }
            // if filter == 'all', no status/date restriction applied (تظهر جميع الحالات بما فيها الملغاة)
        }

        if ($search = request('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhereHas('patient.user', function ($q2) use ($search) {
                        $q2->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('emergencyPatient', function ($q2) use ($search) {
                        $q2->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $emergencies = $query
            ->orderByRaw("
                CASE priority
                    WHEN 'critical' THEN 1
                    WHEN 'urgent' THEN 2
                    WHEN 'semi_urgent' THEN 3
                    WHEN 'non_urgent' THEN 4
                    ELSE 5
                END
            ")
            ->orderBy('admission_time', 'desc')
            ->paginate(15)
            ->withQueryString();

        $statsQuery = Emergency::query();
        if (! $isAdmin && $isDoctor && $doctor) {
            $statsQuery->where(function ($q) use ($doctor) {
                $q->where('doctor_id', $doctor->id)
                    ->orWhere('consultant_doctor_id', $doctor->id);
            });
        }

        $stats = [
            'today' => (clone $statsQuery)->where('status', '!=', 'cancelled')->whereDate('admission_time', today())->count(),
            'active' => (clone $statsQuery)->whereIn('status', ['waiting', 'in_progress'])->count(),
            'discharged' => (clone $statsQuery)->where('status', 'discharged')->count(),
            'transferred' => (clone $statsQuery)->where('status', 'transferred')->count(),
            'total' => (clone $statsQuery)->count(),
            'nursing' => \App\Models\Request::where('type', 'nursing')
                ->where('payment_status', 'paid')
                ->whereIn('status', ['pending', 'in_progress'])
                ->count(),
        ];

        $emergencyServices = EmergencyService::where('is_active', true)
            ->orderBy('name')
            ->get();

        $labTests = \App\Models\LabTest::where('is_active', true)
            ->orderBy('name')
            ->get();

        $radiologyTypes = \App\Models\RadiologyType::where('is_active', true)
            ->orderBy('name')
            ->get();

        $icd10Codes = ICD10Code::orderBy('code')->get();

        // جلب طلبات الخدمات التمريضية من جدول requests عند اختيار تبويب الطلبات التمريضية
        if ($filter === 'nursing') {
            $nursingQuery = \App\Models\Request::where('type', 'nursing')
                ->where('payment_status', 'paid')
                ->with(['visit.patient.user', 'visit.doctor.user']);

            if ($date) {
                $nursingQuery->whereDate('created_at', $date);
            } else {
                $nursingQuery->whereIn('status', ['pending', 'in_progress', 'completed']);
            }

            $nursingRequests = $nursingQuery
                ->orderByRaw("CASE status WHEN 'pending' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'completed' THEN 3 ELSE 4 END")
                ->orderBy('created_at', 'desc')
                ->get();
        } else {
            $nursingRequests = collect();
        }

        // جلب إحالات الطوارئ والتمريض الواردة من العيادات الاستشارية (المرضى العامين / كاش)
        $pendingClinicReferrals = \App\Models\Request::where('type', 'nursing')
            ->where('status', 'pending')
            ->where('insurance_type', 'none')
            ->whereDate('created_at', today())
            ->with(['visit.patient.user', 'visit.doctor.user', 'visit.department'])
            ->latest()
            ->get();

        $availableMedicines = Medicine::where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('emergency.index', compact('emergencies', 'emergencyServices', 'labTests', 'radiologyTypes', 'nursingRequests', 'pendingClinicReferrals', 'icd10Codes', 'stats', 'filter', 'date', 'availableMedicines'));
    }

    /**
     * عرض نموذج إنشاء حالة طوارئ جديدة
     */
    public function create()
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('create emergencies') && ! $user->hasRole(['doctor', 'nurse', 'receptionist', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بإنشاء حالات طوارئ');
        }

        $selectedPatient = null;
        $selectedPatientId = old('patient_id', request('patient_id'));
        $referralRequest = null;

        if (request('from_referral_id')) {
            $referralRequest = \App\Models\Request::with(['visit.patient.user', 'visit.doctor.user'])->find(request('from_referral_id'));
            if ($referralRequest && ! $selectedPatientId && $referralRequest->visit?->patient_id) {
                $selectedPatientId = $referralRequest->visit->patient_id;
            }
        }

        if ($selectedPatientId) {
            $selectedPatient = Patient::with(['user', 'healthInsuranceCategory'])->find($selectedPatientId);
        }

        // جلب جميع أطباء الطوارئ الفعالين دون تقييد بأيام الأسبوع
        $doctors = Doctor::has('user')->with('user')
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('specialization', 'LIKE', '%طوارئ%')
                    ->orWhere('specialization', 'LIKE', '%emergency%')
                    ->orWhere('type', 'emergency');
            })
            ->get()
            ->sortBy(function ($doc) {
                return $doc->user->name ?? '';
            })
            ->values();

        // إذا لم يتوفر أي طبيب طوارئ، استخدام الأطباء الفعالين كاحتياط
        if ($doctors->isEmpty()) {
            $doctors = Doctor::has('user')->with('user')
                ->where('is_active', true)
                ->get()
                ->sortBy(function ($doc) {
                    return $doc->user->name ?? '';
                })
                ->values();
        }

        $assignedDoctor = $user->doctor ?: Doctor::where('user_id', $user->id)->first();

        $nurses = collect();
        if (\Spatie\Permission\Models\Role::where('name', 'nurse')->where('guard_name', 'web')->exists()) {
            $nurses = User::role('nurse')->where('is_active', true)->get();
        }

        return view('emergency.create', compact('selectedPatient', 'doctors', 'nurses', 'assignedDoctor', 'referralRequest'));
    }

    /**
     * البحث التفاعلي المباشر عن المرضى لحالات الطوارئ (AJAX)
     */
    public function searchPatients(Request $request)
    {
        $user = Auth::user();

        if (! $user) {
            abort(401, 'غير مسجل الدخول');
        }

        if (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']) &&
            ! $user->can('create emergencies') &&
            ! $user->can('view emergencies') &&
            ! $user->hasRole(['doctor', 'nurse', 'receptionist', 'emergency_staff', 'staff'])) {
            abort(403, 'غير مصرح لك بالبحث عن المرضى');
        }

        $query = trim($request->get('query', ''));
        if (empty($query) || mb_strlen($query) < 1) {
            return response()->json([]);
        }

        $patients = Patient::with(['user', 'healthInsuranceCategory'])
            ->where(function ($pQuery) use ($query) {
                $pQuery->where('national_id', 'LIKE', "%{$query}%")
                    ->orWhere('id', $query)
                    ->orWhereHas('user', function ($q) use ($query) {
                        $q->where('name', 'LIKE', "%{$query}%")
                            ->orWhere('phone', 'LIKE', "%{$query}%");
                    });
            })
            ->limit(15)
            ->get()
            ->map(function ($patient) {
                $u = $patient->user;
                $dob = $u->date_of_birth ?? null;
                $age = null;
                if ($dob) {
                    try {
                        $age = \Carbon\Carbon::parse($dob)->age;
                    } catch (\Exception $e) {
                        $age = null;
                    }
                }
                $isInsurance = ($patient->insurance_type && $patient->insurance_type !== 'none') || (bool) $patient->health_insurance_category_id;
                $insuranceName = $patient->healthInsuranceCategory?->name ?? ($isInsurance ? 'ضمان صحي' : null);

                return [
                    'id' => $patient->id,
                    'name' => $u->name ?? 'مريض بدون اسم',
                    'phone' => $u->phone ?? 'لا يوجد هاتف',
                    'national_id' => $patient->national_id ?? '',
                    'gender' => ($u->gender ?? null) === 'male' ? 'ذكر' : (($u->gender ?? null) === 'female' ? 'أنثى' : 'غير محدد'),
                    'age' => $age ? $age : '',
                    'is_insurance' => $isInsurance,
                    'insurance_name' => $insuranceName,
                    'insurance_card_no' => $patient->insurance_card_no ?? '',
                ];
            });

        return response()->json($patients);
    }

    /**
     * حفظ حالة طوارئ جديدة
     */
    public function store(Request $request)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('create emergencies') && ! $user->hasRole(['doctor', 'nurse', 'receptionist', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بإنشاء حالات طوارئ');
        }

        // minimal validation; other details optional or defaulted
        $rules = [
            'priority' => 'required|in:critical,urgent,semi_urgent,non_urgent',
            'doctor_id' => 'nullable|exists:doctors,id',
            'nurse_id' => 'nullable|exists:users,id',
            'room_assigned' => 'nullable|string|max:50',
            'initial_assessment' => 'nullable|string|max:1000',
            'requires_surgery' => 'boolean',
            'doctor_follow_up' => 'boolean',
            'vital_signs.blood_pressure' => 'nullable|string|max:20',
            'vital_signs.heart_rate' => 'nullable|integer|min:1|max:300',
            'vital_signs.temperature' => 'nullable|numeric|min:30|max:45',
            'vital_signs.respiratory_rate' => 'nullable|integer|min:1|max:100',
            'vital_signs.oxygen_saturation' => 'nullable|integer|min:1|max:100',
        ];
        if ($request->filled('new_patient_name')) {
            $rules['new_patient_name'] = 'required|string|max:255';
            $rules['new_patient_phone'] = 'nullable|string|max:15';
            $rules['new_patient_gender'] = 'nullable|in:male,female';
            $rules['new_patient_dob'] = 'nullable|date';
            $rules['new_patient_ref'] = 'nullable|string|max:191';
            $rules['new_patient_notes'] = 'nullable|string|max:1000';
        } else {
            $rules['patient_id'] = 'required|exists:patients,id';
        }
        $request->validate($rules);

        if ($request->boolean('doctor_follow_up') && ! $request->filled('doctor_id')) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['doctor_follow_up' => 'يرجى اختيار الطبيب قبل تفعيل متابعة الطبيب.']);
        }

        // determine how to link patient
        $patientId = $request->patient_id;
        $emergencyPatientId = null;

        if ($request->filled('new_patient_name')) {
            // create a temporary emergency patient record instead of a full patient
            $emergencyPatient = EmergencyPatient::create([
                'name' => $request->new_patient_name,
                'phone' => $request->new_patient_phone,
                'gender' => $request->new_patient_gender,
                'date_of_birth' => $request->new_patient_dob,
                'reference_number' => $request->new_patient_ref,
                'notes' => $request->new_patient_notes,
                'is_active' => true,
                'migrated' => false,
            ]);
            $emergencyPatientId = $emergencyPatient->id;
            // no main patient yet, leave patientId null
            $patientId = null;
        }

        $doctorId = $request->doctor_id;
        if (empty($doctorId)) {
            $assignedDoc = $user->doctor ?: Doctor::where('user_id', $user->id)->first();
            $doctorId = $assignedDoc?->id;
        }

        $patient = $patientId ? Patient::find($patientId) : null;
        $isPatientInsured = $patient && (($patient->insurance_type && $patient->insurance_type !== 'none') || $patient->health_insurance_category_id);
        $applyInsurance = $request->input('apply_insurance', '0') == '1';
        $isInsured = $isPatientInsured && $applyInsurance;
        $insuranceType = $isInsured ? ($patient->insurance_type ?: 'hi') : 'none';

        $emergency = Emergency::create([
            'patient_id' => $patientId,
            'is_insured' => $isInsured,
            'insurance_type' => $insuranceType,
            'emergency_patient_id' => $emergencyPatientId,
            'doctor_id' => $doctorId,
            'nurse_id' => $request->nurse_id,
            'priority' => $request->priority,
            // fill unspecified fields with defaults so table constraints are satisfied
            'emergency_type' => $request->input('emergency_type', 'general'),
            'arrival_mode' => $request->input('arrival_mode', 'إسعاف المستشفى (الوصول)'),
            'referred_from' => $request->input('referred_from'),
            'gcs' => $request->input('gcs', '15/15'),
            'symptoms' => $request->input('symptoms', ''),
            'vital_signs' => $request->vital_signs, // will be null unless provided elsewhere
            'room_assigned' => $request->room_assigned,
            'initial_assessment' => $request->initial_assessment,
            'requires_surgery' => $request->boolean('requires_surgery'),
            'doctor_follow_up_fee' => $request->boolean('doctor_follow_up') ? 30000 : 0,
            'admission_time' => now(),
            'status' => 'waiting',
        ]);

        if ($emergency->doctor_follow_up_fee > 0) {
            $this->upsertUnifiedEmergencyPayment($emergency);
        }

        // إذا كانت الحالة من إحالة عيادة استشارية، تحديث حالة الإحالة وترحيل الخدمات المطلوبة
        $referralId = $request->input('referral_request_id', $request->input('from_referral_id'));
        if ($referralId) {
            $ref = \App\Models\Request::find($referralId);
            if ($ref) {
                $ref->update([
                    'status' => 'completed',
                    'notes' => 'تم قبول الإحالة واستقبال الحالة في الطوارئ برقم #'.$emergency->id,
                ]);

                // ترحيل وربط الخدمات التمريضية المطلوبة من الطبيب الاستشاري تلقائياً بسجل الطوارئ
                $refDetails = is_string($ref->details) ? json_decode($ref->details, true) : ($ref->details ?? []);
                $nursingServiceIds = $refDetails['nursing_services'] ?? [];

                if (! empty($nursingServiceIds)) {
                    $emergency->services()->syncWithoutDetaching($nursingServiceIds);
                }

                if (empty($emergency->symptoms) && ! empty($ref->description)) {
                    $emergency->update(['symptoms' => $ref->description]);
                }

                $this->upsertUnifiedEmergencyPayment($emergency);
            }
        }

        $returnTo = $request->input('return_to');
        $user = Auth::user();

        // 1. إذا كان موظف طوارئ أو يملك صلاحية عرض الطوارئ
        if ($user->hasRole(['emergency_staff', 'doctor', 'nurse']) || $user->can('view emergencies') || $returnTo === 'emergency') {
            return redirect()->route('emergency.index')
                ->with('success', '✅ تم إنشاء حالة الطوارئ بنجاح واستقبال الإحالة (رقم الحالة #'.$emergency->id.')');
        }

        // 2. إذا كان موظف استعلامات عامة
        if ($user->can('view inquiries')) {
            return redirect()->route('inquiry.index')
                ->with('success', '✅ تم حجز حالة الطوارئ وتوجيه المريض لقسم الطوارئ بنجاح (رقم الحالة #'.$emergency->id.')');
        }

        // 3. إذا كان موظف استعلامات استشارية
        if ($user->can('view consultant availability') || $user->hasRole('consultation_receptionist')) {
            return redirect()->route('consultant-availability.index')
                ->with('success', '✅ تم حجز حالة الطوارئ وتوجيه المريض لقسم الطوارئ بنجاح (رقم الحالة #'.$emergency->id.')');
        }

        return redirect()->route('home')
            ->with('success', '✅ تم حجز حالة الطوارئ وتوجيه المريض لقسم الطوارئ بنجاح (رقم الحالة #'.$emergency->id.')');
    }

    /**
     * عرض تفاصيل حالة طوارئ
     */
    public function show(Emergency $emergency)
    {
        $user = Auth::user();

        $isAdmin = $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super-admin']) || $user->can('manage emergencies');
        $doctor = $user->doctor ?? Doctor::where('user_id', $user->id)->first();
        $isDoctor = $user->hasRole('doctor') || ($doctor !== null);

        if (! $isAdmin && ! $isDoctor) {
            abort(403, 'غير مصرح لك بعرض حالات الطوارئ.');
        }

        // إذا كان طبيباً وغير مدير: يرى مرضاه فقط
        if (! $isAdmin && $isDoctor && $doctor) {
            if ($emergency->doctor_id !== $doctor->id && $emergency->consultant_doctor_id !== $doctor->id) {
                abort(403, 'غير مصرح لك باستعراض حالة خاصة بطبيب آخر.');
            }
        }

        // الحالات الملغاة غير قابلة للفتح
        if ($emergency->status === 'cancelled') {
            return redirect()->route('emergency.index', ['filter' => 'all'])
                ->with('error', '⚠️ هذه الحالة ملغاة ومغلقة نهائياً ولا يمكن فتحها.');
        }

        $emergency->load([
            'patient.user',
            'emergencyPatient',
            'doctor.user',
            'nurse',
            'icd10',
            'services',
            'payment',
            'labRequests.labTests',
            'labRequests.requestTests.labTest',
            'radiologyRequests.radiologyTypes',
            'radiologyRequests.requestTypes.radiologyType',
            'treatments.creator',
            'appointments.doctor.user',
            'appointments.department',
            'vitalSignReadings' => function ($query) {
                $query->latest()->with('recordedBy');
            },
        ]);

        $availableMedicines = Medicine::where('is_active', true)
            ->orderBy('name')
            ->get();

        $emergencyServices = EmergencyService::where('is_active', true)
            ->orderBy('name')
            ->get();

        $labTests = \App\Models\LabTest::where('is_active', true)
            ->orderBy('name')
            ->get();

        $radiologyTypes = \App\Models\RadiologyType::where('is_active', true)
            ->orderBy('name')
            ->get();

        $daysMap = [
            'Saturday' => 'السبت',
            'Sunday' => 'الأحد',
            'Monday' => 'الإثنين',
            'Tuesday' => 'الثلاثاء',
            'Wednesday' => 'الأربعاء',
            'Thursday' => 'الخميس',
            'Friday' => 'الجمعة',
        ];
        $currentDayArabic = $daysMap[date('l')] ?? 'السبت';

        $consultantDoctors = Doctor::with(['user', 'department'])
            ->where('is_active', true)
            ->where('is_available_today', true)
            ->where(function ($q) {
                $q->where('type', 'consultant')
                    ->orWhere('type', 'sonar')
                    ->orWhere('specialization', 'LIKE', '%سونار%');
            })
            ->get()
            ->filter(function ($doc) use ($currentDayArabic) {
                return $doc->isWorkingOnDay($currentDayArabic);
            })
            ->values();

        $patientId = $emergency->patient_id;

        $pastVisits = $patientId
            ? \App\Models\Visit::where('patient_id', $patientId)
                ->with(['doctor.user', 'department', 'requests', 'prescribedMedications', 'prescriptions.items.medicine'])
                ->orderBy('visit_date', 'desc')
                ->limit(15)
                ->get()
            : collect();

        $pastSurgeries = $patientId
            ? \App\Models\Surgery::where('patient_id', $patientId)
                ->with('doctor.user')
                ->latest()
                ->limit(10)
                ->get()
            : collect();

        $pastEmergencies = $patientId
            ? Emergency::where('patient_id', $patientId)
                ->where('id', '!=', $emergency->id)
                ->with(['doctor.user', 'nurse'])
                ->latest('admission_time')
                ->limit(10)
                ->get()
            : collect();

        $patientAppointments = $patientId
            ? \App\Models\Appointment::where('patient_id', $patientId)
                ->with(['doctor.user', 'department'])
                ->orderBy('appointment_date', 'desc')
                ->limit(15)
                ->get()
            : collect();

        // جلب جميع التحاليل السابقة للمريض
        $pastLabRequests = $patientId
            ? \App\Models\Request::whereHas('visit', fn ($q) => $q->where('patient_id', $patientId))
                ->where('type', 'lab')
                ->with(['visit.doctor.user'])
                ->latest()
                ->limit(20)
                ->get()
            : collect();

        // جلب جميع فحوصات الأشعة السابقة للمريض
        $pastRadiologyRequests = $patientId
            ? \App\Models\Request::whereHas('visit', fn ($q) => $q->where('patient_id', $patientId))
                ->where('type', 'radiology')
                ->with(['visit.doctor.user'])
                ->latest()
                ->limit(20)
                ->get()
            : collect();

        $paidServiceMap = \DB::table('emergency_emergency_service')
            ->where('emergency_id', $emergency->id)
            ->whereNotNull('payment_id')
            ->pluck('payment_id', 'emergency_service_id')
            ->toArray();

        $this->upsertUnifiedEmergencyPayment($emergency);
        $unpaidAmount = $emergency->getUnpaidAmount();
        $isPaid = ($unpaidAmount <= 0 || $emergency->payment_status === 'paid' || $emergency->payment_status === 'waived');
        $initialIcd10Codes = ICD10Code::orderBy('code')
            ->limit(30)
            ->get(['id', 'code', 'description', 'description_ar', 'category']);

        return view('emergency.show', compact(
            'emergency',
            'availableMedicines',
            'emergencyServices',
            'labTests',
            'radiologyTypes',
            'consultantDoctors',
            'pastVisits',
            'pastSurgeries',
            'pastEmergencies',
            'patientAppointments',
            'pastLabRequests',
            'pastRadiologyRequests',
            'paidServiceMap',
            'unpaidAmount',
            'isPaid',
            'initialIcd10Codes'
        ));
    }

    /**
     * عرض نموذج تعديل حالة طوارئ
     */
    public function edit(Emergency $emergency)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('edit emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بتعديل حالات الطوارئ');
        }

        $patients = Patient::with('user')->get();
        $doctors = Doctor::with('user')
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('specialization', 'LIKE', '%طوارئ%')
                    ->orWhere('specialization', 'LIKE', '%emergency%')
                    ->orWhere('type', 'emergency');
            })
            ->get();

        $nurses = User::role('nurse')->where('is_active', true)->get();

        return view('emergency.edit', compact('emergency', 'patients', 'doctors', 'nurses'));
    }

    /**
     * تحديث حالة طوارئ
     */
    public function update(Request $request, Emergency $emergency)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('edit emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بتعديل حالات الطوارئ');
        }

        $request->validate([
            'priority' => 'required|in:critical,urgent,semi_urgent,non_urgent',
            'status' => 'required|in:waiting,in_progress,completed,transferred,discharged',
            // other fields optional when editing
            'vital_signs.blood_pressure' => 'nullable|string|max:20',
            'vital_signs.heart_rate' => 'nullable|integer|min:1|max:300',
            'vital_signs.temperature' => 'nullable|numeric|min:30|max:45',
            'vital_signs.respiratory_rate' => 'nullable|integer|min:1|max:100',
            'vital_signs.oxygen_saturation' => 'nullable|integer|min:1|max:100',
            'doctor_id' => 'nullable|exists:doctors,id',
            'nurse_id' => 'nullable|exists:users,id',
            'room_assigned' => 'nullable|string|max:50',
            'initial_assessment' => 'nullable|string|max:1000',
            'treatment_given' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:1000',
            'requires_surgery' => 'boolean',
        ]);

        $emergency->update($request->only([
            'priority', 'status', 'vital_signs',
            'doctor_id', 'nurse_id', 'room_assigned', 'initial_assessment',
            'treatment_given', 'notes', 'requires_surgery',
        ]));

        // إذا تم تغيير الحالة إلى مغادرة، أضف وقت المغادرة
        if ($request->status === 'discharged' && ! $emergency->discharge_time) {
            $emergency->update(['discharge_time' => now()]);
        }

        return redirect()->route('emergency.show', $emergency)
            ->with('success', 'تم تحديث حالة الطوارئ بنجاح');
    }

    /**
     * حذف حالة طوارئ
     */
    public function destroy(Emergency $emergency)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('delete emergencies')) {
            abort(403, 'غير مصرح لك بحذف حالات الطوارئ');
        }

        $emergency->delete();

        return redirect()->route('emergency.index')
            ->with('success', 'تم حذف حالة الطوارئ بنجاح');
    }

    /**
     * تحديث علامات الحياة
     */
    public function updateVitals(Request $request, Emergency $emergency)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('edit emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بتحديث علامات الحياة');
        }

        $request->validate([
            'blood_pressure' => 'nullable|string|max:20',
            'heart_rate' => 'nullable|integer|min:1|max:300',
            'temperature' => 'nullable|numeric|min:30|max:45',
            'respiratory_rate' => 'nullable|integer|min:1|max:100',
            'oxygen_saturation' => 'nullable|integer|min:1|max:100',
            'blood_glucose' => 'nullable|numeric|min:1|max:1000',
            'gcs' => 'nullable|string|max:20',
        ]);

        if ($request->filled('gcs')) {
            $emergency->update(['gcs' => $request->gcs]);
        }

        // Create a new vital signs record in the dedicated table
        $emergency->vitalSignReadings()->create([
            'recorded_by' => $user->id,
            'patient_id' => $emergency->patient_id,
            'blood_pressure' => $request->blood_pressure,
            'heart_rate' => $request->heart_rate,
            'temperature' => $request->temperature,
            'respiratory_rate' => $request->respiratory_rate,
            'oxygen_saturation' => $request->oxygen_saturation,
            'blood_glucose' => $request->blood_glucose,
        ]);

        return redirect()->back()->with('success', 'تم حفظ القراءة بنجاح');
    }

    /**
     * تحديث معلومات العلامات الحيوية والتشخيص والخدمة المقدمة
     */
    public function updateMedical(Request $request, Emergency $emergency)
    {
        $user = Auth::user();
        if (! $user->hasRole('admin') && ! $user->can('edit emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بتحديث معلومات الطوارئ');
        }
        $request->validate([
            'blood_pressure' => 'nullable|string|max:20',
            'heart_rate' => 'nullable|integer|min:1|max:300',
            'temperature' => 'nullable|numeric|min:30|max:45',
            'respiratory_rate' => 'nullable|integer|min:1|max:100',
            'oxygen_saturation' => 'nullable|integer|min:1|max:100',
            'gcs' => 'nullable|string|max:20',
            'hpi' => 'nullable|string|max:2000',
            'medico_legal_notes' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
            'symptoms' => 'nullable|string|max:2000',
            'diagnosis' => 'nullable|string|max:1000',
            'icd10_code' => 'required|string|max:50',
            'icd10_custom_code' => 'required_if:icd10_code,other|nullable|string|max:50',
            'service_ids' => 'nullable|array',
            'service_ids.*' => 'exists:emergency_services,id',
            'service_quantities' => 'nullable|array',
            'service_quantities.*' => 'nullable|integer|min:1|max:99',
        ], [
            'icd10_code.required' => 'يرجى اختيار التشخيص المعتمد وفق التصنيف الدولي للأمراض (ICD-10).',
            'icd10_custom_code.required_if' => 'يرجى إدخال رمز التشخيص المخصص عند اختيار (أخرى).',
        ]);
        $vitals = $emergency->vital_signs ?? [];
        if ($request->filled('blood_pressure')) {
            $vitals['blood_pressure'] = $request->blood_pressure;
        }
        if ($request->filled('heart_rate')) {
            $vitals['heart_rate'] = $request->heart_rate;
        }
        if ($request->filled('temperature')) {
            $vitals['temperature'] = $request->temperature;
        }
        if ($request->filled('respiratory_rate')) {
            $vitals['respiratory_rate'] = $request->respiratory_rate;
        }
        if ($request->filled('oxygen_saturation')) {
            $vitals['oxygen_saturation'] = $request->oxygen_saturation;
        }
        $vitals['updated_at'] = now()->toISOString();

        $medicalUpdate = [
            'vital_signs' => $vitals,
            'diagnosis' => $request->diagnosis,
        ];
        if ($request->has('icd10_code')) {
            $rawIcd10 = trim((string) $request->input('icd10_code', ''));
            if ($rawIcd10 === 'other') {
                $rawIcd10 = trim((string) $request->input('icd10_custom_code', ''));
            }
            $medicalUpdate['icd10_code'] = $rawIcd10 !== '' ? $rawIcd10 : null;
        }
        if ($request->filled('gcs')) {
            $medicalUpdate['gcs'] = $request->gcs;
        }
        if ($request->has('hpi')) {
            $medicalUpdate['hpi'] = $request->hpi;
        }
        if ($request->has('medico_legal_notes')) {
            $medicalUpdate['medico_legal_notes'] = $request->medico_legal_notes;
        }
        if ($request->has('notes')) {
            $medicalUpdate['notes'] = $request->notes;
        }
        if ($request->has('symptoms')) {
            $medicalUpdate['symptoms'] = $request->symptoms ?? '';
        }

        $emergency->update($medicalUpdate);

        // جلب الخدمات المسددة الحالية مع بيانات pivot لمنع حذفها دون تسوية مالية في الكاشير
        $existingPaidServices = \DB::table('emergency_emergency_service')
            ->where('emergency_id', $emergency->id)
            ->whereNotNull('payment_id')
            ->get();

        $paidServiceIds = $existingPaidServices->pluck('emergency_service_id')->map(fn ($id) => (int) $id)->toArray();
        $submittedServiceIds = array_map('intval', $request->input('service_ids', []));

        // التأكد من الحفاظ الصارم على كافة الخدمات المسددة مسبقاً
        $allServiceIds = array_unique(array_merge($submittedServiceIds, $paidServiceIds));

        $syncData = [];
        $submittedQuantities = (array) $request->input('service_quantities', []);
        foreach ($allServiceIds as $srvId) {
            $paidRecord = $existingPaidServices->firstWhere('emergency_service_id', $srvId);
            $qty = max(1, (int) ($submittedQuantities[$srvId] ?? ($paidRecord->quantity ?? 1)));
            $syncData[$srvId] = [
                'quantity' => $qty,
                'payment_id' => $paidRecord ? $paidRecord->payment_id : null,
            ];
        }

        $emergency->services()->sync($syncData);

        // تحديث/إنشاء فاتورة طوارئ موحدة (خدمات + تحاليل + أشعة)
        $this->upsertUnifiedEmergencyPayment($emergency);

        return redirect()->back()->with('success', 'تم تحديث المعلومات والتشخيص الطبي بنجاح');
    }

    /**
     * حفظ علاج جديد لحالة الطوارئ
     */
    public function storeTreatment(Request $request, Emergency $emergency)
    {
        $user = Auth::user();
        if (! $user->hasRole('admin') && ! $user->can('edit emergencies') && ! $user->can('manage emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بتسجيل علاج الطوارئ');
        }

        $rawItems = $request->input('prescribed_medications') ?? $request->input('treatments') ?? [];
        if (empty($rawItems)) {
            return redirect()->back()->with('error', 'يرجى إضافة دواء أو علاج واحد على الأقل.');
        }

        $createdDescriptions = [];
        $prescriptionItems = [];

        foreach ($rawItems as $item) {
            $name = $item['name'] ?? $item['medicine_name'] ?? $item['description'] ?? null;
            if (empty($name)) {
                continue;
            }

            $dosageForm = mb_strtolower($item['dosage_form'] ?? $item['form'] ?? '');
            $rawType = $item['type'] ?? $item['treatment_type'] ?? null;
            if (! $rawType) {
                if (str_contains($dosageForm, 'infusion') || str_contains($dosageForm, 'drip') || str_contains($dosageForm, 'محلول') || str_contains($dosageForm, 'مغذي')) {
                    $rawType = 'drip';
                } elseif (str_contains($dosageForm, 'inj') || str_contains($dosageForm, 'vial') || str_contains($dosageForm, 'amp') || str_contains($dosageForm, 'حقن') || str_contains($dosageForm, 'إبر')) {
                    $rawType = 'injection';
                } else {
                    $rawType = 'medication';
                }
            }
            $dbType = match ($rawType) {
                'injection' => 'injection',
                'drip' => 'drip',
                'oxygen' => 'oxygen',
                'other' => 'other',
                default => 'medication',
            };

            $dosage = $item['dosage'] ?? '';
            $freq = $item['frequency'] ?? $item['frequency_per_day'] ?? 1;
            $freqInt = is_numeric($freq) ? (int) $freq : 1;
            $duration = $item['duration'] ?? '';
            $times = $item['times'] ?? '';
            $instructions = $item['instructions'] ?? $item['notes'] ?? '';

            $notes = trim("{$dosage} | {$times} | {$duration} | {$instructions}", ' |');

            EmergencyTreatment::create([
                'emergency_id' => $emergency->id,
                'created_by' => $user->id,
                'treatment_type' => $dbType,
                'description' => $name,
                'notes' => $notes ?: null,
                'frequency_per_day' => $freqInt,
                'status' => $item['status'] ?? 'completed',
                'started_at' => ! empty($item['started_at']) ? $item['started_at'] : now(),
                'completed_at' => ! empty($item['completed_at']) ? $item['completed_at'] : null,
            ]);

            // ────── ربط الصنف بدليل الأدوية ──────
            $medId = $item['medicine_id'] ?? null;
            if (! $medId && ! empty($name)) {
                $matched = Medicine::where('name', $name)
                    ->orWhere('generic_name', $name)
                    ->first();
                $medId = $matched?->id;
            }

            // ────── إضافة إلى الوصفة الإلكترونية لقسم الطوارئ ──────
            if ($dbType === 'medication' || $dbType === 'injection' || $dbType === 'drip') {
                $prescriptionItems[] = [
                    'medicine_id' => $medId,
                    'medicine_name' => $name,
                    'quantity' => (float) ($item['quantity'] ?? 1) ?: 1,
                    'unit_type' => $item['unit_type'] ?? 'main_unit',
                    'dosage_frequency' => trim("{$dosage} x{$freqInt} {$duration}"),
                    'duration_days' => is_numeric($duration) ? (int) $duration : null,
                    'instructions' => $instructions ?: ($dbType === 'injection' ? 'حقن' : ($dbType === 'drip' ? 'محلول وريدي STAT' : null)),
                    'status' => 'pending',
                ];
            }

            $createdDescriptions[] = $name.($dosage ? " ({$dosage})" : '');
        }

        // ────── إنشاء الوصفة الإلكترونية الموحدة للصيدلية ──────
        if (! empty($prescriptionItems)) {
            $diagnosisText = $emergency->diagnosis ?? '🚨 علاج طوارئ (STAT)';
            $emergency->load('doctor');
            $doctorId = $emergency->doctor_id ?? null;
            $patientId = $emergency->patient_id ?? null;

            // إنشاء/تحديث وصفة طوارئ واحدة لنفس الزيارة (تجنب التكرار)
            $prescription = Prescription::firstOrCreate(
                ['emergency_id' => $emergency->id, 'status' => 'pending'],
                [
                    'patient_id' => $patientId,
                    'doctor_id' => $doctorId,
                    'diagnosis' => $diagnosisText,
                    'notes' => '🚨 طلب أدوية ومحاليل طوارئ (STAT)',
                ]
            );

            // تحديث التشخيص إذا تغيّر
            $prescription->update([
                'patient_id' => $patientId,
                'doctor_id' => $doctorId,
                'diagnosis' => $diagnosisText,
            ]);

            // إضافة الأصناف الجديدة فقط (لا نمسح القديمة)
            foreach ($prescriptionItems as $pi) {
                PrescriptionItem::create(array_merge($pi, ['prescription_id' => $prescription->id]));
            }
        }

        if (! empty($createdDescriptions)) {
            $currentGiven = $emergency->treatment_given ? $emergency->treatment_given.'، ' : '';
            $emergency->update([
                'treatment_given' => $currentGiven.implode('، ', $createdDescriptions),
                'status' => $emergency->status === 'waiting' ? 'in_progress' : $emergency->status,
            ]);
        }

        return redirect()->back()->with('success', 'تم حفظ وتوثيق علاج الطوارئ بنجاح. 💊 تم إرسال الوصفة إلى الصيدلية.');
    }

    /**
     * حذف علاج طوارئ محدد + بنده في الوصفة الإلكترونية إن وُجد
     */
    public function destroyTreatment(Emergency $emergency, EmergencyTreatment $treatment)
    {
        $user = Auth::user();
        if (! $user->hasRole('admin') && ! $user->can('edit emergencies') && ! $user->can('manage emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بحذف علاج الطوارئ');
        }

        if ($treatment->emergency_id !== $emergency->id) {
            abort(404);
        }

        // حذف البند المقابل في الوصفة الإلكترونية إن وجد
        $prescription = Prescription::where('emergency_id', $emergency->id)
            ->where('status', 'pending')
            ->first();

        if ($prescription) {
            $prescription->items()
                ->where('medicine_name', $treatment->description)
                ->delete();

            // إذا أصبحت الوصفة فارغة احذفها كلياً
            if ($prescription->items()->count() === 0) {
                $prescription->delete();
            }
        }

        $treatment->delete();

        return redirect()->back()->with('success', 'تم حذف العلاج بنجاح.');
    }

    /**
     * طلبات البديل الدوائي المعلقة لحالة طوارئ (AJAX)
     */
    public function getSubstitutionRequests(Emergency $emergency)
    {
        $prescription = Prescription::where('emergency_id', $emergency->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        if (! $prescription) {
            return response()->json(['success' => true, 'count' => 0, 'requests' => []]);
        }

        $pendingRequests = $prescription->items()
            ->where('substitution_status', 'pending_approval')
            ->with(['medicine', 'suggestedMedicine'])
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'original_medicine_name' => $item->medicine?->name ?? $item->medicine_name,
                    'suggested_medicine_id' => $item->suggested_medicine_id,
                    'suggested_medicine_name' => $item->suggestedMedicine?->name ?? 'بديل غير محدد',
                    'suggested_generic' => $item->suggestedMedicine?->generic_name ?? '',
                    'suggested_form' => $item->suggestedMedicine?->dosage_form ?? '',
                    'suggested_strength' => $item->suggestedMedicine?->strength ?? '',
                    'quantity' => $item->quantity,
                    'substitution_reason' => $item->substitution_reason ?? 'عدم توفر الصنف الأصلي في صيدلية المستشفى',
                ];
            });

        return response()->json([
            'success' => true,
            'count' => $pendingRequests->count(),
            'requests' => $pendingRequests,
        ]);
    }

    /**
     * رد طبيب الطوارئ على طلب بديل الصيدلية (موافقة / رفض)
     */
    public function respondToEmergencySubstitution(Request $request, Emergency $emergency)
    {
        $request->validate([
            'item_id' => 'required|integer|exists:prescription_items,id',
            'action' => 'required|in:approve,reject',
            'response_notes' => 'nullable|string|max:255',
        ]);

        $item = PrescriptionItem::with(['medicine', 'suggestedMedicine'])->findOrFail($request->item_id);

        // تأكد أن البند ينتمي لوصفة هذه الحالة
        if ($item->prescription->emergency_id !== $emergency->id) {
            abort(403, 'هذا البند لا ينتمي لحالة الطوارئ الحالية');
        }

        $action = $request->input('action');
        $notes = $request->input('response_notes');

        if ($action === 'approve') {
            $suggestedMed = $item->suggestedMedicine;
            if (! $suggestedMed) {
                return response()->json(['success' => false, 'message' => 'لم يتم العثور على الدواء البديل المقترح.'], 422);
            }

            $item->update([
                'medicine_id' => $suggestedMed->id,
                'substitution_status' => 'approved',
                'substitution_response_notes' => $notes ?? 'تمت موافقة طبيب الطوارئ على البديل',
                'substitution_responded_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => "✅ تمت الموافقة — سيصرف البديل ({$suggestedMed->name}) من الصيدلية.",
                'item' => ['id' => $item->id, 'medicine_name' => $suggestedMed->name, 'substitution_status' => 'approved'],
            ]);
        } else {
            $item->update([
                'substitution_status' => 'rejected',
                'substitution_response_notes' => $notes ?? 'تم رفض البديل من قبل طبيب الطوارئ',
                'substitution_responded_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => '❌ تم رفض البديل. ستبحث الصيدلية عن الصنف الأصلي.',
                'item' => ['id' => $item->id, 'substitution_status' => 'rejected'],
            ]);
        }
    }

    /**
     * عرض لوحة تحكم الطوارئ
     */
    public function dashboard()
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('view emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بالوصول إلى لوحة تحكم الطوارئ');
        }

        $stats = [
            'total_today' => Emergency::whereDate('admission_time', today())->count(),
            'waiting' => Emergency::where('status', 'waiting')->where('is_active', true)->count(),
            'in_treatment' => Emergency::where('status', 'in_progress')->where('is_active', true)->count(),
            'critical' => Emergency::where('priority', 'critical')->where('status', '!=', 'discharged')->where('is_active', true)->count(),
            'urgent' => Emergency::where('priority', 'urgent')->where('status', '!=', 'discharged')->where('is_active', true)->count(),
            'priority_critical' => Emergency::where('priority', 'critical')->where('is_active', true)->count(),
            'priority_high' => Emergency::where('priority', 'urgent')->where('is_active', true)->count(),
            'priority_medium' => Emergency::where('priority', 'semi_urgent')->where('is_active', true)->count(),
            'priority_low' => Emergency::where('priority', 'non_urgent')->where('is_active', true)->count(),
            'types' => [
                'trauma' => Emergency::where('emergency_type', 'trauma')->where('is_active', true)->count(),
                'cardiac' => Emergency::where('emergency_type', 'cardiac')->where('is_active', true)->count(),
                'respiratory' => Emergency::where('emergency_type', 'respiratory')->where('is_active', true)->count(),
                'neurological' => Emergency::where('emergency_type', 'neurological')->where('is_active', true)->count(),
                'poisoning' => Emergency::where('emergency_type', 'poisoning')->where('is_active', true)->count(),
                'burns' => Emergency::where('emergency_type', 'burns')->where('is_active', true)->count(),
                'allergic' => Emergency::where('emergency_type', 'allergic')->where('is_active', true)->count(),
                'pediatric' => Emergency::where('emergency_type', 'pediatric')->where('is_active', true)->count(),
                'obstetric' => Emergency::where('emergency_type', 'obstetric')->where('is_active', true)->count(),
                'general' => Emergency::where('emergency_type', 'general')->where('is_active', true)->count(),
            ],
        ];

        $recentEmergencies = Emergency::with(['patient.user', 'doctor.user'])
            ->where('is_active', true)
            ->orderBy('admission_time', 'desc')
            ->limit(10)
            ->get();

        $criticalEmergencies = Emergency::with(['patient.user', 'doctor.user'])
            ->where('priority', 'critical')
            ->where('status', '!=', 'discharged')
            ->where('is_active', true)
            ->orderBy('admission_time', 'desc')
            ->get();

        $waitingEmergencies = Emergency::with(['patient.user', 'doctor.user'])
            ->where('status', 'waiting')
            ->where('is_active', true)
            ->orderBy('priority', 'desc')
            ->orderBy('admission_time', 'asc')
            ->get();

        $inTreatmentEmergencies = Emergency::with(['patient.user', 'doctor.user'])
            ->where('status', 'in_progress')
            ->where('is_active', true)
            ->orderBy('priority', 'desc')
            ->orderBy('admission_time', 'asc')
            ->get();

        return view('emergency.dashboard', compact('stats', 'recentEmergencies', 'criticalEmergencies', 'waitingEmergencies', 'inTreatmentEmergencies'));
    }

    /**
     * بدء علاج حالة طوارئ
     */
    public function startTreatment(Emergency $emergency)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('edit emergencies') && ! $user->can('manage emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بتعديل حالات الطوارئ');
        }

        if ($emergency->status !== 'waiting') {
            return redirect()->back()->with('error', 'يمكن بدء العلاج لحالات الانتظار فقط');
        }

        $emergency->update([
            'status' => 'in_progress',
            'doctor_id' => $user->hasRole('doctor') ? $user->doctor->id : $emergency->doctor_id,
        ]);

        return redirect()->back()->with('success', 'تم بدء علاج الحالة بنجاح');
    }

    /**
     * إنهاء حالة طوارئ
     */
    public function complete(Emergency $emergency)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('edit emergencies') && ! $user->can('manage emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بتعديل حالات الطوارئ');
        }

        if ($emergency->status !== 'in_progress') {
            return redirect()->back()->with('error', 'يمكن إنهاء العلاج لحالات قيد المعالجة فقط');
        }

        $emergency->update([
            'status' => 'discharged',
            'discharge_time' => now(),
            'is_active' => false,
        ]);

        return redirect()->back()->with('success', 'تم إنهاء علاج الحالة بنجاح');
    }

    /**
     * إنشاء موعد استشاري لحالة طوارئ
     */
    public function createConsultation(Request $request, Emergency $emergency)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('create appointments') && ! $user->can('manage emergencies') && ! $user->hasRole(['doctor', 'nurse', 'receptionist', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بإنشاء مواعيد استشارية');
        }

        // لا نُجبر على الدفع لإنشاء استشارة الآن، يمكن لاحقًا إلغاء السطر أدناه إذا أردنا فقط التنبيه
        // if ($emergency->payment_status !== 'paid') {
        //     return redirect()->back()->with('error', 'لا يمكن إنشاء موعد استشاري إلا لحالات مدفوعة');
        // }

        $doctorId = $request->input('doctor_id');
        if (! $doctorId && $request->has('doctor_ids')) {
            $docIds = (array) $request->input('doctor_ids');
            $doctorId = $docIds[0] ?? null;
        }

        $request->merge(['resolved_doctor_id' => $doctorId]);

        $request->validate([
            'appointment_date' => 'required|date|after_or_equal:today',
            'appointment_time' => 'required|date_format:H:i',
            'resolved_doctor_id' => 'required|exists:doctors,id',
            'reason' => 'nullable|string',
            'notes' => 'nullable|string|max:1000',
        ], [
            'resolved_doctor_id.required' => 'يجب اختيار الطبيب الاستشاري المطلوب.',
            'resolved_doctor_id.exists' => 'الطبيب الاستشاري المختار غير موجود في النظام.',
        ]);

        $doctorId = (int) $request->resolved_doctor_id;
        $appointmentDateTime = $request->appointment_date.' '.$request->appointment_time.':00';

        $doctor = Doctor::find($doctorId);
        if (! $doctor) {
            return redirect()->back()->with('error', 'تم اختيار طبيب غير موجود');
        }

        if (! in_array($doctor->type, ['consultant', 'sonar']) && ! str_contains($doctor->specialization ?? '', 'سونار')) {
            return redirect()->back()->with('error', 'يجب اختيار أطباء استشاريين فقط');
        }

        if (! $doctor->is_available_today) {
            return redirect()->back()->with('error', "الطبيب {$doctor->user?->name} غير متاح اليوم");
        }

        $existingAppointment = Appointment::where('doctor_id', $doctorId)
            ->where('appointment_date', $appointmentDateTime)
            ->whereIn('status', ['scheduled', 'confirmed', 'in_consultation'])
            ->exists();

        if ($existingAppointment) {
            $appointmentDateTime = date('Y-m-d H:i:s', strtotime($appointmentDateTime.' +1 minute'));
        }

        // migrate emergency patient to main table if necessary
        if ($emergency->emergency_patient_id && ! $emergency->patient_migrated) {
            $emergencyPatient = $emergency->emergencyPatient;
            if ($emergencyPatient) {
                $userAccount = User::create([
                    'name' => $emergencyPatient->name,
                    'email' => 'emergency_'.time().'_'.rand(1000, 9999).'@example.com',
                    'role' => 'patient',
                    'password' => bcrypt(Str::random(12)),
                ]);
                $mainPatient = Patient::create([
                    'user_id' => $userAccount->id,
                    'date_of_birth' => $emergencyPatient->date_of_birth,
                    'gender' => $emergencyPatient->gender,
                    'phone' => $emergencyPatient->phone,
                ]);

                $emergency->update([
                    'patient_id' => $mainPatient->id,
                    'patient_migrated' => true,
                ]);

                $emergencyPatient->update(['is_active' => false, 'migrated' => true]);
            }
        }

        // 1. تحديد أجر الكشفية المباشرة المعتمد في بطاقة الطبيب (دون أي تعطيل سريري لإنقاذ المريض)
        $doctorName = $doctor->user?->name ?? 'طبيب';
        $directFee = ! is_null($doctor->direct_consultation_fee) && (float) $doctor->direct_consultation_fee > 0
            ? (float) $doctor->direct_consultation_fee
            : 0.0;

        // 2. إنشاء الموعد للطبيب الاستشاري ليدخل المريض في طابور عيادته فوراً
        $appointment = Appointment::create([
            'patient_id' => $emergency->patient_id,
            'doctor_id' => $doctorId,
            'department_id' => $doctor->department_id,
            'emergency_id' => $emergency->id,
            'appointment_date' => $appointmentDateTime,
            'reason' => $request->reason ?: ($request->notes ? Str::limit($request->notes, 100) : 'استشارة طوارئ: د. '.$doctorName),
            'notes' => $request->notes,
            'consultation_fee' => $directFee, // يُعتمد أجر الكشفية المباشرة للطبيب (وإن كان 0 يُمنع التسديد بالكاشير لنقص التسعيرة)
            'duration' => 30,
            'status' => 'scheduled',
            'payment_status' => 'pending',
        ]);

        // 3. تحديث ودمج الفاتورة الموحدة للطوارئ
        $unifiedPayment = $this->upsertUnifiedEmergencyPayment($emergency);

        if ($unifiedPayment) {
            $appointment->update([
                'payment_id' => $unifiedPayment->id,
                'payment_status' => 'pending',
            ]);
        }

        $feeMsg = $directFee > 0
            ? 'برسم كشفية مباشرة ('.number_format($directFee, 0).' د.ع)'
            : '⚠️ (بانتظار تحديد التسعيرة في الكاشير)';

        return redirect()->back()->with('success', "تم طلب استشارة د. {$doctorName} بنجاح {$feeMsg}.");
    }

    /**
     * طلب تحاليل طبية لحالة طوارئ
     */
    public function requestLab(Request $request, Emergency $emergency)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('create medical requests') && ! $user->hasRole(['doctor', 'nurse', 'receptionist', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بطلب تحاليل');
        }

        $request->validate([
            'lab_test_ids' => 'required|array|min:1',
            'lab_test_ids.*' => 'exists:lab_tests,id',
            'priority' => 'required|in:urgent,critical',
            'notes' => 'nullable|string|max:1000',
        ]);

        // ترحيل المريض من emergencyPatient إلى patient الرئيسي إذا لم يتم بعد
        if (! $emergency->patient_id && $emergency->emergency_patient_id && ! $emergency->patient_migrated) {
            $emergencyPatient = $emergency->emergencyPatient;
            // إنشاء حساب مستخدم ومريض رئيسي
            $userAccount = \App\Models\User::create([
                'name' => $emergencyPatient->name,
                'email' => 'emergency_'.time().'_'.rand(1000, 9999).'@example.com',
                'role' => 'patient',
                'password' => bcrypt(\Illuminate\Support\Str::random(12)),
            ]);
            $mainPatient = \App\Models\Patient::create([
                'user_id' => $userAccount->id,
                'date_of_birth' => $emergencyPatient->date_of_birth,
                'gender' => $emergencyPatient->gender,
                'phone' => $emergencyPatient->phone,
            ]);

            $emergency->update([
                'patient_id' => $mainPatient->id,
                'patient_migrated' => true,
            ]);

            // تحديث حالة emergencyPatient
            $emergencyPatient->update(['is_active' => false, 'migrated' => true]);
        }

        // التحقق من وجود patient_id بعد المحاولة
        if (! $emergency->patient_id) {
            return redirect()->back()->with('error', 'لا يمكن إنشاء طلب تحاليل لحالة بدون مريض مسجل');
        }

        // تصفية المعرفات الفعالة فقط لمنع إدراج فحوصات معطلة
        $validLabTestIds = \App\Models\LabTest::where('is_active', true)
            ->whereIn('id', (array) $request->lab_test_ids)
            ->pluck('id')
            ->toArray();

        if (empty($validLabTestIds)) {
            return redirect()->back()->with('error', 'الفحوصات المختارة غير مفعلة في النظام.');
        }

        // الدمج التلقائي: إذا كان هناك طلب تحاليل معلق وغير مسدد لنفس الحالة، تُدمج الفحوصات فيه تلقائياً لمنع التشتيت
        $existingLabRequest = \App\Models\EmergencyLabRequest::where('emergency_id', $emergency->id)
            ->where('status', 'pending')
            ->whereNull('payment_id')
            ->latest('id')
            ->first();

        if ($existingLabRequest) {
            $existingLabRequest->labTests()->syncWithoutDetaching($validLabTestIds);
            if ($request->filled('notes')) {
                $existingLabRequest->notes = $existingLabRequest->notes
                    ? ($existingLabRequest->notes.' | '.$request->notes)
                    : $request->notes;
            }
            if ($request->priority === 'critical') {
                $existingLabRequest->priority = 'critical';
            }
            $existingLabRequest->save();
            $successMsg = 'تم دمج التحاليل الإضافية بنجاح في طلب المختبر المعلق وتحديث الرسوم للكاشير';
        } else {
            // إنشاء طلب تحاليل طوارئ جديد
            $labRequest = \App\Models\EmergencyLabRequest::create([
                'emergency_id' => $emergency->id,
                'patient_id' => $emergency->patient_id,
                'status' => 'pending',
                'priority' => $request->priority,
                'notes' => $request->notes,
                'requested_at' => now(),
            ]);
            $labRequest->labTests()->attach($validLabTestIds);
            $successMsg = 'تم إنشاء طلب التحاليل بنجاح وإضافة الرسوم للكاشير';
        }

        // دمج الرسوم في فاتورة طوارئ واحدة
        $this->upsertUnifiedEmergencyPayment($emergency);

        return redirect()->back()->with('success', $successMsg);
    }

    /**
     * طلب أشعة لحالة طوارئ (مع الدمج التلقائي للطلبات المعلقة)
     */
    public function requestRadiology(Request $request, Emergency $emergency)
    {
        $user = Auth::user();

        if (! $user->hasRole('admin') && ! $user->can('create medical requests') && ! $user->hasRole(['doctor', 'nurse', 'receptionist', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بطلب أشعة');
        }

        $request->validate([
            'radiology_type_ids' => 'required|array|min:1',
            'radiology_type_ids.*' => 'exists:radiology_types,id',
            'priority' => 'required|in:urgent,critical',
            'notes' => 'nullable|string|max:1000',
        ]);

        // ترحيل المريض من emergencyPatient إلى patient الرئيسي إذا لم يتم بعد
        if (! $emergency->patient_id && $emergency->emergency_patient_id && ! $emergency->patient_migrated) {
            $emergencyPatient = $emergency->emergencyPatient;
            // إنشاء حساب مستخدم ومريض رئيسي
            $userAccount = \App\Models\User::create([
                'name' => $emergencyPatient->name,
                'email' => 'emergency_'.time().'_'.rand(1000, 9999).'@example.com',
                'role' => 'patient',
                'password' => bcrypt(\Illuminate\Support\Str::random(12)),
            ]);
            $mainPatient = \App\Models\Patient::create([
                'user_id' => $userAccount->id,
                'date_of_birth' => $emergencyPatient->date_of_birth,
                'gender' => $emergencyPatient->gender,
                'phone' => $emergencyPatient->phone,
            ]);

            $emergency->update([
                'patient_id' => $mainPatient->id,
                'patient_migrated' => true,
            ]);

            // تحديث حالة emergencyPatient
            $emergencyPatient->update(['is_active' => false, 'migrated' => true]);
        }

        // التحقق من وجود patient_id بعد المحاولة
        if (! $emergency->patient_id) {
            return redirect()->back()->with('error', 'لا يمكن إنشاء طلب أشعة لحالة بدون مريض مسجل');
        }

        // تصفية المعرفات الفعالة فقط
        $validRadTypeIds = \App\Models\RadiologyType::where('is_active', true)
            ->whereIn('id', (array) $request->radiology_type_ids)
            ->pluck('id')
            ->toArray();

        if (empty($validRadTypeIds)) {
            return redirect()->back()->with('error', 'فحوصات الأشعة المختارة غير مفعلة في النظام.');
        }

        // الدمج التلقائي: إذا كان هناك طلب أشعة معلق وغير مسدد لنفس الحالة، تُدمج الفحوصات فيه تلقائياً
        $existingRadRequest = \App\Models\EmergencyRadiologyRequest::where('emergency_id', $emergency->id)
            ->where('status', 'pending')
            ->whereNull('payment_id')
            ->latest('id')
            ->first();

        if ($existingRadRequest) {
            $existingRadRequest->radiologyTypes()->syncWithoutDetaching($validRadTypeIds);
            if ($request->filled('notes')) {
                $existingRadRequest->notes = $existingRadRequest->notes
                    ? ($existingRadRequest->notes.' | '.$request->notes)
                    : $request->notes;
            }
            if ($request->priority === 'critical') {
                $existingRadRequest->priority = 'critical';
            }
            $existingRadRequest->save();
            $successMsg = 'تم دمج فحوصات الأشعة بنجاح في طلب الأشعة المعلق وتحديث الرسوم للكاشير';
        } else {
            // إنشاء طلب أشعة طوارئ جديد
            $radiologyRequest = \App\Models\EmergencyRadiologyRequest::create([
                'emergency_id' => $emergency->id,
                'patient_id' => $emergency->patient_id,
                'status' => 'pending',
                'priority' => $request->priority,
                'notes' => $request->notes,
                'requested_at' => now(),
            ]);
            $radiologyRequest->radiologyTypes()->attach($validRadTypeIds);
            $successMsg = 'تم إنشاء طلب الأشعة بنجاح وإضافة الرسوم للكاشير';
        }

        // دمج الرسوم في فاتورة طوارئ واحدة
        $this->upsertUnifiedEmergencyPayment($emergency);

        return redirect()->back()->with('success', $successMsg);
    }

    /**
     * تمكين طبيب الطوارئ من حذف وتعديل الفحوصات الفردية من الطلب المعلق قبل السداد
     */
    public function removeRequestItem(Request $request, Emergency $emergency)
    {
        $user = Auth::user();
        $isAdmin = $user && ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super-admin']) || $user->can('manage emergencies'));
        $doctor = $user->doctor ?? Doctor::where('user_id', $user->id)->first();
        $isDoctor = $user->hasRole('doctor') || ($doctor !== null);

        if (! $isAdmin && ! $isDoctor && ! $user->can('create medical requests') && ! $user->hasRole(['nurse', 'emergency_staff'])) {
            $msg = 'غير مصرح لك بتعديل طلبات الطوارئ';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }

            return redirect()->back()->with('error', $msg);
        }

        if (! $isAdmin && $isDoctor && $doctor) {
            if ($emergency->doctor_id && $emergency->doctor_id !== $doctor->id && $emergency->consultant_doctor_id !== $doctor->id) {
                $msg = 'غير مصرح لك بتعديل طلبات حالة تخص طبيباً آخر';
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $msg], 403);
                }

                return redirect()->back()->with('error', $msg);
            }
        }

        $type = $request->input('type'); // 'lab' or 'radiology'
        $requestId = $request->input('request_id');
        $itemId = $request->input('item_id');

        if (! $type || ! $requestId || ! $itemId) {
            $msg = 'بيانات الحذف غير مكتملة';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return redirect()->back()->with('error', $msg);
        }

        $isEmergencyPaid = ($emergency->payment_status === 'paid' || $emergency->payment_status === 'waived');

        if ($type === 'lab') {
            $labReq = \App\Models\EmergencyLabRequest::where('emergency_id', $emergency->id)->find($requestId);
            if (! $labReq) {
                return response()->json(['success' => false, 'message' => 'طلب المختبر غير موجود'], 404);
            }

            if ($labReq->payment_id !== null || $isEmergencyPaid) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يمكن حذف أو تعديل الفحص بعد سداد الرسوم في الكاشير لحماية الحسابات المالية.',
                ], 422);
            }

            if ($labReq->status === 'completed') {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يمكن حذف فحص تم إنجازه واعتماده بالفعل في المختبر.',
                ], 422);
            }

            // فك ارتباط الفحص من جدول الربط
            $labReq->labTests()->detach($itemId);
            $remainingCount = $labReq->labTests()->count();

            if ($remainingCount === 0) {
                $labReq->update([
                    'status' => 'cancelled',
                    'notes' => trim(($labReq->notes ?? '').' | تم إلغاء الطلب لحذف كافة الفحوصات من قبل الطبيب'),
                ]);
            }
        } elseif ($type === 'radiology') {
            $radReq = \App\Models\EmergencyRadiologyRequest::where('emergency_id', $emergency->id)->find($requestId);
            if (! $radReq) {
                return response()->json(['success' => false, 'message' => 'طلب الأشعة غير موجود'], 404);
            }

            if ($radReq->payment_id !== null || $isEmergencyPaid) {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يمكن حذف أو تعديل الفحص بعد سداد الرسوم في الكاشير لحماية الحسابات المالية.',
                ], 422);
            }

            if ($radReq->status === 'completed') {
                return response()->json([
                    'success' => false,
                    'message' => 'لا يمكن حذف فحص تم إنجازه واعتماده بالفعل في قسم الأشعة.',
                ], 422);
            }

            // فك ارتباط نوع الأشعة من جدول الربط
            $radReq->radiologyTypes()->detach($itemId);
            $remainingCount = $radReq->radiologyTypes()->count();

            if ($remainingCount === 0) {
                $radReq->update([
                    'status' => 'cancelled',
                    'notes' => trim(($radReq->notes ?? '').' | تم إلغاء الطلب لحذف كافة الفحوصات من قبل الطبيب'),
                ]);
            }
        } else {
            return response()->json(['success' => false, 'message' => 'نوع الطلب غير صالح'], 422);
        }

        // تحديث رسوم فاتورة الطوارئ الموحدة لدى الكاشير تلقائياً
        $this->upsertUnifiedEmergencyPayment($emergency);

        return response()->json([
            'success' => true,
            'message' => 'تم حذف الفحص بنجاح وتحديث حسابات الكاشير',
            'remaining_count' => $remainingCount,
            'is_cancelled' => ($remainingCount === 0),
        ]);
    }

    /**
     * إلغاء طلب فحص طوارئ (أشعة أو مختبر) وإرسال مستحقاته للاسترجاع في الكاشير إذا كان مسدداً
     */
    public function cancelEmergencyRequest(Request $request, Emergency $emergency)
    {
        $request->validate([
            'type' => 'required|in:radiology,lab',
            'request_id' => 'required|integer',
            'reason' => 'nullable|string|max:255',
        ]);

        $type = $request->input('type');
        $requestId = $request->input('request_id');
        $reason = $request->input('reason', 'طلب إلغاء من قبل الطبيب / المريض');

        if ($type === 'radiology') {
            $req = \App\Models\EmergencyRadiologyRequest::where('emergency_id', $emergency->id)->find($requestId);
            $typeName = 'فحص الأشعة';
        } else {
            $req = \App\Models\EmergencyLabRequest::where('emergency_id', $emergency->id)->find($requestId);
            $typeName = 'التحليل المخبري';
        }

        if (! $req) {
            return response()->json(['success' => false, 'message' => "طلب {$typeName} غير موجود"], 404);
        }

        if ($req->status === 'completed') {
            return response()->json(['success' => false, 'message' => "لا يمكن إلغاء {$typeName} بعد اكتماله واعتماده."], 422);
        }

        $wasPaid = ! empty($req->payment_id) || $req->payment_status === 'paid';

        $req->update([
            'status' => 'cancelled',
            'notes' => trim(($req->notes ?? '')." | ألغي بطلب الطبيب/المريض: {$reason}".($wasPaid ? ' (بانتظار استرجاع المبلغ في الكاشير)' : '')),
        ]);

        // تحديث رسوم فاتورة الطوارئ الموحدة لدى الكاشير تلقائياً
        $this->upsertUnifiedEmergencyPayment($emergency);

        return response()->json([
            'success' => true,
            'message' => "تم إلغاء {$typeName} بنجاح".($wasPaid ? ' وإدراجه في قائمة مستحقات الاسترجاع بالكاشير' : ''),
            'was_paid' => $wasPaid,
        ]);
    }

    /**
     * إنشاء/تحديث فاتورة موحدة لحالة الطوارئ (خدمات + تحاليل + أشعة)
     * ملاحظة: رسوم الاستشاري تبقى منفصلة لأنها مرتبطة بموعد (appointment_id)
     * تحسب فقط الخدمات غير المدفوعة (payment_id = null)
     */
    public function upsertUnifiedEmergencyPayment(Emergency $emergency): ?\App\Models\Payment
    {
        $emergency->loadMissing([
            'services',
            'labRequests.labTests',
            'radiologyRequests.radiologyTypes',
            'appointments',
        ]);

        $existingPayment = Payment::where('emergency_id', $emergency->id)
            ->where('payment_type', 'emergency')
            ->whereNull('appointment_id')
            ->whereNull('paid_at')
            ->latest('id')
            ->first();

        // حساب الخدمات غير المدفوعة فقط
        // نحتاج للتحقق من جدول emergency_emergency_service للخدمات
        $unpaidServiceIds = \DB::table('emergency_emergency_service')
            ->where('emergency_id', $emergency->id)
            ->where(function ($q) use ($existingPayment) {
                $q->whereNull('payment_id');
                if ($existingPayment) {
                    $q->orWhere('payment_id', $existingPayment->id);
                }
            })
            ->pluck('emergency_service_id');

        $isInsurance = false;
        if (isset($emergency->is_insured)) {
            $isInsurance = (bool) $emergency->is_insured;
        } elseif (isset($emergency->insurance_type) && $emergency->insurance_type !== 'none') {
            $isInsurance = true;
        }

        $insuranceType = $isInsurance ? ($emergency->insurance_type ?: 'hi') : 'none';
        if ($insuranceType === 'none') {
            $isInsurance = false;
        }

        $emergencyCopay = $isInsurance ? ($emergency->patient?->getCopayPercentageFor('emergency') ?? 0.0) : 100.0;
        $labCopay = $isInsurance ? ($emergency->patient?->getCopayPercentageFor('lab') ?? 0.0) : 100.0;
        $radCopay = $isInsurance ? ($emergency->patient?->getCopayPercentageFor('radiology') ?? 0.0) : 100.0;

        $unpaidServices = $emergency->services->whereIn('id', $unpaidServiceIds);
        $totalServicesAmount = 0.0;
        $servicesPatientShare = 0.0;
        $servicesInsuranceShare = 0.0;
        $fullyCoveredServiceIds = [];

        foreach ($unpaidServices as $service) {
            $qty = max(1, (int) ($service->pivot->quantity ?? 1));
            $pricing = $service->calculateInsurancePricing($insuranceType, $emergencyCopay);
            $totalServicesAmount += ((float) $pricing['total_amount']) * $qty;
            $servicesPatientShare += ((float) $pricing['patient_share']) * $qty;
            $servicesInsuranceShare += ((float) $pricing['insurance_share']) * $qty;

            if ($pricing['is_covered'] && $pricing['patient_share'] <= 0) {
                $fullyCoveredServiceIds[] = $service->id;
            }
        }

        // حساب التحاليل غير المدفوعة بنسب تسعير وتغطية الضمان
        $totalLabAmount = 0.0;
        $labPatientShare = 0.0;
        $labInsuranceShare = 0.0;
        $unpaidLabRequests = $emergency->labRequests->filter(function ($req) use ($existingPayment) {
            return is_null($req->payment_id) || ($existingPayment && $req->payment_id == $existingPayment->id);
        });
        foreach ($unpaidLabRequests as $request) {
            foreach ($request->labTests as $test) {
                $pricing = $test->calculateInsurancePricing($insuranceType, $labCopay);
                $totalLabAmount += (float) $pricing['total_amount'];
                $labPatientShare += (float) $pricing['patient_share'];
                $labInsuranceShare += (float) $pricing['insurance_share'];
            }
        }

        // حساب الأشعة غير المدفوعة بنسب تسعير وتغطية الضمان
        $totalRadiologyAmount = 0.0;
        $radiologyPatientShare = 0.0;
        $radiologyInsuranceShare = 0.0;
        $unpaidRadiologyRequests = $emergency->radiologyRequests->filter(function ($req) use ($existingPayment) {
            return is_null($req->payment_id) || ($existingPayment && $req->payment_id == $existingPayment->id);
        });
        foreach ($unpaidRadiologyRequests as $request) {
            foreach ($request->radiologyTypes as $rad) {
                $pricing = $rad->calculateInsurancePricing($insuranceType, $radCopay);
                $totalRadiologyAmount += (float) $pricing['total_amount'];
                $radiologyPatientShare += (float) $pricing['patient_share'];
                $radiologyInsuranceShare += (float) $pricing['insurance_share'];
            }
        }

        $pendingAppointments = $emergency->appointments
            ->where('payment_status', 'pending')
            ->where('status', '<>', 'cancelled');

        // مزامنة تلقائية لرسوم الكشفية إذا كانت غير محددة أو 0 وتم تحديد direct_consultation_fee للطبيب لاحقاً
        foreach ($pendingAppointments as $apt) {
            if (((float) $apt->consultation_fee <= 0 || is_null($apt->consultation_fee)) && $apt->doctor && (float) $apt->doctor->direct_consultation_fee > 0) {
                $apt->update(['consultation_fee' => (float) $apt->doctor->direct_consultation_fee]);
                $apt->consultation_fee = (float) $apt->doctor->direct_consultation_fee;
            }
        }

        $consultationAmount = $pendingAppointments->sum('consultation_fee');

        // رسوم المتابعة تُحسب فقط إذا لم تُدفع بعد
        $followUpFee = ($emergency->doctor_follow_up_fee > 0 && ! $emergency->follow_up_payment_id)
            ? $emergency->doctor_follow_up_fee
            : 0;
        $followUpPatientShare = $isInsurance ? round($followUpFee * ($emergencyCopay / 100.0), 2) : $followUpFee;
        $followUpInsuranceShare = round($followUpFee - $followUpPatientShare, 2);

        $totalAmount = $totalServicesAmount + $totalLabAmount + $totalRadiologyAmount + $consultationAmount + $followUpFee;
        $patientShare = $servicesPatientShare + $labPatientShare + $radiologyPatientShare + $consultationAmount + $followUpPatientShare;
        $insuranceShare = $servicesInsuranceShare + $labInsuranceShare + $radiologyInsuranceShare + $followUpInsuranceShare;

        // التحقق من وجود بنود معلقة تستوجب وجود فاتورة في الكاشير (خدمات، تحاليل، أشعة، أو استشارات حتى لو كانت غير مسعرة)
        $hasPendingItems = ($totalAmount > 0)
            || $unpaidServices->isNotEmpty()
            || $unpaidLabRequests->isNotEmpty()
            || $unpaidRadiologyRequests->isNotEmpty()
            || $pendingAppointments->isNotEmpty()
            || ($followUpFee > 0);

        if (! $hasPendingItems) {
            if ($existingPayment) {
                $existingPayment->delete();
                $emergency->update([
                    'payment_status' => 'paid',
                    'payment_id' => null,
                ]);
            }

            return $existingPayment;
        }

        // بناء الوصف من العناصر غير المدفوعة فقط
        $serviceNames = $emergency->services
            ->whereIn('id', $unpaidServiceIds)
            ->map(function ($service) {
                $qty = max(1, (int) ($service->pivot->quantity ?? 1));

                return $qty > 1 ? "{$service->name} (×{$qty})" : $service->name;
            })
            ->filter()
            ->values();

        $labNames = $emergency->labRequests
            ->whereNull('payment_id')
            ->flatMap(function ($request) {
                return $request->labTests->pluck('name');
            })
            ->filter()
            ->unique()
            ->values();

        $radiologyNames = $emergency->radiologyRequests
            ->whereNull('payment_id')
            ->flatMap(function ($request) {
                return $request->radiologyTypes->pluck('name');
            })
            ->filter()
            ->unique()
            ->values();

        $descriptionParts = [];
        if ($serviceNames->isNotEmpty()) {
            $descriptionParts[] = 'خدمات طوارئ: '.$serviceNames->implode('، ');
        }
        if ($labNames->isNotEmpty()) {
            $descriptionParts[] = 'تحاليل: '.$labNames->implode('، ');
        }
        if ($radiologyNames->isNotEmpty()) {
            $descriptionParts[] = 'أشعة: '.$radiologyNames->implode('، ');
        }

        if ($pendingAppointments->isNotEmpty()) {
            $consultationNames = $pendingAppointments
                ->map(function ($apt) {
                    $dName = $apt->doctor?->user?->name ?? 'طبيب استشاري';
                    $feeStr = $apt->consultation_fee > 0 ? number_format($apt->consultation_fee).' د.ع' : 'غير مسعرة';

                    return "استشارة: د. {$dName} ({$feeStr})";
                })
                ->filter()
                ->unique()
                ->values();

            $descriptionParts[] = $consultationNames->implode('، ');
        }

        if ($followUpFee > 0) {
            $descriptionParts[] = 'رسوم متابعة الطبيب';
        }

        $description = $descriptionParts
            ? implode(' | ', $descriptionParts)
            : 'رسوم طوارئ';

        // إذا كان كامل المبلغ المطلوب من المريض 0 ومغطى بالضمان
        $isFullyCoveredByInsurance = $isInsurance && $patientShare <= 0 && $totalAmount > 0;

        if ($isFullyCoveredByInsurance) {
            $paymentData = [
                'emergency_id' => $emergency->id,
                'patient_id' => $emergency->patient_id,
                'amount' => 0.00,
                'total_amount' => $totalAmount,
                'patient_share' => 0.00,
                'insurance_share' => $insuranceShare,
                'insurance_type' => 'hi',
                'copay_percentage' => $emergencyCopay,
                'insurance_card_no' => $emergency->patient->insurance_card_no ?? null,
                'payment_type' => 'emergency',
                'payment_method' => 'insurance',
                'claim_status' => 'pending',
                'description' => $description.' (مغطاة بالكامل بالضمان الصحي)',
                'paid_at' => null,
            ];

            if ($existingPayment) {
                $existingPayment->update($paymentData);
                $payment = $existingPayment;
            } else {
                $paymentData['receipt_number'] = Payment::generateReceiptNumber();
                $payment = Payment::create($paymentData);
            }

            // ربط معرف الدفع بالخدمات حتى تعتبر مسددة ومسجلة في حساب الضمان
            \DB::table('emergency_emergency_service')
                ->where('emergency_id', $emergency->id)
                ->whereNull('payment_id')
                ->update(['payment_id' => $payment->id]);

            // ربط طلبات المختبر والأشعة المغطاة بالكامل بهيئة الضمان
            foreach ($unpaidLabRequests as $req) {
                $req->update(['payment_id' => $payment->id]);
            }
            foreach ($unpaidRadiologyRequests as $req) {
                $req->update(['payment_id' => $payment->id]);
            }

            if ($emergency->doctor_follow_up_fee > 0 && ! $emergency->follow_up_payment_id) {
                $emergency->update(['follow_up_payment_id' => $payment->id]);
            }

            $emergency->update([
                'payment_status' => 'paid',
                'payment_id' => $payment->id,
            ]);

            return $payment;
        }

        $paymentData = [
            'patient_id' => $emergency->patient_id,
            'amount' => $patientShare,
            'total_amount' => $totalAmount,
            'patient_share' => $patientShare,
            'insurance_share' => $insuranceShare,
            'insurance_type' => $isInsurance ? 'hi' : 'none',
            'copay_percentage' => $emergencyCopay,
            'insurance_card_no' => $emergency->patient?->insurance_card_no,
            'payment_type' => 'emergency',
            'payment_method' => 'pending',
            'description' => $description,
            'paid_at' => null,
        ];

        if ($existingPayment) {
            $existingPayment->update($paymentData);
            $emergency->update([
                'payment_status' => 'pending',
                'payment_id' => $existingPayment->id,
            ]);
            $payment = $existingPayment;
        } else {
            $paymentData['emergency_id'] = $emergency->id;
            $paymentData['receipt_number'] = Payment::generateReceiptNumber();
            $payment = Payment::create($paymentData);

            $emergency->update([
                'payment_status' => 'pending',
                'payment_id' => $payment->id,
            ]);
        }

        // ربط مواعيد الاستشارات المعلقة بالدفعة
        foreach ($pendingAppointments as $apt) {
            $apt->update([
                'payment_id' => $payment->id,
                'payment_status' => 'pending',
            ]);
        }

        return $payment;
    }

    /**
     * حالة الدفع النهائية لحالات الطوارئ (for cashier live updates polling)
     */
    public function paymentStatus()
    {
        $pendingCount = Emergency::where('payment_status', 'pending')
            ->where('is_active', true)
            ->count();

        $paidCount = Emergency::where('payment_status', 'paid')
            ->where('is_active', true)
            ->count();

        $pendingAmount = Payment::where('payment_type', 'emergency')
            ->whereNull('paid_at')
            ->sum('amount');

        $paidAmount = Payment::where('payment_type', 'emergency')
            ->whereNotNull('paid_at')
            ->sum('amount');

        return response()->json([
            'pending' => $pendingCount,
            'paid' => $paidCount,
            'pending_amount' => $pendingAmount,
            'paid_amount' => $paidAmount,
        ]);
    }

    /**
     * تحديث حالة طلب الخدمة التمريضية
     */
    public function updateNursingRequest(\App\Models\Request $request)
    {
        // التحقق من الصلاحيات
        $user = Auth::user();
        if (! $user->hasRole('admin') && ! $user->can('edit emergencies') && ! $user->hasRole(['nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }

        // التحقق من أن الطلب من نوع التمريض
        if ($request->type !== 'nursing') {
            abort(404, 'طلب غير صحيح');
        }

        // تحديث الحالة
        $validated = request()->validate([
            'status' => 'required|in:pending,in_progress,completed,cancelled',
        ]);

        $request->update([
            'status' => $validated['status'],
        ]);

        return redirect()->back()->with('success', 'تم تحديث حالة الطلب بنجاح');
    }

    /**
     * تحويل المريض من الطوارئ إلى صالة العمليات
     */
    public function transferToSurgery(Emergency $emergency)
    {
        $user = Auth::user();
        if (! $user->hasRole('admin') && ! $user->can('manage emergencies') && ! $user->can('create surgeries') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff', 'receptionist', 'inquiry_staff', 'staff', 'surgery_staff']) &&
            ! $user->isDoctor() && ! $user->isNurse()) {
            abort(403, 'غير مصرح لك بإجراء التحويل');
        }

        // 0. التحقق من وجود مستحقات مالية غير مسددة في الطوارئ
        $this->upsertUnifiedEmergencyPayment($emergency);
        $unpaidAmount = $emergency->getUnpaidAmount();
        if ($unpaidAmount > 0) {
            $formattedAmount = number_format($unpaidAmount, 0);

            return redirect()->back()->with('error', "لا يمكن تحويل المريض: توجد مستحقات طوارئ غير مسددة بقيمة {$formattedAmount} د.ع. يرجى التوجه للكاشير للسداد أولاً.");
        }

        // 1. ترحيل المريض إلى الجدول الرئيسي إذا لم يكن مرحلاً
        if (! $emergency->patient_id && $emergency->emergency_patient_id && ! $emergency->patient_migrated) {
            $emergencyPatient = $emergency->emergencyPatient;

            $userAccount = \App\Models\User::create([
                'name' => $emergencyPatient->name,
                'email' => 'emergency_'.time().'_'.rand(1000, 9999).'@example.com',
                'role' => 'patient',
                'password' => bcrypt(\Illuminate\Support\Str::random(12)),
            ]);

            $mainPatient = \App\Models\Patient::create([
                'user_id' => $userAccount->id,
                'date_of_birth' => $emergencyPatient->date_of_birth,
                'gender' => $emergencyPatient->gender,
                'phone' => $emergencyPatient->phone,
            ]);

            $emergency->update([
                'patient_id' => $mainPatient->id,
                'patient_migrated' => true,
            ]);

            $emergencyPatient->update(['is_active' => false, 'migrated' => true]);
        }

        if (! $emergency->patient_id) {
            return redirect()->back()->with('error', 'فشل تحويل الحالة: لم يتم العثور على مريض مسجل.');
        }

        // تحديث حالة الطوارئ إلى محولة
        $emergency->update([
            'status' => 'transferred',
            'requires_surgery' => true,
        ]);

        // توجيه المستخدم للخلف مع رسالة نجاح للبقاء في نفس الصفحة
        return redirect()->back()->with('success', 'تم تحويل المريض بنجاح إلى الاستعلامات لتهيئة حجز العملية.');
    }

    /**
     * تحويل المريض من الطوارئ إلى الرقود / التنويم
     */
    public function transferToAdmission(Emergency $emergency)
    {
        $user = Auth::user();
        if (! $user->hasRole('admin') && ! $user->can('manage emergencies') && ! $user->can('create surgeries') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff', 'receptionist', 'inquiry_staff', 'staff', 'surgery_staff']) &&
            ! $user->isDoctor() && ! $user->isNurse()) {
            abort(403, 'غير مصرح لك بإجراء التحويل');
        }

        // 0. التحقق من وجود مستحقات مالية غير مسددة في الطوارئ
        $this->upsertUnifiedEmergencyPayment($emergency);
        $unpaidAmount = $emergency->getUnpaidAmount();
        if ($unpaidAmount > 0) {
            $formattedAmount = number_format($unpaidAmount, 0);

            return redirect()->back()->with('error', "لا يمكن تحويل المريض: توجد مستحقات طوارئ غير مسددة بقيمة {$formattedAmount} د.ع. يرجى التوجه للكاشير للسداد أولاً.");
        }

        // 1. ترحيل المريض إلى الجدول الرئيسي إذا لم يكن مرحلاً
        if (! $emergency->patient_id && $emergency->emergency_patient_id && ! $emergency->patient_migrated) {
            $emergencyPatient = $emergency->emergencyPatient;

            $userAccount = \App\Models\User::create([
                'name' => $emergencyPatient->name,
                'email' => 'emergency_'.time().'_'.rand(1000, 9999).'@example.com',
                'role' => 'patient',
                'password' => bcrypt(\Illuminate\Support\Str::random(12)),
            ]);

            $mainPatient = \App\Models\Patient::create([
                'user_id' => $userAccount->id,
                'date_of_birth' => $emergencyPatient->date_of_birth,
                'gender' => $emergencyPatient->gender,
                'phone' => $emergencyPatient->phone,
            ]);

            $emergency->update([
                'patient_id' => $mainPatient->id,
                'patient_migrated' => true,
            ]);

            $emergencyPatient->update(['is_active' => false, 'migrated' => true]);
        }

        if (! $emergency->patient_id) {
            return redirect()->back()->with('error', 'فشل تحويل الحالة: لم يتم العثور على مريض مسجل.');
        }

        // تحديث حالة الطوارئ إلى محولة للرقود
        $emergency->update([
            'status' => 'transferred',
            'requires_admission' => true,
        ]);

        return redirect()->back()->with('success', 'تم تحويل المريض بنجاح إلى الاستعلامات لتهيئة حجز الرقود.');
    }

    /**
     * تسجيل خروج المريض من الطوارئ (متعافي أو على مسؤوليته)
     */
    public function discharge(Request $request, Emergency $emergency)
    {
        $user = Auth::user();
        if (! $user->hasRole('admin') && ! $user->can('manage emergencies') && ! $user->can('edit emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff', 'receptionist', 'inquiry_staff', 'staff']) &&
            ! $user->isDoctor() && ! $user->isNurse()) {
            abort(403, 'غير مصرح لك بتسجيل خروج المريض');
        }

        // التحقق من وجود مستحقات مالية غير مسددة في الطوارئ (إبراء الذمة المالية)
        // يُستثنى خروج المتوفي وخروج على المسؤولية من حظر التخريج
        $this->upsertUnifiedEmergencyPayment($emergency);
        $unpaidAmount = $emergency->getUnpaidAmount();
        $dischargeType = $request->input('discharge_type');
        if ($unpaidAmount > 0 && ! in_array($dischargeType, ['deceased', 'against_medical_advice'])) {
            $formattedAmount = number_format($unpaidAmount, 0);

            return redirect()->back()->with('error', "لا يمكن تخريج المريض: توجد مستحقات طوارئ غير مسددة بقيمة {$formattedAmount} د.ع. يرجى التوجه للكاشير للسداد أولاً.");
        }

        $request->validate([
            'discharge_type' => 'required|in:recovered,against_medical_advice,transferred_to_consultation,deceased',
            'discharge_notes' => 'nullable|string|max:1000',
            'discharge_destination' => 'nullable|string|max:100',
            'discharge_recommendations' => 'nullable|string|max:1000',
            'discharge_time' => 'nullable|date',
        ]);

        $destination = $request->discharge_destination;
        if (empty($destination)) {
            if ($request->discharge_type === 'transferred_to_consultation') {
                $destination = 'تحويل للاستشارية';
            } elseif ($request->discharge_type === 'against_medical_advice') {
                $destination = 'خروج على مسؤوليته للمنزل';
            } elseif ($request->discharge_type === 'deceased') {
                $destination = 'خرج متوفي';
            } else {
                $destination = 'خروج للمنزل';
            }
        }

        $defaultRecommendation = $request->discharge_type === 'deceased'
            ? 'توثيق حالة الوفاة واستكمال الإجراءات الرسمية'
            : 'مراجعة العيادة الخارجية';
        $recommendations = $request->discharge_recommendations ?? $request->discharge_notes ?? $defaultRecommendation;

        $dischargeTime = $request->filled('discharge_time')
            ? \Carbon\Carbon::parse($request->discharge_time)
            : now();

        $updateData = [
            'status' => 'discharged',
            'discharge_type' => $request->discharge_type,
            'discharge_destination' => $destination,
            'discharge_recommendations' => $recommendations,
            'discharge_time' => $dischargeTime,
            'discharge_notes' => $request->discharge_notes,
        ];

        if ($emergency->total_due_amount == 0 || $request->discharge_type === 'against_medical_advice' || $request->discharge_type === 'deceased') {
            if ($emergency->payment_status !== 'paid') {
                $updateData['payment_status'] = 'waived';
                if ($emergency->payment && $emergency->payment->paid_at === null) {
                    $emergency->payment->delete();
                }
            }
        }

        $emergency->update($updateData);

        $typeLabels = [
            'recovered' => 'خرج متعافي',
            'against_medical_advice' => 'خرج على مسؤوليته',
            'transferred_to_consultation' => 'تحويل للاستشارية',
            'deceased' => 'خرج متوفي',
        ];
        $typeLabel = $typeLabels[$request->discharge_type] ?? 'تخريج المريض';

        return redirect()->back()->with('success', "تم تسجيل خروج المريض بنجاح ({$typeLabel}).");
    }

    /**
     * طباعة وعرض التقرير الطبي لحالة الطوارئ
     */
    public function medicalReport(Emergency $emergency)
    {
        $user = Auth::user();
        if (! $user->hasRole('admin') && ! $user->can('view emergencies') && ! $user->hasRole(['doctor', 'nurse', 'receptionist', 'emergency_staff', 'staff'])) {
            abort(403, 'غير مصرح لك باستعراض التقرير الطبي للحالة');
        }

        // التحقق من إبراء الذمة المالية قبل فتح التقرير الطبي
        $this->upsertUnifiedEmergencyPayment($emergency);
        $unpaidAmount = $emergency->getUnpaidAmount();
        if ($unpaidAmount > 0 && $emergency->payment_status !== 'paid') {
            return redirect()->route('emergency.show', $emergency->id)
                ->with('error', 'لا يمكن فتح أو طباعة التقرير الطبي لحالة الطوارئ إلا بعد تسديد الرسوم في الكاشير.');
        }

        $emergency->load([
            'patient.user',
            'emergencyPatient',
            'doctor.user',
            'nurse',
            'icd10',
            'services',
            'labRequests.labTests',
            'radiologyRequests.radiologyTypes',
            'treatments.doctor.user',
            'treatments.nurse',
            'prescriptions.items',
            'vitalSignReadings' => function ($q) {
                $q->latest()->with('recordedBy');
            },
            'appointments.doctor.user',
        ]);

        // الطبيب المسؤول عن التقرير والتوقيع
        $doctor = $emergency->doctor;

        return view('emergency.medical-report', compact('emergency', 'doctor'));
    }

    /**
     * صفحة التحقق العام من صحة التقرير الطبي عبر رمز الاستجابة السريعة (QR Code)
     */
    public function verifyReport(Emergency $emergency)
    {
        $emergency->load([
            'patient.user',
            'emergencyPatient',
            'doctor.user',
        ]);

        $doctor = $emergency->doctor;

        return view('emergency.verify-report', compact('emergency', 'doctor'));
    }

    /**
     * إلغاء حالة طوارئ نشطة مع الحصانة السريرية والمالية وإحالة الاسترجاع للكاشير
     */
    public function cancel(Request $request, Emergency $emergency)
    {
        $user = Auth::user();
        if (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']) && ! $user->can('manage emergencies') && ! $user->can('delete emergencies') && ! $user->hasRole(['doctor', 'nurse', 'emergency_staff'])) {
            abort(403, 'غير مصرح لك بإلغاء حالة الطوارئ');
        }

        if ($emergency->status === 'discharged') {
            return redirect()->back()->with('error', 'لا يمكن إلغاء حالة طوارئ تم تخريجها بالفعل.');
        }

        if ($emergency->status === 'cancelled') {
            return redirect()->back()->with('info', 'حالة الطوارئ ملغاة مسبقاً.');
        }

        $request->validate([
            'cancel_reason' => 'required|string|max:500',
        ], [
            'cancel_reason.required' => 'يرجى إدخال سبب إلغاء حالة الطوارئ',
        ]);

        $cancelReason = trim($request->input('cancel_reason'));
        $paidPayments = $emergency->payments()->where('amount', '>', 0)->whereNotNull('paid_at')->get();
        $paidAmount = (float) $paidPayments->sum('amount');
        $hasPaid = $paidAmount > 0;

        DB::beginTransaction();
        try {
            $logNote = "\n[تم إلغاء الحالة بواسطة: {$user->name} بتأريخ ".now()->format('Y-m-d H:i')." | السبب: {$cancelReason}".($hasPaid ? ' | مسدد مسبقاً: '.number_format($paidAmount).' د.ع (بانتظار استرجاع الكاشير)' : '').']';

            $emergency->update([
                'status' => 'cancelled',
                'payment_status' => 'cancelled',
                'is_active' => false,
                'notes' => trim(($emergency->notes ?? '').$logNote),
            ]);

            // إلغاء أي فواتير طوارئ معلقة غير مدفوعة
            Payment::where('emergency_id', $emergency->id)
                ->whereNull('paid_at')
                ->delete();

            // إلغاء مواعيد الاستشارات المرتبطة بالطوارئ إذا لم تكن مكتملة
            Appointment::where('emergency_id', $emergency->id)
                ->where('status', 'scheduled')
                ->update(['status' => 'cancelled']);

            // تسجيل نشاط في سجل التدقيق
            if (class_exists(\App\Services\UserActivityLogger::class)) {
                \App\Services\UserActivityLogger::log(
                    'emergency',
                    "إلغاء حالة طوارئ #{$emergency->id} للمريض ".($emergency->patient?->user?->name ?? 'غير محدد')." (السبب: {$cancelReason})",
                    $emergency
                );
            }

            DB::commit();

            if ($hasPaid) {
                return redirect()->route('emergency.index', ['filter' => 'all'])->with('warning', '⚠️ تم إلغاء حالة الطوارئ بنجاح. نظراً لأن المريض سدد مسبقاً في الكاشير مبلغ '.number_format($paidAmount).' د.ع، تم تحويله لمستحقات الاسترجاع في الكاشير لصرفه للمريض.');
            }

            return redirect()->route('emergency.index', ['filter' => 'all'])->with('success', 'تم إلغاء حالة الطوارئ بنجاح.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'حدث خطأ أثناء إلغاء حالة الطوارئ: '.$e->getMessage());
        }
    }
}
