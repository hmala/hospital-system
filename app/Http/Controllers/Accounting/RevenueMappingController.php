<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Accounting\Account;
use App\Models\Accounting\AuditLog;
use App\Models\Accounting\ClearingSyncItem;
use App\Models\Accounting\CostCenter;
use App\Models\Accounting\FiscalPeriod;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryLine;
use App\Models\Accounting\RevenueMapping;
use App\Models\Department;
use App\Models\Payment;
use App\Services\Accounting\FinancialRoutingService;
use App\Services\Accounting\HospitalRevenueCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RevenueMappingController extends Controller
{
    public function index(Request $request, HospitalRevenueCatalogService $catalog)
    {
        $modulesMeta = $catalog->getModulesMeta();
        $activeModule = (string) $request->query('module', 'lab');
        if (! array_key_exists($activeModule, $modulesMeta)) {
            $activeModule = 'lab';
        }

        $moduleData = $catalog->getModuleCatalogData($activeModule, 1);
        $brokenMappings = $catalog->getBrokenMappings(1);

        $postableAccounts = Account::where('company_id', 1)
            ->postable()
            ->orderByRaw("CASE WHEN account_type = 'revenue' THEN 0 ELSE 1 END")
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'account_type', 'level']);

        $allTreeAccountsForMigrate = Account::where('company_id', 1)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'account_type', 'is_postable']);

        $costCenters = CostCenter::where('company_id', 1)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $clearingAcc = Account::where('company_id', 1)->where('code', '2326111')->first();
        $clearingBalance = $clearingAcc ? $clearingAcc->getBalance() : 0.0;

        $pendingPlan = $this->buildRetroactiveClearPlan($catalog, null);
        $pendingClearingCount = $pendingPlan['payments_count'];
        $pendingClearingAmount = $pendingPlan['total_cleared_amount'];

        return view('accounting.revenue-mappings.index', compact(
            'modulesMeta',
            'activeModule',
            'moduleData',
            'brokenMappings',
            'postableAccounts',
            'allTreeAccountsForMigrate',
            'costCenters',
            'clearingBalance',
            'pendingClearingCount',
            'pendingClearingAmount'
        ));
    }

    /**
     * حفظ أو إزالة قاعدة ربط مفردة مع كشف تغيير الفرع لاقتراح نقل الرصيد
     */
    public function upsert(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => 'required|string|max:40',
            'scope_type' => 'required|in:module_default,category,service_item',
            'scope_key' => 'required|string|max:191',
            'scope_label' => 'nullable|string|max:255',
            'account_id' => 'nullable|integer|exists:acc_accounts,id',
            'cost_center_id' => 'nullable|integer|exists:acc_cost_centers,id',
        ]);

        if (! array_key_exists($validated['module'], HospitalRevenueCatalogService::MODULES)) {
            return response()->json(['success' => false, 'message' => 'القسم المحدد غير مدعوم.'], 422);
        }

        $previousMapping = RevenueMapping::where('company_id', 1)
            ->where('module', $validated['module'])
            ->where('scope_type', $validated['scope_type'])
            ->where('scope_key', $validated['scope_key'])
            ->first();

        $oldAccountId = $previousMapping?->account_id;
        if (! $oldAccountId && $validated['module'] === 'department' && $validated['scope_type'] === 'service_item' && is_numeric($validated['scope_key'])) {
            $oldAccountId = Department::where('id', (int) $validated['scope_key'])->value('revenue_account_id');
        }

        if (empty($validated['account_id'])) {
            RevenueMapping::where('company_id', 1)
                ->where('module', $validated['module'])
                ->where('scope_type', $validated['scope_type'])
                ->where('scope_key', $validated['scope_key'])
                ->delete();

            if ($validated['module'] === 'department' && $validated['scope_type'] === 'service_item' && is_numeric($validated['scope_key'])) {
                Department::where('id', (int) $validated['scope_key'])->update([
                    'revenue_account_id' => null,
                ]);
            }

            return response()->json([
                'success' => true,
                'cleared' => true,
                'message' => 'تمت إزالة التخصيص وإرجاعه للتوريث الافتراضي.',
            ]);
        }

        $account = Account::findOrFail($validated['account_id']);
        if (! $account->canReceiveEntries()) {
            return response()->json([
                'success' => false,
                'message' => "الحساب ({$account->code} - {$account->name}) موقوف أو تجميعي ولا يقبل التقييد المباشر.",
            ], 422);
        }

        $costCenterId = ! empty($validated['cost_center_id']) ? (int) $validated['cost_center_id'] : null;

        $mapping = RevenueMapping::updateOrCreate(
            [
                'company_id' => 1,
                'module' => $validated['module'],
                'scope_type' => $validated['scope_type'],
                'scope_key' => $validated['scope_key'],
            ],
            [
                'scope_label' => $validated['scope_label'] ?? $validated['scope_key'],
                'account_id' => $account->id,
                'cost_center_id' => $costCenterId,
                'is_active' => true,
                'updated_by' => Auth::id(),
            ]
        );

        if ($validated['module'] === 'department' && $validated['scope_type'] === 'service_item' && is_numeric($validated['scope_key'])) {
            Department::where('id', (int) $validated['scope_key'])->update([
                'revenue_account_id' => $account->id,
                'cost_center_id' => $costCenterId,
            ]);
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'upsert_revenue_mapping',
            'auditable_type' => RevenueMapping::class,
            'auditable_id' => $mapping->id,
            'old_values' => $oldAccountId ? ['account_id' => $oldAccountId] : null,
            'new_values' => [
                'module' => $mapping->module,
                'scope_type' => $mapping->scope_type,
                'scope_key' => $mapping->scope_key,
                'account_code' => $account->code,
                'cost_center_id' => $costCenterId,
            ],
            'reason' => "ربط إيراد ({$mapping->scope_label}) بالحساب ({$account->code} - {$account->name})",
            'ip_address' => $request->ip(),
        ]);

        $previousAccountPayload = null;
        if ($oldAccountId && (int) $oldAccountId !== (int) $account->id) {
            $oldAcc = Account::find($oldAccountId);
            if ($oldAcc) {
                $oldBal = $oldAcc->getBalance();
                if ($oldBal != 0.0 || $oldAcc->lines()->exists()) {
                    $previousAccountPayload = [
                        'id' => $oldAcc->id,
                        'code' => $oldAcc->code,
                        'name' => $oldAcc->name,
                        'balance' => $oldBal,
                    ];
                }
            }
        }

        $mapping->load(['account', 'costCenter']);

        return response()->json([
            'success' => true,
            'cleared' => false,
            'message' => "تم الحفظ: {$account->code} - {$account->name}",
            'previous_account' => $previousAccountPayload,
            'mapping' => [
                'id' => $mapping->id,
                'account_id' => $mapping->account_id,
                'account_code' => $account->code,
                'account_name' => $account->name,
                'cost_center_id' => $mapping->cost_center_id,
                'cost_center_name' => $mapping->costCenter ? ($mapping->costCenter->code.' - '.$mapping->costCenter->name) : null,
            ],
        ]);
    }

    /**
     * معاينة مزامنة وتصفية الوصولات غير المربوطة سابقاً من الوسيط 2326111 (شامل أو لنطاق خدمة/فئة محددة)
     */
    public function previewRetroactiveClear(Request $request, HospitalRevenueCatalogService $catalog): JsonResponse
    {
        $scopeFilter = $this->extractScopeFilter($request);
        $plan = $this->buildRetroactiveClearPlan($catalog, $scopeFilter);

        return response()->json([
            'success' => true,
            'payments_count' => $plan['payments_count'],
            'total_cleared_amount' => $plan['total_cleared_amount'],
            'summary' => array_values($plan['summary']),
        ]);
    }

    /**
     * تنفيذ المزامنة وتوليد قيد يومية مجمّع ومرتب يظهر في دفتر اليومية (مع تتبع كل وصل وبند لمنع التكرار)
     */
    public function executeRetroactiveClear(Request $request, HospitalRevenueCatalogService $catalog, FinancialRoutingService $routing)
    {
        $scopeFilter = $this->extractScopeFilter($request);
        $today = now()->toDateString();
        $period = FiscalPeriod::forDate($today);

        if ($period && $period->is_closed) {
            $msg = "الفترة المالية لتاريخ اليوم ({$period->name}) مقفلة ولا يمكن ترحيل قيد مزامنة فيها.";

            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $plan = $this->buildRetroactiveClearPlan($catalog, $scopeFilter);

        if ($plan['payments_count'] === 0 || $plan['total_cleared_amount'] <= 0) {
            $msg = 'لا توجد مبالغ غير مزامنة في الوسيط 2326111 لهذا النطاق وفق الربط الحالي.';

            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : redirect()->route('accounting.revenue-mappings.index')->with('info', $msg);
        }

        $clearingAcc = $routing->resolveClearingAccount();
        $userId = Auth::id();
        $fiscalYear = FiscalYear::where('start_date', '<=', $today)
            ->where('end_date', '>=', $today)
            ->first() ?? FiscalYear::first();

        $scopeDesc = $scopeFilter
            ? ($request->input('scope_label') ?: ($scopeFilter['module'].' / '.$scopeFilter['scope_key']))
            : 'كافة الخدمات والأقسام المربوطة';

        $entry = DB::transaction(function () use ($plan, $clearingAcc, $userId, $fiscalYear, $period, $today, $scopeDesc) {
            $receiptSample = collect($plan['items'])
                ->take(5)
                ->map(fn ($it) => $it['payment']->receipt_number ?? '#'.$it['payment']->id)
                ->implode('، ');
            $moreCount = max(0, $plan['payments_count'] - 5);
            $receiptsNote = $receiptSample.($moreCount > 0 ? " (+{$moreCount} وصل آخر)" : '');

            $entry = JournalEntry::create([
                'entry_number' => JournalEntry::generateEntryNumber(),
                'date' => $today,
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $period?->id,
                'reference_type' => 'ClearingSyncBatch',
                'reference_id' => null,
                'description' => "مزامنة وترحيل إيرادات من الوسيط 2326111 ({$scopeDesc}) - عدد الوصولات: {$plan['payments_count']} [{$receiptsNote}]",
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $userId,
                'company_id' => 1,
            ]);

            // طرف مدين واحد مجمّع على الوسيط 2326111
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $clearingAcc->id,
                'debit' => $plan['total_cleared_amount'],
                'credit' => 0.00,
                'description' => "تصفية ومزامنة الوسيط 2326111 ({$scopeDesc}) عن {$plan['payments_count']} وصل",
            ]);

            // أطراف دائنة مجمّعة حسب (الحساب + مركز الكلفة + الطبيب) لمنع إغراق دفتر اليومية
            $groupedCredits = [];
            foreach ($plan['items'] as $item) {
                /** @var Payment $payment */
                $payment = $item['payment'];
                foreach ($item['lines'] as $line) {
                    $gKey = $line['account_id'].':'.($line['cost_center_id'] ?? '0').':'.($line['doctor_id'] ?? '0');
                    if (! isset($groupedCredits[$gKey])) {
                        $groupedCredits[$gKey] = [
                            'account_id' => (int) $line['account_id'],
                            'cost_center_id' => $line['cost_center_id'] ? (int) $line['cost_center_id'] : null,
                            'doctor_id' => $line['doctor_id'] ? (int) $line['doctor_id'] : null,
                            'amount' => 0.0,
                            'count' => 0,
                        ];
                    }
                    $groupedCredits[$gKey]['amount'] = round($groupedCredits[$gKey]['amount'] + (float) $line['amount'], 2);
                    $groupedCredits[$gKey]['count']++;

                    if (Schema::hasTable('acc_clearing_sync_items')) {
                        ClearingSyncItem::create([
                            'company_id' => 1,
                            'journal_entry_id' => $entry->id,
                            'payment_id' => $payment->id,
                            'account_id' => (int) $line['account_id'],
                            'cost_center_id' => $line['cost_center_id'] ? (int) $line['cost_center_id'] : null,
                            'doctor_id' => $line['doctor_id'] ? (int) $line['doctor_id'] : null,
                            'amount' => (float) $line['amount'],
                        ]);
                    }
                }
            }

            foreach ($groupedCredits as $gc) {
                if ($gc['amount'] <= 0) {
                    continue;
                }
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $gc['account_id'],
                    'cost_center_id' => $gc['cost_center_id'],
                    'doctor_id' => $gc['doctor_id'],
                    'debit' => 0.00,
                    'credit' => $gc['amount'],
                    'description' => "مزامنة إيرادات ({$scopeDesc}) - [{$receiptsNote}]",
                ]);
            }

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'sync_clearing_batch',
                'auditable_type' => JournalEntry::class,
                'auditable_id' => $entry->id,
                'old_values' => null,
                'new_values' => [
                    'entry_number' => $entry->entry_number,
                    'payments_count' => $plan['payments_count'],
                    'total_cleared_amount' => $plan['total_cleared_amount'],
                    'scope' => $scopeDesc,
                ],
                'reason' => "مزامنة {$plan['payments_count']} وصلاً من الوسيط 2326111 بمبلغ ".number_format($plan['total_cleared_amount'], 2).' د.ع',
                'ip_address' => request()?->ip(),
            ]);

            return $entry;
        });

        $successMsg = "تمت مزامنة {$plan['payments_count']} وصلاً بقيد يومية رقم ({$entry->entry_number}) بإجمالي ".number_format($plan['total_cleared_amount'], 2).' د.ع بنجاح.';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $successMsg,
                'entry_id' => $entry->id,
                'entry_number' => $entry->entry_number,
                'print_url' => route('accounting.vouchers.print', $entry->id),
            ]);
        }

        return redirect()->route('accounting.revenue-mappings.index')
            ->with('success', $successMsg);
    }

    /**
     * معاينة نقل الرصيد أو حركات خدمة من فرع قديم إلى فرع جديد عند تغيير الربط
     */
    public function previewAccountMigration(Request $request, HospitalRevenueCatalogService $catalog): JsonResponse
    {
        $validated = $request->validate([
            'from_account_id' => 'required|integer|exists:acc_accounts,id',
            'to_account_id' => 'required|integer|exists:acc_accounts,id|different:from_account_id',
            'mode' => 'required|in:scope_only,full_balance',
            'module' => 'nullable|string|max:40',
            'scope_type' => 'nullable|in:module_default,category,service_item',
            'scope_key' => 'nullable|string|max:191',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
        ]);

        $fromAcc = Account::findOrFail($validated['from_account_id']);
        $toAcc = Account::findOrFail($validated['to_account_id']);

        if (! $toAcc->canReceiveEntries()) {
            return response()->json([
                'success' => false,
                'message' => "الحساب الجديد ({$toAcc->code} - {$toAcc->name}) موقوف أو تجميعي ولا يقبل التقييد.",
            ], 422);
        }

        $amount = $this->computeAccountMigrationAmount(
            $fromAcc,
            $validated['mode'],
            $this->extractScopeFilter($request),
            $validated['date_from'] ?? null,
            $validated['date_to'] ?? null,
            $catalog
        );

        return response()->json([
            'success' => true,
            'from_account' => ['id' => $fromAcc->id, 'code' => $fromAcc->code, 'name' => $fromAcc->name, 'current_balance' => $fromAcc->getBalance()],
            'to_account' => ['id' => $toAcc->id, 'code' => $toAcc->code, 'name' => $toAcc->name, 'current_balance' => $toAcc->getBalance()],
            'transferable_amount' => $amount,
        ]);
    }

    /**
     * تنفيذ نقل الرصيد من الفرع القديم إلى الفرع الجديد بقيد يومية رسمي متوازن
     */
    public function executeAccountMigration(Request $request, HospitalRevenueCatalogService $catalog): JsonResponse
    {
        $validated = $request->validate([
            'from_account_id' => 'required|integer|exists:acc_accounts,id',
            'to_account_id' => 'required|integer|exists:acc_accounts,id|different:from_account_id',
            'mode' => 'required|in:scope_only,full_balance',
            'module' => 'nullable|string|max:40',
            'scope_type' => 'nullable|in:module_default,category,service_item',
            'scope_key' => 'nullable|string|max:191',
            'scope_label' => 'nullable|string|max:255',
            'cost_center_id' => 'nullable|integer|exists:acc_cost_centers,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
        ]);

        $today = now()->toDateString();
        $period = FiscalPeriod::forDate($today);
        if ($period && $period->is_closed) {
            return response()->json([
                'success' => false,
                'message' => "الفترة المالية لتاريخ اليوم ({$period->name}) مقفلة ولا يمكن إنشاء قيد نقل فيها.",
            ], 422);
        }

        $fromAcc = Account::findOrFail($validated['from_account_id']);
        $toAcc = Account::findOrFail($validated['to_account_id']);

        if (! $toAcc->canReceiveEntries()) {
            return response()->json([
                'success' => false,
                'message' => "الحساب الجديد ({$toAcc->code} - {$toAcc->name}) موقوف أو تجميعي ولا يقبل التقييد.",
            ], 422);
        }

        $scopeFilter = $this->extractScopeFilter($request);
        $amount = $this->computeAccountMigrationAmount(
            $fromAcc,
            $validated['mode'],
            $scopeFilter,
            $validated['date_from'] ?? null,
            $validated['date_to'] ?? null,
            $catalog
        );

        if ($amount <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'لا يوجد رصيد قابل للنقل في الحساب القديم وفق الخيارات المحددة.',
            ], 422);
        }

        $fiscalYear = FiscalYear::where('start_date', '<=', $today)
            ->where('end_date', '>=', $today)
            ->first() ?? FiscalYear::first();

        $scopeLabel = $validated['scope_label'] ?? ($validated['mode'] === 'full_balance' ? 'نقل كامل الرصيد' : 'حركات الخدمة');
        $costCenterId = ! empty($validated['cost_center_id']) ? (int) $validated['cost_center_id'] : null;
        $userId = Auth::id();

        $entry = DB::transaction(function () use ($fromAcc, $toAcc, $amount, $validated, $scopeLabel, $costCenterId, $userId, $fiscalYear, $period, $today) {
            $entry = JournalEntry::create([
                'entry_number' => JournalEntry::generateEntryNumber(),
                'date' => $today,
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $period?->id,
                'reference_type' => 'AccountBalanceTransfer',
                'reference_id' => $fromAcc->id,
                'description' => "نقل وتسوية رصيد ({$scopeLabel}) من ({$fromAcc->code} - {$fromAcc->name}) إلى ({$toAcc->code} - {$toAcc->name})",
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $userId,
                'company_id' => 1,
            ]);

            $isCreditNature = $fromAcc->nature === 'credit';

            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $fromAcc->id,
                'cost_center_id' => $costCenterId,
                'debit' => $isCreditNature ? $amount : 0.00,
                'credit' => $isCreditNature ? 0.00 : $amount,
                'description' => "نقل رصيد إلى ({$toAcc->code} - {$toAcc->name}) [{$scopeLabel}]",
            ]);

            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $toAcc->id,
                'cost_center_id' => $costCenterId,
                'debit' => $isCreditNature ? 0.00 : $amount,
                'credit' => $isCreditNature ? $amount : 0.00,
                'description' => "رصيد منقول من ({$fromAcc->code} - {$fromAcc->name}) [{$scopeLabel}]",
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'migrate_mapped_account_balance',
                'auditable_type' => Account::class,
                'auditable_id' => $fromAcc->id,
                'old_values' => ['from_account' => $fromAcc->code, 'mode' => $validated['mode']],
                'new_values' => [
                    'to_account' => $toAcc->code,
                    'amount' => $amount,
                    'entry_number' => $entry->entry_number,
                ],
                'reason' => 'نقل مبلغ '.number_format($amount, 2)." د.ع من ({$fromAcc->code}) إلى ({$toAcc->code}) - {$scopeLabel}",
                'ip_address' => request()?->ip(),
            ]);

            return $entry;
        });

        return response()->json([
            'success' => true,
            'message' => 'تم نقل مبلغ '.number_format($amount, 2)." د.ع من ({$fromAcc->code}) إلى ({$toAcc->code}) بقيد رقم ({$entry->entry_number}).",
            'entry_id' => $entry->id,
            'entry_number' => $entry->entry_number,
            'print_url' => route('accounting.vouchers.print', $entry->id),
        ]);
    }

    protected function extractScopeFilter(Request $request): ?array
    {
        $module = trim((string) $request->input('module', ''));
        if ($module === '') {
            return null;
        }

        return [
            'module' => $module,
            'scope_type' => (string) $request->input('scope_type', 'module_default'),
            'scope_key' => (string) $request->input('scope_key', 'default'),
        ];
    }

    protected function computeAccountMigrationAmount(
        Account $fromAcc,
        string $mode,
        ?array $scopeFilter,
        ?string $dateFrom,
        ?string $dateTo,
        HospitalRevenueCatalogService $catalog
    ): float {
        $currentBalance = max(0.0, $fromAcc->getBalance($dateFrom, $dateTo));
        if ($mode === 'full_balance' || ! $scopeFilter) {
            return round($currentBalance, 2);
        }

        $totalAccountBalance = max(0.0, $fromAcc->getBalance());
        if ($totalAccountBalance <= 0) {
            return 0.0;
        }

        $syncItems = Schema::hasTable('acc_clearing_sync_items')
            ? ClearingSyncItem::with('journalEntry')
                ->where('account_id', $fromAcc->id)
                ->whereHas('journalEntry', function ($q) use ($dateFrom, $dateTo) {
                    $q->where('status', 'posted');
                    if ($dateFrom) {
                        $q->where('date', '>=', $dateFrom);
                    }
                    if ($dateTo) {
                        $q->where('date', '<=', $dateTo);
                    }
                })
                ->get()
            : collect();

        $paymentIds = $syncItems->pluck('payment_id')->unique()->values();
        $payments = Payment::whereIn('id', $paymentIds)->whereNull('voided_at')->get()->keyBy('id');

        $scopeMatchedSum = 0.0;
        foreach ($syncItems->groupBy('payment_id') as $pid => $rows) {
            $payment = $payments->get($pid);
            if (! $payment) {
                continue;
            }

            $refundReversedOnAcc = 0.0;
            if ($payment->receipt_number) {
                $refundPaymentIds = Payment::where('original_receipt_number', $payment->receipt_number)
                    ->where('amount', '<', 0)
                    ->pluck('id');
                if ($refundPaymentIds->isNotEmpty()) {
                    $refundReversedOnAcc = (float) JournalEntryLine::where('account_id', $fromAcc->id)
                        ->whereHas('entry', fn ($q) => $q->where('reference_type', 'ClearingTransferReversal')->whereIn('reference_id', $refundPaymentIds)->where('status', 'posted'))
                        ->sum('debit');
                }
            }

            $netOnAccForPayment = max(0.0, round((float) $rows->sum('amount') - $refundReversedOnAcc, 2));
            if ($netOnAccForPayment <= 0) {
                continue;
            }

            $totalNet = max(0.0, (float) $payment->amount + (float) ($payment->insurance_share ?? 0));
            $scopeLines = $catalog->decomposePaymentToCreditLines($payment, $totalNet, 1, $scopeFilter);
            $scopeNominal = round(array_sum(array_column($scopeLines, 'amount')), 2);

            if ($scopeNominal > 0) {
                $scopeMatchedSum = round($scopeMatchedSum + min($netOnAccForPayment, $scopeNominal), 2);
            }
        }

        $trackedEntryIds = $syncItems->pluck('journal_entry_id')->unique()->all();
        $legacyLines = JournalEntryLine::with('entry')
            ->where('account_id', $fromAcc->id)
            ->where('credit', '>', 0)
            ->whereNotIn('journal_entry_id', $trackedEntryIds)
            ->whereHas('entry', function ($q) use ($dateFrom, $dateTo) {
                $q->whereIn('reference_type', ['ClearingTransfer', 'ClearingReclassification'])
                    ->where('status', 'posted');
                if ($dateFrom) {
                    $q->where('date', '>=', $dateFrom);
                }
                if ($dateTo) {
                    $q->where('date', '<=', $dateTo);
                }
            })
            ->get();

        foreach ($legacyLines as $ll) {
            $pid = $ll->entry?->reference_id;
            $payment = $pid ? Payment::find($pid) : null;
            if (! $payment || $payment->voided_at) {
                continue;
            }
            $totalNet = max(0.0, (float) $payment->amount + (float) ($payment->insurance_share ?? 0));
            $scopeLines = $catalog->decomposePaymentToCreditLines($payment, $totalNet, 1, $scopeFilter);
            $scopeNominal = round(array_sum(array_column($scopeLines, 'amount')), 2);
            if ($scopeNominal > 0) {
                $scopeMatchedSum = round($scopeMatchedSum + min((float) $ll->credit, $scopeNominal), 2);
            }
        }

        return round(min($currentBalance, $scopeMatchedSum), 2);
    }

    /**
     * بناء خطة مزامنة وتصفية الوسيط 2326111 بدقة على مستوى كل بند (دعم المزامنة الجزئية وطرح الاسترجاعات)
     */
    protected function buildRetroactiveClearPlan(HospitalRevenueCatalogService $catalog, ?array $scopeFilter = null): array
    {
        $clearingAcc = Account::where('company_id', 1)->where('code', '2326111')->first();
        if (! $clearingAcc) {
            return ['payments_count' => 0, 'total_cleared_amount' => 0.0, 'summary' => [], 'items' => []];
        }

        $entries = JournalEntry::with('lines')
            ->where('company_id', 1)
            ->where('reference_type', Payment::class)
            ->where('status', 'posted')
            ->whereHas('lines', fn ($q) => $q->where('account_id', $clearingAcc->id)->where('credit', '>', 0))
            ->get();

        if ($entries->isEmpty()) {
            return ['payments_count' => 0, 'total_cleared_amount' => 0.0, 'summary' => [], 'items' => []];
        }

        $entryIds = $entries->pluck('id')->all();
        $reversedOrigEntryIds = JournalEntry::where('reference_type', JournalEntry::class)
            ->whereIn('reference_id', $entryIds)
            ->pluck('reference_id')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->all();

        $paymentIds = $entries->pluck('reference_id')->filter()->unique()->values();
        $payments = Payment::whereIn('id', $paymentIds)
            ->whereNull('voided_at')
            ->get()
            ->keyBy('id');

        $receiptNumbers = $payments->pluck('receipt_number')->filter()->unique()->values();
        $refundsByReceipt = $receiptNumbers->isEmpty()
            ? collect()
            : Payment::whereIn('original_receipt_number', $receiptNumbers)
                ->where('amount', '<', 0)
                ->whereNull('voided_at')
                ->get()
                ->groupBy('original_receipt_number');

        $syncItemsByPayment = Schema::hasTable('acc_clearing_sync_items')
            ? ClearingSyncItem::whereIn('payment_id', $paymentIds)
                ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted'))
                ->get()
                ->groupBy('payment_id')
            : collect();

        $legacyTransferEntriesByPayment = JournalEntry::with('lines')
            ->whereIn('reference_type', ['ClearingTransfer', 'ClearingReclassification'])
            ->whereIn('reference_id', $paymentIds)
            ->where('status', 'posted')
            ->get()
            ->groupBy('reference_id');

        $accountsById = Account::where('company_id', 1)->get(['id', 'code', 'name'])->keyBy('id');

        $items = [];
        $summary = [];
        $totalCleared = 0.0;

        foreach ($entries as $entry) {
            if (isset($reversedOrigEntryIds[(int) $entry->id])) {
                continue;
            }

            $payment = $payments->get($entry->reference_id);
            if (! $payment) {
                continue;
            }

            $clearingCreditAmt = round((float) $entry->lines
                ->where('account_id', $clearingAcc->id)
                ->sum('credit'), 2);

            if ($clearingCreditAmt <= 0) {
                continue;
            }

            $refundedTotal = 0.0;
            if ($payment->receipt_number && $refundsByReceipt->has($payment->receipt_number)) {
                foreach ($refundsByReceipt->get($payment->receipt_number) as $rp) {
                    $refundedTotal += abs((float) $rp->amount) + abs((float) ($rp->insurance_share ?? 0));
                }
            }

            $netPaymentPool = round(max(0.0, $clearingCreditAmt - $refundedTotal), 2);
            if ($netPaymentPool <= 0) {
                continue;
            }

            $alreadyClearedByBucket = [];
            $totalAlreadyCleared = 0.0;
            $countedEntryIds = [];

            foreach ($syncItemsByPayment->get($payment->id, collect()) as $si) {
                $countedEntryIds[(int) $si->journal_entry_id] = true;
                $bKey = $si->account_id.':'.($si->cost_center_id ?? '0').':'.($si->doctor_id ?? '0');
                $alreadyClearedByBucket[$bKey] = round(($alreadyClearedByBucket[$bKey] ?? 0.0) + (float) $si->amount, 2);
                $totalAlreadyCleared = round($totalAlreadyCleared + (float) $si->amount, 2);
            }

            foreach ($legacyTransferEntriesByPayment->get($payment->id, collect()) as $lte) {
                if (isset($countedEntryIds[(int) $lte->id])) {
                    continue;
                }
                foreach ($lte->lines->where('credit', '>', 0) as $ll) {
                    if ((int) $ll->account_id === (int) $clearingAcc->id) {
                        continue;
                    }
                    $bKey = $ll->account_id.':'.($ll->cost_center_id ?? '0').':'.($ll->doctor_id ?? '0');
                    $alreadyClearedByBucket[$bKey] = round(($alreadyClearedByBucket[$bKey] ?? 0.0) + (float) $ll->credit, 2);
                    $totalAlreadyCleared = round($totalAlreadyCleared + (float) $ll->credit, 2);
                }
            }

            if ($payment->receipt_number && $refundsByReceipt->has($payment->receipt_number)) {
                $rpIds = $refundsByReceipt->get($payment->receipt_number)->pluck('id')->all();
                $revAdjLines = JournalEntryLine::whereHas('entry', fn ($q) => $q->where('reference_type', 'ClearingTransferReversal')->whereIn('reference_id', $rpIds)->where('status', 'posted'))
                    ->where('debit', '>', 0)
                    ->get();
                foreach ($revAdjLines as $ral) {
                    $bKey = $ral->account_id.':'.($ral->cost_center_id ?? '0').':'.($ral->doctor_id ?? '0');
                    $alreadyClearedByBucket[$bKey] = max(0.0, round(($alreadyClearedByBucket[$bKey] ?? 0.0) - (float) $ral->debit, 2));
                    $totalAlreadyCleared = max(0.0, round($totalAlreadyCleared - (float) $ral->debit, 2));
                }
            }

            $remainingPool = round(max(0.0, $netPaymentPool - $totalAlreadyCleared), 2);
            if ($remainingPool <= 0) {
                continue;
            }

            $decomposed = $catalog->decomposePaymentToCreditLines($payment, $netPaymentPool, 1, $scopeFilter);
            if (empty($decomposed)) {
                continue;
            }

            $targetLines = [];
            $sumForPayment = 0.0;

            foreach ($decomposed as $line) {
                if ((int) $line['account_id'] === (int) $clearingAcc->id) {
                    continue;
                }
                $bKey = $line['account_id'].':'.($line['cost_center_id'] ?? '0').':'.($line['doctor_id'] ?? '0');
                $alreadyInBucket = $alreadyClearedByBucket[$bKey] ?? 0.0;
                $remainingAmt = max(0.0, round((float) $line['amount'] - $alreadyInBucket, 2));

                if ($remainingAmt <= 0) {
                    continue;
                }

                $allowedAmt = min($remainingAmt, round($remainingPool - $sumForPayment, 2));
                if ($allowedAmt <= 0) {
                    continue;
                }

                $line['amount'] = $allowedAmt;
                $targetLines[] = $line;
                $sumForPayment = round($sumForPayment + $allowedAmt, 2);
                $alreadyClearedByBucket[$bKey] = round($alreadyInBucket + $allowedAmt, 2);
            }

            if (empty($targetLines) || $sumForPayment <= 0) {
                continue;
            }

            $items[] = [
                'payment' => $payment,
                'clear_amount' => $sumForPayment,
                'lines' => $targetLines,
            ];
            $totalCleared = round($totalCleared + $sumForPayment, 2);

            foreach ($targetLines as $tl) {
                $acc = $accountsById->get($tl['account_id']);
                $key = (string) $tl['account_id'];
                if (! isset($summary[$key])) {
                    $summary[$key] = [
                        'code' => $acc?->code ?? '-',
                        'name' => $acc?->name ?? 'حساب غير معروف',
                        'amount' => 0.0,
                    ];
                }
                $summary[$key]['amount'] = round($summary[$key]['amount'] + $tl['amount'], 2);
            }
        }

        return [
            'payments_count' => count($items),
            'total_cleared_amount' => $totalCleared,
            'summary' => $summary,
            'items' => $items,
        ];
    }
}
