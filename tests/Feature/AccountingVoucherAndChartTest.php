<?php

namespace Tests\Feature;

use App\Models\Accounting\Account;
use App\Models\Accounting\AuditLog;
use App\Models\Accounting\CostCenter;
use App\Models\Accounting\CreditorCompany;
use App\Models\Accounting\Currency;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryLine;
use App\Models\User;
use App\Services\Accounting\FinancialRoutingService;
use Database\Seeders\AccountingDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingVoucherAndChartTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AccountingDatabaseSeeder::class);

        $this->user = User::factory()->create();
    }

    public function test_chart_of_accounts_index_screen(): void
    {
        $response = $this->actingAs($this->user)->get(route('accounting.chart.index'));

        $response->assertStatus(200);
        $response->assertSee('MedFinance IFRS');
        $response->assertSee('شجرة الحسابات والدليل الموحد');
        $response->assertSee('وضع النافذة الكاملة (المخطط الشجري)');
        $response->assertSee('+ إضافة فرع');
        $response->assertSee('الحساب الأصل');
        $response->assertDontSee('إضافة ابن');
        $response->assertDontSee('الحساب الأب');
    }

    public function test_get_account_details_json_endpoint(): void
    {
        $account = Account::where('code', '134111')->first();
        $this->assertNotNull($account);

        $response = $this->actingAs($this->user)->getJson(route('accounting.chart.details', $account->id));

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'account' => [
                'code' => '134111',
                'name' => 'نقدية لدى صندوق المركز بالعملة المحلية',
                'is_postable' => true,
                'can_add_branch' => true,
                'has_transactions' => false,
            ],
        ]);
    }

    public function test_suggest_code_for_sub_account(): void
    {
        $parent = Account::where('code', '13411')->first();
        $this->assertNotNull($parent);

        $response = $this->actingAs($this->user)->getJson(route('accounting.chart.suggest-code', ['parent_id' => $parent->id]));

        $response->assertStatus(200);
        $response->assertJsonStructure(['success', 'suggested_code', 'level', 'is_postable']);
    }

    public function test_create_branch_converts_postable_origin_to_non_postable_and_blocks_direct_voucher(): void
    {
        $origin = Account::where('code', '134111')->first();
        $this->assertNotNull($origin);
        $this->assertTrue($origin->is_postable);

        $response = $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $origin->id,
            'code' => '1341111',
            'name' => 'صندوق المركز الصباحي',
        ]);

        $response->assertRedirect(route('accounting.chart.index'));

        $origin->refresh();
        $this->assertFalse($origin->is_postable);
        $this->assertFalse($origin->canReceiveEntries());

        $this->assertDatabaseHas('acc_accounts', [
            'code' => '1341111',
            'name' => 'صندوق المركز الصباحي',
            'parent_id' => $origin->id,
            'is_postable' => true,
        ]);

        // Direct voucher posting on the origin account must now be rejected
        $rev = Account::where('account_type', 'revenue')->where('is_postable', true)->first();
        $voucherResponse = $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-11-25',
            'description' => 'محاولة قيد على حساب أصبح أصلاً',
            'voucher_type' => 'receipt',
            'lines' => [
                ['account_id' => $origin->id, 'debit' => 10000, 'credit' => 0],
                ['account_id' => $rev->id, 'debit' => 0, 'credit' => 10000],
            ],
        ]);

        $voucherResponse->assertSessionHasErrors(['lines']);
    }

    public function test_cannot_add_branch_under_account_with_existing_journal_lines(): void
    {
        $cash = Account::where('code', '134111')->first();
        $rev = Account::where('account_type', 'revenue')->where('is_postable', true)->first();
        $year = FiscalYear::first();

        $entry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => '2026-11-25',
            'fiscal_year_id' => $year?->id,
            'description' => 'قيد سابق على الصندوق',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->user->id,
            'company_id' => 1,
        ]);

        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $cash->id,
            'debit' => 5000,
            'credit' => 0,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $rev->id,
            'debit' => 0,
            'credit' => 5000,
        ]);

        $detailsResponse = $this->actingAs($this->user)->getJson(route('accounting.chart.details', $cash->id));
        $detailsResponse->assertStatus(200)->assertJson([
            'account' => [
                'has_transactions' => true,
                'can_add_branch' => false,
            ],
        ]);

        $storeResponse = $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $cash->id,
            'code' => '1341119',
            'name' => 'فرع مرفوض',
        ]);

        $storeResponse->assertSessionHasErrors(['parent_id']);
        $this->assertDatabaseMissing('acc_accounts', ['code' => '1341119']);
    }

    public function test_create_sub_account_enforces_rules(): void
    {
        $parent = Account::where('code', '13411')->first();

        $response = $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $parent->id,
            'code' => '1341199',
            'name' => 'صندوق فرعي تجريبي',
        ]);

        $response->assertRedirect(route('accounting.chart.index'));
        $this->assertDatabaseHas('acc_accounts', [
            'code' => '1341199',
            'name' => 'صندوق فرعي تجريبي',
            'is_postable' => true,
        ]);
    }

    public function test_cost_centers_index_screen(): void
    {
        $response = $this->actingAs($this->user)->get(route('accounting.cost-centers.index'));

        $response->assertStatus(200);
        $response->assertSee('شجرة مراكز التكلفة الميدانية للمستشفى');
        $response->assertSee('صالات العمليات والجراحة والولادة');
    }

    public function test_vouchers_index_and_create_screens(): void
    {
        $response = $this->actingAs($this->user)->get(route('accounting.vouchers.index'));
        $response->assertStatus(200);

        $createResponse = $this->actingAs($this->user)->get(route('accounting.vouchers.create', 'receipt'));
        $createResponse->assertStatus(200);
        $createResponse->assertSee('سند قبض (Receipt Voucher)');
    }

    public function test_create_voucher_rejects_unbalanced_entries(): void
    {
        $cash = Account::where('code', '134111')->first();
        $rev = Account::where('code', 'LIKE', '43121%')->where('is_postable', true)->first()
            ?? Account::where('account_type', 'revenue')->where('is_postable', true)->first();

        $response = $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-11-23',
            'description' => 'سند غير متوازن للتجربة',
            'voucher_type' => 'receipt',
            'lines' => [
                [
                    'account_id' => $cash->id,
                    'debit' => 50000,
                    'credit' => 0,
                    'description' => 'قبض',
                ],
                [
                    'account_id' => $rev->id,
                    'debit' => 0,
                    'credit' => 40000, // Unbalanced by 10,000!
                    'description' => 'إيراد',
                ],
            ],
        ]);

        $response->assertSessionHasErrors(['lines']);
    }

    public function test_create_voucher_rejects_non_postable_accounts(): void
    {
        // Level 1 account: not postable
        $headerAccount = Account::where('code', '1')->first();
        $cash = Account::where('code', '134111')->first();

        $response = $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-11-23',
            'description' => 'محاولة تقييد على حساب رئيسي',
            'voucher_type' => 'receipt',
            'lines' => [
                [
                    'account_id' => $cash->id,
                    'debit' => 10000,
                    'credit' => 0,
                ],
                [
                    'account_id' => $headerAccount->id, // Header level 1!
                    'debit' => 0,
                    'credit' => 10000,
                ],
            ],
        ]);

        $response->assertSessionHasErrors(['lines']);
    }

    public function test_create_balanced_voucher_successfully_and_print(): void
    {
        $cash = Account::where('code', '134111')->first();
        $rev = Account::where('code', 'LIKE', '43121%')->where('is_postable', true)->first()
            ?? Account::where('account_type', 'revenue')->where('is_postable', true)->first();
        $costCenter = CostCenter::where('code', '151')->first();

        $response = $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-11-23',
            'description' => 'قبض إيراد استشارية كاش',
            'voucher_type' => 'receipt',
            'lines' => [
                [
                    'account_id' => $cash->id,
                    'cost_center_id' => null,
                    'debit' => 75000,
                    'credit' => 0,
                    'description' => 'صندوق المركز',
                ],
                [
                    'account_id' => $rev->id,
                    'cost_center_id' => $costCenter ? $costCenter->id : null,
                    'debit' => 0,
                    'credit' => 75000,
                    'description' => 'إيراد كشفية',
                ],
            ],
        ]);

        $entry = JournalEntry::where('description', 'LIKE', '%قبض إيراد استشارية كاش%')->first();
        $this->assertNotNull($entry);
        $response->assertRedirect(route('accounting.vouchers.print', $entry->id));

        // Test Print View
        $printResponse = $this->actingAs($this->user)->get(route('accounting.vouchers.print', $entry->id));
        $printResponse->assertStatus(200);
        $printResponse->assertSee('مستشفى الكفائات الأهلي');
        $printResponse->assertDontSee('بِسْمِ اللَّـهِ الرَّحْمَـٰنِ الرَّحِيمِ');
        $printResponse->assertDontSee('مستشفى الشفاء التخصصي');
        $printResponse->assertDontSee('المنظومة المالية والرقابية المتكاملة (MedFinance IFRS) - الدليل المحاسبي الموحد العراقي');
        $printResponse->assertSee('نُظم بواسطة: '.$this->user->name);
        $printResponse->assertSee('طُبع بواسطة: '.$this->user->name);
        $printResponse->assertSee('75,000');
        $printResponse->assertSee('خمسة وسبعون ألف دينار عراقي'); // Tafqeet check!
    }

    public function test_tafqeet_words_endpoint(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('accounting.vouchers.tafqeet', ['amount' => 1250000]));

        $response->assertStatus(200);
        $response->assertJson([
            'words' => 'فقط مليون ومئتان وخمسون ألف دينار عراقي لا غير',
        ]);
    }

    public function test_reverse_voucher_via_http(): void
    {
        $cash = Account::where('code', '134111')->first();
        $rev = Account::where('account_type', 'revenue')->where('is_postable', true)->first();
        $year = FiscalYear::first();

        $entry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => '2026-11-23',
            'fiscal_year_id' => $year->id,
            'description' => 'قيد للتراجع',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->user->id,
            'company_id' => 1,
        ]);

        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $cash->id,
            'debit' => 15000,
            'credit' => 0,
        ]);

        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $rev->id,
            'debit' => 0,
            'credit' => 15000,
        ]);

        $response = $this->actingAs($this->user)->post(route('accounting.vouchers.reverse', $entry->id), [
            'reason' => 'إلغاء بناء على طلب المريض',
        ]);

        $response->assertRedirect(route('accounting.vouchers.index'));
        $this->assertEquals('reversed', $entry->fresh()->status);
        $this->assertNotNull($entry->fresh()->reversed_by_entry_id);
    }

    public function test_accounting_settings_updates_currency_rate_archives_audit_log_and_reflects_on_chart(): void
    {
        $usd = Currency::where('code', 'USD')->first();
        $this->assertNotNull($usd);

        $page = $this->actingAs($this->user)->get(route('accounting.settings.index'));
        $page->assertStatus(200);
        $page->assertSee('الإعدادات');
        $page->assertSee('أرشيف تغييرات العملة وأسعار الصرف والتدقيق');

        $updateResponse = $this->actingAs($this->user)->put(route('accounting.settings.currencies.update', $usd->id), [
            'exchange_rate' => 1450,
            'is_official' => 1,
            'is_active' => 1,
            'reason' => 'تحديث سعر الصرف وفق نشرة البنك المركزي',
        ]);

        $updateResponse->assertRedirect(route('accounting.settings.index'));
        $this->assertEquals(1450.0, (float) $usd->fresh()->exchange_rate);

        $audit = AuditLog::where('auditable_type', Currency::class)
            ->where('auditable_id', $usd->id)
            ->where('action', 'currency_updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertEquals($this->user->id, $audit->user_id);
        $this->assertEquals(1320.0, (float) $audit->old_values['exchange_rate']);
        $this->assertEquals(1450.0, (float) $audit->new_values['exchange_rate']);
        $this->assertEquals(130.0, (float) $audit->new_values['rate_diff']);
        $this->assertEquals('تحديث سعر الصرف وفق نشرة البنك المركزي', $audit->reason);

        // Chart KPI card must now display the updated rate 1,450 dynamically
        $chartResponse = $this->actingAs($this->user)->get(route('accounting.chart.index'));
        $chartResponse->assertStatus(200);
        $chartResponse->assertSee('1,450');

        // Settings page must display the archived log entry with user name and reason
        $settingsAfter = $this->actingAs($this->user)->get(route('accounting.settings.index'));
        $settingsAfter->assertSee($this->user->name);
        $settingsAfter->assertSee('تحديث سعر الصرف وفق نشرة البنك المركزي');
    }

    public function test_fx_revaluation_calculates_and_posts_exchange_difference_entry(): void
    {
        $usd = Currency::where('code', 'USD')->first();
        $fxCash = Account::where('code', '134112')->first(); // نقدية لدى صندوق المركز بالعملة الأجنبية
        $rev = Account::where('account_type', 'revenue')->where('is_postable', true)->first();
        $year = FiscalYear::first();

        // Record $100 receipt at 1,320 IQD = 132,000 IQD
        $entry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => now()->toDateString(),
            'fiscal_year_id' => $year?->id,
            'description' => 'قبض 100 دولار بسعر 1320',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->user->id,
            'company_id' => 1,
        ]);

        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $fxCash->id,
            'debit' => 132000,
            'credit' => 0,
            'currency_id' => $usd->id,
            'exchange_rate' => 1320,
            'currency_amount' => 100,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $rev->id,
            'debit' => 0,
            'credit' => 132000,
            'currency_id' => $usd->id,
            'exchange_rate' => 1320,
            'currency_amount' => 100,
        ]);

        // Change USD rate to 1,400 -> $100 becomes 140,000 IQD -> +8,000 IQD FX gain
        $this->actingAs($this->user)->put(route('accounting.settings.currencies.update', $usd->id), [
            'exchange_rate' => 1400,
            'is_official' => 1,
            'is_active' => 1,
            'reason' => 'ارتفاع سعر الصرف',
        ])->assertRedirect(route('accounting.settings.index'));

        $settingsView = $this->actingAs($this->user)->get(route('accounting.settings.index'));
        $settingsView->assertStatus(200);
        $settingsView->assertSee('8,000.00');
        $settingsView->assertSee('ربح صرف');

        // Post FX revaluation entry
        $revalResponse = $this->actingAs($this->user)->post(route('accounting.settings.currencies.revalue', $usd->id));
        $revalResponse->assertRedirect(route('accounting.settings.index'));

        $revalEntry = JournalEntry::where('reference_type', Currency::class)
            ->where('reference_id', $usd->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($revalEntry);
        $this->assertTrue($revalEntry->isBalanced());
        $this->assertEquals(8000.0, $revalEntry->total_debit);

        $gainAccount = Account::where('code', '43551')->first();
        $this->assertNotNull($gainAccount);
        $this->assertDatabaseHas('acc_journal_entry_lines', [
            'journal_entry_id' => $revalEntry->id,
            'account_id' => $fxCash->id,
            'debit' => 8000.00,
            'credit' => 0.00,
        ]);
        $this->assertDatabaseHas('acc_journal_entry_lines', [
            'journal_entry_id' => $revalEntry->id,
            'account_id' => $gainAccount->id,
            'debit' => 0.00,
            'credit' => 8000.00,
        ]);
    }

    public function test_delete_unused_sub_account_succeeds_and_restores_parent_postable(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->user->assignRole('accountant');

        $origin = Account::where('code', '134111')->firstOrFail();
        $this->assertTrue($origin->is_postable);

        $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $origin->id,
            'code' => '1341111',
            'name' => 'صندوق تجريبي قابل للحذف',
        ])->assertRedirect(route('accounting.chart.index'));

        $this->assertFalse($origin->fresh()->is_postable);
        $sub = Account::where('code', '1341111')->firstOrFail();

        $this->actingAs($this->user)
            ->getJson(route('accounting.chart.details', $sub->id))
            ->assertOk()
            ->assertJson(['account' => ['can_delete' => true]]);

        $this->actingAs($this->user)
            ->delete(route('accounting.chart.destroy', $sub->id))
            ->assertRedirect(route('accounting.chart.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('acc_accounts', ['id' => $sub->id]);
        $this->assertTrue($origin->fresh()->is_postable);
        $this->assertDatabaseHas('acc_audit_logs', [
            'action' => 'delete_unused_account',
            'auditable_id' => $sub->id,
        ]);
    }

    public function test_delete_blocks_protected_system_accounts_headers_with_children_and_accounts_with_entries(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->user->assignRole('accountant');

        // 1. حساب محمي برمجياً حتى لو رصيده 0 (مثل 2326111 وسيط المرضى)
        $clearing = Account::where('code', '2326111')->firstOrFail();
        $this->actingAs($this->user)
            ->delete(route('accounting.chart.destroy', $clearing->id))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('acc_accounts', ['id' => $clearing->id]);

        // 2. حساب مستوى 1 رئيسي
        $root = Account::where('code', '1')->firstOrFail();
        $this->actingAs($this->user)
            ->delete(route('accounting.chart.destroy', $root->id))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('acc_accounts', ['id' => $root->id]);

        // 3. حساب فرعي عليه قيد مالي (حتى لو 0 صافي)
        $parent = Account::where('code', '13411')->firstOrFail();
        $subWithLines = Account::create([
            'code' => '1341198',
            'name' => 'صندوق عليه حركة',
            'parent_id' => $parent->id,
            'level' => 7,
            'account_type' => 'asset',
            'nature' => 'debit',
            'is_postable' => true,
            'is_active' => true,
            'company_id' => 1,
        ]);
        $rev = Account::where('account_type', 'revenue')->where('is_postable', true)->firstOrFail();
        $entry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => now()->toDateString(),
            'fiscal_year_id' => FiscalYear::first()?->id,
            'description' => 'حركة تمنع الحذف',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->user->id,
            'company_id' => 1,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $subWithLines->id,
            'debit' => 10000,
            'credit' => 0,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $rev->id,
            'debit' => 0,
            'credit' => 10000,
        ]);

        $this->actingAs($this->user)
            ->delete(route('accounting.chart.destroy', $subWithLines->id))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('acc_accounts', ['id' => $subWithLines->id]);

        // 4. حساب فرعي متفرّع تحته فروع
        $subParent = Account::create([
            'code' => '1341197',
            'name' => 'فرع له أبناء',
            'parent_id' => $parent->id,
            'level' => 7,
            'account_type' => 'asset',
            'nature' => 'debit',
            'is_postable' => false,
            'is_active' => true,
            'company_id' => 1,
        ]);
        Account::create([
            'code' => '13411971',
            'name' => 'فرع ابن',
            'parent_id' => $subParent->id,
            'level' => 8,
            'account_type' => 'asset',
            'nature' => 'debit',
            'is_postable' => true,
            'is_active' => true,
            'company_id' => 1,
        ]);

        $this->actingAs($this->user)
            ->delete(route('accounting.chart.destroy', $subParent->id))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('acc_accounts', ['id' => $subParent->id]);
    }

    public function test_create_voucher_rejects_same_account_on_both_sides_but_allows_different_cash_transfer(): void
    {
        $cash1 = Account::where('code', '134111')->firstOrFail();
        $cash2 = Account::where('code', '134112')->firstOrFail();

        // Same account in Debit and Credit (Receipt) -> rejected
        $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-12-06',
            'description' => 'سند قبض مكرر الحساب',
            'voucher_type' => 'receipt',
            'lines' => [
                ['account_id' => $cash1->id, 'debit' => 50000, 'credit' => 0],
                ['account_id' => $cash1->id, 'debit' => 0, 'credit' => 50000],
            ],
        ])->assertSessionHasErrors(['lines']);

        // Same account in Debit and Credit (Payment) -> rejected
        $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-12-06',
            'description' => 'سند صرف مكرر الحساب',
            'voucher_type' => 'payment',
            'lines' => [
                ['account_id' => $cash1->id, 'debit' => 25000, 'credit' => 0],
                ['account_id' => $cash1->id, 'debit' => 0, 'credit' => 25000],
            ],
        ])->assertSessionHasErrors(['lines']);

        // Different cash accounts -> allowed
        $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-12-06',
            'description' => 'تحويل بين صندوقين مختلفين',
            'voucher_type' => 'journal',
            'lines' => [
                ['account_id' => $cash2->id, 'debit' => 30000, 'credit' => 0],
                ['account_id' => $cash1->id, 'debit' => 0, 'credit' => 30000],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_voucher_omni_search_does_not_duplicate_creditor_company_accounts(): void
    {
        $routing = app(FinancialRoutingService::class);
        $companyAcc = $routing->createCreditorCompanySubAccount('شركة الأمل للأدوية');

        CreditorCompany::create([
            'name' => 'شركة الأمل للأدوية',
            'account_id' => $companyAcc->id,
            'is_active' => true,
            'created_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)->get(route('accounting.vouchers.create', 'payment'));
        $response->assertStatus(200);

        $omni = collect($response->viewData('omniSearchData'));
        $matches = $omni->where('account_id', $companyAcc->id)->values();

        $this->assertCount(1, $matches);
        $this->assertSame('company', $matches[0]['type']);
    }

    public function test_cannot_reverse_a_reversal_entry(): void
    {
        $cash = Account::where('code', '134111')->firstOrFail();
        $rev = Account::where('account_type', 'revenue')->where('is_postable', true)->firstOrFail();
        $year = FiscalYear::first();

        $entry = JournalEntry::create([
            'entry_number' => JournalEntry::generateEntryNumber(),
            'date' => '2026-12-06',
            'fiscal_year_id' => $year?->id,
            'description' => 'قيد أصلي للعكس',
            'status' => 'posted',
            'posted_at' => now(),
            'posted_by' => $this->user->id,
            'company_id' => 1,
        ]);

        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $cash->id,
            'debit' => 20000,
            'credit' => 0,
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $rev->id,
            'debit' => 0,
            'credit' => 20000,
        ]);

        $reversal = $entry->reverse($this->user->id, 'خطأ بالإدخال');
        $this->assertTrue($reversal->isReversalEntry());

        // Attempting to reverse the reversal entry via HTTP must fail
        $this->actingAs($this->user)->post(route('accounting.vouchers.reverse', $reversal->id), [
            'reason' => 'محاولة عكس العكس',
        ])->assertSessionHas('error');

        $this->assertSame('posted', $reversal->fresh()->status);
        $this->assertNull($reversal->fresh()->reversed_by_entry_id);

        // Index UI must label it 'قيد عكسي' and not show reverse button for it
        $indexResponse = $this->actingAs($this->user)->get(route('accounting.vouchers.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('قيد عكسي');
        $indexResponse->assertDontSee("openReverseModal({$reversal->id},");
    }

    public function test_chart_rename_toggle_active_level_and_export_work_safely(): void
    {
        $origin = Account::where('code', '134111')->firstOrFail(); // level 6
        $rev = Account::where('account_type', 'revenue')->where('is_postable', true)->firstOrFail();

        // Store branch under level 6 -> gets level 7 (not capped at 6)
        $this->actingAs($this->user)->post(route('accounting.chart.store'), [
            'parent_id' => $origin->id,
            'code' => '1341115',
            'name' => 'صندوق تجريبي أولي',
        ])->assertRedirect(route('accounting.chart.index'));

        $sub = Account::where('code', '1341115')->firstOrFail();
        $this->assertSame(7, $sub->level);

        // Rename account
        $this->actingAs($this->user)->put(route('accounting.chart.update', $sub->id), [
            'name' => 'صندوق تجريبي معدل',
        ])->assertRedirect(route('accounting.chart.index'))
            ->assertSessionHas('success');

        $this->assertSame('صندوق تجريبي معدل', $sub->fresh()->name);

        // Toggle inactive -> blocks posting
        $this->actingAs($this->user)->patch(route('accounting.chart.toggle', $sub->id))
            ->assertRedirect(route('accounting.chart.index'));
        $this->assertFalse($sub->fresh()->is_active);
        $this->assertFalse($sub->fresh()->canReceiveEntries());

        $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-12-06',
            'description' => 'محاولة قيد على حساب موقوف',
            'voucher_type' => 'receipt',
            'lines' => [
                ['account_id' => $sub->id, 'debit' => 10000, 'credit' => 0],
                ['account_id' => $rev->id, 'debit' => 0, 'credit' => 10000],
            ],
        ])->assertSessionHasErrors(['lines']);

        // Toggle back active
        $this->actingAs($this->user)->patch(route('accounting.chart.toggle', $sub->id))
            ->assertRedirect(route('accounting.chart.index'));
        $this->assertTrue($sub->fresh()->is_active);

        // Protected account cannot be renamed or toggled
        $protected = Account::where('code', '2326111')->firstOrFail();
        $this->actingAs($this->user)->put(route('accounting.chart.update', $protected->id), [
            'name' => 'اسم غير مسموح',
        ])->assertSessionHas('error');
        $this->actingAs($this->user)->patch(route('accounting.chart.toggle', $protected->id))
            ->assertSessionHas('error');

        // Export CSV
        $exportResponse = $this->actingAs($this->user)->get(route('accounting.chart.export'));
        $exportResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $exportResponse->headers->get('Content-Type'));
    }

    public function test_subtree_balances_statement_print_and_excel_export_work_with_opening_balance(): void
    {
        $cashParent = Account::where('code', '134')->firstOrFail();
        $cash1 = Account::where('code', '134111')->firstOrFail();
        $cash2 = Account::where('code', '134112')->firstOrFail();
        $rev = Account::where('code', '431217')->firstOrFail();

        // قيد قبل الفترة المحددة (رصيد أول المدة = 100,000)
        $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-12-01',
            'description' => 'قيد أول المدة على الصندوق الأول',
            'voucher_type' => 'receipt',
            'lines' => [
                ['account_id' => $cash1->id, 'debit' => 100000, 'credit' => 0],
                ['account_id' => $rev->id, 'debit' => 0, 'credit' => 100000],
            ],
        ])->assertRedirect();

        // قيد داخل الفترة المحددة على الصندوق الثاني (مدين = 50,000)
        $this->actingAs($this->user)->post(route('accounting.vouchers.store'), [
            'date' => '2026-12-05',
            'description' => 'حركة داخل الفترة على الصندوق الثاني',
            'voucher_type' => 'receipt',
            'lines' => [
                ['account_id' => $cash2->id, 'debit' => 50000, 'credit' => 0],
                ['account_id' => $rev->id, 'debit' => 0, 'credit' => 50000],
            ],
        ])->assertRedirect();

        $detailsRes = $this->actingAs($this->user)
            ->getJson(route('accounting.chart.details', [
                'account' => $cashParent->id,
                'from_date' => '2026-12-03',
                'to_date' => '2026-12-07',
            ]))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'account' => [
                    'code' => '134',
                    'opening_balance' => 100000,
                    'period_debit' => 50000,
                    'period_credit' => 0,
                    'closing_balance' => 150000,
                ],
            ]);

        $subtree = collect($detailsRes->json('account.subtree_balances'));
        $this->assertTrue($subtree->contains('code', '134'));
        $this->assertTrue($subtree->contains('code', '134111'));
        $this->assertTrue($subtree->contains('code', '134112'));
        $this->assertFalse($subtree->contains('code', '431217'));

        $nodeCash1 = $subtree->firstWhere('code', '134111');
        $this->assertEquals(100000.0, (float) $nodeCash1['opening_balance']);
        $this->assertEquals(100000.0, (float) $nodeCash1['closing_balance']);

        $nodeCash2 = $subtree->firstWhere('code', '134112');
        $this->assertEquals(0.0, (float) $nodeCash2['opening_balance']);
        $this->assertEquals(50000.0, (float) $nodeCash2['period_debit']);
        $this->assertEquals(50000.0, (float) $nodeCash2['closing_balance']);

        // طباعة كشف الأرصدة التدرجي + كشف الحركات
        $this->actingAs($this->user)
            ->get(route('accounting.chart.statement', [
                'account' => $cashParent->id,
                'mode' => 'balances',
                'from_date' => '2026-12-03',
                'to_date' => '2026-12-07',
            ]))
            ->assertOk()
            ->assertSee('كشف أرصدة الحسابات التدرجي')
            ->assertSee('134111')
            ->assertSee('134112');

        $this->actingAs($this->user)
            ->get(route('accounting.chart.statement', [
                'account' => $cashParent->id,
                'mode' => 'statement',
                'from_date' => '2026-12-03',
                'to_date' => '2026-12-07',
            ]))
            ->assertOk()
            ->assertSee('رصيد أول المدة')
            ->assertSee('حركة داخل الفترة على الصندوق الثاني');

        // تصدير Excel التدرجي + تصدير Excel الحركات (.xlsx)
        $expBalances = $this->actingAs($this->user)
            ->get(route('accounting.chart.export-ledger', [
                'account' => $cashParent->id,
                'mode' => 'balances',
                'from_date' => '2026-12-03',
                'to_date' => '2026-12-07',
            ]));
        $expBalances->assertOk();
        $this->assertStringContainsString('tree_balances_134_', (string) $expBalances->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.xlsx', (string) $expBalances->headers->get('Content-Disposition'));

        $expStatement = $this->actingAs($this->user)
            ->get(route('accounting.chart.export-ledger', [
                'account' => $cashParent->id,
                'mode' => 'statement',
                'from_date' => '2026-12-03',
                'to_date' => '2026-12-07',
            ]));
        $expStatement->assertOk();
        $this->assertStringContainsString('account_statement_134_', (string) $expStatement->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.xlsx', (string) $expStatement->headers->get('Content-Disposition'));
    }
}
