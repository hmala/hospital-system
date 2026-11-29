<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BedReservation extends Model
{
    protected $fillable = [
        'visit_id',
        'surgery_id',
        'patient_id',
        'doctor_id',
        'referring_doctor_name',
        'scheduled_date',
        'scheduled_time',
        'expected_stay_days',
        'department_id',
        'room_id',
        'daily_fee',
        'total_fee',
        'insurance_type',
        'copay_percentage',
        'patient_share',
        'insurance_share',
        'deposit_amount',
        'room_waiting_mode',
        'notes',
        'admission_reason',
        'status',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'scheduled_time' => 'datetime:H:i',
        'expected_stay_days' => 'integer',
        'daily_fee' => 'decimal:2',
        'total_fee' => 'decimal:2',
        'copay_percentage' => 'decimal:2',
        'patient_share' => 'decimal:2',
        'insurance_share' => 'decimal:2',
        'deposit_amount' => 'decimal:2',
        'room_waiting_mode' => 'boolean',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function surgery(): BelongsTo
    {
        return $this->belongsTo(Surgery::class);
    }
}
