<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_returns')) {
            Schema::create('supplier_returns', function (Blueprint $table) {
                $table->id();
                $table->string('return_number')->unique();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->foreignId('purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
                $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
                $table->date('return_date');
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->text('reason')->nullable();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->timestamps();

                $table->index(['supplier_id', 'return_date']);
            });
        }

        if (! Schema::hasTable('supplier_return_items')) {
            Schema::create('supplier_return_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_return_id')->constrained('supplier_returns')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
                $table->foreignId('stock_batch_id')->constrained('stock_batches')->restrictOnDelete();
                $table->integer('qty');
                $table->decimal('unit_cost', 15, 2)->default(0);
                $table->decimal('subtotal', 15, 2)->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_return_items');
        Schema::dropIfExists('supplier_returns');
    }
};
