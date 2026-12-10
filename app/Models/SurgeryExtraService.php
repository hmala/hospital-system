<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SurgeryExtraService extends Model
{
    use HasFactory;

    protected $fillable = [
        'surgery_id',
        'service_id',
        'name',
        'price',
        'quantity',
        'total_amount',
        'notes',
        'payment_status',
        'added_from',
        'payment_id',
        'is_package_included',
        'included_deductible_price',
        'deduction_bearer',
        'created_by',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'quantity' => 'integer',
        'total_amount' => 'decimal:2',
        'is_package_included' => 'boolean',
        'included_deductible_price' => 'decimal:2',
    ];

    public function surgery()
    {
        return $this->belongsTo(Surgery::class);
    }

    public function service()
    {
        return $this->belongsTo(HospitalExtraService::class, 'service_id');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function settlement()
    {
        return $this->hasOne(SurgerySettlement::class, 'surgery_extra_service_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * السعر الأصلي للخدمة من الكتالوج × الكمية (للعرض والتدقيق حتى عند تضمينها بالباكج بسعر صفر).
     */
    public function getOriginalCatalogPriceAttribute(): float
    {
        $qty = max(1, (int) ($this->quantity ?? 1));
        $catalogUnit = (float) ($this->service?->default_price ?? 0);

        if ($catalogUnit > 0) {
            return round($catalogUnit * $qty, 2);
        }

        $unit = (float) ($this->price ?? 0);
        if ($unit > 0) {
            return round($unit * $qty, 2);
        }

        return round((float) ($this->total_amount ?? 0), 2);
    }

    /**
     * المبلغ الفعلي المقتطع ضمن باقة العملية (عند شمولها بسعر العملية).
     */
    public function getEffectiveDeductibleAmountAttribute(): float
    {
        if (! $this->is_package_included) {
            return 0.0;
        }

        $deductible = (float) ($this->included_deductible_price ?? 0);
        if ($deductible > 0) {
            return round($deductible, 2);
        }

        $total = (float) ($this->total_amount ?? 0);
        if ($total > 0) {
            return round($total, 2);
        }

        $unit = (float) ($this->price ?? 0);
        if ($unit > 0) {
            return round($unit * max(1, (int) ($this->quantity ?? 1)), 2);
        }

        return $this->original_catalog_price;
    }

    /**
     * المبلغ المدفوع فعلياً بشكل منفصل للخدمة.
     */
    public function getActualPaidAmountAttribute(): float
    {
        if ($this->is_package_included) {
            return 0.0;
        }

        $total = (float) ($this->total_amount ?? 0);
        if ($total > 0) {
            return round($total, 2);
        }

        $unit = (float) ($this->price ?? 0);
        if ($unit > 0) {
            return round($unit * max(1, (int) ($this->quantity ?? 1)), 2);
        }

        return 0.0;
    }

    public function getIsSettledAttribute(): bool
    {
        $settlement = $this->settlement;

        return $settlement !== null && in_array($settlement->status, ['settled', 'posted'], true);
    }
}
