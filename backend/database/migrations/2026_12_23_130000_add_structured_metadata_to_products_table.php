<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'sku')) {
                $table->string('sku', 64)->nullable()->after('product_name')->index();
            }
            if (!Schema::hasColumn('products', 'principle')) {
                $table->string('principle', 120)->nullable()->after('sku')->index();
            }
            if (!Schema::hasColumn('products', 'category')) {
                $table->string('category', 80)->nullable()->after('principle')->index();
            }
        });

        // Parse & backfill data terstruktur dari format lama:
        // "Kode: JGJ-AMA | Principle: ARUM MANIS ARIANA | Kategori: FOOD | Isi: 10 Pack / 100 PCS"
        $rows = DB::table('products')->select(['id', 'description', 'sku', 'principle', 'category'])->get();
        foreach ($rows as $row) {
            $desc = trim((string) ($row->description ?? ''));
            if ($desc === '') {
                continue;
            }

            $parts = array_map('trim', explode('|', $desc));
            $sku = $row->sku;
            $principle = $row->principle;
            $category = $row->category;
            $remainingNotes = [];
            $parsedAny = false;

            foreach ($parts as $part) {
                if ($part === '') {
                    continue;
                }
                if (preg_match('/^Kode:\s*(.+)$/i', $part, $m)) {
                    $sku = $sku ?: trim($m[1]);
                    $parsedAny = true;
                } elseif (preg_match('/^Principle:\s*(.+)$/i', $part, $m)) {
                    $principle = $principle ?: trim($m[1]);
                    $parsedAny = true;
                } elseif (preg_match('/^Kategori:\s*(.+)$/i', $part, $m)) {
                    $category = $category ?: trim($m[1]);
                    $parsedAny = true;
                } elseif (preg_match('/^Isi:\s*(.+)$/i', $part)) {
                    // Sudah tersimpan di kolom packs_per_box, pcs_per_box, pcs_unit_label
                    $parsedAny = true;
                } else {
                    $remainingNotes[] = $part;
                }
            }

            if ($parsedAny) {
                DB::table('products')->where('id', $row->id)->update([
                    'sku' => $sku !== '' ? $sku : null,
                    'principle' => $principle !== '' ? $principle : null,
                    'category' => $category !== '' ? $category : null,
                    'description' => !empty($remainingNotes) ? implode(' | ', $remainingNotes) : null,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'category')) {
                $table->dropIndex(['category']);
                $table->dropColumn('category');
            }
            if (Schema::hasColumn('products', 'principle')) {
                $table->dropIndex(['principle']);
                $table->dropColumn('principle');
            }
            if (Schema::hasColumn('products', 'sku')) {
                $table->dropIndex(['sku']);
                $table->dropColumn('sku');
            }
        });
    }
};
