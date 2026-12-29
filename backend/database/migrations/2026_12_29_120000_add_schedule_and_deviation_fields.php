<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            if (!Schema::hasColumn('stores', 'store_code')) {
                $table->string('store_code', 40)->nullable()->unique()->after('user_id');
            }
            if (!Schema::hasColumn('stores', 'district')) {
                $table->string('district', 120)->nullable()->index()->after('address');
            }
            if (!Schema::hasColumn('stores', 'maps_url')) {
                $table->text('maps_url')->nullable()->after('longitude');
            }
            if (!Schema::hasColumn('stores', 'visit_schedule')) {
                $table->string('visit_schedule', 32)->nullable()->index()->after('maps_url');
            }

            $table->string('phone_number')->nullable()->change();
            $table->decimal('latitude', 10, 7)->nullable()->change();
            $table->decimal('longitude', 10, 7)->nullable()->change();
        });

        Schema::table('visits', function (Blueprint $table) {
            if (!Schema::hasColumn('visits', 'is_deviation')) {
                $table->boolean('is_deviation')->default(false)->index()->after('status');
            }
            if (!Schema::hasColumn('visits', 'deviation_reason')) {
                $table->string('deviation_reason', 255)->nullable()->after('is_deviation');
            }
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            if (Schema::hasColumn('visits', 'deviation_reason')) {
                $table->dropColumn('deviation_reason');
            }
            if (Schema::hasColumn('visits', 'is_deviation')) {
                $table->dropColumn('is_deviation');
            }
        });

        Schema::table('stores', function (Blueprint $table) {
            if (Schema::hasColumn('stores', 'visit_schedule')) {
                $table->dropColumn('visit_schedule');
            }
            if (Schema::hasColumn('stores', 'maps_url')) {
                $table->dropColumn('maps_url');
            }
            if (Schema::hasColumn('stores', 'district')) {
                $table->dropColumn('district');
            }
            if (Schema::hasColumn('stores', 'store_code')) {
                $table->dropColumn('store_code');
            }
        });
    }
};
