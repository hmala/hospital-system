<?php

namespace App\Services\Statistics;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MinistryEmergencyFormExport
{
    private const BRACKET_KEYS = [
        'lt_1',
        '1_4',
        '5_9',
        '10_14',
        '15_19',
        '20_44',
        '45_59',
        '60_64',
        '65_plus',
    ];

    private const COVER_COLS = [
        'lt_1' => ['male' => 'B', 'female' => 'C'],
        '1_4' => ['male' => 'D', 'female' => 'E'],
        '5_9' => ['male' => 'F', 'female' => 'G'],
        '10_14' => ['male' => 'H', 'female' => 'I'],
        '15_19' => ['male' => 'J', 'female' => 'K'],
        '20_44' => ['male' => 'L', 'female' => 'M'],
        '45_59' => ['male' => 'N', 'female' => 'O'],
        '60_64' => ['male' => 'P', 'female' => 'Q'],
        '65_plus' => ['male' => 'R', 'female' => 'S'],
    ];

    private const DISEASE_COLS = [
        'lt_1' => ['male' => 'E', 'female' => 'F'],
        '1_4' => ['male' => 'G', 'female' => 'H'],
        '5_9' => ['male' => 'I', 'female' => 'J'],
        '10_14' => ['male' => 'K', 'female' => 'L'],
        '15_19' => ['male' => 'M', 'female' => 'N'],
        '20_44' => ['male' => 'O', 'female' => 'P'],
        '45_59' => ['male' => 'Q', 'female' => 'R'],
        '60_64' => ['male' => 'S', 'female' => 'T'],
        '65_plus' => ['male' => 'U', 'female' => 'V'],
    ];

    private const DEATH_COLS = [
        'lt_1' => ['male' => 'D', 'female' => 'E'],
        '1_4' => ['male' => 'F', 'female' => 'G'],
        '5_9' => ['male' => 'H', 'female' => 'I'],
        '10_14' => ['male' => 'J', 'female' => 'K'],
        '15_19' => ['male' => 'L', 'female' => 'M'],
        '20_44' => ['male' => 'N', 'female' => 'O'],
        '45_59' => ['male' => 'P', 'female' => 'Q'],
        '60_64' => ['male' => 'R', 'female' => 'S'],
        '65_plus' => ['male' => 'T', 'female' => 'U'],
    ];

    public function buildSpreadsheet(array $report): Spreadsheet
    {
        $templatePath = storage_path('app/templates/emergency_form_2026.xlsx');
        if (! is_file($templatePath)) {
            throw new \RuntimeException('قالب استمارة الطوارئ الرسمي غير موجود: '.$templatePath);
        }

        $spreadsheet = IOFactory::load($templatePath);

        $this->fillCoverSheet($spreadsheet, $report);
        $this->fillDiseaseSheet($spreadsheet, $report);
        $this->fillDeathsSheet($spreadsheet, $report);

        return $spreadsheet;
    }

    public function download(array $report): StreamedResponse
    {
        $spreadsheet = $this->buildSpreadsheet($report);
        $monthPart = $report['month'] ? sprintf('%02d', $report['month']) : 'all';
        $filename = sprintf('emergency-form-%d-%s.xlsx', $report['year'], $monthPart);

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function fillCoverSheet(Spreadsheet $spreadsheet, array $report): void
    {
        $sheet = $spreadsheet->getSheet(0);

        // ترويسة الملخص العلوي
        $sheet->setCellValue('E8', $report['directorate']);
        $sheet->setCellValue('E9', $report['hospital_name']);
        $sheet->setCellValue('Q8', $report['month_name']);
        $sheet->setCellValue('Q9', $report['year']);

        // ترويسة البلوك الأول (الصفوف 42-43)
        $sheet->setCellValue('E42', $report['directorate']);
        $sheet->setCellValue('E43', $report['hospital_name']);
        $sheet->setCellValue('Q42', $report['month_name']);
        $sheet->setCellValue('Q43', $report['year']);

        // تعبئة مؤشرات البلوك الأول (الصف 48 مربوط بالمعادلات مع جدول الطوارئ)
        $this->writeMatrixRow($sheet, 47, self::COVER_COLS, $report['cover_indicators']['total_visits']);
        $this->writeMatrixRow($sheet, 49, self::COVER_COLS, $report['cover_indicators']['police_cases']);
        $this->writeMatrixRow($sheet, 50, self::COVER_COLS, $report['cover_indicators']['minor_surgeries']);
        $this->writeMatrixRow($sheet, 51, self::COVER_COLS, $report['cover_indicators']['deaths']);

        // معالجة #REF! في صفوف الوفيات بالبلوكات (الصف 51 ومضاعفاته +36) حتى لا ينهار مجموع R17
        for ($block = 0; $block < 25; $block++) {
            $row = 51 + ($block * 36);
            if ($block > 0) {
                foreach (self::COVER_COLS as $cols) {
                    foreach (['male', 'female'] as $g) {
                        $val = (string) $sheet->getCell($cols[$g].$row)->getValue();
                        if (str_contains($val, '#REF!')) {
                            $sheet->setCellValue($cols[$g].$row, 0);
                        }
                    }
                }
            }
            $sheet->setCellValue('T'.$row, "=B{$row}+D{$row}+F{$row}+H{$row}+J{$row}+L{$row}+N{$row}+P{$row}+R{$row}");
            $sheet->setCellValue('U'.$row, "=C{$row}+E{$row}+G{$row}+I{$row}+K{$row}+M{$row}+O{$row}+Q{$row}+S{$row}");
        }
    }

    private function fillDiseaseSheet(Spreadsheet $spreadsheet, array $report): void
    {
        $sheet = $spreadsheet->getSheet(1);

        $sheet->setCellValue('C113', $report['month_name']);
        $sheet->setCellValue('D113', $report['year']);

        // تعبئة الـ 77 صفاً في البلوك الأول (الصفوف 118..194) مع الحفاظ على معادلات W, X و R195 و R10..R87
        foreach ($report['disease_rows'] as $rowNum => $rowData) {
            $excelRow = 117 + (int) $rowNum;
            $this->writeMatrixRow($sheet, $excelRow, self::DISEASE_COLS, $rowData['counts']);
        }
    }

    private function fillDeathsSheet(Spreadsheet $spreadsheet, array $report): void
    {
        $sheet = $spreadsheet->getSheet(2);

        // تعبئة الـ 25 فئة في ورقة الوفيات (الصفوف 8..32) مع الحفاظ على معادلات V, W و R33
        foreach ($report['death_rows'] as $rowNum => $rowData) {
            $excelRow = 7 + (int) $rowNum;
            $this->writeMatrixRow($sheet, $excelRow, self::DEATH_COLS, $rowData['counts']);
        }
    }

    private function writeMatrixRow($sheet, int $excelRow, array $colMap, array $counts): void
    {
        foreach (self::BRACKET_KEYS as $bracket) {
            $maleCol = $colMap[$bracket]['male'];
            $femaleCol = $colMap[$bracket]['female'];

            $sheet->setCellValue($maleCol.$excelRow, (int) ($counts[$bracket]['male'] ?? 0));
            $sheet->setCellValue($femaleCol.$excelRow, (int) ($counts[$bracket]['female'] ?? 0));
        }
    }
}
