<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('surgery_settlements')) {
            Schema::create('surgery_settlements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('surgery_id')->constrained('surgeries')->cascadeOnDelete();
                $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('settled_at')->nullable();
                $table->foreignId('surgeon_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->foreignId('anesthesiologist_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->string('surgical_assistant_name')->nullable();
                $table->string('anesthesia_assistant_name')->nullable();
                $table->string('anesthesia_type')->nullable();
                $table->string('start_time')->nullable();
                $table->string('end_time')->nullable();
                $table->integer('total_duration_minutes')->default(0);

                $table->decimal('total_patient_fee', 14, 2)->default(0);
                $table->decimal('total_paid_amount', 14, 2)->default(0);

                $table->decimal('surgeon_share', 14, 2)->default(0);
                $table->decimal('anesthesiologist_share', 14, 2)->default(0);
                $table->decimal('surgical_assistant_share', 14, 2)->default(0);
                $table->decimal('anesthesia_assistant_share', 14, 2)->default(0);
                $table->decimal('or_consumables_cost', 14, 2)->default(0);
                $table->decimal('ward_consumables_cost', 14, 2)->default(0);
                $table->decimal('devices_cost', 14, 2)->default(0);
                $table->decimal('or_fee', 14, 2)->default(0);
                $table->decimal('room_fee', 14, 2)->default(0);
                $table->decimal('hospital_share', 14, 2)->default(0);
                $table->decimal('other_fees', 14, 2)->default(0);

                $table->json('distribution_breakdown')->nullable();
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->string('status', 30)->default('settled');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('surgery_settlements');
    }
};
