<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('hospital_extra_services', 'requires_settlement_split')) {
            Schema::table('hospital_extra_services', function (Blueprint $table) {
                $table->boolean('requires_settlement_split')->default(false)->after('available_in_surgery');
            });

            DB::table('hospital_extra_services')
                ->where(function ($q) {
                    $q->whereRaw('LOWER(name) = ?', ['pca'])
                        ->orWhere('name', 'like', '%انعاش طفل%')
                        ->orWhere('name', 'like', '%إنعاش طفل%');
                })
                ->update(['requires_settlement_split' => true]);
        }

        if (! Schema::hasColumn('surgery_settlements', 'surgery_extra_service_id')) {
            Schema::table('surgery_settlements', function (Blueprint $table) {
                $table->foreignId('surgery_extra_service_id')
                    ->nullable()
                    ->after('additional_operation_id')
                    ->constrained('surgery_extra_services')
                    ->nullOnDelete();
                $table->unique('surgery_extra_service_id', 'surgery_settlements_extra_service_unique');
            });
        }

        if (! Schema::hasColumn('nicu_delivery_observations', 'pediatric_doctor_id')) {
            Schema::table('nicu_delivery_observations', function (Blueprint $table) {
                $table->foreignId('pediatric_doctor_id')
                    ->nullable()
                    ->after('nicu_doctor_id')
                    ->constrained('doctors')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nicu_delivery_observations', 'pediatric_doctor_id')) {
            Schema::table('nicu_delivery_observations', function (Blueprint $table) {
                $table->dropForeign(['pediatric_doctor_id']);
                $table->dropColumn('pediatric_doctor_id');
            });
        }

        if (Schema::hasColumn('surgery_settlements', 'surgery_extra_service_id')) {
            Schema::table('surgery_settlements', function (Blueprint $table) {
                $table->dropUnique('surgery_settlements_extra_service_unique');
                $table->dropForeign(['surgery_extra_service_id']);
                $table->dropColumn('surgery_extra_service_id');
            });
        }

        if (Schema::hasColumn('hospital_extra_services', 'requires_settlement_split')) {
            Schema::table('hospital_extra_services', function (Blueprint $table) {
                $table->dropColumn('requires_settlement_split');
            });
        }
    }
};
