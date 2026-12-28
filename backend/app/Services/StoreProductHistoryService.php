<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\OrderReturnItem;
use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StoreProductHistoryService
{
    public const PERIODS = [
        'all' => 'Semua Waktu',
        '30d' => '30 Hari Terakhir',
        '90d' => '90 Hari Terakhir',
    ];

    /**
     * Menghitung ringkasan produk yang pernah dibeli oleh sebuah toko
     * langsung dari transaksi aktif (non-cancelled) dan retur yang disetujui.
     *
     * @return array{
     *     period: string,
     *     summary: array{
     *         total_orders: int,
     *         unique_products: int,
     *         total_units: int,
     *         total_returned_units: int,
     *         total_spent: float,
     *         last_order_at: ?string
     *     },
     *     products: array<int, array<string, mixed>>,
     *     recent_transactions: array<int, array<string, mixed>>
     * }
     */
    public function getForStore(Store $store, string $period = 'all', string $search = ''): array
    {
        $normalizedPeriod = array_key_exists($period, self::PERIODS) ? $period : 'all';
        $cutoff = match ($normalizedPeriod) {
            '30d' => now()->subDays(30)->startOfDay(),
            '90d' => now()->subDays(90)->startOfDay(),
            default => null,
        };

        $itemsQuery = OrderItem::query()
            ->with([
                'order:id,order_number,store_id,user_id,order_status,created_at',
                'order.user:id,name',
                'product:id,product_name,sku,principle,category,price_pack,price_box,is_active',
            ])
            ->whereHas('order', function ($oq) use ($store, $cutoff) {
                $oq->where('store_id', $store->id)
                    ->where('order_status', '!=', 'cancelled');
                if ($cutoff !== null) {
                    $oq->where('created_at', '>=', $cutoff);
                }
            })
            ->orderByDesc('id');

        $orderItems = $itemsQuery->get();

        // Ambil total qty retur disetujui per order_item_id dalam 1 query ringkas
        $orderItemIds = $orderItems->pluck('id')->all();
        $approvedReturnsByItemId = [];
        if (!empty($orderItemIds)) {
            $approvedReturnsByItemId = OrderReturnItem::query()
                ->select('order_item_id', DB::raw('SUM(quantity) as total_returned'))
                ->whereIn('order_item_id', $orderItemIds)
                ->whereHas('orderReturn', fn ($rq) => $rq->where('status', 'approved'))
                ->groupBy('order_item_id')
                ->pluck('total_returned', 'order_item_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        // Urutkan kronologis terbaru berdasarkan order.created_at lalu order_item.id
        $sortedItems = $orderItems->sortByDesc(function (OrderItem $item) {
            $ts = $item->order?->created_at?->getTimestamp() ?? 0;
            return sprintf('%012d-%010d', $ts, $item->id);
        })->values();

        $searchNeedle = mb_strtolower(trim($search));
        $grouped = [];
        $distinctOrderIds = [];
        $lastOrderAt = null;
        $recentTransactions = [];

        foreach ($sortedItems as $item) {
            $order = $item->order;
            $product = $item->product;
            if (!$order) {
                continue;
            }

            $productName = $product?->product_name ?? 'Produk #' . $item->product_id;
            $sku = $product?->sku;
            $principle = $product?->principle;
            $category = $product?->category;

            if ($searchNeedle !== '') {
                $haystack = mb_strtolower(trim(implode(' ', array_filter([
                    $productName,
                    $sku,
                    $principle,
                    $category,
                    $order->order_number,
                ]))));
                if (!str_contains($haystack, $searchNeedle)) {
                    continue;
                }
            }

            $distinctOrderIds[$order->id] = true;
            if ($lastOrderAt === null && $order->created_at instanceof Carbon) {
                $lastOrderAt = $order->created_at;
            }

            $unit = strtolower((string) $item->unit);
            $qty = (int) $item->quantity;
            $returnedQty = (int) ($approvedReturnsByItemId[$item->id] ?? 0);
            $subtotal = round((float) $item->subtotal, 2);
            $netUnitPrice = $qty > 0 ? round($subtotal / $qty, 2) : round((float) $item->unit_price, 2);

            $groupKey = $item->product_id . '|' . $unit;
            if (!isset($grouped[$groupKey])) {
                $currentPrice = $product
                    ? ($unit === 'box' ? (float) $product->price_box : (float) $product->price_pack)
                    : 0.0;

                $grouped[$groupKey] = [
                    'product_id' => (int) $item->product_id,
                    'product_name' => $productName,
                    'sku' => $sku,
                    'principle' => $principle,
                    'category' => $category,
                    'unit' => $unit,
                    'is_active' => (bool) ($product?->is_active ?? false),
                    'current_price' => round($currentPrice, 2),
                    'order_ids' => [],
                    'total_quantity' => 0,
                    'returned_quantity' => 0,
                    'total_spent' => 0.0,
                    'last_quantity' => $qty,
                    'last_unit_price' => $netUnitPrice,
                    'last_order_id' => (int) $order->id,
                    'last_order_number' => $order->order_number,
                    'last_purchased_at' => $order->created_at?->toISOString(),
                    '_last_ts' => $order->created_at?->getTimestamp() ?? 0,
                ];
            }

            $grouped[$groupKey]['order_ids'][$order->id] = true;
            $grouped[$groupKey]['total_quantity'] += $qty;
            $grouped[$groupKey]['returned_quantity'] += $returnedQty;
            $grouped[$groupKey]['total_spent'] = round($grouped[$groupKey]['total_spent'] + $subtotal, 2);

            if (count($recentTransactions) < 20) {
                $recentTransactions[] = [
                    'order_id' => (int) $order->id,
                    'order_number' => $order->order_number,
                    'sales_name' => $order->user?->name ?? 'Sales',
                    'purchased_at' => $order->created_at?->toISOString(),
                    'product_id' => (int) $item->product_id,
                    'product_name' => $productName,
                    'sku' => $sku,
                    'unit' => $unit,
                    'quantity' => $qty,
                    'returned_quantity' => $returnedQty,
                    'unit_price' => $netUnitPrice,
                    'subtotal' => $subtotal,
                ];
            }
        }

        $productsList = collect($grouped)
            ->map(function (array $row) {
                $orderCount = count($row['order_ids']);
                $netQuantity = max(0, $row['total_quantity'] - $row['returned_quantity']);
                unset($row['order_ids']);
                $row['order_count'] = $orderCount;
                $row['net_quantity'] = $netQuantity;
                return $row;
            })
            ->sort(function (array $a, array $b) {
                $cmp = $b['_last_ts'] <=> $a['_last_ts'];
                if ($cmp !== 0) {
                    return $cmp;
                }
                return $b['order_count'] <=> $a['order_count'];
            })
            ->map(function (array $row) {
                unset($row['_last_ts']);
                return $row;
            })
            ->values()
            ->all();

        $totalUnits = array_sum(array_column($productsList, 'net_quantity'));
        $totalReturnedUnits = array_sum(array_column($productsList, 'returned_quantity'));
        $totalSpent = round((float) array_sum(array_column($productsList, 'total_spent')), 2);

        return [
            'period' => $normalizedPeriod,
            'summary' => [
                'total_orders' => count($distinctOrderIds),
                'unique_products' => count($productsList),
                'total_units' => (int) $totalUnits,
                'total_returned_units' => (int) $totalReturnedUnits,
                'total_spent' => $totalSpent,
                'last_order_at' => $lastOrderAt?->toISOString(),
            ],
            'products' => $productsList,
            'recent_transactions' => $recentTransactions,
        ];
    }
}
