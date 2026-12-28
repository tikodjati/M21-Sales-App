<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_number', 40)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('return_type', 20)->default('delivery'); // delivery | billing
            $table->string('resolution', 20)->default('deduct_bill'); // deduct_bill | replace_goods | store_credit | refund
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->decimal('total_return_amount', 15, 2)->default(0);
            $table->string('reason', 120);
            $table->text('notes')->nullable();
            $table->text('admin_note')->nullable();
            $table->text('photo_url')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('return_type');
            $table->index('order_id');
            $table->index('store_id');
            $table->index('user_id');
        });

        Schema::create('order_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_return_id')->constrained('order_returns')->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('unit', 10); // pack | box
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->string('item_condition', 20)->default('damaged'); // damaged | expired | good | missing
            $table->decimal('subtotal', 15, 2);
            $table->timestamps();

            $table->index('order_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_items');
        Schema::dropIfExists('order_returns');
    }
};
