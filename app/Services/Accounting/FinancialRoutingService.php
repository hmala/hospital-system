<?php

namespace App\Services\Accounting;

use App\Models\Accounting\Account;
use App\Models\Accounting\FiscalPeriod;
use App\Models\Accounting\FiscalYear;
use App\Models\Accounting\JournalEntry;
use App\Models\Accounting\JournalEntryLine;
use App\Models\Doctor;
use App\Models\DoctorDue;
use App\Models\DoctorFinancialAccount;
use App\Models\DoctorSettlement;
use App\Models\DoctorSettlementItem;
use App\Models\Location;
use App\Models\Payment;
use App\Models\Supplier;
use App\Models\SurgicalAssistant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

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

            // حساب الحصص
            $patientShare = (float) ($payment->patient_share > 0 ? $payment->patient_share : ($payment->cash_amount > 0 ? $payment->cash_amount : $payment->amount));
            $insuranceShare = (float) ($payment->insurance_share ?? 0);
            $totalAmount = $patientShare + $insuranceShare;

            if ($totalAmount <= 0) {
                $totalAmount = (float) ($payment->total_amount ?: $payment->amount);
                $patientShare = $totalAmount;
            }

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

            // 2. السطر المدين: حصة المطالبة الآجلة على الضمان أو الداخلية
            if ($insuranceShare > 0 && $receivableAcc) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $receivableAcc->id,
                    'debit' => $insuranceShare,
                    'credit' => 0.00,
                    'description' => "مطالبة آجلة على الجهة الضامنة للمريض ({$patientName}) - وصل: {$receiptNum}",
                    'patient_id' => $payment->patient_id,
                ]);
            }

            // 3. السطر الدائن: إقفال في حساب مقبوضات المرضى الوسيط (2326111)
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $clearingAcc->id,
                'debit' => 0.00,
                'credit' => $totalAmount,
                'description' => "قيد وسيط أمانات ومقبوضات المريض ({$patientName}) - وصل: {$receiptNum}",
                'patient_id' => $payment->patient_id,
            ]);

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
     * توليد قيد فاتورة شراء وتوريد مستلزمات من مورد قطاع خاص (23214)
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
            $supplierAcc = Account::where('code', '23214')->firstOrFail();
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
            $surgery = $settlement->surgery;
            $patient = $surgery->patient;
            $patientName = $patient?->name ?? 'غير محدد';

            $carbonDate = $settlement->settled_at ?? now();
            $fiscalYear = FiscalYear::first();
            $fiscalPeriod = FiscalPeriod::first();

            // الحسابات الرئيسية
            $clearingAcc = $this->resolveClearingAccount(); // 2326111
            $doctorAcc = Account::where('code', '23214')->first() ?? $clearingAcc; // 23214 دائنون قطاع خاص
            $orRevenueAcc = Account::where('code', '4312111')->first() ?? Account::where('code', '431211')->first(); // 4312111
            $deviceRevenueAcc = Account::where('code', '4312112')->first() ?? $orRevenueAcc; // 4312112
            $roomRevenueAcc = Account::where('code', '431214')->first() ?? Account::where('code', '4312141')->first() ?? $orRevenueAcc; // 431214

            $totalAmount = (float) $settlement->total_paid_amount;
            if ($totalAmount <= 0) {
                $totalAmount = (float) $settlement->total_patient_fee;
            }

            $entry = JournalEntry::create([
                'entry_number' => JournalEntry::generateEntryNumber(),
                'date' => $carbonDate->toDateString(),
                'fiscal_year_id' => $fiscalYear?->id,
                'fiscal_period_id' => $fiscalPeriod?->id,
                'reference_type' => \App\Models\SurgerySettlement::class,
                'reference_id' => $settlement->id,
                'description' => "شيت تصفية ومحاسبة العملية الجراحية #{$surgery->id} - المريض: {$patientName} - الجراح: ".($settlement->surgeon?->name ?? $surgery->surgeon_name),
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $userId ?? auth()->id(),
                'company_id' => 1,
            ]);

            // 1. المدين: إقفال حساب مقبوضات المرضى الوسيط (2326111)
            JournalEntryLine::create([
                'journal_entry_id' => $entry->id,
                'account_id' => $clearingAcc->id,
                'debit' => $totalAmount,
                'credit' => 0.00,
                'description' => "إقفال وسيط المقبوضات لشيت تصفية العملية #{$surgery->id} للمريض ({$patientName})",
                'patient_id' => $surgery->patient_id,
            ]);

            $totalCreditAllocated = 0.0;

            // 2. الدائن: حصة الجراح (23214)
            if ($settlement->surgeon_share > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'debit' => 0.00,
                    'credit' => $settlement->surgeon_share,
                    'description' => 'أتعاب الجراح ('.($settlement->surgeon?->name ?? $surgery->surgeon_name).") عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                    'doctor_id' => $settlement->surgeon_id ?? $surgery->doctor_id,
                ]);
                $totalCreditAllocated += $settlement->surgeon_share;

                // تحديث الحساب المالي للطبيب إن وجد
                if ($settlement->surgeon_id) {
                    $docFin = \App\Models\DoctorFinancialAccount::firstOrCreate(
                        ['doctor_id' => $settlement->surgeon_id],
                        ['balance' => 0, 'total_earned' => 0, 'total_paid' => 0]
                    );
                    $docFin->increment('balance', $settlement->surgeon_share);
                    $docFin->increment('total_earned', $settlement->surgeon_share);
                }
            }

            // 3. الدائن: حصة طبيب التخدير (23214)
            if ($settlement->anesthesiologist_share > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'debit' => 0.00,
                    'credit' => $settlement->anesthesiologist_share,
                    'description' => 'أتعاب طبيب التخدير ('.($settlement->anesthesiologist?->name ?? 'طبيب التخدير').") عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                    'doctor_id' => $settlement->anesthesiologist_id,
                ]);
                $totalCreditAllocated += $settlement->anesthesiologist_share;

                if ($settlement->anesthesiologist_id) {
                    $docFin = \App\Models\DoctorFinancialAccount::firstOrCreate(
                        ['doctor_id' => $settlement->anesthesiologist_id],
                        ['balance' => 0, 'total_earned' => 0, 'total_paid' => 0]
                    );
                    $docFin->increment('balance', $settlement->anesthesiologist_share);
                    $docFin->increment('total_earned', $settlement->anesthesiologist_share);
                }
            }

            // 4. الدائن: حصة مساعد الجراح
            if ($settlement->surgical_assistant_share > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'debit' => 0.00,
                    'credit' => $settlement->surgical_assistant_share,
                    'description' => "أتعاب مساعد الجراح ({$settlement->surgical_assistant_name}) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += $settlement->surgical_assistant_share;
            }

            // 5. الدائن: حصة مساعد التخدير
            if ($settlement->anesthesia_assistant_share > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'debit' => 0.00,
                    'credit' => $settlement->anesthesia_assistant_share,
                    'description' => "أتعاب مساعد التخدير ({$settlement->anesthesia_assistant_name}) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += $settlement->anesthesia_assistant_share;
            }

            // 5.1 الدائن: حصة معين الصالة / القابلة
            if (($settlement->theater_attendant_share ?? 0) > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $doctorAcc->id,
                    'debit' => 0.00,
                    'credit' => $settlement->theater_attendant_share,
                    'description' => "أتعاب معين الصالة / القابلة ({$settlement->theater_attendant_name}) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += $settlement->theater_attendant_share;
            }

            $orCostCenterId = \App\Models\Accounting\CostCenter::where('code', '111')->orWhere('code', '11')->value('id');
            $deviceCostCenterId = \App\Models\Accounting\CostCenter::where('code', '113')->value('id');
            $roomCostCenterId = \App\Models\Accounting\CostCenter::where('code', '12')->orWhere('code', '121')->value('id');

            // 6. الدائن: إيراد الأجهزة الطبية التخصصية (4312112)
            if ($settlement->devices_cost > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $deviceRevenueAcc->id,
                    'cost_center_id' => $deviceCostCenterId,
                    'debit' => 0.00,
                    'credit' => $settlement->devices_cost,
                    'description' => "إيراد استخدام أجهزة طبية تخصصية (ناظور / PCA / TAP Block) - عملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += $settlement->devices_cost;
            }

            // 7. الدائن: إيراد الغرفة والإقامة (431214)
            if ($settlement->room_fee > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $roomRevenueAcc->id,
                    'cost_center_id' => $roomCostCenterId,
                    'debit' => 0.00,
                    'credit' => $settlement->room_fee,
                    'description' => "إيراد الإقامة والغرفة للعملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += $settlement->room_fee;
            }

            // 7.1 الدائن: إيرادات طبية أخرى ومتفرقات (431218)
            $otherRevenueAcc = Account::where('code', '431218')->first() ?? $orRevenueAcc;
            if ($settlement->other_fees > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $otherRevenueAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $settlement->other_fees,
                    'description' => "إيرادات خدمات طبية أخرى ومتفرقات الكاشير عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += $settlement->other_fees;
            }

            // 7.2 استقطاعات الضمان الصحي المؤسسية والداخلية من شيت التوزيع
            $breakdown = $settlement->distribution_breakdown ?? [];
            if (! empty($breakdown['hi_bank_loan_interest']) && (float) $breakdown['hi_bank_loan_interest'] > 0) {
                $bankLoanAcc = Account::where('code', '3312')->first() ?? $orRevenueAcc;
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $bankLoanAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $breakdown['hi_bank_loan_interest'],
                    'description' => "فائدة قرض المصرف عن مطالبات الضمان للعملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $breakdown['hi_bank_loan_interest'];
            }

            if (! empty($breakdown['hi_insurance_profit']) && (float) $breakdown['hi_insurance_profit'] > 0) {
                $insuranceProfitAcc = Account::where('code', '3361')->first() ?? $orRevenueAcc;
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $insuranceProfitAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $breakdown['hi_insurance_profit'],
                    'description' => "أرباح وعمولات هيئة الضمان الصحي عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $breakdown['hi_insurance_profit'];
            }

            if (! empty($breakdown['hi_misc_revenue']) && (float) $breakdown['hi_misc_revenue'] > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $otherRevenueAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $breakdown['hi_misc_revenue'],
                    'description' => "إيرادات متفرقة للمستشفى (حصة إدارية من الضمان) عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $breakdown['hi_misc_revenue'];
            }

            if (! empty($breakdown['moi_fee_amount']) && (float) $breakdown['moi_fee_amount'] > 0) {
                $moiFeeAcc = Account::where('code', '2328')->first() ?? $orRevenueAcc;
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $moiFeeAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => (float) $breakdown['moi_fee_amount'],
                    'description' => "رسوم ضمان قوى الأمن الداخلي عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
                ]);
                $totalCreditAllocated += (float) $breakdown['moi_fee_amount'];
            }

            // 8. الدائن: إيراد صالة العمليات وحصة المستشفى (4312111) المتبقية
            $hospitalRevenue = max(0.0, $totalAmount - $totalCreditAllocated);
            if ($hospitalRevenue > 0) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $orRevenueAcc->id,
                    'cost_center_id' => $orCostCenterId,
                    'debit' => 0.00,
                    'credit' => $hospitalRevenue,
                    'description' => "إيراد صالة العمليات وحصة المستشفى عن العملية #{$surgery->id}",
                    'patient_id' => $surgery->patient_id,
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

            // 3. الحسابات المحاسبية: المدين 23214 والدائن حساب الصندوق
            $doctorPayableAcc = Account::where('code', '23214')->firstOrFail();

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

            return $settlement;
        });
    }
}
