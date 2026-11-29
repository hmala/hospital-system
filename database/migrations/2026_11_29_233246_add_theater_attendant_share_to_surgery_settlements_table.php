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
        Schema::table('surgery_settlements', function (Blueprint $table) {
            if (! Schema::hasColumn('surgery_settlements', 'theater_attendant_name')) {
                $table->string('theater_attendant_name')->nullable()->after('anesthesia_assistant_name');
            }
            if (! Schema::hasColumn('surgery_settlements', 'theater_attendant_share')) {
                $table->decimal('theater_attendant_share', 12, 2)->default(0)->after('anesthesia_assistant_share');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('surgery_settlements', function (Blueprint $table) {
            if (Schema::hasColumn('surgery_settlements', 'theater_attendant_name')) {
                $table->dropColumn('theater_attendant_name');
            }
            if (Schema::hasColumn('surgery_settlements', 'theater_attendant_share')) {
                $table->dropColumn('theater_attendant_share');
            }
        });
    }
};
