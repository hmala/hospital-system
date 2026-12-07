<?php

namespace App\Http\Controllers\Accounting;

use App\Exports\AccountLedgerExport;
use App\Http\Controllers\Controller;
use App\Models\Accounting\Account;
use App\Models\Accounting\AuditLog;
use App\Models\Accounting\CreditorCompany;
use App\Models\Accounting\Currency;
use App\Models\Accounting\JournalEntryLine;
use App\Models\Accounting\RevenueMapping;
use App\Models\Department;
use App\Models\DoctorSettlement;
use App\Models\Location;
use App\Models\OperationTheater;
use App\Models\SurgerySettlement;
use App\Services\Accounting\FinancialRoutingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class ChartOfAccountsController extends Controller
{
    /**
     * الحسابات الأساسية المحمية برمجياً في النظام المحاسبي الموحد (يُمنع حذفها حتى لو كانت فارغة)
     *
     * @var array<int, string>
     */
    protected const PROTECTED_SYSTEM_CODES = [
        '131',
        '132111', '132112',
        '134111', '134112', '134113',
        '23214', '232141', '232142', '2321420', '232142000',
        '2326111',
        '2328', '3263', '3312', '33551', '3361',
        '4312111', '4312112',
        '4312121', '4312122', '4312123', '4312124',
        '4312131', '4312132', '4312133', '4312134', '4312135',
        '4312141', '4312142', '4312143',
        '4312151', '4312152',
        '431216', '431217', '431218',
        '43551',
    ];

    protected function ensureDeleteAuthorized(): void
    {
        $user = Auth::user();
        if (! $user) {
            abort(403);
        }

        $allowed = $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'accountant'])
            || $user->can('manage accounting')
            || $user->can('view accounting')
            || $user->can('view staff settlements');

        if (! $allowed) {
            abort(403, 'غير مصرح لك بحذف حسابات من الدليل المحاسبي.');
        }
    }

    /**
     * تجميع معرفات الحسابات المرتبطة بجداول النظام التشغيلية لتجنب تكرار الاستعلامات
     *
     * @return array<string, array<int, bool>>
     */
    protected function loadLinkedAccountMaps(): array
    {
        $creditorCompanies = Schema::hasTable('creditor_companies')
            ? CreditorCompany::whereNotNull('account_id')->pluck('account_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all()
            : [];

        $departments = (Schema::hasTable('departments') && Schema::hasColumn('departments', 'revenue_account_id'))
            ? Department::whereNotNull('revenue_account_id')->pluck('revenue_account_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all()
            : [];

        $locations = (Schema::hasTable('locations') && Schema::hasColumn('locations', 'revenue_account_id'))
            ? Location::whereNotNull('revenue_account_id')->pluck('revenue_account_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all()
            : [];

        $theaters = (Schema::hasTable('operation_theaters') && Schema::hasColumn('operation_theaters', 'revenue_account_id'))
            ? OperationTheater::whereNotNull('revenue_account_id')->pluck('revenue_account_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all()
            : [];

        $doctorSettlements = (Schema::hasTable('doctor_settlements') && Schema::hasColumn('doctor_settlements', 'cash_box_account_id'))
            ? DoctorSettlement::whereNotNull('cash_box_account_id')->pluck('cash_box_account_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all()
            : [];

        $settlements = [];
        if (Schema::hasTable('surgery_settlements')) {
            $breakdowns = SurgerySettlement::whereNotNull('distribution_breakdown')->pluck('distribution_breakdown');
            foreach ($breakdowns as $bd) {
                if (! is_array($bd)) {
                    continue;
                }
                foreach ($bd['company_creditors'] ?? [] as $item) {
                    if (! empty($item['account_id'])) {
                        $settlements[(int) $item['account_id']] = true;
                    }
                }
                foreach ($bd['extra_line_items'] ?? [] as $item) {
                    if (! empty($item['account_id'])) {
                        $settlements[(int) $item['account_id']] = true;
                    }
                }
            }
        }

        $revenueMappings = Schema::hasTable('acc_revenue_mappings')
            ? RevenueMapping::where('is_active', true)->pluck('account_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all()
            : [];

        return compact('creditorCompanies', 'departments', 'locations', 'theaters', 'doctorSettlements', 'settlements', 'revenueMappings');
    }

    /**
     * التحقق من قابلية حذف حساب فرعي بأمان محاسبي ورقابي كامل
     *
     * @param  array<string, array<int, bool>>|null  $maps
     * @return array{can_delete: bool, reason: ?string}
     */
    protected function evaluateDeletionEligibility(Account $account, ?array $maps = null): array
    {
        if ($account->level < 5) {
            return ['can_delete' => false, 'reason' => 'لا يمكن حذف حسابات المستويات الرئيسية (1 إلى 4).'];
        }

        $childrenCount = isset($account->children_count) ? (int) $account->children_count : $account->children()->count();
        if ($childrenCount > 0) {
            return ['can_delete' => false, 'reason' => 'لا يمكن حذف هذا الحساب لوجود فروع متفرعة تحته.'];
        }

        $linesCount = isset($account->lines_count) ? (int) $account->lines_count : $account->lines()->count();
        if ($linesCount > 0) {
            return ['can_delete' => false, 'reason' => 'لا يمكن حذف هذا الحساب لوجود قيود ومبالغ مالية مسجلة عليه.'];
        }

        if (in_array($account->code, self::PROTECTED_SYSTEM_CODES, true)) {
            return ['can_delete' => false, 'reason' => 'هذا الحساب من الحسابات الأساسية المحمية برمجياً في النظام المحاسبي الموحد.'];
        }

        $maps ??= $this->loadLinkedAccountMaps();

        if (isset($maps['creditorCompanies'][$account->id])) {
            return ['can_delete' => false, 'reason' => 'هذا الحساب مرتبط بشركة دائنة؛ يمكن حذفه من واجهة الشركات الدائنة (232142) إذا كان فارغاً.'];
        }

        if (isset($maps['departments'][$account->id]) || isset($maps['locations'][$account->id]) || isset($maps['theaters'][$account->id])) {
            return ['can_delete' => false, 'reason' => 'لا يمكن حذف هذا الحساب لارتباطه بإعدادات قسم أو مخزن أو صالة عمليات.'];
        }

        if (isset($maps['doctorSettlements'][$account->id])) {
            return ['can_delete' => false, 'reason' => 'لا يمكن حذف هذا الحساب لارتباطه بسندات تسوية وصرف الكوادر الطبية.'];
        }

        if (isset($maps['settlements'][$account->id])) {
            return ['can_delete' => false, 'reason' => 'لا يمكن حذف هذا الحساب لارتباطه بشيت تصفية عملية جراحية محفوظ.'];
        }

        if (isset($maps['revenueMappings'][$account->id])) {
            return ['can_delete' => false, 'reason' => 'لا يمكن حذف هذا الحساب لارتباطه بقاعدة توجيه خدمات وإيرادات فعّالة.'];
        }

        return ['can_delete' => true, 'reason' => null];
    }

    public function index(Request $request)
    {
        app(FinancialRoutingService::class)->ensurePrivateCreditorsSplit();

        $search = $request->query('search');

        $accounts = Account::where('company_id', 1)
            ->withCount(['children', 'lines'])
            ->orderBy('code')
            ->get();

        $linkedMaps = $this->loadLinkedAccountMaps();
        $balancesMap = Account::getCompanyBalancesMap(1);

        $treeAccounts = $accounts->map(function (Account $acc) use ($linkedMaps, $balancesMap) {
            $delCheck = $this->evaluateDeletionEligibility($acc, $linkedMaps);

            return [
                'id' => $acc->id,
                'code' => $acc->code,
                'name' => $acc->name,
                'parent_id' => $acc->parent_id,
                'level' => $acc->level,
                'account_type' => $acc->account_type,
                'nature' => $acc->nature,
                'is_postable' => $acc->is_postable && $acc->children_count === 0,
                'is_active' => (bool) $acc->is_active,
                'children_count' => $acc->children_count,
                'lines_count' => $acc->lines_count,
                'balance' => $balancesMap[$acc->id] ?? 0.0,
                'can_delete' => $delCheck['can_delete'],
            ];
        })->values();

        $stats = [
            'total' => $accounts->count(),
            'postable' => $accounts->filter(fn (Account $a) => $a->is_postable && $a->children_count === 0)->count(),
            'headers' => $accounts->filter(fn (Account $a) => ! $a->is_postable || $a->children_count > 0)->count(),
            'assets' => $accounts->where('account_type', 'asset')->count(),
            'liabilities' => $accounts->where('account_type', 'liability')->count(),
            'equity' => $accounts->where('account_type', 'equity')->count(),
            'expenses' => $accounts->where('account_type', 'expense')->count(),
            'revenues' => $accounts->where('account_type', 'revenue')->count(),
        ];

        $defaultCurrency = Currency::getDefault();
        $foreignCurrency = Currency::where('is_default', false)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        return view('accounting.chart.index', compact(
            'treeAccounts',
            'stats',
            'search',
            'defaultCurrency',
            'foreignCurrency'
        ));
    }

    public function getDetails(Request $request, Account $account): JsonResponse
    {
        $account->load(['parent', 'children'])
            ->loadCount(['children', 'lines']);

        [$fromDate, $toDate] = $this->normalizeDateRange(
            $request->query('from_date'),
            $request->query('to_date')
        );

        $statementData = $this->buildAccountStatementData($account, $fromDate, $toDate, 200);
        $subtreeData = $this->buildSubtreeBalancesData($account, $fromDate, $toDate);

        $hasChildren = $account->children_count > 0;
        $hasTransactions = $account->lines_count > 0;
        $canPost = $account->is_postable && ! $hasChildren;
        $canAddBranch = ! $hasTransactions;

        $siblingBranches = [];
        if ($account->parent_id && $canPost) {
            $siblingBranches = Account::where('parent_id', $account->parent_id)
                ->where('id', '!=', $account->id)
                ->postable()
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
                ->map(fn (Account $sib) => [
                    'id' => $sib->id,
                    'code' => $sib->code,
                    'name' => $sib->name,
                ])
                ->values()
                ->all();
        }

        $deleteCheck = $this->evaluateDeletionEligibility($account);
        $isProtected = in_array($account->code, self::PROTECTED_SYSTEM_CODES, true);

        return response()->json([
            'success' => true,
            'account' => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'level' => $account->level,
                'account_type' => $account->account_type,
                'nature' => $account->nature,
                'is_postable' => $canPost,
                'is_active' => (bool) $account->is_active,
                'can_edit_name' => $account->level >= 5 && ! $isProtected,
                'can_toggle_active' => $account->level >= 5 && ! $hasChildren && ! $isProtected,
                'has_children' => $hasChildren,
                'has_transactions' => $hasTransactions,
                'can_add_branch' => $canAddBranch,
                'add_branch_block_reason' => $canAddBranch
                    ? null
                    : 'لا يمكن إضافة فرع تحت هذا الحساب لوجود قيود محاسبية مسجلة عليه مسبقاً.',
                'can_delete' => $deleteCheck['can_delete'],
                'delete_block_reason' => $deleteCheck['reason'],
                'parent' => $account->parent ? [
                    'id' => $account->parent->id,
                    'code' => $account->parent->code,
                    'name' => $account->parent->name,
                ] : null,
                'children_count' => $account->children_count,
                'lines_count' => $account->lines_count,
                'balance' => $account->getBalance(),
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'opening_balance' => $statementData['opening_balance'],
                'period_debit' => $statementData['period_debit'],
                'period_credit' => $statementData['period_credit'],
                'closing_balance' => $statementData['closing_balance'],
                'total_transactions_count' => $statementData['total_count'],
                'is_truncated' => $statementData['is_truncated'],
                'recent_transactions' => $statementData['lines'],
                'subtree_balances' => $subtreeData['rows'],
                'sibling_branches' => $siblingBranches,
                'statement_url' => route('accounting.chart.statement', $account->id),
                'export_ledger_url' => route('accounting.chart.export-ledger', $account->id),
            ],
        ]);
    }

    /**
     * طباعة كشف حساب أو كشف أرصدة الشجرة التدرجي من أي موضع في الشجرة
     */
    public function printStatement(Request $request, Account $account)
    {
        $mode = $request->query('mode') === 'balances' ? 'balances' : 'statement';
        [$fromDate, $toDate] = $this->normalizeDateRange(
            $request->query('from_date'),
            $request->query('to_date')
        );

        $statementData = $this->buildAccountStatementData($account, $fromDate, $toDate);
        $subtreeData = $this->buildSubtreeBalancesData($account, $fromDate, $toDate);

        $summary = [
            'opening_balance' => $statementData['opening_balance'],
            'period_debit' => $statementData['period_debit'],
            'period_credit' => $statementData['period_credit'],
            'closing_balance' => $statementData['closing_balance'],
        ];

        return view('accounting.chart.statement-print', compact(
            'account',
            'mode',
            'fromDate',
            'toDate',
            'statementData',
            'subtreeData',
            'summary'
        ));
    }

    /**
     * تصدير إكسل حقيقي (كشف الحركات أو كشف أرصدة الشجرة التدرجي) للحساب أو الفرع الحالي وكل ما تحته
     */
    public function exportLedger(Request $request, Account $account)
    {
        $mode = $request->query('mode') === 'balances' ? 'balances' : 'statement';
        [$fromDate, $toDate] = $this->normalizeDateRange(
            $request->query('from_date'),
            $request->query('to_date')
        );

        $data = $mode === 'balances'
            ? $this->buildSubtreeBalancesData($account, $fromDate, $toDate)
            : $this->buildAccountStatementData($account, $fromDate, $toDate);

        $prefix = $mode === 'balances' ? 'tree_balances_' : 'account_statement_';
        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', $account->code);
        $filename = $prefix.$safeCode.'_'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(
            new AccountLedgerExport($account, $mode, $data, $fromDate, $toDate),
            $filename
        );
    }

    /**
     * تنقية وتوحيد مدى التاريخ (من - إلى)
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function normalizeDateRange(mixed $from, mixed $to): array
    {
        $fromDate = is_string($from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : null;
        $toDate = is_string($to) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : null;

        if ($fromDate && $toDate && $fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        return [$fromDate, $toDate];
    }

    /**
     * بناء كشف الحركات والقيود التفصيلي للحساب (أو تجميعاً لكل فروع الأصل) مع رصيد أول المدة والرصيد التراكمي
     */
    private function buildAccountStatementData(Account $account, ?string $fromDate = null, ?string $toDate = null, ?int $limit = null): array
    {
        $targetIds = $account->getDescendantIds(true);
        $openingBalance = $fromDate
            ? round($account->getBalance(null, Carbon::parse($fromDate)->subDay()->toDateString()), 2)
            : 0.0;

        $lines = JournalEntryLine::query()
            ->select('acc_journal_entry_lines.*')
            ->join('acc_journal_entries', 'acc_journal_entries.id', '=', 'acc_journal_entry_lines.journal_entry_id')
            ->whereIn('acc_journal_entry_lines.account_id', $targetIds)
            ->where('acc_journal_entries.status', 'posted')
            ->when($fromDate, fn ($q) => $q->where('acc_journal_entries.date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->where('acc_journal_entries.date', '<=', $toDate))
            ->with(['entry', 'costCenter', 'account'])
            ->orderBy('acc_journal_entries.date')
            ->orderBy('acc_journal_entry_lines.id')
            ->get();

        $running = $openingBalance;
        $periodDebit = 0.0;
        $periodCredit = 0.0;
        $formatted = [];

        foreach ($lines as $line) {
            $debit = (float) $line->debit;
            $credit = (float) $line->credit;
            $periodDebit += $debit;
            $periodCredit += $credit;

            $delta = $account->nature === 'debit' ? ($debit - $credit) : ($credit - $debit);
            $running = round($running + $delta, 2);

            $formatted[] = [
                'id' => $line->id,
                'entry_id' => $line->journal_entry_id,
                'print_url' => $line->journal_entry_id ? route('accounting.vouchers.print', $line->journal_entry_id) : null,
                'account_code' => $line->account?->code ?? $account->code,
                'account_name' => $line->account?->name ?? $account->name,
                'entry_number' => $line->entry ? $line->entry->entry_number : '-',
                'date' => $line->entry ? $line->entry->date->format('Y-m-d') : '-',
                'description' => $line->description ?: ($line->entry ? $line->entry->description : ''),
                'cost_center' => $line->costCenter ? $line->costCenter->name : '-',
                'debit' => $debit,
                'credit' => $credit,
                'running_balance' => $running,
                'status' => $line->entry ? $line->entry->status : 'posted',
            ];
        }

        $totalCount = count($formatted);
        $isTruncated = $limit !== null && $totalCount > $limit;
        if ($isTruncated) {
            $formatted = array_slice($formatted, -$limit);
        }

        return [
            'opening_balance' => $openingBalance,
            'period_debit' => round($periodDebit, 2),
            'period_credit' => round($periodCredit, 2),
            'closing_balance' => round($running, 2),
            'total_count' => $totalCount,
            'is_truncated' => $isTruncated,
            'lines' => $formatted,
        ];
    }

    /**
     * بناء كشف أرصدة الشجرة التدرجي من الحساب المحدد نزولاً إلى آخر فرع
     */
    private function buildSubtreeBalancesData(Account $root, ?string $fromDate = null, ?string $toDate = null): array
    {
        $descendantIds = $root->getDescendantIds(true);
        $accounts = Account::whereIn('id', $descendantIds)
            ->withCount(['children', 'lines'])
            ->get()
            ->keyBy('id');

        $openingSums = collect();
        if ($fromDate) {
            $beforeDate = Carbon::parse($fromDate)->subDay()->toDateString();
            $openingSums = JournalEntryLine::query()
                ->selectRaw('acc_journal_entry_lines.account_id, COALESCE(SUM(acc_journal_entry_lines.debit), 0) as sum_debit, COALESCE(SUM(acc_journal_entry_lines.credit), 0) as sum_credit')
                ->join('acc_journal_entries', 'acc_journal_entries.id', '=', 'acc_journal_entry_lines.journal_entry_id')
                ->whereIn('acc_journal_entry_lines.account_id', $descendantIds)
                ->where('acc_journal_entries.status', 'posted')
                ->where('acc_journal_entries.date', '<=', $beforeDate)
                ->groupBy('acc_journal_entry_lines.account_id')
                ->get()
                ->keyBy('account_id');
        }

        $periodSums = JournalEntryLine::query()
            ->selectRaw('acc_journal_entry_lines.account_id, COALESCE(SUM(acc_journal_entry_lines.debit), 0) as sum_debit, COALESCE(SUM(acc_journal_entry_lines.credit), 0) as sum_credit')
            ->join('acc_journal_entries', 'acc_journal_entries.id', '=', 'acc_journal_entry_lines.journal_entry_id')
            ->whereIn('acc_journal_entry_lines.account_id', $descendantIds)
            ->where('acc_journal_entries.status', 'posted')
            ->when($fromDate, fn ($q) => $q->where('acc_journal_entries.date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->where('acc_journal_entries.date', '<=', $toDate))
            ->groupBy('acc_journal_entry_lines.account_id')
            ->get()
            ->keyBy('account_id');

        $openDebit = [];
        $openCredit = [];
        $perDebit = [];
        $perCredit = [];

        foreach ($accounts as $id => $acc) {
            $oRow = $openingSums->get($id);
            $pRow = $periodSums->get($id);
            $openDebit[$id] = (float) ($oRow->sum_debit ?? 0);
            $openCredit[$id] = (float) ($oRow->sum_credit ?? 0);
            $perDebit[$id] = (float) ($pRow->sum_debit ?? 0);
            $perCredit[$id] = (float) ($pRow->sum_credit ?? 0);
        }

        foreach ($accounts->sortByDesc('level') as $id => $acc) {
            $parentId = $acc->parent_id;
            if ($parentId && $accounts->has($parentId)) {
                $openDebit[$parentId] += $openDebit[$id];
                $openCredit[$parentId] += $openCredit[$id];
                $perDebit[$parentId] += $perDebit[$id];
                $perCredit[$parentId] += $perCredit[$id];
            }
        }

        $childrenByParent = $accounts->groupBy(fn (Account $a) => (int) ($a->parent_id ?? 0));
        $rows = [];

        $walk = function (int $nodeId, int $depth) use (&$walk, &$rows, $accounts, $childrenByParent, $openDebit, $openCredit, $perDebit, $perCredit) {
            /** @var Account|null $acc */
            $acc = $accounts->get($nodeId);
            if (! $acc) {
                return;
            }

            $oD = $openDebit[$nodeId] ?? 0.0;
            $oC = $openCredit[$nodeId] ?? 0.0;
            $pD = $perDebit[$nodeId] ?? 0.0;
            $pC = $perCredit[$nodeId] ?? 0.0;

            $openBal = $acc->nature === 'debit' ? ($oD - $oC) : ($oC - $oD);
            $delta = $acc->nature === 'debit' ? ($pD - $pC) : ($pC - $pD);
            $closeBal = $openBal + $delta;

            $rows[] = [
                'id' => $acc->id,
                'code' => $acc->code,
                'name' => $acc->name,
                'level' => (int) $acc->level,
                'depth' => $depth,
                'nature' => $acc->nature,
                'account_type' => $acc->account_type,
                'is_postable' => $acc->is_postable && $acc->children_count === 0,
                'has_children' => $acc->children_count > 0,
                'is_active' => (bool) $acc->is_active,
                'children_count' => (int) $acc->children_count,
                'lines_count' => (int) $acc->lines_count,
                'opening_balance' => round($openBal, 2),
                'period_debit' => round($pD, 2),
                'period_credit' => round($pC, 2),
                'closing_balance' => round($closeBal, 2),
            ];

            $kids = $childrenByParent->get($nodeId, collect())
                ->sort(fn (Account $a, Account $b) => strnatcasecmp($a->code, $b->code));

            foreach ($kids as $child) {
                $walk((int) $child->id, $depth + 1);
            }
        };

        $walk((int) $root->id, 0);

        return [
            'rows' => $rows,
        ];
    }

    public function suggestCode(Request $request): JsonResponse
    {
        $parentId = $request->query('parent_id');
        $parent = Account::find($parentId);

        if (! $parent) {
            return response()->json(['success' => false, 'message' => 'الحساب الأصل غير موجود'], 404);
        }

        if ($parent->lines()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن إضافة فرع تحت هذا الحساب لوجود قيود محاسبية مسجلة عليه مسبقاً.',
            ], 422);
        }

        // استخراج أعلى رقم لاحق رقمياً لمنع تكرار الكود عند الوصول لرقم 10 (مثل 2321429 -> 23214210)
        $childCodes = Account::where('parent_id', $parent->id)->pluck('code');
        $maxSeq = 0;

        foreach ($childCodes as $childCode) {
            if (strlen($childCode) > strlen($parent->code) && str_starts_with($childCode, $parent->code)) {
                $suffix = substr($childCode, strlen($parent->code));
                if ($suffix !== '' && ctype_digit($suffix) && ! (strlen($suffix) > 1 && str_starts_with($suffix, '0'))) {
                    $num = (int) $suffix;
                    if ($num > $maxSeq) {
                        $maxSeq = $num;
                    }
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        $companyId = $parent->company_id ?? 1;
        do {
            $nextCode = $parent->code.$nextSeq;
            $nextSeq++;
        } while (Account::where('company_id', $companyId)->where('code', $nextCode)->exists());

        $level = $parent->level + 1;
        $isPostable = ($level >= 5);

        return response()->json([
            'success' => true,
            'suggested_code' => $nextCode,
            'level' => $level,
            'is_postable' => $isPostable,
            'account_type' => $parent->account_type,
            'nature' => $parent->nature,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'parent_id' => 'required|exists:acc_accounts,id',
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('acc_accounts', 'code')->where('company_id', 1),
            ],
            'name' => 'required|string|max:255',
        ], [
            'parent_id.required' => 'يجب اختيار الحساب الأصل.',
            'code.required' => 'رقم / كود الحساب مطلوب.',
            'code.unique' => 'رقم الحساب هذا مستخدم مسبقاً، يرجى اختيار رقم آخر.',
            'name.required' => 'اسم الحساب مطلوب.',
        ]);

        $parent = Account::findOrFail($validated['parent_id']);

        if ($parent->lines()->exists()) {
            return back()->withInput()->withErrors([
                'parent_id' => 'لا يمكن إضافة فرع تحت هذا الحساب لوجود قيود محاسبية مسجلة عليه مسبقاً.',
            ]);
        }

        $level = $parent->level + 1;
        $isPostable = ($level >= 5);

        DB::transaction(function () use ($validated, $parent, $level, $isPostable) {
            // Once an account has a branch, it becomes an aggregate origin and cannot accept direct journal entries
            if ($parent->is_postable) {
                $parent->update(['is_postable' => false]);
            }

            Account::create([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'parent_id' => $parent->id,
                'level' => $level,
                'account_type' => $parent->account_type,
                'nature' => $parent->nature,
                'is_postable' => $isPostable,
                'is_active' => true,
                'company_id' => 1,
            ]);
        });

        return redirect()->route('accounting.chart.index')
            ->with('success', "تمت إضافة الفرع ({$validated['name']} - {$validated['code']}) تحت الأصل ({$parent->name}) بنجاح.");
    }

    /**
     * نقل وإعادة توجيه سطر قيد من فرع إلى فرع شقيق مطابق في النوع والطبيعة
     */
    public function reclassifyLine(Request $request, JournalEntryLine $line): JsonResponse
    {
        $validated = $request->validate([
            'target_account_id' => 'required|exists:acc_accounts,id',
        ], [
            'target_account_id.required' => 'يرجى اختيار الحساب الهدف لنقل السطر.',
        ]);

        $line->load('account');
        $source = $line->account;
        $target = Account::findOrFail($validated['target_account_id']);

        if (! $target->canReceiveEntries()) {
            return response()->json([
                'success' => false,
                'message' => "الحساب الهدف ({$target->code} - {$target->name}) لا يقبل القيود المباشرة.",
            ], 422);
        }

        if ($source && ($source->account_type !== $target->account_type || $source->nature !== $target->nature)) {
            return response()->json([
                'success' => false,
                'message' => 'لا يمكن نقل السطر إلى حساب يختلف في النوع أو الطبيعة المحاسبية.',
            ], 422);
        }

        if ($source && (int) $source->id === (int) $target->id) {
            return response()->json([
                'success' => true,
                'message' => 'السطر مقيد بالفعل على هذا الحساب.',
            ]);
        }

        DB::transaction(function () use ($line, $source, $target) {
            $line->update(['account_id' => $target->id]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'reclassify_line',
                'auditable_type' => JournalEntryLine::class,
                'auditable_id' => $line->id,
                'old_values' => ['account_id' => $source?->id, 'account_code' => $source?->code],
                'new_values' => ['account_id' => $target->id, 'account_code' => $target->code],
                'reason' => "نقل سطر القيد من ({$source?->code} - {$source?->name}) إلى ({$target->code} - {$target->name})",
                'ip_address' => request()?->ip(),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => "تم نقل السطر بنجاح إلى ({$target->code} - {$target->name}).",
        ]);
    }

    /**
     * معالج تفريع حساب نهائي يحتوي على قيود مسبقة إلى فرعين وترحيل قيوده السابقة إليهما
     */
    public function splitWithEntries(Request $request, Account $account)
    {
        $companyId = $account->company_id ?? 1;

        $validated = $request->validate([
            'branch1_code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('acc_accounts', 'code')->where('company_id', $companyId),
            ],
            'branch1_name' => 'required|string|max:255',
            'branch2_code' => [
                'required',
                'string',
                'max:30',
                'different:branch1_code',
                Rule::unique('acc_accounts', 'code')->where('company_id', $companyId),
            ],
            'branch2_name' => 'required|string|max:255',
            'target_branch' => 'required|in:1,2',
        ], [
            'branch1_code.required' => 'كود الفرع الأول مطلوب.',
            'branch1_code.unique' => 'كود الفرع الأول مستخدم مسبقاً.',
            'branch1_name.required' => 'اسم الفرع الأول مطلوب.',
            'branch2_code.required' => 'كود الفرع الثاني مطلوب.',
            'branch2_code.different' => 'يجب أن يختلف كود الفرع الثاني عن الأول.',
            'branch2_code.unique' => 'كود الفرع الثاني مستخدم مسبقاً.',
            'branch2_name.required' => 'اسم الفرع الثاني مطلوب.',
        ]);

        if ($account->children()->exists()) {
            return back()->with('error', 'هذا الحساب متفرّع مسبقاً ولا يحتاج لمعالج التفريع.');
        }

        $movedCount = 0;

        DB::transaction(function () use ($account, $validated, &$movedCount, $companyId) {
            $account->update(['is_postable' => false]);
            $childLevel = $account->level + 1;

            $branch1 = Account::create([
                'code' => $validated['branch1_code'],
                'name' => $validated['branch1_name'],
                'parent_id' => $account->id,
                'level' => $childLevel,
                'account_type' => $account->account_type,
                'nature' => $account->nature,
                'is_postable' => true,
                'is_active' => true,
                'company_id' => $companyId,
            ]);

            $branch2 = Account::create([
                'code' => $validated['branch2_code'],
                'name' => $validated['branch2_name'],
                'parent_id' => $account->id,
                'level' => $childLevel,
                'account_type' => $account->account_type,
                'nature' => $account->nature,
                'is_postable' => true,
                'is_active' => true,
                'company_id' => $companyId,
            ]);

            $chosenBranch = $validated['target_branch'] === '2' ? $branch2 : $branch1;

            $movedCount = $account->lines()->update(['account_id' => $chosenBranch->id]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'split_with_entries',
                'auditable_type' => Account::class,
                'auditable_id' => $account->id,
                'old_values' => ['code' => $account->code, 'lines_count' => $movedCount],
                'new_values' => [
                    'branch1' => "{$branch1->code} - {$branch1->name}",
                    'branch2' => "{$branch2->code} - {$branch2->name}",
                    'moved_to' => $chosenBranch->code,
                ],
                'reason' => "تفريع الحساب ({$account->code}) وترحيل ({$movedCount}) سطر قيد إلى ({$chosenBranch->code})",
                'ip_address' => request()?->ip(),
            ]);
        });

        return redirect()->route('accounting.chart.index')
            ->with('success', "تم تفريع الحساب ({$account->code} - {$account->name}) إلى فرعين وترحيل ({$movedCount}) سطر قيد بنجاح.");
    }

    /**
     * حذف حساب فرعي غير مستخدم (بلا قيود ولا فروع ولا ارتباطات تشغيلية أو نظامية)
     * مع إعادة قابلية التقييد للحساب الأب إذا لم يبقَ تحته فروع.
     */
    public function destroy(Account $account, FinancialRoutingService $routingService)
    {
        $this->ensureDeleteAuthorized();

        $account->load('parent')->loadCount(['children', 'lines']);
        $check = $this->evaluateDeletionEligibility($account);

        if (! $check['can_delete']) {
            return back()->with('error', $check['reason']);
        }

        $code = $account->code;
        $name = $account->name;
        $accountId = $account->id;
        $parent = $account->parent;

        DB::transaction(function () use ($account, $parent, $code, $name, $accountId, $routingService) {
            $account->delete();
            $routingService->syncParentPostableAfterChildRemoval($parent);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'delete_unused_account',
                'auditable_type' => Account::class,
                'auditable_id' => $accountId,
                'old_values' => ['code' => $code, 'name' => $name, 'parent_id' => $parent?->id],
                'new_values' => null,
                'reason' => "حذف حساب فرعي فارغ من الشجرة ({$code} - {$name})",
                'ip_address' => request()?->ip(),
            ]);
        });

        return redirect()->route('accounting.chart.index')
            ->with('success', "تم حذف الحساب الفرعي ({$code} - {$name}) من شجرة الحسابات بنجاح.");
    }

    /**
     * تعديل اسم حساب فرعي (مستوى 5 فأعلى غير محمي برمجياً) مع توثيق التدقيق
     */
    public function update(Request $request, Account $account)
    {
        if ($account->level < 5 || in_array($account->code, self::PROTECTED_SYSTEM_CODES, true)) {
            return back()->with('error', 'لا يمكن تعديل مسميات الحسابات الرئيسية أو الحسابات النظامية المحمية.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ], [
            'name.required' => 'اسم الحساب مطلوب.',
        ]);

        $oldName = $account->name;
        $newName = trim($validated['name']);

        if ($oldName === $newName) {
            return redirect()->route('accounting.chart.index')
                ->with('info', 'لم يطرأ تغيير على اسم الحساب.');
        }

        DB::transaction(function () use ($account, $oldName, $newName) {
            $account->update(['name' => $newName]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'update_account_name',
                'auditable_type' => Account::class,
                'auditable_id' => $account->id,
                'old_values' => ['name' => $oldName],
                'new_values' => ['name' => $newName],
                'reason' => "تعديل اسم الحساب ({$account->code}) من ({$oldName}) إلى ({$newName})",
                'ip_address' => request()?->ip(),
            ]);
        });

        return redirect()->route('accounting.chart.index')
            ->with('success', "تم تعديل اسم الحساب ({$account->code}) إلى ({$newName}) بنجاح.");
    }

    /**
     * تفعيل أو إيقاف حساب فرعي نهائي (غير محمي برمجياً) لمنع التقييد الجديد عليه دون المساس بالقيود السابقة
     */
    public function toggleActive(Account $account)
    {
        if ($account->level < 5 || $account->children()->exists() || in_array($account->code, self::PROTECTED_SYSTEM_CODES, true)) {
            return back()->with('error', 'لا يمكن إيقاف الحسابات الرئيسية أو المتفرعة أو الحسابات النظامية المحمية.');
        }

        if ($account->is_active && Schema::hasTable('acc_revenue_mappings') && RevenueMapping::where('account_id', $account->id)->where('is_active', true)->exists()) {
            return back()->with('error', 'لا يمكن إيقاف هذا الحساب لارتباطه بقاعدة توجيه خدمات وإيرادات؛ يرجى تغيير الربط أولاً.');
        }

        $oldActive = (bool) $account->is_active;
        $newActive = ! $oldActive;

        DB::transaction(function () use ($account, $oldActive, $newActive) {
            $account->update(['is_active' => $newActive]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'toggle_account_active',
                'auditable_type' => Account::class,
                'auditable_id' => $account->id,
                'old_values' => ['is_active' => $oldActive],
                'new_values' => ['is_active' => $newActive],
                'reason' => ($newActive ? 'إعادة تفعيل' : 'إيقاف')." الحساب ({$account->code} - {$account->name})",
                'ip_address' => request()?->ip(),
            ]);
        });

        $statusLabel = $newActive ? 'تفعيل' : 'إيقاف';

        return redirect()->route('accounting.chart.index')
            ->with('success', "تم {$statusLabel} الحساب ({$account->code} - {$account->name}) بنجاح.");
    }

    /**
     * تصدير دليل الحسابات الكامل مع الأرصدة الحالية بصيغة CSV متوافقة مع Excel العربي
     */
    public function exportCsv()
    {
        $accounts = Account::where('company_id', 1)
            ->withCount('children')
            ->orderBy('code')
            ->get();

        $balancesMap = Account::getCompanyBalancesMap(1);

        $typeLabels = [
            'asset' => 'أصول',
            'liability' => 'التزامات',
            'equity' => 'حقوق ملكية',
            'expense' => 'استخدامات / مصروفات',
            'revenue' => 'موارد / إيرادات',
        ];

        $filename = 'chart_of_accounts_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($accounts, $balancesMap, $typeLabels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['كود الحساب', 'اسم الحساب', 'المستوى', 'التبويب', 'الطبيعة', 'يقبل القيود', 'الحالة', 'الرصيد الحالي (د.ع)']);

            foreach ($accounts as $acc) {
                $isPostable = $acc->is_postable && $acc->children_count === 0;
                fputcsv($out, [
                    $acc->code,
                    $acc->name,
                    $acc->level,
                    $typeLabels[$acc->account_type] ?? $acc->account_type,
                    $acc->nature === 'debit' ? 'مدين' : 'دائن',
                    $isPostable ? 'نعم (فرع نهائي)' : 'لا (تجميعي)',
                    $acc->is_active ? 'فعّال' : 'موقوف',
                    number_format((float) ($balancesMap[$acc->id] ?? 0), 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
