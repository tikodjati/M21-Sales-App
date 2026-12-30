<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Services\OrderReturnService;
use App\Services\SalesTimelineService;
use Illuminate\Http\Request;

class OrderReturnController extends Controller
{
    public function index(Request $request)
    {
        $currentUser = $request->user();

        $query = OrderReturn::with([
            'order:id,order_number,user_id',
            'store:id,store_name',
            'user:id,name',
            'approver:id,name',
            'items.product:id,product_name',
        ])->latest();

        if ($currentUser->isSales()) {
            $query->where(function ($q) use ($currentUser) {
                $q->where('user_id', $currentUser->id)
                    ->orWhereHas('order', fn ($oq) => $oq->where('user_id', $currentUser->id));
            });
        }

        $status = (string) $request->query('status', '');
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        $returnType = (string) $request->query('return_type', '');
        if (in_array($returnType, ['delivery', 'billing'], true)) {
            $query->where('return_type', $returnType);
        }

        if ($request->filled('order_id')) {
            $query->where('order_id', (int) $request->query('order_id'));
        }

        $returns = $query->get()->map(fn (OrderReturn $ret) => $this->formatReturn($ret));

        return response()->json([
            'data' => $returns,
        ]);
    }

    public function store(Request $request, OrderReturnService $service)
    {
        $currentUser = $request->user();

        if (is_string($request->items)) {
            $decoded = json_decode($request->items, true);
            if (is_array($decoded)) {
                $request->merge(['items' => $decoded]);
            }
        }

        if ($request->has('adjustment_amount') && $request->input('adjustment_amount') === '') {
            $request->merge(['adjustment_amount' => null]);
        }

        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'return_type' => 'required|in:delivery,billing',
            'resolution' => 'required|in:deduct_bill,replace_goods,refund_cash,refund_transfer',
            'reason' => 'required|string|max:120',
            'notes' => 'nullable|string|max:1000',
            'adjustment_amount' => 'nullable|numeric|min:1',
            'items' => 'nullable|array',
            'items.*.order_item_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.item_condition' => 'nullable|in:damaged,expired,good,missing',
            'photo' => 'nullable|image|max:5120',
        ]);

        $order = Order::findOrFail((int) $validated['order_id']);

        if ((int) $order->user_id !== (int) $currentUser->id && !$currentUser->isAdmin()) {
            return response()->json([
                'message' => 'Anda tidak memiliki hak untuk mengajukan retur pada pesanan milik sales lain.',
            ], 403);
        }

        $orderReturn = $service->createReturn(
            $order,
            $currentUser,
            $validated,
            $request->file('photo'),
            false
        );

        $store = $order->store;
        app(SalesTimelineService::class)->recordEvent(
            user: $currentUser,
            eventType: 'return',
            title: 'Retur #' . $orderReturn->return_number,
            description: ($store?->store_name ?? 'Toko') . ' - ' . $orderReturn->reason,
            storeId: $order->store_id,
            amount: (float) $orderReturn->total_return_amount,
            latitude: $store?->latitude !== null ? (float) $store->latitude : null,
            longitude: $store?->longitude !== null ? (float) $store->longitude : null,
            meta: ['return_id' => $orderReturn->id, 'return_type' => $orderReturn->return_type],
        );

        return response()->json([
            'message' => 'Pengajuan retur #' . $orderReturn->return_number . ' berhasil dikirim dan menunggu persetujuan Admin.',
            'data' => $this->formatReturn($orderReturn),
        ], 201);
    }

    private function formatReturn(OrderReturn $ret): array
    {
        return [
            'id' => $ret->id,
            'return_number' => $ret->return_number,
            'order_id' => $ret->order_id,
            'order_number' => $ret->order?->order_number ?? '-',
            'store_id' => $ret->store_id,
            'store_name' => $ret->store?->store_name ?? 'Toko',
            'user_id' => $ret->user_id,
            'submitted_by' => $ret->user?->name ?? 'Sales',
            'return_type' => $ret->return_type,
            'return_type_label' => $ret->returnTypeLabel(),
            'resolution' => $ret->resolution,
            'resolution_label' => $ret->resolutionLabel(),
            'status' => $ret->status,
            'status_label' => $ret->statusLabel(),
            'total_return_amount' => (float) $ret->total_return_amount,
            'reason' => $ret->reason,
            'notes' => $ret->notes,
            'admin_note' => $ret->admin_note,
            'photo_url' => $ret->resolvedPhotoUrl(),
            'approved_by_name' => $ret->approver?->name,
            'approved_at' => $ret->approved_at?->toISOString(),
            'created_at' => $ret->created_at?->toISOString(),
            'items' => $ret->items->map(fn ($item) => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                'product_id' => $item->product_id,
                'product_name' => $item->product?->product_name ?? 'Produk',
                'unit' => $item->unit,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'item_condition' => $item->item_condition,
                'condition_label' => $item->conditionLabel(),
                'subtotal' => (float) $item->subtotal,
            ])->values()->all(),
        ];
    }
}
