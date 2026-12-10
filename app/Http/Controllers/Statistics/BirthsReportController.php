<?php

namespace App\Http\Controllers\Statistics;

use App\Exports\Statistics\BirthsRegistryExport;
use App\Http\Controllers\Controller;
use App\Models\StatisticsBirthFollowup;
use App\Services\Statistics\BirthsRegistryService;
use App\Services\Statistics\StatisticsContextService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class BirthsReportController extends Controller
{
    public function __construct(
        private readonly StatisticsContextService $contextService,
        private readonly BirthsRegistryService $birthsService
    ) {}

    public function index(Request $request)
    {
        $range = $this->contextService->resolveDateRange($request->all());
        $filters = [
            'q' => (string) $request->input('q', ''),
            'delivery_mode' => (string) $request->input('delivery_mode', 'all'),
            'contact_status' => (string) $request->input('contact_status', 'all'),
        ];

        $registry = $this->birthsService->buildRegistry($range['from'], $range['to'], $filters);
        $hospital = $this->contextService->getHospitalInfo();

        return view('statistics.births.index', compact('range', 'filters', 'registry', 'hospital'));
    }

    public function updateFollowup(Request $request)
    {
        $validated = $request->validate([
            'source_type' => 'required|in:observation,surgery',
            'source_id' => 'required|integer|min:1',
            'patient_id' => 'nullable|exists:patients,id',
            'contact_status' => 'required|in:pending,contacted,no_answer',
            'contact_phone_used' => 'nullable|string|max:60',
            'notes' => 'nullable|string|max:1000',
        ]);

        $followup = StatisticsBirthFollowup::updateOrCreate(
            [
                'source_type' => $validated['source_type'],
                'source_id' => (int) $validated['source_id'],
            ],
            [
                'patient_id' => $validated['patient_id'] ?? null,
                'contact_status' => $validated['contact_status'],
                'contact_phone_used' => trim((string) ($validated['contact_phone_used'] ?? '')) ?: null,
                'contacted_at' => $validated['contact_status'] === StatisticsBirthFollowup::STATUS_PENDING ? null : now(),
                'contacted_by' => auth()->id(),
                'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
            ]
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'status' => $followup->contact_status,
                'status_label' => $followup->status_label,
                'contacted_at' => $followup->contacted_at?->format('Y-m-d H:i') ?? '',
                'contacted_by' => auth()->user()?->name ?? '',
            ]);
        }

        return back()->with('success', 'تم تحديث حالة التواصل مع الأهل بنجاح.');
    }

    public function print(Request $request)
    {
        $range = $this->contextService->resolveDateRange($request->all());
        $filters = [
            'q' => (string) $request->input('q', ''),
            'delivery_mode' => (string) $request->input('delivery_mode', 'all'),
            'contact_status' => (string) $request->input('contact_status', 'all'),
        ];

        $registry = $this->birthsService->buildRegistry($range['from'], $range['to'], $filters);
        $hospital = $this->contextService->getHospitalInfo();

        return view('statistics.births.print', compact('range', 'filters', 'registry', 'hospital'));
    }

    public function export(Request $request)
    {
        $range = $this->contextService->resolveDateRange($request->all());
        $filters = [
            'q' => (string) $request->input('q', ''),
            'delivery_mode' => (string) $request->input('delivery_mode', 'all'),
            'contact_status' => (string) $request->input('contact_status', 'all'),
        ];

        $registry = $this->birthsService->buildRegistry($range['from'], $range['to'], $filters);
        $fileName = 'births-registry-'.$range['from']->format('Ymd').'-'.$range['to']->format('Ymd').'.xlsx';

        return Excel::download(new BirthsRegistryExport($registry['rows']), $fileName);
    }
}
