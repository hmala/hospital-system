<?php

namespace App\Services\Statistics;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Emergency;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OutpatientEmergencyReportService
{
    public const ARABIC_DAYS = [
        'Saturday' => 'السبت',
        'Sunday' => 'الأحد',
        'Monday' => 'الإثنين',
        'Tuesday' => 'الثلاثاء',
        'Wednesday' => 'الأربعاء',
        'Thursday' => 'الخميس',
        'Friday' => 'الجمعة',
    ];

    /**
     * List candidate outpatient (visits/appointments) and emergency episodes.
     */
    public function listEpisodes(?int $patientId, Carbon $from, Carbon $to, int $limit = 35): Collection
    {
        $episodes = collect();

        // 1. Outpatient visits (العيادات الاستشارية)
        $visits = Visit::query()
            ->with(['patient.user:id,name,gender,phone', 'doctor.user:id,name,gender', 'department:id,name', 'appointment:id,appointment_date,reason,status'])
            ->where('status', '!=', 'cancelled')
            ->when($patientId, fn ($q) => $q->where('patient_id', $patientId))
            ->whereDate('visit_date', '>=', $from->toDateString())
            ->whereDate('visit_date', '<=', $to->toDateString())
            ->latest('visit_date')
            ->latest('id')
            ->limit($limit)
            ->get();

        $visitedAppointmentIds = [];

        foreach ($visits as $visit) {
            if ($visit->appointment_id) {
                $visitedAppointmentIds[] = $visit->appointment_id;
            }

            $visitDate = $visit->visit_date ? Carbon::parse($visit->visit_date) : ($visit->created_at ?? now());
            $patient = $visit->patient;
            $gender = $this->normalizeGender($patient?->gender ?? $patient?->user?->gender);
            $doctor = $visit->doctor;
            $doctorName = $doctor?->user?->name ?? '';
            $doctorGender = $this->normalizeGender($doctor?->user?->gender, 'male');
            $doctorSpecialty = $doctor?->specialization ?: ($visit->department?->name ?? '');
            $diagnosisText = $this->extractDiagnosisText($visit->diagnosis);
            $clinicName = $this->resolveOutpatientClinicLabel($visit->department?->name);

            $episodes->push($this->formatEpisodePayload([
                'source_type' => 'visit',
                'source_id' => $visit->id,
                'source_label' => 'مراجعة استشارية #'.$visit->id,
                'clinic_type' => 'outpatient',
                'clinic_name' => $clinicName,
                'patient_id' => $visit->patient_id,
                'patient_name' => $patient?->user?->name ?? 'غير محدد',
                'patient_gender' => $gender,
                'medical_number' => (string) ($visit->patient_id ?? ''),
                'visit_date' => $visitDate,
                'doctor_id' => $doctor?->id,
                'doctor_name' => $doctorName,
                'doctor_gender' => $doctorGender,
                'doctor_specialty' => $doctorSpecialty,
                'diagnosis' => $diagnosisText,
                'issue_number' => (string) $visit->id,
            ]));
        }

        // 2. Appointments without a Visit row yet (if patient checked in / paid consultation)
        $appointments = Appointment::query()
            ->with(['patient.user:id,name,gender,phone', 'doctor.user:id,name,gender', 'department:id,name'])
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->when(! empty($visitedAppointmentIds), fn ($q) => $q->whereNotIn('id', $visitedAppointmentIds))
            ->when($patientId, fn ($q) => $q->where('patient_id', $patientId))
            ->whereDate('appointment_date', '>=', $from->toDateString())
            ->whereDate('appointment_date', '<=', $to->toDateString())
            ->latest('appointment_date')
            ->latest('id')
            ->limit($limit)
            ->get();

        foreach ($appointments as $appointment) {
            $visitDate = $appointment->appointment_date ? Carbon::parse($appointment->appointment_date) : ($appointment->created_at ?? now());
            $patient = $appointment->patient;
            $gender = $this->normalizeGender($patient?->gender ?? $patient?->user?->gender);
            $doctor = $appointment->doctor;
            $doctorName = $doctor?->user?->name ?? '';
            $doctorGender = $this->normalizeGender($doctor?->user?->gender, 'male');
            $doctorSpecialty = $doctor?->specialization ?: ($appointment->department?->name ?? '');
            $clinicName = $this->resolveOutpatientClinicLabel($appointment->department?->name);

            $episodes->push($this->formatEpisodePayload([
                'source_type' => 'appointment',
                'source_id' => $appointment->id,
                'source_label' => 'حجز استشارية #'.$appointment->id,
                'clinic_type' => 'outpatient',
                'clinic_name' => $clinicName,
                'patient_id' => $appointment->patient_id,
                'patient_name' => $patient?->user?->name ?? 'غير محدد',
                'patient_gender' => $gender,
                'medical_number' => (string) ($appointment->patient_id ?? ''),
                'visit_date' => $visitDate,
                'doctor_id' => $doctor?->id,
                'doctor_name' => $doctorName,
                'doctor_gender' => $doctorGender,
                'doctor_specialty' => $doctorSpecialty,
                'diagnosis' => trim((string) ($appointment->notes ?: '')),
                'issue_number' => (string) $appointment->id,
            ]));
        }

        // 3. Emergency episodes (الطوارئ)
        $emergencies = Emergency::query()
            ->with([
                'patient.user:id,name,gender,phone',
                'emergencyPatient:id,name,gender,phone',
                'doctor.user:id,name,gender',
                'consultantDoctor.user:id,name,gender',
            ])
            ->where('status', '!=', 'cancelled')
            ->when($patientId, fn ($q) => $q->where('patient_id', $patientId))
            ->whereDate('created_at', '>=', $from->toDateString())
            ->whereDate('created_at', '<=', $to->toDateString())
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get();

        foreach ($emergencies as $emergency) {
            $visitDate = $emergency->admission_time
                ? Carbon::parse($emergency->admission_time)
                : ($emergency->created_at ?? now());

            $patient = $emergency->patient;
            $emergencyPatient = $emergency->emergencyPatient;
            $patientName = $patient?->user?->name ?? $emergencyPatient?->name ?? 'غير محدد';
            $gender = $this->normalizeGender($patient?->gender ?? $patient?->user?->gender ?? $emergencyPatient?->gender);

            $doctor = $emergency->consultantDoctor ?? $emergency->doctor;
            $doctorName = $doctor?->user?->name ?? '';
            $doctorGender = $this->normalizeGender($doctor?->user?->gender, 'male');
            $doctorSpecialty = $doctor?->specialization ?: 'طوارئ وإسعاف';

            $episodes->push($this->formatEpisodePayload([
                'source_type' => 'emergency',
                'source_id' => $emergency->id,
                'source_label' => 'طوارئ #'.$emergency->id,
                'clinic_type' => 'emergency',
                'clinic_name' => 'الطوارئ',
                'patient_id' => $emergency->patient_id,
                'patient_name' => $patientName,
                'patient_gender' => $gender,
                'medical_number' => (string) ($emergency->patient_id ?? 'ER-'.$emergency->id),
                'visit_date' => $visitDate,
                'doctor_id' => $doctor?->id,
                'doctor_name' => $doctorName,
                'doctor_gender' => $doctorGender,
                'doctor_specialty' => $doctorSpecialty,
                'diagnosis' => trim((string) ($emergency->diagnosis ?: ($emergency->symptoms ?: ''))),
                'issue_number' => (string) $emergency->id,
            ]));
        }

        return $episodes->sortByDesc('visit_date_iso')->values();
    }

