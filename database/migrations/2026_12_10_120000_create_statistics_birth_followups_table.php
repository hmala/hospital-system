<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('statistics_birth_followups')) {
            Schema::create('statistics_birth_followups', function (Blueprint $table) {
                $table->id();
                $table->string('source_type', 30); // observation | surgery
                $table->unsignedBigInteger('source_id');
                $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
                $table->string('contact_status', 30)->default('pending'); // pending | contacted | no_answer
                $table->string('contact_phone_used', 60)->nullable();
                $table->timestamp('contacted_at')->nullable();
                $table->foreignId('contacted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['source_type', 'source_id'], 'stats_birth_followups_source_unique');
                $table->index('contact_status', 'stats_birth_followups_status_idx');
            });
        }

        $permission = Permission::firstOrCreate(['name' => 'view statistics births', 'guard_name' => 'web']);
        foreach (['statistics_staff', 'admin', 'admin-hsop', 'hospital_admin', 'super_admin'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('statistics_birth_followups');
    }
};
