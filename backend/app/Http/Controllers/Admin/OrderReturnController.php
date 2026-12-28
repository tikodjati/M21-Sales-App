<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderReturn;
use App\Services\OrderReturnService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderReturnController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->query('status', 'all');
        $returnType = (string) $request->query('return_type', 'all');
        $resolution = (string) $request->query('resolution', 'all');
        $search = trim((string) $request->query('q', ''));

        $query = OrderReturn::with(['order', 'store', 'user', 'approver', 'items.product'])
            ->latest();

        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        } else {
            $status = 'all';
        }

        if (in_array($returnType, ['delivery', 'billing'], true)) {
            $query->where('return_type', $returnType);
        } else {
            $returnType = 'all';
        }

        if (in_array($resolution, array_keys(OrderReturn::RESOLUTIONS), true)) {
            $query->where('resolution', $resolution);
        } else {
            $resolution = 'all';
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($pattern) {
                $q->whereRaw('LOWER(return_number) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(reason) LIKE ?', [$pattern])
                    ->orWhereHas('order', fn ($oq) => $oq->whereRaw('LOWER(order_number) LIKE ?', [$pattern]))
                    ->orWhereHas('store', fn ($sq) => $sq->whereRaw('LOWER(store_name) LIKE ?', [$pattern]));
            });
        }

        $returns = $query->paginate(15)->withQueryString();

        $summary = [
            'pending_count' => OrderReturn::where('status', 'pending')->count(),
            'approved_count' => OrderReturn::where('status', 'approved')->count(),
            'approved_total' => (float) OrderReturn::where('status', 'approved')->sum('total_return_amount'),
            'deduct_bill_total' => (float) OrderReturn::where('status', 'approved')->where('resolution', 'deduct_bill')->sum('total_return_amount'),
            'refund_total' => (float) OrderReturn::where('status', 'approved')->whereIn('resolution', ['refund_cash', 'refund_transfer'])->sum('total_return_amount'),
            'rejected_count' => OrderReturn::where('status', 'rejected')->count(),
        ];

        return view('admin.returns.index', compact(
            'returns',
            'summary',
            'status',
            'returnType',
            'resolution',
            'search'
        ));
    }

    public function show(OrderReturn $orderReturn)
    {
        $orderReturn->load([
            'order.payment',
            'order.returns',
            'order.user',
            'store',
            'user',
            'approver',
            'items.product',
        ]);

        return view('admin.returns.show', compact('orderReturn'));
    }

    public function approve(Request $request, OrderReturn $orderReturn, OrderReturnService $service)
    {
        $validated = $request->validate([
            'admin_note' => 'nullable|string|max:500',
        ]);

        try {
            $service->approveReturn($orderReturn, $request->user(), $validated['admin_note'] ?? null);
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?: 'Gagal menyetujui pengajuan retur.';
            return back()->with('error', $firstMessage);
        }

        return back()->with('success', 'Retur #' . $orderReturn->return_number . ' berhasil disetujui.');
    }

    public function reject(Request $request, OrderReturn $orderReturn, OrderReturnService $service)
    {
        $validated = $request->validate([
            'admin_note' => 'required|string|max:500',
        ], [
            'admin_note.required' => 'Alasan penolakan wajib diisi agar sales mengetahui penyebabnya.',
        ]);

        try {
            $service->rejectReturn($orderReturn, $request->user(), $validated['admin_note']);
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?: 'Gagal menolak pengajuan retur.';
            return back()->with('error', $firstMessage);
        }

        return back()->with('success', 'Retur #' . $orderReturn->return_number . ' telah ditolak.');
    }
}
