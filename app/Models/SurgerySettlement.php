<?php

namespace App\Models;

use App\Models\Accounting\JournalEntry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SurgerySettlement extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'settled_at' => 'datetime',
            'distribution_breakdown' => 'array',
            'total_patient_fee' => 'float',
            'total_paid_amount' => 'float',
            'surgeon_share' => 'float',
            'anesthesiologist_share' => 'float',
            'surgical_assistant_share' => 'float',
            'anesthesia_assistant_share' => 'float',
            'theater_attendant_share' => 'float',
            'or_consumables_cost' => 'float',
            'ward_consumables_cost' => 'float',
            'devices_cost' => 'float',
            'or_fee' => 'float',
            'room_fee' => 'float',
            'hospital_share' => 'float',
            'other_fees' => 'float',
        ];
    }

    public function surgery()
    {
        return $this->belongsTo(Surgery::class);
    }

    public function additionalOperation()
    {
        return $this->belongsTo(SurgeryAdditionalOperation::class, 'additional_operation_id');
    }

    public function settledBy()
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function surgeon()
    {
        return $this->belongsTo(Doctor::class, 'surgeon_id');
    }

    public function anesthesiologist()
    {
        return $this->belongsTo(Doctor::class, 'anesthesiologist_id');
    }

    public function journalEntry()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
