<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Accounting\Account;
use App\Models\Doctor;
use App\Models\DoctorDue;
use App\Models\DoctorSettlement;
use App\Models\DoctorSettlementItem;
use App\Models\Surgery;
use App\Models\SurgerySettlement;
use App\Models\SurgicalAssistant;
use App\Services\Accounting\FinancialRoutingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class StaffSettlementController extends Controller
{
    /**
     * شاشة كشف الحساب وتسوية الكوادر الطبية
     */
    public function index(Request $request)
    {
        app(FinancialRoutingService::class)->ensurePrivateCreditorsSplit();

        $user = auth()->user();
        if ($user && ! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'accountant']) && ! $user->can('view staff settlements')) {
            abort(403, 'غير مصرح لك بالوصول لشاشة تسوية وكشوفات الكوادر الطبية.');
        }

        $staffType = $request->query('staff_type', 'doctor');
        $staffId = $request->query('staff_id');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $serviceTypeFilter = $request->query('service_type', 'all');
        $coverageFilter = $request->query('coverage_type', 'all');
        $statusFilter = $request->query('status', 'all'); // all, pending, settled

        $doctors = Doctor::with(['user', 'department'])
            ->where('is_active', true)
            ->get()
            ->sortBy(fn ($doc) => $doc->user?->name ?? 'طبيب');

        $assistants = SurgicalAssistant::where('is_active', true)
            ->orderBy('name')
            ->get();

        $selectedStaff = null;
        $items = collect();
        $pendingUnpostedSurgeries = collect();
        $stats = [
            'total_unsettled_amount' => 0.0,
            'total_unsettled_count' => 0,
            'total_settled_amount' => 0.0,
            'total_settled_count' => 0,
            'total_all_amount' => 0.0,
        ];

        // الصناديق النقدية المتاحة للصرف
        $cashAccounts = Account::where('company_id', 1)
            ->postable()
            ->where('code', 'LIKE', '134%')
            ->orderBy('code')
            ->get();

        if ($staffId) {
            if ($staffType === 'doctor') {
                $selectedStaff = Doctor::with(['user', 'department', 'financialAccount'])->find($staffId);
            } else {
                $selectedStaff = SurgicalAssistant::find($staffId);
            }

            if ($selectedStaff) {
                // جلب البنود المسددة مسبقاً لهذا الكادر
                $settledMap = DoctorSettlementItem::with('settlement')
                    ->whereHas('settlement', function ($q) use ($staffType, $staffId) {
                        $q->where('staff_type', $staffType)
                            ->where('staff_id', $staffId)
                            ->where('status', 'paid');
                    })
                    ->get()
                    ->keyBy(fn ($item) => $item->service_type.'_'.$item->reference_id);

                if ($staffType === 'doctor') {
                    $items = $this->fetchDoctorItems($selectedStaff, $settledMap);
                    $pendingUnpostedSurgeries = $this->fetchPendingDoctorSurgeries($selectedStaff);
                } else {
                    $items = $this->fetchAssistantItems($selectedStaff, $settledMap);
                    $pendingUnpostedSurgeries = $this->fetchPendingAssistantSurgeries($selectedStaff);
                }

                // تطبيق الفلاتر
                if ($dateFrom) {
                    $items = $items->filter(fn ($item) => Carbon::parse($item['service_date'])->gte($dateFrom));
                }
                if ($dateTo) {
                    $items = $items->filter(fn ($item) => Carbon::parse($item['service_date'])->lte($dateTo));
                }
                if ($serviceTypeFilter !== 'all') {
                    $items = $items->filter(fn ($item) => str_contains($item['service_type'], $serviceTypeFilter));
                }
                if ($coverageFilter !== 'all') {
                    $items = $items->filter(fn ($item) => $item['coverage_type'] === $coverageFilter);
                }
                if ($statusFilter === 'pending') {
                    $items = $items->filter(fn ($item) => ! $item['is_settled']);
                } elseif ($statusFilter === 'settled') {
                    $items = $items->filter(fn ($item) => $item['is_settled']);
                }

                // احتساب الإحصائيات
                $unsettled = $items->where('is_settled', false);
                $settled = $items->where('is_settled', true);

                $stats['total_unsettled_amount'] = (float) $unsettled->sum('amount');
                $stats['total_unsettled_count'] = $unsettled->count();
                $stats['total_settled_amount'] = (float) $settled->sum('amount');
                $stats['total_settled_count'] = $settled->count();
                $stats['total_all_amount'] = (float) $items->sum('amount');
            }
        }

        return view('accounting.staff_settlements.index', compact(
            'staffType',
            'staffId',
            'doctors',
            'assistants',
            'selectedStaff',
            'items',
            'pendingUnpostedSurgeries',
            'stats',
            'cashAccounts',
            'dateFrom',
            'dateTo',
            'serviceTypeFilter',
            'coverageFilter',
            'statusFilter'
        ));
    }

    /**
     * اعتماد وصرف نقدي فوري للبنود المحددة
     */
    public function storePayout(Request $request, FinancialRoutingService $routingService)
    {
        $user = auth()->user();
        if ($user && ! $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'accountant']) && ! $user->can('process staff settlements')) {
            abort(403, 'غير مصرح لك باعتماد وصرف تسويات الكوادر الطبية.');
        }

        $request->validate([
            'staff_type' => 'required|in:doctor,surgical_assistant',
            'staff_id' => 'required|integer',
            'cash_box_account_id' => 'required|exists:acc_accounts,id',
            'selected_items_payload' => 'required|string',
            'notes' => 'nullable|string|max:500',
        ]);

        $payload = json_decode($request->input('selected_items_payload'), true);
        if (empty($payload) || ! is_array($payload)) {
            return back()->with('error', 'يجب تحديد بند واحد على الأقل لإجراء الصرف والتسوية.');
        }

        $staffType = $request->input('staff_type');
        $staffId = (int) $request->input('staff_id');

        $staff = $staffType === 'doctor'
            ? Doctor::with('user')->findOrFail($staffId)
            : SurgicalAssistant::findOrFail($staffId);

        $cashAccount = Account::findOrFail($request->input('cash_box_account_id'));

        // فحص مسبق ضد أي تكرار
        $existingKeys = DoctorSettlementItem::whereHas('settlement', function ($q) use ($staffType, $staffId) {
            $q->where('staff_type', $staffType)
                ->where('staff_id', $staffId)
                ->where('status', 'paid');
        })->get()->map(fn ($i) => $i->service_type.'_'.$i->reference_id)->flip()->toArray();

        $validItems = [];
        $totalAmount = 0.0;

        foreach ($payload as $item) {
            $serviceType = (string) ($item['service_type'] ?? '');
            $referenceId = (int) ($item['reference_id'] ?? 0);

            if (! $this->isSurgeryItemPosted($serviceType, $referenceId)) {
                return back()->with('error', 'لا يمكن محاسبة أو صرف مستحقات أي عملية جراحية إلا بعد تقسيمها في شيت التسوية وترحيل قيدها المحاسبي أولاً.');
            }

            $key = $serviceType.'_'.$referenceId;
            if (isset($existingKeys[$key])) {
                continue; // تم صرفه مسبقاً، تجاوزه لمنع التكرار
            }

            $amount = (float) ($item['amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }

            $validItems[] = [
                'service_type' => $item['service_type'],
                'reference_id' => (int) $item['reference_id'],
                'reference_number' => $item['reference_number'] ?? null,
                'patient_name' => $item['patient_name'] ?? null,
                'service_date' => $item['service_date'] ?? now()->toDateString(),
                'coverage_type' => $item['coverage_type'] ?? 'cash',
                'amount' => $amount,
                'doctor_due_id' => isset($item['doctor_due_id']) ? (int) $item['doctor_due_id'] : null,
            ];

            $totalAmount += $amount;
        }

        if (empty($validItems) || $totalAmount <= 0) {
            return back()->with('error', 'كافة البنود المحددة مسددة مسبقاً أو مبالغها صفرية.');
        }

        try {
            $settlement = $routingService->recordDoctorPayoutVoucher(
                $staff,
                $totalAmount,
                $cashAccount,
                $validItems,
                $request->input('notes'),
                auth()->id()
            );

            return redirect()->route('accounting.staff-settlements.index', [
                'staff_type' => $staffType,
                'staff_id' => $staffId,
            ])
                ->with('success', "تم تسجيل واعتماد سند الصرف رقم [{$settlement->settlement_number}] بنجاح بمبلغ ".number_format($totalAmount, 0).' د.ع.')
                ->with('latest_settlement_id', $settlement->id);
        } catch (\Exception $e) {
            return back()->with('error', 'حدث خطأ أثناء تسجيل السند والتسوية: '.$e->getMessage());
        }
    }

    /**
     * طباعة كشف حساب للمراجعة فقط مع الطبيب دون أي تغيير على البيانات
     */
    public function printStatement(Request $request)
    {
        $staffType = $request->query('staff_type', 'doctor');
        $staffId = $request->query('staff_id');

        if (! $staffId) {
            abort(404, 'لم يتم تحديد الكادر الطبي.');
        }

        $staff = $staffType === 'doctor'
            ? Doctor::with(['user', 'department'])->findOrFail($staffId)
            : SurgicalAssistant::findOrFail($staffId);

        $settledMap = DoctorSettlementItem::with('settlement')
            ->whereHas('settlement', function ($q) use ($staffType, $staffId) {
                $q->where('staff_type', $staffType)
                    ->where('staff_id', $staffId)
                    ->where('status', 'paid');
            })
            ->get()
            ->keyBy(fn ($item) => $item->service_type.'_'.$item->reference_id);

        $items = $staffType === 'doctor'
            ? $this->fetchDoctorItems($staff, $settledMap)
            : $this->fetchAssistantItems($staff, $settledMap);

        // تطبيق فلاتر التاريخ والنوع في الطباعة إن وجدت
        if ($request->filled('date_from')) {
            $items = $items->filter(fn ($item) => Carbon::parse($item['service_date'])->gte($request->date_from));
        }
        if ($request->filled('date_to')) {
            $items = $items->filter(fn ($item) => Carbon::parse($item['service_date'])->lte($request->date_to));
        }
        if ($request->filled('status') && $request->status === 'pending') {
            $items = $items->filter(fn ($item) => ! $item['is_settled']);
        } elseif ($request->filled('status') && $request->status === 'settled') {
            $items = $items->filter(fn ($item) => $item['is_settled']);
        }

        $totalAmount = $items->sum('amount');
        $unsettledAmount = $items->where('is_settled', false)->sum('amount');
        $settledAmount = $items->where('is_settled', true)->sum('amount');

        return view('accounting.staff_settlements.print-statement', compact(
            'staff',
            'staffType',
            'items',
            'totalAmount',
            'unsettledAmount',
            'settledAmount'
        ));
    }

    /**
     * طباعة سند الصرف الرسمي المعتمد للتسوية
     */
    public function printSettlementVoucher(DoctorSettlement $settlement)
    {
        $settlement->load(['items', 'journalEntry.lines.account', 'cashBoxAccount', 'createdBy']);

        return view('accounting.staff_settlements.print-voucher', compact('settlement'));
    }

    /**
     * جلب كافة الخدمات والعمليات التابعة للطبيب
     */
    protected function fetchDoctorItems(Doctor $doctor, Collection $settledMap): Collection
    {
        $items = collect();

        // 1. العمليات الجراحية كجراح رئيسي (مقسمة ومرحلة فقط)
        $surgeries = Surgery::with(['patient.user', 'settlement'])
            ->where('doctor_id', $doctor->id)
            ->where('status', '!=', 'cancelled')
            ->where('payment_status', '!=', 'refunded')
            ->whereHas('settlement', function ($q) {
                $q->whereNull('additional_operation_id')
                    ->whereNull('surgery_extra_service_id')
                    ->where('status', 'posted')
                    ->whereNotNull('journal_entry_id')
                    ->where('surgeon_share', '>', 0);
            })
            ->latest('id')
            ->get();

        foreach ($surgeries as $surg) {
            $share = (float) ($surg->settlement?->surgeon_share ?? 0);

            if ($share <= 0) {
                continue;
            }

            $key = 'surgery_surgeon_'.$surg->id;
            $settledItem = $settledMap->get($key);

            $coverage = 'cash';
            if ($surg->insurance_type === 'hi' || $surg->insurance_type === 'health_insurance') {
                $coverage = 'health_insurance';
            } elseif ($surg->insurance_type === 'moi' || $surg->insurance_type === 'police') {
                $coverage = 'moi';
            }

            $items->push([
                'key' => $key,
                'service_type' => 'surgery_surgeon',
                'reference_id' => $surg->id,
                'reference_number' => 'OP-'.$surg->id,
                'service_date' => $surg->operation_date ? Carbon::parse($surg->operation_date)->toDateString() : $surg->created_at->toDateString(),
                'patient_name' => $surg->patient?->name ?? 'غير محدد',
                'service_title' => 'عملية: '.($surg->surgery_type ?? 'عملية جراحية').' (جراح رئيسي)',
                'coverage_type' => $coverage,
                'amount' => $share,
                'is_settled' => (bool) $settledItem,
                'settlement_number' => $settledItem?->settlement?->settlement_number,
                'settled_at' => $settledItem?->settlement?->paid_at,
            ]);
        }

        // 1.1 العمليات الإضافية المصفاة والمرحلة كجراح (شيت مستقل لكل عملية إضافية)
        $additionalSurgeonSettlements = SurgerySettlement::with(['surgery.patient.user', 'additionalOperation.surgicalOperation'])
            ->whereNotNull('additional_operation_id')
            ->where('surgeon_id', $doctor->id)
            ->where('surgeon_share', '>', 0)
            ->where('status', 'posted')
            ->whereNotNull('journal_entry_id')
            ->whereHas('surgery', fn ($q) => $q->where('status', '!=', 'cancelled')->where('payment_status', '!=', 'refunded'))
            ->latest('id')
            ->get();

        foreach ($additionalSurgeonSettlements as $addSt) {
            $addOpId = (int) $addSt->additional_operation_id;
            $key = 'surgery_add_surgeon_'.$addOpId;
            $settledItem = $settledMap->get($key);

            $isAddCash = ($addSt->additionalOperation?->coverage_type === 'cash');
            $coverage = 'cash';
            if (! $isAddCash) {
                if ($addSt->surgery?->insurance_type === 'hi' || $addSt->surgery?->insurance_type === 'health_insurance') {
                    $coverage = 'health_insurance';
                } elseif ($addSt->surgery?->insurance_type === 'moi' || $addSt->surgery?->insurance_type === 'police') {
                    $coverage = 'moi';
                }
            }

            $addOpTitle = $addSt->additionalOperation?->surgicalOperation?->name ?? 'عملية إضافية';
            $items->push([
                'key' => $key,
                'service_type' => 'surgery_add_surgeon',
                'reference_id' => $addOpId,
                'reference_number' => 'OP-'.$addSt->surgery_id.'-ADD-'.$addOpId,
                'service_date' => $addSt->surgery?->operation_date ? Carbon::parse($addSt->surgery->operation_date)->toDateString() : $addSt->created_at->toDateString(),
                'patient_name' => $addSt->surgery?->patient?->name ?? 'غير محدد',
                'service_title' => 'عملية إضافية: '.$addOpTitle.' (جراح رئيسي - حجز #'.$addSt->surgery_id.')',
                'coverage_type' => $coverage,
                'amount' => (float) $addSt->surgeon_share,
                'is_settled' => (bool) $settledItem,
                'settlement_number' => $settledItem?->settlement?->settlement_number,
                'settled_at' => $settledItem?->settlement?->paid_at,
            ]);
        }

        // 1.2 شيتات الخدمات المتفرقة القابلة للتقسيم (مثل إنعاش طفل / PCA) كطبيب مسؤول
        $extraServiceDocSettlements = SurgerySettlement::with(['surgery.patient.user', 'extraService.service'])
            ->whereNotNull('surgery_extra_service_id')
            ->where('surgeon_id', $doctor->id)
            ->where('surgeon_share', '>', 0)
            ->where('status', 'posted')
            ->whereNotNull('journal_entry_id')
            ->whereHas('surgery', fn ($q) => $q->where('status', '!=', 'cancelled')->where('payment_status', '!=', 'refunded'))
            ->latest('id')
            ->get();

        foreach ($extraServiceDocSettlements as $esSt) {
            $extraSrvId = (int) $esSt->surgery_extra_service_id;
            $key = 'surgery_extra_srv_doc_'.$extraSrvId;
            $settledItem = $settledMap->get($key);
            $srvTitle = $esSt->extraService?->name ?: ($esSt->extraService?->service?->name ?? 'خدمة متفرقة');

            $items->push([
                'key' => $key,
                'service_type' => 'surgery_extra_srv_doc',
                'reference_id' => $extraSrvId,
                'reference_number' => 'OP-'.$esSt->surgery_id.'-SRV-'.$extraSrvId,
                'service_date' => $esSt->surgery?->operation_date ? Carbon::parse($esSt->surgery->operation_date)->toDateString() : $esSt->created_at->toDateString(),
                'patient_name' => $esSt->surgery?->patient?->name ?? 'غير محدد',
                'service_title' => 'خدمة متفرقة: '.$srvTitle.' (الطبيب المسؤول)',
                'coverage_type' => 'cash',
                'amount' => (float) $esSt->surgeon_share,
                'is_settled' => (bool) $settledItem,
                'settlement_number' => $settledItem?->settlement?->settlement_number,
                'settled_at' => $settledItem?->settlement?->paid_at,
            ]);
        }

        // 2. العمليات الجراحية كطبيب تخدير (مقسمة ومرحلة فقط)
        $anesthesiaSettlements = SurgerySettlement::with(['surgery.patient.user', 'additionalOperation.surgicalOperation', 'extraService.service'])
            ->where('anesthesiologist_id', $doctor->id)
            ->where('anesthesiologist_share', '>', 0)
            ->where('status', 'posted')
            ->whereNotNull('journal_entry_id')
            ->whereHas('surgery', fn ($q) => $q->where('status', '!=', 'cancelled')->where('payment_status', '!=', 'refunded'))
            ->latest('id')
            ->get();

        foreach ($anesthesiaSettlements as $st) {
            $isExtraSrv = ! empty($st->surgery_extra_service_id);
            $isAdd = ! $isExtraSrv && ! empty($st->additional_operation_id);
            $sType = $isExtraSrv ? 'surgery_anesthesia_extra_srv' : ($isAdd ? 'surgery_anesthesia_add' : 'surgery_anesthesia');
            $refId = $isExtraSrv ? (int) $st->surgery_extra_service_id : ($isAdd ? (int) $st->additional_operation_id : (int) $st->surgery_id);
            $key = $sType.'_'.$refId;
            $settledItem = $settledMap->get($key);

            $coverage = 'cash';
            if ($isExtraSrv || ($isAdd && $st->additionalOperation?->coverage_type === 'cash')) {
                $coverage = 'cash';
            } elseif ($st->surgery?->insurance_type === 'hi' || $st->surgery?->insurance_type === 'health_insurance') {
                $coverage = 'health_insurance';
            } elseif ($st->surgery?->insurance_type === 'moi') {
                $coverage = 'moi';
            }

            $addTitle = $isExtraSrv
                ? (' — خدمة ('.($st->extraService?->name ?: ($st->extraService?->service?->name ?? 'متفرقة')).')')
                : ($isAdd ? (' ('.$st->additionalOperation?->surgicalOperation?->name.')') : '');
            $items->push([
                'key' => $key,
                'service_type' => $sType,
                'reference_id' => $refId,
                'reference_number' => $isExtraSrv ? ('OP-'.$st->surgery_id.'-SRV-'.$refId) : ($isAdd ? ('OP-'.$st->surgery_id.'-ADD-'.$refId) : ('OP-'.$st->surgery_id)),
                'service_date' => $st->surgery?->operation_date ? Carbon::parse($st->surgery->operation_date)->toDateString() : $st->created_at->toDateString(),
                'patient_name' => $st->surgery?->patient?->name ?? 'غير محدد',
                'service_title' => 'أتعاب تخدير عن العملية #'.$st->surgery_id.$addTitle,
                'coverage_type' => $coverage,
                'amount' => (float) $st->anesthesiologist_share,
                'is_settled' => (bool) $settledItem,
                'settlement_number' => $settledItem?->settlement?->settlement_number,
                'settled_at' => $settledItem?->settlement?->paid_at,
            ]);
        }

        // 2.1 أتعاب الأطباء الإضافيين (جراح ثانٍ / مخدر ثانٍ) من شيت التوزيع المرحّل (extra_staff)
        $extraDocSettlements = SurgerySettlement::with(['surgery.patient.user', 'additionalOperation.surgicalOperation'])
            ->whereNotNull('distribution_breakdown')
            ->where('status', 'posted')
            ->whereNotNull('journal_entry_id')
            ->whereHas('surgery', fn ($q) => $q->where('status', '!=', 'cancelled')->where('payment_status', '!=', 'refunded'))
            ->latest('id')
            ->get();

        foreach ($extraDocSettlements as $st) {
            $extraStaff = $st->getNormalizedDistribution()['extra_staff'] ?? [];
            foreach ($extraStaff as $idx => $staffRow) {
                if ((int) ($staffRow['doctor_id'] ?? 0) !== (int) $doctor->id) {
                    continue;
                }
                $extraAmt = (float) ($staffRow['amount'] ?? 0);
                if ($extraAmt <= 0) {
                    continue;
                }

                $sType = 'surgery_extra_doc_'.$idx;
                $refId = (int) $st->id;
                $key = $sType.'_'.$refId;
                $settledItem = $settledMap->get($key);

                $isAdd = ! empty($st->additional_operation_id);
                $coverage = 'cash';
                if ($isAdd && $st->additionalOperation?->coverage_type === 'cash') {
                    $coverage = 'cash';
                } elseif ($st->surgery?->insurance_type === 'hi' || $st->surgery?->insurance_type === 'health_insurance') {
                    $coverage = 'health_insurance';
                } elseif ($st->surgery?->insurance_type === 'moi') {
                    $coverage = 'moi';
                }

                $roleLabel = ($staffRow['role'] ?? 'surgeon') === 'anesthesiologist' ? 'طبيب تخدير إضافي' : 'جراح مشارك / إضافي';
                $noteTxt = ! empty($staffRow['note']) ? ' - '.$staffRow['note'] : '';
                $items->push([
                    'key' => $key,
                    'service_type' => $sType,
                    'reference_id' => $refId,
                    'reference_number' => 'OP-'.$st->surgery_id.'-EX-'.($idx + 1),
                    'service_date' => $st->surgery?->operation_date ? Carbon::parse($st->surgery->operation_date)->toDateString() : $st->created_at->toDateString(),
                    'patient_name' => $st->surgery?->patient?->name ?? 'غير محدد',
                    'service_title' => 'عملية: '.($st->surgery?->surgery_type ?? 'عملية جراحية')." ({$roleLabel}{$noteTxt})",
                    'coverage_type' => $coverage,
                    'amount' => $extraAmt,
                    'is_settled' => (bool) $settledItem,
                    'settlement_number' => $settledItem?->settlement?->settlement_number,
                    'settled_at' => $settledItem?->settlement?->paid_at,
                ]);
            }
        }

        // 3. كشفيات العيادات الاستشارية والطوارئ من DoctorDue
        $dues = DoctorDue::with(['payment.patient', 'payment.appointment.patient'])
            ->where('doctor_id', $doctor->id)
            ->where(function ($q) {
                $q->whereNull('notes')
                    ->orWhere(function ($sq) {
                        $sq->where('notes', 'not like', '%عملي%')
                            ->where('notes', 'not like', '%جراح%');
                    });
            })
            ->latest('id')
            ->get();

        foreach ($dues as $due) {
            $key = 'clinic_visit_'.$due->id;
            $settledItem = $settledMap->get($key);
            $isPaidDue = $due->status === 'paid' || (bool) $settledItem;

            $coverage = 'cash';
            if ($due->payment?->insurance_type === 'hi' || $due->payment?->insurance_type === 'health_insurance') {
                $coverage = 'health_insurance';
            } elseif ($due->payment?->insurance_type === 'moi') {
                $coverage = 'moi';
            }

            $patientName = $due->payment?->patient?->name
                ?? ($due->payment?->appointment?->patient?->name ?? 'مريض عيادة');

            $items->push([
                'key' => $key,
                'service_type' => 'clinic_visit',
                'reference_id' => $due->id,
                'doctor_due_id' => $due->id,
                'reference_number' => $due->payment?->receipt_number ?? 'DUE-'.$due->id,
                'service_date' => $due->created_at ? $due->created_at->toDateString() : now()->toDateString(),
                'patient_name' => $patientName,
                'service_title' => 'كشفية عيادة / استشارة - '.$due->notes,
                'coverage_type' => $coverage,
                'amount' => (float) $due->amount,
                'is_settled' => $isPaidDue,
                'settlement_number' => $settledItem?->settlement?->settlement_number ?? ($due->status === 'paid' ? 'مسدد سابقاً' : null),
                'settled_at' => $settledItem?->settlement?->paid_at ?? $due->paid_at,
            ]);
        }

        return $items->sortByDesc('service_date')->values();
    }

    /**
     * جلب حصص وعمليات مساعد الجراح أو مساعد التخدير أو المعين
     */
    protected function fetchAssistantItems(SurgicalAssistant $assistant, Collection $settledMap): Collection
    {
        $items = collect();

        $settlements = SurgerySettlement::with(['surgery.patient.user', 'additionalOperation.surgicalOperation', 'extraService.service'])
            ->where('status', 'posted')
            ->whereNotNull('journal_entry_id')
            ->where(function ($q) use ($assistant) {
                $q->where('surgical_assistant_name', $assistant->name)
                    ->orWhere('anesthesia_assistant_name', $assistant->name)
                    ->orWhere('theater_attendant_name', $assistant->name);
            })
            ->whereHas('surgery', fn ($q) => $q->where('status', '!=', 'cancelled')->where('payment_status', '!=', 'refunded'))
            ->latest('id')
            ->get();

        foreach ($settlements as $st) {
            $share = 0.0;
            $roleLabel = 'مساعد';

            if ($st->surgical_assistant_name === $assistant->name && $st->surgical_assistant_share > 0) {
                $share = (float) $st->surgical_assistant_share;
                $roleLabel = 'مساعد جراح';
            } elseif ($st->anesthesia_assistant_name === $assistant->name && $st->anesthesia_assistant_share > 0) {
                $share = (float) $st->anesthesia_assistant_share;
                $roleLabel = 'مساعد تخدير';
            } elseif ($st->theater_attendant_name === $assistant->name && $st->theater_attendant_share > 0) {
                $share = (float) $st->theater_attendant_share;
                $roleLabel = 'معين صالة / قابلة';
            }

            if ($share <= 0) {
                continue;
            }

            $isExtraSrv = ! empty($st->surgery_extra_service_id);
            $isAdd = ! $isExtraSrv && ! empty($st->additional_operation_id);
            $sType = $isExtraSrv ? 'surgery_assistant_extra_srv' : ($isAdd ? 'surgery_assistant_add' : 'surgery_assistant');
            $refId = $isExtraSrv ? (int) $st->surgery_extra_service_id : ($isAdd ? (int) $st->additional_operation_id : (int) $st->surgery_id);
            $key = $sType.'_'.$refId.'_'.$assistant->id;
            $settledItem = $settledMap->get($key);

            $coverage = 'cash';
            if ($isExtraSrv || ($isAdd && $st->additionalOperation?->coverage_type === 'cash')) {
                $coverage = 'cash';
            } elseif ($st->surgery?->insurance_type === 'hi' || $st->surgery?->insurance_type === 'health_insurance') {
                $coverage = 'health_insurance';
            } elseif ($st->surgery?->insurance_type === 'moi') {
                $coverage = 'moi';
            }

            $addTitle = $isExtraSrv
                ? (' — خدمة ('.($st->extraService?->name ?: ($st->extraService?->service?->name ?? 'متفرقة')).')')
                : ($isAdd ? (' ('.$st->additionalOperation?->surgicalOperation?->name.')') : '');
            $items->push([
                'key' => $key,
                'service_type' => $sType,
                'reference_id' => $refId,
                'reference_number' => $isExtraSrv ? ('OP-'.$st->surgery_id.'-SRV-'.$refId) : ($isAdd ? ('OP-'.$st->surgery_id.'-ADD-'.$refId) : ('OP-'.$st->surgery_id)),
                'service_date' => $st->surgery?->operation_date ? Carbon::parse($st->surgery->operation_date)->toDateString() : $st->created_at->toDateString(),
                'patient_name' => $st->surgery?->patient?->name ?? 'غير محدد',
                'service_title' => "أتعاب ({$roleLabel}) عن العملية #{$st->surgery_id}{$addTitle}",
                'coverage_type' => $coverage,
                'amount' => $share,
                'is_settled' => (bool) $settledItem,
                'settlement_number' => $settledItem?->settlement?->settlement_number,
                'settled_at' => $settledItem?->settlement?->paid_at,
            ]);
        }

        // المساعدون الإضافيون المضافون عبر زر (+) في شيت التوزيع المرحّل (extra_staff)
        $extraAsstSettlements = SurgerySettlement::with(['surgery.patient.user', 'additionalOperation.surgicalOperation'])
            ->whereNotNull('distribution_breakdown')
            ->where('status', 'posted')
            ->whereNotNull('journal_entry_id')
            ->whereHas('surgery', fn ($q) => $q->where('status', '!=', 'cancelled')->where('payment_status', '!=', 'refunded'))
            ->latest('id')
            ->get();

        $asstRoleLabels = [
            'surgical_assistant' => 'مساعد جراح إضافي',
            'anesthesia_assistant' => 'مساعد تخدير إضافي',
            'theater_attendant' => 'معين صالة / قابلة إضافية',
        ];
        foreach ($extraAsstSettlements as $st) {
            $extraStaff = $st->getNormalizedDistribution()['extra_staff'] ?? [];
            foreach ($extraStaff as $idx => $staffRow) {
                $role = $staffRow['role'] ?? '';
                if (! isset($asstRoleLabels[$role])) {
                    continue;
                }
                $matchesId = ! empty($staffRow['assistant_id']) && (int) $staffRow['assistant_id'] === (int) $assistant->id;
                $matchesName = trim((string) ($staffRow['name'] ?? '')) === trim((string) $assistant->name);
                if (! $matchesId && ! $matchesName) {
                    continue;
                }
                $extraAmt = (float) ($staffRow['amount'] ?? 0);
                if ($extraAmt <= 0) {
                    continue;
                }

                $sType = 'surgery_extra_asst_'.$idx;
                $refId = (int) $st->id;
                $key = $sType.'_'.$refId;
                $settledItem = $settledMap->get($key);

                $isAdd = ! empty($st->additional_operation_id);
                $coverage = 'cash';
                if ($isAdd && $st->additionalOperation?->coverage_type === 'cash') {
                    $coverage = 'cash';
                } elseif ($st->surgery?->insurance_type === 'hi' || $st->surgery?->insurance_type === 'health_insurance') {
                    $coverage = 'health_insurance';
                } elseif ($st->surgery?->insurance_type === 'moi') {
                    $coverage = 'moi';
                }

                $items->push([
                    'key' => $key,
                    'service_type' => $sType,
                    'reference_id' => $refId,
                    'reference_number' => 'OP-'.$st->surgery_id.'-EXA-'.($idx + 1),
                    'service_date' => $st->surgery?->operation_date ? Carbon::parse($st->surgery->operation_date)->toDateString() : $st->created_at->toDateString(),
                    'patient_name' => $st->surgery?->patient?->name ?? 'غير محدد',
                    'service_title' => "أتعاب ({$asstRoleLabels[$role]}) عن العملية #{$st->surgery_id}",
                    'coverage_type' => $coverage,
                    'amount' => $extraAmt,
                    'is_settled' => (bool) $settledItem,
                    'settlement_number' => $settledItem?->settlement?->settlement_number,
                    'settled_at' => $settledItem?->settlement?->paid_at,
                ]);
            }
        }

        return $items->sortByDesc('service_date')->values();
    }

    /**
     * التحقق من أن بند العملية الجراحية مرتبط بتسوية مقسمة ومرحلة بقيد محاسبي
     */
    protected function isSurgeryItemPosted(string $serviceType, int $referenceId): bool
    {
        if (! str_starts_with($serviceType, 'surgery_')) {
            return true;
        }

        if ($referenceId <= 0) {
            return false;
        }

        $query = SurgerySettlement::query()
            ->where('status', 'posted')
            ->whereNotNull('journal_entry_id');

        if ($serviceType === 'surgery_surgeon' || $serviceType === 'surgery_anesthesia' || $serviceType === 'surgery_assistant') {
            return (clone $query)
                ->where('surgery_id', $referenceId)
                ->whereNull('additional_operation_id')
                ->whereNull('surgery_extra_service_id')
                ->exists();
        }

        if ($serviceType === 'surgery_add_surgeon' || $serviceType === 'surgery_anesthesia_add' || $serviceType === 'surgery_assistant_add') {
            return (clone $query)
                ->where('additional_operation_id', $referenceId)
                ->exists();
        }

        if ($serviceType === 'surgery_extra_srv_doc' || $serviceType === 'surgery_anesthesia_extra_srv' || $serviceType === 'surgery_assistant_extra_srv') {
            return (clone $query)
                ->where('surgery_extra_service_id', $referenceId)
                ->exists();
        }

        if (str_starts_with($serviceType, 'surgery_extra_doc_') || str_starts_with($serviceType, 'surgery_extra_asst_')) {
            return (clone $query)
                ->where('id', $referenceId)
                ->exists();
        }

        return false;
    }

    /**
     * جلب العمليات المدفوعة التي تخص الطبيب ولم تُقسم أو لم تُرحّل بعد (للتنبيه فقط)
     */
    protected function fetchPendingDoctorSurgeries(Doctor $doctor): Collection
    {
        $notices = collect();

        $unsettledPrimary = Surgery::with(['patient.user', 'settlement'])
            ->where('doctor_id', $doctor->id)
            ->where('status', '!=', 'cancelled')
            ->where('payment_status', '!=', 'refunded')
            ->where(function ($q) {
                $q->whereIn('payment_status', ['paid', 'partial'])
                    ->orWhereHas('payments', fn ($pq) => $pq->whereNull('voided_at')->where('amount', '>', 0));
            })
            ->whereDoesntHave('settlement', function ($q) {
                $q->whereNull('additional_operation_id')
                    ->whereNull('surgery_extra_service_id')
                    ->where('status', 'posted')
                    ->whereNotNull('journal_entry_id');
            })
            ->latest('id')
            ->limit(15)
            ->get();

        foreach ($unsettledPrimary as $surg) {
            $hasSettlement = (bool) $surg->settlement;
            $notices->push([
                'surgery_id' => $surg->id,
                'patient_name' => $surg->patient?->name ?? 'غير محدد',
                'surgery_type' => $surg->surgery_type ?? 'عملية جراحية',
                'status_label' => $hasSettlement ? 'مقسمة بانتظار الترحيل المحاسبي' : 'بانتظار التقسيم في شيت التسوية',
                'action_url' => $hasSettlement
                    ? route('accountant.surgeries.posting', $surg->id)
                    : route('accountant.surgeries.review', $surg->id),
                'action_label' => $hasSettlement ? 'الذهاب للترحيل' : 'فتح شيت التقسيم',
            ]);
        }

        $unpostedAnesthOrAdd = SurgerySettlement::with(['surgery.patient.user', 'additionalOperation.surgicalOperation'])
            ->where(function ($q) use ($doctor) {
                $q->where('surgeon_id', $doctor->id)
                    ->orWhere('anesthesiologist_id', $doctor->id);
            })
            ->where(function ($q) {
                $q->where('status', '!=', 'posted')->orWhereNull('journal_entry_id');
            })
            ->whereHas('surgery', fn ($q) => $q->where('status', '!=', 'cancelled')->where('payment_status', '!=', 'refunded'))
            ->latest('id')
            ->limit(15)
            ->get();

        foreach ($unpostedAnesthOrAdd as $st) {
            if ($notices->contains('surgery_id', $st->surgery_id)) {
                continue;
            }
            $notices->push([
                'surgery_id' => $st->surgery_id,
                'patient_name' => $st->surgery?->patient?->name ?? 'غير محدد',
                'surgery_type' => $st->additionalOperation?->surgicalOperation?->name ?? ($st->surgery?->surgery_type ?? 'عملية جراحية'),
                'status_label' => 'مقسمة بانتظار الترحيل المحاسبي',
                'action_url' => route('accountant.surgeries.posting', array_filter([
                    'surgery' => $st->surgery_id,
                    'op_id' => $st->additional_operation_id,
                    'extra_id' => $st->surgery_extra_service_id,
                ])),
                'action_label' => 'الذهاب للترحيل',
            ]);
        }

        return $notices->values();
    }

    /**
     * جلب العمليات المقسمة غير المرحلة الخاصة بالمساعد (للتنبيه فقط)
     */
    protected function fetchPendingAssistantSurgeries(SurgicalAssistant $assistant): Collection
    {
        return SurgerySettlement::with(['surgery.patient.user', 'additionalOperation.surgicalOperation'])
            ->where(function ($q) use ($assistant) {
                $q->where('surgical_assistant_name', $assistant->name)
                    ->orWhere('anesthesia_assistant_name', $assistant->name)
                    ->orWhere('theater_attendant_name', $assistant->name);
            })
            ->where(function ($q) {
                $q->where('status', '!=', 'posted')->orWhereNull('journal_entry_id');
            })
            ->whereHas('surgery', fn ($q) => $q->where('status', '!=', 'cancelled')->where('payment_status', '!=', 'refunded'))
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn ($st) => [
                'surgery_id' => $st->surgery_id,
                'patient_name' => $st->surgery?->patient?->name ?? 'غير محدد',
                'surgery_type' => $st->additionalOperation?->surgicalOperation?->name ?? ($st->surgery?->surgery_type ?? 'عملية جراحية'),
                'status_label' => 'مقسمة بانتظار الترحيل المحاسبي',
                'action_url' => route('accountant.surgeries.posting', array_filter([
                    'surgery' => $st->surgery_id,
                    'op_id' => $st->additional_operation_id,
                    'extra_id' => $st->surgery_extra_service_id,
                ])),
                'action_label' => 'الذهاب للترحيل',
            ])
            ->values();
    }
}
