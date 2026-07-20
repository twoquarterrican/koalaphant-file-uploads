<?php
/**
 * Plugin Name: Gallery Uploads
 * Description: Upload large client ZIP galleries directly to private S3 and create protected download pages.
 * Version: 0.1.0
 * Requires PHP: 8.1
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_readable($autoload)) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>Gallery Uploads dependencies are missing. Run Composer install.</p></div>';
    });
    return;
}

require $autoload;

add_action('plugins_loaded', static function (): void {
    try {
        GalleryUploads\Plugin::boot(__FILE__);
    } catch (GalleryUploads\ConfigurationException $error) {
        add_action('admin_notices', static function () use ($error): void {
            echo '<div class="notice notice-error"><p>' . esc_html($error->getMessage()) . '</p></div>';
        });
    }
});
