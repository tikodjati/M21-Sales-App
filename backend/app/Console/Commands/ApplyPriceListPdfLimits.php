<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;

class ApplyPriceListPdfLimits extends Command
{
    protected $signature = 'products:apply-pdf-limits {--sync-box-price : Juga perbarui price_box agar mengikuti Harga Jual PDF}';

    protected $description = 'Melengkapi harga Pack, isi kemasan (Unit 2/Unit 3), dan Limit Harga Karton/Pack dari PLNOV26LIMIT2.pdf.';

    /**
     * 65 baris terverifikasi dari PLNOV26LIMIT2.pdf (halaman 1-3):
     * [kode_sku, nama_pdf, packs_per_box, pcs_per_box, pcs_unit_label, harga_jual_box, limit_karton, limit_pack]
     */
    public static function priceListRows(): array
    {
        return [
            // Halaman 1 (24 produk)
            ['JGJ-AMA', 'ARUM MANIS ARIANA E1000', 10, 100, 'PCS', 79500, 77000, 7700],
            ['JGJ-BBPE500', 'Bola Bola Panda E500', 12, 120, 'PCS', 50000, 48000, 4000],
            ['JGJ - HBH', 'HEBOH COCOPANDAN', 4, 40, 'PCS', 70000, 68000, 17000],
            ['JGJ - HBHCT', 'HEBOH COKLAT', 4, 40, 'PCS', 70000, 68000, 17000],
            ['JGJ-RSMAB', 'RAJA SAWER MAKARONI AYAM BAWANG', 4, 40, 'PCS', 70000, 68000, 17000],
            ['JGJ-RSMSP', 'RAJA SAWER MAKARONI SAPI PANGGANG', 4, 40, 'PCS', 70000, 68000, 17000],
            ['JGJ-GCB', 'GRANDCOCO CHOCOLATE BERHADIAH', 6, 24, 'PCS', 60300, 60300, 10050],
            ['JGJ - WRPMC', 'WAFER ROLL MR PANDA MINI COKLAT', 10, 30, 'PCS', 53000, 52000, 5200],
            ['JGJ-OSE500', 'Oishimie Soto E500', 10, 100, 'PCS', 44000, 42000, 4200],
            ['JGJ-OOE500', 'Oishimie Original E500', 10, 100, 'PCS', 44000, 42000, 4200],
            ['JGJ-LPC', 'LETZ POPCORN COKLAT', 3, 30, 'PCS', 54000, 51300, 17100],
            ['JGJ-LPK', 'LETZ POPCORN CARAMEL', 3, 30, 'PCS', 54000, 51300, 17100],
            ['JGJ-FJ', 'FUJI JELLY', 10, 100, 'PCS', 80000, 80000, 8000],
            ['JGJ-KYJ', 'KIMI YOKU JELLY', 8, 80, 'PCS', 64000, 64000, 6400],
            ['JGJ-MKP10000', 'Mr. Panda Kacang_10.000', 12, 1, 'PCS', 113500, 110000, 9167],
            ['JGJ-MRPK500', 'Mr. Panda Kacang_500', 5, 10, 'RENTENG', 43500, 42000, 8400],
            ['JGJ-MK5000', 'Mr. Panda Kacang_5000', 10, 1, 'PCS', 46000, 45000, 4500],
            ['JGJ-MPK2000', 'Mr. Panda Kacang_2000', 2, 40, 'RENTENG', 70000, 68000, 34000],
            ['JGJ-PLS', 'PEDAPOP LATIO SHEET', 6, 20, 'PCS', 108000, 100800, 16800],
            ['JGJ-PLR', 'PEDAPOP LATIO ROLL', 6, 20, 'PCS', 108000, 100800, 16800],
            ['JGJ-HL20002', 'SPICY JOY HUO LALA E2000 10X12', 12, 120, 'PCS', 216000, 201500, 16792],
            ['JGJ-SJBB', 'SPICY JOY BOOMBA BITES E1000', 20, 200, 'PCS', 180000, 168000, 8400],
            ['JGJ-ZSSS1', 'Z-SIGA FISH SPICY 10+1', 10, 100, 'PCS', 180000, 168000, 16800],
            ['JGJ-ZSSS2', 'Z-SIGA E1000 FISH SPICY 10+1', 10, 200, 'PCS', 180000, 168000, 16800],
            // Halaman 2 (25 produk)
            ['JGJ-SJHLN', 'SPICY JOY HUO LALA E1000 20X10', 20, 200, 'PCS', 180000, 168000, 8400],
            ['JGJ-ZSSS3', 'Z-SIGA E500 FISH SPICY', 10, 400, 'PCS', 180000, 168000, 16800],
            ['JGJ-KSP', 'KIKOYA SAPI PANGGANG', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-KSB', 'KIKOYA SAMBAL BALADO', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-KTA', 'KIKOYA TELUR ASIN', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-KBBQ', 'KIKOYA BARBEQUE', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-KRL', 'KIKOYA RUMPUT LAUT', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-KSS', 'KIKOYA SEBLAK SUNDA', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-PKAG', 'POTAKREZ AYAM GEPREK', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-PKSB', 'POTAKREZ SPICY BEEF', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-PKRL', 'POTAKREZ RUMPUT LAUT', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-PKSP', 'POTAKREZ SAPI PANGGANG', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-PSKK', 'POTATO STICK KIMCHI ALA KOREA', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-PSKP', 'POTATO STICK KEJU PEDAS', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-PSSP', 'POTATO STICK SAPI PEDAS', 10, 100, 'PCS', 85000, 79000, 7900],
            ['JGJ-PQAB', 'POTATO Q AYAM BAWANG', 5, 50, 'PCS', 85000, 79000, 15800],
            ['JGJ-PQPMS', 'POTATO Q PEDAS MANIS', 5, 50, 'PCS', 85000, 79000, 15800],
            ['JGJ-PQRL', 'POTATO Q RUMPUT LAUT', 5, 50, 'PCS', 85000, 79000, 15800],
            ['JGJ-PQKB', 'POTATO Q KOREAN BBQ', 5, 50, 'PCS', 85000, 79000, 15800],
            ['JGJ-PQSJM', 'POTATO Q SOSIS JUMBO MEXICO', 5, 50, 'PCS', 85000, 79000, 15800],
            ['JGJ-PQDJ', 'POTATO Q DAUN JERUK', 5, 50, 'PCS', 85000, 79000, 15800],
            ['JGJ-FCMR', 'FRUIT CANDY MIX RASA', 20, 900, 'PCS', 900000, 800000, 40000],
            ['JGJ-GML2000', 'GUMMY LOLLY E2000', 20, 600, 'PCS', 850000, 790000, 39500],
            ['JGJ-CME2000', 'CONE MARSHMALLOW E2000', 20, 600, 'PCS', 825000, 790000, 39500],
            ['JGJ - GLWKE2000', 'GUMMY LOLLY MINI WINDMILL / KIPAS', 16, 480, 'PCS', 656000, 632000, 39500],
            // Halaman 3 (16 produk)
            ['JGJ-SMS2000', 'STANDING MARSHMALLOW STRAW E2000', 20, 600, 'PCS', 825000, 790000, 39500],
            ['JGJ - MLB', 'MIE LIDI OM PIK BANDED', 1, 50, 'PCS', 40000, 36000, 36000],
            ['JGJ-MLE', 'MIE LIDI OM PIK 25s', 1, 50, 'PCS', 20000, 18000, 18000],
            ['JGJ-TSJF', 'TEH SEMESTA 255ML', 0, 24, 'PCS', 21000, 21000, 0],
            ['JGJ-NRAG', 'NOBUR RENCENG AYAM GORENG', 6, 60, 'PCS', 49200, 45000, 7500],
            ['JGJ-NRAB', 'NOBUR RENCENG AYAM BAWANG', 6, 60, 'PCS', 49200, 45000, 7500],
            ['JGJ-NRBBQ', 'NOBUR RENCENG BARBEQUE', 6, 60, 'PCS', 49200, 45000, 7500],
            ['JGJ-NRABO', 'NOBUR RENCENG AYAM BALADO', 6, 60, 'PCS', 49200, 45000, 7500],
            ['JGJ-TJO', 'TOKINORI JUMBO ORIGINAL', 5, 60, 'PCS', 105000, 95000, 19000],
            ['JGJ-TJP', 'TOKINORI JUMBO PEDAS', 5, 60, 'PCS', 105000, 95000, 19000],
            ['JGJ-TJB', 'TOKINORI JUMBO BARBEQUE', 5, 60, 'PCS', 105000, 95000, 19000],
            ['JGJ-TJAB', 'TOKINORI JUMBO AYAM BAWANG', 5, 60, 'PCS', 105000, 95000, 19000],
            ['JGJ-TROG', 'TOKINORI ROLL ORIGINAL', 6, 72, 'PCS', 126000, 120000, 20000],
            ['JGJ-TRAB', 'TOKINORI ROLL AYAM BAWANG', 6, 72, 'PCS', 126000, 120000, 20000],
            ['JGJ-TRBBQ', 'TOKINORI ROLL SAPI PANGGANG', 6, 72, 'PCS', 126000, 120000, 20000],
            ['JGJ-TRBLO', 'TOKINORI ROLL BALADO', 6, 72, 'PCS', 126000, 120000, 20000],
        ];
    }

