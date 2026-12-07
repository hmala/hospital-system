<?php

namespace App\Http\Controllers\Statistics;

use App\Exports\Statistics\DailySurgeriesReportExport;
use App\Http\Controllers\Controller;
use App\Services\Statistics\DailySurgeriesReportService;
use App\Services\Statistics\StatisticsContextService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class DailySurgeriesReportController extends Controller
{
    public function __construct(
        private readonly StatisticsContextService $contextService,
        private readonly DailySurgeriesReportService $reportService
    ) {}

    public function index(Request $request)
    {
        $range = $this->resolveReportRange($request);
        $doctorId = $request->filled('doctor_id') ? (int) $request->input('doctor_id') : null;
        $showAmount = $request->boolean('show_amount', true);

        $report = $this->reportService->buildReport($range['from'], $range['to'], $doctorId);
        $hospital = $this->contextService->getHospitalInfo();

        return view('statistics.daily-surgeries.index', compact(
            'range',
            'doctorId',
            'showAmount',
            'report',
            'hospital'
        ));
    }

    public function print(Request $request)
    {
        $range = $this->resolveReportRange($request);
        $doctorId = $request->filled('doctor_id') ? (int) $request->input('doctor_id') : null;
        $showAmount = $request->boolean('show_amount', false);

        $report = $this->reportService->buildReport($range['from'], $range['to'], $doctorId);
        $hospital = $this->contextService->getHospitalInfo();

        return view('statistics.daily-surgeries.print', compact(
            'range',
            'doctorId',
            'showAmount',
            'report',
            'hospital'
        ));
    }

    public function export(Request $request)
    {
        $range = $this->resolveReportRange($request);
        $doctorId = $request->filled('doctor_id') ? (int) $request->input('doctor_id') : null;
        $showAmount = $request->boolean('show_amount', true);

        $report = $this->reportService->buildReport($range['from'], $range['to'], $doctorId);
        $fileName = 'daily-surgeries-'.$range['from']->format('Ymd').'-'.$range['to']->format('Ymd').'.xlsx';

        return Excel::download(new DailySurgeriesReportExport($report['rows'], $range, $showAmount), $fileName);
    }

    private function resolveReportRange(Request $request): array
    {
        if ($request->filled('date') && ! $request->filled('from')) {
            $d = Carbon::parse($request->input('date'));

            return [
                'period_type' => 'range',
                'from' => $d->copy()->startOfDay(),
                'to' => $d->copy()->endOfDay(),
                'month' => $d->format('Y-m'),
                'year' => (int) $d->year,
            ];
        }

        $filters = $request->all();
        if (! $request->filled('from') && ! $request->filled('to') && ! $request->filled('period_type')) {
            $filters['from'] = now()->toDateString();
            $filters['to'] = now()->toDateString();
        }

        return $this->contextService->resolveDateRange($filters);
    }
}
