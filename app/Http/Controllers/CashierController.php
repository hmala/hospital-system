<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\CcuPayment;
use App\Models\ConsultationRevenue;
use App\Models\Emergency;
use App\Models\HospitalExtraService;
use App\Models\IcuAdmission;
use App\Models\IncubatorReservation;
use App\Models\LabTest;
use App\Models\NicuExtraService;
use App\Models\NicuPayment;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\RadiologyType;
use App\Models\Request as MedicalRequest;
use App\Models\Surgery;
use App\Models\Visit;
use App\Models\VisitExtraService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class CashierController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * عرض قائمة المواعيد المعلقة التي تحتاج للدفع
     */
    public function index()
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $canFullMedical = $isAdmin || ($user && $user->can('process medical requests payments'));
        $canUltrasoundOnly = ! $canFullMedical && ($user && $user->can('process ultrasound payments'));
        $canPharmacy = $isAdmin || ($user && ($user->can('process pharmacy payments') || $user->can('view cashier pharmacy')));

        if (! $isAdmin && (! $user || (! $user->can('view cashier') && ! $user->can('process consultation payments') && ! $canFullMedical && ! $canUltrasoundOnly && ! $user->can('process emergency payments') && ! $canPharmacy))) {
            abort(403, 'غير مصرح لك بالوصول إلى لوحة الكاشير');
        }

        $today = Carbon::today();
        $scope = request('scope');
        $selectedDate = request('date');
        $selectedMonth = request('month');
        $selectedYear = request('year');
        $dateFilter = request('date_filter'); // legacy: 'today', 'previous', 'all', 'custom'
        $customDate = request('custom_date');
        $search = trim(request('search', ''));

        if ($scope === 'all' || $dateFilter === 'all') {
            $selectionMode = 'all';
            $dateFilter = 'all';
            $selectedDate = null;
            $selectedMonth = null;
            $selectedYear = null;
        } elseif ($selectedDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectionMode = 'date';
            $dateFilter = 'custom';
            $customDate = $selectedDate;
            $selectedMonth = null;
            $selectedYear = null;
        } elseif ($selectedMonth && preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
            $selectionMode = 'month';
            $dateFilter = 'tree_month';
            $selectedDate = null;
            $selectedYear = null;
        } elseif ($selectedYear && ctype_digit((string) $selectedYear)) {
            $selectionMode = 'year';
            $dateFilter = 'tree_year';
            $selectedDate = null;
            $selectedMonth = null;
        } elseif ($dateFilter === 'custom' && $customDate) {
            $selectionMode = 'date';
            $selectedDate = $customDate;
        } elseif ($dateFilter === 'previous') {
            $selectionMode = 'previous';
            $selectedDate = null;
        } else {
            $selectionMode = 'date';
            $selectedDate = $today->toDateString();
            $dateFilter = 'today';
        }

        $applyGeneralDateFilter = function ($query, string $column) use ($dateFilter, $today, $customDate, $selectedMonth, $selectedYear): void {
            if ($dateFilter === 'today') {
                $query->whereDate($column, $today);
            } elseif ($dateFilter === 'previous') {
                $query->whereDate($column, '<', $today);
            } elseif ($dateFilter === 'custom' && $customDate) {
                $query->whereDate($column, $customDate);
            } elseif ($dateFilter === 'tree_month' && preg_match('/^(\d{4})-(\d{2})$/', (string) $selectedMonth, $m)) {
                $query->whereYear($column, (int) $m[1])->whereMonth($column, (int) $m[2]);
            } elseif ($dateFilter === 'tree_year' && $selectedYear) {
                $query->whereYear($column, (int) $selectedYear);
            }
        };

        // إجمالي المعلقات السابقة (قبل اليوم)
        $previousPendingAptsCount = Appointment::where('payment_status', 'pending')
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->whereDate('appointment_date', '<', $today)
            ->whereNull('emergency_id')
            ->whereHas('patient')
            ->count();

        $previousPendingReqsQuery = MedicalRequest::where('payment_status', 'pending')
            ->whereNotIn('status', ['cancelled', 'postponed'])
            ->whereDate('created_at', '<', $today)
            ->whereHas('visit.patient')
            ->whereDoesntHave('visit.surgery');

        if ($canUltrasoundOnly) {
            $previousPendingReqsQuery->where(function ($q) {
                $q->where(function ($sq) {
                    $sq->where('subtype', 'ultrasound')
                        ->orWhere('description', 'LIKE', '%سونار%');
                })->where(function ($subQ) {
                    $subQ->where('details', 'LIKE', '%created_at_inquiry%')
                        ->orWhere('insurance_type', 'none')
                        ->orWhereNull('insurance_type')
                        ->orWhere('insurance_type', '');
                });
            });
        }

        $previousPendingReqsCount = $previousPendingReqsQuery->count();

        $previousPendingPharmacyCount = $canPharmacy
            ? \App\Models\PharmacySale::where('payment_status', 'pending_cashier')
                ->where('is_held', false)
                ->whereDate('created_at', '<', $today)
                ->count()
            : 0;

        $previousPendingCount = $previousPendingAptsCount + $previousPendingReqsCount + $previousPendingPharmacyCount;

        // جلب المواعيد المعلقة (غير المدفوعة)
        $pendingAppointmentsQuery = Appointment::with(['patient.user', 'doctor.user', 'department'])
            ->where('payment_status', 'pending')
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->whereNull('emergency_id')
            ->whereDoesntHave('visit.requests', function ($q) {
                $q->whereIn('type', ['radiology', 'lab', 'blood_bank']);
            })
            ->whereHas('patient');

        $applyGeneralDateFilter($pendingAppointmentsQuery, 'appointment_date');

        if ($search) {
            $pendingAppointmentsQuery->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhereHas('patient.user', function ($qu) use ($search) {
                        $qu->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('patient', function ($qp) use ($search) {
                        $qp->where('national_id', 'like', "%{$search}%");
                    });
            });
        }

        $pendingAppointments = $pendingAppointmentsQuery
            ->orderBy('appointment_date', 'asc')
            ->paginate(15, ['*'], 'appointments_page')
            ->appends(request()->query());

        // جلب الطلبات المعلقة (تحاليل، أشعة، صيدلية) - استبعاد الطلبات المرتبطة بالعمليات والمؤجلة
        $pendingRequestsQuery = MedicalRequest::with(['visit.patient.user', 'visit.doctor.user'])
            ->where('payment_status', 'pending')
            ->whereNotIn('status', ['cancelled', 'postponed'])
            ->whereHas('visit', function ($q) {
                $q->where('status', '!=', 'cancelled')
                    ->where(function ($query) {
                        $query->where('visit_type', '!=', 'surgery')
                            ->orWhereNull('visit_type');
                    });
            })
            ->whereHas('visit.patient')
            ->whereDoesntHave('visit.surgery');

        if ($canUltrasoundOnly) {
            // تصفية حصرية لطلبات السونار الخارجي (سواء المحجوزة من الاستعلامات أو الصادرة من العيادات الاستشارية لمرضى خارج الضمان)
            $pendingRequestsQuery->where(function ($q) {
                $q->where(function ($sq) {
                    $sq->where('subtype', 'ultrasound')
                        ->orWhere('description', 'LIKE', '%سونار%');
                })->where(function ($subQ) {
                    $subQ->where('details', 'LIKE', '%created_at_inquiry%')
                        ->orWhere('insurance_type', 'none')
                        ->orWhereNull('insurance_type')
                        ->orWhere('insurance_type', '');
                });
            });
        }

        $applyGeneralDateFilter($pendingRequestsQuery, 'created_at');

        if ($search) {
            $pendingRequestsQuery->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('visit.patient.user', function ($qu) use ($search) {
                        $qu->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('visit.patient', function ($qp) use ($search) {
                        $qp->where('national_id', 'like', "%{$search}%");
                    });
            });
        }

        $pendingRequests = $pendingRequestsQuery
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'requests_page')
            ->appends(request()->query());

        // جلب الطلبات المؤجلة بطلب المريض (Postponed Requests)
        $postponedRequestsQuery = MedicalRequest::with(['visit.patient.user', 'visit.doctor.user'])
            ->where('payment_status', 'pending')
            ->where('status', 'postponed')
            ->whereHas('visit', function ($q) {
                $q->where('status', '!=', 'cancelled')
                    ->where(function ($query) {
                        $query->where('visit_type', '!=', 'surgery')
                            ->orWhereNull('visit_type');
                    });
            })
            ->whereHas('visit.patient')
            ->whereDoesntHave('visit.surgery');

        if ($canUltrasoundOnly) {
            $postponedRequestsQuery->where(function ($q) {
                $q->where(function ($sq) {
                    $sq->where('subtype', 'ultrasound')
                        ->orWhere('description', 'LIKE', '%سونار%');
                })->where(function ($subQ) {
                    $subQ->where('details', 'LIKE', '%created_at_inquiry%')
                        ->orWhere('insurance_type', 'none')
                        ->orWhereNull('insurance_type')
                        ->orWhere('insurance_type', '');
                });
            });
        }

        $applyGeneralDateFilter($postponedRequestsQuery, 'created_at');

        if ($search) {
            $postponedRequestsQuery->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('visit.patient.user', function ($qu) use ($search) {
                        $qu->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('visit.patient', function ($qp) use ($search) {
                        $qp->where('national_id', 'like', "%{$search}%");
                    });
            });
        }

        $postponedMedicalRequests = $postponedRequestsQuery
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'postponed_page')
            ->appends(request()->query());

        $postponedRequestsCount = $postponedMedicalRequests->total();

        // جلب خدمات الطوارئ المعلقة الدفع
        $pendingEmergencyQuery = Payment::with(['emergency.patient.user', 'emergency.emergencyPatient', 'emergency.services', 'appointment.doctor.user'])
            ->where('payment_type', 'emergency')
            ->whereNull('appointment_id')
            ->whereNull('paid_at')
            ->whereHas('emergency');

        $applyGeneralDateFilter($pendingEmergencyQuery, 'created_at');

        if ($search) {
            $pendingEmergencyQuery->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhere('emergency_id', $search)
                    ->orWhereHas('emergency.patient.user', function ($qu) use ($search) {
                        $qu->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('emergency.emergencyPatient', function ($qe) use ($search) {
                        $qe->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        $pendingEmergencyPayments = $pendingEmergencyQuery
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'emergency_page')
            ->appends(request()->query());

        // جلب طلبات التقارير والخدمات الإدارية المعلقة (payment_type = other)
        $pendingOtherPayments = Payment::with(['patient.user'])
            ->where('payment_type', 'other')
            ->where('payment_method', 'pending')
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('id', $search)
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('patient.user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('created_at', 'desc')
            ->get();

        // إحصائيات اليوم المحسنة
        $todayPayments = Payment::whereDate('paid_at', $today)
            ->with(['appointment.doctor', 'appointment.patient.user', 'request.visit.patient.user', 'request.visit.doctor.user', 'patient.user'])
            ->get();

        // حساب عدد المعلقات بشكل صحيح
        $pendingAppointmentsCount = is_object($pendingAppointments) ? $pendingAppointments->total() : 0;
        $pendingRequestsCount = is_object($pendingRequests) ? $pendingRequests->total() : 0;
        $pendingEmergencyCount = is_object($pendingEmergencyPayments) ? $pendingEmergencyPayments->total() : 0;

        $todayNicuPayments = NicuPayment::whereDate('paid_at', $today)->where('financial_status', 'paid')->get();
        $todayNicuTotal = (float) $todayNicuPayments->where('payment_type', '!=', NicuPayment::TYPE_REFUND)->sum('amount')
                        - (float) $todayNicuPayments->where('payment_type', NicuPayment::TYPE_REFUND)->sum('amount');

        $todayCcuPayments = CcuPayment::whereDate('paid_at', $today)->where('financial_status', 'paid')->get();
        $todayCcuTotal = (float) $todayCcuPayments->where('payment_type', '!=', CcuPayment::TYPE_REFUND)->sum('amount')
                       - (float) $todayCcuPayments->where('payment_type', CcuPayment::TYPE_REFUND)->sum('amount');

        $todayStats = [
            'total_collected' => $todayPayments->sum('amount') + $todayNicuTotal + $todayCcuTotal,
            'total_payments' => $todayPayments->count() + $todayNicuPayments->count() + $todayCcuPayments->count(),
            'today_nicu_total' => $todayNicuTotal,
            'today_nicu_count' => $todayNicuPayments->count(),
            'today_ccu_total' => $todayCcuTotal,
            'today_ccu_count' => $todayCcuPayments->count(),
            'pending_appointments_count' => $pendingAppointmentsCount,
            'pending_requests_count' => $pendingRequestsCount,
            'pending_emergency_count' => $pendingEmergencyCount,
            'postponed_requests_count' => $postponedRequestsCount,
            'previous_pending_count' => $previousPendingCount,
            'doctor_fees' => 0,
            'hospital_profit' => 0,
        ];

        // حساب أجور الأطباء وربح المستشفى
        foreach ($todayPayments as $payment) {
            $appointment = $payment->appointment;
            if ($appointment && $appointment->doctor) {
                $doctorFee = $appointment->doctor->fee_by_specialization ?? 0;
                $todayStats['doctor_fees'] += $doctorFee;
                $todayStats['hospital_profit'] += $payment->amount - $doctorFee;
            }
        }

        // إحصائيات شهرية للمخططات
        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd = Carbon::now()->endOfMonth();
        $monthlyPayments = Payment::whereBetween('paid_at', [$monthStart, $monthEnd])->get();
        $monthlyNicuPayments = NicuPayment::whereBetween('paid_at', [$monthStart, $monthEnd])->where('financial_status', 'paid')->get();
        $monthlyNicuTotal = (float) $monthlyNicuPayments->where('payment_type', '!=', NicuPayment::TYPE_REFUND)->sum('amount')
                          - (float) $monthlyNicuPayments->where('payment_type', NicuPayment::TYPE_REFUND)->sum('amount');
        $monthlyCcuPayments = CcuPayment::whereBetween('paid_at', [$monthStart, $monthEnd])->where('financial_status', 'paid')->get();
        $monthlyCcuTotal = (float) $monthlyCcuPayments->where('payment_type', '!=', CcuPayment::TYPE_REFUND)->sum('amount')
                         - (float) $monthlyCcuPayments->where('payment_type', CcuPayment::TYPE_REFUND)->sum('amount');

        $monthlyStats = [
            'total_revenue' => $monthlyPayments->sum('amount') + $monthlyNicuTotal + $monthlyCcuTotal,
            'total_payments' => $monthlyPayments->count() + $monthlyNicuPayments->count() + $monthlyCcuPayments->count(),
            'avg_daily' => ($monthlyPayments->count() + $monthlyNicuPayments->count() + $monthlyCcuPayments->count()) > 0
                ? ($monthlyPayments->sum('amount') + $monthlyNicuTotal + $monthlyCcuTotal) / Carbon::now()->daysInMonth
                : 0,
        ];

        // جلب طلبات الفحوصات الطبية الملغاة بعد السداد والمستحقة للاسترجاع (Refunds)
        $pendingRefundQuery = MedicalRequest::with(['visit.patient.user', 'visit.doctor.user', 'payments'])
            ->where('status', 'cancelled')
            ->whereHas('payments', function ($q) {
                $q->where('amount', '>', 0);
            })
            ->whereDoesntHave('payments', function ($q) {
                $q->where('amount', '<', 0);
            });

        if ($dateFilter === 'previous') {
            $pendingRefundQuery->whereDate('updated_at', '<', $today);
        }

        $pendingRefundRequests = $pendingRefundQuery
            ->orderBy('updated_at', 'desc')
            ->get();

        // جلب طلبات التحاليل المفردة الملغاة بعد الدفع (استرجاع جزئي من طلب نشط)
        $pendingPartialLabRefunds = collect();
        $partialLabCandidates = MedicalRequest::with(['visit.patient.user', 'visit.doctor.user', 'payments'])
            ->where('type', 'lab')
            ->where('payment_status', 'paid')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('details')
            ->orderBy('updated_at', 'desc')
            ->get();
        foreach ($partialLabCandidates as $cand) {
            $d = is_string($cand->details) ? (json_decode($cand->details, true) ?: []) : ($cand->details ?? []);
            foreach (($d['cancelled_tests'] ?? []) as $item) {
                if (($item['refund_status'] ?? null) === 'pending_refund' && (((float) ($item['patient_refund'] ?? 0)) > 0 || ((float) ($item['insurance_refund'] ?? 0)) > 0)) {
                    $pendingPartialLabRefunds->push([
                        'request' => $cand,
                        'item' => $item,
                    ]);
                }
            }
        }

        // جلب حالات الطوارئ الملغاة بعد السداد والمستحقة للاسترجاع (Emergency Refunds)
        $pendingEmergencyRefundQuery = \App\Models\Emergency::with(['patient.user', 'emergencyPatient', 'doctor.user', 'payments'])
            ->where('status', 'cancelled')
            ->whereHas('payments', function ($q) {
                $q->where('amount', '>', 0);
            })
            ->whereDoesntHave('payments', function ($q) {
                $q->where('amount', '<', 0);
            });

        if ($dateFilter === 'previous') {
            $pendingEmergencyRefundQuery->whereDate('updated_at', '<', $today);
        }

        $pendingEmergencyRefunds = $pendingEmergencyRefundQuery
            ->orderBy('updated_at', 'desc')
            ->get();

        // جلب فحوصات الأشعة في الطوارئ الملغاة بعد السداد والمستحقة للاسترجاع
        $pendingEmergencyRadRefunds = \App\Models\EmergencyRadiologyRequest::with([
            'emergency.patient.user',
            'emergency.emergencyPatient',
            'emergency.doctor.user',
            'radiologyTypes',
            'payment',
        ])
            ->where('status', 'cancelled')
            ->whereNotNull('payment_id')
            ->where('payment_status', '!=', 'refunded')
            ->orderBy('updated_at', 'desc')
            ->get();

        // جلب تحاليل المختبر في الطوارئ الملغاة بعد السداد والمستحقة للاسترجاع
        $pendingEmergencyLabRefunds = \App\Models\EmergencyLabRequest::with([
            'emergency.patient.user',
            'emergency.emergencyPatient',
            'emergency.doctor.user',
            'labTests',
            'payment',
        ])
            ->where('status', 'cancelled')
            ->whereNotNull('payment_id')
            ->where('payment_status', '!=', 'refunded')
            ->orderBy('updated_at', 'desc')
            ->get();

        $pendingRefundCount = $pendingRefundRequests->count() + $pendingEmergencyRefunds->count() + $pendingEmergencyRadRefunds->count() + $pendingEmergencyLabRefunds->count();

        // جلب قيود وحسابات الخدج والحاضنات النشطة الموحدة (NICU Inpatient Live Dynamic Folios)
        $billingService = app(\App\Services\NicuBillingService::class);
        $nicuReservationsQuery = \App\Models\IncubatorReservation::with([
            'patient.user',
            'incubator',
            'nicuService',
            'doctor.user',
            'payments',
        ])
            ->where(function ($q) {
                $q->whereIn('status', ['admitted', 'pending'])
                    ->orWhere('status', 'discharged');
            });

        if ($search) {
            $nicuReservationsQuery->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhere('baby_name', 'like', "%{$search}%")
                    ->orWhereHas('patient.user', fn ($qu) => $qu->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                    ->orWhereHas('patient', fn ($qp) => $qp->where('national_id', 'like', "%{$search}%"));
            });
        }

        $activeNicuReservations = $nicuReservationsQuery->orderBy('admission_date', 'desc')->get();

        $nicuAccounts = $activeNicuReservations->map(function ($res) use ($billingService) {
            $stayDetails = $billingService->calculateStayDetails($res);

            return [
                'reservation' => $res,
                'stay_details' => $stayDetails,
                'gross_total' => (float) $stayDetails['patient_grand_total'],
                'total_paid' => (float) $stayDetails['total_paid'],
                'net_balance' => (float) $stayDetails['net_balance'],
                'excess_deposit' => (float) $stayDetails['excess_deposit'],
            ];
        })->filter(function ($item) {
            // الحالات المنومة أو المعلقة تظهر دائماً، أما الحالات التي خرجت فتظهر إذا كان بذمتها رصيد متبقي أو لها فائض أمانات مستحق للإرجاع
            if (in_array($item['reservation']->status, ['admitted', 'pending'])) {
                return true;
            }

            return $item['net_balance'] > 0 || $item['excess_deposit'] > 0;
        })->values();

        $nicuRefundAccounts = $nicuAccounts->filter(fn ($item) => $item['excess_deposit'] > 0)->values();
        $pendingNicuRefundCount = $nicuRefundAccounts->count();

        $pendingNicuCount = $nicuAccounts->count();
        $todayStats['pending_nicu_count'] = $pendingNicuCount;

        // جلب إضبارات وحسابات العناية المركزة للكبار (CCU / ICU Inpatient Folios)
        $ccuBillingService = app(\App\Services\CcuBillingService::class);
        $icuAdmissionsQuery = IcuAdmission::with([
            'patient.user',
            'bed',
            'ccuService',
            'doctor.user',
            'ccuServiceLogs.ccuService',
            'medicalOrders.labTest',
            'medicalOrders.radiologyType',
            'ccuConsultations',
            'ccuPayments',
        ])->whereIn('status', ['active', 'discharged']);

        if ($search) {
            $icuAdmissionsQuery->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhereHas('patient.user', fn ($qu) => $qu->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                    ->orWhereHas('patient', fn ($qp) => $qp->where('national_id', 'like', "%{$search}%"));
            });
        }

        $ccuAccounts = $icuAdmissionsQuery->orderByDesc('admission_date')->get()->map(function ($adm) use ($ccuBillingService) {
            $stayDetails = $ccuBillingService->calculateStayDetails($adm);

            return [
                'admission' => $adm,
                'stay_details' => $stayDetails,
                'gross_total' => (float) $stayDetails['patient_grand_total'],
                'total_paid' => (float) $stayDetails['total_paid'],
                'net_balance' => (float) $stayDetails['net_balance'],
                'excess_deposit' => (float) $stayDetails['excess_deposit'],
            ];
        })->filter(function ($item) {
            if ($item['admission']->status === 'active') {
                return true;
            }

            return $item['net_balance'] > 0 || $item['excess_deposit'] > 0;
        })->values();

        $ccuRefundAccounts = $ccuAccounts->filter(fn ($item) => $item['excess_deposit'] > 0)->values();
        $pendingCcuRefundCount = $ccuRefundAccounts->count();
        $pendingCcuCount = $ccuAccounts->count();
        $todayStats['pending_ccu_count'] = $pendingCcuCount;

        $pendingRefundCount = $pendingRefundRequests->count() + $pendingPartialLabRefunds->count() + $pendingEmergencyRefunds->count() + $pendingNicuRefundCount + $pendingCcuRefundCount;

        // جلب فواتير الصيدلية المعلقة الدفع
        $pendingPharmacySalesQuery = \App\Models\PharmacySale::with([
            'patient.user',
            'items.medicine',
            'items.service',
            'user',
            'prescription.doctor.user',
        ])
            ->where('payment_status', 'pending_cashier')
            ->where('is_held', false);

        $applyGeneralDateFilter($pendingPharmacySalesQuery, 'created_at');

        if ($search) {
            $pendingPharmacySalesQuery->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhere('invoice_number', 'like', "%{$search}%")
                    ->orWhere('patient_name', 'like', "%{$search}%")
                    ->orWhere('patient_phone', 'like', "%{$search}%")
                    ->orWhereHas('patient.user', function ($qu) use ($search) {
                        $qu->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('patient', function ($qp) use ($search) {
                        $qp->where('national_id', 'like', "%{$search}%");
                    });
            });
        }

        $pendingPharmacySales = $canPharmacy
            ? $pendingPharmacySalesQuery->orderBy('created_at', 'desc')->paginate(15, ['*'], 'pharmacy_page')->appends(request()->query())
            : collect();
        $pendingPharmacyCount = $canPharmacy && is_object($pendingPharmacySales) && method_exists($pendingPharmacySales, 'total')
            ? $pendingPharmacySales->total()
            : 0;

        $todayStats['pending_pharmacy_count'] = $pendingPharmacyCount;

        // كاشير العمليات المتقدم يدار في شاشة تخصصية منفصلة (cashier.surgeries.index)
        $canSurgeries = $isAdmin || ($user && ($user->can('view cashier surgeries') || $user->can('process surgery payments')));
        $pendingSurgeriesList = collect();
        $pendingSurgeriesCount = 0;
        if ($canSurgeries) {
            $this->reconcileVoidedSurgeryPayments();
            $pendingSurgeriesCount = Surgery::where(function ($q) {
                $q->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
                    ->where(function ($subQ) {
                        $subQ->whereIn('payment_status', ['pending', 'partial', 'partially_paid'])
                            ->orWhere('billing_status', 'pending_review')
                            ->orWhereHas('labTests', fn ($lq) => $lq->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled'))
                            ->orWhereHas('radiologyTests', fn ($rq) => $rq->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled'))
                            ->orWhereHas('extraServices', fn ($eq) => $eq->where('payment_status', '!=', 'paid'))
                            ->orWhereHas('consultations', fn ($cq) => $cq->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled'));
                    });
            })->count();
        }
        $todayStats['pending_surgeries_count'] = $pendingSurgeriesCount;

        // استخدام اسم مختلف لتجنب التعارض
        $pendingMedicalRequests = $pendingRequests;

        // بناء شجرة التواريخ الموحدة (سنة > شهر > يوم) لجميع معلقات الكاشير العام
        $generalDayTotals = [];
        $addDayCounts = function ($rows) use (&$generalDayTotals): void {
            foreach ($rows as $row) {
                $d = (string) ($row->day_date ?? '');
                if (strlen($d) >= 10) {
                    $generalDayTotals[$d] = ($generalDayTotals[$d] ?? 0) + (int) $row->total;
                }
            }
        };

        $addDayCounts(Appointment::where('payment_status', 'pending')
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->whereNull('emergency_id')
            ->whereHas('patient')
            ->whereNotNull('appointment_date')
            ->selectRaw('DATE(appointment_date) as day_date, COUNT(*) as total')
            ->groupBy('day_date')
            ->get());

        $addDayCounts(MedicalRequest::where('payment_status', 'pending')
            ->whereNotIn('status', ['cancelled', 'postponed'])
            ->whereHas('visit.patient')
            ->whereDoesntHave('visit.surgery')
            ->whereNotNull('created_at')
            ->selectRaw('DATE(created_at) as day_date, COUNT(*) as total')
            ->groupBy('day_date')
            ->get());

        $addDayCounts(Payment::where('payment_type', 'emergency')
            ->whereNull('appointment_id')
            ->whereNull('paid_at')
            ->whereHas('emergency')
            ->whereNotNull('created_at')
            ->selectRaw('DATE(created_at) as day_date, COUNT(*) as total')
            ->groupBy('day_date')
            ->get());

        if ($canPharmacy) {
            $addDayCounts(\App\Models\PharmacySale::where('payment_status', 'pending_cashier')
                ->where('is_held', false)
                ->whereNotNull('created_at')
                ->selectRaw('DATE(created_at) as day_date, COUNT(*) as total')
                ->groupBy('day_date')
                ->get());
        }

        krsort($generalDayTotals);
        $generalDateCounts = collect($generalDayTotals)->map(fn ($total, $dayDate) => (object) ['day_date' => $dayDate, 'total' => $total])->values();
        $dateTree = $this->buildCashierDateTree($generalDateCounts);
        $totalAllGeneralPending = (int) array_sum($generalDayTotals);

        $reportExtraServices = HospitalExtraService::active()
            ->whereIn('department', ['general', 'all'])
            ->where(function ($q) {
                $q->where('category', 'administrative')
                    ->orWhere('name', 'like', '%تقرير%');
            })
            ->orderByRaw("CASE WHEN name LIKE '%تقرير%' THEN 0 ELSE 1 END, id ASC")
            ->get();

        $paidOtherReportPayments = Payment::with(['patient.user', 'cashier'])
            ->where('payment_type', 'other')
            ->where('description', 'like', 'إصدار تقرير%')
            ->whereNotNull('paid_at')
            ->whereNull('voided_at')
            ->orderByDesc('paid_at')
            ->limit(40)
            ->get();

        return view('cashier.index', compact(
            'pendingAppointments',
            'pendingMedicalRequests',
            'postponedMedicalRequests',
            'postponedRequestsCount',
            'pendingEmergencyPayments',
            'pendingPharmacySales',
            'pendingPharmacyCount',
            'canPharmacy',
            'pendingRefundRequests',
            'pendingPartialLabRefunds',
            'pendingEmergencyRefunds',
            'pendingEmergencyRadRefunds',
            'pendingEmergencyLabRefunds',
            'pendingRefundCount',
            'nicuAccounts',
            'nicuRefundAccounts',
            'pendingNicuRefundCount',
            'pendingNicuCount',
            'ccuAccounts',
            'ccuRefundAccounts',
            'pendingCcuRefundCount',
            'pendingCcuCount',
            'pendingSurgeriesList',
            'pendingSurgeriesCount',
            'pendingOtherPayments',
            'reportExtraServices',
            'paidOtherReportPayments',
            'canSurgeries',
            'todayStats',
            'todayPayments',
            'monthlyStats',
            'dateFilter',
            'customDate',
            'search',
            'previousPendingCount',
            'dateTree',
            'selectionMode',
            'selectedDate',
            'selectedMonth',
            'selectedYear',
            'totalAllGeneralPending'
        ));
    }

    /**
     * عرض صفحة تحصيل طلبات التقارير والخدمات الإدارية المعلقة
     */
    public function showOtherPaymentForm(Payment $payment)
    {
        $payment->load(['patient.user']);
        if ($payment->paid_at) {
            return redirect()->route('cashier.receipt.print', $payment->id);
        }

        return view('cashier.other-payment-form', compact('payment'));
    }

    /**
     * تحصيل وإصدار وصل لطلب تقرير / خدمة إدارية معلقة
     */
    public function processOtherPayment(Request $request, Payment $payment)
    {
        if ($payment->paid_at) {
            return redirect()->route('cashier.receipt.print', $payment->id);
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:cash,card,split',
            'cash_amount' => 'nullable|numeric|min:0',
            'card_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $amount = (float) ($payment->total_amount > 0 ? $payment->total_amount : $payment->amount);
        $method = $validated['payment_method'];
        $cashAmt = $method === 'cash' ? $amount : ($method === 'split' ? (float) ($validated['cash_amount'] ?? 0) : 0);
        $cardAmt = $method === 'card' ? $amount : ($method === 'split' ? (float) ($validated['card_amount'] ?? 0) : 0);

        DB::transaction(function () use ($payment, $method, $cashAmt, $cardAmt, $amount, $validated) {
            $payment->update([
                'receipt_number' => $payment->receipt_number ?: Payment::generateReceiptNumber(),
                'payment_method' => $method,
                'amount' => $amount,
                'total_amount' => $amount,
                'cash_amount' => $cashAmt,
                'card_amount' => $cardAmt,
                'cashier_id' => Auth::id(),
                'paid_at' => now(),
                'notes' => $validated['notes'] ?? $payment->notes,
            ]);

            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)->recordPaymentReceipt($payment->fresh(), Auth::id());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Other payment accounting routing skipped: '.$e->getMessage());
            }
        });

        return redirect()->route('cashier.receipt.print', $payment->id)
            ->with('success', 'تم تحصيل الرسوم وإصدار الوصل بنجاح.');
    }

    /**
     * إلغاء طلب تقرير / خدمة إدارية معلقة قبل الدفع
     */
    public function cancelOtherPayment(Payment $payment)
    {
        if ($payment->payment_type !== 'other' || $payment->paid_at !== null || $payment->voided_at !== null) {
            return back()->with('error', 'لا يمكن إلغاء هذا الطلب لأنه مدفوع أو ملغى مسبقاً.');
        }

        $payment->update([
            'voided_at' => now(),
            'voided_by' => Auth::id(),
            'void_type' => 'cancelled',
            'void_reason' => 'إلغاء من الكاشير بناءً على رغبة المريض',
        ]);

        return back()->with('success', 'تم إلغاء طلب الوصل المعلق بنجاح.');
    }

    /**
     * التحقق من وجود حالة دخول/عملية للمريض ومدى تسديدها المالي لإصدار وصل التقرير
     */
    private function resolveReportEligibility(Patient $patient): array
    {
        $surgeries = $patient->surgeries()->where('status', '!=', 'cancelled')->get();
        $beds = $patient->bedReservations()->with('surgery')->where('status', '!=', 'cancelled')->get();
        $nicus = $patient->incubatorReservations()->where('status', '!=', 'cancelled')->get();

        $hasEpisode = $surgeries->isNotEmpty() || $beds->isNotEmpty() || $nicus->isNotEmpty();
        if (! $hasEpisode) {
            return ['has_episode' => false, 'is_settled' => false];
        }

        $hasSettledSurgery = $surgeries->contains(
            fn (Surgery $s) => $s->payment_status === 'paid' && ! ($s->calculatePendingItemsBreakdown()['has_unpaid_items'] ?? false)
        );
        $hasSettledBed = $beds->contains(
            fn ($b) => ! $b->surgery || ($b->surgery->payment_status === 'paid' && ! ($b->surgery->calculatePendingItemsBreakdown()['has_unpaid_items'] ?? false))
        );
        $hasSettledNicu = $nicus->contains(
            fn (IncubatorReservation $n) => $n->status === 'discharged' || ! is_null($n->final_discharged_at)
        );

        return [
            'has_episode' => true,
            'is_settled' => $hasSettledSurgery || $hasSettledBed || $hasSettledNicu,
        ];
    }

    /**
     * بحث سريع عن المرضى من شاشة الكاشير لإصدار وصل تقرير مباشر
     */
    public function searchPatients(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $reportType = (string) $request->query('report_type', '');
        $isOutpatientEmergency = $reportType === 'outpatient_emergency';

        $patients = Patient::query()
            ->with('user:id,name,phone')
            ->when(! $isOutpatientEmergency, function ($query) {
                $query->where(function ($sub) {
                    $sub->whereHas('surgeries', fn ($sq) => $sq->where('status', '!=', 'cancelled'))
                        ->orWhereHas('bedReservations', fn ($bq) => $bq->where('status', '!=', 'cancelled'))
                        ->orWhereHas('incubatorReservations', fn ($nq) => $nq->where('status', '!=', 'cancelled'));
                });
            })
            ->where(function ($sub) use ($q) {
                if (ctype_digit($q)) {
                    $sub->where('id', (int) $q)
                        ->orWhere('national_id', 'LIKE', "%{$q}%")
                        ->orWhere('insurance_card_no', 'LIKE', "%{$q}%")
                        ->orWhere('insurance_number', 'LIKE', "%{$q}%");
                } else {
                    $sub->where('national_id', 'LIKE', "%{$q}%")
                        ->orWhere('insurance_card_no', 'LIKE', "%{$q}%");
                }
                $sub->orWhereHas('user', function ($uq) use ($q) {
                    $uq->where('name', 'LIKE', "%{$q}%")
                        ->orWhere('phone', 'LIKE', "%{$q}%");
                });
            })
            ->limit(15)
            ->get()
            ->map(function (Patient $patient) use ($isOutpatientEmergency) {
                if ($isOutpatientEmergency) {
                    return [
                        'id' => $patient->id,
                        'name' => $patient->user?->name ?? 'مريض #'.$patient->id,
                        'medical_number' => (string) $patient->id,
                        'phone' => $patient->user?->phone ?? '',
                        'eligible' => true,
                        'status_label' => 'مؤهل لتقرير الاستشارية / الطوارئ',
                    ];
                }

                $elig = $this->resolveReportEligibility($patient);

                return [
                    'id' => $patient->id,
                    'name' => $patient->user?->name ?? 'مريض #'.$patient->id,
                    'medical_number' => (string) $patient->id,
                    'phone' => $patient->user?->phone ?? '',
                    'eligible' => $elig['is_settled'],
                    'status_label' => $elig['is_settled'] ? 'مسدد ومؤهل' : 'عليه مستحقات غير مسددة',
                ];
            })
            ->values();

        return response()->json($patients);
    }

    /**
     * إصدار وقبض وصل رسوم تقرير إحصائي مباشرة من الكاشير (كاشير ← إحصاء)
     */
    public function storeQuickReportPayment(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || (! $user->can('process surgery payments') && ! $user->can('process consultation payments') && ! $user->can('process emergency payments') && ! $user->can('view cashier')))) {
            abort(403, 'غير مصرح لك بإصدار وصولات التقارير من الكاشير');
        }

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'extra_service_id' => 'nullable|exists:hospital_extra_services,id',
            'report_type' => 'nullable|in:medical_certificate,patient_account,outpatient_emergency',
            'payment_method' => 'required|in:cash,card,split',
            'cash_amount' => 'nullable|numeric|min:0',
            'card_amount' => 'nullable|numeric|min:0',
            'custom_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $reportType = $validated['report_type'] ?? 'medical_certificate';
        $patient = Patient::findOrFail($validated['patient_id']);
        if ($reportType !== 'outpatient_emergency') {
            $elig = $this->resolveReportEligibility($patient);
            if (! $elig['has_episode']) {
                return back()->with('error', 'لا يمكن إصدار وصل تقرير لمريض ليست له عملية أو رقود أو خدج مسجل.');
            }
            if (! $elig['is_settled']) {
                return back()->with('error', 'لا يمكن إصدار وصل تقرير لمريض ما زالت عليه مستحقات غير مسددة في الكاشير.');
            }
        }

        $service = ! empty($validated['extra_service_id'])
            ? HospitalExtraService::findOrFail($validated['extra_service_id'])
            : HospitalExtraService::active()
                ->whereIn('department', ['general', 'all'])
                ->where(function ($q) {
                    $q->where('category', 'administrative')
                        ->orWhere('name', 'like', '%تقرير%');
                })
                ->orderByRaw("CASE WHEN name LIKE '%تقرير%' THEN 0 ELSE 1 END, id ASC")
                ->firstOrFail();
        $amount = isset($validated['custom_amount']) && $validated['custom_amount'] !== '' && $validated['custom_amount'] !== null
            ? (float) $validated['custom_amount']
            : (float) $service->default_price;

        $method = $validated['payment_method'];
        $cashAmt = $method === 'cash' ? $amount : ($method === 'split' ? (float) ($validated['cash_amount'] ?? 0) : 0.0);
        $cardAmt = $method === 'card' ? $amount : ($method === 'split' ? (float) ($validated['card_amount'] ?? 0) : 0.0);

        $reportLabel = match ($reportType) {
            'patient_account' => 'قائمة حساب المرضى (العمليات)',
            'outpatient_emergency' => 'تقرير الاستشارية والطوارئ',
            default => 'التقرير الطبي (شهادة دخول وخروج)',
        };

        $notesPayload = $reportType === 'outpatient_emergency'
            ? json_encode(array_filter([
                'report_type' => 'outpatient_emergency',
                'user_notes' => trim((string) ($validated['notes'] ?? '')),
            ], fn ($v) => $v !== ''), JSON_UNESCAPED_UNICODE)
            : ($validated['notes'] ?? null);

        $payment = DB::transaction(function () use ($validated, $service, $amount, $method, $cashAmt, $cardAmt, $reportLabel, $notesPayload, $user) {
            $created = Payment::create([
                'patient_id' => $validated['patient_id'],
                'receipt_number' => Payment::generateReceiptNumber(),
                'payment_type' => 'other',
                'payment_method' => $method,
                'amount' => $amount,
                'total_amount' => $amount,
                'patient_share' => $amount,
                'insurance_share' => 0,
                'cash_amount' => $cashAmt,
                'card_amount' => $cardAmt,
                'cashier_id' => $user->id,
                'paid_at' => now(),
                'description' => 'إصدار تقرير: '.$reportLabel.' — '.$service->name,
                'notes' => $notesPayload,
            ]);

            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)->recordPaymentReceipt($created->fresh(), $user->id);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Quick report payment accounting routing skipped: '.$e->getMessage());
            }

            return $created;
        });

        return redirect()->route('cashier.receipt.print', $payment->id)
            ->with('success', 'تم إصدار وقبض وصل رسوم التقرير بنجاح. يمكن لمحطة الإحصاء الطباعة مباشرة.');
    }

    /**
     * عرض صفحة الدفع لموعد معين
     */
    public function showPaymentForm(Appointment $appointment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process consultation payments'))) {
            abort(403, 'غير مصرح لك بقبض وتسديد رسوم الكشفية');
        }

        // التحقق من أن الموعد لم يتم دفعه بعد
        if ($appointment->payment_status === 'paid') {
            return redirect()->route('cashier.index')
                ->with('warning', 'هذا الموعد تم دفعه مسبقاً');
        }

        $appointment->load(['patient.user', 'doctor.user', 'department', 'visit']);

        return view('cashier.payment-form', compact('appointment'));
    }

    /**
     * معالجة الدفع
     */
    public function processPayment(Request $request, Appointment $appointment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process consultation payments'))) {
            abort(403, 'غير مصرح لك بقبض وتسديد رسوم الكشفية');
        }

        $request->validate([
            'payment_method' => 'required|in:cash,card,insurance',
            'amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        // التحقق من أن الموعد لم يتم دفعه بعد
        if ($appointment->payment_status === 'paid') {
            return redirect()->route('cashier.index')
                ->with('error', 'هذا الموعد تم دفعه مسبقاً');
        }

        $patient = $appointment->patient;
        $insuranceType = $request->input('insurance_type', $patient->insurance_type ?? 'none');

        // فحص ما إذا كان الموعد مرتبطاً بفحص سونار أو أشعة
        $scanType = null;
        $appointment->load('visit');
        if ($appointment->visit) {
            $medReq = \App\Models\Request::where('visit_id', $appointment->visit->id)->where('type', 'radiology')->first();
            if ($medReq) {
                $details = is_string($medReq->details) ? json_decode($medReq->details, true) : $medReq->details;
                $radTypeId = $details['ultrasound_type_id'] ?? ($details['radiology_type_ids'][0] ?? null);
                if ($radTypeId) {
                    $scanType = \App\Models\RadiologyType::find($radTypeId);
                }
            }
        }

        if (! $scanType && $appointment->doctor && $insuranceType === 'hi') {
            $docCommission = \App\Models\DoctorCommissionSetting::where('doctor_id', $appointment->doctor->id)->first();
            if (! $docCommission || (float) ($docCommission->hi_fixed_amount ?? 0) <= 0) {
                return back()->with('error', 'لا يمكن التسديد! لم يتم تحديد حصة الطبيب لكشفيات الضمان الصحي من قبل الإدارة في إعدادات العمولات.');
            }
        }

        DB::beginTransaction();
        try {
            $copayPercentage = ($insuranceType === 'hi' && $patient)
                ? (float) $patient->getCopayPercentageFor('consultation')
                : (float) $request->input('copay_percentage', $patient->copay_percentage ?? 0);
            $cardNo = $request->input('insurance_card_no', $patient->insurance_card_no ?? $patient->insurance_booklet_number ?? null);

            if ($scanType) {
                $servicePricing = $scanType->calculateInsurancePricing($insuranceType, $copayPercentage);
            } elseif ($appointment->doctor && $appointment->doctor->consultation_fee > 0) {
                $servicePricing = $appointment->doctor->calculateInsurancePricing($insuranceType, $copayPercentage);
            } else {
                $baseFee = (float) ($appointment->consultation_fee > 0 ? $appointment->consultation_fee : 0);
                $isCovered = ($insuranceType !== 'none');
                $patientShare = $isCovered ? round($baseFee * ($copayPercentage / 100.0), 2) : $baseFee;
                $servicePricing = [
                    'is_covered' => $isCovered,
                    'total_amount' => $baseFee,
                    'patient_share' => $patientShare,
                    'insurance_share' => max(0, $baseFee - $patientShare),
                ];
            }

            $isCovered = $servicePricing ? $servicePricing['is_covered'] : false;
            $totalApproved = $isCovered ? (float) $servicePricing['total_amount'] : ($appointment->consultation_fee ?? (float) $request->amount);
            if ($totalApproved <= 0) {
                $totalApproved = (float) $request->amount;
            }
            $patientPaidAmount = $isCovered ? (float) $servicePricing['patient_share'] : (float) $request->amount;
            $patientShare = $patientPaidAmount;
            $insuranceShare = $isCovered ? max(0, $totalApproved - $patientShare) : 0;
            $claimStatus = ($insuranceShare > 0) ? 'pending' : 'none';

            // إنشاء سجل الدفع مع تجميد الأرقام المالية الثلاثة
            $payment = Payment::create([
                'appointment_id' => $appointment->id,
                'patient_id' => $appointment->patient_id,
                'cashier_id' => $user->id,
                'receipt_number' => Payment::generateReceiptNumber(),
                'amount' => $patientPaidAmount,
                'total_amount' => $totalApproved,
                'patient_share' => $patientShare,
                'insurance_share' => $insuranceShare,
                'insurance_type' => $insuranceType,
                'insurance_card_no' => $cardNo,
                'copay_percentage' => $isCovered ? $copayPercentage : 0,
                'claim_status' => $claimStatus,
                'payment_method' => $request->payment_method,
                'payment_type' => 'appointment',
                'description' => ($scanType ? 'دفع رسوم '.$scanType->name : 'دفع رسوم موعد #'.$appointment->id),
                'notes' => $request->notes,
                'paid_at' => Carbon::now(),
            ]);

            // توليد قيد المقبوضات المحاسبي اليومي في المنظومة المالية الموحدة
            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)->recordPaymentReceipt($payment, $user->id);
            } catch (\Throwable $e) {
                \Log::warning('Financial routing error for appointment payment #'.$payment->id.': '.$e->getMessage());
            }

            // تحديث حالة الدفع للموعد
            $appointment->update([
                'payment_status' => 'paid',
                'payment_id' => $payment->id,
            ]);

            // تحديث الزيارة والطلبات الطبية المرتبطة إن وجدت
            if ($appointment->visit) {
                $appointment->visit->update([
                    'status' => 'scheduled', // في انتظار دخول الطبيب
                ]);

                $medReqs = \App\Models\Request::where('visit_id', $appointment->visit->id)->get();
                foreach ($medReqs as $medReq) {
                    $medReq->update([
                        'payment_status' => 'paid',
                        'payment_id' => $payment->id,
                        'status' => 'pending',
                    ]);

                    // إذا كان طلباً للأشعة أو السونار، إنشاء سجل في radiology_requests إن لم يوجد
                    if ($medReq->type === 'radiology') {
                        $details = is_string($medReq->details) ? json_decode($medReq->details, true) : $medReq->details;
                        $radTypeIds = $details['radiology_type_ids'] ?? [];
                        if (empty($radTypeIds) && ! empty($details['ultrasound_type_id'])) {
                            $radTypeIds = [$details['ultrasound_type_id']];
                        }

                        foreach ($radTypeIds as $radTypeId) {
                            $exists = \App\Models\RadiologyRequest::where('visit_id', $appointment->visit->id)
                                ->where('radiology_type_id', $radTypeId)
                                ->exists();

                            if (! $exists) {
                                try {
                                    $radTypeObj = \App\Models\RadiologyType::find($radTypeId);
                                    \App\Models\RadiologyRequest::create([
                                        'visit_id' => $appointment->visit->id,
                                        'patient_id' => $appointment->patient_id,
                                        'doctor_id' => $appointment->doctor_id,
                                        'radiology_type_id' => $radTypeId,
                                        'requested_date' => now(),
                                        'status' => 'pending',
                                        'priority' => 'normal',
                                        'clinical_indication' => $appointment->reason ?? 'طلب سونار من الاستعلامات',
                                        'total_cost' => $radTypeObj ? $radTypeObj->base_price : null,
                                    ]);
                                } catch (\Exception $e) {
                                    \Log::error('Failed to create radiology request from appointment payment: '.$e->getMessage());
                                }
                            }
                        }
                    }
                }
            }

            DB::commit();

            return redirect()->route('cashier.receipt', $payment->id)
                ->with('success', 'تم تسجيل الدفع بنجاح! رقم الإيصال: '.$payment->receipt_number);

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
     * عرض إيصال الدفع
     */
    public function showReceipt(Payment $payment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        $canViewStaffReceipt = $isAdmin || (
            $user && (
                $user->can('view cashier') ||
                $user->can('view cashier reports') ||
                $user->can('process consultation payments') ||
                $user->can('process medical requests payments') ||
                $user->can('process emergency payments') ||
                $user->can('process surgery payments') ||
                $user->can('process payments') ||
                $user->can('view payments')
            )
        );
        $isOwningPatient = $user && $user->hasRole('patient') && $user->patient && (int) $payment->patient_id === (int) $user->patient->id;

        if (! $canViewStaffReceipt && ! $isOwningPatient) {
            abort(403, 'غير مصرح لك بعرض سند القبض');
        }

        $payment->load([
            'patient.user',
            'appointment.doctor.user',
            'appointment.department',
            'request.visit.patient.user',
            'request.visit.doctor.user',
            'surgery.room',
            'surgery.patient.user',
            'surgery.doctor.user',
            'surgery.department',
            'surgery.labTests.labTest',
            'surgery.radiologyTests.radiologyType',
            'cashier',
        ]);

        return view('cashier.receipt', compact('payment'));
    }

    /**
     * طباعة إيصال الدفع (PDF)
     */
    public function printReceipt(Request $request, Payment $payment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        $canPrintStaffReceipt = $isAdmin || (
            $user && (
                $user->can('view cashier') ||
                $user->can('view cashier reports') ||
                $user->can('process consultation payments') ||
                $user->can('process medical requests payments') ||
                $user->can('process emergency payments') ||
                $user->can('process surgery payments') ||
                $user->can('process payments') ||
                $user->can('view payments')
            )
        );
        $isOwningPatient = $user && $user->hasRole('patient') && $user->patient && (int) $payment->patient_id === (int) $user->patient->id;

        if (! $canPrintStaffReceipt && ! $isOwningPatient) {
            abort(403, 'غير مصرح لك بطباعة سند القبض');
        }

        $payment->load([
            'patient.user',
            'appointment.doctor.user',
            'appointment.department',
            'request.visit.patient.user',
            'request.visit.doctor.user',
            'surgery.room',
            'surgery.patient.user',
            'surgery.doctor.user',
            'surgery.department',
            'surgery.labTests.labTest',
            'surgery.radiologyTests.radiologyType',
            'pharmacySale.items.medicine',
            'pharmacySale.items.service',
            'cashier',
        ]);

        return view('cashier.receipt-print', compact('payment'));
    }

    /**
     * عرض صفحة تسديد فاتورة صيدلية
     */
    public function showPharmacyPaymentForm(\App\Models\PharmacySale $sale)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process pharmacy payments'))) {
            abort(403, 'غير مصرح لك بقبض وتسديد فواتير الصيدلية');
        }

        if ($sale->payment_status === 'paid') {
            return redirect()->route('cashier.index')
                ->with('warning', 'هذه الفاتورة تم تسديدها مسبقاً');
        }

        $sale->load([
            'patient.user',
            'patient.healthInsuranceCategory',
            'items.medicine',
            'items.service',
            'user',
            'prescription.doctor.user',
        ]);

        return view('cashier.pharmacy-payment-form', compact('sale'));
    }

    /**
     * معالجة تسديد فاتورة الصيدلية وإصدار وصل القبض
     */
    public function processPharmacyPayment(Request $request, \App\Models\PharmacySale $sale)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process pharmacy payments'))) {
            abort(403, 'غير مصرح لك بقبض وتسديد فواتير الصيدلية');
        }

        if ($sale->payment_status === 'paid') {
            return redirect()->route('cashier.index')
                ->with('error', 'هذه الفاتورة تم تسديدها مسبقاً');
        }

        $request->validate([
            'payment_method' => 'required|in:cash,card,split,insurance',
            'amount' => 'required|numeric|min:0',
            'cash_amount' => 'nullable|numeric|min:0',
            'card_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'discount_amount' => 'nullable|numeric|min:0',
            'discount_reason' => 'nullable|string|max:255',
        ]);

        $paymentMethod = $request->input('payment_method');
        $patientPaidAmount = (float) $request->input('amount');
        $cashAmount = (float) $request->input('cash_amount', 0);
        $cardAmount = (float) $request->input('card_amount', 0);
        $discountAmount = (float) $request->input('discount_amount', 0);
        $discountReason = $request->input('discount_reason');

        if ($paymentMethod === 'split') {
            if (abs(($cashAmount + $cardAmount) - $patientPaidAmount) > 0.01) {
                return back()->withInput()->with('error', 'مجموع المبلغ النقدي ومبلغ البطاقة يجب أن يساوي المبلغ الإجمالي المطلوب دفعه.');
            }
        }

        DB::beginTransaction();
        try {
            $receiptNumber = Payment::generateReceiptNumber();

            $payment = Payment::create([
                'patient_id' => $sale->patient_id,
                'cashier_id' => $user->id,
                'pharmacy_sale_id' => $sale->id,
                'receipt_number' => $receiptNumber,
                'payment_type' => 'pharmacy',
                'payment_method' => $paymentMethod,
                'amount' => $patientPaidAmount,
                'cash_amount' => $paymentMethod === 'split' ? $cashAmount : ($paymentMethod === 'cash' ? $patientPaidAmount : 0),
                'card_amount' => $paymentMethod === 'split' ? $cardAmount : ($paymentMethod === 'card' ? $patientPaidAmount : 0),
                'total_amount' => $sale->total_amount,
                'patient_share' => $sale->patient_share,
                'insurance_share' => $sale->insurance_share,
                'insurance_type' => $sale->insurance_type ?? 'none',
                'copay_percentage' => $sale->copay_percentage ?? 0,
                'insurance_card_no' => $sale->insurance_card_no,
                'discount_amount' => $discountAmount,
                'discount_reason' => $discountReason,
                'discount_by' => $discountAmount > 0 ? $user->id : null,
                'paid_at' => now(),
                'notes' => $request->notes ?? "تسديد فاتورة صيدلية رقم {$sale->invoice_number}",
                'description' => "تسديد أدوية صيدلية - فاتورة {$sale->invoice_number}",
            ]);

            $sale->update([
                'payment_status' => 'paid',
                'payment_id' => $payment->id,
            ]);

            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)->recordPaymentReceipt($payment, $user->id);
            } catch (\Throwable $e) {
                \Log::warning('Financial routing error for pharmacy payment #'.$payment->id.': '.$e->getMessage());
            }

            DB::commit();

            return redirect()->route('cashier.receipt.print', $payment->id)
                ->with('success', "تم تسديد فاتورة الصيدلية «{$sale->invoice_number}» بنجاح وإصدار الإيصال رقم {$receiptNumber}.");

        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'حدث خطأ أثناء معالجة دفع فاتورة الصيدلية: '.$e->getMessage());
        }
    }

    /**
     * معالجة استلام دفعة أو أمانة تحت الحساب أو صرف استرجاع فائض أمانات لحاضنة الخدج
     */
    /**
     * عرض شاشة تسديد وتصفية رسوم الخدج والحاضنات (ستايل العمليات الجراحية الموحد)
     */
    public function showNicuPaymentForm(IncubatorReservation $reservation)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view cashier') && ! $user->can('process payments') && ! $user->can('process refunds')))) {
            abort(403, 'غير مصرح لك بالوصول لشاشة تسديد رسوم الخدج');
        }

        $loadRelations = [
            'incubator',
            'nicuService',
            'doctor.user',
            'patient.user',
            'patient.healthInsuranceCategory',
            'serviceLogs.nicuService',
            'consultations.internalDoctor.user',
            'medicalOrders.labTest',
            'medicalOrders.radiologyType',
            'payments.cashier',
        ];

        if (\Illuminate\Support\Facades\Schema::hasTable('nicu_extra_services')) {
            $loadRelations[] = 'extraServices.service';
            $loadRelations[] = 'extraServices.createdBy';
        }

        $reservation->load($loadRelations);

        $billingService = app(\App\Services\NicuBillingService::class);
        $stayDetails = $billingService->calculateStayDetails($reservation);
        $availableExtraServices = (\Illuminate\Support\Facades\Schema::hasTable('hospital_extra_services') && \Illuminate\Support\Facades\Schema::hasColumn('hospital_extra_services', 'department'))
            ? HospitalExtraService::active()->forNicu()->orderBy('name')->get()
            : collect();

        $healthInsuranceCategories = \App\Models\HealthInsuranceCategory::where('is_active', true)->orderBy('sort_order')->get();

        return view('cashier.nicu.payment-form', compact('reservation', 'stayDetails', 'availableExtraServices', 'healthInsuranceCategories'));
    }

    /**
     * إضافة خدمة إضافية أو فندقية لحساب حاضنة الخدج من الكاشير
     */
    public function addNicuExtraService(Request $request, IncubatorReservation $reservation)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view cashier') && ! $user->can('process payments')))) {
            abort(403, 'غير مصرح لك بإضافة خدمات إضافية لقسم الخدج');
        }

        $request->validate([
            'service_name' => 'required|string|max:255',
            'service_price' => 'required|numeric|min:0',
            'service_quantity' => 'nullable|integer|min:1',
            'service_notes' => 'nullable|string|max:500',
            'service_id' => 'nullable|exists:hospital_extra_services,id',
            'service_category' => 'nullable|string|max:40',
        ]);

        $qty = max(1, (int) $request->input('service_quantity', 1));
        $price = (float) $request->input('service_price', 0);
        $name = trim($request->input('service_name'));
        $serviceId = $request->input('service_id');
        $allowedCategories = ['clinical', 'care', 'administrative', 'accommodation', 'fine', 'medical', 'decorating', 'general'];
        $category = $request->input('service_category', 'general');
        if (! in_array($category, $allowedCategories, true)) {
            $category = 'general';
        }

        if ($serviceId) {
            $catalogService = HospitalExtraService::find($serviceId);
            if ($catalogService) {
                $category = $catalogService->category ?: $category;
                if ((float) $catalogService->default_price == 0 && $price > 0) {
                    $catalogService->update(['default_price' => $price]);
                }
            }
        } else {
            $catalogService = HospitalExtraService::where('name', $name)
                ->whereIn('department', ['nicu', 'all'])
                ->first();

            if ($catalogService) {
                $serviceId = $catalogService->id;
                $category = $catalogService->category ?: $category;
                if ((float) $catalogService->default_price == 0 && $price > 0) {
                    $catalogService->update(['default_price' => $price]);
                }
            } else {
                $catalogService = HospitalExtraService::create([
                    'name' => $name,
                    'category' => $category,
                    'department' => 'nicu',
                    'default_price' => $price,
                    'is_active' => true,
                ]);
                $serviceId = $catalogService->id;
            }
        }

        $extra = $reservation->extraServices()->create([
            'service_id' => $serviceId,
            'name' => $name,
            'category' => $category,
            'price' => $price,
            'quantity' => $qty,
            'total_amount' => $price * $qty,
            'notes' => $request->input('service_notes'),
            'created_by' => $user->id,
        ]);

        \App\Services\UserActivityLogger::log(
            action: 'nicu_extra_service_added',
            category: 'cashier',
            description: "إضافة خدمة إضافية للخديج (إضبارة #{$reservation->id}): {$name} × {$qty} بمبلغ ".number_format($price * $qty, 0).' د.ع',
            subject: $extra,
            isSensitive: false
        );

        return redirect()->route('cashier.nicu.payment.form', $reservation)
            ->with('success', 'تمت إضافة خدمة "'.$name.'" لحساب الخديج بمبلغ '.number_format($price * $qty, 0).' د.ع وحفظها في دليل خدمات الخدج.');
    }

    /**
     * تعديل سعر أو كمية خدمة إضافية لحساب حاضنة الخدج
     */
    public function updateNicuExtraService(Request $request, IncubatorReservation $reservation, NicuExtraService $extraService)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view cashier') && ! $user->can('process payments')))) {
            abort(403, 'غير مصرح لك بتعديل خدمات الخدج');
        }

        if ($extraService->incubator_reservation_id !== $reservation->id) {
            abort(404, 'الخدمة غير مرتبطة بهذه الحاضنة');
        }

        $request->validate([
            'price' => 'required|numeric|min:0',
            'quantity' => 'nullable|integer|min:1',
            'notes' => 'nullable|string|max:500',
        ]);

        $price = (float) $request->input('price');
        $qty = $request->filled('quantity') ? max(1, (int) $request->input('quantity')) : max(1, (int) $extraService->quantity);
        $total = $price * $qty;

        $extraService->update([
            'price' => $price,
            'quantity' => $qty,
            'total_amount' => $total,
            'notes' => $request->has('notes') ? $request->input('notes') : $extraService->notes,
        ]);

        \App\Services\UserActivityLogger::log(
            action: 'nicu_extra_service_updated',
            category: 'cashier',
            description: "تعديل خدمة إضافية للخديج (إضبارة #{$reservation->id}): {$extraService->name} إلى ".number_format($total, 0).' د.ع',
            subject: $extraService,
            isSensitive: false
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'price' => $price,
                'quantity' => $qty,
                'total_amount' => $total,
                'formatted_total' => number_format($total, 0).' د.ع',
            ]);
        }

        return redirect()->route('cashier.nicu.payment.form', $reservation)
            ->with('success', 'تم تعديل خدمة "'.$extraService->name.'" إلى '.number_format($total, 0).' د.ع');
    }

    /**
     * حذف خدمة إضافية من حساب حاضنة الخدج
     */
    public function removeNicuExtraService(IncubatorReservation $reservation, NicuExtraService $extraService)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view cashier') && ! $user->can('process payments')))) {
            abort(403, 'غير مصرح لك بحذف خدمات الخدج');
        }

        if ($extraService->incubator_reservation_id !== $reservation->id) {
            abort(404, 'الخدمة غير مرتبطة بهذه الحاضنة');
        }

        $serviceName = $extraService->name;
        $serviceTotal = (float) $extraService->total_amount;
        $extraService->delete();

        \App\Services\UserActivityLogger::log(
            action: 'nicu_extra_service_removed',
            category: 'cashier',
            description: "حذف خدمة إضافية للخديج (إضبارة #{$reservation->id}): {$serviceName} بقيمة ".number_format($serviceTotal, 0).' د.ع',
            subject: $reservation,
            isSensitive: false
        );

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => 'تم حذف خدمة "'.$serviceName.'" بنجاح']);
        }

        return redirect()->route('cashier.nicu.payment.form', $reservation)
            ->with('success', 'تم حذف خدمة "'.$serviceName.'" بنجاح');
    }

    public function processNicuPayment(Request $request, IncubatorReservation $reservation)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view cashier') && ! $user->can('process payments') && ! $user->can('process refunds')))) {
            abort(403, 'غير مصرح لك باستلام الدفعات أو صرف الاسترجاعات');
        }

        if ($request->input('payment_mode') === 'partial' && $request->filled('custom_paid_amount')) {
            $request->merge(['amount' => $request->input('custom_paid_amount')]);
        }

        $request->validate([
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'required|in:cash,card',
            'payment_type' => 'nullable|in:deposit,interim,final_settlement,refund',
            'notes' => 'nullable|string|max:500',
            'payment_purpose' => 'nullable|string|max:100',
        ]);

        $amount = (float) $request->amount;
        $paymentType = $request->payment_type ?: NicuPayment::TYPE_INTERIM;

        // التحقق الدقيق الحصري لحالة استرجاع فائض الرسوم
        if ($paymentType === NicuPayment::TYPE_REFUND) {
            $billingService = app(\App\Services\NicuBillingService::class);
            $stayDetails = $billingService->calculateStayDetails($reservation);
            $excessDeposit = (float) $stayDetails['excess_deposit'];

            if ($excessDeposit <= 0) {
                return redirect()->back()->with('error', 'لا يوجد أي فائض رسوم متبقي للاسترجاع في حساب هذه الحاضنة.');
            }

            if ($amount > $excessDeposit) {
                return redirect()->back()->with('error', 'المبلغ المطلوب استرجاعه ('.number_format($amount).' د.ع) يتجاوز الحد الأقصى لفائض الرسوم المتوفر ('.number_format($excessDeposit).' د.ع).');
            }
        } else {
            // فحص تحديد نوع التسديد إذا كان نهائياً
            $billingService = app(\App\Services\NicuBillingService::class);
            $stayDetails = $billingService->calculateStayDetails($reservation);
            $netBalance = (float) $stayDetails['net_balance'];
            if ($reservation->status === 'discharged' || $amount >= $netBalance) {
                $paymentType = NicuPayment::TYPE_FINAL;
            }
        }

        $receiptNumber = NicuPayment::generateReceiptNumber();
        $babyTitle = $reservation->baby_name ?: ('طفل '.($reservation->patient?->name ?? ''));
        $typeLabel = NicuPayment::PAYMENT_TYPES[$paymentType] ?? 'تسديد رسوم الحاضنة';

        $defaultDesc = ($paymentType === NicuPayment::TYPE_REFUND)
            ? "صرف استرجاع فائض الرسوم لحاضنة الخدج #{$reservation->id} - {$babyTitle}"
            : "{$typeLabel} لحاضنة الخدج #{$reservation->id} - {$babyTitle}";
        $desc = $request->payment_purpose ?: ($request->notes ?: $defaultDesc);

        $payment = NicuPayment::create([
            'incubator_reservation_id' => $reservation->id,
            'patient_id' => $reservation->patient_id,
            'cashier_id' => Auth::id(),
            'receipt_number' => $receiptNumber,
            'payment_type' => $paymentType,
            'amount' => $amount,
            'payment_method' => $request->payment_method,
            'financial_status' => 'paid',
            'notes' => $desc,
            'paid_at' => now(),
        ]);

        $isRefund = ($paymentType === NicuPayment::TYPE_REFUND);
        \App\Models\FinancialTransaction::create([
            'transaction_type' => $isRefund ? 'expense' : 'hospital_revenue',
            'voucher_type' => $isRefund ? 'outflow' : 'inflow',
            'category' => $isRefund ? 'refund' : 'nicu',
            'voucher_number' => $receiptNumber,
            'related_type' => NicuPayment::class,
            'related_id' => $payment->id,
            'amount' => $amount,
            'currency' => 'IQD',
            'payment_method' => $request->payment_method ?: 'cash',
            'description' => $desc,
            'notes' => $desc,
            'performed_by_id' => Auth::id(),
            'performed_at' => now(),
        ]);

        $actionName = ($paymentType === NicuPayment::TYPE_REFUND) ? 'nicu_refund_processed' : 'nicu_payment_received';
        $logDesc = ($paymentType === NicuPayment::TYPE_REFUND)
            ? "صرف واسترجاع فائض رسوم لحاضنة الخدج #{$reservation->id} بمبلغ ".number_format($amount)." د.ع برقم سند {$receiptNumber}"
            : "استلام {$typeLabel} لحاضنة الخدج #{$reservation->id} بمبلغ ".number_format($amount)." د.ع برقم وصل {$receiptNumber}";

        \App\Services\UserActivityLogger::log(
            action: $actionName,
            category: 'cashier',
            description: $logDesc,
            subject: $payment,
            isSensitive: false
        );

        $successMsg = ($paymentType === NicuPayment::TYPE_REFUND)
            ? 'تم صرف واسترجاع مبلغ '.number_format($amount)." د.ع بنجاح لوالد الطفل برقم سند استرجاع: {$receiptNumber}"
            : 'تم تسديد مبلغ '.number_format($amount)." د.ع بنجاح لحاضنة الخدج برقم إيصال: {$receiptNumber}";

        return redirect()->route('cashier.nicu.receipt', $payment->id)
            ->with('success', $successMsg);
    }

    /**
     * عرض سند قبض الخدج والحاضنات المخصص
     */
    public function showNicuReceipt(NicuPayment $nicuPayment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view cashier') && ! $user->can('view payments')))) {
            abort(403, 'غير مصرح لك بعرض سند القبض');
        }

        $nicuPayment->load([
            'reservation.incubator',
            'reservation.doctor.user',
            'reservation.patient.user',
            'cashier',
        ]);

        $stayDetails = app(\App\Services\NicuBillingService::class)->calculateStayDetails($nicuPayment->reservation);

        return view('cashier.nicu-receipt', compact('nicuPayment', 'stayDetails'));
    }

    /**
     * طباعة سند قبض الخدج الحراري 78mm
     */
    public function printNicuReceipt(NicuPayment $nicuPayment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view cashier') && ! $user->can('view payments')))) {
            abort(403, 'غير مصرح لك بطباعة سند القبض');
        }

        $nicuPayment->load([
            'reservation.incubator',
            'reservation.doctor.user',
            'reservation.patient.user',
            'cashier',
        ]);

        $stayDetails = app(\App\Services\NicuBillingService::class)->calculateStayDetails($nicuPayment->reservation);

        return view('cashier.nicu-receipt-print', compact('nicuPayment', 'stayDetails'));
    }

    /**
     * طباعة وصل تفصيلي حراري بكافة خدمات وفحوصات الخدج
     */
    public function printNicuItemizedReceipt(IncubatorReservation $reservation)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view cashier') && ! $user->can('view payments')))) {
            abort(403, 'غير مصرح لك بطباعة الكشف التفصيلي');
        }

        $reservation->load([
            'incubator',
            'doctor.user',
            'patient.user',
            'payments.cashier',
            'medicalOrders.labTest',
            'medicalOrders.radiologyType',
            'extraServices',
        ]);

        $stayDetails = app(\App\Services\NicuBillingService::class)->calculateStayDetails($reservation);

        return view('cashier.nicu-itemized-print', compact('reservation', 'stayDetails'));
    }

    /**
     * عرض نموذج دفع لطلب طبي
     */
    public function showRequestPaymentForm(MedicalRequest $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $isUltrasoundRequest = ($request->subtype === 'ultrasound' || str_contains($request->description ?? '', 'سونار') || str_contains(json_encode($request->details ?? []), 'ultrasound'));

        $canPay = $isAdmin
            || ($user && $user->can('process medical requests payments'))
            || ($user && $user->can('process medical request payments'))
            || ($user && $user->can('process ultrasound payments') && $isUltrasoundRequest)
            || ($user && $user->can('process consultation payments') && in_array($request->type, ['radiology', 'lab']));

        if (! $canPay) {
            abort(403, 'غير مصرح لك بقبض رسوم الفحوصات الطبية');
        }

        // التحقق من أن الطلب لم يتم دفعه بعد
        if ($request->payment_status === 'paid') {
            return redirect()->route('cashier.index')
                ->with('warning', 'هذا الطلب تم دفعه مسبقاً');
        }

        $request->load(['visit.patient.user', 'visit.doctor.user']);

        if (! $request->visit) {
            // shouldn't normally happen but guard anyway
            return redirect()->route('cashier.index')
                ->with('error', 'الطلب غير مرتبط بأي زيارة ولا يمكن عرضه.');
        }

        // جلب أي طلبات أخرى غير مدفوعة تابعة لنفس الزيارة لتوحيدها في فاتورة واحدة للمريض
        $otherPendingRequests = MedicalRequest::where('visit_id', $request->visit_id)
            ->where('id', '!=', $request->id)
            ->where('payment_status', 'pending')
            ->where('status', '!=', 'cancelled')
            ->get();

        $availableExtraServices = HospitalExtraService::active()->forGeneral()->orderBy('id', 'asc')->get();

        $pendingExtraServices = VisitExtraService::where(function ($q) use ($request) {
            $q->where('request_id', $request->id);
            if ($request->visit_id) {
                $q->orWhere('visit_id', $request->visit_id);
            }
        })->where('payment_status', 'pending')->get();

        return view('cashier.request-payment-form', compact('request', 'otherPendingRequests', 'availableExtraServices', 'pendingExtraServices'));
    }

    /**
     * معالجة دفع الطلب الطبي
     */
    public function processRequestPayment(Request $httpRequest, MedicalRequest $request)
    {
        \Log::info('========== processRequestPayment CALLED ==========');
        \Log::info('Request ID: '.$request->id);
        \Log::info('HTTP Request data: '.json_encode($httpRequest->all()));

        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $isUltrasoundRequest = ($request->subtype === 'ultrasound' || str_contains($request->description ?? '', 'سونار') || str_contains(json_encode($request->details ?? []), 'ultrasound'));

        $canPay = $isAdmin
            || ($user && $user->can('process medical requests payments'))
            || ($user && $user->can('process medical request payments'))
            || ($user && $user->can('process ultrasound payments') && $isUltrasoundRequest)
            || ($user && $user->can('process consultation payments') && in_array($request->type, ['radiology', 'lab']));

        if (! $canPay) {
            abort(403, 'غير مصرح لك بقبض رسوم الفحوصات الطبية');
        }

        // التحقق من أن الطلب لم يتم دفعه بعد
        if ($request->payment_status === 'paid') {
            return redirect()->route('cashier.index')
                ->with('error', 'هذا الطلب تم دفعه مسبقاً');
        }

        // Ensure visit is loaded and exists
        $request->load('visit');
        if (! $request->visit) {
            return redirect()->route('cashier.index')
                ->with('error', 'الطلب غير مرتبط بأي زيارة. لا يمكن متابعة الدفع.');
        }

        $patient = optional($request->visit)->patient;
        $appointment = optional($request->visit)->appointment;
        $details = is_string($request->details) ? json_decode($request->details, true) : $request->details;

        // شرط الحصانة: الطلبات الخارجية والزيارات المباشرة للمختبر والأشعة بدون إحالة استشاري تحاسب كاش نقدي كامل 100%
        $isDirectVisit = empty($appointment) || in_array($request->visit?->visit_type, ['lab', 'radiology', 'external'], true) || (! empty($details['direct_lab_visit']) || ! empty($details['direct_radiology_visit']) || ! empty($details['created_at_inquiry']));
        if ($isDirectVisit && empty($appointment?->doctor_id)) {
            $insuranceType = 'none';
        } else {
            $insuranceType = $httpRequest->input('insurance_type', $request->insurance_type ?? optional($appointment)->insurance_type ?? $patient->insurance_type ?? 'none');
        }

        $copayPercentage = ($insuranceType === 'hi' && $patient)
            ? (float) $patient->getCopayPercentageFor($request->type)
            : (float) $httpRequest->input('copay_percentage', ($patient->copay_percentage ?? 0));
        $cardNo = ($insuranceType !== 'none') ? $httpRequest->input('insurance_card_no', $patient->insurance_card_no ?? $patient->insurance_booklet_number ?? null) : null;

        // الطلبات المتضمنة في الدفع الموحد للزيارة
        $includedRequestIds = (array) $httpRequest->input('included_request_ids', [$request->id]);
        $includedRequestIds = array_unique(array_filter(array_map('intval', $includedRequestIds)));
        if (! in_array($request->id, $includedRequestIds)) {
            $includedRequestIds[] = $request->id;
        }

        $allRequestsToPay = MedicalRequest::whereIn('id', $includedRequestIds)
            ->where('visit_id', $request->visit_id)
            ->where('payment_status', 'pending')
            ->get();

        if ($allRequestsToPay->isEmpty()) {
            $allRequestsToPay = collect([$request]);
        }

        // استلام إجراءات كل فحص (تسديد / تأجيل / إلغاء بطلب المريض) وأسباب الاستبعاد
        $itemActions = (array) $httpRequest->input('item_actions', []);
        $itemReasons = (array) $httpRequest->input('item_reasons', []);
        $itemCustomReasons = (array) $httpRequest->input('item_custom_reasons', []);

        $getReasonText = function ($reqId, $itemType, $itemId) use ($itemReasons, $itemCustomReasons) {
            $reasonKey = $itemReasons[$reqId][$itemType][$itemId] ?? 'lack_of_funds';
            $custom = trim($itemCustomReasons[$reqId][$itemType][$itemId] ?? '');
            $labels = [
                'lack_of_funds' => 'عدم توفر المبلغ المالي / قلة السيولة لدى المريض',
                'patient_refused' => 'عدم رغبة المريض بالفحص / رفض الإجراء',
                'time_constraint' => 'ضيق الوقت ورغبة المريض بالعودة لاحقاً',
                'other' => 'أسباب أخرى',
            ];
            $base = $labels[$reasonKey] ?? 'بطلب من المريض لدى الكاشير';

            return $custom ? "{$base} ({$custom})" : $base;
        };

        // مسح أولي لمعرفة هل توجد أي فحوصات مسددة أم أن كافة الفحوصات ألغيت/أجلت بطلب المريض
        $hasAnyPay = false;
        $hasAnyCancel = false;
        $hasAnyPostpone = false;

        foreach ($allRequestsToPay as $reqItem) {
            $rDetails = is_string($reqItem->details) ? json_decode($reqItem->details, true) : ($reqItem->details ?? []);
            if ($reqItem->type === 'lab') {
                if (! empty($rDetails['package_id'])) {
                    $pkgId = $rDetails['package_id'];
                    $act = $itemActions[$reqItem->id]['package'][$pkgId] ?? ($itemActions[$reqItem->id]['package']['pkg_'.$pkgId] ?? 'pay');
                    if ($act === 'pay') {
                        $hasAnyPay = true;
                    } elseif ($act === 'cancel') {
                        $hasAnyCancel = true;
                    } elseif ($act === 'postpone') {
                        $hasAnyPostpone = true;
                    }
                }
                $tIds = $rDetails['lab_test_ids'] ?? [];
                if (! empty($tIds)) {
                    foreach ($tIds as $tId) {
                        $act = $itemActions[$reqItem->id]['lab'][$tId] ?? 'pay';
                        if ($act === 'pay') {
                            $hasAnyPay = true;
                        } elseif ($act === 'cancel') {
                            $hasAnyCancel = true;
                        } elseif ($act === 'postpone') {
                            $hasAnyPostpone = true;
                        }
                    }
                } elseif (! empty($rDetails['tests'])) {
                    foreach ($rDetails['tests'] as $tName) {
                        $tModel = \App\Models\LabTest::where('name', $tName)->orWhere('code', $tName)->first();
                        $lookupId = $tModel?->id ?? $tName;
                        $act = $itemActions[$reqItem->id]['lab'][$lookupId] ?? ($itemActions[$reqItem->id]['lab'][$tName] ?? 'pay');
                        if ($act === 'pay') {
                            $hasAnyPay = true;
                        } elseif ($act === 'cancel') {
                            $hasAnyCancel = true;
                        } elseif ($act === 'postpone') {
                            $hasAnyPostpone = true;
                        }
                    }
                }
            } elseif ($reqItem->type === 'radiology') {
                $radIds = $rDetails['radiology_type_ids'] ?? $rDetails['radiology_types'] ?? $rDetails['radiology_type_id'] ?? [];
                if (! is_array($radIds)) {
                    $radIds = [$radIds];
                }
                foreach ($radIds as $rId) {
                    $act = $itemActions[$reqItem->id]['radiology'][$rId] ?? 'pay';
                    if ($act === 'pay') {
                        $hasAnyPay = true;
                    } elseif ($act === 'cancel') {
                        $hasAnyCancel = true;
                    } elseif ($act === 'postpone') {
                        $hasAnyPostpone = true;
                    }
                }
            } elseif ($reqItem->type === 'nursing') {
                $nActions = $itemActions[$reqItem->id]['nursing'] ?? [];
                if (! empty($nActions)) {
                    foreach ($nActions as $act) {
                        if ($act === 'pay') {
                            $hasAnyPay = true;
                        } elseif ($act === 'cancel') {
                            $hasAnyCancel = true;
                        } elseif ($act === 'postpone') {
                            $hasAnyPostpone = true;
                        }
                    }
                } else {
                    $hasAnyPay = true;
                }
            }
        }

        // =========================================================================
        // الحالة أ: لم يتم اختيار أي فحص للدفع (إلغاء أو تأجيل كامل الطلبات بطلب المريض)
        // =========================================================================
        if (! $hasAnyPay) {
            DB::beginTransaction();
            try {
                foreach ($allRequestsToPay as $reqItem) {
                    $rDetails = is_string($reqItem->details) ? json_decode($reqItem->details, true) : ($reqItem->details ?? []);
                    $itemActionsForReq = [];

                    if ($reqItem->type === 'lab') {
                        $tIds = $rDetails['lab_test_ids'] ?? [];
                        if (empty($tIds) && ! empty($rDetails['tests'])) {
                            foreach ($rDetails['tests'] as $tName) {
                                $tModel = \App\Models\LabTest::where('name', $tName)->orWhere('code', $tName)->first();
                                $tIds[] = $tModel?->id ?? $tName;
                            }
                        }
                        foreach ($tIds as $tId) {
                            $itemActionsForReq[$tId] = $itemActions[$reqItem->id]['lab'][$tId] ?? 'cancel';
                        }
                    } elseif ($reqItem->type === 'radiology') {
                        $radIds = (array) ($rDetails['radiology_type_ids'] ?? $rDetails['radiology_types'] ?? $rDetails['radiology_type_id'] ?? []);
                        foreach ($radIds as $rId) {
                            $itemActionsForReq[$rId] = $itemActions[$reqItem->id]['radiology'][$rId] ?? 'cancel';
                        }
                    } elseif ($reqItem->type === 'nursing') {
                        $nursingActions = $itemActions[$reqItem->id]['nursing'] ?? [];
                        foreach ($nursingActions as $nId => $actVal) {
                            $itemActionsForReq[$nId] = $actVal;
                        }
                    }

                    $reqPostponed = in_array('postpone', $itemActionsForReq) && ! in_array('cancel', $itemActionsForReq);
                    $firstKey = ! empty($itemActionsForReq) ? array_key_first($itemActionsForReq) : 0;
                    $reasonText = $getReasonText($reqItem->id, $reqItem->type, $firstKey);

                    if ($reqPostponed) {
                        $rDetails['postpone_reason'] = $reasonText;
                        $rDetails['postponed_by_cashier_id'] = $user->id;
                        $rDetails['postponed_at'] = Carbon::now()->toDateTimeString();
                        $reqItem->status = 'postponed';
                    } else {
                        $rDetails['cancellation_reason'] = $reasonText;
                        $rDetails['cancelled_by_cashier_id'] = $user->id;
                        $rDetails['cancelled_at'] = Carbon::now()->toDateTimeString();
                        $reqItem->status = 'cancelled';
                        $reqItem->payment_status = 'cancelled';
                    }
                    $reqItem->details = $rDetails;
                    $reqItem->save();
                }

                DB::commit();

                $redirectMsg = ($hasAnyCancel && ! $hasAnyPostpone)
                    ? 'تم إلغاء كافة الفحوصات بطلب من المريض بنجاح دون تحصيل أي مبالغ.'
                    : ((! $hasAnyCancel && $hasAnyPostpone)
                        ? 'تم تأجيل كافة الفحوصات بطلب من المريض بنجاح وحفظها لمراجعته القادمة.'
                        : 'تم تحديث حالة الفحوصات (إلغاء / تأجيل) بطلب المريض دون تحصيل أي مبالغ.');

                return redirect()->route('cashier.index')->with('info', $redirectMsg);
            } catch (\Exception $e) {
                DB::rollBack();

                return redirect()->back()->with('error', 'حدث خطأ أثناء معالجة الطلبات: '.$e->getMessage());
            }
        }

        // =========================================================================
        // الحالة ب: توجد فحوصات مسددة (مع إمكانية استبعاد/إلغاء/تأجيل فحوصات أخرى جزئياً)
        // =========================================================================
        $httpRequest->validate([
            'payment_method' => 'required|in:cash,card,insurance',
            'amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            \Log::info('Starting payment process for request #'.$request->id);

            $computedTotal = 0;
            $computedPatientShare = 0;
            $computedInsuranceShare = 0;
            $hasCoveredItem = false;
            $descParts = [];
            $package = null;
            $seenLabTestIds = [];
            $seenLabTestNames = [];
            $seenRadKeys = [];
            $excludedNotes = [];
            $actuallyPaidRequests = collect();

            foreach ($allRequestsToPay as $reqItem) {
                $details = is_string($reqItem->details) ? json_decode($reqItem->details, true) : ($reqItem->details ?? []);

                if ($reqItem->type === 'lab') {
                    $packageId = $details['package_id'] ?? null;
                    $package = $packageId ? \App\Models\Package::find($packageId) : null;
                    $pkgTestIds = $package ? $package->labTests()->pluck('lab_tests.id')->toArray() : [];

                    $allTestIds = (array) ($details['lab_test_ids'] ?? []);
                    if (empty($allTestIds) && ! empty($details['tests'])) {
                        foreach ($details['tests'] as $tName) {
                            $tModel = \App\Models\LabTest::where('name', $tName)->orWhere('code', $tName)->first();
                            if ($tModel) {
                                $allTestIds[] = $tModel->id;
                            }
                        }
                    }

                    $pkgPaid = false;
                    $pkgPostponed = false;
                    $pkgCancelled = false;
                    $pkgReason = null;

                    if ($package) {
                        $pkgAct = $itemActions[$reqItem->id]['package'][$packageId]
                            ?? ($itemActions[$reqItem->id]['package']['pkg_'.$packageId] ?? 'pay');

                        if ($pkgAct === 'pay') {
                            $pkgPaid = true;
                            $pkgPrice = (float) $package->price;
                            $computedTotal += $pkgPrice;
                            $computedPatientShare += $pkgPrice;
                            $descParts[] = 'باقة مختبر ('.$package->name.')';
                            $actuallyPaidRequests->push($reqItem);
                        } else {
                            $pkgReason = $getReasonText($reqItem->id, 'package', $packageId);
                            if ($pkgAct === 'cancel') {
                                $pkgCancelled = true;
                                $excludedNotes[] = 'إلغاء باقة مختبر ('.$package->name.') - '.$pkgReason;
                            } else {
                                $pkgPostponed = true;
                                $excludedNotes[] = 'تأجيل باقة مختبر ('.$package->name.') - '.$pkgReason;
                            }
                        }
                    }

                    // التحاليل الفردية: إذا كانت هناك باقة، نحصر التحاليل الفردية بالتحاليل الإضافية خارج الباقة فقط
                    $extraOrIndividualTestIds = $package ? array_diff($allTestIds, $pkgTestIds) : $allTestIds;

                    $paidLabIds = [];
                    $cancelledLabIds = [];
                    $postponedLabIds = [];

                    foreach ($extraOrIndividualTestIds as $tId) {
                        $act = $itemActions[$reqItem->id]['lab'][$tId] ?? 'pay';
                        if ($act === 'pay') {
                            $paidLabIds[] = $tId;
                        } elseif ($act === 'cancel') {
                            $cancelledLabIds[] = $tId;
                        } elseif ($act === 'postpone') {
                            $postponedLabIds[] = $tId;
                        }
                    }

                    // 1) إذا لم تُسدد الباقة ولم يُسدد أي تحليل إضافي (الطلب بالكامل ألغي أو أُجل)
                    if (! $pkgPaid && empty($paidLabIds)) {
                        $isPostponed = $pkgPostponed || ! empty($postponedLabIds);
                        $reasonText = $pkgPostponed ? $pkgReason : $getReasonText($reqItem->id, 'lab', $postponedLabIds[0] ?? ($cancelledLabIds[0] ?? 0));

                        if ($isPostponed) {
                            $reqItem->status = 'postponed';
                            $details['postpone_reason'] = $reasonText;
                            $details['postponed_by_cashier_id'] = $user->id;
                            $details['postponed_at'] = Carbon::now()->toDateTimeString();
                        } else {
                            $reqItem->status = 'cancelled';
                            $reqItem->payment_status = 'cancelled';
                            $details['cancellation_reason'] = $reasonText;
                            $details['cancelled_by_cashier_id'] = $user->id;
                            $details['cancelled_at'] = Carbon::now()->toDateTimeString();
                        }
                        $reqItem->details = $details;
                        $reqItem->save();

                        continue;
                    }

                    // 2) إذا كانت الباقة ملغاة أو مؤجلة ولكن توجد تحاليل إضافية مسددة
                    if ($package && ! $pkgPaid) {
                        MedicalRequest::create([
                            'visit_id' => $reqItem->visit_id,
                            'type' => 'lab',
                            'subtype' => $reqItem->subtype,
                            'description' => ($pkgPostponed ? 'باقة مؤجلة: ' : 'باقة ملغاة: ').$package->name,
                            'status' => $pkgPostponed ? 'postponed' : 'cancelled',
                            'payment_status' => $pkgPostponed ? 'pending' : 'cancelled',
                            'insurance_type' => $insuranceType,
                            'details' => [
                                'package_id' => $package->id,
                                'package_name' => $package->name,
                                'package_price' => $package->price,
                                'lab_test_ids' => $pkgTestIds,
                                ($pkgPostponed ? 'postpone_reason' : 'cancellation_reason') => $pkgReason,
                                ($pkgPostponed ? 'postponed_by_cashier_id' : 'cancelled_by_cashier_id') => $user->id,
                                ($pkgPostponed ? 'postponed_at' : 'cancelled_at') => Carbon::now()->toDateTimeString(),
                                'original_request_id' => $reqItem->id,
                                'action_source' => 'cashier_item_selection',
                            ],
                            'requested_by' => $reqItem->requested_by,
                        ]);

                        // فك ربط الباقة من الطلب الحالي ليصبح مخصصاً للتحاليل الإضافية المسددة فقط
                        unset($details['package_id'], $details['package_name'], $details['package_price'], $details['service_selection_type']);
                    }

                    // 3) فصل التحاليل الملغاة في طلب مستقل
                    if (! empty($cancelledLabIds)) {
                        $cancelledNames = \App\Models\LabTest::whereIn('id', $cancelledLabIds)->pluck('name')->toArray();
                        $reasonText = $getReasonText($reqItem->id, 'lab', $cancelledLabIds[0]);
                        $excludedNotes[] = 'إلغاء تحاليل: '.implode('، ', $cancelledNames).' ('.$reasonText.')';

                        MedicalRequest::create([
                            'visit_id' => $reqItem->visit_id,
                            'type' => 'lab',
                            'subtype' => $reqItem->subtype,
                            'description' => 'تحاليل ملغاة بطلب المريض لدى الكاشير: '.implode('، ', $cancelledNames),
                            'status' => 'cancelled',
                            'payment_status' => 'cancelled',
                            'insurance_type' => $insuranceType,
                            'details' => [
                                'tests' => $cancelledNames,
                                'lab_test_ids' => array_values($cancelledLabIds),
                                'cancellation_reason' => $reasonText,
                                'cancelled_by_cashier_id' => $user->id,
                                'cancelled_at' => Carbon::now()->toDateTimeString(),
                                'original_request_id' => $reqItem->id,
                                'action_source' => 'cashier_item_selection',
                            ],
                            'requested_by' => $reqItem->requested_by,
                        ]);
                    }

                    // 4) فصل التحاليل المؤجلة في طلب مستقل
                    if (! empty($postponedLabIds)) {
                        $postponedNames = \App\Models\LabTest::whereIn('id', $postponedLabIds)->pluck('name')->toArray();
                        $reasonText = $getReasonText($reqItem->id, 'lab', $postponedLabIds[0]);
                        $excludedNotes[] = 'تأجيل تحاليل: '.implode('، ', $postponedNames).' ('.$reasonText.')';

                        MedicalRequest::create([
                            'visit_id' => $reqItem->visit_id,
                            'type' => 'lab',
                            'subtype' => $reqItem->subtype,
                            'description' => 'تحاليل مؤجلة بطلب المريض لدى الكاشير: '.implode('، ', $postponedNames),
                            'status' => 'postponed',
                            'payment_status' => 'pending',
                            'insurance_type' => $insuranceType,
                            'details' => [
                                'tests' => $postponedNames,
                                'lab_test_ids' => array_values($postponedLabIds),
                                'postpone_reason' => $reasonText,
                                'postponed_by_cashier_id' => $user->id,
                                'postponed_at' => Carbon::now()->toDateTimeString(),
                                'original_request_id' => $reqItem->id,
                                'action_source' => 'cashier_item_selection',
                            ],
                            'requested_by' => $reqItem->requested_by,
                        ]);
                    }

                    // 5) احتساب الفحوصات المسددة
                    if (! empty($paidLabIds) || $pkgPaid) {
                        $paidNames = \App\Models\LabTest::whereIn('id', $paidLabIds)->pluck('name')->toArray();
                        $activeTestIds = $pkgPaid ? array_values(array_unique(array_merge($pkgTestIds, $paidLabIds))) : array_values($paidLabIds);
                        $details['lab_test_ids'] = $activeTestIds;
                        if (! empty($paidNames)) {
                            $details['tests'] = $paidNames;
                        }
                        $reqItem->details = $details;
                        $reqItem->save();

                        if (! $actuallyPaidRequests->contains('id', $reqItem->id)) {
                            $actuallyPaidRequests->push($reqItem);
                        }

                        foreach ($paidLabIds as $testId) {
                            if (in_array($testId, $seenLabTestIds)) {
                                continue;
                            }
                            $seenLabTestIds[] = $testId;
                            $test = LabTest::find($testId);
                            if ($test && $test->is_active) {
                                $normTestName = mb_strtolower(trim($test->name));
                                if (in_array($normTestName, $seenLabTestNames)) {
                                    continue;
                                }
                                $seenLabTestNames[] = $normTestName;

                                $labCopay = ($insuranceType === 'hi' && $patient)
                                    ? (float) $patient->getCopayPercentageFor('lab')
                                    : $copayPercentage;

                                $p = $test->calculateInsurancePricing($insuranceType, $labCopay);
                                $computedTotal += $p['total_amount'];
                                $computedPatientShare += $p['patient_share'];
                                $computedInsuranceShare += $p['insurance_share'];
                                if ($p['is_covered']) {
                                    $hasCoveredItem = true;
                                }
                            }
                        }
                        if (! empty($paidLabIds)) {
                            $descParts[] = 'تحاليل إضافية #'.$reqItem->id;
                        }
                    }
                } elseif ($reqItem->type === 'radiology') {
                    $allRadIds = (array) ($details['radiology_type_ids'] ?? $details['radiology_types'] ?? $details['radiology_type_id'] ?? []);
                    $radTargets = (array) ($details['radiology_targets'] ?? []);

                    $paidRadIds = [];
                    $cancelledRadIds = [];
                    $postponedRadIds = [];

                    foreach ($allRadIds as $rId) {
                        $act = $itemActions[$reqItem->id]['radiology'][$rId] ?? 'pay';
                        if ($act === 'pay') {
                            $paidRadIds[] = $rId;
                        } elseif ($act === 'cancel') {
                            $cancelledRadIds[] = $rId;
                        } elseif ($act === 'postpone') {
                            $postponedRadIds[] = $rId;
                        }
                    }

                    // فصل الأشعة الملغاة في طلب مستقل
                    if (! empty($cancelledRadIds)) {
                        $cancelledRadNames = \App\Models\RadiologyType::whereIn('id', $cancelledRadIds)->pluck('name')->toArray();
                        $reasonText = $getReasonText($reqItem->id, 'radiology', $cancelledRadIds[0]);
                        $excludedNotes[] = 'إلغاء أشعة: '.implode('، ', $cancelledRadNames).' ('.$reasonText.')';

                        if (empty($paidRadIds) && empty($postponedRadIds)) {
                            $reqItem->status = 'cancelled';
                            $reqItem->payment_status = 'cancelled';
                            $details['cancellation_reason'] = $reasonText;
                            $details['cancelled_by_cashier_id'] = $user->id;
                            $details['cancelled_at'] = Carbon::now()->toDateTimeString();
                            $reqItem->details = $details;
                            $reqItem->save();
                        } else {
                            MedicalRequest::create([
                                'visit_id' => $reqItem->visit_id,
                                'type' => 'radiology',
                                'subtype' => $reqItem->subtype,
                                'description' => 'أشعة ملغاة بطلب المريض لدى الكاشير: '.implode('، ', $cancelledRadNames),
                                'status' => 'cancelled',
                                'payment_status' => 'cancelled',
                                'insurance_type' => $insuranceType,
                                'details' => [
                                    'radiology_type_ids' => array_values($cancelledRadIds),
                                    'radiology_types' => array_values($cancelledRadIds),
                                    'radiology_targets' => array_intersect_key($radTargets, array_flip($cancelledRadIds)),
                                    'cancellation_reason' => $reasonText,
                                    'cancelled_by_cashier_id' => $user->id,
                                    'cancelled_at' => Carbon::now()->toDateTimeString(),
                                    'original_request_id' => $reqItem->id,
                                    'action_source' => 'cashier_item_selection',
                                ],
                                'requested_by' => $reqItem->requested_by,
                            ]);
                        }
                    }

                    // فصل الأشعة المؤجلة في طلب مستقل
                    if (! empty($postponedRadIds)) {
                        $postponedRadNames = \App\Models\RadiologyType::whereIn('id', $postponedRadIds)->pluck('name')->toArray();
                        $reasonText = $getReasonText($reqItem->id, 'radiology', $postponedRadIds[0]);
                        $excludedNotes[] = 'تأجيل أشعة: '.implode('، ', $postponedRadNames).' ('.$reasonText.')';

                        if (empty($paidRadIds)) {
                            $reqItem->status = 'postponed';
                            $details['postpone_reason'] = $reasonText;
                            $details['postponed_by_cashier_id'] = $user->id;
                            $details['postponed_at'] = Carbon::now()->toDateTimeString();
                            $reqItem->details = $details;
                            $reqItem->save();
                        } else {
                            MedicalRequest::create([
                                'visit_id' => $reqItem->visit_id,
                                'type' => 'radiology',
                                'subtype' => $reqItem->subtype,
                                'description' => 'أشعة مؤجلة بطلب المريض لدى الكاشير: '.implode('، ', $postponedRadNames),
                                'status' => 'postponed',
                                'payment_status' => 'pending',
                                'insurance_type' => $insuranceType,
                                'details' => [
                                    'radiology_type_ids' => array_values($postponedRadIds),
                                    'radiology_types' => array_values($postponedRadIds),
                                    'radiology_targets' => array_intersect_key($radTargets, array_flip($postponedRadIds)),
                                    'postpone_reason' => $reasonText,
                                    'postponed_by_cashier_id' => $user->id,
                                    'postponed_at' => Carbon::now()->toDateTimeString(),
                                    'original_request_id' => $reqItem->id,
                                    'action_source' => 'cashier_item_selection',
                                ],
                                'requested_by' => $reqItem->requested_by,
                            ]);
                        }
                    }

                    // احتساب فحوصات الأشعة المسددة فقط
                    if (! empty($paidRadIds)) {
                        $details['radiology_type_ids'] = array_values($paidRadIds);
                        $details['radiology_types'] = array_values($paidRadIds);
                        $details['radiology_targets'] = array_intersect_key($radTargets, array_flip($paidRadIds));
                        $reqItem->details = $details;
                        $reqItem->save();

                        $actuallyPaidRequests->push($reqItem);

                        foreach ($paidRadIds as $typeId) {
                            $targetPart = isset($radTargets[$typeId]) ? trim($radTargets[$typeId]) : '';
                            $radKey = $typeId.'_'.$targetPart;
                            if (in_array($radKey, $seenRadKeys)) {
                                continue;
                            }
                            $seenRadKeys[] = $radKey;
                            $type = RadiologyType::find($typeId);
                            if ($type) {
                                $radCopay = ($insuranceType === 'hi' && $patient)
                                    ? (float) $patient->getCopayPercentageFor('radiology')
                                    : $copayPercentage;

                                $p = $type->calculateInsurancePricing($insuranceType, $radCopay);
                                $computedTotal += $p['total_amount'];
                                $computedPatientShare += $p['patient_share'];
                                $computedInsuranceShare += $p['insurance_share'];
                                if ($p['is_covered']) {
                                    $hasCoveredItem = true;
                                }
                            }
                        }
                        $descParts[] = 'أشعة #'.$reqItem->id;
                    }
                } elseif ($reqItem->type === 'nursing') {
                    $nursingActions = $itemActions[$reqItem->id]['nursing'] ?? [];
                    $isPaid = true;
                    foreach ($nursingActions as $actionVal) {
                        if ($actionVal === 'cancel' || $actionVal === 'postponed' || $actionVal === 'postpone') {
                            $isPaid = false;
                            break;
                        }
                    }

                    if ($isPaid) {
                        $actuallyPaidRequests->push($reqItem);

                        $hasDoctorReferral = ! empty($reqItem->visit?->doctor_id) || ! empty($appointment?->doctor_id) || ($reqItem->visit?->visit_type === 'consultation');
                        $nursingServiceIds = (array) ($details['nursing_services'] ?? []);
                        if (! empty($nursingServiceIds)) {
                            $nursingCopay = ($insuranceType === 'hi' && $patient)
                                ? (float) $patient->getCopayPercentageFor('nursing')
                                : $copayPercentage;

                            foreach ($nursingServiceIds as $nsId) {
                                $nSvc = \App\Models\EmergencyService::find($nsId);
                                if ($nSvc) {
                                    $p = $nSvc->calculateInsurancePricing($insuranceType, $nursingCopay);
                                    $computedTotal += $p['total_amount'];
                                    $computedPatientShare += $p['patient_share'];
                                    $computedInsuranceShare += $p['insurance_share'];
                                    if ($p['is_covered']) {
                                        $hasCoveredItem = true;
                                    }
                                }
                            }
                        } else {
                            $desc = trim($details['description'] ?? $reqItem->description ?? 'تخطيط قلب');
                            $descLower = mb_strtolower($desc);
                            $isEcg = str_contains($desc, 'تخطيط') || str_contains($desc, 'تحطيط') || str_contains($descLower, 'ecg') || str_contains($descLower, 'echo') || str_contains($desc, 'ايكو') || str_contains($descLower, 'hear echo');

                            $matchedSvc = null;
                            if ($isEcg) {
                                $matchedSvc = \App\Models\EmergencyService::where('name', 'تخطيط قلب')->first()
                                    ?? \App\Models\EmergencyService::find(93)
                                    ?? \App\Models\EmergencyService::where('name', 'LIKE', '%تخطيط%')->orderBy('id', 'desc')->first();
                            }

                            // إذا كان تخطيط القلب صادر بإحالة من طبيب استشارية والمريض على الضمان الصحي يشمله الضمان بسعر 10,000 وتحمل 10%
                            // أما إذا كان مباشر بدون استشاري فلا يغطى بالضمان ويكون نقدي 100% (15,000 د.ع)
                            if ($isEcg && $hasDoctorReferral && $insuranceType === 'hi') {
                                $ecgCopay = $patient ? (float) $patient->getCopayPercentageFor('ecg') : $copayPercentage;

                                if ($matchedSvc) {
                                    $p = $matchedSvc->calculateInsurancePricing('hi', $ecgCopay);
                                    $computedTotal += $p['total_amount'];
                                    $computedPatientShare += $p['patient_share'];
                                    $computedInsuranceShare += $p['insurance_share'];
                                    if ($p['is_covered']) {
                                        $hasCoveredItem = true;
                                    }
                                } else {
                                    $computedTotal += 10000.00;
                                    $patShare = round(10000.00 * ($ecgCopay / 100));
                                    $computedPatientShare += $patShare;
                                    $computedInsuranceShare += (10000.00 - $patShare);
                                    $hasCoveredItem = true;
                                }
                            } elseif ($matchedSvc && $insuranceType !== 'none') {
                                $p = $matchedSvc->calculateInsurancePricing($insuranceType, $copayPercentage);
                                $computedTotal += $p['total_amount'];
                                $computedPatientShare += $p['patient_share'];
                                $computedInsuranceShare += $p['insurance_share'];
                                if ($p['is_covered']) {
                                    $hasCoveredItem = true;
                                }
                            } else {
                                // مباشر بدون استشاري أو نقدي: 100% كاش 15,000 د.ع
                                $computedTotal += 15000.00;
                                $computedPatientShare += 15000.00;
                            }
                        }
                        $cleanTitle = (str_contains($reqItem->description ?? '', 'تخطيط') || str_contains($reqItem->description ?? '', 'تحطيط') || str_contains(mb_strtolower($reqItem->description ?? ''), 'echo')) ? 'تخطيط قلب (ECG)' : ($reqItem->description ?: 'خدمة تمريضية');
                        $descParts[] = $cleanTitle.' #'.$reqItem->id;
                    }
                }
            }

            // جلب الخدمات الإضافية والفندقية المعلقة للطلب والزيارة
            $pendingExtraServices = VisitExtraService::where(function ($q) use ($request) {
                $q->where('request_id', $request->id);
                if ($request->visit_id) {
                    $q->orWhere('visit_id', $request->visit_id);
                }
            })->where('payment_status', 'pending')->get();

            $extraServicesAmount = 0;
            $extraServicesNames = [];
            foreach ($pendingExtraServices as $pes) {
                $extraServicesAmount += (float) $pes->total_amount;
                $extraServicesNames[] = $pes->name.($pes->quantity > 1 ? " (×{$pes->quantity})" : '');
            }

            if ($actuallyPaidRequests->isEmpty() && $pendingExtraServices->isEmpty()) {
                throw new \Exception('لم يتم العثور على أي خدمات مسددة لمعالجة الدفع.');
            }

            // الخدمات الإضافية تحسب نقداً 100% خارج الضمان
            $computedTotal += $extraServicesAmount;
            $computedPatientShare += $extraServicesAmount;

            $totalApproved = $computedTotal > 0 ? $computedTotal : (float) $httpRequest->amount;
            // ضمان تطابق المبلغ المقبوض وحصة المريض مع المجموع الفعلي لأسطر الفحوصات والوصل المالي
            $patientShare = ($computedTotal > 0) ? $computedPatientShare : (float) $httpRequest->amount;
            $patientPaidAmount = $patientShare;
            $insuranceShare = $hasCoveredItem ? max(0, $totalApproved - $patientShare) : 0;
            $claimStatus = ($insuranceShare > 0) ? 'pending' : 'none';

            $discountPercentage = 0.00;
            $discountAmount = 0.00;
            $discountReason = null;
            $discountBy = null;

            // الخصم مسموح حصراً للمرضى النقديين (خارج الضمان تماماً)
            if ($insuranceType === 'none') {
                $discountScope = $httpRequest->input('discount_scope', 'overall');

                if ($discountScope === 'per_item') {
                    $itemDiscounts = (array) $httpRequest->input('item_discounts', []);
                    $totalItemDiscounts = 0.0;
                    $itemDiscountSummaries = [];

                    foreach ($actuallyPaidRequests as $reqItem) {
                        $reqDetails = is_string($reqItem->details) ? json_decode($reqItem->details, true) : ($reqItem->details ?? []);
                        if (! is_array($reqDetails)) {
                            $reqDetails = [];
                        }

                        $reqSavedDiscounts = [];

                        if ($reqItem->type === 'lab') {
                            $pkgId = $reqDetails['package_id'] ?? null;
                            $pkg = $pkgId ? \App\Models\Package::find($pkgId) : null;
                            $pkgTestIds = $pkg ? $pkg->labTests()->pluck('lab_tests.id')->toArray() : [];

                            if ($pkg) {
                                $discPct = (float) ($itemDiscounts[$reqItem->id]['package'][$pkgId] ?? ($itemDiscounts[$reqItem->id]['package']['pkg_'.$pkgId] ?? 0));
                                if ($discPct > 0) {
                                    $discPct = min(100, max(0, $discPct));
                                    $disVal = round((float) $pkg->price * ($discPct / 100.0), 2);
                                    $totalItemDiscounts += $disVal;
                                    $itemDiscountSummaries[] = "باقة {$pkg->name} (خصم {$discPct}%)";
                                    $reqSavedDiscounts['package'][$pkgId] = [
                                        'name' => $pkg->name,
                                        'percentage' => $discPct,
                                        'discount_amount' => $disVal,
                                        'original_price' => (float) $pkg->price,
                                    ];
                                }
                            }

                            $paidTestIds = (array) ($reqDetails['lab_test_ids'] ?? []);
                            $extraTestIdsForDisc = $pkg ? array_diff($paidTestIds, $pkgTestIds) : $paidTestIds;
                            foreach ($extraTestIdsForDisc as $tId) {
                                $discPct = (float) ($itemDiscounts[$reqItem->id]['lab'][$tId] ?? 0);
                                if ($discPct > 0) {
                                    $discPct = min(100, max(0, $discPct));
                                    $tModel = \App\Models\LabTest::find($tId);
                                    if ($tModel) {
                                        $disVal = round((float) $tModel->price * ($discPct / 100.0), 2);
                                        $totalItemDiscounts += $disVal;
                                        $itemDiscountSummaries[] = "{$tModel->name} (خصم {$discPct}%)";
                                        $reqSavedDiscounts['lab'][$tId] = [
                                            'name' => $tModel->name,
                                            'percentage' => $discPct,
                                            'discount_amount' => $disVal,
                                            'original_price' => (float) $tModel->price,
                                        ];
                                    }
                                }
                            }
                        } elseif ($reqItem->type === 'radiology') {
                            $paidRadIds = (array) ($reqDetails['radiology_type_ids'] ?? $reqDetails['radiology_types'] ?? []);
                            foreach ($paidRadIds as $rId) {
                                $discPct = (float) ($itemDiscounts[$reqItem->id]['radiology'][$rId] ?? 0);
                                if ($discPct > 0) {
                                    $discPct = min(100, max(0, $discPct));
                                    $rModel = \App\Models\RadiologyType::find($rId);
                                    if ($rModel) {
                                        $disVal = round((float) $rModel->price * ($discPct / 100.0), 2);
                                        $totalItemDiscounts += $disVal;
                                        $itemDiscountSummaries[] = "{$rModel->name} (خصم {$discPct}%)";
                                        $reqSavedDiscounts['radiology'][$rId] = [
                                            'name' => $rModel->name,
                                            'percentage' => $discPct,
                                            'discount_amount' => $disVal,
                                            'original_price' => (float) $rModel->price,
                                        ];
                                    }
                                }
                            }
                        } elseif ($reqItem->type === 'nursing') {
                            $nursingDiscounts = $itemDiscounts[$reqItem->id]['nursing'] ?? [];
                            foreach ($nursingDiscounts as $nId => $discVal) {
                                $discPct = (float) $discVal;
                                if ($discPct > 0) {
                                    $discPct = min(100, max(0, $discPct));
                                    $nSvc = \App\Models\EmergencyService::find($nId)
                                        ?? \App\Models\EmergencyService::where('name', 'تخطيط قلب')->first();
                                    $basePrice = $nSvc ? (float) $nSvc->price : 15000.0;
                                    $nName = $nSvc ? $nSvc->name : ($reqItem->description ?: 'خدمة تمريضية');
                                    $disVal = round($basePrice * ($discPct / 100.0), 2);
                                    $totalItemDiscounts += $disVal;
                                    $itemDiscountSummaries[] = "{$nName} (خصم {$discPct}%)";
                                    $reqSavedDiscounts['nursing'][$nId] = [
                                        'name' => $nName,
                                        'percentage' => $discPct,
                                        'discount_amount' => $disVal,
                                        'original_price' => $basePrice,
                                    ];
                                }
                            }
                        }

                        if (! empty($reqSavedDiscounts)) {
                            $reqDetails['item_discounts'] = $reqSavedDiscounts;
                            $reqItem->details = $reqDetails;
                            $reqItem->save();
                        }
                    }

                    if ($totalItemDiscounts > 0) {
                        $discountAmount = min($patientShare, $totalItemDiscounts);
                        $discountPercentage = ($patientShare > 0) ? round(($discountAmount / $patientShare) * 100.0, 2) : 0;
                        $patientPaidAmount = max(0, $patientShare - $discountAmount);
                        $customReason = trim($httpRequest->input('discount_reason') ?: '');
                        $detailedSummary = 'خصم تفصيلي: '.implode('، ', $itemDiscountSummaries);
                        $discountReason = $customReason ? "{$customReason} [{$detailedSummary}]" : $detailedSummary;
                        $discountBy = $user->id;
                    }
                } else {
                    $rawDiscountPerc = (float) $httpRequest->input('discount_percentage', 0);
                    if ($rawDiscountPerc > 0 && $rawDiscountPerc <= 100) {
                        $discountPercentage = $rawDiscountPerc;
                        $discountAmount = round($patientShare * ($discountPercentage / 100.0), 2);
                        $patientPaidAmount = max(0, $patientShare - $discountAmount);
                        $discountReason = trim($httpRequest->input('discount_reason') ?: 'خصم إدارة');
                        $discountBy = $user->id;
                    }
                }
            }

            $hasRadiology = in_array('radiology', $actuallyPaidRequests->pluck('type')->toArray());
            $hasNursing = in_array('nursing', $actuallyPaidRequests->pluck('type')->toArray());
            $hasLab = in_array('lab', $actuallyPaidRequests->pluck('type')->toArray());
            $paymentType = $hasRadiology && ! $hasLab && ! $hasNursing ? 'radiology' : ($hasNursing && ! $hasLab && ! $hasRadiology ? 'nursing' : ($hasLab ? 'lab' : 'consultation'));

            if (count($actuallyPaidRequests) === 1 && $actuallyPaidRequests->first()->type === 'nursing') {
                $nDesc = $actuallyPaidRequests->first()->description ?: 'خدمة تمريضية';
                if (str_contains($nDesc, 'تخطيط') || str_contains($nDesc, 'تحطيط')) {
                    $nDesc = 'تخطيط قلب (ECG)';
                }
                $paymentDescription = 'دفع رسوم '.$nDesc.' - طلب #'.$actuallyPaidRequests->first()->id;
            } else {
                $paymentDescription = count($actuallyPaidRequests) > 1
                    ? ('دفع رسوم موحدة للزيارة ('.implode(' + ', $descParts).')')
                    : (! empty($package) ? ('دفع رسوم باقة: '.$package->name.' - طلب #'.$actuallyPaidRequests->first()->id) : ('دفع رسوم طلب '.$actuallyPaidRequests->first()->type.' #'.$actuallyPaidRequests->first()->id));
            }

            if (! empty($extraServicesNames)) {
                $paymentDescription .= ' + خدمات إضافية: '.implode('، ', $extraServicesNames);
            }

            $combinedNotes = $httpRequest->notes ?: '';
            if (! empty($excludedNotes)) {
                $combinedNotes = trim($combinedNotes.(empty($combinedNotes) ? '' : ' | ').implode(' | ', $excludedNotes));
            }

            // إنشاء سجل الدفع مع تجميد الأرقام المالية الثلاثة
            \Log::info('Creating payment record with insurance snapshot...');
            $primaryRequestId = $actuallyPaidRequests->first()->id ?? $request->id;
            $payment = Payment::create([
                'request_id' => $primaryRequestId,
                'patient_id' => $request->visit->patient_id,
                'cashier_id' => $user->id,
                'receipt_number' => Payment::generateReceiptNumber(),
                'amount' => $patientPaidAmount,
                'total_amount' => $totalApproved,
                'patient_share' => $patientShare,
                'insurance_share' => $insuranceShare,
                'discount_percentage' => $discountPercentage,
                'discount_amount' => $discountAmount,
                'discount_reason' => $discountReason,
                'discount_by' => $discountBy,
                'insurance_type' => $insuranceType,
                'insurance_card_no' => $cardNo,
                'copay_percentage' => $hasCoveredItem ? $copayPercentage : 0,
                'claim_status' => $claimStatus,
                'payment_method' => $httpRequest->payment_method,
                'payment_type' => $paymentType,
                'description' => $paymentDescription,
                'notes' => $combinedNotes,
                'paid_at' => Carbon::now(),
                'lab_request_ids' => json_encode($actuallyPaidRequests->where('type', 'lab')->pluck('id')->values()->toArray()),
                'radiology_request_ids' => json_encode($actuallyPaidRequests->where('type', 'radiology')->pluck('id')->values()->toArray()),
            ]);

            \Log::info('Payment created successfully: #'.$payment->id);

            // تحديث حالة الخدمات الإضافية إلى مدفوعة وربطها بسند القبض
            foreach ($pendingExtraServices as $pes) {
                $pes->update([
                    'payment_status' => 'paid',
                    'payment_id' => $payment->id,
                ]);
            }

            // تحديث حالة الدفع لكافة الطلبات المشمولة بالدفع الفعلي
            foreach ($actuallyPaidRequests as $reqItem) {
                $reqItem->update([
                    'payment_status' => 'paid',
                    'payment_id' => $payment->id,
                ]);
            }

            // تحصين رقابي: أي طلب طبي كان مشمولاً بقائمة الدفع ولم يُسدد ولم يُؤجل يُعتبر ملغياً بطلب المريض
            $unpaidExcludedRequests = $allRequestsToPay->whereNotIn('id', $actuallyPaidRequests->pluck('id'));
            foreach ($unpaidExcludedRequests as $unpaidReq) {
                if (! in_array($unpaidReq->status, ['cancelled', 'postponed'])) {
                    $uDetails = is_string($unpaidReq->details) ? json_decode($unpaidReq->details, true) : ($unpaidReq->details ?? []);
                    if (! is_array($uDetails)) {
                        $uDetails = [];
                    }
                    $uDetails['cancellation_reason'] = $uDetails['cancellation_reason'] ?? 'استبعاد وإلغاء بطلب المريض عند إصدار الوصل لدى الكاشير';
                    $uDetails['cancelled_by_cashier_id'] = $user->id;
                    $uDetails['cancelled_at'] = Carbon::now()->toDateTimeString();
                    $unpaidReq->update([
                        'status' => 'cancelled',
                        'payment_status' => 'cancelled',
                        'payment_id' => null,
                        'details' => $uDetails,
                    ]);
                }
            }

            \Log::info('All included requests ('.$allRequestsToPay->pluck('id')->join(',').') updated. Paid: '.$actuallyPaidRequests->pluck('id')->join(','));

            // تحديث حالة الزيارة من pending_payment إلى scheduled لتظهر في قائمة انتظار المختبر والأشعة (فقط للزيارات قيد انتظار الدفع)
            if ($request->visit) {
                if ($request->visit->status === 'pending_payment') {
                    $request->visit->update([
                        'status' => 'scheduled',
                    ]);
                }

                // تحديث الموعد المرتبط إن وجد (حصراً لحجوزات السونار المباشرة الخالية من كشفية طبيب مستقلة ولم تدفع بعد)
                if ($request->visit->appointment_id) {
                    $linkedAppt = \App\Models\Appointment::with(['doctor.currentCommissionSetting', 'patient'])->find($request->visit->appointment_id);
                    if ($linkedAppt && empty($linkedAppt->payment_id) && (float) $linkedAppt->consultation_fee == 0) {
                        $linkedAppt->update([
                            'payment_status' => 'paid',
                            'status' => 'confirmed',
                            'payment_id' => $payment->id,
                        ]);

                        if (empty($payment->appointment_id)) {
                            $payment->update(['appointment_id' => $linkedAppt->id]);
                        }

                        // إنشاء أو تحديث قيد إيرادات الاستشارية لحجز السونار الخارجي المباشر
                        $doctor = $linkedAppt->doctor;
                        $setting = $doctor?->currentCommissionSetting;
                        $amount = (float) ($payment->total_amount > 0 ? $payment->total_amount : $payment->amount);
                        $docShare = 0;
                        if ($setting && $amount > 0) {
                            if ($setting->commission_type === 'fixed') {
                                $isInsurance = in_array($payment->insurance_type, ['hi', 'moi']) || ($payment->insurance_share > 0);
                                $fixed = $isInsurance && $setting->hi_fixed_amount > 0
                                    ? (float) $setting->hi_fixed_amount
                                    : (float) $setting->fixed_amount;
                                $docShare = min($amount, $fixed);
                            } elseif ($setting->commission_type === 'percentage') {
                                $docShare = round($amount * ($setting->commission_value / 100), 2);
                            }
                        }
                        $hospShare = max(0, round($amount - $docShare, 2));
                        $percentage = $amount > 0 ? round(($docShare / $amount) * 100, 2) : 0;

                        \App\Models\ConsultationRevenue::updateOrCreate(
                            ['payment_id' => $payment->id],
                            [
                                'receipt_number' => $payment->receipt_number,
                                'payment_method' => $payment->payment_method ?? 'cash',
                                'payment_type' => 'ultrasound',
                                'cashier_id' => $payment->cashier_id,
                                'appointment_id' => $linkedAppt->id,
                                'patient_id' => $linkedAppt->patient_id ?? $payment->patient_id,
                                'doctor_id' => $doctor?->id,
                                'department_id' => $linkedAppt->department_id,
                                'service_type_id' => null,
                                'examination_count' => 1,
                                'total_amount' => $amount,
                                'doctor_share' => $docShare,
                                'hospital_share' => $hospShare,
                                'doctor_percentage' => $percentage,
                                'movement_type' => 'payment',
                                'revenue_date' => $payment->paid_at ? $payment->paid_at->toDateString() : now()->toDateString(),
                                'paid_at' => $payment->paid_at ?? now(),
                                'notes' => 'حجز سونار خارجي مباشر من الاستعلامات (طلب #'.$request->id.')',
                            ]
                        );
                    }
                }
                \Log::info('Visit and linked appointment status handled after request payment');
            } else {
                \Log::warning('Cannot update visit status: visit is null for request #'.$request->id);
            }

            // توليد قيد المقبوضات المحاسبي اليومي في المنظومة المالية الموحدة بعد ربط كافة الطلبات والخدمات الإضافية وحصة الطبيب
            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)->recordPaymentReceipt($payment, $user->id);
            } catch (\Throwable $e) {
                \Log::warning('Financial routing error for request payment #'.$payment->id.': '.$e->getMessage());
            }

            // إذا كان أي من الطلبات المدفوعة أشعة، إنشاء سجلات في radiology_requests إن لم تكن موجودة
            foreach ($allRequestsToPay->where('type', 'radiology') as $radReq) {
                \Log::info('Processing radiology request payment, request_id: '.$radReq->id);

                $radDetails = is_string($radReq->details) ? json_decode($radReq->details, true) : $radReq->details;
                \Log::info('Request details: '.json_encode($radDetails));

                $radiologyTypeIds = [];
                if (isset($radDetails['radiology_type_ids']) && ! empty($radDetails['radiology_type_ids'])) {
                    $radiologyTypeIds = $radDetails['radiology_type_ids'];
                } elseif (isset($radDetails['radiology_types']) && ! empty($radDetails['radiology_types'])) {
                    $radiologyTypeIds = $radDetails['radiology_types'];
                }

                if (! empty($radiologyTypeIds)) {
                    if (! $radReq->visit) {
                        \Log::warning('Skipping radiology request creation, visit missing for request #'.$radReq->id);
                    } else {
                        \Log::info('Found radiology type ids: '.json_encode($radiologyTypeIds));

                        foreach ($radiologyTypeIds as $radiologyTypeId) {
                            $exists = \App\Models\RadiologyRequest::where('visit_id', $radReq->visit_id)
                                ->where('radiology_type_id', $radiologyTypeId)
                                ->exists();

                            if (! $exists) {
                                try {
                                    $radiologyType = \App\Models\RadiologyType::find($radiologyTypeId);

                                    $doctorId = $radReq->visit->doctor_id;
                                    if (! $doctorId && $radReq->visit->department_id) {
                                        $doctor = \App\Models\Doctor::where('department_id', $radReq->visit->department_id)->first();
                                        $doctorId = $doctor ? $doctor->id : null;
                                    }

                                    $radiologyRequest = \App\Models\RadiologyRequest::create([
                                        'visit_id' => $radReq->visit_id,
                                        'patient_id' => $radReq->visit->patient_id,
                                        'doctor_id' => $doctorId,
                                        'radiology_type_id' => $radiologyTypeId,
                                        'requested_date' => $radReq->created_at ?? now(),
                                        'status' => 'pending',
                                        'priority' => $radDetails['priority'] ?? 'normal',
                                        'clinical_indication' => $radReq->description ?? 'طلب من الاستعلامات',
                                        'total_cost' => $radiologyType ? $radiologyType->base_price : null,
                                    ]);

                                    \Log::info('Created radiology_request #'.$radiologyRequest->id.' for type_id: '.$radiologyTypeId);
                                } catch (\Exception $e) {
                                    \Log::error('Failed to create radiology_request: '.$e->getMessage());
                                }
                            } else {
                                \Log::info('Radiology request already exists for visit_id: '.$radReq->visit_id.', type_id: '.$radiologyTypeId);
                            }
                        }
                    }
                } else {
                    \Log::warning('No radiology_type_ids found in request details for request #'.$radReq->id);
                }
            }

            // إذا كان الطلب تمريض (nursing)، يتم إرساله لموظفي الطوارئ
            if ($request->type === 'nursing') {
                \Log::info('Processing nursing request payment, request_id: '.$request->id);
                // يتم عرضه في StaffRequestController للموظفين في قسم الطوارئ
            }

            // إذا كان الطلب طوارئ، إنشاء سجل طوارئ
            if ($request->type === 'emergency') {
                \Log::info('Processing emergency request payment, request_id: '.$request->id);

                $details = is_string($request->details) ? json_decode($request->details, true) : $request->details;
                \Log::info('Emergency request details: '.json_encode($details));

                if (isset($details['emergency_priority']) && isset($details['emergency_type'])) {
                    // double-check visit exists
                    if (! $request->visit) {
                        \Log::warning('Skipping emergency record creation, visit missing for request #'.$request->id);
                    } else {
                        try {
                            // إنشاء سجل طوارئ
                            $isEmergencyInsured = ($request->insurance_type && $request->insurance_type !== 'none');
                            $emergency = \App\Models\Emergency::create([
                                'patient_id' => $request->visit->patient_id,
                                'doctor_id' => $request->visit->doctor_id,
                                'priority' => $details['emergency_priority'],
                                'emergency_type' => $details['emergency_type'],
                                'symptoms' => $details['symptoms_description'] ?? $request->description,
                                'vital_signs' => $details['vital_signs'] ?? [],
                                'admission_time' => now(),
                                'status' => 'waiting',
                                'is_active' => true,
                                'is_insured' => $isEmergencyInsured,
                                'insurance_type' => $isEmergencyInsured ? $request->insurance_type : 'none',
                            ]);

                            \Log::info('Created emergency record #'.$emergency->id.' for request #'.$request->id);
                        } catch (\Exception $e) {
                            \Log::error('Failed to create emergency record: '.$e->getMessage());
                        }
                    } // end visit-exists else branch
                } // end isset-emergency_priority check
                else {
                    \Log::warning('Emergency request missing required details for request #'.$request->id);
                }
            }

            DB::commit();

            \Log::info('Transaction committed. Redirecting to cashier receipt.');

            // العودة إلى صفحة إيصال الدفع
            return redirect()->route('cashier.receipt', $payment->id)
                ->with('success', 'تم تسجيل الدفع بنجاح! رقم الإيصال: '.$payment->receipt_number)
                ->with('payment_id', $payment->id);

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
     * إضافة خدمة إضافية أو فندقية للطلب الطبي / الزيارة بسعر ديناميكي حر
     */
    public function addRequestExtraService(Request $httpRequest, MedicalRequest $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $canPay = $isAdmin
            || ($user && $user->can('process medical requests payments'))
            || ($user && $user->can('process medical request payments'))
            || ($user && $user->can('process ultrasound payments'))
            || ($user && $user->can('process consultation payments'));

        if (! $canPay) {
            abort(403, 'غير مصرح لك بإضافة خدمات إضافية للطلب الطبي');
        }

        $validated = $httpRequest->validate([
            'service_name' => 'required|string|max:255',
            'service_price' => 'required|numeric|min:0',
            'service_quantity' => 'nullable|integer|min:1',
            'service_notes' => 'nullable|string|max:500',
            'service_id' => 'nullable|exists:hospital_extra_services,id',
        ]);

        $qty = max(1, (int) ($validated['service_quantity'] ?? 1));
        $price = (float) $validated['service_price'];
        $total = $price * $qty;
        $name = trim($validated['service_name']);
        $serviceId = $validated['service_id'] ?? null;

        // التحقق من الدليل المرجعي للخدمات الإضافية وحفظ الخدمة الجديدة تلقائياً لتظهر مستقبلاً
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
                $category = $httpRequest->input('service_category', 'general');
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

        VisitExtraService::create([
            'visit_id' => $request->visit_id,
            'request_id' => $request->id,
            'service_id' => $serviceId,
            'name' => $name,
            'price' => $price,
            'quantity' => $qty,
            'total_amount' => $total,
            'notes' => $validated['service_notes'] ?? null,
            'payment_status' => 'pending',
            'created_by' => $user->id,
        ]);

        return redirect()->route('cashier.request.payment.form', $request)
            ->with('success', 'تمت إضافة الخدمة الإضافية بنجاح إلى الطلب الطبي.');
    }

    /**
     * حذف خدمة إضافية معلقة من الطلب الطبي
     */
    public function removeRequestExtraService(MedicalRequest $request, VisitExtraService $extraService)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $canPay = $isAdmin
            || ($user && $user->can('process medical requests payments'))
            || ($user && $user->can('process medical request payments'))
            || ($user && $user->can('process ultrasound payments'))
            || ($user && $user->can('process consultation payments'));

        if (! $canPay) {
            abort(403, 'غير مصرح لك بحذف خدمات الطلب الطبي');
        }

        if ($extraService->payment_status === 'paid') {
            return redirect()->route('cashier.request.payment.form', $request)
                ->with('error', 'لا يمكن حذف خدمة إضافية تم تسديدها مسبقاً.');
        }

        $extraService->delete();

        return redirect()->route('cashier.request.payment.form', $request)
            ->with('success', 'تم حذف الخدمة الإضافية بنجاح.');
    }

    /**
     * إلغاء طلب الفحوصات غير المسدد من الكاشير
     */
    public function cancelRequest(Request $httpRequest, MedicalRequest $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('process medical requests payments') && ! $user->can('process payments') && ! $user->hasRole('cashier')))) {
            abort(403, 'غير مصرح لك بإلغاء هذا الطلب');
        }

        if ($request->payment_status === 'paid') {
            return redirect()->back()->with('error', 'الطلب مسدد مالياً بالفعل، يرجى استخدام إجراء الاسترجاع أو إبطال الوصل.');
        }

        if ($request->status === 'completed') {
            return redirect()->back()->with('error', 'لا يمكن إلغاء الطلب لأنه مكتمل بالنتائج المخبرية / الشعاعية بالفعل.');
        }

        if ($request->status === 'cancelled') {
            return redirect()->back()->with('info', 'الطلب ملغي بالفعل.');
        }

        $cancelReason = trim($httpRequest->input('cancel_reason', 'إلغاء الطلب غير المسدد من الكاشير'));

        $details = is_string($request->details) ? (json_decode($request->details, true) ?: []) : ($request->details ?? []);
        $details['cancelled_at'] = now()->toDateTimeString();
        $details['cancelled_by'] = $user->id;
        $details['cancelled_by_name'] = $user->name;
        $details['cancel_reason'] = $cancelReason;
        $details['cancelled_from'] = 'cashier';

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

        // تحديث جدول radiology_requests إن وجد
        if ($request->visit_id) {
            \App\Models\RadiologyRequest::where('visit_id', $request->visit_id)
                ->where('status', '!=', 'completed')
                ->update(['status' => 'cancelled']);
        }

        // تسجيل النشاط
        $patientName = $request->visit?->patient?->name ?? ($request->incubatorReservation?->baby_name ?? ($request->patient?->name ?? 'مريض'));
        \App\Services\UserActivityLogger::log(
            action: 'cancel_cashier_request',
            category: 'cashier',
            description: "إلغاء طلب {$request->type_text} غير المسدد للمريض: {$patientName} - طلب #{$request->id} (السبب: {$cancelReason})",
            subject: $request,
            isSensitive: false,
            properties: [
                'cancel_reason' => $cancelReason,
            ]
        );

        $msg = "تم إلغاء الطلب #{$request->id} بنجاح وإزالته من طابور الفحص والكاشير.";
        if ($httpRequest->expectsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * معالجة استرجاع مبالغ الفحوصات الطبية الملغاة (مختبر / أشعة / سونار / رنين / مفراس / إيكو)
     */
    public function processRequestRefund(Request $httpRequest, MedicalRequest $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('process medical requests payments') && ! $user->can('process refunds') && ! $user->can('process payments') && ! $user->hasRole('cashier')))) {
            abort(403, 'غير مصرح لك بمعالجة استرجاع المبالغ الطبية');
        }

        // 1. التحقق من أن الطلب ملغي
        if ($request->status !== 'cancelled') {
            return redirect()->back()->with('error', 'لا يمكن استرجاع المبلغ لأن الطلب الطبي غير ملغي.');
        }

        // 2. التحقق من المبالغ المدفوعة والمسترجعة مسبقاً
        $totalPaid = (float) $request->payments()->where('amount', '>', 0)->sum('amount');
        $totalAlreadyRefunded = abs((float) $request->payments()->where('amount', '<', 0)->sum('amount'));
        $netRefundable = max(0, $totalPaid - $totalAlreadyRefunded);

        if ($netRefundable <= 0) {
            return redirect()->back()->with('error', 'لا يوجد رصيد مالي مسدد مستحق للاسترجاع لهذا الطلب.');
        }

        $httpRequest->validate([
            'payment_method' => 'required|in:cash,card',
            'notes' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $originalPayment = $request->payments()->where('amount', '>', 0)->latest()->first();
            $patientId = $request->visit?->patient_id ?? $originalPayment?->patient_id;

            $typeName = match ($request->type) {
                'lab' => 'تحاليل المختبر',
                'radiology' => 'الأشعة والتصوير',
                default => 'الفحوصات الطبية',
            };

            $description = "استرجاع مالي للمريض: طلب {$typeName} ملغي #{$request->id}".
                ($originalPayment ? " (عن الوصل الأصلي #{$originalPayment->receipt_number})" : '');

            $cancelledInsShare = 0.0;
            $origInsType = 'none';
            if ($originalPayment && (float) ($originalPayment->insurance_share ?? 0) > 0) {
                $cancelledInsShare = (float) $originalPayment->insurance_share;
                $origInsType = $originalPayment->insurance_type ?: 'none';
                $originalPayment->update(['claim_status' => 'cancelled']);
            }

            // إنشاء سند دفع سالب (Refund)
            $refundPayment = Payment::create([
                'patient_id' => $patientId,
                'cashier_id' => $user->id,
                'request_id' => $request->id,
                'receipt_number' => Payment::generateReceiptNumber(),
                'amount' => -$netRefundable,
                'total_amount' => -($netRefundable + $cancelledInsShare),
                'patient_share' => -$netRefundable,
                'insurance_share' => -$cancelledInsShare,
                'insurance_type' => $origInsType,
                'copay_percentage' => 0,
                'claim_status' => $cancelledInsShare > 0 ? 'cancelled' : 'none',
                'payment_method' => $httpRequest->input('payment_method', 'cash'),
                'payment_type' => $request->type === 'lab' ? 'lab' : 'radiology',
                'description' => $description,
                'notes' => $httpRequest->input('notes', 'استرجاع نقدي لطلب فحص خارجي ملغي'),
                'paid_at' => now(),
            ]);

            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)
                    ->recordRefundVoucher($refundPayment, $user->id);
            } catch (\Throwable $e) {
                \Log::warning('Financial routing request refund error for payment #'.$refundPayment->id.': '.$e->getMessage());
            }

            // تحديث تفاصيل الطلب
            $details = is_string($request->details) ? (json_decode($request->details, true) ?: []) : ($request->details ?? []);
            $details['refund_status'] = 'refunded';
            $details['refunded_at'] = now()->toDateTimeString();
            $details['refunded_by'] = $user->id;
            $details['refunded_by_name'] = $user->name;
            $details['refund_payment_id'] = $refundPayment->id;
            $details['refund_receipt_number'] = $refundPayment->receipt_number;
            $details['refunded_amount'] = $netRefundable;

            $request->details = $details;
            $request->save();

            DB::commit();

            $successMsg = 'تم صرف واسترجاع مبلغ ('.number_format($netRefundable, 0)." د.ع) للمريض بنجاح، وتوليد سند الاسترجاع رقم #{$refundPayment->receipt_number}.";

            return redirect()->route('cashier.index')
                ->with('success', $successMsg)
                ->with('payment_id', $refundPayment->id);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error processing medical request refund: '.$e->getMessage());

            return redirect()->back()->with('error', 'حدث خطأ أثناء معالجة الاسترجاع المالي: '.$e->getMessage());
        }
    }

    /**
     * معالجة استرجاع مالي جزئي لتحليل مفرد ملغي بعد الدفع (مع تخفيض حصة الضمان إن وجدت)
     */
    public function processPartialLabRefund(Request $httpRequest, MedicalRequest $request, string $cancelId)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('process medical requests payments') && ! $user->can('process refunds') && ! $user->can('process payments') && ! $user->hasRole('cashier')))) {
            abort(403, 'غير مصرح لك بمعالجة استرجاع المبالغ الطبية');
        }

        $httpRequest->validate([
            'payment_method' => 'required|in:cash,card',
            'notes' => 'nullable|string|max:500',
        ]);

        $details = is_string($request->details) ? (json_decode($request->details, true) ?: []) : ($request->details ?? []);
        $cancelledTests = $details['cancelled_tests'] ?? [];
        $targetIndex = null;
        foreach ($cancelledTests as $idx => $item) {
            if (($item['id'] ?? null) === $cancelId) {
                $targetIndex = $idx;
                break;
            }
        }

        if ($targetIndex === null) {
            return redirect()->back()->with('error', 'لم يتم العثور على التحليل الملغي المطلوب استرجاعه.');
        }

        $targetItem = $cancelledTests[$targetIndex];
        if (($targetItem['refund_status'] ?? null) !== 'pending_refund') {
            return redirect()->back()->with('info', 'تمت معالجة استرجاع هذا التحليل مسبقاً.');
        }

        $patientRefund = max(0.0, (float) ($targetItem['patient_refund'] ?? 0));
        $insuranceRefund = max(0.0, (float) ($targetItem['insurance_refund'] ?? 0));
        if ($patientRefund <= 0 && $insuranceRefund <= 0) {
            return redirect()->back()->with('error', 'لا يوجد مبلغ مستحق للاسترجاع لهذا التحليل.');
        }

        DB::beginTransaction();
        try {
            $originalPayment = ! empty($targetItem['original_payment_id'])
                ? Payment::find((int) $targetItem['original_payment_id'])
                : $request->payments()->whereNull('voided_at')->where('amount', '>', 0)->latest('id')->first();

            $patientId = $request->visit?->patient_id ?? $originalPayment?->patient_id;
            $origInsType = $originalPayment?->insurance_type ?: ($targetItem['insurance_type'] ?? 'none');
            $testName = $targetItem['name'] ?? 'تحليل مخبري';

            $description = "استرجاع جزئي لتحليل ملغي ({$testName}) - طلب مختبر #{$request->id}"
                .($originalPayment ? " (عن الوصل الأصلي #{$originalPayment->receipt_number})" : '');

            $refundPayment = Payment::create([
                'patient_id' => $patientId,
                'cashier_id' => $user->id,
                'request_id' => $request->id,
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
                'payment_method' => $httpRequest->input('payment_method', 'cash'),
                'payment_type' => 'lab',
                'description' => $description,
                'notes' => $httpRequest->input('notes', "استرجاع جزئي لتحليل ملغي ({$testName})"),
                'paid_at' => now(),
            ]);

            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)
                    ->recordRefundVoucher($refundPayment, $user->id);
            } catch (\Throwable $e) {
                \Log::warning('Financial routing partial lab refund error for payment #'.$refundPayment->id.': '.$e->getMessage());
            }

            $cancelledTests[$targetIndex]['refund_status'] = 'refunded';
            $cancelledTests[$targetIndex]['refunded_at'] = now()->toDateTimeString();
            $cancelledTests[$targetIndex]['refunded_by'] = $user->id;
            $cancelledTests[$targetIndex]['refunded_by_name'] = $user->name;
            $cancelledTests[$targetIndex]['refund_payment_id'] = $refundPayment->id;
            $cancelledTests[$targetIndex]['refund_receipt_number'] = $refundPayment->receipt_number;
            $details['cancelled_tests'] = $cancelledTests;
            $request->details = $details;
            $request->save();

            DB::commit();

            $msg = 'تم استرجاع مبلغ ('.number_format($patientRefund, 0)." د.ع) للمريض عن تحليل ({$testName}) بسند رقم #{$refundPayment->receipt_number}"
                .($insuranceRefund > 0 ? ' وتخفيض حصة الضمان بمبلغ ('.number_format($insuranceRefund, 0).' د.ع).' : '.');

            return redirect()->route('cashier.index')
                ->with('success', $msg)
                ->with('payment_id', $refundPayment->id);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error processing partial lab refund: '.$e->getMessage());

            return redirect()->back()->with('error', 'حدث خطأ أثناء معالجة الاسترجاع الجزئي: '.$e->getMessage());
        }
    }

    /**
     * معالجة استرجاع مبالغ حالات الطوارئ الملغاة
     */
    public function processEmergencyRefund(Request $httpRequest, \App\Models\Emergency $emergency)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('process emergency payments') && ! $user->can('process refunds') && ! $user->can('process payments') && ! $user->hasRole('cashier')))) {
            abort(403, 'غير مصرح لك بمعالجة استرجاع مبالغ الطوارئ');
        }

        // 1. التحقق من أن حالة الطوارئ ملغاة
        if ($emergency->status !== 'cancelled') {
            return redirect()->back()->with('error', 'لا يمكن استرجاع المبلغ لأن حالة الطوارئ غير ملغاة.');
        }

        // 2. التحقق من المبالغ المدفوعة والمسترجعة مسبقاً
        $totalPaid = (float) $emergency->payments()->where('amount', '>', 0)->sum('amount');
        $totalAlreadyRefunded = abs((float) $emergency->payments()->where('amount', '<', 0)->sum('amount'));
        $netRefundable = max(0, $totalPaid - $totalAlreadyRefunded);

        if ($netRefundable <= 0) {
            return redirect()->back()->with('error', 'لا يوجد رصيد مالي مسدد مستحق للاسترجاع لهذه الحالة.');
        }

        $httpRequest->validate([
            'payment_method' => 'required|in:cash,card',
            'notes' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $originalPayment = $emergency->payments()->where('amount', '>', 0)->latest()->first();
            $patientId = $emergency->patient_id ?? $originalPayment?->patient_id;

            $description = "استرجاع مالي للمريض: حالة طوارئ ملغاة #{$emergency->id}".
                ($originalPayment ? " (عن الوصل الأصلي #{$originalPayment->receipt_number})" : '');

            // إنشاء سند دفع سالب (Refund)
            $refundPayment = Payment::create([
                'patient_id' => $patientId,
                'cashier_id' => $user->id,
                'emergency_id' => $emergency->id,
                'receipt_number' => Payment::generateReceiptNumber(),
                'amount' => -$netRefundable,
                'total_amount' => -$netRefundable,
                'patient_share' => -$netRefundable,
                'insurance_share' => 0,
                'insurance_type' => 'none',
                'copay_percentage' => 0,
                'claim_status' => 'none',
                'payment_method' => $httpRequest->input('payment_method', 'cash'),
                'payment_type' => 'emergency',
                'description' => $description,
                'notes' => $httpRequest->input('notes', 'استرجاع نقدي لحالة طوارئ ملغاة'),
                'paid_at' => now(),
            ]);

            // إلغاء أي مطالبات ضمان معلقة على هذه الحالة
            $emergency->payments()->where('claim_status', 'pending')->update(['claim_status' => 'cancelled']);

            // تحديث حالة دفع الطوارئ
            $emergency->update([
                'payment_status' => 'refunded',
            ]);

            DB::commit();

            $successMsg = 'تم صرف واسترجاع مبلغ ('.number_format($netRefundable, 0)." د.ع) للمريض بنجاح، وتوليد سند الاسترجاع رقم #{$refundPayment->receipt_number}.";

            return redirect()->route('cashier.receipt', $refundPayment->id)
                ->with('success', $successMsg)
                ->with('payment_id', $refundPayment->id);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error processing emergency refund: '.$e->getMessage());

            return redirect()->back()->with('error', 'حدث خطأ أثناء معالجة الاسترجاع المالي: '.$e->getMessage());
        }
    }

    /**
     * معالجة استرجاع مبالغ طلبات الطوارئ الملغاة (فحوصات الأشعة أو تحاليل المختبر)
     */
    public function processEmergencyRequestRefund(Request $httpRequest, string $type, int $id)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('process emergency payments') && ! $user->can('process refunds') && ! $user->can('process payments') && ! $user->hasRole('cashier')))) {
            abort(403, 'غير مصرح لك بمعالجة استرجاع مبالغ الطوارئ');
        }

        if ($type === 'radiology') {
            $req = \App\Models\EmergencyRadiologyRequest::with(['emergency.patient', 'radiologyTypes', 'payment'])->find($id);
            $typeName = 'الأشعة والتصوير';
            $itemsList = $req ? $req->radiologyTypes->pluck('name')->join('، ') : '';
            $refundAmount = $req ? (float) $req->radiologyTypes->sum(fn ($t) => $t->base_price ?? $t->price ?? 0) : 0;
        } elseif ($type === 'lab') {
            $req = \App\Models\EmergencyLabRequest::with(['emergency.patient', 'labTests', 'payment'])->find($id);
            $typeName = 'تحاليل المختبر';
            $itemsList = $req ? $req->labTests->pluck('name')->join('، ') : '';
            $refundAmount = $req ? (float) $req->labTests->sum('price') : 0;
        } else {
            return redirect()->back()->with('error', 'نوع الفحص غير صالح');
        }

        if (! $req) {
            return redirect()->back()->with('error', 'طلب الفحص غير موجود');
        }

        if ($req->status !== 'cancelled') {
            return redirect()->back()->with('error', 'لا يمكن استرجاع المبلغ لأن الطلب غير ملغي.');
        }

        if ($req->payment_status === 'refunded') {
            return redirect()->back()->with('error', 'تم استرجاع مبلغ هذا الطلب مسبقاً.');
        }

        if (! $req->payment_id) {
            return redirect()->back()->with('error', 'هذا الطلب لم يتم تسديده مسبقاً.');
        }

        $httpRequest->validate([
            'payment_method' => 'required|in:cash,card',
            'notes' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $emergency = $req->emergency;
            $originalPayment = $req->payment ?? ($emergency ? $emergency->payments()->where('amount', '>', 0)->latest()->first() : null);
            $patientId = $emergency?->patient_id ?? $originalPayment?->patient_id;

            $description = "استرجاع مالي للمريض: طلب {$typeName} طوارئ ملغي #{$req->id} ({$itemsList})".
                ($originalPayment ? " (عن الوصل الأصلي #{$originalPayment->receipt_number})" : '');

            // إنشاء سند دفع سالب (Refund)
            $refundPayment = Payment::create([
                'patient_id' => $patientId,
                'cashier_id' => $user->id,
                'emergency_id' => $emergency?->id,
                'receipt_number' => Payment::generateReceiptNumber(),
                'amount' => -$refundAmount,
                'total_amount' => -$refundAmount,
                'patient_share' => -$refundAmount,
                'insurance_share' => 0,
                'insurance_type' => 'none',
                'copay_percentage' => 0,
                'claim_status' => 'none',
                'payment_method' => $httpRequest->input('payment_method', 'cash'),
                'payment_type' => 'emergency',
                'description' => $description,
                'notes' => $httpRequest->input('notes', 'استرجاع نقدي لفحص طوارئ ملغي'),
                'paid_at' => now(),
            ]);

            $req->update([
                'payment_status' => 'refunded',
                'notes' => trim(($req->notes ?? '')." | تم استرجاع المبلغ بسند #{$refundPayment->receipt_number}"),
            ]);

            DB::commit();

            $successMsg = 'تم صرف واسترجاع مبلغ ('.number_format($refundAmount, 0)." د.ع) للمريض بنجاح، وتوليد سند الاسترجاع رقم #{$refundPayment->receipt_number}.";

            return redirect()->route('cashier.receipt', $refundPayment->id)
                ->with('success', $successMsg)
                ->with('payment_id', $refundPayment->id);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error processing emergency request refund: '.$e->getMessage());

            return redirect()->back()->with('error', 'حدث خطأ أثناء معالجة الاسترجاع المالي: '.$e->getMessage());
        }
    }

    /**
     * تقرير كشف مدفوعات الكاشير وحركات الصندوق
     */
    public function paymentsReport(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view cashier reports'))) {
            abort(403, 'غير مصرح لك بعرض التقارير المالية وكشوفات الصندوق');
        }

        $range = $request->query('range');
        $paymentType = $request->query('payment_type');
        $paymentMethod = $request->query('payment_method');
        $insuranceType = $request->query('insurance_type');
        $cashierId = $request->query('cashier_id');
        $search = $request->query('search');

        // تحديد التواريخ بمرونة مع الحفاظ على الفلاتر أثناء التنقل بين الصفحات
        if ($range === 'all') {
            $fromDate = null;
            $toDate = null;
        } elseif ($range === 'today') {
            $fromDate = now()->startOfDay()->format('Y-m-d');
            $toDate = now()->endOfDay()->format('Y-m-d');
        } elseif ($range === 'yesterday') {
            $fromDate = now()->subDay()->startOfDay()->format('Y-m-d');
            $toDate = now()->subDay()->endOfDay()->format('Y-m-d');
        } elseif ($range === 'this_week') {
            $fromDate = now()->startOfWeek()->format('Y-m-d');
            $toDate = now()->format('Y-m-d');
        } elseif ($range === 'this_month') {
            $fromDate = now()->startOfMonth()->format('Y-m-d');
            $toDate = now()->format('Y-m-d');
        } else {
            // إذا كانت الزيارة الأولى تماماً (بدون أي معايير GET إطلاقاً ولا حتى page)
            if (! $request->has('from_date') && ! $request->has('to_date') && ! $request->has('search') && ! $request->has('payment_type') && ! $request->has('page') && ! $request->has('range')) {
                $fromDate = now()->startOfDay()->format('Y-m-d');
                $toDate = now()->endOfDay()->format('Y-m-d');
                $range = 'today';
            } else {
                $fromDate = $request->query('from_date');
                $toDate = $request->query('to_date');
            }
        }

        $query = \App\Models\Payment::with([
            'patient.user',
            'cashier',
            'appointment.doctor.user',
            'appointment.department',
            'emergency.patient.user',
            'emergency.emergencyPatient',
            'surgery.doctor.user',
            'request.visit.doctor.user',
        ]);

        if ($fromDate) {
            $query->whereDate('paid_at', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('paid_at', '<=', $toDate);
        }

        if ($paymentType) {
            $query->where('payment_type', $paymentType);
        }

        if ($paymentMethod) {
            $query->where('payment_method', $paymentMethod);
        }

        if ($insuranceType) {
            if ($insuranceType === 'insured') {
                $query->whereIn('insurance_type', ['moi', 'hi']);
            } else {
                $query->where('insurance_type', $insuranceType);
            }
        }

        $canViewAllCashiers = $user->hasRole(['admin', 'accountant', 'super_admin', 'casshieradmin', 'hospital_admin', 'admin-hsop'])
            || $user->can('void payment receipt');

        // كل مستخدم/كاشير يسحب سجله الخاص به تلقائياً (إلا إذا كان مديراً، محاسباً، كاشير إداري، أو يملك صلاحية الرقابة والإبطال)
        if (! $canViewAllCashiers) {
            $query->where('cashier_id', $user->id);
        } elseif ($cashierId) {
            $query->where('cashier_id', $cashierId);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('receipt_number', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('insurance_card_no', 'like', "%{$search}%")
                    ->orWhereHas('patient.user', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('emergency.emergencyPatient', function ($eq) use ($search) {
                        $eq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('emergency.patient.user', function ($epq) use ($search) {
                        $epq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        // جلب مدفوعات الخدج والحاضنات (NicuPayment) ودمجها في الكشف عند عرض الكل أو فلتر incubator
        $nicuPayments = collect();
        if (! $paymentType || $paymentType === 'incubator') {
            $nicuQuery = NicuPayment::with(['patient.user', 'cashier', 'reservation'])
                ->where('financial_status', 'paid');

            if ($fromDate) {
                $nicuQuery->whereDate('paid_at', '>=', $fromDate);
            }
            if ($toDate) {
                $nicuQuery->whereDate('paid_at', '<=', $toDate);
            }
            if ($paymentMethod) {
                $nicuQuery->where('payment_method', $paymentMethod);
            }
            if ($insuranceType) {
                if ($insuranceType === 'insured') {
                    $nicuQuery->whereHas('reservation', fn ($rq) => $rq->whereIn('insurance_type', ['moi', 'hi']));
                } elseif ($insuranceType === 'none') {
                    $nicuQuery->where(function ($nq) {
                        $nq->whereDoesntHave('reservation')
                            ->orWhereHas('reservation', fn ($rq) => $rq->whereNull('insurance_type')->orWhere('insurance_type', 'none')->orWhere('insurance_type', ''));
                    });
                } else {
                    $nicuQuery->whereHas('reservation', fn ($rq) => $rq->where('insurance_type', $insuranceType));
                }
            }
            if (! $canViewAllCashiers) {
                $nicuQuery->where('cashier_id', $user->id);
            } elseif ($cashierId) {
                $nicuQuery->where('cashier_id', $cashierId);
            }
            if ($search) {
                $nicuQuery->where(function ($nq) use ($search) {
                    $nq->where('receipt_number', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhereHas('patient.user', fn ($pq) => $pq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                        ->orWhereHas('reservation', fn ($rq) => $rq->where('baby_name', 'like', "%{$search}%")->orWhere('insurance_card_no', 'like', "%{$search}%"));
                });
            }

            $nicuPayments = $nicuQuery->get()->map(function (NicuPayment $np) {
                $isRefund = ($np->payment_type === NicuPayment::TYPE_REFUND);
                $netAmount = $isRefund ? -abs((float) $np->amount) : (float) $np->amount;
                $insType = $np->reservation?->insurance_type ?: 'none';
                $insName = match ($insType) {
                    'hi' => 'الضمان الصحي',
                    'moi' => 'تأمين الداخلية',
                    default => 'نقدي',
                };

                return (object) [
                    'id' => $np->id,
                    'is_nicu' => true,
                    'nicu_payment_id' => $np->id,
                    'receipt_number' => $np->receipt_number,
                    'paid_at' => $np->paid_at,
                    'created_at' => $np->created_at,
                    'patient' => $np->patient,
                    'patient_name' => $np->reservation?->baby_name ?: ($np->patient?->user?->name ?? 'مريض'),
                    'service_details_text' => $np->notes ?: $np->payment_type_name,
                    'emergency' => null,
                    'cashier' => $np->cashier,
                    'payment_type' => 'incubator',
                    'payment_type_name' => \App\Models\Payment::PAYMENT_TYPES['incubator'] ?? 'الخدج والحاضنات (NICU)',
                    'description' => $np->notes ?: $np->payment_type_name,
                    'insurance_type' => $insType,
                    'insurance_type_name' => $insName,
                    'insurance_card_no' => $np->reservation?->insurance_card_no,
                    'amount' => $netAmount,
                    'insurance_share' => 0.0,
                    'patient_share' => $netAmount,
                    'payment_method' => $np->payment_method ?: 'cash',
                    'payment_method_name' => NicuPayment::PAYMENT_METHODS[$np->payment_method] ?? 'نقدي (كاش)',
                    'cash_amount' => $np->payment_method === 'card' ? 0.0 : $netAmount,
                    'card_amount' => $np->payment_method === 'card' ? $netAmount : 0.0,
                ];
            });
        }

        // حساب الإحصائيات قبل التقسيم للصفحات
        $statsQuery = clone $query;
        $regularPayments = $statsQuery->get();
        $allPayments = $regularPayments->concat($nicuPayments);

        $totalAmount = $allPayments->sum('amount');
        $totalInsuranceShare = $allPayments->sum('insurance_share');
        $totalPatientShare = $allPayments->sum('patient_share');
        $totalCount = $allPayments->count();

        // إحصائيات حسب الأقسام
        $typeBreakdown = $allPayments->groupBy('payment_type')->map(function ($items, $type) {
            return [
                'count' => $items->count(),
                'total' => $items->sum('amount'),
                'label' => \App\Models\Payment::PAYMENT_TYPES[$type] ?? $type,
            ];
        });

        $cashiers = $canViewAllCashiers
            ? \App\Models\User::where(function ($q) {
                $q->whereHas('roles', function ($rq) {
                    $rq->whereIn('name', ['cashier', 'casshieradmin']);
                })->orWhereIn('role', ['cashier', 'casshieradmin']);
            })
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
            : collect();

        // إذا كان الطلب طباعة
        if ($request->query('print') == '1') {
            $payments = $allPayments->sortBy(function ($p) {
                $dt = $p->paid_at ?? $p->created_at;

                return $dt ? $dt->timestamp : 0;
            })->values();

            // 1. استعلام الاسترجاعات المالية الصادرة في نفس النطاق الزمني والكاشير
            // يقتصر حصراً على الاسترداد النقدي الفعلي للمريض (refund) ولا يشمل إبطال إعادة الفتح للتصحيح (rebill)
            $refundsQuery = \App\Models\Payment::with(['patient.user', 'cashier', 'voidedBy'])
                ->where('void_type', 'refund');

            if ($fromDate) {
                $refundsQuery->whereDate('voided_at', '>=', $fromDate);
            }
            if ($toDate) {
                $refundsQuery->whereDate('voided_at', '<=', $toDate);
            }
            if (! $canViewAllCashiers) {
                $refundsQuery->where(function ($q) use ($user) {
                    $q->where('voided_by', $user->id)
                        ->orWhere('cashier_id', $user->id);
                });
            } elseif ($cashierId) {
                $refundsQuery->where(function ($q) use ($cashierId) {
                    $q->where('voided_by', $cashierId)
                        ->orWhere('cashier_id', $cashierId);
                });
            }

            $refunds = $refundsQuery->orderBy('voided_at', 'asc')->get();
            $totalRefunds = (float) $refunds->sum('amount');

            // 2. حساب المبالغ الإلكترونية (بطاقة + حصة البطاقة في الدفع المركب)
            $electronicAmount = 0.0;
            $cashAmount = 0.0;
            foreach ($payments as $p) {
                if ($p->payment_method === 'card') {
                    $electronicAmount += (float) $p->amount;
                } elseif ($p->payment_method === 'split') {
                    $cardPart = (float) ($p->card_amount ?? 0);
                    $electronicAmount += $cardPart;
                    $cashAmount += (float) ($p->cash_amount ?? ($p->amount - $cardPart));
                } else {
                    $cashAmount += (float) $p->amount;
                }
            }

            // صافي النقد الفعلي في الصندوق
            $netCash = max(0, $cashAmount - $totalRefunds);

            // 3. تجميع الوصولات حسب الأقسام
            $groupedPayments = $payments->groupBy(function ($payment) {
                return $payment->payment_type_name ?: 'أخرى';
            });

            // اسم الكاشير المستعلم عنه
            $selectedCashier = $cashierId
                ? \App\Models\User::find($cashierId)
                : (! $canViewAllCashiers ? $user : null);

            return view('cashier.report-print', compact(
                'payments', 'groupedPayments', 'refunds', 'totalRefunds', 'electronicAmount', 'cashAmount', 'netCash',
                'selectedCashier',
                'totalAmount', 'totalInsuranceShare', 'totalPatientShare', 'totalCount', 'typeBreakdown',
                'fromDate', 'toDate', 'paymentType', 'paymentMethod', 'insuranceType', 'search', 'range', 'cashierId', 'cashiers', 'canViewAllCashiers'
            ));
        }

        $sortedPayments = $allPayments->sortByDesc(function ($p) {
            $dt = $p->paid_at ?? $p->created_at;

            return $dt ? $dt->timestamp : 0;
        })->values();

        $perPage = 25;
        $currentPage = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
        $payments = new \Illuminate\Pagination\LengthAwarePaginator(
            $sortedPayments->forPage($currentPage, $perPage)->values(),
            $sortedPayments->count(),
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('cashier.report', compact(
            'payments', 'totalAmount', 'totalInsuranceShare', 'totalPatientShare', 'totalCount', 'typeBreakdown',
            'fromDate', 'toDate', 'paymentType', 'paymentMethod', 'insuranceType', 'search', 'range', 'cashierId', 'cashiers', 'canViewAllCashiers'
        ));
    }

    /**
     * عرض واجهة كشوفات الحسابات
     */
    public function statements(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view account statements'))) {
            abort(403, 'غير مصرح لك بالوصول إلى كشوفات الحسابات');
        }

        $data = $this->buildStatementData($request);

        return view('cashier.statements', $data);
    }

    public function exportStatements(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view account statements'))) {
            abort(403, 'غير مصرح لك بتصدير كشوفات الحسابات');
        }

        $data = $this->buildStatementData($request);

        return Excel::download(
            new \App\Exports\CashierStatementsExport(
                $data['revenues'],
                $data['groupedRevenues'],
                $data['monthlyDoctorSummary'],
                $data['monthNames']
            ),
            'cashier_statements_'.now()->format('Ymd_His').'.xlsx'
        );
    }

    protected function buildStatementData(Request $request): array
    {
        $query = ConsultationRevenue::with(['doctor.user', 'appointment.patient.user', 'patient.user', 'serviceType'])
            ->where('movement_type', 'payment')
            ->whereHas('doctor', function ($q) {
                $q->where('type', 'consultant');
            })
            ->whereHas('appointment', function ($q) use ($request) {
                $q->where('payment_status', 'paid')
                    ->when($request->filled('from_date'), function ($q) use ($request) {
                        $q->whereDate('appointment_date', '>=', $request->from_date);
                    })
                    ->when($request->filled('to_date'), function ($q) use ($request) {
                        $q->whereDate('appointment_date', '<=', $request->to_date);
                    });
            });

        $revenues = $query->orderBy('paid_at', 'desc')->get();

        $groupedRevenues = ConsultationRevenue::selectRaw(
            'consultation_revenues.doctor_id as doctor_id, MIN(appointments.appointment_date) as first_appointment_date, COUNT(*) as examination_count, SUM(total_amount) as total_amount, SUM(doctor_share) as doctor_share, SUM(hospital_share) as hospital_share'
        )
            ->join('appointments', 'consultation_revenues.appointment_id', '=', 'appointments.id')
            ->where('consultation_revenues.movement_type', 'payment')
            ->where('appointments.payment_status', 'paid')
            ->whereHas('doctor', function ($q) {
                $q->where('type', 'consultant');
            })
            ->when($request->filled('from_date'), function ($q) use ($request) {
                $q->whereDate('appointments.appointment_date', '>=', $request->from_date);
            })
            ->when($request->filled('to_date'), function ($q) use ($request) {
                $q->whereDate('appointments.appointment_date', '<=', $request->to_date);
            })
            ->groupBy('consultation_revenues.doctor_id')
            ->with('doctor.user')
            ->orderByDesc('examination_count')
            ->get();

        $monthNames = [
            1 => 'يناير',
            2 => 'فبراير',
            3 => 'مارس',
            4 => 'أبريل',
            5 => 'مايو',
            6 => 'يونيو',
            7 => 'يوليو',
            8 => 'أغسطس',
            9 => 'سبتمبر',
            10 => 'أكتوبر',
            11 => 'نوفمبر',
            12 => 'ديسمبر',
        ];

        $monthExpression = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', appointments.appointment_date) AS INTEGER) as month_number"
            : 'MONTH(appointments.appointment_date) as month_number';

        $monthlyDoctorRevenues = ConsultationRevenue::selectRaw(
            "consultation_revenues.doctor_id, {$monthExpression}, COUNT(*) as examination_count"
        )
            ->join('appointments', 'consultation_revenues.appointment_id', '=', 'appointments.id')
            ->where('consultation_revenues.movement_type', 'payment')
            ->where('appointments.payment_status', 'paid')
            ->whereHas('doctor', function ($q) {
                $q->where('type', 'consultant');
            })
            ->when($request->filled('from_date'), function ($q) use ($request) {
                $q->whereDate('appointments.appointment_date', '>=', $request->from_date);
            })
            ->when($request->filled('to_date'), function ($q) use ($request) {
                $q->whereDate('appointments.appointment_date', '<=', $request->to_date);
            })
            ->groupBy('consultation_revenues.doctor_id', 'month_number')
            ->with('doctor.user')
            ->orderBy('consultation_revenues.doctor_id')
            ->orderBy('month_number')
            ->get();

        $monthlyDoctorSummary = $monthlyDoctorRevenues->groupBy('doctor_id')->map(function ($items) {
            $months = array_fill(1, 12, 0);
            $doctor = optional($items->first())->doctor;

            foreach ($items as $item) {
                $months[(int) $item->month_number] = (int) $item->examination_count;
            }

            $monthTrends = array_fill(1, 12, 'flat');
            $previousCount = null;
            foreach ($months as $month => $count) {
                if ($previousCount === null) {
                    $monthTrends[$month] = 'flat';
                } elseif ($count > $previousCount) {
                    $monthTrends[$month] = 'up';
                } elseif ($count < $previousCount) {
                    $monthTrends[$month] = 'down';
                } else {
                    $monthTrends[$month] = 'flat';
                }
                $previousCount = $count;
            }

            $firstMonthCount = 0;
            foreach ($months as $count) {
                if ($count > 0) {
                    $firstMonthCount = $count;
                    break;
                }
            }

            $lastMonthCount = 0;
            for ($month = 12; $month >= 1; $month--) {
                if ($months[$month] > 0) {
                    $lastMonthCount = $months[$month];
                    break;
                }
            }

            $percent = 0;
            if ($firstMonthCount > 0) {
                $percent = round((($lastMonthCount - $firstMonthCount) / $firstMonthCount) * 100, 2);
            } elseif ($lastMonthCount > 0) {
                $percent = 100;
            }

            return (object) [
                'doctor' => $doctor,
                'months' => $months,
                'month_trends' => $monthTrends,
                'total' => array_sum($months),
                'first_month_count' => $firstMonthCount,
                'last_month_count' => $lastMonthCount,
                'percent_change' => $percent,
            ];
        })->values();

        $monthlyTotals = array_fill(1, 12, 0);
        foreach ($monthlyDoctorSummary as $row) {
            foreach ($row->months as $month => $count) {
                $monthlyTotals[$month] += $count;
            }
        }

        $overallMonthlyExaminations = $monthlyDoctorSummary->sum('total');

        $totals = [
            'count' => $revenues->count(),
            'total_amount' => $revenues->sum('total_amount'),
            'total_doctor_share' => $revenues->sum('doctor_share'),
            'total_hospital_share' => $revenues->sum('hospital_share'),
            'grouped_count' => $groupedRevenues->count(),
            'grouped_total_amount' => $groupedRevenues->sum('total_amount'),
            'grouped_total_doctor_share' => $groupedRevenues->sum('doctor_share'),
            'grouped_total_hospital_share' => $groupedRevenues->sum('hospital_share'),
            'monthly_grouped_count' => $monthlyDoctorSummary->count(),
            'monthly_examination_count' => $overallMonthlyExaminations,
        ];

        return compact('revenues', 'groupedRevenues', 'monthlyDoctorSummary', 'monthlyTotals', 'monthNames', 'totals');
    }

    public function reconcileVoidedSurgeryPayments(?Surgery $targetSurgery = null): void
    {
        app(\App\Services\SurgeryBillingService::class)->reconcileVoidedSurgeryPayments($targetSurgery);
    }

    private function buildCashierDateTree($dateCounts): array
    {
        return app(\App\Services\SurgeryBillingService::class)->buildCashierDateTree($dateCounts);
    }

    /**
     * براءة الذمة والتخريج النهائي للطفل الخديج من الكاشير بعد تصفية الحساب
     */
    public function finalNicuDischarge(Request $request, IncubatorReservation $reservation)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']);
        $canDischarge = $isAdmin || ($user && (
            $user->can('discharge incubator reservations') ||
            $user->can('process cashier payments') ||
            $user->can('view cashier nicu') ||
            $user->hasRole(['cashier', 'cashier_manager', 'accountant', 'chief_accountant', 'hospital_manager'])
        ));

        if (! $canDischarge) {
            abort(403, 'غير مصرح لك بإجراء براءة الذمة وتخريج الخديج');
        }

        if ($reservation->status === IncubatorReservation::STATUS_DISCHARGED) {
            return redirect()->back()->with('info', 'تم إجراء براءة الذمة وتخريج هذا الطفل نهائياً مسبقاً.');
        }

        $billingService = app(\App\Services\NicuBillingService::class);
        $stayDetails = $billingService->calculateStayDetails($reservation);

        if (($stayDetails['net_balance'] ?? 0) > 0) {
            return redirect()->back()->with('error', '⛔ لا يمكن إتمام براءة الذمة لوجود رصيد مالي متبقي بذمة الحاضنة بمبلغ ('.number_format($stayDetails['net_balance']).' د.ع). يرجى استيفاء المبلغ كاملاً أولاً.');
        }

        $now = now();
        $reservation->update([
            'status' => IncubatorReservation::STATUS_DISCHARGED,
            'discharge_date' => $reservation->discharge_date ?: $now->toDateString(),
            'discharge_time' => $reservation->discharge_time ?: $now->format('H:i'),
            'final_discharged_at' => $now,
            'final_discharged_by' => $user->id,
            'total_cost' => $stayDetails['grand_total'],
        ]);

        if ($reservation->incubator && $reservation->incubator->status === \App\Models\Incubator::STATUS_OCCUPIED) {
            $reservation->incubator->update(['status' => \App\Models\Incubator::STATUS_AVAILABLE]);
        }

        if (class_exists(\App\Services\UserActivityLogger::class)) {
            \App\Services\UserActivityLogger::log(
                action: 'nicu_final_cashier_discharge',
                category: 'cashier',
                description: "تمت براءة الذمة والتخريج النهائي للطفل الخديج #{$reservation->id} ({$reservation->baby_name}) وإغلاق الملف مالياً.",
                subject: $reservation,
                isSensitive: false,
                properties: [
                    'discharged_at' => $now,
                    'discharged_by' => $user->id,
                ],
                user: $user
            );
        }

        return redirect()->back()->with('success', '🚪 تمت براءة الذمة والتخريج النهائي للطفل (#'.$reservation->id.' - '.$reservation->baby_name.') وأرشفة الإضبارة بنجاح.');
    }

    /**
     * عرض نموذج دفع خدمات الطوارئ
     */
    public function showEmergencyPaymentForm(Payment $payment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process emergency payments'))) {
            abort(403, 'غير مصرح لك بقبض رسوم الطوارئ');
        }

        // التحقق من أن الدفعة تخص خدمات طوارئ
        if ($payment->payment_type !== 'emergency' || $payment->appointment_id !== null) {
            return redirect()->route('cashier.index')
                ->with('warning', 'هذه الدفعة غير متاحة للدفع');
        }

        // إذا كانت الدفعة مسددة بالفعل، يتم التوجيه مباشرة إلى الوصل الرسمي
        if ($payment->paid_at !== null) {
            return redirect()->route('cashier.receipt', $payment)
                ->with('info', 'هذه الدفعة مسددة مسبقاً، تم فتح الوصل الرسمي');
        }

        // تحديث ومزامنة الفاتورة الموحدة وأجور الكشفية المباشرة للأطباء
        if ($payment->emergency) {
            $updatedPayment = app(\App\Http\Controllers\EmergencyController::class)->upsertUnifiedEmergencyPayment($payment->emergency);
            if ($updatedPayment) {
                $payment = $updatedPayment;
            }
        }

        $payment->load([
            'emergency.patient.user',
            'emergency.patient.healthInsuranceCategory',
            'emergency.services',
            'emergency.labRequests.labTests',
            'emergency.radiologyRequests.radiologyTypes',
            'emergency.appointments.doctor.user',
            'emergency.appointments.department',
            'appointment.doctor.user',
        ]);

        return view('cashier.emergency-payment-form', compact('payment'));
    }

    /**
     * معالجة دفع خدمات الطوارئ
     */
    public function processEmergencyPayment(Request $request, Payment $payment)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process emergency payments'))) {
            abort(403, 'غير مصرح لك بقبض رسوم الطوارئ');
        }

        $request->validate([
            'payment_method' => 'required|in:cash,card,insurance',
            'amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        // التحقق من أن الدفعة تخص خدمات طوارئ ولم يتم دفعها بعد
        if ($payment->payment_type !== 'emergency' || $payment->paid_at !== null || $payment->appointment_id !== null) {
            return redirect()->route('cashier.index')
                ->with('warning', 'هذه الدفعة غير متاحة للدفع');
        }

        // تحديث ومزامنة الفاتورة الموحدة وأجور الكشفية المباشرة للأطباء قبل التحقق
        if ($payment->emergency) {
            $updatedPayment = app(\App\Http\Controllers\EmergencyController::class)->upsertUnifiedEmergencyPayment($payment->emergency);
            if ($updatedPayment) {
                $payment = $updatedPayment;
            }
        }

        $itemActions = (array) $request->input('item_actions', []);
        $itemCustomPrices = (array) $request->input('item_custom_prices', []);
        $itemReasons = (array) $request->input('item_reasons', []);

        // التحقق من عدم وجود استشارات طبية معلقة غير مسعرة للطبيب حصراً للبنود المشمولة بالتسديد
        if ($payment->emergency) {
            $unpricedConsultations = $payment->emergency->appointments()
                ->where('payment_status', 'pending')
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) {
                    $q->whereNull('consultation_fee')->orWhere('consultation_fee', '<=', 0);
                })
                ->with('doctor.user')
                ->get();

            $unpricedToPay = $unpricedConsultations->filter(function ($a) use ($itemActions, $itemCustomPrices) {
                $action = $itemActions['appointment_'.$a->id] ?? 'pay';
                if ($action !== 'pay') {
                    return false;
                }
                $customPrice = isset($itemCustomPrices['appointment_'.$a->id]) ? (float) $itemCustomPrices['appointment_'.$a->id] : 0;

                return $customPrice <= 0;
            });

            if ($unpricedToPay->isNotEmpty()) {
                $docNames = $unpricedToPay->map(fn ($a) => $a->doctor?->user?->name ?? 'طبيب غير محدد')->implode('، ');

                return redirect()->back()->with('error', "لا يمكن إتمام التسديد في الكاشير لوجود استشارة طبية غير مسعرة للطبيب ({$docNames}). يرجى تحديد «سعر الكشفية المباشرة» في ملف الطبيب أو إدخال السعر في جدول الفاتورة أولاً.");
            }
        }

        DB::beginTransaction();

        try {
            $payment->loadMissing([
                'emergency.services',
                'emergency.labRequests.labTests',
                'emergency.radiologyRequests.radiologyTypes',
                'emergency.appointments',
            ]);

            $patient = $payment->patient ?? optional($payment->emergency)->patient;
            $insuranceType = $request->input('insurance_type', $payment->insurance_type ?? $patient->insurance_type ?? 'none');

            // جلب نسبة التحمل الرسمية لفئة المريض تلقائياً وحمايتها
            $copayPercentage = ($insuranceType === 'hi' && $patient)
                ? (float) $patient->getCopayPercentageFor('emergency')
                : (float) $request->input('copay_percentage', $payment->copay_percentage ?? $patient->copay_percentage ?? 0);

            $cardNo = $request->input('insurance_card_no', $payment->insurance_card_no ?? $patient->insurance_card_no ?? $patient->insurance_booklet_number ?? null);

            $hasPaidItems = false;
            $paidTotalApproved = 0.0;
            $paidPatientShare = 0.0;
            $paidInsuranceShare = 0.0;

            // 1. معالجة خدمات الطوارئ
            $unpaidServicePivots = \DB::table('emergency_emergency_service')
                ->where('emergency_id', $payment->emergency_id)
                ->where(function ($q) use ($payment) {
                    $q->whereNull('payment_id')->orWhere('payment_id', $payment->id);
                })
                ->get();

            $hasEmergencyAppointments = $payment->emergency->appointments->where('status', '!=', 'cancelled')->isNotEmpty();

            foreach ($unpaidServicePivots as $pivotRow) {
                $svc = \App\Models\EmergencyService::find($pivotRow->emergency_service_id);
                if (! $svc) {
                    continue;
                }
                // استبعاد خدمة الاستشارة العامة إذا كان هناك استشاري
                if ($hasEmergencyAppointments && ($svc->id == 115 || str_contains($svc->name, 'استشارة'))) {
                    continue;
                }

                $key = 'service_'.$svc->id;
                $action = $itemActions[$key] ?? 'pay';
                $qty = max(1, (int) ($pivotRow->quantity ?? 1));

                if ($action === 'cancel') {
                    \DB::table('emergency_emergency_service')->where('id', $pivotRow->id)->delete();
                } elseif ($action === 'postpone') {
                    \DB::table('emergency_emergency_service')->where('id', $pivotRow->id)->update(['payment_id' => null]);
                } else {
                    $hasPaidItems = true;
                    \DB::table('emergency_emergency_service')->where('id', $pivotRow->id)->update(['payment_id' => $payment->id]);

                    $pricing = $svc->calculateInsurancePricing($insuranceType, $copayPercentage);
                    $unitPrice = isset($itemCustomPrices[$key]) ? (float) $itemCustomPrices[$key] : (float) $pricing['approved_price'];
                    $lineTotal = round($unitPrice * $qty, 2);

                    if ($insuranceType !== 'none' && $pricing['is_covered']) {
                        $linePatient = round($lineTotal * ($copayPercentage / 100.0), 2);
                        $lineInsurance = max(0, $lineTotal - $linePatient);
                    } else {
                        $linePatient = $lineTotal;
                        $lineInsurance = 0.0;
                    }

                    $paidTotalApproved += $lineTotal;
                    $paidPatientShare += $linePatient;
                    $paidInsuranceShare += $lineInsurance;
                }
            }

            // 2. معالجة طلبات المختبر
            if ($payment->emergency && $payment->emergency->labRequests) {
                $applicableLabRequests = $payment->emergency->labRequests->filter(function ($lr) use ($payment) {
                    return is_null($lr->payment_id) || $lr->payment_id == $payment->id;
                });

                $labCopay = ($insuranceType === 'hi' && $patient) ? (float) $patient->getCopayPercentageFor('lab') : $copayPercentage;

                foreach ($applicableLabRequests as $lr) {
                    $tests = $lr->labTests;
                    $reqHasPay = false;
                    $reqAllCancel = true;

                    foreach ($tests as $test) {
                        $key = 'lab_'.$test->id;
                        $action = $itemActions[$key] ?? 'pay';

                        if ($action === 'pay') {
                            $reqHasPay = true;
                            $reqAllCancel = false;
                            $hasPaidItems = true;

                            $pricing = $test->calculateInsurancePricing($insuranceType, $labCopay);
                            $unitPrice = isset($itemCustomPrices[$key]) ? (float) $itemCustomPrices[$key] : (float) $pricing['approved_price'];

                            if ($insuranceType !== 'none' && $pricing['is_covered']) {
                                $linePatient = round($unitPrice * ($labCopay / 100.0), 2);
                                $lineInsurance = max(0, $unitPrice - $linePatient);
                            } else {
                                $linePatient = $unitPrice;
                                $lineInsurance = 0.0;
                            }

                            $paidTotalApproved += $unitPrice;
                            $paidPatientShare += $linePatient;
                            $paidInsuranceShare += $lineInsurance;
                        } elseif ($action === 'postpone') {
                            $reqAllCancel = false;
                        }
                    }

                    if ($reqAllCancel) {
                        $lr->update([
                            'status' => 'cancelled',
                            'payment_status' => 'cancelled',
                            'payment_id' => null,
                            'notes' => trim(($lr->notes ?? '').' (إلغاء عند الكاشير بطلب المريض)'),
                        ]);
                    } elseif ($reqHasPay) {
                        $lr->update([
                            'payment_status' => 'paid',
                            'payment_id' => $payment->id,
                        ]);
                    } else {
                        $lr->update([
                            'payment_status' => 'pending',
                            'payment_id' => null,
                        ]);
                    }
                }
            }

            // 3. معالجة طلبات الأشعة
            if ($payment->emergency && $payment->emergency->radiologyRequests) {
                $applicableRadRequests = $payment->emergency->radiologyRequests->filter(function ($rr) use ($payment) {
                    return is_null($rr->payment_id) || $rr->payment_id == $payment->id;
                });

                $radCopay = ($insuranceType === 'hi' && $patient) ? (float) $patient->getCopayPercentageFor('radiology') : $copayPercentage;

                foreach ($applicableRadRequests as $rr) {
                    $types = $rr->radiologyTypes;
                    $reqHasPay = false;
                    $reqAllCancel = true;

                    foreach ($types as $rad) {
                        $key = 'radiology_'.$rad->id;
                        $action = $itemActions[$key] ?? 'pay';

                        if ($action === 'pay') {
                            $reqHasPay = true;
                            $reqAllCancel = false;
                            $hasPaidItems = true;

                            $pricing = $rad->calculateInsurancePricing($insuranceType, $radCopay);
                            $unitPrice = isset($itemCustomPrices[$key]) ? (float) $itemCustomPrices[$key] : (float) $pricing['approved_price'];

                            if ($insuranceType !== 'none' && $pricing['is_covered']) {
                                $linePatient = round($unitPrice * ($radCopay / 100.0), 2);
                                $lineInsurance = max(0, $unitPrice - $linePatient);
                            } else {
                                $linePatient = $unitPrice;
                                $lineInsurance = 0.0;
                            }

                            $paidTotalApproved += $unitPrice;
                            $paidPatientShare += $linePatient;
                            $paidInsuranceShare += $lineInsurance;
                        } elseif ($action === 'postpone') {
                            $reqAllCancel = false;
                        }
                    }

                    if ($reqAllCancel) {
                        $rr->update([
                            'status' => 'cancelled',
                            'payment_status' => 'cancelled',
                            'payment_id' => null,
                            'notes' => trim(($rr->notes ?? '').' (إلغاء عند الكاشير بطلب المريض)'),
                        ]);
                    } elseif ($reqHasPay) {
                        $rr->update([
                            'payment_status' => 'paid',
                            'payment_id' => $payment->id,
                        ]);
                    } else {
                        $rr->update([
                            'payment_status' => 'pending',
                            'payment_id' => null,
                        ]);
                    }
                }
            }

            // 4. معالجة استشارات الأطباء
            $emergencyAppointments = $payment->emergency->appointments()
                ->where('payment_status', 'pending')
                ->where('status', '!=', 'cancelled')
                ->get();

            foreach ($emergencyAppointments as $appointment) {
                $key = 'appointment_'.$appointment->id;
                $action = $itemActions[$key] ?? 'pay';

                if ($action === 'cancel') {
                    $appointment->update([
                        'status' => 'cancelled',
                        'payment_status' => 'cancelled',
                        'payment_id' => null,
                        'notes' => trim(($appointment->notes ?? '').' (إلغاء الاستشارة عند الكاشير بطلب المريض)'),
                    ]);
                } elseif ($action === 'postpone') {
                    $appointment->update([
                        'payment_status' => 'pending',
                        'payment_id' => null,
                    ]);
                } else {
                    $hasPaidItems = true;
                    $fee = isset($itemCustomPrices[$key]) ? (float) $itemCustomPrices[$key] : (float) ($appointment->consultation_fee ?? 0);
                    if ($fee <= 0 && $appointment->doctor && (float) $appointment->doctor->direct_consultation_fee > 0) {
                        $fee = (float) $appointment->doctor->direct_consultation_fee;
                    }

                    $appointment->update([
                        'consultation_fee' => $fee,
                        'payment_status' => 'paid',
                        'payment_id' => $payment->id,
                    ]);

                    $paidTotalApproved += $fee;
                    $paidPatientShare += $fee; // الاستشارات خارج الضمان 100% نقداً على المريض

                    if ($appointment->doctor_id) {
                        $doctorShare = $fee;
                        $hospitalShare = 0.0;
                        $percentage = 100.0;

                        \App\Models\ConsultationRevenue::updateOrCreate(
                            [
                                'appointment_id' => $appointment->id,
                            ],
                            [
                                'payment_id' => $payment->id,
                                'receipt_number' => $payment->receipt_number ?: Payment::generateReceiptNumber(),
                                'payment_method' => $request->payment_method ?? 'cash',
                                'payment_type' => 'emergency_consultation',
                                'cashier_id' => $user->id,
                                'patient_id' => $appointment->patient_id,
                                'doctor_id' => $appointment->doctor_id,
                                'department_id' => $appointment->department_id,
                                'service_type_id' => null,
                                'examination_count' => 1,
                                'total_amount' => $fee,
                                'doctor_share' => $doctorShare,
                                'hospital_share' => $hospitalShare,
                                'doctor_percentage' => $percentage,
                                'movement_type' => 'payment',
                                'revenue_date' => now()->toDateString(),
                                'paid_at' => now(),
                                'notes' => 'استشارة طوارئ لحالة #'.$payment->emergency_id.($appointment->reason ? ' ('.$appointment->reason.')' : ''),
                                'transaction_reference' => $payment->receipt_number,
                            ]
                        );

                        \App\Models\DoctorDue::updateOrCreate(
                            [
                                'doctor_id' => $appointment->doctor_id,
                                'payment_id' => $payment->id,
                            ],
                            [
                                'amount' => $doctorShare,
                                'status' => 'pending',
                                'notes' => 'مستحقات استشارة طوارئ لحالة #'.$payment->emergency_id.' (إيصال '.$payment->receipt_number.')',
                            ]
                        );

                        $doctorAccount = \App\Models\DoctorFinancialAccount::firstOrCreate(
                            ['doctor_id' => $appointment->doctor_id],
                            ['balance' => 0, 'total_earned' => 0, 'total_paid' => 0]
                        );
                        $totalEarned = (float) \App\Models\DoctorDue::where('doctor_id', $appointment->doctor_id)->sum('amount');
                        $totalPaid = (float) ($doctorAccount->total_paid ?? 0);
                        $doctorAccount->total_earned = $totalEarned;
                        $doctorAccount->balance = round($totalEarned - $totalPaid, 2);
                        $doctorAccount->last_paid_at = now();
                        $doctorAccount->save();
                    }
                }
            }

            // 5. معالجة رسوم المتابعة
            if ($payment->emergency && $payment->emergency->doctor_follow_up_fee > 0 && ! $payment->emergency->follow_up_payment_id) {
                $key = 'follow_up_'.$payment->emergency->id;
                $action = $itemActions[$key] ?? 'pay';

                if ($action === 'cancel') {
                    $payment->emergency->update([
                        'doctor_follow_up_fee' => 0,
                        'follow_up_payment_id' => null,
                    ]);
                } elseif ($action === 'postpone') {
                    $payment->emergency->update([
                        'follow_up_payment_id' => null,
                    ]);
                } else {
                    $hasPaidItems = true;
                    $fFee = isset($itemCustomPrices[$key]) ? (float) $itemCustomPrices[$key] : (float) $payment->emergency->doctor_follow_up_fee;
                    $payment->emergency->update([
                        'doctor_follow_up_fee' => $fFee,
                        'follow_up_payment_id' => $payment->id,
                    ]);

                    $fPatient = ($insuranceType !== 'none') ? round($fFee * ($copayPercentage / 100.0), 2) : $fFee;
                    $fIns = round($fFee - $fPatient, 2);

                    $paidTotalApproved += $fFee;
                    $paidPatientShare += $fPatient;
                    $paidInsuranceShare += $fIns;
                }
            }

            // فحص حالة عدم تسديد أي بند (تأجيل أو إلغاء كامل)
            if (! $hasPaidItems) {
                $payment->delete();

                $hasPendingServices = \DB::table('emergency_emergency_service')
                    ->where('emergency_id', $payment->emergency_id)
                    ->whereNull('payment_id')
                    ->exists();
                $hasPendingLabs = \DB::table('emergency_lab_requests')
                    ->where('emergency_id', $payment->emergency_id)
                    ->where('status', '!=', 'cancelled')
                    ->whereNull('payment_id')
                    ->exists();
                $hasPendingRad = \DB::table('emergency_radiology_requests')
                    ->where('emergency_id', $payment->emergency_id)
                    ->where('status', '!=', 'cancelled')
                    ->whereNull('payment_id')
                    ->exists();
                $hasPendingAppts = $payment->emergency->appointments()
                    ->where('payment_status', 'pending')
                    ->where('status', '!=', 'cancelled')
                    ->exists();

                $emergencyPaymentStatus = ($hasPendingServices || $hasPendingLabs || $hasPendingRad || $hasPendingAppts || ($payment->emergency->doctor_follow_up_fee > 0 && ! $payment->emergency->follow_up_payment_id))
                    ? 'pending'
                    : 'paid';

                $payment->emergency->update([
                    'payment_status' => $emergencyPaymentStatus,
                ]);

                if ($emergencyPaymentStatus === 'pending') {
                    app(\App\Http\Controllers\EmergencyController::class)->upsertUnifiedEmergencyPayment($payment->emergency);
                }

                DB::commit();

                return redirect()->route('cashier.index')
                    ->with('success', 'تم حفظ إجراءات تأجيل وإلغاء خدمات الطوارئ بنجاح دون تحصيل مالي.');
            }

            // في حال وجود بنود مسددة، حساب الخصم المالي للبنود المسددة فقط
            $discountPercentage = 0.00;
            $discountAmount = 0.00;
            $discountReason = null;
            $discountBy = null;

            if ($insuranceType === 'none') {
                $discountScope = $request->input('discount_scope', 'overall');

                if ($discountScope === 'per_item') {
                    $itemDiscounts = (array) $request->input('item_discounts', []);
                    $totalItemDiscounts = 0.0;
                    $itemSummaries = [];

                    // 1. خدمات الطوارئ المسددة
                    foreach ($unpaidServicePivots as $pivotRow) {
                        $svc = \App\Models\EmergencyService::find($pivotRow->emergency_service_id);
                        if (! $svc) {
                            continue;
                        }
                        $key = 'service_'.$svc->id;
                        if (($itemActions[$key] ?? 'pay') === 'pay') {
                            $discPct = (float) ($itemDiscounts[$key] ?? 0);
                            if ($discPct > 0) {
                                $discPct = min(100, max(0, $discPct));
                                $qty = max(1, (int) ($pivotRow->quantity ?? 1));
                                $unitPrice = isset($itemCustomPrices[$key]) ? (float) $itemCustomPrices[$key] : (float) $svc->price;
                                $basePrice = $unitPrice * $qty;
                                $disVal = round($basePrice * ($discPct / 100.0), 2);
                                $totalItemDiscounts += $disVal;
                                $itemSummaries[] = "{$svc->name} (خصم {$discPct}%)";
                            }
                        }
                    }

                    // 2. تحاليل المختبر المسددة
                    if ($payment->emergency && $payment->emergency->labRequests) {
                        foreach ($payment->emergency->labRequests as $lr) {
                            foreach ($lr->labTests as $test) {
                                $key = 'lab_'.$test->id;
                                if (($itemActions[$key] ?? 'pay') === 'pay') {
                                    $discPct = (float) ($itemDiscounts[$key] ?? 0);
                                    if ($discPct > 0) {
                                        $discPct = min(100, max(0, $discPct));
                                        $unitPrice = isset($itemCustomPrices[$key]) ? (float) $itemCustomPrices[$key] : (float) $test->getRegularPrice();
                                        $disVal = round($unitPrice * ($discPct / 100.0), 2);
                                        $totalItemDiscounts += $disVal;
                                        $itemSummaries[] = "{$test->name} (خصم {$discPct}%)";
                                    }
                                }
                            }
                        }
                    }

                    // 3. أشعة مسددة
                    if ($payment->emergency && $payment->emergency->radiologyRequests) {
                        foreach ($payment->emergency->radiologyRequests as $rr) {
                            foreach ($rr->radiologyTypes as $rad) {
                                $key = 'radiology_'.$rad->id;
                                if (($itemActions[$key] ?? 'pay') === 'pay') {
                                    $discPct = (float) ($itemDiscounts[$key] ?? 0);
                                    if ($discPct > 0) {
                                        $discPct = min(100, max(0, $discPct));
                                        $unitPrice = isset($itemCustomPrices[$key]) ? (float) $itemCustomPrices[$key] : (float) $rad->getRegularPrice();
                                        $disVal = round($unitPrice * ($discPct / 100.0), 2);
                                        $totalItemDiscounts += $disVal;
                                        $itemSummaries[] = "{$rad->name} (خصم {$discPct}%)";
                                    }
                                }
                            }
                        }
                    }

                    // 4. استشارة مسددة
                    foreach ($emergencyAppointments as $ap) {
                        $key = 'appointment_'.$ap->id;
                        if (($itemActions[$key] ?? 'pay') === 'pay') {
                            $discPct = (float) ($itemDiscounts[$key] ?? 0);
                            if ($discPct > 0) {
                                $discPct = min(100, max(0, $discPct));
                                $fee = isset($itemCustomPrices[$key]) ? (float) $itemCustomPrices[$key] : (float) ($ap->consultation_fee ?? 0);
                                $disVal = round($fee * ($discPct / 100.0), 2);
                                $totalItemDiscounts += $disVal;
                                $itemSummaries[] = "استشارة طبية (خصم {$discPct}%)";
                            }
                        }
                    }

                    if ($totalItemDiscounts > 0) {
                        $discountAmount = min($paidPatientShare, round($totalItemDiscounts, 2));
                        $discountPercentage = $paidPatientShare > 0 ? round(($discountAmount / $paidPatientShare) * 100, 2) : 0;
                        $customReason = trim($request->input('discount_reason') ?: 'خصم تفصيلي للخدمات');
                        $discountReason = ! empty($itemSummaries) ? "{$customReason} [".implode('، ', $itemSummaries).']' : $customReason;
                        $discountBy = $user->id;
                    }
                } else {
                    $rawDiscountPerc = (float) $request->input('discount_percentage', 0);
                    if ($rawDiscountPerc > 0 && $rawDiscountPerc <= 100) {
                        $discountPercentage = $rawDiscountPerc;
                        $discountAmount = round($paidPatientShare * ($discountPercentage / 100.0), 2);
                        $discountReason = trim($request->input('discount_reason') ?: 'خصم إدارة');
                        $discountBy = $user->id;
                    }
                }
            }

            $patientPaidAmount = max(0, $paidPatientShare - $discountAmount);
            $claimStatus = ($paidInsuranceShare > 0) ? 'pending' : 'none';

            // تحديث سجل الدفعة
            $payment->update([
                'payment_method' => $request->payment_method,
                'amount' => $patientPaidAmount,
                'total_amount' => $paidTotalApproved,
                'patient_share' => $paidPatientShare,
                'insurance_share' => $paidInsuranceShare,
                'discount_percentage' => $discountPercentage,
                'discount_amount' => $discountAmount,
                'discount_reason' => $discountReason,
                'discount_by' => $discountBy,
                'insurance_type' => $insuranceType,
                'insurance_card_no' => $cardNo,
                'copay_percentage' => ($insuranceType !== 'none') ? $copayPercentage : 0,
                'claim_status' => $claimStatus,
                'paid_at' => now(),
                'cashier_id' => $user->id,
                'receipt_number' => $payment->receipt_number ?: Payment::generateReceiptNumber(),
                'notes' => $request->notes,
            ]);

            // التحقق مما إذا كانت هناك خدمات طوارئ متبقية غير مسددة
            $hasRemainingServices = \DB::table('emergency_emergency_service')
                ->where('emergency_id', $payment->emergency_id)
                ->whereNull('payment_id')
                ->exists();
            $hasRemainingLabs = \DB::table('emergency_lab_requests')
                ->where('emergency_id', $payment->emergency_id)
                ->where('status', '!=', 'cancelled')
                ->whereNull('payment_id')
                ->exists();
            $hasRemainingRad = \DB::table('emergency_radiology_requests')
                ->where('emergency_id', $payment->emergency_id)
                ->where('status', '!=', 'cancelled')
                ->whereNull('payment_id')
                ->exists();
            $hasRemainingAppts = $payment->emergency->appointments()
                ->where('payment_status', 'pending')
                ->where('status', '!=', 'cancelled')
                ->exists();

            $finalPaymentStatus = ($hasRemainingServices || $hasRemainingLabs || $hasRemainingRad || $hasRemainingAppts || ($payment->emergency->doctor_follow_up_fee > 0 && ! $payment->emergency->follow_up_payment_id))
                ? 'pending'
                : 'paid';

            $payment->emergency->update([
                'payment_status' => $finalPaymentStatus,
            ]);

            // إذا بقيت خدمات مؤجلة، توليد إشعار دفع جديد للخدمات المتبقية
            if ($finalPaymentStatus === 'pending') {
                $emergencyFresh = $payment->emergency->fresh();
                if ($emergencyFresh) {
                    app(\App\Http\Controllers\EmergencyController::class)->upsertUnifiedEmergencyPayment($emergencyFresh);
                }
            }

            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)->recordPaymentReceipt($payment, $user->id);
            } catch (\Throwable $e) {
                \Log::warning('Financial routing error for emergency payment #'.$payment->id.': '.$e->getMessage());
            }

            DB::commit();

            return redirect()->route('cashier.receipt', $payment)
                ->with('success', 'تم تسديد خدمات الطوارئ بنجاح! رقم الإيصال: '.$payment->receipt_number);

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
     * عرض الحركات المالية لقسم الطوارئ
     */
    public function emergencyFinancialMovements(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view emergency financial movements'))) {
            abort(403, 'غير مصرح لك بالوصول إلى الحركات المالية للطوارئ');
        }

        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');
        $paymentMethod = $request->query('payment_method');

        $query = Payment::with(['emergency.patient.user', 'emergency.emergencyPatient', 'patient.user', 'cashier'])
            ->where('payment_type', 'emergency')
            ->whereNotNull('paid_at');

        if ($fromDate) {
            $query->whereDate('paid_at', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('paid_at', '<=', $toDate);
        }

        if ($paymentMethod) {
            $query->where('payment_method', $paymentMethod);
        }

        $totalsQuery = clone $query;
        $totalReceived = (clone $totalsQuery)->where('amount', '>=', 0)->sum('amount');
        $totalRefunded = abs((clone $totalsQuery)->where('amount', '<', 0)->sum('amount'));
        $netTotal = (clone $totalsQuery)->sum('amount');

        $payments = $query->orderBy('paid_at', 'desc')->paginate(25);

        return view('cashier.emergency-movements', compact(
            'payments',
            'totalReceived',
            'totalRefunded',
            'netTotal',
            'fromDate',
            'toDate',
            'paymentMethod'
        ));
    }

    /**
     * كشوفات حسابات الطوارئ بالتفصيل
     */
    private function authorizeEmergencyStatements(): void
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view emergency statements'))) {
            abort(403, 'غير مصرح لك بالوصول إلى كشوفات حسابات الطوارئ');
        }
    }

    private function buildEmergencyStatementsCore(Request $request): array
    {
        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');

        $query = \App\Models\Payment::with(['emergency.patient.user', 'emergency.emergencyPatient', 'patient.user', 'cashier'])
            ->where('payment_type', 'emergency')
            ->whereNotNull('paid_at');

        if ($fromDate) {
            $query->whereDate('paid_at', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('paid_at', '<=', $toDate);
        }

        $payments = $query->orderBy('paid_at', 'desc')->get();

        $totalServices = 0;
        $totalLabs = 0;
        $totalRadiology = 0;
        $totalFollowUps = 0;
        $totalCollected = 0;

        $statements = [];

        foreach ($payments as $payment) {
            $servicesSum = 0;
            $labsSum = 0;
            $radiologySum = 0;
            $followUpSum = 0;
            $serviceNames = '';
            $labNames = '';
            $radiologyNames = '';

            if ($payment->emergency) {
                $serviceRows = \DB::table('emergency_emergency_service')
                    ->join('emergency_services', 'emergency_emergency_service.emergency_service_id', '=', 'emergency_services.id')
                    ->where('emergency_emergency_service.payment_id', $payment->id)
                    ->select('emergency_services.name', 'emergency_services.price', 'emergency_emergency_service.quantity')
                    ->get();
                $servicesSum = (float) $serviceRows->sum(fn ($r) => (float) $r->price * max(1, (int) ($r->quantity ?? 1)));
                $serviceNames = $serviceRows->map(function ($r) {
                    $qty = max(1, (int) ($r->quantity ?? 1));

                    return $qty > 1 ? "{$r->name} (×{$qty})" : $r->name;
                })->implode('، ');

                $labRequestIds = \DB::table('emergency_lab_requests')
                    ->where('payment_id', $payment->id)
                    ->pluck('id');
                if ($labRequestIds->isNotEmpty()) {
                    $labRows = \DB::table('emergency_lab_request_tests')
                        ->join('lab_tests', 'emergency_lab_request_tests.lab_test_id', '=', 'lab_tests.id')
                        ->whereIn('emergency_lab_request_tests.emergency_lab_request_id', $labRequestIds)
                        ->select('lab_tests.name', 'lab_tests.price')
                        ->get();
                    $labsSum = (float) $labRows->sum('price');
                    $labNames = $labRows->pluck('name')->implode('، ');
                }

                $radiologyRequestIds = \DB::table('emergency_radiology_requests')
                    ->where('payment_id', $payment->id)
                    ->pluck('id');
                if ($radiologyRequestIds->isNotEmpty()) {
                    $radRows = \DB::table('emergency_radiology_request_types')
                        ->join('radiology_types', 'emergency_radiology_request_types.radiology_type_id', '=', 'radiology_types.id')
                        ->whereIn('emergency_radiology_request_types.emergency_radiology_request_id', $radiologyRequestIds)
                        ->select('radiology_types.name', 'radiology_types.base_price')
                        ->get();
                    $radiologySum = (float) $radRows->sum('base_price');
                    $radiologyNames = $radRows->pluck('name')->implode('، ');
                }

                if ($payment->emergency->follow_up_payment_id == $payment->id) {
                    $followUpSum = (float) $payment->emergency->doctor_follow_up_fee;
                }
            }

            $catalogSum = (float) ($servicesSum + $labsSum + $radiologySum + $followUpSum);
            $actualCollected = (float) $payment->amount;
            if ($catalogSum > 0 && abs($catalogSum - $actualCollected) > 0.01) {
                $ratio = $actualCollected / $catalogSum;
                $parts = [
                    'services' => round($servicesSum * $ratio, 0),
                    'labs' => round($labsSum * $ratio, 0),
                    'radiology' => round($radiologySum * $ratio, 0),
                    'follow_up' => round($followUpSum * $ratio, 0),
                ];
                $diff = round($actualCollected, 0) - array_sum($parts);
                if ($diff != 0.0) {
                    $maxKey = array_keys($parts, max($parts))[0];
                    $parts[$maxKey] += $diff;
                }
                $servicesSum = $parts['services'];
                $labsSum = $parts['labs'];
                $radiologySum = $parts['radiology'];
                $followUpSum = $parts['follow_up'];
            }

            $totalServices += $servicesSum;
            $totalLabs += $labsSum;
            $totalRadiology += $radiologySum;
            $totalFollowUps += $followUpSum;
            $totalCollected += $payment->amount;

            $insRaw = strtolower((string) ($payment->insurance_type ?: ($payment->emergency?->insurance_type ?? $payment->emergency?->patient?->insurance_type ?? $payment->patient?->insurance_type ?? 'none')));
            $coverageCode = in_array($insRaw, ['hi', 'health_insurance'], true)
                ? 'hi'
                : (in_array($insRaw, ['moi', 'police'], true) ? 'moi' : 'cash');
            $coverageLabel = match ($coverageCode) {
                'hi' => 'ضمان صحي',
                'moi' => 'داخلية',
                default => 'نقدي (كاش)',
            };

            $statements[] = [
                'payment' => $payment,
                'coverage_code' => $coverageCode,
                'coverage_label' => $coverageLabel,
                'services_sum' => $servicesSum,
                'service_names' => $serviceNames,
                'labs_sum' => $labsSum,
                'lab_names' => $labNames,
                'radiology_sum' => $radiologySum,
                'radiology_names' => $radiologyNames,
                'follow_up_sum' => $followUpSum,
                'total' => $payment->amount,
            ];
        }

        $groupedRevenues = [];
        $monthlyDoctorRevenues = [];

        foreach ($statements as $stmt) {
            $payment = $stmt['payment'];
            if ($payment->emergency && $payment->emergency->doctor_id) {
                $doctorId = $payment->emergency->doctor_id;
                $doctor = \App\Models\Doctor::with('user')->find($doctorId);
                if (! $doctor) {
                    continue;
                }

                $paidAt = $payment->paid_at;
                $month = (int) $paidAt->format('m');

                if (! isset($groupedRevenues[$doctorId])) {
                    $groupedRevenues[$doctorId] = [
                        'doctor' => $doctor,
                        'first_appointment_date' => $paidAt,
                        'examination_count' => 0,
                        'total_amount' => 0,
                        'doctor_share' => 0,
                        'hospital_share' => 0,
                    ];
                }

                $groupedRevenues[$doctorId]['examination_count']++;
                $groupedRevenues[$doctorId]['total_amount'] += $stmt['total'];
                $groupedRevenues[$doctorId]['doctor_share'] += $stmt['follow_up_sum'];
                $groupedRevenues[$doctorId]['hospital_share'] += ($stmt['total'] - $stmt['follow_up_sum']);

                if ($paidAt->lt($groupedRevenues[$doctorId]['first_appointment_date'])) {
                    $groupedRevenues[$doctorId]['first_appointment_date'] = $paidAt;
                }

                if (! isset($monthlyDoctorRevenues[$doctorId])) {
                    $monthlyDoctorRevenues[$doctorId] = [];
                }
                if (! isset($monthlyDoctorRevenues[$doctorId][$month])) {
                    $monthlyDoctorRevenues[$doctorId][$month] = 0;
                }
                $monthlyDoctorRevenues[$doctorId][$month]++;
            }
        }

        $groupedRevenues = collect($groupedRevenues)->sortByDesc('examination_count')->map(function ($item) {
            return (object) $item;
        });

        return compact(
            'fromDate',
            'toDate',
            'statements',
            'totalServices',
            'totalLabs',
            'totalRadiology',
            'totalFollowUps',
            'totalCollected',
            'groupedRevenues',
            'monthlyDoctorRevenues'
        );
    }

    public function printEmergencyStatements(Request $request)
    {
        $this->authorizeEmergencyStatements();
        $core = $this->buildEmergencyStatementsCore($request);
        $core['hospital'] = app(\App\Services\Statistics\StatisticsContextService::class)->getHospitalInfo();

        return view('cashier.emergency-statements-print', $core);
    }

    public function exportEmergencyStatementsExcel(Request $request)
    {
        $this->authorizeEmergencyStatements();
        $core = $this->buildEmergencyStatementsCore($request);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\EmergencyStatementsExport(
                $core['statements'],
                $core['groupedRevenues'],
                [
                    'totalServices' => $core['totalServices'],
                    'totalLabs' => $core['totalLabs'],
                    'totalRadiology' => $core['totalRadiology'],
                    'totalFollowUps' => $core['totalFollowUps'],
                    'totalCollected' => $core['totalCollected'],
                ]
            ),
            'emergency_statements_'.now()->format('Y-m-d').'.xlsx'
        );
    }

    public function emergencyStatements(Request $request)
    {
        $this->authorizeEmergencyStatements();
        $core = $this->buildEmergencyStatementsCore($request);
        extract($core);

        $perPage = 25;
        $page = $request->query('page', 1);
        $offset = ($page * $perPage) - $perPage;
        $paginatedStatements = new \Illuminate\Pagination\LengthAwarePaginator(
            array_slice($statements, $offset, $perPage, true),
            count($statements),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $monthNames = [
            1 => 'يناير',
            2 => 'فبراير',
            3 => 'مارس',
            4 => 'أبريل',
            5 => 'مايو',
            6 => 'يونيو',
            7 => 'يوليو',
            8 => 'أغسطس',
            9 => 'سبتمبر',
            10 => 'أكتوبر',
            11 => 'نوفمبر',
            12 => 'ديسمبر',
        ];

        $monthlyDoctorSummary = collect();
        foreach ($monthlyDoctorRevenues as $doctorId => $monthsData) {
            $doctor = \App\Models\Doctor::with('user')->find($doctorId);
            $months = array_fill(1, 12, 0);
            foreach ($monthsData as $m => $cnt) {
                $months[$m] = $cnt;
            }

            $monthTrends = array_fill(1, 12, 'flat');
            $previousCount = null;
            foreach ($months as $month => $count) {
                if ($previousCount === null) {
                    $monthTrends[$month] = 'flat';
                } elseif ($count > $previousCount) {
                    $monthTrends[$month] = 'up';
                } elseif ($count < $previousCount) {
                    $monthTrends[$month] = 'down';
                } else {
                    $monthTrends[$month] = 'flat';
                }
                $previousCount = $count;
            }

            $firstMonthCount = 0;
            foreach ($months as $count) {
                if ($count > 0) {
                    $firstMonthCount = $count;
                    break;
                }
            }

            $lastMonthCount = 0;
            for ($month = 12; $month >= 1; $month--) {
                if ($months[$month] > 0) {
                    $lastMonthCount = $months[$month];
                    break;
                }
            }

            $percent = 0;
            if ($firstMonthCount > 0) {
                $percent = round((($lastMonthCount - $firstMonthCount) / $firstMonthCount) * 100, 2);
            } elseif ($lastMonthCount > 0) {
                $percent = 100;
            }

            $monthlyDoctorSummary->push((object) [
                'doctor' => $doctor,
                'months' => $months,
                'month_trends' => $monthTrends,
                'total' => array_sum($months),
                'first_month_count' => $firstMonthCount,
                'last_month_count' => $lastMonthCount,
                'percent_change' => $percent,
            ]);
        }

        $monthlyTotals = array_fill(1, 12, 0);
        foreach ($monthlyDoctorSummary as $row) {
            foreach ($row->months as $month => $count) {
                $monthlyTotals[$month] += $count;
            }
        }

        // جلب إحصائيات الحالات المحولة للعمليات حسب الطبيب
        $surgeryReferrals = \App\Models\Emergency::selectRaw('doctor_id, COUNT(*) as total_cases, SUM(CASE WHEN requires_surgery = 1 THEN 1 ELSE 0 END) as referred_count')
            ->whereNotNull('doctor_id')
            ->when($fromDate, function ($q) use ($fromDate) {
                $q->whereDate('created_at', '>=', $fromDate);
            })
            ->when($toDate, function ($q) use ($toDate) {
                $q->whereDate('created_at', '<=', $toDate);
            })
            ->groupBy('doctor_id')
            ->with('doctor.user')
            ->get();

        // إحصائيات تحويلات الفحوصات والتحاليل حسب الطبيب
        $diagnosticReferrals = \App\Models\Emergency::select('doctor_id')
            ->whereNotNull('doctor_id')
            ->when($fromDate, function ($q) use ($fromDate) {
                $q->whereDate('created_at', '>=', $fromDate);
            })
            ->when($toDate, function ($q) use ($toDate) {
                $q->whereDate('created_at', '<=', $toDate);
            })
            ->groupBy('doctor_id')
            ->get()
            ->map(function ($emergencyGroup) use ($fromDate, $toDate) {
                $doctorId = $emergencyGroup->doctor_id;
                $doctor = \App\Models\Doctor::with('user')->find($doctorId);

                $totalCases = \App\Models\Emergency::where('doctor_id', $doctorId)
                    ->when($fromDate, function ($q) use ($fromDate) {
                        $q->whereDate('created_at', '>=', $fromDate);
                    })
                    ->when($toDate, function ($q) use ($toDate) {
                        $q->whereDate('created_at', '<=', $toDate);
                    })
                    ->count();

                $labCount = \App\Models\Emergency::where('doctor_id', $doctorId)
                    ->whereHas('labRequests')
                    ->when($fromDate, function ($q) use ($fromDate) {
                        $q->whereDate('created_at', '>=', $fromDate);
                    })
                    ->when($toDate, function ($q) use ($toDate) {
                        $q->whereDate('created_at', '<=', $toDate);
                    })
                    ->count();

                $radiologyCount = \App\Models\Emergency::where('doctor_id', $doctorId)
                    ->whereHas('radiologyRequests.radiologyTypes', function ($q) {
                        $q->where('main_category', 'أشعة');
                    })
                    ->when($fromDate, function ($q) use ($fromDate) {
                        $q->whereDate('created_at', '>=', $fromDate);
                    })
                    ->when($toDate, function ($q) use ($toDate) {
                        $q->whereDate('created_at', '<=', $toDate);
                    })
                    ->count();

                $sonarCount = \App\Models\Emergency::where('doctor_id', $doctorId)
                    ->whereHas('radiologyRequests.radiologyTypes', function ($q) {
                        $q->where('main_category', 'السونار');
                    })
                    ->when($fromDate, function ($q) use ($fromDate) {
                        $q->whereDate('created_at', '>=', $fromDate);
                    })
                    ->when($toDate, function ($q) use ($toDate) {
                        $q->whereDate('created_at', '<=', $toDate);
                    })
                    ->count();

                $echoCount = \App\Models\Emergency::where('doctor_id', $doctorId)
                    ->whereHas('radiologyRequests.radiologyTypes', function ($q) {
                        $q->where('main_category', 'الإيكو');
                    })
                    ->when($fromDate, function ($q) use ($fromDate) {
                        $q->whereDate('created_at', '>=', $fromDate);
                    })
                    ->when($toDate, function ($q) use ($toDate) {
                        $q->whereDate('created_at', '<=', $toDate);
                    })
                    ->count();

                $mriCount = \App\Models\Emergency::where('doctor_id', $doctorId)
                    ->whereHas('radiologyRequests.radiologyTypes', function ($q) {
                        $q->where('main_category', 'الرنين');
                    })
                    ->when($fromDate, function ($q) use ($fromDate) {
                        $q->whereDate('created_at', '>=', $fromDate);
                    })
                    ->when($toDate, function ($q) use ($toDate) {
                        $q->whereDate('created_at', '<=', $toDate);
                    })
                    ->count();

                return (object) [
                    'doctor' => $doctor,
                    'doctor_id' => $doctorId,
                    'total_cases' => $totalCases,
                    'lab_count' => $labCount,
                    'radiology_count' => $radiologyCount,
                    'sonar_count' => $sonarCount,
                    'echo_count' => $echoCount,
                    'mri_count' => $mriCount,
                ];
            })->filter(function ($item) {
                return $item->doctor !== null;
            });

        $totals = [
            'grouped_count' => $groupedRevenues->count(),
            'grouped_total_amount' => $groupedRevenues->sum('total_amount'),
            'grouped_total_doctor_share' => $groupedRevenues->sum('doctor_share'),
            'grouped_total_hospital_share' => $groupedRevenues->sum('hospital_share'),
            'monthly_grouped_count' => $monthlyDoctorSummary->count(),
            'monthly_examination_count' => $groupedRevenues->sum('examination_count'),
            'total_referred_surgeries' => $surgeryReferrals->sum('referred_count'),
        ];

        return view('cashier.emergency-statements', compact(
            'paginatedStatements',
            'totalServices',
            'totalLabs',
            'totalRadiology',
            'totalFollowUps',
            'totalCollected',
            'fromDate',
            'toDate',
            'groupedRevenues',
            'monthlyDoctorSummary',
            'monthNames',
            'monthlyTotals',
            'totals',
            'surgeryReferrals',
            'diagnosticReferrals'
        ));
    }

    /**
     * عرض تقرير الحالات المحولة لطبيب طوارئ معين في فترة محددة بالفئات
     */
    public function emergencyReferrals(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view emergency statements'))) {
            abort(403, 'غير مصرح لك بالوصول إلى تقرير إحالات الطوارئ');
        }

        $doctorId = $request->query('doctor_id');
        $type = $request->query('type'); // 'lab', 'radiology', 'sonar', 'echo', 'mri', 'surgery'
        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');

        $doctor = \App\Models\Doctor::with('user')->find($doctorId);
        if (! $doctor) {
            abort(404, 'الطبيب غير موجود');
        }

        $emergencies = \App\Models\Emergency::with(['patient.user', 'emergencyPatient'])
            ->where('doctor_id', $doctorId)
            ->when($fromDate, function ($q) use ($fromDate) {
                $q->whereDate('created_at', '>=', $fromDate);
            })
            ->when($toDate, function ($q) use ($toDate) {
                $q->whereDate('created_at', '<=', $toDate);
            });

        $details = [];
        $totalAmount = 0;

        if ($type === 'lab') {
            $emergencies->whereHas('labRequests');
            $records = $emergencies->get();
            foreach ($records as $em) {
                $items = [];
                $caseSum = 0;
                foreach ($em->labRequests as $req) {
                    $labTests = \DB::table('emergency_lab_request_tests')
                        ->join('lab_tests', 'emergency_lab_request_tests.lab_test_id', '=', 'lab_tests.id')
                        ->where('emergency_lab_request_tests.emergency_lab_request_id', $req->id)
                        ->select('lab_tests.name', 'lab_tests.price')
                        ->get();
                    foreach ($labTests as $t) {
                        $items[] = $t->name.' ('.number_format($t->price, 0).' د.ع)';
                        $caseSum += $t->price;
                    }
                }
                $details[] = (object) [
                    'patient_name' => $em->patient?->user?->name ?? $em->emergencyPatient?->name ?? 'غير معروف',
                    'date' => $em->created_at->format('Y-m-d H:i'),
                    'items' => implode(', ', $items),
                    'amount' => $caseSum,
                ];
                $totalAmount += $caseSum;
            }
        } elseif (in_array($type, ['radiology', 'sonar', 'echo', 'mri'])) {
            $categoryMap = [
                'radiology' => 'أشعة',
                'sonar' => 'السونار',
                'echo' => 'الإيكو',
                'mri' => 'الرنين',
            ];
            $dbCategory = $categoryMap[$type];

            $emergencies->whereHas('radiologyRequests.radiologyTypes', function ($q) use ($dbCategory) {
                $q->where('main_category', $dbCategory);
            });

            $records = $emergencies->get();
            foreach ($records as $em) {
                $items = [];
                $caseSum = 0;
                foreach ($em->radiologyRequests as $req) {
                    $radiologyTypes = \DB::table('emergency_radiology_request_types')
                        ->join('radiology_types', 'emergency_radiology_request_types.radiology_type_id', '=', 'radiology_types.id')
                        ->where('emergency_radiology_request_types.emergency_radiology_request_id', $req->id)
                        ->where('radiology_types.main_category', $dbCategory)
                        ->select('radiology_types.name', 'radiology_types.base_price')
                        ->get();
                    foreach ($radiologyTypes as $r) {
                        $items[] = $r->name.' ('.number_format($r->base_price, 0).' د.ع)';
                        $caseSum += $r->base_price;
                    }
                }
                $details[] = (object) [
                    'patient_name' => $em->patient?->user?->name ?? $em->emergencyPatient?->name ?? 'غير معروف',
                    'date' => $em->created_at->format('Y-m-d H:i'),
                    'items' => implode(', ', $items),
                    'amount' => $caseSum,
                ];
                $totalAmount += $caseSum;
            }
        } elseif ($type === 'surgery') {
            $emergencies->where('requires_surgery', true);
            $records = $emergencies->get();
            foreach ($records as $em) {
                $surgery = \App\Models\Surgery::where('patient_id', $em->patient_id)
                    ->whereDate('created_at', '>=', $em->created_at->toDateString())
                    ->first();

                $caseSum = $surgery ? (($surgery->surgery_fee ?? 0) + $surgery->additionalOperations->sum('fee')) : 0;
                $items = $surgery ? $surgery->surgery_type : 'تحويل للعمليات (قيد الانتظار)';

                $details[] = (object) [
                    'patient_name' => $em->patient?->user?->name ?? $em->emergencyPatient?->name ?? 'غير معروف',
                    'date' => $em->created_at->format('Y-m-d H:i'),
                    'items' => $items,
                    'amount' => $caseSum,
                ];
                $totalAmount += $caseSum;
            }
        }

        $typeLabel = ($type === 'lab' ? 'تحاليل المختبر' : ($type === 'radiology' ? 'الأشعة' : ($type === 'sonar' ? 'السونار' : ($type === 'echo' ? 'الإيكو' : ($type === 'mri' ? 'المفراس والرنين' : 'العمليات الجراحية')))));

        return view('cashier.emergency-referrals', compact(
            'doctor',
            'type',
            'typeLabel',
            'fromDate',
            'toDate',
            'details',
            'totalAmount'
        ));
    }

    /**
     * حسابات أطباء الطوارئ
     */
    public function emergencyDoctorAccounts(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view emergency doctor accounts') && ! $user->can('view doctor profits')))) {
            abort(403, 'غير مصرح لك بالوصول إلى حسابات أطباء الطوارئ');
        }

        $doctors = \App\Models\Doctor::with(['user', 'department'])
            ->join('users', 'doctors.user_id', '=', 'users.id')
            ->orderBy('users.name')
            ->select('doctors.*')
            ->get();

        $doctorAccounts = [];

        foreach ($doctors as $doctor) {
            $earnedCases = \App\Models\Emergency::where('doctor_id', $doctor->id)
                ->whereNotNull('follow_up_payment_id')
                ->whereHas('followUpPayment', function ($q) {
                    $q->whereNotNull('paid_at');
                })
                ->where('doctor_follow_up_fee', '>', 0)
                ->get();

            $totalEarned = $earnedCases->sum('doctor_follow_up_fee');

            $totalPaid = \App\Models\DoctorDue::where('doctor_id', $doctor->id)
                ->where('notes', 'like', '%طوارئ%')
                ->sum('amount');

            $balance = $totalEarned - $totalPaid;

            if ($totalEarned > 0 || $totalPaid > 0) {
                $doctorAccounts[] = [
                    'doctor' => $doctor,
                    'cases_count' => $earnedCases->count(),
                    'total_earned' => $totalEarned,
                    'total_paid' => $totalPaid,
                    'balance' => $balance,
                ];
            }
        }

        return view('cashier.emergency-doctor-accounts', compact('doctorAccounts'));
    }

    /**
     * تفاصيل مستحقات طبيب طوارئ واحد
     */
    public function emergencyDoctorAccount(Request $request, \App\Models\Doctor $doctor)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view emergency doctor accounts') && ! $user->can('view doctor profits')))) {
            abort(403, 'غير مصرح لك بالوصول إلى تفاصيل حساب طبيب الطوارئ');
        }

        $doctor->load(['user', 'department']);

        $earnedCases = \App\Models\Emergency::with(['patient.user', 'emergencyPatient', 'followUpPayment'])
            ->where('doctor_id', $doctor->id)
            ->whereNotNull('follow_up_payment_id')
            ->whereHas('followUpPayment', function ($q) {
                $q->whereNotNull('paid_at');
            })
            ->where('doctor_follow_up_fee', '>', 0)
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'cases_page');

        $totalEarned = \App\Models\Emergency::where('doctor_id', $doctor->id)
            ->whereNotNull('follow_up_payment_id')
            ->whereHas('followUpPayment', function ($q) {
                $q->whereNotNull('paid_at');
            })
            ->where('doctor_follow_up_fee', '>', 0)
            ->sum('doctor_follow_up_fee');

        $payouts = \App\Models\DoctorDue::with('paidBy')
            ->where('doctor_id', $doctor->id)
            ->where('notes', 'like', '%طوارئ%')
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'payouts_page');

        $totalPaid = \App\Models\DoctorDue::where('doctor_id', $doctor->id)
            ->where('notes', 'like', '%طوارئ%')
            ->sum('amount');

        $balance = $totalEarned - $totalPaid;

        return view('cashier.emergency-doctor-account', compact(
            'doctor',
            'earnedCases',
            'totalEarned',
            'payouts',
            'totalPaid',
            'balance'
        ));
    }

    /**
     * صرف مستحقات طبيب طوارئ
     */
    public function emergencyDoctorPayout(Request $request, \App\Models\Doctor $doctor)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view emergency doctor accounts') && ! $user->can('view doctor profits')))) {
            abort(403, 'غير مصرح لك بصرف مستحقات طبيب الطوارئ');
        }

        $request->validate([
            'amount' => 'required|numeric|min:1',
            'notes' => 'nullable|string|max:500',
        ]);

        $amount = $request->amount;

        $totalEarned = \App\Models\Emergency::where('doctor_id', $doctor->id)
            ->whereNotNull('follow_up_payment_id')
            ->whereHas('followUpPayment', function ($q) {
                $q->whereNotNull('paid_at');
            })
            ->where('doctor_follow_up_fee', '>', 0)
            ->sum('doctor_follow_up_fee');

        $totalPaid = \App\Models\DoctorDue::where('doctor_id', $doctor->id)
            ->where('notes', 'like', '%طوارئ%')
            ->sum('amount');

        $balance = $totalEarned - $totalPaid;

        if ($amount > $balance) {
            return redirect()->back()->with('error', 'المبلغ المدخل أكبر من الرصيد المتاح للطبيب.');
        }

        DB::beginTransaction();
        try {
            \App\Models\DoctorDue::create([
                'doctor_id' => $doctor->id,
                'amount' => $amount,
                'status' => 'paid',
                'notes' => $request->notes ?: 'صرف مستحقات أطباء الطوارئ',
                'paid_by_id' => $user->id,
                'paid_at' => now(),
            ]);

            $voucherNumber = 'EXP-EMG-DOC-'.now()->format('ymd').'-'.rand(1000, 9999);
            \App\Models\FinancialTransaction::create([
                'transaction_type' => 'expense',
                'voucher_type' => 'outflow',
                'category' => 'doctor_payout',
                'voucher_number' => $voucherNumber,
                'related_type' => \App\Models\Doctor::class,
                'related_id' => $doctor->id,
                'amount' => $amount,
                'currency' => 'IQD',
                'payment_method' => 'cash',
                'description' => 'صرف مستحقات طوارئ للطبيب '.optional($doctor->user)->name,
                'notes' => 'سند صرف نقدي - طوارئ: '.($request->notes ?: 'صرف مستحقات أطباء الطوارئ'),
                'performed_by_id' => $user->id,
                'performed_at' => now(),
            ]);

            DB::commit();

            return redirect()->route('cashier.emergency.doctor-account', $doctor)->with('success', 'تم تسجيل دفعة الصرف للطبيب بنجاح.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'حدث خطأ أثناء الصرف: '.$e->getMessage());
        }
    }

    /**
     * الحركات المالية لقسم الخدج والحاضنات
     */
    public function nicuFinancialMovements(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view nicu financial movements'))) {
            abort(403, 'غير مصرح لك بالوصول إلى الحركات المالية للخدج');
        }

        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');
        $paymentMethod = $request->query('payment_method');
        $paymentType = $request->query('payment_type');

        $query = NicuPayment::with(['reservation.incubator', 'reservation.patient.user', 'cashier'])
            ->where('financial_status', 'paid');

        if ($fromDate) {
            $query->whereDate('paid_at', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('paid_at', '<=', $toDate);
        }

        if ($paymentMethod) {
            $query->where('payment_method', $paymentMethod);
        }

        if ($paymentType) {
            $query->where('payment_type', $paymentType);
        }

        $totalsQuery = clone $query;
        $totalReceived = (clone $totalsQuery)->where('payment_type', '!=', NicuPayment::TYPE_REFUND)->sum('amount');
        $totalRefunded = (clone $totalsQuery)->where('payment_type', NicuPayment::TYPE_REFUND)->sum('amount');
        $netTotal = $totalReceived - $totalRefunded;

        $payments = $query->orderBy('paid_at', 'desc')->paginate(25);

        return view('cashier.nicu-movements', compact(
            'payments',
            'totalReceived',
            'totalRefunded',
            'netTotal',
            'fromDate',
            'toDate',
            'paymentMethod',
            'paymentType'
        ));
    }

    /**
     * كشوفات حسابات الخدج والحاضنات بالتفصيل
     */
    public function nicuStatements(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view nicu statements'))) {
            abort(403, 'غير مصرح لك بالوصول إلى كشوفات حسابات الخدج');
        }

        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');
        $insuranceFilter = $request->query('insurance_type'); // 'insured', 'cash'

        $query = IncubatorReservation::with([
            'incubator',
            'patient.user',
            'doctor.user',
            'serviceLogs.nicuService',
            'nicuService',
            'medicalOrders',
            'consultations',
            'payments' => fn ($q) => $q->where('financial_status', 'paid'),
        ]);

        if ($fromDate) {
            $query->whereDate('admission_date', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('admission_date', '<=', $toDate);
        }

        if ($insuranceFilter === 'insured') {
            $query->whereIn('insurance_type', ['hi', 'moi', 'health_insurance']);
        } elseif ($insuranceFilter === 'cash') {
            $query->where(function ($q) {
                $q->whereNull('insurance_type')
                    ->orWhere('insurance_type', 'none')
                    ->orWhere('insurance_type', '');
            });
        }

        $reservations = $query->orderBy('admission_date', 'desc')->paginate(20);

        // حساب الإجماليات للفترة
        $summaryQuery = IncubatorReservation::query();
        if ($fromDate) {
            $summaryQuery->whereDate('admission_date', '>=', $fromDate);
        }
        if ($toDate) {
            $summaryQuery->whereDate('admission_date', '<=', $toDate);
        }
        if ($insuranceFilter === 'insured') {
            $summaryQuery->whereIn('insurance_type', ['hi', 'moi', 'health_insurance']);
        } elseif ($insuranceFilter === 'cash') {
            $summaryQuery->where(function ($q) {
                $q->whereNull('insurance_type')
                    ->orWhere('insurance_type', 'none')
                    ->orWhere('insurance_type', '');
            });
        }
        $summaryIds = $summaryQuery->pluck('id');

        // إجمالي خدمات الحواضن
        $totalServicesFee = (float) \DB::table('nicu_service_logs')
            ->whereIn('reservation_id', $summaryIds)
            ->sum('total_cost');

        // إجمالي التحاليل
        $totalLabs = (float) \App\Models\NicuMedicalOrder::whereIn('reservation_id', $summaryIds)
            ->where('order_type', 'lab')
            ->where('status', '!=', 'cancelled')
            ->sum('price');

        // إجمالي الأشعة
        $totalRadiology = (float) \App\Models\NicuMedicalOrder::whereIn('reservation_id', $summaryIds)
            ->where('order_type', 'radiology')
            ->where('status', '!=', 'cancelled')
            ->sum('price');

        // إجمالي الأدوية
        $totalMedications = (float) \App\Models\NicuMedicalOrder::whereIn('reservation_id', $summaryIds)
            ->where('order_type', 'medication')
            ->where('status', '!=', 'cancelled')
            ->sum('price');

        // إجمالي الاستشارات
        $totalConsultations = (float) \App\Models\NicuConsultation::whereIn('reservation_id', $summaryIds)
            ->where('status', '!=', 'cancelled')
            ->sum('fee');

        // إجمالي المدفوع والأمانات المسددة
        $paymentsQuery = NicuPayment::whereIn('incubator_reservation_id', $summaryIds)
            ->where('financial_status', 'paid');
        $totalCollected = (float) (clone $paymentsQuery)->where('payment_type', '!=', NicuPayment::TYPE_REFUND)->sum('amount')
            - (float) (clone $paymentsQuery)->where('payment_type', NicuPayment::TYPE_REFUND)->sum('amount');

        // إجمالي مطالبات الضمان للخدج في الفترة (المبالغ التي تطلبها المستشفى من هيئة الضمان)
        $totalInsuranceClaims = (float) IncubatorReservation::whereIn('id', $summaryIds)
            ->whereIn('insurance_type', ['hi', 'moi', 'health_insurance'])
            ->sum('insurance_share_amount');

        $billingService = app(\App\Services\NicuBillingService::class);

        return view('cashier.nicu-statements', compact(
            'reservations',
            'totalServicesFee',
            'totalLabs',
            'totalRadiology',
            'totalMedications',
            'totalConsultations',
            'totalCollected',
            'totalInsuranceClaims',
            'billingService',
            'fromDate',
            'toDate',
            'insuranceFilter'
        ));
    }

    /**
     * حسابات أطباء الخدج والأطفال
     */
    public function nicuDoctorAccounts(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view nicu doctor accounts') && ! $user->can('view doctor profits')))) {
            abort(403, 'غير مصرح لك بالوصول إلى حسابات أطباء الخدج');
        }

        $doctors = \App\Models\Doctor::with(['user', 'department'])
            ->join('users', 'doctors.user_id', '=', 'users.id')
            ->orderBy('users.name')
            ->select('doctors.*')
            ->get();

        $doctorAccounts = [];

        foreach ($doctors as $doctor) {
            $consultations = \App\Models\NicuConsultation::where('doctor_id', $doctor->id)
                ->where('status', 'completed')
                ->where('fee', '>', 0)
                ->get();

            $supervisedCasesCount = \App\Models\IncubatorReservation::where('doctor_id', $doctor->id)->count();

            $totalEarned = (float) $consultations->sum('fee');

            $totalPaid = (float) \App\Models\DoctorDue::where('doctor_id', $doctor->id)
                ->where('notes', 'like', '%خدج%')
                ->sum('amount');

            $balance = $totalEarned - $totalPaid;

            if ($totalEarned > 0 || $totalPaid > 0 || $supervisedCasesCount > 0) {
                $doctorAccounts[] = [
                    'doctor' => $doctor,
                    'consultations_count' => $consultations->count(),
                    'supervised_cases_count' => $supervisedCasesCount,
                    'total_earned' => $totalEarned,
                    'total_paid' => $totalPaid,
                    'balance' => $balance,
                ];
            }
        }

        return view('cashier.nicu-doctor-accounts', compact('doctorAccounts'));
    }

    /**
     * كشف حساب طبيب خدج مفرد
     */
    public function nicuDoctorAccount(Request $request, \App\Models\Doctor $doctor)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view nicu doctor accounts') && ! $user->can('view doctor profits')))) {
            abort(403, 'غير مصرح لك بالوصول إلى تفاصيل حساب طبيب الخدج');
        }

        $doctor->load(['user', 'department']);

        $consultations = \App\Models\NicuConsultation::with(['reservation.patient.user', 'reservation.incubator'])
            ->where('doctor_id', $doctor->id)
            ->where('status', 'completed')
            ->where('fee', '>', 0)
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'consultations_page');

        $supervisedCases = \App\Models\IncubatorReservation::with(['patient.user', 'incubator'])
            ->where('doctor_id', $doctor->id)
            ->orderBy('admission_date', 'desc')
            ->paginate(15, ['*'], 'cases_page');

        $totalEarned = (float) \App\Models\NicuConsultation::where('doctor_id', $doctor->id)
            ->where('status', 'completed')
            ->where('fee', '>', 0)
            ->sum('fee');

        $payouts = \App\Models\DoctorDue::with('paidBy')
            ->where('doctor_id', $doctor->id)
            ->where('notes', 'like', '%خدج%')
            ->orderBy('created_at', 'desc')
            ->paginate(15, ['*'], 'payouts_page');

        $totalPaid = (float) \App\Models\DoctorDue::where('doctor_id', $doctor->id)
            ->where('notes', 'like', '%خدج%')
            ->sum('amount');

        $balance = $totalEarned - $totalPaid;

        return view('cashier.nicu-doctor-account', compact(
            'doctor',
            'consultations',
            'supervisedCases',
            'totalEarned',
            'payouts',
            'totalPaid',
            'balance'
        ));
    }

    /**
     * صرف مستحقات طبيب خدج
     */
    public function nicuDoctorPayout(Request $request, \App\Models\Doctor $doctor)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view nicu doctor accounts') && ! $user->can('view doctor profits')))) {
            abort(403, 'غير مصرح لك بصرف مستحقات طبيب الخدج');
        }

        $request->validate([
            'amount' => 'required|numeric|min:1',
            'notes' => 'nullable|string|max:500',
        ]);

        $amount = (float) $request->amount;

        $totalEarned = (float) \App\Models\NicuConsultation::where('doctor_id', $doctor->id)
            ->where('status', 'completed')
            ->where('fee', '>', 0)
            ->sum('fee');

        $totalPaid = (float) \App\Models\DoctorDue::where('doctor_id', $doctor->id)
            ->where('notes', 'like', '%خدج%')
            ->sum('amount');

        $balance = $totalEarned - $totalPaid;

        if ($amount > $balance) {
            return redirect()->back()->with('error', 'المبلغ المدخل أكبر من الرصيد المتاح للطبيب ('.number_format($balance, 0).' د.ع).');
        }

        DB::beginTransaction();
        try {
            \App\Models\DoctorDue::create([
                'doctor_id' => $doctor->id,
                'amount' => $amount,
                'status' => 'paid',
                'notes' => $request->notes ?: 'صرف مستحقات أطباء الخدج',
                'paid_by_id' => $user->id,
                'paid_at' => now(),
            ]);

            $voucherNumber = 'EXP-NICU-DOC-'.now()->format('ymd').'-'.rand(1000, 9999);
            \App\Models\FinancialTransaction::create([
                'transaction_type' => 'expense',
                'voucher_type' => 'outflow',
                'category' => 'doctor_payout',
                'voucher_number' => $voucherNumber,
                'related_type' => \App\Models\Doctor::class,
                'related_id' => $doctor->id,
                'amount' => $amount,
                'currency' => 'IQD',
                'payment_method' => 'cash',
                'description' => 'صرف مستحقات خدج وحاضنات للطبيب '.optional($doctor->user)->name,
                'notes' => 'سند صرف نقدي - خدج: '.($request->notes ?: 'صرف مستحقات أطباء الخدج'),
                'performed_by_id' => $user->id,
                'performed_at' => now(),
            ]);

            DB::commit();

            return redirect()->route('cashier.nicu.doctor-account', $doctor)->with('success', 'تم تسجيل دفعة الصرف لطبيب الخدج بنجاح.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'حدث خطأ أثناء الصرف: '.$e->getMessage());
        }
    }
}
