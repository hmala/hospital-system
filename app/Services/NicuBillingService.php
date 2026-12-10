<?php

namespace App\Services;

use App\Models\IncubatorReservation;
use App\Models\NicuService;
use App\Models\NicuServiceLog;
use Carbon\Carbon;

class NicuBillingService
{
    /**
     * نقطة الفصل القياسية لليوم الفندقي السريري (الساعة 12:00 ظهراً بتوقيت العراق)
     */
    const CUTOFF_HOUR = 12;

    /**
     * نافذة السماحية بالساعات (6 ساعات قبل وبعد الساعة 12:00 ظهراً)
     */
    const GRACE_PERIOD_HOURS = 6;

    /**
     * حساب تفاصيل الإقامة والتكلفة التراكمية مع تطبيق سماحية الـ 6 ساعات
     */
    public function calculateStayDetails(IncubatorReservation $reservation): array
    {
        $admissionDateTime = Carbon::parse(
            $reservation->admission_date->format('Y-m-d').' '.
            ($reservation->admission_time ? $reservation->admission_time->format('H:i') : '00:00')
        );

        $endDateTime = $reservation->discharge_date
            ? Carbon::parse(
                $reservation->discharge_date->format('Y-m-d').' '.
                ($reservation->discharge_time ? $reservation->discharge_time->format('H:i') : '23:59')
            )
            : ($reservation->medical_discharged_at ? Carbon::parse($reservation->medical_discharged_at) : now());

        $totalHours = max(0, $admissionDateTime->diffInHours($endDateTime));

        // حساب عدد الأيام الفندقية المطبقة وفق قواعد السماحية
        $billableDays = $this->calculateBillableDays($admissionDateTime, $endDateTime);

        // جلب سجلات الخدمات إن وجدت أو إنشاء سجل افتراضي
        $serviceLogs = $reservation->serviceLogs()->with('nicuService')->get();

        $isInsured = $reservation->is_insured;
        $gestationalWeeks = $reservation->gestational_weeks;
        $policyCategory = $reservation->policy_category ?: ($reservation->patient?->healthInsuranceCategory?->code ?: 'E');

        $serviceBreakdown = [];
        $totalServiceCost = 0.0;
        $totalPatientServiceShare = 0.0;
        $totalInsuranceServiceShare = 0.0;
        $dailyCoverageDetails = [];
        $cumulativeDayCounter = 1;

        if ($serviceLogs->isNotEmpty()) {
            $totalCalculatedDays = $billableDays['days'];
            $closedLogsDays = (int) $serviceLogs->whereNotNull('end_time')->sum('days_count');
            $activeOpenDays = max(1, $totalCalculatedDays - $closedLogsDays);

            foreach ($serviceLogs as $log) {
                // إذا كان السجل مفتوحاً (قيد الرقود)، يُحتسب عدد الأيام الحية تلقائياً حتى اليوم الفندقي الحالي
                $days = $log->end_time === null ? $activeOpenDays : max(1, (int) $log->days_count);

                // احتساب الأجرة الفعالة بناءً على حالة التأمين الحالية (كاش مقابل تسعيرة الضمان hi_price)
                $effectiveFee = $log->nicuService
                    ? (float) $log->nicuService->getEffectiveFee($reservation->insurance_type ?? 'none')
                    : (float) $log->daily_fee;
                $fee = $effectiveFee > 0 ? $effectiveFee : (float) $log->daily_fee;
                $cost = (float) ($days * $fee);
                $totalServiceCost += $cost;

                // تحديث السجل المفتوح في قاعدة البيانات بالمدة والأجرة المحتسبة الحية
                if ($log->end_time === null && ($log->days_count != $days || $log->total_cost != $cost || $log->daily_fee != $fee)) {
                    $log->updateQuietly([
                        'daily_fee' => $fee,
                        'days_count' => $days,
                        'total_cost' => $cost,
                    ]);
                }

                $logPatientShare = 0.0;
                $logInsuranceShare = 0.0;
                $logAvgHiaPercent = 0.0;

                if ($isInsured) {
                    $serviceCode = $log->nicuService?->code ?? '';
                    for ($d = 0; $d < $days; $d++) {
                        $currentDayNumber = $cumulativeDayCounter + $d;
                        $cov = $this->getInsuranceCoverageForDay(
                            $currentDayNumber,
                            $fee,
                            $gestationalWeeks,
                            $policyCategory,
                            $serviceCode,
                            $reservation->custom_copay_percentage,
                            $log->nicuService?->fixed_copay_percentage,
                            $reservation->insurance_type ?? 'hi',
                            $reservation->moi_copay_percentage
                        );
                        $logPatientShare += $cov['patient_share'];
                        $logInsuranceShare += $cov['hia_share'];
                        $dailyCoverageDetails[] = array_merge($cov, [
                            'day_number' => $currentDayNumber,
                            'service_name' => $log->nicuService?->name ?? 'خدمة الخدج',
                        ]);
                    }
                    $logAvgHiaPercent = $cost > 0 ? round(($logInsuranceShare / $cost) * 100, 1) : 0;
                    $totalPatientServiceShare += $logPatientShare;
                    $totalInsuranceServiceShare += $logInsuranceShare;

                    // تحديث مبالغ الحصة في السجل إذا تغيرت
                    if ($log->patient_share != $logPatientShare || $log->insurance_share != $logInsuranceShare) {
                        $log->updateQuietly([
                            'patient_share' => $logPatientShare,
                            'insurance_share' => $logInsuranceShare,
                            'coverage_percentage' => $logAvgHiaPercent,
                        ]);
                    }
                } else {
                    $totalPatientServiceShare += $cost;
                }

                $cumulativeDayCounter += $days;

                $serviceBreakdown[] = [
                    'service_name' => $log->nicuService?->name ?? 'خدمة رعاية خدج',
                    'official_claim_name' => $log->nicuService?->official_claim_name ?? null,
                    'daily_fee' => $fee,
                    'days' => $days,
                    'total' => $cost,
                    'patient_share' => $isInsured ? $logPatientShare : $cost,
                    'insurance_share' => $isInsured ? $logInsuranceShare : 0.0,
                    'hia_percent' => $isInsured ? $logAvgHiaPercent : 0.0,
                    'start_time' => $log->start_time?->format('Y-m-d H:i'),
                    'end_time' => $log->end_time?->format('Y-m-d H:i'),
                    'reason' => $log->reason_for_switch,
                    'notes' => $log->notes,
                ];
            }
        } else {
            // اعتماد الخدمة الحالية أو الحاضنة
            $dailyFee = 0.0;
            $serviceName = 'حاضنة رعاية الخدج';
            $officialClaimName = null;
            $serviceCode = '';

            if ($reservation->nicuService) {
                $dailyFee = (float) $reservation->nicuService->getEffectiveFee($reservation->insurance_type ?? 'none');
                $serviceName = $reservation->nicuService->name;
                $officialClaimName = $reservation->nicuService->official_claim_name;
                $serviceCode = $reservation->nicuService->code;
            } elseif ($reservation->incubator) {
                $dailyFee = (float) $reservation->incubator->daily_fee;
            }

            $daysCount = $billableDays['days'];
            $totalServiceCost = $daysCount * $dailyFee;

            if ($isInsured) {
                for ($d = 1; $d <= $daysCount; $d++) {
                    $cov = $this->getInsuranceCoverageForDay(
                        $d,
                        $dailyFee,
                        $gestationalWeeks,
                        $policyCategory,
                        $serviceCode,
                        $reservation->custom_copay_percentage,
                        $reservation->nicuService?->fixed_copay_percentage,
                        $reservation->insurance_type ?? 'hi',
                        $reservation->moi_copay_percentage
                    );
                    $totalPatientServiceShare += $cov['patient_share'];
                    $totalInsuranceServiceShare += $cov['hia_share'];
                    $dailyCoverageDetails[] = array_merge($cov, [
                        'day_number' => $d,
                        'service_name' => $serviceName,
                    ]);
                }
            } else {
                $totalPatientServiceShare = $totalServiceCost;
                $totalInsuranceServiceShare = 0.0;
            }

            $serviceBreakdown[] = [
                'service_name' => $serviceName,
                'official_claim_name' => $officialClaimName,
                'daily_fee' => $dailyFee,
                'days' => $daysCount,
                'total' => $totalServiceCost,
                'patient_share' => $totalPatientServiceShare,
                'insurance_share' => $totalInsuranceServiceShare,
                'hia_percent' => $totalServiceCost > 0 ? round(($totalInsuranceServiceShare / $totalServiceCost) * 100, 1) : 0,
                'start_time' => $admissionDateTime->format('Y-m-d H:i'),
                'end_time' => $endDateTime->format('Y-m-d H:i'),
                'reason' => null,
            ];
        }

        // استشارات الأطباء التخصصية
        $consultations = $reservation->consultations()->where('status', '!=', 'cancelled')->get();
        $totalConsultationsCost = 0.0;
        $totalPatientConsultationsShare = 0.0;
        $totalInsuranceConsultationsShare = 0.0;

        foreach ($consultations as $con) {
            $fee = (float) $con->fee;
            $totalConsultationsCost += $fee;

            if ($isInsured && $con->consultation_type === 'internal') {
                if ($reservation->insurance_type === 'moi') {
                    $moiCopay = (float) ($reservation->moi_copay_percentage ?? 0);
                    $patPct = ($moiCopay >= 15.0) ? 15.0 : 0.0;
                    $insPct = 100.0 - $patPct;
                    $patShare = round($fee * ($patPct / 100), 2);
                    $insShare = round($fee - $patShare, 2);
                    $isCovered = true;
                    $covPercent = $insPct;
                    $statusText = $patPct == 0 ? 'مشمولة بضمان قوى الأمن (100% داخلية)' : 'مشمولة بضمان قوى الأمن (85% داخلية / 15% مريض)';
                    $badgeClass = 'bg-info text-white';
                } else {
                    // استشارة داخلية: مشمولة بالضمان وفق الفئة A (معفاة 100%) أو الفئات الاعتيادية (10% مريض / 90% ضمان)
                    $isCategoryA = strtoupper(trim(str_replace('الفئة', '', (string) $policyCategory))) === 'A';
                    $patShare = $isCategoryA ? 0.0 : round($fee * 0.10, 2);
                    $insShare = $isCategoryA ? $fee : round($fee * 0.90, 2);
                    $isCovered = true;
                    $covPercent = $isCategoryA ? 100.0 : 90.0;
                    $statusText = $isCategoryA ? 'مشمولة بالضمان (100% إعفاء تام)' : 'مشمولة بالضمان (90%)';
                    $badgeClass = 'bg-success text-white';
                }
            } else {
                // استشارة خارجية أو غير مضمون: 100% كاش على المريض دائماً حتى وإن كان الطفل مشمولاً بالضمان
                $patShare = $fee;
                $insShare = 0.0;
                $isCovered = false;
                $covPercent = 0.0;
                $statusText = $con->consultation_type === 'external'
                    ? 'طبيب زائر خارجي (كاش 100% - خارج الضمان)'
                    : ($isInsured ? 'غير مشمولة (كاش 100%)' : 'نقدي (كاش)');
                $badgeClass = $con->consultation_type === 'external' ? 'bg-danger text-white' : ($isInsured ? 'bg-secondary text-white' : 'bg-light text-dark border');
            }

            $con->is_covered = $isCovered;
            $con->coverage_percentage = $covPercent;
            $con->coverage_status_text = $statusText;
            $con->coverage_badge_class = $badgeClass;
            $con->insurance_share = $insShare;
            $con->patient_share = $patShare;

            $totalPatientConsultationsShare += $patShare;
            $totalInsuranceConsultationsShare += $insShare;
        }

        // طلبات الفحوصات المخبرية والأشعة والأدوية
        $medicalOrders = $reservation->medicalOrders()
            ->where('status', '!=', 'cancelled')
            ->with(['labTest', 'radiologyType'])
            ->get();

        $totalOrdersCost = 0.0;
        $totalPatientOrdersShare = 0.0;
        $totalInsuranceOrdersShare = 0.0;

        $totalLabCost = 0.0;
        $insuranceLabShare = 0.0;
        $patientLabShare = 0.0;

        $totalRadCost = 0.0;
        $insuranceRadShare = 0.0;
        $patientRadShare = 0.0;

        $totalMedCost = 0.0;
        $insuranceMedShare = 0.0;
        $patientMedShare = 0.0;

        foreach ($medicalOrders as $ord) {
            $price = (float) $ord->price;
            $isCovered = false;
            $covPercent = 0.0;
            $insShare = 0.0;
            $patShare = $price;
            $statusText = 'غير مشمول (كاش 100%)';
            $badgeClass = 'bg-secondary text-white';

            if ($isInsured) {
                if ($reservation->insurance_type === 'moi') {
                    $moiCopay = (float) ($reservation->moi_copay_percentage ?? 0);
                    $patPct = ($moiCopay >= 15.0) ? 15.0 : 0.0;
                    $insPct = 100.0 - $patPct;

                    if ($ord->order_type === 'lab') {
                        $test = $ord->labTest;
                        if ($test && $test->is_moi_active && (float) ($test->moi_price ?? $test->price) > 0) {
                            $isCovered = true;
                            $approvedPrice = (float) ($test->moi_price > 0 ? $test->moi_price : $test->price);
                            $patShare = round($approvedPrice * ($patPct / 100), 2);
                            $insShare = round($approvedPrice - $patShare, 2);
                            $covPercent = $insPct;
                            $statusText = $patPct == 0 ? 'مشمول بضمان قوى الأمن (100% داخلية)' : 'مشمول بضمان قوى الأمن (85% داخلية / 15% مريض)';
                            $badgeClass = 'bg-info text-white';
                        }
                    } elseif ($ord->order_type === 'radiology') {
                        $rad = $ord->radiologyType;
                        if ($rad && $rad->is_moi_active && (float) ($rad->moi_price ?? $rad->price) > 0) {
                            $isCovered = true;
                            $approvedPrice = (float) ($rad->moi_price > 0 ? $rad->moi_price : $rad->price);
                            $patShare = round($approvedPrice * ($patPct / 100), 2);
                            $insShare = round($approvedPrice - $patShare, 2);
                            $covPercent = $insPct;
                            $statusText = $patPct == 0 ? 'مشمول بضمان قوى الأمن (100% داخلية)' : 'مشمول بضمان قوى الأمن (85% داخلية / 15% مريض)';
                            $badgeClass = 'bg-info text-white';
                        }
                    }
                } else {
                    $isCategoryA = strtoupper(trim(str_replace('الفئة', '', (string) $policyCategory))) === 'A';
                    if ($ord->order_type === 'lab') {
                        // فحص مختبر: إذا كان مشمولاً وفعالاً بالضمان
                        $test = $ord->labTest;
                        if ($test && $test->is_hi_active && (float) $test->hi_price > 0) {
                            $isCovered = true;
                            $covPercent = $isCategoryA ? 100.0 : 75.0; // الفئة A إعفاء 100%، والفئات الأخرى استقطاع 25% مريض / 75% ضمان
                            $approvedPrice = (float) $test->hi_price;
                            $insShare = $isCategoryA ? $approvedPrice : round($approvedPrice * 0.75, 2);
                            $patShare = $isCategoryA ? 0.0 : round($approvedPrice * 0.25, 2);
                            $statusText = $isCategoryA ? 'مشمول بالضمان (100% إعفاء)' : 'مشمول بالضمان (75%)';
                            $badgeClass = 'bg-success text-white';
                        }
                    } elseif ($ord->order_type === 'radiology') {
                        // فحص أشعة وسونار: إذا كان مشمولاً وفعالاً بالضمان
                        $rad = $ord->radiologyType;
                        if ($rad && $rad->is_hi_active && (float) $rad->hi_price > 0) {
                            $isCovered = true;
                            $covPercent = $isCategoryA ? 100.0 : 75.0; // الفئة A إعفاء 100%، والفئات الأخرى استقطاع 25% مريض / 75% ضمان
                            $approvedPrice = (float) $rad->hi_price;
                            $insShare = $isCategoryA ? $approvedPrice : round($approvedPrice * 0.75, 2);
                            $patShare = $isCategoryA ? 0.0 : round($approvedPrice * 0.25, 2);
                            $statusText = $isCategoryA ? 'مشمول بالضمان (100% إعفاء)' : 'مشمول بالضمان (75%)';
                            $badgeClass = 'bg-info text-white';
                        }
                    }
                }
            } else {
                $statusText = 'نقدي (كاش)';
                $badgeClass = 'bg-light text-dark border';
            }

            $ord->is_covered = $isCovered;
            $ord->coverage_percentage = $covPercent;
            $ord->coverage_status_text = $statusText;
            $ord->coverage_badge_class = $badgeClass;
            $ord->insurance_share = $insShare;
            $ord->patient_share = $patShare;

            $totalOrdersCost += $price;
            $totalInsuranceOrdersShare += $insShare;
            $totalPatientOrdersShare += $patShare;

            if ($ord->order_type === 'lab') {
                $totalLabCost += $price;
                $insuranceLabShare += $insShare;
                $patientLabShare += $patShare;
            } elseif ($ord->order_type === 'radiology') {
                $totalRadCost += $price;
                $insuranceRadShare += $insShare;
                $patientRadShare += $patShare;
            } else {
                $totalMedCost += $price;
                $insuranceMedShare += $insShare;
                $patientMedShare += $patShare;
            }
        }

        $ordersByType = [
            'lab' => $totalLabCost,
            'radiology' => $totalRadCost,
            'medication' => $totalMedCost,
        ];

        // الخدمات الإضافية والفندقية للخدج (100% كاش على المريض - خارج تغطية الضمان الصحي)
        $hasNicuExtraServicesTable = \Illuminate\Support\Facades\Schema::hasTable('nicu_extra_services');
        $extraServices = $hasNicuExtraServicesTable
            ? $reservation->extraServices()->with(['service', 'createdBy'])->get()
            : collect();
        $totalExtraServicesCost = (float) $extraServices->sum(function ($item) {
            return (float) $item->total_amount;
        });

        $grandTotal = $totalServiceCost + $totalConsultationsCost + $totalOrdersCost + $totalExtraServicesCost;

        $insuranceGrandTotal = $isInsured
            ? ($totalInsuranceServiceShare + $totalInsuranceOrdersShare + $totalInsuranceConsultationsShare)
            : 0.0;

        $patientGrandTotal = $isInsured
            ? ($totalPatientServiceShare + $totalPatientOrdersShare + $totalPatientConsultationsShare + $totalExtraServicesCost)
            : $grandTotal;

        // تحديث الحجز إذا كان تأميناً بالمبالغ التراكمية الشاملة
        if ($isInsured) {
            $reservation->updateQuietly([
                'patient_share_amount' => $patientGrandTotal,
                'insurance_share_amount' => $insuranceGrandTotal,
                'coverage_summary' => [
                    'insurance_type' => $reservation->insurance_type,
                    'policy_category' => $policyCategory,
                    'gestational_weeks' => $gestationalWeeks,
                    'total_service_cost' => $totalServiceCost,
                    'patient_service_share' => $totalPatientServiceShare,
                    'insurance_service_share' => $totalInsuranceServiceShare,
                    'total_lab_cost' => $totalLabCost,
                    'patient_lab_share' => $patientLabShare,
                    'insurance_lab_share' => $insuranceLabShare,
                    'total_radiology_cost' => $totalRadCost,
                    'patient_radiology_share' => $patientRadShare,
                    'insurance_radiology_share' => $insuranceRadShare,
                    'total_consultations_cost' => $totalConsultationsCost,
                    'patient_consultations_share' => $totalPatientConsultationsShare,
                    'insurance_consultations_share' => $totalInsuranceConsultationsShare,
                    'total_extra_services_cost' => $totalExtraServicesCost,
                    'daily_details' => $dailyCoverageDetails,
                ],
            ]);
        } else {
            $reservation->updateQuietly([
                'patient_share_amount' => $grandTotal,
                'insurance_share_amount' => 0.0,
            ]);
        }

        $totalPaid = $reservation->total_paid_amount;
        $netBalance = max(0, $patientGrandTotal - $totalPaid);
        $excessDeposit = max(0, $totalPaid - $patientGrandTotal);

        return [
            'total_hours' => $totalHours,
            'calculated_days' => $billableDays['days'],
            'days_count' => $billableDays['days'],
            'admission_grace_applied' => $billableDays['admission_grace'],
            'discharge_grace_applied' => $billableDays['discharge_grace'],
            'grace_notes' => $billableDays['notes'],
            'is_insured' => $isInsured,
            'insurance_type' => $reservation->insurance_type,
            'policy_category' => $policyCategory,
            'gestational_weeks' => $gestationalWeeks,
            'total_service_cost' => $totalServiceCost,
            'patient_share_total' => $totalPatientServiceShare,
            'insurance_share_total' => $totalInsuranceServiceShare,
            'service_breakdown' => $serviceBreakdown,
            'daily_coverage_details' => $dailyCoverageDetails,
            'total_consultations_cost' => $totalConsultationsCost,
            'patient_consultations_share' => $totalPatientConsultationsShare,
            'insurance_consultations_share' => $totalInsuranceConsultationsShare,
            'consultations' => $consultations,
            'total_orders_cost' => $totalOrdersCost,
            'patient_orders_share' => $totalPatientOrdersShare,
            'insurance_orders_share' => $totalInsuranceOrdersShare,
            'total_lab_cost' => $totalLabCost,
            'patient_lab_share' => $patientLabShare,
            'insurance_lab_share' => $insuranceLabShare,
            'total_radiology_cost' => $totalRadCost,
            'patient_radiology_share' => $patientRadShare,
            'insurance_radiology_share' => $insuranceRadShare,
            'orders_by_type' => $ordersByType,
            'medical_orders' => $medicalOrders,
            'extra_services' => $extraServices,
            'total_extra_services_cost' => $totalExtraServicesCost,
            'grand_total' => $grandTotal,
            'patient_grand_total' => $patientGrandTotal,
            'insurance_grand_total' => $insuranceGrandTotal,
            'total_paid' => $totalPaid,
            'net_balance' => $netBalance,
            'excess_deposit' => $excessDeposit,
            'payments' => $reservation->payments()->with('cashier')->latest()->get(),
            'start_datetime' => $admissionDateTime,
            'end_datetime' => $endDateTime,
        ];
    }

