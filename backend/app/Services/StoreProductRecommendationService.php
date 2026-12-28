<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\OrderReturnItem;
use App\Models\Product;
use App\Models\Store;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StoreProductRecommendationService
{
    public const STRATEGY_LABELS = [
        'restock' => 'Restock Rutin',
        'cross_sell' => 'Tawaran Baru',
        'category_fit' => 'Serupa Favorit',
        'trending' => 'Terlaris Wilayah',
    ];

    /**
     * Menghasilkan rekomendasi produk cerdas berbasis SPK multi-sinyal:
     * 1. Prediksi siklus restock (berdasarkan interval pembelian & penalti retur)
     * 2. Market basket / collaborative filtering (produk yang sering dibeli bersamaan di toko lain)
     * 3. Kesesuaian kategori & principle favorit toko
     * 4. Cold-start / terlaris wilayah untuk toko baru
     *
     * @return array{
     *     meta: array<string, mixed>,
     *     recommendations: array<int, array<string, mixed>>
     * }
     */
    public function getForStore(Store $store, int $limit = 8): array
    {
        $limit = max(1, min(20, $limit));
        $now = now();

        // 1. Katalog kandidat aktif yang memiliki harga valid (Pack atau Box)
        $activeProducts = Product::query()
            ->where('is_active', true)
            ->orderBy('product_name')
            ->get()
            ->filter(fn (Product $p) => (float) $p->price_pack > 0 || (float) $p->price_box > 0)
            ->keyBy('id');

        if ($activeProducts->isEmpty()) {
            return [
                'meta' => [
                    'mode' => 'cold_start',
                    'mode_label' => 'Belum Ada Katalog Aktif',
                    'signals_used' => [],
                    'restock_count' => 0,
                    'new_offer_count' => 0,
                ],
                'recommendations' => [],
            ];
        }

        // 2. Histori pembelian aktif milik toko ini
        $storeOrderItems = OrderItem::query()
            ->with(['order:id,store_id,user_id,order_status,created_at'])
            ->whereHas('order', function ($oq) use ($store) {
                $oq->where('store_id', $store->id)
                    ->where('order_status', '!=', 'cancelled');
            })
            ->orderBy('id')
            ->get();

        $storeItemIds = $storeOrderItems->pluck('id')->all();
        $storeReturnsByItemId = [];
        if (!empty($storeItemIds)) {
            $storeReturnsByItemId = OrderReturnItem::query()
                ->select('order_item_id', DB::raw('SUM(quantity) as total_returned'))
                ->whereIn('order_item_id', $storeItemIds)
                ->whereHas('orderReturn', fn ($rq) => $rq->where('status', 'approved'))
                ->groupBy('order_item_id')
                ->pluck('total_returned', 'order_item_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        // Profil pembelian toko ini per produk
        $storeProfileByProduct = [];
        $storeCategoryWeights = [];
        $storePrincipleWeights = [];

        $sortedStoreItems = $storeOrderItems->sortBy(function (OrderItem $item) {
            return $item->order?->created_at?->getTimestamp() ?? 0;
        })->values();

        foreach ($sortedStoreItems as $item) {
            $order = $item->order;
            if (!$order) {
                continue;
            }
            $pid = (int) $item->product_id;
            $qty = (int) $item->quantity;
            $ret = (int) ($storeReturnsByItemId[$item->id] ?? 0);
            $unit = strtolower((string) $item->unit);
            $ts = $order->created_at instanceof Carbon ? $order->created_at->copy() : $now->copy();

            if (!isset($storeProfileByProduct[$pid])) {
                $storeProfileByProduct[$pid] = [
                    'product_id' => $pid,
                    'order_dates' => [],
                    'total_qty' => 0,
                    'returned_qty' => 0,
                    'unit_counts' => [],
                    'last_qty' => $qty,
                    'last_unit' => $unit,
                    'last_at' => $ts,
                ];
            }

            $storeProfileByProduct[$pid]['order_dates'][$order->id] = $ts;
            $storeProfileByProduct[$pid]['total_qty'] += $qty;
            $storeProfileByProduct[$pid]['returned_qty'] += $ret;
            $storeProfileByProduct[$pid]['unit_counts'][$unit] = ($storeProfileByProduct[$pid]['unit_counts'][$unit] ?? 0) + 1;
            if ($ts->greaterThanOrEqualTo($storeProfileByProduct[$pid]['last_at'])) {
                $storeProfileByProduct[$pid]['last_qty'] = $qty;
                $storeProfileByProduct[$pid]['last_unit'] = $unit;
                $storeProfileByProduct[$pid]['last_at'] = $ts;
            }

            $catalogProduct = $activeProducts->get($pid) ?? Product::find($pid);
            if ($catalogProduct) {
                $cat = trim((string) ($catalogProduct->category ?? ''));
                $prin = trim((string) ($catalogProduct->principle ?? ''));
                if ($cat !== '') {
                    $storeCategoryWeights[$cat] = ($storeCategoryWeights[$cat] ?? 0) + 1;
                }
                if ($prin !== '') {
                    $storePrincipleWeights[$prin] = ($storePrincipleWeights[$prin] ?? 0) + 1;
                }
            }
        }

        $storePurchasedProductIds = array_keys($storeProfileByProduct);
        $hasStoreHistory = !empty($storePurchasedProductIds);

        // 3. Data transaksi toko lain (180 hari terakhir) untuk Collaborative Filtering & Trending
        $peerCutoff = $now->copy()->subDays(180)->startOfDay();
        $peerItems = OrderItem::query()
            ->with(['order:id,store_id,user_id,order_status,created_at'])
            ->whereHas('order', function ($oq) use ($store, $peerCutoff) {
                $oq->where('store_id', '!=', $store->id)
                    ->where('order_status', '!=', 'cancelled')
                    ->where('created_at', '>=', $peerCutoff);
            })
            ->get();

        $peerItemIds = $peerItems->pluck('id')->all();
        $peerReturnsByItemId = [];
        if (!empty($peerItemIds)) {
            $peerReturnsByItemId = OrderReturnItem::query()
                ->select('order_item_id', DB::raw('SUM(quantity) as total_returned'))
                ->whereIn('order_item_id', $peerItemIds)
                ->whereHas('orderReturn', fn ($rq) => $rq->where('status', 'approved'))
                ->groupBy('order_item_id')
                ->pluck('total_returned', 'order_item_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        $peerStoreBaskets = []; // store_id => [product_id => true]
        $peerProductStats = []; // product_id => stats
        $anchorStoreCounts = []; // anchor_pid => count of peer stores buying it

        foreach ($peerItems as $item) {
            $order = $item->order;
            if (!$order) {
                continue;
            }
            $sid = (int) $order->store_id;
            $pid = (int) $item->product_id;
            $unit = strtolower((string) $item->unit);
            $qty = (int) $item->quantity;
            $ret = (int) ($peerReturnsByItemId[$item->id] ?? 0);

            $peerStoreBaskets[$sid][$pid] = true;

            if (!isset($peerProductStats[$pid])) {
                $peerProductStats[$pid] = [
                    'stores' => [],
                    'same_sales_stores' => [],
                    'orders' => [],
                    'total_qty' => 0,
                    'returned_qty' => 0,
                    'unit_counts' => [],
                ];
            }

            $peerProductStats[$pid]['stores'][$sid] = true;
            if ((int) $order->user_id === (int) $store->user_id) {
                $peerProductStats[$pid]['same_sales_stores'][$sid] = true;
            }
            $peerProductStats[$pid]['orders'][$order->id] = true;
            $peerProductStats[$pid]['total_qty'] += $qty;
            $peerProductStats[$pid]['returned_qty'] += $ret;
            $peerProductStats[$pid]['unit_counts'][$unit] = ($peerProductStats[$pid]['unit_counts'][$unit] ?? 0) + 1;
        }

        // Hitung Co-occurrence (Collaborative Filtering) terhadap produk yang pernah dibeli toko ini
        $coOccurrence = []; // candidate_pid => ['stores' => [sid => true], 'anchor_hits' => [anchor_pid => count]]
        if ($hasStoreHistory) {
            $anchorSet = array_flip($storePurchasedProductIds);
            foreach ($peerStoreBaskets as $sid => $basket) {
                $matchedAnchors = array_intersect_key($basket, $anchorSet);
                if (empty($matchedAnchors)) {
                    continue;
                }
                foreach (array_keys($matchedAnchors) as $anchorPid) {
                    $anchorStoreCounts[$anchorPid] = ($anchorStoreCounts[$anchorPid] ?? 0) + 1;
                }
                foreach (array_keys($basket) as $candidatePid) {
                    if (isset($anchorSet[$candidatePid]) || !$activeProducts->has($candidatePid)) {
                        continue;
                    }
                    $coOccurrence[$candidatePid]['stores'][$sid] = true;
                    foreach (array_keys($matchedAnchors) as $anchorPid) {
                        $coOccurrence[$candidatePid]['anchor_hits'][$anchorPid] =
                            ($coOccurrence[$candidatePid]['anchor_hits'][$anchorPid] ?? 0) + 1;
                    }
                }
            }
        }

        arsort($storeCategoryWeights);
        arsort($storePrincipleWeights);
        $topCategories = array_keys(array_slice($storeCategoryWeights, 0, 3, true));
        $topPrinciples = array_keys(array_slice($storePrincipleWeights, 0, 3, true));

        $signalsUsed = [];
        $scoredCandidates = [];

        foreach ($activeProducts as $pid => $product) {
            $peerStat = $peerProductStats[$pid] ?? null;
            $peerStoreCount = $peerStat ? count($peerStat['stores']) : 0;
            $sameSalesStoreCount = $peerStat ? count($peerStat['same_sales_stores']) : 0;
            $peerTotalQty = $peerStat['total_qty'] ?? 0;
            $peerReturnedQty = $peerStat['returned_qty'] ?? 0;
            $globalReturnRate = $peerTotalQty > 0 ? ($peerReturnedQty / $peerTotalQty) : 0.0;

            // Hindari merekomendasikan produk dengan tingkat retur global sangat tinggi (>= 45%)
            if ($globalReturnRate >= 0.45 && !isset($storeProfileByProduct[$pid])) {
                continue;
            }

            $globalReturnPenalty = (int) round($globalReturnRate * 30);

            // =====================================================================
            // SINYAL 1: RESTOCK RUTIN (Produk yang pernah dibeli toko ini)
            // =====================================================================
            if (isset($storeProfileByProduct[$pid])) {
                $profile = $storeProfileByProduct[$pid];
                $storeTotalQty = (int) $profile['total_qty'];
                $storeReturnedQty = (int) $profile['returned_qty'];
                $storeReturnRate = $storeTotalQty > 0 ? ($storeReturnedQty / $storeTotalQty) : 0.0;

                // Jangan tawarkan restock untuk produk yang diretur >= 50% oleh toko ini
                if ($storeReturnRate >= 0.5) {
                    continue;
                }

                $orderDates = array_values($profile['order_dates']);
                usort($orderDates, fn (Carbon $a, Carbon $b) => $a->getTimestamp() <=> $b->getTimestamp());
                $orderCount = count($orderDates);
                /** @var Carbon $lastAt */
                $lastAt = $profile['last_at'];
                $daysSinceLast = max(0, (int) $lastAt->diffInDays($now));

                if ($orderCount >= 2) {
                    $spanDays = max(1, (int) $orderDates[0]->diffInDays($orderDates[$orderCount - 1]));
                    $avgIntervalDays = max(3, (int) round($spanDays / ($orderCount - 1)));
                } else {
                    $avgIntervalDays = 14;
                }

                $dueRatio = $daysSinceLast / max(1, $avgIntervalDays);

                if ($dueRatio >= 1.0) {
                    $score = 74 + min(16, (int) round(($dueRatio - 1.0) * 14)) + min(8, ($orderCount - 1) * 3);
                } elseif ($dueRatio >= 0.65) {
                    $score = 60 + (int) round(($dueRatio - 0.65) * 36) + min(6, ($orderCount - 1) * 2);
                } elseif ($orderCount >= 2) {
                    $score = 52 + min(14, $orderCount * 4);
                } else {
                    $score = 46 + min(12, (int) round($daysSinceLast * 0.8));
                }

                $score -= (int) round($storeReturnRate * 35);
                $score = max(30, min(98, $score));

                [$suggestedUnit, $currentPrice] = $this->resolveUnitAndPrice($product, $profile['last_unit']);
                $netTotal = max(1, $storeTotalQty - $storeReturnedQty);
                $suggestedQty = $orderCount >= 2
                    ? max(1, (int) round($netTotal / $orderCount))
                    : max(1, (int) $profile['last_qty']);

                $unitUpper = strtoupper($suggestedUnit);
                if ($orderCount >= 2 && $dueRatio >= 0.9) {
                    $reason = "Biasanya restock tiap ~{$avgIntervalDays} hari · Terakhir beli {$daysSinceLast} hari lalu ({$profile['last_qty']} {$unitUpper})";
                } elseif ($orderCount >= 2) {
                    $reason = "Produk langganan ({$orderCount}x pesan) · Terakhir beli {$daysSinceLast} hari lalu ({$profile['last_qty']} {$unitUpper})";
                } elseif ($daysSinceLast >= 14) {
                    $reason = "Sudah {$daysSinceLast} hari sejak pembelian terakhir ({$profile['last_qty']} {$unitUpper}), cocok ditawarkan ulang";
                } else {
                    $reason = "Pernah dibeli {$daysSinceLast} hari lalu ({$profile['last_qty']} {$unitUpper}), potensial repeat order";
                }

                $signalsUsed['Siklus Restock'] = true;
                $scoredCandidates[] = $this->formatCandidate(
                    product: $product,
                    strategy: 'restock',
                    score: $score,
                    reason: $reason,
                    suggestedUnit: $suggestedUnit,
                    suggestedQuantity: $suggestedQty,
                    currentPrice: $currentPrice,
                    metrics: [
                        'order_count' => $orderCount,
                        'days_since_last' => $daysSinceLast,
                        'avg_interval_days' => $avgIntervalDays,
                        'peer_store_count' => $peerStoreCount,
                    ],
                );
                continue;
            }

            // =====================================================================
            // PRODUK BELUM PERNAH DIBELI TOKO INI (Cross-Sell / Category / Trending)
            // =====================================================================
            $preferredPeerUnit = $this->dominantUnit($peerStat['unit_counts'] ?? []);
            [$suggestedUnit, $currentPrice] = $this->resolveUnitAndPrice($product, $preferredPeerUnit);

            $bestStrategy = null;
            $bestScore = 0;
            $bestReason = '';

            // SINYAL 2: Cross-Sell / Market Basket Affinity
            if (isset($coOccurrence[$pid])) {
                $coStores = count($coOccurrence[$pid]['stores']);
                $anchorHits = $coOccurrence[$pid]['anchor_hits'];
                arsort($anchorHits);
                $topAnchorPid = (int) array_key_first($anchorHits);
                $topAnchorHits = (int) ($anchorHits[$topAnchorPid] ?? 1);
                $anchorDenom = max(1, (int) ($anchorStoreCounts[$topAnchorPid] ?? $topAnchorHits));
                $confidence = min(1.0, $topAnchorHits / $anchorDenom);

                $anchorProduct = $activeProducts->get($topAnchorPid) ?? Product::find($topAnchorPid);
                $anchorName = $anchorProduct?->product_name ?? 'produk langganan';

                $crossScore = 54 + min(22, $coStores * 9) + (int) round($confidence * 18) + min(6, $sameSalesStoreCount * 3);
                $crossScore -= $globalReturnPenalty;

                $bestStrategy = 'cross_sell';
                $bestScore = $crossScore;
                $bestReason = $coStores === 1
                    ? "Sering dibeli bersamaan dengan {$anchorName} di toko lain"
                    : "Sering dibeli bersamaan dengan {$anchorName} di {$coStores} toko lain";
            }

            // SINYAL 3: Category & Principle Affinity
            $prodCat = trim((string) ($product->category ?? ''));
            $prodPrin = trim((string) ($product->principle ?? ''));
            $matchesCat = $hasStoreHistory && $prodCat !== '' && in_array($prodCat, $topCategories, true);
            $matchesPrin = $hasStoreHistory && $prodPrin !== '' && in_array($prodPrin, $topPrinciples, true);

            if ($matchesCat || $matchesPrin) {
                $catScore = 44
                    + ($matchesPrin ? 20 : 0)
                    + ($matchesCat ? 14 : 0)
                    + min(14, $peerStoreCount * 4)
                    - $globalReturnPenalty;

                if ($bestStrategy === 'cross_sell') {
                    // Sinergi multi-sinyal: cross-sell sekaligus cocok kategori/principle
                    $bestScore += $matchesPrin ? 7 : 4;
                } elseif ($catScore > $bestScore) {
                    $bestStrategy = 'category_fit';
                    $bestScore = $catScore;
                    if ($matchesPrin && $matchesCat) {
                        $bestReason = "Satu principle ({$prodPrin}) & kategori {$prodCat} dengan produk favorit toko ini";
                    } elseif ($matchesPrin) {
                        $bestReason = "Satu principle ({$prodPrin}) dengan produk yang biasa dibeli toko ini";
                    } else {
                        $bestReason = "Sesuai minat kategori {$prodCat} toko ini dan belum pernah ditawarkan";
                    }
                }
            }

            // SINYAL 4: Trending Wilayah / Cold-Start Fallback
            if ($peerStoreCount > 0) {
                $trendScore = 46
                    + min(26, $peerStoreCount * 7)
                    + min(12, $sameSalesStoreCount * 5)
                    - $globalReturnPenalty;

                if ($bestStrategy === null || $trendScore > $bestScore) {
                    $bestStrategy = 'trending';
                    $bestScore = $trendScore;
                    if ($sameSalesStoreCount >= 2) {
                        $bestReason = "Produk terlaris di {$sameSalesStoreCount} toko binaan Anda dalam 6 bulan terakhir";
                    } elseif ($peerStoreCount === 1) {
                        $bestReason = 'Sudah mulai dipesan di toko lain dan siap ditawarkan';
                    } else {
                        $bestReason = "Produk terlaris di {$peerStoreCount} toko dalam 6 bulan terakhir";
                    }
                }
            }

            if ($bestStrategy !== null) {
                $bestScore = max(35, min(96, $bestScore));
                $signalName = match ($bestStrategy) {
                    'cross_sell' => 'Cross-Sell Toko Lain',
                    'category_fit' => 'Kesesuaian Kategori & Principle',
                    default => 'Tren Wilayah',
                };
                $signalsUsed[$signalName] = true;

                $scoredCandidates[] = $this->formatCandidate(
                    product: $product,
                    strategy: $bestStrategy,
                    score: $bestScore,
                    reason: $bestReason,
                    suggestedUnit: $suggestedUnit,
                    suggestedQuantity: 1,
                    currentPrice: $currentPrice,
                    metrics: [
                        'order_count' => 0,
                        'days_since_last' => null,
                        'avg_interval_days' => null,
                        'peer_store_count' => $peerStoreCount,
                    ],
                );
            }
        }

        // Fallback terakhir bila seluruh sistem benar-benar belum punya 1 pun transaksi
        if (empty($scoredCandidates)) {
            $signalsUsed['Katalog Aktif Pembuka'] = true;
            foreach ($activeProducts->take($limit) as $product) {
                [$suggestedUnit, $currentPrice] = $this->resolveUnitAndPrice($product, null);
                $scoredCandidates[] = $this->formatCandidate(
                    product: $product,
                    strategy: 'trending',
                    score: 50,
                    reason: 'Produk aktif katalog yang siap ditawarkan untuk pembukaan order',
                    suggestedUnit: $suggestedUnit,
                    suggestedQuantity: 1,
                    currentPrice: $currentPrice,
                    metrics: [
                        'order_count' => 0,
                        'days_since_last' => null,
                        'avg_interval_days' => null,
                        'peer_store_count' => 0,
                    ],
                );
            }
        }

        // Urutkan skor tertinggi, lalu pastikan campuran seimbang antara Restock & Tawaran Baru
        usort($scoredCandidates, function (array $a, array $b) {
            $cmp = $b['score'] <=> $a['score'];
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp($a['product_name'], $b['product_name']);
        });

        $restockList = array_values(array_filter($scoredCandidates, fn ($c) => $c['strategy'] === 'restock'));
        $newOfferList = array_values(array_filter($scoredCandidates, fn ($c) => $c['strategy'] !== 'restock'));

        if (!empty($restockList) && !empty($newOfferList) && $limit >= 4) {
            $maxRestock = (int) ceil($limit / 2);
            $maxNew = $limit - min(count($restockList), $maxRestock);
            $pickedRestock = array_slice($restockList, 0, $maxRestock);
            $pickedNew = array_slice($newOfferList, 0, $maxNew);
            $final = array_merge($pickedRestock, $pickedNew);

            // Jika kuota masih tersisa, isi dari sisa skor tertinggi
            if (count($final) < $limit) {
                $usedIds = array_flip(array_column($final, 'product_id'));
                foreach ($scoredCandidates as $cand) {
                    if (count($final) >= $limit) {
                        break;
                    }
                    if (!isset($usedIds[$cand['product_id']])) {
                        $final[] = $cand;
                        $usedIds[$cand['product_id']] = true;
                    }
                }
            }

            usort($final, fn (array $a, array $b) => $b['score'] <=> $a['score']);
        } else {
            $final = array_slice($scoredCandidates, 0, $limit);
        }

        $restockCount = count(array_filter($final, fn ($c) => $c['strategy'] === 'restock'));
        $newOfferCount = count($final) - $restockCount;

        return [
            'meta' => [
                'mode' => $hasStoreHistory ? 'personalized' : 'cold_start',
                'mode_label' => $hasStoreHistory
                    ? 'Berbasis Histori Toko & Pola Belanja'
                    : 'Rekomendasi Toko Baru (Terlaris Wilayah)',
                'signals_used' => array_keys($signalsUsed),
                'restock_count' => $restockCount,
                'new_offer_count' => $newOfferCount,
            ],
            'recommendations' => array_values($final),
        ];
    }

    private function formatCandidate(
        Product $product,
        string $strategy,
        int $score,
        string $reason,
        string $suggestedUnit,
        int $suggestedQuantity,
        float $currentPrice,
        array $metrics
    ): array {
        $priority = $score >= 80 ? 'high' : ($score >= 62 ? 'medium' : 'explore');
        $priorityLabel = match ($priority) {
            'high' => 'Prioritas Tinggi',
            'medium' => 'Direkomendasikan',
            default => 'Peluang Baru',
        };

        return [
            'product_id' => (int) $product->id,
            'product_name' => $product->product_name,
            'sku' => $product->sku,
            'principle' => $product->principle,
            'category' => $product->category,
            'strategy' => $strategy,
            'strategy_label' => self::STRATEGY_LABELS[$strategy] ?? 'Rekomendasi',
            'score' => $score,
            'priority' => $priority,
            'priority_label' => $priorityLabel,
            'reason' => $reason,
            'suggested_unit' => $suggestedUnit,
            'suggested_quantity' => $suggestedQuantity,
            'current_price' => round($currentPrice, 2),
            'metrics' => $metrics,
        ];
    }

    /**
     * @return array{0: string, 1: float}
     */
    private function resolveUnitAndPrice(Product $product, ?string $preferredUnit): array
    {
        $pack = (float) $product->price_pack;
        $box = (float) $product->price_box;
        $pref = $preferredUnit ? strtolower($preferredUnit) : null;

        if ($pref === 'box' && $box > 0) {
            return ['box', $box];
        }
        if ($pref === 'pack' && $pack > 0) {
            return ['pack', $pack];
        }
        if ($pack > 0) {
            return ['pack', $pack];
        }
        return ['box', $box];
    }

    private function dominantUnit(array $unitCounts): ?string
    {
        if (empty($unitCounts)) {
            return null;
        }
        arsort($unitCounts);
        return (string) array_key_first($unitCounts);
    }
}
