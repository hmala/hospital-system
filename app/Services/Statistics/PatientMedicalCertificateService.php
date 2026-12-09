<?php

namespace App\Services\Statistics;

use App\Models\BedReservation;
use App\Models\IncubatorReservation;
use App\Models\Patient;
use App\Models\Surgery;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PatientMedicalCertificateService
{
    /**
     * List candidate entry/exit episodes (Surgeries, Bed Reservations, NICU) for a patient or date range.
     */
    public function listEpisodes(?int $patientId, Carbon $from, Carbon $to, int $limit = 30): Collection
    {
        $episodes = collect();

        $surgeries = Surgery::query()
            ->with(['patient.user:id,name', 'doctor.user:id,name', 'department:id,name', 'surgicalOperation:id,name', 'anesthesiologist.user:id,name', 'anesthesiaStation:id,surgery_id,anesthesia_type'])
            ->where('status', '!=', 'cancelled')
            ->when($patientId, fn ($q) => $q->where('patient_id', $patientId))
            ->whereDate('scheduled_date', '>=', $from->toDateString())
            ->whereDate('scheduled_date', '<=', $to->toDateString())
            ->latest('scheduled_date')
            ->limit($limit)
            ->get();

        foreach ($surgeries as $surgery) {
            $breakdown = $surgery->calculatePendingItemsBreakdown();
            $isSettled = ($surgery->payment_status === 'paid') && ! ($breakdown['has_unpaid_items'] ?? false);

            $entryDate = $surgery->room_checkin_at ?? $surgery->scheduled_date;
            $exitDate = $surgery->discharged_at ?? $surgery->medical_discharged_at ?? $surgery->scheduled_date;
            $doctorName = $surgery->doctor?->user?->name ?? ($surgery->surgeon_name ?: 'غير محدد');
            $opName = $surgery->surgicalOperation?->name ?? $surgery->surgery_type_detail ?? $surgery->surgery_type;
            $exitDateStr = $exitDate ? Carbon::parse($exitDate)->format('Y/m/d') : '';
            $anesthesiaType = trim((string) ($surgery->anesthesiaStation?->anesthesia_type ?: $surgery->anesthesia_type));
            $actualNotes = trim((string) ($surgery->procedure_notes ?: ($surgery->post_op_notes ?: ($surgery->surgical_notes ?: ($surgery->description ?? '')))));
            $defaultNarrative = $this->buildSurgeryNarrative((string) $opName, $anesthesiaType, $exitDateStr, '', $actualNotes);

            $episodes->push([
                'source_type' => 'surgery',
                'source_id' => $surgery->id,
                'source_label' => 'عملية جراحية #'.$surgery->id,
                'patient_id' => $surgery->patient_id,
                'patient_name' => $surgery->patient?->user?->name ?? 'غير محدد',
                'medical_number' => $surgery->patient?->medical_number ?? '',
                'issue_date' => now()->format('Y/m/d'),
                'issue_number' => (string) $surgery->id,
                'entry_date' => $entryDate ? Carbon::parse($entryDate)->format('Y/m/d') : '',
                'exit_date' => $exitDateStr,
                'diagnosis' => $surgery->diagnosis ?: ($surgery->admission_reason ?: $opName),
                'narrative' => $defaultNarrative,
                'leave_days' => '',
                'doctor_name' => $doctorName,
                'attending_doctor' => $surgery->doctor?->user?->name ?? ($surgery->surgeon_name ?: ''),
                'attending_specialty' => $surgery->doctor?->specialization ?? ($surgery->department?->name ?? ''),
                'secondary_doctor' => $surgery->anesthesiologist?->user?->name ?? '',
                'secondary_specialty' => $surgery->anesthesiologist?->specialization ?? ($surgery->anesthesiologist ? 'اختصاصي تخدير' : ''),
                'is_settled' => $isSettled,
            ]);
        }

        $beds = BedReservation::query()
            ->with(['patient.user:id,name', 'doctor.user:id,name', 'department:id,name', 'surgery'])
            ->where('status', '!=', 'cancelled')
            ->when($patientId, fn ($q) => $q->where('patient_id', $patientId))
            ->whereDate('scheduled_date', '>=', $from->toDateString())
            ->whereDate('scheduled_date', '<=', $to->toDateString())
            ->latest('scheduled_date')
            ->limit($limit)
            ->get();

        foreach ($beds as $bed) {
            $entry = $bed->scheduled_date ? Carbon::parse($bed->scheduled_date) : null;
            $days = max(1, (int) ($bed->expected_stay_days ?? 1));
            $exit = $entry ? $entry->copy()->addDays($days) : null;
            $doctorName = $bed->doctor?->user?->name ?? ($bed->referring_doctor_name ?: '');
            $isSettled = ! $bed->surgery || ($bed->surgery->payment_status === 'paid' && ! ($bed->surgery->calculatePendingItemsBreakdown()['has_unpaid_items'] ?? false));

            $episodes->push([
                'source_type' => 'bed',
                'source_id' => $bed->id,
                'source_label' => 'رقود سريري #'.$bed->id,
                'patient_id' => $bed->patient_id,
                'patient_name' => $bed->patient?->user?->name ?? 'غير محدد',
                'medical_number' => $bed->patient?->medical_number ?? '',
                'issue_date' => now()->format('Y/m/d'),
                'issue_number' => (string) $bed->id,
                'entry_date' => $entry ? $entry->format('Y/m/d') : '',
                'exit_date' => $exit ? $exit->format('Y/m/d') : '',
                'diagnosis' => $bed->admission_reason ?: ($bed->notes ?: 'رقود طبي'),
                'narrative' => $bed->notes ?: ('تم إدخال المريض/ة إلى قسم '.($bed->department?->name ?? 'الرقود').' وتقديم الرعاية الطبية اللازمة.'),
                'doctor_name' => $doctorName ?: 'غير محدد',
                'attending_doctor' => $doctorName,
                'attending_specialty' => $bed->doctor?->specialization ?? ($bed->department?->name ?? ''),
                'secondary_doctor' => '',
                'secondary_specialty' => '',
                'is_settled' => $isSettled,
            ]);
        }

        $nicus = IncubatorReservation::query()
            ->with(['patient.user:id,name', 'doctor.user:id,name'])
            ->where('status', '!=', 'cancelled')
            ->when($patientId, fn ($q) => $q->where('patient_id', $patientId))
            ->whereDate('admission_date', '>=', $from->toDateString())
            ->whereDate('admission_date', '<=', $to->toDateString())
            ->latest('admission_date')
            ->limit($limit)
            ->get();

        foreach ($nicus as $nicu) {
            $entry = $nicu->admission_date ? Carbon::parse($nicu->admission_date) : null;
            $exit = $nicu->discharge_date ?? $nicu->final_discharged_at ?? $nicu->medical_discharged_at;
            $isSettled = ($nicu->status === 'discharged') || ! is_null($nicu->final_discharged_at);

            $episodes->push([
                'source_type' => 'nicu',
                'source_id' => $nicu->id,
                'source_label' => 'رقود خدج #'.$nicu->id,
                'patient_id' => $nicu->patient_id,
                'patient_name' => $nicu->baby_name ?: ($nicu->patient?->user?->name ?? 'غير محدد'),
                'medical_number' => $nicu->patient?->medical_number ?? '',
                'issue_date' => now()->format('Y/m/d'),
                'issue_number' => (string) $nicu->id,
                'entry_date' => $entry ? $entry->format('Y/m/d') : '',
                'exit_date' => $exit ? Carbon::parse($exit)->format('Y/m/d') : '',
                'diagnosis' => $nicu->admission_reason ?: 'عناية مركزة لحديثي الولادة',
                'narrative' => $nicu->medical_notes ?: 'تم إدخال الطفل إلى وحدة الخدج والعناية المركزة لحديثي الولادة وتلقى العلاج اللازم.',
                'doctor_name' => $nicu->doctor?->user?->name ?? 'غير محدد',
                'attending_doctor' => $nicu->doctor?->user?->name ?? '',
                'attending_specialty' => $nicu->doctor?->specialization ?? 'اختصاصي أطفال وخدج',
                'secondary_doctor' => '',
                'secondary_specialty' => '',
                'is_settled' => $isSettled,
            ]);
        }

        return $episodes->sortByDesc('entry_date')->values();
    }

    /**
     * Build structured Medical Entry/Exit Certificate payload from a selected episode.
     */
    public function buildCertificate(string $sourceType, int $sourceId): ?array
    {
        if ($sourceType === 'surgery') {
            $surgery = Surgery::query()
                ->with(['patient.user:id,name', 'doctor.user:id,name', 'department:id,name', 'surgicalOperation:id,name', 'anesthesiologist.user:id,name', 'anesthesiaStation:id,surgery_id,anesthesia_type'])
                ->find($sourceId);

            if (! $surgery) {
                return null;
            }

            $breakdown = $surgery->calculatePendingItemsBreakdown();
            $isSettled = ($surgery->payment_status === 'paid') && ! ($breakdown['has_unpaid_items'] ?? false);

            $entryDate = $surgery->room_checkin_at ?? $surgery->scheduled_date;
            $exitDate = $surgery->discharged_at ?? $surgery->medical_discharged_at ?? $surgery->scheduled_date;
            $exitDateStr = $exitDate ? Carbon::parse($exitDate)->format('Y/m/d') : '';
            $doctorName = $surgery->doctor?->user?->name ?? ($surgery->surgeon_name ?: '');
            $specialty = $surgery->doctor?->specialization ?? ($surgery->department?->name ?? '');
            $opName = $surgery->surgicalOperation?->name ?? $surgery->surgery_type_detail ?? $surgery->surgery_type;
            $anesthesiaType = trim((string) ($surgery->anesthesiaStation?->anesthesia_type ?: $surgery->anesthesia_type));
            $actualNotes = trim((string) ($surgery->procedure_notes ?: ($surgery->post_op_notes ?: ($surgery->surgical_notes ?: ($surgery->description ?? '')))));
            $defaultNarrative = $this->buildSurgeryNarrative((string) $opName, $anesthesiaType, $exitDateStr, '', $actualNotes);

            return [
                'source_type' => 'surgery',
                'source_id' => $surgery->id,
                'patient_id' => $surgery->patient_id,
                'issue_date' => now()->format('Y/m/d'),
                'issue_number' => (string) $surgery->id,
                'patient_name' => $surgery->patient?->user?->name ?? 'غير محدد',
                'entry_date' => $entryDate ? Carbon::parse($entryDate)->format('Y/m/d') : '',
                'exit_date' => $exitDateStr,
                'diagnosis' => $surgery->diagnosis ?: ($surgery->admission_reason ?: $opName),
                'narrative' => $defaultNarrative,
                'leave_days' => '',
                'attending_doctor' => $doctorName,
                'attending_specialty' => $specialty,
                'secondary_doctor' => $surgery->anesthesiologist?->user?->name ?? '',
                'secondary_specialty' => $surgery->anesthesiologist?->specialization ?? ($surgery->anesthesiologist ? 'اختصاصي تخدير' : ''),
                'is_settled' => $isSettled,
            ];
        }

        if ($sourceType === 'bed') {
            $bed = BedReservation::query()
                ->with(['patient.user:id,name', 'doctor.user:id,name', 'department:id,name'])
                ->find($sourceId);

            if (! $bed) {
                return null;
            }

            $entry = $bed->scheduled_date ? Carbon::parse($bed->scheduled_date) : null;
            $exit = $entry ? $entry->copy()->addDays(max(1, (int) ($bed->expected_stay_days ?? 1))) : null;
            $doctorName = $bed->doctor?->user?->name ?? ($bed->referring_doctor_name ?: '');

            return [
                'source_type' => 'bed',
                'source_id' => $bed->id,
                'patient_id' => $bed->patient_id,
                'issue_date' => now()->format('Y/m/d'),
                'issue_number' => (string) $bed->id,
                'patient_name' => $bed->patient?->user?->name ?? 'غير محدد',
                'entry_date' => $entry ? $entry->format('Y/m/d') : '',
                'exit_date' => $exit ? $exit->format('Y/m/d') : '',
                'diagnosis' => $bed->admission_reason ?: 'رقود طبي',
                'narrative' => $bed->notes ?: ('تم إدخال المريض/ة إلى قسم '.($bed->department?->name ?? 'الرقود').' وتقديم الرعاية الطبية اللازمة.'),
                'attending_doctor' => $doctorName,
                'attending_specialty' => $bed->doctor?->specialization ?? ($bed->department?->name ?? ''),
                'secondary_doctor' => '',
                'secondary_specialty' => '',
                'is_settled' => ! $bed->surgery || ($bed->surgery->payment_status === 'paid' && ! ($bed->surgery->calculatePendingItemsBreakdown()['has_unpaid_items'] ?? false)),
            ];
        }

        if ($sourceType === 'nicu') {
            $nicu = IncubatorReservation::query()
                ->with(['patient.user:id,name', 'doctor.user:id,name', 'department:id,name'])
                ->find($sourceId);

            if (! $nicu) {
                return null;
            }

            $entry = $nicu->admission_date ? Carbon::parse($nicu->admission_date) : null;
            $exit = $nicu->discharge_date ?? $nicu->final_discharged_at ?? $nicu->medical_discharged_at;

            return [
                'source_type' => 'nicu',
                'source_id' => $nicu->id,
                'patient_id' => $nicu->patient_id,
                'issue_date' => now()->format('Y/m/d'),
                'issue_number' => (string) $nicu->id,
                'patient_name' => $nicu->baby_name ?: ($nicu->patient?->user?->name ?? 'غير محدد'),
                'entry_date' => $entry ? $entry->format('Y/m/d') : '',
                'exit_date' => $exit ? Carbon::parse($exit)->format('Y/m/d') : '',
                'diagnosis' => $nicu->admission_reason ?: 'عناية مركزة لحديثي الولادة',
                'narrative' => $nicu->medical_notes ?: 'تم إدخال الطفل إلى وحدة الخدج والعناية المركزة لحديثي الولادة وتلقى العلاج اللازم.',
                'attending_doctor' => $nicu->doctor?->user?->name ?? '',
                'attending_specialty' => $nicu->doctor?->specialization ?? 'اختصاصي أطفال وخدج',
                'secondary_doctor' => '',
                'secondary_specialty' => '',
                'is_settled' => ($nicu->status === 'discharged') || ! is_null($nicu->final_discharged_at),
            ];
        }

        return null;
    }

    public function buildSurgeryNarrative(string $opName, ?string $anesthesiaType, string $exitDate, string $leaveDays = '', string $extraNotes = ''): string
    {
        $anesthesiaLabel = trim($this->formatAnesthesia($anesthesiaType));
        $anesthesiaPart = $anesthesiaLabel !== '' ? " تحت {$anesthesiaLabel}" : ' تحت التخدير (......)';
        $leavePart = trim($leaveDays) !== '' ? trim($leaveDays) : '......';
        $exitPart = ' اعتباراً من تاريخ الخروج';

        $clause = "أُجريت له عملية ({$opName}){$anesthesiaPart}، ويُمنح له إجازة مرضية لمدة ({$leavePart}){$exitPart}.";

        if (trim($extraNotes) !== '') {
            return $clause."\n".trim($extraNotes);
        }

        return $clause;
    }

    private function formatAnesthesia(?string $type): string
    {
        return match ($type) {
            'general' => 'التخدير العام',
            'spinal' => 'التخدير النصفي (الشوكي)',
            'epidural' => 'تخدير فوق الجافية',
            'local' => 'التخدير الموضعي',
            'sedation' => 'التهدئة الوريدية',
            default => (string) ($type ?? ''),
        };
    }
}
