<?php

namespace App\Models;

use App\Models\Accounting\Account;
use App\Models\Accounting\JournalEntry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DoctorSettlement extends Model
{
    use HasFactory;

    protected $fillable = [
        'settlement_number',
        'staff_type',
        'staff_id',
        'staff_name',
        'total_amount',
        'items_count',
        'status',
        'journal_entry_id',
        'cash_box_account_id',
        'created_by_id',
        'paid_by_id',
        'paid_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'items_count' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(DoctorSettlementItem::class, 'settlement_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function cashBoxAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_box_account_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'staff_id');
    }

    public function surgicalAssistant(): BelongsTo
    {
        return $this->belongsTo(SurgicalAssistant::class, 'staff_id');
    }

    /**
     * توليد رقم تسوية فريد ومتسلسل
     */
    public static function generateSettlementNumber(): string
    {
        $prefix = 'STL-'.now()->format('Ymd').'-';
        $todayCount = self::whereDate('created_at', today())->count();

        do {
            $todayCount++;
            $candidate = $prefix.str_pad((string) $todayCount, 4, '0', STR_PAD_LEFT);
        } while (self::where('settlement_number', $candidate)->exists());

        return $candidate;
    }
}
