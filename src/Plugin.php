<?php

declare(strict_types=1);

namespace GalleryUploads;

final class Plugin
{
    public static function boot(string $plugin_file): void
    {
        $config = Config::from_constants();
        $s3 = new AwsS3Gateway($config);
        $uploads = new UploadService($config, $s3);
        $rest = new RestController($uploads);
        $admin = new AdminPage($plugin_file);
        $downloads = new DownloadController($s3);

        add_action('rest_api_init', [$rest, 'register']);
        add_action('admin_menu', [$admin, 'register_menu']);
        add_action('admin_enqueue_scripts', [$admin, 'enqueue']);
        add_shortcode('gallery_download', [$downloads, 'shortcode']);
        add_action('admin_post_gallery_download', [$downloads, 'redirect']);
        add_action('admin_post_nopriv_gallery_download', [$downloads, 'redirect']);
    }
}
