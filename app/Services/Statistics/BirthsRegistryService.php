<?php

namespace App\Services\Statistics;

use App\Models\NicuDeliveryObservation;
use App\Models\NicuDeliveryObservationBaby;
use App\Models\StatisticsBirthFollowup;
use App\Models\Surgery;
use App\Models\SurgicalOperation;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BirthsRegistryService
{
    /**
     * Build a deduplicated Births & Deliveries registry for Statistics with family contact tracking.
     *
     * @return array{rows: Collection, summary: array<string, int>}
     */
    public function buildRegistry(Carbon $from, Carbon $to, array $filters = []): array
    {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        // 1. Primary confirmed source: NicuDeliveryObservation (covers both C-section & natural deliveries)
        $observations = NicuDeliveryObservation::query()
            ->with([
                'babies',
                'patient.user:id,name,phone',
                'surgery.doctor.user:id,name',
                'surgery.surgicalOperation:id,name',
            ])
            ->whereRaw('DATE(COALESCE(delivery_date, started_at)) >= ? AND DATE(COALESCE(delivery_date, started_at)) <= ?', [$fromDate, $toDate])
            ->orderByDesc('started_at')
            ->get();

        // 2. Complementary source: Delivery-radar surgeries that do NOT yet have an observation row
        $radarOperations = SurgicalOperation::where('show_in_nicu_radar', true)->get(['id', 'name']);
        $radarOperationIds = $radarOperations->pluck('id')->all();
        $radarOperationNames = $radarOperations->pluck('name')->all();

        $unobservedSurgeries = collect();
        if (! empty($radarOperationIds) || ! empty($radarOperationNames)) {
            $unobservedSurgeries = Surgery::query()
                ->with([
                    'patient.user:id,name,phone',
                    'doctor.user:id,name',
                    'surgicalOperation:id,name',
                ])
                ->where('status', '!=', 'cancelled')
                ->whereDoesntHave('nicuDeliveryObservation')
                ->whereDate('scheduled_date', '>=', $fromDate)
                ->whereDate('scheduled_date', '<=', $toDate)
                ->where(function ($sub) use ($radarOperationIds, $radarOperationNames) {
                    if (! empty($radarOperationIds)) {
                        $sub->whereIn('surgical_operation_id', $radarOperationIds);
                    }
                    if (! empty($radarOperationNames)) {
                        $sub->orWhereIn('surgery_type', $radarOperationNames);
                    }
                    if (! empty($radarOperationIds)) {
                        $sub->orWhereHas('additionalOperations', fn ($add) => $add->whereIn('surgical_operation_id', $radarOperationIds));
                    }
                })
                ->orderByDesc('scheduled_date')
                ->orderByDesc('id')
                ->get();
        }

        // Load followups keyed by source_type:source_id
        $obsIds = $observations->pluck('id')->all();
        $surgIds = $unobservedSurgeries->pluck('id')->all();

        $followups = StatisticsBirthFollowup::query()
            ->with('contactedBy:id,name')
            ->where(function ($q) use ($obsIds, $surgIds) {
                if (! empty($obsIds)) {
                    $q->orWhere(function ($sub) use ($obsIds) {
                        $sub->where('source_type', 'observation')->whereIn('source_id', $obsIds);
                    });
                }
                if (! empty($surgIds)) {
                    $q->orWhere(function ($sub) use ($surgIds) {
                        $sub->where('source_type', 'surgery')->whereIn('source_id', $surgIds);
                    });
                }
            })
            ->get()
            ->keyBy(fn (StatisticsBirthFollowup $f) => $f->source_type.':'.$f->source_id);

        $rows = collect();

        foreach ($observations as $obs) {
            $deliveryCarbon = $obs->delivery_date
                ? Carbon::parse($obs->delivery_date)
                : ($obs->started_at ? Carbon::parse($obs->started_at) : now());

            $patient = $obs->patient;
            $motherPhone = trim((string) ($patient?->user?->phone ?? ''));
            $emergencyPhone = trim((string) ($patient?->emergency_contact ?? ''));
            $recipientPhone = trim((string) ($obs->recipient_phone ?? ''));

            $mode = $this->resolveDeliveryMode(
                $obs->procedure_performed ?: $obs->operative_description ?: $obs->surgery?->surgicalOperation?->name ?: $obs->case_of_delivery,
                (bool) $obs->surgery_id
            );

            $babies = $obs->babies->map(function (NicuDeliveryObservationBaby $baby) {
                return [
                    'born_name' => $baby->born_name,
                    'gender' => $this->normalizeBabyGender($baby->gender),
                    'gender_label' => $this->babyGenderLabel($baby->gender),
                    'live_status' => $baby->live_status,
                    'is_stillbirth' => $this->isStillbirth($baby->live_status),
                    'weight_grams' => $baby->weight_grams,
                    'disposition' => $baby->disposition,
                    'disposition_label' => $baby->disposition_label,
                ];
            });

            $babiesCount = $babies->isNotEmpty() ? $babies->count() : max(1, (int) $obs->no_of_borns);
            $maleCount = $babies->where('gender', 'male')->count();
            $femaleCount = $babies->where('gender', 'female')->count();
            $stillbirthCount = $babies->where('is_stillbirth', true)->count();
            $liveCount = max(0, $babiesCount - $stillbirthCount);

            $followup = $followups->get('observation:'.$obs->id);
            $phonesList = $this->collectUniquePhones($motherPhone, $emergencyPhone, $recipientPhone);

            $rows->push([
                'source_type' => 'observation',
                'source_id' => $obs->id,
                'patient_id' => $obs->patient_id,
                'surgery_id' => $obs->surgery_id,
                'delivery_date' => $deliveryCarbon->toDateString(),
                'delivery_date_display' => $deliveryCarbon->format('Y/m/d'),
                'delivery_time' => $obs->delivery_time ?: ($obs->started_at ? $obs->started_at->format('H:i') : '—'),
                'mother_name' => $obs->mother_name ?: ($patient?->user?->name ?? 'غير محدد'),
                'delivery_mode' => $mode,
                'delivery_mode_label' => $mode === 'natural' ? 'ولادة طبيعية' : 'عملية قيصرية',
                'doctor_name' => $obs->surgeon_name ?: ($obs->surgery?->doctor?->user?->name ?: 'غير محدد'),
                'procedure_name' => $obs->procedure_performed ?: ($obs->surgery?->surgicalOperation?->name ?? 'ولادة'),
                'babies_count' => $babiesCount,
                'male_count' => $maleCount,
                'female_count' => $femaleCount,
                'live_count' => $liveCount,
                'stillbirth_count' => $stillbirthCount,
                'babies' => $babies->values()->all(),
                'observation_status' => $obs->status,
                'observation_status_label' => $obs->status_label,
                'mother_phone' => $motherPhone,
                'emergency_contact' => $emergencyPhone,
                'recipient_phone' => $recipientPhone,
                'primary_phone' => $phonesList[0]['number'] ?? '',
                'phones_list' => $phonesList,
                'contact_status' => $followup?->contact_status ?? StatisticsBirthFollowup::STATUS_PENDING,
                'contact_status_label' => $followup?->status_label ?? StatisticsBirthFollowup::STATUS_LABELS[StatisticsBirthFollowup::STATUS_PENDING],
                'contact_phone_used' => $followup?->contact_phone_used ?? '',
                'contacted_at' => $followup?->contacted_at?->format('Y-m-d H:i') ?? '',
                'contacted_by_name' => $followup?->contactedBy?->name ?? '',
                'followup_notes' => $followup?->notes ?? '',
            ]);
        }

        foreach ($unobservedSurgeries as $surgery) {
            $deliveryCarbon = $surgery->scheduled_date ? Carbon::parse($surgery->scheduled_date) : now();
            $patient = $surgery->patient;
            $motherPhone = trim((string) ($patient?->user?->phone ?? ''));
            $emergencyPhone = trim((string) ($patient?->emergency_contact ?? ''));
            $opName = $surgery->surgicalOperation?->name ?? $surgery->surgery_type ?? 'عملية ولادة';
            $mode = $this->resolveDeliveryMode($opName, true);
            $followup = $followups->get('surgery:'.$surgery->id);
            $phonesList = $this->collectUniquePhones($motherPhone, $emergencyPhone, '');

            $rows->push([
                'source_type' => 'surgery',
                'source_id' => $surgery->id,
                'patient_id' => $surgery->patient_id,
                'surgery_id' => $surgery->id,
                'delivery_date' => $deliveryCarbon->toDateString(),
                'delivery_date_display' => $deliveryCarbon->format('Y/m/d'),
                'delivery_time' => $surgery->scheduled_time ? substr((string) $surgery->scheduled_time, 0, 5) : '—',
                'mother_name' => $patient?->user?->name ?? 'غير محدد',
                'delivery_mode' => $mode,
                'delivery_mode_label' => $mode === 'natural' ? 'ولادة طبيعية' : 'عملية قيصرية',
                'doctor_name' => $surgery->doctor?->user?->name ?? ($surgery->surgeon_name ?: 'غير محدد'),
                'procedure_name' => $opName,
                'babies_count' => 1,
                'male_count' => 0,
                'female_count' => 0,
                'live_count' => 1,
                'stillbirth_count' => 0,
                'babies' => [],
                'observation_status' => 'pending_observation',
                'observation_status_label' => 'بانتظار معاينة الخدج',
                'mother_phone' => $motherPhone,
                'emergency_contact' => $emergencyPhone,
                'recipient_phone' => '',
                'primary_phone' => $phonesList[0]['number'] ?? '',
                'phones_list' => $phonesList,
                'contact_status' => $followup?->contact_status ?? StatisticsBirthFollowup::STATUS_PENDING,
                'contact_status_label' => $followup?->status_label ?? StatisticsBirthFollowup::STATUS_LABELS[StatisticsBirthFollowup::STATUS_PENDING],
                'contact_phone_used' => $followup?->contact_phone_used ?? '',
                'contacted_at' => $followup?->contacted_at?->format('Y-m-d H:i') ?? '',
                'contacted_by_name' => $followup?->contactedBy?->name ?? '',
                'followup_notes' => $followup?->notes ?? '',
            ]);
        }

        $rows = $rows->sortByDesc('delivery_date')->values();

        // Period summary (before optional UI filters)
        $summary = [
            'total_deliveries' => $rows->count(),
            'total_babies' => (int) $rows->sum('babies_count'),
            'male_babies' => (int) $rows->sum('male_count'),
            'female_babies' => (int) $rows->sum('female_count'),
            'live_babies' => (int) $rows->sum('live_count'),
            'stillbirth_babies' => (int) $rows->sum('stillbirth_count'),
            'cesarean_count' => $rows->where('delivery_mode', 'cesarean')->count(),
            'natural_count' => $rows->where('delivery_mode', 'natural')->count(),
            'pending_contact_count' => $rows->where('contact_status', StatisticsBirthFollowup::STATUS_PENDING)->count(),
            'contacted_count' => $rows->where('contact_status', StatisticsBirthFollowup::STATUS_CONTACTED)->count(),
            'no_answer_count' => $rows->where('contact_status', StatisticsBirthFollowup::STATUS_NO_ANSWER)->count(),
        ];

        // Apply optional search / mode / contact_status filters
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $deliveryMode = (string) ($filters['delivery_mode'] ?? 'all');
        $contactStatus = (string) ($filters['contact_status'] ?? 'all');

        $filtered = $rows->filter(function (array $row) use ($search, $deliveryMode, $contactStatus) {
            if ($deliveryMode !== 'all' && $deliveryMode !== '' && $row['delivery_mode'] !== $deliveryMode) {
                return false;
            }
            if ($contactStatus !== 'all' && $contactStatus !== '' && $row['contact_status'] !== $contactStatus) {
                return false;
            }
            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $row['mother_name'],
                    $row['doctor_name'],
                    $row['procedure_name'],
                    $row['mother_phone'],
                    $row['emergency_contact'],
                    $row['recipient_phone'],
                    collect($row['babies'])->pluck('born_name')->implode(' '),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        })->values();

        return [
            'rows' => $filtered,
            'summary' => $summary,
        ];
    }

    private function resolveDeliveryMode(?string $label, bool $hasSurgery): string
    {
        $txt = mb_strtolower(trim((string) $label));
        if (str_contains($txt, 'طبيع') || str_contains($txt, 'natural') || str_contains($txt, 'nvd') || str_contains($txt, 'vaginal')) {
            return 'natural';
        }
        if (str_contains($txt, 'قيصر') || str_contains($txt, 'c-section') || str_contains($txt, 'caesarean') || str_contains($txt, 'cesarean') || $hasSurgery) {
            return 'cesarean';
        }

        return 'natural';
    }

    private function normalizeBabyGender(?string $gender): string
    {
        $g = mb_strtolower(trim((string) $gender));
        if (in_array($g, ['male', 'm', 'ذكر', 'boy'], true)) {
            return 'male';
        }
        if (in_array($g, ['female', 'f', 'أنثى', 'انثى', 'girl'], true)) {
            return 'female';
        }

        return 'unknown';
    }

    private function babyGenderLabel(?string $gender): string
    {
        return match ($this->normalizeBabyGender($gender)) {
            'male' => 'ذكر',
            'female' => 'أنثى',
            default => 'غير محدد',
        };
    }

    private function isStillbirth(?string $liveStatus): bool
    {
        $s = mb_strtolower(trim((string) $liveStatus));

        return str_contains($s, 'still') || str_contains($s, 'متوف') || str_contains($s, 'وفاة');
    }

    private function collectUniquePhones(string $motherPhone, string $emergencyPhone, string $recipientPhone): array
    {
        $list = [];
        $seen = [];
        foreach ([
            ['label' => 'هاتف المستلم', 'number' => $recipientPhone],
            ['label' => 'هاتف الأم', 'number' => $motherPhone],
            ['label' => 'هاتف الأهل/الطوارئ', 'number' => $emergencyPhone],
        ] as $entry) {
            $num = trim($entry['number']);
            if ($num === '' || isset($seen[$num])) {
                continue;
            }
            $seen[$num] = true;
            $list[] = $entry;
        }

        return $list;
    }
}
