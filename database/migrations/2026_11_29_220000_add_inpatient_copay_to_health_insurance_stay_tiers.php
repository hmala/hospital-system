<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('health_insurance_stay_tiers', function (Blueprint $table) {
            $table->decimal('inpatient_copay_percentage', 5, 2)->nullable()->after('copay_percentage');
        });

        // تعيين نسبة الليلة الأولى للرقود 10%، وباقي الليالي تطابق copay_percentage تلقائياً
        DB::table('health_insurance_stay_tiers')
            ->where('day_from', 1)
            ->where('day_to', 1)
            ->update([
                'inpatient_copay_percentage' => 10.00,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('health_insurance_stay_tiers', function (Blueprint $table) {
            $table->dropColumn('inpatient_copay_percentage');
        });
    }
};
