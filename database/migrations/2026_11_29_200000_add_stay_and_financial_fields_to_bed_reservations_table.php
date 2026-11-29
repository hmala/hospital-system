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
        Schema::table('bed_reservations', function (Blueprint $table) {
            $table->foreignId('visit_id')->nullable()->after('id')->constrained('visits')->onDelete('set null');
            $table->unsignedInteger('expected_stay_days')->default(1)->after('scheduled_time');
            $table->decimal('daily_fee', 12, 2)->default(0)->after('room_id');
            $table->decimal('total_fee', 12, 2)->default(0)->after('daily_fee');
            $table->string('insurance_type', 20)->default('none')->after('total_fee');
            $table->decimal('copay_percentage', 5, 2)->nullable()->after('insurance_type');
            $table->decimal('patient_share', 12, 2)->default(0)->after('copay_percentage');
            $table->decimal('insurance_share', 12, 2)->default(0)->after('patient_share');
            $table->decimal('deposit_amount', 12, 2)->default(0)->after('insurance_share');
            $table->boolean('room_waiting_mode')->default(false)->after('deposit_amount');
            $table->string('referring_doctor_name')->nullable()->after('doctor_id');
            $table->text('admission_reason')->nullable()->after('notes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bed_reservations', function (Blueprint $table) {
            $table->dropForeign(['visit_id']);
            $table->dropColumn([
                'visit_id',
                'expected_stay_days',
                'daily_fee',
                'total_fee',
                'insurance_type',
                'copay_percentage',
                'patient_share',
                'insurance_share',
                'deposit_amount',
                'room_waiting_mode',
                'referring_doctor_name',
                'admission_reason',
            ]);
        });
    }
};
