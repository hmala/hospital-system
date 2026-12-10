<?php

namespace App\Exports\Statistics;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class BirthsRegistryExport implements FromCollection, ShouldAutoSize, WithHeadings
{
    public function __construct(
        private readonly Collection $rows
    ) {}

    public function headings(): array
    {
        return [
            'تاريخ الولادة',
            'الوقت',
            'اسم الأم',
            'نوع الولادة',
            'الطبيب / الجراح',
            'عدد المواليد',
            'تفاصيل المواليد',
            'حالة المولود / الخدج',
            'هاتف الأم',
            'هاتف الأهل / الطوارئ',
            'هاتف المستلم',
            'حالة تواصل الإحصاء',
            'تاريخ التواصل',
            'ملاحظات التواصل',
        ];
    }

    public function collection(): Collection
    {
        return $this->rows->map(function (array $row) {
            $babiesDetails = collect($row['babies'] ?? [])->map(function (array $b) {
                $weight = ! empty($b['weight_grams']) ? ($b['weight_grams'].' جم') : '';

                return trim($b['born_name'].' ('.$b['gender_label'].($weight ? ' - '.$weight : '').')');
            })->implode(' | ');

            return [
                $row['delivery_date_display'],
                $row['delivery_time'],
                $row['mother_name'],
                $row['delivery_mode_label'],
                $row['doctor_name'],
                $row['babies_count'],
                $babiesDetails !== '' ? $babiesDetails : '—',
                $row['observation_status_label'],
                $row['mother_phone'] ?: '—',
                $row['emergency_contact'] ?: '—',
                $row['recipient_phone'] ?: '—',
                $row['contact_status_label'],
                $row['contacted_at'] ?: '—',
                $row['followup_notes'] ?: '—',
            ];
        });
    }
}
