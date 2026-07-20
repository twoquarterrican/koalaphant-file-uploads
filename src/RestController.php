<?php

declare(strict_types=1);

namespace GalleryUploads;

use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class RestController
{
    public function __construct(private UploadService $uploads)
    {
    }

    public function register(): void
    {
        $permission = static fn (): bool => current_user_can('manage_options');
        register_rest_route('gallery-uploads/v1', '/uploads', [
            'methods' => 'POST', 'callback' => [$this, 'initiate'], 'permission_callback' => $permission,
        ]);
        register_rest_route('gallery-uploads/v1', '/uploads/(?P<token>[a-f0-9-]+)', [
            ['methods' => 'DELETE', 'callback' => [$this, 'abort'], 'permission_callback' => $permission],
        ]);
        register_rest_route('gallery-uploads/v1', '/uploads/(?P<token>[a-f0-9-]+)/parts', [
            'methods' => 'POST', 'callback' => [$this, 'parts'], 'permission_callback' => $permission,
        ]);
        register_rest_route('gallery-uploads/v1', '/uploads/(?P<token>[a-f0-9-]+)/complete', [
            'methods' => 'POST', 'callback' => [$this, 'complete'], 'permission_callback' => $permission,
        ]);
    }

    public function initiate(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn () => $this->uploads->initiate(
            (string) $request->get_param('name'),
            (string) $request->get_param('filename'),
            (int) $request->get_param('size')
        ));
    }

    public function parts(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn () => ['parts' => $this->uploads->sign_parts(
            (string) $request['token'],
            (array) $request->get_param('partNumbers')
        )]);
    }

    public function complete(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn () => $this->uploads->complete(
            (string) $request['token'],
            (array) $request->get_param('parts')
        ));
    }

    public function abort(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $this->uploads->abort((string) $request['token']);
            return ['aborted' => true];
        });
    }

    private function respond(callable $callback): WP_REST_Response|WP_Error
    {
        try {
            return new WP_REST_Response($callback());
        } catch (Throwable $error) {
            return new WP_Error('gallery_upload_error', $error->getMessage(), ['status' => 400]);
        }
    }
}