    public function handle(): int
    {
        $syncBox = (bool) $this->option('sync-box-price');
        $normCode = fn (string $s): string => strtoupper(preg_replace('/\s+/', '', trim($s)));
        $normName = fn (string $s): string => strtoupper(preg_replace('/[^A-Z0-9]+/i', '', trim($s)));

        $byCode = [];
        $byName = [];
        foreach (Product::all() as $product) {
            if (preg_match('/Kode:\s*([^|]+)/i', (string) $product->description, $m)) {
                $byCode[$normCode($m[1])] = $product;
            }
            $byName[$normName($product->product_name)] = $product;
        }

        $updated = 0;
        $packPopulated = 0;
        $missing = [];
        $boxDiffs = [];

        foreach (self::priceListRows() as $row) {
            [$kode, $nama, $packsPerBox, $pcsPerBox, $pcsLabel, $pdfBoxPrice, $limitBox, $limitPack] = $row;

            $product = $byCode[$normCode($kode)] ?? $byName[$normName($nama)] ?? null;
            if (!$product) {
                $missing[] = "{$kode} - {$nama}";
                continue;
            }

            $effectiveBoxPrice = $syncBox ? (float) $pdfBoxPrice : (float) $product->price_box;
            if ((float) $product->price_box !== (float) $pdfBoxPrice) {
                $boxDiffs[] = sprintf('%s (%s): Excel Rp %s vs PDF Rp %s', $kode, $product->product_name, number_format($product->price_box, 0, ',', '.'), number_format($pdfBoxPrice, 0, ',', '.'));
            }

            // Harga jual normal per Pack = round(Harga Box / jumlah Pack per Box), minimal >= limitPack
            $computedPackPrice = 0.0;
            if ($packsPerBox > 0 && $effectiveBoxPrice > 0) {
                $computedPackPrice = max((float) $limitPack, (float) round($effectiveBoxPrice / $packsPerBox));
                $packPopulated++;
            }

            // Tambahkan ringkasan kemasan (Isi: ...) ke deskripsi tanpa duplikasi
            $baseDesc = preg_replace('/\s*\|\s*Isi:\s*[^|]+$/i', '', trim((string) $product->description));
            $packParts = [];
            if ($packsPerBox > 0) {
                $packParts[] = "{$packsPerBox} Pack";
            }
            if ($pcsPerBox > 0) {
                $packParts[] = "{$pcsPerBox} {$pcsLabel}";
            }
            $isiText = !empty($packParts) ? 'Isi: ' . implode(' / ', $packParts) : '';
            $newDesc = trim($baseDesc . ($isiText !== '' ? ($baseDesc !== '' ? ' | ' : '') . $isiText : ''));

            $product->update([
                'description' => $newDesc !== '' ? $newDesc : null,
                'packs_per_box' => $packsPerBox > 0 ? $packsPerBox : null,
                'pcs_per_box' => $pcsPerBox > 0 ? $pcsPerBox : null,
                'pcs_unit_label' => $pcsPerBox > 0 ? $pcsLabel : null,
                'price_pack' => $computedPackPrice,
                'limit_price_pack' => $limitPack > 0 ? (float) $limitPack : null,
                'price_box' => $effectiveBoxPrice,
                'limit_price_box' => $limitBox > 0 ? (float) $limitBox : null,
            ]);
            $updated++;
        }

        $this->info("PDF_ENRICH_DONE: updated={$updated}, pack_populated={$packPopulated}, missing=" . count($missing));
        foreach ($boxDiffs as $d) {
            $this->line("BOX_PRICE_DIFF: {$d}");
        }
        foreach ($missing as $m) {
            $this->warn("MISSING: {$m}");
        }

        return self::SUCCESS;
    }
}
