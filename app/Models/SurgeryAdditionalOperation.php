<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SurgeryAdditionalOperation extends Model
{
    protected $fillable = [
        'surgery_id',
        'surgical_operation_id',
        'notes',
        'fee',
        'coverage_type',
        'copay_percentage',
        'payment_status',
        'paid_amount',
        'payment_id',
        'added_by',
    ];

    protected function casts(): array
    {
        return [
            'fee' => 'decimal:2',
            'copay_percentage' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    public function surgery(): BelongsTo
    {
        return $this->belongsTo(Surgery::class);
    }

    public function surgicalOperation(): BelongsTo
    {
        return $this->belongsTo(SurgicalOperation::class)->withTrashed();
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(SurgerySettlement::class, 'additional_operation_id');
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /**
     * حساب تفصيل التسعيرة وحصة المريض ومطالبة الضمان/الداخلية لهذه العملية الإضافية بشكل مستقل
     */
    public function calculatePricingBreakdown(Surgery $surgery, ?string $overrideInsType = null, ?float $overridePrimaryCopay = null): array
    {
        $fee = (float) ($this->fee ?? 0);
        $paidAmount = (float) ($this->paid_amount ?? 0);
        $insuranceType = $overrideInsType ?: ($surgery->insurance_type ?: ($surgery->patient?->insurance_type ?: 'none'));
        $isHospitalInsured = in_array($insuranceType, ['hi', 'moi'], true);

        $primaryCopay = $overridePrimaryCopay;
        if ($primaryCopay === null) {
            if ($surgery->copay_percentage !== null && is_numeric($surgery->copay_percentage)) {
                $primaryCopay = (float) $surgery->copay_percentage;
            } elseif ($insuranceType === 'hi' && $surgery->patient?->healthInsuranceCategory) {
                $primaryCopay = (float) $surgery->patient->getCopayPercentageFor('surgery');
            } elseif ($surgery->patient?->copay_percentage !== null && is_numeric($surgery->patient->copay_percentage)) {
                $primaryCopay = (float) $surgery->patient->copay_percentage;
            } else {
                $primaryCopay = 15.0;
            }
        }

        $isCash = ! $isHospitalInsured || ($this->coverage_type === 'cash');
        $effectivePct = $isCash
            ? 100.0
            : (($this->copay_percentage !== null && is_numeric($this->copay_percentage)) ? (float) $this->copay_percentage : $primaryCopay);

        $patientShare = $isCash ? $fee : round($fee * ($effectivePct / 100.0), 2);
        $insuranceShare = $isCash ? 0.0 : max(0.0, round($fee - $patientShare, 2));
        $remainingPatientShare = max(0.0, round($patientShare - $paidAmount, 2));
        $isPaid = ($this->payment_status === 'paid') || ($remainingPatientShare <= 0 && $patientShare > 0);

        return [
            'gross_fee' => $fee,
            'is_cash' => $isCash,
            'effective_copay_pct' => $effectivePct,
            'patient_share' => $patientShare,
            'insurance_share' => $insuranceShare,
            'paid_amount' => $paidAmount,
            'remaining_patient_share' => $remainingPatientShare,
            'is_paid' => $isPaid,
        ];
    }
}
