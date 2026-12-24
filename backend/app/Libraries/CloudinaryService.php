<?php

namespace App\Libraries;

class CloudinaryService
{
    private string $cloudName;
    private string $apiKey;
    private string $apiSecret;
    private string $folder;

    public function __construct()
    {
        $this->cloudName = trim((string) (getenv('CLOUDINARY_CLOUD_NAME') ?: env('cloudinary.cloud_name', '')));
        $this->apiKey = trim((string) (getenv('CLOUDINARY_API_KEY') ?: env('cloudinary.api_key', '')));
        $this->apiSecret = trim((string) (getenv('CLOUDINARY_API_SECRET') ?: env('cloudinary.api_secret', '')));
        $this->folder = trim((string) (getenv('CLOUDINARY_FOLDER') ?: env('cloudinary.folder', 'jinventori/delivery-proofs')));
    }

    public function isConfigured(): bool
    {
        return $this->cloudName !== '' && $this->apiKey !== '' && $this->apiSecret !== '';
    }

    public function uploadImage(string $filePath, string $fileName, string $mimeType, ?string $publicId = null): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Cloudinary belum dikonfigurasi.');
        }

        $timestamp = time();
        $params = [
            'folder'    => $this->folder,
            'timestamp' => $timestamp,
        ];
        if ($publicId !== null && $publicId !== '') {
            $params['public_id'] = $publicId;
        }
        ksort($params);

        $signatureBase = implode('&', array_map(
            static fn ($k, $v) => "{$k}={$v}",
            array_keys($params),
            array_values($params)
        ));
        $signature = sha1($signatureBase . $this->apiSecret);

        $postFields = array_merge($params, [
            'api_key'   => $this->apiKey,
            'signature' => $signature,
            'file'      => new \CURLFile($filePath, $mimeType, $fileName),
        ]);

        $url = "https://api.cloudinary.com/v1_1/{$this->cloudName}/image/upload";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_POSTFIELDS     => $postFields,
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new \RuntimeException('Gagal menghubungi Cloudinary: ' . $curlErr);
        }

        $data = json_decode($raw, true);
        if ($httpCode < 200 || $httpCode >= 300 || !is_array($data) || empty($data['secure_url'])) {
            $errMsg = $data['error']['message'] ?? "HTTP {$httpCode}";
            throw new \RuntimeException('Upload ke Cloudinary gagal: ' . $errMsg);
        }

        return [
            'public_id'  => (string) $data['public_id'],
            'secure_url' => (string) $data['secure_url'],
            'bytes'      => (int) ($data['bytes'] ?? 0),
        ];
    }

    public function deleteImage(string $publicId): void
    {
        if (!$this->isConfigured() || $publicId === '') {
            return;
        }

        $timestamp = time();
        $signature = sha1("public_id={$publicId}&timestamp={$timestamp}{$this->apiSecret}");

        $url = "https://api.cloudinary.com/v1_1/{$this->cloudName}/image/destroy";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_POSTFIELDS     => [
                'public_id' => $publicId,
                'timestamp' => $timestamp,
                'api_key'   => $this->apiKey,
                'signature' => $signature,
            ],
        ]);
        curl_exec($ch);
        curl_close($ch);
    }
}
