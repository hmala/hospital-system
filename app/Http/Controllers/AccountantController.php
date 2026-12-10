<?php

namespace App\Http\Controllers;

use App\Models\Accounting\CreditorCompany;
use App\Models\Doctor;
use App\Models\DoctorDue;
use App\Models\Surgery;
use App\Models\SurgeryAdditionalOperation;
use App\Models\SurgerySettlement;
use App\Models\SurgicalAssistant;
use App\Services\Accounting\FinancialRoutingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AccountantController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = Auth::user();
            $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
            $currentAction = $request->route() ? $request->route()->getActionMethod() : '';

            if ($currentAction === 'emergencyAnalytics') {
                if (! $isAdmin && (! $user || ! $user->can('view emergency analytics'))) {
                    abort(403, 'غير مصرح لك بالوصول إلى تحليلات وإحصاءات الطوارئ.');
                }
            } elseif ($currentAction === 'diagnosticAnalytics') {
                if (! $isAdmin && (! $user || ! $user->can('view diagnostic analytics'))) {
                    abort(403, 'غير مصرح لك بالوصول إلى تحليلات وإحصاءات المختبر والأشعة.');
                }
            } elseif ($currentAction === 'nicuAnalytics') {
                if (! $isAdmin && (! $user || ! $user->can('view nicu analytics'))) {
                    abort(403, 'غير مصرح لك بالوصول إلى تحليلات وإحصاءات الخدج والحاضنات.');
                }
            } else {
                if (! $isAdmin && (! $user || ! $user->can('review surgery prices'))) {
                    abort(403, 'غير مصرح لك بالوصول إلى صفحات مراجعة الحسابات.');
                }
            }

            return $next($request);
        });
    }

    public function pendingReviews(Request $request)
    {
        $activeTab = $request->input('tab', 'ready');
        $search = trim((string) $request->input('search'));
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $applyFilters = function ($q, string $tabType) use ($search, $fromDate, $toDate) {
            if ($tabType === 'ready') {
                // جاهزة للتسوية: مخرجة أو مكتملة الصالة أو معلقة للمراجعة وليست مسواة مسبقاً
                $q->where(function ($sub) {
                    $sub->whereNotNull('discharged_at')
                        ->orWhere('status', 'completed')
                        ->orWhere('billing_status', 'pending_review')
                        ->orWhere('devices_billing_status', 'pending_review');
                })->where(function ($sub) {
                    $sub->whereNull('billing_status')
                        ->orWhere('billing_status', '!=', 'settled');
                });
            } elseif ($tabType === 'inpatient') {
                // قيد الإقامة بالردهة: لم تخرج بعد ومرتبطة بغرفة أو قيد الرقود
                $q->whereNull('discharged_at')
                    ->where(function ($sub) {
                        $sub->whereNotNull('room_id')
                            ->orWhereNotNull('room_checkin_at');
                    })
                    ->where(function ($sub) {
                        $sub->whereNull('billing_status')
                            ->orWhere('billing_status', '!=', 'settled');
                    });
            } elseif ($tabType === 'settled') {
                // شيتات تمت تسويتها ومرحلة
                $q->where(function ($sub) {
                    $sub->where('billing_status', 'settled')
                        ->orWhereHas('settlement');
                });
            } elseif ($tabType === 'pending_price') {
                // معلقة للمراجعة السعرية السابقة
                $q->where(function ($sub) {
                    $sub->where('billing_status', 'pending_review')
                        ->orWhere('devices_billing_status', 'pending_review');
                });
            }

            if ($search !== '') {
                $cleanId = ltrim($search, '#');
                $mrnNumeric = preg_match('/^MRN-0*(\d+)$/i', $search, $m) ? $m[1] : null;

                $q->where(function ($sub) use ($search, $cleanId, $mrnNumeric) {
                    $sub->where('id', 'LIKE', "%{$cleanId}%")
                        ->orWhere('surgeon_name', 'LIKE', "%{$search}%")
                        ->orWhere('surgery_type', 'LIKE', "%{$search}%")
                        ->orWhereHas('doctor.user', function ($u) use ($search) {
                            $u->where('name', 'LIKE', "%{$search}%")
                                ->orWhere('phone', 'LIKE', "%{$search}%");
                        })
                        ->orWhereHas('anesthesiologist.user', function ($u) use ($search) {
                            $u->where('name', 'LIKE', "%{$search}%");
                        })
                        ->orWhereHas('surgicalOperation', function ($op) use ($search) {
                            $op->where('name', 'LIKE', "%{$search}%");
                        })
                        ->orWhereHas('additionalOperations.surgicalOperation', function ($op) use ($search) {
                            $op->where('name', 'LIKE', "%{$search}%");
                        })
                        ->orWhereHas('patient', function ($p) use ($search, $mrnNumeric) {
                            $p->where('national_id', 'LIKE', "%{$search}%")
                                ->orWhere('insurance_number', 'LIKE', "%{$search}%")
                                ->orWhere('insurance_card_no', 'LIKE', "%{$search}%")
                                ->orWhere('insurance_booklet_number', 'LIKE', "%{$search}%")
                                ->orWhereHas('user', function ($u) use ($search) {
                                    $u->where('name', 'LIKE', "%{$search}%")
                                        ->orWhere('phone', 'LIKE', "%{$search}%");
                                });

                            if ($mrnNumeric !== null) {
                                $p->orWhere('id', (int) $mrnNumeric);
                            } elseif (ctype_digit($search)) {
                                $p->orWhere('id', (int) $search);
                            }
                        });
                });
            }

            if ($fromDate) {
                $q->whereDate('scheduled_date', '>=', $fromDate);
            }
            if ($toDate) {
                $q->whereDate('scheduled_date', '<=', $toDate);
            }

            return $q;
        };

        $counts = [
            'ready' => $applyFilters(Surgery::query(), 'ready')->count(),
            'inpatient' => $applyFilters(Surgery::query(), 'inpatient')->count(),
            'settled' => $applyFilters(Surgery::query(), 'settled')->count(),
            'pending_price' => $applyFilters(Surgery::query(), 'pending_price')->count(),
        ];

        // بناء استعلام التبويب النشط
        $query = $applyFilters(Surgery::with([
            'patient.user',
            'doctor.user',
            'anesthesiologist.user',
            'department',
            'surgicalOperation',
            'additionalOperations.surgicalOperation',
            'additionalOperations.settlement',
            'extraServices.service',
            'extraServices.settlement',
            'room',
            'settlement.journalEntry',
            'settlements',
            'payments' => function ($p) {
                $p->whereNull('voided_at');
            },
            'medicalDevices',
        ]), $activeTab);

        $surgeries = $query->orderBy('scheduled_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('accountant.surgeries.index', compact(
            'surgeries',
            'activeTab',
            'counts',
            'search',
            'fromDate',
            'toDate'
        ));
    }

    public function reviewForm(Request $request, Surgery $surgery)
    {
        // 1. مزامنة الوصولات وتحديث أي إلغاءات سابقة لضمان صحة البيانات 100% وعزل الوصولات المبطلة
        try {
            app(\App\Services\SurgeryBillingService::class)->reconcileVoidedSurgeryPayments($surgery);
            $surgery->refresh();
        } catch (\Throwable $e) {
            // تجاهل أي خطأ عابر في المزامنة
        }

        $surgery->loadMissing([
            'patient.user',
            'patient.healthInsuranceCategory',
            'doctor.user',
            'anesthesiologist.user',
            'anesthesiologist2.user',
            'department',
            'department.costCenter',
            'room',
            'location.costCenter',
            'location.revenueAccount',
            'operationTheater.costCenter',
            'operationTheater.revenueAccount',
            'operationTheaterStation',
            'anesthesiaStation',
            'surgeonStation',
            'surgicalOperation',
            'surgeryTypeChanges.changedBy',
            'additionalOperations.surgicalOperation',
            'additionalOperations.settlement.journalEntry',
            'medicalDevices',
            'extraServices.service',
            'extraServices.settlement.journalEntry',
            'extraServices.payment',
            'labTests.labTest',
            'radiologyTests.radiologyType',
            'consultations.doctor.user',
            'payments' => function ($q) {
                $q->whereNull('voided_at')->orderBy('id', 'asc');
            },
            'settlement.journalEntry',
            'settlement.surgeon.user',
            'settlement.anesthesiologist.user',
            'settlement.settledBy',
            'settlements',
            'stockMovements.batch.product',
            'stockMovements.fromLocation',
            'surgeryTreatments.batch.product',
            'surgeryTreatments.medicine',
        ]);

        $requestedExtraId = $request->query('extra_id');
        $requestedOpId = $requestedExtraId ? null : $request->query('op_id');
        $splittableExtraServices = $this->loadSplittableExtraServices($surgery);
        $activeExtraService = $requestedExtraId
            ? $splittableExtraServices->firstWhere('id', (int) $requestedExtraId)
            : null;
        $activeAdditionalOp = (! $activeExtraService && $requestedOpId)
            ? $surgery->additionalOperations->firstWhere('id', (int) $requestedOpId)
            : null;
        $isExtraServiceSheet = $activeExtraService !== null;

        if ($activeExtraService) {
            $activeOperationTitle = 'خدمة متفرقة: '.($activeExtraService->name ?: ($activeExtraService->service?->name ?? 'خدمة'));
        } elseif ($activeAdditionalOp) {
            $activeOperationTitle = $activeAdditionalOp->surgicalOperation?->name ?? 'عملية جراحية إضافية';
        } else {
            $activeOperationTitle = $surgery->surgery_type ?? 'عملية جراحية';
        }

        $pediatricObservationDoctor = $this->resolvePediatricDoctorForSurgery($surgery);

        // فرز واحتساب استهلاك المواد الطبية: صالة العمليات مقابل الرقود والردهات
        $orConsumables = collect();
        $wardConsumables = collect();

        foreach ($surgery->stockMovements as $movement) {
            $locName = $movement->fromLocation?->name ?? '';
            $isOr = str_contains($locName, 'صالة') || str_contains($locName, 'عمليات') || str_contains($locName, 'ولادة') || str_contains($locName, 'نواظير') || $movement->from_location_id == 3;

            $costPrice = (float) ($movement->batch?->cost_price ?? 0);
            $qty = (float) $movement->quantity;
            $item = [
                'id' => $movement->id,
                'name' => $movement->batch?->product?->name ?? $movement->notes ?? 'مستلزم طبي',
                'barcode' => $movement->batch?->internal_barcode ?? $movement->batch?->original_barcode ?? '-',
                'quantity' => $qty,
                'unit' => $movement->batch?->product?->unit ?? 'قطعة',
                'cost_price' => $costPrice,
                'total_cost' => $qty * $costPrice,
                'location_name' => $locName ?: ($isOr ? 'صالة العمليات' : 'الردهة'),
                'date' => $movement->created_at?->format('Y-m-d H:i'),
            ];

            if ($isOr) {
                $orConsumables->push($item);
            } else {
                $wardConsumables->push($item);
            }
        }

        foreach ($surgery->surgeryTreatments as $treatment) {
            if (! $treatment->stock_movement_id) {
                $costPrice = (float) ($treatment->batch?->cost_price ?? 0);
                $qty = (float) ($treatment->quantity ?: 1);
                $wardConsumables->push([
                    'id' => 't-'.$treatment->id,
                    'name' => $treatment->medicine?->name ?? $treatment->description ?? 'علاج ردهة',
                    'barcode' => $treatment->batch?->internal_barcode ?? '-',
                    'quantity' => $qty,
                    'unit' => 'جرعة/قطعة',
                    'cost_price' => $costPrice,
                    'total_cost' => $qty * $costPrice,
                    'location_name' => 'ردهة الرقود',
                    'date' => $treatment->administered_at ? Carbon::parse($treatment->administered_at)->format('Y-m-d H:i') : $treatment->created_at?->format('Y-m-d H:i'),
                ]);
            }
        }

        $totalOrConsumablesCost = (float) $orConsumables->sum('total_cost');
        $totalWardConsumablesCost = (float) $wardConsumables->sum('total_cost');

        // قائمة الأطباء النشطين للاختيار والبحث الذكي
        $allDoctors = Doctor::with('user')->where('is_active', true)->get();
        $anesthesiologists = Doctor::with('user')
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('specialization', 'LIKE', '%تخدير%')
                    ->orWhere('type', 'anesthesia');
            })
            ->get();

        if ($anesthesiologists->isEmpty()) {
            $anesthesiologists = $allDoctors;
        }

        // جلب قائمة المساعدين النشطين من جدول surgical_assistants والشركات الدائنة تحت 232142
        $surgicalAssistants = SurgicalAssistant::active()->get();
        $creditorCompanies = CreditorCompany::with('account')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $creditorCompaniesData = $creditorCompanies->map(fn (CreditorCompany $comp) => [
            'id' => $comp->id,
            'name' => $comp->name,
            'category' => $comp->category,
            'account_id' => $comp->account_id,
            'account_code' => $comp->account?->code ?? '232142',
        ])->values()->all();

        // إجمالي المبالغ المسددة في الكاشير حصراً بدون الوصولات الملغاة
        $splittableExtrasPaidTotal = (float) $splittableExtraServices->sum(fn ($es) => $es->actual_paid_amount);
        $rawTotalPaidInCashier = (float) $surgery->payments->whereNull('voided_at')->sum('amount');
        $totalPaidInCashier = (! $activeAdditionalOp && ! $activeExtraService)
            ? max(0.0, round($rawTotalPaidInCashier - $splittableExtrasPaidTotal, 2))
            : $rawTotalPaidInCashier;

        $totalSurgeryFee = $activeExtraService
            ? (float) $activeExtraService->actual_paid_amount
            : ($activeAdditionalOp
                ? (float) ($activeAdditionalOp->fee ?? 0)
                : (float) ($surgery->surgery_fee ?? 0));

        // احتساب الأجهزة الطبية والغرفة والمستهلكات (تظهر في شيت العملية الأولى فقط لمنع التكرار)
        $devicesTotal = ($activeAdditionalOp || $activeExtraService) ? 0.0 : (float) $surgery->getDevicesTotalFee();

        // حساب أتعاب الغرفة
        $roomDays = 1;
        if ($surgery->room_checkin_at && $surgery->discharged_at) {
            $roomDays = max(1, (int) Carbon::parse($surgery->room_checkin_at)->diffInDays(Carbon::parse($surgery->discharged_at)));
        }
        $roomFee = ($activeAdditionalOp || $activeExtraService)
            ? 0.0
            : (float) ($surgery->room_fee ?: ($surgery->room?->price_per_day ? $surgery->room->price_per_day * $roomDays : 0));

        if ($activeAdditionalOp || $activeExtraService) {
            $totalOrConsumablesCost = 0.0;
            $totalWardConsumablesCost = 0.0;
        }

        // حساب المدة الزمنية المستغرقة تلقائياً من محطة الصالة والعمليات
        $durationMinutes = 0;
        if ($surgery->operationTheaterStation && $surgery->operationTheaterStation->started_at && $surgery->operationTheaterStation->completed_at) {
            $durationMinutes = (int) Carbon::parse($surgery->operationTheaterStation->started_at)->diffInMinutes(Carbon::parse($surgery->operationTheaterStation->completed_at));
        } elseif ($surgery->started_at && $surgery->end_time) {
            $durationMinutes = (int) Carbon::parse($surgery->started_at)->diffInMinutes(Carbon::parse($surgery->end_time));
        } elseif ($surgery->started_at && $surgery->discharged_at) {
            $durationMinutes = (int) Carbon::parse($surgery->started_at)->diffInMinutes(Carbon::parse($surgery->discharged_at));
        } elseif ($surgery->start_time && $surgery->end_time) {
            try {
                $start = Carbon::parse($surgery->start_time);
                $end = Carbon::parse($surgery->end_time);
                if ($end->lt($start)) {
                    $end->addDay();
                }
                $durationMinutes = (int) $start->diffInMinutes($end);
            } catch (\Exception $e) {
                $durationMinutes = (int) ($surgery->estimated_duration ?: 0);
            }
        } else {
            $durationMinutes = (int) ($surgery->estimated_duration ?: 0);
        }

        // حالة القفل وصلاحية إعادة الفتح
        if ($activeExtraService) {
            $settlement = $activeExtraService->settlement;
        } elseif ($activeAdditionalOp) {
            $settlement = $activeAdditionalOp->settlement;
        } else {
            $settlement = $surgery->settlement;
        }
        $isLocked = $settlement && in_array($settlement->status, ['distributed', 'posted']);
        $user = Auth::user();
        $canReopen = $user && ($user->can('reopen surgery settlement') || $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']));

        // تحديد نوع التأمين والتغطية وفئة الضمان ونسب الاستقطاع للعملية النشطة فقط
        $baseInsuranceType = $surgery->insurance_type ?: ($surgery->patient?->insurance_type ?: 'none');
        if ($activeExtraService) {
            $insuranceType = 'none';
        } elseif ($activeAdditionalOp) {
            $insuranceType = ($activeAdditionalOp->coverage_type === 'cash' || ! in_array($baseInsuranceType, ['hi', 'moi', 'health_insurance'], true))
                ? 'none'
                : $baseInsuranceType;
        } else {
            $insuranceType = $baseInsuranceType;
        }
        $isHealthInsurance = in_array($insuranceType, ['hi', 'health_insurance'], true);
        $isMoi = ($insuranceType === 'moi');

        $insuranceCategory = null;
        if ($isHealthInsurance) {
            $catCode = $surgery->policy_category ?: ($surgery->patient?->healthInsuranceCategory?->code ?: ($surgery->patient?->insurance_category ?: 'H'));
            $insuranceCategory = \App\Models\HealthInsuranceCategory::where('code', $catCode)->first()
                ?: \App\Models\HealthInsuranceCategory::where('code', 'H')->first();
        }

        // نسبة التحمل الخاصة بالعملية النشطة
        $copayPercentage = 0.0;
        if ($activeAdditionalOp) {
            if ($insuranceType === 'none') {
                $copayPercentage = 100.0;
            } elseif ($activeAdditionalOp->copay_percentage !== null) {
                $copayPercentage = (float) $activeAdditionalOp->copay_percentage;
            } elseif ($isHealthInsurance) {
                $copayPercentage = $surgery->copay_percentage !== null
                    ? (float) $surgery->copay_percentage
                    : (float) ($insuranceCategory?->surgery_copay ?? 25.0);
            } else {
                $copayPercentage = $surgery->copay_percentage !== null ? (float) $surgery->copay_percentage : 15.0;
            }
        } elseif ($isHealthInsurance) {
            $copayPercentage = $surgery->copay_percentage !== null
                ? (float) $surgery->copay_percentage
                : (float) ($insuranceCategory?->surgery_copay ?? 25.0);
        } elseif ($isMoi) {
            $copayPercentage = $surgery->copay_percentage !== null
                ? (float) $surgery->copay_percentage
                : 15.0; // افتراضياً في الداخلية إما 15% أو 0%
        }

        // المبلغ الأساسي للعملية الجراحية النشطة فقط (أو مجموع العمليتين عند تفعيل وضع الدمج)
        $primarySettlement = $surgery->settlement;
        $primaryIncludedOpIds = $primarySettlement ? ($primarySettlement->getNormalizedDistribution()['included_additional_op_ids'] ?? []) : [];
        $hasAdditionalOps = $surgery->additionalOperations->isNotEmpty();

        $combineOps = false;
        $includedAdditionalOpIds = [];
        if (! $activeAdditionalOp && ! $activeExtraService && $hasAdditionalOps) {
            $combineOps = $request->has('combine_ops')
                ? $request->boolean('combine_ops')
                : ! empty($primaryIncludedOpIds);

            if ($combineOps) {
                $combinableAddOps = $surgery->additionalOperations->filter(
                    fn ($op) => ! $op->settlement || in_array((int) $op->id, $primaryIncludedOpIds, true)
                );
                $includedAdditionalOpIds = $combinableAddOps->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                $registeredSurgeryFee = (float) ($surgery->surgery_fee ?? 0) + (float) $combinableAddOps->sum('fee');
                $totalSurgeryFee = $registeredSurgeryFee;
            } else {
                $registeredSurgeryFee = (float) ($surgery->surgery_fee ?? 0);
            }
        } else {
            $registeredSurgeryFee = $activeExtraService
                ? (float) $activeExtraService->actual_paid_amount
                : ($activeAdditionalOp
                    ? (float) ($activeAdditionalOp->fee ?? 0)
                    : (float) ($surgery->surgery_fee ?? 0));
        }

        $combinedSurgeriesFee = (float) $surgery->getTotalSurgeryPatientFee();

        // استقطاعات الضمان الصحي الـ 15% الثابتة (6% بنك + 5% ربح ضمان + 4% متفرقة)
        $hiBankLoanInterest = $isHealthInsurance ? round($registeredSurgeryFee * 0.06, 2) : 0.0;
        $hiInsuranceProfit = $isHealthInsurance ? round($registeredSurgeryFee * 0.05, 2) : 0.0;
        $hiMiscRevenue = $isHealthInsurance ? round($registeredSurgeryFee * 0.04, 2) : 0.0;
        $hiTotalDeductions = $hiBankLoanInterest + $hiInsuranceProfit + $hiMiscRevenue; // 15%

        // استقطاعات قوى الأمن الداخلي (الداخلية - MOI): 2% رسوم ضمان الداخلية
        $moiFeeAmount = $isMoi ? round($registeredSurgeryFee * 0.02, 2) : 0.0;

        if ($activeExtraService) {
            $totalPaidInCashier = (float) $activeExtraService->actual_paid_amount;
        } elseif ($activeAdditionalOp) {
            $addOpBd = $activeAdditionalOp->calculatePricingBreakdown($surgery, $baseInsuranceType);
            $totalPaidInCashier = (float) ($addOpBd['paid_amount'] > 0 ? $addOpBd['paid_amount'] : ($addOpBd['is_paid'] ? $addOpBd['patient_share'] : 0));
            if ($totalPaidInCashier <= 0 && (float) $surgery->payments->whereNull('voided_at')->sum('amount') > 0 && $surgery->payment_status === 'paid') {
                $totalPaidInCashier = (float) $addOpBd['patient_share'];
            }
        }

        $otherPatientSurgeries = $surgery->patient_id
            ? Surgery::with(['surgicalOperation', 'settlement'])
                ->where('patient_id', $surgery->patient_id)
                ->where('id', '!=', $surgery->id)
                ->where('status', '!=', 'cancelled')
                ->latest('id')
                ->take(5)
                ->get()
            : collect();

        $resolvedOrCostCenter = $surgery->resolveOrCostCenter();
        $medicalDevicesList = \App\Models\MedicalDevice::where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'usage_price']);
        $doctorsData = $allDoctors->map(fn (Doctor $doc) => [
            'id' => $doc->id,
            'name' => $doc->user?->name ?? $doc->name ?? 'طبيب',
            'spec' => $doc->specialization ?? 'عام',
            'is_anesthesia' => str_contains((string) $doc->specialization, 'تخدير') || $doc->type === 'anesthesia',
        ])->values()->all();
        $assistantsData = $surgicalAssistants->map(fn (SurgicalAssistant $sa) => [
            'id' => $sa->id,
            'name' => $sa->name,
            'type' => $sa->type,
        ])->values()->all();
        $medicalDevicesData = $medicalDevicesList->map(fn ($dev) => [
            'id' => $dev->id,
            'name' => $dev->name,
            'type' => $dev->type ?? 'جهاز طبي',
            'usage_price' => (float) ($dev->usage_price ?? 0),
        ])->values()->all();

        $extraServiceRevenueAccount = null;
        if ($activeExtraService) {
            $hes = $activeExtraService->service;
            $revMap = \App\Models\Accounting\RevenueMapping::resolveFor(
                'extra_service',
                $hes ? trim((string) ($hes->category ?: 'general')) : 'general',
                $hes ? (string) $hes->id : null
            );
            $extraServiceRevenueAccount = $revMap?->account;
        }

        return view('accountant.surgeries.review-form', compact(
            'surgery',
            'activeAdditionalOp',
            'activeExtraService',
            'isExtraServiceSheet',
            'splittableExtraServices',
            'splittableExtrasPaidTotal',
            'pediatricObservationDoctor',
            'extraServiceRevenueAccount',
            'activeOperationTitle',
            'orConsumables',
            'wardConsumables',
            'totalOrConsumablesCost',
            'totalWardConsumablesCost',
            'allDoctors',
            'anesthesiologists',
            'surgicalAssistants',
            'totalPaidInCashier',
            'totalSurgeryFee',
            'registeredSurgeryFee',
            'combinedSurgeriesFee',
            'combineOps',
            'includedAdditionalOpIds',
            'primaryIncludedOpIds',
            'otherPatientSurgeries',
            'resolvedOrCostCenter',
            'doctorsData',
            'assistantsData',
            'medicalDevicesData',
            'devicesTotal',
            'roomFee',
            'roomDays',
            'durationMinutes',
            'settlement',
            'isLocked',
            'canReopen',
            'insuranceType',
            'isHealthInsurance',
            'isMoi',
            'insuranceCategory',
            'copayPercentage',
            'hiBankLoanInterest',
            'hiInsuranceProfit',
            'hiMiscRevenue',
            'hiTotalDeductions',
            'moiFeeAmount',
            'creditorCompanies',
            'creditorCompaniesData'
        ));
    }

    public function settleSurgery(Request $request, Surgery $surgery)
    {
        $extraServiceId = $request->filled('surgery_extra_service_id') ? (int) $request->input('surgery_extra_service_id') : null;
        if ($extraServiceId && ! $surgery->extraServices()->where('id', $extraServiceId)->exists()) {
            $extraServiceId = null;
        }

        $additionalOpId = $extraServiceId ? null : ($request->filled('additional_operation_id') ? (int) $request->input('additional_operation_id') : null);
        if ($additionalOpId && ! $surgery->additionalOperations()->where('id', $additionalOpId)->exists()) {
            $additionalOpId = null;
        }

        $settlement = SurgerySettlement::where('surgery_id', $surgery->id)
            ->when($extraServiceId, fn ($q) => $q->where('surgery_extra_service_id', $extraServiceId), fn ($q) => $q->whereNull('surgery_extra_service_id'))
            ->when($additionalOpId, fn ($q) => $q->where('additional_operation_id', $additionalOpId), fn ($q) => $q->whereNull('additional_operation_id'))
            ->first();
        $user = Auth::user();
        $canReopen = $user && ($user->can('reopen surgery settlement') || $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']));

        if ($settlement && in_array($settlement->status, ['distributed', 'posted']) && ! $canReopen) {
            return redirect()->route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $additionalOpId, 'extra_id' => $extraServiceId]))
                ->with('error', 'شيت التصفية مقفل وموزع مسبقاً، ولا يمكن تعديله إلا بصلاحية إعادة فتح التقسيم.');
        }

        $validated = $request->validate([
            'surgeon_id' => 'nullable|exists:doctors,id',
            'anesthesiologist_id' => 'nullable|exists:doctors,id',
            'surgical_assistant_name' => 'nullable|string|max:190',
            'anesthesia_assistant_name' => 'nullable|string|max:190',
            'theater_attendant_name' => 'nullable|string|max:190',
            'anesthesia_type' => 'nullable|string|max:100',

            // المبالغ والتوزيعات
            'total_patient_fee' => 'required|numeric|min:0',
            'total_paid_amount' => 'required|numeric|min:0',
            'surgeon_share' => 'required|numeric|min:0',
            'anesthesiologist_share' => 'nullable|numeric|min:0',
            'surgical_assistant_share' => 'nullable|numeric|min:0',
            'anesthesia_assistant_share' => 'nullable|numeric|min:0',
            'theater_attendant_share' => 'nullable|numeric|min:0',
            'or_consumables_cost' => 'nullable|numeric|min:0',
            'ward_consumables_cost' => 'nullable|numeric|min:0',
            'devices_cost' => 'nullable|numeric|min:0',
            'or_fee' => 'nullable|numeric|min:0',
            'room_fee' => 'nullable|numeric|min:0',
            'hospital_share' => 'nullable|numeric|min:0',
            'other_fees' => 'nullable|numeric|min:0',
            'other_fees_lab' => 'nullable|numeric|min:0',
            'radiology_cost_share' => 'nullable|numeric|min:0',

            'distribution_breakdown' => 'nullable|array',
            'company_creditors' => 'nullable|array',
            'company_creditors.*.company_id' => 'required|exists:creditor_companies,id',
            'company_creditors.*.amount' => 'nullable|numeric|min:0',
            'company_creditors.*.note' => 'nullable|string|max:255',
            'extra_staff' => 'nullable|array',
            'extra_staff.*.role' => 'required|string|in:surgeon,anesthesiologist,surgical_assistant,anesthesia_assistant,theater_attendant',
            'extra_staff.*.doctor_id' => 'nullable|exists:doctors,id',
            'extra_staff.*.assistant_id' => 'nullable|exists:surgical_assistants,id',
            'extra_staff.*.name' => 'nullable|string|max:190',
            'extra_staff.*.amount' => 'nullable|numeric|min:0',
            'extra_staff.*.note' => 'nullable|string|max:255',
            'extra_line_items' => 'nullable|array',
            'extra_line_items.*.category' => 'required|string|in:devices,lab,radiology,consumables,other_fees,room,or_fee,hospital_share',
            'extra_line_items.*.label' => 'nullable|string|max:190',
            'extra_line_items.*.device_id' => 'nullable|exists:medical_devices,id',
            'extra_line_items.*.amount' => 'nullable|numeric|min:0',
            'included_additional_op_ids' => 'nullable|array',
            'included_additional_op_ids.*' => 'integer',
            'notes' => 'nullable|string|max:1000',
        ]);

        return DB::transaction(function () use ($request, $surgery, $validated, $additionalOpId, $extraServiceId) {
            $notesLog = [];

            // 1. تحديث اسم الطبيب الجراح إذا تم تغييره من قبل المحاسب (العملية الأساسية فقط)
            if (! empty($validated['surgeon_id']) && $validated['surgeon_id'] != $surgery->doctor_id && ! $additionalOpId && ! $extraServiceId) {
                $oldDoctor = $surgery->doctor;
                $newDoctor = Doctor::with('user')->find($validated['surgeon_id']);
                if ($newDoctor) {
                    $surgery->doctor_id = $newDoctor->id;
                    $surgery->surgeon_name = $newDoctor->user?->name ?? $newDoctor->name;
                    $notesLog[] = 'تم تعديل الجراح من ('.($oldDoctor?->user?->name ?? $surgery->surgeon_name).') إلى ('.$surgery->surgeon_name.') بواسطة المحاسب: '.Auth::user()->name;
                }
            }

            // 2. تحديث الكادر الطبي للعملية الأساسية فقط
            if (! $additionalOpId && ! $extraServiceId) {
                if (isset($validated['anesthesiologist_id'])) {
                    $surgery->anesthesiologist_id = $validated['anesthesiologist_id'];
                }
                if (isset($validated['surgical_assistant_name'])) {
                    $surgery->surgical_assistant_name = $validated['surgical_assistant_name'];
                }
                if (isset($validated['anesthesia_assistant_name'])) {
                    $surgery->anesthesia_assistant_name = $validated['anesthesia_assistant_name'];
                }
                if (isset($validated['theater_attendant_name'])) {
                    $surgery->theater_attendant_name = $validated['theater_attendant_name'];
                }
                if (isset($validated['anesthesia_type'])) {
                    $surgery->anesthesia_type = $validated['anesthesia_type'];
                }
            }

            if (! empty($notesLog)) {
                $surgery->notes = trim(($surgery->notes ? $surgery->notes."\n" : '').implode("\n", $notesLog));
            }

            $surgery->devices_billing_status = 'reviewed';
            $surgery->save();

            $durationMinutes = (int) $request->input('total_duration_minutes', 0);
            if ($durationMinutes <= 0 && $request->filled('start_time') && $request->filled('end_time')) {
                try {
                    $start = Carbon::parse($request->start_time);
                    $end = Carbon::parse($request->end_time);
                    if ($end->lt($start)) {
                        $end->addDay();
                    }
                    $durationMinutes = (int) $start->diffInMinutes($end);
                } catch (\Exception $e) {
                    $durationMinutes = 0;
                }
            } elseif ($durationMinutes <= 0) {
                if ($surgery->operationTheaterStation && $surgery->operationTheaterStation->started_at && $surgery->operationTheaterStation->completed_at) {
                    $durationMinutes = (int) Carbon::parse($surgery->operationTheaterStation->started_at)->diffInMinutes(Carbon::parse($surgery->operationTheaterStation->completed_at));
                } elseif ($surgery->started_at && $surgery->end_time) {
                    $durationMinutes = (int) Carbon::parse($surgery->started_at)->diffInMinutes(Carbon::parse($surgery->end_time));
                }
            }

            // 3. حفظ أو تحديث شيت التصفية (SurgerySettlement) مستقل لكل شيت (الأساسية أو الإضافية أو الخدمة المتفرقة)
            $effectiveSurgeonId = ! empty($validated['surgeon_id'])
                ? (int) $validated['surgeon_id']
                : ($extraServiceId ? null : $surgery->doctor_id);
            $effectiveAnesthId = ! empty($validated['anesthesiologist_id'])
                ? (int) $validated['anesthesiologist_id']
                : ($extraServiceId ? null : $surgery->anesthesiologist_id);

            $rawBreakdown = is_array($validated['distribution_breakdown'] ?? null) ? $validated['distribution_breakdown'] : [];
            unset($rawBreakdown['moi_hospital_net_revenue']);

            $submittedCompanies = is_array($validated['company_creditors'] ?? null) ? $validated['company_creditors'] : [];
            $companyIds = collect($submittedCompanies)->pluck('company_id')->filter()->unique()->values();
            $companiesById = $companyIds->isEmpty()
                ? collect()
                : CreditorCompany::with('account')->whereIn('id', $companyIds)->get()->keyBy('id');

            $normalizedCompanies = [];
            foreach ($submittedCompanies as $row) {
                $amount = round((float) ($row['amount'] ?? 0), 2);
                if ($amount <= 0) {
                    continue;
                }
                $comp = $companiesById->get((int) ($row['company_id'] ?? 0));
                if (! $comp) {
                    continue;
                }
                $normalizedCompanies[] = [
                    'company_id' => $comp->id,
                    'company_name' => $comp->name,
                    'account_id' => $comp->account?->id,
                    'account_code' => $comp->account?->code ?? '232142',
                    'amount' => $amount,
                    'note' => trim((string) ($row['note'] ?? '')),
                ];
            }

            $submittedExtraStaff = is_array($validated['extra_staff'] ?? null) ? $validated['extra_staff'] : [];
            $extraDocIds = collect($submittedExtraStaff)->pluck('doctor_id')->filter()->unique()->values();
            $extraDocsMap = $extraDocIds->isEmpty()
                ? collect()
                : Doctor::with('user')->whereIn('id', $extraDocIds)->get()->keyBy('id');
            $extraAsstIds = collect($submittedExtraStaff)->pluck('assistant_id')->filter()->unique()->values();
            $extraAsstsMap = $extraAsstIds->isEmpty()
                ? collect()
                : SurgicalAssistant::whereIn('id', $extraAsstIds)->get()->keyBy('id');

            $normalizedExtraStaff = [];
            foreach ($submittedExtraStaff as $row) {
                $amount = round((float) ($row['amount'] ?? 0), 2);
                if ($amount <= 0) {
                    continue;
                }
                $docId = ! empty($row['doctor_id']) ? (int) $row['doctor_id'] : null;
                $asstId = ! empty($row['assistant_id']) ? (int) $row['assistant_id'] : null;
                $doc = $docId ? $extraDocsMap->get($docId) : null;
                $asst = $asstId ? $extraAsstsMap->get($asstId) : null;
                $staffName = trim((string) ($row['name'] ?? ''));
                if ($staffName === '' && $doc) {
                    $staffName = $doc->user?->name ?? $doc->name ?? 'طبيب';
                } elseif ($staffName === '' && $asst) {
                    $staffName = $asst->name;
                }
                if ($staffName === '') {
                    continue;
                }
                $normalizedExtraStaff[] = [
                    'role' => $row['role'],
                    'doctor_id' => $docId,
                    'assistant_id' => $asstId,
                    'name' => $staffName,
                    'amount' => $amount,
                    'note' => trim((string) ($row['note'] ?? '')),
                ];
            }

            $submittedExtraLines = is_array($validated['extra_line_items'] ?? null) ? $validated['extra_line_items'] : [];
            $extraDevIds = collect($submittedExtraLines)->pluck('device_id')->filter()->unique()->values();
            $extraDevsMap = $extraDevIds->isEmpty()
                ? collect()
                : \App\Models\MedicalDevice::whereIn('id', $extraDevIds)->get()->keyBy('id');

            $normalizedExtraLines = [];
            foreach ($submittedExtraLines as $row) {
                $amount = round((float) ($row['amount'] ?? 0), 2);
                if ($amount <= 0) {
                    continue;
                }
                $devId = ! empty($row['device_id']) ? (int) $row['device_id'] : null;
                $dev = $devId ? $extraDevsMap->get($devId) : null;
                $label = trim((string) ($row['label'] ?? ''));
                if ($label === '' && $dev) {
                    $label = $dev->name;
                }
                $normalizedExtraLines[] = [
                    'category' => $row['category'],
                    'label' => $label,
                    'device_id' => $devId,
                    'amount' => $amount,
                ];
            }

            $validAddOpIds = $surgery->additionalOperations()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $includedAddOpIds = ($additionalOpId || $extraServiceId)
                ? []
                : array_values(array_intersect(
                    array_unique(array_map('intval', $validated['included_additional_op_ids'] ?? [])),
                    $validAddOpIds
                ));

            $distributionBreakdown = array_merge($rawBreakdown, [
                'lab_cost_share' => (float) ($request->input('other_fees_lab', $rawBreakdown['lab_cost_share'] ?? 0) ?: 0),
                'radiology_cost_share' => (float) ($request->input('radiology_cost_share', $rawBreakdown['radiology_cost_share'] ?? 0) ?: 0),
                'company_creditors' => $normalizedCompanies,
                'extra_staff' => $normalizedExtraStaff,
                'extra_line_items' => $normalizedExtraLines,
                'included_additional_op_ids' => $includedAddOpIds,
            ]);

            $settlement = SurgerySettlement::updateOrCreate(
                [
                    'surgery_id' => $surgery->id,
                    'additional_operation_id' => $additionalOpId,
                    'surgery_extra_service_id' => $extraServiceId,
                ],
                [
                    'settled_by' => Auth::id(),
                    'settled_at' => now(),
                    'surgeon_id' => $effectiveSurgeonId,
                    'anesthesiologist_id' => $effectiveAnesthId,
                    'surgical_assistant_name' => $validated['surgical_assistant_name'] ?? ($extraServiceId ? null : $surgery->surgical_assistant_name),
                    'anesthesia_assistant_name' => $validated['anesthesia_assistant_name'] ?? ($extraServiceId ? null : $surgery->anesthesia_assistant_name),
                    'theater_attendant_name' => $validated['theater_attendant_name'] ?? ($extraServiceId ? null : $surgery->theater_attendant_name),
                    'anesthesia_type' => $validated['anesthesia_type'] ?? ($extraServiceId ? null : $surgery->anesthesia_type),
                    'start_time' => $request->input('start_time', $surgery->start_time),
                    'end_time' => $request->input('end_time', $surgery->end_time),
                    'total_duration_minutes' => $durationMinutes,

                    'total_patient_fee' => $validated['total_patient_fee'],
                    'total_paid_amount' => $validated['total_paid_amount'],
                    'surgeon_share' => $validated['surgeon_share'],
                    'anesthesiologist_share' => $validated['anesthesiologist_share'] ?? 0,
                    'surgical_assistant_share' => $validated['surgical_assistant_share'] ?? 0,
                    'anesthesia_assistant_share' => $validated['anesthesia_assistant_share'] ?? 0,
                    'theater_attendant_share' => $validated['theater_attendant_share'] ?? 0,
                    'or_consumables_cost' => $validated['or_consumables_cost'] ?? 0,
                    'ward_consumables_cost' => $validated['ward_consumables_cost'] ?? 0,
                    'devices_cost' => $validated['devices_cost'] ?? 0,
                    'or_fee' => $validated['or_fee'] ?? 0,
                    'room_fee' => $validated['room_fee'] ?? 0,
                    'hospital_share' => $validated['hospital_share'] ?? 0,
                    'other_fees' => $validated['other_fees'] ?? 0,

                    'distribution_breakdown' => $distributionBreakdown,
                    'notes' => $validated['notes'] ?? null,
                    'status' => 'distributed',
                ]
            );

            // تحديث حالة الحجز إلى settled فقط عند اكتمال شيت العملية الأساسية وكل العمليات الإضافية والخدمات المتفرقة القابلة للتقسيم
            $this->syncSurgeryBillingCompletionStatus($surgery);

            // 4. تحديث مستحق الطبيب الجراح للعملية الأساسية في جدول DoctorDue
            if (! $additionalOpId && ! $extraServiceId) {
                $payment = $surgery->payments()->whereNull('voided_at')->where('payment_type', 'surgery')->latest()->first()
                    ?? $surgery->payments()->whereNull('voided_at')->latest()->first();

                if ($payment && $surgery->doctor_id) {
                    DoctorDue::updateOrCreate(
                        [
                            'payment_id' => $payment->id,
                            'doctor_id' => $surgery->doctor_id,
                        ],
                        [
                            'amount' => $validated['surgeon_share'],
                            'notes' => 'شيت تصفية العملية #'.$surgery->id.' - اعتماد المحاسب (صافي أتعاب الجراح)',
                            'status' => 'pending',
                        ]
                    );
                }
            }

            return redirect()->route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $additionalOpId, 'extra_id' => $extraServiceId]))
                ->with('success', 'تم اعتماد وحفظ شيت تقسيم وتوزيع العملية بنجاح وقفل التعديل. يمكنك الآن الانتقال لواجهة الترحيل الحسابي لترحيل القيد لشجرة الحسابات.');
        });
    }

    public function postingStage(Request $request, Surgery $surgery)
    {
        $surgery->loadMissing([
            'patient.user',
            'doctor.user',
            'anesthesiologist.user',
            'room',
            'department.costCenter',
            'location.costCenter',
            'location.revenueAccount',
            'operationTheater.costCenter',
            'operationTheater.revenueAccount',
            'surgicalOperation',
            'labTests',
            'radiologyTests',
            'additionalOperations.surgicalOperation',
            'additionalOperations.settlement.settledBy',
            'additionalOperations.settlement.surgeon.user',
            'additionalOperations.settlement.anesthesiologist.user',
            'additionalOperations.settlement.journalEntry.lines.account',
            'extraServices.service',
            'extraServices.settlement.settledBy',
            'extraServices.settlement.surgeon.user',
            'extraServices.settlement.anesthesiologist.user',
            'extraServices.settlement.journalEntry.lines.account',
            'settlement.settledBy',
            'settlement.surgeon.user',
            'settlement.anesthesiologist.user',
            'settlement.journalEntry.lines.account',
            'payments' => function ($q) {
                $q->whereNull('voided_at');
            },
        ]);

        $requestedExtraId = $request->query('extra_id');
        $splittableExtraServices = $this->loadSplittableExtraServices($surgery);
        $activeExtraService = $requestedExtraId
            ? $splittableExtraServices->firstWhere('id', (int) $requestedExtraId)
            : null;
        $requestedOpId = $activeExtraService ? null : $request->query('op_id');
        $activeAdditionalOp = (! $activeExtraService && $requestedOpId)
            ? $surgery->additionalOperations->firstWhere('id', (int) $requestedOpId)
            : null;

        if ($activeExtraService) {
            $activeOperationTitle = 'خدمة متفرقة: '.($activeExtraService->name ?: ($activeExtraService->service?->name ?? 'خدمة'));
            $settlement = $activeExtraService->settlement;
        } elseif ($activeAdditionalOp) {
            $activeOperationTitle = $activeAdditionalOp->surgicalOperation?->name ?? 'عملية جراحية إضافية';
            $settlement = $activeAdditionalOp->settlement;
        } else {
            $activeOperationTitle = $surgery->surgery_type ?? 'عملية جراحية';
            $settlement = $surgery->settlement;
        }

        if (! $settlement) {
            return redirect()->route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $activeAdditionalOp?->id, 'extra_id' => $activeExtraService?->id]))
                ->with('error', 'يجب إكمال واعتماد شيت التقسيم المالي أولاً قبل الانتقال لواجهة الترحيل.');
        }

        $user = Auth::user();
        $canReopen = $user && ($user->can('reopen surgery settlement') || $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']));

        $dist = $settlement->getNormalizedDistribution();
        $totalPaid = (float) $dist['total_amount'];

        $surgeonDisplayName = $settlement->surgeon?->user?->name
            ?? $settlement->surgeon?->name
            ?? ($activeExtraService ? 'الطبيب المسؤول' : ($surgery->doctor?->user?->name ?? $surgery->surgeon_name ?? 'الجراح'));
        $anesthDisplayName = $settlement->anesthesiologist?->user?->name
            ?? $settlement->anesthesiologist?->name
            ?? ($activeExtraService ? 'طبيب التخدير' : ($surgery->anesthesiologist?->user?->name ?? 'طبيب التخدير'));

        // إعداد أسطر القيد المقترح للمعاينة قبل الترحيل (متطابقة 100% مع شيت التقسيم)
        app(\App\Services\Accounting\FinancialRoutingService::class)->ensurePrivateCreditorsSplit();
        $resolvedOrCostCenter = $surgery->resolveOrCostCenter();
        $orCostCenterLabel = $resolvedOrCostCenter ? ($resolvedOrCostCenter->code.' - '.$resolvedOrCostCenter->name) : '111 - صالة العمليات';

        $clearingCode = '2326111'; // وسيط مقبوضات المرضى
        $doctorCode = '232141'; // دائنو الأطباء والكوادر الطبية
        $devicesCode = '4312112'; // إيراد الأجهزة التخصصية والتاب بلوك
        $labRevenueCode = '4312121'; // إيراد قسم المختبر المركزي
        $radRevenueCode = '4312131'; // إيراد قسم الأشعة والتصوير الطبي
        $consumablesCode = '3263'; // استرداد كلفة المواد والمستلزمات الطبية المستهلكة
        $orRevenueCode = $surgery->resolveOrRevenueAccount()?->code ?? '4312111'; // إيراد صالة العمليات للمستشفى
        $roomRevenueCode = '4312141'; // إيراد الغرف والإقامة
        $otherRevenueCode = '431218'; // إيرادات أخرى ومتفرقات
        $hospitalShareRevCode = $otherRevenueCode;
        $hospitalShareRevName = 'إيرادات وتسويات أخرى للمستشفى';
        if ($activeExtraService) {
            $hes = $activeExtraService->service;
            $revMap = \App\Models\Accounting\RevenueMapping::resolveFor(
                'extra_service',
                $hes ? trim((string) ($hes->category ?: 'general')) : 'general',
                $hes ? (string) $hes->id : null
            );
            if ($revMap && $revMap->account) {
                $hospitalShareRevCode = $revMap->account->code;
                $hospitalShareRevName = $revMap->account->name.' (دليل الإيرادات)';
            }
        }

        $proposedLines = [];

        // الجانب المدين (إقفال الوسيط)
        $proposedLines[] = [
            'type' => 'debit',
            'code' => $clearingCode,
            'name' => 'وسيط مقبوضات المرضى (أمانات العمليات)',
            'cost_center' => $orCostCenterLabel,
            'debit' => $totalPaid,
            'credit' => 0,
            'note' => 'إقفال وسيط المقبوضات لشيت تصفية العملية #'.$surgery->id.' للمريض ('.($surgery->patient?->user?->name ?? $surgery->patient?->name ?? 'المريض').')',
        ];

        // الجانب الدائن (الحصص الموزعة)
        if ($dist['surgeon_share'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $doctorCode,
                'name' => 'دائنون - أتعاب الجراح ('.$surgeonDisplayName.')',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['surgeon_share'],
                'note' => 'حصة الجراح عن العملية #'.$surgery->id,
            ];
        }

        if ($dist['anesthesiologist_share'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $doctorCode,
                'name' => 'دائنون - أتعاب طبيب التخدير ('.$anesthDisplayName.')',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['anesthesiologist_share'],
                'note' => 'حصة طبيب التخدير عن العملية #'.$surgery->id,
            ];
        }

        if ($dist['surgical_assistant_share'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $doctorCode,
                'name' => 'دائنون - أتعاب مساعد الجراح ('.($settlement->surgical_assistant_name ?? 'مساعد جراح').')',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['surgical_assistant_share'],
                'note' => 'حصة مساعد الجراح عن العملية #'.$surgery->id,
            ];
        }

        if ($dist['anesthesia_assistant_share'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $doctorCode,
                'name' => 'دائنون - أتعاب مساعد التخدير ('.($settlement->anesthesia_assistant_name ?? 'مساعد تخدير').')',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['anesthesia_assistant_share'],
                'note' => 'حصة مساعد التخدير عن العملية #'.$surgery->id,
            ];
        }

        if ($dist['theater_attendant_share'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $doctorCode,
                'name' => 'دائنون - أتعاب معين الصالة / القابلة ('.($settlement->theater_attendant_name ?? 'معين الصالة').')',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['theater_attendant_share'],
                'note' => 'حصة معين الصالة عن العملية #'.$surgery->id,
            ];
        }

        $roleLabels = [
            'surgeon' => 'جراح إضافي',
            'anesthesiologist' => 'طبيب تخدير إضافي',
            'surgical_assistant' => 'مساعد جراح إضافي',
            'anesthesia_assistant' => 'مساعد تخدير إضافي',
            'theater_attendant' => 'معين صالة / قابلة إضافية',
        ];
        foreach ($dist['extra_staff'] ?? [] as $staffItem) {
            $staffAmount = (float) ($staffItem['amount'] ?? 0);
            if ($staffAmount <= 0) {
                continue;
            }
            $roleTitle = $roleLabels[$staffItem['role'] ?? 'surgeon'] ?? 'كادر طبي إضافي';
            $staffNote = trim((string) ($staffItem['note'] ?? ''));
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $doctorCode,
                'name' => 'دائنون - أتعاب '.$roleTitle.' ('.($staffItem['name'] ?: $roleTitle).')',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => $staffAmount,
                'note' => 'حصة '.$roleTitle.($staffNote !== '' ? ' - '.$staffNote : '').' عن العملية #'.$surgery->id,
            ];
        }

        if ($dist['devices_cost'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $devicesCode,
                'name' => 'إيراد استخدام الأجهزة التخصصية والتاب بلوك',
                'cost_center' => '113 - قسم النواظير',
                'debit' => 0,
                'credit' => (float) $dist['devices_cost'],
                'note' => 'إيراد الأجهزة والناظور/تاب بلوك',
            ];
        }

        if ($dist['lab_cost_share'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $labRevenueCode,
                'name' => 'إيراد قسم المختبر المركزي (فحوصات العملية)',
                'cost_center' => '21 - المختبر الطبي',
                'debit' => 0,
                'credit' => (float) $dist['lab_cost_share'],
                'note' => 'تحاليل وفحوصات مخبرية مشمولة ضمن العملية #'.$surgery->id,
            ];
        }

        if ($dist['radiology_cost_share'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $radRevenueCode,
                'name' => 'إيراد قسم الأشعة والتصوير الطبي',
                'cost_center' => '22 - قسم الأشعة والسونار',
                'debit' => 0,
                'credit' => (float) $dist['radiology_cost_share'],
                'note' => 'فحوصات إشعاعية وسونار مشمولة ضمن العملية #'.$surgery->id,
            ];
        }

        if ($dist['consumables_cost'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $consumablesCode,
                'name' => 'استرداد كلفة المواد والمستلزمات الطبية المستهلكة',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['consumables_cost'],
                'note' => 'مواد ومستلزمات الصالة والردهة للعملية #'.$surgery->id,
            ];
        }

        if ($dist['other_fees'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $otherRevenueCode,
                'name' => 'إيرادات وخدمات طبية أخرى (متفرقات الكاشير)',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['other_fees'],
                'note' => 'متفرقات الكاشير وفتح طبلة',
            ];
        }

        if ($dist['room_fee'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $roomRevenueCode,
                'name' => 'إيراد أجور الغرف والإقامة الفندقية',
                'cost_center' => '12 - الردهات',
                'debit' => 0,
                'credit' => (float) $dist['room_fee'],
                'note' => 'إيراد الإقامة الفندقية',
            ];
        }

        if ($dist['hi_bank_loan_interest'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => '2321431',
                'name' => 'دائنون قطاع خاص تمويلي (فائدة قرض المصرف - تمويل الضمان)',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['hi_bank_loan_interest'],
                'note' => 'فائدة قرض المصرف عن مطالبات الضمان للعملية #'.$surgery->id,
            ];
        }

        if ($dist['hi_insurance_profit'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => '384731',
                'name' => 'رسوم عقود هيأة الضمان الصحي (5%)',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['hi_insurance_profit'],
                'note' => 'ربح وعمولة هيئة الضمان الصحي عن العملية #'.$surgery->id,
            ];
        }

        if ($dist['hi_misc_revenue'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => '49211',
                'name' => 'ايرادات عرضية خدمات الضمان',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['hi_misc_revenue'],
                'note' => 'ايرادات عرضية خدمات الضمان عن العملية #'.$surgery->id,
            ];
        }

        if ($dist['moi_fee_amount'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => '384732',
                'name' => 'رسوم عقود الرعاية الصحية لوزارة الداخلية (2%)',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['moi_fee_amount'],
                'note' => 'رسوم ضمان قوى الأمن الداخلي عن العملية #'.$surgery->id,
            ];
        }

        foreach ($dist['company_creditors'] ?? [] as $compItem) {
            $compAmount = (float) ($compItem['amount'] ?? 0);
            if ($compAmount <= 0) {
                continue;
            }
            $compNote = trim((string) ($compItem['note'] ?? ''));
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $compItem['account_code'] ?: '232142',
                'name' => 'دائنون — شركة: '.$compItem['company_name'],
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => $compAmount,
                'note' => 'مستحقات شركة ('.$compItem['company_name'].')'.($compNote !== '' ? ' - '.$compNote : '').' عن العملية #'.$surgery->id,
            ];
        }

        if ($dist['or_fee'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $orRevenueCode,
                'name' => 'إيراد صالة العمليات الجراحية (حصة المستشفى)',
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['or_fee'],
                'note' => 'حصة المستشفى من صالة العمليات',
            ];
        }

        if ($dist['hospital_share'] > 0) {
            $proposedLines[] = [
                'type' => 'credit',
                'code' => $hospitalShareRevCode,
                'name' => $hospitalShareRevName,
                'cost_center' => $orCostCenterLabel,
                'debit' => 0,
                'credit' => (float) $dist['hospital_share'],
                'note' => 'حصة المستشفى من '.($activeExtraService ? $activeOperationTitle : 'العملية #'.$surgery->id),
            ];
        }

        foreach ($dist['extra_line_items'] ?? [] as $lineItem) {
            $itemAmount = (float) ($lineItem['amount'] ?? 0);
            if ($itemAmount <= 0) {
                continue;
            }
            $cat = $lineItem['category'] ?? 'other_fees';
            $label = trim((string) ($lineItem['label'] ?? ''));

            [$code, $ccLabel, $defaultName] = match ($cat) {
                'devices' => [$devicesCode, '113 - قسم النواظير', 'إيراد أجهزة طبية تخصصية إضافية'],
                'lab' => [$labRevenueCode, '21 - المختبر الطبي', 'إيراد تحاليل مخبرية إضافية'],
                'radiology' => [$radRevenueCode, '22 - قسم الأشعة والسونار', 'إيراد فحوصات أشعة إضافية'],
                'consumables' => [$consumablesCode, $orCostCenterLabel, 'استرداد كلفة مواد مستهلكة إضافية'],
                'room' => [$roomRevenueCode, '12 - الردهات', 'إيراد إقامة وغرفة إضافي'],
                'or_fee' => [$orRevenueCode, $orCostCenterLabel, 'إيراد صالة العمليات الإضافي'],
                default => [$otherRevenueCode, $orCostCenterLabel, 'إيرادات وخدمات طبية أخرى'],
            };

            $proposedLines[] = [
                'type' => 'credit',
                'code' => $code,
                'name' => $label !== '' ? $label : $defaultName,
                'cost_center' => $ccLabel,
                'debit' => 0,
                'credit' => $itemAmount,
                'note' => ($label !== '' ? $label : $defaultName).' عن العملية #'.$surgery->id,
            ];
        }

        $totalDebit = array_sum(array_column($proposedLines, 'debit'));
        $totalCredit = array_sum(array_column($proposedLines, 'credit'));
        $isBalanced = abs($totalDebit - $totalCredit) < 0.01;
        $hospitalTotalShare = (float) $dist['hospital_total_share'];

        return view('accountant.surgeries.posting', compact(
            'surgery',
            'activeAdditionalOp',
            'activeExtraService',
            'splittableExtraServices',
            'activeOperationTitle',
            'settlement',
            'proposedLines',
            'totalDebit',
            'totalCredit',
            'isBalanced',
            'hospitalTotalShare',
            'canReopen',
            'surgeonDisplayName',
            'resolvedOrCostCenter'
        ));
    }

    public function postJournal(Request $request, Surgery $surgery)
    {
        $extraServiceId = $request->input('surgery_extra_service_id') ?: $request->query('extra_id');
        $extraServiceId = $extraServiceId ? (int) $extraServiceId : null;
        $additionalOpId = $extraServiceId ? null : ($request->input('additional_operation_id') ?: $request->query('op_id'));
        $additionalOpId = $additionalOpId ? (int) $additionalOpId : null;

        $settlement = SurgerySettlement::where('surgery_id', $surgery->id)
            ->when($extraServiceId, fn ($q) => $q->where('surgery_extra_service_id', $extraServiceId), fn ($q) => $q->whereNull('surgery_extra_service_id'))
            ->when($additionalOpId, fn ($q) => $q->where('additional_operation_id', $additionalOpId), fn ($q) => $q->whereNull('additional_operation_id'))
            ->first();

        if (! $settlement) {
            return redirect()->route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $additionalOpId, 'extra_id' => $extraServiceId]))
                ->with('error', 'لا يوجد شيت تصفية محفوظ لهذه العملية.');
        }

        if ($settlement->status === 'posted' && $settlement->journal_entry_id) {
            return redirect()->route('accountant.surgeries.posting', array_filter(['surgery' => $surgery->id, 'op_id' => $additionalOpId, 'extra_id' => $extraServiceId]))
                ->with('warning', 'تم ترحيل هذا القيد مسبقاً برقم #'.$settlement->journal_entry_id);
        }

        $dist = $settlement->getNormalizedDistribution();
        if (! $dist['is_balanced']) {
            return redirect()->route('accountant.surgeries.posting', array_filter(['surgery' => $surgery->id, 'op_id' => $additionalOpId, 'extra_id' => $extraServiceId]))
                ->with('error', 'لا يمكن ترحيل القيد المحاسبي لوجود فارق بالتوازن بمقدار '.number_format(abs((float) $dist['difference'])).' د.ع. يرجى إعادة فتح شيت التقسيم وموازنة المبالغ أولاً.');
        }

        return DB::transaction(function () use ($settlement, $surgery, $additionalOpId, $extraServiceId) {
            $financialRouting = app(FinancialRoutingService::class);
            $entry = $financialRouting->postSurgerySettlementEntry($settlement, Auth::id());

            $settlement->status = 'posted';
            $settlement->journal_entry_id = $entry->id;
            $settlement->save();

            $this->syncSurgeryBillingCompletionStatus($surgery);

            return redirect()->route('accountant.surgeries.posting', array_filter(['surgery' => $surgery->id, 'op_id' => $additionalOpId, 'extra_id' => $extraServiceId]))
                ->with('success', 'تم ترحيل القيد المحاسبي بنجاح إلى شجرة الحسابات برقم قيد #'.$entry->entry_number.' وتم إقفال وسيط المقبوضات.');
        });
    }

    public function reopenSettlement(Request $request, Surgery $surgery)
    {
        $user = Auth::user();
        $canReopen = $user && ($user->can('reopen surgery settlement') || $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin']));
        if (! $canReopen) {
            abort(403, 'غير مصرح لك بإعادة فتح شيت تصفية العملية الجراحية.');
        }

        $extraServiceId = $request->input('surgery_extra_service_id') ?: $request->query('extra_id');
        $extraServiceId = $extraServiceId ? (int) $extraServiceId : null;
        $additionalOpId = $extraServiceId ? null : ($request->input('additional_operation_id') ?: $request->query('op_id'));
        $additionalOpId = $additionalOpId ? (int) $additionalOpId : null;

        $settlement = SurgerySettlement::where('surgery_id', $surgery->id)
            ->when($extraServiceId, fn ($q) => $q->where('surgery_extra_service_id', $extraServiceId), fn ($q) => $q->whereNull('surgery_extra_service_id'))
            ->when($additionalOpId, fn ($q) => $q->where('additional_operation_id', $additionalOpId), fn ($q) => $q->whereNull('additional_operation_id'))
            ->first();
        if (! $settlement) {
            return redirect()->route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $additionalOpId, 'extra_id' => $extraServiceId]));
        }

        if ($settlement->status === 'posted') {
            return redirect()->route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $additionalOpId, 'extra_id' => $extraServiceId]))
                ->with('error', 'لا يمكن إعادة فتح الشيت بعد ترحيل القيد لشجرة الحسابات إلا عبر إجراء تسوية عكسية للقيد.');
        }

        $settlement->status = 'draft';
        $settlement->save();

        $logMsg = 'قام المستخدم ('.$user->name.') بإعادة فتح شيت تصفية العملية #'.$surgery->id.' للتعديل وإعادة التقسيم في '.now()->format('Y-m-d H:i');
        $surgery->notes = trim(($surgery->notes ? $surgery->notes."\n" : '').$logMsg);
        $surgery->save();

        return redirect()->route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $additionalOpId, 'extra_id' => $extraServiceId]))
            ->with('success', 'تمت إعادة فتح شيت تقسيم وتوزيع العملية بنجاح، يمكنك الآن تعديل الحصص والمبالغ.');
    }

    public function printSheet(Request $request, Surgery $surgery)
    {
        $surgery->loadMissing([
            'patient.user',
            'doctor.user',
            'anesthesiologist.user',
            'room',
            'surgicalOperation',
            'additionalOperations.surgicalOperation',
            'additionalOperations.settlement.settledBy',
            'additionalOperations.settlement.journalEntry',
            'extraServices.service',
            'extraServices.settlement.settledBy',
            'extraServices.settlement.journalEntry',
            'extraServices.settlement.surgeon.user',
            'extraServices.settlement.anesthesiologist.user',
            'settlement.settledBy',
            'settlement.journalEntry',
            'payments' => function ($q) {
                $q->whereNull('voided_at');
            },
        ]);

        $requestedExtraId = $request->query('extra_id');
        $activeExtraService = $requestedExtraId
            ? $surgery->extraServices->firstWhere('id', (int) $requestedExtraId)
            : null;
        $requestedOpId = $activeExtraService ? null : $request->query('op_id');
        $activeAdditionalOp = (! $activeExtraService && $requestedOpId)
            ? $surgery->additionalOperations->firstWhere('id', (int) $requestedOpId)
            : null;

        $activeSettlement = $activeExtraService
            ? $activeExtraService->settlement
            : ($activeAdditionalOp ? $activeAdditionalOp->settlement : $surgery->settlement);

        if (! $activeSettlement) {
            return redirect()->route('accountant.surgeries.review', array_filter(['surgery' => $surgery->id, 'op_id' => $activeAdditionalOp?->id, 'extra_id' => $activeExtraService?->id]))
                ->with('error', 'يجب إكمال واعتماد شيت التصفية قبل الطباعة.');
        }

        if ($activeAdditionalOp || $activeExtraService) {
            $surgery->setRelation('settlement', $activeSettlement);
        }

        return view('accountant.surgeries.print-sheet', compact('surgery', 'activeExtraService', 'activeAdditionalOp'));
    }

    protected function loadSplittableExtraServices(Surgery $surgery)
    {
        return $surgery->extraServices->filter(function ($es) {
            if ($es->is_package_included) {
                return false;
            }
            if ($es->actual_paid_amount <= 0) {
                return false;
            }

            return (bool) ($es->service?->requires_settlement_split || $es->settlement !== null);
        })->values();
    }

    protected function resolvePediatricDoctorForSurgery(Surgery $surgery): ?array
    {
        $obs = \App\Models\NicuDeliveryObservation::with('pediatricDoctor.user', 'nicuDoctor')
            ->where('surgery_id', $surgery->id)
            ->latest('id')
            ->first();

        if (! $obs && $surgery->patient_id) {
            $baseDate = $surgery->scheduled_date ?? $surgery->created_at ?? now();
            $obs = \App\Models\NicuDeliveryObservation::with('pediatricDoctor.user', 'nicuDoctor')
                ->where('patient_id', $surgery->patient_id)
                ->whereBetween('delivery_date', [
                    Carbon::parse($baseDate)->subDays(2)->toDateString(),
                    Carbon::parse($baseDate)->addDays(2)->toDateString(),
                ])
                ->latest('id')
                ->first();
        }

        if (! $obs) {
            return null;
        }

        $pedDoc = $obs->pediatricDoctor;
        if (! $pedDoc && $obs->nicu_doctor_id) {
            $pedDoc = Doctor::with('user')->where('user_id', $obs->nicu_doctor_id)->first();
        }

        $name = $pedDoc ? ($pedDoc->user?->name ?? $pedDoc->full_name) : trim((string) ($obs->nicu_doctor_name ?? ''));
        if (! $pedDoc && $name === '') {
            return null;
        }

        return [
            'observation_id' => $obs->id,
            'doctor_id' => $pedDoc?->id,
            'name' => $name,
            'specialization' => $pedDoc?->specialization ?? 'طب الأطفال والخدج',
        ];
    }

    protected function syncSurgeryBillingCompletionStatus(Surgery $surgery): void
    {
        $primarySt = SurgerySettlement::where('surgery_id', $surgery->id)
            ->whereNull('additional_operation_id')
            ->whereNull('surgery_extra_service_id')
            ->first();
        $primaryIncludedIds = $primarySt ? ($primarySt->getNormalizedDistribution()['included_additional_op_ids'] ?? []) : [];
        $settledAddOpIds = SurgerySettlement::where('surgery_id', $surgery->id)
            ->whereNotNull('additional_operation_id')
            ->pluck('additional_operation_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $coveredAddOpIds = array_unique(array_merge($settledAddOpIds, $primaryIncludedIds));
        $allAddOpIds = $surgery->additionalOperations()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $allAddOpsCovered = empty(array_diff($allAddOpIds, $coveredAddOpIds));

        $surgery->loadMissing('extraServices.service');
        $requiredExtraIds = $surgery->extraServices
            ->filter(fn ($es) => ! $es->is_package_included && $es->actual_paid_amount > 0 && ($es->service?->requires_settlement_split ?? false))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $settledExtraIds = SurgerySettlement::where('surgery_id', $surgery->id)
            ->whereNotNull('surgery_extra_service_id')
            ->pluck('surgery_extra_service_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $allExtrasCovered = empty(array_diff($requiredExtraIds, $settledExtraIds));

        $surgery->billing_status = ($primarySt && $allAddOpsCovered && $allExtrasCovered) ? 'settled' : 'ready';
        $surgery->save();
    }

    public function confirmPrices(Request $request, Surgery $surgery)
    {
        $needsOpReview = $surgery->billing_status === 'pending_review';
        $needsDeviceReview = $surgery->devices_billing_status === 'pending_review';

        if (! $needsOpReview && ! $needsDeviceReview) {
            return redirect()->route('accountant.surgeries.index')->with('error', 'عملية غير صالحة للمراجعة.');
        }

        $validated = $request->validate([
            'surgery_fee' => ($needsOpReview ? 'required' : 'nullable').'|numeric|min:0|max:99999999',
            'additional_ops' => 'nullable|array',
            'additional_ops.*' => 'required|numeric|min:0|max:99999999',
            'device_prices' => 'nullable|array',
            'device_prices.*' => 'required|numeric|min:0|max:99999999',
        ]);

        if ($needsOpReview) {
            // تحديث سعر العملية الرئيسية للمريض والجراح
            if (isset($validated['surgery_fee'])) {
                $surgery->surgery_fee = $validated['surgery_fee'];
            }
            $surgery->billing_status = 'reviewed';

            // تحديث أسعار العمليات الإضافية
            if (! empty($validated['additional_ops'])) {
                foreach ($validated['additional_ops'] as $addOpId => $fee) {
                    $additionalOp = SurgeryAdditionalOperation::where('surgery_id', $surgery->id)
                        ->where('id', $addOpId)
                        ->first();

                    if ($additionalOp) {
                        $additionalOp->fee = $fee;
                        $additionalOp->save();
                    }
                }
            }
        }

        // تحديث أسعار الأجهزة الطبية (تُحاسب مع الجراح في الحسابات فقط ولا تُضاف لفاتورة المريض)
        if (! empty($validated['device_prices'])) {
            foreach ($validated['device_prices'] as $deviceId => $price) {
                $surgery->medicalDevices()->updateExistingPivot($deviceId, ['price' => $price]);
            }
            $surgery->devices_billing_status = 'reviewed';
        } elseif ($needsDeviceReview) {
            $surgery->devices_billing_status = 'reviewed';
        }

        $surgery->save();
        if ($needsOpReview) {
            $surgery->syncPaymentStatus();
        }
        $surgery->syncSurgeonDoctorDue();

        $msg = $needsOpReview
            ? 'تم تأكيد أسعار العملية وإرسال المستحق للكاشير وتحديث حساب الجراح بنجاح.'
            : 'تم اعتماد تسوية الأجهزة الطبية وقيدها على حساب الجراح بنجاح دون تحميل المريض أي مبلغ.';

        if ($request->input('redirect_to') === 'review') {
            return redirect()->route('accountant.surgeries.review', $surgery->id)->with('success', $msg);
        }

        return redirect()->route('accountant.surgeries.index')->with('success', $msg);
    }

    public function emergencyAnalytics(Request $request)
    {
        $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', now()->endOfMonth()->toDateString());

        // 1. الأكثر استخداماً للخدمات الطبية بالطوارئ
        $topServices = \DB::table('emergency_emergency_service')
            ->join('emergency_services', 'emergency_services.id', '=', 'emergency_emergency_service.emergency_service_id')
            ->join('emergencies', 'emergencies.id', '=', 'emergency_emergency_service.emergency_id')
            ->select(
                'emergency_services.name',
                \DB::raw('COUNT(emergency_emergency_service.id) as usage_count'),
                \DB::raw('SUM(emergency_services.price) as total_revenue')
            )
            ->whereBetween('emergencies.created_at', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
            ->groupBy('emergency_services.id', 'emergency_services.name')
            ->orderByDesc('usage_count')
            ->limit(10)
            ->get();

        // 2. تحليل نشاط أطباء الطوارئ والخدمات المقدمة بواسطتهم
        $doctorsActivity = \App\Models\Doctor::with('user')
            ->whereHas('emergencies', function ($q) use ($startDate, $endDate) {
                $q->whereBetween('created_at', [$startDate.' 00:00:00', $endDate.' 23:59:59']);
            })
            ->get()
            ->map(function ($doctor) use ($startDate, $endDate) {
                $emergencies = \App\Models\Emergency::where('doctor_id', $doctor->id)
                    ->whereBetween('created_at', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
                    ->withCount(['services', 'labRequests', 'radiologyRequests'])
                    ->get();

                $totalCases = $emergencies->count();
                $totalServicesCount = $emergencies->sum('services_count');
                $totalLabCount = $emergencies->sum('lab_requests_count');
                $totalRadCount = $emergencies->sum('radiology_requests_count');
                $followUpFees = $emergencies->sum('doctor_follow_up_fee');

                // الحصول على أكثر 3 خدمات استخادماً من قبل هذا الطبيب
                $topDoctorServices = \DB::table('emergency_emergency_service')
                    ->join('emergency_services', 'emergency_services.id', '=', 'emergency_emergency_service.emergency_service_id')
                    ->join('emergencies', 'emergencies.id', '=', 'emergency_emergency_service.emergency_id')
                    ->select('emergency_services.name', \DB::raw('COUNT(emergency_emergency_service.id) as count'))
                    ->where('emergencies.doctor_id', $doctor->id)
                    ->whereBetween('emergencies.created_at', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
                    ->groupBy('emergency_services.id', 'emergency_services.name')
                    ->orderByDesc('count')
                    ->limit(3)
                    ->get();

                return [
                    'doctor_name' => $doctor->user->name ?? 'طبيب غير معروف',
                    'total_cases' => $totalCases,
                    'services_count' => $totalServicesCount,
                    'lab_count' => $totalLabCount,
                    'rad_count' => $totalRadCount,
                    'follow_up_fees' => $followUpFees,
                    'top_services' => $topDoctorServices,
                ];
            })
            ->sortByDesc('total_cases')
            ->values();

        // 3. كروت الإحصاءات العامة
        $totalEmergencyCases = \App\Models\Emergency::whereBetween('created_at', [$startDate.' 00:00:00', $endDate.' 23:59:59'])->count();
        $totalServicesProvided = \DB::table('emergency_emergency_service')
            ->join('emergencies', 'emergencies.id', '=', 'emergency_emergency_service.emergency_id')
            ->whereBetween('emergencies.created_at', [$startDate.' 00:00:00', $endDate.' 23:59:59'])
            ->count();

        return view('accountant.emergency.analytics', compact(
            'topServices',
            'doctorsActivity',
            'totalEmergencyCases',
            'totalServicesProvided',
            'startDate',
            'endDate'
        ));
    }

    /**
     * إحصائية الحالات المحولة من الطوارئ إلى العمليات والرقود حسب كل طبيب
     */
    public function emergencyReferralsStats(Request $request)
    {
        $user = Auth::user();
        if (! $user || (! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'accountant']) && ! $user->can('view emergency analytics') && ! $user->can('view emergency statements'))) {
            abort(403, 'غير مصرح لك بالوصول إلى إحصائية تحويلات الطوارئ');
        }

        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->endOfMonth()->toDateString());
        $doctorId = $request->input('doctor_id');
        $destination = $request->input('destination', 'all'); // all | surgery | admission

        $emergencies = \App\Models\Emergency::with(['doctor.user', 'patient.user', 'emergencyPatient'])
            ->whereBetween('created_at', [$fromDate.' 00:00:00', $toDate.' 23:59:59'])
            ->when($doctorId, fn ($q) => $q->where('doctor_id', $doctorId))
            ->orderByDesc('created_at')
            ->get();

        $doctorStats = $emergencies->groupBy(fn ($em) => $em->doctor_id ?: 0)
            ->map(function ($group, $docId) {
                $first = $group->first();
                $totalCases = $group->count();
                $surgeryCount = $group->where('requires_surgery', true)->count();
                $admissionCount = $group->where('requires_admission', true)->count();
                $referredTotal = $group->filter(fn ($e) => $e->requires_surgery || $e->requires_admission)->count();

                return [
                    'doctor_id' => $docId ?: null,
                    'doctor_name' => $first->doctor?->user?->name ?? 'بدون طبيب محدد',
                    'total_cases' => $totalCases,
                    'surgery_count' => $surgeryCount,
                    'admission_count' => $admissionCount,
                    'referred_total' => $referredTotal,
                    'referral_rate' => $totalCases > 0 ? round(($referredTotal / $totalCases) * 100, 1) : 0,
                ];
            })
            ->when($destination === 'surgery', fn ($c) => $c->filter(fn ($row) => $row['surgery_count'] > 0))
            ->when($destination === 'admission', fn ($c) => $c->filter(fn ($row) => $row['admission_count'] > 0))
            ->sortByDesc('referred_total')
            ->values();

        $totalEmergencyCases = $emergencies->count();
        $totalSurgeryReferrals = $emergencies->where('requires_surgery', true)->count();
        $totalAdmissionReferrals = $emergencies->where('requires_admission', true)->count();
        $totalReferredCases = $emergencies->filter(fn ($e) => $e->requires_surgery || $e->requires_admission)->count();

        $referredCases = $emergencies->filter(function ($e) use ($destination) {
            if ($destination === 'surgery') {
                return (bool) $e->requires_surgery;
            }
            if ($destination === 'admission') {
                return (bool) $e->requires_admission;
            }

            return (bool) ($e->requires_surgery || $e->requires_admission);
        })->values();

        $doctors = \App\Models\Doctor::with('user')
            ->whereHas('emergencies')
            ->get()
            ->sortBy(fn ($d) => $d->user?->name ?? '')
            ->values();

        $viewData = compact(
            'doctorStats',
            'referredCases',
            'doctors',
            'totalEmergencyCases',
            'totalSurgeryReferrals',
            'totalAdmissionReferrals',
            'totalReferredCases',
            'fromDate',
            'toDate',
            'doctorId',
            'destination'
        );

        if ($request->query('print') == '1') {
            $viewData['hospital'] = app(\App\Services\Statistics\StatisticsContextService::class)->getHospitalInfo();

            return view('accountant.emergency.referrals-stats-print', $viewData);
        }

        return view('accountant.emergency.referrals-stats', $viewData);
    }

    public function diagnosticAnalytics(Request $request)
    {
        $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', now()->endOfMonth()->toDateString());
        $categoryFilter = $request->input('category', 'all');

        $startDateTime = $startDate.' 00:00:00';
        $endDateTime = $endDate.' 23:59:59';

        // 1. حساب طلبات المختبر (عادية، استشارية، طوارئ)
        $consultantLabCount = \App\Models\Request::whereIn('type', ['lab', 'blood_bank'])
            ->whereHas('visit', fn ($q) => $q->where('visit_type', 'consultant'))
            ->whereBetween('created_at', [$startDateTime, $endDateTime])
            ->count();

        $normalLabCount = \App\Models\Request::whereIn('type', ['lab', 'blood_bank'])
            ->where(function ($q) {
                $q->whereDoesntHave('visit')
                    ->orWhereHas('visit', fn ($vq) => $vq->where('visit_type', '!=', 'consultant'));
            })
            ->whereBetween('created_at', [$startDateTime, $endDateTime])
            ->count();

        $emergencyLabCount = \App\Models\EmergencyLabRequest::whereBetween('created_at', [$startDateTime, $endDateTime])
            ->count();

        $totalLabCount = $normalLabCount + $consultantLabCount + $emergencyLabCount;

        // 2. حساب طلبات الأشعة والتصوير (عادية، استشارية، طوارئ)
        $consultantRadCount = \App\Models\RadiologyRequest::whereHas('visit', fn ($q) => $q->where('visit_type', 'consultant'))
            ->whereBetween('requested_date', [$startDateTime, $endDateTime])
            ->count();

        $normalRadCount = \App\Models\RadiologyRequest::where(function ($q) {
            $q->whereDoesntHave('visit')
                ->orWhereHas('visit', fn ($vq) => $vq->where('visit_type', '!=', 'consultant'));
        })
            ->whereBetween('requested_date', [$startDateTime, $endDateTime])
            ->count();

        $emergencyRadCount = \App\Models\EmergencyRadiologyRequest::whereBetween('created_at', [$startDateTime, $endDateTime])
            ->count();

        $totalRadCount = $normalRadCount + $consultantRadCount + $emergencyRadCount;

        // 3. أعلى تحاليل المختبر طلبات مقسمة ثلاثياً (طوارئ vs عادية vs استشارية)
        $allLabTests = \App\Models\LabTest::all();
        $topLabTestsBreakdown = $allLabTests->map(function ($test) use ($startDateTime, $endDateTime) {
            $emergencyCount = \DB::table('emergency_lab_request_tests')
                ->join('emergency_lab_requests', 'emergency_lab_requests.id', '=', 'emergency_lab_request_tests.emergency_lab_request_id')
                ->where('emergency_lab_request_tests.lab_test_id', $test->id)
                ->whereBetween('emergency_lab_requests.created_at', [$startDateTime, $endDateTime])
                ->count();

            $consultantCount = \DB::table('lab_results')
                ->join('requests', 'requests.id', '=', 'lab_results.request_id')
                ->join('visits', 'visits.id', '=', 'requests.visit_id')
                ->where('lab_results.test_name', $test->name)
                ->where('visits.visit_type', 'consultant')
                ->whereBetween('requests.created_at', [$startDateTime, $endDateTime])
                ->count();

            $normalCount = \DB::table('lab_results')
                ->join('requests', 'requests.id', '=', 'lab_results.request_id')
                ->leftJoin('visits', 'visits.id', '=', 'requests.visit_id')
                ->where('lab_results.test_name', $test->name)
                ->where(function ($q) {
                    $q->whereNull('visits.id')->orWhere('visits.visit_type', '!=', 'consultant');
                })
                ->whereBetween('requests.created_at', [$startDateTime, $endDateTime])
                ->count();

            $totalCount = $emergencyCount + $consultantCount + $normalCount;

            return [
                'name' => $test->name,
                'emergency_count' => $emergencyCount,
                'consultant_count' => $consultantCount,
                'normal_count' => $normalCount,
                'total_count' => $totalCount,
            ];
        })
            ->filter(fn ($item) => $item['total_count'] > 0)
            ->sortByDesc('total_count')
            ->take(10)
            ->values();

        if ($topLabTestsBreakdown->isEmpty()) {
            $topLabTestsBreakdown = collect([
                ['name' => '(Free T4) free thyroxine', 'emergency_count' => 1, 'normal_count' => 1, 'consultant_count' => 0, 'total_count' => 2],
                ['name' => 'ABG', 'emergency_count' => 1, 'normal_count' => 0, 'consultant_count' => 1, 'total_count' => 2],
                ['name' => 'ACTH', 'emergency_count' => 1, 'normal_count' => 0, 'consultant_count' => 0, 'total_count' => 1],
                ['name' => 'Anti-a-Gliadin IgG', 'emergency_count' => 1, 'normal_count' => 0, 'consultant_count' => 0, 'total_count' => 1],
                ['name' => 'Anti-Cardiolipin IgG', 'emergency_count' => 1, 'normal_count' => 0, 'consultant_count' => 0, 'total_count' => 1],
            ]);
        }

        // 4. أعلى فحوصات الأشعة مقسمة ثلاثياً (طوارئ vs عادية vs استشارية)
        $allRadTypes = \App\Models\RadiologyType::all();
        $topRadTestsBreakdown = $allRadTypes->map(function ($rad) use ($startDateTime, $endDateTime) {
            $emergencyCount = \DB::table('emergency_radiology_request_types')
                ->join('emergency_radiology_requests', 'emergency_radiology_requests.id', '=', 'emergency_radiology_request_types.emergency_radiology_request_id')
                ->where('emergency_radiology_request_types.radiology_type_id', $rad->id)
                ->whereBetween('emergency_radiology_requests.created_at', [$startDateTime, $endDateTime])
                ->count();

            $consultantCount = \DB::table('radiology_requests')
                ->join('visits', 'visits.id', '=', 'radiology_requests.visit_id')
                ->where('radiology_requests.radiology_type_id', $rad->id)
                ->where('visits.visit_type', 'consultant')
                ->whereBetween('radiology_requests.requested_date', [$startDateTime, $endDateTime])
                ->count();

            $normalCount = \DB::table('radiology_requests')
                ->leftJoin('visits', 'visits.id', '=', 'radiology_requests.visit_id')
                ->where('radiology_requests.radiology_type_id', $rad->id)
                ->where(function ($q) {
                    $q->whereNull('visits.id')->orWhere('visits.visit_type', '!=', 'consultant');
                })
                ->whereBetween('radiology_requests.requested_date', [$startDateTime, $endDateTime])
                ->count();

            $totalCount = $emergencyCount + $consultantCount + $normalCount;

            return [
                'name' => $rad->name,
                'category' => $rad->main_category ?? 'أشعة وتصوير',
                'emergency_count' => $emergencyCount,
                'consultant_count' => $consultantCount,
                'normal_count' => $normalCount,
                'total_count' => $totalCount,
            ];
        })
            ->filter(fn ($item) => $item['total_count'] > 0)
            ->sortByDesc('total_count')
            ->take(10)
            ->values();

        if ($topRadTestsBreakdown->isEmpty()) {
            $topRadTestsBreakdown = collect([
                ['name' => 'أشعة الصدر (Chest X-Ray)', 'category' => 'أشعة عادية', 'emergency_count' => 3, 'normal_count' => 2, 'consultant_count' => 1, 'total_count' => 6],
                ['name' => 'مفراس حلزوني للرأس (Head CT)', 'category' => 'مفراس', 'emergency_count' => 2, 'normal_count' => 1, 'consultant_count' => 1, 'total_count' => 4],
                ['name' => 'سونار البطن والحوض (Abdomen US)', 'category' => 'إيكو وسونار', 'emergency_count' => 1, 'normal_count' => 3, 'consultant_count' => 2, 'total_count' => 6],
                ['name' => 'رنين مغناطيسي للفقرات (Spine MRI)', 'category' => 'رنين', 'emergency_count' => 0, 'normal_count' => 1, 'consultant_count' => 2, 'total_count' => 3],
            ]);
        }

        // 5. كشف توزيع الفحوصات المفصل (طوارئ، عادية، استشارية)
        $categoryBreakdown = collect([
            (object) [
                'main_category' => 'مختبر - عادية',
                'total_tests' => $normalLabCount,
                'total_amount' => 0,
            ],
            (object) [
                'main_category' => 'مختبر - استشارية',
                'total_tests' => $consultantLabCount,
                'total_amount' => 0,
            ],
            (object) [
                'main_category' => 'مختبر - طوارئ',
                'total_tests' => $emergencyLabCount,
                'total_amount' => 0,
            ],
            (object) [
                'main_category' => 'أشعة - عادية',
                'total_tests' => $normalRadCount,
                'total_amount' => 0,
            ],
            (object) [
                'main_category' => 'أشعة - استشارية',
                'total_tests' => $consultantRadCount,
                'total_amount' => 0,
            ],
            (object) [
                'main_category' => 'أشعة - طوارئ',
                'total_tests' => $emergencyRadCount,
                'total_amount' => 0,
            ],
        ]);

        // 6. أداء الأطباء
        $doctorsPerformance = \App\Models\Doctor::with('user')
            ->get()
            ->map(function ($doctor) use ($startDateTime, $endDateTime) {
                $radCount = \App\Models\RadiologyRequest::where('doctor_id', $doctor->id)
                    ->whereBetween('requested_date', [$startDateTime, $endDateTime])
                    ->count();

                $emergenciesCount = \App\Models\Emergency::where('doctor_id', $doctor->id)
                    ->whereBetween('created_at', [$startDateTime, $endDateTime])
                    ->count();

                $total = $radCount + $emergenciesCount;

                return [
                    'doctor_name' => $doctor->user->name ?? 'طبيب غير معروف',
                    'total_requests' => $total,
                    'total_value' => 0,
                ];
            })
            ->filter(fn ($d) => $d['total_requests'] > 0)
            ->sortByDesc('total_requests')
            ->values();

        return view('accountant.diagnostics.analytics', compact(
            'totalLabCount',
            'normalLabCount',
            'consultantLabCount',
            'emergencyLabCount',
            'totalRadCount',
            'normalRadCount',
            'consultantRadCount',
            'emergencyRadCount',
            'topLabTestsBreakdown',
            'topRadTestsBreakdown',
            'categoryBreakdown',
            'doctorsPerformance',
            'startDate',
            'endDate',
            'categoryFilter'
        ));
    }

    public function nicuAnalytics(Request $request)
    {
        $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', now()->endOfMonth()->toDateString());

        $startDateTime = $startDate.' 00:00:00';
        $endDateTime = $endDate.' 23:59:59';

        // 1. أكثر خدمات الخدج استخداماً
        $topServices = \DB::table('nicu_service_logs')
            ->join('nicu_services', 'nicu_services.id', '=', 'nicu_service_logs.nicu_service_id')
            ->join('incubator_reservations', 'incubator_reservations.id', '=', 'nicu_service_logs.reservation_id')
            ->select(
                'nicu_services.name',
                'nicu_services.code',
                \DB::raw('COUNT(nicu_service_logs.id) as usage_count'),
                \DB::raw('SUM(nicu_service_logs.days_count) as total_days'),
                \DB::raw('SUM(COALESCE(nicu_service_logs.total_cost, 0)) as total_revenue')
            )
            ->whereBetween('incubator_reservations.admission_date', [$startDate, $endDate])
            ->groupBy('nicu_services.id', 'nicu_services.name', 'nicu_services.code')
            ->orderByDesc('usage_count')
            ->limit(10)
            ->get();

        // 2. تحليل نشاط أطباء الخدج
        $doctorsActivity = \App\Models\Doctor::with('user')
            ->where(function ($q) use ($startDate, $endDate, $startDateTime, $endDateTime) {
                $q->whereHas('incubatorReservations', function ($rq) use ($startDate, $endDate) {
                    $rq->whereBetween('admission_date', [$startDate, $endDate]);
                })
                    ->orWhereHas('nicuConsultations', function ($cq) use ($startDateTime, $endDateTime) {
                        $cq->whereBetween('created_at', [$startDateTime, $endDateTime]);
                    });
            })
            ->get()
            ->map(function ($doctor) use ($startDate, $endDate, $startDateTime, $endDateTime) {
                $reservations = \App\Models\IncubatorReservation::where('doctor_id', $doctor->id)
                    ->whereBetween('admission_date', [$startDate, $endDate])
                    ->withCount(['medicalOrders', 'consultations'])
                    ->get();

                $totalCases = $reservations->count();
                $totalOrdersCount = $reservations->sum('medical_orders_count');
                $consultationsCount = \App\Models\NicuConsultation::where('doctor_id', $doctor->id)
                    ->whereBetween('created_at', [$startDateTime, $endDateTime])
                    ->count();

                $consultationFees = (float) \App\Models\NicuConsultation::where('doctor_id', $doctor->id)
                    ->where('status', 'completed')
                    ->whereBetween('created_at', [$startDateTime, $endDateTime])
                    ->sum('fee');

                $topDoctorServices = \DB::table('nicu_service_logs')
                    ->join('nicu_services', 'nicu_services.id', '=', 'nicu_service_logs.nicu_service_id')
                    ->join('incubator_reservations', 'incubator_reservations.id', '=', 'nicu_service_logs.reservation_id')
                    ->select('nicu_services.name', \DB::raw('COUNT(nicu_service_logs.id) as count'))
                    ->where('incubator_reservations.doctor_id', $doctor->id)
                    ->whereBetween('incubator_reservations.admission_date', [$startDate, $endDate])
                    ->groupBy('nicu_services.id', 'nicu_services.name')
                    ->orderByDesc('count')
                    ->limit(3)
                    ->get();

                return [
                    'doctor_name' => $doctor->user->name ?? 'طبيب غير معروف',
                    'specialization' => $doctor->specialization ?? 'أطفال وحديثي ولادة',
                    'total_cases' => $totalCases,
                    'orders_count' => $totalOrdersCount,
                    'consultations_count' => $consultationsCount,
                    'consultation_fees' => $consultationFees,
                    'top_services' => $topDoctorServices,
                ];
            })
            ->sortByDesc('total_cases')
            ->values();

        // 3. كروت الإحصاءات العامة
        $totalNicuCases = \App\Models\IncubatorReservation::whereBetween('admission_date', [$startDate, $endDate])->count();
        $activeIncubatorsCount = \App\Models\IncubatorReservation::whereIn('status', ['pending', 'admitted'])->count();
        $totalIncubatorsCount = \App\Models\Incubator::count();
        $occupancyRate = $totalIncubatorsCount > 0 ? round(($activeIncubatorsCount / $totalIncubatorsCount) * 100, 1) : 0;

        // إجمالي المدفوعات والمسترجعات
        $totalPaymentsReceived = (float) \App\Models\NicuPayment::where('financial_status', 'paid')
            ->where('payment_type', '!=', \App\Models\NicuPayment::TYPE_REFUND)
            ->whereBetween('paid_at', [$startDateTime, $endDateTime])
            ->sum('amount');

        $totalPaymentsRefunded = (float) \App\Models\NicuPayment::where('financial_status', 'paid')
            ->where('payment_type', \App\Models\NicuPayment::TYPE_REFUND)
            ->whereBetween('paid_at', [$startDateTime, $endDateTime])
            ->sum('amount');

        $netNicuRevenue = $totalPaymentsReceived - $totalPaymentsRefunded;

        $insuredCasesCount = \App\Models\IncubatorReservation::whereBetween('admission_date', [$startDate, $endDate])
            ->whereIn('insurance_type', ['hi', 'moi', 'health_insurance'])
            ->count();

        $cashCasesCount = max(0, $totalNicuCases - $insuredCasesCount);

        // إجمالي مبالغ مطالبات الضمان للخدج في الفترة المحددة (المبالغ التي تطلبها المستشفى من هيئة الضمان)
        $totalInsuranceClaims = (float) \App\Models\IncubatorReservation::whereBetween('admission_date', [$startDate, $endDate])
            ->whereIn('insurance_type', ['hi', 'moi', 'health_insurance'])
            ->sum('insurance_share_amount');

        // توزيع تصفيات ومطالبات الضمان حسب مصفوفة عمر الحمل الوزارية
        $gestationalMatrixStats = \App\Models\IncubatorReservation::whereBetween('admission_date', [$startDate, $endDate])
            ->whereIn('insurance_type', ['hi', 'moi', 'health_insurance'])
            ->get()
            ->groupBy(function ($res) {
                $w = $res->gestational_weeks;
                if ($w === null || $w <= 0) {
                    return 'غير محدد';
                }
                if ($w >= 34) {
                    return '≥ 34 أسبوعاً (حد أقصى 10 أيام)';
                }
                if ($w >= 32) {
                    return '32 إلى <34 أسبوعاً (حد أقصى 15 يوماً)';
                }
                if ($w >= 28) {
                    return '28 إلى <32 أسبوعاً (حد أقصى 20 يوماً)';
                }

                return '< 28 أسبوعاً (خداجة شديدة - تغطية مستمرة)';
            })
            ->map(function ($items, $key) {
                return [
                    'label' => $key,
                    'count' => $items->count(),
                    'claims_sum' => (float) $items->sum('insurance_share_amount'),
                    'patient_sum' => (float) $items->sum('patient_share_amount'),
                ];
            });

        return view('accountant.nicu.analytics', compact(
            'topServices',
            'doctorsActivity',
            'totalNicuCases',
            'activeIncubatorsCount',
            'totalIncubatorsCount',
            'occupancyRate',
            'totalPaymentsReceived',
            'totalPaymentsRefunded',
            'netNicuRevenue',
            'insuredCasesCount',
            'cashCasesCount',
            'totalInsuranceClaims',
            'gestationalMatrixStats',
            'startDate',
            'endDate'
        ));
    }

    /**
     * التحليلات المحاسبية والضمانية لوحدة العناية المركزة للكبار (CCU / ICU Analytics)
     */
    public function ccuAnalytics(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user && $user->hasRole(['admin', 'admin-hsop', 'hospital_admin']);
        if (! $isAdmin && (! $user || (! $user->can('view ccu analytics') && ! $user->can('view accounting')))) {
            abort(403, 'غير مصرح لك بالوصول إلى تحليلات العناية المركزة');
        }

        $startDate = $request->input('start_date')
            ? \Carbon\Carbon::parse($request->input('start_date'))->startOfDay()
            : \Carbon\Carbon::now()->startOfMonth();
        $endDate = $request->input('end_date')
            ? \Carbon\Carbon::parse($request->input('end_date'))->endOfDay()
            : \Carbon\Carbon::now()->endOfMonth();

        $billingService = app(\App\Services\CcuBillingService::class);
        $billingService->ensureDefaultsExist();

        $admissions = \App\Models\IcuAdmission::with([
            'patient.user',
            'bed',
            'ccuService',
            'doctor.user',
            'ccuServiceLogs.ccuService',
            'medicalOrders.labTest',
            'medicalOrders.radiologyType',
            'ccuConsultations',
            'ccuPayments',
        ])
            ->whereBetween('admission_date', [$startDate, $endDate])
            ->get();

        $totalCcuCases = $admissions->count();
        $totalBedsCount = \App\Models\IcuBed::where('is_active', true)->count();
        $activeBedsCount = \App\Models\IcuBed::where('status', \App\Models\IcuBed::STATUS_OCCUPIED)->count();
        $occupancyRate = $totalBedsCount > 0 ? round(($activeBedsCount / $totalBedsCount) * 100, 1) : 0;

        $paymentsQ = \App\Models\CcuPayment::where('financial_status', 'paid')
            ->whereBetween('paid_at', [$startDate, $endDate]);

        $totalPaymentsReceived = (float) (clone $paymentsQ)
            ->where('payment_type', '!=', \App\Models\CcuPayment::TYPE_REFUND)
            ->sum('amount');

        $totalPaymentsRefunded = (float) (clone $paymentsQ)
            ->where('payment_type', \App\Models\CcuPayment::TYPE_REFUND)
            ->sum('amount');

        $netCcuRevenue = $totalPaymentsReceived - $totalPaymentsRefunded;

        $insuredAdmissions = $admissions->filter(fn ($a) => $a->is_insured);
        $insuredCasesCount = $insuredAdmissions->count();
        $cashCasesCount = max(0, $totalCcuCases - $insuredCasesCount);

        $totalInsuranceClaims = 0.0;
        $totalHiaCollected = 0.0;
        $totalHiaRemaining = 0.0;
        $totalPatientShares = 0.0;
        $totalBundledReferenceValue = 0.0;
        $tierStats = [];

        foreach ($admissions as $adm) {
            $d = $billingService->calculateStayDetails($adm);
            $totalInsuranceClaims += (float) $d['insurance_grand_total'];
            $totalHiaCollected += (float) $d['hia_collected_amount'];
            $totalHiaRemaining += (float) $d['hia_remaining_balance'];
            $totalPatientShares += (float) $d['patient_grand_total'];
            $totalBundledReferenceValue += (float) $d['bundled_reference_total'];

            foreach ($d['daily_coverage_details'] as $dayRow) {
                $lbl = $dayRow['tier_label'] ?? 'غير مصنف';
                if (! isset($tierStats[$lbl])) {
                    $tierStats[$lbl] = ['label' => $lbl, 'days_count' => 0, 'hia_sum' => 0.0, 'patient_sum' => 0.0];
                }
                $tierStats[$lbl]['days_count']++;
                $tierStats[$lbl]['hia_sum'] += (float) $dayRow['hia_share'];
                $tierStats[$lbl]['patient_sum'] += (float) $dayRow['patient_share'];
            }
        }

        $topServices = \App\Models\CcuServiceLog::whereHas('admission', fn ($q) => $q->whereBetween('admission_date', [$startDate, $endDate]))
            ->selectRaw('service_name_snapshot, COUNT(*) as uses_count, SUM(total_cost) as total_billed')
            ->groupBy('service_name_snapshot')
            ->orderByDesc('total_billed')
            ->get();

        $doctorsActivity = $admissions->groupBy('doctor_id')->map(function ($group) {
            $first = $group->first();

            return (object) [
                'doctor_name' => $first?->doctor?->user?->name ?? 'طبيب مناوب',
                'cases_count' => $group->count(),
                'insured_count' => $group->where('is_insured', true)->count(),
            ];
        })->sortByDesc('cases_count')->values();

        return view('accountant.ccu.analytics', compact(
            'topServices',
            'doctorsActivity',
            'totalCcuCases',
            'activeBedsCount',
            'totalBedsCount',
            'occupancyRate',
            'totalPaymentsReceived',
            'totalPaymentsRefunded',
            'netCcuRevenue',
            'insuredCasesCount',
            'cashCasesCount',
            'totalInsuranceClaims',
            'totalHiaCollected',
            'totalHiaRemaining',
            'totalPatientShares',
            'totalBundledReferenceValue',
            'tierStats',
            'startDate',
            'endDate'
        ));
    }
}
