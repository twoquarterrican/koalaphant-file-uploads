<?php

declare(strict_types=1);

namespace GalleryUploads;

final class AdminPage
{
    public function __construct(private string $plugin_file)
    {
    }

    public function register_menu(): void
    {
        add_media_page('Gallery Uploads', 'Gallery Uploads', 'manage_options', 'gallery-uploads', [$this, 'render']);
    }

    public function enqueue(string $hook): void
    {
        if ($hook !== 'media_page_gallery-uploads') return;
        $root = dirname($this->plugin_file);
        wp_enqueue_style('gallery-uploads-admin', plugins_url('assets/admin.css', $this->plugin_file), [], (string) filemtime($root . '/assets/admin.css'));
        wp_enqueue_script_module('gallery-uploads-admin', plugins_url('assets/admin.js', $this->plugin_file), [], (string) filemtime($root . '/assets/admin.js'));
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to upload galleries.');
        ?>
        <div class="wrap gallery-uploads" id="gallery-uploads-app"
             data-rest-url="<?php echo esc_attr(rest_url('gallery-uploads/v1/uploads')); ?>"
             data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
            <h1>Koalaphant files</h1>
            <p>Upload the original ZIP directly to private S3, then share the generated page and password.</p>
            <form id="gallery-upload-form">
                <label for="gallery-name">Gallery name</label>
                <input id="gallery-name" name="name" type="text" required maxlength="120">
                <p class="description">Page slug: <code id="gallery-slug">—</code></p>
                <label for="gallery-zip">Gallery ZIP</label>
                <input id="gallery-zip" name="zip" type="file" accept=".zip,application/zip" required>
                <img class="gallery-upload-koala" src="<?php echo esc_url(plugins_url('assets/koala-upload-ready.png', $this->plugin_file)); ?>" alt="Koala ready for upload" hidden>
                <div class="gallery-actions">
                    <button class="button button-primary" type="submit">Upload and create page</button>
                    <button class="button" id="gallery-cancel" type="button" hidden>Cancel</button>
                </div>
            </form>
            <section id="gallery-progress" hidden aria-live="polite">
                <progress max="100" value="0"></progress>
                <p>Preparing upload…</p>
            </section>
            <div id="gallery-error" class="notice notice-error inline" role="alert" hidden><p></p></div>
            <section id="gallery-success" class="notice notice-success inline" hidden>
                <h2>Client download page created</h2>
                <p><a target="_blank" rel="noopener" data-page-link>Open page</a></p>
                <label>Client password <input data-password readonly></label>
                <button class="button" type="button" data-copy-password>Copy password</button>
            </section>
        </div>
        <?php
    }
}
