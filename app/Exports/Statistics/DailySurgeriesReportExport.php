<?php

namespace App\Exports\Statistics;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DailySurgeriesReportExport implements FromArray, ShouldAutoSize, WithStyles
{
    public function __construct(
        private readonly Collection $rows,
        private readonly array $range,
        private readonly bool $showAmount = true
    ) {}

    public function array(): array
    {
        $title = $this->range['from']->isSameDay($this->range['to'])
            ? 'قائمة العمليات ليوم '.$this->range['from']->format('d/m/Y')
            : 'قائمة العمليات للفترة '.$this->range['from']->format('d/m/Y').' - '.$this->range['to']->format('d/m/Y');

        $headings = ['ت الخروج', 'اسم المريض', 'العمر', 'الغرفة', 'الطبيب الجراح', 'اسم العملية'];

        $data = [
            [$title],
            [],
            $headings,
        ];

        foreach ($this->rows as $row) {
            $data[] = [
                $row['exit_date'],
                $row['patient_name'],
                $row['age_gender'],
                $row['room'],
                $row['surgeon'],
                implode("\n", $row['procedures']),
            ];
        }

        return $data;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->setRightToLeft(true);

        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            3 => ['font' => ['bold' => true]],
        ];
    }
}
