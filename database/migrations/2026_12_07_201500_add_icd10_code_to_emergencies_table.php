<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('emergencies', 'icd10_code')) {
            Schema::table('emergencies', function (Blueprint $table) {
                $table->string('icd10_code', 50)->nullable()->index()->after('diagnosis');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('emergencies', 'icd10_code')) {
            Schema::table('emergencies', function (Blueprint $table) {
                $table->dropIndex(['icd10_code']);
                $table->dropColumn('icd10_code');
            });
        }
    }
};