    /**
     * حساب الأيام الفندقية الدقيقة مع فحص سماحية الـ 6 ساعات
     */
    public function calculateBillableDays(Carbon $admission, Carbon $discharge): array
    {
        $admissionGrace = false;
        $dischargeGrace = false;
        $notes = [];

        // 1. فحص سماحية الدخول (إذا دخل بين 06:00 صباحاً و 12:00 ظهراً)
        $admissionHour = $admission->hour;
        if ($admissionHour >= (self::CUTOFF_HOUR - self::GRACE_PERIOD_HOURS) && $admissionHour < self::CUTOFF_HOUR) {
            $admissionGrace = true;
            $notes[] = 'شمل بسماحية الدخول الصباحية (أقل من 6 ساعات قبل 12:00 ظهراً) دون فتح يوم إضافي مبكر.';
        }

        // 2. فحص سماحية الخروج (إذا خرج بين 12:00 ظهراً و 18:00 مساءً)
        $dischargeHour = $discharge->hour;
        if ($dischargeHour >= self::CUTOFF_HOUR && $dischargeHour < (self::CUTOFF_HOUR + self::GRACE_PERIOD_HOURS)) {
            $dischargeGrace = true;
            $notes[] = 'شمل بسماحية الخروج المسائية (أقل من 6 ساعات بعد 12:00 ظهراً) معفى من احتساب يوم كامل إضافي.';
        }

        // حساب عدد الأيام الفندقية
        // نبدأ بحساب فرق الأيام الكاملة
        $days = $admission->copy()->startOfDay()->diffInDays($discharge->copy()->startOfDay());

        if ($days == 0) {
            // نفس اليوم: يحتسب يوماً واحداً كحد أدنى
            $days = 1;
        } else {
            // إذا كان الدخول صباحياً ومشمول بالسماحية، نعدل الأساس
            // اليوم الأول دائماً 1، ثم كل تجاوز للظهيرة بدون سماحية يزيد يوماً
            $days = max(1, $days);

            // إذا تجاوزت ساعة الخروج الـ 12 ظهراً ولم تشمل بسماحية الخروج (أي خرج بعد 18:00)
            if ($dischargeHour >= (self::CUTOFF_HOUR + self::GRACE_PERIOD_HOURS)) {
                $days += 1;
            }
        }

        return [
            'days' => max(1, (int) $days),
            'admission_grace' => $admissionGrace,
            'discharge_grace' => $dischargeGrace,
            'notes' => $notes,
        ];
    }

