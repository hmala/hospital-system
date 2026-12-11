<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('hospital_extra_services', 'auto_attach_all')) {
            Schema::table('hospital_extra_services', function (Blueprint $table) {
                $table->boolean('auto_attach_all')->default(false)->after('requires_settlement_split');
            });

            // الحفاظ على السلوك الافتراضي السابق (تخطيط قلب + فتح طبلة) لكل العمليات
            DB::table('hospital_extra_services')
                ->where(function ($q) {
                    $q->where(function ($sub) {
                        $sub->where('category', 'medical')
                            ->where(fn ($s) => $s->where('name', 'like', '%تخطيط%')->orWhere('name', 'like', '%ECG%'));
                    })->orWhere(function ($sub) {
                        $sub->where('name', 'like', '%طبلة%')->orWhere('name', 'like', '%طبله%');
                    });
                })
                ->update(['auto_attach_all' => true]);
        }

        if (! Schema::hasTable('hospital_extra_service_surgical_operation')) {
            Schema::create('hospital_extra_service_surgical_operation', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('hospital_extra_service_id');
                $table->unsignedBigInteger('surgical_operation_id');
                $table->timestamps();

                $table->foreign('hospital_extra_service_id', 'hes_so_srv_fk')
                    ->references('id')->on('hospital_extra_services')->cascadeOnDelete();
                $table->foreign('surgical_operation_id', 'hes_so_op_fk')
                    ->references('id')->on('surgical_operations')->cascadeOnDelete();
                $table->unique(['hospital_extra_service_id', 'surgical_operation_id'], 'hes_so_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hospital_extra_service_surgical_operation');

        if (Schema::hasColumn('hospital_extra_services', 'auto_attach_all')) {
            Schema::table('hospital_extra_services', function (Blueprint $table) {
                $table->dropColumn('auto_attach_all');
            });
        }
    }
};
