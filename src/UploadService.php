<?php

declare(strict_types=1);

namespace GalleryUploads;

use InvalidArgumentException;
use RuntimeException;

final class UploadService
{
    private const MAX_FILE_SIZE = 5_000_000_000_000;
    private const TRANSIENT_PREFIX = 'gallery_upload_';

    public function __construct(private Config $config, private S3Gateway $s3)
    {
    }

    /** @return array{slug:string,filename:string,partSize:int,partCount:int,relativeKey:string} */
    public static function plan(string $name, string $filename, int $size, string $token): array
    {
        $slug = trim(strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', self::ascii($name))), '-');
        $safe_filename = trim(strtolower((string) preg_replace('/[^a-z0-9._-]+/i', '-', self::ascii($filename))), '-');
        if ($slug === '') throw new InvalidArgumentException('Enter a gallery name.');
        if ($size <= 0 || $size > self::MAX_FILE_SIZE) throw new InvalidArgumentException('ZIP size is not supported.');
        if (!str_ends_with(strtolower($safe_filename), '.zip')) throw new InvalidArgumentException('Choose a .zip file.');
        if ($safe_filename === '.zip') $safe_filename = $slug . '.zip';

        $mib = 1024 * 1024;
        $part_size = max(64 * $mib, (int) ceil(ceil($size / 10000) / $mib) * $mib);

        return [
            'slug' => $slug,
            'filename' => $safe_filename,
            'partSize' => $part_size,
            'partCount' => (int) ceil($size / $part_size),
            'relativeKey' => 'live/galleries/' . $slug . '/' . $token . '/' . $safe_filename,
        ];
    }

    /** @return array<string, mixed> */
    public function initiate(string $name, string $filename, int $size): array
    {
        $token = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : bin2hex(random_bytes(16));
        $plan = self::plan($name, $filename, $size, $token);
        if (get_page_by_path($plan['slug'], OBJECT, 'page') !== null) {
            throw new InvalidArgumentException('A page already uses that gallery slug. Choose a different gallery name.');
        }
        $plan['relativeKey'] = $this->config->prefix() . $plan['slug'] . '/' . $token . '/' . $plan['filename'];
        $key = $plan['relativeKey'];
        $upload_id = $this->s3->initiate($key, $plan['filename']);
        $state = $plan + [
            'token' => $token,
            'key' => $key,
            'uploadId' => $upload_id,
            'title' => trim($name),
            'size' => $size,
            'userId' => get_current_user_id(),
            'createdAt' => time(),
        ];
        set_transient(self::transient_key($token), $state, DAY_IN_SECONDS);

        unset($state['uploadId'], $state['userId'], $state['relativeKey']);
        return $state;
    }

    /** @param int[] $part_numbers @return array<int, array{partNumber:int,url:string}> */
    public function sign_parts(string $token, array $part_numbers): array
    {
        $state = $this->state($token);
        $numbers = array_values(array_unique(array_map('intval', $part_numbers)));
        if ($numbers === [] || count($numbers) > 20) throw new InvalidArgumentException('Request 1 to 20 part URLs.');
        foreach ($numbers as $number) {
            if ($number < 1 || $number > $state['partCount']) throw new InvalidArgumentException('Invalid part number.');
        }

        return array_map(fn (int $number): array => [
            'partNumber' => $number,
            'url' => $this->s3->presign_part($state['key'], $state['uploadId'], $number, 900),
        ], $numbers);
    }

    /** @param array<int, array{partNumber:int,eTag:string}> $parts @return array<string, mixed> */
    public function complete(string $token, array $parts): array
    {
        $state = $this->state($token);
        if (count($parts) !== $state['partCount']) throw new InvalidArgumentException('Every upload part is required.');
        $completed = [];
        foreach ($parts as $index => $part) {
            $number = (int) ($part['partNumber'] ?? 0);
            $etag = trim((string) ($part['eTag'] ?? ''));
            if ($number !== $index + 1 || $etag === '') throw new InvalidArgumentException('Upload parts must be complete and ordered.');
            $completed[] = ['PartNumber' => $number, 'ETag' => $etag];
        }

        $this->s3->complete($state['key'], $state['uploadId'], $completed);
        $head = $this->s3->head($state['key']);
        if ($head === null || $head['size'] !== $state['size']) throw new RuntimeException('S3 did not confirm the completed ZIP size.');

        $password = wp_generate_password(16, false);
        $page_id = wp_insert_post([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => $state['title'],
            'post_name' => $state['slug'],
            'post_content' => '[gallery_download]',
            'post_password' => $password,
        ], true);
        if (is_wp_error($page_id)) throw new RuntimeException($page_id->get_error_message());

        update_post_meta($page_id, '_gallery_upload_s3_key', $state['key']);
        update_post_meta($page_id, '_gallery_upload_filename', $state['filename']);
        update_post_meta($page_id, '_gallery_upload_size', $state['size']);
        update_post_meta($page_id, '_gallery_upload_created_at', time());
        delete_transient(self::transient_key($token));

        return [
            'pageId' => $page_id,
            'pageUrl' => get_permalink($page_id),
            'password' => $password,
            'slug' => $state['slug'],
            'bytes' => $state['size'],
        ];
    }

    public function abort(string $token): void
    {
        $state = get_transient(self::transient_key($token));
        if (is_array($state) && (int) $state['userId'] === get_current_user_id()) {
            $this->s3->abort($state['key'], $state['uploadId']);
        }
        delete_transient(self::transient_key($token));
    }

    /** @return array<string, mixed> */
    private function state(string $token): array
    {
        $state = get_transient(self::transient_key($token));
        if (!is_array($state) || (int) $state['userId'] !== get_current_user_id()) {
            throw new RuntimeException('Upload reservation expired or is not yours.');
        }
        return $state;
    }

    private static function transient_key(string $token): string
    {
        return self::TRANSIENT_PREFIX . hash('sha256', $token);
    }

    private static function ascii(string $value): string
    {
        $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) : $value;
        return $ascii === false ? $value : $ascii;
    }
}
