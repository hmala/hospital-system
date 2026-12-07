<?php

namespace App\Http\Controllers\Statistics;

use App\Http\Controllers\Controller;
use App\Models\ICD10Code;
use Illuminate\Http\Request;

class StatisticsIcd10Controller extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $range = strtoupper(trim((string) $request->input('range', '')));

        $allCodes = ICD10Code::query()
            ->orderBy('code')
            ->get(['code', 'description_ar', 'description', 'category']);

        $letters = $allCodes
            ->map(fn ($item) => strtoupper(substr((string) $item->code, 0, 1)))
            ->filter(fn ($ch) => $ch !== '' && ctype_alpha($ch))
            ->unique()
            ->sort()
            ->values();

        $ranges = $letters->mapWithKeys(fn ($ch) => [$ch => "{$ch}00 - {$ch}99"]);

        $codes = $allCodes->filter(function ($item) use ($q, $range) {
            if ($range !== '' && strtoupper(substr((string) $item->code, 0, 1)) !== $range) {
                return false;
            }
            if ($q !== '') {
                $ql = mb_strtolower($q);
                $haystack = mb_strtolower(($item->code ?? '').' '.($item->description_ar ?? '').' '.($item->description ?? '').' '.($item->category ?? ''));

                return str_contains($haystack, $ql);
            }

            return true;
        })->values();

        $totalCodes = $allCodes->count();

        return view('statistics.icd10.index', compact('codes', 'allCodes', 'ranges', 'q', 'range', 'totalCodes'));
    }
}
