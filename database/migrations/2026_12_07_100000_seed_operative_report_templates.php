<?php

use Database\Seeders\OperativeReportTemplateSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('operative_report_templates')) {
            (new OperativeReportTemplateSeeder)->run();
        }
    }

    public function down(): void
    {
        // لا نحذف القوالب عند التراجع لحفظ أي تعديلات يدوية للأطباء
    }
};
