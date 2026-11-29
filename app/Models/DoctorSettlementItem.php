<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorSettlementItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'settlement_id',
        'service_type',
        'reference_id',
        'reference_number',
        'patient_name',
        'service_date',
        'coverage_type',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'service_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DoctorSettlement::class, 'settlement_id');
    }
}
