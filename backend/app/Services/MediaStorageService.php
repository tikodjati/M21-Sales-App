<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Layanan penyimpanan media terpusat (Cloudflare R2 / S3-compatible via pure AWS SigV4,
 * tanpa membebani Vercel serverless dengan AWS SDK penuh).
 *
 * Format nilai di kolom database:
 * - "r2:<object-key>"  -> disimpan di bucket privat R2, diakses lewat presigned GET URL
 * - "data:image/..."   -> data legacy base64 (tetap dapat dibaca saat transisi)
 * - "http(s)://..."    -> URL eksternal langsung
 * - "<relative-path>"  -> disk lokal Laravel public/storage
 */
class MediaStorageService
{
    public const R2_PREFIX = 'r2:';

    public function isR2Enabled(): bool
    {
        if (strtolower((string) config('filesystems.media_disk', 'public')) !== 'r2') {
            return false;
        }

        return $this->r2ConfigReady();
    }

    public function r2ConfigReady(): bool
    {
        return $this->cleanConfig('filesystems.disks.r2.key') !== ''
            && $this->cleanConfig('filesystems.disks.r2.secret') !== ''
            && $this->cleanConfig('filesystems.disks.r2.bucket') !== ''
            && $this->cleanConfig('filesystems.disks.r2.endpoint') !== '';
    }

    public function storeUploadedFile(UploadedFile $file, string $folder): string
    {
        $folder = trim($folder, '/');

        if ($this->isR2Enabled()) {
            $mime = $file->getMimeType() ?: 'image/jpeg';
            $ext = $this->extensionForMime($mime, $file->getClientOriginalExtension());
            $bytes = file_get_contents($file->getRealPath());
            if ($bytes === false || $bytes === '') {
                throw new \RuntimeException('File foto tidak dapat dibaca.');
            }

            return $this->putBytesToR2($bytes, $mime, "{$folder}/" . Str::uuid()->toString() . ".{$ext}");
        }

        return $file->store($folder, 'public');
    }

