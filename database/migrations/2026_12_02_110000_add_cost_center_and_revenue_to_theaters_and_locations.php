<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('operation_theaters')) {
            Schema::table('operation_theaters', function (Blueprint $table) {
                if (! Schema::hasColumn('operation_theaters', 'cost_center_id')) {
                    $table->foreignId('cost_center_id')
                        ->nullable()
                        ->after('is_active')
                        ->constrained('acc_cost_centers')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('operation_theaters', 'revenue_account_id')) {
                    $table->foreignId('revenue_account_id')
                        ->nullable()
                        ->after('cost_center_id')
                        ->constrained('acc_accounts')
                        ->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('locations')) {
            Schema::table('locations', function (Blueprint $table) {
                if (! Schema::hasColumn('locations', 'cost_center_id')) {
                    $table->foreignId('cost_center_id')
                        ->nullable()
                        ->after('custodian_id')
                        ->constrained('acc_cost_centers')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('locations', 'revenue_account_id')) {
                    $table->foreignId('revenue_account_id')
                        ->nullable()
                        ->after('cost_center_id')
                        ->constrained('acc_accounts')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('operation_theaters')) {
            Schema::table('operation_theaters', function (Blueprint $table) {
                if (Schema::hasColumn('operation_theaters', 'revenue_account_id')) {
                    $table->dropConstrainedForeignId('revenue_account_id');
                }
                if (Schema::hasColumn('operation_theaters', 'cost_center_id')) {
                    $table->dropConstrainedForeignId('cost_center_id');
                }
            });
        }

        if (Schema::hasTable('locations')) {
            Schema::table('locations', function (Blueprint $table) {
                if (Schema::hasColumn('locations', 'revenue_account_id')) {
                    $table->dropConstrainedForeignId('revenue_account_id');
                }
            });
        }
    }
};
