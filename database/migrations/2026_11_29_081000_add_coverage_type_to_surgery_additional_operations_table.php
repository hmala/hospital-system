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
        Schema::table('surgery_additional_operations', function (Blueprint $table) {
            $table->string('coverage_type', 30)->default('insurance')->after('fee'); // 'insurance' (خاضعة للضمان) or 'cash' (كاش نقدي كامل 100%)
            $table->decimal('copay_percentage', 5, 2)->nullable()->after('coverage_type'); // نسبة التحمل المخصصة إن وجدت
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('surgery_additional_operations', function (Blueprint $table) {
            $table->dropColumn(['coverage_type', 'copay_percentage']);
        });
    }
};