    /**
     * الحصول على تاريخ بداية الدورة الفندقية السريرية (الساعة 12:00 ظهراً بتوقيت العراق)
     */
    public function getHotelCycleDate(Carbon $dateTime): string
    {
        return ($dateTime->hour < self::CUTOFF_HOUR)
            ? $dateTime->copy()->subDay()->format('Y-m-d')
            : $dateTime->format('Y-m-d');
    }

    /**
     * احتساب تفاصيل التغطية لليوم المحدد وفق قواعد هيئة الضمان الصحي الرسمية للعمر الحملي
     *
     * @param  int  $dayNumber  رقم اليوم التراكمي في الإقامة (1, 2, 3...)
     * @param  float  $dailyFee  الأجرة اليومية المعتمدة
     * @param  int|null  $gestationalWeeks  العمر الحملي بالأسابيع
     * @param  string  $policyCategory  فئة الوثيقة (E, H, A, D...)
     * @param  string  $serviceCode  رمز الخدمة
     */
    public function getInsuranceCoverageForDay(
        int $dayNumber,
        float $dailyFee,
        ?int $gestationalWeeks = null,
        string $policyCategory = 'E',
        string $serviceCode = '',
        ?float $customCopayPercentage = null,
        ?float $serviceFixedCopayPercentage = null,
        string $insuranceType = 'hi',
        ?float $moiCopayPercentage = null
    ): array {
        $insType = strtolower($insuranceType);

        // 1. ضمان قوى الأمن الداخلي (الداخلية - MOI)
        if ($insType === 'moi') {
            $moiCopay = $moiCopayPercentage !== null ? (float) $moiCopayPercentage : 0.0;
            $patPct = ($moiCopay >= 15.0) ? 15.0 : 0.0;
            $insPct = 100.0 - $patPct;
            $patShare = round($dailyFee * ($patPct / 100), 2);
            $insShare = round($dailyFee - $patShare, 2);

            return [
                'hia_percent' => $insPct,
                'patient_percent' => $patPct,
                'hia_share' => $insShare,
                'patient_share' => $patShare,
                'tier_label' => $patPct == 0
                    ? 'ضمان قوى الأمن (100% داخلية / 0% مريض)'
                    : 'ضمان قوى الأمن (85% داخلية / 15% مريض)',
            ];
        }

        $category = strtoupper(trim(str_replace('الفئة', '', $policyCategory)));

        // 2. الفئة A (الرعاية الاجتماعية، ذوي الشهداء) معفاة 100%
        if ($category === 'A') {
            return [
                'hia_percent' => 100.0,
                'patient_percent' => 0.0,
                'hia_share' => $dailyFee,
                'patient_share' => 0.0,
                'tier_label' => 'الفئة A - إعفاء تام (100% ضمان)',
            ];
        }

        // 3. نسبة استقطاع مخصصة ثابتة (Custom Copay Override) سواء على مستوى الحجز أو الخدمة
        $effectiveFixedCopay = null;
        if ($customCopayPercentage !== null && $customCopayPercentage !== '') {
            $effectiveFixedCopay = (float) $customCopayPercentage;
        } elseif ($serviceFixedCopayPercentage !== null && $serviceFixedCopayPercentage !== '') {
            $effectiveFixedCopay = (float) $serviceFixedCopayPercentage;
        }

        if ($effectiveFixedCopay !== null) {
            $patPct = max(0.0, min(100.0, $effectiveFixedCopay));
            $insPct = 100.0 - $patPct;
            $patShare = round($dailyFee * ($patPct / 100), 2);
            $insShare = round($dailyFee - $patShare, 2);
            $sourceLabel = ($customCopayPercentage !== null && $customCopayPercentage !== '')
                ? 'استقطاع حجز مخصص'
                : 'استقطاع خدمة ثابت';

            return [
                'hia_percent' => $insPct,
                'patient_percent' => $patPct,
                'hia_share' => $insShare,
                'patient_share' => $patShare,
                'tier_label' => "{$sourceLabel} ({$patPct}% مريض / {$insPct}% ضمان)",
            ];
        }

        // 4. إذا كانت الخدمة رقود اعتيادي خارج الخدج (ردهة أطفال / غرفة منفردة)
        if ($serviceCode === 'pediatric_inpatient') {
            return [
                'hia_percent' => 90.0,
                'patient_percent' => 10.0,
                'hia_share' => round($dailyFee * 0.90, 2),
                'patient_share' => round($dailyFee * 0.10, 2),
                'tier_label' => 'رقود ردهة اعتيادي (90% ضمان / 10% مريض)',
            ];
        }

        // 3. قواعد العمر الحملي الرسمية للخدج
        if ($gestationalWeeks !== null && $gestationalWeeks > 0) {
            if ($gestationalWeeks >= 34) {
                // الفئة الأولى: 34 أسبوع فما فوق (أقصى تغطية 10 أيام)
                if ($dayNumber <= 5) {
                    return [
                        'hia_percent' => 75.0,
                        'patient_percent' => 25.0,
                        'hia_share' => round($dailyFee * 0.75, 2),
                        'patient_share' => round($dailyFee * 0.25, 2),
                        'tier_label' => 'عمر ≥34 أسبوع (الأيام 1-5: 75% ضمان / 25% مريض)',
                    ];
                } elseif ($dayNumber <= 10) {
                    return [
                        'hia_percent' => 50.0,
                        'patient_percent' => 50.0,
                        'hia_share' => round($dailyFee * 0.50, 2),
                        'patient_share' => round($dailyFee * 0.50, 2),
                        'tier_label' => 'عمر ≥34 أسبوع (الأيام 6-10: 50% ضمان / 50% مريض)',
                    ];
                } else {
                    return [
                        'hia_percent' => 0.0,
                        'patient_percent' => 100.0,
                        'hia_share' => 0.0,
                        'patient_share' => $dailyFee,
                        'tier_label' => 'تجاوز الحد الأقصى 10 أيام (100% مريض)',
                    ];
                }
            } elseif ($gestationalWeeks >= 32) {
                // الفئة الثانية: 32 إلى أقل من 34 أسبوع (أقصى تغطية 15 يوماً)
                if ($dayNumber <= 5) {
                    return [
                        'hia_percent' => 75.0,
                        'patient_percent' => 25.0,
                        'hia_share' => round($dailyFee * 0.75, 2),
                        'patient_share' => round($dailyFee * 0.25, 2),
                        'tier_label' => 'عمر 32-34 أسبوع (الأيام 1-5: 75% ضمان / 25% مريض)',
                    ];
                } elseif ($dayNumber <= 10) {
                    return [
                        'hia_percent' => 50.0,
                        'patient_percent' => 50.0,
                        'hia_share' => round($dailyFee * 0.50, 2),
                        'patient_share' => round($dailyFee * 0.50, 2),
                        'tier_label' => 'عمر 32-34 أسبوع (الأيام 6-10: 50% ضمان / 50% مريض)',
                    ];
                } elseif ($dayNumber <= 15) {
                    return [
                        'hia_percent' => 25.0,
                        'patient_percent' => 75.0,
                        'hia_share' => round($dailyFee * 0.25, 2),
                        'patient_share' => round($dailyFee * 0.75, 2),
                        'tier_label' => 'عمر 32-34 أسبوع (الأيام 11-15: 25% ضمان / 75% مريض)',
                    ];
                } else {
                    return [
                        'hia_percent' => 0.0,
                        'patient_percent' => 100.0,
                        'hia_share' => 0.0,
                        'patient_share' => $dailyFee,
                        'tier_label' => 'تجاوز الحد الأقصى 15 يوماً (100% مريض)',
                    ];
                }
            } elseif ($gestationalWeeks >= 28) {
                // الفئة الثالثة: 28 إلى أقل من 32 أسبوع (أقصى تغطية 20 يوماً)
                if ($dayNumber <= 5) {
                    return [
                        'hia_percent' => 75.0,
                        'patient_percent' => 25.0,
                        'hia_share' => round($dailyFee * 0.75, 2),
                        'patient_share' => round($dailyFee * 0.25, 2),
                        'tier_label' => 'عمر 28-32 أسبوع (الأيام 1-5: 75% ضمان / 25% مريض)',
                    ];
                } elseif ($dayNumber <= 10) {
                    return [
                        'hia_percent' => 50.0,
                        'patient_percent' => 50.0,
                        'hia_share' => round($dailyFee * 0.50, 2),
                        'patient_share' => round($dailyFee * 0.50, 2),
                        'tier_label' => 'عمر 28-32 أسبوع (الأيام 6-10: 50% ضمان / 50% مريض)',
                    ];
                } elseif ($dayNumber <= 15) {
                    return [
                        'hia_percent' => 25.0,
                        'patient_percent' => 75.0,
                        'hia_share' => round($dailyFee * 0.25, 2),
                        'patient_share' => round($dailyFee * 0.75, 2),
                        'tier_label' => 'عمر 28-32 أسبوع (الأيام 11-15: 25% ضمان / 75% مريض)',
                    ];
                } elseif ($dayNumber <= 20) {
                    return [
                        'hia_percent' => 10.0,
                        'patient_percent' => 90.0,
                        'hia_share' => round($dailyFee * 0.10, 2),
                        'patient_share' => round($dailyFee * 0.90, 2),
                        'tier_label' => 'عمر 28-32 أسبوع (الأيام 16-20: 10% ضمان / 90% مريض)',
                    ];
                } else {
                    return [
                        'hia_percent' => 0.0,
                        'patient_percent' => 100.0,
                        'hia_share' => 0.0,
                        'patient_share' => $dailyFee,
                        'tier_label' => 'تجاوز الحد الأقصى 20 يوماً (100% مريض)',
                    ];
                }
            } else {
                // الفئة الرابعة: أقل من 28 أسبوع (شديدو الخداجة Extreme Preterm)
                if ($dayNumber <= 5) {
                    return [
                        'hia_percent' => 75.0,
                        'patient_percent' => 25.0,
                        'hia_share' => round($dailyFee * 0.75, 2),
                        'patient_share' => round($dailyFee * 0.25, 2),
                        'tier_label' => 'خداجة شديدة <28 أسبوع (الأيام 1-5: 75% ضمان / 25% مريض)',
                    ];
                } elseif ($dayNumber <= 10) {
                    return [
                        'hia_percent' => 50.0,
                        'patient_percent' => 50.0,
                        'hia_share' => round($dailyFee * 0.50, 2),
                        'patient_share' => round($dailyFee * 0.50, 2),
                        'tier_label' => 'خداجة شديدة <28 أسبوع (الأيام 6-10: 50% ضمان / 50% مريض)',
                    ];
                } elseif ($dayNumber <= 15) {
                    return [
                        'hia_percent' => 25.0,
                        'patient_percent' => 75.0,
                        'hia_share' => round($dailyFee * 0.25, 2),
                        'patient_share' => round($dailyFee * 0.75, 2),
                        'tier_label' => 'خداجة شديدة <28 أسبوع (الأيام 11-15: 25% ضمان / 75% مريض)',
                    ];
                } else {
                    return [
                        'hia_percent' => 10.0,
                        'patient_percent' => 90.0,
                        'hia_share' => round($dailyFee * 0.10, 2),
                        'patient_share' => round($dailyFee * 0.90, 2),
                        'tier_label' => 'خداجة شديدة <28 أسبوع (الأيام 16+: 10% ضمان / 90% مريض)',
                    ];
                }
            }
        }

        // في حال عدم تحديد العمر الحملي: تطبيق شريحة الخدج التدرجية الافتراضية (تبدأ بـ 25% مريض / 75% ضمان وتصل إلى 90% مريض / 10% ضمان)
        [$hiaPct, $dayRangeLabel] = match (true) {
            $dayNumber <= 5 => [75.0, 'الأيام 1-5'],
            $dayNumber <= 10 => [50.0, 'الأيام 6-10'],
            $dayNumber <= 15 => [25.0, 'الأيام 11-15'],
            default => [10.0, 'الأيام 16+'],
        };
        $patPct = 100.0 - $hiaPct;
        $patShare = round($dailyFee * ($patPct / 100), 2);
        $hiaShare = round($dailyFee - $patShare, 2);

        return [
            'hia_percent' => $hiaPct,
            'patient_percent' => $patPct,
            'hia_share' => $hiaShare,
            'patient_share' => $patShare,
            'tier_label' => "شريحة خدج افتراضية لحين تثبيت العمر الحملي ({$dayRangeLabel}: {$hiaPct}% ضمان / {$patPct}% مريض)",
        ];
    }

