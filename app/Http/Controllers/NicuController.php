<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\HealthInsuranceCategory;
use App\Models\Hospital;
use App\Models\Incubator;
use App\Models\IncubatorReservation;
use App\Models\LabTest;
use App\Models\Location;
use App\Models\Medicine;
use App\Models\NicuAttachment;
use App\Models\NicuCareSchedule;
use App\Models\NicuConsultation;
use App\Models\NicuCustomMedicine;
use App\Models\NicuDoctorNote;
use App\Models\NicuMedicalOrder;
use App\Models\NicuMedicationAdministration;
use App\Models\NicuMilkType;
use App\Models\NicuService;
use App\Models\NicuServiceLog;
use App\Models\NicuSetting;
use App\Models\NicuVital;
use App\Models\RadiologyType;
use App\Models\Request as MedicalRequest;
use App\Models\Room;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\UserLabTestGroup;
use App\Models\UserMedicineGroup;
use App\Services\NicuBillingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class NicuController extends Controller
{
    protected NicuBillingService $billingService;

    public function __construct(NicuBillingService $billingService)
    {
        $this->billingService = $billingService;
    }

    /**
     * التحقق من الصلاحيات السريرية للخدج مع مراعاة الأدوار والإدارة
     */
    protected function authorizeNicuAction(array $permissions, array $roles = []): void
    {
        $user = Auth::user();
        if (! $user) {
            abort(403, 'غير مصرح لك بالوصول.');
        }

        if ($user->hasRole(['admin', 'admin-hsop', 'hospital_admin'])) {
            return;
        }

        if ($user->hasAnyPermission($permissions)) {
            return;
        }

        if (! empty($roles) && $user->hasRole($roles)) {
            return;
        }

        abort(403, 'ليس لديك الصلاحية الكافية لتنفيذ هذا الإجراء في قسم الخدج.');
    }

    /**
     * لوحة إشغال الحاضنات اللحظية (NICU Live Board)
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);

        if (! $isAdmin && (! $user || (! $user->can('view incubator reservations') && ! $user->hasRole(['doctor', 'nurse', 'nicu_staff', 'nicu_doctor', 'nicu_nurse'])))) {
            abort(403, 'غير مصرح لك بالوصول لقسم الخدج والحاضنات');
        }

        $query = Incubator::with([
            'room',
            'activeReservation.nicuService',
            'activeReservation.patient.user',
            'activeReservation.doctor.user',
            'activeReservation.vitals' => function ($q) {
                $q->latest('recorded_at')->limit(1);
            },
            'activeReservation.careSchedules' => function ($q) {
                $q->where('is_active', true);
            },
        ]);

        if ($request->filled('type') && $request->type !== 'all') {
            $query->ofType($request->type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $incubators = $query->orderByNumber()->get();

        // خدمات الخدج النشطة
        $nicuServices = NicuService::active()->get();

        // إحصائيات لوحة التحكم
        $stats = [
            'total' => $incubators->count(),
            'available' => $incubators->where('status', Incubator::STATUS_AVAILABLE)->count(),
            'occupied' => $incubators->where('status', Incubator::STATUS_OCCUPIED)->count(),
            'sterilizing' => $incubators->where('status', Incubator::STATUS_STERILIZING)->count(),
            'maintenance' => $incubators->where('status', Incubator::STATUS_MAINTENANCE)->count(),
            'normal' => $incubators->where('incubator_type', Incubator::TYPE_NORMAL)->count(),
            'capsule' => $incubators->filter(fn ($inc) => in_array($inc->incubator_type, [Incubator::TYPE_CAPSULE, 'phototherapy']))->count(),
        ];

        // غرف ردهة الأطفال المرتبطة
        $pediatricRooms = Room::where('is_active', true)
            ->where(function ($q) {
                $q->where('room_purpose', 'incubators')
                    ->orWhere('room_type', 'incubator')
                    ->orWhere('room_type', 'capsule');
            })->get();

        return view('nicu.index', compact('incubators', 'stats', 'nicuServices', 'pediatricRooms'));
    }

    /**
     * سجل وإضبارات حجوزات الخدج (NICU Reservations Registry)
     */
    public function reservationsIndex(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);

        if (! $isAdmin && (! $user || (! $user->can('view incubator reservations') && ! $user->hasRole(['doctor', 'nurse', 'nicu_staff', 'nicu_doctor', 'nicu_nurse'])))) {
            abort(403, 'غير مصرح لك بالوصول لسجل وإضبارات الخدج');
        }

        $query = IncubatorReservation::with([
            'patient.user',
            'incubator.room',
            'nicuService',
            'doctor.user',
            'department',
            'vitals' => function ($q) {
                $q->latest('recorded_at')->limit(1);
            },
        ]);

        // البحث (Search)
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('baby_name', 'like', "%{$search}%")
                    ->orWhere('id', $search)
                    ->orWhereHas('patient.user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('incubator', function ($iq) use ($search) {
                        $iq->where('incubator_number', 'like', "%{$search}%");
                    })
                    ->orWhereHas('doctor.user', function ($dq) use ($search) {
                        $dq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        // تبويب العرض النشط أو المؤرشف أو قيد الانتظار أو الشامل
        $currentView = $request->input('view');
        if (! $currentView) {
            if ($request->filled('status')) {
                $currentView = match ($request->status) {
                    IncubatorReservation::STATUS_ADMITTED => 'active',
                    IncubatorReservation::STATUS_DISCHARGED => 'archived',
                    IncubatorReservation::STATUS_PENDING => 'pending',
                    default => 'all',
                };
            } elseif ($request->filled('search')) {
                $currentView = 'all';
            } else {
                $currentView = 'active';
            }
        }

        if ($currentView === 'archived' && ! $isAdmin) {
            if (! $user->can('view nicu archive') && ! $user->can('view incubator reservations') && ! $user->hasRole(['doctor', 'nurse', 'nicu_staff', 'nicu_doctor', 'nicu_nurse'])) {
                abort(403, 'غير مصرح لك بالوصول لأرشيف وسجلات الخدج المخرجين');
            }
        }

        // تطبيق فلترة الحالة أو الفلترة الافتراضية للتبويب
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        } elseif (! $request->filled('status')) {
            if ($currentView === 'active') {
                $query->where('status', IncubatorReservation::STATUS_ADMITTED);
            } elseif ($currentView === 'archived') {
                $query->where('status', IncubatorReservation::STATUS_DISCHARGED);
            } elseif ($currentView === 'pending') {
                $query->where('status', IncubatorReservation::STATUS_PENDING);
            }
        }

        // فلترة باقة الخدمة (Service Filter)
        if ($request->filled('nicu_service_id') && $request->nicu_service_id !== 'all') {
            $query->where('nicu_service_id', $request->nicu_service_id);
        }

        // فلترة نوع الحاضنة (Incubator Type)
        if ($request->filled('incubator_type') && $request->incubator_type !== 'all') {
            $query->whereHas('incubator', function ($iq) use ($request) {
                $iq->where('incubator_type', $request->incubator_type);
            });
        }

        // فلترة التواريخ (Date Filter)
        if ($request->filled('date_from')) {
            $query->whereDate('admission_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('admission_date', '<=', $request->date_to);
        }

        // الترتيب: النشطون أولاً ثم الانتظار ثم المخرجين ثم الملغي، ثم الأحدث
        $reservations = $query->orderByRaw("CASE status WHEN 'admitted' THEN 1 WHEN 'pending' THEN 2 WHEN 'transferred' THEN 3 WHEN 'discharged' THEN 4 ELSE 5 END")
            ->latest('admission_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        // إحصائيات سريعة للرأس
        $kpis = [
            'total' => IncubatorReservation::count(),
            'admitted' => IncubatorReservation::where('status', IncubatorReservation::STATUS_ADMITTED)->count(),
            'discharged' => IncubatorReservation::where('status', IncubatorReservation::STATUS_DISCHARGED)->count(),
            'discharged_month' => IncubatorReservation::where('status', IncubatorReservation::STATUS_DISCHARGED)
                ->whereMonth('discharge_date', now()->month)
                ->whereYear('discharge_date', now()->year)
                ->count(),
            'pending' => IncubatorReservation::where('status', IncubatorReservation::STATUS_PENDING)->count(),
        ];

        $services = NicuService::active()->orderBy('name')->get();
        $healthInsuranceCategories = HealthInsuranceCategory::where('is_active', true)->orderBy('sort_order')->get();

        return view('nicu.reservations.index', compact('reservations', 'kpis', 'services', 'currentView', 'healthInsuranceCategories'));
    }

    /**
     * ملف الطفل والمركز السريري للحاضنة
     */
    public function show(IncubatorReservation $reservation)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);

        if (! $isAdmin && (! $user || (! $user->can('view incubator reservations') && ! $user->hasRole(['doctor', 'nurse', 'nicu_staff', 'nicu_doctor', 'nicu_nurse'])))) {
            abort(403, 'غير مصرح لك بالوصول لملف الطفل وقسم الخدج والحاضنات');
        }

        $reservation->load([
            'patient.user',
            'incubator.room',
            'nicuService',
            'doctor.user',
            'serviceLogs.nicuService',
            'serviceLogs.switchedByUser',
            'vitals.nurse',
            'consultations.internalDoctor.user',
            'consultations.requestedByUser',
            'medicalOrders.orderedByUser',
            'medicalOrders.processedByUser',
            'medicalOrders.stoppedByUser',
            'medicationAdministrations.nurse',
            'medicalRequests.labResults',
            'medicalRequests.payments',
            'labResults',
            'careSchedules.creator',
            'attachments.uploader',
            'admissionConsentAttachment.uploader',
            'doctorNotes.doctor',
            'stockMovements.batch.product',
            'stockMovements.user',
            'admissionInfoUpdatedBy',
        ]);

        $stayDetails = $this->billingService->calculateStayDetails($reservation);
        $nicuServices = NicuService::active()->get();
        $doctors = Doctor::with('user')->get();

        // جلب قائمة التحاليل والأشعة والأدوية لمحاكاة محطة عمل الطبيب
        $labTests = LabTest::where('is_active', true)
            ->orderBy('name')
            ->get();

        $radiologyTypes = RadiologyType::where('is_active', true)
            ->orderBy('name')
            ->get();

        $medicines = Medicine::where('is_active', true)
            ->select('id', 'name', 'dosage_form', 'strength')
            ->orderBy('name')
            ->get();

        // جلب باقات ومجموعات التحاليل الخاصة بقسم الخدج والحاضنات حصراً (department = 'nicu')
        $user = Auth::user();
        $labTestGroups = collect();
        if ($user) {
            $doctorUserId = $reservation->doctor?->user_id;

            $labTestGroups = UserLabTestGroup::with('labTests')
                ->where('department', 'nicu')
                ->where(function ($q) use ($user, $doctorUserId) {
                    $q->where('is_public', true)
                        ->orWhere('user_id', $user->id);
                    if ($doctorUserId && $doctorUserId !== $user->id) {
                        $q->orWhere('user_id', $doctorUserId);
                    }
                })
                ->orderBy('name')
                ->get();

            // في حال عدم وجود باقات خاصة، نجلب أي باقات عامة معرفة للخدج
            if ($labTestGroups->isEmpty()) {
                $labTestGroups = UserLabTestGroup::with('labTests')
                    ->where('department', 'nicu')
                    ->orderBy('name')
                    ->get();
            }
        }

        $milkTypes = NicuMilkType::active()->get();

        // دليل الأدوية المضافة والمعتمدة داخل قسم الخدج
        $nicuCustomMedicines = NicuCustomMedicine::active()
            ->orderByDesc('usage_count')
            ->orderBy('name')
            ->get();

        // باقات الأدوية السريعة والمفضلات الخاصة بقسم الخدج (عامة للقسم + خاصة بالطبيب/المقيم)
        $nicuMedicineGroups = collect();
        if ($user) {
            $nicuMedicineGroups = UserMedicineGroup::with(['medicines', 'customItems'])
                ->where('department', 'nicu')
                ->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                        ->orWhere('is_public', true);
                })
                ->orderByDesc('is_starred')
                ->orderByDesc('usage_count')
                ->orderByDesc('is_public')
                ->orderBy('name')
                ->get();
        }

        // موقع مخزن الخدج الفرعي والمستلزمات المتوفرة فيه (يحترم location_id الخاص بالمستخدم أولاً ثم المعتمد ديناميكياً)
        $nicuStoreLocation = Location::resolveNicuStoreForUser(Auth::user(), false);

        $nicuStockBatches = collect();
        if ($nicuStoreLocation) {
            $nicuStockBatches = StockBatch::with('product')
                ->where('location_id', $nicuStoreLocation->id)
                ->where('current_qty', '>', 0)
                ->orderBy('expiry_date')
                ->get();
        }

        $healthInsuranceCategories = HealthInsuranceCategory::where('is_active', true)->orderBy('sort_order')->get();

        return view('nicu.show', compact(
            'reservation',
            'stayDetails',
            'nicuServices',
            'doctors',
            'labTests',
            'labTestGroups',
            'radiologyTypes',
            'medicines',
            'milkTypes',
            'nicuCustomMedicines',
            'nicuMedicineGroups',
            'nicuStoreLocation',
            'nicuStockBatches',
            'healthInsuranceCategories'
        ));
    }

    /**
     * إعادة التوجيه مع الحفاظ على التبويب والتبويب الفرعي النشط
     */
    protected function redirectBackWithActiveState(?Request $request = null, ?string $defaultTab = null, ?string $defaultPill = null)
    {
        $req = $request ?: request();
        $tab = $req->input('_active_tab', $defaultTab);
        $pill = $req->input('_active_pill', $defaultPill);

        $redirect = redirect()->back();

        if ($tab) {
            $redirect->with('active_tab', $tab);
        }
        if ($pill) {
            $redirect->with('active_pill', $pill);
        }

        return $redirect;
    }

    /**
     * حفظ وتثبيت وتعديل البيانات السريرية للولادة (عمر الحمل ووزن الدخول)
     */
    public function updateClinicalProfile(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['edit nicu clinical profile', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'servicePane')
                ->with('error', '⛔ تم تسجيل الخروج الطبي للطفل وأرشفة إضبارته. لا يمكن تعديل بيانات الولادة وعمر الحمل.');
        }

        $validated = $request->validate([
            'birth_weight' => 'nullable|integer|min:300|max:10000',
            'gestational_age' => 'nullable|string|max:50',
        ]);

        if (empty($reservation->current_weight) && ! empty($validated['birth_weight'])) {
            $validated['current_weight'] = $validated['birth_weight'];
        }

        $reservation->update($validated);

        if ($reservation->is_insured) {
            $this->billingService->calculateStayDetails($reservation);
        }

        return $this->redirectBackWithActiveState($request, 'servicePane')
            ->with('success', 'تم حفظ وتثبيت البيانات السريرية للطفل (عمر الحمل ووزن الدخول) بنجاح.');
    }

    /**
     * حفظ وتحديث معلومات الدخول والتاريخ المرضي للطفل والأم
     */
    public function updateAdmissionHistory(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['manage nicu admission history'], ['nicu_doctor', 'doctor', 'resident']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'servicePane')
                ->with('error', '⛔ تم تسجيل الخروج الطبي للطفل وأرشفة إضبارته. لا يمكن تعديل معلومات الدخول والتاريخ المرضي.');
        }

        $validated = $request->validate([
            'admission_reason' => 'nullable|string|max:5000',
            'medical_history' => 'nullable|string|max:5000',
            'maternal_history' => 'nullable|string|max:5000',
        ]);

        $reservation->update([
            'admission_reason' => $validated['admission_reason'] ?? null,
            'medical_history' => $validated['medical_history'] ?? null,
            'maternal_history' => $validated['maternal_history'] ?? null,
            'admission_info_updated_by' => Auth::id(),
            'admission_info_updated_at' => now(),
        ]);

        return $this->redirectBackWithActiveState($request, 'servicePane')
            ->with('success', 'تم حفظ وتوثيق معلومات الدخول والتاريخ المرضي بنجاح.');
    }

    /**
     * تحويل أو تعديل نوع التأمين والضمان لحجز الخدج
     */
    public function convertInsurance(Request $request, IncubatorReservation $reservation)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('convert nicu insurance'))) {
            abort(403, 'ليس لديك صلاحية تحويل أو تعديل تأمين الخدج.');
        }

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'servicePane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن تعديل بيانات التأمين.');
        }

        $validated = $request->validate([
            'insurance_type' => 'required|in:none,hi,moi,health_insurance',
            'policy_category' => 'nullable|string|max:50',
            'insurance_card_no' => 'nullable|string|max:100',
            'moi_insurance_card_no' => 'nullable|string|max:100',
            'encounter_number' => 'nullable|string|max:100',
            'moi_copay_percentage' => 'nullable|in:0,15',
            'custom_copay_percentage' => 'nullable|numeric|min:0|max:100',
            'conversion_scope' => 'required|in:retroactive,from_now',
            'notes' => 'nullable|string|max:1000',
        ]);

        $cardNo = $validated['insurance_card_no'] ?? null;
        if (empty($cardNo) && ! empty($validated['moi_insurance_card_no'])) {
            $cardNo = $validated['moi_insurance_card_no'];
        }

        $this->billingService->convertInsurance(
            $reservation,
            $validated['insurance_type'],
            $validated['policy_category'] ?? null,
            $cardNo,
            $validated['encounter_number'] ?? null,
            $validated['conversion_scope'],
            $validated['notes'] ?? null,
            Auth::id(),
            isset($validated['moi_copay_percentage']) && $validated['moi_copay_percentage'] !== null ? (float) $validated['moi_copay_percentage'] : null,
            isset($validated['custom_copay_percentage']) && $validated['custom_copay_percentage'] !== null && $validated['custom_copay_percentage'] !== '' ? (float) $validated['custom_copay_percentage'] : null
        );

        if ($validated['insurance_type'] === 'none') {
            $msg = 'تم تحويل حالة الطفل إلى نقدي (كاش) بنجاح وتحديث كشف الحساب والكاشير.';
        } elseif ($validated['insurance_type'] === 'moi') {
            $msg = 'تم تحويل حالة الطفل إلى ضمان قوى الأمن الداخلي بنجاح وتحديث تسعيرة الباقات ونسبة التحمل والكاشير.';
        } else {
            $msg = 'تم تحويل حالة الطفل إلى الضمان الصحي بنجاح وتحديث أسعار الباقات وحصة المريض في الكاشير.';
        }

        return $this->redirectBackWithActiveState($request, 'servicePane')->with('success', $msg);
    }

    /**
     * تبديل الخدمة السريرية للطفل عند 12:00 ظهراً
     */
    public function switchService(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['switch nicu services', 'manage nicu services', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'servicePane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن تبديل الباقة السريرية.');
        }

        $request->validate([
            'nicu_service_id' => 'required|exists:nicu_services,id',
            'reason' => 'nullable|string|max:500',
        ]);

        $newService = NicuService::findOrFail($request->nicu_service_id);
        $this->billingService->switchService($reservation, $newService, $request->reason, Auth::id());

        return $this->redirectBackWithActiveState($request, 'servicePane')->with('success', 'تم تبديل الخدمة السريرية إلى: '.$newService->name.' بنجاح.');
    }

    /**
     * تعديل سجل خدمة مفتوح
     */
    public function updateServiceLog(Request $request, IncubatorReservation $reservation, NicuServiceLog $serviceLog)
    {
        $this->authorizeNicuAction(['switch nicu services', 'manage nicu services', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'servicePane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن تعديل باقات الخدمة.');
        }

        if ($serviceLog->reservation_id !== $reservation->id) {
            abort(403, 'السجل لا ينتمي لهذا الحجز');
        }

        $request->validate([
            'nicu_service_id' => 'required|exists:nicu_services,id',
            'reason' => 'nullable|string|max:500',
        ]);

        $newService = NicuService::findOrFail($request->nicu_service_id);

        $serviceLog->update([
            'nicu_service_id' => $newService->id,
            'daily_fee' => $newService->daily_fee,
            'total_cost' => ($serviceLog->days_count ?: 1) * (float) $newService->daily_fee,
            'reason_for_switch' => $request->reason ?: $serviceLog->reason_for_switch,
            'switched_by' => Auth::id(),
            'notes' => 'تم تعديل السجل يدوياً من محطة الرعاية.',
        ]);

        if (is_null($serviceLog->end_time)) {
            $reservation->update(['nicu_service_id' => $newService->id]);
        }

        return $this->redirectBackWithActiveState($request, 'servicePane')->with('success', 'تم تعديل باقة الخدمة السريرية بنجاح.');
    }

    /**
     * حذف سجل تبديل والتراجع عنه
     */
    public function destroyServiceLog(IncubatorReservation $reservation, NicuServiceLog $serviceLog)
    {
        $this->authorizeNicuAction(['switch nicu services', 'manage nicu services', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState(null, 'servicePane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن حذف أو تعديل باقات الخدمة.');
        }

        if ($serviceLog->reservation_id !== $reservation->id) {
            abort(403, 'السجل لا ينتمي لهذا الحجز');
        }

        // إذا كان هناك سجل سابق، نعيد فتحه ونستعيد الخدمة
        $previousLog = $reservation->serviceLogs()
            ->where('id', '<', $serviceLog->id)
            ->latest('id')
            ->first();

        $serviceLog->delete();

        if ($previousLog) {
            $previousLog->update([
                'end_time' => null,
            ]);
            $reservation->update([
                'nicu_service_id' => $previousLog->nicu_service_id,
            ]);
        }

        return $this->redirectBackWithActiveState(null, 'servicePane')->with('success', 'تم التراجع عن التبديل وحذف السجل بنجاح.');
    }

    /**
     * تسجيل العلامات الحيوية والوزن والرضاعة والملاحظات السريرية الواسعة
     */
    public function storeVitals(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(
            ['record nicu vitals', 'manage nicu nursing', 'manage nicu clinical', 'manage nicu doctor notes'],
            ['nicu_nurse', 'nurse', 'nicu_doctor', 'doctor', 'resident', 'nicu_staff']
        );

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'vitalsPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن توثيق علامات حيوية أو ملاحظات جديدة.');
        }

        $saveMode = $request->input('save_mode', 'full');

        if ($saveMode === 'note_only') {
            $validated = $request->validate([
                'clinical_notes' => 'required|string|max:5000',
                'pin_as_doctor_note' => 'nullable|boolean',
            ], [
                'clinical_notes.required' => 'يرجى كتابة نص الملاحظة السريرية قبل الضغط على زر الحفظ.',
            ]);

            NicuVital::create([
                'reservation_id' => $reservation->id,
                'nurse_id' => Auth::id(),
                'recorded_at' => now(),
                'clinical_notes' => $validated['clinical_notes'],
            ]);

            if ($request->boolean('pin_as_doctor_note')) {
                NicuDoctorNote::create([
                    'incubator_reservation_id' => $reservation->id,
                    'doctor_id' => Auth::id(),
                    'doctor_name' => Auth::user()?->name,
                    'content' => $validated['clinical_notes'],
                    'is_urgent' => false,
                    'is_pinned' => true,
                ]);
            }

            return $this->redirectBackWithActiveState($request, 'vitalsPane')
                ->with('success', 'تم حفظ الملاحظة السريرية في سجل القراءات بنجاح.');
        }

        $validated = $request->validate([
            'temperature' => 'nullable|numeric|between:30,45',
            'incubator_temperature' => 'nullable|numeric|between:25,42',
            'heart_rate' => 'nullable|integer|between:40,250',
            'respiratory_rate' => 'nullable|integer|between:10,120',
            'spo2' => 'nullable|integer|between:50,100',
            'blood_pressure' => 'nullable|string|max:30',
            'weight' => 'nullable|integer|min:300|max:10000',
            'feeding_type' => 'nullable|string|max:100',
            'feeding_amount_ml' => 'nullable|numeric|min:0',
            'feeding_notes' => 'nullable|string|max:500',
            'clinical_notes' => 'nullable|string|max:5000',
        ]);

        if (empty($validated['feeding_notes']) && ! empty($validated['clinical_notes'])) {
            $validated['feeding_notes'] = Str::limit($validated['clinical_notes'], 240);
        }

        $validated['reservation_id'] = $reservation->id;
        $validated['nurse_id'] = Auth::id();
        $validated['recorded_at'] = now();

        NicuVital::create($validated);

        if ($request->boolean('pin_as_doctor_note') && ! empty($validated['clinical_notes'])) {
            NicuDoctorNote::create([
                'incubator_reservation_id' => $reservation->id,
                'doctor_id' => Auth::id(),
                'doctor_name' => Auth::user()?->name,
                'content' => $validated['clinical_notes'],
                'is_urgent' => false,
                'is_pinned' => true,
            ]);
        }

        if (! empty($validated['weight'])) {
            $reservation->update(['current_weight' => $validated['weight']]);
        }

        // تحديث جدول الرضاعة النشط وموعد الوجبة القادمة تلقائياً إن وُجدت رضعة
        if ($request->filled('feeding_amount_ml') && (float) $request->feeding_amount_ml > 0) {
            $activeFeeding = $reservation->careSchedules()
                ->where('type', 'feeding')
                ->where('is_active', true)
                ->first();

            if ($activeFeeding) {
                $activeFeeding->update([
                    'last_administered_at' => now(),
                    'next_due_at' => now()->addHours($activeFeeding->interval_hours),
                ]);
            }
        }

        return $this->redirectBackWithActiveState($request, 'vitalsPane')->with('success', 'تم توثيق العلامات الحيوية والملاحظات السريرية بنجاح.');
    }

    /**
     * طلب استشارة طبيب (داخلية / خارجية)
     */
    public function storeConsultation(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['manage nicu consultations', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'consultationsPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن طلب استشارة طبية.');
        }

        $validated = $request->validate([
            'consultation_type' => 'required|in:internal,external',
            'doctor_id' => 'nullable|required_if:consultation_type,internal|exists:doctors,id',
            'external_doctor_name' => 'nullable|required_if:consultation_type,external|string|max:200',
            'specialty' => 'nullable|required_if:consultation_type,external|string|max:150',
            'fee' => 'required|numeric|min:0',
            'reason' => 'required|string|max:1000',
        ]);

        // في الاستشارة الداخلية يتم اعتماد التخصص الدقيق للطبيب تلقائياً من بياناته المسجلة
        if ($validated['consultation_type'] === 'internal' && ! empty($validated['doctor_id'])) {
            if (empty($validated['specialty'])) {
                $doc = Doctor::find($validated['doctor_id']);
                $validated['specialty'] = $doc?->specialization ?? 'أخصائي استشاري';
            }
        }

        $validated['reservation_id'] = $reservation->id;
        $validated['requested_by'] = Auth::id();
        $validated['status'] = NicuConsultation::STATUS_REQUESTED;

        NicuConsultation::create($validated);

        return $this->redirectBackWithActiveState($request, 'consultationsPane')->with('success', 'تم إرسال طلب الاستشارة الطبية بنجاح.');
    }

    /**
     * إكمال استشارة وتدوين التقرير
     */
    public function completeConsultation(Request $request, NicuConsultation $consultation)
    {
        $this->authorizeNicuAction(['manage nicu consultations', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        $validated = $request->validate([
            'findings' => 'required|string',
            'recommendations' => 'nullable|string',
        ]);

        $consultation->update([
            'findings' => $validated['findings'],
            'recommendations' => $validated['recommendations'] ?? null,
            'status' => NicuConsultation::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        return $this->redirectBackWithActiveState($request, 'consultationsPane')->with('success', 'تم توثيق فحص وتوصيات الاستشارة الطبية بنجاح.');
    }

    /**
     * إصدار طلب فحص مخبري، أشعة، أو علاج
     */
    public function storeMedicalOrder(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['order nicu lab tests', 'order nicu radiology', 'manage nicu prescriptions', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'vitalsPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن طلب إجراءات طبية.');
        }

        $validated = $request->validate([
            'order_type' => 'required|in:lab,radiology,medication',
            'item_name' => 'required|string|max:255',
            'price' => 'nullable|numeric|min:0',
            'priority' => 'required|in:normal,urgent,stat',
            'instructions' => 'nullable|string|max:500',
        ]);

        $validated['reservation_id'] = $reservation->id;
        $validated['ordered_by'] = Auth::id();
        $validated['ordered_at'] = now();
        $validated['price'] = $validated['price'] ?? 0;
        $validated['status'] = NicuMedicalOrder::STATUS_PENDING;

        NicuMedicalOrder::create($validated);

        $defaultTab = match ($validated['order_type']) {
            'lab' => 'labPane',
            'radiology' => 'radiologyPane',
            'medication' => 'prescriptionsPane',
            default => 'vitalsPane',
        };

        return $this->redirectBackWithActiveState($request, $defaultTab)->with('success', 'تم إرسال الطلب الطبي لقسم المعني بنجاح.');
    }

    /**
     * إكمال طلب طبي وتدوين النتيجة
     */
    public function completeMedicalOrder(Request $request, NicuMedicalOrder $order)
    {
        $this->authorizeNicuAction(['order nicu lab tests', 'order nicu radiology', 'manage nicu prescriptions', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);
        $validated = $request->validate([
            'result' => 'required|string',
            'unit' => 'nullable|string|max:50',
            'reference_range' => 'nullable|string|max:100',
            'result_status' => 'nullable|in:normal,high,low,abnormal',
            'technician_notes' => 'nullable|string|max:1000',
            'price' => 'nullable|numeric|min:0',
        ]);

        $order->update([
            'result' => $validated['result'],
            'unit' => $validated['unit'] ?? $order->unit,
            'reference_range' => $validated['reference_range'] ?? $order->reference_range,
            'result_status' => $validated['result_status'] ?? ($order->result_status ?: 'normal'),
            'technician_notes' => $validated['technician_notes'] ?? $order->technician_notes,
            'price' => $validated['price'] ?? $order->price,
            'status' => NicuMedicalOrder::STATUS_COMPLETED,
            'processed_by' => Auth::id(),
            'completed_at' => now(),
        ]);

        $defaultTab = match ($order->order_type) {
            'lab' => 'labPane',
            'radiology' => 'radiologyPane',
            'medication' => 'prescriptionsPane',
            default => 'vitalsPane',
        };

        return $this->redirectBackWithActiveState($request, $defaultTab)->with('success', 'تم توثيق نتيجة الطلب الطبي بنجاح.');
    }

    /**
     * طلب فحوصات مخبرية للطفل بنمط محطة الطبيب
     */
    public function storeLabOrder(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['order nicu lab tests', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'labPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن طلب تحاليل مخبرية.');
        }

        $request->validate([
            'tests' => 'nullable|array',
            'tests.*' => 'string',
            'item_name' => 'nullable|string|max:255',
            'priority' => 'required|in:normal,urgent,stat',
            'instructions' => 'nullable|string|max:1000',
            'doctor_notes' => 'nullable|string|max:1000',
        ]);

        $docNotes = $request->input('doctor_notes') ?? $request->input('instructions');

        $testsToCreate = collect();
        if ($request->filled('tests') && is_array($request->tests)) {
            foreach ($request->tests as $t) {
                if (trim($t) !== '') {
                    $testsToCreate->push(trim($t));
                }
            }
        } elseif ($request->filled('item_name')) {
            $testsToCreate->push(trim($request->item_name));
        }

        if ($testsToCreate->isEmpty()) {
            return $this->redirectBackWithActiveState($request, 'labPane')->with('error', 'يرجى اختيار أو كتابة فحص مخبري واحد على الأقل.');
        }

        // جلب أسعار ومطابقة التحاليل تلقائياً إن وجدت
        $existingTests = LabTest::whereIn('name', $testsToCreate->all())
            ->orWhereIn('code', $testsToCreate->all())
            ->orWhereIn('id', $testsToCreate->all())
            ->with('references')
            ->get()
            ->keyBy(fn ($item) => strtolower($item->name));

        $testNames = [];
        $testIds = [];
        $totalPrice = 0;
        $orderItemsData = [];

        foreach ($testsToCreate as $testName) {
            $matchedTest = $existingTests->get(strtolower($testName));
            $price = 0;
            $unit = null;
            $refRange = null;

            if ($matchedTest) {
                if ($reservation->is_insured && $matchedTest->is_hi_active && $matchedTest->hi_price > 0) {
                    $price = (float) $matchedTest->hi_price;
                } else {
                    $price = (float) $matchedTest->price;
                }
                $unit = $matchedTest->unit;
                $refObj = $matchedTest->references->first();
                $refRange = $refObj ? ($refObj->range_display ?: ($refObj->ref_min.' - '.$refObj->ref_max)) : null;
                $testIds[] = $matchedTest->id;
                $testNames[] = $matchedTest->name;
            } else {
                $testNames[] = $testName;
            }

            $totalPrice += $price;

            $orderItemsData[] = [
                'name' => $matchedTest ? $matchedTest->name : $testName,
                'lab_test_id' => $matchedTest?->id,
                'price' => $price,
                'unit' => $unit,
                'ref_range' => $refRange,
            ];
        }

        // 1. إنشاء الطلب الطبي المركزي الموحد في جدول requests (مطابق لطلب الطبيب الاستشاري)
        $medReq = MedicalRequest::create([
            'incubator_reservation_id' => $reservation->id,
            'visit_id' => null,
            'type' => 'lab',
            'subtype' => null,
            'description' => 'تحاليل خديج: '.implode(', ', $testNames),
            'details' => [
                'tests' => $testNames,
                'lab_test_ids' => $testIds,
                'priority' => $request->priority,
                'doctor_notes' => $docNotes,
                'total_amount' => $totalPrice,
                'incubator_reservation_id' => $reservation->id,
            ],
            'status' => 'pending',
            'payment_status' => 'pending',
            'insurance_type' => $reservation->insurance_type ?? 'none',
            'requested_by' => Auth::id(),
        ]);

        // 2. إنشاء السجلات التوافقية في nicu_medical_orders
        $groupId = 'REQ-'.$medReq->id;
        foreach ($orderItemsData as $item) {
            NicuMedicalOrder::create([
                'reservation_id' => $reservation->id,
                'order_type' => NicuMedicalOrder::TYPE_LAB,
                'item_name' => $item['name'],
                'lab_test_id' => $item['lab_test_id'],
                'price' => $item['price'],
                'priority' => $request->priority,
                'instructions' => $docNotes,
                'order_group_id' => $groupId,
                'unit' => $item['unit'],
                'reference_range' => $item['ref_range'],
                'status' => NicuMedicalOrder::STATUS_PENDING,
                'ordered_by' => Auth::id(),
                'ordered_at' => now(),
            ]);
        }

        return $this->redirectBackWithActiveState($request, 'labPane')->with('success', 'تم إرسال طلب الفحوصات المخبرية ('.count($testNames)." فحص) لقسم التحاليل المركزي بنجاح (طلب #{$medReq->id}).");
    }

    /**
     * طلب فحوصات شعاعية وسونار للطفل بنمط محطة الطبيب
     */
    public function storeRadiologyOrder(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['order nicu radiology', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'radiologyPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن طلب فحوصات أشعة.');
        }

        $request->validate([
            'radiology_types' => 'nullable|array',
            'radiology_types.*' => 'string',
            'item_name' => 'nullable|string|max:255',
            'priority' => 'required|in:normal,urgent,stat',
            'instructions' => 'nullable|string|max:1000',
            'doctor_notes' => 'nullable|string|max:1000',
        ]);

        $docNotes = $request->input('doctor_notes') ?? $request->input('instructions');

        $examsToCreate = collect();
        if ($request->filled('radiology_types') && is_array($request->radiology_types)) {
            foreach ($request->radiology_types as $r) {
                if (trim($r) !== '') {
                    $examsToCreate->push(trim($r));
                }
            }
        } elseif ($request->filled('item_name')) {
            $examsToCreate->push(trim($request->item_name));
        }

        if ($examsToCreate->isEmpty()) {
            return $this->redirectBackWithActiveState($request, 'radiologyPane')->with('error', 'يرجى اختيار أو كتابة فحص شعاعي واحد على الأقل.');
        }

        $existingRad = RadiologyType::whereIn('name', $examsToCreate->all())
            ->orWhereIn('id', $examsToCreate->all())
            ->get()
            ->keyBy(fn ($item) => strtolower($item->name));

        $radNames = [];
        $radTypeIds = [];
        $totalPrice = 0;
        $orderItemsData = [];
        $detectedSubtype = 'general';

        foreach ($examsToCreate as $examIdentifier) {
            $matchedRad = is_numeric($examIdentifier)
                ? RadiologyType::find($examIdentifier)
                : $existingRad->get(strtolower($examIdentifier));

            $examName = $matchedRad ? $matchedRad->name : $examIdentifier;
            $price = 0;
            if ($matchedRad) {
                if ($reservation->is_insured && $matchedRad->is_hi_active && $matchedRad->hi_price > 0) {
                    $price = (float) $matchedRad->hi_price;
                } else {
                    $price = (float) $matchedRad->price;
                }
                $radTypeIds[] = $matchedRad->id;
                $radNames[] = $matchedRad->name;

                // كشف الفئة الفرعية (سونار، إيكو، رنين، مفراس، أشعة)
                $cat = mb_strtolower(trim($matchedRad->main_category ?? ''));
                $sub = mb_strtolower(trim($matchedRad->subcategory ?? ''));
                $nm = mb_strtolower(trim($matchedRad->name ?? ''));
                if (str_contains($cat, 'سونار') || str_contains($sub, 'سونار') || str_contains($nm, 'سونار') || str_contains($nm, 'sonar') || str_contains($nm, 'ultrasound')) {
                    $detectedSubtype = 'ultrasound';
                } elseif (str_contains($cat, 'إيكو') || str_contains($sub, 'إيكو') || str_contains($nm, 'إيكو') || str_contains($nm, 'echo')) {
                    $detectedSubtype = 'echo';
                } elseif (str_contains($cat, 'رنين') || str_contains($sub, 'رنين') || str_contains($nm, 'رنين') || str_contains($nm, 'mri')) {
                    $detectedSubtype = 'mri';
                } elseif (str_contains($cat, 'مفراس') || str_contains($sub, 'مفراس') || str_contains($nm, 'مفراس') || str_contains($nm, 'ct')) {
                    $detectedSubtype = 'ct';
                }
            } else {
                $radNames[] = $examName;
            }

            $totalPrice += $price;

            $orderItemsData[] = [
                'name' => $examName,
                'radiology_type_id' => $matchedRad?->id,
                'price' => $price,
            ];
        }

        // 1. إنشاء الطلب المركزي الموحد في جدول requests
        $medReq = MedicalRequest::create([
            'incubator_reservation_id' => $reservation->id,
            'visit_id' => null,
            'type' => 'radiology',
            'subtype' => $detectedSubtype,
            'description' => 'طلب أشعة وسونار خديج: '.implode(', ', $radNames),
            'details' => [
                'radiology_types' => $radTypeIds,
                'radiology_type_ids' => $radTypeIds,
                'radiology_names' => $radNames,
                'priority' => $request->priority,
                'doctor_notes' => $docNotes,
                'total_amount' => $totalPrice,
                'incubator_reservation_id' => $reservation->id,
            ],
            'status' => 'pending',
            'payment_status' => 'pending',
            'insurance_type' => $reservation->insurance_type ?? 'none',
            'requested_by' => Auth::id(),
        ]);

        // 2. إنشاء السجلات التوافقية في nicu_medical_orders
        $groupId = 'REQ-'.$medReq->id;
        foreach ($orderItemsData as $item) {
            NicuMedicalOrder::create([
                'reservation_id' => $reservation->id,
                'order_type' => NicuMedicalOrder::TYPE_RADIOLOGY,
                'item_name' => $item['name'],
                'radiology_type_id' => $item['radiology_type_id'],
                'price' => $item['price'],
                'priority' => $request->priority,
                'instructions' => $docNotes,
                'order_group_id' => $groupId,
                'status' => NicuMedicalOrder::STATUS_PENDING,
                'ordered_by' => Auth::id(),
                'ordered_at' => now(),
            ]);
        }

        return $this->redirectBackWithActiveState($request, 'radiologyPane')->with('success', 'تم إرسال طلب الفحص الشعاعي ('.count($radNames)." فحص) لقسم الأشعة والتصوير الطبي بنجاح (طلب #{$medReq->id}).");
    }

    /**
     * إلغاء طلب فحص مخبري أو شعاعي من قسم الخدج
     */
    public function cancelRequest(Request $httpRequest, IncubatorReservation $reservation, MedicalRequest $request)
    {
        $this->authorizeNicuAction(['manage nicu clinical', 'order nicu lab tests', 'order nicu radiology'], ['nicu_doctor', 'doctor', 'nicu_nurse']);

        $activePane = $request->type === 'radiology' ? 'radiologyPane' : 'labPane';

        if ($request->incubator_reservation_id !== $reservation->id) {
            abort(404, 'الطلب المطلوب لا يخص هذا الحجز.');
        }

        // فحص هل الفحص مكتمل أو تم إدخال نتائج/تقرير
        $hasLabResults = $request->labResults()->whereNotNull('value')->where('value', '!=', '')->exists();
        $hasRadResults = ! empty($request->result) && $request->result !== '[]' && $request->result !== '{}';
        if ($request->status === 'completed' || $hasLabResults || $hasRadResults) {
            return $this->redirectBackWithActiveState($httpRequest, $activePane)
                ->with('error', '⛔ لا يمكن إلغاء الطلب لأنه مكتمل أو تم إدخال نتائجه بالفعل.');
        }

        if ($request->status === 'cancelled') {
            return $this->redirectBackWithActiveState($httpRequest, $activePane)
                ->with('info', 'الطلب ملغي بالفعل.');
        }

        $user = Auth::user();
        $cancelReason = trim($httpRequest->input('cancel_reason', 'إلغاء الطلب من قسم الخدج'));
        $wasPaid = ($request->payment_status === 'paid');

        $details = is_string($request->details) ? (json_decode($request->details, true) ?: []) : ($request->details ?? []);
        $details['cancelled_at'] = now()->toDateTimeString();
        $details['cancelled_by'] = $user->id;
        $details['cancelled_by_name'] = $user->name;
        $details['cancel_reason'] = $cancelReason;
        $details['cancelled_from'] = 'nicu';
        $details['cancelled_after_payment'] = $wasPaid;

        $request->status = 'cancelled';
        $request->payment_status = 'cancelled';
        $request->details = $details;
        $request->save();

        // حذف أي مسودات نتائج غير معتمدة
        \App\Models\LabResult::where('request_id', $request->id)->delete();

        // تحديث أي طلبات تابعة للخدج nicu_medical_orders
        \App\Models\NicuMedicalOrder::where('order_group_id', 'REQ-'.$request->id)
            ->update([
                'status' => \App\Models\NicuMedicalOrder::STATUS_CANCELLED,
            ]);

        // تسجيل النشاط
        \App\Services\UserActivityLogger::log(
            action: 'cancel_nicu_medical_request',
            category: 'nicu',
            description: "إلغاء طلب {$request->type_text} للطفل: {$reservation->baby_name} - طلب #{$request->id} (السبب: {$cancelReason})",
            subject: $request,
            isSensitive: false,
            properties: [
                'cancel_reason' => $cancelReason,
                'was_paid' => $wasPaid,
            ]
        );

        $typeLabel = $request->type === 'radiology' ? 'الأشعة والتصوير' : 'التحاليل المخبرية';

        return $this->redirectBackWithActiveState($httpRequest, $activePane)
            ->with('success', "تم إلغاء طلب {$typeLabel} #{$request->id} بنجاح وإزالته من طابور الفحص والكاشير.");
    }

    /**
     * كتابة واعتماد الوصفة والعلاجات الدوائية للطفل
     */
    public function storePrescription(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['manage nicu prescriptions', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'prescriptionsPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن إضافة وصفات علاجية.');
        }

        $request->validate([
            'medications' => 'nullable|array',
            'medications.*.name' => 'required_with:medications|string|max:255',
            'medications.*.dose' => 'nullable|string|max:100',
            'medications.*.route' => 'nullable|string|max:50',
            'medications.*.frequency' => 'nullable|string|max:100',
            'medications.*.duration' => 'nullable|string|max:100',
            'medications.*.duration_days' => 'nullable|integer|min:1|max:365',
            'medications.*.started_at' => 'nullable|date',
            'medications.*.instructions' => 'nullable|string|max:500',
            // Or single direct item
            'item_name' => 'nullable|string|max:255',
            'dose' => 'nullable|string|max:100',
            'route' => 'nullable|string|max:50',
            'frequency' => 'nullable|string|max:100',
            'duration' => 'nullable|string|max:100',
            'duration_days' => 'nullable|integer|min:1|max:365',
            'started_at' => 'nullable|date',
            'instructions' => 'nullable|string|max:500',
            'price' => 'nullable|numeric|min:0',
        ]);

        $medsList = collect();
        if ($request->filled('medications') && is_array($request->medications)) {
            foreach ($request->medications as $m) {
                if (! empty($m['name'])) {
                    $medsList->push($m);
                }
            }
        } elseif ($request->filled('item_name')) {
            $medsList->push([
                'name' => $request->item_name,
                'dose' => $request->dose,
                'route' => $request->route,
                'frequency' => $request->frequency,
                'duration' => $request->duration,
                'duration_days' => $request->duration_days,
                'started_at' => $request->started_at,
                'instructions' => $request->instructions,
                'price' => $request->price ?? 0,
            ]);
        }

        if ($medsList->isEmpty()) {
            return $this->redirectBackWithActiveState($request, 'prescriptionsPane')->with('error', 'يرجى إدخال اسم الدواء أو العلاج المطلوب.');
        }

        $count = 0;
        foreach ($medsList as $med) {
            $medName = trim((string) $med['name']);
            $durationDays = ! empty($med['duration_days']) ? (int) $med['duration_days'] : null;
            if (! $durationDays && ! empty($med['duration']) && preg_match('/(\d+)/', (string) $med['duration'], $dMatch)) {
                $durationDays = max(1, min(365, (int) $dMatch[1]));
            }
            $startedAt = ! empty($med['started_at']) ? Carbon::parse($med['started_at']) : now();

            $instructionsFormatted = [];
            if (! empty($med['dose'])) {
                $instructionsFormatted[] = 'الجرعة: '.$med['dose'];
            }
            if (! empty($med['route'])) {
                $instructionsFormatted[] = 'طريقة الإعطاء: '.$med['route'];
            }
            if (! empty($med['frequency'])) {
                $instructionsFormatted[] = 'التكرار: '.$med['frequency'];
            }
            if ($durationDays) {
                $instructionsFormatted[] = "المدة: {$durationDays} يوم";
            } elseif (! empty($med['duration'])) {
                $instructionsFormatted[] = 'المدة: '.$med['duration'];
            }
            if (! empty($med['instructions'])) {
                $instructionsFormatted[] = 'ملاحظات: '.$med['instructions'];
            }

            NicuMedicalOrder::create([
                'reservation_id' => $reservation->id,
                'order_type' => NicuMedicalOrder::TYPE_MEDICATION,
                'item_name' => $medName,
                'price' => isset($med['price']) ? (float) $med['price'] : 0,
                'priority' => 'urgent',
                'instructions' => implode(' | ', $instructionsFormatted),
                'duration_days' => $durationDays,
                'status' => NicuMedicalOrder::STATUS_PENDING,
                'ordered_by' => Auth::id(),
                'ordered_at' => now(),
                'started_at' => $startedAt,
            ]);

            // حفظ تلقائي في دليل أدوية الخدج المضافة إذا لم يكن موجوداً في صيدلية المستشفى
            $existsInPharmacy = Medicine::whereRaw('LOWER(name) = ?', [mb_strtolower($medName)])->exists();
            if (! $existsInPharmacy) {
                $existingCustom = NicuCustomMedicine::whereRaw('LOWER(name) = ?', [mb_strtolower($medName)])->first();
                if ($existingCustom) {
                    $existingCustom->increment('usage_count');
                } else {
                    NicuCustomMedicine::create([
                        'name' => $medName,
                        'default_dose' => $med['dose'] ?? null,
                        'default_route' => $med['route'] ?? null,
                        'default_frequency' => $med['frequency'] ?? null,
                        'default_duration_days' => $durationDays,
                        'usage_count' => 1,
                        'is_active' => true,
                        'created_by' => Auth::id(),
                    ]);
                }
            }

            $count++;
        }

        return $this->redirectBackWithActiveState($request, 'prescriptionsPane')->with('success', "تم اعتماد {$count} علاج دوائي في الوصفة الطبية للطفل بنجاح.");
    }

    /**
     * إيقاف أو استئناف علاج دوائي موصوف وتثبيت عداد أيام الاستخدام
     */
    public function stopMedicalOrder(Request $request, NicuMedicalOrder $order)
    {
        $this->authorizeNicuAction(['manage nicu prescriptions', 'manage nicu clinical'], ['nicu_doctor', 'doctor', 'resident']);

        if ($order->stopped_at) {
            $order->update([
                'stopped_at' => null,
                'stopped_by' => null,
                'status' => NicuMedicalOrder::STATUS_PENDING,
            ]);
            $msg = "تم استئناف العلاج ({$order->item_name}) واستمرار عداد الأيام.";
        } else {
            $order->update([
                'stopped_at' => now(),
                'stopped_by' => Auth::id(),
                'status' => NicuMedicalOrder::STATUS_COMPLETED,
            ]);
            $msg = "تم إيقاف العلاج ({$order->item_name}) وتثبيت مدة الاستخدام عند {$order->therapy_day_label}.";
        }

        return $this->redirectBackWithActiveState($request, 'prescriptionsPane')->with('success', $msg);
    }

    /**
     * صرف مستلزم طبي للطفل من مخزن عهدة الخدج الفرعي (توثيق عهدة فقط بدون أثر مالي)
     */
    public function dispenseStoreItem(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(
            ['manage nicu store', 'manage nicu nursing', 'manage nicu clinical'],
            ['nicu_nurse', 'nicu_doctor', 'nicu_staff', 'nurse', 'doctor', 'resident']
        );

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'storeSuppliesPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن صرف مستلزمات مخزن جديدة.');
        }

        $validated = $request->validate([
            'batch_id' => 'required|exists:stock_batches,id',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:500',
        ], [
            'batch_id.required' => 'يرجى اختيار المادة من مخزن الخدج.',
            'quantity.required' => 'يرجى تحديد الكمية المصروفة.',
            'quantity.min' => 'الكمية المصروفة يجب أن تكون 1 على الأقل.',
        ]);

        $nicuLocation = Location::resolveNicuStoreForUser(Auth::user(), false);

        if (! $nicuLocation) {
            return $this->redirectBackWithActiveState($request, 'storeSuppliesPane')
                ->with('error', 'لم يتم العثور على مخزن فرعي معرف لقسم الخدج.');
        }

        try {
            DB::transaction(function () use ($validated, $reservation, $nicuLocation) {
                $batch = StockBatch::with('product')
                    ->where('id', $validated['batch_id'])
                    ->where('location_id', $nicuLocation->id)
                    ->lockForUpdate()
                    ->first();

                if (! $batch) {
                    throw new \Exception('الوجبة المحددة غير موجودة في عهدة مخزن الخدج.');
                }

                if ($batch->current_qty < $validated['quantity']) {
                    throw new \Exception("الكمية المطلوبة ({$validated['quantity']}) تتجاوز الرصيد المتوفر في مخزن الخدج ({$batch->current_qty}).");
                }

                $batch->decrement('current_qty', $validated['quantity']);

                $incubatorNumber = $reservation->incubator?->incubator_number ?? '—';
                $movementNotes = "صرف مستلزم لخديج: {$reservation->baby_title} (حاضنة: {$incubatorNumber}) - توثيق عهدة بدون أثر مالي";
                if (! empty($validated['notes'])) {
                    $movementNotes .= ' | '.$validated['notes'];
                }

                StockMovement::create([
                    'batch_id' => $batch->id,
                    'from_location_id' => $nicuLocation->id,
                    'to_location_id' => null,
                    'quantity' => $validated['quantity'],
                    'type' => 'issue_to_patient',
                    'user_id' => Auth::id(),
                    'incubator_reservation_id' => $reservation->id,
                    'notes' => $movementNotes,
                ]);
            });

            return $this->redirectBackWithActiveState($request, 'storeSuppliesPane')
                ->with('success', 'تم صرف المستلزم من عهدة مخزن الخدج وتوثيقه على ملف الطفل بنجاح (بدون أثر مالي).');
        } catch (\Exception $e) {
            return $this->redirectBackWithActiveState($request, 'storeSuppliesPane')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * تسجيل وتوثيق إعطاء وتطبيق العلاج للطفل في محطة التمريض (MAR)
     */
    public function storeMedicationAdministration(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['administer nicu medications', 'manage nicu nursing'], ['nicu_nurse', 'nurse']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'vitalsPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن توثيق إعطاء جرعات علاجية.');
        }

        $validated = $request->validate([
            'medication_name' => 'required|string|max:255',
            'route' => 'required|string|max:50',
            'dose' => 'required|string|max:100',
            'given_at' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        $validated['reservation_id'] = $reservation->id;
        $validated['nurse_id'] = Auth::id();
        $validated['given_at'] = $request->filled('given_at')
            ? Carbon::parse($request->given_at)
            : now();

        NicuMedicationAdministration::create($validated);

        // مطابقة وتحديث جدول العلاج النشط وموعد الجرعة القادمة تلقائياً
        $medName = trim($validated['medication_name']);
        $driver = DB::connection()->getDriverName();
        $matchedSchedule = $reservation->careSchedules()
            ->where('type', 'medication')
            ->where('is_active', true)
            ->where(function ($q) use ($medName, $driver) {
                $q->where('title', 'like', "%{$medName}%");
                if ($driver === 'sqlite') {
                    $q->orWhereRaw("? LIKE ('%' || title || '%')", [$medName]);
                } else {
                    $q->orWhereRaw("? LIKE CONCAT('%', title, '%')", [$medName]);
                }
            })
            ->first();

        if ($matchedSchedule) {
            $matchedSchedule->update([
                'last_administered_at' => $validated['given_at'],
                'next_due_at' => Carbon::parse($validated['given_at'])->addHours($matchedSchedule->interval_hours),
            ]);
        }

        return $this->redirectBackWithActiveState($request, 'vitalsPane')->with('success', 'تم توثيق إعطاء وتطبيق الجرعة العلاجية في سجل التمريض بنجاح.');
    }

    /**
     * طباعة الوصفة الطبية الرسمية للخديج (RX Print)
     */
    public function printPrescription(IncubatorReservation $reservation)
    {
        $reservation->load([
            'patient.user',
            'doctor.user',
            'incubator.room',
            'medicalOrders' => function ($q) {
                $q->where('order_type', NicuMedicalOrder::TYPE_MEDICATION)
                    ->where('status', '!=', NicuMedicalOrder::STATUS_CANCELLED);
            },
        ]);

        return view('nicu.print.prescription', compact('reservation'));
    }

    /**
     * حفظ توصية جديدة أو جدول رعاية (رضاعة / دواء)
     */
    public function storeCareSchedule(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['manage nicu care plans', 'manage nicu clinical', 'manage nicu nursing'], ['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'careSchedulesPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن إضافة خطط رعاية جديدة.');
        }

        $validated = $request->validate([
            'type' => 'required|in:feeding,medication',
            'title' => 'required|string|max:255',
            'dose_or_amount' => 'nullable|string|max:100',
            'route' => 'nullable|string|max:100',
            'interval_hours' => 'required|integer|min:1|max:48',
            'duration_days' => 'nullable|integer|min:1|max:365',
            'start_time' => 'nullable|date',
            'instructions' => 'nullable|string|max:1000',
        ]);

        $startTime = $request->filled('start_time') ? Carbon::parse($request->start_time) : now();
        $nextDueAt = $startTime;

        // في حال كان جدول رضاعة جديد، يتم إلغاء تنشيط جداول الرضاعة السابقة لتكون هناك خطة رضاعة معتمدة واحدة
        if ($validated['type'] === 'feeding') {
            $reservation->careSchedules()->where('type', 'feeding')->update(['is_active' => false]);
        }

        NicuCareSchedule::create([
            'reservation_id' => $reservation->id,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'dose_or_amount' => $validated['dose_or_amount'] ?? null,
            'route' => $validated['route'] ?? null,
            'interval_hours' => $validated['interval_hours'],
            'duration_days' => $validated['duration_days'] ?? null,
            'start_time' => $startTime,
            'next_due_at' => $nextDueAt,
            'instructions' => $validated['instructions'] ?? null,
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);

        $typeName = $validated['type'] === 'feeding' ? 'جدول الرضاعة' : 'جدول إعطاء العلاج';
        $defaultPill = $validated['type'] === 'feeding' ? 'pill-feeding' : 'pill-medication';

        return $this->redirectBackWithActiveState($request, 'careSchedulesPane', $defaultPill)->with('success', "تم اعتماد {$typeName} بنجاح وتفعيل التنبيهات على لوحة الحاضنات.");
    }

    /**
     * حفظ دفعة توصيات متعددة بوقت واحد (Batch)
     */
    public function storeCareSchedulesBatch(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['manage nicu care plans', 'manage nicu clinical', 'manage nicu nursing'], ['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'careSchedulesPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن إضافة خطط رعاية جديدة.');
        }

        $request->validate([
            'schedules' => 'required|array|min:1',
            'schedules.*.type' => 'required|in:feeding,medication',
            'schedules.*.title' => 'required|string|max:255',
            'schedules.*.dose_or_amount' => 'nullable|string|max:100',
            'schedules.*.route' => 'nullable|string|max:100',
            'schedules.*.interval_hours' => 'required|integer|min:1|max:48',
            'schedules.*.duration_days' => 'nullable|integer|min:1|max:365',
            'schedules.*.instructions' => 'nullable|string|max:1000',
        ]);

        $createdCount = 0;
        foreach ($request->schedules as $schedData) {
            if (empty(trim($schedData['title'] ?? ''))) {
                continue;
            }

            if ($schedData['type'] === 'feeding') {
                $reservation->careSchedules()->where('type', 'feeding')->update(['is_active' => false]);
            }

            NicuCareSchedule::create([
                'reservation_id' => $reservation->id,
                'type' => $schedData['type'],
                'title' => trim($schedData['title']),
                'dose_or_amount' => $schedData['dose_or_amount'] ?? null,
                'route' => $schedData['route'] ?? null,
                'interval_hours' => (int) $schedData['interval_hours'],
                'duration_days' => ! empty($schedData['duration_days']) ? (int) $schedData['duration_days'] : null,
                'start_time' => now(),
                'next_due_at' => now(),
                'instructions' => $schedData['instructions'] ?? null,
                'is_active' => true,
                'created_by' => Auth::id(),
            ]);
            $createdCount++;
        }

        return $this->redirectBackWithActiveState($request, 'careSchedulesPane')->with('success', "تم اعتماد وإدراج {$createdCount} من التوصيات وجداول الرعاية بنجاح.");
    }

    /**
     * تفعيل أو إيقاف التوصية
     */
    public function toggleCareSchedule(NicuCareSchedule $schedule)
    {
        $this->authorizeNicuAction(['manage nicu care plans', 'manage nicu clinical', 'manage nicu nursing'], ['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse']);

        $schedule->update([
            'is_active' => ! $schedule->is_active,
        ]);

        $statusText = $schedule->is_active ? 'تفعيل' : 'إيقاف';

        return $this->redirectBackWithActiveState(null, 'careSchedulesPane')->with('success', "تم {$statusText} التوصية بنجاح.");
    }

    /**
     * حذف التوصية
     */
    public function destroyCareSchedule(NicuCareSchedule $schedule)
    {
        $this->authorizeNicuAction(['manage nicu care plans', 'manage nicu clinical', 'manage nicu nursing'], ['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse']);

        $schedule->delete();

        return $this->redirectBackWithActiveState(null, 'careSchedulesPane')->with('success', 'تم حذف التوصية من الخطة العلاجية بنجاح.');
    }

    /**
     * توثيق إعطاء سريع للجرعة أو الرضعة وتحديث الموعد القادم تلقائياً
     */
    public function administerCareScheduleQuick(Request $request, NicuCareSchedule $schedule)
    {
        $this->authorizeNicuAction(['administer nicu medications', 'manage nicu care plans', 'record nicu vitals', 'manage nicu nursing'], ['nicu_nurse', 'nurse']);
        $reservation = $schedule->reservation;
        if ($reservation && $reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'careSchedulesPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن توثيق أو إعطاء جرعات ورضعات.');
        }

        $now = now();

        if ($schedule->type === 'medication') {
            NicuMedicationAdministration::create([
                'reservation_id' => $schedule->reservation_id,
                'medication_name' => $schedule->title,
                'dose' => $schedule->dose_or_amount ?: 'جرعة موصوفة',
                'route' => $schedule->route ?: 'وريدي IV',
                'given_at' => $now,
                'notes' => 'توثيق تطبيق سريع استناداً إلى جدول العلاج',
                'nurse_id' => Auth::id(),
            ]);
        } elseif ($schedule->type === 'feeding') {
            $amountMl = null;
            if (preg_match('/(\d+(\.\d+)?)/', $schedule->dose_or_amount ?? '', $matches)) {
                $amountMl = (float) $matches[1];
            }
            NicuVital::create([
                'reservation_id' => $schedule->reservation_id,
                'nurse_id' => Auth::id(),
                'recorded_at' => $now,
                'feeding_type' => $schedule->title,
                'feeding_amount_ml' => $amountMl,
                'feeding_notes' => 'توثيق رضاعة سريع وفق جدول الرضاعة',
            ]);
        }

        $nextDue = $now->copy()->addHours($schedule->interval_hours);
        $schedule->update([
            'last_administered_at' => $now,
            'next_due_at' => $nextDue,
        ]);

        return $this->redirectBackWithActiveState($request, 'careSchedulesPane')->with('success', 'تم توثيق الإعطاء بنجاح. الموعد القادم: الساعة '.$nextDue->format('H:i').'.');
    }

    /**
     * إذن الخروج الطبي وتفريغ الحاضنة وتجميد العداد المالي (المرحلة الأولى من مسار التخريج)
     */
    public function medicalDischarge(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['discharge incubator reservations', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return redirect()->back()->with('error', '⛔ تم تسجيل الخروج النهائي وأرشفة إضبارة الطفل مسبقاً.');
        }

        if ($reservation->medical_discharged_at !== null) {
            return redirect()->back()->with('error', '⚠️ تم تسجيل إذن الخروج الطبي وتفريغ الحاضنة للطفل مسبقاً.');
        }

        $request->validate([
            'discharge_type' => 'required|in:improved,step_down,transferred_out,dama,expired',
            'discharge_notes' => 'nullable|string|max:1000',
        ]);

        $now = now();

        // 1. إغلاق السجل الفندقي المفتوح إن وجد
        $lastOpenLog = $reservation->serviceLogs()->whereNull('end_time')->latest('start_time')->first();
        if ($lastOpenLog) {
            $lastOpenLog->update([
                'end_time' => $now,
                'notes' => trim(($lastOpenLog->notes ? $lastOpenLog->notes.' | ' : '').'تم إنهاء الخدمة عند الخروج الطبي: '.$now->format('Y-m-d H:i')),
            ]);
        }

        // 2. توثيق الخروج الطبي وتجميد العداد المالي
        $reservation->update([
            'medical_discharged_at' => $now,
            'medical_discharged_by' => Auth::id(),
            'medical_discharge_notes' => $request->discharge_notes,
            'discharge_type' => $request->discharge_type,
            'discharge_date' => $reservation->discharge_date ?: $now->toDateString(),
            'discharge_time' => $reservation->discharge_time ?: $now->format('H:i'),
        ]);

        // 3. تفريغ الحاضنة فوراً لتصبح متاحة للاستقبال
        if ($reservation->incubator) {
            $reservation->incubator->update(['status' => Incubator::STATUS_AVAILABLE]);
        }

        // 4. إعادة احتساب الفاتورة وتجميدها عند هذه اللحظة
        $stayDetails = $this->billingService->calculateStayDetails($reservation);
        $reservation->updateQuietly([
            'total_cost' => $stayDetails['grand_total'],
        ]);

        return redirect()->back()
            ->with('success', '🩺 تم تسجيل إذن الخروج الطبي للطفل بنجاح وتفريغ الحاضنة. تم تجميد العداد المالي والحالة الآن بانتظار تصفية الكاشير وبراءة الذمة.');
    }

    /**
     * إلغاء إذن الخروج الطبي واستئناف إشغال الحاضنة إن كانت متاحة
     */
    public function undoMedicalDischarge(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['discharge incubator reservations', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return redirect()->back()->with('error', '⛔ لا يمكن التراجع عن الخروج الطبي بعد إتمام براءة الذمة والتخريج النهائي من الكاشير.');
        }

        if ($reservation->medical_discharged_at === null) {
            return redirect()->back()->with('error', 'الطفل لم يصدر له إذن خروج طبي أصلاً.');
        }

        // فحص توفر الحاضنة الأصلية
        if ($reservation->incubator && ! $reservation->incubator->isAvailable()) {
            return redirect()->back()->with('error', '⛔ لا يمكن التراجع عن الخروج الطبي لأن الحاضنة الأصلية (#'.$reservation->incubator->incubator_number.') أصبحت مشغولة بمريض آخر. يرجى نقل الطفل أو اختيار حاضنة شاغرة.');
        }

        $reservation->update([
            'medical_discharged_at' => null,
            'medical_discharged_by' => null,
            'medical_discharge_notes' => null,
        ]);

        if ($reservation->incubator) {
            $reservation->incubator->update(['status' => Incubator::STATUS_OCCUPIED]);
        }

        // إعادة فتح سجل خدمة جديد إن لزم
        $service = $reservation->nicuService;
        if ($service) {
            NicuServiceLog::create([
                'reservation_id' => $reservation->id,
                'nicu_service_id' => $service->id,
                'daily_fee' => (float) $service->getEffectiveFee($reservation->insurance_type ?? 'none'),
                'start_time' => now(),
                'days_count' => 1,
                'total_cost' => (float) $service->getEffectiveFee($reservation->insurance_type ?? 'none'),
                'reason_for_switch' => 'استئناف الرقود بعد إلغاء إذن الخروج الطبي',
                'switched_by' => Auth::id(),
            ]);
        }

        $this->billingService->calculateStayDetails($reservation);

        return redirect()->back()->with('success', 'تم إلغاء إذن الخروج الطبي واستئناف رعاية الطفل في الحاضنة بنجاح.');
    }

    /**
     * أمر الخروج الطبي وحساب التصفية
     */
    public function discharge(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['discharge incubator reservations', 'manage nicu clinical'], ['nicu_doctor', 'doctor']);

        $request->validate([
            'discharge_type' => 'required|in:improved,step_down,transferred_out,dama,expired',
            'discharge_notes' => 'nullable|string|max:1000',
        ]);

        $stayDetails = $this->billingService->calculateStayDetails($reservation);

        // صمام الأمان المالي: منع الخروج في حال وجود رصيد متبقي بذمة الحاضنة
        if (($stayDetails['net_balance'] ?? 0) > 0) {
            return redirect()->back()
                ->with('error', '⛔ لا يمكن إتمام الخروج الطبي للطفل لوجود رصيد مالي متبقي بذمة الحاضنة بمبلغ ('.number_format($stayDetails['net_balance']).' د.ع). يرجى التوجيه لكاشير الخدج لتسوية الحساب كاملاً أولاً.');
        }

        $now = now();
        $reservation->update([
            'status' => IncubatorReservation::STATUS_DISCHARGED,
            'discharge_date' => $reservation->discharge_date ?: $now->toDateString(),
            'discharge_time' => $reservation->discharge_time ?: $now->format('H:i'),
            'medical_discharged_at' => $reservation->medical_discharged_at ?: $now,
            'medical_discharged_by' => $reservation->medical_discharged_by ?: Auth::id(),
            'final_discharged_at' => $now,
            'final_discharged_by' => Auth::id(),
            'discharge_type' => $request->discharge_type,
            'discharge_notes' => $request->discharge_notes,
            'total_cost' => $stayDetails['grand_total'],
        ]);

        if ($reservation->incubator) {
            $reservation->incubator->update(['status' => Incubator::STATUS_AVAILABLE]);
        }

        return redirect()->route('nicu.statement', $reservation)
            ->with('success', 'تم تسجيل الخروج الطبي للطفل بنجاح والحاضنة الآن في مرحلة التعقيم.');
    }

    /**
     * تأكيد تعقيم وتطهير الحاضنة وتحويلها إلى متاحة 🟢
     */
    public function markSterilized(Incubator $incubator)
    {
        $incubator->update(['status' => Incubator::STATUS_AVAILABLE]);

        return redirect()->back()->with('success', 'تم تأكيد تعقيم وتطهير الحاضنة رقم '.$incubator->incubator_number.' وهي الآن جاهزة للاستقبال 🟢');
    }

    /**
     * توليد رابط كاميرا الأب لدقيقة واحدة
     */
    public function generateBabyCamToken(IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['manage nicu baby cam', 'manage incubator reservations'], ['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse']);

        $token = Str::random(32);
        $reservation->update([
            'camera_token' => $token,
            'camera_active' => true,
        ]);

        $camUrl = route('nicu.baby-cam', ['token' => $token]);

        return response()->json([
            'success' => true,
            'token' => $token,
            'url' => $camUrl,
            'baby_name' => $reservation->baby_name,
            'phone' => optional($reservation->patient?->user)->phone,
        ]);
    }

    /**
     * شاشة بث كاميرا الحاضنة للأب لدقيقة واحدة
     */
    public function babyCamView(string $token)
    {
        $reservation = IncubatorReservation::where('camera_token', $token)
            ->where('camera_active', true)
            ->with(['incubator', 'patient.user'])
            ->firstOrFail();

        return view('nicu.baby_cam', compact('reservation'));
    }

    /**
     * كشف الحساب التراكمي الشفاف القابل للطباعة
     */
    public function statement(IncubatorReservation $reservation)
    {
        $reservation->load([
            'patient.user',
            'incubator.room',
            'nicuService',
            'doctor.user',
            'serviceLogs.nicuService',
            'consultations',
            'medicalOrders',
            'extraServices',
        ]);

        $stayDetails = $this->billingService->calculateStayDetails($reservation);

        return view('nicu.statement', compact('reservation', 'stayDetails'));
    }

    /**
     * طباعة أسورة المعصم للطفل
     */
    public function wristbandPrint(IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['print nicu cards', 'view incubator reservations'], ['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse']);

        $reservation->load(['patient.user', 'incubator', 'doctor.user']);

        return view('nicu.print.wristband', compact('reservation'));
    }

    /**
     * طباعة كارت الحاضنة الشفاف
     */
    public function cribCardPrint(IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(['print nicu cards', 'view incubator reservations'], ['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse']);

        $reservation->load(['patient.user', 'incubator.room', 'nicuService', 'doctor.user']);

        return view('nicu.print.crib_card', compact('reservation'));
    }

    /**
     * طباعة استمارة التعهد الخطي لولي أمر المريض بدخول الخدج (A4)
     */
    public function admissionConsentPrint(Request $request, IncubatorReservation $reservation)
    {
        $this->authorizeNicuAction(
            ['print nicu cards', 'view incubator reservations', 'create incubator reservations'],
            ['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse', 'nicu_staff']
        );

        $reservation->load(['patient.user', 'incubator.room', 'doctor.user']);

        $guardianName = trim((string) $request->query('guardian_name', ''));
        if ($guardianName === '') {
            $guardianName = $reservation->consent_guardian_name;
        }

        $hospital = Hospital::first();
        $config = NicuSetting::observationConfig();

        return view('nicu.print.admission_consent', compact('reservation', 'guardianName', 'hospital', 'config'));
    }

    /**
     * رفع أو مسح (سكانر) استمارة التعهد الخطي الموقعة لولي الأمر (اختياري)
     */
    public function uploadAdmissionConsent(Request $request, IncubatorReservation $reservation)
    {
        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'attachmentsPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن رفع مستندات جديدة.');
        }

        $this->authorizeNicuAction(
            ['manage nicu attachments', 'create incubator reservations', 'manage nicu nursing'],
            ['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse', 'nicu_staff']
        );

        $validated = $request->validate([
            'guardian_name' => 'nullable|string|max:255',
            'consent_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:10240|required_without:scanned_consent',
            'scanned_consent' => 'nullable|string|required_without:consent_file',
            'notes' => 'nullable|string|max:1000',
        ], [
            'consent_file.required_without' => 'يرجى مسح التعهد بالسكانر أو اختيار ملف لرفعه.',
            'scanned_consent.required_without' => 'يرجى مسح التعهد بالسكانر أو اختيار ملف لرفعه.',
            'consent_file.mimes' => 'يجب أن يكون الملف بصيغة PDF أو صورة (JPG, PNG, WebP).',
            'consent_file.max' => 'الحد الأقصى لحجم الملف هو 10 ميغابايت.',
        ]);

        if (! empty($validated['guardian_name'])) {
            $reservation->update(['guardian_name' => trim($validated['guardian_name'])]);
        }

        $attachment = NicuAttachment::storeForReservation(
            $reservation,
            Auth::user(),
            'تعهد دخول الخدج الموقّع (ولي الأمر)',
            NicuAttachment::TYPE_ADMISSION_CONSENT,
            $request->file('consent_file'),
            $validated['scanned_consent'] ?? null,
            $validated['notes'] ?? 'تعهد ولي أمر المريض بالتدخلات العلاجية لمرضى دخول الخدج'
        );

        if (! $attachment) {
            return $this->redirectBackWithActiveState($request)
                ->with('error', 'تعذر حفظ ملف التعهد، يرجى المحاولة مرة أخرى.');
        }

        return $this->redirectBackWithActiveState($request)
            ->with('success', 'تمت أرشفة استمارة تعهد ولي الأمر الموقّعة بنجاح.');
    }

    /**
     * رفع وأرشفة مستند/ملف جديد للطفل الخديج
     */
    public function storeAttachment(Request $request, IncubatorReservation $reservation)
    {
        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'attachmentsPane')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن رفع مستندات ومرفقات جديدة.');
        }

        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);

        if (! $isAdmin && (! $user || (! $user->can('manage nicu attachments') && ! $user->hasRole(['nicu_doctor', 'nicu_nurse', 'doctor', 'nurse', 'nicu_staff'])))) {
            abort(403, 'غير مصرح لك برفع مرفقات بالخدج');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:10240|required_without:scanned_attachment',
            'scanned_attachment' => 'nullable|string|required_without:file',
            'notes' => 'nullable|string|max:1000',
        ], [
            'title.required' => 'يرجى كتابة اسم أو وصف للمستند المرفق',
            'file.required_without' => 'يرجى اختيار ملف لرفعه أو المسح بالسكانر',
            'scanned_attachment.required_without' => 'يرجى اختيار ملف لرفعه أو المسح بالسكانر',
            'file.mimes' => 'يجب أن يكون الملف بصيغة PDF أو صورة (JPG, PNG, WebP)',
            'file.max' => 'الحد الأقصى لحجم الملف هو 10 ميغابايت',
        ]);

        $attachment = NicuAttachment::storeForReservation(
            $reservation,
            $user,
            $validated['title'],
            NicuAttachment::TYPE_GENERAL,
            $request->file('file'),
            $validated['scanned_attachment'] ?? null,
            $validated['notes'] ?? null
        );

        if (! $attachment) {
            return $this->redirectBackWithActiveState($request, 'attachmentsPane')
                ->with('error', 'تعذر قراءة أو حفظ المستند المرفق، يرجى المحاولة مجدداً.');
        }

        return $this->redirectBackWithActiveState($request, 'attachmentsPane')->with('success', 'تم حفظ وأرشفة المستند بنجاح في السجل الطبي للطفل');
    }

    /**
     * تحميل مستند من الأرشيف
     */
    public function downloadAttachment(NicuAttachment $attachment)
    {
        if (! Storage::disk('public')->exists($attachment->file_path)) {
            abort(404, 'الملف غير موجود في الخادم');
        }

        return Storage::disk('public')->download($attachment->file_path, $attachment->file_name);
    }

    /**
     * حذف مستند من الأرشيف
     */
    public function destroyAttachment(NicuAttachment $attachment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);

        if (! $isAdmin && (! $user || (! $user->can('manage nicu attachments') && ! $user->hasRole(['nicu_doctor', 'doctor', 'nicu_staff'])))) {
            abort(403, 'غير مصرح لك بحذف مرفقات الخدج');
        }

        if (Storage::disk('public')->exists($attachment->file_path)) {
            Storage::disk('public')->delete($attachment->file_path);
        }

        $attachment->delete();

        return $this->redirectBackWithActiveState(null, 'attachmentsPane')->with('success', 'تم حذف المستند بنجاح من الأرشيف');
    }

    /**
     * تدوين ملاحظة / توجيه جديد للطبيب الاختصاص
     */
    public function storeDoctorNote(Request $request, IncubatorReservation $reservation)
    {
        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return $this->redirectBackWithActiveState($request, 'careSchedulesPane', 'pill-doctor-note')
                ->with('error', '⛔ تم تسجيل خروج الطفل وأرشفة إضبارته. لا يمكن إضافة ملاحظات أو توجيهات جديدة.');
        }

        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);

        if (! $isAdmin && (! $user || (! $user->can('manage nicu doctor notes') && ! $user->hasRole(['doctor', 'nicu_doctor', 'nicu_staff'])))) {
            abort(403, 'غير مصرح لك بتدوين ملاحظات الطبيب الاختصاص');
        }

        $validated = $request->validate([
            'content' => 'required|string|max:5000',
            'is_urgent' => 'nullable|boolean',
            'is_pinned' => 'nullable|boolean',
        ], [
            'content.required' => 'يرجى كتابة نص الملاحظة أو التوجيه السريري',
        ]);

        NicuDoctorNote::create([
            'incubator_reservation_id' => $reservation->id,
            'doctor_id' => $user?->id,
            'doctor_name' => $user?->name,
            'content' => $validated['content'],
            'is_urgent' => $request->boolean('is_urgent'),
            'is_pinned' => $request->boolean('is_pinned'),
        ]);

        return $this->redirectBackWithActiveState($request, 'careSchedulesPane', 'pill-doctor-note')->with('success', 'تم تدوين وحفظ توجيه وملاحظة الطبيب الاختصاص بنجاح');
    }

    /**
     * تثبيت أو إلغاء تثبيت ملاحظة الطبيب
     */
    public function togglePinDoctorNote(NicuDoctorNote $note)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);

        if (! $isAdmin && (! $user || (! $user->can('manage nicu doctor notes') && ! $user->hasRole(['doctor', 'nicu_doctor', 'nicu_staff'])))) {
            abort(403, 'غير مصرح لك بتعديل حالة الملاحظة');
        }

        $note->update(['is_pinned' => ! $note->is_pinned]);

        return $this->redirectBackWithActiveState(null, 'careSchedulesPane', 'pill-doctor-note')->with('success', $note->is_pinned ? 'تم تثبيت التوجيه كإشعار رئيسي بنجاح' : 'تم إلغاء التثبيت');
    }

    /**
     * حذف ملاحظة طبيب
     */
    public function destroyDoctorNote(NicuDoctorNote $note)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);

        if (! $isAdmin && (! $user || (! $user->can('manage nicu doctor notes') && ! $user->hasRole(['doctor', 'nicu_doctor', 'nicu_staff'])))) {
            abort(403, 'غير مصرح لك بحذف ملاحظة الطبيب');
        }

        $note->delete();

        return $this->redirectBackWithActiveState(null, 'careSchedulesPane', 'pill-doctor-note')->with('success', 'تم حذف ملاحظة الطبيب بنجاح');
    }
}
