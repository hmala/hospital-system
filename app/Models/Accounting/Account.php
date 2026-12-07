<?php

namespace App\Models\Accounting;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    use HasFactory;

    protected $table = 'acc_accounts';

    protected $fillable = [
        'code',
        'name',
        'parent_id',
        'level',
        'account_type',
        'nature',
        'is_postable',
        'is_active',
        'company_id',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'is_postable' => 'boolean',
            'is_active' => 'boolean',
            'company_id' => 'integer',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class, 'account_id');
    }

    public function scopePostable($query)
    {
        return $query->where('is_postable', true)
            ->where('is_active', true)
            ->doesntHave('children');
    }

    public function hasJournalLines(): bool
    {
        return $this->lines()->exists();
    }

    public function canReceiveEntries(): bool
    {
        return $this->is_active && $this->is_postable && ! $this->children()->exists();
    }

    public function scopeHeaders($query)
    {
        return $query->where('is_postable', false);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('account_type', $type);
    }

    /**
     * جمع معرفات الحساب وكافة فروعه التحتية بناءً على شجرة parent_id الفعلية (لمنع تداخل البادئات مثل 1 و 10)
     *
     * @return array<int, int>
     */
    public function getDescendantIds(bool $includeSelf = true): array
    {
        $grouped = self::where('company_id', $this->company_id ?? 1)
            ->get(['id', 'parent_id'])
            ->groupBy('parent_id');

        $ids = $includeSelf ? [$this->id] : [];
        $queue = [$this->id];

        while (! empty($queue)) {
            $currentId = array_shift($queue);
            foreach ($grouped->get($currentId, collect()) as $child) {
                $ids[] = (int) $child->id;
                $queue[] = (int) $child->id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Get the current balance of the account (aggregates descendant branches for header accounts)
     */
    public function getBalance(?string $startDate = null, ?string $endDate = null): float
    {
        $isHeader = ! $this->is_postable || $this->children()->exists();

        if ($isHeader) {
            $descendantIds = $this->getDescendantIds(true);
            $query = JournalEntryLine::whereIn('account_id', $descendantIds);
        } else {
            $query = $this->lines();
        }

        $query->whereHas('entry', function ($q) use ($startDate, $endDate) {
            $q->where('status', 'posted');
            if ($startDate) {
                $q->where('date', '>=', $startDate);
            }
            if ($endDate) {
                $q->where('date', '<=', $endDate);
            }
        });

        $totalDebit = (float) (clone $query)->sum('debit');
        $totalCredit = (float) (clone $query)->sum('credit');

        if ($this->nature === 'debit') {
            return $totalDebit - $totalCredit;
        }

        return $totalCredit - $totalDebit;
    }

    /**
     * حساب الأرصدة التراكمية لكافة حسابات الشركة باستعلام واحد وجمع تدرجي للأصول
     *
     * @return array<int, float>
     */
    public static function getCompanyBalancesMap(int $companyId = 1, ?string $startDate = null, ?string $endDate = null): array
    {
        $accounts = self::where('company_id', $companyId)
            ->get(['id', 'parent_id', 'level', 'nature'])
            ->keyBy('id');

        $lineAggQuery = JournalEntryLine::query()
            ->selectRaw('acc_journal_entry_lines.account_id, COALESCE(SUM(acc_journal_entry_lines.debit), 0) as sum_debit, COALESCE(SUM(acc_journal_entry_lines.credit), 0) as sum_credit')
            ->join('acc_journal_entries', 'acc_journal_entries.id', '=', 'acc_journal_entry_lines.journal_entry_id')
            ->where('acc_journal_entries.company_id', $companyId)
            ->where('acc_journal_entries.status', 'posted');

        if ($startDate) {
            $lineAggQuery->where('acc_journal_entries.date', '>=', $startDate);
        }
        if ($endDate) {
            $lineAggQuery->where('acc_journal_entries.date', '<=', $endDate);
        }

        $sums = $lineAggQuery->groupBy('acc_journal_entry_lines.account_id')->get()->keyBy('account_id');

        $debitTotals = [];
        $creditTotals = [];

        foreach ($accounts as $id => $acc) {
            $row = $sums->get($id);
            $debitTotals[$id] = (float) ($row->sum_debit ?? 0);
            $creditTotals[$id] = (float) ($row->sum_credit ?? 0);
        }

        // Roll up bottom-up from deepest level to roots
        $orderedIds = $accounts->sortByDesc('level')->keys();
        foreach ($orderedIds as $id) {
            $parentId = $accounts[$id]->parent_id;
            if ($parentId && isset($debitTotals[$parentId])) {
                $debitTotals[$parentId] += $debitTotals[$id];
                $creditTotals[$parentId] += $creditTotals[$id];
            }
        }

        $balances = [];
        foreach ($accounts as $id => $acc) {
            $d = $debitTotals[$id] ?? 0.0;
            $c = $creditTotals[$id] ?? 0.0;
            $balances[$id] = round($acc->nature === 'debit' ? ($d - $c) : ($c - $d), 2);
        }

        return $balances;
    }
}
