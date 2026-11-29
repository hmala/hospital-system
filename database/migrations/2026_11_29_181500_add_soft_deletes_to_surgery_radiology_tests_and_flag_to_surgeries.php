<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. إضافة softDeletes لجدول surgery_radiology_tests
        Schema::table('surgery_radiology_tests', function (Blueprint $table) {
            if (! Schema::hasColumn('surgery_radiology_tests', 'deleted_at')) {
                $table->softDeletes()->after('updated_at');
            }
        });

        // 2. إضافة radiology_not_required لجدول surgeries لاستبعاد العملية من شاشة الاختيار عند الحذف
        Schema::table('surgeries', function (Blueprint $table) {
            if (! Schema::hasColumn('surgeries', 'radiology_not_required')) {
                $table->boolean('radiology_not_required')->default(false)->after('required_tests');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('surgery_radiology_tests', function (Blueprint $table) {
            if (Schema::hasColumn('surgery_radiology_tests', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('surgeries', function (Blueprint $table) {
            if (Schema::hasColumn('surgeries', 'radiology_not_required')) {
                $table->dropColumn('radiology_not_required');
            }
        });
    }
};
