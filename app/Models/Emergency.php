<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Emergency extends Model
{
    protected $fillable = [
        'patient_id',
        'is_insured',
        'insurance_type',
        'doctor_id',
        'nurse_id',
        'priority',
        'status',
        'emergency_type',
        'symptoms',
        'initial_assessment',
        'treatment_given',
        'notes',
        'consultant_notes',
        'consultant_recommendation',
        'consultation_responded_at',
        'consultant_doctor_id',
        'vital_signs',
        'admission_time',
        'discharge_time',
        'discharge_type',
        'discharge_notes',
        'room_assigned',
        'requires_surgery',
        'requires_admission',
        'is_active',
        'diagnosis',
        'icd10_code',
        'service_provided',
        'payment_status',
        'payment_id',
        'emergency_patient_id',
        'patient_migrated',
        'doctor_follow_up_fee',
        'follow_up_payment_id',
        'arrival_mode',
        'referred_from',
        'hpi',
        'medico_legal_notes',
        'gcs',
        'discharge_destination',
        'discharge_recommendations',
    ];

    protected $casts = [
        'vital_signs' => 'array',
        'admission_time' => 'datetime',
        'discharge_time' => 'datetime',
        'consultation_responded_at' => 'datetime',
        'requires_surgery' => 'boolean',
        'requires_admission' => 'boolean',
        'is_insured' => 'boolean',
        'doctor_follow_up_fee' => 'integer',
        'is_active' => 'boolean',
        'patient_migrated' => 'boolean',
        'emergency_patient_id' => 'integer',
    ];

    public function consultantDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'consultant_doctor_id');
    }

    public function icd10(): BelongsTo
    {
        return $this->belongsTo(ICD10Code::class, 'icd10_code', 'code');
    }

    // العلاقات
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function emergencyPatient(): BelongsTo
    {
        return $this->belongsTo(EmergencyPatient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function nurse(): BelongsTo
    {
        return $this->belongsTo(User::class, 'nurse_id');
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(EmergencyService::class, 'emergency_emergency_service')
            ->withPivot(['id', 'quantity', 'payment_id']);
    }

    public function treatments(): HasMany
    {
        return $this->hasMany(EmergencyTreatment::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'emergency_id');
    }

    public function followUpPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'follow_up_payment_id');
    }

    public function labRequests()
    {
        return $this->hasMany(EmergencyLabRequest::class);
    }

    public function radiologyRequests(): HasMany
    {
        return $this->hasMany(EmergencyRadiologyRequest::class);
    }

    /**
     * العلاقة مع قراءات العلامات الحيوية
     */
    public function vitalSignReadings(): HasMany
    {
        return $this->hasMany(EmergencyVitalSign::class)->latest();
    }

    /**
     * آخر قراءة للعلامات الحيوية
     */
    public function latestVitalSign(): HasOne
    {
        return $this->hasOne(EmergencyVitalSign::class)->latestOfMany();
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(\App\Models\Appointment::class);
    }

    // مساعدات
    public function getPriorityColorAttribute()
    {
        return match ($this->priority) {
            'critical' => 'danger',
            'urgent' => 'warning',
            'semi_urgent' => 'info',
            'non_urgent' => 'secondary',
            default => 'secondary'
        };
    }

    public function getPriorityTextAttribute()
    {
        return match ($this->priority) {
            'critical' => 'حرجة',
            'urgent' => 'عاجلة',
            'semi_urgent' => 'شبه عاجلة',
            'non_urgent' => 'غير عاجلة',
            default => 'غير محدد'
        };
    }

    public function getStatusColorAttribute()
    {
        return match ($this->status) {
            'waiting' => 'warning',
            'in_progress' => 'info',
            'completed' => 'success',
            'transferred' => 'primary',
            'discharged' => 'secondary',
            'cancelled' => 'danger',
            default => 'secondary'
        };
    }

    public function getStatusTextAttribute()
    {
        return match ($this->status) {
            'waiting' => 'في الانتظار',
            'in_progress' => 'قيد المعالجة',
            'completed' => 'مكتملة',
            'transferred' => 'محولة',
            'discharged' => 'مغادرة',
            'cancelled' => 'ملغاة',
            default => 'غير محدد'
        };
    }

    public function getPriorityBadgeClassAttribute()
    {
        return 'bg-'.$this->priority_color;
    }

    public function getStatusBadgeClassAttribute()
    {
        return 'bg-'.$this->status_color;
    }

    /**
     * حساب إجمالي مستحقات الطوارئ غير المدفوعة
     */
    public function getUnpaidAmount(): float
    {
        if ($this->payment_status === 'paid' || $this->payment_status === 'waived' || $this->payment_status === 'cancelled') {
            return 0.0;
        }

        $isInsurance = false;
        if (isset($this->is_insured)) {
            $isInsurance = (bool) $this->is_insured;
        } elseif (isset($this->insurance_type) && $this->insurance_type !== 'none') {
            $isInsurance = true;
        }

        $insuranceType = $isInsurance ? ($this->insurance_type ?: 'hi') : 'none';
        if ($insuranceType === 'none') {
            $isInsurance = false;
        }

        $emergencyCopay = $isInsurance && $this->patient ? ($this->patient->getCopayPercentageFor('emergency') ?? 0.0) : 100.0;
        $labCopay = $isInsurance && $this->patient ? ($this->patient->getCopayPercentageFor('lab') ?? 0.0) : 100.0;
        $radCopay = $isInsurance && $this->patient ? ($this->patient->getCopayPercentageFor('radiology') ?? 0.0) : 100.0;

        $unpaidServiceIds = \DB::table('emergency_emergency_service')
            ->where('emergency_id', $this->id)
            ->whereNull('payment_id')
            ->pluck('emergency_service_id');

        $unpaidServices = $this->services()->whereIn('emergency_services.id', $unpaidServiceIds)->get();
        $servicesPatientAmount = 0.0;
        foreach ($unpaidServices as $service) {
            $qty = max(1, (int) ($service->pivot->quantity ?? 1));
            $pricing = $service->calculateInsurancePricing($insuranceType, $emergencyCopay);
            $servicesPatientAmount += ((float) $pricing['patient_share']) * $qty;
        }

        $labPatientAmount = 0.0;
        $unpaidLabRequests = $this->labRequests()->whereNull('payment_id')->with('labTests')->get();
        foreach ($unpaidLabRequests as $req) {
            foreach ($req->labTests as $test) {
                $pricing = $test->calculateInsurancePricing($insuranceType, $labCopay);
                $labPatientAmount += (float) $pricing['patient_share'];
            }
        }

        $radiologyPatientAmount = 0.0;
        $unpaidRadRequests = $this->radiologyRequests()->whereNull('payment_id')->with('radiologyTypes')->get();
        foreach ($unpaidRadRequests as $req) {
            foreach ($req->radiologyTypes as $rad) {
                $pricing = $rad->calculateInsurancePricing($insuranceType, $radCopay);
                $radiologyPatientAmount += (float) $pricing['patient_share'];
            }
        }

        $consultationAmount = $this->appointments()
            ->where('payment_status', 'pending')
            ->where('status', '<>', 'cancelled')
            ->sum('consultation_fee');

        $followUpFee = ($this->doctor_follow_up_fee > 0 && ! $this->follow_up_payment_id)
            ? $this->doctor_follow_up_fee
            : 0;
        $followUpPatientFee = $isInsurance ? (float) round($followUpFee * ($emergencyCopay / 100.0), 2) : (float) $followUpFee;

        return (float) ($servicesPatientAmount + $labPatientAmount + $radiologyPatientAmount + $consultationAmount + $followUpPatientFee);
    }

    /**
     * هل توجد خدمات مستحقة غير مدفوعة فعلياً؟
     */
    public function hasUnpaidDues(): bool
    {
        return $this->getUnpaidAmount() > 0;
    }

    public function getBloodPressureAttribute()
    {
        // Try to get from latest vital sign reading first, fallback to JSON column
        $latest = $this->latestVitalSign;

        return $latest ? $latest->blood_pressure : ($this->vital_signs['blood_pressure'] ?? null);
    }

    public function getHeartRateAttribute()
    {
        $latest = $this->latestVitalSign;

        return $latest ? $latest->heart_rate : ($this->vital_signs['heart_rate'] ?? null);
    }

    public function getTemperatureAttribute()
    {
        $latest = $this->latestVitalSign;

        return $latest ? $latest->temperature : ($this->vital_signs['temperature'] ?? null);
    }

    public function getOxygenSaturationAttribute()
    {
        $latest = $this->latestVitalSign;

        return $latest ? $latest->oxygen_saturation : ($this->vital_signs['oxygen_saturation'] ?? null);
    }

    public function getRespiratoryRateAttribute()
    {
        $latest = $this->latestVitalSign;

        return $latest ? $latest->respiratory_rate : ($this->vital_signs['respiratory_rate'] ?? null);
    }

    public function getBloodGlucoseAttribute()
    {
        $latest = $this->latestVitalSign;

        return $latest ? $latest->blood_glucose : ($this->vital_signs['blood_glucose'] ?? null);
    }

    public function getVitalsLastUpdatedAttribute()
    {
        $latest = $this->latestVitalSign;

        return $latest ? $latest->created_at : (isset($this->vital_signs['updated_at']) ? \Carbon\Carbon::parse($this->vital_signs['updated_at']) : null);
    }

    public function getEmergencyTypeTextAttribute()
    {
        return self::getEmergencyTypeText($this->emergency_type);
    }

    /**
     * Get emergency type text statically
     */
    public static function getEmergencyTypeText($type)
    {
        return match ($type) {
            'trauma' => 'إصابات وكسور',
            'cardiac' => 'مشاكل قلبية',
            'respiratory' => 'مشاكل تنفسية',
            'neurological' => 'مشاكل عصبية',
            'poisoning' => 'تسمم',
            'burns' => 'حروق',
            'allergic' => 'الحساسية الشديدة',
            'pediatric' => 'طوارئ أطفال',
            'obstetric' => 'طوارئ نساء وولادة',
            'general' => 'طوارئ عامة',
            default => 'غير محدد'
        };
    }

    public function latestSurgery(): HasOne
    {
        return $this->hasOne(Surgery::class, 'patient_id', 'patient_id')->latestOfMany();
    }

    public function latestBedReservation(): HasOne
    {
        return $this->hasOne(BedReservation::class, 'patient_id', 'patient_id')->latestOfMany();
    }

    /**
     * اسم المريض سواء كان مريضاً دائماً أو مسجلاً كطوارئ سريع
     */
    public function getPatientNameAttribute(): string
    {
        return $this->patient?->user?->name
            ?? $this->emergencyPatient?->name
            ?? 'غير معروف';
    }
}
