<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OperationTheater extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'description',
        'is_active',
        'cost_center_id',
        'revenue_account_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function surgeries()
    {
        return $this->hasMany(Surgery::class);
    }

    public function costCenter()
    {
        return $this->belongsTo(\App\Models\Accounting\CostCenter::class, 'cost_center_id');
    }

    public function revenueAccount()
    {
        return $this->belongsTo(\App\Models\Accounting\Account::class, 'revenue_account_id');
    }
}