    /**
     * تبديل الخدمة السريرية للطفل مع حماية منع تكرار وازدواجية الأيام في نفس اليوم الفندقي
     */
    public function switchService(
        IncubatorReservation $reservation,
        NicuService $newService,
        ?string $reason = null,
        ?int $userId = null
    ): NicuServiceLog {
        $now = now();
        $isInsured = $reservation->is_insured;
        $effectiveFee = (float) $newService->getEffectiveFee($reservation->insurance_type ?? 'none');

        // جلب آخر سجل خدمة مفتوح
        $lastLog = $reservation->serviceLogs()->whereNull('end_time')->latest('start_time')->first();

        // 1. فحص نافذة التراجع السريع والخطأ (إذا تم التبديل خلال 15 دقيقة)
        if ($lastLog && $lastLog->start_time && $lastLog->start_time->diffInMinutes($now) <= 15) {
            $lastLog->update([
                'nicu_service_id' => $newService->id,
                'daily_fee' => $effectiveFee,
                'total_cost' => ($lastLog->days_count ?: 1) * $effectiveFee,
                'reason_for_switch' => $reason ?: $lastLog->reason_for_switch,
                'switched_by' => $userId,
                'notes' => 'تصحيح فوري للباقة خلال نافذة التراجع دون فتح يوم جديد.',
            ]);

            $reservation->update(['nicu_service_id' => $newService->id]);
            $this->calculateStayDetails($reservation);

            return $lastLog;
        }

        if ($lastLog) {
            $logStart = Carbon::parse($lastLog->start_time);
            $lastCycle = $this->getHotelCycleDate($logStart);
            $currentCycle = $this->getHotelCycleDate($now);

            if ($lastCycle === $currentCycle) {
                // التبديل حدث ضمن نفس اليوم الفندقي (12:00 ظهراً إلى 12:00 ظهراً التالية)
                // يتم تعديل السجل المفتوح مباشرة (تعديل السجل الحالي) بدلاً من إنشاء سطر مكرر
                $higherFee = max((float) $lastLog->daily_fee, $effectiveFee);

                $lastLog->update([
                    'nicu_service_id' => $newService->id,
                    'daily_fee' => $higherFee,
                    'total_cost' => ($lastLog->days_count ?: 1) * $higherFee,
                    'reason_for_switch' => $reason ?: $lastLog->reason_for_switch,
                    'switched_by' => $userId,
                    'notes' => 'تم تعديل الباقة في نفس اليوم الفندقي إلى ('.$newService->name.') واعتماد التسعيرة الأعلى ('.number_format($higherFee).' د.ع).',
                ]);

                $reservation->update(['nicu_service_id' => $newService->id]);
                $this->calculateStayDetails($reservation);

                return $lastLog;
            } else {
                // السجل السابق قضى يوماً أو أكثر في دورات فندقية سابقة
                $completedDays = max(1, Carbon::parse($lastCycle)->diffInDays(Carbon::parse($currentCycle)));

                $lastLog->update([
                    'end_time' => $now,
                    'days_count' => $completedDays,
                    'total_cost' => $completedDays * (float) $lastLog->daily_fee,
                ]);

                $reservation->update(['nicu_service_id' => $newService->id]);

                $newLog = NicuServiceLog::create([
                    'reservation_id' => $reservation->id,
                    'nicu_service_id' => $newService->id,
                    'daily_fee' => $effectiveFee,
                    'start_time' => $now,
                    'end_time' => null,
                    'days_count' => 1,
                    'total_cost' => $effectiveFee,
                    'reason_for_switch' => $reason,
                    'switched_by' => $userId,
                ]);

                $this->calculateStayDetails($reservation);

                return $newLog;
            }
        }

        // في حال لم يكن هناك سجل سابق
        $reservation->update(['nicu_service_id' => $newService->id]);
        $newLog = NicuServiceLog::create([
            'reservation_id' => $reservation->id,
            'nicu_service_id' => $newService->id,
            'daily_fee' => $effectiveFee,
            'start_time' => $now,
            'end_time' => null,
            'days_count' => 1,
            'total_cost' => $effectiveFee,
            'reason_for_switch' => $reason,
            'switched_by' => $userId,
        ]);

        $this->calculateStayDetails($reservation);

        return $newLog;
    }

