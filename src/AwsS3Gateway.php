<?php

declare(strict_types=1);

namespace GalleryUploads;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;

final class AwsS3Gateway implements S3Gateway
{
    private S3Client $client;

    public function __construct(private Config $config, ?S3Client $client = null)
    {
        $credentials = [
            'key' => $config->access_key_id(),
            'secret' => $config->secret_access_key(),
        ];
        if ($config->session_token() !== null) {
            $credentials['token'] = $config->session_token();
        }

        $this->client = $client ?? new S3Client([
            'version' => 'latest',
            'region' => $config->region(),
            'credentials' => $credentials,
        ]);
    }

    public function initiate(string $key, string $filename): string
    {
        $result = $this->client->createMultipartUpload([
            'Bucket' => $this->config->bucket(),
            'Key' => $key,
            'ContentType' => 'application/zip',
            'ServerSideEncryption' => 'AES256',
            'Metadata' => ['original-filename' => $filename],
        ]);

        return (string) $result['UploadId'];
    }

    public function presign_part(string $key, string $upload_id, int $part_number, int $expires_seconds): string
    {
        $command = $this->client->getCommand('UploadPart', [
            'Bucket' => $this->config->bucket(),
            'Key' => $key,
            'UploadId' => $upload_id,
            'PartNumber' => $part_number,
        ]);

        return (string) $this->client->createPresignedRequest($command, '+' . $expires_seconds . ' seconds')->getUri();
    }

    public function complete(string $key, string $upload_id, array $parts): void
    {
        $this->client->completeMultipartUpload([
            'Bucket' => $this->config->bucket(),
            'Key' => $key,
            'UploadId' => $upload_id,
            'MultipartUpload' => ['Parts' => $parts],
        ]);
    }

    public function abort(string $key, string $upload_id): void
    {
        $this->client->abortMultipartUpload([
            'Bucket' => $this->config->bucket(),
            'Key' => $key,
            'UploadId' => $upload_id,
        ]);
    }

    public function head(string $key): ?array
    {
        try {
            $result = $this->client->headObject([
                'Bucket' => $this->config->bucket(),
                'Key' => $key,
            ]);
            return ['size' => (int) $result['ContentLength']];
        } catch (S3Exception $error) {
            if ($error->getStatusCode() === 404) return null;
            throw $error;
        }
    }

    public function presign_download(string $key, string $filename, int $expires_seconds): string
    {
        $safe_filename = preg_replace('/[^A-Za-z0-9._ -]/', '_', $filename) ?: 'gallery.zip';
        $command = $this->client->getCommand('GetObject', [
            'Bucket' => $this->config->bucket(),
            'Key' => $key,
            'ResponseContentType' => 'application/zip',
            'ResponseContentDisposition' => 'attachment; filename="' . addcslashes($safe_filename, '"\\') . '"',
        ]);

        return (string) $this->client->createPresignedRequest($command, '+' . $expires_seconds . ' seconds')->getUri();
    }
}
