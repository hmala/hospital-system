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
        // 1. إضافة تسعيرة قوى الأمن الداخلي ونسبة الاستقطاع الثابتة لجدول خدمات الخدج nicu_services
        if (Schema::hasTable('nicu_services')) {
            Schema::table('nicu_services', function (Blueprint $table) {
                if (! Schema::hasColumn('nicu_services', 'moi_price')) {
                    $table->decimal('moi_price', 12, 2)->default(0)->after('hi_price')->comment('تسعيرة قوى الأمن الداخلي المعتمدة');
                }
                if (! Schema::hasColumn('nicu_services', 'is_moi_active')) {
                    $table->boolean('is_moi_active')->default(true)->after('moi_price')->comment('هل الباقة مشمولة بضمان قوى الأمن الداخلي');
                }
                if (! Schema::hasColumn('nicu_services', 'fixed_copay_percentage')) {
                    $table->decimal('fixed_copay_percentage', 5, 2)->nullable()->after('is_moi_active')->comment('نسبة استقطاع ثابتة اختيارية للضمان الصحي');
                }
            });
        }

        // 2. تحديث جدول حجوزات الخدج incubator_reservations بنسب قوى الأمن والتخريج الطبي الثنائي
        if (Schema::hasTable('incubator_reservations')) {
            Schema::table('incubator_reservations', function (Blueprint $table) {
                if (! Schema::hasColumn('incubator_reservations', 'moi_copay_percentage')) {
                    $table->decimal('moi_copay_percentage', 5, 2)->default(0)->after('insurance_type')->comment('نسبة تحمل المريض لقوى الأمن الداخلي: 0 أو 15');
                }
                if (! Schema::hasColumn('incubator_reservations', 'custom_copay_percentage')) {
                    $table->decimal('custom_copay_percentage', 5, 2)->nullable()->after('moi_copay_percentage')->comment('نسبة استقطاع مخصصة لحجز الخديج');
                }
                if (! Schema::hasColumn('incubator_reservations', 'medical_discharged_at')) {
                    $table->dateTime('medical_discharged_at')->nullable()->after('discharge_time')->comment('وقت وتاريخ الإذن الطبي بالخروج وتفريغ الحاضنة');
                }
                if (! Schema::hasColumn('incubator_reservations', 'medical_discharged_by')) {
                    $table->foreignId('medical_discharged_by')->nullable()->constrained('users')->nullOnDelete()->after('medical_discharged_at');
                }
                if (! Schema::hasColumn('incubator_reservations', 'medical_discharge_notes')) {
                    $table->text('medical_discharge_notes')->nullable()->after('medical_discharged_by')->comment('ملاحظات وتوصيات الإذن الطبي بالخروج');
                }
                if (! Schema::hasColumn('incubator_reservations', 'final_discharged_at')) {
                    $table->dateTime('final_discharged_at')->nullable()->after('medical_discharge_notes')->comment('وقت وتاريخ براءة الذمة والتخريج النهائي من الكاشير');
                }
                if (! Schema::hasColumn('incubator_reservations', 'final_discharged_by')) {
                    $table->foreignId('final_discharged_by')->nullable()->constrained('users')->nullOnDelete()->after('final_discharged_at');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('nicu_services')) {
            Schema::table('nicu_services', function (Blueprint $table) {
                $cols = array_filter(['moi_price', 'is_moi_active', 'fixed_copay_percentage'], fn ($c) => Schema::hasColumn('nicu_services', $c));
                if (! empty($cols)) {
                    $table->dropColumn(array_values($cols));
                }
            });
        }

        if (Schema::hasTable('incubator_reservations')) {
            Schema::table('incubator_reservations', function (Blueprint $table) {
                if (Schema::hasColumn('incubator_reservations', 'medical_discharged_by')) {
                    $table->dropForeign(['medical_discharged_by']);
                }
                if (Schema::hasColumn('incubator_reservations', 'final_discharged_by')) {
                    $table->dropForeign(['final_discharged_by']);
                }
                $cols = array_filter([
                    'moi_copay_percentage',
                    'custom_copay_percentage',
                    'medical_discharged_at',
                    'medical_discharged_by',
                    'medical_discharge_notes',
                    'final_discharged_at',
                    'final_discharged_by',
                ], fn ($c) => Schema::hasColumn('incubator_reservations', $c));
                if (! empty($cols)) {
                    $table->dropColumn(array_values($cols));
                }
            });
        }
    }
};
