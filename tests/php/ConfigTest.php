<?php

declare(strict_types=1);

namespace GalleryUploads\Tests;

use GalleryUploads\Config;
use GalleryUploads\ConfigurationException;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_it_loads_the_existing_bucket_configuration(): void
    {
        define('GALLERY_UPLOADS_S3_BUCKET', 'YOUR_BUCKET_NAME');
        define('GALLERY_UPLOADS_AWS_REGION', 'YOUR_AWS_REGION');
        define('GALLERY_UPLOADS_AWS_ACCESS_KEY_ID', 'example-access-key');
        define('GALLERY_UPLOADS_AWS_SECRET_ACCESS_KEY', 'example-secret-key');
        define('GALLERY_UPLOADS_S3_PREFIX', 'live/galleries/');

        $config = Config::from_constants();

        self::assertSame('YOUR_BUCKET_NAME', $config->bucket());
        self::assertSame('YOUR_AWS_REGION', $config->region());
        self::assertSame('live/galleries/', $config->prefix());
        self::assertSame('example-access-key', $config->access_key_id());
        self::assertSame('example-secret-key', $config->secret_access_key());
        self::assertNull($config->session_token());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_it_defaults_and_normalizes_the_prefix(): void
    {
        define('GALLERY_UPLOADS_S3_BUCKET', 'bucket');
        define('GALLERY_UPLOADS_AWS_REGION', 'YOUR_AWS_REGION');
        define('GALLERY_UPLOADS_AWS_ACCESS_KEY_ID', 'key');
        define('GALLERY_UPLOADS_AWS_SECRET_ACCESS_KEY', 'secret');
        define('GALLERY_UPLOADS_S3_PREFIX', '/custom/path');

        self::assertSame('custom/path/', Config::from_constants()->prefix());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_it_rejects_missing_server_credentials(): void
    {
        define('GALLERY_UPLOADS_S3_BUCKET', 'bucket');
        define('GALLERY_UPLOADS_AWS_REGION', 'YOUR_AWS_REGION');
        define('GALLERY_UPLOADS_AWS_ACCESS_KEY_ID', '');
        define('GALLERY_UPLOADS_AWS_SECRET_ACCESS_KEY', 'secret');

        $this->expectException(ConfigurationException::class);
        Config::from_constants();
    }
}
