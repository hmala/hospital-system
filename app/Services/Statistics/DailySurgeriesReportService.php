<?php

namespace App\Services\Statistics;

use App\Models\Doctor;
use App\Models\Surgery;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DailySurgeriesReportService
{
    /**
     * Build Daily/Period Surgeries List (قائمة العمليات ليوم / لفترة) — Read-Only.
     *
     * @return array{rows: Collection, doctors: Collection, total_count: int, total_amount: float}
     */
    public function buildReport(Carbon $from, Carbon $to, ?int $doctorId = null): array
    {
        $surgeries = Surgery::query()
            ->with([
                'patient.user:id,name,date_of_birth,gender',
                'doctor.user:id,name',
                'room:id,room_number',
                'surgicalOperation:id,name',
                'additionalOperations.surgicalOperation:id,name',
            ])
            ->where('status', '!=', 'cancelled')
            ->whereDate('scheduled_date', '>=', $from->toDateString())
            ->whereDate('scheduled_date', '<=', $to->toDateString())
            ->when($doctorId, fn ($q) => $q->where('doctor_id', $doctorId))
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->orderBy('id')
            ->get();

        $rows = $surgeries->map(function (Surgery $surgery) {
            $patient = $surgery->patient;
            $dob = $patient?->user?->date_of_birth ?? $patient?->date_of_birth ?? $patient?->birth_date;
            $age = $patient?->age ?? ($dob ? Carbon::parse($dob)->age : null);
            $genderChar = match (strtolower((string) ($patient?->gender ?? $patient?->user?->gender ?? ''))) {
                'male', 'm', 'ذكر' => 'M',
                'female', 'f', 'أنثى', 'انثى' => 'F',
                default => '',
            };
            $ageGender = ($age !== null ? $age : '—').$genderChar;

            $mainOp = $surgery->surgicalOperation?->name
                ?? $surgery->surgery_type_detail
                ?? $surgery->surgery_type
                ?? 'عملية جراحية';

            $procedures = collect([$mainOp]);
            foreach ($surgery->additionalOperations ?? [] as $addOp) {
                $name = trim((string) ($addOp->surgicalOperation?->name ?? ''));
                if ($name !== '' && ! $procedures->contains($name)) {
                    $procedures->push($name);
                }
            }

            $amount = (float) ($surgery->surgery_fee_paid_amount > 0
                ? $surgery->surgery_fee_paid_amount
                : ($surgery->surgery_fee ?? 0));

            return [
                'id' => $surgery->id,
                'entry_date' => $surgery->scheduled_date ? Carbon::parse($surgery->scheduled_date)->format('d/m/Y') : '—',
                'exit_date' => $surgery->discharged_at ? Carbon::parse($surgery->discharged_at)->format('d/m/Y') : '—',
                'patient_name' => $patient?->user?->name ?? 'غير محدد',
                'age_gender' => $ageGender,
                'room' => $surgery->room?->room_number ?? '—',
                'surgeon' => $surgery->doctor?->user?->name ?? ($surgery->surgeon_name ?: '—'),
                'procedures' => $procedures->values()->all(),
                'amount' => $amount,
                'payment_status' => $surgery->payment_status,
            ];
        });

        $doctors = Doctor::query()
            ->with('user:id,name')
            ->whereHas('surgeries', function ($q) use ($from, $to) {
                $q->where('status', '!=', 'cancelled')
                    ->whereDate('scheduled_date', '>=', $from->toDateString())
                    ->whereDate('scheduled_date', '<=', $to->toDateString());
            })
            ->get()
            ->sortBy(fn ($d) => $d->user?->name ?? '')
            ->values();

        return [
            'rows' => $rows,
            'doctors' => $doctors,
            'total_count' => $rows->count(),
            'total_amount' => (float) $rows->sum('amount'),
        ];
    }
}
