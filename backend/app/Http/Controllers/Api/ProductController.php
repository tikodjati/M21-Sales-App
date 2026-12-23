<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    /**
     * Tampilkan katalog produk aktif
     */
    public function index()
    {
        $products = Product::where('is_active', true)
            ->get()
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'product_name' => $product->product_name,
                    'sku' => $product->sku,
                    'principle' => $product->principle,
                    'category' => $product->category,
                    'packs_per_box' => $product->packs_per_box,
                    'pcs_per_box' => $product->pcs_per_box,
                    'pcs_unit_label' => $product->pcs_unit_label,
                    'packaging_summary' => $product->packagingSummary(),
                    'description' => $product->description,
                    'price_pcs' => (float) $product->price_pcs,
                    'price_pack' => (float) $product->price_pack,
                    'price_box' => (float) $product->price_box,
                    'is_active' => (bool) $product->is_active,
                ];
            });

        return response()->json([
            'data' => $products,
        ]);
    }
}
