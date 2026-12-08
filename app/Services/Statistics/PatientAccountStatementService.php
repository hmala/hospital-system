<?php

namespace App\Services\Statistics;

use App\Models\BedReservation;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Surgery;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PatientAccountStatementService
{
    private function excludeReportIssuanceReceipts($query)
    {
        return $query->where(function ($q) {
            $q->where('payment_type', '!=', 'other')
                ->orWhereNull('description')
                ->orWhere('description', 'not like', 'إصدار تقرير%');
        });
    }

    /**
     * List surgery patients who have non-voided surgery payments within the given period.
     */
    public function listPatientsWithPayments(Carbon $from, Carbon $to, ?string $paymentType = null, int $limit = 40): Collection
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();

        $rowsQuery = Payment::query()
            ->selectRaw('patient_id, COUNT(*) as receipts_count, SUM(amount) as total_paid, MAX(paid_at) as last_paid_at')
            ->whereNull('voided_at')
            ->whereNotNull('paid_at')
            ->where('payment_method', '!=', 'pending')
            ->whereNotNull('patient_id')
            ->when($paymentType && $paymentType !== 'all', fn ($q) => $q->where('payment_type', $paymentType))
            ->whereBetween('paid_at', [$start, $end]);

        $rows = $this->excludeReportIssuanceReceipts($rowsQuery)
            ->groupBy('patient_id')
            ->orderByDesc('last_paid_at')
            ->limit($limit)
            ->get();

        $patients = Patient::query()
            ->with('user:id,name')
            ->whereIn('id', $rows->pluck('patient_id'))
            ->get()
            ->keyBy('id');

        $surgeriesByPatient = Surgery::query()
            ->with(['labTests', 'radiologyTests', 'consultations', 'extraServices', 'room'])
            ->whereIn('patient_id', $rows->pluck('patient_id'))
            ->where('status', '!=', 'cancelled')
            ->whereDate('scheduled_date', '>=', $from->toDateString())
            ->whereDate('scheduled_date', '<=', $to->toDateString())
            ->get()
            ->groupBy('patient_id');

        return $rows->map(function ($row) use ($patients, $surgeriesByPatient) {
            $patient = $patients->get($row->patient_id);
            $patSurgeries = $surgeriesByPatient->get($row->patient_id, collect());
            $isSettled = true;
            foreach ($patSurgeries as $s) {
                if ($s->payment_status !== 'paid' || ($s->calculatePendingItemsBreakdown()['has_unpaid_items'] ?? false)) {
                    $isSettled = false;
                    break;
                }
            }

            return [
                'patient_id' => (int) $row->patient_id,
                'patient_name' => $patient?->user?->name ?? 'مريض #'.$row->patient_id,
                'medical_number' => $patient?->medical_number ?? '',
                'receipts_count' => (int) $row->receipts_count,
                'total_paid' => (float) $row->total_paid,
                'last_paid_at' => $row->last_paid_at ? Carbon::parse($row->last_paid_at)->format('Y/m/d') : '',
                'is_settled' => $isSettled,
            ];
        });
    }

    /**
     * Build grouped Patient Account Statement (قائمة حساب المرضى) for a patient within a period.
     * Read-only: excludes voided payments (voided_at IS NULL).
     */
    public function buildStatement(int $patientId, Carbon $from, Carbon $to, ?string $paymentType = null): ?array
    {
        $patient = Patient::query()->with('user:id,name')->find($patientId);
        if (! $patient) {
            return null;
        }

        $paymentsQuery = Payment::query()
            ->with([
                'surgery.doctor.user:id,name',
                'surgery.surgicalOperation:id,name',
                'appointment.doctor.user:id,name',
                'appointment.department:id,name',
                'request',
                'requests',
                'emergency',
                'visitExtraServices.service:id,name',
                'surgeryExtraServices.service:id,name',
                'cashier:id,name',
            ])
            ->where('patient_id', $patientId)
            ->whereNull('voided_at')
            ->whereNotNull('paid_at')
            ->where('payment_method', '!=', 'pending')
            ->when($paymentType && $paymentType !== 'all', fn ($q) => $q->where('payment_type', $paymentType))
            ->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);

        $payments = $this->excludeReportIssuanceReceipts($paymentsQuery)
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();

        $groups = [];
        $receipts = [];
        $grandTotal = 0.0;
        $specialistDoctor = '';
        $entryDate = null;
        $exitDate = null;

        foreach ($payments as $payment) {
            if ($payment->surgery) {
                $opName = $payment->surgery->surgicalOperation?->name ?? $payment->surgery->surgery_type_detail ?? $payment->surgery->surgery_type;
                $groupKey = 'surgery_'.$payment->surgery_id;
                $groupTitle = '- العمليات الجراحية - '.($opName ?: 'عملية جراحية');
                $serviceLabel = $opName ?: 'عملية جراحية';

                if ($specialistDoctor === '') {
                    $specialistDoctor = $payment->surgery->doctor?->user?->name ?? ($payment->surgery->surgeon_name ?: '');
                }
                $entryDate ??= $payment->surgery->room_checkin_at ?? $payment->surgery->scheduled_date;
                $exitDate ??= $payment->surgery->discharged_at ?? $payment->surgery->medical_discharged_at ?? $payment->surgery->scheduled_date;
                $rowDateObj = $payment->surgery->scheduled_date ?? $payment->paid_at ?? $payment->created_at;
            } elseif ($payment->appointment) {
                $docName = $payment->appointment->doctor?->user?->name ?? '';
                $groupKey = 'appointment_'.$payment->appointment_id;
                $groupTitle = '- الاستشارات الطبية -';
                $serviceLabel = 'استشارة طبية'.($docName ? ' (د. '.$docName.')' : '');
                if ($specialistDoctor === '' && $docName !== '') {
                    $specialistDoctor = $docName;
                }
                $rowDateObj = $payment->paid_at ?? $payment->created_at;
            } else {
                $typeKey = $payment->payment_type ?: 'other';
                $groupKey = 'type_'.$typeKey;
                $typeLabel = $this->translatePaymentType($typeKey);
                $groupTitle = '- '.$typeLabel.' -';
                $serviceLabel = $payment->description ?: $typeLabel;
                $rowDateObj = $payment->paid_at ?? $payment->created_at;
            }

            $amount = (float) $payment->amount;

            if (! isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'title' => $groupTitle,
                    'date' => $rowDateObj ? Carbon::parse($rowDateObj)->format('d/m/Y') : '',
                    'service_name' => $serviceLabel,
                    'subtotal' => 0.0,
                ];
            }

            $groups[$groupKey]['subtotal'] += $amount;
            $grandTotal += $amount;

            $receipts[] = [
                'id' => $payment->id,
                'receipt_number' => $payment->receipt_number ?: ('#'.$payment->id),
                'paid_at' => $payment->paid_at ? Carbon::parse($payment->paid_at)->format('Y/m/d H:i') : '',
                'payment_type' => $payment->payment_type ?? 'other',
                'payment_type_label' => $this->translatePaymentType((string) ($payment->payment_type ?? 'other')),
                'payment_method_label' => $this->translatePaymentMethod((string) ($payment->payment_method ?? 'cash')),
                'service_name' => $serviceLabel,
                'paid_services' => $this->extractPaidServices($payment, $serviceLabel),
                'paid_service_items' => $this->extractPaidServiceItems($payment, $serviceLabel, $amount),
                'description' => trim((string) ($payment->description ?? '')),
                'cashier_name' => $payment->cashier?->name ?? 'غير محدد',
                'amount' => $amount,
                'notes' => trim((string) ($payment->notes ?? '')),
            ];
        }

        // Fill admission/discharge dates from latest Surgery or BedReservation in period if still empty
        if (! $entryDate) {
            $latestSurgery = Surgery::query()
                ->with('doctor.user:id,name')
                ->where('patient_id', $patientId)
                ->where('status', '!=', 'cancelled')
                ->whereBetween('scheduled_date', [$from->toDateString(), $to->toDateString()])
                ->latest('scheduled_date')
                ->first();

            if ($latestSurgery) {
                $entryDate = $latestSurgery->room_checkin_at ?? $latestSurgery->scheduled_date;
                $exitDate = $latestSurgery->discharged_at ?? $latestSurgery->medical_discharged_at ?? $latestSurgery->scheduled_date;
                if ($specialistDoctor === '') {
                    $specialistDoctor = $latestSurgery->doctor?->user?->name ?? ($latestSurgery->surgeon_name ?: '');
                }
            } else {
                $latestBed = BedReservation::query()
                    ->with('doctor.user:id,name')
                    ->where('patient_id', $patientId)
                    ->where('status', '!=', 'cancelled')
                    ->whereBetween('scheduled_date', [$from->toDateString(), $to->toDateString()])
                    ->latest('scheduled_date')
                    ->first();

                if ($latestBed) {
                    $entryDate = $latestBed->scheduled_date;
                    $exitDate = $entryDate ? Carbon::parse($entryDate)->addDays(max(1, (int) ($latestBed->expected_stay_days ?? 1))) : null;
                    if ($specialistDoctor === '') {
                        $specialistDoctor = $latestBed->doctor?->user?->name ?? ($latestBed->referring_doctor_name ?: '');
                    }
                }
            }
        }

        $periodSurgeries = Surgery::query()
            ->with(['labTests', 'radiologyTests', 'consultations', 'extraServices', 'room'])
            ->where('patient_id', $patientId)
            ->where('status', '!=', 'cancelled')
            ->whereDate('scheduled_date', '>=', $from->toDateString())
            ->whereDate('scheduled_date', '<=', $to->toDateString())
            ->get();

        $isSettled = true;
        foreach ($periodSurgeries as $ps) {
            if ($ps->payment_status !== 'paid' || ($ps->calculatePendingItemsBreakdown()['has_unpaid_items'] ?? false)) {
                $isSettled = false;
                break;
            }
        }

        return [
            'patient_id' => $patient->id,
            'patient_name' => $patient->user?->name ?? 'غير محدد',
            'medical_number' => $patient->medical_number ?? '',
            'specialist_doctor' => $specialistDoctor ?: 'غير محدد',
            'entry_date' => $entryDate ? Carbon::parse($entryDate)->format('d/m/Y') : $from->format('d/m/Y'),
            'exit_date' => $exitDate ? Carbon::parse($exitDate)->format('d/m/Y') : $to->format('d/m/Y'),
            'issue_date' => now()->format('d/m/Y'),
            'issue_number' => '',
            'addressed_to' => '',
            'groups' => array_values($groups),
            'receipts' => $receipts,
            'grand_total' => $grandTotal,
            'payments_count' => $payments->count(),
            'is_settled' => $isSettled,
        ];
    }

    private function translatePaymentType(string $type): string
    {
        return match ($type) {
            'surgery' => 'العمليات الجراحية',
            'appointment', 'consultation' => 'الاستشارية',
            'lab', 'laboratory' => 'المختبر',
            'radiology' => 'الأشعة والسونار',
            'emergency' => 'الطوارئ',
            'nicu' => 'الخدج (NICU)',
            'icu' => 'العناية المركزة (ICU)',
            'bed_reservation', 'admission' => 'الرقود والأسرة',
            'pharmacy' => 'الصيدلية',
            'extra_service', 'extra_services' => 'خدمات إضافية',
            default => $type !== '' ? $type : 'أخرى',
        };
    }

    /**
     * Extract non-zero itemized services with their individual amounts for detailed printing.
     *
     * @return array<int, array{name: string, amount: float}>
     */
    private function extractPaidServiceItems(Payment $payment, string $fallbackLabel, float $receiptAmount): array
    {
        $items = [];

        foreach ($payment->getItemizedBreakdown() as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            $price = (float) ($item['price'] ?? 0);
            if ($name !== '') {
                $items[] = [
                    'name' => $name,
                    'amount' => $price,
                ];
            }
        }

        if (empty($items)) {
            foreach ($payment->visitExtraServices as $ves) {
                $name = trim((string) ($ves->name ?: ($ves->service?->name ?? '')));
                $price = (float) ($ves->total_price ?? $ves->price ?? 0);
                if ($name !== '') {
                    $items[] = ['name' => $name, 'amount' => $price];
                }
            }
            foreach ($payment->surgeryExtraServices as $ses) {
                $name = trim((string) ($ses->name ?: ($ses->service?->name ?? '')));
                $price = (float) ($ses->total_price ?? $ses->price ?? 0);
                if ($name !== '') {
                    $items[] = ['name' => $name, 'amount' => $price];
                }
            }
        }

        if (empty($items)) {
            $items[] = [
                'name' => $fallbackLabel,
                'amount' => $receiptAmount,
            ];
        } elseif (count($items) === 1) {
            $items[0]['amount'] = $receiptAmount;
        }

        return $items;
    }

    private function extractPaidServices(Payment $payment, string $fallbackLabel): array
    {
        $services = [];

        foreach ($payment->getItemizedBreakdown() as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if ($name !== '') {
                $services[] = $name;
            }
        }

        if (empty($services)) {
            foreach ($payment->visitExtraServices as $ves) {
                $name = $ves->name ?: ($ves->service?->name ?? '');
                if ($name !== '') {
                    $services[] = $name;
                }
            }
            foreach ($payment->surgeryExtraServices as $ses) {
                $name = $ses->name ?: ($ses->service?->name ?? '');
                if ($name !== '') {
                    $services[] = $name;
                }
            }
        }

        if (empty($services)) {
            $detailsText = trim($payment->service_details_text);
            if ($detailsText !== '') {
                foreach (explode(' | ', $detailsText) as $part) {
                    $part = trim($part);
                    if ($part !== '') {
                        $services[] = $part;
                    }
                }
            }
        }

        if (empty($services)) {
            $services[] = $fallbackLabel;
        }

        return array_values(array_unique($services));
    }

    private function translatePaymentMethod(string $method): string
    {
        return match (strtolower($method)) {
            'cash' => 'نقدي',
            'card', 'pos', 'visa', 'mastercard' => 'بطاقة / POS',
            'transfer', 'bank' => 'تحويل بنكي',
            'insurance' => 'ضمان / تأمين',
            default => $method,
        };
    }
}
