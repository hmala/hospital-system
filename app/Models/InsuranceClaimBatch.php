<?php

namespace App\Models;

use App\Models\Accounting\Account;
use App\Models\Accounting\JournalEntry;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InsuranceClaimBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'batch_number',
        'insurance_type',
        'period_month',
        'title',
        'status',
        'submitted_at',
        'submitted_by',
        'collected_at',
        'collected_by',
        'collected_amount',
        'collection_account_id',
        'collection_journal_entry_id',
        'notes',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'collected_at' => 'datetime',
        'collected_amount' => 'decimal:2',
    ];

    public const STATUSES = [
        'open' => 'مفتوحة (قيد التجميع)',
        'submitted' => 'مرسلة للجهة الضامنة',
        'collected' => 'محصّلة ومغلقة مالياً',
    ];

    public function payments()
    {
        return $this->hasMany(Payment::class, 'insurance_claim_batch_id');
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function collectedBy()
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function collectionAccount()
    {
        return $this->belongsTo(Account::class, 'collection_account_id');
    }

    public function collectionJournalEntry()
    {
        return $this->belongsTo(JournalEntry::class, 'collection_journal_entry_id');
    }

    public static function normalizeInsuranceType(?string $type): ?string
    {
        $val = strtolower(trim((string) $type));
        if (in_array($val, ['hi', 'health_insurance'], true)) {
            return 'hi';
        }
        if (in_array($val, ['moi', 'police'], true)) {
            return 'moi';
        }

        return null;
    }

    public function getInsuranceLabelAttribute(): string
    {
        return $this->insurance_type === 'moi'
            ? 'وزارة الداخلية (قوى الأمن الداخلي)'
            : 'هيأة الضمان الصحي الوطنية';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public static function findOrCreateOpenBatch(string $insuranceType, ?Carbon $date = null): ?self
    {
        $normType = self::normalizeInsuranceType($insuranceType);
        if (! $normType) {
            return null;
        }

        $date = $date ?? Carbon::now();
        $periodMonth = $date->format('Y-m');

        $existingOpen = self::where('insurance_type', $normType)
            ->where('period_month', $periodMonth)
            ->where('status', 'open')
            ->orderByDesc('id')
            ->first();

        if ($existingOpen) {
            return $existingOpen;
        }

        $prefix = strtoupper($normType);
        $baseCode = "BATCH-{$prefix}-{$periodMonth}";
        $batchNumber = $baseCode;
        $seq = 2;
        while (self::where('batch_number', $batchNumber)->exists()) {
            $batchNumber = "{$baseCode}-{$seq}";
            $seq++;
        }

        $typeLabel = $normType === 'moi'
            ? 'مطالبات قوى الأمن الداخلي'
            : 'مطالبات الضمان الصحي الوطني';

        return self::create([
            'batch_number' => $batchNumber,
            'insurance_type' => $normType,
            'period_month' => $periodMonth,
            'title' => "{$typeLabel} - {$periodMonth}".($seq > 2 ? ' (دفعة '.($seq - 1).')' : ''),
            'status' => 'open',
        ]);
    }
}
