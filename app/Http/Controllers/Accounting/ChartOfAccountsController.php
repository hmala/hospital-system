<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Accounting\Account;
use App\Models\Accounting\AuditLog;
use App\Models\Accounting\CreditorCompany;
use App\Models\Accounting\Currency;
use App\Models\Accounting\JournalEntryLine;
use App\Models\Department;
use App\Models\DoctorSettlement;
use App\Models\Location;
use App\Models\OperationTheater;
use App\Models\SurgerySettlement;
use App\Services\Accounting\FinancialRoutingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

        return compact('creditorCompanies', 'departments', 'locations', 'theaters', 'doctorSettlements', 'settlements');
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

        $treeAccounts = $accounts->map(function (Account $acc) use ($linkedMaps) {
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
                'children_count' => $acc->children_count,
                'lines_count' => $acc->lines_count,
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

    public function getDetails(Account $account): JsonResponse
    {
        $account->load(['parent', 'children'])
            ->loadCount(['children', 'lines']);

        $balance = $account->getBalance();
        $hasChildren = $account->children_count > 0;
        $hasTransactions = $account->lines_count > 0;
        $canPost = $account->is_postable && ! $hasChildren;
        $canAddBranch = ! $hasTransactions;

        // Recent 30 transactions (if header/origin, aggregate actual tree descendants by parent_id)
        $linesQuery = $hasChildren
            ? JournalEntryLine::with(['entry', 'costCenter', 'account'])
                ->whereIn('account_id', $account->getDescendantIds(true))
            : $account->lines()->with(['entry', 'costCenter', 'account']);

        $recentLines = $linesQuery
            ->latest('id')
            ->take(30)
            ->get()
            ->map(function ($line) {
                return [
                    'id' => $line->id,
                    'account_code' => $line->account?->code,
                    'entry_number' => $line->entry ? $line->entry->entry_number : '-',
                    'date' => $line->entry ? $line->entry->date->format('Y-m-d') : '-',
                    'description' => $line->description ?: ($line->entry ? $line->entry->description : ''),
                    'cost_center' => $line->costCenter ? $line->costCenter->name : '-',
                    'debit' => (float) $line->debit,
                    'credit' => (float) $line->credit,
                    'status' => $line->entry ? $line->entry->status : 'posted',
                ];
            });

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
                'balance' => $balance,
                'recent_transactions' => $recentLines,
                'sibling_branches' => $siblingBranches,
            ],
        ]);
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
        do {
            $nextCode = $parent->code.$nextSeq;
            $nextSeq++;
        } while (Account::where('code', $nextCode)->exists());

        $level = min(strlen($nextCode), 6);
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
            'code' => 'required|string|max:30|unique:acc_accounts,code',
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

        $level = min(strlen($validated['code']), 6);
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
        $validated = $request->validate([
            'branch1_code' => 'required|string|max:30|unique:acc_accounts,code',
            'branch1_name' => 'required|string|max:255',
            'branch2_code' => 'required|string|max:30|different:branch1_code|unique:acc_accounts,code',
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

        DB::transaction(function () use ($account, $validated, &$movedCount) {
            $companyId = $account->company_id ?? 1;

            $account->update(['is_postable' => false]);

            $branch1 = Account::create([
                'code' => $validated['branch1_code'],
                'name' => $validated['branch1_name'],
                'parent_id' => $account->id,
                'level' => min(strlen($validated['branch1_code']), 6),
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
                'level' => min(strlen($validated['branch2_code']), 6),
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
}
