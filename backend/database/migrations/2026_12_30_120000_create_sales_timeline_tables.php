<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('shift_date')->index();
            $table->string('status', 20)->default('active')->index(); // active, ended, auto_closed
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->decimal('start_latitude', 10, 7)->nullable();
            $table->decimal('start_longitude', 10, 7)->nullable();
            $table->decimal('end_latitude', 10, 7)->nullable();
            $table->decimal('end_longitude', 10, 7)->nullable();
            $table->decimal('total_distance_km', 8, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'shift_date']);
        });

        Schema::create('sales_timeline_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sales_shift_id')->nullable()->constrained('sales_shifts')->nullOnDelete();
            $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->string('event_type', 40)->index();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_deviation')->default(false);
            $table->timestamp('recorded_at')->index();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'recorded_at']);
            $table->index(['sales_shift_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_timeline_events');
        Schema::dropIfExists('sales_shifts');
    }
};
