<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('surgery_additional_operations')) {
            Schema::table('surgery_additional_operations', function (Blueprint $table) {
                if (! Schema::hasColumn('surgery_additional_operations', 'payment_status')) {
                    $table->string('payment_status', 20)->default('pending')->after('copay_percentage');
                }
                if (! Schema::hasColumn('surgery_additional_operations', 'paid_amount')) {
                    $table->decimal('paid_amount', 14, 2)->default(0)->after('payment_status');
                }
                if (! Schema::hasColumn('surgery_additional_operations', 'payment_id')) {
                    $table->unsignedBigInteger('payment_id')->nullable()->after('paid_amount');
                }
            });
        }

        if (Schema::hasTable('surgery_settlements')) {
            Schema::table('surgery_settlements', function (Blueprint $table) {
                if (! Schema::hasColumn('surgery_settlements', 'additional_operation_id')) {
                    $table->foreignId('additional_operation_id')
                        ->nullable()
                        ->after('surgery_id')
                        ->constrained('surgery_additional_operations')
                        ->cascadeOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('surgery_settlements') && Schema::hasColumn('surgery_settlements', 'additional_operation_id')) {
            Schema::table('surgery_settlements', function (Blueprint $table) {
                $table->dropConstrainedForeignId('additional_operation_id');
            });
        }

        if (Schema::hasTable('surgery_additional_operations')) {
            Schema::table('surgery_additional_operations', function (Blueprint $table) {
                $cols = array_filter(['payment_status', 'paid_amount', 'payment_id'], fn ($c) => Schema::hasColumn('surgery_additional_operations', $c));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
