<?php

namespace App\Console\Commands;

use App\Models\Accounting\JournalEntry;
use App\Models\InsuranceClaimBatch;
use App\Models\Payment;
use App\Models\Surgery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixZeroCopaySurgeryClaims extends Command
{
    protected $signature = 'surgeries:fix-zero-copay-claims
        {--dry-run : معاينة العمليات المتأثرة بدون تعديل}
        {--amend-receipts : تعديل الوصل والقيد المحاسبي ووجبة الضمان للعمليات المتأثرة مباشرة}';

    protected $description = 'معالجة العمليات المشمولة بالضمان (0% تحمل) التي لم يُدرج مبلغ العملية في مطالبة الضمان';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $amendReceipts = (bool) $this->option('amend-receipts');

        $candidates = Surgery::with([
            'patient.user',
            'payments' => fn ($q) => $q->whereNull('voided_at')->where('payment_type', 'surgery')->orderBy('id'),
        ])
            ->whereIn('insurance_type', ['hi', 'moi'])
            ->where('surgery_fee', '>', 0)
            ->when(
                ! $amendReceipts,
                fn ($q) => $q->where('surgery_fee_paid', 'paid')
            )
            ->where(function ($q) {
                $q->whereNull('surgery_fee_paid_amount')
                    ->orWhere('surgery_fee_paid_amount', '<=', 0);
            })
            ->where('status', '!=', 'cancelled')
            ->get()
            ->filter(function (Surgery $surgery) use ($amendReceipts) {
                if ($amendReceipts && $surgery->payments->isEmpty()) {
                    return false;
                }

                $totalInsClaimed = (float) $surgery->payments->sum('insurance_share');

                return $totalInsClaimed < (float) $surgery->surgery_fee;
            })
            ->values();

        if ($candidates->isEmpty()) {
            $this->info('لا توجد عمليات متأثرة.');

            return self::SUCCESS;
        }

        $rows = $candidates->map(fn (Surgery $s) => [
            'id' => $s->id,
            'patient' => $s->patient?->user?->name ?? '-',
            'surgery_type' => $s->surgery_type,
            'surgery_fee' => number_format((float) $s->surgery_fee, 0),
            'claimed_insurance_share' => number_format((float) $s->payments->sum('insurance_share'), 0),
            'target_payment_id' => $s->payments->first()?->id ?? '-',
        ])->all();

        $this->table(['ID', 'المريض', 'العملية', 'أجور العملية', 'مطالبة الضمان الحالية', 'رقم الوصل'], $rows);

        if ($dryRun) {
            $this->warn('وضع المعاينة (--dry-run): لم يتم تعديل أي سجل. أعد التشغيل بدون --dry-run للتنفيذ.');

            return self::SUCCESS;
        }

        if (! $amendReceipts) {
            foreach ($candidates as $surgery) {
                $surgery->forceFill(['surgery_fee_paid' => 'pending'])->save();
                $surgery->syncPaymentStatus();
            }

            $this->info("تمت إعادة فتح {$candidates->count()} عملية بنجاح ليتم تثبيت مطالبة الضمان لها من الكاشير.");

            return self::SUCCESS;
        }

        $batchIdsToSync = [];

        DB::transaction(function () use ($candidates, &$batchIdsToSync) {
            foreach ($candidates as $surgery) {
                /** @var Payment $payment */
                $payment = $surgery->payments->first();
                $missingFee = round((float) $surgery->surgery_fee, 2);

                $newInsuranceShare = round((float) $payment->insurance_share + $missingFee, 2);
                $newTotalAmount = round((float) $payment->total_amount + $missingFee, 2);
                $surgeryLine = '- رسوم العملية الجراحية (الأساسية: '.$surgery->surgery_type.') - مدفوع: 0 د.ع (إجمالي التسعيرة: '.number_format($missingFee, 0).' د.ع | نسبة التحمل: 0%)';
                $description = trim((string) $payment->description);
                if (! str_contains($description, 'رسوم العملية الجراحية (الأساسية:')) {
                    $description = $description !== '' ? ($description."\n".$surgeryLine) : $surgeryLine;
                }

                $payment->forceFill([
                    'insurance_share' => $newInsuranceShare,
                    'total_amount' => $newTotalAmount,
                    'description' => $description,
                ])->save();

                if ($payment->insurance_claim_batch_id) {
                    $batchIdsToSync[] = (int) $payment->insurance_claim_batch_id;
                }

                $entries = JournalEntry::with('lines.account')
                    ->where('reference_type', Payment::class)
                    ->where('reference_id', $payment->id)
                    ->get();

                foreach ($entries as $entry) {
                    $claimLine = $entry->lines->first(
                        fn ($line) => in_array($line->account?->code, ['132111', '132112'], true) && (float) $line->debit > 0
                    ) ?? $entry->lines->first(
                        fn ($line) => in_array($line->account?->code, ['132111', '132112'], true)
                    );

                    $liabilityLine = $entry->lines->first(
                        fn ($line) => $line->account?->code === '2326111' && (float) $line->credit > 0
                    ) ?? $entry->lines->first(
                        fn ($line) => $line->account?->code === '2326111'
                    );

                    if ($claimLine && $liabilityLine) {
                        $claimLine->increment('debit', $missingFee);
                        $liabilityLine->increment('credit', $missingFee);
                    }
                }

                $surgery->forceFill(['surgery_fee_paid' => 'paid'])->save();
                $surgery->syncPaymentStatus();
            }

            foreach (array_unique($batchIdsToSync) as $batchId) {
                $batch = InsuranceClaimBatch::find($batchId);
                if ($batch) {
                    $sum = (float) Payment::where('insurance_claim_batch_id', $batchId)
                        ->whereNull('voided_at')
                        ->sum('insurance_share');
                    $batch->update(['total_claim_amount' => round($sum, 2)]);
                }
            }
        });

        $this->info("تم تعديل الوصل والقيد المحاسبي ووجبة الضمان لـ {$candidates->count()} عملية بنجاح.");

        return self::SUCCESS;
    }
}
