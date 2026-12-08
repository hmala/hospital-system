<?php

namespace App\Services\Statistics;

use App\Models\Hospital;
use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class StatisticsContextService
{
    /**
     * Resolve start/end Carbon dates from unified period filter parameters.
     * Supports: range (from/to), monthly (month=YYYY-MM), yearly (year=YYYY).
     *
     * @return array{period_type: string, from: Carbon, to: Carbon, month: string, year: int}
     */
    public function resolveDateRange(array $filters): array
    {
        $periodType = $filters['period_type'] ?? 'range';
        $month = $filters['month'] ?? now()->format('Y-m');
        $year = (int) ($filters['year'] ?? now()->year);

        if ($periodType === 'monthly' && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $from = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $to = $from->copy()->endOfMonth();
        } elseif ($periodType === 'yearly' && $year >= 2000 && $year <= 2100) {
            $from = Carbon::create($year, 1, 1)->startOfYear();
            $to = $from->copy()->endOfYear();
        } else {
            $periodType = 'range';
            $from = ! empty($filters['from'])
                ? Carbon::parse($filters['from'])->startOfDay()
                : now()->startOfMonth();
            $to = ! empty($filters['to'])
                ? Carbon::parse($filters['to'])->endOfDay()
                : now()->endOfDay();
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [
            'period_type' => $periodType,
            'from' => $from,
            'to' => $to,
            'month' => $month,
            'year' => $year,
        ];
    }

    /**
     * Get hospital branding info (read-only) for official print headers and footers.
     */
    public function getHospitalInfo(): array
    {
        $hospital = Hospital::query()->first();

        $logoSrc = null;
        if (! empty($hospital?->logo)) {
            $logoRel = ltrim((string) $hospital->logo, '/');
            if (file_exists(public_path($logoRel)) && filesize(public_path($logoRel)) > 0) {
                $ext = pathinfo(public_path($logoRel), PATHINFO_EXTENSION) ?: 'jpeg';
                $logoSrc = 'data:image/'.$ext.';base64,'.base64_encode((string) file_get_contents(public_path($logoRel)));
            } elseif (file_exists(storage_path('app/public/'.$logoRel)) && filesize(storage_path('app/public/'.$logoRel)) > 0) {
                $ext = pathinfo(storage_path('app/public/'.$logoRel), PATHINFO_EXTENSION) ?: 'jpeg';
                $logoSrc = 'data:image/'.$ext.';base64,'.base64_encode((string) file_get_contents(storage_path('app/public/'.$logoRel)));
            }
        }
        if (! $logoSrc && file_exists(public_path('images/1.jpg')) && filesize(public_path('images/1.jpg')) > 0) {
            $logoSrc = 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents(public_path('images/1.jpg')));
        }

        return [
            'name_ar' => $hospital?->name ?: config('app.name', 'مستشفى الكفاءات الأهلي'),
            'name_en' => ! empty($hospital?->name_en) ? $hospital->name_en : 'Al-Kafaat Private Hospital',
            'address' => $hospital?->address ?: 'بغداد - الحارثية، شارع الكندي',
            'phone' => $hospital?->phone ?: '+964 (0) 776 050 7060',
            'email' => $hospital?->email ?? 'info@alkafaat-hospital.com',
            'logo_src' => $logoSrc ?: asset('images/1.jpg'),
        ];
    }

    /**
     * Search patients (read-only) by name, medical number, or phone.
     */
    public function searchPatients(string $query, int $limit = 15): Collection
    {
        $q = trim($query);
        if ($q === '') {
            return collect();
        }

        return Patient::query()
            ->with('user:id,name,phone')
            ->where(function ($sub) use ($q) {
                if (ctype_digit($q)) {
                    $sub->where('id', (int) $q)
                        ->orWhere('national_id', 'LIKE', "%{$q}%")
                        ->orWhere('insurance_card_no', 'LIKE', "%{$q}%")
                        ->orWhere('insurance_number', 'LIKE', "%{$q}%");
                } else {
                    $sub->where('national_id', 'LIKE', "%{$q}%")
                        ->orWhere('insurance_card_no', 'LIKE', "%{$q}%");
                }
                $sub->orWhereHas('user', function ($uq) use ($q) {
                    $uq->where('name', 'LIKE', "%{$q}%")
                        ->orWhere('phone', 'LIKE', "%{$q}%");
                });
            })
            ->limit($limit)
            ->get()
            ->map(function (Patient $patient) {
                return [
                    'id' => $patient->id,
                    'name' => $patient->user?->name ?? 'مريض #'.$patient->id,
                    'medical_number' => (string) $patient->id,
                    'phone' => $patient->user?->phone ?? '',
                ];
            });
    }
}
