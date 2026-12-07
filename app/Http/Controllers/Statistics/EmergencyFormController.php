<?php

namespace App\Http\Controllers\Statistics;

use App\Http\Controllers\Controller;
use App\Services\Statistics\MinistryEmergencyFormExport;
use App\Services\Statistics\MinistryEmergencyFormService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmergencyFormController extends Controller
{
    public function __construct(
        private readonly MinistryEmergencyFormService $service,
        private readonly MinistryEmergencyFormExport $exporter,
    ) {}

    public function index(Request $request)
    {
        [$year, $month] = $this->resolvePeriod($request);
        $report = $this->service->buildReport($year, $month);

        return view('statistics.emergency-form.index', [
            'report' => $report,
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'arabicMonths' => MinistryEmergencyFormService::ARABIC_MONTHS,
            'ageBrackets' => MinistryEmergencyFormService::AGE_BRACKETS,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$year, $month] = $this->resolvePeriod($request);
        $report = $this->service->buildReport($year, $month);

        return $this->exporter->download($report);
    }

    private function resolvePeriod(Request $request): array
    {
        $year = (int) $request->input('year', now()->year);
        if ($year < 2020 || $year > 2100) {
            $year = (int) now()->year;
        }

        $rawMonth = $request->input('month', now()->month);
        if ($rawMonth === 'all' || $rawMonth === '' || $rawMonth === null) {
            $month = null;
        } else {
            $m = (int) $rawMonth;
            $month = ($m >= 1 && $m <= 12) ? $m : (int) now()->month;
        }

        return [$year, $month];
    }
}
