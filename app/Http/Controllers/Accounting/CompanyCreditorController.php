<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Accounting\AuditLog;
use App\Models\Accounting\CreditorCompany;
use App\Models\Accounting\JournalEntryLine;
use App\Models\SurgerySettlement;
use App\Services\Accounting\FinancialRoutingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CompanyCreditorController extends Controller
{
    protected function ensureAuthorized(): void
    {
        $user = Auth::user();
        if (! $user) {
            abort(403);
        }

        $allowed = $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin', 'accountant'])
            || $user->can('view staff settlements')
            || $user->can('review surgery prices')
            || $user->can('view accounting')
            || $user->can('manage accounting');

        if (! $allowed) {
            abort(403, 'غير مصرح لك بالوصول إلى واجهة الشركات.');
        }
    }

    public function index(Request $request, FinancialRoutingService $routingService)
    {
        $this->ensureAuthorized();
        $parentAccount = $routingService->ensureSupplierParentAccount();

        $search = trim((string) $request->query('search', ''));
        $category = trim((string) $request->query('category', ''));
        $status = $request->query('status', 'all');

        $allCompanies = CreditorCompany::with(['account' => fn ($q) => $q->withCount('children')])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $accountIds = $allCompanies->pluck('account_id')->filter()->unique()->values();
        $ledgerAggregates = $accountIds->isEmpty()
            ? collect()
            : JournalEntryLine::query()
                ->selectRaw('account_id, COALESCE(SUM(credit), 0) as total_credit, COALESCE(SUM(debit), 0) as total_debit, COUNT(*) as entries_count')
                ->whereIn('account_id', $accountIds)
                ->groupBy('account_id')
                ->get()
                ->keyBy('account_id');

        $referencedCompanyIds = [];
        $referencedAccountIds = [];
        if (Schema::hasTable('surgery_settlements')) {
            $breakdowns = SurgerySettlement::whereNotNull('distribution_breakdown')
                ->pluck('distribution_breakdown');
            foreach ($breakdowns as $bd) {
                if (! is_array($bd)) {
                    continue;
                }
                foreach ($bd['company_creditors'] ?? [] as $item) {
                    if (! empty($item['company_id'])) {
                        $referencedCompanyIds[(int) $item['company_id']] = true;
                    }
                    if (! empty($item['account_id'])) {
                        $referencedAccountIds[(int) $item['account_id']] = true;
                    }
                }
            }
        }

        $enrichedAll = $allCompanies->map(function (CreditorCompany $company) use ($ledgerAggregates, $referencedCompanyIds, $referencedAccountIds) {
            $agg = $company->account_id ? $ledgerAggregates->get($company->account_id) : null;
            $credit = (float) ($agg->total_credit ?? 0);
            $debit = (float) ($agg->total_debit ?? 0);
            $entriesCount = (int) ($agg->entries_count ?? 0);
            $hasChildren = (int) ($company->account?->children_count ?? 0) > 0;
            $inSettlement = isset($referencedCompanyIds[$company->id])
                || ($company->account_id && isset($referencedAccountIds[$company->account_id]));

            $company->setAttribute('total_credit', $credit);
            $company->setAttribute('total_debit', $debit);
            $company->setAttribute('net_balance', round($credit - $debit, 2));
            $company->setAttribute('entries_count', $entriesCount);
            $company->setAttribute('can_delete', $entriesCount === 0 && ! $hasChildren && ! $inSettlement);

            return $company;
        });

        $stats = [
            'total_companies' => $enrichedAll->count(),
            'active_companies' => $enrichedAll->where('is_active', true)->count(),
            'total_credited' => round((float) $enrichedAll->sum('total_credit'), 2),
            'total_debited' => round((float) $enrichedAll->sum('total_debit'), 2),
            'net_payable_balance' => round((float) $parentAccount->getBalance(), 2),
        ];

        $categories = $enrichedAll->pluck('category')->filter()->unique()->values();

        $companies = $enrichedAll->filter(function (CreditorCompany $company) use ($search, $category, $status) {
            if ($status === 'active' && ! $company->is_active) {
                return false;
            }
            if ($status === 'inactive' && $company->is_active) {
                return false;
            }
            if ($category !== '' && $company->category !== $category) {
                return false;
            }
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $company->name,
                    $company->account?->code,
                    $company->category,
                    $company->contact_person,
                    $company->phone,
                ])));

                return str_contains($haystack, $needle);
            }

            return true;
        })->values();

        return view('accounting.companies.index', compact(
            'companies',
            'parentAccount',
            'stats',
            'categories',
            'search',
            'category',
            'status'
        ));
    }

    public function store(Request $request, FinancialRoutingService $routingService)
    {
        $this->ensureAuthorized();

        $validated = $request->validate([
            'name' => 'required|string|max:190|unique:creditor_companies,name',
            'category' => 'nullable|string|max:100',
            'contact_person' => 'nullable|string|max:190',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:190',
            'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ], [
            'name.required' => 'اسم الشركة مطلوب.',
            'name.unique' => 'هذه الشركة مسجلة مسبقاً في واجهة الشركات.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
        ]);

        $company = DB::transaction(function () use ($validated, $routingService) {
            $subAccount = $routingService->createCreditorCompanySubAccount(trim($validated['name']));

            return CreditorCompany::create([
                'name' => trim($validated['name']),
                'account_id' => $subAccount->id,
                'category' => $validated['category'] ?? null,
                'contact_person' => $validated['contact_person'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'is_active' => true,
                'created_by' => Auth::id(),
            ]);
        });

        $company->load('account');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'company' => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'account_id' => $company->account_id,
                    'account_code' => $company->account?->code,
                ],
            ]);
        }

        return redirect()
            ->route('accounting.companies.index')
            ->with('success', "تمت إضافة الشركة ({$company->name}) وإنشاء حسابها الفرعي في شجرة الحسابات برقم ({$company->account?->code}) تحت 232142.");
    }

    public function update(Request $request, CreditorCompany $company)
    {
        $this->ensureAuthorized();

        $validated = $request->validate([
            'name' => 'required|string|max:190|unique:creditor_companies,name,'.$company->id,
            'category' => 'nullable|string|max:100',
            'contact_person' => 'nullable|string|max:190',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:190',
            'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ], [
            'name.required' => 'اسم الشركة مطلوب.',
            'name.unique' => 'يوجد شركة أخرى مسجلة بهذا الاسم.',
        ]);

        DB::transaction(function () use ($company, $validated) {
            $cleanName = trim($validated['name']);
            $company->update([
                'name' => $cleanName,
                'category' => $validated['category'] ?? null,
                'contact_person' => $validated['contact_person'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($company->account) {
                $company->account->update(['name' => $cleanName]);
            }
        });

        return redirect()
            ->route('accounting.companies.index')
            ->with('success', "تم تحديث بيانات الشركة ({$company->name}) ومزامنة اسم حسابها المحاسبي بنجاح.");
    }

    public function toggle(CreditorCompany $company)
    {
        $this->ensureAuthorized();

        $newState = ! $company->is_active;
        DB::transaction(function () use ($company, $newState) {
            $company->update(['is_active' => $newState]);
            if ($company->account) {
                $company->account->update(['is_active' => $newState]);
            }
        });

        $label = $newState ? 'تفعيل' : 'إيقاف';

        return redirect()
            ->route('accounting.companies.index')
            ->with('success', "تم {$label} حساب الشركة ({$company->name}) بنجاح.");
    }

    public function show(Request $request, CreditorCompany $company, FinancialRoutingService $routingService)
    {
        $this->ensureAuthorized();
        $company->load('account');

        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $linesQuery = JournalEntryLine::with(['entry', 'costCenter', 'patient.user'])
            ->where('account_id', $company->account_id)
            ->when($dateFrom, function ($q) use ($dateFrom) {
                $q->whereHas('entry', fn ($e) => $e->whereDate('date', '>=', $dateFrom));
            })
            ->when($dateTo, function ($q) use ($dateTo) {
                $q->whereHas('entry', fn ($e) => $e->whereDate('date', '<=', $dateTo));
            })
            ->latest('id');

        $lines = $linesQuery->get();

        $totalCredit = (float) $lines->sum('credit');
        $totalDebit = (float) $lines->sum('debit');
        $netBalance = round($totalCredit - $totalDebit, 2);

        $hasAnyLines = $company->account_id
            ? JournalEntryLine::where('account_id', $company->account_id)->exists()
            : false;
        $hasChildren = $company->account ? $company->account->children()->exists() : false;
        $inSettlement = $routingService->isAccountOrCompanyReferencedInSettlements(
            (int) ($company->account_id ?? 0),
            $company->id
        );
        $canDelete = ! $hasAnyLines && ! $hasChildren && ! $inSettlement;

        return view('accounting.companies.show', compact(
            'company',
            'lines',
            'totalCredit',
            'totalDebit',
            'netBalance',
            'dateFrom',
            'dateTo',
            'canDelete'
        ));
    }

    /**
     * حذف الشركة وحسابها الفرعي نهائياً إذا لم تكن مرتبطة بأي قيود مالية أو شيتات عمليات؛
     * وفي حال وجود مبالغ/قيود يتم منع الحذف والتوجيه لخيار الإيقاف.
     */
    public function destroy(CreditorCompany $company, FinancialRoutingService $routingService)
    {
        $this->ensureAuthorized();

        $company->load('account');
        $account = $company->account;

        if ($account && $account->lines()->exists()) {
            return back()->with('error', "لا يمكن حذف الشركة ({$company->name}) لوجود قيود أو مبالغ مالية مسجلة على حسابها؛ استخدم خيار (إيقاف) بدلاً من الحذف.");
        }

        if ($account && $account->children()->exists()) {
            return back()->with('error', "لا يمكن حذف الشركة ({$company->name}) لوجود حسابات فرعية متفرعة تحت حسابها ({$account->code}).");
        }

        if ($routingService->isAccountOrCompanyReferencedInSettlements((int) ($account?->id ?? 0), $company->id)) {
            return back()->with('error', "لا يمكن حذف الشركة ({$company->name}) لارتباطها بشيت تصفية عملية جراحية؛ استخدم خيار (إيقاف) بدلاً من الحذف.");
        }

        $companyName = $company->name;
        $accountCode = $account?->code;

        DB::transaction(function () use ($company, $account, $companyName, $accountCode, $routingService) {
            $company->delete();

            if ($account) {
                $parent = $account->parent;
                $accountId = $account->id;
                $account->delete();
                $routingService->syncParentPostableAfterChildRemoval($parent);

                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'delete_unused_company',
                    'auditable_type' => CreditorCompany::class,
                    'auditable_id' => $company->id,
                    'old_values' => ['name' => $companyName, 'account_id' => $accountId, 'account_code' => $accountCode],
                    'new_values' => null,
                    'reason' => "حذف شركة غير مستخدمة ({$companyName}) وحسابها الفرعي ({$accountCode})",
                    'ip_address' => request()?->ip(),
                ]);
            } else {
                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'delete_unused_company',
                    'auditable_type' => CreditorCompany::class,
                    'auditable_id' => $company->id,
                    'old_values' => ['name' => $companyName],
                    'new_values' => null,
                    'reason' => "حذف شركة غير مستخدمة ({$companyName})",
                    'ip_address' => request()?->ip(),
                ]);
            }
        });

        return redirect()
            ->route('accounting.companies.index')
            ->with('success', "تم حذف الشركة ({$companyName})".($accountCode ? " وحسابها الفرعي ({$accountCode})" : '').' نهائياً بنجاح.');
    }
}
