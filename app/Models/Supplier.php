<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'contact_person',
        'phone',
        'email',
        'address',
    ];

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function returns()
    {
        return $this->hasMany(SupplierReturn::class);
    }

    public function isProtectedSystemSupplier(): bool
    {
        $name = trim((string) $this->name);

        return str_contains($name, 'الرصيد البدائي')
            || str_contains($name, 'الرصيد الافتتاحي')
            || str_contains($name, 'رصيد افتتاحي');
    }
}
