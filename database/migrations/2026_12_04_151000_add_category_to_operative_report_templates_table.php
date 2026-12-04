<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('operative_report_templates') && ! Schema::hasColumn('operative_report_templates', 'category')) {
            Schema::table('operative_report_templates', function (Blueprint $table) {
                $table->string('category')->nullable()->after('title_ar')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('operative_report_templates') && Schema::hasColumn('operative_report_templates', 'category')) {
            Schema::table('operative_report_templates', function (Blueprint $table) {
                $table->dropColumn('category');
            });
        }
    }
};
