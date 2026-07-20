<?php

declare(strict_types=1);

namespace GalleryUploads;

final class Config
{
    private function __construct(
        private string $bucket,
        private string $region,
        private string $prefix,
        private string $access_key_id,
        private string $secret_access_key,
        private ?string $session_token
    ) {
    }

    public static function from_constants(): self
    {
        $bucket = self::required_constant('GALLERY_UPLOADS_S3_BUCKET');
        $region = self::required_constant('GALLERY_UPLOADS_AWS_REGION');
        $access_key_id = self::required_constant('GALLERY_UPLOADS_AWS_ACCESS_KEY_ID');
        $secret_access_key = self::required_constant('GALLERY_UPLOADS_AWS_SECRET_ACCESS_KEY');
        $prefix = defined('GALLERY_UPLOADS_S3_PREFIX')
            ? trim((string) constant('GALLERY_UPLOADS_S3_PREFIX'), '/')
            : 'live/galleries';

        if ($prefix === '') {
            throw new ConfigurationException('GALLERY_UPLOADS_S3_PREFIX cannot be empty.');
        }

        $session_token = defined('GALLERY_UPLOADS_AWS_SESSION_TOKEN')
            ? trim((string) constant('GALLERY_UPLOADS_AWS_SESSION_TOKEN'))
            : '';

        return new self(
            $bucket,
            $region,
            $prefix . '/',
            $access_key_id,
            $secret_access_key,
            $session_token === '' ? null : $session_token
        );
    }

    private static function required_constant(string $name): string
    {
        $value = defined($name) ? trim((string) constant($name)) : '';
        if ($value === '') {
            throw new ConfigurationException(sprintf('%s must be configured on the WordPress server.', $name));
        }

        return $value;
    }

    public function bucket(): string
    {
        return $this->bucket;
    }

    public function region(): string
    {
        return $this->region;
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    public function access_key_id(): string
    {
        return $this->access_key_id;
    }

    public function secret_access_key(): string
    {
        return $this->secret_access_key;
    }

    public function session_token(): ?string
    {
        return $this->session_token;
    }
}
