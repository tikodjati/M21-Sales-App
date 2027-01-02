<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $allOrders = Order::with(['store', 'user', 'payment', 'items', 'returns'])
            ->latest()
            ->get();

        $activeOrders = $allOrders->where('order_status', '!=', 'cancelled');

        $grossOmzet = (float) $activeOrders->sum('total_amount');
        $approvedReturnsTotal = (float) $activeOrders->sum(fn (Order $o) => $o->approvedFinancialReturnTotal());
        $totalOmzet = max(0.0, round($grossOmzet - $approvedReturnsTotal, 2));

        $todayWib = now('Asia/Jakarta');
        $todayOrdersCount = $activeOrders
            ->filter(fn ($o) => $o->created_at && $o->created_at->copy()->timezone('Asia/Jakarta')->isSameDay($todayWib))
            ->count();

        $overdueOrders = $activeOrders->filter(fn (Order $o) => $o->isOverdue());
        $overdueTotal = (float) $overdueOrders->sum(fn (Order $o) => $o->remainingAmount());

        $activeTempoOrders = $activeOrders->filter(function (Order $o) {
            $p = $o->payment;
            return $p
                && $p->payment_status !== 'paid'
                && !$o->isOverdue()
                && $p->payment_method === 'tempo'
                && $o->remainingAmount() > 0.01;
        });
        $activeTempoTotal = (float) $activeTempoOrders->sum(fn (Order $o) => $o->remainingAmount());

        $pendingTransferCount = $activeOrders->filter(function (Order $o) {
            $p = $o->payment;
            return $p
                && $p->payment_method === 'transfer'
                && $p->payment_status !== 'paid'
                && $o->remainingAmount() > 0.01;
        })->count();

        $pendingDiscountCount = $activeOrders->filter(function (Order $o) {
            return $o->items->contains(fn ($item) => $item->is_discount_requested && (float) $item->discount_percentage <= 0);
        })->count();

        $meta = DB::selectOne("
            SELECT
                (SELECT COUNT(*) FROM products WHERE is_active = true) AS active_products,
                (SELECT COUNT(*) FROM products) AS total_products,
                (SELECT COUNT(*) FROM stores) AS total_stores,
                (SELECT COUNT(*) FROM users WHERE role = 'sales' AND status = 'active') AS active_sales,
                (SELECT COUNT(*) FROM order_returns WHERE status = 'pending') AS pending_returns,
                (SELECT COUNT(*) FROM order_returns WHERE status = 'approved') AS approved_returns_count,
                (SELECT COUNT(*) FROM payment_settlements WHERE status = 'pending') AS pending_settlements
        ");

        $stats = [
            'gross_omzet' => $grossOmzet,
            'approved_returns_total' => $approvedReturnsTotal,
            'approved_returns_count' => (int) ($meta->approved_returns_count ?? 0),
            'pending_returns' => (int) ($meta->pending_returns ?? 0),
            'pending_settlements' => (int) ($meta->pending_settlements ?? 0),
            'total_omzet' => $totalOmzet,
            'today_orders' => $todayOrdersCount,
            'total_orders' => $activeOrders->count(),
            'overdue_count' => $overdueOrders->count(),
            'overdue_total' => $overdueTotal,
            'tempo_count' => $activeTempoOrders->count(),
            'tempo_total' => $activeTempoTotal,
            'pending_transfer' => $pendingTransferCount,
            'pending_discount' => $pendingDiscountCount,
            'active_products' => (int) ($meta->active_products ?? 0),
            'total_products' => (int) ($meta->total_products ?? 0),
            'total_stores' => (int) ($meta->total_stores ?? 0),
            'active_sales' => (int) ($meta->active_sales ?? 0),
        ];

        $recentOrders = $allOrders->take(8);
        $urgentOverdue = $overdueOrders->take(6);

        return view('admin.dashboard', compact('stats', 'recentOrders', 'urgentOverdue'));
    }
}
