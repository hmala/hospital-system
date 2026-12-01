<?php

use App\Models\Accounting\Account;
use App\Services\Accounting\FinancialRoutingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * تفريع حساب دائنون قطاع خاص (23214) إلى الأطباء والكوادر (232141) والشركات والمجهزين (232142)
     * وترحيل كافة القيود السابقة آلياً مع الحفاظ التام على التوازن وتفاصيل الأطباء.
     */
    public function up(): void
    {
        if (! Schema::hasTable('acc_accounts')) {
            return;
        }

        app(FinancialRoutingService::class)->ensurePrivateCreditorsSplit();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('acc_accounts')) {
            return;
        }

        $branches = Account::whereIn('code', ['232141', '232142'])->get();
        $hasLines = $branches->contains(fn (Account $acc) => $acc->lines()->exists());

        if (! $hasLines) {
            Account::whereIn('code', ['232141', '232142'])->update(['is_active' => false]);
        }
    }
};
