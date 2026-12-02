<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hospital_extra_services') && ! Schema::hasColumn('hospital_extra_services', 'available_in_surgery')) {
            Schema::table('hospital_extra_services', function (Blueprint $table) {
                $table->boolean('available_in_surgery')->default(false)->after('is_active');
            });
        }

        if (Schema::hasTable('surgery_extra_services') && ! Schema::hasColumn('surgery_extra_services', 'added_from')) {
            Schema::table('surgery_extra_services', function (Blueprint $table) {
                $table->string('added_from', 20)->nullable()->after('payment_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hospital_extra_services') && Schema::hasColumn('hospital_extra_services', 'available_in_surgery')) {
            Schema::table('hospital_extra_services', function (Blueprint $table) {
                $table->dropColumn('available_in_surgery');
            });
        }

        if (Schema::hasTable('surgery_extra_services') && Schema::hasColumn('surgery_extra_services', 'added_from')) {
            Schema::table('surgery_extra_services', function (Blueprint $table) {
                $table->dropColumn('added_from');
            });
        }
    }
};
