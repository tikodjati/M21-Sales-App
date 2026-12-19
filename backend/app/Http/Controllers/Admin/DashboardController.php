<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;

class DashboardController extends Controller
{
    public function index()
    {
        $allOrders = Order::with(['store', 'user', 'payment', 'items'])
            ->latest()
            ->get();

        $activeOrders = $allOrders->where('order_status', '!=', 'cancelled');

        $totalOmzet = $activeOrders->sum('total_amount');
        $todayOrdersCount = $activeOrders
            ->filter(fn ($o) => $o->created_at && $o->created_at->isToday())
            ->count();

        $overdueOrders = $activeOrders->filter(fn ($o) => $this->isOrderOverdue($o));
        $overdueTotal = $overdueOrders->sum(fn ($o) => $this->remainingAmount($o));

        $activeTempoOrders = $activeOrders->filter(function ($o) {
            $p = $o->payment;
            return $p && $p->payment_status !== 'paid' && !$this->isOrderOverdue($o) && $p->payment_method === 'tempo';
        });
        $activeTempoTotal = $activeTempoOrders->sum(fn ($o) => $this->remainingAmount($o));

        $pendingTransferCount = $activeOrders->filter(function ($o) {
            $p = $o->payment;
            return $p && $p->payment_method === 'transfer' && $p->payment_status !== 'paid';
        })->count();

        $pendingDiscountCount = $activeOrders->filter(function ($o) {
            return $o->items->contains(fn ($item) => $item->is_discount_requested && (float) $item->discount_percentage <= 0);
        })->count();

        $stats = [
            'total_omzet' => $totalOmzet,
            'today_orders' => $todayOrdersCount,
            'total_orders' => $activeOrders->count(),
            'overdue_count' => $overdueOrders->count(),
            'overdue_total' => $overdueTotal,
            'tempo_count' => $activeTempoOrders->count(),
            'tempo_total' => $activeTempoTotal,
            'pending_transfer' => $pendingTransferCount,
            'pending_discount' => $pendingDiscountCount,
            'active_products' => Product::where('is_active', true)->count(),
            'total_products' => Product::count(),
            'total_stores' => Store::count(),
            'active_sales' => User::where('role', 'sales')->where('status', 'active')->count(),
        ];

        $recentOrders = $allOrders->take(8);
        $urgentOverdue = $overdueOrders->take(6);

        return view('admin.dashboard', compact('stats', 'recentOrders', 'urgentOverdue'));
    }

    private function isOrderOverdue(Order $order): bool
    {
        $payment = $order->payment;
        if (!$payment || $payment->payment_status === 'paid') {
            return false;
        }
        if ($payment->payment_status === 'overdue') {
            return true;
        }
        return $payment->payment_method === 'tempo'
            && $payment->due_date
            && now()->startOfDay()->greaterThan($payment->due_date);
    }

    private function remainingAmount(Order $order): float
    {
        $payment = $order->payment;
        $total = (float) $order->total_amount;
        if (!$payment) {
            return $total;
        }
        if ($payment->payment_status === 'paid') {
            return 0.0;
        }
        $paid = min($total, max(0.0, (float) ($payment->paid_amount ?? 0)));
        return max(0.0, $total - $paid);
    }
}