    /**
     * تحويل أو تعديل نوع التأمين والضمان الصحي لحجز الخدج مع المزامنة المالية الفورية
     */
    public function convertInsurance(
        IncubatorReservation $reservation,
        string $insuranceType,
        ?string $policyCategory = null,
        ?string $insuranceCardNo = null,
        ?string $encounterNumber = null,
        string $scope = 'retroactive',
        ?string $notes = null,
        ?int $userId = null,
        ?float $moiCopayPercentage = null,
        ?float $customCopayPercentage = null
    ): array {
        $oldInsuranceType = $reservation->insurance_type ?? 'none';
        $normalizedType = in_array(strtolower($insuranceType), ['hi', 'moi', 'health_insurance'], true) ? strtolower($insuranceType) : 'none';
        $isInsured = in_array($normalizedType, ['hi', 'moi', 'health_insurance'], true);

        $isHi = in_array($normalizedType, ['hi', 'health_insurance'], true);
        $policyCategory = $isHi
            ? ($policyCategory ?: ($reservation->policy_category ?: 'E'))
            : null;

        $insuranceCardNo = $isInsured
            ? ($insuranceCardNo ?: $reservation->insurance_card_no)
            : null;

        // 1. تحديث بيانات الحجز الأساسية
        $reservation->insurance_type = $normalizedType;
        $reservation->policy_category = $policyCategory;
        $reservation->insurance_card_no = $insuranceCardNo;
        $reservation->encounter_number = $encounterNumber ?: $reservation->encounter_number;
        if ($normalizedType === 'moi') {
            $reservation->moi_copay_percentage = $moiCopayPercentage !== null ? (float) $moiCopayPercentage : ($reservation->moi_copay_percentage ?? 0);
        }
        if ($normalizedType === 'hi' || $normalizedType === 'health_insurance') {
            $reservation->custom_copay_percentage = $customCopayPercentage !== null ? (float) $customCopayPercentage : null;
        }
        $reservation->saveQuietly();

        // 2. تحديث سجل المريض إن وجد لتوثيق رقم البطاقة ونوع التأمين
        if ($reservation->patient) {
            $reservation->patient->updateQuietly([
                'insurance_type' => $normalizedType,
                'insurance_card_no' => $insuranceCardNo ?: $reservation->patient->insurance_card_no,
            ]);
        }

        // 3. معالجة سجلات الخدمات الفندقية والسريرية بناءً على نطاق التطبيق (scope)
        if ($scope === 'from_now' && $reservation->serviceLogs()->exists()) {
            $lastOpenLog = $reservation->serviceLogs()->whereNull('end_time')->latest('start_time')->first();
            if ($lastOpenLog) {
                $now = now();
                $lastOpenLog->update([
                    'end_time' => $now,
                    'notes' => trim(($lastOpenLog->notes ? $lastOpenLog->notes.' | ' : '').'تم إغلاق الباقة عند تحويل التأمين بتاريخ: '.$now->format('Y-m-d H:i')),
                ]);

                $service = $reservation->nicuService ?? $lastOpenLog->nicuService;
                if ($service) {
                    $newFee = (float) $service->getEffectiveFee($normalizedType);
                    $switchLabel = match ($normalizedType) {
                        'moi' => 'ضمان قوى الأمن الداخلي (تحمل '.((int) ($reservation->moi_copay_percentage ?? 0)).'%)',
                        'hi', 'health_insurance' => 'الضمان الصحي (فئة '.$policyCategory.')',
                        default => 'نقدي كاش',
                    };

                    NicuServiceLog::create([
                        'reservation_id' => $reservation->id,
                        'nicu_service_id' => $service->id,
                        'daily_fee' => $newFee,
                        'start_time' => $now,
                        'days_count' => 1,
                        'total_cost' => $newFee,
                        'reason_for_switch' => 'تحويل نوع التأمين إلى: '.$switchLabel,
                        'switched_by' => $userId,
                        'notes' => $notes ?: 'تحويل التأمين من تاريخ التفعيل المباشر.',
                    ]);
                }
            }
        } elseif ($scope === 'retroactive' && $reservation->serviceLogs()->exists()) {
            // بأثر رجعي كامل: تحديث تسعيرة اليوم الفندقي لجميع سجلات الخدمة إلى التسعيرة الفعالة
            foreach ($reservation->serviceLogs as $sLog) {
                if ($sLog->nicuService) {
                    $newFee = (float) $sLog->nicuService->getEffectiveFee($normalizedType);
                    $days = max(1, (int) ($sLog->days_count ?: 1));
                    $sLog->updateQuietly([
                        'daily_fee' => $newFee,
                        'total_cost' => $days * $newFee,
                    ]);
                }
            }
        }

        // 4. إعادة احتساب كشف الحساب والمدفوعات والمطالبات السريرية فورياً
        $stayDetails = $this->calculateStayDetails($reservation);

        // 5. توثيق العملية في سجل التدقيق والأنشطة
        if (class_exists(\App\Services\UserActivityLogger::class)) {
            $actingUser = $userId ? \App\Models\User::find($userId) : null;
            $logTargetDesc = $normalizedType === 'moi'
                ? 'تحمل '.((int) ($reservation->moi_copay_percentage ?? 0)).'%'
                : ($policyCategory ? "فئة [{$policyCategory}]" : 'كاش');
            \App\Services\UserActivityLogger::log(
                'nicu_insurance_converted',
                'nicu',
                "تم تحويل نوع تأمين الخدج للحجز #{$reservation->id} من [{$oldInsuranceType}] إلى [{$normalizedType}] بنطاق [{$scope}] - {$logTargetDesc}",
                $reservation,
                true,
                [
                    'old_type' => $oldInsuranceType,
                    'new_type' => $normalizedType,
                    'category' => $policyCategory,
                    'card_no' => $insuranceCardNo,
                    'scope' => $scope,
                    'notes' => $notes,
                ],
                $actingUser
            );
        }

        return $stayDetails;
    }
}