    /**
     * Mengunggah byte mentah (mis. saat migrasi foto legacy base64 -> R2).
     */
    public function putBytesToR2(string $bytes, string $mime, string $objectKey): string
    {
        if (!$this->r2ConfigReady()) {
            throw new \RuntimeException('Konfigurasi Cloudflare R2 belum lengkap.');
        }

        $objectKey = ltrim($objectKey, '/');
        $bucket = $this->cleanConfig('filesystems.disks.r2.bucket');
        $rawEndpoint = rtrim($this->cleanConfig('filesystems.disks.r2.endpoint'), '/');
        $region = $this->cleanConfig('filesystems.disks.r2.region', 'auto') ?: 'auto';
        $accessKey = $this->cleanConfig('filesystems.disks.r2.key');
        $secretKey = $this->cleanConfig('filesystems.disks.r2.secret');
        $parsed = parse_url($rawEndpoint);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        if ($host === '') {
            throw new \RuntimeException('R2_ENDPOINT tidak valid.');
        }
        $endpoint = "{$scheme}://{$host}";

        $canonicalUri = '/' . rawurlencode($bucket) . '/' . $this->encodeObjectKey($objectKey);
        $url = $endpoint . $canonicalUri;

        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $payloadHash = hash('sha256', $bytes);

        $canonicalHeaders = "content-type:{$mime}\n"
            . "host:{$host}\n"
            . "x-amz-content-sha256:{$payloadHash}\n"
            . "x-amz-date:{$amzDate}\n";
        $signedHeaders = 'content-type;host;x-amz-content-sha256;x-amz-date';

        $canonicalRequest = "PUT\n{$canonicalUri}\n\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";
        $scope = "{$dateStamp}/{$region}/s3/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n" . hash('sha256', $canonicalRequest);
        $signature = $this->calculateSignature($secretKey, $dateStamp, $region, $stringToSign);

        $authorization = "AWS4-HMAC-SHA256 Credential={$accessKey}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        $response = Http::withHeaders([
            'Content-Type' => $mime,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
            'Authorization' => $authorization,
        ])
            ->timeout(25)
            ->withBody($bytes, $mime)
            ->put($url);

        if (!$response->successful()) {
            error_log('M21 R2 upload failed: HTTP ' . $response->status() . ' bucket=' . $bucket . ' host=' . $host . ' body=' . substr($response->body(), 0, 200));
            throw new \RuntimeException('Gagal mengunggah foto ke penyimpanan cloud (HTTP ' . $response->status() . ').');
        }

        return self::R2_PREFIX . $objectKey;
    }

    /**
     * Mengubah nilai kolom database menjadi URL yang dapat langsung ditampilkan di browser & Flutter.
     *
     * @param  bool  $omitLegacyBase64  True untuk daftar massal (seperti GET /api/stores) agar payload tetap ringan.
     */
    public function resolveUrl(?string $value, bool $omitLegacyBase64 = false): ?string
    {
        if (!$value) {
            return null;
        }

        if (str_starts_with($value, 'data:')) {
            return $omitLegacyBase64 ? null : $value;
        }

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        if (str_starts_with($value, self::R2_PREFIX)) {
            $objectKey = ltrim(substr($value, strlen(self::R2_PREFIX)), '/');
            if ($objectKey === '') {
                return null;
            }
            $publicBase = trim((string) config('filesystems.disks.r2.public_url', ''));
            if ($publicBase !== '') {
                return rtrim($publicBase, '/') . '/' . $this->encodeObjectKey($objectKey);
            }
            return $this->presignedGetUrl($objectKey);
        }

        return url('storage/' . ltrim($value, '/'));
    }

    /**
     * Menghasilkan presigned GET URL berbatas waktu untuk membaca objek di bucket privat Cloudflare R2.
     */
    public function presignedGetUrl(string $objectKey, ?int $ttlSeconds = null): ?string
    {
        if (!$this->r2ConfigReady()) {
            return null;
        }

        $objectKey = ltrim($objectKey, '/');
        $bucket = $this->cleanConfig('filesystems.disks.r2.bucket');
        $rawEndpoint = rtrim($this->cleanConfig('filesystems.disks.r2.endpoint'), '/');
        $region = $this->cleanConfig('filesystems.disks.r2.region', 'auto') ?: 'auto';
        $accessKey = $this->cleanConfig('filesystems.disks.r2.key');
        $secretKey = $this->cleanConfig('filesystems.disks.r2.secret');
        $expires = max(60, min(604800, $ttlSeconds ?? (int) config('filesystems.disks.r2.url_ttl', 3600)));

        $parsed = parse_url($rawEndpoint);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        if ($host === '') {
            return null;
        }
        $endpoint = "{$scheme}://{$host}";

        $canonicalUri = '/' . rawurlencode($bucket) . '/' . $this->encodeObjectKey($objectKey);
        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $scope = "{$dateStamp}/{$region}/s3/aws4_request";

        $queryParams = [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => "{$accessKey}/{$scope}",
            'X-Amz-Date' => $amzDate,
            'X-Amz-Expires' => (string) $expires,
            'X-Amz-SignedHeaders' => 'host',
        ];
        ksort($queryParams);
        $canonicalQuery = http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);

        $canonicalHeaders = "host:{$host}\n";
        $canonicalRequest = "GET\n{$canonicalUri}\n{$canonicalQuery}\n{$canonicalHeaders}\nhost\nUNSIGNED-PAYLOAD";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n" . hash('sha256', $canonicalRequest);
        $signature = $this->calculateSignature($secretKey, $dateStamp, $region, $stringToSign);

        return "{$endpoint}{$canonicalUri}?{$canonicalQuery}&X-Amz-Signature={$signature}";
    }

    /**
     * Memecah data URI base64 legacy ("data:image/jpeg;base64,...") menjadi mime & raw bytes.
     *
     * @return array{mime: string, bytes: string, ext: string}|null
     */
    public function decodeDataUri(string $dataUri): ?array
    {
        if (!preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/s', $dataUri, $matches)) {
            return null;
        }

        $mime = strtolower($matches[1]);
        $bytes = base64_decode($matches[2], true);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        return [
            'mime' => $mime,
            'bytes' => $bytes,
            'ext' => $this->extensionForMime($mime),
        ];
    }

    private function cleanConfig(string $key, string $default = ''): string
    {
        $raw = (string) config($key, $default);
        // Bersihkan UTF-8 BOM (\xEF\xBB\xBF) & zero-width char yang sering terselip dari pipe PowerShell 5.1
        $cleaned = preg_replace('/^\xEF\xBB\xBF+|\x{FEFF}|\x{200B}/u', '', $raw) ?? $raw;
        return trim($cleaned);
    }

    private function calculateSignature(string $secretKey, string $dateStamp, string $region, string $stringToSign): string
    {
        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $secretKey, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);

        return hash_hmac('sha256', $stringToSign, $kSigning);
    }

    private function encodeObjectKey(string $objectKey): string
    {
        $segments = explode('/', ltrim($objectKey, '/'));
        return implode('/', array_map('rawurlencode', $segments));
    }

    private function extensionForMime(string $mime, ?string $fallbackExt = null): string
    {
        return match (strtolower(trim($mime))) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/jpeg', 'image/jpg' => 'jpg',
            default => strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $fallbackExt) ?: 'jpg'),
        };
    }
}
