<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CleanOperationalDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:clean-operational-data {--force : Force the operation to run without confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Safely cleans all operational and transactional tables (visits, appointments, payments, lab/rad results, emergencies, surgeries) while preserving static core data';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        if (! $this->option('force') && ! $this->confirm('هل أنت متأكد من رغبتك في تصفير كافة الجداول التشغيلية والتجريبية؟')) {
            $this->warn('تم إلغاء العملية.');

            return 0;
        }

        $this->info('بدء التصفير الآمن للجداول التشغيلية...');

        $tablesToTruncate = [
            // 1. الزيارات والمواعيد والطلبات
            'visits',
            'appointments',
            'requests',

            // 2. الحسابات والمالية والكاشير
            'financial_transactions',
            'consultation_revenues',
            'payments',
            'doctor_financial_accounts',
            'doctor_dues',

            // 3. نتائج التحاليل والأشعة
            'lab_results',
            'lab_result_sub_results',
            'lab_test_results',
            'radiology_requests',
            'radiology_results',
            'user_lab_test_stats',

            // 4. الوصفات وصرف الصيدلية
            'prescriptions',
            'prescription_items',
            'prescribed_medications',
            'pharmacy_sales',
            'pharmacy_sale_items',

            // 5. قسم الطوارئ
            'emergencies',
            'emergency_emergency_service',
            'emergency_lab_requests',
            'emergency_lab_request_tests',
            'emergency_radiology_requests',
            'emergency_radiology_request_types',
            'emergency_treatments',
            'emergency_vital_signs',
            'emergency_patients',

            // 6. العمليات الجراحية والرقود والمحطات
            'surgeries',
            'surgery_additional_operations',
            'surgery_inquiries',
            'surgery_lab_tests',
            'surgery_medical_device',
            'surgery_radiology_tests',
            'surgery_treatments',
            'surgery_type_changes',
            'anesthesia_stations',
            'surgeon_stations',
            'resident_stations',
            'resident_station_readings',
            'resident_station_follow_ups',
            'operating_rooms_stations',
            'operation_theater_stations',
            'recovery_stations',
            'inquiry_reception_stations',
            'nursing_stations',
            'bed_reservations',
            'incubator_reservations',
            'blood_bank_requests',

            // 7. الإشعارات والمهام وسجلات الطوابير
            'notifications',
            'jobs',
            'failed_jobs',

            // 8. المحاسبة والتسويات والضمان
            'acc_journal_entries',
            'acc_journal_entry_lines',
            'acc_clearing_sync_items',
            'acc_audit_logs',
            'surgery_settlements',
            'doctor_settlements',
            'doctor_settlement_items',
            'insurance_claim_batches',
            'payment_void_logs',

            // 9. العناية المركزة (ICU) والخدج (NICU) والعيون (Eye) التشغيلية
            'icu_admissions',
            'icu_care_schedules',
            'icu_fluid_balances',
            'icu_medical_orders',
            'icu_vital_signs',
            'nicu_attachments',
            'nicu_care_schedules',
            'nicu_consultations',
            'nicu_custom_medicines',
            'nicu_delivery_observation_babies',
            'nicu_delivery_observations',
            'nicu_doctor_notes',
            'nicu_extra_services',
            'nicu_medical_orders',
            'nicu_medication_administrations',
            'nicu_payments',
            'nicu_service_logs',
            'nicu_vitals',
            'eye_appointments',
            'eye_examinations',
            'eye_investigations',
            'eye_invoice_items',
            'eye_invoices',
            'eye_store_movements',
            'eye_surgeries',

            // 10. تفاصيل العمليات والزيارات الإضافية
            'surgery_extra_services',
            'surgery_consultations',
            'surgery_documents',
            'visit_extra_services',
            'resident_station_reading_drains',
            'inpatient_room_surveys',
            'patient_documents',

            // 11. حركات المخزن والمشتريات وسجل الأنشطة
            'stock_movements',
            'stock_transfer_requests',
            'purchases',
            'purchase_items',
            'user_activities',
        ];

        Schema::disableForeignKeyConstraints();

        $cleanedCount = 0;
        foreach ($tablesToTruncate as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->truncate();
                $cleanedCount++;
                $this->line(" <fg=green>✔</> تم تصفير الجدول: {$table}");
            } else {
                $this->line(" <fg=yellow>⚠</> الجدول غير موجود (تجاوز): {$table}");
            }
        }

        Schema::enableForeignKeyConstraints();

        $this->newLine();
        $this->info("✅ اكتمل التصفير الآمن بنجاح لـ {$cleanedCount} جدولاً تشغيلياً.");
        $this->info('🛡️ تم الحفاظ الكامل على الجداول الأساسية: المستخدمين، الأدوار، الصلاحيات، المستشفيات، العيادات، الأطباء، أدلة الفحوصات والأسعار، والأدوية، والمرضى.');

        return 0;
    }
}
