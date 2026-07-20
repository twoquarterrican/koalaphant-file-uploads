<?php

declare(strict_types=1);

namespace GalleryUploads;

interface S3Gateway
{
    public function initiate(string $key, string $filename): string;

    public function presign_part(string $key, string $upload_id, int $part_number, int $expires_seconds): string;

    /** @param array<int, array{PartNumber:int, ETag:string}> $parts */
    public function complete(string $key, string $upload_id, array $parts): void;

    public function abort(string $key, string $upload_id): void;

    /** @return array{size:int}|null */
    public function head(string $key): ?array;

    public function presign_download(string $key, string $filename, int $expires_seconds): string;
}
