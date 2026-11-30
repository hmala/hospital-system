<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\CcuPayment;
use App\Models\ConsultationRevenue;
use App\Models\Doctor;
use App\Models\DoctorDue;
use App\Models\Emergency;
use App\Models\HospitalExtraService;
use App\Models\IcuAdmission;
use App\Models\IncubatorReservation;
use App\Models\LabTest;
use App\Models\NicuExtraService;
use App\Models\NicuPayment;
use App\Models\Payment;
use App\Models\RadiologyType;
use App\Models\Request as MedicalRequest;
use App\Models\Surgery;
use App\Models\SurgeryConsultation;
use App\Models\SurgeryExtraService;
use App\Models\SurgeryLabTest;
use App\Models\SurgeryRadiologyTest;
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
        $dateFilter = request('date_filter', 'today'); // 'today' (default), 'previous', 'all', 'custom'
        $customDate = request('custom_date');
        $search = trim(request('search', ''));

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

        if ($dateFilter === 'today') {
            $pendingAppointmentsQuery->whereDate('appointment_date', $today);
        } elseif ($dateFilter === 'previous') {
            $pendingAppointmentsQuery->whereDate('appointment_date', '<', $today);
        } elseif ($dateFilter === 'custom' && $customDate) {
            $pendingAppointmentsQuery->whereDate('appointment_date', $customDate);
        }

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

        if ($dateFilter === 'today') {
            $pendingRequestsQuery->whereDate('created_at', $today);
        } elseif ($dateFilter === 'previous') {
            $pendingRequestsQuery->whereDate('created_at', '<', $today);
        } elseif ($dateFilter === 'custom' && $customDate) {
            $pendingRequestsQuery->whereDate('created_at', $customDate);
        }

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

        if ($dateFilter === 'today') {
            $postponedRequestsQuery->whereDate('created_at', $today);
        } elseif ($dateFilter === 'previous') {
            $postponedRequestsQuery->whereDate('created_at', '<', $today);
        } elseif ($dateFilter === 'custom' && $customDate) {
            $postponedRequestsQuery->whereDate('created_at', $customDate);
        }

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

        if ($dateFilter === 'today') {
            $pendingEmergencyQuery->whereDate('created_at', $today);
        } elseif ($dateFilter === 'previous') {
            $pendingEmergencyQuery->whereDate('created_at', '<', $today);
        } elseif ($dateFilter === 'custom' && $customDate) {
            $pendingEmergencyQuery->whereDate('created_at', $customDate);
        }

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

        $pendingRefundCount = $pendingRefundRequests->count() + $pendingEmergencyRefunds->count() + $pendingNicuRefundCount + $pendingCcuRefundCount;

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

        if ($dateFilter === 'today') {
            $pendingPharmacySalesQuery->whereDate('created_at', $today);
        } elseif ($dateFilter === 'previous') {
            $pendingPharmacySalesQuery->whereDate('created_at', '<', $today);
        } elseif ($dateFilter === 'custom' && $customDate) {
            $pendingPharmacySalesQuery->whereDate('created_at', $customDate);
        }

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
            'canSurgeries',
            'todayStats',
            'todayPayments',
            'monthlyStats',
            'dateFilter',
            'customDate',
            'search',
            'previousPendingCount'
        ));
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
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        $canViewReceipt = $isAdmin || (
            $user && (
                $user->can('view cashier') ||
                $user->can('view cashier reports') ||
                $user->can('process consultation payments') ||
                $user->can('process medical requests payments') ||
                $user->can('process emergency payments') ||
                $user->can('process surgery payments') ||
                $user->can('process payments') ||
                $user->can('view payments') ||
                $user->hasRole('patient')
            )
        );

        if (! $canViewReceipt) {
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

            // توليد قيد المقبوضات المحاسبي اليومي في المنظومة المالية الموحدة
            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)->recordPaymentReceipt($payment, $user->id);
            } catch (\Throwable $e) {
                \Log::warning('Financial routing error for request payment #'.$payment->id.': '.$e->getMessage());
            }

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

            // إنشاء سند دفع سالب (Refund)
            $refundPayment = Payment::create([
                'patient_id' => $patientId,
                'cashier_id' => $user->id,
                'request_id' => $request->id,
                'receipt_number' => Payment::generateReceiptNumber(),
                'amount' => -$netRefundable,
                'total_amount' => -$netRefundable,
                'patient_share' => -$netRefundable,
                'insurance_share' => 0,
                'insurance_type' => 'none',
                'copay_percentage' => 0,
                'claim_status' => 'none',
                'payment_method' => $httpRequest->input('payment_method', 'cash'),
                'payment_type' => $request->type === 'lab' ? 'lab' : 'radiology',
                'description' => $description,
                'notes' => $httpRequest->input('notes', 'استرجاع نقدي لطلب فحص خارجي ملغي'),
                'paid_at' => now(),
            ]);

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

        // حساب الإحصائيات قبل التقسيم للصفحات
        $statsQuery = clone $query;
        $allPayments = $statsQuery->get();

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
            $payments = $query->orderBy('paid_at', 'asc')->get();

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

        $payments = $query->orderBy('paid_at', 'desc')->paginate(25)->withQueryString();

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

    /**
     * عرض واجهة الكاشير للعمليات الجراحية
     */
    public function surgeriesIndex()
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view cashier surgeries'))) {
            abort(403, 'غير مصرح لك بالوصول إلى كاشير العمليات');
        }

        $this->reconcileVoidedSurgeryPayments();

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
                                $lq->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled');
                            })
                            ->orWhereHas('radiologyTests', function ($rq) {
                                $rq->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled');
                            })
                            ->orWhereHas('extraServices', function ($eq) {
                                $eq->where('payment_status', '!=', 'paid');
                            })
                            ->orWhereHas('consultations', function ($cq) {
                                $cq->where('payment_status', '!=', 'paid')->where('status', '!=', 'cancelled');
                            });
                    });
            })
                ->orWhere(function ($q) {
                    $q->where('status', 'cancelled')
                        ->where(function ($subQ) {
                            $subQ->where('surgery_fee_paid_amount', '>', 0)
                                ->orWhere('room_fee_paid_amount', '>', 0);
                        });
                });
        };

        $allActiveSurgeries = Surgery::with([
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
            ->where(function ($q) use ($pendingSurgeryCondition) {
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
            })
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
                ->count(),
            'today_revenue' => (float) Payment::whereDate('paid_at', $today)
                ->where('payment_type', 'surgery')
                ->sum('amount'),
        ];

        return view('cashier.surgeries.index', compact('pendingSurgeries', 'cashierSurgeries', 'surgeriesByPatient', 'inpatientSurgeries', 'bedAdmissions', 'surgeryStats', 'inpatientNicus'));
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

        // المنع الصارم: براءة الذمة والتخريج النهائي تشترط صدور إذن الخروج الطبي وتفريغ السرير من الطبيب المقيم أولاً
        if (! $surgery->medical_discharged_at) {
            return redirect()->back()->with(
                'error',
                'لا يمكن إتمام براءة الذمة والتخريج النهائي قبل صدور إذن الخروج الطبي وتفريغ السرير من الطبيب المقيم أولاً.'
            );
        }

        $clearance = $surgery->getFinancialClearanceSummary(now());
        if (! $clearance['cleared']) {
            return redirect()->back()->with(
                'error',
                'لا يمكن إتمام براءة الذمة والتخريج لوجود مستحقات مالية معلقة: '.implode(' | ', $clearance['reasons'])
            );
        }

        $surgery->discharged_at = now();
        $surgery->discharged_by = auth()->id();
        if ($request->filled('discharge_notes')) {
            $surgery->discharge_notes = $request->input('discharge_notes');
        }
        $surgery->save();

        // تحرير الغرفة والسرير إذا كانت لا تزال مشغولة
        if ($surgery->room_id) {
            $room = $surgery->room;
            if ($room && $room->status === 'occupied') {
                $room->status = 'available';
                $room->save();
            }
        }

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

        return redirect()->back()->with('success', 'تمت براءة الذمة والتخريج النهائي للمريض بنجاح، وأُغلقت إضبارة العملية مالياً.');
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

        // التحقق من تصفية الرصيد المالي كاملاً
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
     * المعالجة الاستباقية الذاتية (Self-Healing) للعمليات الجراحية ذات الوصولات الملغاة
     * لضمان عودتها الفورية لقائمة كاشير العمليات حتى لو تم الإلغاء قبل تحديثات النظام
     */
    public function reconcileVoidedSurgeryPayments(?Surgery $targetSurgery = null): void
    {
        try {
            $query = Surgery::query();
            if ($targetSurgery) {
                $query->where('id', $targetSurgery->id);
            } else {
                $query->where(function ($q) {
                    $q->whereIn('payment_status', ['paid', 'partially_paid'])
                        ->orWhere('surgery_fee_paid_amount', '>', 0)
                        ->orWhere('room_fee_paid_amount', '>', 0)
                        ->orWhereHas('extraServices', fn ($eq) => $eq->where('payment_status', 'paid'));
                });
            }

            $staleSurgeries = $query->whereHas('payments', fn ($pq) => $pq->whereNotNull('voided_at'))->get();

            foreach ($staleSurgeries as $surgery) {
                $validPayments = Payment::where('surgery_id', $surgery->id)
                    ->whereNull('voided_at')
                    ->where('payment_type', 'surgery')
                    ->get();

                $voidedPaymentIds = Payment::where('surgery_id', $surgery->id)
                    ->whereNotNull('voided_at')
                    ->pluck('id')
                    ->toArray();

                if (! empty($voidedPaymentIds)) {
                    if ($validPayments->isEmpty()) {
                        \App\Models\SurgeryExtraService::where('surgery_id', $surgery->id)
                            ->where('payment_status', 'paid')
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        \App\Models\SurgeryLabTest::where('surgery_id', $surgery->id)
                            ->where('payment_status', 'paid')
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        \App\Models\SurgeryRadiologyTest::where('surgery_id', $surgery->id)
                            ->where('payment_status', 'paid')
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        \App\Models\SurgeryConsultation::where('surgery_id', $surgery->id)
                            ->where('payment_status', 'paid')
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);
                    } else {
                        \App\Models\SurgeryExtraService::where('surgery_id', $surgery->id)
                            ->whereIn('payment_id', $voidedPaymentIds)
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        \App\Models\SurgeryLabTest::where('surgery_id', $surgery->id)
                            ->whereIn('payment_id', $voidedPaymentIds)
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        \App\Models\SurgeryRadiologyTest::where('surgery_id', $surgery->id)
                            ->whereIn('payment_id', $voidedPaymentIds)
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        \App\Models\SurgeryConsultation::where('surgery_id', $surgery->id)
                            ->whereIn('payment_id', $voidedPaymentIds)
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);
                    }
                }

                $recalcSurgeryPaid = 0.0;
                $recalcRoomPaid = 0.0;

                foreach ($validPayments as $vp) {
                    if (preg_match('/رسوم العملية الجراحية.+?- مدفوع:\s*([\d,]+)\s*د\.ع/', $vp->description, $spm)) {
                        $recalcSurgeryPaid += (float) str_replace(',', '', $spm[1]);
                    }
                    if (preg_match('/أجور (?:الإقامة و)?الغرفة.+?- مدفوع:\s*([\d,]+)\s*د\.ع/', $vp->description, $rpm)) {
                        $recalcRoomPaid += (float) str_replace(',', '', $rpm[1]);
                    }
                }

                $totalSurgFee = $surgery->getTotalSurgeryPatientFee();

                $surgery->update([
                    'surgery_fee_paid_amount' => $recalcSurgeryPaid,
                    'surgery_fee_paid' => $recalcSurgeryPaid >= $totalSurgFee && $totalSurgFee > 0 ? 'paid' : ($recalcSurgeryPaid > 0 ? 'partial' : 'pending'),
                    'room_fee_paid_amount' => $recalcRoomPaid,
                ]);

                $surgery->refresh()->syncPaymentStatus();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('reconcileVoidedSurgeryPayments error: '.$e->getMessage());
        }
    }

    /**
     * عرض العمليات المدفوعة (كلياً أو جزئياً)
     */
    public function surgeriesPaid(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view cashier surgeries'))) {
            abort(403, 'غير مصرح لك بالوصول إلى كاشير العمليات');
        }

        // بناء الاستعلام
        $query = Payment::with(['patient.user', 'cashier'])
            ->where('payment_type', 'surgery')
            ->orderBy('paid_at', 'desc');

        // فلترة بالتاريخ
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

        // فلترة بطريقة الدفع
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        $payments = $query->paginate(20);

        // إحصائيات
        $today = Carbon::today();
        $stats = [
            'today_count' => Payment::where('payment_type', 'surgery')
                ->whereDate('paid_at', $today)
                ->count(),
            'today_amount' => (float) Payment::where('payment_type', 'surgery')
                ->whereDate('paid_at', $today)
                ->sum('amount'),
            'month_count' => Payment::where('payment_type', 'surgery')
                ->whereMonth('paid_at', $today->month)
                ->whereYear('paid_at', $today->year)
                ->count(),
            'month_amount' => (float) Payment::where('payment_type', 'surgery')
                ->whereMonth('paid_at', $today->month)
                ->whereYear('paid_at', $today->year)
                ->sum('amount'),
        ];

        return view('cashier.surgeries.paid', compact('payments', 'stats'));
    }

    /**
     * حسابات الأطباء الجراحين (الشاشة الرئيسية)
     */
    public function surgeryDoctorAccounts(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view account statements') && ! $user->can('view doctor accounts') && ! $user->can('process surgery payments')))) {
            abort(403, 'غير مصرح لك بالوصول إلى حسابات جراحي العمليات');
        }

        // جلب الأطباء الذين أجروا عمليات جراحية أو تخصصهم جراحة
        $doctors = Doctor::with(['user', 'department', 'surgeries.additionalOperations', 'surgeries.medicalDevices', 'surgeries.payments'])
            ->where(function ($q) {
                $q->whereHas('surgeries')
                    ->orWhere('type', 'surgeon')
                    ->orWhere('specialization', 'like', '%جراح%');
            })
            ->get();

        $doctorsSummary = $doctors->map(function ($doctor) {
            $surgeries = $doctor->surgeries->filter(function ($s) {
                if ($s->status === 'cancelled' || $s->payment_status === 'refunded') {
                    return false;
                }

                return in_array($s->payment_status, ['paid', 'partial']) || $s->payments->where('amount', '>', 0)->isNotEmpty();
            });

            $surgeriesCount = $surgeries->count();
            $grossFees = 0.0;
            $packageDeductions = 0.0;
            $devicesDeductions = 0.0;
            $netEarned = 0.0;

            foreach ($surgeries as $surgery) {
                $fin = $surgery->calculateSurgeonFinancials();
                $grossFees += $fin['gross_fees'];
                $packageDeductions += $fin['package_deductions'];
                $devicesDeductions += $fin['devices_deductions'];
                $netEarned += $fin['net_earned'];
            }

            // مستحقات الطبيب المسددة / المصروفة
            $totalPaid = (float) DoctorDue::where('doctor_id', $doctor->id)
                ->where('status', 'paid')
                ->where(function ($q) {
                    $q->whereHas('payment', function ($pq) {
                        $pq->where('payment_type', 'surgery');
                    })
                        ->orWhere('notes', 'like', '%عملي%')
                        ->orWhere('notes', 'like', '%جراح%');
                })
                ->sum('amount');

            $balance = max(0.0, $netEarned - $totalPaid);

            $lastPaid = DoctorDue::where('doctor_id', $doctor->id)
                ->where('status', 'paid')
                ->where(function ($q) {
                    $q->whereHas('payment', function ($pq) {
                        $pq->where('payment_type', 'surgery');
                    })
                        ->orWhere('notes', 'like', '%عملي%')
                        ->orWhere('notes', 'like', '%جراح%');
                })
                ->latest('paid_at')
                ->first();

            return (object) [
                'doctor' => $doctor,
                'surgeries_count' => $surgeriesCount,
                'gross_fees' => $grossFees,
                'package_deductions' => $packageDeductions,
                'devices_deductions' => $devicesDeductions,
                'net_earned' => $netEarned,
                'total_paid' => $totalPaid,
                'balance' => $balance,
                'last_paid_at' => $lastPaid?->paid_at,
            ];
        })->sortByDesc('balance');

        $totals = [
            'total_surgeries' => $doctorsSummary->sum('surgeries_count'),
            'total_gross' => $doctorsSummary->sum('gross_fees'),
            'total_deductions' => $doctorsSummary->sum('package_deductions'),
            'total_devices_deductions' => $doctorsSummary->sum('devices_deductions'),
            'total_net' => $doctorsSummary->sum('net_earned'),
            'total_paid' => $doctorsSummary->sum('total_paid'),
            'total_balance' => $doctorsSummary->sum('balance'),
        ];

        return view('cashier.surgeries.doctor-accounts', compact('doctorsSummary', 'totals'));
    }

    /**
     * كشف حساب الجراح التفصيلي وعملياته
     */
    public function surgeryDoctorAccount(Request $request, Doctor $doctor)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view account statements') && ! $user->can('view doctor accounts') && ! $user->can('process surgery payments')))) {
            abort(403, 'غير مصرح لك بالوصول إلى كشف حساب الجراح');
        }

        $doctor->load(['user', 'department']);

        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');
        $paymentStatusFilter = $request->query('payment_status');

        $baseQuery = Surgery::with([
            'patient.user',
            'department',
            'room',
            'additionalOperations',
            'medicalDevices',
            'payments' => fn ($q) => $q->where('payment_type', 'surgery')->latest(),
            'labTests.labTest',
            'radiologyTests.radiologyType',
            'extraServices',
        ])
            ->where('doctor_id', $doctor->id);

        if ($fromDate) {
            $baseQuery->whereDate('scheduled_date', '>=', $fromDate);
        }
        if ($toDate) {
            $baseQuery->whereDate('scheduled_date', '<=', $toDate);
        }

        // العمليات المعتمدة السارية (تدخل في الحسابات والرصيد المالي للجراح)
        $validQuery = (clone $baseQuery)
            ->where('status', '!=', 'cancelled')
            ->where('payment_status', '!=', 'refunded')
            ->where(function ($q) {
                $q->whereIn('payment_status', ['paid', 'partial'])
                    ->orWhereHas('payments', fn ($pq) => $pq->where('payment_type', 'surgery')->where('amount', '>', 0));
            });

        // العمليات الملغاة والمسترجعة (للعلم والأرشفة والتدقيق الرقابي دون التأثير المالي)
        $cancelledQuery = (clone $baseQuery)
            ->where(function ($q) {
                $q->where('status', 'cancelled')
                    ->orWhere('payment_status', 'refunded');
            });

        $allSurgeries = (clone $validQuery)->get();
        $cancelledSurgeries = (clone $cancelledQuery)->orderBy('scheduled_date', 'desc')->get();

        $grossFees = 0.0;
        $packageDeductions = 0.0;
        $devicesDeductions = 0.0;
        $netEarned = 0.0;

        foreach ($allSurgeries as $surgery) {
            $fin = $surgery->calculateSurgeonFinancials();
            $grossFees += $fin['gross_fees'];
            $packageDeductions += $fin['package_deductions'];
            $devicesDeductions += $fin['devices_deductions'];
            $netEarned += $fin['net_earned'];
        }

        $totalPaid = (float) DoctorDue::where('doctor_id', $doctor->id)
            ->where('status', 'paid')
            ->where(function ($q) {
                $q->whereHas('payment', function ($pq) {
                    $pq->where('payment_type', 'surgery');
                })
                    ->orWhere('notes', 'like', '%عملي%')
                    ->orWhere('notes', 'like', '%جراح%');
            })
            ->sum('amount');

        $balance = max(0.0, $netEarned - $totalPaid);

        $surgeries = $validQuery->orderBy('scheduled_date', 'desc')->paginate(15)->withQueryString();

        // سجل الدفعات المصروفة للطبيب
        $payouts = DoctorDue::with('paidBy')
            ->where('doctor_id', $doctor->id)
            ->where('status', 'paid')
            ->where(function ($q) {
                $q->whereHas('payment', function ($pq) {
                    $pq->where('payment_type', 'surgery');
                })
                    ->orWhere('notes', 'like', '%عملي%')
                    ->orWhere('notes', 'like', '%جراح%');
            })
            ->orderBy('paid_at', 'desc')
            ->get();

        $stats = [
            'gross_fees' => $grossFees,
            'package_deductions' => $packageDeductions,
            'devices_deductions' => $devicesDeductions,
            'net_earned' => $netEarned,
            'total_paid' => $totalPaid,
            'balance' => $balance,
            'surgeries_count' => $allSurgeries->count(),
            'cancelled_count' => $cancelledSurgeries->count(),
        ];

        return view('cashier.surgeries.doctor-account-details', compact('doctor', 'surgeries', 'cancelledSurgeries', 'payouts', 'stats', 'fromDate', 'toDate', 'paymentStatusFilter'));
    }

    /**
     * صرف دفعة / تصفية رصيد للجراح
     */
    public function surgeryDoctorPayout(Request $request, Doctor $doctor)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view doctor accounts') && ! $user->can('process surgery payments')))) {
            abort(403, 'غير مصرح لك بصرف مستحقات الأطباء');
        }

        $request->validate([
            'amount' => 'required|numeric|min:1',
            'notes' => 'nullable|string|max:500',
        ]);

        $amount = (float) $request->input('amount');

        // حساب الرصيد المتاح
        $surgeries = Surgery::with(['additionalOperations', 'medicalDevices', 'payments'])
            ->where('doctor_id', $doctor->id)
            ->where('status', '!=', 'cancelled')
            ->where('payment_status', '!=', 'refunded')
            ->where(function ($q) {
                $q->whereIn('payment_status', ['paid', 'partial'])
                    ->orWhereHas('payments', fn ($pq) => $pq->where('payment_type', 'surgery')->where('amount', '>', 0));
            })
            ->get();

        $netEarned = 0.0;
        foreach ($surgeries as $surgery) {
            $netEarned += $surgery->calculateSurgeonFinancials()['net_earned'];
        }

        $totalPaid = (float) DoctorDue::where('doctor_id', $doctor->id)
            ->where('status', 'paid')
            ->where(function ($q) {
                $q->whereHas('payment', function ($pq) {
                    $pq->where('payment_type', 'surgery');
                })
                    ->orWhere('notes', 'like', '%عملي%')
                    ->orWhere('notes', 'like', '%جراح%');
            })
            ->sum('amount');

        $balance = max(0.0, $netEarned - $totalPaid);

        if ($amount > $balance) {
            return back()->with('error', 'المبلغ المطلوب صرفه ('.number_format($amount, 0).' د.ع) أكبر من الرصيد المتبقي المتاح للطبيب ('.number_format($balance, 0).' د.ع).');
        }

        DB::beginTransaction();
        try {
            $voucherNo = 'EXP-SURG-DOC-'.now()->format('ymd').'-'.rand(1000, 9999);
            DoctorDue::create([
                'doctor_id' => $doctor->id,
                'amount' => $amount,
                'status' => 'paid',
                'notes' => trim(($request->input('notes') ?? 'صرف مستحقات أتعاب عمليات جراحية').' [سند: '.$voucherNo.']'),
                'paid_by_id' => $user->id,
                'paid_at' => Carbon::now(),
            ]);

            DB::commit();

            return redirect()->route('cashier.surgeries.doctor-account', $doctor)
                ->with('success', 'تم تسجيل سند صرف مستحقات الجراح د. '.$doctor->user?->name.' بمبلغ '.number_format($amount, 0).' د.ع بنجاح.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'حدث خطأ أثناء تسجيل الصرف: '.$e->getMessage());
        }
    }

    /**
     * تصفية عملية جراحية محددة للطبيب
     */
    public function settleSingleSurgeryDoctorDue(Request $request, Doctor $doctor, Surgery $surgery)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view doctor accounts') && ! $user->can('process surgery payments')))) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'غير مصرح لك بصرف مستحقات الأطباء'], 403);
            }
            abort(403, 'غير مصرح لك بصرف مستحقات الأطباء');
        }

        $payment = $surgery->payments()->where('payment_type', 'surgery')->latest()->first();
        if (! $payment) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'لم يتم سداد هذه العملية في الكاشير بعد'], 422);
            }

            return back()->with('error', 'لم يتم سداد هذه العملية في الكاشير بعد');
        }

        $fin = $surgery->calculateSurgeonFinancials();
        $net = $fin['net_earned'];

        $due = DoctorDue::firstOrCreate(
            [
                'doctor_id' => $doctor->id,
                'payment_id' => $payment->id,
            ],
            [
                'amount' => $net,
                'status' => 'pending',
                'notes' => 'أتعاب عملية جراحية #'.$surgery->id,
            ]
        );

        if ($due->status === 'paid') {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'تم صرف مستحقات هذه العملية مسبقاً']);
            }

            return back()->with('warning', 'تم صرف مستحقات هذه العملية مسبقاً');
        }

        $due->update([
            'status' => 'paid',
            'amount' => $net,
            'paid_by_id' => $user->id,
            'paid_at' => Carbon::now(),
            'notes' => trim(($due->notes ?? '').' - تم الصرف والتصفية من كشف حساب الجراح'),
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'تمت تصفية وصرف مستحقات العملية #'.$surgery->id.' بنجاح',
                'paid_at' => $due->paid_at->format('Y-m-d H:i'),
                'paid_by' => $user->name,
            ]);
        }

        return back()->with('success', 'تمت تصفية وصرف مستحقات العملية بنجاح');
    }

    /**
     * عرض نموذج دفع العملية الجراحية
     */
    public function showSurgeryPaymentForm(Surgery $surgery)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بقبض وتثبيت دفعات العمليات الجراحية');
        }

        $this->reconcileVoidedSurgeryPayments($surgery);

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
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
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
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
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
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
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
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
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
     * حذف فحص أشعة معلق من العملية الجراحية
     */
    public function removeSurgeryRadiologyTest(Surgery $surgery, SurgeryRadiologyTest $radiologyTest)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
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
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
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
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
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
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('process surgery payments'))) {
            abort(403, 'غير مصرح لك بقبض وتثبيت دفعات العمليات الجراحية');
        }

        $this->reconcileVoidedSurgeryPayments($surgery);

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
            'surgery_payment_type' => 'nullable|in:full,partial',
            'surgery_custom_amount' => 'nullable|numeric|min:1',
            'pay_room' => 'nullable',
            'room_payment_type' => 'nullable|in:full,partial',
            'room_custom_amount' => 'nullable|numeric|min:1',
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
        }

        if (! $paySurgery && ! $payRoom && empty($payLabTests) && empty($payRadiologyTests) && empty($payExtraServices) && empty($payConsultations)) {
            return redirect()->back()
                ->with('error', 'يرجى تحديد عنصر واحد على الأقل للدفع')
                ->withInput();
        }

        DB::beginTransaction();
        try {
            $actualAmount = 0;
            $paidItems = [];

            // 1. Surgery Fee Payment
            $surgeryFeePaidThisTime = 0;
            if ($paySurgery) {
                if ($surgery->billing_status === 'pending_review') {
                    throw new \Exception('تم تعديل نوع أو تفاصيل هذه العملية وما زالت بانتظار اعتماد التسعيرة الجديدة من الحسابات؛ يمكنك استلام أجور الغرفة والفحوصات الآن.');
                }
                $surgery->load(['additionalOperations']);
                $targetSurgeryFee = $surgery->getTargetPatientSurgeryFee();
                $remainingSurgeryFee = max(0, $targetSurgeryFee - ($surgery->surgery_fee_paid_amount ?? 0));
                if ($remainingSurgeryFee > 0) {
                    if ($request->input('surgery_payment_type') === 'partial') {
                        $customAmount = floatval($request->input('surgery_custom_amount'));
                        if ($customAmount <= 0) {
                            throw new \Exception('المبلغ المحدد لدفع رسوم العملية غير صالح');
                        }
                        $surgeryFeePaidThisTime = min($customAmount, $remainingSurgeryFee);
                    } else {
                        $surgeryFeePaidThisTime = $remainingSurgeryFee;
                    }
                    $actualAmount += $surgeryFeePaidThisTime;
                }
            }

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

            $surgeryApproved = 0.0;
            $surgeryPatientShare = 0.0;
            $surgeryInsuranceShare = 0.0;
            if ($paySurgery && $surgeryFeePaidThisTime > 0) {
                $surgeryApproved = (float) $surgeryFeePaidThisTime;
                if ($isInsurance) {
                    // حساب حصة العملية الأساسية وحصص العمليات الإضافية المنفصلة (كاش vs تأمين)
                    $primaryOpFee = (float) ($surgery->surgery_fee ?? 0);
                    $primaryPaidAmount = min($primaryOpFee, $surgeryApproved);
                    $primaryPatShare = round($primaryPaidAmount * ($surgeryCopay / 100.0), 2);
                    $primaryInsShare = max(0.0, $primaryPaidAmount - $primaryPatShare);

                    $additionalPatShare = 0.0;
                    $additionalInsShare = 0.0;

                    foreach ($surgery->additionalOperations as $addOp) {
                        $addFee = (float) ($addOp->fee ?? 0);
                        if ($addFee <= 0) {
                            continue;
                        }

                        $isAddCash = ($addOp->coverage_type === 'cash');
                        $addPct = $isAddCash ? 100.0 : ($addOp->copay_percentage !== null ? (float) $addOp->copay_percentage : $surgeryCopay);

                        $pShare = round($addFee * ($addPct / 100.0), 2);
                        $iShare = max(0.0, $addFee - $pShare);

                        $additionalPatShare += $pShare;
                        $additionalInsShare += $iShare;
                    }

                    $surgeryPatientShare = $primaryPatShare + $additionalPatShare;
                    $surgeryInsuranceShare = $primaryInsShare + $additionalInsShare;
                    $paidItems[] = 'رسوم العملية الجراحية (الأساسية والإضافية)'.($isInclusive ? ' (شاملة)' : '').' - مدفوع: '.number_format($surgeryPatientShare, 0).' د.ع (إجمالي التسعيرة: '.number_format($surgeryApproved, 0).' د.ع | نسبة التحمل: '.$surgeryCopay.'%)';
                } else {
                    $surgeryPatientShare = $surgeryApproved;
                    $surgeryInsuranceShare = 0.0;
                    $paidItems[] = 'رسوم العملية الجراحية (الأساسية والإضافية)'.($isInclusive ? ' (شاملة)' : '').' - مدفوع: '.number_format($surgeryPatientShare, 0).' د.ع';
                }
            }

            // 2. Room Fee Payment
            $includedPackageItems = [];
            $doctorDeductionsAmount = 0.0;
            $roomFeePaidThisTime = 0;
            $roomApproved = 0.0;
            $roomPatientShare = 0.0;
            $roomInsuranceShare = 0.0;
            $stayDetails = $surgery->calculateStayDetails();
            $isStayIns = $isInsurance && ($stayDetails['is_insurance_calculated'] ?? false);
            $isRoomPackageIncluded = $isInclusive || ($request->has('package_included.room') && $request->input('package_included.room') == '1');

            if ($payRoom) {
                $remainingRoomFee = $isStayIns
                    ? max(0, ($stayDetails['patient_stay_share'] ?? 0) - ($surgery->room_fee_paid_amount ?? 0))
                    : max(0, ($surgery->room_fee ?? 0) - ($surgery->room_fee_paid_amount ?? 0));

                if ($remainingRoomFee > 0 || $isStayIns) {
                    $roomFeePaidThisTime = $remainingRoomFee;
                    if ($isRoomPackageIncluded) {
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
                        $paidItems[] = 'أجور الغرفة والإقامة - مدفوع: '.number_format($roomPatientShare, 0).' د.ع';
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

                            $labApproved += $appr;
                            $labPatientShare += $pShare;
                            $labInsuranceShare += $iShare;

                            $paidItems[] = 'تحليل: '.($lModel->name ?? 'غير محدد').' (غير مشمول بالعملية - '.number_format($pShare, 0).' د.ع)';
                        }
                    }
                }
            }

            // 4. Radiology Tests (الأشعة المرافقة)
            $pkgIncludedRad = (array) $request->input('package_included.radiology', []);
            $radApproved = 0.0;
            $radPatientShare = 0.0;
            $radInsuranceShare = 0.0;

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

                            $radApproved += $appr;
                            $radPatientShare += $pShare;
                            $radInsuranceShare += $iShare;

                            $paidItems[] = 'أشعة: '.($rModel->name ?? 'غير محدد').' (غير مشمولة - '.number_format($pShare, 0).' د.ع)';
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

            if (! empty($payExtraServices)) {
                $surgery->load('extraServices.service');
                foreach ($surgery->extraServices as $extraService) {
                    if (in_array($extraService->id, $payExtraServices) && $extraService->payment_status !== 'paid') {
                        // تحديث السعر إذا تم إدخال سعر مخصص من الكاشير
                        if (isset($extraPrices[$extraService->id])) {
                            $customPrice = max(0.0, (float) $extraPrices[$extraService->id]);
                            $qty = max(1, (int) $extraService->quantity);
                            $extraService->update([
                                'price' => $customPrice,
                                'total_amount' => $customPrice * $qty,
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

                            $paidItems[] = 'خدمة إضافية: '.$extraService->name.($extraService->quantity > 1 ? ' (×'.$extraService->quantity.')' : '').' - مدفوع: '.number_format($pShare, 0).' د.ع';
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
            $processedConsultations = [];

            if (! empty($payConsultations)) {
                $surgery->load(['consultations.doctor.user', 'consultations.doctor.department']);
                foreach ($surgery->consultations as $consultation) {
                    if (in_array($consultation->id, $payConsultations) && $consultation->payment_status !== 'paid') {
                        if (isset($consultationPrices[$consultation->id])) {
                            $customPrice = max(0.0, (float) $consultationPrices[$consultation->id]);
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

                            $paidItems[] = 'استشارة سريرية: د. '.$doctorName.' - مدفوع: '.number_format($pShare, 0).' د.ع';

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
                'notes' => $request->notes,
                'is_inclusive' => $isInclusive,
                'paid_at' => Carbon::now(),
            ]);

            // توليد قيد المقبوضات المحاسبي اليومي في المنظومة المالية الموحدة
            try {
                app(\App\Services\Accounting\FinancialRoutingService::class)->recordPaymentReceipt($payment, $user->id);
            } catch (\Throwable $e) {
                \Log::warning('Financial routing error for surgery payment #'.$payment->id.': '.$e->getMessage());
            }

            // تحديث مبالغ وحالة رسوم العملية
            if ($paySurgery) {
                $targetSurgeryFee = $surgery->getTargetPatientSurgeryFee();
                if ($isPartialPayment) {
                    $ancillariesPaid = $roomPatientShare + $labPatientShare + $radPatientShare + $extraPatientShare;
                    $creditedToSurgery = max(0.0, $patientPaidAmount - $ancillariesPaid);
                    $newSurgeryFeePaidAmount = ($surgery->surgery_fee_paid_amount ?? 0) + min($creditedToSurgery, $remainingSurgeryFee);
                } else {
                    $newSurgeryFeePaidAmount = ($surgery->surgery_fee_paid_amount ?? 0) + $surgeryFeePaidThisTime;
                }
                $surgeryFeePaidStatus = $newSurgeryFeePaidAmount >= $targetSurgeryFee ? 'paid' : 'partial';

                $surgery->update([
                    'surgery_fee_paid_amount' => $newSurgeryFeePaidAmount,
                    'surgery_fee_paid' => $surgeryFeePaidStatus,
                ]);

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
                if (isset($targetRoomFee) && $targetRoomFee > 0) {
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
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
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
                    $price = (float) ($labTest->included_deductible_price ?: ($labTest->labTest?->price ?? 0));
                    $isPkgIncluded = ! empty($packageIncludedLab[$labTest->id]);
                    $price = $isPkgIncluded ? 0 : (float) ($labTest->included_deductible_price ?: ($labTest->labTest?->price ?? 0));
                    $labTest->update([
                        'payment_status' => 'paid',
                        'status' => 'completed',
                    ]);
                    $totalDeductions += $price;
                    $deductedDescriptions[] = '- تحليل: '.($labTest->labTest?->name ?? 'فحص مخبري').' ('.number_format($price, 0).' د.ع)';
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
                    $price = (float) ($radTest->radiologyType?->base_price ?? 0);
                    $isPkgIncluded = ! empty($packageIncludedRad[$radTest->id]);
                    $price = $isPkgIncluded ? 0 : (float) ($radTest->radiologyType?->base_price ?? 0);
                    $radTest->update([
                        'payment_status' => 'paid',
                        'status' => 'completed',
                    ]);
                    $totalDeductions += $price;
                    $deductedDescriptions[] = '- أشعة: '.($radTest->radiologyType?->name ?? 'فحص أشعة').' ('.number_format($price, 0).' د.ع)';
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
                    $customPrice = isset($extraPrices[$extraService->id]) ? (float) $extraPrices[$extraService->id] : (float) ($extraService->total_amount ?? 0);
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
                $pendingDues = DoctorDue::where('status', 'pending')
                    ->where(function ($q) use ($surgery, $paymentIds) {
                        if (! empty($paymentIds)) {
                            $q->whereIn('payment_id', $paymentIds)
                                ->orWhere('notes', 'like', "%#{$surgery->id}%");
                        } else {
                            $q->where('notes', 'like', "%#{$surgery->id}%");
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

        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'حدث خطأ أثناء معالجة المرتجع: '.$e->getMessage());
        }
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
    public function emergencyStatements(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || ! $user->can('view emergency statements'))) {
            abort(403, 'غير مصرح لك بالوصول إلى كشوفات حسابات الطوارئ');
        }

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

            if ($payment->emergency) {
                // Services
                $servicesSum = \DB::table('emergency_emergency_service')
                    ->join('emergency_services', 'emergency_emergency_service.emergency_service_id', '=', 'emergency_services.id')
                    ->where('emergency_emergency_service.payment_id', $payment->id)
                    ->sum(\DB::raw('emergency_services.price * COALESCE(emergency_emergency_service.quantity, 1)'));

                // Labs
                $labRequestIds = \DB::table('emergency_lab_requests')
                    ->where('payment_id', $payment->id)
                    ->pluck('id');
                if ($labRequestIds->isNotEmpty()) {
                    $labsSum = \DB::table('emergency_lab_request_tests')
                        ->join('lab_tests', 'emergency_lab_request_tests.lab_test_id', '=', 'lab_tests.id')
                        ->whereIn('emergency_lab_request_tests.emergency_lab_request_id', $labRequestIds)
                        ->sum('lab_tests.price');
                }

                // Radiology
                $radiologyRequestIds = \DB::table('emergency_radiology_requests')
                    ->where('payment_id', $payment->id)
                    ->pluck('id');
                if ($radiologyRequestIds->isNotEmpty()) {
                    $radiologySum = \DB::table('emergency_radiology_request_types')
                        ->join('radiology_types', 'emergency_radiology_request_types.radiology_type_id', '=', 'radiology_types.id')
                        ->whereIn('emergency_radiology_request_types.emergency_radiology_request_id', $radiologyRequestIds)
                        ->sum('radiology_types.base_price');
                }

                // Follow-up
                if ($payment->emergency->follow_up_payment_id == $payment->id) {
                    $followUpSum = $payment->emergency->doctor_follow_up_fee;
                }
            }

            $totalServices += $servicesSum;
            $totalLabs += $labsSum;
            $totalRadiology += $radiologySum;
            $totalFollowUps += $followUpSum;
            $totalCollected += $payment->amount;

            $statements[] = [
                'payment' => $payment,
                'services_sum' => $servicesSum,
                'labs_sum' => $labsSum,
                'radiology_sum' => $radiologySum,
                'follow_up_sum' => $followUpSum,
                'total' => $payment->amount,
            ];
        }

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

        // حساب الملخصات المجمعة حسب الطبيب والملخص الشهري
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

                // ملخص حسب الطبيب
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

                // الكشف الشهري المجمع
                if (! isset($monthlyDoctorRevenues[$doctorId])) {
                    $monthlyDoctorRevenues[$doctorId] = [];
                }
                if (! isset($monthlyDoctorRevenues[$doctorId][$month])) {
                    $monthlyDoctorRevenues[$doctorId][$month] = 0;
                }
                $monthlyDoctorRevenues[$doctorId][$month]++;
            }
        }

        // تحويل المصفوفة لـ Collection وكائنات متوافقة مع الواجهة
        $groupedRevenues = collect($groupedRevenues)->sortByDesc('examination_count')->map(function ($item) {
            return (object) $item;
        });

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
