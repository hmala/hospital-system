<?php

namespace App\Exports\Statistics;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PatientAccountStatementExport implements FromArray, ShouldAutoSize, WithStyles
{
    public function __construct(
        private readonly array $statement
    ) {}

    public function array(): array
    {
        $rows = [
            ['قائمة حساب المرضى'],
            ['اسم المريض:', $this->statement['patient_name'] ?? '', 'العدد:', $this->statement['issue_number'] ?? ''],
            ['الطبيب الأخصائي:', $this->statement['specialist_doctor'] ?? '', 'التاريخ:', $this->statement['issue_date'] ?? ''],
            ['تاريخ الدخول:', $this->statement['entry_date'] ?? '', 'تاريخ الخروج:', $this->statement['exit_date'] ?? ''],
            ['إلى /:', $this->statement['addressed_to'] ?? ''],
            [],
            ['التاريخ', 'اسم العملية (الفحص / الإجراء)', 'المبلغ المدفوع بالدينار'],
        ];

        foreach ($this->statement['groups'] ?? [] as $group) {
            $rows[] = [
                $group['date'] ?? '',
                $group['service_name'] ?? ($group['title'] ?? ''),
                (float) ($group['subtotal'] ?? 0),
            ];
        }

        $rows[] = [];
        $rows[] = ['', 'المجموع الكلي المدفوع', (float) ($this->statement['grand_total'] ?? 0)];

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->setRightToLeft(true);

        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            7 => ['font' => ['bold' => true]],
        ];
    }
}
