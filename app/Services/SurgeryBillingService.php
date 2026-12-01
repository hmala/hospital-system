<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Surgery;
use App\Models\SurgeryAdditionalOperation;
use App\Models\SurgeryConsultation;
use App\Models\SurgeryExtraService;
use App\Models\SurgeryLabTest;
use App\Models\SurgeryRadiologyTest;
use Illuminate\Support\Facades\Log;

class SurgeryBillingService
{
    /**
     * المعالجة الاستباقية الذاتية (Self-Healing) للعمليات الجراحية ذات الوصولات الملغاة
     * لضمان عودتها الفورية لقائمة كاشير العمليات.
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
                        SurgeryExtraService::where('surgery_id', $surgery->id)
                            ->where('payment_status', 'paid')
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        SurgeryLabTest::where('surgery_id', $surgery->id)
                            ->where('payment_status', 'paid')
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        SurgeryRadiologyTest::where('surgery_id', $surgery->id)
                            ->where('payment_status', 'paid')
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        SurgeryConsultation::where('surgery_id', $surgery->id)
                            ->where('payment_status', 'paid')
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        SurgeryAdditionalOperation::where('surgery_id', $surgery->id)
                            ->where('payment_status', 'paid')
                            ->update(['payment_status' => 'pending', 'paid_amount' => 0, 'payment_id' => null]);
                    } else {
                        SurgeryExtraService::where('surgery_id', $surgery->id)
                            ->whereIn('payment_id', $voidedPaymentIds)
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        SurgeryLabTest::where('surgery_id', $surgery->id)
                            ->whereIn('payment_id', $voidedPaymentIds)
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        SurgeryRadiologyTest::where('surgery_id', $surgery->id)
                            ->whereIn('payment_id', $voidedPaymentIds)
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        SurgeryConsultation::where('surgery_id', $surgery->id)
                            ->whereIn('payment_id', $voidedPaymentIds)
                            ->update(['payment_status' => 'pending', 'payment_id' => null]);

                        SurgeryAdditionalOperation::where('surgery_id', $surgery->id)
                            ->whereIn('payment_id', $voidedPaymentIds)
                            ->update(['payment_status' => 'pending', 'paid_amount' => 0, 'payment_id' => null]);
                    }
                }

                $recalcSurgeryPaid = 0.0;
                $recalcRoomPaid = 0.0;

                foreach ($validPayments as $vp) {
                    $fb = $vp->getStructuredFinancialBreakdown();
                    $recalcSurgeryPaid += $fb['surgery_patient_share'];
                    $recalcRoomPaid += $fb['room_patient_share'];
                }

                $targetSurgFee = $surgery->getTargetPatientSurgeryFee();

                $surgery->update([
                    'surgery_fee_paid_amount' => $recalcSurgeryPaid,
                    'surgery_fee_paid' => $recalcSurgeryPaid >= $targetSurgFee && $targetSurgFee > 0 ? 'paid' : ($recalcSurgeryPaid > 0 ? 'partial' : 'pending'),
                    'room_fee_paid_amount' => $recalcRoomPaid,
                ]);

                $surgery->refresh()->syncPaymentStatus();
            }
        } catch (\Throwable $e) {
            Log::warning('reconcileVoidedSurgeryPayments error: '.$e->getMessage());
        }
    }

    /**
     * بناء شجرة التواريخ (سنة > شهر > يوم) لشاشات الكاشير.
     */
    public function buildCashierDateTree($dateCounts): array
    {
        $arabicMonths = [
            '01' => 'كانون الثاني (1)',
            '02' => 'شباط (2)',
            '03' => 'آذار (3)',
            '04' => 'نيسان (4)',
            '05' => 'أيار (5)',
            '06' => 'حزيران (6)',
            '07' => 'تموز (7)',
            '08' => 'آب (8)',
            '09' => 'أيلول (9)',
            '10' => 'تشرين الأول (10)',
            '11' => 'تشرين الثاني (11)',
            '12' => 'كانون الأول (12)',
        ];

        $dateTree = [];
        foreach ($dateCounts as $row) {
            $dayStr = (string) $row->day_date;
            if (strlen($dayStr) < 10) {
                continue;
            }
            $year = substr($dayStr, 0, 4);
            $monthNum = substr($dayStr, 5, 2);
            $monthKey = $year.'-'.$monthNum;
            $dayNum = substr($dayStr, 8, 2);
            $count = (int) $row->total;

            if (! isset($dateTree[$year])) {
                $dateTree[$year] = [
                    'year' => $year,
                    'count' => 0,
                    'months' => [],
                ];
            }
            if (! isset($dateTree[$year]['months'][$monthKey])) {
                $dateTree[$year]['months'][$monthKey] = [
                    'key' => $monthKey,
                    'month_num' => $monthNum,
                    'name' => $arabicMonths[$monthNum] ?? $monthNum,
                    'count' => 0,
                    'days' => [],
                ];
            }

            $dateTree[$year]['count'] += $count;
            $dateTree[$year]['months'][$monthKey]['count'] += $count;
            $dateTree[$year]['months'][$monthKey]['days'][] = [
                'date' => $dayStr,
                'day_num' => $dayNum,
                'count' => $count,
            ];
        }

        return $dateTree;
    }
}
