<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_discount_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('old_discount_percentage', 6, 2)->default(0);
            $table->decimal('new_discount_percentage', 6, 2)->default(0);
            $table->decimal('old_discount_amount', 15, 2)->default(0);
            $table->decimal('new_discount_amount', 15, 2)->default(0);
            $table->decimal('old_subtotal', 15, 2);
            $table->decimal('new_subtotal', 15, 2);
            $table->decimal('old_order_total', 15, 2);
            $table->decimal('new_order_total', 15, 2);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('limit_price', 15, 2)->nullable();
            $table->decimal('overpayment_amount', 15, 2)->default(0);
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_discount_logs');
    }
};
