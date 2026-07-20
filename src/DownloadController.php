<?php

declare(strict_types=1);

namespace GalleryUploads;

final class DownloadController
{
    public function __construct(private S3Gateway $s3)
    {
    }

    public function shortcode(): string
    {
        $post_id = get_the_ID();
        $filename = (string) get_post_meta($post_id, '_gallery_upload_filename', true);
        $size = (int) get_post_meta($post_id, '_gallery_upload_size', true);
        if ($filename === '') return '';
        $url = add_query_arg(['action' => 'gallery_download', 'post_id' => $post_id], admin_url('admin-post.php'));

        return sprintf(
            '<div class="gallery-download"><p>%s (%s)</p><p><a class="wp-element-button" href="%s">Download gallery ZIP</a></p></div>',
            esc_html($filename), esc_html(size_format($size)), esc_url($url)
        );
    }

    public function redirect(): void
    {
        $post_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
        $post = get_post($post_id);
        $key = $post ? (string) get_post_meta($post_id, '_gallery_upload_s3_key', true) : '';
        if (!$post || $post->post_type !== 'page' || $key === '') wp_die('Gallery download not found.', '', ['response' => 404]);
        if (post_password_required($post)) wp_die('Enter the gallery password on the gallery page first.', '', ['response' => 403]);

        $filename = (string) get_post_meta($post_id, '_gallery_upload_filename', true);
        $url = $this->s3->presign_download($key, $filename, 900);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') wp_die('Could not create a secure download link.', '', ['response' => 500]);
        nocache_headers();
        wp_redirect($url, 302, 'Gallery Uploads');
        exit;
    }
}
