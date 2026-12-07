<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_revenue_mappings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->default(1)->index();
            $table->string('module', 40)->index();
            $table->string('scope_type', 30); // module_default | category | service_item
            $table->string('scope_key', 191);
            $table->string('scope_label', 255)->nullable();
            $table->foreignId('account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained('acc_cost_centers')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'module', 'scope_type', 'scope_key'], 'acc_rev_map_unique_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_revenue_mappings');
    }
};
