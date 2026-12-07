<?php

namespace App\Models\Accounting;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class RevenueMapping extends Model
{
    use HasFactory;

    protected $table = 'acc_revenue_mappings';

    public const SCOPE_MODULE_DEFAULT = 'module_default';

    public const SCOPE_CATEGORY = 'category';

    public const SCOPE_SERVICE_ITEM = 'service_item';

    protected $fillable = [
        'company_id',
        'module',
        'scope_type',
        'scope_key',
        'scope_label',
        'account_id',
        'cost_center_id',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'account_id' => 'integer',
            'cost_center_id' => 'integer',
            'is_active' => 'boolean',
            'updated_by' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * حل قاعدة التوجيه الهرمية (خدمة مفردة -> تصنيف/فئة -> افتراضي القسم)
     * لا يُعيد إلا قاعدة تشير إلى حساب فعّال وقابل للتقييد المباشر.
     */
    public static function resolveFor(
        string $module,
        ?string $categoryKey = null,
        ?string $itemId = null,
        int $companyId = 1,
        ?Collection $preloaded = null
    ): ?self {
        $rows = $preloaded ?? static::with(['account' => fn ($q) => $q->withCount('children'), 'costCenter'])
            ->where('company_id', $companyId)
            ->where('module', $module)
            ->where('is_active', true)
            ->get();

        $isEligible = static function (?self $mapping): bool {
            if (! $mapping || ! $mapping->is_active || ! $mapping->account) {
                return false;
            }
            $acc = $mapping->account;
            $hasChildren = isset($acc->children_count)
                ? ((int) $acc->children_count > 0)
                : $acc->children()->exists();

            return (bool) $acc->is_active && (bool) $acc->is_postable && ! $hasChildren;
        };

        $candidates = [];
        if ($itemId !== null && $itemId !== '') {
            $candidates[] = [self::SCOPE_SERVICE_ITEM, (string) $itemId];
        }
        if ($categoryKey !== null && $categoryKey !== '') {
            $candidates[] = [self::SCOPE_CATEGORY, (string) $categoryKey];
        }
        $candidates[] = [self::SCOPE_MODULE_DEFAULT, 'default'];

        foreach ($candidates as [$scopeType, $scopeKey]) {
            $match = $rows->first(function (self $r) use ($module, $scopeType, $scopeKey) {
                return $r->module === $module
                    && $r->scope_type === $scopeType
                    && $r->scope_key === $scopeKey;
            });

            if ($isEligible($match)) {
                return $match;
            }
        }

        return null;
    }
}
