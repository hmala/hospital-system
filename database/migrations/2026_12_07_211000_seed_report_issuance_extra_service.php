<?php

use App\Models\HospitalExtraService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        HospitalExtraService::firstOrCreate(
            ['name' => 'إصدار تقرير'],
            [
                'category' => 'administrative',
                'department' => 'all',
                'default_price' => 30000.00,
                'is_active' => true,
                'available_in_surgery' => false,
            ]
        );

        HospitalExtraService::where('name', 'تقرير دخول وخروج')
            ->update([
                'category' => 'administrative',
                'default_price' => 30000.00,
                'is_active' => true,
            ]);
    }

    public function down(): void
    {
        HospitalExtraService::where('name', 'إصدار تقرير')->delete();
    }
};
