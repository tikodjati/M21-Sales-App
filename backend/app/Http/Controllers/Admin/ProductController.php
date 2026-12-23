<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $principle = trim((string) $request->query('principle', ''));
        $category = trim((string) $request->query('category', ''));
        $unit = (string) $request->query('unit', 'all');

        $query = Product::query()->orderByDesc('is_active')->orderBy('product_name');

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($principle !== '') {
            $query->where('principle', $principle);
        }

        if ($category !== '') {
            $query->where('category', $category);
        }

        if ($unit === 'pack_box') {
            $query->where('price_pack', '>', 0);
        } elseif ($unit === 'box_only') {
            $query->where('price_pack', '<=', 0);
        }

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($pattern) {
                $q->whereRaw('LOWER(product_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(sku, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(principle, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(category, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(description, \'\')) LIKE ?', [$pattern]);
            });
        }

        $products = $query->paginate(15)->withQueryString();
        $didYouMean = [];
        if ($search !== '' && $products->isEmpty()) {
            $didYouMean = $this->buildProductSuggestions($search, $status, 6, $principle, $category, $unit);
        }

        // Ambil counts & opsi filter dalam query minimal (ramah serverless)
        $metaRows = Product::query()->select(['is_active', 'principle', 'category'])->get();
        $totalCount = $metaRows->count();
        $activeCount = $metaRows->where('is_active', true)->count();

        $counts = [
            'all' => $totalCount,
            'active' => $activeCount,
            'inactive' => max(0, $totalCount - $activeCount),
        ];

        $principles = $metaRows->pluck('principle')
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $categories = $metaRows->pluck('category')
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $hasActiveFilter = $search !== '' || $principle !== '' || $category !== '' || $unit !== 'all';

        return view('admin.products.index', compact(
            'products',
            'search',
            'status',
            'principle',
            'category',
            'unit',
            'principles',
            'categories',
            'counts',
            'didYouMean',
            'hasActiveFilter'
        ));
    }

    public function suggest(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $principle = trim((string) $request->query('principle', ''));
        $category = trim((string) $request->query('category', ''));
        $unit = (string) $request->query('unit', 'all');

        if (mb_strlen($search) < 1) {
            return response()->json(['suggestions' => []]);
        }

        return response()->json([
            'query' => $search,
            'suggestions' => $this->buildProductSuggestions($search, $status, 8, $principle, $category, $unit),
        ]);
    }

    public function create()
    {
        return view('admin.products.form', [
            'product' => new Product(['is_active' => true]),
            'isEdit' => false,
            'principles' => $this->distinctColumnValues('principle'),
            'categories' => $this->distinctColumnValues('category'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateProduct($request);

        Product::create([
            'product_name' => $data['product_name'],
            'sku' => $data['sku'] ?? null,
            'principle' => $data['principle'] ?? null,
            'category' => $data['category'] ?? null,
            'description' => $data['description'] ?? null,
            'packs_per_box' => $data['packs_per_box'] ?? null,
            'pcs_per_box' => $data['pcs_per_box'] ?? null,
            'pcs_unit_label' => $data['pcs_unit_label'] ?? null,
            'price_pcs' => 0,
            'price_pack' => $data['price_pack'] ?? 0,
            'limit_price_pack' => $data['limit_price_pack'] ?? null,
            'price_box' => $data['price_box'],
            'limit_price_box' => $data['limit_price_box'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Produk "' . $data['product_name'] . '" berhasil ditambahkan dan langsung tersedia di aplikasi sales.');
    }

    public function edit(Product $product)
    {
        return view('admin.products.form', [
            'product' => $product,
            'isEdit' => true,
            'principles' => $this->distinctColumnValues('principle'),
            'categories' => $this->distinctColumnValues('category'),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validateProduct($request);

        $product->update([
            'product_name' => $data['product_name'],
            'sku' => $data['sku'] ?? null,
            'principle' => $data['principle'] ?? null,
            'category' => $data['category'] ?? null,
            'description' => $data['description'] ?? null,
            'packs_per_box' => $data['packs_per_box'] ?? null,
            'pcs_per_box' => $data['pcs_per_box'] ?? null,
            'pcs_unit_label' => $data['pcs_unit_label'] ?? null,
            'price_pack' => $data['price_pack'] ?? 0,
            'limit_price_pack' => $data['limit_price_pack'] ?? null,
            'price_box' => $data['price_box'],
            'limit_price_box' => $data['limit_price_box'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Produk "' . $product->product_name . '" berhasil diperbarui.');
    }

    public function toggleActive(Product $product)
    {
        $product->update(['is_active' => !$product->is_active]);

        $state = $product->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', 'Produk "' . $product->product_name . '" berhasil ' . $state . '.');
    }

    private function validateProduct(Request $request): array
    {
        $rawPack = $this->normalizeMoney($request->input('price_pack'));
        $rawLimitPack = $this->normalizeMoney($request->input('limit_price_pack'));
        $rawLimitBox = $this->normalizeMoney($request->input('limit_price_box'));

        $request->merge([
            'sku' => trim((string) $request->input('sku', '')) ?: null,
            'principle' => trim((string) $request->input('principle', '')) ?: null,
            'category' => trim((string) $request->input('category', '')) ?: null,
            'price_pack' => $rawPack === '' ? 0 : $rawPack,
            'price_box' => $this->normalizeMoney($request->input('price_box')),
            'limit_price_pack' => $rawLimitPack === '' ? null : $rawLimitPack,
            'limit_price_box' => $rawLimitBox === '' ? null : $rawLimitBox,
            'packs_per_box' => $request->input('packs_per_box') === '' ? null : $request->input('packs_per_box'),
            'pcs_per_box' => $request->input('pcs_per_box') === '' ? null : $request->input('pcs_per_box'),
        ]);

        return $request->validate([
            'product_name' => 'required|string|max:160',
            'sku' => 'nullable|string|max:64',
            'principle' => 'nullable|string|max:120',
            'category' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:1000',
            'packs_per_box' => 'nullable|integer|min:1|max:10000',
            'pcs_per_box' => 'nullable|integer|min:1|max:100000',
            'pcs_unit_label' => 'nullable|string|max:20',
            'price_pack' => 'nullable|numeric|min:0',
            'limit_price_pack' => 'nullable|numeric|min:0',
            'price_box' => 'required|numeric|min:1',
            'limit_price_box' => 'nullable|numeric|min:0',
        ], [
            'product_name.required' => 'Nama produk wajib diisi.',
            'price_pack.min' => 'Harga per Pack tidak boleh negatif.',
            'price_box.required' => 'Harga per Box wajib diisi.',
            'price_box.min' => 'Harga per Box minimal Rp 1.',
        ]);
    }

    private function distinctColumnValues(string $column): array
    {
        return Product::query()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();
    }

    private function normalizeMoney($value): string
    {
        return preg_replace('/[^0-9]/', '', (string) $value);
    }

    private function buildProductSuggestions(
        string $search,
        string $status = 'all',
        int $limit = 8,
        string $principle = '',
        string $category = '',
        string $unit = 'all'
    ): array {
        $needle = mb_strtolower(trim($search));
        if ($needle === '') {
            return [];
        }

        $needleCollapsed = preg_replace('/(.)\1+/u', '$1', $needle);
        $needleTokens = array_values(array_filter(preg_split('/[\s\-_\/]+/u', $needle) ?: []));

        $query = Product::query()->select([
            'id',
            'product_name',
            'sku',
            'principle',
            'category',
            'description',
            'price_pack',
            'price_box',
            'is_active',
        ]);

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }
        if ($principle !== '') {
            $query->where('principle', $principle);
        }
        if ($category !== '') {
            $query->where('category', $category);
        }
        if ($unit === 'pack_box') {
            $query->where('price_pack', '>', 0);
        } elseif ($unit === 'box_only') {
            $query->where('price_pack', '<=', 0);
        }

        $candidates = [];
        foreach ($query->get() as $product) {
            $nameLower = mb_strtolower((string) $product->product_name);
            $metaLower = mb_strtolower(implode(' ', array_filter([
                $product->sku,
                $product->principle,
                $product->category,
                $product->description,
            ])));
            $nameCollapsed = preg_replace('/(.)\1+/u', '$1', $nameLower);
            $words = array_values(array_filter(preg_split('/[\s\-_\/]+/u', $nameLower) ?: []));

            $score = 0;
            $matchType = 'exact';

            if (str_starts_with($nameLower, $needle)) {
                $score = 100;
            } elseif (preg_match('/(?:^|[\s\-_\/])' . preg_quote($needle, '/') . '/u', $nameLower)) {
                $score = 92;
            } elseif (str_contains($nameLower, $needle)) {
                $score = 84;
            } elseif ($metaLower !== '' && str_contains($metaLower, $needle)) {
                $score = 72;
            } elseif (count($needleTokens) > 1) {
                $allFound = true;
                foreach ($needleTokens as $tok) {
                    if (!str_contains($nameLower, $tok) && !str_contains($metaLower, $tok)) {
                        $allFound = false;
                        break;
                    }
                }
                if ($allFound) {
                    $score = 78;
                }
            }

            // Fuzzy / typo-tolerant match (mis. "joy" -> "JOOYNORI", "baglen" -> "BAGELEN", "kikya" -> "KIKOYA")
            if ($score === 0 && mb_strlen($needle) >= 2) {
                if (mb_strlen($needleCollapsed) >= 2 && str_contains($nameCollapsed, $needleCollapsed)) {
                    $score = 58;
                    $matchType = 'fuzzy';
                } else {
                    $bestDist = 99;
                    foreach ($words as $word) {
                        $wLen = mb_strlen($word);
                        $nLen = mb_strlen($needle);
                        if ($wLen < 3 || abs($wLen - $nLen) > 2) {
                            continue;
                        }
                        $dist = levenshtein($needle, $word);
                        $maxAllowed = $nLen >= 6 ? 2 : 1;
                        if ($dist <= $maxAllowed && $dist < $bestDist) {
                            $bestDist = $dist;
                        }
                    }
                    if ($bestDist <= 2) {
                        $score = 52 - ($bestDist * 6);
                        $matchType = 'fuzzy';
                    }
                }
            }

            if ($score <= 0) {
                continue;
            }

            // Prioritaskan produk aktif sedikit di atas nonaktif
            if ($product->is_active) {
                $score += 2;
            }

            $candidates[] = [
                'id' => $product->id,
                'product_name' => $product->product_name,
                'kode' => $product->sku,
                'principle' => $product->principle,
                'price_pack' => (float) $product->price_pack,
                'price_box' => (float) $product->price_box,
                'is_active' => (bool) $product->is_active,
                'match_type' => $matchType,
                '_score' => $score,
            ];
        }

        usort($candidates, function (array $a, array $b): int {
            if ($b['_score'] !== $a['_score']) {
                return $b['_score'] <=> $a['_score'];
            }
            return strcmp($a['product_name'], $b['product_name']);
        });

        // Pastikan bila ada campuran exact & fuzzy (mis. ketik "joy"), keduanya tetap muncul di top-8!
        $exact = array_values(array_filter($candidates, fn (array $c) => $c['match_type'] === 'exact'));
        $fuzzy = array_values(array_filter($candidates, fn (array $c) => $c['match_type'] === 'fuzzy'));

        if (!empty($exact) && !empty($fuzzy) && count($exact) >= $limit) {
            $merged = array_merge(array_slice($exact, 0, max(1, $limit - 2)), array_slice($fuzzy, 0, 2));
        } else {
            $merged = array_slice(array_merge($exact, $fuzzy), 0, $limit);
        }

        return array_map(function (array $item): array {
            unset($item['_score']);
            return $item;
        }, $merged);
    }
}
