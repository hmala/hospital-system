<?php

namespace App\Http\Controllers;

use App\Exports\HealthInsuranceClaimsExport;
use App\Models\Accounting\Account;
use App\Models\Doctor;
use App\Models\HealthInsuranceCategory;
use App\Models\InsuranceClaimBatch;
use App\Models\Patient;
use App\Models\Payment;
use App\Services\Accounting\FinancialRoutingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class HealthInsuranceClaimController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'accountant', 'chief_accountant']);
            if (! $isAdmin && (! $user || (! $user->can('view insurance claims') && ! $user->can('manage health insurance') && ! $user->can('manage accounting')))) {
                abort(403, 'غير مصرح لك بالوصول إلى مطالبات وسجلات الضمان الصحي.');
            }

            return $next($request);
        });
    }

    /**
     * عرض جدول وسجلات مطالبات الضمان الصحي مع الفلاتر والمؤشرات التنفيذية
     */
    public function index(Request $request)
    {
        $query = $this->buildFilteredQuery($request);

        // حساب المؤشرات التنفيذية التراكمية بناءً على الفلاتر المحددة
        $kpiQuery = clone $query;
        $kpis = $kpiQuery->selectRaw('
            COUNT(payments.id) as total_claims,
            COUNT(DISTINCT payments.patient_id) as total_patients,
            COALESCE(SUM(payments.amount), 0) as total_patient_paid,
            COALESCE(SUM(payments.insurance_share), 0) as total_insurance_share,
            COALESCE(SUM(payments.amount + payments.insurance_share), 0) as total_gross
        ')->first();

        // التوزيع حسب فئات الضمان للفترة المحددة
        $categoryStatsQuery = clone $query;
        $categoryBreakdown = $categoryStatsQuery
            ->join('patients', 'payments.patient_id', '=', 'patients.id')
            ->leftJoin('health_insurance_categories', 'patients.health_insurance_category_id', '=', 'health_insurance_categories.id')
            ->selectRaw('
                COALESCE(health_insurance_categories.name, "بدون فئة") as cat_name,
                COALESCE(health_insurance_categories.code, "N/A") as cat_code,
                COUNT(payments.id) as claims_count,
                SUM(payments.insurance_share) as total_share
            ')
            ->groupBy('health_insurance_categories.id', 'health_insurance_categories.name', 'health_insurance_categories.code')
            ->orderByDesc('total_share')
            ->get();

        $viewMode = $request->input('view_mode', 'patient_grouped');

        // السجلات مجمعة حسب المريض
        $patientsPaginated = (clone $query)
            ->whereNotNull('payments.patient_id')
            ->selectRaw('
                payments.patient_id,
                COUNT(payments.id) as receipts_count,
                COALESCE(SUM(payments.amount + payments.insurance_share), 0) as total_gross,
                COALESCE(SUM(payments.amount), 0) as total_patient_paid,
                COALESCE(SUM(payments.insurance_share), 0) as total_insurance_share,
                MAX(payments.paid_at) as latest_paid_at
            ')
            ->groupBy('payments.patient_id')
            ->orderByDesc('latest_paid_at')
            ->paginate(15)
            ->appends($request->query());

        $patientIds = $patientsPaginated->pluck('patient_id')->filter()->values();

        $patientsMap = Patient::with(['user', 'healthInsuranceCategory'])
            ->whereIn('id', $patientIds)
            ->get()
            ->keyBy('id');

        $paymentsByPatient = (clone $query)
            ->whereIn('payments.patient_id', $patientIds)
            ->with([
                'appointment.department',
                'appointment.doctor.user',
                'request.visit.doctor.user',
                'requests.visit.doctor.user',
                'emergency.doctor.user',
                'surgery.doctor.user',
                'claimBatch',
                'cashier',
            ])
            ->orderByDesc('payments.paid_at')
            ->orderByDesc('payments.id')
            ->get()
            ->groupBy('patient_id');

        // الدفعات بدون مريض محدد إن وجدت
        $unassignedPayments = (clone $query)
            ->whereNull('payments.patient_id')
            ->with([
                'appointment.department',
                'appointment.doctor.user',
                'request.visit.doctor.user',
                'requests.visit.doctor.user',
                'emergency.doctor.user',
                'surgery.doctor.user',
                'claimBatch',
                'cashier',
            ])
            ->orderByDesc('payments.paid_at')
            ->get();

        // السجلات المسطحة التقليدية
        $claims = (clone $query)->with([
            'patient.healthInsuranceCategory',
            'appointment.department',
            'appointment.doctor.user',
            'request.visit.doctor.user',
            'requests.visit.doctor.user',
            'emergency.doctor.user',
            'surgery.doctor.user',
            'claimBatch',
            'cashier',
        ])
            ->orderByDesc('payments.paid_at')
            ->orderByDesc('payments.id')
            ->paginate(25)
            ->appends($request->query());

        $categories = HealthInsuranceCategory::orderBy('name')->get();
        $doctors = Doctor::with('user')->where('is_active', true)->get()->sortBy(function ($d) {
            return $d->user?->name;
        });

        $paymentTypes = Payment::PAYMENT_TYPES;

        // جلب مطالبات العناية المركزة للكبار (CCU / ICU) مع القيمة الأصلية للفحوصات المشمولة والباقي بذمة الضمان
        $ccuAdmissionsQ = \App\Models\IcuAdmission::with([
            'patient.user',
            'patient.healthInsuranceCategory',
            'bed',
            'ccuService',
            'ccuServiceLogs.ccuService',
            'medicalOrders.labTest',
            'medicalOrders.radiologyType',
            'ccuConsultations',
            'ccuPayments',
        ])->where('is_insured', true);

        if ($request->filled('from_date')) {
            $ccuAdmissionsQ->whereDate('admission_date', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $ccuAdmissionsQ->whereDate('admission_date', '<=', $request->input('to_date'));
        }
        if ($request->filled('search')) {
            $s = trim($request->input('search'));
            $ccuAdmissionsQ->whereHas('patient', function ($pq) use ($s) {
                $pq->where('national_id', 'like', "%{$s}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"));
            });
        }

        $ccuBillingService = app(\App\Services\CcuBillingService::class);
        $ccuClaimsList = $ccuAdmissionsQ->orderByDesc('admission_date')->get()->map(function ($adm) use ($ccuBillingService) {
            return [
                'admission' => $adm,
                'details' => $ccuBillingService->calculateStayDetails($adm),
            ];
        })->values();

        $ccuClaimsSummary = [
            'claims_count' => $ccuClaimsList->count(),
            'total_insurance_share' => $ccuClaimsList->sum(fn ($c) => $c['details']['insurance_grand_total']),
            'total_patient_share' => $ccuClaimsList->sum(fn ($c) => $c['details']['patient_grand_total']),
            'total_bundled_reference' => $ccuClaimsList->sum(fn ($c) => $c['details']['bundled_reference_total']),
            'total_collected' => $ccuClaimsList->sum(fn ($c) => $c['details']['hia_collected_amount']),
            'total_remaining_balance' => $ccuClaimsList->sum(fn ($c) => $c['details']['hia_remaining_balance']),
            'items' => $ccuClaimsList,
        ];

        // الوجبات الشهرية وإحصائياتها + المطابقة المحاسبية اللحظية مع حسابي 132111 و 132112
        $batchesQuery = InsuranceClaimBatch::with(['collectionAccount', 'collectionJournalEntry'])
            ->withCount(['payments as claims_count' => function ($q) {
                $q->whereNull('voided_at')->where('amount', '>=', 0)->where('claim_status', '!=', 'cancelled');
            }])
            ->withSum(['payments as total_claim_amount' => function ($q) {
                $q->whereNull('voided_at')->where('amount', '>=', 0)->where('claim_status', '!=', 'cancelled');
            }], 'insurance_share')
            ->orderByDesc('period_month')
            ->orderByDesc('id');

        if ($request->filled('insurance_type')) {
            $normFilterType = InsuranceClaimBatch::normalizeInsuranceType($request->input('insurance_type'));
            if ($normFilterType) {
                $batchesQuery->where('insurance_type', $normFilterType);
            }
        }

        $batches = $batchesQuery->get();
        $allBatchesForFilter = InsuranceClaimBatch::orderByDesc('period_month')->orderByDesc('id')->get();

        $hiOpenClaims = (float) Payment::whereNull('voided_at')
            ->where('amount', '>=', 0)
            ->whereIn('insurance_type', ['hi', 'health_insurance'])
            ->where(fn ($q) => $q->whereNull('claim_status')->orWhereNotIn('claim_status', ['settled', 'cancelled']))
            ->sum('insurance_share');

        $moiOpenClaims = (float) Payment::whereNull('voided_at')
            ->where('amount', '>=', 0)
            ->whereIn('insurance_type', ['moi', 'police'])
            ->where(fn ($q) => $q->whereNull('claim_status')->orWhereNotIn('claim_status', ['settled', 'cancelled']))
            ->sum('insurance_share');

        $hiAcc = Account::where('code', '132111')->first();
        $moiAcc = Account::where('code', '132112')->first();
        $hiGlBalance = $hiAcc ? (float) $hiAcc->getBalance() : 0.0;
        $moiGlBalance = $moiAcc ? (float) $moiAcc->getBalance() : 0.0;

        $reconciliation = [
            'hi_open_claims' => $hiOpenClaims,
            'hi_gl_balance' => $hiGlBalance,
            'hi_variance' => round($hiGlBalance - $hiOpenClaims, 2),
            'moi_open_claims' => $moiOpenClaims,
            'moi_gl_balance' => $moiGlBalance,
            'moi_variance' => round($moiGlBalance - $moiOpenClaims, 2),
        ];

        $depositAccounts = Account::where('company_id', 1)
            ->postable()
            ->where(function ($q) {
                $q->where('code', 'LIKE', '133%')
                    ->orWhere('code', 'LIKE', '134%');
            })
            ->orderBy('code')
            ->get();

        return view('insurance.claims.index', compact(
            'claims',
            'patientsPaginated',
            'patientsMap',
            'paymentsByPatient',
            'unassignedPayments',
            'viewMode',
            'kpis',
            'categoryBreakdown',
            'categories',
            'doctors',
            'paymentTypes',
            'ccuClaimsSummary',
            'batches',
            'allBatchesForFilter',
            'reconciliation',
            'depositAccounts'
        ));
    }

    /**
     * اعتماد وإرسال الوجبة الشهرية للجهة الضامنة
     */
    public function submitBatch(InsuranceClaimBatch $batch)
    {
        if ($batch->status === 'collected') {
            return back()->with('warning', "الوجبة [{$batch->batch_number}] محصّلة ومغلقة مسبقاً.");
        }

        $batch->update([
            'status' => 'submitted',
            'submitted_at' => now(),
            'submitted_by' => auth()->id(),
        ]);

        $batch->payments()
            ->whereNull('voided_at')
            ->where('claim_status', 'pending')
            ->update(['claim_status' => 'claimed']);

        return back()->with('success', "تم تثبيت وإرسال الوجبة [{$batch->batch_number}] إلى ({$batch->insurance_label}) بنجاح.");
    }

    /**
     * تحصيل وجبة مطالبات وإغلاقها بقيد محاسبي تلقائي (من البنك/الصندوق إلى 132111 أو 132112)
     */
    public function collectBatch(Request $request, InsuranceClaimBatch $batch, FinancialRoutingService $routingService)
    {
        $validated = $request->validate([
            'deposit_account_id' => 'required|exists:acc_accounts,id',
            'collected_amount' => 'required|numeric|min:1',
            'reference_no' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:500',
        ]);

        $depositAccount = Account::findOrFail($validated['deposit_account_id']);

        try {
            $entry = $routingService->recordInsuranceBatchCollection(
                $batch,
                $depositAccount,
                (float) $validated['collected_amount'],
                $validated['reference_no'] ?? null,
                $validated['notes'] ?? null,
                auth()->id()
            );

            return back()->with('success', "تم تحصيل وجبة [{$batch->batch_number}] وتوليد سند القيد رقم [{$entry->entry_number}] بمبلغ ".number_format((float) $validated['collected_amount']).' د.ع بنجاح.');
        } catch (\Throwable $e) {
            return back()->with('error', 'تعذر تحصيل الوجبة: '.$e->getMessage());
        }
    }

    /**
     * تصدير مطالبات الضمان الصحي المحددة إلى ملف Excel
     */
    public function export(Request $request)
    {
        $viewMode = $request->input('view_mode', 'patient_grouped');
        $query = $this->buildFilteredQuery($request);

        if ($viewMode === 'patient_grouped' || $viewMode === 'patient') {
            $patientAggregates = (clone $query)
                ->whereNotNull('payments.patient_id')
                ->selectRaw('
                    payments.patient_id,
                    COUNT(payments.id) as receipts_count,
                    COALESCE(SUM(payments.amount + payments.insurance_share), 0) as total_gross,
                    COALESCE(SUM(payments.amount), 0) as total_patient_paid,
                    COALESCE(SUM(payments.insurance_share), 0) as total_insurance_share,
                    MAX(payments.paid_at) as latest_paid_at
                ')
                ->groupBy('payments.patient_id')
                ->orderByDesc('latest_paid_at')
                ->get();

            $patientIds = $patientAggregates->pluck('patient_id')->filter()->values();

            $patientsMap = Patient::with(['user', 'healthInsuranceCategory'])
                ->whereIn('id', $patientIds)
                ->get()
                ->keyBy('id');

            $paymentsByPatient = (clone $query)
                ->whereIn('payments.patient_id', $patientIds)
                ->with([
                    'appointment.department',
                    'appointment.doctor.user',
                    'request.visit.doctor.user',
                    'requests.visit.doctor.user',
                    'emergency.doctor.user',
                    'surgery.doctor.user',
                ])
                ->get()
                ->groupBy('patient_id');

            $data = $patientAggregates->map(function ($agg) use ($patientsMap, $paymentsByPatient) {
                $patient = $patientsMap->get($agg->patient_id);
                $payments = $paymentsByPatient->get($agg->patient_id, collect());

                $doctors = $payments->map(fn ($p) => $p->attending_doctor_name)->filter()->unique()->values()->implode(', ');
                $depts = $payments->map(fn ($p) => $p->payment_type_name)->filter()->unique()->values()->implode(', ');

                return [
                    'patient_id' => $agg->patient_id,
                    'patient' => $patient,
                    'receipts_count' => $agg->receipts_count,
                    'total_gross' => $agg->total_gross,
                    'total_patient_paid' => $agg->total_patient_paid,
                    'total_insurance_share' => $agg->total_insurance_share,
                    'doctors' => $doctors ?: '—',
                    'departments' => $depts ?: '—',
                    'latest_paid_at' => $agg->latest_paid_at,
                ];
            });

            $fileName = 'insurance_claims_by_patient_'.now()->format('Y_m_d_His').'.xlsx';

            return Excel::download(new HealthInsuranceClaimsExport($data, 'patient'), $fileName);
        } else {
            $claims = $query->with([
                'patient.healthInsuranceCategory',
                'appointment.department',
                'appointment.doctor.user',
                'request.visit.doctor.user',
                'requests.visit.doctor.user',
                'emergency.doctor.user',
                'surgery.doctor.user',
                'claimBatch',
                'cashier',
            ])
                ->orderByDesc('payments.paid_at')
                ->orderByDesc('payments.id')
                ->get();

            $fileName = 'insurance_claims_by_receipt_'.now()->format('Y_m_d_His').'.xlsx';

            return Excel::download(new HealthInsuranceClaimsExport($claims, 'receipt'), $fileName);
        }
    }

    /**
     * بناء استعلام المطالبات المفلتَر
     */
    protected function buildFilteredQuery(Request $request)
    {
        $query = Payment::whereNotNull('payments.paid_at')
            ->whereNull('payments.voided_at')
            ->where('payments.amount', '>=', 0)
            ->where(function ($q) {
                $q->whereNull('payments.claim_status')
                    ->orWhere('payments.claim_status', '!=', 'cancelled');
            })
            ->where(function ($q) {
                $q->where('payments.insurance_share', '>', 0)
                    ->orWhereIn('payments.insurance_type', ['hi', 'moi', 'syndicate', 'private']);
            });

        // 1. فلترة الفترة الزمنية والتاريخ
        $quickPeriod = $request->input('quick_period');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        if ($quickPeriod) {
            switch ($quickPeriod) {
                case 'today':
                    $query->whereDate('payments.paid_at', Carbon::today());
                    break;
                case 'yesterday':
                    $query->whereDate('payments.paid_at', Carbon::yesterday());
                    break;
                case 'this_week':
                    $query->whereBetween('payments.paid_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
                    break;
                case 'this_month':
                    $query->whereBetween('payments.paid_at', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()]);
                    break;
                case 'last_month':
                    $query->whereBetween('payments.paid_at', [
                        Carbon::now()->subMonth()->startOfMonth(),
                        Carbon::now()->subMonth()->endOfMonth(),
                    ]);
                    break;
                case 'this_year':
                    $query->whereBetween('payments.paid_at', [Carbon::now()->startOfYear(), Carbon::now()->endOfYear()]);
                    break;
                case 'all':
                    // لا يتم تطبيق قيد زمني
                    break;
            }
        } else {
            if ($fromDate) {
                $query->whereDate('payments.paid_at', '>=', $fromDate);
            }
            if ($toDate) {
                $query->whereDate('payments.paid_at', '<=', $toDate);
            }
        }

        // 2. فلترة فئة الضمان الصحي
        if ($request->filled('category_id')) {
            $catId = $request->input('category_id');
            $query->whereHas('patient', function ($q) use ($catId) {
                $q->where('health_insurance_category_id', $catId);
            });
        }

        // 3. فلترة نوع التأمين (دعم التطبيع للضمان الصحي HI وقوى الأمن الداخلي MOI)
        if ($request->filled('insurance_type')) {
            $insType = strtolower(trim((string) $request->input('insurance_type')));
            $matchingTypes = match ($insType) {
                'hi', 'health_insurance' => ['hi', 'health_insurance'],
                'moi', 'police' => ['moi', 'police'],
                default => [$insType],
            };
            $query->where(function ($q) use ($matchingTypes) {
                $q->whereIn('payments.insurance_type', $matchingTypes)
                    ->orWhere(function ($sq) use ($matchingTypes) {
                        $sq->whereNull('payments.insurance_type')
                            ->whereHas('patient', fn ($pq) => $pq->whereIn('insurance_type', $matchingTypes));
                    });
            });
        }

        // 3.1 فلترة حسب رقم الوجبة الشهرية
        if ($request->filled('batch_id')) {
            $query->where('payments.insurance_claim_batch_id', (int) $request->input('batch_id'));
        }

        // 3.2 فلترة حسب حالة المطالبة
        if ($request->filled('claim_status')) {
            $query->where('payments.claim_status', $request->input('claim_status'));
        }

        // 4. فلترة القسم / نوع الخدمة
        if ($request->filled('payment_type')) {
            $query->where('payments.payment_type', $request->input('payment_type'));
        }

        // 5. فلترة الطبيب (سواء في الاستشارية أو عبر الزيارة والطلب أو الطوارئ أو العمليات)
        if ($request->filled('doctor_id')) {
            $doctorId = $request->input('doctor_id');
            $query->where(function ($q) use ($doctorId) {
                $q->whereHas('appointment', function ($aq) use ($doctorId) {
                    $aq->where('doctor_id', $doctorId);
                })
                    ->orWhereHas('request.visit', function ($vq) use ($doctorId) {
                        $vq->where('doctor_id', $doctorId);
                    })
                    ->orWhereHas('requests.visit', function ($vq) use ($doctorId) {
                        $vq->where('doctor_id', $doctorId);
                    })
                    ->orWhereHas('emergency', function ($eq) use ($doctorId) {
                        $eq->where('doctor_id', $doctorId);
                    })
                    ->orWhereHas('surgery', function ($sq) use ($doctorId) {
                        $sq->where('doctor_id', $doctorId);
                    });
            });
        }

        // 6. البحث النصي (اسم المريض، رقم المطالبة، رقم الوجبة، رقم باج/بطاقة الضمان، رقم الإيصال، رقم الهاتف، الرقم الوطني)
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('payments.receipt_number', 'like', "%{$search}%")
                    ->orWhere('payments.claim_number', 'like', "%{$search}%")
                    ->orWhere('payments.insurance_card_no', 'like', "%{$search}%")
                    ->orWhere('payments.description', 'like', "%{$search}%")
                    ->orWhereHas('claimBatch', function ($bq) use ($search) {
                        $bq->where('batch_number', 'like', "%{$search}%");
                    })
                    ->orWhereHas('patient', function ($pq) use ($search) {
                        $pq->where('national_id', 'like', "%{$search}%")
                            ->orWhere('insurance_card_no', 'like', "%{$search}%")
                            ->orWhere('insurance_number', 'like', "%{$search}%")
                            ->orWhereHas('user', function ($uq) use ($search) {
                                $uq->where('name', 'like', "%{$search}%")
                                    ->orWhere('phone', 'like', "%{$search}%");
                            });
                    });
            });
        }

        return $query;
    }
}
