<?php

declare(strict_types=1);

namespace GalleryUploads\Tests;

use GalleryUploads\UploadService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class UploadServiceTest extends TestCase
{
    public function test_it_plans_large_uploads_without_exceeding_s3_part_limits(): void
    {
        $plan = UploadService::plan('Smith Family', 'Smith Photos.zip', 130 * 1024 * 1024, 'upload-token');

        self::assertSame('smith-family', $plan['slug']);
        self::assertSame('smith-photos.zip', $plan['filename']);
        self::assertSame(64 * 1024 * 1024, $plan['partSize']);
        self::assertSame(3, $plan['partCount']);
        self::assertSame('live/galleries/smith-family/upload-token/smith-photos.zip', $plan['relativeKey']);
    }

    public function test_it_rejects_non_zip_files(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UploadService::plan('Smith Family', 'photos.tar', 10, 'upload-token');
    }
}
