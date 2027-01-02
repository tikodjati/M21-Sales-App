<?php

namespace App\Console\Commands;

use App\Services\MediaStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MigrateBase64MediaToR2 extends Command
{
    protected $signature = 'media:migrate-base64 {--dry-run : Hanya hitung tanpa mengunggah}';

    protected $description = 'Memindahkan foto legacy base64 di database ke Cloudflare R2.';

    public function handle(MediaStorageService $media): int
    {
        if (!$media->isR2Enabled()) {
            $this->error('MEDIA_DISK bukan r2 atau variabel env Cloudflare R2 belum lengkap.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $targets = [
            ['table' => 'stores', 'column' => 'store_image_url', 'folder' => 'stores'],
            ['table' => 'payments', 'column' => 'proof_of_transfer_url', 'folder' => 'proofs'],
            ['table' => 'order_returns', 'column' => 'photo_url', 'folder' => 'returns'],
        ];

        $totalMigrated = 0;

        foreach ($targets as $target) {
            $rows = DB::table($target['table'])
                ->select(['id', $target['column']])
                ->where($target['column'], 'like', 'data:%')
                ->get();

            $this->info("{$target['table']}.{$target['column']}: {$rows->count()} baris base64 ditemukan.");
            if ($dryRun || $rows->isEmpty()) {
                continue;
            }

            foreach ($rows as $row) {
                $raw = (string) ($row->{$target['column']} ?? '');
                $decoded = $media->decodeDataUri($raw);
                if ($decoded === null) {
                    $this->warn("  Lewati ID {$row->id}: format data URI tidak valid.");
                    continue;
                }

                $objectKey = $target['folder'] . '/' . Str::uuid()->toString() . '.' . $decoded['ext'];
                $stored = $media->putBytesToR2($decoded['bytes'], $decoded['mime'], $objectKey);

                DB::table($target['table'])
                    ->where('id', $row->id)
                    ->update([$target['column'] => $stored]);

                $totalMigrated++;
                $this->line("  OK {$target['table']}#{$row->id} -> {$stored}");
            }
        }

        $this->info("Selesai. Total dimigrasikan: {$totalMigrated}");
        return self::SUCCESS;
    }
}
