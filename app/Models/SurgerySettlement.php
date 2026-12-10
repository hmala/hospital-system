<?php

namespace App\Models;

use App\Models\Accounting\JournalEntry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SurgerySettlement extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'settled_at' => 'datetime',
            'distribution_breakdown' => 'array',
            'total_patient_fee' => 'float',
            'total_paid_amount' => 'float',
            'surgeon_share' => 'float',
            'anesthesiologist_share' => 'float',
            'surgical_assistant_share' => 'float',
            'anesthesia_assistant_share' => 'float',
            'theater_attendant_share' => 'float',
            'or_consumables_cost' => 'float',
            'ward_consumables_cost' => 'float',
            'devices_cost' => 'float',
            'or_fee' => 'float',
            'room_fee' => 'float',
            'hospital_share' => 'float',
            'other_fees' => 'float',
        ];
    }

    public function surgery()
    {
        return $this->belongsTo(Surgery::class);
    }

    public function additionalOperation()
    {
        return $this->belongsTo(SurgeryAdditionalOperation::class, 'additional_operation_id');
    }

    public function extraService()
    {
        return $this->belongsTo(SurgeryExtraService::class, 'surgery_extra_service_id');
    }

    public function settledBy()
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function surgeon()
    {
        return $this->belongsTo(Doctor::class, 'surgeon_id');
    }

    public function anesthesiologist()
    {
        return $this->belongsTo(Doctor::class, 'anesthesiologist_id');
    }

    public function journalEntry()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * توحيد وقراءة بنود التوزيع المالي الـ 18 من مصدر واحد موثوق لشاشات التقسيم والترحيل والطباعة والقيد المحاسبي.
     *
     * @return array<string, float|bool>
     */
    public function getNormalizedDistribution(): array
    {
        $totalAmount = (float) ($this->total_paid_amount > 0 ? $this->total_paid_amount : $this->total_patient_fee);
        $breakdown = is_array($this->distribution_breakdown) ? $this->distribution_breakdown : [];

        $surgeonShare = (float) $this->surgeon_share;
        $anesthesiologistShare = (float) $this->anesthesiologist_share;
        $surgicalAssistantShare = (float) $this->surgical_assistant_share;
        $anesthesiaAssistantShare = (float) $this->anesthesia_assistant_share;
        $theaterAttendantShare = (float) ($this->theater_attendant_share ?? 0);
        $devicesCost = (float) $this->devices_cost;
        $consumablesCost = (float) $this->or_consumables_cost + (float) $this->ward_consumables_cost;
        $otherFees = (float) $this->other_fees;
        $roomFee = (float) $this->room_fee;
        $hiBankLoanInterest = (float) ($breakdown['hi_bank_loan_interest'] ?? 0);
        $hiInsuranceProfit = (float) ($breakdown['hi_insurance_profit'] ?? 0);
        $hiMiscRevenue = (float) ($breakdown['hi_misc_revenue'] ?? 0);
        $moiFeeAmount = (float) ($breakdown['moi_fee_amount'] ?? 0);
        // أي قيمة قديمة مخزنة لـ moi_hospital_net_revenue تُضم تلقائياً لإيراد الصالة (4312111) للحفاظ على توازن الشيتات السابقة
        $legacyMoiHospitalNetRevenue = (float) ($breakdown['moi_hospital_net_revenue'] ?? 0);
        $orFee = (float) $this->or_fee + $legacyMoiHospitalNetRevenue;
        $hospitalShare = (float) $this->hospital_share;

        $companyCreditors = collect(is_array($breakdown['company_creditors'] ?? null) ? $breakdown['company_creditors'] : [])
            ->map(function ($item): array {
                return [
                    'company_id' => (int) ($item['company_id'] ?? 0),
                    'company_name' => (string) ($item['company_name'] ?? ''),
                    'account_id' => isset($item['account_id']) ? (int) $item['account_id'] : null,
                    'account_code' => (string) ($item['account_code'] ?? ''),
                    'amount' => round((float) ($item['amount'] ?? 0), 2),
                    'note' => (string) ($item['note'] ?? ''),
                ];
            })
            ->filter(fn (array $item): bool => $item['amount'] > 0)
            ->values()
            ->all();
        $companyCreditorsTotal = round((float) collect($companyCreditors)->sum('amount'), 2);

        $extraStaff = collect(is_array($breakdown['extra_staff'] ?? null) ? $breakdown['extra_staff'] : [])
            ->map(function ($item): array {
                return [
                    'role' => (string) ($item['role'] ?? 'surgeon'),
                    'doctor_id' => ! empty($item['doctor_id']) ? (int) $item['doctor_id'] : null,
                    'assistant_id' => ! empty($item['assistant_id']) ? (int) $item['assistant_id'] : null,
                    'name' => trim((string) ($item['name'] ?? '')),
                    'amount' => round((float) ($item['amount'] ?? 0), 2),
                    'note' => trim((string) ($item['note'] ?? '')),
                ];
            })
            ->filter(fn (array $item): bool => $item['amount'] > 0)
            ->values()
            ->all();
        $extraStaffTotal = round((float) collect($extraStaff)->sum('amount'), 2);

        $extraLineItems = collect(is_array($breakdown['extra_line_items'] ?? null) ? $breakdown['extra_line_items'] : [])
            ->map(function ($item): array {
                return [
                    'category' => (string) ($item['category'] ?? 'other_fees'),
                    'label' => trim((string) ($item['label'] ?? '')),
                    'device_id' => ! empty($item['device_id']) ? (int) $item['device_id'] : null,
                    'amount' => round((float) ($item['amount'] ?? 0), 2),
                ];
            })
            ->filter(fn (array $item): bool => $item['amount'] > 0)
            ->values()
            ->all();
        $extraLineItemsTotal = round((float) collect($extraLineItems)->sum('amount'), 2);
        $extraHospitalLineTotal = round((float) collect($extraLineItems)
            ->whereIn('category', ['or_fee', 'hospital_share'])
            ->sum('amount'), 2);

        $includedAdditionalOpIds = array_values(array_unique(array_filter(array_map(
            'intval',
            is_array($breakdown['included_additional_op_ids'] ?? null) ? $breakdown['included_additional_op_ids'] : []
        ))));

        if (array_key_exists('lab_cost_share', $breakdown) || array_key_exists('radiology_cost_share', $breakdown)) {
            $labShare = (float) ($breakdown['lab_cost_share'] ?? 0);
            $radShare = (float) ($breakdown['radiology_cost_share'] ?? 0);
        } else {
            $knownSum = $surgeonShare
                + $anesthesiologistShare
                + $surgicalAssistantShare
                + $anesthesiaAssistantShare
                + $theaterAttendantShare
                + $devicesCost
                + $consumablesCost
                + $otherFees
                + $roomFee
                + $hiBankLoanInterest
                + $hiInsuranceProfit
                + $hiMiscRevenue
                + $moiFeeAmount
                + $companyCreditorsTotal
                + $extraStaffTotal
                + $extraLineItemsTotal
                + $orFee
                + $hospitalShare;

            $unexplainedGap = round($totalAmount - $knownSum, 2);
            $labShare = 0.0;
            $radShare = 0.0;

            if ($unexplainedGap > 0.01 && ! $this->additional_operation_id && $this->surgery) {
                $this->surgery->loadMissing(['labTests.labTest', 'radiologyTests.radiologyType']);

                $sumLab = fn ($items): float => (float) $items->sum(
                    fn ($lt) => (float) (($lt->included_deductible_price ?? 0) > 0 ? $lt->included_deductible_price : ($lt->labTest?->price ?? 0))
                );
                $sumRad = fn ($items): float => (float) $items->sum(
                    fn ($rt) => (float) (($rt->included_deductible_price ?? 0) > 0 ? $rt->included_deductible_price : ($rt->radiologyType?->base_price ?? 0))
                );

                $legacyAllLab = $sumLab($this->surgery->labTests);
                $legacyAllRad = $sumRad($this->surgery->radiologyTests);
                $legacyPkgLab = $sumLab($this->surgery->labTests->where('is_package_included', true));
                $legacyPkgRad = $sumRad($this->surgery->radiologyTests->where('is_package_included', true));

                foreach ([[$legacyAllLab, $legacyAllRad], [$legacyPkgLab, $legacyPkgRad]] as [$candLab, $candRad]) {
                    if ($candLab + $candRad <= 0) {
                        continue;
                    }
                    if (abs($unexplainedGap - ($candLab + $candRad)) < 0.01) {
                        $labShare = $candLab;
                        $radShare = $candRad;
                        break;
                    }
                    if ($candLab > 0 && abs($unexplainedGap - $candLab) < 0.01) {
                        $labShare = $candLab;
                        break;
                    }
                    if ($candRad > 0 && abs($unexplainedGap - $candRad) < 0.01) {
                        $radShare = $candRad;
                        break;
                    }
                }
            }
        }

        $totalAllocated = round(
            $surgeonShare
            + $anesthesiologistShare
            + $surgicalAssistantShare
            + $anesthesiaAssistantShare
            + $theaterAttendantShare
            + $devicesCost
            + $labShare
            + $radShare
            + $consumablesCost
            + $otherFees
            + $roomFee
            + $hiBankLoanInterest
            + $hiInsuranceProfit
            + $hiMiscRevenue
            + $moiFeeAmount
            + $companyCreditorsTotal
            + $extraStaffTotal
            + $extraLineItemsTotal
            + $orFee
            + $hospitalShare,
            2
        );

        $difference = round($totalAmount - $totalAllocated, 2);
        $isBalanced = abs($difference) < 0.01;
        $hospitalTotalShare = round($orFee + $hospitalShare + $hiMiscRevenue + $extraHospitalLineTotal, 2);

        return [
            'total_amount' => $totalAmount,
            'surgeon_share' => $surgeonShare,
            'anesthesiologist_share' => $anesthesiologistShare,
            'surgical_assistant_share' => $surgicalAssistantShare,
            'anesthesia_assistant_share' => $anesthesiaAssistantShare,
            'theater_attendant_share' => $theaterAttendantShare,
            'devices_cost' => $devicesCost,
            'lab_cost_share' => $labShare,
            'radiology_cost_share' => $radShare,
            'consumables_cost' => $consumablesCost,
            'other_fees' => $otherFees,
            'room_fee' => $roomFee,
            'hi_bank_loan_interest' => $hiBankLoanInterest,
            'hi_insurance_profit' => $hiInsuranceProfit,
            'hi_misc_revenue' => $hiMiscRevenue,
            'moi_fee_amount' => $moiFeeAmount,
            'company_creditors' => $companyCreditors,
            'company_creditors_total' => $companyCreditorsTotal,
            'extra_staff' => $extraStaff,
            'extra_staff_total' => $extraStaffTotal,
            'extra_line_items' => $extraLineItems,
            'extra_line_items_total' => $extraLineItemsTotal,
            'included_additional_op_ids' => $includedAdditionalOpIds,
            'or_fee' => $orFee,
            'hospital_share' => $hospitalShare,
            'total_allocated' => $totalAllocated,
            'difference' => $difference,
            'is_balanced' => $isBalanced,
            'hospital_total_share' => $hospitalTotalShare,
        ];
    }
}
