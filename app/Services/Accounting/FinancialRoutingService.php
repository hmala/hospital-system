<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\AuditLog;
use App\Models\Accounting\ClearingSyncItem;
use App\Models\Accounting\FiscalPeriod;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryLine;
use App\Models\Accounting\RevenueMapping;
use App\Models\ConsultationRevenue;
use App\Models\Doctor;
use App\Models\DoctorDue;
use App\Models\DoctorFinancialAccount;
use App\Models\DoctorSettlement;
use App\Models\DoctorSettlementItem;
use App\Models\FinancialTransaction;
use App\Models\InsuranceClaimBatch;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SurgerySettlement;
use App\Models\SurgicalAssistant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FinancialRoutingService
{
    /**
     * تحديد صندوق المقبوضات النقدية بالكاشير بحسب نوع تغطية المريض
     */
    public function resolveCashDrawerAccount(?string $insuranceType): Account
    {
        $insuranceType = strtolower((string) $insuranceType);

        if (in_array($insuranceType, ['health_insurance', 'hi'])) {
            return Account::where('code', '134112')->firstOrFail();
        }

        if (in_array($insuranceType, ['moi', 'police'])) {
            return Account::where('code', '134113')->firstOrFail();
        }

        return Account::where('code', '134111')->firstOrFail();
    }

    /**
     * تحديد حساب ذمة المطالبة الآجلة على الجهة الضامنة الحكومية
     */
    public function resolveReceivableAccount(?string $insuranceType): ?Account
    {
        $insuranceType = strtolower((string) $insuranceType);

        if (in_array($insuranceType, ['health_insurance', 'hi'])) {
            return Account::where('code', '132111')->first();
        }

        if (in_array($insuranceType, ['moi', 'police'])) {
            return Account::where('code', '132112')->first();
        }

        return null;
    }

    /**
     * جلب الحساب الوسيط لأمانات ومقبوضات المرضى (2326111)
     */
    public function resolveClearingAccount(): Account
    {
        return Account::where('code', '2326111')->firstOrFail();
    }

    /**
     * ضمان تفريع حساب دائنون قطاع خاص (23214) آلياً إلى:
     * - 232141: دائنو الأطباء والكوادر الطبية
     * - 232142: دائنو الشركات والمجهزين
     * مع ترحيل كافة القيود السابقة المسجلة على 23214 إلى الفرع الصحيح دون الإخلال بالتوازن أو أرصدة الأطباء.
     */
    public function ensurePrivateCreditorsSplit(): void
    {
        if (! Schema::hasTable('acc_accounts') || ! Schema::hasTable('acc_journal_entry_lines')) {
            return;
        }

        // فحص سريع لتجنب أي حمل إضافي بعد إتمام التفريع والترحيل
        $hasDoctorsBranch = Account::where('code', '232141')->exists();
        $hasSuppliersBranch = Account::where('code', '232142')->exists();
        $originNeedsUpdate = Account::where('code', '23214')
            ->where(fn ($q) => $q->where('is_postable', true)->orWhereHas('lines'))
            ->exists();

        if ($hasDoctorsBranch && $hasSuppliersBranch && ! $originNeedsUpdate) {
            return;
        }

        $origin = Account::where('code', '23214')->first();
        if (! $origin) {
            $parent2321 = Account::where('code', '2321')->first();
            if (! $parent2321) {
                return;
            }

            $origin = Account::create([
                'code' => '23214',
                'name' => 'دائنون قطاع خاص',
                'parent_id' => $parent2321->id,
                'level' => 5,
                'account_type' => 'liability',
                'nature' => 'credit',
                'is_postable' => false,
                'is_active' => true,
                'company_id' => $parent2321->company_id ?? 1,
            ]);
        }

        DB::transaction(function () use ($origin) {
            $origin = Account::where('id', $origin->id)->lockForUpdate()->first();
            if (! $origin) {
                return;
            }

            $companyId = $origin->company_id ?? 1;

            $originUpdates = ['is_postable' => false, 'is_active' => true];
            if ($origin->name === 'دائنون قطاع خاص (الموردون والمجهزون)') {
                $originUpdates['name'] = 'دائنون قطاع خاص';
            }
            $origin->update($originUpdates);

            $doctorsAcc = Account::updateOrCreate(
                ['code' => '232141', 'company_id' => $companyId],
                [
                    'name' => 'دائنو الأطباء والكوادر الطبية',
                    'parent_id' => $origin->id,
                    'level' => 6,
                    'account_type' => 'liability',
                    'nature' => 'credit',
                    'is_postable' => true,
                    'is_active' => true,
                ]
            );

            $existingCompaniesAcc = Account::where('code', '232142')->where('company_id', $companyId)->first();
            $companiesHasChildren = $existingCompaniesAcc ? $existingCompaniesAcc->children()->exists() : false;

            $companiesAcc = Account::updateOrCreate(
                ['code' => '232142', 'company_id' => $companyId],
                [
                    'name' => 'دائنو الشركات والمجهزين',
                    'parent_id' => $origin->id,
                    'level' => 6,
                    'account_type' => 'liability',
                    'nature' => 'credit',
                    'is_postable' => ! $companiesHasChildren,
                    'is_active' => true,
                ]
            );

            $lines = JournalEntryLine::with(['entry.lines'])
                ->where('account_id', $origin->id)
                ->get();

            if ($lines->isEmpty()) {
                return;
            }

            $supplierNames = Schema::hasTable('suppliers')
                ? Supplier::pluck('name')
                    ->filter(fn ($n) => mb_strlen(trim((string) $n)) >= 3)
                    ->map(fn ($n) => mb_strtolower(trim((string) $n)))
                    ->values()
                    ->all()
                : [];

            $doctorKeywords = [
                'د.', 'د .', 'دكتور', 'طبيب', 'أتعاب', 'اتعاب', 'جراح', 'تخدير',
                'مساعد', 'معين الصالة', 'قابلة', 'استشاري', 'أخصائي', 'اخصائي',
            ];

            $companyKeywords = [
                'شركة', 'شركه', 'مذخر', 'مورد', 'مجهز', 'توريد', 'شراء',
                'فاتورة توريد', 'مكتب ', 'مستودع', 'وكيل', 'للتجارة', 'الأدوية', 'الادوية', 'المستلزمات',
            ];

            $movedDoctors = 0;
            $movedCompanies = 0;

            foreach ($lines as $line) {
                $targetIsCompany = $this->shouldClassifyCreditorLineAsCompany(
                    $line,
                    $supplierNames,
                    $doctorKeywords,
                    $companyKeywords
                );

                $targetAcc = $targetIsCompany ? $companiesAcc : $doctorsAcc;
                $line->update(['account_id' => $targetAcc->id]);

                if ($targetIsCompany) {
                    $movedCompanies++;
                } else {
                    $movedDoctors++;
                }
            }

            if (Schema::hasTable('acc_audit_logs')) {
                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'auto_split_migrate',
                    'auditable_type' => Account::class,
                    'auditable_id' => $origin->id,
                    'old_values' => ['code' => '23214', 'lines_count' => $lines->count()],
                    'new_values' => [
                        'doctors_232141_moved' => $movedDoctors,
                        'companies_232142_moved' => $movedCompanies,
                    ],
                    'reason' => 'تفريع آلي لحساب دائنون قطاع خاص (23214) إلى الأطباء (232141) والشركات (232142) وترحيل القيود المسجلة',
                    'ip_address' => request()?->ip(),
                ]);
            }
        });
    }

    /**
     * تصنيف سطر القيد السابق المسجل على 23214 بين الأطباء/الكوادر والشركات/المجهزين
     *
     * @param  array<int, string>  $supplierNames
     * @param  array<int, string>  $doctorKeywords
     * @param  array<int, string>  $companyKeywords
     */
    protected function shouldClassifyCreditorLineAsCompany(
        JournalEntryLine $line,
        array $supplierNames,
        array $doctorKeywords,
        array $companyKeywords
    ): bool {
        if ($line->doctor_id !== null) {
            return false;
        }

        $entry = $line->entry;
        $refType = $entry?->reference_type;

        if ($entry && $refType === JournalEntry::class && $entry->reference_id) {
            $origEntry = JournalEntry::find($entry->reference_id);
            if ($origEntry) {
                $refType = $origEntry->reference_type ?? $refType;
                if ($origEntry->lines()->whereNotNull('doctor_id')->exists()) {
                    return false;
                }
            }
        }

        if (in_array($refType, [SurgerySettlement::class, DoctorSettlement::class, 'App\Models\SurgerySettlement', 'App\Models\DoctorSettlement'], true)) {
            return false;
        }

        if (in_array($refType, [Supplier::class, Purchase::class, 'App\Models\Supplier', 'App\Models\Purchase'], true)) {
            return true;
        }

        if ($entry && $entry->lines && $entry->lines->whereNotNull('doctor_id')->isNotEmpty()) {
            return false;
        }

        $combinedText = mb_strtolower(trim(($line->description ?? '').' '.($entry?->description ?? '')));

        foreach ($doctorKeywords as $kw) {
            if ($kw !== '' && str_contains($combinedText, $kw)) {
                return false;
            }
        }

        foreach ($companyKeywords as $kw) {
            if ($kw !== '' && str_contains($combinedText, $kw)) {
                return true;
            }
        }

        foreach ($supplierNames as $supName) {
            if ($supName !== '' && str_contains($combinedText, $supName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * جلب حساب دائنو الأطباء والكوادر الطبية (232141) مع ضمان التفريع التلقائي
     */
    public function resolveDoctorPayableAccount(): Account
    {
        $this->ensurePrivateCreditorsSplit();

        return Account::where('code', '232141')->first()
            ?? Account::firstOrCreate(
                ['code' => '232141', 'company_id' => 1],
                [
                    'name' => 'دائنو الأطباء والكوادر الطبية',
                    'level' => 6,
                    'account_type' => 'liability',
                    'nature' => 'credit',
                    'is_postable' => true,
                    'is_active' => true,
                ]
            );
    }

    /**
     * جلب الحساب الأب لدائنو الشركات والمجهزين (232142) مع ضمان التفريع التلقائي
     */
    public function ensureSupplierParentAccount(): Account
    {
        $this->ensurePrivateCreditorsSplit();

        return Account::where('code', '232142')->first()
            ?? Account::firstOrCreate(
                ['code' => '232142', 'company_id' => 1],
                [
                    'name' => 'دائنو الشركات والمجهزين',
                    'level' => 6,
                    'account_type' => 'liability',
                    'nature' => 'credit',
                    'is_postable' => true,
                    'is_active' => true,
                ]
            );
    }

    /**
     * جلب حساب قابل للترحيل لدائنو الشركات والمجهزين (232142 أو الفرع العام 2321420 عند التفريع)
     */
    public function resolveSupplierPayableAccount(): Account
    {
        $parent = $this->ensureSupplierParentAccount();

        if ($parent->is_postable && ! $parent->children()->exists()) {
            return $parent;
        }

        $legacyGeneral = Account::where('code', '232142000')
            ->where('company_id', $parent->company_id ?? 1)
            ->first();
        if ($legacyGeneral) {
            return $legacyGeneral;
        }

        return Account::firstOrCreate(
            ['code' => '2321420', 'company_id' => $parent->company_id ?? 1],
            [
                'name' => 'دائنو الشركات والمجهزين (عام)',
                'parent_id' => $parent->id,
                'level' => 7,
                'account_type' => 'liability',
                'nature' => 'credit',
                'is_postable' => true,
                'is_active' => true,
            ]
        );
    }

    /**
     * إنشاء حساب فرعي مستقل لشركة تحت حساب دائنو الشركات والمجهزين (232142)
     * بالترقيم الشجري المتسلسل (2321421، 2321422، ...) مع ترحيل أي قيود سابقة مباشرة على 232142 إلى 2321420.
     */
    public function createCreditorCompanySubAccount(string $companyName): Account
    {
        return DB::transaction(function () use ($companyName) {
            $parent = $this->ensureSupplierParentAccount();
            $parent = Account::where('id', $parent->id)->lockForUpdate()->firstOrFail();
            $companyId = $parent->company_id ?? 1;

            // في حال وجود قيود سابقة مباشرة على 232142 قبل إنشاء أول شركة، تُرحل للفرع العام حتى لا تصبح يتيمة
            $directLinesCount = $parent->lines()->count();
            if ($directLinesCount > 0) {
                $generalCode = Account::where('code', '232142000')->where('company_id', $companyId)->exists()
                    ? '232142000'
                    : '2321420';

                $generalChild = Account::firstOrCreate(
                    ['code' => $generalCode, 'company_id' => $companyId],
                    [
                        'name' => 'دائنو الشركات والمجهزين (عام)',
                        'parent_id' => $parent->id,
                        'level' => 7,
                        'account_type' => 'liability',
                        'nature' => 'credit',
                        'is_postable' => true,
                        'is_active' => true,
                    ]
                );

                JournalEntryLine::where('account_id', $parent->id)
                    ->update(['account_id' => $generalChild->id]);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'auto_split_232142_to_companies',
                    'auditable_type' => Account::class,
                    'auditable_id' => $parent->id,
                    'old_values' => ['direct_lines_count' => $directLinesCount, 'is_postable' => $parent->is_postable],
                    'new_values' => ['general_child_code' => $generalChild->code, 'is_postable' => false],
                ]);
            }

            if ($parent->is_postable) {
                $parent->update(['is_postable' => false]);
            }

            // استخراج أعلى تسلسل شجري تحت 232142 (2321421, 2321422, ..., 23214210) مع تجاهل أي بادئة صفرية قديمة
            $existingCodes = Account::where('parent_id', $parent->id)
                ->where('code', 'LIKE', '232142%')
                ->pluck('code');

            $maxSeq = 0;
            foreach ($existingCodes as $code) {
                $suffix = substr($code, 6);
                if ($suffix !== '' && ctype_digit($suffix) && ! str_starts_with($suffix, '0')) {
                    $num = (int) $suffix;
                    if ($num > $maxSeq) {
                        $maxSeq = $num;
                    }
                }
            }

            $nextSeq = $maxSeq + 1;
            do {
                $nextCode = '232142'.$nextSeq;
                $nextSeq++;
            } while (Account::where('code', $nextCode)->exists());

            return Account::create([
                'code' => $nextCode,
                'name' => $companyName,
                'parent_id' => $parent->id,
                'level' => 7,
                'account_type' => 'liability',
                'nature' => 'credit',
                'is_postable' => true,
                'is_active' => true,
                'company_id' => $companyId,
            ]);
        });
    }

    /**
     * إعادة تفعيل قابلية التقييد للحساب الأب (مستوى 5 فأعلى) عند حذف آخر فرع تحته
     */
    public function syncParentPostableAfterChildRemoval(?Account $parent): void
    {
        if (! $parent) {
            return;
        }

        $parent->refresh();
        if ($parent->level >= 5 && $parent->children()->count() === 0 && ! $parent->is_postable) {
            $parent->update(['is_postable' => true]);
        }
    }

    /**
     * فحص هل الحساب أو الشركة مذكور في أي شيت تصفية عملية جراحية (لمنع الحذف غير الآمن)
     */
    public function isAccountOrCompanyReferencedInSettlements(int $accountId, ?int $creditorCompanyId = null): bool
    {
        if (! Schema::hasTable('surgery_settlements')) {
            return false;
        }

        $breakdowns = SurgerySettlement::whereNotNull('distribution_breakdown')
            ->pluck('distribution_breakdown');

        foreach ($breakdowns as $bd) {
            if (! is_array($bd)) {
                continue;
            }

            foreach ($bd['company_creditors'] ?? [] as $item) {
                if ((isset($item['account_id']) && (int) $item['account_id'] === $accountId)
                    || ($creditorCompanyId && isset($item['company_id']) && (int) $item['company_id'] === $creditorCompanyId)) {
                    return true;
                }
            }

            foreach ($bd['extra_line_items'] ?? [] as $item) {
                if (isset($item['account_id']) && (int) $item['account_id'] === $accountId) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * توجيه إيراد الخدمة الطبية حسب نوع النشاط والتبويب الداخلي
     */
    public function resolveRevenueAccount(string $module, ?string $category = null): ?Account
    {
        $module = strtolower($module);

        if ($module === 'radiology') {
            if ($category) {
                if (str_contains($category, 'سونار')) {
                    return Account::where('code', '4312132')->first();
                }
                if (str_contains($category, 'رنين') || str_contains($category, 'الرنين')) {
                    return Account::where('code', '4312133')->first();
                }
                if (str_contains($category, 'مفراس')) {
                    return Account::where('code', '4312134')->first();
                }
                if (str_contains($category, 'إيكو') || str_contains($category, 'ايكو')) {
                    return Account::where('code', '4312135')->first();
                }
                if (str_contains($category, 'أشعة') || str_contains($category, 'اشعة')) {
                    return Account::where('code', '4312131')->first();
                }
            }

            return Account::where('code', '4312131')->first() ?? Account::where('code', '431213')->first();
        }

        if ($module === 'lab') {
            return Account::where('code', '4312121')->first() ?? Account::where('code', '431212')->first();
        }

        if ($module === 'nicu') {
            if ($category && (str_contains($category, 'ventilator') || str_contains($category, 'cpap'))) {
                return Account::where('code', '4312152')->first();
            }

            return Account::where('code', '4312151')->first() ?? Account::where('code', '431215')->first();
        }

        if ($module === 'surgery') {
            if ($category && str_contains($category, 'device')) {
                return Account::where('code', '4312112')->first();
            }

            return Account::where('code', '4312111')->first();
        }

        if ($module === 'emergency') {
            return Account::where('code', '431216')->first();
        }

        if (in_array($module, ['clinic', 'consultation'])) {
            return Account::where('code', '431217')->first();
        }

        return Account::where('code', '431217')->first() ?? Account::where('code', '43121')->first();
    }

    /**
     * توليد قيد القبض النقدي المتوازن آلياً عند دفع الوصل في الكاشير
     */
    public function recordPaymentReceipt(Payment $payment, ?int $userId = null): JournalEntry
    {
        return DB::transaction(function () use ($payment, $userId) {
            $paymentDate = $payment->paid_at ?? now();
            $carbonDate = Carbon::parse($paymentDate);

            // جلب السنة والفترة المالية
            $fiscalYear = FiscalYear::where('start_date', '<=', $carbonDate->toDateString())
                ->where('end_date', '>=', $carbonDate->toDateString())
                ->first() ?? FiscalYear::first();

            $fiscalPeriod = FiscalPeriod::where('fiscal_year_id', $fiscalYear?->id)
                ->where('start_date', '<=', $carbonDate->toDateString())
                ->where('end_date', '>=', $carbonDate->toDateString())
                ->first() ?? FiscalPeriod::first();

            // حساب الحصص الفعلية المقبوضة (مراعاة الخصم الإداري والدفع الجزئي والإعفاء الصفري بدقة 100%)
            $patientCollected = max(0.0, (float) $payment->amount);
            $insuranceShare = max(0.0, (float) ($payment->insurance_share ?? 0));

            if ($patientCollected <= 0 && $insuranceShare <= 0 && (float) ($payment->total_amount ?? 0) > 0 && (float) ($payment->discount_amount ?? 0) <= 0) {
                $patientCollected = (float) $payment->total_amount;
            }

            $patientShare = $patientCollected;
            $totalAmount = $patientShare + $insuranceShare;

            // الصندوق والذمة المدينة
            $cashDrawer = $this->resolveCashDrawerAccount($payment->insurance_type);
            $receivableAcc = $this->resolveReceivableAccount($payment->insurance_type);
            $clearingAcc = $this->resolveClearingAccount();

            $entryNumber = JournalEntry::generateEntryNumber();
            $patientName = $payment->patient?->name ?? 'غير محدد';
            $receiptNum = $payment->receipt_number ?? "REC-{$payment->id}";

            $entry = JournalEntry::create([
                'entry_number' => $entryNumber,
                'date' => $carbonDate->toDateString(),
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $fiscalPeriod?->id,
                'reference_type' => Payment::class,
                'reference_id' => $payment->id,
                'description' => "قبض نقدي بالصندوق - وصل رقم ({$receiptNum}) - المريض: {$patientName}",
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $userId ?? auth()->id(),
                'company_id' => $fiscalYear?->company_id ?? 1,
            ]);

            // 1. السطر المدين: الكاش المستلم في صندوق الكاشير
            if ($patientShare > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $cashDrawer->id,
                    'debit' => $patientShare,
                    'credit' => 0.00,
                    'description' => "مقبوضات كاش من المريض ({$patientName}) - وصل: {$receiptNum}",
                    'patient_id' => $payment->patient_id,
                ]);
            }

            // 2. السطر المدين: حصة المطالبة الآجلة على الضمان أو الداخلية مع رقم المطالبة والوجبة
            if ($insuranceShare > 0 && $receivableAcc) {
                $payment->ensureClaimAssigned();
                $payment->loadMissing('claimBatch');
                $claimSuffix = $payment->claim_number
                    ? ' | مطالبة: '.$payment->claim_number.($payment->claimBatch ? ' | وجبة: '.$payment->claimBatch->batch_number : '')
                    : '';

                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $receivableAcc->id,
                    'debit' => $insuranceShare,
                    'credit' => 0.00,
                    'description' => "مطالبة آجلة على الجهة الضامنة للمريض ({$patientName}) - وصل: {$receiptNum}{$claimSuffix}",
                    'patient_id' => $payment->patient_id,
                ]);
            }

            // 3. السطر الدائن: إقفال في حساب مقبوضات المرضى الوسيط (2326111) دائماً (المرحلة الأولى الموحدة)
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $clearingAcc->id,
                'debit' => 0.00,
                'credit' => $totalAmount,
                'description' => "قيد وسيط أمانات ومقبوضات المريض ({$patientName}) - وصل: {$receiptNum}",
                'patient_id' => $payment->patient_id,
            ]);

            // 3-ب. المرحلة الثانية التلقائية: تحويل البنود المربوطة من الوسيط (2326111) إلى حساباتها في الشجرة فوراً
            $this->postClearingTransferForPayment($payment, $entry, $clearingAcc, $totalAmount, $userId);

            // 4. مزامنة دفتر الخزينة المساعد (FinancialTransaction) تلقائياً للمقبوضات النقدية الفعلية
            $actualCashCollected = (float) $payment->amount;
            if ($actualCashCollected > 0 && ! $payment->appointment_id) {
                FinancialTransaction::updateOrCreate(
                    [
                        'related_type' => Payment::class,
                        'related_id' => $payment->id,
                        'transaction_type' => 'hospital_revenue',
                    ],
                    [
                        'voucher_type' => 'inflow',
                        'category' => $payment->payment_type ?: 'general_income',
                        'voucher_number' => $receiptNum,
                        'amount' => $actualCashCollected,
                        'currency' => 'IQD',
                        'payment_method' => $payment->payment_method ?: 'cash',
                        'description' => 'مقبوضات '.(Payment::PAYMENT_TYPES[$payment->payment_type] ?? 'خدمات').' إيصال رقم '.$receiptNum,
                        'notes' => $payment->description,
                        'performed_by_id' => $userId ?? $payment->cashier_id ?? auth()->id(),
                        'performed_at' => $carbonDate,
                    ]
                );
            }

            return $entry;
        });
    }

    /**
     * المرحلة الثانية: ترحيل قيد التحويل التلقائي من الوسيط (2326111) إلى حسابات الإيرادات المربوطة وأمانات الأطباء
     */
    public function postClearingTransferForPayment(
        Payment $payment,
        JournalEntry $receiptEntry,
        Account $clearingAcc,
        float $totalAmount,
        ?int $userId = null
    ): ?JournalEntry {
        $alreadyCleared = JournalEntry::whereIn('reference_type', ['ClearingTransfer', 'ClearingReclassification'])
            ->where('reference_id', $payment->id)
            ->where('status', 'posted')
            ->exists();

        if ($alreadyCleared) {
            return null;
        }

        $companyId = $receiptEntry->company_id ?? 1;
        $creditLines = app(HospitalRevenueCatalogService::class)
            ->decomposePaymentToCreditLines($payment, $totalAmount, $companyId);

        $targetLines = array_values(array_filter(
            $creditLines,
            fn ($line) => (int) $line['account_id'] !== (int) $clearingAcc->id && (float) ($line['amount'] ?? 0) > 0
        ));

        if (empty($targetLines)) {
            return null;
        }

        $transferTotal = round(array_sum(array_column($targetLines, 'amount')), 2);
        if ($transferTotal <= 0) {
            return null;
        }

        $receiptNum = $payment->receipt_number ?? "REC-{$payment->id}";
        $patientName = $payment->patient?->name ?? 'غير محدد';

        $transferEntry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => $receiptEntry->date,
            'fiscal_year_id' => $receiptEntry->fiscal_year_id,
            'fiscal_period_id' => $receiptEntry->fiscal_period_id,
            'reference_type' => 'ClearingTransfer',
            'reference_id' => $payment->id,
            'description' => "تحويل وتوزيع إيرادات من الوسيط 2326111 - وصل ({$receiptNum}) - المريض: {$patientName}",
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $userId ?? auth()->id(),
            'company_id' => $companyId,
        ]);

        // الطرف المدين: تخفيض/إقفال الوسيط 2326111 بمقدار البنود الموزعة فقط
        JournalEntryLine::create([
            'journal_entry_id' => $transferEntry->id,
            'account_id' => $clearingAcc->id,
            'debit' => $transferTotal,
            'credit' => 0.00,
            'description' => "توزيع من حساب مقبوضات المرضى الوسيط - وصل: {$receiptNum}",
            'patient_id' => $payment->patient_id,
        ]);

        // الأطراف الدائنة: كل خدمة لحسابها المربوط + حصة الطبيب
        foreach ($targetLines as $tLine) {
            JournalEntryLine::create([
                'journal_entry_id' => $transferEntry->id,
                'account_id' => $tLine['account_id'],
                'cost_center_id' => $tLine['cost_center_id'],
                'doctor_id' => $tLine['doctor_id'],
                'debit' => 0.00,
                'credit' => $tLine['amount'],
                'description' => $tLine['description'],
                'patient_id' => $payment->patient_id,
            ]);

            if (Schema::hasTable('acc_clearing_sync_items')) {
                ClearingSyncItem::create([
                    'company_id' => $companyId,
                    'journal_entry_id' => $transferEntry->id,
                    'payment_id' => $payment->id,
                    'account_id' => $tLine['account_id'],
                    'cost_center_id' => $tLine['cost_center_id'],
                    'doctor_id' => $tLine['doctor_id'],
                    'amount' => $tLine['amount'],
                ]);
            }
        }

        return $transferEntry;
    }

    /**
     * توليد قيد تسوية عكسي (Reversal Entry) ومزامنة الخزينة عند إبطال الوصل أو إعادة فتحه للتصحيح (Rebill / Full Void)
     */
    public function reversePaymentReceipt(Payment $payment, string $voidType = 'rebill', string $reason = '', ?int $userId = null): ?JournalEntry
    {
        return DB::transaction(function () use ($payment, $voidType, $reason, $userId) {
            $oldReceipt = $payment->original_receipt_number ?: ($payment->receipt_number ?: "#{$payment->id}");

            // 1. معالجة حركة الخزينة المساعدة وإيرادات الاستشارية لمنع التضخم أو التكرار
            if ($voidType === 'rebill') {
                FinancialTransaction::where('related_type', Payment::class)
                    ->where('related_id', $payment->id)
                    ->delete();
                ConsultationRevenue::where('payment_id', $payment->id)->delete();
            } else {
                ConsultationRevenue::where('payment_id', $payment->id)->delete();
                $refundCash = abs((float) $payment->amount);
                if ($refundCash > 0) {
                    FinancialTransaction::updateOrCreate(
                        [
                            'related_type' => Payment::class,
                            'related_id' => $payment->id,
                            'transaction_type' => 'expense',
                        ],
                        [
                            'voucher_type' => 'outflow',
                            'category' => 'refund',
                            'voucher_number' => 'VOID-'.$oldReceipt,
                            'amount' => $refundCash,
                            'currency' => 'IQD',
                            'payment_method' => (! empty($payment->payment_method) && $payment->payment_method !== 'pending') ? $payment->payment_method : 'cash',
                            'description' => "استرداد وإبطال الوصل رقم ({$oldReceipt})".($reason ? " - السبب: {$reason}" : ''),
                            'notes' => $reason ?: 'إبطال واسترداد نقدي كامل للوصل',
                            'performed_by_id' => $userId ?? auth()->id(),
                            'performed_at' => now(),
                        ]
                    );
                }
            }

            // 2. البحث عن قيد القبض الأصلي وقيد التحويل من الوسيط (إن وجد) لعكسهما معاً بدقة تامة
            $originalEntries = JournalEntry::with('lines')
                ->whereIn('reference_type', [Payment::class, 'ClearingTransfer', 'ClearingReclassification'])
                ->where('reference_id', $payment->id)
                ->where('status', 'posted')
                ->where('description', 'not like', 'قيد عكسي%')
                ->get();

            if ($originalEntries->isEmpty()) {
                return null;
            }

            $now = Carbon::now();
            $fiscalYear = FiscalYear::where('start_date', '<=', $now->toDateString())
                ->where('end_date', '>=', $now->toDateString())
                ->first() ?? FiscalYear::first();

            $fiscalPeriod = FiscalPeriod::where('fiscal_year_id', $fiscalYear?->id)
                ->where('start_date', '<=', $now->toDateString())
                ->where('end_date', '>=', $now->toDateString())
                ->first() ?? FiscalPeriod::first();

            $lastReversalEntry = null;
            $actionLabel = $voidType === 'rebill' ? 'إعادة فتح وتصحيح (Rebill)' : 'إبطال واسترداد مالي';

            foreach ($originalEntries as $origEntry) {
                // منع عكس نفس القيد مرتين إذا أعيد فتحه أكثر من مرة قبل إنشاء قيد جديد
                $alreadyReversed = JournalEntry::where('reference_type', JournalEntry::class)
                    ->where('reference_id', $origEntry->id)
                    ->exists();
                if ($alreadyReversed) {
                    continue;
                }

                $revEntry = JournalEntry::create([
                    'entry_number' => JournalEntry::generateEntryNumber(),
                    'date' => $now->toDateString(),
                    'fiscal_year_id' => $fiscalYear?->id ?? $origEntry->fiscal_year_id,
                    'fiscal_period_id' => $fiscalPeriod?->id ?? $origEntry->fiscal_period_id,
                    'reference_type' => JournalEntry::class,
                    'reference_id' => $origEntry->id,
                    'description' => "قيد عكسي لإلغاء القيد ({$origEntry->entry_number}) للوصل ({$oldReceipt}) - {$actionLabel}".($reason ? " - السبب: {$reason}" : ''),
                    'status' => 'posted',
                    'posted_at' => $now,
                    'posted_by' => $userId ?? auth()->id(),
                    'company_id' => $origEntry->company_id ?? 1,
                ]);

                foreach ($origEntry->lines as $line) {
                    JournalEntryLine::create([
                        'journal_entry_id' => $revEntry->id,
                        'account_id' => $line->account_id,
                        'cost_center_id' => $line->cost_center_id,
                        'debit' => (float) $line->credit,
                        'credit' => (float) $line->debit,
                        'description' => "عكس بند القيد ({$origEntry->entry_number}) - وصل ({$oldReceipt})",
                        'patient_id' => $line->patient_id,
                        'doctor_id' => $line->doctor_id,
                    ]);
                }

                $lastReversalEntry = $revEntry;
            }

            // عكس بنود المزامنة المجمعة (ClearingSyncBatch) الخاصة بهذا الوصل فقط دون المساس ببقية وصولات الدفعة
            if (Schema::hasTable('acc_clearing_sync_items')) {
                $batchItems = ClearingSyncItem::with('journalEntry')
                    ->where('payment_id', $payment->id)
                    ->whereHas('journalEntry', fn ($q) => $q->where('reference_type', 'ClearingSyncBatch')->where('status', 'posted'))
                    ->get();

                $alreadyBatchRev = JournalEntry::where('reference_type', 'ClearingBatchItemReversal')
                    ->where('reference_id', $payment->id)
                    ->exists();

                if ($batchItems->isNotEmpty() && ! $alreadyBatchRev) {
                    $clearingAcc = $this->resolveClearingAccount();
                    $batchTotal = round((float) $batchItems->sum('amount'), 2);
                    if ($batchTotal > 0) {
                        $batchRevEntry = JournalEntry::create([
                            'entry_number' => JournalEntry::generateEntryNumber(),
                            'date' => $now->toDateString(),
                            'fiscal_year_id' => $fiscalYear?->id,
                            'fiscal_period_id' => $fiscalPeriod?->id,
                            'reference_type' => 'ClearingBatchItemReversal',
                            'reference_id' => $payment->id,
                            'description' => "قيد عكسي لبنود مزامنة سابقة للوصل ({$oldReceipt}) - {$actionLabel}",
                            'status' => 'posted',
                            'posted_at' => $now,
                            'posted_by' => $userId ?? auth()->id(),
                            'company_id' => $batchItems->first()->company_id ?? 1,
                        ]);

                        foreach ($batchItems as $bi) {
                            JournalEntryLine::create([
                                'journal_entry_id' => $batchRevEntry->id,
                                'account_id' => $bi->account_id,
                                'cost_center_id' => $bi->cost_center_id,
                                'doctor_id' => $bi->doctor_id,
                                'debit' => (float) $bi->amount,
                                'credit' => 0.00,
                                'description' => "عكس بند مزامنة - وصل ({$oldReceipt})",
                                'patient_id' => $payment->patient_id,
                            ]);
                        }

                        JournalEntryLine::create([
                            'journal_entry_id' => $batchRevEntry->id,
                            'account_id' => $clearingAcc->id,
                            'debit' => 0.00,
                            'credit' => $batchTotal,
                            'description' => "إعادة تسوية الوسيط 2326111 بعد إبطال الوصل ({$oldReceipt})",
                            'patient_id' => $payment->patient_id,
                        ]);

                        $lastReversalEntry = $batchRevEntry;
                    }
                }
            }

            return $lastReversalEntry;
        });
    }

    /**
     * توليد قيد استرجاع مالي نظامي متوازن ومزامنة حركة الخزينة لوصولات الاسترجاع السالبة (Refund Vouchers)
     */
    public function recordRefundVoucher(Payment $refundPayment, ?int $userId = null): ?JournalEntry
    {
        return DB::transaction(function () use ($refundPayment, $userId) {
            $refundCash = abs((float) $refundPayment->amount);
            $cancelledClaim = abs((float) ($refundPayment->insurance_share ?? 0));
            $paymentDate = $refundPayment->paid_at ? Carbon::parse($refundPayment->paid_at) : Carbon::now();
            $receiptNum = $refundPayment->receipt_number ?? "REF-{$refundPayment->id}";

            // 1. ضمان مزامنة دفتر الخزينة المساعد كصادر استرجاع
            if ($refundCash > 0) {
                FinancialTransaction::updateOrCreate(
                    [
                        'related_type' => Payment::class,
                        'related_id' => $refundPayment->id,
                    ],
                    [
                        'voucher_type' => 'outflow',
                        'transaction_type' => 'expense',
                        'category' => 'refund',
                        'voucher_number' => $receiptNum,
                        'amount' => $refundCash,
                        'currency' => 'IQD',
                        'payment_method' => $refundPayment->payment_method ?: 'cash',
                        'description' => 'استرجاع مقبوضات '.(Payment::PAYMENT_TYPES[$refundPayment->payment_type] ?? 'خدمات').' إيصال رقم '.$receiptNum,
                        'notes' => $refundPayment->description ?: 'سند صرف استرجاع نقدي',
                        'performed_by_id' => $userId ?? $refundPayment->cashier_id ?? auth()->id(),
                        'performed_at' => $paymentDate,
                    ]
                );
            }

            // 2. فحص توفر حسابات شجرة الحسابات لتوليد قيد الاسترجاع المزدوج المتوازن
            $clearingAcc = Account::where('code', '2326111')->first();
            if (! $clearingAcc) {
                return null;
            }

            $insuranceType = strtolower((string) $refundPayment->insurance_type);
            $cashCode = in_array($insuranceType, ['health_insurance', 'hi'])
                ? '134112'
                : (in_array($insuranceType, ['moi', 'police']) ? '134113' : '134111');
            $cashDrawer = Account::where('code', $cashCode)->first() ?? Account::where('code', '134111')->first();

            if (! $cashDrawer && $refundCash > 0) {
                return null;
            }

            $receivableAcc = $this->resolveReceivableAccount($refundPayment->insurance_type);
            $effectiveClaimReversal = ($cancelledClaim > 0 && $receivableAcc) ? $cancelledClaim : 0.0;
            $totalDebitClearing = $refundCash + $effectiveClaimReversal;

            if ($totalDebitClearing <= 0) {
                return null;
            }

            $fiscalYear = FiscalYear::where('start_date', '<=', $paymentDate->toDateString())
                ->where('end_date', '>=', $paymentDate->toDateString())
                ->first() ?? FiscalYear::first();

            $fiscalPeriod = FiscalPeriod::where('fiscal_year_id', $fiscalYear?->id)
                ->where('start_date', '<=', $paymentDate->toDateString())
                ->where('end_date', '>=', $paymentDate->toDateString())
                ->first() ?? FiscalPeriod::first();

            $patientName = $refundPayment->patient?->name ?? 'غير محدد';

            $entry = JournalEntry::create([
                'entry_number' => JournalEntry::generateEntryNumber(),
                'date' => $paymentDate->toDateString(),
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $fiscalPeriod?->id,
                'reference_type' => Payment::class,
                'reference_id' => $refundPayment->id,
                'description' => "سند قيد استرجاع مالي - وصل رقم ({$receiptNum}) - المريض: {$patientName}",
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $userId ?? $refundPayment->cashier_id ?? auth()->id(),
                'company_id' => $fiscalYear?->company_id ?? 1,
            ]);

            // الطرف المدين: عكس وتخفيض حساب مقبوضات المرضى الوسيط (2326111) (تطابق تام مع قيد القبض الأول)
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $clearingAcc->id,
                'debit' => $totalDebitClearing,
                'credit' => 0.00,
                'description' => "عكس أمانات ومقبوضات المريض ({$patientName}) للاسترجاع - وصل: {$receiptNum}",
                'patient_id' => $refundPayment->patient_id,
            ]);

            // الطرف الدائن (1): خروج النقدية المعادة للمريض من الصندوق
            if ($refundCash > 0 && $cashDrawer) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $cashDrawer->id,
                    'debit' => 0.00,
                    'credit' => $refundCash,
                    'description' => "صرف استرجاع نقدي للمريض ({$patientName}) من الصندوق - وصل: {$receiptNum}",
                    'patient_id' => $refundPayment->patient_id,
                ]);
            }

            // الطرف الدائن (2): إلغاء وتخفيض الذمة المدينة على الجهة الضامنة إن وجدت
            if ($effectiveClaimReversal > 0 && $receivableAcc) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $receivableAcc->id,
                    'debit' => 0.00,
                    'credit' => $effectiveClaimReversal,
                    'description' => "إلغاء مطالبة الجهة الضامنة للمريض ({$patientName}) بعد الاسترجاع - وصل: {$receiptNum}",
                    'patient_id' => $refundPayment->patient_id,
                ]);
            }

            // إذا كان للوصل الأصلي قيد تحويل من الوسيط (ClearingTransfer)، نعكس حصته النسبية حتى يبقى الوسيط 2326111 متوازناً
            $origPayment = ! empty($refundPayment->original_receipt_number)
                ? Payment::where('receipt_number', $refundPayment->original_receipt_number)->first()
                : null;

            if ($origPayment) {
                $origReceiptEntry = JournalEntry::with('lines')
                    ->where('reference_type', Payment::class)
                    ->where('reference_id', $origPayment->id)
                    ->where('status', 'posted')
                    ->where('description', 'not like', 'قيد عكسي%')
                    ->latest('id')
                    ->first();

                $transferEntries = JournalEntry::with('lines')
                    ->whereIn('reference_type', ['ClearingTransfer', 'ClearingReclassification'])
                    ->where('reference_id', $origPayment->id)
                    ->where('status', 'posted')
                    ->get();

                $transferCreditLines = $transferEntries->flatMap(fn ($te) => $te->lines->where('credit', '>', 0))->values();
                $trackedEntryIds = $transferEntries->pluck('id')->all();

                if (Schema::hasTable('acc_clearing_sync_items')) {
                    $batchSyncItems = ClearingSyncItem::where('payment_id', $origPayment->id)
                        ->whereNotIn('journal_entry_id', $trackedEntryIds)
                        ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
                        ->get();

                    foreach ($batchSyncItems as $bsi) {
                        $transferCreditLines->push((object) [
                            'account_id' => $bsi->account_id,
                            'cost_center_id' => $bsi->cost_center_id,
                            'doctor_id' => $bsi->doctor_id,
                            'credit' => (float) $bsi->amount,
                        ]);
                    }
                }

                $origReceiptTotal = $origReceiptEntry ? (float) $origReceiptEntry->lines->sum('credit') : (float) ($origPayment->amount + $origPayment->insurance_share);

                if ($transferCreditLines->isNotEmpty() && $origReceiptTotal > 0) {
                    $ratio = min(1.0, $totalDebitClearing / $origReceiptTotal);
                    $transferReversalTotal = round((float) $transferCreditLines->sum('credit') * $ratio, 2);

                    if ($transferReversalTotal > 0) {
                        $adjEntry = JournalEntry::create([
                            'entry_number' => JournalEntry::generateEntryNumber(),
                            'date' => $paymentDate->toDateString(),
                            'fiscal_year_id' => $fiscalYear?->id,
                            'fiscal_period_id' => $fiscalPeriod?->id,
                            'reference_type' => 'ClearingTransferReversal',
                            'reference_id' => $refundPayment->id,
                            'description' => "عكس نسبي لتحويل الإيرادات من الوسيط - استرجاع وصل ({$receiptNum})",
                            'status' => 'posted',
                            'posted_at' => now(),
                            'posted_by' => $userId ?? $refundPayment->cashier_id ?? auth()->id(),
                            'company_id' => $fiscalYear?->company_id ?? 1,
                        ]);

                        $allocated = 0.0;
                        $debits = [];
                        $largestIdx = 0;
                        $largestAmt = -1.0;

                        foreach ($transferCreditLines as $idx => $tLine) {
                            $portion = round((float) $tLine->credit * $ratio, 2);
                            $debits[$idx] = [
                                'account_id' => $tLine->account_id,
                                'cost_center_id' => $tLine->cost_center_id,
                                'doctor_id' => $tLine->doctor_id,
                                'amount' => $portion,
                            ];
                            $allocated = round($allocated + $portion, 2);
                            if ($portion > $largestAmt) {
                                $largestAmt = $portion;
                                $largestIdx = $idx;
                            }
                        }

                        $diff = round($transferReversalTotal - $allocated, 2);
                        if ($diff != 0.0 && isset($debits[$largestIdx])) {
                            $debits[$largestIdx]['amount'] = round($debits[$largestIdx]['amount'] + $diff, 2);
                        }

                        foreach ($debits as $dLine) {
                            if ($dLine['amount'] <= 0) {
                                continue;
                            }
                            JournalEntryLine::create([
                                'journal_entry_id' => $adjEntry->id,
                                'account_id' => $dLine['account_id'],
                                'cost_center_id' => $dLine['cost_center_id'],
                                'doctor_id' => $dLine['doctor_id'],
                                'debit' => $dLine['amount'],
                                'credit' => 0.00,
                                'description' => "تخفيض إيراد/أمانة بعد الاسترجاع - وصل: {$receiptNum}",
                                'patient_id' => $refundPayment->patient_id,
                            ]);
                        }

                        JournalEntryLine::create([
                            'journal_entry_id' => $adjEntry->id,
                            'account_id' => $clearingAcc->id,
                            'debit' => 0.00,
                            'credit' => $transferReversalTotal,
                            'description' => "إعادة تسوية الوسيط 2326111 بعد الاسترجاع - وصل: {$receiptNum}",
                            'patient_id' => $refundPayment->patient_id,
                        ]);
                    }
                }
            }

            return $entry;
        });
    }

    /**
     * توليد قيد استهلاك وصرف مواد طبية من المخزن الفرعي (3263)
     */
    public function recordMaterialConsumption(
        int $locationId,
        float $totalCost,
        ?int $surgeryId = null,
        ?int $patientId = null,
        string $description = ''
    ): JournalEntry {
        return DB::transaction(function () use ($locationId, $totalCost, $patientId, $description) {
            $location = Location::find($locationId);
            $costCenterId = $location?->cost_center_id;

            $medicalExpenseAcc = Account::where('code', '3263')->firstOrFail();
            $inventoryAcc = Account::where('code', '131')->first()
                ?? Account::where('code', 'LIKE', '131%')->where('is_postable', true)->firstOrFail();

            $carbonDate = now();
            $fiscalYear = FiscalYear::first();
            $fiscalPeriod = FiscalPeriod::first();

            $entry = JournalEntry::create([
                'entry_number' => JournalEntry::generateEntryNumber(),
                'date' => $carbonDate->toDateString(),
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $fiscalPeriod?->id,
                'reference_type' => Location::class,
                'reference_id' => $locationId,
                'description' => $description ?: 'صرف مواد ومستلزمات طبية من: '.($location?->name ?? 'مخزن فرعي'),
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => auth()->id(),
                'company_id' => 1,
            ]);

            // المدين: حساب مصروفات المواد الطبية مع مركز الكلفة
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $medicalExpenseAcc->id,
                'cost_center_id' => $costCenterId,
                'debit' => $totalCost,
                'credit' => 0.00,
                'description' => 'مصروف مواد طبية مستهلكة - '.($location?->name ?? ''),
                'patient_id' => $patientId,
            ]);

            // الدائن: حساب المخزون (تخفيض الرصيد)
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $inventoryAcc->id,
                'debit' => 0.00,
                'credit' => $totalCost,
                'description' => 'صرف من رصيد مخزون الأدوية والمستلزمات الطبية',
                'patient_id' => $patientId,
            ]);

            return $entry;
        });
    }

    /**
     * توليد قيد فاتورة شراء وتوريد مستلزمات من مورد / شركة قطاع خاص (232142)
     */
    public function recordSupplierInvoice(
        int $supplierId,
        string $invoiceNumber,
        float $totalAmount,
        string $receivedDate,
        string $notes = ''
    ): JournalEntry {
        return DB::transaction(function () use ($supplierId, $invoiceNumber, $totalAmount, $receivedDate, $notes) {
            $supplier = Supplier::findOrFail($supplierId);
            $supplierAcc = $this->resolveSupplierPayableAccount();
            $inventoryAcc = Account::where('code', '131')->first()
                ?? Account::where('code', 'LIKE', '131%')->where('is_postable', true)->firstOrFail();

            $carbonDate = Carbon::parse($receivedDate);
            $fiscalYear = FiscalYear::first();
            $fiscalPeriod = FiscalPeriod::first();

            $entry = JournalEntry::create([
                'entry_number' => JournalEntry::generateEntryNumber(),
                'date' => $carbonDate->toDateString(),
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $fiscalPeriod?->id,
                'reference_type' => Supplier::class,
                'reference_id' => $supplierId,
                'description' => "فاتورة توريد مواد طبية رقم ({$invoiceNumber}) - المورد: {$supplier->name}",
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => auth()->id(),
                'company_id' => 1,
            ]);

            // المدين: حساب المخزون (زيادة البضاعة بالمخزن)
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $inventoryAcc->id,
                'debit' => $totalAmount,
                'credit' => 0.00,
                'description' => "توريد مخزني بموجب فاتورة ({$invoiceNumber}) - {$notes}",
            ]);

            // الدائن: حساب المورد قطاع خاص (23214)
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $supplierAcc->id,
                'debit' => 0.00,
                'credit' => $totalAmount,
                'description' => "استحقاق المورد ({$supplier->name}) بموجب فاتورة ({$invoiceNumber})",
            ]);

            return $entry;
        });
    }

    /**
     * توليد قيد تصفية ومحاسبة العملية الجراحية وتوزيع الإيرادات واستحقاقات الأطباء
     */
    public function postSurgerySettlementEntry(\App\Models\SurgerySettlement $settlement, ?int $userId = null): JournalEntry
    {
        return DB::transaction(function () use ($settlement, $userId) {
            $settlement->loadMissing([
                'surgery.patient',
                'surgery.doctor.user',
                'surgery.anesthesiologist.user',
                'surgery.labTests',
                'surgery.radiologyTests',
                'additionalOperation.surgicalOperation',
                'extraService.service',
                'surgeon.user',
                'anesthesiologist.user',
            ]);

            $surgery = $settlement->surgery;
            $patient = $surgery->patient;
            $patientName = $patient?->name ?? 'غير محدد';

            $carbonDate = $settlement->settled_at ?? now();
            $fiscalYear = FiscalYear::first();
            $fiscalPeriod = FiscalPeriod::first();

            // الحسابات الرئيسية (اختيار الحسابات الفرعية القابلة للترحيل مع بدائل آمنة)
            $clearingAcc = $this->resolveClearingAccount(); // 2326111
            $doctorAcc = $this->resolveDoctorPayableAccount(); // 232141 دائنو الأطباء والكوادر الطبية
            $orRevenueAcc = $surgery->resolveOrRevenueAccount() ?? $clearingAcc; // 4312111 أو حساب الصالة المخصص
            $deviceRevenueAcc = Account::where('code', '4312112')->first() ?? $orRevenueAcc; // 4312112
            $labRevenueAcc = Account::where('code', '4312121')->where('is_postable', true)->first()
                ?? Account::where('code', '431212')->where('is_postable', true)->first()
                ?? Account::where('code', '4312121')->first()
                ?? Account::where('code', '431212')->first()
                ?? $orRevenueAcc;
            $radRevenueAcc = Account::where('code', '4312131')->where('is_postable', true)->first()
                ?? Account::where('code', '431213')->where('is_postable', true)->first()
                ?? Account::where('code', '4312131')->first()
                ?? Account::where('code', '431213')->first()
                ?? $orRevenueAcc;
            $consumablesAcc = Account::where('code', '3263')->where('is_postable', true)->first()
                ?? Account::where('code', '3263')->first()
                ?? $orRevenueAcc;
            $roomRevenueAcc = Account::where('code', '4312141')->where('is_postable', true)->first()
                ?? Account::where('code', '431214')->where('is_postable', true)->first()
                ?? Account::where('code', '4312141')->first()
                ?? Account::where('code', '431214')->first()
                ?? $orRevenueAcc;
            $otherRevenueAcc = Account::where('code', '431218')->first() ?? $orRevenueAcc;

            $extraServiceHospitalAcc = $otherRevenueAcc;
            $extraServiceCostCenterId = null;
            if ($settlement->extraService) {
                $hes = $settlement->extraService->service;
                $revMap = RevenueMapping::resolveFor(
                    'extra_service',
                    $hes ? trim((string) ($hes->category ?: 'general')) : 'general',
                    $hes ? (string) $hes->id : null
                );
                if ($revMap && $revMap->account) {
                    $extraServiceHospitalAcc = $revMap->account;
                }
                $extraServiceCostCenterId = $revMap?->cost_center_id;
            }

            $dist = $settlement->getNormalizedDistribution();
            $totalAmount = (float) $dist['total_amount'];

            if ($settlement->extraService) {
                $surgeonDisplayName = $settlement->surgeon?->user?->name
                    ?? $settlement->surgeon?->name
                    ?? 'الطبيب المسؤول';
                $anesthDisplayName = $settlement->anesthesiologist?->user?->name
                    ?? $settlement->anesthesiologist?->name
                    ?? 'طبيب التخدير';
                $extraTitle = $settlement->extraService->name ?: ($settlement->extraService->service?->name ?? 'خدمة متفرقة');
                $opLabel = "خدمة: {$extraTitle} (شيت منفصل للعملية #{$surgery->id})";
            } else {
                $surgeonDisplayName = $settlement->surgeon?->user?->name
                    ?? $settlement->surgeon?->name
                    ?? $surgery->doctor?->user?->name
                    ?? $surgery->surgeon_name
                    ?? 'الجراح';
                $anesthDisplayName = $settlement->anesthesiologist?->user?->name
                    ?? $settlement->anesthesiologist?->name
                    ?? $surgery->anesthesiologist?->user?->name
                    ?? 'طبيب التخدير';

                $opLabel = $settlement->additionalOperation?->surgicalOperation?->name
                    ? ($settlement->additionalOperation->surgicalOperation->name." (عملية إضافية ضمن #{$surgery->id})")
                    : ($surgery->surgery_type." (#{$surgery->id})");
            }

            $entry = JournalEntry::create([
                'entry_number' => JournalEntry::generateEntryNumber(),
                'date' => $carbonDate->toDateString(),
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $fiscalPeriod?->id,
                'reference_type' => \App\Models\SurgerySettlement::class,
                'reference_id' => $settlement->id,
                'description' => "شيت تصفية ومحاسبة العملية الجراحية: {$opLabel} - المريض: {$patientName} - الجراح: {$surgeonDisplayName}",
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $userId ?? auth()->id(),
                'company_id' => 1,
            ]);

            $orCostCenterId = $surgery->resolveOrCostCenter()?->id;
            $deviceCostCenterId = \App\Models\Accounting\CostCenter::where('code', '113')->value('id') ?? $orCostCenterId;
            $roomCostCenterId = \App\Models\Accounting\CostCenter::where('code', '12')->orWhere('code', '121')->value('id');
            $labCostCenterId = \App\Models\Accounting\CostCenter::where('code', '21')->value('id') ?? $orCostCenterId;
            $radCostCenterId = \App\Models\Accounting\CostCenter::where('code', '22')->value('id') ?? $orCostCenterId;

            // 1. المدين: إقفال حساب مقبوضات المرضى الوسيط (2326111)
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $clearingAcc->id,
                'cost_center_id' => $orCostCenterId,
                'debit' => $totalAmount,
                'credit' => 0.00,
                'description' => "إقفال وسيط المقبوضات لشيت تصفية العملية #{$surgery->id} للمريض ({$patientName})",
                'patient_id' => $surgery->patient_id,
            ]);

            $totalCreditAllocated = 0.0;
            $lastCreditLine = null;

            // 2. الدائن: حصة الجراح (23214)
            if ($dist['surgeon_share'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['surgeon_share'],
                    'description' => "أتعاب الجراح ({$surgeonDisplayName}) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                    'doctor_id' => $settlement->surgeon_id ?? $surgery->doctor_id,
                ]);
                $totalCreditAllocated += (float) $dist['surgeon_share'];

                // تحديث الحساب المالي للطبيب إن وجد
                if ($settlement->surgeon_id) {
                    $docFin = \App\Models\DoctorFinancialAccount::firstOrCreate(
                        ['doctor_id' => $settlement->surgeon_id],
                        ['balance' => 0, 'total_earned' => 0, 'total_paid' => 0]
                    );
                    $docFin->increment('balance', $dist['surgeon_share']);
                    $docFin->increment('total_earned', $dist['surgeon_share']);
                }
            }

            // 3. الدائن: حصة طبيب التخدير (23214)
            if ($dist['anesthesiologist_share'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['anesthesiologist_share'],
                    'description' => "أتعاب طبيب التخدير ({$anesthDisplayName}) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                    'doctor_id' => $settlement->anesthesiologist_id,
                ]);
                $totalCreditAllocated += (float) $dist['anesthesiologist_share'];

                if ($settlement->anesthesiologist_id) {
                    $docFin = \App\Models\DoctorFinancialAccount::firstOrCreate(
                        ['doctor_id' => $settlement->anesthesiologist_id],
                        ['balance' => 0, 'total_earned' => 0, 'total_paid' => 0]
                    );
                    $docFin->increment('balance', $dist['anesthesiologist_share']);
                    $docFin->increment('total_earned', $dist['anesthesiologist_share']);
                }
            }

            // 4. الدائن: حصة مساعد الجراح
            if ($dist['surgical_assistant_share'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['surgical_assistant_share'],
                    'description' => "أتعاب مساعد الجراح ({$settlement->surgical_assistant_name}) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['surgical_assistant_share'];
            }

            // 5. الدائن: حصة مساعد التخدير
            if ($dist['anesthesia_assistant_share'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['anesthesia_assistant_share'],
                    'description' => "أتعاب مساعد التخدير ({$settlement->anesthesia_assistant_name}) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['anesthesia_assistant_share'];
            }

            // 5.1 الدائن: حصة معين الصالة / القابلة
            if ($dist['theater_attendant_share'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['theater_attendant_share'],
                    'description' => "أتعاب معين الصالة / القابلة ({$settlement->theater_attendant_name}) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['theater_attendant_share'];
            }

            // 5.2 الدائن: الأطباء والمساعدون الإضافيون المضافون عبر زر (+) بالشيت
            $roleLabels = [
                'surgeon' => 'جراح إضافي',
                'anesthesiologist' => 'طبيب تخدير إضافي',
                'surgical_assistant' => 'مساعد جراح إضافي',
                'anesthesia_assistant' => 'مساعد تخدير إضافي',
                'theater_attendant' => 'معين صالة / قابلة إضافية',
            ];
            foreach ($dist['extra_staff'] ?? [] as $staffItem) {
                $staffAmount = (float) ($staffItem['amount'] ?? 0);
                if ($staffAmount <= 0) {
                    continue;
                }
                $roleTitle = $roleLabels[$staffItem['role'] ?? 'surgeon'] ?? 'كادر طبي إضافي';
                $staffName = ($staffItem['name'] ?? '') !== '' ? $staffItem['name'] : $roleTitle;
                $staffNote = trim((string) ($staffItem['note'] ?? ''));
                $staffDocId = ! empty($staffItem['doctor_id']) ? (int) $staffItem['doctor_id'] : null;

                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $staffAmount,
                    'description' => "أتعاب {$roleTitle} ({$staffName})".($staffNote !== '' ? " - {$staffNote}" : '')." عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                    'doctor_id' => $staffDocId,
                ]);
                $totalCreditAllocated += $staffAmount;

                if ($staffDocId) {
                    $docFin = \App\Models\DoctorFinancialAccount::firstOrCreate(
                        ['doctor_id' => $staffDocId],
                        ['balance' => 0, 'total_earned' => 0, 'total_paid' => 0]
                    );
                    $docFin->increment('balance', $staffAmount);
                    $docFin->increment('total_earned', $staffAmount);
                }
            }

            // 6. الدائن: إيراد الأجهزة الطبية التخصصية (4312112)
            if ($dist['devices_cost'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $deviceRevenueAcc->id,
                    'cost_center_id' => $deviceCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['devices_cost'],
                    'description' => "إيراد استخدام أجهزة طبية تخصصية (ناظور / PCA / TAP Block) - عملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['devices_cost'];
            }

            // 6.1 الدائن: إيراد المختبر المركزي (4312121)
            if ($dist['lab_cost_share'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $labRevenueAcc->id,
                    'cost_center_id' => $labCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['lab_cost_share'],
                    'description' => "إيراد التحاليل والفحوصات المخبرية ضمن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['lab_cost_share'];
            }

            // 6.2 الدائن: إيراد الأشعة والسونار (4312131)
            if ($dist['radiology_cost_share'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $radRevenueAcc->id,
                    'cost_center_id' => $radCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['radiology_cost_share'],
                    'description' => "إيراد الفحوصات الإشعاعية والسونار ضمن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['radiology_cost_share'];
            }

            // 6.3 الدائن: استرداد كلفة المواد والمستلزمات الطبية المستهلكة (3263)
            if ($dist['consumables_cost'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $consumablesAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['consumables_cost'],
                    'description' => "استرداد كلفة المواد والمستلزمات الطبية المستهلكة للعملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['consumables_cost'];
            }

            // 7. الدائن: إيراد الغرفة والإقامة (4312141)
            if ($dist['room_fee'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $roomRevenueAcc->id,
                    'cost_center_id' => $roomCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['room_fee'],
                    'description' => "إيراد الإقامة والغرفة للعملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['room_fee'];
            }

            // 7.1 الدائن: إيرادات طبية أخرى ومتفرقات (431218)
            if ($dist['other_fees'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $otherRevenueAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $dist['other_fees'],
                    'description' => "إيرادات خدمات طبية أخرى ومتفرقات الكاشير عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['other_fees'];
            }

            // 7.2 استقطاعات الضمان الصحي المؤسسية والداخلية من شيت التوزيع
            if ($dist['hi_bank_loan_interest'] > 0) {
                $bankLoanAcc = Account::where('code', '2321431')->where('is_postable', true)->first()
                    ?? Account::where('code', '2321431')->first()
                    ?? Account::where('code', '232143')->first()
                    ?? $orRevenueAcc;
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $bankLoanAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $dist['hi_bank_loan_interest'],
                    'description' => "فائدة قرض المصرف (تمويل مستحقات الضمان) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['hi_bank_loan_interest'];
            }

            if ($dist['hi_insurance_profit'] > 0) {
                $insuranceProfitAcc = Account::where('code', '384731')->where('is_postable', true)->first()
                    ?? Account::where('code', '384731')->first()
                    ?? $orRevenueAcc;
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $insuranceProfitAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $dist['hi_insurance_profit'],
                    'description' => "رسوم عقود هيأة الضمان الصحي (5%) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['hi_insurance_profit'];
            }

            if ($dist['hi_misc_revenue'] > 0) {
                $hiMiscRevenueAcc = Account::where('code', '49211')->where('is_postable', true)->first()
                    ?? Account::where('code', '49211')->first()
                    ?? $otherRevenueAcc;
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $hiMiscRevenueAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $dist['hi_misc_revenue'],
                    'description' => "ايرادات عرضية خدمات الضمان عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['hi_misc_revenue'];
            }

            if ($dist['moi_fee_amount'] > 0) {
                $moiFeeAcc = Account::where('code', '384732')->where('is_postable', true)->first()
                    ?? Account::where('code', '384732')->first()
                    ?? $orRevenueAcc;
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $moiFeeAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $dist['moi_fee_amount'],
                    'description' => "رسوم عقود الرعاية الصحية لوزارة الداخلية عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['moi_fee_amount'];
            }

            // 7.3 الدائن: مستحقات الشركات والمجهزين (دائنون تحت 232142)
            foreach ($dist['company_creditors'] ?? [] as $compItem) {
                $compAmount = (float) ($compItem['amount'] ?? 0);
                if ($compAmount <= 0) {
                    continue;
                }

                $compAccount = ! empty($compItem['account_id'])
                    ? Account::find($compItem['account_id'])
                    : null;

                if (! $compAccount && ! empty($compItem['account_code'])) {
                    $compAccount = Account::where('code', $compItem['account_code'])->first();
                }

                if (! $compAccount || ! $compAccount->is_postable) {
                    $compAccount = $this->resolveSupplierPayableAccount();
                }

                $compName = $compItem['company_name'] ?? $compAccount->name;
                $compNote = trim((string) ($compItem['note'] ?? ''));
                $compDesc = "مستحقات شركة ({$compName}) عن العملية #{$surgery->id}"
                    .($compNote !== '' ? " - {$compNote}" : '');

                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $compAccount->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $compAmount,
                    'description' => $compDesc,
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += $compAmount;
            }

            // 8. الدائن: إيراد صالة العمليات وحصة المستشفى (4312111) وأخرى للمستشفى (431218)
            if ($dist['or_fee'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $orRevenueAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $dist['or_fee'],
                    'description' => "إيراد صالة العمليات وحصة المستشفى عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['or_fee'];
            }

            if ($dist['hospital_share'] > 0) {
                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $settlement->extraService ? $extraServiceHospitalAcc->id : $otherRevenueAcc->id,
                    'cost_center_id' => $settlement->extraService ? ($extraServiceCostCenterId ?? $orCostCenterId) : $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $dist['hospital_share'],
                    'description' => $settlement->extraService
                        ? ('حصة المستشفى من خدمة ('.($settlement->extraService->name ?: ($settlement->extraService->service?->name ?? 'متفرقة')).") - عملية #{$surgery->id}")
                        : "إيرادات وتسويات أخرى للمستشفى عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $dist['hospital_share'];
            }

            // 8.1 الدائن: بنود التفصيل الإضافية المضافة عبر زر (+) على البنود 6-13
            foreach ($dist['extra_line_items'] ?? [] as $lineItem) {
                $itemAmount = (float) ($lineItem['amount'] ?? 0);
                if ($itemAmount <= 0) {
                    continue;
                }
                $cat = $lineItem['category'] ?? 'other_fees';
                $label = trim((string) ($lineItem['label'] ?? ''));

                [$accModel, $ccId, $defaultDesc] = match ($cat) {
                    'devices' => [$deviceRevenueAcc, $deviceCostCenterId, 'إيراد أجهزة طبية تخصصية إضافية'],
                    'lab' => [$labRevenueAcc, $labCostCenterId, 'إيراد تحاليل مخبرية إضافية'],
                    'radiology' => [$radRevenueAcc, $radCostCenterId, 'إيراد فحوصات أشعة وسونار إضافية'],
                    'consumables' => [$consumablesAcc, $orCostCenterId, 'استرداد كلفة مواد مستهلكة إضافية'],
                    'room' => [$roomRevenueAcc, $roomCostCenterId, 'إيراد إقامة وغرفة إضافي'],
                    'or_fee' => [$orRevenueAcc, $orCostCenterId, 'إيراد صالة العمليات الإضافي'],
                    default => [$otherRevenueAcc, $orCostCenterId, 'إيرادات وخدمات طبية أخرى'],
                };

                $lastCreditLine = JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $accModel->id,
                    'cost_center_id' => $ccId,
                    'debit' => 0.00,
                    'credit' => $itemAmount,
                    'description' => ($label !== '' ? $label : $defaultDesc)." - عملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += $itemAmount;
            }

            // 9. معالجة التوافق البرمجي إذا لم يُمرّر or_fee (تخصيص المتبقي لصالة العمليات) أو معالجة فوارق التقريب الطفيفة
            $delta = round($totalAmount - $totalCreditAllocated, 2);
            if ($dist['or_fee'] <= 0 && $delta > 0.01) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $settlement->extraService ? $extraServiceHospitalAcc->id : $orRevenueAcc->id,
                    'cost_center_id' => $settlement->extraService ? ($extraServiceCostCenterId ?? $orCostCenterId) : $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $delta,
                    'description' => $settlement->extraService
                        ? ('متبقي إيراد خدمة ('.($settlement->extraService->name ?: ($settlement->extraService->service?->name ?? 'متفرقة')).") - عملية #{$surgery->id}")
                        : "إيراد صالة العمليات وحصة المستشفى عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
            } elseif (abs($delta) > 0 && abs($delta) < 0.05 && $lastCreditLine) {
                $lastCreditLine->update([
                    'credit' => max(0.0, round((float) $lastCreditLine->credit + $delta, 2)),
                ]);
            }

            $settlement->update(['journal_entry_id' => $entry->id, 'status' => 'posted']);

            return $entry;
        });
    }

    /**
     * تسجيل سند صرف رسمي لمستحقات الأطباء والكوادر الطبية مع تسوية البنود المحددة
     *
     * @param  array<int, array<string, mixed>>  $settlementItems
     */
    public function recordDoctorPayoutVoucher(
        Doctor|SurgicalAssistant $staff,
        float $amount,
        Account $cashBoxAccount,
        array $settlementItems = [],
        ?string $notes = null,
        ?int $userId = null
    ): DoctorSettlement {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('مبلغ سند الصرف يجب أن يكون أكبر من الصفر.');
        }

        return DB::transaction(function () use ($staff, $amount, $cashBoxAccount, $settlementItems, $notes, $userId) {
            $now = Carbon::now();
            $fiscalYear = FiscalYear::where('start_date', '<=', $now->toDateString())
                ->where('end_date', '>=', $now->toDateString())
                ->first() ?? FiscalYear::first();

            $fiscalPeriod = FiscalPeriod::where('fiscal_year_id', $fiscalYear?->id)
                ->where('start_date', '<=', $now->toDateString())
                ->where('end_date', '>=', $now->toDateString())
                ->first() ?? FiscalPeriod::first();

            $staffType = $staff instanceof Doctor ? 'doctor' : 'surgical_assistant';
            $staffName = $staff instanceof Doctor ? ($staff->user?->name ?? 'د. '.$staff->id) : $staff->name;

            // 1. إنشاء سجل التسوية الرئيسي
            $settlement = DoctorSettlement::create([
                'settlement_number' => DoctorSettlement::generateSettlementNumber(),
                'staff_type' => $staffType,
                'staff_id' => $staff->id,
                'staff_name' => $staffName,
                'total_amount' => $amount,
                'items_count' => count($settlementItems),
                'status' => 'paid',
                'cash_box_account_id' => $cashBoxAccount->id,
                'created_by_id' => $userId ?? auth()->id() ?? 1,
                'paid_by_id' => $userId ?? auth()->id() ?? 1,
                'paid_at' => $now,
                'notes' => $notes,
            ]);

            // 2. ربط بنود الخدمات المسددة وقفلها
            foreach ($settlementItems as $item) {
                DoctorSettlementItem::create([
                    'settlement_id' => $settlement->id,
                    'service_type' => $item['service_type'] ?? 'surgery_surgeon',
                    'reference_id' => $item['reference_id'],
                    'reference_number' => $item['reference_number'] ?? null,
                    'patient_name' => $item['patient_name'] ?? null,
                    'service_date' => $item['service_date'] ?? $now->toDateString(),
                    'coverage_type' => $item['coverage_type'] ?? 'cash',
                    'amount' => (float) ($item['amount'] ?? 0),
                ]);

                // إذا كان البند عبارة عن DoctorDue معلق (كشفيات أو استشارات)
                if (isset($item['doctor_due_id'])) {
                    DoctorDue::where('id', $item['doctor_due_id'])->update([
                        'status' => 'paid',
                        'paid_at' => $now,
                        'paid_by_id' => $userId ?? auth()->id() ?? 1,
                        'notes' => trim(($notes ?: 'تم الصرف بموجب التسوية')." [تسوية: {$settlement->settlement_number}]"),
                    ]);
                }
            }

            // 3. الحسابات المحاسبية: المدين 232141 والدائن حساب الصندوق
            $doctorPayableAcc = $this->resolveDoctorPayableAccount();

            // 4. توليد سند الصرف الرسمي (JournalEntry - Payment Voucher)
            $entry = JournalEntry::create([
                'entry_number' => JournalEntry::generateEntryNumber(),
                'date' => $now->toDateString(),
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $fiscalPeriod?->id,
                'reference_type' => DoctorSettlement::class,
                'reference_id' => $settlement->id,
                'description' => "سند صرف مستحقات ({$staffName}) - تسوية رقم ({$settlement->settlement_number}) - إجمالي: ".number_format($amount, 0).' د.ع',
                'status' => 'posted',
                'posted_at' => $now,
                'posted_by' => $userId ?? auth()->id() ?? 1,
                'company_id' => 1,
            ]);

            // الطرف المدين (Debit): حساب دائنو الأطباء والكوادر 23214
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $doctorPayableAcc->id,
                'debit' => $amount,
                'credit' => 0.00,
                'description' => "صرف أتعاب ومستحقات ({$staffName}) بموجب التسوية ({$settlement->settlement_number})",
                'doctor_id' => $staff instanceof Doctor ? $staff->id : null,
            ]);

            // الطرف الدائن (Credit): حساب الصندوق النقدي المختار
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $cashBoxAccount->id,
                'debit' => 0.00,
                'credit' => $amount,
                'description' => "صرف نقدي من ({$cashBoxAccount->name}) لمستحقات ({$staffName}) - تسوية ({$settlement->settlement_number})",
                'doctor_id' => $staff instanceof Doctor ? $staff->id : null,
            ]);

            // ربط السند بالتسوية
            $settlement->update(['journal_entry_id' => $entry->id]);

            // 5. تحديث الحساب المالي التراكمي للطبيب
            if ($staff instanceof Doctor) {
                $financialAcc = DoctorFinancialAccount::firstOrCreate(
                    ['doctor_id' => $staff->id],
                    ['balance' => 0, 'total_earned' => 0, 'total_paid' => 0]
                );
                $financialAcc->decrement('balance', min($amount, (float) $financialAcc->balance));
                $financialAcc->increment('total_paid', $amount);
                $financialAcc->update(['last_paid_at' => $now]);
            }

            // 6. مزامنة دفتر الخزينة المركزية (FinancialTransaction) كسند صرف رسمي
            FinancialTransaction::updateOrCreate(
                [
                    'related_type' => DoctorSettlement::class,
                    'related_id' => $settlement->id,
                ],
                [
                    'transaction_type' => 'expense',
                    'voucher_type' => 'outflow',
                    'category' => 'doctor_payout',
                    'voucher_number' => $settlement->settlement_number,
                    'amount' => $amount,
                    'currency' => 'IQD',
                    'payment_method' => 'cash',
                    'description' => "صرف مستحقات الكادر الطبي ({$staffName}) بموجب تسوية رقم ({$settlement->settlement_number})",
                    'notes' => $notes,
                    'performed_by_id' => $userId ?? auth()->id() ?? 1,
                    'performed_at' => $now,
                ]
            );

            return $settlement;
        });
    }

    /**
     * تسجيل سند قبض وتحصل وجبة مطالبات الضمان الصحي (132111) أو قوى الأمن الداخلي (132112)
     */
    public function recordInsuranceBatchCollection(
        InsuranceClaimBatch $batch,
        Account $depositAccount,
        float $collectedAmount,
        ?string $referenceNo = null,
        ?string $notes = null,
        ?int $userId = null
    ): JournalEntry {
        if ($collectedAmount <= 0) {
            throw new \InvalidArgumentException('يجب أن يكون مبلغ التحصيل أكبر من صفر.');
        }

        if ($batch->status === 'collected' && $batch->collection_journal_entry_id) {
            throw new \RuntimeException('تم تحصيل وإغلاق هذه الوجبة مالياً مسبقاً.');
        }

        return DB::transaction(function () use ($batch, $depositAccount, $collectedAmount, $referenceNo, $notes, $userId) {
            $receivableAcc = $this->resolveReceivableAccount($batch->insurance_type);
            if (! $receivableAcc) {
                throw new \RuntimeException('حساب ذمم الجهة الضامنة غير موجود في شجرة الحسابات.');
            }

            $now = Carbon::now();
            $fiscalYear = FiscalYear::where('start_date', '<=', $now->toDateString())
                ->where('end_date', '>=', $now->toDateString())
                ->first() ?? FiscalYear::first();

            $fiscalPeriod = FiscalPeriod::where('fiscal_year_id', $fiscalYear?->id)
                ->where('start_date', '<=', $now->toDateString())
                ->where('end_date', '>=', $now->toDateString())
                ->first() ?? FiscalPeriod::first();

            $refSuffix = $referenceNo ? " (مرجع/صك: {$referenceNo})" : '';
            $entry = JournalEntry::create([
                'entry_number' => JournalEntry::generateEntryNumber(),
                'date' => $now->toDateString(),
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $fiscalPeriod?->id,
                'reference_type' => InsuranceClaimBatch::class,
                'reference_id' => $batch->id,
                'description' => "تحصيل وجبة مطالبات ({$batch->insurance_label}) رقم {$batch->batch_number}{$refSuffix}",
                'status' => 'posted',
                'posted_at' => $now,
                'posted_by' => $userId ?? auth()->id() ?? 1,
                'company_id' => $fiscalYear?->company_id ?? 1,
            ]);

            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $depositAccount->id,
                'debit' => $collectedAmount,
                'credit' => 0.00,
                'description' => "توريد مبلغ وجبة {$batch->batch_number} إلى ({$depositAccount->name}){$refSuffix}",
            ]);

            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $receivableAcc->id,
                'debit' => 0.00,
                'credit' => $collectedAmount,
                'description' => "إقفال ذمة وجبة مطالبات {$batch->batch_number} ({$batch->insurance_label}){$refSuffix}",
            ]);

            $batch->update([
                'status' => 'collected',
                'collected_at' => $now,
                'collected_by' => $userId ?? auth()->id() ?? 1,
                'collected_amount' => $collectedAmount,
                'collection_account_id' => $depositAccount->id,
                'collection_journal_entry_id' => $entry->id,
                'notes' => trim(($batch->notes ? $batch->notes."\n" : '').($notes ?: '').$refSuffix) ?: null,
            ]);

            $batch->payments()
                ->whereNull('voided_at')
                ->where('claim_status', '!=', 'cancelled')
                ->update(['claim_status' => 'settled']);

            FinancialTransaction::updateOrCreate(
                [
                    'related_type' => InsuranceClaimBatch::class,
                    'related_id' => $batch->id,
                ],
                [
                    'transaction_type' => 'hospital_revenue',
                    'voucher_type' => 'inflow',
                    'category' => 'insurance_claim_collection',
                    'voucher_number' => $batch->batch_number,
                    'amount' => $collectedAmount,
                    'currency' => 'IQD',
                    'payment_method' => str_starts_with((string) $depositAccount->code, '133') ? 'bank' : 'cash',
                    'description' => "تحصيل وجبة مطالبات الضمان رقم {$batch->batch_number}{$refSuffix}",
                    'notes' => $notes,
                    'performed_by_id' => $userId ?? auth()->id() ?? 1,
                    'performed_at' => $now,
                ]
            );

            return $entry;
        });
    }
}
