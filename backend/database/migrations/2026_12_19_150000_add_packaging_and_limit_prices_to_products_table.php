<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('packs_per_box')->nullable()->after('description');
            $table->unsignedInteger('pcs_per_box')->nullable()->after('packs_per_box');
            $table->string('pcs_unit_label', 20)->nullable()->after('pcs_per_box');
            $table->decimal('limit_price_pack', 15, 2)->nullable()->after('price_pack');
            $table->decimal('limit_price_box', 15, 2)->nullable()->after('price_box');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'packs_per_box',
                'pcs_per_box',
                'pcs_unit_label',
                'limit_price_pack',
                'limit_price_box',
            ]);
        });
    }
};
