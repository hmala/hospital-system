<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\DoctorDue;
use App\Models\HospitalExtraService;
use App\Models\IncubatorReservation;
use App\Models\Payment;
use App\Models\Request as MedicalRequest;
use App\Models\Surgery;
use App\Models\SurgeryConsultation;
use App\Models\SurgeryExtraService;
use App\Models\SurgeryLabTest;
use App\Models\SurgeryRadiologyTest;
use App\Models\User;
use App\Services\SurgeryBillingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SurgeryCashierController extends Controller
{
    public function __construct(private readonly SurgeryBillingService $surgeryBilling)
    {
        $this->middleware('auth');
    }

    /**
     * عرض واجهة الكاشير للعمليات الجراحية
     */
    public function surgeriesIndex(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view cashier surgeries'))) {
            abort(403, 'غير مصرح لك بالوصول إلى كاشير العمليات');
        }

        $this->surgeryBilling->reconcileVoidedSurgeryPayments();

        $scope = $request->input('scope');
        $selectedDate = $request->input('date');
        $selectedMonth = $request->input('month');
        $selectedYear = $request->input('year');
        $hasExplicitDateFilter = false;

        if ($scope === 'all') {
            $selectionMode = 'all';
            $selectedDate = null;
            $selectedMonth = null;
            $selectedYear = null;
            $hasExplicitDateFilter = true;
        } elseif ($selectedDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectionMode = 'date';
            $selectedMonth = null;
            $selectedYear = null;
            $hasExplicitDateFilter = true;
        } elseif ($selectedMonth && preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
            $selectionMode = 'month';
            $selectedDate = null;
            $selectedYear = null;
            $hasExplicitDateFilter = true;
        } elseif ($selectedYear && ctype_digit((string) $selectedYear)) {
            $selectionMode = 'year';
            $selectedDate = null;
            $selectedMonth = null;
            $hasExplicitDateFilter = true;
        } else {
            $selectionMode = 'date';
            $selectedDate = now()->toDateString();
            $selectedMonth = null;
            $selectedYear = null;
        }

        // شرط العمليات المعلقة: لا نُخفي أبداً العمليات ذات billing_status = pending_review (تغيير عملية/إضافة عملية)،
        // ونشمل طلبات المقيم (تحاليل/أشعة/استشارات نشطة/خدمات)، والليالي الفندقية الإضافية، والمرتجعات
        $pendingSurgeryCondition = function ($query) {
            $query->where(function ($q) {
                $q->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
                    ->where(function ($subQ) {
                        $subQ->where('billing_status', 'pending_review')
                            ->orWhereIn('payment_status', ['pending', 'partial', 'partially_paid'])
                            ->orWhereRaw('surgery_fee_paid_amount > (surgery_fee + (select COALESCE(sum(fee), 0) from surgery_additional_operations where surgery_additional_operations.surgery_id = surgeries.id))')
                            ->orWhereRaw('room_fee_paid_amount > room_fee')
                            ->orWhere(function ($roomQ) {
                                $roomQ->whereNotNull('room_id')->whereNull('discharged_at');
                            })
                            ->orWhereHas('labTests', function ($lq) {
                                $lq->where(function ($subLq) {
                                    $subLq->where('payment_status', '!=', 'paid')
                                        ->where('status', '!=', 'cancelled')
                                        ->where(fn ($pq) => $pq->where('is_package_included', false)->orWhereNull('is_package_included'));
                                })->orWhere(function ($refundLq) {
                                    $refundLq->where('status', 'cancelled')
                                        ->where('payment_status', 'pending_refund');
                                });
                            })
                            ->orWhereHas('radiologyTests', function ($rq) {
                                $rq->where('payment_status', '!=', 'paid')
                                    ->where('status', '!=', 'cancelled')
                                    ->where(fn ($pq) => $pq->where('is_package_included', false)->orWhereNull('is_package_included'));
                            })
                            ->orWhereHas('extraServices', function ($eq) {
                                $eq->where('payment_status', '!=', 'paid')
                                    ->where(fn ($pq) => $pq->where('is_package_included', false)->orWhereNull('is_package_included'));
                            })
                            ->orWhereHas('consultations', function ($cq) {
                                $cq->where('payment_status', '!=', 'paid')
                                    ->where('status', '!=', 'cancelled')
                                    ->where(fn ($pq) => $pq->where('is_package_included', false)->orWhereNull('is_package_included'));
                            });
                    });
            })
                ->orWhere(function ($q) {
                    $q->where('status', 'cancelled')
                        ->where(function ($psQ) {
                            $psQ->whereNull('payment_status')->orWhere('payment_status', '!=', 'refunded');
                        })
                        ->where(function ($subQ) {
                            $subQ->where('surgery_fee_paid_amount', '>', 0)
                                ->orWhere('room_fee_paid_amount', '>', 0);
                        });
                })
                ->orWhereHas('labTests', function ($lq) {
                    $lq->where('status', 'cancelled')
                        ->where('payment_status', 'pending_refund');
                });
        };

        $baseQuery = Surgery::where(function ($q) use ($pendingSurgeryCondition) {
            $q->where(function ($activeQ) use ($pendingSurgeryCondition) {
                $activeQ->whereNull('discharged_at')
                    ->where(function ($innerQ) use ($pendingSurgeryCondition) {
                        $innerQ->where($pendingSurgeryCondition)
                            ->orWhereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed']);
                    });
            })->orWhere(function ($dischargedPendingQ) use ($pendingSurgeryCondition) {
                $dischargedPendingQ->whereNotNull('discharged_at')
                    ->where($pendingSurgeryCondition);
            });
        });

        // بناء شجرة التواريخ (سنة > شهر > يوم) للعمليات النشطة/المعلقة
        $dateCounts = (clone $baseQuery)
            ->whereNotNull('scheduled_date')
            ->selectRaw('DATE(scheduled_date) as day_date, COUNT(*) as total')
            ->groupBy('day_date')
            ->orderByDesc('day_date')
            ->get();

        $dateTree = $this->surgeryBilling->buildCashierDateTree($dateCounts);
        $totalAllActiveCount = (int) $dateCounts->sum('total');

        $filteredQuery = clone $baseQuery;
        if ($hasExplicitDateFilter) {
            if ($selectionMode === 'date' && $selectedDate) {
                $filteredQuery->whereDate('scheduled_date', $selectedDate);
            } elseif ($selectionMode === 'month' && preg_match('/^(\d{4})-(\d{2})$/', (string) $selectedMonth, $m)) {
                $filteredQuery->whereYear('scheduled_date', (int) $m[1])
                    ->whereMonth('scheduled_date', (int) $m[2]);
            } elseif ($selectionMode === 'year' && $selectedYear) {
                $filteredQuery->whereYear('scheduled_date', (int) $selectedYear);
            }
        }

        $allActiveSurgeries = $filteredQuery->with([
            'patient.user',
            'patient.healthInsuranceCategory',
            'doctor.user',
            'department',
            'surgicalOperation',
            'room',
            'labTests.labTest',
            'radiologyTests.radiologyType',
            'radiologyTests.doctor.user',
            'visit',
            'additionalOperations',
            'extraServices',
            'consultations.doctor.user',
            'consultations.doctor.department',
        ])
            ->orderBy('scheduled_date', 'desc')
            ->get();

        $pendingSurgeries = $allActiveSurgeries->filter(function (Surgery $surgery) {
            return $surgery->calculatePendingItemsBreakdown()['has_any_pending_reason'];
        })->values();

        $inpatientSurgeries = $allActiveSurgeries->filter(function (Surgery $surgery) {
            return is_null($surgery->discharged_at) && ! $surgery->calculatePendingItemsBreakdown()['has_any_pending_reason'] && $surgery->status !== 'cancelled';
        })->values();

        // حالات الرقود السريري المميزة (بدون عملية جراحية)
        $bedAdmissions = $allActiveSurgeries->filter(function (Surgery $surgery) {
            return is_null($surgery->discharged_at) && (bool) $surgery->is_inpatient && $surgery->status !== 'cancelled';
        })->values();

        // أطفال ورعاية الخدج النشطون بانتظار التسوية المالية أو براءة الذمة
        $inpatientNicus = IncubatorReservation::with(['patient.user', 'incubator.room', 'nicuService', 'medicalDischargedBy'])
            ->whereIn('status', [IncubatorReservation::STATUS_ADMITTED, IncubatorReservation::STATUS_PENDING])
            ->latest('admission_date')
            ->get();

        // تجميع العمليات المعلقة حسب المريض
        $surgeriesByPatient = $pendingSurgeries->groupBy('patient_id');
        $cashierSurgeries = $pendingSurgeries;

        // إحصائيات العمليات
        $today = Carbon::today();
        $surgeryStats = [
            'pending_count' => $pendingSurgeries->count(),
            'patients_count' => $surgeriesByPatient->count(),
            'inpatient_count' => $inpatientSurgeries->count(),
            'bed_admissions_count' => $bedAdmissions->count(),
            'medically_cleared_count' => $inpatientSurgeries->whereNotNull('medical_discharged_at')->count(),
            'nicu_inpatient_count' => $inpatientNicus->count(),
            'nicu_medically_cleared_count' => $inpatientNicus->whereNotNull('medical_discharged_at')->count(),
            'today_paid' => Payment::whereDate('paid_at', $today)
                ->where('payment_type', 'surgery')
                ->whereNull('voided_at')
                ->count(),
            'today_revenue' => (float) Payment::whereDate('paid_at', $today)
                ->where('payment_type', 'surgery')
                ->whereNull('voided_at')
                ->sum('amount'),
        ];

        $paidQuery = Payment::with(['patient.user', 'cashier', 'surgery'])
            ->where('payment_type', 'surgery')
            ->whereNotNull('paid_at')
            ->whereNull('voided_at')
            ->where('amount', '!=', 0)
            ->orderBy('paid_at', 'desc');

        if ($selectionMode === 'date' && $selectedDate) {
            $paidQuery->whereDate('paid_at', $selectedDate);
        } elseif ($selectionMode === 'month' && preg_match('/^(\d{4})-(\d{2})$/', (string) $selectedMonth, $m)) {
            $paidQuery->whereYear('paid_at', (int) $m[1])
                ->whereMonth('paid_at', (int) $m[2]);
        } elseif ($selectionMode === 'year' && $selectedYear) {
            $paidQuery->whereYear('paid_at', (int) $selectedYear);
        }

        $paidPerPage = $selectionMode === 'date' ? 200 : 50;
        $paidPayments = $paidQuery->paginate($paidPerPage, ['*'], 'paid_page')->withQueryString();

        $voidedQuery = \App\Models\PaymentVoidLog::with(['patient.user', 'cashier', 'voidedBy', 'payment'])
            ->whereHas('payment', fn ($q) => $q->where('payment_type', 'surgery'))
            ->orderByDesc('created_at');

        if ($selectionMode === 'date' && $selectedDate) {
            $voidedQuery->whereDate('created_at', $selectedDate);
        } elseif ($selectionMode === 'month' && preg_match('/^(\d{4})-(\d{2})$/', (string) $selectedMonth, $m)) {
            $voidedQuery->whereYear('created_at', (int) $m[1])
                ->whereMonth('created_at', (int) $m[2]);
        } elseif ($selectionMode === 'year' && $selectedYear) {
            $voidedQuery->whereYear('created_at', (int) $selectedYear);
        }

        $voidedLogs = $voidedQuery->paginate(30, ['*'], 'voided_page')->withQueryString();

        $dischargedQuery = Surgery::with(['patient.user', 'doctor.user', 'room', 'dischargedBy'])
            ->whereNotNull('discharged_at')
            ->orderByDesc('discharged_at');

        if ($selectionMode === 'date' && $selectedDate) {
            $dischargedQuery->whereDate('discharged_at', $selectedDate);
        } elseif ($selectionMode === 'month' && preg_match('/^(\d{4})-(\d{2})$/', (string) $selectedMonth, $m)) {
            $dischargedQuery->whereYear('discharged_at', (int) $m[1])
                ->whereMonth('discharged_at', (int) $m[2]);
        } elseif ($selectionMode === 'year' && $selectedYear) {
            $dischargedQuery->whereYear('discharged_at', (int) $selectedYear);
        }

        $dischargedSurgeries = $dischargedQuery->limit(50)->get();

        $hospitalityServices = $this->buildHospitalityMealsQuery()
            ->whereHas('surgery', fn ($q) => $q->whereNotNull('room_id')->whereNull('discharged_at'))
            ->get();

        $pendingReportPayments = Payment::with(['patient.user'])
            ->where('payment_type', 'other')
            ->where('payment_method', 'pending')
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->orderBy('created_at', 'desc')
            ->get();

        $paidReportPayments = Payment::with(['patient.user', 'cashier'])
            ->where('payment_type', 'other')
            ->where('description', 'like', 'إصدار تقرير%')
            ->whereNotNull('paid_at')
            ->whereNull('voided_at')
            ->orderByDesc('paid_at')
            ->limit(100)
            ->get();

        $reportExtraServices = \App\Models\HospitalExtraService::active()
            ->whereIn('department', ['general', 'all'])
            ->where(function ($q) {
                $q->where('category', 'administrative')
                    ->orWhere('name', 'like', '%تقرير%');
            })
            ->orderByRaw("CASE WHEN name LIKE '%تقرير%' THEN 0 ELSE 1 END, id ASC")
            ->get();

        return view('cashier.surgeries.index', compact(
            'pendingSurgeries',
            'cashierSurgeries',
            'surgeriesByPatient',
            'inpatientSurgeries',
            'bedAdmissions',
            'surgeryStats',
            'inpatientNicus',
            'dischargedSurgeries',
            'paidPayments',
            'voidedLogs',
            'dateTree',
            'selectionMode',
            'selectedDate',
            'selectedMonth',
            'selectedYear',
            'totalAllActiveCount',
            'hospitalityServices',
            'pendingReportPayments',
            'paidReportPayments',
            'reportExtraServices'
        ));
    }

    /**
     * التخريج النهائي وبراءة الذمة من الكاشير بعد استيفاء كافة المستحقات المالية
     */
    public function finalDischarge(Request $request, Surgery $surgery)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        $canDischarge = $isAdmin || ($user && (
            $user->can('discharge surgery patients') ||
            $user->can('process surgery payments') ||
            $user->can('view cashier surgeries') ||
            $user->can('control surgeries') ||
            $user->can('manage surgeries') ||
            $user->hasRole(['cashier', 'cashier_manager', 'accountant', 'chief_accountant', 'hospital_manager'])
        ));

        if (! $canDischarge) {
            abort(403, 'غير مصرح لك بإجراء براءة الذمة وتخريج المريض');
        }

        if ($surgery->discharged_at) {
            return redirect()->back()->with('warning', 'المريض مخرّج نهائياً بالفعل من المستشفى');
        }

        $clearance = $surgery->getFinancialClearanceSummary(now());
        if (! $clearance['cleared']) {
            return redirect()->back()->with(
                'error',
                'لا يمكن إتمام براءة الذمة والتخريج لوجود مستحقات مالية معلقة: '.implode(' | ', $clearance['reasons'])
            );
        }

        if (! $surgery->medical_discharged_at) {
            $surgery->medical_discharged_at = now();
            $surgery->medical_discharge_by = auth()->id();
        }
        $surgery->discharged_at = now();
        $surgery->discharged_by = auth()->id();
        if ($request->filled('discharge_notes')) {
            $surgery->discharge_notes = $request->input('discharge_notes');
        }
        $surgery->save();

        // تحرير الغرفة والسرير وإغلاق حجز الرقود المرتبط إن وجد
        $surgery->releaseRoomAndBedReservations();

        \App\Services\UserActivityLogger::log(
            action: 'surgery_final_cashier_discharge',
            category: 'cashier',
            description: "تمت براءة الذمة والتخريج النهائي للعملية #{$surgery->id} للمريض ({$surgery->patient?->user?->name}) وإغلاق الملف مالياً.",
            subject: $surgery,
            isSensitive: false,
            properties: [
                'discharged_at' => $surgery->discharged_at,
                'discharged_by' => $surgery->discharged_by,
            ],
            user: $user
        );

        broadcast(new \App\Events\SurgeryUpdated($surgery));

        return redirect()->route('cashier.surgeries.index', ['tab' => 'paid'])
            ->with('success', 'تمت براءة الذمة والتخريج النهائي للمريض بنجاح، وأُغلقت إضبارة العملية مالياً.');
    }

    /**
     * عرض العمليات المدفوعة (كلياً أو جزئياً)
     */
    public function surgeriesPaid(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view cashier surgeries'))) {
            abort(403, 'غير مصرح لك بالوصول إلى كاشير العمليات');
        }

        $scope = $request->input('scope');
        $selectedDate = $request->input('date');
        $selectedMonth = $request->input('month');
        $selectedYear = $request->input('year');

        $hasManualSearch = $request->filled('from_date')
            || $request->filled('to_date')
            || $request->filled('patient_name')
            || $request->filled('receipt_number')
            || $request->filled('cashier_id')
            || $request->filled('payment_method');

        if ($scope === 'all' || ($hasManualSearch && ! $selectedDate && ! $selectedMonth && ! $selectedYear)) {
            $selectionMode = 'all';
            $selectedDate = null;
            $selectedMonth = null;
            $selectedYear = null;
        } elseif ($selectedDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectionMode = 'date';
            $selectedMonth = null;
            $selectedYear = null;
        } elseif ($selectedMonth && preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
            $selectionMode = 'month';
            $selectedDate = null;
            $selectedYear = null;
        } elseif ($selectedYear && ctype_digit((string) $selectedYear)) {
            $selectionMode = 'year';
            $selectedDate = null;
            $selectedMonth = null;
        } else {
            $selectionMode = 'date';
            $selectedDate = now()->toDateString();
            $selectedMonth = null;
            $selectedYear = null;
        }

        $basePaidQuery = Payment::where(function ($q) {
            $q->where('payment_type', 'like', 'surgery%')
                ->orWhereNotNull('surgery_id');
        })
            ->whereNotNull('paid_at')
            ->whereNull('voided_at');

        $dateCounts = (clone $basePaidQuery)
            ->selectRaw('DATE(paid_at) as day_date, COUNT(*) as total')
            ->groupBy('day_date')
            ->orderByDesc('day_date')
            ->get();

        $dateTree = $this->surgeryBilling->buildCashierDateTree($dateCounts);
        $totalAllPaidCount = (int) $dateCounts->sum('total');

        // بناء الاستعلام
        $query = (clone $basePaidQuery)
            ->with(['patient.user', 'cashier'])
            ->orderBy('paid_at', 'desc');

        if ($selectionMode === 'date' && $selectedDate) {
            $query->whereDate('paid_at', $selectedDate);
        } elseif ($selectionMode === 'month' && preg_match('/^(\d{4})-(\d{2})$/', (string) $selectedMonth, $m)) {
            $query->whereYear('paid_at', (int) $m[1])
                ->whereMonth('paid_at', (int) $m[2]);
        } elseif ($selectionMode === 'year' && $selectedYear) {
            $query->whereYear('paid_at', (int) $selectedYear);
        }

        // فلترة بالتاريخ اليدوي
        if ($request->filled('from_date')) {
            $query->whereDate('paid_at', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('paid_at', '<=', $request->to_date);
        }

        // فلترة باسم المريض
        if ($request->filled('patient_name')) {
            $query->whereHas('patient.user', function ($q) use ($request) {
                $q->where('name', 'like', '%'.$request->patient_name.'%');
            });
        }

        // فلترة برقم الوصل
        if ($request->filled('receipt_number')) {
            $query->where('receipt_number', 'like', '%'.$request->receipt_number.'%');
        }

        // فلترة بالكاشير
        if ($request->filled('cashier_id')) {
            $query->where('cashier_id', $request->cashier_id);
        }

        // فلترة بطريقة الدفع
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        $payments = $query->paginate(20)->withQueryString();

        $cashierIds = (clone $basePaidQuery)->whereNotNull('cashier_id')->distinct()->pluck('cashier_id');
        $cashiers = User::whereIn('id', $cashierIds)->orderBy('name')->get(['id', 'name']);

        // إحصائيات
        $today = Carbon::today();
        $stats = [
            'today_count' => (clone $basePaidQuery)
                ->whereDate('paid_at', $today)
                ->count(),
            'today_amount' => (float) (clone $basePaidQuery)
                ->whereDate('paid_at', $today)
                ->sum('amount'),
            'month_count' => (clone $basePaidQuery)
                ->whereMonth('paid_at', $today->month)
                ->whereYear('paid_at', $today->year)
                ->count(),
            'month_amount' => (float) (clone $basePaidQuery)
                ->whereMonth('paid_at', $today->month)
                ->whereYear('paid_at', $today->year)
                ->sum('amount'),
        ];

        return view('cashier.surgeries.paid', compact(
            'payments',
            'stats',
            'cashiers',
            'dateTree',
            'selectionMode',
            'selectedDate',
            'selectedMonth',
            'selectedYear',
            'totalAllPaidCount'
        ));
    }

    protected function authorizeAccountingStaffSettlementRedirect(): void
    {
        $user = Auth::user();
        $isAccountingAuthorized = $user && (
            $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'accountant'])
            || $user->can('view staff settlements')
            || $user->can('process staff settlements')
        );

        if (! $isAccountingAuthorized) {
            abort(403, 'حسابات وتسويات الأطباء من اختصاص قسم الحسابات حصراً.');
        }
    }

    /**
     * حسابات الأطباء الجراحين (محصورة بقسم الحسابات - إعادة توجيه لمركز التسويات)
     */
    public function surgeryDoctorAccounts(Request $request)
    {
        $this->authorizeAccountingStaffSettlementRedirect();

        return redirect()->route('accounting.staff-settlements.index');
    }

    /**
     * كشف حساب الجراح التفصيلي (محصور بقسم الحسابات - إعادة توجيه لمركز التسويات)
     */
    public function surgeryDoctorAccount(Request $request, Doctor $doctor)
    {
        $this->authorizeAccountingStaffSettlementRedirect();

        return redirect()->route('accounting.staff-settlements.index', [
            'staff_type' => 'doctor',
            'staff_id' => $doctor->id,
        ]);
    }

    /**
     * صرف دفعة / تصفية رصيد للجراح (مغلق في الكاشير ومحصور بمركز تسويات الكوادر في الحسابات)
     */
    public function surgeryDoctorPayout(Request $request, Doctor $doctor)
    {
        $this->authorizeAccountingStaffSettlementRedirect();

        return redirect()->route('accounting.staff-settlements.index', [
            'staff_type' => 'doctor',
            'staff_id' => $doctor->id,
        ])->with('warning', 'صرف مستحقات الأطباء الجراحين محصور بمركز تسوية الكوادر الطبية في قسم الحسابات بعد تقسيم العملية.');
    }

    /**
     * تصفية عملية جراحية محددة للطبيب (مغلقة في الكاشير ومحصورة بقسم الحسابات)
     */
    public function settleSingleSurgeryDoctorDue(Request $request, Doctor $doctor, Surgery $surgery)
    {
        $user = Auth::user();
        $isAccountingAuthorized = $user && (
            $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'accountant'])
            || $user->can('view staff settlements')
            || $user->can('process staff settlements')
        );

        if (! $isAccountingAuthorized) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'حسابات وتسويات الأطباء من اختصاص قسم الحسابات حصراً.'], 403);
            }
            abort(403, 'حسابات وتسويات الأطباء من اختصاص قسم الحسابات حصراً.');
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'صرف وتصفية مستحقات العمليات محصور بمركز تسويات الكوادر الطبية في الحسابات.',
                'redirect_url' => route('accounting.staff-settlements.index', ['staff_type' => 'doctor', 'staff_id' => $doctor->id]),
            ], 403);
        }

        return redirect()->route('accounting.staff-settlements.index', [
            'staff_type' => 'doctor',
            'staff_id' => $doctor->id,
        ])->with('warning', 'صرف وتصفية مستحقات العمليات محصور بمركز تسويات الكوادر الطبية في الحسابات.');
    }

    /**
     * عرض نموذج دفع العملية الجراحية
     */
    public function showSurgeryPaymentForm(Surgery $surgery)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بقبض وتثبيت دفعات العمليات الجراحية');
        }

        $this->surgeryBilling->reconcileVoidedSurgeryPayments($surgery);

        $isCancelled = $surgery->status === 'cancelled';
        $hasPaidMoneyToRefund = (($surgery->surgery_fee_paid_amount ?? 0) > 0) || (($surgery->room_fee_paid_amount ?? 0) > 0);

        if ($isCancelled && ! $hasPaidMoneyToRefund) {
            return redirect()->route('cashier.surgeries.index')
                ->with('warning', 'لا يمكن دفع عملية ملغاة');
        }

        // إلحاق الخدمات الإضافية الافتراضية للعمليات النشطة إذا لم تكن ملحقة مسبقاً
        if (! $isCancelled) {
            $surgery->attachDefaultExtraServices();
        }

        // التحقق من أن العملية لم يتم دفعها بالكامل (أو تم ترقية/تخفيض الغرفة ويوجد فرق مالي معلق أو مستحق استرجاع)
        $stayDetails = $surgery->calculateStayDetails();
        $isInsuranceSurgery = in_array($surgery->insurance_type, ['hi', 'moi']) || in_array($surgery->patient?->insurance_type, ['hi', 'moi']);
        $isStayInsForm = $isInsuranceSurgery && ($stayDetails['is_insurance_calculated'] ?? false);
        $targetRoomFee = $isStayInsForm ? ($stayDetails['patient_stay_share'] ?? 0) : ($stayDetails['total_fee'] ?? ($surgery->room_fee ?? 0));

        $hasRemainingRoomFee = ! $isCancelled && (($targetRoomFee - ($surgery->room_fee_paid_amount ?? 0)) > 0);
        $hasExcessRoomFee = (($surgery->room_fee_paid_amount ?? 0) - ($isCancelled ? 0 : $targetRoomFee)) > 0;
        $totalSurgeryFee = $surgery->getTotalSurgeryPatientFee();
        $hasExcessSurgeryFee = (($surgery->surgery_fee_paid_amount ?? 0) - ($isCancelled ? 0 : $totalSurgeryFee)) > 0;
        $hasRemainingSurgeryFee = ! $isCancelled && (($totalSurgeryFee - ($surgery->surgery_fee_paid_amount ?? 0)) > 0);
        $hasPendingExtraServices = $surgery->extraServices()->where('payment_status', '!=', 'paid')->exists();
        $hasPendingLab = $isCancelled
            ? $surgery->labTests()->where('payment_status', '!=', 'paid')->exists()
            : $surgery->labTests()->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled')->exists();
        $hasPendingRad = $isCancelled
            ? $surgery->radiologyTests()->where('payment_status', '!=', 'paid')->exists()
            : $surgery->radiologyTests()->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled')->exists();
        $hasPendingConsultations = ! $isCancelled && $surgery->consultations()->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled')->exists();
        $isPricePendingReview = ! $isCancelled && $surgery->billing_status === 'pending_review';

        if ($surgery->discharged_at && ! $surgery->calculatePendingItemsBreakdown()['has_any_pending_reason']) {
            return redirect()->route('cashier.surgeries.index')
                ->with('warning', 'تم تخريج المريض نهائياً وبراءة ذمته مسبقاً ولا يمكن فتح نموذج الدفع.');
        }

        $surgery->load([
            'patient.user',
            'patient.healthInsuranceCategory',
            'doctor.user',
            'department',
            'surgicalOperation',
            'room',
            'labTests.labTest',
            'radiologyTests.radiologyType',
            'radiologyTests.doctor.user',
            'visit',
            'additionalOperations.surgicalOperation',
            'medicalDevices',
            'extraServices',
            'consultations.doctor.user',
            'consultations.doctor.department',
        ]);

        // حساب التكلفة الإجمالية للمريض (الأجهزة الطبية لا تضاف لفاتورة المريض وتُحاسب مع الجراح في الحسابات)
        $surgeryFee = $surgery->surgery_fee ?? 0;
        $additionalOpsFee = $surgery->additionalOperations->sum('fee');
        $devicesFee = 0;
        $totalSurgeryFee = $surgeryFee + $additionalOpsFee;

        // التحاليل المرافقة للعملية مشمولة ضمن أتعاب العملية الجراحية (كالغرفة لليوم الأول)
        $labTestsFee = 0;
        $radiologyTestsFee = $surgery->radiologyTests->sum(function ($test) {
            return $test->radiologyType->base_price ?? 0;
        });
        $extraServicesFee = $surgery->extraServices->sum(function ($extra) {
            return $extra->total_amount ?? 0;
        });
        $consultationsFee = $surgery->consultations->where('payment_status', '!=', 'paid')->sum(function ($consultation) {
            return $consultation->fee ?? 0;
        });

        $totalAmount = $totalSurgeryFee + $labTestsFee + $radiologyTestsFee + $extraServicesFee + $consultationsFee;

        $availableExtraServices = HospitalExtraService::active()
            ->where(function ($q) {
                $q->whereIn('department', ['general', 'all'])
                    ->orWhereNull('department');
            })
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return view('cashier.surgeries.payment-form', compact(
            'surgery',
            'surgeryFee',
            'additionalOpsFee',
            'devicesFee',
            'totalSurgeryFee',
            'labTestsFee',
            'radiologyTestsFee',
            'extraServicesFee',
            'consultationsFee',
            'totalAmount',
            'availableExtraServices'
        ));
    }

    /**
     * إضافة خدمة إضافية أو فندقية للعملية الجراحية من الكاشير
     */
    public function addSurgeryExtraService(Request $request, Surgery $surgery)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بإضافة خدمات إضافية للعمليات');
        }

        $request->validate([
            'service_name' => 'required|string|max:255',
            'service_price' => 'required|numeric|min:0',
            'service_quantity' => 'nullable|integer|min:1',
            'service_notes' => 'nullable|string|max:500',
            'service_id' => 'nullable|exists:hospital_extra_services,id',
        ]);

        $qty = max(1, (int) $request->input('service_quantity', 1));
        $price = (float) $request->input('service_price', 0);
        $name = trim($request->input('service_name'));
        $serviceId = $request->input('service_id');

        if ($serviceId) {
            $catalogService = HospitalExtraService::find($serviceId);
            if ($catalogService && (float) $catalogService->default_price == 0 && $price > 0) {
                $catalogService->update(['default_price' => $price]);
            }
        } else {
            $catalogService = HospitalExtraService::where('name', $name)->first();
            if ($catalogService) {
                $serviceId = $catalogService->id;
                if ((float) $catalogService->default_price == 0 && $price > 0) {
                    $catalogService->update(['default_price' => $price]);
                }
            } else {
                $category = $request->input('service_category', 'general');
                if (! in_array($category, ['medical', 'accommodation', 'administrative', 'decorating', 'fine', 'general'])) {
                    $category = 'general';
                }
                $catalogService = HospitalExtraService::create([
                    'name' => $name,
                    'category' => $category,
                    'default_price' => $price,
                    'is_active' => true,
                ]);
                $serviceId = $catalogService->id;
            }
        }

        $surgery->extraServices()->create([
            'service_id' => $serviceId,
            'name' => $name,
            'price' => $price,
            'quantity' => $qty,
            'total_amount' => $price * $qty,
            'notes' => $request->input('service_notes'),
            'payment_status' => 'pending',
            'added_from' => 'cashier',
            'created_by' => $user->id,
        ]);

        $surgery->syncPaymentStatus();

        return redirect()->route('cashier.surgeries.payment.form', $surgery)
            ->with('success', 'تمت إضافة خدمة "'.$name.'" بنجاح وحفظها في دليل الخدمات بمبلغ '.number_format($price * $qty, 0).' د.ع');
    }

    /**
     * حذف خدمة إضافية معلقة من العملية الجراحية
     */
    public function removeSurgeryExtraService(Surgery $surgery, SurgeryExtraService $extraService)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بإدارة خدمات العمليات');
        }

        if ($extraService->surgery_id !== $surgery->id) {
            abort(404, 'الخدمة غير مرتبطة بهذه العملية');
        }

        if ($extraService->payment_status === 'paid') {
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json(['success' => false, 'message' => 'لا يمكن حذف خدمة تم دفعها وتسديدها مسبقاً'], 422);
            }

            return redirect()->route('cashier.surgeries.payment.form', $surgery)
                ->with('error', 'لا يمكن حذف خدمة تم دفعها وتسديدها مسبقاً');
        }

        $serviceName = $extraService->name;
        $extraService->delete();
        $surgery->syncPaymentStatus();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'تم حذف خدمة "'.$serviceName.'" بنجاح']);
        }

        return redirect()->route('cashier.surgeries.payment.form', $surgery)
            ->with('success', 'تم حذف خدمة "'.$serviceName.'" بنجاح');
    }

    /**
     * إلغاء طلب استشارة طبية للعملية الجراحية من الكاشير
     */
    public function cancelSurgeryConsultation(Surgery $surgery, SurgeryConsultation $consultation)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بإدارة استشارات العمليات');
        }

        if ($consultation->surgery_id !== $surgery->id) {
            abort(404, 'الاستشارة غير مرتبطة بهذه العملية');
        }

        if ($consultation->payment_status === 'paid') {
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json(['success' => false, 'message' => 'لا يمكن إلغاء استشارة تم دفعها وتسديدها مسبقاً'], 422);
            }

            return redirect()->route('cashier.surgeries.payment.form', $surgery)
                ->with('error', 'لا يمكن إلغاء استشارة تم دفعها وتسديدها مسبقاً');
        }

        $doctorName = $consultation->doctor?->user?->name ?? 'طبيب استشاري';
        $consultation->update([
            'status' => 'cancelled',
        ]);
        $surgery->syncPaymentStatus();

        if (class_exists(\App\Services\UserActivityLogger::class)) {
            \App\Services\UserActivityLogger::log(
                'cancel',
                'surgery',
                "إلغاء طلب استشارة سريرية (د. {$doctorName}) للعملية #{$surgery->id} من الكاشير بواسطة {$user->name}",
                $surgery
            );
        }

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => "تم إلغاء طلب استشارة د. {$doctorName} بنجاح"]);
        }

        return redirect()->route('cashier.surgeries.payment.form', $surgery)
            ->with('success', "تم إلغاء طلب استشارة د. {$doctorName} بنجاح");
    }

    /**
     * حذف تحليل مخبري معلق من العملية الجراحية
     */
    public function removeSurgeryLabTest(Surgery $surgery, SurgeryLabTest $labTest)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بإدارة تحاليل العمليات');
        }

        if ($labTest->surgery_id !== $surgery->id) {
            abort(404, 'التحليل غير مرتبط بهذه العملية');
        }

        if ($labTest->payment_status === 'paid') {
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json(['success' => false, 'message' => 'لا يمكن حذف تحليل تم دفعه وتسديده مسبقاً'], 422);
            }

            return redirect()->route('cashier.surgeries.payment.form', $surgery)
                ->with('error', 'لا يمكن حذف تحليل تم دفعه وتسديده مسبقاً');
        }

        $testName = $labTest->labTest->name ?? 'تحليل مخبري';
        $labTest->delete();
        $surgery->syncPaymentStatus();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'تم حذف التحليل "'.$testName.'" بنجاح']);
        }

        return redirect()->route('cashier.surgeries.payment.form', $surgery)
            ->with('success', 'تم حذف التحليل "'.$testName.'" بنجاح');
    }

    /**
     * معالجة استرجاع مالي جزئي لتحليل عملية ملغي بعد الدفع (مع تخفيض حصة الضمان إن وجدت)
     */
    public function processSingleLabTestRefund(Request $request, Surgery $surgery, SurgeryLabTest $labTest)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || (! $user->can('process surgery payments') && ! $user->can('process refunds')))) {
            abort(403, 'غير مصرح لك بمعالجة استرجاع مبالغ العمليات');
        }

        if ($labTest->surgery_id !== $surgery->id) {
            abort(404, 'التحليل غير مرتبط بهذه العملية');
        }

        if ($labTest->status !== 'cancelled' || $labTest->payment_status !== 'pending_refund') {
            return redirect()->route('cashier.surgeries.payment.form', $surgery)
                ->with('error', 'هذا التحليل غير مستحق للاسترجاع حالياً.');
        }

        $request->validate([
            'payment_method' => 'nullable|in:cash,card',
        ]);

        DB::beginTransaction();
        try {
            $originalPayment = $labTest->payment_id
                ? Payment::find($labTest->payment_id)
                : $surgery->payments()
                    ->whereNull('voided_at')
                    ->where('amount', '>', 0)
                    ->whereIn('payment_type', ['surgery_lab', 'surgery_combined', 'surgery'])
                    ->latest('id')
                    ->first();

            $testPrice = $labTest->is_package_included
                ? 0.0
                : max(0.0, (float) ($labTest->included_deductible_price ?: ($labTest->labTest?->price ?? 0)));

            $patientRefund = 0.0;
            $insuranceRefund = 0.0;
            $origInsType = $originalPayment?->insurance_type ?: 'none';

            if ($originalPayment && $testPrice > 0) {
                $origPatient = max(0.0, (float) $originalPayment->amount);
                $origIns = max(0.0, (float) ($originalPayment->insurance_share ?? 0));
                $origTotal = (float) ($originalPayment->total_amount ?: ($origPatient + $origIns));

                if ($origIns > 0 && $origTotal > 0) {
                    $ratio = min(1.0, $testPrice / $origTotal);
                    $patientRefund = min($origPatient, round($origPatient * $ratio, 0));
                    $insuranceRefund = min($origIns, round($origIns * $ratio, 0));
                } else {
                    $patientRefund = min($origPatient, $testPrice);
                }
            }

            $testName = $labTest->labTest?->name ?? 'تحليل مخبري';
            $refundPayment = null;

            if ($patientRefund > 0 || $insuranceRefund > 0) {
                $refundPayment = Payment::create([
                    'patient_id' => $surgery->patient_id,
                    'cashier_id' => $user->id,
                    'surgery_id' => $surgery->id,
                    'receipt_number' => Payment::generateReceiptNumber(),
                    'original_receipt_number' => $originalPayment?->receipt_number,
                    'amount' => -$patientRefund,
                    'total_amount' => -($patientRefund + $insuranceRefund),
                    'patient_share' => -$patientRefund,
                    'insurance_share' => -$insuranceRefund,
                    'insurance_type' => $origInsType,
                    'insurance_claim_batch_id' => $originalPayment?->insurance_claim_batch_id,
                    'copay_percentage' => 0,
                    'claim_status' => $insuranceRefund > 0 ? 'pending' : 'none',
                    'payment_method' => $request->input('payment_method', 'cash'),
                    'payment_type' => 'surgery_lab',
                    'description' => "استرجاع جزئي لتحليل عملية ملغي ({$testName}) - عملية #{$surgery->id}"
                        .($originalPayment ? " (عن الوصل الأصلي #{$originalPayment->receipt_number})" : ''),
                    'notes' => "استرجاع جزئي لتحليل عملية ملغي ({$testName})",
                    'paid_at' => now(),
                ]);

                try {
                    app(\App\Services\Accounting\FinancialRoutingService::class)
                        ->recordRefundVoucher($refundPayment, $user->id);
                } catch (\Throwable $e) {
                    \Log::warning('Financial routing surgery partial lab refund error for payment #'.$refundPayment->id.': '.$e->getMessage());
                }
            }

            $labTest->update(['payment_status' => 'refunded']);
            $surgery->syncPaymentStatus();

            DB::commit();

            $msg = $refundPayment
                ? 'تم استرجاع مبلغ ('.number_format($patientRefund, 0)." د.ع) للمريض عن تحليل ({$testName}) بسند #{$refundPayment->receipt_number}"
                    .($insuranceRefund > 0 ? ' وتخفيض حصة الضمان ('.number_format($insuranceRefund, 0).' د.ع).' : '.')
                : "تم إغلاق التحليل الملغي ({$testName}) بدون مبلغ مسترد (مشمول/صفري).";

            return redirect()->route('cashier.surgeries.payment.form', $surgery)
                ->with('success', $msg)
                ->with('payment_id', $refundPayment?->id);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Error processing surgery single lab test refund: '.$e->getMessage());

            return redirect()->route('cashier.surgeries.payment.form', $surgery)
                ->with('error', 'حدث خطأ أثناء معالجة الاسترجاع: '.$e->getMessage());
        }
    }

    /**
     * حذف فحص أشعة معلق من العملية الجراحية
     */
    public function removeSurgeryRadiologyTest(Surgery $surgery, SurgeryRadiologyTest $radiologyTest)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بإدارة أشعة العمليات');
        }

        if ($radiologyTest->surgery_id !== $surgery->id) {
            abort(404, 'فحص الأشعة غير مرتبط بهذه العملية');
        }

        if ($radiologyTest->payment_status === 'paid') {
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json(['success' => false, 'message' => 'لا يمكن حذف فحص أشعة تم دفعه وتسديده مسبقاً'], 422);
            }

            return redirect()->route('cashier.surgeries.payment.form', $surgery)
                ->with('error', 'لا يمكن حذف فحص أشعة تم دفعه وتسديده مسبقاً');
        }

        $radName = $radiologyTest->radiologyType->name ?? 'فحص أشعة';
        $radiologyTest->delete();
        $surgery->syncPaymentStatus();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'تم حذف فحص الأشعة "'.$radName.'" بنجاح']);
        }

        return redirect()->route('cashier.surgeries.payment.form', $surgery)
            ->with('success', 'تم حذف فحص الأشعة "'.$radName.'" بنجاح');
    }

    /**
     * تعديل سعر خدمة إضافية معلقة بالعملية الجراحية
     */
    public function updateSurgeryExtraService(Request $request, Surgery $surgery, SurgeryExtraService $extraService)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بتعديل خدمات العمليات');
        }

        if ($extraService->surgery_id !== $surgery->id) {
            abort(404, 'الخدمة غير مرتبطة بهذه العملية');
        }

        if ($extraService->payment_status === 'paid') {
            return response()->json(['error' => 'لا يمكن تعديل خدمة مدفوعة'], 422);
        }

        $request->validate([
            'price' => 'required|numeric|min:0',
        ]);

        $price = (float) $request->input('price');
        $qty = max(1, (int) $extraService->quantity);
        $extraService->update([
            'price' => $price,
            'total_amount' => $price * $qty,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'price' => $price,
                'total_amount' => $price * $qty,
                'formatted_price' => number_format($price * $qty, 0).' د.ع',
            ]);
        }

        return redirect()->route('cashier.surgeries.payment.form', $surgery)
            ->with('success', 'تم تعديل سعر خدمة "'.$extraService->name.'" إلى '.number_format($price * $qty, 0).' د.ع');
    }

    /**
     * حفظ وتثبيت نسبة استقطاع العملية استثنائياً من قبل الأدمن
     */
    public function updateSurgeryCopay(Request $request, Surgery $surgery)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin) {
            abort(403, 'غير مصرح لك بتعديل نسبة الاستقطاع الخاصة بالعملية الجراحية، هذه الصلاحية محصورة بالإدارة فقط.');
        }

        $request->validate([
            'copay_percentage' => 'required|numeric|min:0|max:100',
        ]);

        $newCopay = (float) $request->input('copay_percentage');
        $oldCopay = $surgery->copay_percentage;

        $surgery->update([
            'copay_percentage' => $newCopay,
        ]);

        \App\Services\UserActivityLogger::log(
            action: 'surgery_admin_copay_override',
            category: 'cashier',
            description: "قام الأدمن ({$user->name}) بتعديل نسبة استقطاع العملية #{$surgery->id} إلى ({$newCopay}%) استثنائياً.",
            subject: $surgery,
            isSensitive: true,
            properties: [
                'old_copay' => $oldCopay,
                'new_copay' => $newCopay,
            ],
            user: $user
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'تم حفظ وتثبيت نسبة استقطاع العملية بنجاح إلى '.$newCopay.'%',
                'copay_percentage' => $newCopay,
            ]);
        }

        return redirect()->route('cashier.surgeries.payment.form', $surgery)
            ->with('success', 'تم حفظ وتثبيت نسبة استقطاع العملية بنجاح إلى '.$newCopay.'% وسيتمكن موظف الكاشير من التسديد بموجبها فوراً.');
    }

    /**
     * معالجة دفع العملية الجراحية
     */
    public function processSurgeryPayment(Request $request, Surgery $surgery)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بقبض وتثبيت دفعات العمليات الجراحية');
        }

        $this->surgeryBilling->reconcileVoidedSurgeryPayments($surgery);

        if ($surgery->status === 'cancelled') {
            return redirect()->route('cashier.surgeries.index')
                ->with('warning', 'لا يمكن تسجيل دفع على عملية ملغاة');
        }

        $request->validate([
            'payment_method' => 'required|in:cash,card,insurance,split',
            'amount' => 'required|numeric|min:0',
            'cash_amount' => 'nullable|numeric|min:0',
            'card_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'inclusive' => 'nullable|boolean',
            'package_included' => 'nullable|array',
            'package_included.lab' => 'nullable|array',
            'package_included.extra' => 'nullable|array',
            'package_included.radiology' => 'nullable|array',
            'pay_surgery' => 'nullable',
            'pay_additional_operations' => 'nullable|array',
            'pay_additional_operations.*' => 'integer',
            'additional_operations_rendered' => 'nullable|boolean',
            'surgery_payment_type' => 'nullable|in:full,partial',
            'surgery_custom_amount' => 'nullable|numeric|min:1',
            'pay_room' => 'nullable',
            'room_payment_type' => 'nullable|in:full,partial',
            'room_custom_amount' => 'nullable|numeric|min:1',
            'custom_surgery_fee' => 'nullable|numeric|min:0',
            'surgery_fee_override_reason' => 'nullable|string|max:500',
            'custom_room_fee' => 'nullable|numeric|min:0',
            'room_fee_override_reason' => 'nullable|string|max:500',
            'custom_lab_fees' => 'nullable|array',
            'custom_lab_fees.*' => 'nullable|numeric|min:0',
            'lab_fee_override_reasons' => 'nullable|array',
            'lab_fee_override_reasons.*' => 'nullable|string|max:500',
            'custom_rad_fees' => 'nullable|array',
            'custom_rad_fees.*' => 'nullable|numeric|min:0',
            'rad_fee_override_reasons' => 'nullable|array',
            'rad_fee_override_reasons.*' => 'nullable|string|max:500',
            'extra_fee_override_reasons' => 'nullable|array',
            'extra_fee_override_reasons.*' => 'nullable|string|max:500',
            'consultation_fee_override_reasons' => 'nullable|array',
            'consultation_fee_override_reasons.*' => 'nullable|string|max:500',
            'pay_lab_tests' => 'nullable|array',
            'pay_radiology_tests' => 'nullable|array',
            'pay_extra_services' => 'nullable|array',
            'pay_consultations' => 'nullable|array',
            'consultation_prices' => 'nullable|array',
            'package_included.consultation' => 'nullable|array',
        ]);

        // التحقق من أن العملية لم يتم دفعها بالكامل (أو تم ترقية الغرفة ويوجد فرق مالي)
        $stayDetails = $surgery->calculateStayDetails();
        $isInsuranceSurgery = in_array($surgery->insurance_type, ['hi', 'moi']) || in_array($surgery->patient?->insurance_type, ['hi', 'moi']);
        $isStayInsForm = $isInsuranceSurgery && ($stayDetails['is_insurance_calculated'] ?? false);
        $targetRoomFee = $isStayInsForm ? ($stayDetails['patient_stay_share'] ?? 0) : ($stayDetails['total_fee'] ?? ($surgery->room_fee ?? 0));
        $hasRemainingRoomFee = (($targetRoomFee) - ($surgery->room_fee_paid_amount ?? 0)) > 0;
        $hasPendingExtraServices = $surgery->extraServices()->where('payment_status', '!=', 'paid')->exists();
        $hasPendingLab = $surgery->labTests()->where('payment_status', '!=', 'paid')->exists();
        $hasPendingRad = $surgery->radiologyTests()->where('payment_status', '!=', 'paid')->exists();
        $hasPendingConsultations = $surgery->consultations()->where('payment_status', '!=', 'paid')->exists();

        if ($surgery->discharged_at && ! $surgery->calculatePendingItemsBreakdown()['has_any_pending_reason']) {
            return redirect()->route('cashier.surgeries.index')
                ->with('error', 'تم تخريج المريض نهائياً وبراءة ذمته مسبقاً.');
        }

        // determine if user marked cost as inclusive
        $isInclusive = $request->has('inclusive');

        // التحقق من تحديد عنصر واحد على الأقل للدفع
        $paySurgery = $request->has('pay_surgery');
        $payAdditionalOps = array_map('intval', (array) $request->input('pay_additional_operations', []));
        $hasAdditionalOpsRendered = $request->boolean('additional_operations_rendered');
        if (! $hasAdditionalOpsRendered && $paySurgery && empty($payAdditionalOps)) {
            $payAdditionalOps = $surgery->additionalOperations()
                ->where('payment_status', '!=', 'paid')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->toArray();
        }
        $payRoom = $request->has('pay_room');
        $payLabTests = $request->input('pay_lab_tests', []);
        $payRadiologyTests = $request->input('pay_radiology_tests', []);
        $payExtraServices = $request->input('pay_extra_services', []);
        $payConsultations = $request->input('pay_consultations', []);

        if ($isInclusive) {
            // inclusive covers other costs, so we mark them as paid, but they add 0 to the actual cash amount paid this time
            $payRoom = true;
            $payLabTests = $surgery->labTests->pluck('id')->toArray();
            $payRadiologyTests = $surgery->radiologyTests->pluck('id')->toArray();
            $paySurgery = true;
            $payAdditionalOps = $surgery->additionalOperations()->pluck('id')->map(fn ($id) => (int) $id)->toArray();
        }

        if (! $paySurgery && empty($payAdditionalOps) && ! $payRoom && empty($payLabTests) && empty($payRadiologyTests) && empty($payExtraServices) && empty($payConsultations)) {
            return redirect()->back()
                ->with('error', 'يرجى تحديد عنصر واحد على الأقل للدفع')
                ->withInput();
        }

        DB::beginTransaction();
        try {
            $surgery = Surgery::whereKey($surgery->id)->lockForUpdate()->firstOrFail();
            $actualAmount = 0;
            $paidItems = [];

            $insuranceType = $request->input('insurance_type', $surgery->insurance_type ?? $surgery->patient->insurance_type ?? 'none');
            $patient = $surgery->patient;
            $isInsurance = ($insuranceType === 'moi' || $insuranceType === 'hi');

            // إذا قام الأدمن بتحديد نسبة استثنائية للعملية أو كانت مثبتة مسبقاً، نعتمدها للعملية حصراً
            $hasManualCopay = $isAdmin && $request->filled('copay_percentage') && is_numeric($request->copay_percentage);
            if ($hasManualCopay) {
                $surgeryCopay = (float) $request->copay_percentage;
            } elseif ($surgery->copay_percentage !== null) {
                $surgeryCopay = (float) $surgery->copay_percentage;
            } elseif ($insuranceType === 'hi' && $patient?->healthInsuranceCategory) {
                $surgeryCopay = (float) $patient->getCopayPercentageFor('surgery');
            } elseif ($request->has('copay_percentage') && $request->copay_percentage !== null && $request->copay_percentage !== '') {
                $surgeryCopay = (float) $request->copay_percentage;
            } else {
                $surgeryCopay = (float) ($surgery->insurance_copay_percentage ?? $patient->copay_percentage ?? 15.0);
            }

            // الفحوصات والخدمات المرافقة تعتمد نسبتها الرسمية من فئة المريض أو نسبتها المحددة دون أن تتأثر بتعديل نسبة العملية الاستثنائي
            if ($insuranceType === 'hi' && $patient?->healthInsuranceCategory) {
                $labCopay = (float) $patient->getCopayPercentageFor('lab');
                $radCopay = (float) $patient->getCopayPercentageFor('radiology');
                $ecgCopay = (float) $patient->getCopayPercentageFor('ecg');
            } else {
                $labCopay = $patient ? (float) $patient->getCopayPercentageFor('lab') : $surgeryCopay;
                $radCopay = $patient ? (float) $patient->getCopayPercentageFor('radiology') : $surgeryCopay;
                $ecgCopay = $patient ? (float) $patient->getCopayPercentageFor('ecg') : $surgeryCopay;
            }

            // 1. Surgery Fee Payment (فصل العملية الأساسية عن كل عملية إضافية بدقة 100%)
            $surgeryFeePaidThisTime = 0.0;
            $primaryFeePaidThisTime = 0.0;
            $surgeryApproved = 0.0;
            $surgeryPatientShare = 0.0;
            $surgeryInsuranceShare = 0.0;
            $targetSurgeryFee = $surgery->getTargetPatientSurgeryFee();
            $remainingSurgeryFee = max(0.0, $targetSurgeryFee - (float) ($surgery->surgery_fee_paid_amount ?? 0));
            $paidAdditionalOpUpdates = [];
            $includedPackageItems = [];
            $itemOverrideNotes = [];
            $itemDiscountTotal = 0.0;
            $primaryDiscountDelta = 0.0;

            if ($paySurgery || ! empty($payAdditionalOps)) {
                if ($surgery->billing_status === 'pending_review') {
                    throw new \Exception('تم تعديل نوع أو تفاصيل هذه العملية وما زالت بانتظار اعتماد التسعيرة الجديدة من الحسابات؛ يمكنك استلام أجور الغرفة والفحوصات الآن.');
                }

                $surgery->load(['additionalOperations.surgicalOperation']);
                $addOpsPaidSum = (float) $surgery->additionalOperations->sum('paid_amount');
                $alreadyPaidPrimary = max(0.0, (float) ($surgery->surgery_fee_paid_amount ?? 0) - $addOpsPaidSum);

                if ($paySurgery) {
                    $primaryOpFee = (float) ($surgery->surgery_fee ?? 0);
                    $primaryPatTarget = $isInsurance ? round($primaryOpFee * ($surgeryCopay / 100.0), 2) : $primaryOpFee;
                    $primaryInsTarget = $isInsurance ? max(0.0, $primaryOpFee - $primaryPatTarget) : 0.0;
                    $remPrimaryPat = max(0.0, $primaryPatTarget - $alreadyPaidPrimary);
                    $isPrimaryZeroExempt = $isInsurance && $primaryPatTarget <= 0 && $primaryOpFee > 0 && $surgery->surgery_fee_paid !== 'paid';

                    if ($remPrimaryPat > 0 || $isPrimaryZeroExempt) {
                        if ($request->input('surgery_payment_type') === 'partial' && $remPrimaryPat > 0) {
                            $customAmount = floatval($request->input('surgery_custom_amount'));
                            if ($customAmount <= 0) {
                                throw new \Exception('المبلغ المحدد لدفع رسوم العملية غير صالح');
                            }
                            $pPat = min($customAmount, $remPrimaryPat);
                            $pIns = $alreadyPaidPrimary > 0 ? 0.0 : $primaryInsTarget;
                            $pAppr = $pPat + $pIns;
                        } else {
                            $pPat = $remPrimaryPat;
                            $pIns = $alreadyPaidPrimary > 0 ? 0.0 : $primaryInsTarget;
                            $pAppr = $alreadyPaidPrimary > 0 ? ($pPat + $pIns) : $primaryOpFee;
                            $surgOvr = $this->resolveItemPriceOverride(
                                $pPat,
                                $request->input('custom_surgery_fee'),
                                $request->input('surgery_fee_override_reason'),
                                'surgery_fee_override_reason',
                                'surgery',
                                $surgery->id,
                                'رسوم العملية الجراحية',
                                $user->id,
                                $includedPackageItems,
                                $itemOverrideNotes
                            );
                            if ($surgOvr['overridden']) {
                                $pPat = $surgOvr['amount'];
                                if (! $isInsurance) {
                                    $pAppr = $pPat;
                                }
                                $primaryDiscountDelta = $surgOvr['discount'];
                                $itemDiscountTotal += $surgOvr['discount'];
                            }
                        }

                        $primaryFeePaidThisTime = $pPat;
                        $surgeryFeePaidThisTime += $pPat;
                        $surgeryApproved += $pAppr;
                        $surgeryPatientShare += $pPat;
                        $surgeryInsuranceShare += $pIns;
                        $actualAmount += $pPat;

                        $surgLine = $isInsurance
                            ? 'رسوم العملية الجراحية (الأساسية: '.$surgery->surgery_type.')'.($isInclusive ? ' (شاملة)' : '').' - مدفوع: '.number_format($pPat, 0).' د.ع (إجمالي التسعيرة: '.number_format($pAppr, 0).' د.ع | نسبة التحمل: '.$surgeryCopay.'%)'
                            : 'رسوم العملية الجراحية (الأساسية: '.$surgery->surgery_type.')'.($isInclusive ? ' (شاملة)' : '').' - مدفوع: '.number_format($pPat, 0).' د.ع';
                        if (! empty($surgOvr['overridden'])) {
                            $surgLine .= ' (تعديل يدوي من '.number_format($remPrimaryPat, 0).' د.ع - السبب: '.$surgOvr['reason'].')';
                        }
                        $paidItems[] = $surgLine;
                    }
                }

                if (! empty($payAdditionalOps)) {
                    foreach ($surgery->additionalOperations as $addOp) {
                        if (! in_array((int) $addOp->id, $payAdditionalOps, true) || $addOp->payment_status === 'paid') {
                            continue;
                        }
                        $bd = $addOp->calculatePricingBreakdown($surgery, $insuranceType, $surgeryCopay);
                        $remAddPat = $bd['remaining_patient_share'];
                        $remAddIns = $bd['paid_amount'] > 0 ? 0.0 : $bd['insurance_share'];
                        $addAppr = $bd['paid_amount'] > 0 ? ($remAddPat + $remAddIns) : $bd['gross_fee'];

                        if ($remAddPat <= 0 && ! ($isInsurance && ! $bd['is_cash'] && $bd['gross_fee'] > 0)) {
                            continue;
                        }

                        $surgeryFeePaidThisTime += $remAddPat;
                        $surgeryApproved += $addAppr;
                        $surgeryPatientShare += $remAddPat;
                        $surgeryInsuranceShare += $remAddIns;
                        $actualAmount += $remAddPat;

                        $opName = $addOp->surgicalOperation?->name ?? 'عملية جراحية إضافية';
                        if ($isInsurance && ! $bd['is_cash']) {
                            $paidItems[] = 'رسوم العملية الجراحية الإضافية ('.$opName.') - مدفوع: '.number_format($remAddPat, 0).' د.ع (إجمالي التسعيرة: '.number_format($addAppr, 0).' د.ع | نسبة التحمل: '.$bd['effective_copay_pct'].'%)';
                        } else {
                            $paidItems[] = 'رسوم العملية الجراحية الإضافية ('.$opName.' - كاش 100%) - مدفوع: '.number_format($remAddPat, 0).' د.ع';
                        }

                        $paidAdditionalOpUpdates[] = [
                            'model' => $addOp,
                            'paid_delta' => $remAddPat,
                        ];
                    }
                }
            }

            // 2. Room Fee Payment
            $doctorDeductionsAmount = 0.0;
            $roomFeePaidThisTime = 0;
            $roomApproved = 0.0;
            $roomPatientShare = 0.0;
            $roomInsuranceShare = 0.0;
            $stayDetails = $surgery->calculateStayDetails();
            $isStayIns = $isInsurance && ($stayDetails['is_insurance_calculated'] ?? false);
            $isRoomPackageIncluded = $isInclusive || ($request->has('package_included.room') && $request->input('package_included.room') == '1');

            $remainingRoomFee = 0.0;
            $roomFeeOverridden = false;
            $roomOverrideReason = trim((string) $request->input('room_fee_override_reason', ''));

            if ($payRoom) {
                $remainingRoomFee = $isStayIns
                    ? max(0, ($stayDetails['patient_stay_share'] ?? 0) - ($surgery->room_fee_paid_amount ?? 0))
                    : max(0, ($surgery->room_fee ?? 0) - ($surgery->room_fee_paid_amount ?? 0));

                $hasCustomRoomOverride = $request->filled('custom_room_fee') && abs((float) $request->input('custom_room_fee') - (float) $remainingRoomFee) > 0.01;

                if ($remainingRoomFee > 0 || $isStayIns || $hasCustomRoomOverride) {
                    if ($isRoomPackageIncluded) {
                        $roomFeePaidThisTime = 0;
                        $roomApproved = (float) $remainingRoomFee;
                        $roomPatientShare = 0.0;
                        $roomInsuranceShare = (float) ($isStayIns ? ($stayDetails['insurance_stay_share'] ?? 0) : 0);
                        $roomBearer = $isInsurance ? 'insurance' : 'doctor';
                        $roomDeductPrice = (float) ($surgery->room_fee > 0 ? $surgery->room_fee : $remainingRoomFee);
                        if (! $isInsurance && $roomDeductPrice > 0) {
                            $doctorDeductionsAmount += $roomDeductPrice;
                        }
                        $includedPackageItems[] = [
                            'type' => 'room',
                            'id' => $surgery->room_id,
                            'name' => 'أجور الغرفة والإقامة',
                            'price' => $roomDeductPrice,
                            'bearer' => $roomBearer,
                        ];
                        $paidItems[] = 'أجور الغرفة والإقامة (مشمولة بالكامل ضمن باقة العملية - 0 د.ع)'.(! $isInsurance && $roomDeductPrice > 0 ? ' [استقطاع جراح: '.number_format($roomDeductPrice, 0).' د.ع]' : '');
                    } else {
                        if ($hasCustomRoomOverride) {
                            if ($roomOverrideReason === '') {
                                throw \Illuminate\Validation\ValidationException::withMessages([
                                    'room_fee_override_reason' => 'يجب إدخال سبب وملاحظة عند تعديل أجور الغرفة يدوياً.',
                                ]);
                            }
                            $roomFeePaidThisTime = max(0.0, (float) $request->input('custom_room_fee'));
                            $roomFeeOverridden = true;
                            $includedPackageItems[] = [
                                'type' => 'room_fee_override',
                                'original_amount' => (float) $remainingRoomFee,
                                'overridden_amount' => (float) $roomFeePaidThisTime,
                                'reason' => $roomOverrideReason,
                                'overridden_by' => $user->id,
                                'overridden_at' => now()->toDateTimeString(),
                            ];
                        } else {
                            $roomFeePaidThisTime = $remainingRoomFee;
                        }
                        $actualAmount += $roomFeePaidThisTime;
                        if ($isInsurance) {
                            if ($isStayIns) {
                                $roomPatientShare = (float) $roomFeePaidThisTime;
                                $roomInsuranceShare = (float) ($stayDetails['insurance_stay_share'] ?? 0);
                                $roomApproved = $roomPatientShare + $roomInsuranceShare;
                            } else {
                                $roomApproved = (float) $roomFeePaidThisTime;
                                $roomPatientShare = round($roomApproved * ($surgeryCopay / 100.0), 2);
                                $roomInsuranceShare = max(0.0, $roomApproved - $roomPatientShare);
                            }
                        } else {
                            $roomApproved = (float) $roomFeePaidThisTime;
                            $roomPatientShare = $roomApproved;
                            $roomInsuranceShare = 0.0;
                        }
                        $roomPaidItem = 'أجور الغرفة والإقامة - مدفوع: '.number_format($roomPatientShare, 0).' د.ع';
                        if ($roomFeeOverridden) {
                            $roomPaidItem .= ' (تعديل يدوي من '.number_format($remainingRoomFee, 0).' د.ع';
                            if ($roomOverrideReason !== '') {
                                $roomPaidItem .= ' - السبب: '.$roomOverrideReason;
                            }
                            $roomPaidItem .= ')';
                        } elseif ($roomOverrideReason !== '') {
                            $roomPaidItem .= ' (ملاحظة: '.$roomOverrideReason.')';
                        }
                        $paidItems[] = $roomPaidItem;
                    }
                }
            }

            // 3. Lab Tests (التحاليل المخبرية المرافقة للعملية - إما مشمولة بالباقة أو منفصلة نقدية/ضمان)
            $hasPkgInput = $request->has('package_included') || $request->boolean('package_included_submitted');
            $pkgIncludedLabs = (array) $request->input('package_included.lab', []);
            $isPostOpLabDefault = $surgery->surgery_fee_paid === 'paid' || $surgery->status === 'completed' || $surgery->postOpResidentStation()->exists();
            $labApproved = 0.0;
            $labPatientShare = 0.0;
            $labInsuranceShare = 0.0;

            $customLabFees = (array) $request->input('custom_lab_fees', []);
            $labFeeOverrideReasons = (array) $request->input('lab_fee_override_reasons', []);

            if (! empty($payLabTests)) {
                foreach ($surgery->labTests as $labTest) {
                    if (in_array($labTest->id, $payLabTests) && $labTest->payment_status !== 'paid') {
                        $lModel = $labTest->labTest;
                        $isIncluded = $hasPkgInput
                            ? (! empty($pkgIncludedLabs[$labTest->id]) || $isInclusive)
                            : (! $isPostOpLabDefault);

                        if ($isIncluded) {
                            $lPrice = (float) ($lModel->price ?? 0);
                            $lBearer = $isInsurance ? 'insurance' : 'doctor';
                            if (! $isInsurance && $lPrice > 0) {
                                $doctorDeductionsAmount += $lPrice;
                            } elseif ($isInsurance && $lPrice > 0) {
                                $labApproved += $lPrice;
                                $labInsuranceShare += $lPrice;
                                $labPatientShare += 0.0;
                            }
                            $includedPackageItems[] = [
                                'type' => 'lab',
                                'id' => $labTest->id,
                                'name' => $lModel->name ?? 'تحليل مختبري',
                                'price' => $lPrice,
                                'bearer' => $lBearer,
                            ];
                            $paidItems[] = 'تحليل: '.($lModel->name ?? 'غير محدد').' (مشمول ضمن باقة العملية - 0 د.ع)'.(! $isInsurance && $lPrice > 0 ? ' [استقطاع جراح: '.number_format($lPrice, 0).' د.ع]' : ($isInsurance ? ' [مطالبة تأمين/داخلية]' : ''));
                        } else {
                            $lBase = (float) ($lModel->price ?? 0);
                            $lHi = (float) (($lModel && $lModel->hi_price > 0) ? $lModel->hi_price : $lBase);

                            if ($insuranceType === 'hi') {
                                $appr = $lHi;
                                $pShare = round($appr * ($labCopay / 100.0), 2);
                                $iShare = max(0.0, $appr - $pShare);
                            } elseif ($insuranceType === 'moi') {
                                $appr = $lBase;
                                $pShare = $lBase;
                                $iShare = 0.0;
                            } else {
                                $appr = $lBase;
                                $pShare = $lBase;
                                $iShare = 0.0;
                            }

                            $labOvr = $this->resolveItemPriceOverride(
                                $pShare,
                                $customLabFees[$labTest->id] ?? null,
                                $labFeeOverrideReasons[$labTest->id] ?? null,
                                'lab_fee_override_reasons.'.$labTest->id,
                                'lab',
                                $labTest->id,
                                $lModel->name ?? 'تحليل مختبري',
                                $user->id,
                                $includedPackageItems,
                                $itemOverrideNotes
                            );
                            if ($labOvr['overridden']) {
                                $pShare = $labOvr['amount'];
                                if (! $isInsurance) {
                                    $appr = $pShare;
                                }
                                $itemDiscountTotal += $labOvr['discount'];
                            }

                            $labApproved += $appr;
                            $labPatientShare += $pShare;
                            $labInsuranceShare += $iShare;

                            $labLine = 'تحليل: '.($lModel->name ?? 'غير محدد').' (غير مشمول بالعملية - '.number_format($pShare, 0).' د.ع)';
                            if ($labOvr['overridden']) {
                                $labLine .= ' [تعديل: '.$labOvr['reason'].']';
                            }
                            $paidItems[] = $labLine;
                        }
                    }
                }
            }

            // 4. Radiology Tests (الأشعة المرافقة)
            $pkgIncludedRad = (array) $request->input('package_included.radiology', []);
            $radApproved = 0.0;
            $radPatientShare = 0.0;
            $radInsuranceShare = 0.0;
            $customRadFees = (array) $request->input('custom_rad_fees', []);
            $radFeeOverrideReasons = (array) $request->input('rad_fee_override_reasons', []);

            if (! empty($payRadiologyTests)) {
                foreach ($surgery->radiologyTests as $radiologyTest) {
                    if (in_array($radiologyTest->id, $payRadiologyTests) && $radiologyTest->payment_status !== 'paid') {
                        $rModel = $radiologyTest->radiologyType;
                        $isIncluded = ! empty($pkgIncludedRad[$radiologyTest->id]) || $isInclusive;

                        if ($isIncluded) {
                            $rPrice = (float) ($rModel ? $rModel->getRegularPrice() : 0);
                            $rBearer = $isInsurance ? 'insurance' : 'doctor';
                            if (! $isInsurance && $rPrice > 0) {
                                $doctorDeductionsAmount += $rPrice;
                            } elseif ($isInsurance && $rPrice > 0) {
                                $radApproved += $rPrice;
                                $radInsuranceShare += $rPrice;
                                $radPatientShare += 0.0;
                            }
                            $includedPackageItems[] = [
                                'type' => 'radiology',
                                'id' => $radiologyTest->id,
                                'name' => $rModel->name ?? 'فحص أشعة',
                                'price' => $rPrice,
                                'bearer' => $rBearer,
                            ];
                            $paidItems[] = 'أشعة: '.($rModel->name ?? 'غير محدد').' (مشمولة ضمن باقة العملية - 0 د.ع)'.(! $isInsurance && $rPrice > 0 ? ' [استقطاع جراح: '.number_format($rPrice, 0).' د.ع]' : ($isInsurance ? ' [مطالبة تأمين/داخلية]' : ''));
                        } else {
                            $rBase = (float) ($rModel ? $rModel->getRegularPrice() : 0);
                            $rHi = (float) (($rModel && $rModel->hi_price > 0) ? $rModel->hi_price : $rBase);

                            if ($insuranceType === 'hi') {
                                $appr = $rHi;
                                $pShare = round($appr * ($radCopay / 100.0), 2);
                                $iShare = max(0.0, $appr - $pShare);
                            } elseif ($insuranceType === 'moi') {
                                $appr = $rBase;
                                $pShare = $rBase;
                                $iShare = 0.0;
                            } else {
                                $appr = $rBase;
                                $pShare = $rBase;
                                $iShare = 0.0;
                            }

                            $radOvr = $this->resolveItemPriceOverride(
                                $pShare,
                                $customRadFees[$radiologyTest->id] ?? null,
                                $radFeeOverrideReasons[$radiologyTest->id] ?? null,
                                'rad_fee_override_reasons.'.$radiologyTest->id,
                                'radiology',
                                $radiologyTest->id,
                                $rModel->name ?? 'فحص أشعة',
                                $user->id,
                                $includedPackageItems,
                                $itemOverrideNotes
                            );
                            if ($radOvr['overridden']) {
                                $pShare = $radOvr['amount'];
                                if (! $isInsurance) {
                                    $appr = $pShare;
                                }
                                $itemDiscountTotal += $radOvr['discount'];
                            }

                            $radApproved += $appr;
                            $radPatientShare += $pShare;
                            $radInsuranceShare += $iShare;

                            $radLine = 'أشعة: '.($rModel->name ?? 'غير محدد').' (غير مشمولة - '.number_format($pShare, 0).' د.ع)';
                            if ($radOvr['overridden']) {
                                $radLine .= ' [تعديل: '.$radOvr['reason'].']';
                            }
                            $paidItems[] = $radLine;
                        }
                    }
                }
            }

            // 5. Extra Services (تخطيط قلب، خدمات فندقية، غرامات...)
            $pkgIncludedExtra = (array) $request->input('package_included.extra', []);
            $extraApproved = 0.0;
            $extraPatientShare = 0.0;
            $extraInsuranceShare = 0.0;
            $extraPrices = (array) $request->input('extra_service_prices', []);
            $extraFeeOverrideReasons = (array) $request->input('extra_fee_override_reasons', []);

            if (! empty($payExtraServices)) {
                $surgery->load('extraServices.service');
                foreach ($surgery->extraServices as $extraService) {
                    if (in_array($extraService->id, $payExtraServices) && $extraService->payment_status !== 'paid') {
                        $origExtraTotal = (float) $extraService->total_amount;
                        $extraOvr = ['overridden' => false, 'reason' => '', 'discount' => 0.0];
                        // تحديث السعر إذا تم إدخال سعر مخصص من الكاشير
                        if (isset($extraPrices[$extraService->id])) {
                            $customPrice = max(0.0, (float) $extraPrices[$extraService->id]);
                            $qty = max(1, (int) $extraService->quantity);
                            $newExtraTotal = $customPrice * $qty;
                            $extraOvr = $this->resolveItemPriceOverride(
                                $origExtraTotal,
                                $newExtraTotal,
                                $extraFeeOverrideReasons[$extraService->id] ?? null,
                                'extra_fee_override_reasons.'.$extraService->id,
                                'extra',
                                $extraService->id,
                                $extraService->name,
                                $user->id,
                                $includedPackageItems,
                                $itemOverrideNotes
                            );
                            if ($extraOvr['overridden']) {
                                $itemDiscountTotal += $extraOvr['discount'];
                            }
                            $extraService->update([
                                'price' => $customPrice,
                                'total_amount' => $newExtraTotal,
                            ]);
                        }
                        $isIncluded = ! empty($pkgIncludedExtra[$extraService->id]) || $isInclusive;
                        $eTotal = (float) $extraService->total_amount;

                        if ($isIncluded) {
                            $eBearer = $isInsurance ? 'insurance' : 'doctor';
                            if (! $isInsurance && $eTotal > 0) {
                                $doctorDeductionsAmount += $eTotal;
                            } elseif ($isInsurance && $eTotal > 0) {
                                $extraApproved += $eTotal;
                                $extraInsuranceShare += $eTotal;
                                $extraPatientShare += 0.0;
                            }
                            $includedPackageItems[] = [
                                'type' => 'extra',
                                'id' => $extraService->id,
                                'name' => $extraService->name,
                                'price' => $eTotal,
                                'bearer' => $eBearer,
                            ];
                            $paidItems[] = 'خدمة إضافية: '.$extraService->name.' (مشمولة ضمن باقة العملية - 0 د.ع)'.(! $isInsurance && $eTotal > 0 ? ' [استقطاع جراح: '.number_format($eTotal, 0).' د.ع]' : ($isInsurance ? ' [مطالبة تأمين/داخلية]' : ''));
                        } else {
                            $isMedical = ($extraService->service?->category === 'medical')
                                || str_contains($extraService->name, 'تخطيط')
                                || str_contains(strtolower($extraService->name), 'ecg');

                            if ($insuranceType === 'hi' && $isMedical) {
                                $appr = $eTotal;
                                $pShare = round($appr * ($ecgCopay / 100.0), 2);
                                $iShare = max(0.0, $appr - $pShare);
                            } else {
                                $appr = $eTotal;
                                $pShare = $eTotal;
                                $iShare = 0.0;
                            }

                            $extraApproved += $appr;
                            $extraPatientShare += $pShare;
                            $extraInsuranceShare += $iShare;

                            $extraLine = 'خدمة إضافية: '.$extraService->name.($extraService->quantity > 1 ? ' (×'.$extraService->quantity.')' : '').' - مدفوع: '.number_format($pShare, 0).' د.ع';
                            if (! empty($extraOvr['overridden'])) {
                                $extraLine .= ' [تعديل: '.$extraOvr['reason'].']';
                            }
                            $paidItems[] = $extraLine;
                        }
                    }
                }
            }

            // 6. Medical Consultations (استشارات الأطباء الاختصاص والسريرية)
            $pkgIncludedConsultations = (array) $request->input('package_included.consultation', []);
            $consultationApproved = 0.0;
            $consultationPatientShare = 0.0;
            $consultationInsuranceShare = 0.0;
            $consultationPrices = (array) $request->input('consultation_prices', []);
            $consultationFeeOverrideReasons = (array) $request->input('consultation_fee_override_reasons', []);
            $processedConsultations = [];

            if (! empty($payConsultations)) {
                $surgery->load(['consultations.doctor.user', 'consultations.doctor.department']);
                foreach ($surgery->consultations as $consultation) {
                    if (in_array($consultation->id, $payConsultations) && $consultation->payment_status !== 'paid') {
                        $origConsultFee = (float) $consultation->fee;
                        $consultOvr = ['overridden' => false, 'reason' => '', 'discount' => 0.0];
                        if (isset($consultationPrices[$consultation->id])) {
                            $customPrice = max(0.0, (float) $consultationPrices[$consultation->id]);
                            $consultOvr = $this->resolveItemPriceOverride(
                                $origConsultFee,
                                $customPrice,
                                $consultationFeeOverrideReasons[$consultation->id] ?? null,
                                'consultation_fee_override_reasons.'.$consultation->id,
                                'consultation',
                                $consultation->id,
                                'استشارة: د. '.($consultation->doctor?->user?->name ?? 'طبيب استشاري'),
                                $user->id,
                                $includedPackageItems,
                                $itemOverrideNotes
                            );
                            if ($consultOvr['overridden']) {
                                $itemDiscountTotal += $consultOvr['discount'];
                            }
                            $consultation->update(['fee' => $customPrice]);
                        }
                        $isIncluded = ! empty($pkgIncludedConsultations[$consultation->id]) || $isInclusive;
                        $cFee = (float) $consultation->fee;
                        $doctorName = $consultation->doctor?->user?->name ?? 'طبيب استشاري';

                        if ($isIncluded) {
                            $cBearer = $isInsurance ? 'insurance' : 'doctor';
                            if (! $isInsurance && $cFee > 0) {
                                $doctorDeductionsAmount += $cFee;
                            } elseif ($isInsurance && $cFee > 0) {
                                $consultationApproved += $cFee;
                                $consultationInsuranceShare += $cFee;
                                $consultationPatientShare += 0.0;
                            }
                            $includedPackageItems[] = [
                                'type' => 'consultation',
                                'id' => $consultation->id,
                                'name' => 'استشارة: د. '.$doctorName,
                                'price' => $cFee,
                                'bearer' => $cBearer,
                            ];
                            $paidItems[] = 'استشارة سريرية: د. '.$doctorName.' (مشمولة ضمن باقة العملية - 0 د.ع)'.(! $isInsurance && $cFee > 0 ? ' [استقطاع جراح: '.number_format($cFee, 0).' د.ع]' : ($isInsurance ? ' [مطالبة تأمين/داخلية]' : ''));

                            $processedConsultations[] = [
                                'model' => $consultation,
                                'fee' => $cFee,
                                'is_included' => true,
                                'patient_share' => 0.0,
                                'insurance_share' => $isInsurance ? $cFee : 0.0,
                            ];
                        } else {
                            if ($insuranceType === 'hi') {
                                $appr = $cFee;
                                $consultCopay = $patient ? (float) ($patient->copay_percentage ?? 15.0) : 15.0;
                                $pShare = round($appr * ($consultCopay / 100.0), 2);
                                $iShare = max(0.0, $appr - $pShare);
                            } else {
                                $appr = $cFee;
                                $pShare = $cFee;
                                $iShare = 0.0;
                            }

                            $consultationApproved += $appr;
                            $consultationPatientShare += $pShare;
                            $consultationInsuranceShare += $iShare;

                            $consultLine = 'استشارة سريرية: د. '.$doctorName.' - مدفوع: '.number_format($pShare, 0).' د.ع';
                            if (! empty($consultOvr['overridden'])) {
                                $consultLine .= ' [تعديل: '.$consultOvr['reason'].']';
                            }
                            $paidItems[] = $consultLine;

                            $processedConsultations[] = [
                                'model' => $consultation,
                                'fee' => $cFee,
                                'is_included' => false,
                                'patient_share' => $pShare,
                                'insurance_share' => $iShare,
                            ];
                        }
                    }
                }
            }

            $totalApprovedPayable = $surgeryApproved + $roomApproved + $labApproved + $radApproved + $extraApproved + $consultationApproved;
            $totalPatientShare = $surgeryPatientShare + $roomPatientShare + $labPatientShare + $radPatientShare + $extraPatientShare + $consultationPatientShare;
            $totalInsuranceShare = $surgeryInsuranceShare + $roomInsuranceShare + $labInsuranceShare + $radInsuranceShare + $extraInsuranceShare + $consultationInsuranceShare;

            $discountPercentage = 0.00;
            $discountAmount = 0.00;
            $discountReason = null;
            $discountBy = null;
            $patientPaidAmount = $totalPatientShare;

            // الخصم مسموح حصراً للمرضى النقديين (خارج الضمان تماماً)
            if (! $isInsurance) {
                $rawDiscountPerc = (float) $request->input('discount_percentage', 0);
                if ($rawDiscountPerc > 0 && $rawDiscountPerc <= 100) {
                    $discountPercentage = $rawDiscountPerc;
                    $discountAmount = round($totalPatientShare * ($discountPercentage / 100.0), 2);
                    $patientPaidAmount = max(0.0, $totalPatientShare - $discountAmount);
                    $discountReason = trim($request->input('discount_reason') ?: 'خصم إدارة');
                    $discountBy = $user->id;
                }
            }
            if ($itemDiscountTotal > 0) {
                $discountAmount += $itemDiscountTotal;
                $totalApprovedPayable += $itemDiscountTotal;
                $discountBy = $discountBy ?: $user->id;
                if (! empty($itemOverrideNotes)) {
                    $joinedOverrideReasons = implode(' | ', $itemOverrideNotes);
                    $discountReason = $discountReason ? ($discountReason.' | '.$joinedOverrideReasons) : $joinedOverrideReasons;
                }
            }

            if ($isInsurance) {
                $paidItems[] = 'تغطية الضمان: '.($insuranceType === 'moi' ? 'قوى الأمن الداخلي' : 'الضمان الصحي').' (نسبة العمليات: '.$surgeryCopay.'%)';
                $paidItems[] = 'حصة المريض: '.number_format($patientPaidAmount, 0).' د.ع | مطالبة الضمان: '.number_format($totalInsuranceShare, 0).' د.ع';
            }

            // معالجة نمط الدفع (كامل أم جزئي للمبلغ الكلي)
            $isPartialPayment = ($request->input('payment_mode') === 'partial') && $request->filled('custom_paid_amount');
            if ($isPartialPayment) {
                $customPaid = max(0.0, (float) $request->input('custom_paid_amount'));
                if ($customPaid <= 0) {
                    throw new \Exception('يرجى تحديد المبلغ المقبوض في الدفع الجزئي');
                }
                if ($customPaid > $patientPaidAmount) {
                    throw new \Exception('المبلغ المقبوض في الدفع الجزئي ('.number_format($customPaid, 0).' د.ع) لا يمكن أن يتجاوز صافي المبلغ المطلوب ('.number_format($patientPaidAmount, 0).' د.ع)');
                }

                $remainingDebt = max(0.0, $patientPaidAmount - $customPaid);
                $patientPaidAmount = $customPaid;
                $paidItems[] = 'نوع التسديد: دفع جزئي (المقبوض فعلياً: '.number_format($patientPaidAmount, 0).' د.ع | المتبقي كدين بذمة العملية: '.number_format($remainingDebt, 0).' د.ع)';
            }

            // التحقق من الدفع المركب (كاش + بطاقة)
            $paymentMethod = $request->input('payment_method', 'cash');
            $cashAmount = (float) $request->input('cash_amount', 0);
            $cardAmount = (float) $request->input('card_amount', 0);

            if ($paymentMethod === 'split') {
                $splitTotal = round($cashAmount + $cardAmount, 2);
                $expectedAmount = round($patientPaidAmount, 2);
                if (abs($splitTotal - $expectedAmount) > 1.0) {
                    throw new \Exception('في الدفع المركب، يجب أن يساوي مجموع الكاش ('.number_format($cashAmount, 0).' د.ع) والبطاقة ('.number_format($cardAmount, 0).' د.ع) المبلغ المطلوب تسديده ('.number_format($expectedAmount, 0).' د.ع)');
                }
                $paidItems[] = 'طريقة السداد: دفع مركب (كاش: '.number_format($cashAmount, 0).' د.ع | بطاقة: '.number_format($cardAmount, 0).' د.ع)';
            }

            // إنشاء وصف الدفع
            $description = 'دفع رسوم العملية الجراحية: '.$surgery->surgery_type.' (ID: #'.$surgery->id.')';
            if ($isInclusive) {
                $description .= "\nملاحظة: الشاملة (التكاليف المسبقة مٌضمَّنة)";
            }
            $description .= "\nالعناصر المدفوعة:\n- ".implode("\n- ", $paidItems);

            $effectiveSurgShareForBreakdown = $isPartialPayment
                ? max(0.0, min($remainingSurgeryFee, $patientPaidAmount - ($roomPatientShare + $labPatientShare + $radPatientShare + $extraPatientShare + $consultationPatientShare)))
                : $surgeryPatientShare;

            $includedPackageItems[] = [
                'type' => 'financial_breakdown',
                'surgery_patient_share' => (float) $effectiveSurgShareForBreakdown,
                'room_patient_share' => (float) $roomPatientShare,
                'lab_patient_share' => (float) $labPatientShare,
                'radiology_patient_share' => (float) $radPatientShare,
                'extra_patient_share' => (float) $extraPatientShare,
                'consultation_patient_share' => (float) $consultationPatientShare,
            ];

            // منع إنشاء وصل صفري (0.00) إذا كان المبلغ 0 ولا توجد مطالبة ضمان أو خصم وكان هناك وصل مسدد سابق للعملية
            $existingPositivePayment = ((float) $patientPaidAmount <= 0 && (float) $totalInsuranceShare <= 0 && (float) $discountAmount <= 0)
                ? Payment::where('surgery_id', $surgery->id)
                    ->where('payment_type', 'surgery')
                    ->whereNull('voided_at')
                    ->where('amount', '>', 0)
                    ->latest('id')
                    ->first()
                : null;

            $createdNewPayment = false;
            if ($existingPositivePayment) {
                $payment = $existingPositivePayment;
                $includedItemsOnly = array_values(array_filter(
                    $includedPackageItems,
                    fn ($item) => ($item['type'] ?? null) !== 'financial_breakdown'
                ));
                if ($doctorDeductionsAmount > 0 || ! empty($includedItemsOnly)) {
                    $mergedPkg = array_merge((array) ($payment->included_package_items ?? []), $includedItemsOnly);
                    $payment->update([
                        'doctor_deductions_amount' => (float) $payment->doctor_deductions_amount + (float) $doctorDeductionsAmount,
                        'included_package_items' => $mergedPkg,
                    ]);
                }
            } else {
                $createdNewPayment = false;
                // إنشاء سجل الدفع
                $payment = Payment::create([
                    'patient_id' => $surgery->patient_id,
                    'cashier_id' => $user->id,
                    'surgery_id' => $surgery->id,
                    'receipt_number' => Payment::generateReceiptNumber(),
                    'amount' => $patientPaidAmount,
                    'cash_amount' => $paymentMethod === 'split' ? $cashAmount : ($paymentMethod === 'cash' ? $patientPaidAmount : 0),
                    'card_amount' => $paymentMethod === 'split' ? $cardAmount : ($paymentMethod === 'card' ? $patientPaidAmount : 0),
                    'total_amount' => $totalApprovedPayable,
                    'patient_share' => $totalPatientShare,
                    'insurance_share' => $totalInsuranceShare,
                    'discount_percentage' => $discountPercentage,
                    'discount_amount' => $discountAmount,
                    'discount_reason' => $discountReason,
                    'discount_by' => $discountBy,
                    'insurance_type' => $insuranceType,
                    'insurance_card_no' => $request->insurance_card_no ?? $surgery->patient->insurance_card_no ?? null,
                    'copay_percentage' => $isInsurance ? $surgeryCopay : 0.00,
                    'claim_status' => $isInsurance ? 'pending' : 'none',
                    'payment_method' => $paymentMethod,
                    'payment_type' => 'surgery',
                    'doctor_deductions_amount' => $doctorDeductionsAmount,
                    'included_package_items' => $includedPackageItems,
                    'description' => $description,
                    'notes' => (static function () use ($request, $roomFeeOverridden, $roomOverrideReason, $roomFeePaidThisTime, $remainingRoomFee, $itemOverrideNotes) {
                        $baseNotes = trim((string) $request->notes);
                        if ($roomFeeOverridden || $roomOverrideReason !== '') {
                            $parts = ['تعديل أجور الغرفة: '.number_format($roomFeePaidThisTime, 0).' د.ع (بدلاً من '.number_format($remainingRoomFee ?? 0, 0).' د.ع)'];
                            if ($roomOverrideReason !== '') {
                                $parts[] = 'السبب: '.$roomOverrideReason;
                            }
                            $roomLine = implode(' | ', $parts);
                            $baseNotes = $baseNotes !== '' ? $baseNotes."\n".$roomLine : $roomLine;
                        }
                        if (! empty($itemOverrideNotes)) {
                            $itemsText = implode("\n", $itemOverrideNotes);
                            $baseNotes = $baseNotes !== '' ? $baseNotes."\n".$itemsText : $itemsText;
                        }

                        return $baseNotes !== '' ? $baseNotes : null;
                    })(),
                    'is_inclusive' => $isInclusive,
                    'paid_at' => Carbon::now(),
                ]);
                $createdNewPayment = true;
            }

            // تحديث مبالغ وحالة رسوم العملية والعمليات الإضافية
            if ($paySurgery || ! empty($paidAdditionalOpUpdates)) {
                if ($isPartialPayment) {
                    $ancillariesPaid = $roomPatientShare + $labPatientShare + $radPatientShare + $extraPatientShare + $consultationPatientShare;
                    $creditedToSurgery = max(0.0, $patientPaidAmount - $ancillariesPaid);
                    $surgeryDelta = min($creditedToSurgery, $remainingSurgeryFee);
                } else {
                    $surgeryDelta = $surgeryFeePaidThisTime;
                }

                foreach ($paidAdditionalOpUpdates as $upd) {
                    $addOpModel = $upd['model'];
                    $newAddPaid = (float) ($addOpModel->paid_amount ?? 0) + (float) $upd['paid_delta'];
                    $addOpModel->update([
                        'payment_status' => 'paid',
                        'paid_amount' => $newAddPaid,
                        'payment_id' => $payment->id,
                    ]);
                }

                $newSurgeryFeePaidAmount = ($surgery->surgery_fee_paid_amount ?? 0) + $surgeryDelta;
                $effectivePrimaryCovered = $newSurgeryFeePaidAmount + $primaryDiscountDelta;
                $surgeryFeePaidStatus = $effectivePrimaryCovered >= $targetSurgeryFee ? 'paid' : ($newSurgeryFeePaidAmount > 0 ? 'partial' : 'pending');

                $surgeryUpdatePayload = [
                    'surgery_fee_paid_amount' => $newSurgeryFeePaidAmount,
                    'surgery_fee_paid' => $surgeryFeePaidStatus,
                ];
                if (! empty($surgOvr['overridden']) && ! $isInsurance) {
                    $surgeryUpdatePayload['surgery_fee'] = max(0.0, ($alreadyPaidPrimary ?? 0.0) + $primaryFeePaidThisTime);
                }
                if ($isInsurance) {
                    $surgeryUpdatePayload['insurance_type'] = $insuranceType;
                    if ($surgery->copay_percentage === null || $hasManualCopay) {
                        $surgeryUpdatePayload['copay_percentage'] = $surgeryCopay;
                    }
                }
                $surgery->update($surgeryUpdatePayload);

                // تسجيل استحقاق الطبيب الجراح الصافي في جدول DoctorDue (بعد خصم الباقة والأجهزة الطبية)
                if ($surgery->doctor_id) {
                    $grossSurgeryFee = $surgery->getTotalSurgeryPatientFee();
                    $devicesDeductions = $surgery->getDevicesTotalFee();
                    if (! $isInsurance) {
                        $netDoctorDue = max(0.0, $grossSurgeryFee - $doctorDeductionsAmount - $devicesDeductions);
                        $dueNotes = 'أتعاب جراحة العملية #'.$surgery->id.' ('.number_format($grossSurgeryFee, 0).' د.ع)';
                        if ($doctorDeductionsAmount > 0) {
                            $dueNotes .= ' - استقطاعات الباقة ('.number_format($doctorDeductionsAmount, 0).' د.ع)';
                        }
                        if ($devicesDeductions > 0) {
                            $dueNotes .= ' - أجهزة طبية ('.number_format($devicesDeductions, 0).' د.ع)';
                        }
                    } else {
                        $netDoctorDue = max(0.0, $grossSurgeryFee - $devicesDeductions);
                        $dueNotes = 'أتعاب جراحة عملية ضمان صحي #'.$surgery->id.' ('.number_format($grossSurgeryFee, 0).' د.ع)';
                        if ($devicesDeductions > 0) {
                            $dueNotes .= ' - أجهزة طبية ('.number_format($devicesDeductions, 0).' د.ع)';
                        }
                    }

                    DoctorDue::updateOrCreate(
                        [
                            'doctor_id' => $surgery->doctor_id,
                            'payment_id' => $payment->id,
                        ],
                        [
                            'amount' => $netDoctorDue,
                            'status' => 'pending',
                            'notes' => $dueNotes,
                        ]
                    );
                }
            }

            // تحديث مبالغ وحالة رسوم الغرفة
            if ($payRoom) {
                $surgeryUpdates = [];
                if ($roomFeePaidThisTime > 0) {
                    $surgeryUpdates['room_fee_paid_amount'] = ($surgery->room_fee_paid_amount ?? 0) + $roomFeePaidThisTime;
                }
                if ($roomFeeOverridden) {
                    $surgeryUpdates['room_fee'] = ($surgery->room_fee_paid_amount ?? 0) + $roomFeePaidThisTime;
                } elseif (isset($targetRoomFee) && $targetRoomFee > 0) {
                    $surgeryUpdates['room_fee'] = $targetRoomFee;
                }
                if ($isRoomPackageIncluded) {
                    $surgeryUpdates['is_room_package_included'] = true;
                    $surgeryUpdates['room_deduction_bearer'] = $isInsurance ? 'insurance' : 'doctor';
                }
                if (! empty($surgeryUpdates)) {
                    $surgery->update($surgeryUpdates);
                }
            }

            // تحديث حالة التحاليل المدفوعة
            $customLabFees = (array) $request->input('custom_lab_fees', []);
            $labFeeOverrideReasons = (array) $request->input('lab_fee_override_reasons', []);

            if (! empty($payLabTests)) {
                foreach ($surgery->labTests as $labTest) {
                    if (in_array($labTest->id, $payLabTests) && $labTest->payment_status !== 'paid') {
                        $isIncluded = $hasPkgInput
                            ? (! empty($pkgIncludedLabs[$labTest->id]) || $isInclusive)
                            : (! $isPostOpLabDefault);
                        $labNote = $isIncluded ? trim(($labTest->notes ?? '').' (مشمول ضمن باقة العملية)') : $labTest->notes;
                        $lPrice = (float) ($labTest->labTest?->price ?? 0);
                        $labTest->update([
                            'payment_status' => 'paid',
                            'payment_id' => $payment->id,
                            'is_package_included' => $isIncluded,
                            'included_deductible_price' => $isIncluded ? $lPrice : null,
                            'deduction_bearer' => $isIncluded ? ($isInsurance ? 'insurance' : 'doctor') : null,
                            'notes' => $labNote,
                        ]);
                    }
                }
            }

            // تحديث حالة الأشعة المدفوعة
            if (! empty($payRadiologyTests)) {
                foreach ($surgery->radiologyTests as $radiologyTest) {
                    if (in_array($radiologyTest->id, $payRadiologyTests) && $radiologyTest->payment_status !== 'paid') {
                        $isIncluded = ! empty($pkgIncludedRad[$radiologyTest->id]) || $isInclusive;
                        $rPrice = (float) ($radiologyTest->radiologyType ? $radiologyTest->radiologyType->getRegularPrice() : 0);
                        $radiologyTest->update([
                            'payment_status' => 'paid',
                            'payment_id' => $payment->id,
                            'is_package_included' => $isIncluded,
                            'included_deductible_price' => $isIncluded ? $rPrice : null,
                            'deduction_bearer' => $isIncluded ? ($isInsurance ? 'insurance' : 'doctor') : null,
                        ]);
                    }
                }
            }

            // تحديث حالة الخدمات الإضافية المدفوعة
            if (! empty($payExtraServices)) {
                foreach ($surgery->extraServices as $extraService) {
                    if (in_array($extraService->id, $payExtraServices) && $extraService->payment_status !== 'paid') {
                        $isIncluded = ! empty($pkgIncludedExtra[$extraService->id]) || $isInclusive;
                        $extraNote = $isIncluded ? trim(($extraService->notes ?? '').' (مشمول ضمن باقة العملية)') : $extraService->notes;
                        $ePrice = (float) $extraService->total_amount;
                        $extraService->update([
                            'payment_status' => 'paid',
                            'payment_id' => $payment->id,
                            'is_package_included' => $isIncluded,
                            'included_deductible_price' => $isIncluded ? $ePrice : null,
                            'deduction_bearer' => $isIncluded ? ($isInsurance ? 'insurance' : 'doctor') : null,
                            'notes' => $extraNote,
                        ]);
                    }
                }
            }

            // تحديث حالة الاستشارات الطبية المدفوعة وتسجيل استحقاقات الاستشاري
            foreach ($processedConsultations as $cData) {
                /** @var SurgeryConsultation $cModel */
                $cModel = $cData['model'];
                $cModel->update([
                    'payment_status' => 'paid',
                    'payment_id' => $payment->id,
                    'is_package_included' => $cData['is_included'],
                    'patient_share' => $cData['patient_share'],
                    'insurance_share' => $cData['insurance_share'],
                ]);

                // قيد استحقاق الطبيب الاستشاري في DoctorDue و ConsultationRevenue
                if ($cModel->doctor_id) {
                    $docDueFee = (float) $cData['fee'];
                    $cDocName = $cModel->doctor?->user?->name ?? 'الاستشاري';

                    DoctorDue::updateOrCreate(
                        [
                            'doctor_id' => $cModel->doctor_id,
                            'payment_id' => $payment->id,
                        ],
                        [
                            'amount' => $docDueFee,
                            'status' => 'pending',
                            'notes' => 'أتعاب استشارة طبية سريرية للعملية #'.$surgery->id.' (المريض: '.($surgery->patient?->user?->name ?? 'مريض').')',
                        ]
                    );

                    \App\Models\ConsultationRevenue::updateOrCreate(
                        [
                            'payment_id' => $payment->id,
                            'doctor_id' => $cModel->doctor_id,
                        ],
                        [
                            'receipt_number' => $payment->receipt_number,
                            'payment_method' => $payment->payment_method ?? 'cash',
                            'payment_type' => 'surgery_consultation',
                            'cashier_id' => $payment->cashier_id,
                            'appointment_id' => null,
                            'patient_id' => $surgery->patient_id,
                            'department_id' => $cModel->doctor?->department_id,
                            'service_type_id' => null,
                            'examination_count' => 1,
                            'total_amount' => $docDueFee,
                            'doctor_share' => $docDueFee,
                            'hospital_share' => 0,
                            'doctor_percentage' => 100,
                            'movement_type' => 'payment',
                            'revenue_date' => $payment->paid_at ? $payment->paid_at->toDateString() : now()->toDateString(),
                            'paid_at' => $payment->paid_at ?? now(),
                            'notes' => 'استشارة طبية سريرية للعملية #'.$surgery->id.' (د. '.$cDocName.')',
                        ]
                    );
                }
            }

            // تحديد إذا تم دفع كل شيء أم لا باستخدام المزامنة الموحدة
            $surgery->refresh();
            $syncedStatus = $surgery->syncPaymentStatus();
            $allPaid = ($syncedStatus === 'paid');

            $surgeryUpdatesOnPay = [
                'payment_id' => $payment->id,
            ];
            if ($hasManualCopay) {
                $surgeryUpdatesOnPay['copay_percentage'] = $surgeryCopay;
            }

            $surgery->update($surgeryUpdatesOnPay);

            // توليد قيد المقبوضات المحاسبي + تحويل البنود غير المشمولة من الوسيط بعد ربط كافة الخدمات بالوصل
            if (! empty($createdNewPayment)) {
                try {
                    app(\App\Services\Accounting\FinancialRoutingService::class)->recordPaymentReceipt($payment, $user->id);
                } catch (\Throwable $e) {
                    \Log::warning('Financial routing error for surgery payment #'.$payment->id.': '.$e->getMessage());
                }
            }

            // تحديث حالة الطلبات المرتبطة إذا تم الدفع الكامل
            if ($allPaid && $surgery->visit_id) {
                MedicalRequest::where('visit_id', $surgery->visit_id)
                    ->where('payment_status', 'pending')
                    ->where('status', '!=', 'cancelled')
                    ->update(['payment_status' => 'paid']);

                // تحديث حالة الزيارة
                $surgery->visit->update(['status' => 'in_progress']);
            }

            DB::commit();

            $successMessage = $allPaid
                ? 'تم تسجيل الدفع الكامل بنجاح!'
                : 'تم تسجيل الدفع الجزئي بنجاح! المتبقي سيُدفع لاحقاً.';
            $successMessage .= ' رقم الإيصال: '.$payment->receipt_number;

            $targetTab = $allPaid ? 'inpatient' : 'pending';

            return redirect()->route('cashier.surgeries.index', ['tab' => $targetTab, 'highlight' => $surgery->id])
                ->with('success', $successMessage)
                ->with('payment_id', $payment->id);

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error processing request payment: '.$e->getMessage(), [
                'exception' => $e,
                'request_id' => $request->id,
            ]);

            return redirect()->back()
                ->with('error', 'حدث خطأ أثناء معالجة الدفع: '.$e->getMessage())
                ->withInput();
        }
    }

    /**
     * معالجة إرجاع المبالغ الزائدة للعملية الجراحية (Refund)
     */
    public function processSurgeryRefund(Request $request, Surgery $surgery)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || (! $user->can('process surgery payments') && ! $user->can('process refunds')))) {
            abort(403, 'غير مصرح لك بمعالجة استرجاع مبالغ العمليات');
        }

        $isCancelled = $surgery->status === 'cancelled';

        if ($isCancelled) {
            // للمريض: استرجاع المبلغ النقدي الفعلي الذي دفعه المريض فقط مخصوماً منه أي خدمات تم تنفيذها وتحديدها للاستقطاع
            $netPatientPaidCash = (float) $surgery->payments()->whereNull('voided_at')->where('amount', '>', 0)->sum('amount');
            $totalPaidAmount = $netPatientPaidCash > 0
                ? $netPatientPaidCash
                : (($surgery->surgery_fee_paid_amount ?? 0) + ($surgery->room_fee_paid_amount ?? 0));

            // استقطاع الخدمات والفحوصات المنفذة المحددة من قبل الكاشير لصالح المستشفى
            $totalDeductions = 0;
            $deductedDescriptions = [];

            // 1. التحاليل المخبرية المستقطعة
            $selectedLabIds = $request->input('pay_lab_tests', []);
            $packageIncludedLab = $request->input('package_included.lab', []);
            foreach ($surgery->labTests as $labTest) {
                if (in_array($labTest->id, $selectedLabIds)) {
                    $isPkgIncluded = ! empty($packageIncludedLab[$labTest->id]);
                    $price = $isPkgIncluded ? 0 : (float) ($labTest->included_deductible_price ?: ($labTest->labTest?->price ?? 0));
                    $labTest->update([
                        'payment_status' => 'paid',
                        'status' => 'completed',
                    ]);
                    if ($price > 0) {
                        $totalDeductions += $price;
                        $deductedDescriptions[] = '- تحليل: '.($labTest->labTest?->name ?? 'فحص مخبري').' ('.number_format($price, 0).' د.ع)';
                    } else {
                        $deductedDescriptions[] = '- تحليل: '.($labTest->labTest?->name ?? 'فحص مخبري').' (مشمول 0 د.ع)';
                    }
                }
            }

            // 2. فحوصات الأشعة المستقطعة
            $selectedRadIds = $request->input('pay_radiology_tests', []);
            $packageIncludedRad = $request->input('package_included.radiology', []);
            foreach ($surgery->radiologyTests as $radTest) {
                if (in_array($radTest->id, $selectedRadIds)) {
                    $isPkgIncluded = ! empty($packageIncludedRad[$radTest->id]);
                    $price = $isPkgIncluded ? 0 : (float) ($radTest->radiologyType?->base_price ?? 0);
                    $radTest->update([
                        'payment_status' => 'paid',
                        'status' => 'completed',
                    ]);
                    if ($price > 0) {
                        $totalDeductions += $price;
                        $deductedDescriptions[] = '- أشعة: '.($radTest->radiologyType?->name ?? 'فحص أشعة').' ('.number_format($price, 0).' د.ع)';
                    } else {
                        $deductedDescriptions[] = '- أشعة: '.($radTest->radiologyType?->name ?? 'فحص أشعة').' (مشمول 0 د.ع)';
                    }
                }
            }

            // 3. الخدمات الإضافية وفتح الطبلة
            $selectedExtraIds = $request->input('pay_extra_services', []);
            $packageIncludedExtra = $request->input('package_included.extra', []);
            $extraPrices = $request->input('extra_service_prices', []);
            foreach ($surgery->extraServices as $extraService) {
                if (in_array($extraService->id, $selectedExtraIds)) {
                    $isPkgIncluded = ! empty($packageIncludedExtra[$extraService->id]);
                    $customPrice = isset($extraPrices[$extraService->id]) ? max(0.0, (float) $extraPrices[$extraService->id]) : max(0.0, (float) ($extraService->total_amount ?? 0));
                    $price = $isPkgIncluded ? 0 : $customPrice;
                    $extraService->update([
                        'price' => $customPrice,
                        'total_amount' => $customPrice,
                        'payment_status' => 'paid',
                    ]);
                    if ($price > 0) {
                        $totalDeductions += $price;
                        $deductedDescriptions[] = '- خدمة إضافية: '.($extraService->name ?? 'خدمة').' ('.number_format($price, 0).' د.ع)';
                    } else {
                        $deductedDescriptions[] = '- خدمة إضافية: '.($extraService->name ?? 'خدمة').' (مشمولة 0 د.ع)';
                    }
                }
            }

            $totalExcessAmount = max(0, $totalPaidAmount - $totalDeductions);
            $excessSurgeryFee = $totalExcessAmount;
            $excessRoomFee = 0;

            // إلغاء أي مطالبات ضمان معلقة على هذه العملية
            $totalInsuranceClaim = (float) $surgery->payments()->where('amount', '>', 0)->sum('insurance_share');
            $surgery->payments()->where('claim_status', 'pending')->update(['claim_status' => 'cancelled']);
        } else {
            $totalSurgeryFee = ($surgery->surgery_fee ?? 0) + $surgery->additionalOperations->sum('fee');
            $surgeryFeePaidAmount = $surgery->surgery_fee_paid_amount ?? 0;
            $excessSurgeryFee = max(0, $surgeryFeePaidAmount - $totalSurgeryFee);

            $roomFee = $surgery->room_fee ?? 0;
            $roomFeePaidAmount = $surgery->room_fee_paid_amount ?? 0;
            $excessRoomFee = max(0, $roomFeePaidAmount - $roomFee);

            $totalExcessAmount = $excessSurgeryFee + $excessRoomFee;
            $totalInsuranceClaim = 0;
        }

        if ($totalExcessAmount <= 0) {
            return redirect()->back()->with('error', 'لا يوجد مبلغ زائد للاسترجاع.');
        }

        // إمكانية الاسترجاع الجزئي لمبلغ محدد
        if ($request->filled('refund_amount') && (float) $request->refund_amount > 0) {
            $customRefund = (float) $request->refund_amount;
            if ($customRefund <= $totalExcessAmount) {
                $totalExcessAmount = $customRefund;
            }
        }

        $request->validate([
            'payment_method' => 'required|in:cash,card',
            'notes' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $isInsurance = ($surgery->insurance_type && $surgery->insurance_type !== 'none');
            $refundedItems = $request->get('refunded_items', []);
            $retainedItems = $request->get('retained_items', []);

            $itemizedNote = '';
            if (! empty($refundedItems) || ! empty($retainedItems)) {
                $itemizedNote = "\n".'الخدمات المنفذة المستبقاة: '.(! empty($retainedItems) ? implode(', ', (array) $retainedItems) : 'لا يوجد')."\n".
                                'الخدمات المسترجعة: '.(! empty($refundedItems) ? implode(', ', (array) $refundedItems) : 'رسوم العملية');
            }

            // إنشاء وصف الاسترجاع
            if ($isCancelled) {
                $description = 'وصل استرجاع مالي وتسوية لعملية جراحية ملغاة: '.$surgery->surgery_type.' (ID: #'.$surgery->id.")\n".
                    'المبلغ المقبوض سابقاً من المريض: '.number_format($totalPaidAmount, 0)." د.ع\n";
                if (! empty($deductedDescriptions)) {
                    $description .= 'الخدمات المنفذة المستقطعة لصالح المستشفى ('.number_format($totalDeductions, 0)." د.ع):\n".
                        implode("\n", $deductedDescriptions)."\n";
                }
                if (! empty($itemizedNote)) {
                    $description .= $itemizedNote."\n";
                }
                $description .= 'صافي المبلغ المعاد للمريض: '.number_format($totalExcessAmount, 0).' د.ع';
            } else {
                $description = 'إرجاع مبلغ زائد مدفوع للعملية الجراحية: '.
                               $surgery->surgery_type.' (ID: #'.$surgery->id.")\n".
                               'المبلغ المعاد للمريض: '.number_format($totalExcessAmount, 0).' د.ع'.
                               ($isInsurance ? ' (تغطية الضمان: '.($surgery->insurance_type === 'moi' ? 'قوى الأمن الداخلي' : 'الضمان الصحي').' - تم إلغاء المطالبة)' : '').
                               ($excessRoomFee > 0 ? ' (يشمل استرجاع رسوم الغرفة: '.number_format($excessRoomFee, 0).' د.ع)' : '').
                               $itemizedNote;
            }

            // إنشاء سجل الدفع بقيمة سالبة
            $isCashMethod = ($request->payment_method === 'cash');
            $isCardMethod = ($request->payment_method === 'card');
            $payment = Payment::create([
                'patient_id' => $surgery->patient_id,
                'cashier_id' => $user->id,
                'surgery_id' => $surgery->id,
                'receipt_number' => Payment::generateReceiptNumber(),
                'amount' => -$totalExcessAmount,
                'cash_amount' => $isCashMethod ? -$totalExcessAmount : 0,
                'card_amount' => $isCardMethod ? -$totalExcessAmount : 0,
                'total_amount' => -$totalExcessAmount,
                'patient_share' => -$totalExcessAmount,
                'insurance_share' => -$totalInsuranceClaim,
                'insurance_type' => $surgery->insurance_type ?? 'none',
                'copay_percentage' => 0,
                'claim_status' => 'cancelled',
                'payment_method' => $request->payment_method,
                'payment_type' => 'surgery',
                'description' => $description,
                'notes' => $request->notes,
                'is_inclusive' => false,
                'paid_at' => Carbon::now(),
            ]);

            // توليد قيد الاسترجاع المالي النظامي في شجرة الحسابات ومزامنة صادر الخزينة
            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)->recordRefundVoucher($payment, $user->id);
            } catch (\Throwable $e) {
                \Log::warning('Financial routing error for surgery refund #'.$payment->id.': '.$e->getMessage());
            }

            if ($isCancelled) {
                // ضبط المبالغ المدفوعة وتعيين الحالة كمسترجعة ومسواة
                $surgery->update([
                    'surgery_fee_paid_amount' => $totalDeductions,
                    'room_fee_paid_amount' => 0,
                    'surgery_fee_paid' => 'refunded',
                    'payment_status' => 'refunded',
                ]);

                // إلغاء أي مستحقات غير مدفوعة للجراح مرتبطة بالعملية المسترجعة
                $paymentIds = $surgery->payments()->pluck('id')->filter()->toArray();
                $matchSurgeryNotes = function ($nq) use ($surgery) {
                    $nq->where('notes', 'like', "%#{$surgery->id} %")
                        ->orWhere('notes', 'like', "%#{$surgery->id})%")
                        ->orWhere('notes', 'like', "%#{$surgery->id}");
                };
                $pendingDues = DoctorDue::where('status', 'pending')
                    ->where(function ($q) use ($paymentIds, $matchSurgeryNotes) {
                        if (! empty($paymentIds)) {
                            $q->whereIn('payment_id', $paymentIds)
                                ->orWhere($matchSurgeryNotes);
                        } else {
                            $q->where($matchSurgeryNotes);
                        }
                    })
                    ->get();

                foreach ($pendingDues as $due) {
                    $due->update([
                        'status' => 'cancelled',
                        'notes' => trim(($due->notes ?? '').' [أُلغيت المستحقات لاسترجاع رسوم العملية للمريض]'),
                    ]);
                }
            } else {
                // تحديث مبالغ الدفع وحالتها في الجراحة
                $surgery->update([
                    'surgery_fee_paid_amount' => $totalSurgeryFee,
                    'surgery_fee_paid' => 'paid',
                    'room_fee_paid_amount' => $roomFee,
                ]);

                // التحقق من الدفع الكامل لكامل البنود (الغرفة، التحاليل، الأشعة)
                $stayDetails = $surgery->calculateStayDetails();
                $isStayIns = $isInsurance && ($stayDetails['is_insurance_calculated'] ?? false);
                $targetRoomFeeToPay = $isStayIns ? ($stayDetails['patient_stay_share'] ?? 0) : ($stayDetails['total_fee'] ?? ($surgery->room_fee ?? 0));
                $allRoomFeePaid = ($surgery->room_fee_paid_amount ?? 0) >= $targetRoomFeeToPay;
                $allLabTestsPaid = $surgery->labTests->where('payment_status', '!=', 'paid')->count() === 0;
                $allRadiologyTestsPaid = $surgery->radiologyTests->where('payment_status', '!=', 'paid')->count() === 0;
                $allPaid = $allRoomFeePaid && $allLabTestsPaid && $allRadiologyTestsPaid;

                $surgery->update([
                    'payment_status' => $allPaid ? 'paid' : 'partial',
                ]);
            }

            DB::commit();

            return redirect()->route('cashier.receipt', $payment->id)
                ->with('success', 'تم اعتماد التسوية وإصدار وصل استرجاع مالي للمريض بمبلغ '.number_format($totalExcessAmount, 0).' د.ع بنجاح. رقم الإيصال: '.$payment->receipt_number);

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();

            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'حدث خطأ أثناء معالجة المرتجع: '.$e->getMessage());
        }
    }

    /**
     * بناء استعلام الخدمات الفندقية المدفوعة لتجهيز وجبات المرضى
     */
    private function buildHospitalityMealsQuery()
    {
        return SurgeryExtraService::with(['surgery.patient.user', 'surgery.room', 'service', 'payment'])
            ->where('payment_status', 'paid')
            ->whereHas('surgery', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->where(function ($q) {
                $q->whereHas('service', fn ($sq) => $sq->where('category', 'accommodation'))
                    ->orWhere('name', 'like', '%فندق%')
                    ->orWhere('name', 'like', '%وجب%');
            })
            ->orderByDesc('updated_at');
    }

    /**
     * تقرير الطباعة الرسمي للخدمات الفندقية ووجبات الغرف
     */
    public function hospitalityMealsReport(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! ($user->can('view cashier surgeries') || $user->can('process surgery payments')))) {
            abort(403, 'غير مصرح لك بعرض كشف الخدمات الفندقية');
        }

        $hospitalityServices = $this->buildHospitalityMealsQuery()
            ->whereHas('surgery', fn ($q) => $q->whereNotNull('room_id')->whereNull('discharged_at'))
            ->get();

        return view('cashier.surgeries.hospitality-report', compact('hospitalityServices'));
    }

    /**
     * تقرير الطباعة الرسمي لوصولات التقارير المدفوعة
     */
    public function paidReportsReport(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! ($user->can('view cashier surgeries') || $user->can('process surgery payments')))) {
            abort(403, 'غير مصرح لك بعرض كشف وصولات التقارير');
        }

        $q = trim((string) $request->query('q', ''));
        $from = $request->query('from');
        $to = $request->query('to');

        $paidReportPayments = Payment::with(['patient.user', 'cashier'])
            ->where('payment_type', 'other')
            ->where('description', 'like', 'إصدار تقرير%')
            ->whereNotNull('paid_at')
            ->whereNull('voided_at')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('receipt_number', 'like', "%{$q}%")
                        ->orWhere('description', 'like', "%{$q}%")
                        ->orWhereHas('patient.user', fn ($uq) => $uq->where('name', 'like', "%{$q}%"));
                });
            })
            ->when(! empty($from), fn ($query) => $query->whereDate('paid_at', '>=', $from))
            ->when(! empty($to), fn ($query) => $query->whereDate('paid_at', '<=', $to))
            ->orderByDesc('paid_at')
            ->limit(200)
            ->get();

        return view('cashier.surgeries.reports-report', compact('paidReportPayments', 'q', 'from', 'to'));
    }

    /**
     * تقرير الطباعة الرسمي للوصولات الملغاة والمسترجعة في كاشير العمليات
     */
    public function voidedReceiptsReport(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || ! ($user->can('view cashier surgeries') || $user->can('process surgery payments')))) {
            abort(403, 'غير مصرح لك بعرض كشف الوصولات الملغاة والمسترجعة');
        }

        $requestedScope = $request->query('scope');
        $selectedDate = $request->query('date');
        $selectedMonth = $request->query('month');
        $selectedYear = $request->query('year');

        if ($requestedScope === 'all') {
            $selectionMode = 'all';
            $selectedDate = null;
            $selectedMonth = null;
            $selectedYear = null;
            $periodLabel = 'كافة الفترات';
        } elseif ($selectedDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectionMode = 'date';
            $periodLabel = 'تاريخ '.$selectedDate;
        } elseif ($selectedMonth && preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
            $selectionMode = 'month';
            $periodLabel = 'شهر '.$selectedMonth;
        } elseif ($selectedYear && ctype_digit((string) $selectedYear)) {
            $selectionMode = 'year';
            $periodLabel = 'سنة '.$selectedYear;
        } else {
            $selectionMode = 'date';
            $selectedDate = now()->toDateString();
            $periodLabel = 'تاريخ '.$selectedDate;
        }

        $voidedQuery = \App\Models\PaymentVoidLog::with(['patient.user', 'cashier', 'voidedBy', 'payment.surgery'])
            ->whereHas('payment', fn ($q) => $q->where('payment_type', 'surgery'))
            ->orderByDesc('created_at');

        if ($selectionMode === 'date' && $selectedDate) {
            $voidedQuery->whereDate('created_at', $selectedDate);
        } elseif ($selectionMode === 'month' && preg_match('/^(\d{4})-(\d{2})$/', (string) $selectedMonth, $m)) {
            $voidedQuery->whereYear('created_at', (int) $m[1])
                ->whereMonth('created_at', (int) $m[2]);
        } elseif ($selectionMode === 'year' && $selectedYear) {
            $voidedQuery->whereYear('created_at', (int) $selectedYear);
        }

        $voidedLogs = $voidedQuery->get();
        $totalAmount = (float) $voidedLogs->sum('amount');
        $hospital = app(\App\Services\Statistics\StatisticsContextService::class)->getHospitalInfo();

        return view('cashier.surgeries.voided-report', compact(
            'voidedLogs',
            'totalAmount',
            'hospital',
            'periodLabel',
            'selectionMode',
            'selectedDate',
            'selectedMonth',
            'selectedYear'
        ));
    }

    /**
     * Validate and record a manual price override for a surgery payment item.
     *
     * @return array{amount: float, overridden: bool, reason: string, discount: float}
     */
    private function resolveItemPriceOverride(
        float $defaultAmount,
        mixed $submittedAmount,
        ?string $reason,
        string $errorField,
        string $itemType,
        int|string $itemId,
        string $itemName,
        int $userId,
        array &$includedPackageItems,
        array &$overrideNoteLines
    ): array {
        $reason = trim((string) $reason);
        if ($submittedAmount === null || $submittedAmount === '') {
            return ['amount' => $defaultAmount, 'overridden' => false, 'reason' => $reason, 'discount' => 0.0];
        }

        $custom = max(0.0, (float) $submittedAmount);
        if (abs($custom - $defaultAmount) <= 0.01) {
            return ['amount' => $defaultAmount, 'overridden' => false, 'reason' => $reason, 'discount' => 0.0];
        }

        if ($reason === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $errorField => 'يجب إدخال سبب وملاحظة عند تعديل مبلغ: '.$itemName,
            ]);
        }

        $includedPackageItems[] = [
            'type' => 'item_price_override',
            'item_type' => $itemType,
            'item_id' => $itemId,
            'item_name' => $itemName,
            'original_amount' => $defaultAmount,
            'overridden_amount' => $custom,
            'reason' => $reason,
            'overridden_by' => $userId,
            'overridden_at' => now()->toDateTimeString(),
        ];
        $overrideNoteLines[] = 'تعديل '.$itemName.': '.number_format($custom, 0).' د.ع (بدلاً من '.number_format($defaultAmount, 0).' د.ع) | السبب: '.$reason;

        return [
            'amount' => $custom,
            'overridden' => true,
            'reason' => $reason,
            'discount' => max(0.0, $defaultAmount - $custom),
        ];
    }
}
