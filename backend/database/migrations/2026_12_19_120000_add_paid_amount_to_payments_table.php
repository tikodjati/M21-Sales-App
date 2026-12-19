<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (!Schema::hasColumn('payments', 'paid_amount')) {
                $table->decimal('paid_amount', 15, 2)->default(0)->after('payment_status');
            }
        });

        // Sinkronkan tagihan yang sudah lunas sebelumnya agar paid_amount sama dengan total order.
        DB::statement("
            UPDATE payments
            SET paid_amount = COALESCE((SELECT orders.total_amount FROM orders WHERE orders.id = payments.order_id), 0)
            WHERE payment_status = 'paid' AND paid_amount = 0
        ");
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'paid_amount')) {
                $table->dropColumn('paid_amount');
            }
        });
    }
};
