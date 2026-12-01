<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('stock_movements')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement("ALTER TABLE stock_movements MODIFY COLUMN `type` VARCHAR(50) NOT NULL DEFAULT 'transfer'");
            } else {
                Schema::table('stock_movements', function (Blueprint $table) {
                    $table->string('type', 50)->change();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('stock_movements')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql') {
                DB::statement("ALTER TABLE stock_movements MODIFY COLUMN `type` ENUM('purchase', 'transfer', 'issue_to_patient', 'return', 'damage', 'opening_balance') NOT NULL");
            }
        }
    }
};
