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
        Schema::create('doctor_settlements', function (Blueprint $table) {
            $table->id();
            $table->string('settlement_number', 50)->unique();
            $table->string('staff_type', 50)->default('doctor'); // doctor, surgical_assistant
            $table->unsignedBigInteger('staff_id');
            $table->string('staff_name', 191);
            $table->decimal('total_amount', 12, 2)->default(0.00);
            $table->unsignedInteger('items_count')->default(0);
            $table->string('status', 30)->default('paid'); // draft, paid, cancelled
            $table->foreignId('journal_entry_id')->nullable()->constrained('acc_journal_entries')->nullOnDelete();
            $table->foreignId('cash_box_account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
            $table->foreignId('created_by_id')->constrained('users');
            $table->foreignId('paid_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['staff_type', 'staff_id']);
            $table->index('status');
            $table->index('settlement_number');
        });

        Schema::create('doctor_settlement_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('settlement_id')->constrained('doctor_settlements')->cascadeOnDelete();
            $table->string('service_type', 50); // surgery_surgeon, surgery_anesthesia, surgery_assistant, surgery_anesthesia_assistant, surgery_theater_attendant, clinic_visit, emergency, nicu
            $table->unsignedBigInteger('reference_id'); // surgery_id or doctor_due_id or payment_id
            $table->string('reference_number', 50)->nullable();
            $table->string('patient_name', 191)->nullable();
            $table->date('service_date');
            $table->string('coverage_type', 50)->default('cash'); // cash, health_insurance, moi
            $table->decimal('amount', 12, 2)->default(0.00);
            $table->timestamps();

            $table->index(['service_type', 'reference_id']);
            $table->index('service_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('doctor_settlement_items');
        Schema::dropIfExists('doctor_settlements');
    }
};
