<?php

namespace App\Http\Controllers\Statistics;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Statistics\StatisticsContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatisticsDashboardController extends Controller
{
    public function __construct(
        private readonly StatisticsContextService $contextService
    ) {}

    public function index(Request $request)
    {
        $hospital = $this->contextService->getHospitalInfo();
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
            ->paginate(20)
            ->appends($request->query());

        return view('statistics.index', compact('hospital', 'range', 'status', 'summary', 'requests'));
    }

    public function searchPatients(Request $request): JsonResponse
    {
        $q = (string) $request->get('q', '');

        return response()->json($this->contextService->searchPatients($q));
    }
}
