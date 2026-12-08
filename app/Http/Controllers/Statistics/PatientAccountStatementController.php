<?php

namespace App\Http\Controllers\Statistics;

use App\Exports\Statistics\PatientAccountStatementExport;
use App\Http\Controllers\Controller;
use App\Models\HospitalExtraService;
use App\Models\Patient;
use App\Models\Payment;
use App\Services\Statistics\PatientAccountStatementService;
use App\Services\Statistics\StatisticsContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Maatwebsite\Excel\Facades\Excel;

class PatientAccountStatementController extends Controller
{
    public function __construct(
        private readonly StatisticsContextService $contextService,
        private readonly PatientAccountStatementService $statementService
    ) {}

    public function index(Request $request)
    {
        $range = $this->contextService->resolveDateRange($request->all());
        $paymentType = $request->input('payment_type', 'all');
        $patientsList = $this->statementService->listPatientsWithPayments($range['from'], $range['to'], $paymentType);

        $patientId = $request->filled('patient_id')
            ? (int) $request->input('patient_id')
            : ($patientsList->first()['patient_id'] ?? null);

        if ($request->filled('patient_id')) {
            $patientsList = $patientsList->where('patient_id', $patientId)->values();
        }
        $selectedPatient = $patientId ? Patient::with('user:id,name')->find($patientId) : null;

        $statement = $patientId
            ? $this->statementService->buildStatement($patientId, $range['from'], $range['to'], $paymentType)
            : null;

        if ($statement) {
            $statement['issue_number'] = $request->input('issue_number', $statement['issue_number']);
            $statement['issue_date'] = $request->input('issue_date', $statement['issue_date']);
            $statement['addressed_to'] = $request->input('addressed_to', $statement['addressed_to']);
        }

        $hospital = $this->contextService->getHospitalInfo();
        $paymentTypes = Payment::PAYMENT_TYPES;
        $reportExtraServices = HospitalExtraService::active()
            ->whereIn('department', ['general', 'all'])
            ->where(function ($q) {
                $q->where('category', 'administrative')
                    ->orWhere('name', 'like', '%تقرير%');
            })
            ->orderByRaw("CASE WHEN name LIKE '%تقرير%' THEN 0 ELSE 1 END, id ASC")
            ->get();

        $latestReportPayment = $patientId
            ? Payment::where('patient_id', $patientId)
                ->where('payment_type', 'other')
                ->whereNull('voided_at')
                ->where('description', 'like', 'إصدار تقرير%')
                ->latest('id')
                ->first()
            : null;

        return view('statistics.patient-account.index', compact(
            'range',
            'patientId',
            'selectedPatient',
            'paymentType',
            'paymentTypes',
            'patientsList',
            'statement',
            'hospital',
            'reportExtraServices',
            'latestReportPayment'
        ));
    }

    public function print(Request $request)
    {
        $range = $this->contextService->resolveDateRange($request->all());
        $patientId = (int) $request->input('patient_id', 0);
        $paymentType = $request->input('payment_type', 'all');

        $statement = $patientId
            ? $this->statementService->buildStatement($patientId, $range['from'], $range['to'], $paymentType)
            : null;

        if (! $statement) {
            return redirect()->route('statistics.patient-account.index')
                ->with('error', 'يرجى اختيار المريض أولاً لطباعة قائمة الحساب.');
        }

        if (! ($statement['is_settled'] ?? true)) {
            return redirect()->route('statistics.patient-account.index', ['patient_id' => $patientId])
                ->with('error', 'لا يمكن طباعة قائمة حساب لمريض لم يسدّد كامل المستحقات التي بذمته في الكاشير.');
        }

        $statement['issue_number'] = $request->input('issue_number', '');
        $statement['issue_date'] = $request->input('issue_date', $statement['issue_date']);
        $statement['addressed_to'] = $request->input('addressed_to', '');
        if ($request->filled('specialist_doctor')) {
            $statement['specialist_doctor'] = $request->input('specialist_doctor');
        }
        if ($request->filled('entry_date')) {
            $statement['entry_date'] = $request->input('entry_date');
        }
        if ($request->filled('exit_date')) {
            $statement['exit_date'] = $request->input('exit_date');
        }

        $hospital = $this->contextService->getHospitalInfo();
        $verifyUrl = URL::signedRoute('statistics.patient-account.verify', [
            'patient_id' => $patientId,
            'from' => $range['from']->toDateString(),
            'to' => $range['to']->toDateString(),
            'payment_type' => $paymentType,
            'issue_number' => $statement['issue_number'],
            'issue_date' => $statement['issue_date'],
            'addressed_to' => $statement['addressed_to'],
        ]);

        return view('statistics.patient-account.print', compact('statement', 'hospital', 'verifyUrl'));
    }

    public function verify(Request $request)
    {
        $hospital = $this->contextService->getHospitalInfo();
        $range = $this->contextService->resolveDateRange($request->query());
        $patientId = (int) $request->query('patient_id', 0);
        $paymentType = (string) $request->query('payment_type', 'all');

        $statement = $patientId
            ? $this->statementService->buildStatement($patientId, $range['from'], $range['to'], $paymentType)
            : null;

        if (! $statement) {
            abort(404);
        }

        $rows = [
            'نوع الوثيقة' => 'قائمة حساب المرضى',
            'العدد' => $request->query('issue_number') ?: '—',
            'التاريخ' => $request->query('issue_date') ?: $statement['issue_date'],
            'اسم المريض' => $statement['patient_name'],
            'الطبيب الأخصائي' => $statement['specialist_doctor'],
            'تاريخ الدخول' => $statement['entry_date'],
            'تاريخ الخروج' => $statement['exit_date'],
            'إلى /' => $request->query('addressed_to') ?: '—',
            'عدد الوصولات' => (string) $statement['payments_count'],
            'المجموع الكلي' => number_format($statement['grand_total'], 0).' دينار',
        ];

        return view('statistics.verify', [
            'hospital' => $hospital,
            'title' => 'التحقق الإلكتروني — قائمة حساب المرضى',
            'rows' => $rows,
        ]);
    }

    public function export(Request $request)
    {
        $range = $this->contextService->resolveDateRange($request->all());
        $patientId = (int) $request->input('patient_id', 0);
        $paymentType = $request->input('payment_type', 'all');

        $statement = $patientId
            ? $this->statementService->buildStatement($patientId, $range['from'], $range['to'], $paymentType)
            : null;

        if (! $statement) {
            return redirect()->route('statistics.patient-account.index')
                ->with('error', 'يرجى اختيار المريض أولاً لتصدير قائمة الحساب.');
        }

        if (! ($statement['is_settled'] ?? true)) {
            return redirect()->route('statistics.patient-account.index', ['patient_id' => $patientId])
                ->with('error', 'لا يمكن تصدير قائمة حساب لمريض لم يسدّد كامل المستحقات التي بذمته في الكاشير.');
        }

        $statement['issue_number'] = $request->input('issue_number', '');
        $statement['addressed_to'] = $request->input('addressed_to', '');

        $fileName = 'patient-account-statement-'.$patientId.'-'.now()->format('Ymd-His').'.xlsx';

        return Excel::download(new PatientAccountStatementExport($statement), $fileName);
    }
}