    /**
     * Build report payload from a specific episode (visit, appointment, or emergency).
     */
    public function buildReportFromEpisode(string $sourceType, int $sourceId): ?array
    {
        if ($sourceType === 'visit') {
            $visit = Visit::with(['patient.user:id,name,gender', 'doctor.user:id,name,gender', 'department:id,name'])
                ->find($sourceId);
            if (! $visit) {
                return null;
            }

            $visitDate = $visit->visit_date ? Carbon::parse($visit->visit_date) : ($visit->created_at ?? now());
            $doctor = $visit->doctor;

            return $this->formatEpisodePayload([
                'source_type' => 'visit',
                'source_id' => $visit->id,
                'source_label' => 'مراجعة استشارية #'.$visit->id,
                'clinic_type' => 'outpatient',
                'clinic_name' => $this->resolveOutpatientClinicLabel($visit->department?->name),
                'patient_id' => $visit->patient_id,
                'patient_name' => $visit->patient?->user?->name ?? 'غير محدد',
                'patient_gender' => $this->normalizeGender($visit->patient?->gender ?? $visit->patient?->user?->gender),
                'medical_number' => (string) ($visit->patient_id ?? ''),
                'visit_date' => $visitDate,
                'doctor_id' => $doctor?->id,
                'doctor_name' => $doctor?->user?->name ?? '',
                'doctor_gender' => $this->normalizeGender($doctor?->user?->gender, 'male'),
                'doctor_specialty' => $doctor?->specialization ?: ($visit->department?->name ?? ''),
                'diagnosis' => $this->extractDiagnosisText($visit->diagnosis),
                'issue_number' => (string) $visit->id,
            ]);
        }

        if ($sourceType === 'appointment') {
            $appointment = Appointment::with(['patient.user:id,name,gender', 'doctor.user:id,name,gender', 'department:id,name'])
                ->find($sourceId);
            if (! $appointment) {
                return null;
            }

            $visitDate = $appointment->appointment_date ? Carbon::parse($appointment->appointment_date) : ($appointment->created_at ?? now());
            $doctor = $appointment->doctor;

            return $this->formatEpisodePayload([
                'source_type' => 'appointment',
                'source_id' => $appointment->id,
                'source_label' => 'حجز استشارية #'.$appointment->id,
                'clinic_type' => 'outpatient',
                'clinic_name' => $this->resolveOutpatientClinicLabel($appointment->department?->name),
                'patient_id' => $appointment->patient_id,
                'patient_name' => $appointment->patient?->user?->name ?? 'غير محدد',
                'patient_gender' => $this->normalizeGender($appointment->patient?->gender ?? $appointment->patient?->user?->gender),
                'medical_number' => (string) ($appointment->patient_id ?? ''),
                'visit_date' => $visitDate,
                'doctor_id' => $doctor?->id,
                'doctor_name' => $doctor?->user?->name ?? '',
                'doctor_gender' => $this->normalizeGender($doctor?->user?->gender, 'male'),
                'doctor_specialty' => $doctor?->specialization ?: ($appointment->department?->name ?? ''),
                'diagnosis' => trim((string) ($appointment->notes ?: '')),
                'issue_number' => (string) $appointment->id,
            ]);
        }

        if ($sourceType === 'emergency') {
            $emergency = Emergency::with([
                'patient.user:id,name,gender',
                'emergencyPatient:id,name,gender,date_of_birth,phone',
                'doctor.user:id,name,gender',
                'consultantDoctor.user:id,name,gender',
            ])->find($sourceId);

            if (! $emergency) {
                return null;
            }

            // Ensure walk-in emergency patient is migrated to a real Patient record so Cashier can issue receipt cleanly
            if (! $emergency->patient_id && $emergency->emergency_patient_id) {
                $this->migrateEmergencyPatient($emergency);
                $emergency->refresh()->load(['patient.user:id,name,gender']);
            }

            $visitDate = $emergency->admission_time
                ? Carbon::parse($emergency->admission_time)
                : ($emergency->created_at ?? now());
            $doctor = $emergency->consultantDoctor ?? $emergency->doctor;

            return $this->formatEpisodePayload([
                'source_type' => 'emergency',
                'source_id' => $emergency->id,
                'source_label' => 'طوارئ #'.$emergency->id,
                'clinic_type' => 'emergency',
                'clinic_name' => 'الطوارئ',
                'patient_id' => $emergency->patient_id,
                'patient_name' => $emergency->patient?->user?->name ?? $emergency->emergencyPatient?->name ?? 'غير محدد',
                'patient_gender' => $this->normalizeGender($emergency->patient?->gender ?? $emergency->patient?->user?->gender ?? $emergency->emergencyPatient?->gender),
                'medical_number' => (string) ($emergency->patient_id ?? 'ER-'.$emergency->id),
                'visit_date' => $visitDate,
                'doctor_id' => $doctor?->id,
                'doctor_name' => $doctor?->user?->name ?? '',
                'doctor_gender' => $this->normalizeGender($doctor?->user?->gender, 'male'),
                'doctor_specialty' => $doctor?->specialization ?: 'طوارئ وإسعاف',
                'diagnosis' => trim((string) ($emergency->diagnosis ?: ($emergency->symptoms ?: ''))),
                'issue_number' => (string) $emergency->id,
            ]);
        }

        return null;
    }

