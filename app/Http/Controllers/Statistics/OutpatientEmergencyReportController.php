<?php

namespace App\Http\Controllers\Statistics;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\HospitalExtraService;
use App\Models\Patient;
use App\Models\Payment;
use App\Services\Statistics\OutpatientEmergencyReportService;
use App\Services\Statistics\StatisticsContextService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class OutpatientEmergencyReportController extends Controller
{
    public function __construct(
        private readonly StatisticsContextService $contextService,
        private readonly OutpatientEmergencyReportService $reportService
    ) {}

    public function index(Request $request)
    {
        $range = $this->contextService->resolveDateRange($request->all());
        $patientId = $request->filled('patient_id') ? (int) $request->input('patient_id') : null;
        $selectedPatient = $patientId ? Patient::with('user:id,name,gender,phone')->find($patientId) : null;

        $episodes = $this->reportService->listEpisodes($patientId, $range['from'], $range['to']);

        $sourceType = (string) $request->input('source_type', '');
        $sourceId = $request->filled('source_id') ? (int) $request->input('source_id') : null;
        $report = null;

        if ($sourceType !== '' && $sourceId) {
            $report = $this->reportService->buildReportFromEpisode($sourceType, $sourceId);
        } elseif ($patientId && $episodes->isNotEmpty()) {
            $first = $episodes->first();
            $report = $this->reportService->buildReportFromEpisode($first['source_type'], (int) $first['source_id']) ?? $first;
        } elseif ($selectedPatient) {
            $report = $this->reportService->buildBlankForPatient($selectedPatient);
        }

        $activePatientId = $report['patient_id'] ?? $patientId;
        if (! $selectedPatient && $activePatientId) {
            $selectedPatient = Patient::with('user:id,name,gender,phone')->find($activePatientId);
            $patientId = $activePatientId;
        }

        $latestPaidReportPayment = $activePatientId
            ? Payment::where('patient_id', $activePatientId)
                ->where('payment_type', 'other')
                ->whereNull('voided_at')
                ->whereNotNull('paid_at')
                ->where('description', 'like', 'إصدار تقرير%')
                ->latest('id')
                ->first()
            : null;

        $latestPendingReportPayment = ($activePatientId && ! $latestPaidReportPayment)
            ? Payment::where('patient_id', $activePatientId)
                ->where('payment_type', 'other')
                ->whereNull('voided_at')
                ->whereNull('paid_at')
                ->where('description', 'like', 'إصدار تقرير%')
                ->latest('id')
                ->first()
            : null;

        $reportExtraServices = HospitalExtraService::active()
            ->whereIn('department', ['general', 'all'])
            ->where(function ($q) {
                $q->where('category', 'administrative')
                    ->orWhere('name', 'like', '%تقرير%');
            })
            ->orderByRaw("CASE WHEN name LIKE '%تقرير%' THEN 0 ELSE 1 END, id ASC")
            ->get();

        $doctors = $this->reportService->listActiveDoctors();
        $hospital = $this->contextService->getHospitalInfo();

        return view('statistics.outpatient-report.index', compact(
            'range',
            'patientId',
            'selectedPatient',
            'episodes',
            'report',
            'doctors',
            'hospital',
            'reportExtraServices',
            'latestPaidReportPayment',
            'latestPendingReportPayment'
        ));
    }

    public function episode(string $sourceType, int $sourceId): JsonResponse
    {
        $report = $this->reportService->buildReportFromEpisode($sourceType, $sourceId);
        if (! $report) {
            return response()->json(['message' => 'المراجعة غير موجودة'], 404);
        }

        $paidPayment = ! empty($report['patient_id'])
            ? Payment::where('patient_id', $report['patient_id'])
                ->where('payment_type', 'other')
                ->whereNull('voided_at')
                ->whereNotNull('paid_at')
                ->where('description', 'like', 'إصدار تقرير%')
                ->latest('id')
                ->first(['id', 'receipt_number', 'paid_at'])
            : null;

        $report['has_paid_fee'] = (bool) $paidPayment;
        $report['receipt_number'] = $paidPayment?->receipt_number;

        return response()->json($report);
    }

    public function print(Request $request)
    {
        $patientId = $request->filled('patient_id') ? (int) $request->input('patient_id') : null;
        $sourceType = (string) $request->input('source_type', '');
        $sourceId = $request->filled('source_id') ? (int) $request->input('source_id') : null;

        $base = ($sourceType !== '' && $sourceId && $sourceType !== 'manual')
            ? $this->reportService->buildReportFromEpisode($sourceType, $sourceId)
            : null;

        if (! $patientId && ! empty($base['patient_id'])) {
            $patientId = (int) $base['patient_id'];
        }

        if (! $patientId) {
            return redirect()->route('statistics.outpatient-report.index')
                ->with('error', 'يرجى اختيار المريض أولاً قبل طباعة التقرير.');
        }

        $paidReportPayment = Payment::where('patient_id', $patientId)
            ->where('payment_type', 'other')
            ->whereNull('voided_at')
            ->whereNotNull('paid_at')
            ->where('description', 'like', 'إصدار تقرير%')
            ->latest('id')
            ->first();

        if (! $paidReportPayment) {
            return redirect()->route('statistics.outpatient-report.index', ['patient_id' => $patientId])
                ->with('error', 'لا يمكن طباعة التقرير قبل تسديد رسوم التقرير في الكاشير (قسم المتفرقات).');
        }

        $patient = Patient::with('user:id,name,gender')->find($patientId);
        $patientName = trim((string) $request->input('patient_name', $base['patient_name'] ?? $patient?->user?->name ?? ''));
        $patientGender = $this->reportService->normalizeGender(
            $request->input('patient_gender', $base['patient_gender'] ?? $patient?->gender ?? $patient?->user?->gender)
        );
        $clinicName = trim((string) $request->input('clinic_name', $base['clinic_name'] ?? 'العيادة الاستشارية'));

        $doctorId = $request->filled('doctor_id') ? (int) $request->input('doctor_id') : ($base['doctor_id'] ?? null);
        $doctorModel = $doctorId ? Doctor::with('user:id,name,gender', 'department:id,name')->find($doctorId) : null;

        $attendingDoctor = trim((string) $request->input('attending_doctor', $doctorModel?->user?->name ?? $base['doctor_name'] ?? ''));
        $doctorGender = $this->reportService->normalizeGender(
            $request->input('doctor_gender', $doctorModel?->user?->gender ?? $base['doctor_gender'] ?? 'male')
        );
        $attendingSpecialty = trim((string) $request->input('attending_specialty', $doctorModel?->specialization ?? $doctorModel?->department?->name ?? $base['doctor_specialty'] ?? ''));

        $visitDateIso = trim((string) $request->input('visit_date_iso', $base['visit_date_iso'] ?? now()->format('Y-m-d')));
        try {
            $visitDateCarbon = Carbon::parse($visitDateIso);
        } catch (\Throwable $e) {
            $visitDateCarbon = now();
        }
        $visitDateFormatted = $visitDateCarbon->format('Y/n/j');
        $arabicDay = trim((string) $request->input('arabic_day', $this->reportService->getArabicDayName($visitDateCarbon)));

        $diagnosis = trim((string) $request->input('diagnosis', $base['diagnosis'] ?? ''));
        $leaveDays = trim((string) $request->input('leave_days', ''));
        $rawNarrative = $request->input('narrative');
        $narrative = (is_string($rawNarrative) && trim($rawNarrative) !== '')
            ? trim($rawNarrative)
            : $this->reportService->buildNarrative(
                $patientName,
                $patientGender,
                $clinicName,
                $attendingDoctor,
                $doctorGender,
                $visitDateFormatted,
                $arabicDay,
                $diagnosis,
                $leaveDays
            );

        $issueDate = trim((string) $request->input('issue_date', $base['issue_date'] ?? now()->format('Y/n/j')));
        $issueNumber = trim((string) $request->input('issue_number', $base['issue_number'] ?? $paidReportPayment->receipt_number ?? $paidReportPayment->id));

        $report = [
            'patient_id' => $patientId,
            'patient_name' => $patientName,
            'patient_gender' => $patientGender,
            'clinic_name' => $clinicName,
            'issue_date' => $issueDate,
            'issue_number' => $issueNumber,
            'visit_date_display' => $visitDateFormatted,
            'arabic_day' => $arabicDay,
            'diagnosis' => $diagnosis,
            'leave_days' => $leaveDays,
            'narrative' => $narrative,
            'attending_doctor' => preg_replace('/^(د\.|د|الدكتور|الدكتورة)\s+/u', '', $attendingDoctor) ?? $attendingDoctor,
            'doctor_gender' => $doctorGender,
            'attending_specialty' => $attendingSpecialty,
            'receipt_number' => $paidReportPayment->receipt_number,
        ];

        $hospital = $this->contextService->getHospitalInfo();
        $verifyUrl = URL::signedRoute('statistics.outpatient-report.verify', [
            'patient_id' => $patientId,
            'issue_number' => $issueNumber,
            'issue_date' => $issueDate,
            'patient_name' => $patientName,
            'clinic_name' => $clinicName,
            'attending_doctor' => $report['attending_doctor'],
            'diagnosis' => $diagnosis,
        ]);

        return view('statistics.outpatient-report.print', compact('report', 'hospital', 'verifyUrl'));
    }

    public function verify(Request $request)
    {
        $hospital = $this->contextService->getHospitalInfo();

        $rows = [
            'نوع الوثيقة' => 'التقرير الطبي (الاستشارية والطوارئ)',
            'العدد' => $request->query('issue_number') ?: '—',
            'التاريخ' => $request->query('issue_date') ?: '—',
            'اسم المريض' => $request->query('patient_name') ?: '—',
            'القسم / العيادة' => $request->query('clinic_name') ?: '—',
            'الطبيب المعالج' => $request->query('attending_doctor') ?: '—',
            'التشخيص' => $request->query('diagnosis') ?: '—',
        ];

        return view('statistics.verify', [
            'hospital' => $hospital,
            'title' => 'التحقق الإلكتروني — التقرير الطبي (الاستشارية والطوارئ)',
            'rows' => $rows,
        ]);
    }
}
