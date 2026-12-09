<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `surgery_lab_tests` MODIFY COLUMN `payment_status` ENUM('pending', 'paid', 'cancelled', 'pending_refund', 'refunded') NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("UPDATE `surgery_lab_tests` SET `payment_status` = 'cancelled' WHERE `payment_status` IN ('pending_refund', 'refunded')");
            DB::statement("ALTER TABLE `surgery_lab_tests` MODIFY COLUMN `payment_status` ENUM('pending', 'paid', 'cancelled') NOT NULL DEFAULT 'pending'");
        }
    }
};
