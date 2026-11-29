<?php

// app/Models/Doctor.php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Doctor extends Model
{
    use \App\Traits\HasInsurancePricing, HasFactory;

    protected $fillable = [
        'user_id',
        'department_id',
        'phone',
        'specialization',
        'qualification',
        'license_number',
        'type',
        'schedule',
        'consultation_fee',
        'direct_consultation_fee',
        'recheck_validity_days',
        'moi_price',
        'is_moi_active',
        'hi_price',
        'is_hi_active',
        'start_time',
        'end_time',
        'working_days',
        'is_active',
        'is_available_today',
        'available_date',
        'current_room',
        'signature',
    ];

    protected $casts = [
        'schedule' => 'array',
        'working_days' => 'array',
        'start_time' => 'datetime:H:i',
        'end_time' => 'datetime:H:i',
        'is_active' => 'boolean',
        'is_moi_active' => 'boolean',
        'is_hi_active' => 'boolean',
        'is_available_today' => 'boolean',
        'available_date' => 'date',
        'consultation_fee' => 'decimal:2',
        'direct_consultation_fee' => 'decimal:2',
        'moi_price' => 'decimal:2',
        'hi_price' => 'decimal:2',
    ];

    /**
     * الحصول على التوقيع بصيغة Data URI (Base64) لضمان العرض الفوري دون أخطاء 404 أو مسارات فرعية
     */
    public function getSignatureDataUriAttribute(): ?string
    {
        if (! $this->signature) {
            return null;
        }

        $fullPath = public_path($this->signature);
        if (file_exists($fullPath)) {
            $mime = @mime_content_type($fullPath) ?: 'image/png';
            $data = base64_encode(file_get_contents($fullPath));

            return "data:{$mime};base64,{$data}";
        }

        return null;
    }

    /**
     * رابط التوقيع (يعتمد Data URI أولاً ثم مسار الراوت الديناميكي)
     */
    public function getSignatureUrlAttribute(): ?string
    {
        return $this->signature_data_uri ?: ($this->signature ? route('doctors.signature', $this) : null);
    }

    public function getNameAttribute(): ?string
    {
        return $this->user?->name;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function emergencies()
    {
        return $this->hasMany(Emergency::class);
    }

    public function incubatorReservations()
    {
        return $this->hasMany(IncubatorReservation::class);
    }

    public function surgeries()
    {
        return $this->hasMany(Surgery::class);
    }

    public function nicuConsultations()
    {
        return $this->hasMany(NicuConsultation::class, 'doctor_id');
    }

    public function surgeryConsultations()
    {
        return $this->hasMany(SurgeryConsultation::class, 'doctor_id');
    }

    public function prescriptions()
    {
        return $this->hasMany(Prescription::class);
    }

    public function radiologyRequests()
    {
        return $this->hasMany(RadiologyRequest::class);
    }

    public function scopeWorkingOnDay($query, $day)
    {
        if (empty($day)) {
            return $query;
        }

        return $query->where(function ($q) use ($day) {
            $q->whereNull('working_days')
                ->orWhereJsonContains('working_days', $day)
                ->orWhere('working_days', 'like', '%'.$day.'%');
        });
    }

    public function isWorkingOnDay($day)
    {
        if (empty($day)) {
            return true;
        }
        if (is_null($this->working_days)) {
            return true;
        }
        $days = is_array($this->working_days) ? $this->working_days : json_decode($this->working_days, true);
        if (! is_array($days)) {
            return str_contains((string) $this->working_days, $day);
        }

        return in_array($day, $days);
    }

    public function scopeAnesthesia($query)
    {
        return $query->where('is_active', true)
            ->where(function ($query) {
                $query->where('type', 'anesthesiologist')
                    ->orWhere('type', 'anesthesia')
                    ->orWhere('specialization', 'تخدير')
                    ->orWhereHas('user.roles', function ($roleQuery) {
                        $roleQuery->whereIn('name', ['التخدير', 'Anesthesia']);
                    });
            });
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function visits()
    {
        return $this->hasMany(Visit::class);
    }

    public function patients()
    {
        return $this->belongsToMany(Patient::class, 'visits')
            ->distinct();
    }

    public function financialAccount()
    {
        return $this->hasOne(DoctorFinancialAccount::class);
    }

    public function dues()
    {
        return $this->hasMany(DoctorDue::class);
    }

    public function settlements()
    {
        return $this->hasMany(DoctorSettlement::class, 'staff_id')
            ->where('staff_type', 'doctor');
    }

    public function commissionSettings()
    {
        return $this->hasMany(DoctorCommissionSetting::class);
    }

    public function currentCommissionSetting()
    {
        return $this->hasOne(DoctorCommissionSetting::class)
            ->latest('id');
    }

    public function getTodayAppointmentsCount()
    {
        return $this->appointments()
            ->whereDate('appointment_date', today())
            ->count();
    }

    public function isAvailable($date)
    {
        // التحقق من أن الطبيب نشط
        if (! $this->is_active) {
            return false;
        }

        // التحقق من أيام العمل
        if ($this->working_days) {
            $dayOfWeek = strtolower(date('l', strtotime($date)));
            $daysMap = [
                'saturday' => 'السبت',
                'sunday' => 'الأحد',
                'monday' => 'الإثنين',
                'tuesday' => 'الثلاثاء',
                'wednesday' => 'الأربعاء',
                'thursday' => 'الخميس',
                'friday' => 'الجمعة',
            ];

            $dayInArabic = $daysMap[$dayOfWeek] ?? null;
            if (! in_array($dayInArabic, $this->working_days)) {
                return false;
            }
        }

        return true;
    }

    // دالة لحساب أجر الطبيب بناءً على التخصص
    public function getFeeBySpecializationAttribute()
    {
        // إذا كان هناك أجر محدد للطبيب، استخدمه
        if ($this->consultation_fee) {
            return $this->consultation_fee;
        }

        // خلاف ذلك، استخدم الأجر الافتراضي حسب التخصص
        $fees = [
            'استشاري' => 50000,    // 50,000 IQD
            'تخدير' => 75000,      // 75,000 IQD
            'جراح' => 100000,      // 100,000 IQD
            'طبيب عام' => 25000,   // 25,000 IQD
            'أخصائي' => 40000,     // 40,000 IQD
        ];

        return $fees[$this->specialization] ?? 30000; // أجر افتراضي 30,000 IQD
    }
}
