<?php

namespace App\Exports;

use App\Models\Accounting\Account;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AccountLedgerExport implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings, WithMapping, WithStyles, WithTitle
{
    public function __construct(
        protected Account $account,
        protected string $mode,
        protected array $data,
        protected ?string $fromDate = null,
        protected ?string $toDate = null,
    ) {}

    public function title(): string
    {
        return $this->mode === 'balances' ? 'كشف الأرصدة التدرجي' : 'كشف الحركات التفصيلي';
    }

    public function collection()
    {
        if ($this->mode === 'balances') {
            return collect($this->data['rows'] ?? []);
        }

        $rows = [];
        if ($this->fromDate || (float) ($this->data['opening_balance'] ?? 0) != 0.0) {
            $rows[] = [
                'is_summary' => true,
                'entry_number' => '-',
                'date' => $this->fromDate ?: '-',
                'account_code' => $this->account->code,
                'account_name' => $this->account->name,
                'description' => 'رصيد أول المدة (ما قبل الفترة)',
                'cost_center' => '-',
                'debit' => 0.0,
                'credit' => 0.0,
                'running_balance' => (float) ($this->data['opening_balance'] ?? 0),
            ];
        }

        foreach ($this->data['lines'] ?? [] as $line) {
            $rows[] = $line;
        }

        $rows[] = [
            'is_summary' => true,
            'entry_number' => 'الإجمالي',
            'date' => $this->toDate ?: now()->toDateString(),
            'account_code' => $this->account->code,
            'account_name' => $this->account->name,
            'description' => 'إجمالي حركات الفترة والرصيد الختامي',
            'cost_center' => '-',
            'debit' => (float) ($this->data['period_debit'] ?? 0),
            'credit' => (float) ($this->data['period_credit'] ?? 0),
            'running_balance' => (float) ($this->data['closing_balance'] ?? 0),
        ];

        return collect($rows);
    }

    public function headings(): array
    {
        if ($this->mode === 'balances') {
            return [
                'كود الحساب',
                'اسم الحساب',
                'المستوى',
                'النوع',
                'رصيد أول المدة (د.ع)',
                'إجمالي المدين (د.ع)',
                'إجمالي الدائن (د.ع)',
                'الرصيد الختامي (د.ع)',
            ];
        }

        return [
            'رقم القيد',
            'التاريخ',
            'كود الفرع',
            'اسم الحساب',
            'البيان / الوصف',
            'مركز التكلفة',
            'مدين (د.ع)',
            'دائن (د.ع)',
            'الرصيد التراكمي (د.ع)',
        ];
    }

    public function map($row): array
    {
        if ($this->mode === 'balances') {
            $indent = str_repeat('    ', (int) ($row['depth'] ?? 0));
            $typeLabel = ($row['has_children'] ?? false)
                ? 'أصل تجميعي ('.$row['children_count'].' فرع)'
                : (($row['is_postable'] ?? false) ? 'فرع نهائي' : 'تجميعي');

            return [
                $row['code'],
                $indent.$row['name'],
                $row['level'],
                $typeLabel,
                round((float) ($row['opening_balance'] ?? 0), 2),
                round((float) ($row['period_debit'] ?? 0), 2),
                round((float) ($row['period_credit'] ?? 0), 2),
                round((float) ($row['closing_balance'] ?? 0), 2),
            ];
        }

        return [
            $row['entry_number'] ?? '-',
            $row['date'] ?? '-',
            $row['account_code'] ?? $this->account->code,
            $row['account_name'] ?? $this->account->name,
            $row['description'] ?? '',
            $row['cost_center'] ?? '-',
            round((float) ($row['debit'] ?? 0), 2),
            round((float) ($row['credit'] ?? 0), 2),
            round((float) ($row['running_balance'] ?? 0), 2),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1E3A8A'],
                ],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $event->sheet->getDelegate()->setRightToLeft(true);
            },
        ];
    }
}
