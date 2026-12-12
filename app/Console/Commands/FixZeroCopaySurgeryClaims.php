<?php

namespace App\Console\Commands;

use App\Models\Surgery;
use Illuminate\Console\Command;

class FixZeroCopaySurgeryClaims extends Command
{
    protected $signature = 'surgeries:fix-zero-copay-claims {--dry-run : معاينة العمليات المتأثرة بدون تعديل}';

    protected $description = 'إعادة فتح حالة أجور العملية للعمليات المشمولة بالضمان (0% تحمل) التي تحولت إلى paid بدون شمول مبلغ العملية في مطالبة الضمان';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $candidates = Surgery::with(['patient.user', 'payments' => fn ($q) => $q->whereNull('voided_at')->where('payment_type', 'surgery')])
            ->whereIn('insurance_type', ['hi', 'moi'])
            ->where('surgery_fee', '>', 0)
            ->where('surgery_fee_paid', 'paid')
            ->where(function ($q) {
                $q->whereNull('surgery_fee_paid_amount')
                    ->orWhere('surgery_fee_paid_amount', '<=', 0);
            })
            ->where('status', '!=', 'cancelled')
            ->get()
            ->filter(function (Surgery $surgery) {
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
        ])->all();

        $this->table(['ID', 'المريض', 'العملية', 'أجور العملية', 'مطالبة الضمان الحالية'], $rows);

        if ($dryRun) {
            $this->warn('وضع المعاينة (--dry-run): لم يتم تعديل أي سجل. أعد التشغيل بدون --dry-run للتنفيذ.');

            return self::SUCCESS;
        }

        foreach ($candidates as $surgery) {
            $surgery->forceFill(['surgery_fee_paid' => 'pending'])->save();
            $surgery->syncPaymentStatus();
        }

        $this->info("تمت إعادة فتح {$candidates->count()} عملية بنجاح ليتم تثبيت مطالبة الضمان لها من الكاشير.");

        return self::SUCCESS;
    }
}
