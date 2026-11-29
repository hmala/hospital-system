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
        Schema::table('surgeries', function (Blueprint $table) {
            if (! Schema::hasColumn('surgeries', 'is_inpatient')) {
                $table->boolean('is_inpatient')->default(false)->after('surgery_type')->index();
            }
            if (! Schema::hasColumn('surgeries', 'deposit_amount')) {
                $table->decimal('deposit_amount', 12, 2)->default(0)->after('room_fee_paid_amount');
            }
            if (! Schema::hasColumn('surgeries', 'admission_reason')) {
                $table->text('admission_reason')->nullable()->after('notes');
            }
        });

        Schema::table('bed_reservations', function (Blueprint $table) {
            if (! Schema::hasColumn('bed_reservations', 'surgery_id')) {
                $table->foreignId('surgery_id')->nullable()->after('visit_id')->constrained('surgeries')->onDelete('set null');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bed_reservations', function (Blueprint $table) {
            if (Schema::hasColumn('bed_reservations', 'surgery_id')) {
                $table->dropForeign(['surgery_id']);
                $table->dropColumn('surgery_id');
            }
        });

        Schema::table('surgeries', function (Blueprint $table) {
            $cols = array_filter(['is_inpatient', 'deposit_amount', 'admission_reason'], fn ($col) => Schema::hasColumn('surgeries', $col));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
