<?php

namespace App\Http\Controllers\Statistics;

use App\Http\Controllers\Controller;
use App\Models\HospitalExtraService;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Surgery;
use App\Services\Statistics\PatientMedicalCertificateService;
use App\Services\Statistics\StatisticsContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class MedicalCertificateController extends Controller
{
    public function __construct(
        private readonly StatisticsContextService $contextService,
        private readonly PatientMedicalCertificateService $certificateService
    ) {}

    public function index(Request $request)
    {
        $range = $this->contextService->resolveDateRange($request->all());
        $patientId = $request->filled('patient_id') ? (int) $request->input('patient_id') : null;
        $selectedPatient = $patientId ? Patient::with('user:id,name')->find($patientId) : null;

        $episodes = $this->certificateService->listEpisodes($patientId, $range['from'], $range['to']);

        $sourceType = $request->input('source_type');
        $sourceId = $request->filled('source_id') ? (int) $request->input('source_id') : null;
        $certificate = null;

        if ($sourceType && $sourceId) {
            $certificate = $this->certificateService->buildCertificate($sourceType, $sourceId);
        } elseif ($episodes->isNotEmpty() && $patientId) {
            $first = $episodes->first();
            $certificate = $this->certificateService->buildCertificate($first['source_type'], (int) $first['source_id']);
        }

        $hospital = $this->contextService->getHospitalInfo();
        $reportExtraServices = HospitalExtraService::active()
            ->whereIn('department', ['general', 'all'])
            ->where(function ($q) {
                $q->where('category', 'administrative')
                    ->orWhere('name', 'like', '%تقرير%');
            })
            ->orderByRaw("CASE WHEN name LIKE '%تقرير%' THEN 0 ELSE 1 END, id ASC")
            ->get();

        $activePatientId = $certificate['patient_id'] ?? $patientId;
        $latestReportPayment = $activePatientId
            ? Payment::where('patient_id', $activePatientId)
                ->where('payment_type', 'other')
                ->whereNull('voided_at')
                ->where('description', 'like', 'إصدار تقرير%')
                ->latest('id')
                ->first()
            : null;

        return view('statistics.medical-certificate.index', compact(
            'range',
            'patientId',
            'selectedPatient',
            'episodes',
            'certificate',
            'hospital',
            'reportExtraServices',
            'latestReportPayment'
        ));
    }

    public function episode(string $sourceType, int $sourceId): JsonResponse
    {
        $certificate = $this->certificateService->buildCertificate($sourceType, $sourceId);
        if (! $certificate) {
            return response()->json(['message' => 'الحالة غير موجودة'], 404);
        }

        return response()->json($certificate);
    }

    public function print(Request $request)
    {
        $sourceType = (string) $request->input('source_type', '');
        $sourceId = (int) $request->input('source_id', 0);

        if ((! $sourceType || ! $sourceId) && $request->filled('patient_id')) {
            $candidateEpisodes = $this->certificateService->listEpisodes(
                (int) $request->input('patient_id'),
                now()->subYears(2),
                now()->addYear(),
                20
            );
            $latestEp = $candidateEpisodes->first(fn (array $ep) => ! empty($ep['is_settled'])) ?? $candidateEpisodes->first();
            if ($latestEp) {
                $sourceType = $latestEp['source_type'];
                $sourceId = (int) $latestEp['source_id'];
            }
        }

        $base = ($sourceType && $sourceId)
            ? $this->certificateService->buildCertificate($sourceType, $sourceId)
            : [];

        if ($sourceType === 'surgery' && $sourceId > 0) {
            $surgery = Surgery::find($sourceId);
            if ($surgery && ($surgery->payment_status !== 'paid' || ($surgery->calculatePendingItemsBreakdown()['has_unpaid_items'] ?? false))) {
                return redirect()->route('statistics.medical-certificate.index')
                    ->with('error', 'لا يمكن طباعة تقرير طبي لعملية لم تُسدّد كامل مستحقاتها في الكاشير بعد.');
            }
        }

        $base = $base ?? [];
        $leaveDays = trim((string) $request->input('leave_days', $base['leave_days'] ?? ''));
        $rawNarrative = $request->input('narrative');
        $resolvedNarrative = (is_string($rawNarrative) && trim($rawNarrative) !== '')
            ? $rawNarrative
            : ($base['narrative'] ?? '');

        if ($leaveDays !== '' && str_contains($resolvedNarrative, '(......)')) {
            $resolvedNarrative = str_replace('(......)', "({$leaveDays})", $resolvedNarrative);
        }

        $certificate = [
            'issue_date' => $request->input('issue_date', $base['issue_date'] ?? now()->format('Y/m/d')),
            'issue_number' => $request->input('issue_number', $base['issue_number'] ?? ''),
            'patient_name' => $request->input('patient_name', $base['patient_name'] ?? ''),
            'entry_date' => $request->input('entry_date', $base['entry_date'] ?? ''),
            'exit_date' => $request->input('exit_date', $base['exit_date'] ?? ''),
            'diagnosis' => $request->input('diagnosis', $base['diagnosis'] ?? ''),
            'leave_days' => $leaveDays,
            'narrative' => $resolvedNarrative,
            'attending_doctor' => $request->input('attending_doctor', $base['attending_doctor'] ?? ''),
            'attending_specialty' => $request->input('attending_specialty', $base['attending_specialty'] ?? ''),
            'secondary_doctor' => $request->input('secondary_doctor', $base['secondary_doctor'] ?? ''),
            'secondary_specialty' => $request->input('secondary_specialty', $base['secondary_specialty'] ?? ''),
        ];

        $hospital = $this->contextService->getHospitalInfo();
        $verifyUrl = URL::signedRoute('statistics.medical-certificate.verify', [
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'issue_number' => $certificate['issue_number'],
            'issue_date' => $certificate['issue_date'],
            'patient_name' => $certificate['patient_name'],
            'entry_date' => $certificate['entry_date'],
            'exit_date' => $certificate['exit_date'],
            'diagnosis' => $certificate['diagnosis'],
        ]);

        return view('statistics.medical-certificate.print', compact('certificate', 'hospital', 'verifyUrl'));
    }

    public function verify(Request $request)
    {
        $hospital = $this->contextService->getHospitalInfo();
        $sourceType = (string) $request->query('source_type', '');
        $sourceId = (int) $request->query('source_id', 0);
        $live = ($sourceType && $sourceId) ? $this->certificateService->buildCertificate($sourceType, $sourceId) : null;

        $rows = [
            'نوع الوثيقة' => 'التقرير الطبي (شهادة دخول وخروج)',
            'العدد' => $request->query('issue_number') ?: ($live['issue_number'] ?? '—'),
            'التاريخ' => $request->query('issue_date') ?: ($live['issue_date'] ?? '—'),
            'اسم المريض' => $request->query('patient_name') ?: ($live['patient_name'] ?? '—'),
            'تاريخ الدخول' => $request->query('entry_date') ?: ($live['entry_date'] ?? '—'),
            'تاريخ الخروج' => $request->query('exit_date') ?: ($live['exit_date'] ?? '—'),
            'التشخيص' => $request->query('diagnosis') ?: ($live['diagnosis'] ?? '—'),
            'الطبيب المعالج' => $live['attending_doctor'] ?? '—',
        ];

        return view('statistics.verify', [
            'hospital' => $hospital,
            'title' => 'التحقق الإلكتروني — التقرير الطبي (شهادة دخول وخروج)',
            'rows' => $rows,
        ]);
    }
}