    /**
     * Build a blank/manual report scaffold for a selected patient (when they have no listed visit in range).
     */
    public function buildBlankForPatient(Patient $patient): array
    {
        $patient->loadMissing('user:id,name,gender');

        return $this->formatEpisodePayload([
            'source_type' => 'manual',
            'source_id' => $patient->id,
            'source_label' => 'تقرير مباشر',
            'clinic_type' => 'outpatient',
            'clinic_name' => 'العيادة الاستشارية',
            'patient_id' => $patient->id,
            'patient_name' => $patient->user?->name ?? 'غير محدد',
            'patient_gender' => $this->normalizeGender($patient->gender ?? $patient->user?->gender),
            'medical_number' => (string) $patient->id,
            'visit_date' => now(),
            'doctor_id' => null,
            'doctor_name' => '',
            'doctor_gender' => 'male',
            'doctor_specialty' => '',
            'diagnosis' => '',
            'issue_number' => '',
        ]);
    }

    /**
     * Active doctors list for ICD-10 style searchable doctor selector.
     */
    public function listActiveDoctors(): Collection
    {
        return Doctor::query()
            ->with(['user:id,name,gender', 'department:id,name'])
            ->where('is_active', true)
            ->get()
            ->map(function (Doctor $doc) {
                $name = trim((string) ($doc->user?->name ?? ''));
                if ($name === '') {
                    return null;
                }

                return [
                    'id' => $doc->id,
                    'name' => $name,
                    'gender' => $this->normalizeGender($doc->user?->gender, 'male'),
                    'specialization' => trim((string) ($doc->specialization ?: ($doc->department?->name ?? ''))),
                ];
            })
            ->filter()
            ->sortBy('name')
            ->values();
    }

