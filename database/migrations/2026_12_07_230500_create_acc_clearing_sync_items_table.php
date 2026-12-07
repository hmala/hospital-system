<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_clearing_sync_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->default(1)->index();
            $table->foreignId('journal_entry_id')->constrained('acc_journal_entries')->cascadeOnDelete();
            $table->unsignedBigInteger('payment_id')->index();
            $table->foreignId('account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('acc_cost_centers')->nullOnDelete();
            $table->unsignedBigInteger('doctor_id')->nullable()->index();
            $table->decimal('amount', 15, 2);
            $table->timestamps();

            $table->index(['payment_id', 'account_id'], 'acc_sync_payment_account_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_clearing_sync_items');
    }
};
