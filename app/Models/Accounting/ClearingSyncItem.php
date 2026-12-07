<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClearingSyncItem extends Model
{
    protected $table = 'acc_clearing_sync_items';

    protected $fillable = [
        'company_id',
        'journal_entry_id',
        'payment_id',
        'account_id',
        'cost_center_id',
        'doctor_id',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'journal_entry_id' => 'integer',
            'payment_id' => 'integer',
            'account_id' => 'integer',
            'cost_center_id' => 'integer',
            'doctor_id' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }
}
