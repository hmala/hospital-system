<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('operative_report_templates')) {
            Schema::create('operative_report_templates', function (Blueprint $table) {
                $table->id();
                $table->string('title_en');
                $table->string('title_ar')->nullable();
                $table->mediumText('body');
                $table->foreignId('surgical_operation_id')
                    ->nullable()
                    ->constrained('surgical_operations')
                    ->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('operative_report_templates');
    }
};
