<?php

use App\Models\Accounting\Account;
use App\Models\Accounting\AuditLog;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryLine;
use App\Models\InsuranceClaimBatch;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('insurance_claim_batches')) {
            Schema::create('insurance_claim_batches', function (Blueprint $table) {
                $table->id();
                $table->string('batch_number', 60)->unique();
                $table->string('insurance_type', 32)->index();
                $table->string('period_month', 7)->index();
                $table->string('title')->nullable();
                $table->string('status', 32)->default('open')->index();
                $table->timestamp('submitted_at')->nullable();
                $table->unsignedBigInteger('submitted_by')->nullable();
                $table->timestamp('collected_at')->nullable();
                $table->unsignedBigInteger('collected_by')->nullable();
                $table->decimal('collected_amount', 14, 2)->default(0);
                $table->unsignedBigInteger('collection_account_id')->nullable();
                $table->unsignedBigInteger('collection_journal_entry_id')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (! Schema::hasColumn('payments', 'claim_number')) {
                    $table->string('claim_number', 60)->nullable()->unique()->after('claim_status');
                }
                if (! Schema::hasColumn('payments', 'insurance_claim_batch_id')) {
                    $table->unsignedBigInteger('insurance_claim_batch_id')->nullable()->after('claim_number');
                    $table->index('insurance_claim_batch_id');
                }
            });
        }

        $this->ensureUpdatedChartAccounts();
        $this->remapOldInsuranceSettlementLines();
        $this->backfillPaymentClaimsAndBatches();
    }

    public function down(): void
    {
        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (Schema::hasColumn('payments', 'insurance_claim_batch_id')) {
                    $table->dropIndex(['insurance_claim_batch_id']);
                    $table->dropColumn('insurance_claim_batch_id');
                }
                if (Schema::hasColumn('payments', 'claim_number')) {
                    $table->dropUnique(['claim_number']);
                    $table->dropColumn('claim_number');
                }
            });
        }

        Schema::dropIfExists('insurance_claim_batches');
    }

    private function ensureUpdatedChartAccounts(): void
    {
        if (! Schema::hasTable('acc_accounts')) {
            return;
        }

        // 1. 2321431 — دائنون قطاع خاص تمويلي
        $parent23214 = Account::where('code', '23214')->first();
        $parent232143 = Account::firstOrCreate(
            ['code' => '232143'],
            [
                'name' => 'دائنون قطاع خاص تمويلي',
                'parent_id' => $parent23214?->id,
                'level' => 6,
                'account_type' => 'liability',
                'nature' => 'credit',
                'is_postable' => false,
                'is_active' => true,
                'company_id' => $parent23214?->company_id ?? 1,
            ]
        );

        Account::firstOrCreate(
            ['code' => '2321431'],
            [
                'name' => 'دائنون قطاع خاص تمويلي',
                'parent_id' => $parent232143->id,
                'level' => 7,
                'account_type' => 'liability',
                'nature' => 'credit',
                'is_postable' => true,
                'is_active' => true,
                'company_id' => $parent232143->company_id ?? 1,
            ]
        );

        // 2. 384731 & 384732 — رسوم عقود هيأة الضمان الصحي ووزارة الداخلية
        $parent384 = Account::where('code', '384')->first();
        $parent38473 = Account::firstOrCreate(
            ['code' => '38473'],
            [
                'name' => 'رسوم عقود قطاع عام',
                'parent_id' => $parent384?->id,
                'level' => 5,
                'account_type' => 'expense',
                'nature' => 'debit',
                'is_postable' => false,
                'is_active' => true,
                'company_id' => $parent384?->company_id ?? 1,
            ]
        );

        Account::firstOrCreate(
            ['code' => '384731'],
            [
                'name' => 'رسوم عقود هيأة الضمان الصحي',
                'parent_id' => $parent38473->id,
                'level' => 6,
                'account_type' => 'expense',
                'nature' => 'debit',
                'is_postable' => true,
                'is_active' => true,
                'company_id' => $parent38473->company_id ?? 1,
            ]
        );

        Account::firstOrCreate(
            ['code' => '384732'],
            [
                'name' => 'رسوم عقود الرعاية الصحية لوزارة الداخلية',
                'parent_id' => $parent38473->id,
                'level' => 6,
                'account_type' => 'expense',
                'nature' => 'debit',
                'is_postable' => true,
                'is_active' => true,
                'company_id' => $parent38473->company_id ?? 1,
            ]
        );

        // 3. 49211 — ايرادات عرضية خدمات الضمان
        $parent492 = Account::where('code', '492')->first();
        $parent4921 = Account::firstOrCreate(
            ['code' => '4921'],
            [
                'name' => 'ايرادات عرضية',
                'parent_id' => $parent492?->id,
                'level' => 4,
                'account_type' => 'revenue',
                'nature' => 'credit',
                'is_postable' => false,
                'is_active' => true,
                'company_id' => $parent492?->company_id ?? 1,
            ]
        );

        Account::firstOrCreate(
            ['code' => '49211'],
            [
                'name' => 'ايرادات عرضية خدمات الضمان',
                'parent_id' => $parent4921->id,
                'level' => 5,
                'account_type' => 'revenue',
                'nature' => 'credit',
                'is_postable' => true,
                'is_active' => true,
                'company_id' => $parent4921->company_id ?? 1,
            ]
        );
    }

    private function remapOldInsuranceSettlementLines(): void
    {
        if (! Schema::hasTable('acc_journal_entry_lines') || ! Schema::hasTable('acc_accounts')) {
            return;
        }

        $acc3312 = Account::where('code', '3312')->first();
        $acc3361 = Account::where('code', '3361')->first();
        $acc2328 = Account::where('code', '2328')->first();
        $acc431218 = Account::where('code', '431218')->first();

        $target2321431 = Account::where('code', '2321431')->first();
        $target384731 = Account::where('code', '384731')->first();
        $target384732 = Account::where('code', '384732')->first();
        $target49211 = Account::where('code', '49211')->first();

        $movedCounts = [
            '3312_to_2321431' => 0,
            '3361_to_384731' => 0,
            '2328_to_384732' => 0,
            '431218_to_49211' => 0,
        ];

        DB::transaction(function () use (
            $acc3312,
            $acc3361,
            $acc2328,
            $acc431218,
            $target2321431,
            $target384731,
            $target384732,
            $target49211,
            &$movedCounts
        ) {
            if ($acc3312 && $target2321431) {
                $movedCounts['3312_to_2321431'] = JournalEntryLine::where('account_id', $acc3312->id)
                    ->where(function ($q) {
                        $q->where('description', 'like', '%قرض المصرف%')
                            ->orWhere('description', 'like', '%ضمان%')
                            ->orWhereHas('entry', fn ($eq) => $eq->where('reference_type', \App\Models\SurgerySettlement::class));
                    })
                    ->update(['account_id' => $target2321431->id]);
            }

            if ($acc3361 && $target384731) {
                $movedCounts['3361_to_384731'] = JournalEntryLine::where('account_id', $acc3361->id)
                    ->whereHas('entry', fn ($eq) => $eq->where('reference_type', \App\Models\SurgerySettlement::class))
                    ->update(['account_id' => $target384731->id]);
            }

            if ($acc2328 && $target384732) {
                $movedCounts['2328_to_384732'] = JournalEntryLine::where('account_id', $acc2328->id)
                    ->where(function ($q) {
                        $q->where('description', 'like', '%قوى الأمن%')
                            ->orWhere('description', 'like', '%الداخلية%')
                            ->orWhereHas('entry', fn ($eq) => $eq->where('reference_type', \App\Models\SurgerySettlement::class));
                    })
                    ->update(['account_id' => $target384732->id]);
            }

            if ($acc431218 && $target49211) {
                $hiMiscLines = JournalEntryLine::where('account_id', $acc431218->id)
                    ->where(function ($q) {
                        $q->where('description', 'like', '%حصة إدارية من الضمان%')
                            ->orWhere('description', 'like', '%عرضية خدمات الضمان%');
                    })
                    ->get();

                foreach ($hiMiscLines as $line) {
                    $newDesc = str_replace(
                        'إيرادات متفرقة للمستشفى (حصة إدارية من الضمان)',
                        'ايرادات عرضية خدمات الضمان',
                        (string) $line->description
                    );
                    $line->update([
                        'account_id' => $target49211->id,
                        'description' => $newDesc,
                    ]);
                    $movedCounts['431218_to_49211']++;
                }
            }
        });

        if (Schema::hasTable('acc_audit_logs') && array_sum($movedCounts) > 0) {
            AuditLog::create([
                'user_id' => null,
                'action' => 'remap_hi_moi_settlement_accounts',
                'auditable_type' => Account::class,
                'auditable_id' => $target2321431?->id ?? $target384731?->id ?? 0,
                'description' => 'تحويل قيود استقطاعات وعقود الضمان الصحي وقوى الأمن الداخلي السابقة إلى الحسابات المحدثة (2321431, 384731, 384732, 49211).',
                'new_values' => $movedCounts,
            ]);
        }
    }

    private function backfillPaymentClaimsAndBatches(): void
    {
        if (! Schema::hasTable('payments') || ! Schema::hasTable('insurance_claim_batches')) {
            return;
        }

        $payments = Payment::query()
            ->with('patient:id,insurance_type')
            ->whereNull('voided_at')
            ->whereNull('claim_number')
            ->where('amount', '>=', 0)
            ->where(function ($q) {
                $q->whereNull('claim_status')->orWhere('claim_status', '!=', 'cancelled');
            })
            ->where(function ($q) {
                $q->where('insurance_share', '>', 0)
                    ->orWhereIn('insurance_type', ['hi', 'health_insurance', 'moi', 'police']);
            })
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();

        if ($payments->isEmpty()) {
            return;
        }

        $counters = [];
        $batchesCache = [];
        $claimMetaByPaymentId = [];

        DB::transaction(function () use ($payments, &$counters, &$batchesCache, &$claimMetaByPaymentId) {
            foreach ($payments as $payment) {
                $normType = InsuranceClaimBatch::normalizeInsuranceType(
                    $payment->insurance_type ?: $payment->patient?->insurance_type
                );
                if (! $normType) {
                    continue;
                }

                $paidAt = $payment->paid_at ? Carbon::parse($payment->paid_at) : ($payment->created_at ? Carbon::parse($payment->created_at) : Carbon::now());
                $ym = $paidAt->format('Ym');
                $periodMonth = $paidAt->format('Y-m');
                $batchKey = "{$normType}_{$periodMonth}";

                if (! isset($batchesCache[$batchKey])) {
                    $batchesCache[$batchKey] = InsuranceClaimBatch::findOrCreateOpenBatch($normType, $paidAt);
                }
                $batch = $batchesCache[$batchKey];

                $prefix = strtoupper($normType);
                $counterKey = "{$prefix}_{$ym}";
                if (! isset($counters[$counterKey])) {
                    $lastClaim = Payment::where('claim_number', 'like', "CLM-{$prefix}-{$ym}-%")
                        ->orderByDesc('claim_number')
                        ->value('claim_number');
                    $counters[$counterKey] = $lastClaim ? (int) substr($lastClaim, -4) : 0;
                }

                do {
                    $counters[$counterKey]++;
                    $claimNo = sprintf('CLM-%s-%s-%04d', $prefix, $ym, $counters[$counterKey]);
                } while (Payment::where('claim_number', $claimNo)->exists());

                $newStatus = in_array($payment->claim_status, [null, '', 'none'], true)
                    ? 'pending'
                    : $payment->claim_status;

                DB::table('payments')
                    ->where('id', $payment->id)
                    ->update([
                        'claim_number' => $claimNo,
                        'insurance_claim_batch_id' => $batch?->id,
                        'claim_status' => $newStatus,
                    ]);

                $claimMetaByPaymentId[$payment->id] = [
                    'claim_number' => $claimNo,
                    'batch_number' => $batch?->batch_number,
                ];
            }
        });

        // ربط وصف سطر الذمة (132111 / 132112) في القيود الموجودة برقم المطالبة والوجبة
        if (! empty($claimMetaByPaymentId) && Schema::hasTable('acc_journal_entries') && Schema::hasTable('acc_journal_entry_lines')) {
            $receivableIds = Account::whereIn('code', ['132111', '132112'])->pluck('id')->all();
            if (! empty($receivableIds)) {
                $entries = JournalEntry::where('reference_type', Payment::class)
                    ->whereIn('reference_id', array_keys($claimMetaByPaymentId))
                    ->get(['id', 'reference_id']);

                foreach ($entries as $entry) {
                    $meta = $claimMetaByPaymentId[$entry->reference_id] ?? null;
                    if (! $meta) {
                        continue;
                    }
                    $lines = JournalEntryLine::where('journal_entry_id', $entry->id)
                        ->whereIn('account_id', $receivableIds)
                        ->get();

                    foreach ($lines as $line) {
                        if (str_contains((string) $line->description, 'مطالبة:')) {
                            continue;
                        }
                        $suffix = " | مطالبة: {$meta['claim_number']}".($meta['batch_number'] ? " | وجبة: {$meta['batch_number']}" : '');
                        $line->update([
                            'description' => trim((string) $line->description).$suffix,
                        ]);
                    }
                }
            }
        }
    }
};
