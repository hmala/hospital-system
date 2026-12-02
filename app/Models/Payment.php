<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'appointment_id',
        'request_id',
        'emergency_id',
        'surgery_id',
        'pharmacy_sale_id',
        'patient_id',
        'cashier_id',
        'receipt_number',
        'amount',
        'cash_amount',
        'card_amount',
        'total_amount',
        'patient_share',
        'insurance_share',
        'insurance_type',
        'copay_percentage',
        'discount_percentage',
        'discount_amount',
        'discount_reason',
        'discount_by',
        'insurance_card_no',
        'claim_status',
        'claim_number',
        'insurance_claim_batch_id',
        'payment_method',
        'payment_type',
        'description',
        'notes',
        'is_inclusive',
        'doctor_deductions_amount',
        'included_package_items',
        'paid_at',
        'voided_at',
        'voided_by',
        'void_type',
        'void_reason',
        'original_receipt_number',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'voided_at' => 'datetime',
        'amount' => 'decimal:2',
        'cash_amount' => 'decimal:2',
        'card_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'patient_share' => 'decimal:2',
        'insurance_share' => 'decimal:2',
        'copay_percentage' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'doctor_deductions_amount' => 'decimal:2',
        'included_package_items' => 'array',
        'is_inclusive' => 'boolean',
    ];

    // طرق الدفع المتاحة
    const PAYMENT_METHODS = [
        'pending' => 'معلق',
        'cash' => 'نقدي',
        'card' => 'بطاقة',
        'split' => 'دفع مركب (كاش + بطاقة)',
        'insurance' => 'تأمين',
    ];

    // أنواع الدفع
    const PAYMENT_TYPES = [
        'appointment' => 'العيادات الاستشارية (كشفية)',
        'lab' => 'المختبر والتحاليل',
        'radiology' => 'الأشعة والتصوير',
        'pharmacy' => 'الصيدلية والعلاج',
        'surgery' => 'العمليات الجراحية',
        'emergency' => 'طوارئ وإسعاف',
        'incubator' => 'الخدج والحاضنات (NICU)',
        'nursing' => 'خدمات تمريضية وسريرية',
        'other' => 'أخرى',
    ];

    /**
     * العلاقة مع المريض
     */
    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * العلاقة مع الموعد
     */
    public function appointment()
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * العلاقة مع الطلب الطبي الرئيسي
     */
    public function request()
    {
        return $this->belongsTo(Request::class, 'request_id');
    }

    /**
     * كافة الطلبات الطبية المرتبطة بهذا الإيصال (في حالة الدفع الموحد للزيارة)
     */
    public function requests()
    {
        return $this->hasMany(Request::class, 'payment_id');
    }

    /**
     * العلاقة مع حالة الطوارئ
     */
    public function emergency()
    {
        return $this->belongsTo(Emergency::class);
    }

    /**
     * العلاقة مع العملية الجراحية
     */
    public function surgery()
    {
        return $this->belongsTo(Surgery::class);
    }

    /**
     * العلاقة مع فاتورة الصيدلية
     */
    public function pharmacySale()
    {
        return $this->belongsTo(PharmacySale::class, 'pharmacy_sale_id');
    }

    /**
     * الخدمات الإضافية المسددة للزيارات والطلبات الطبية
     */
    public function visitExtraServices()
    {
        return $this->hasMany(VisitExtraService::class);
    }

    /**
     * الخدمات الإضافية المسددة للعمليات الجراحية
     */
    public function surgeryExtraServices()
    {
        return $this->hasMany(SurgeryExtraService::class);
    }

    /**
     * مستحقات الطبيب المرتبطة بسند القبض
     */
    public function doctorDue()
    {
        return $this->hasOne(DoctorDue::class);
    }

    /**
     * العلاقة مع الكاشير (المستخدم)
     */
    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /**
     * المستخدم الذي اعتمد الخصم
     */
    public function discountBy()
    {
        return $this->belongsTo(User::class, 'discount_by');
    }

    /**
     * العلاقة مع إيراد الاستشارة
     */
    public function consultationRevenue()
    {
        return $this->hasOne(ConsultationRevenue::class);
    }

    /**
     * العلاقة مع وجبة مطالبة الضمان الشهرية
     */
    public function claimBatch()
    {
        return $this->belongsTo(InsuranceClaimBatch::class, 'insurance_claim_batch_id');
    }

    /**
     * توليد رقم مطالبة أوتوماتيكي تسلسلي لوصل الضمان أو قوى الأمن
     */
    public static function generateClaimNumber(string $insuranceType, ?Carbon $date = null): string
    {
        $normType = InsuranceClaimBatch::normalizeInsuranceType($insuranceType) ?? 'hi';
        $prefix = strtoupper($normType);
        $ym = ($date ?? Carbon::now())->format('Ym');
        $pattern = "CLM-{$prefix}-{$ym}-";

        $lastClaim = self::where('claim_number', 'like', $pattern.'%')
            ->orderByDesc('claim_number')
            ->value('claim_number');

        $seq = $lastClaim ? ((int) substr($lastClaim, -4) + 1) : 1;

        do {
            $claimNo = sprintf('%s%04d', $pattern, $seq);
            $exists = self::where('claim_number', $claimNo)->exists();
            if ($exists) {
                $seq++;
            }
        } while ($exists);

        return $claimNo;
    }

    /**
     * إسناد رقم المطالبة والوجبة الشهرية تلقائياً للوصولات المؤمّنة عند الحفظ أو القيد
     */
    public function assignClaimFields(): void
    {
        if (! empty($this->claim_number)) {
            return;
        }

        if ($this->voided_at || $this->claim_status === 'cancelled' || (float) ($this->amount ?? 0) < 0) {
            return;
        }

        $insuranceShare = (float) ($this->insurance_share ?? 0);
        if ($insuranceShare <= 0) {
            return;
        }

        $normType = InsuranceClaimBatch::normalizeInsuranceType(
            $this->insurance_type ?: $this->patient?->insurance_type
        );
        if (! $normType) {
            return;
        }

        $paidAt = $this->paid_at ? Carbon::parse($this->paid_at) : Carbon::now();
        $batch = InsuranceClaimBatch::findOrCreateOpenBatch($normType, $paidAt);

        $this->claim_number = self::generateClaimNumber($normType, $paidAt);
        if ($batch) {
            $this->insurance_claim_batch_id = $batch->id;
        }
        if (in_array($this->claim_status, [null, '', 'none'], true)) {
            $this->claim_status = 'pending';
        }
    }

    public function ensureClaimAssigned(): self
    {
        if (empty($this->claim_number)) {
            $this->assignClaimFields();
            if (! empty($this->claim_number) && $this->exists) {
                $this->saveQuietly();
            }
        }

        return $this;
    }

    protected static function booted(): void
    {
        static::creating(function (Payment $payment) {
            $payment->assignClaimFields();
        });
    }

    /**
     * توليد رقم إيصال فريد
     */
    public static function generateReceiptNumber()
    {
        $date = Carbon::now()->format('Ymd');

        // البحث عن آخر رقم إيصال بنفس التاريخ
        $lastPayment = self::where('receipt_number', 'like', 'REC-'.$date.'-%')
            ->orderBy('receipt_number', 'desc')
            ->first();

        if ($lastPayment && $lastPayment->receipt_number) {
            $sequence = (int) substr($lastPayment->receipt_number, -4) + 1;
        } else {
            $sequence = 1;
        }

        // التحقق من عدم وجود الرقم مسبقاً (حماية إضافية)
        do {
            $receiptNumber = 'REC-'.$date.'-'.str_pad($sequence, 4, '0', STR_PAD_LEFT);
            $exists = self::where('receipt_number', $receiptNumber)->exists();
            if ($exists) {
                $sequence++;
            }
        } while ($exists);

        return $receiptNumber;
    }

    /**
     * الحصول على اسم طريقة الدفع بالعربية
     */
    public function getPaymentMethodNameAttribute()
    {
        return self::PAYMENT_METHODS[$this->payment_method] ?? $this->payment_method;
    }

    /**
     * الحصول على اسم نوع الدفع بالعربية
     */
    public function getPaymentTypeNameAttribute()
    {
        return self::PAYMENT_TYPES[$this->payment_type] ?? $this->payment_type;
    }

    /**
     * الحصول على اسم نوع الضمان / التأمين بالعربية
     */
    public function getInsuranceTypeLabelAttribute(): string
    {
        $type = $this->insurance_type ?: ($this->patient?->insurance_type ?? 'hi');

        return match ($type) {
            'hi' => 'الضمان الصحي الوطني',
            'moi' => 'قوى الأمن الداخلي',
            'syndicate' => 'نقابات وتعاقدات',
            'private' => 'تأمين خاص',
            'none' => 'بدون ضمان',
            default => $type ?: 'الضمان الصحي',
        };
    }

    /**
     * مسمى الضمان المتوافق مع شاشات وتقارير الكاشير
     */
    public function getInsuranceTypeNameAttribute(): string
    {
        return $this->insurance_type_label;
    }

    /**
     * الحصول على اسم المريض بأمان لكافة أنواع السندات (عيادات، طوارئ، عمليات، أقسام)
     */
    public function getPatientNameAttribute(): string
    {
        return $this->emergency?->patient?->user?->name
            ?? $this->emergency?->emergencyPatient?->name
            ?? $this->patient?->user?->name
            ?? $this->patient?->name
            ?? 'غير معروف';
    }

    /**
     * اسم الطبيب المعالج / الاستشاري المرتبط بالإيصال
     */
    public function getAttendingDoctorNameAttribute(): ?string
    {
        $name = null;

        // 1. من خلال الموعد / الكشفية الاستشارية
        if ($this->appointment && $this->appointment->doctor && $this->appointment->doctor->user) {
            $name = $this->appointment->doctor->user->name;
        }
        // 2. من خلال الطلب المباشر والزيارة
        elseif ($this->request && $this->request->visit && $this->request->visit->doctor && $this->request->visit->doctor->user) {
            $name = $this->request->visit->doctor->user->name;
        }
        // 3. من خلال الطلبات المتعددة المرتبطة بالإيصال
        elseif ($this->relationLoaded('requests') && $this->requests->isNotEmpty()) {
            foreach ($this->requests as $req) {
                if ($req->visit && $req->visit->doctor && $req->visit->doctor->user) {
                    $name = $req->visit->doctor->user->name;
                    break;
                }
            }
        }
        // 4. من خلال الطوارئ
        elseif ($this->emergency && $this->emergency->doctor && $this->emergency->doctor->user) {
            $name = $this->emergency->doctor->user->name;
        }
        // 5. من خلال العمليات الجراحية
        elseif ($this->surgery && $this->surgery->doctor && $this->surgery->doctor->user) {
            $name = $this->surgery->doctor->user->name;
        }

        if ($name) {
            $cleaned = preg_replace('/^(د\.\s*)+/u', '', trim($name));

            return 'د. '.$cleaned;
        }

        return null;
    }

    /**
     * الوصف التفصيلي للخدمات المقدمة (كشوفات، تحاليل، أشعة، طوارئ، عمليات)
     */
    public function getServiceDetailsTextAttribute(): string
    {
        $items = [];

        // 1. كشفية استشارية
        if ($this->payment_type === 'appointment') {
            $dept = $this->appointment?->department?->name ?? 'عيادة استشارية';

            return "كشفية: {$dept}";
        }

        // 2. الطلبات الطبية (مختبر، أشعة، مصرف دم)
        $requests = collect([$this->request])->filter();
        if ($this->relationLoaded('requests') && $this->requests->isNotEmpty()) {
            $requests = $requests->concat($this->requests)->unique('id');
        }

        if ($requests->isNotEmpty()) {
            foreach ($requests as $req) {
                if ($req->type === 'lab') {
                    $details = is_string($req->details) ? json_decode($req->details, true) : $req->details;
                    if (! empty($details['tests']) && is_array($details['tests'])) {
                        $count = count($details['tests']);
                        $slice = array_slice($details['tests'], 0, 4);
                        $items[] = 'تحاليل: '.implode(', ', $slice).($count > 4 ? ' (+ '.($count - 4).' أخرى)' : '');
                    } elseif (! empty($req->description) && ! str_starts_with($req->description, 'دفع رسوم')) {
                        $items[] = $req->description;
                    }
                } elseif ($req->type === 'radiology') {
                    $radNames = $req->radiology_names;
                    if (! empty($radNames)) {
                        $items[] = 'أشعة: '.implode(', ', $radNames);
                    } elseif (! empty($req->description)) {
                        $items[] = $req->description;
                    }
                }
            }
        }

        // 3. الطوارئ
        if ($this->payment_type === 'emergency' && $this->emergency) {
            $prio = $this->emergency->priority_level ? "أولوية {$this->emergency->priority_level}" : '';
            $comp = $this->emergency->chief_complaint ?: 'خدمات طوارئ';
            $items[] = trim("طوارئ: {$comp} ".($prio ? "({$prio})" : ''));
        }

        // 4. العمليات الجراحية
        if ($this->payment_type === 'surgery' && $this->surgery) {
            $proc = $this->surgery->procedure_name ?: 'عملية جراحية';
            $items[] = "عملية: {$proc}";
        }

        if (empty($items)) {
            return $this->description ?: ($this->payment_type_name ?? 'خدمة طبية');
        }

        return implode(' | ', $items);
    }

    public function voidedBy()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function voidLogs()
    {
        return $this->hasMany(PaymentVoidLog::class, 'payment_id');
    }

    public function isVoided(): bool
    {
        return ! is_null($this->voided_at);
    }

    /**
     * استخراج التقسيم المالي المهيكل لبنود وصل العمليات (بدلاً من الاعتماد الهش على نصوص الوصف فقط)
     */
    public function getStructuredFinancialBreakdown(): array
    {
        $pkg = is_array($this->included_package_items)
            ? $this->included_package_items
            : (is_string($this->included_package_items) ? json_decode($this->included_package_items, true) : []);

        if (is_array($pkg)) {
            foreach ($pkg as $item) {
                if (is_array($item) && ($item['type'] ?? '') === 'financial_breakdown') {
                    return [
                        'surgery_patient_share' => (float) ($item['surgery_patient_share'] ?? 0),
                        'room_patient_share' => (float) ($item['room_patient_share'] ?? 0),
                        'lab_patient_share' => (float) ($item['lab_patient_share'] ?? 0),
                        'radiology_patient_share' => (float) ($item['radiology_patient_share'] ?? 0),
                        'extra_patient_share' => (float) ($item['extra_patient_share'] ?? 0),
                        'consultation_patient_share' => (float) ($item['consultation_patient_share'] ?? 0),
                    ];
                }
            }
        }

        // Fallback للوصولات التاريخية القديمة فقط
        $surgeryPaid = 0.0;
        $roomPaid = 0.0;
        $desc = (string) ($this->description ?? '');

        if (preg_match('/رسوم العملية الجراحية.+?- مدفوع:\s*([\d,]+)\s*د\.ع/', $desc, $spm)) {
            $surgeryPaid = (float) str_replace(',', '', $spm[1]);
        }
        if (preg_match('/أجور (?:الإقامة و)?الغرفة.+?- مدفوع:\s*([\d,]+)\s*د\.ع/', $desc, $rpm)) {
            $roomPaid = (float) str_replace(',', '', $rpm[1]);
        }

        return [
            'surgery_patient_share' => $surgeryPaid,
            'room_patient_share' => $roomPaid,
            'lab_patient_share' => 0.0,
            'radiology_patient_share' => 0.0,
            'extra_patient_share' => 0.0,
            'consultation_patient_share' => 0.0,
        ];
    }

    /**
     * استخراج وتفكيك بنود الوصل المالي للتدقيق والاسترجاع الجزئي والتسوية.
     */
    public function getItemizedBreakdown(): array
    {
        $items = [];
        $desc = $this->description ?? '';

        // 1. إذا كان الوصل يحتوي على تفصيل "العناصر المدفوعة"
        if (preg_match('/العناصر المدفوعة:\n(.+)/s', $desc, $descMatches)) {
            $lines = explode("\n", trim($descMatches[1]));
            $index = 0;
            foreach ($lines as $line) {
                $line = trim(preg_replace('/^\s*-\s*/', '', $line));
                if (empty($line) || str_starts_with($line, 'تغطية الضمان:') || str_starts_with($line, 'حصة المريض:') || str_starts_with($line, 'نوع التسديد:') || str_starts_with($line, 'طريقة السداد:')) {
                    continue;
                }

                $price = 0;
                if (preg_match('/مدفوع:\s*([\d,]+)\s*د\.ع/', $line, $pm)) {
                    $price = (float) str_replace(',', '', $pm[1]);
                } elseif (preg_match('/([\d,]+)\s*د\.ع/', $line, $lm)) {
                    $price = (float) str_replace(',', '', $lm[1]);
                }

                $category = 'other';
                $categoryName = 'خدمة طبية';
                $defaultRefund = false;

                if (str_contains($line, 'رسوم العملية')) {
                    $category = 'surgery_fee';
                    $categoryName = 'أجور العملية الجراحية';
                    $defaultRefund = true; // بالافتراض تسترجع إذا ألغيت العملية
                } elseif (str_contains($line, 'أجور الغرفة') || str_contains($line, 'أجور الإقامة')) {
                    $category = 'room_fee';
                    $categoryName = 'أجور الإقامة والغرفة';
                    $defaultRefund = true;
                } elseif (str_contains($line, 'تحليل:')) {
                    $category = 'lab_test';
                    $categoryName = 'فحص مخبري';
                    $defaultRefund = false; // الفحوصات المنفذة لا تسترجع بالافتراض
                } elseif (str_contains($line, 'أشعة:')) {
                    $category = 'radiology';
                    $categoryName = 'فحص إشعاعي';
                    $defaultRefund = false;
                } elseif (str_contains($line, 'خدمة إضافية:')) {
                    $category = 'extra_service';
                    $categoryName = 'خدمة إضافية / إدارية';
                    $defaultRefund = false;
                } elseif (str_contains($line, 'استشارة:')) {
                    $category = 'consultation';
                    $categoryName = 'استشارة سريرية';
                    $defaultRefund = false;
                }

                $items[] = [
                    'id' => 'item_'.$index++,
                    'name' => $line,
                    'price' => $price,
                    'category' => $category,
                    'category_name' => $categoryName,
                    'default_refund' => $defaultRefund,
                ];
            }
        }

        // 2. إذا لم يكن هناك أسطر في الوصف ولكن مرتبط بطلبات طبية متعددة (MedicalRequest)
        if (empty($items)) {
            $associatedRequestIds = [];
            if ($this->request_id) {
                $associatedRequestIds[] = (int) $this->request_id;
            }
            if (! empty($this->lab_request_ids)) {
                $labIds = is_array($this->lab_request_ids) ? $this->lab_request_ids : json_decode($this->lab_request_ids, true);
                if (is_array($labIds)) {
                    $associatedRequestIds = array_merge($associatedRequestIds, array_map('intval', $labIds));
                }
            }
            if (! empty($this->radiology_request_ids)) {
                $radIds = is_array($this->radiology_request_ids) ? $this->radiology_request_ids : json_decode($this->radiology_request_ids, true);
                if (is_array($radIds)) {
                    $associatedRequestIds = array_merge($associatedRequestIds, array_map('intval', $radIds));
                }
            }
            $directReqs = Request::where('payment_id', $this->id)->pluck('id')->toArray();
            $allReqIds = array_values(array_unique(array_filter(array_merge($associatedRequestIds, $directReqs))));

            if (! empty($allReqIds)) {
                $reqs = Request::whereIn('id', $allReqIds)->get();
                $idx = 0;
                foreach ($reqs as $req) {
                    $reqPrice = (float) ($req->cost ?? ($req->price ?? 0));
                    $isLab = $req->type === 'lab';
                    $items[] = [
                        'id' => 'item_'.$idx++,
                        'name' => ($isLab ? 'تحليل: ' : 'أشعة: ').($req->description ?: ($isLab ? 'فحص مخبري' : 'فحص إشعاعي')),
                        'price' => $reqPrice,
                        'category' => $isLab ? 'lab_test' : 'radiology',
                        'category_name' => $isLab ? 'فحص مخبري' : 'فحص إشعاعي',
                        'default_refund' => $req->status === 'cancelled',
                    ];
                }
            }
        }

        // 3. خيار افتراضي: إدراج القيمة الإجمالية للوصل كبند واحد
        if (empty($items)) {
            $items[] = [
                'id' => 'item_0',
                'name' => $this->description ?: ($this->payment_type_name ?? 'قيمة الوصل المسددة'),
                'price' => (float) $this->amount,
                'category' => $this->payment_type ?: 'general',
                'category_name' => 'المبلغ الإجمالي',
                'default_refund' => true,
            ];
        }

        return $items;
    }
}
