<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;

class EmergencyStatementsExport implements ShouldAutoSize, WithMultipleSheets
{
    public function __construct(
        private readonly array $statements,
        private readonly iterable $groupedRevenues,
        private readonly array $summaryTotals,
    ) {}

    public function sheets(): array
    {
        return [
            new EmergencyStatementsDetailSheet($this->statements, $this->summaryTotals),
            new EmergencyStatementsDoctorSummarySheet($this->groupedRevenues),
        ];
    }
}

class EmergencyStatementsDetailSheet implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function __construct(
        private readonly array $statements,
        private readonly array $summaryTotals,
    ) {}

    public function array(): array
    {
        $rows = [];
        foreach ($this->statements as $idx => $item) {
            $payment = $item['payment'];
            $patientName = $payment->emergency?->patient?->user?->name
                ?? $payment->emergency?->emergencyPatient?->name
                ?? $payment->patient?->user?->name
                ?? 'غير معروف';

            $rows[] = [
                $idx + 1,
                $payment->paid_at ? $payment->paid_at->format('Y-m-d H:i') : '-',
                $patientName,
                $item['coverage_label'] ?? 'نقدي (كاش)',
                ($item['service_names'] ?? '') !== '' ? $item['service_names'] : '-',
                (float) $item['services_sum'],
                ($item['lab_names'] ?? '') !== '' ? $item['lab_names'] : '-',
                (float) $item['labs_sum'],
                ($item['radiology_names'] ?? '') !== '' ? $item['radiology_names'] : '-',
                (float) $item['radiology_sum'],
                (float) $item['follow_up_sum'],
                (float) $item['total'],
            ];
        }

        $rows[] = [
            '',
            '',
            'الإجمالي',
            '',
            '',
            (float) ($this->summaryTotals['totalServices'] ?? 0),
            '',
            (float) ($this->summaryTotals['totalLabs'] ?? 0),
            '',
            (float) ($this->summaryTotals['totalRadiology'] ?? 0),
            (float) ($this->summaryTotals['totalFollowUps'] ?? 0),
            (float) ($this->summaryTotals['totalCollected'] ?? 0),
        ];

        return $rows;
    }

    public function headings(): array
    {
        return [
            '#',
            'التاريخ',
            'المريض',
            'التغطية',
            'أسماء الخدمات',
            'الخدمات (د.ع)',
            'أسماء التحاليل',
            'التحاليل (د.ع)',
            'أسماء الأشعة',
            'الأشعة (د.ع)',
            'المتابعة (د.ع)',
            'الإجمالي المقبوض (د.ع)',
        ];
    }

    public function title(): string
    {
        return 'تفاصيل كشوفات الطوارئ';
    }
}

class EmergencyStatementsDoctorSummarySheet implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function __construct(private readonly iterable $groupedRevenues) {}

    public function array(): array
    {
        $rows = [];
        foreach ($this->groupedRevenues as $idx => $group) {
            $rows[] = [
                is_int($idx) ? $idx + 1 : count($rows) + 1,
                $group->doctor?->user?->name ?? '-',
                $group->first_appointment_date ? $group->first_appointment_date->format('Y-m-d H:i') : '-',
                (int) $group->examination_count,
                (float) $group->total_amount,
                (float) $group->doctor_share,
                (float) $group->hospital_share,
            ];
        }

        return $rows;
    }

    public function headings(): array
    {
        return [
            '#',
            'اسم الطبيب',
            'أول تاريخ حركة',
            'عدد الحالات',
            'المبلغ المسدد (د.ع)',
            'حصة الطبيب (متابعة)',
            'ربح المستشفى (الصافي)',
        ];
    }

    public function title(): string
    {
        return 'ملخص الأطباء';
    }
}
