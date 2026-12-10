<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatisticsBirthFollowup extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONTACTED = 'contacted';

    public const STATUS_NO_ANSWER = 'no_answer';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'بانتظار التواصل',
        self::STATUS_CONTACTED => 'تم التواصل مع الأهل',
        self::STATUS_NO_ANSWER => 'لا يوجد رد',
    ];

    protected $fillable = [
        'source_type',
        'source_id',
        'patient_id',
        'contact_status',
        'contact_phone_used',
        'contacted_at',
        'contacted_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'source_id' => 'integer',
            'contacted_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function contactedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contacted_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->contact_status] ?? (string) $this->contact_status;
    }
}
