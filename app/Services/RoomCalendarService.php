<?php

namespace App\Services;

use App\Models\BedReservation;
use App\Models\Room;
use App\Models\Surgery;

class RoomCalendarService
{
    /**
     * بناء خريطة/كالندر حالة الغرف الفعلي (شاغر / مشغول / مخرج طبياً / انتظار)
     */
    public function build(string $search = ''): array
    {
        $floorRank = static function (?string $floor): array {
            $raw = trim((string) $floor);
            if ($raw === '') {
                return [9999, ''];
            }
            $normalized = str_replace(['أ', 'إ', 'آ'], 'ا', mb_strtolower($raw));
            $ordinals = [
                'سرداب' => -1, 'القبو' => -1, 'قبو' => -1,
                'ارضي' => 0, 'الارضي' => 0, 'ground' => 0,
                'اول' => 1, 'الاول' => 1, 'first' => 1,
                'ثاني' => 2, 'الثاني' => 2, 'second' => 2,
                'ثالث' => 3, 'الثالث' => 3, 'third' => 3,
                'رابع' => 4, 'الرابع' => 4, 'fourth' => 4,
                'خامس' => 5, 'الخامس' => 5, 'fifth' => 5,
                'سادس' => 6, 'السادس' => 6, 'sixth' => 6,
                'سابع' => 7, 'السابع' => 7, 'seventh' => 7,
                'ثامن' => 8, 'الثامن' => 8, 'eighth' => 8,
                'تاسع' => 9, 'التاسع' => 9, 'ninth' => 9,
                'عاشر' => 10, 'العاشر' => 10, 'tenth' => 10,
            ];
            foreach ($ordinals as $word => $rank) {
                if (str_contains($normalized, $word)) {
                    return [$rank, $raw];
                }
            }
            if (preg_match('/-?\d+/', $normalized, $m)) {
                return [(int) $m[0], $raw];
            }

            return [999, $raw];
        };

        $rooms = Room::where('is_active', true)
            ->get()
            ->sort(function ($a, $b) use ($floorRank) {
                $ra = $floorRank($a->floor);
                $rb = $floorRank($b->floor);
                if ($ra[0] !== $rb[0]) {
                    return $ra[0] <=> $rb[0];
                }
                if ($ra[1] !== $rb[1]) {
                    return strcmp($ra[1], $rb[1]);
                }

                return strnatcasecmp((string) $a->room_number, (string) $b->room_number);
            })
            ->values();

        $activeSurgeries = Surgery::with(['patient.user', 'doctor.user'])
            ->whereNotNull('room_id')
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
            ->whereNull('discharged_at')
            ->whereNull('medical_discharged_at')
            ->get()
            ->groupBy('room_id');

        $medicallyClearedSurgeries = Surgery::with(['patient.user', 'doctor.user'])
            ->whereNotNull('room_id')
            ->whereNotNull('medical_discharged_at')
            ->whereNull('discharged_at')
            ->where('status', '!=', 'cancelled')
            ->get()
            ->groupBy('room_id');

        $standaloneBeds = BedReservation::with(['patient.user', 'doctor.user'])
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereNotNull('room_id')
            ->whereNull('surgery_id')
            ->get()
            ->groupBy('room_id');

        $waitingSurgeries = Surgery::with(['patient.user', 'doctor.user', 'department'])
            ->whereNull('room_id')
            ->whereIn('status', ['scheduled', 'waiting', 'in_progress', 'completed'])
            ->whereNull('discharged_at')
            ->whereNull('medical_discharged_at')
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->get();

        $cards = $rooms->map(function ($room) use ($activeSurgeries, $medicallyClearedSurgeries, $standaloneBeds) {
            $roomSurgeries = $activeSurgeries->get($room->id, collect());
            $roomBeds = $standaloneBeds->get($room->id, collect());
            $clearedSurgeries = $medicallyClearedSurgeries->get($room->id, collect());

            $occupantSurgery = $roomSurgeries->first();
            $occupantBed = $roomBeds->first();
            $clearedSurgery = $clearedSurgeries->first();

            if ($occupantSurgery || $occupantBed) {
                $state = 'occupied';
                $patientName = $occupantSurgery
                    ? ($occupantSurgery->patient?->user?->name ?? 'مريض')
                    : ($occupantBed->patient?->user?->name ?? 'مريض');
                $subtitle = $occupantSurgery
                    ? ($occupantSurgery->is_inpatient ? 'رقود سريري' : $occupantSurgery->surgery_type)
                    : 'رقود مباشر';
                $doctorName = $occupantSurgery
                    ? ($occupantSurgery->doctor?->user?->name ?? $occupantSurgery->surgeon_name ?? null)
                    : ($occupantBed->doctor?->user?->name ?? null);
            } elseif ($room->status === 'maintenance') {
                $state = 'maintenance';
                $patientName = null;
                $subtitle = 'صيانة / تنظيف';
                $doctorName = null;
            } elseif ($clearedSurgery) {
                $state = 'medically_cleared';
                $patientName = $clearedSurgery->patient?->user?->name ?? 'مريض';
                $subtitle = 'مخرج طبياً — بانتظار الكاشير';
                $doctorName = $clearedSurgery->doctor?->user?->name ?? null;
            } else {
                $state = 'available';
                $patientName = null;
                $subtitle = 'شاغرة وجاهزة';
                $doctorName = null;
            }

            return [
                'room' => $room,
                'state' => $state,
                'patient_name' => $patientName,
                'subtitle' => $subtitle,
                'doctor_name' => $doctorName,
                'surgery' => $occupantSurgery,
                'cleared_surgery' => $clearedSurgery,
            ];
        });

        $needle = mb_strtolower(trim($search));
        if ($needle !== '') {
            $cards = $cards->filter(function ($card) use ($needle) {
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $card['room']->room_number ?? '',
                    $card['patient_name'] ?? '',
                    $card['subtitle'] ?? '',
                    $card['doctor_name'] ?? '',
                ])));

                return str_contains($haystack, $needle);
            })->values();

            $waitingSurgeries = $waitingSurgeries->filter(function ($ws) use ($needle) {
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $ws->patient?->user?->name ?? '',
                    $ws->surgery_type ?? '',
                    $ws->doctor?->user?->name ?? '',
                ])));

                return str_contains($haystack, $needle);
            })->values();
        }

        return [
            'rooms_by_floor' => $cards->groupBy(fn ($c) => $c['room']->floor ?: 'أخرى'),
            'available_count' => $cards->where('state', 'available')->count(),
            'occupied_count' => $cards->where('state', 'occupied')->count(),
            'medically_cleared_count' => $cards->where('state', 'medically_cleared')->count(),
            'waiting_surgeries' => $waitingSurgeries,
            'waiting_count' => $waitingSurgeries->count(),
            'available_rooms' => $cards->where('state', 'available')->pluck('room')->values(),
        ];
    }
}