    public function buildNarrative(
        string $patientName,
        string $patientGender,
        string $clinicName,
        string $doctorName,
        string $doctorGender,
        string $visitDateFormatted,
        string $arabicDay,
        string $diagnosis,
        string $leaveDays = ''
    ): string {
        $isFemale = $patientGender === 'female';
        $visitVerb = $isFemale ? 'راجعت المريضة' : 'راجع المريض';
        $sufferPhrase = $isFemale ? 'وكانت تعاني من' : 'وكان يعاني من';
        $leaveVerb = $isFemale ? 'وتمنح' : 'ويمنح';

        $cleanDoctorName = preg_replace('/^(د\.|د|الدكتور|الدكتورة)\s+/u', '', trim($doctorName)) ?? trim($doctorName);
        $doctorPrefix = $doctorGender === 'female' ? 'الدكتورة' : 'الدكتور';
        $doctorPhrase = $cleanDoctorName !== '' ? "{$doctorPrefix} {$cleanDoctorName}" : '';

        $clinicPhrase = trim($clinicName) !== '' ? 'مستشفانا '.trim($clinicName) : 'مستشفانا';
        $datePhrase = trim($arabicDay) !== ''
            ? "يوم {$arabicDay} المصادف {$visitDateFormatted}"
            : "المصادف {$visitDateFormatted}";

        $line1 = trim("{$visitVerb} {$patientName} {$clinicPhrase}");
        $diagClean = trim($diagnosis);
        $line2Parts = array_filter([$doctorPhrase, $datePhrase]);
        $line2 = implode(' ', $line2Parts);

        if ($diagClean !== '') {
            $line2 .= " {$sufferPhrase} {$diagClean}";
        } else {
            $line2 .= " {$sufferPhrase} ......";
        }

        $narrative = trim($line1)."\n".trim($line2);

        $leaveClean = trim($leaveDays);
        if ($leaveClean !== '') {
            $narrative .= "\n{$leaveVerb} إجازة لمدة ( {$leaveClean} ) من تاريخ المراجعة";
        }

        return $narrative;
    }

