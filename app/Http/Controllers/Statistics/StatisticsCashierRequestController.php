<?php

namespace App\Http\Controllers\Statistics;

use App\Http\Controllers\Controller;
use App\Models\HospitalExtraService;
use App\Models\Payment;
use App\Models\Surgery;
use App\Services\Statistics\StatisticsContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StatisticsCashierRequestController extends Controller
{
    public function __construct(
        private readonly StatisticsContextService $contextService
    ) {}

    public function index(Request $request)
    {
        $range = $this->contextService->resolveDateRange($request->all());
        $status = (string) $request->input('status', 'all');

        $baseQuery = Payment::query()
            ->where('payment_type', 'other')
            ->where('description', 'like', 'إصدار تقرير%')
            ->whereBetween('created_at', [$range['from']->copy()->startOfDay(), $range['to']->copy()->endOfDay()]);

        $summary = [
            'pending_count' => (clone $baseQuery)->whereNull('paid_at')->whereNull('voided_at')->count(),
            'paid_count' => (clone $baseQuery)->whereNotNull('paid_at')->whereNull('voided_at')->count(),
            'paid_total' => (float) (clone $baseQuery)->whereNotNull('paid_at')->whereNull('voided_at')->sum('amount'),
            'cancelled_count' => (clone $baseQuery)->whereNotNull('voided_at')->count(),
        ];

        $requests = (clone $baseQuery)
            ->with(['patient.user:id,name', 'cashier:id,name'])
            ->when($status === 'pending', fn ($q) => $q->whereNull('paid_at')->whereNull('voided_at'))
            ->when($status === 'paid', fn ($q) => $q->whereNotNull('paid_at')->whereNull('voided_at'))
            ->when($status === 'cancelled', fn ($q) => $q->whereNotNull('voided_at'))
            ->latest('id')
            ->paginate(25)
            ->appends($request->query());

        return view('statistics.cashier-requests.index', compact('range', 'status', 'summary', 'requests'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'extra_service_id' => 'required|exists:hospital_extra_services,id',
            'report_type' => 'required|in:medical_certificate,patient_account,outpatient_emergency',
            'source_type' => 'nullable|string|max:30',
            'source_id' => 'nullable|integer',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'custom_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validated['report_type'] === 'medical_certificate' && ($validated['source_type'] ?? '') === 'surgery' && ! empty($validated['source_id'])) {
            $surgery = Surgery::find($validated['source_id']);
            if ($surgery && ($surgery->payment_status !== 'paid' || ($surgery->calculatePendingItemsBreakdown()['has_unpaid_items'] ?? false))) {
                return back()->with('error', 'لا يمكن إرسال طلب تقرير لعملية ما زالت عليها مستحقات غير مسددة في الكاشير.');
            }
        }

        if ($validated['report_type'] === 'patient_account') {
            $range = $this->contextService->resolveDateRange($request->all());
            $unsettled = Surgery::where('patient_id', $validated['patient_id'])
                ->where('status', '!=', 'cancelled')
                ->whereDate('scheduled_date', '>=', $range['from']->toDateString())
                ->whereDate('scheduled_date', '<=', $range['to']->toDateString())
                ->get()
                ->contains(fn (Surgery $s) => $s->payment_status !== 'paid' || ($s->calculatePendingItemsBreakdown()['has_unpaid_items'] ?? false));

            if ($unsettled) {
                return back()->with('error', 'لا يمكن إرسال طلب قائمة حساب لمريض ما زالت عليه مستحقات غير مسددة في الكاشير.');
            }
        }

        $service = HospitalExtraService::findOrFail($validated['extra_service_id']);
        $amount = isset($validated['custom_amount']) && $validated['custom_amount'] !== ''
            ? (float) $validated['custom_amount']
            : (float) $service->default_price;

        $reportLabel = match ($validated['report_type']) {
            'medical_certificate' => 'التقرير الطبي (شهادة دخول وخروج)',
            'outpatient_emergency' => 'تقرير الاستشارية والطوارئ',
            default => 'قائمة حساب المرضى (العمليات)',
        };

        $meta = array_filter([
            'report_type' => $validated['report_type'],
            'source_type' => $validated['source_type'] ?? null,
            'source_id' => $validated['source_id'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'user_notes' => trim((string) ($validated['notes'] ?? '')),
        ], fn ($v) => $v !== null && $v !== '');

        Payment::create([
            'patient_id' => $validated['patient_id'],
            'cashier_id' => auth()->id(),
            'amount' => $amount,
            'total_amount' => $amount,
            'patient_share' => $amount,
            'insurance_share' => 0,
            'payment_method' => 'pending',
            'payment_type' => 'other',
            'description' => 'إصدار تقرير: '.$service->name.' — '.$reportLabel,
            'notes' => json_encode($meta, JSON_UNESCAPED_UNICODE),
            'paid_at' => null,
        ]);

        if ($validated['report_type'] === 'outpatient_emergency') {
            return redirect()->route('statistics.outpatient-report.index', array_filter([
                'patient_id' => $validated['patient_id'],
                'source_type' => $validated['source_type'] ?? null,
                'source_id' => $validated['source_id'] ?? null,
            ]))->with('success', 'تم إرسال طلب الوصل إلى الكاشير (قسم المتفرقات) بنجاح بمبلغ '.number_format($amount, 0).' د.ع ('.$service->name.').');
        }

        return redirect()->route('statistics.index')
            ->with('success', 'تم إرسال طلب الوصل إلى الكاشير بنجاح بمبلغ '.number_format($amount, 0).' د.ع ('.$service->name.').');
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        if ($payment->payment_type !== 'other' || $payment->paid_at !== null || $payment->voided_at !== null) {
            return back()->with('error', 'لا يمكن إلغاء هذا الطلب لأنه مدفوع أو ملغى مسبقاً.');
        }

        $payment->update([
            'voided_at' => now(),
            'voided_by' => auth()->id(),
            'void_type' => 'cancelled',
            'void_reason' => 'إلغاء طلب التقرير بناءً على رغبة المريض',
        ]);

        return back()->with('success', 'تم إلغاء طلب الوصل المعلق بنجاح.');
    }
}
