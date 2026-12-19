<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use ZipArchive;

class ImportProductsExcel extends Command
{
    protected $signature = 'products:import-excel {path : Absolute path to the .xlsx file}';

    protected $description = 'Import master produk dari file Excel (.xlsx) ke tabel products secara idempoten.';

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        if (!is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");
            return self::FAILURE;
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            $this->error("Gagal membuka arsip XLSX: {$path}");
            return self::FAILURE;
        }

        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $sx = simplexml_load_string($ssXml);
            if ($sx !== false) {
                foreach ($sx->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $buf = '';
                        foreach ($si->r as $r) {
                            $buf .= (string) $r->t;
                        }
                        $sharedStrings[] = $buf;
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            $this->error('Sheet pertama (xl/worksheets/sheet1.xml) tidak ditemukan.');
            return self::FAILURE;
        }

        $sheet = simplexml_load_string($sheetXml);
        if ($sheet === false || !isset($sheet->sheetData->row)) {
            $this->error('Isi sheet XML tidak valid.');
            return self::FAILURE;
        }

        $headerMap = [];
        $created = 0;
        $updated = 0;
        $activeCount = 0;
        $inactiveCount = 0;
        $inactiveReasons = [];

        foreach ($sheet->sheetData->row as $row) {
            $rNum = (int) $row['r'];
            $cells = [];
            foreach ($row->c as $c) {
                $col = preg_replace('/[0-9]+/', '', (string) $c['r']);
                $t = (string) $c['t'];
                if ($t === 's') {
                    $val = $sharedStrings[(int) $c->v] ?? '';
                } elseif ($t === 'inlineStr') {
                    $val = (string) $c->is->t;
                } elseif (isset($c->v)) {
                    $val = (string) $c->v;
                } else {
                    $val = '';
                }
                $cells[$col] = trim($val);
            }

            if ($rNum === 1) {
                foreach ($cells as $col => $label) {
                    $headerMap[strtolower(trim($label))] = $col;
                }
                continue;
            }

            $get = function (string $key) use ($headerMap, $cells): string {
                $col = $headerMap[strtolower($key)] ?? null;
                return $col !== null ? ($cells[$col] ?? '') : '';
            };

            $nama = $get('nama');
            if ($nama === '') {
                continue;
            }

            $kode = $get('kode');
            $principle = $get('principle');
            $kategori = $get('kategori');
            $qtyRaw = $get('qty');
            $satuan = strtolower($get('satuan') ?: 'box');
            $hargaRaw = $get('harga');

            $qty = is_numeric($qtyRaw) ? (float) $qtyRaw : 0.0;
            $harga = is_numeric($hargaRaw) ? round((float) $hargaRaw, 2) : 0.0;

            $pricePack = 0.0;
            $priceBox = 0.0;
            if ($satuan === 'pack') {
                $pricePack = $harga;
            } else {
                $priceBox = $harga;
            }

            $descParts = [];
            if ($kode !== '') {
                $descParts[] = "Kode: {$kode}";
            }
            if ($principle !== '') {
                $descParts[] = "Principle: {$principle}";
            }
            if ($kategori !== '') {
                $descParts[] = "Kategori: {$kategori}";
            }
            $description = implode(' | ', $descParts);

            // Produk dengan harga = 0 (bonus) atau stok = 0 dimasukkan sebagai Nonaktif agar sales tidak salah order.
            $isActive = ($harga > 0 && $qty > 0);
            if ($isActive) {
                $activeCount++;
            } else {
                $inactiveCount++;
                $reason = $harga <= 0 ? 'Harga Rp 0 (Bonus)' : 'Stok Qty = 0';
                $inactiveReasons[] = "{$kode} - {$nama} ({$reason})";
            }

            $product = Product::updateOrCreate(
                ['product_name' => $nama],
                [
                    'description' => $description !== '' ? $description : null,
                    'price_pcs' => 0,
                    'price_pack' => $pricePack,
                    'price_box' => $priceBox,
                    'is_active' => $isActive,
                ]
            );

            if ($product->wasRecentlyCreated) {
                $created++;
            } else {
                $updated++;
            }
        }

        $total = $created + $updated;
        $this->info("IMPORT_DONE: total={$total}, created={$created}, updated={$updated}, active={$activeCount}, inactive={$inactiveCount}");
        foreach ($inactiveReasons as $note) {
            $this->line("INACTIVE_ROW: {$note}");
        }

        return self::SUCCESS;
    }
}