    public function getArabicDayName(Carbon $date): string
    {
        return self::ARABIC_DAYS[$date->format('l')] ?? $date->format('l');
    }

    public function normalizeGender(?string $gender, string $default = 'male'): string
    {
        return match (mb_strtolower(trim((string) $gender))) {
            'female', 'f', 'أنثى', 'انثى' => 'female',
            'male', 'm', 'ذكر' => 'male',
            default => $default,
        };
    }

    public function extractDiagnosisText(mixed $raw): string
    {
        if (is_array($raw)) {
            $desc = trim((string) ($raw['description'] ?? ''));
            $code = trim((string) ($raw['code'] ?? ''));
            if ($desc !== '') {
                return $desc;
            }
            if ($code !== '' && $code !== 'other') {
                return $code;
            }

            return '';
        }

        return trim((string) $raw);
    }

    private function resolveOutpatientClinicLabel(?string $departmentName): string
    {
        $dept = trim((string) $departmentName);
        if ($dept === '') {
            return 'العيادة الاستشارية';
        }

        if (str_contains($dept, 'الاستشارية')) {
            return $dept;
        }

        return 'العيادة الاستشارية ('.$dept.')';
    }

    private function formatEpisodePayload(array $data): array
    {
        /** @var Carbon $visitDate */
        $visitDate = $data['visit_date'];
        $formattedDate = $visitDate->format('Y/n/j');
        $arabicDay = $this->getArabicDayName($visitDate);
        $doctorNameClean = preg_replace('/^(د\.|د|الدكتور|الدكتورة)\s+/u', '', trim((string) ($data['doctor_name'] ?? ''))) ?? '';

        $narrative = $this->buildNarrative(
            patientName: (string) ($data['patient_name'] ?? ''),
            patientGender: (string) ($data['patient_gender'] ?? 'male'),
            clinicName: (string) ($data['clinic_name'] ?? 'العيادة الاستشارية'),
            doctorName: $doctorNameClean,
            doctorGender: (string) ($data['doctor_gender'] ?? 'male'),
            visitDateFormatted: $formattedDate,
            arabicDay: $arabicDay,
            diagnosis: (string) ($data['diagnosis'] ?? ''),
            leaveDays: ''
        );

        return [
            'source_type' => $data['source_type'],
            'source_id' => $data['source_id'],
            'source_label' => $data['source_label'],
            'clinic_type' => $data['clinic_type'],
            'clinic_name' => $data['clinic_name'],
            'patient_id' => $data['patient_id'],
            'patient_name' => $data['patient_name'],
            'patient_gender' => $data['patient_gender'],
            'medical_number' => $data['medical_number'],
            'visit_date_iso' => $visitDate->format('Y-m-d'),
            'visit_date_display' => $formattedDate,
            'arabic_day' => $arabicDay,
            'issue_date' => now()->format('Y/n/j'),
            'issue_number' => $data['issue_number'],
            'doctor_id' => $data['doctor_id'],
            'doctor_name' => $doctorNameClean,
            'doctor_gender' => $data['doctor_gender'],
            'doctor_specialty' => $data['doctor_specialty'],
            'diagnosis' => $data['diagnosis'],
            'leave_days' => '',
            'narrative' => $narrative,
        ];
    }

    private function migrateEmergencyPatient(Emergency $emergency): void
    {
        $ep = $emergency->emergencyPatient;
        if (! $ep) {
            return;
        }

        DB::transaction(function () use ($emergency, $ep) {
            $user = User::create([
                'name' => $ep->name,
                'email' => 'emergency_'.time().'_'.rand(1000, 9999).'@example.com',
                'phone' => $ep->phone,
                'gender' => $ep->gender,
                'date_of_birth' => $ep->date_of_birth,
                'password' => bcrypt(Str::random(12)),
                'role' => 'patient',
            ]);

            $patient = Patient::create([
                'user_id' => $user->id,
                'emergency_contact' => $ep->phone,
                'notes' => $ep->notes,
            ]);

            $emergency->update([
                'patient_id' => $patient->id,
                'patient_migrated' => true,
            ]);

            $ep->update([
                'is_active' => false,
                'migrated' => true,
            ]);
        });
    }
}
