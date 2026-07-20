# Gallery Distribution V1 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build an administrator-only WordPress workflow that sends a large ZIP directly to an existing private S3 bucket and automatically creates a password-protected client download page.

**Architecture:** WordPress authenticates the administrator, normalizes the gallery slug, initiates and completes an S3 multipart upload, and creates the protected page. The browser uploads unchanged `File.slice()` chunks directly to presigned S3 `UploadPart` URLs with bounded concurrency; it never opens, indexes, or decompresses the ZIP. The client download button reaches a WordPress redirect handler that validates the page-password cookie and generates a fresh short-lived S3 GET URL.

**Tech Stack:** WordPress plugin and REST APIs, PHP 8.1, AWS SDK for PHP v3, vanilla JavaScript/CSS, PHPUnit 9.6, Vitest, Playwright, Composer, npm, Docker, and `wp-env`.

---

## V1 boundary

Included:

- Existing private S3 bucket.
- One-time manual bucket CORS, IAM, and incomplete-multipart lifecycle setup.
- Administrator-only WordPress page.
- Name-to-slug normalization.
- Resumable/retryable multipart ZIP upload without inspecting ZIP contents.
- Automatic published WordPress page with a random 16-character page password.
- Password-gated download button for the original ZIP.
- Local mounted WordPress talking to the real remote S3 bucket.
- Fast checks and a real remote-S3 browser smoke test.
- Daughter-facing AI iteration instructions.

Explicitly deferred to V2:

- Opening or reading ZIP entries.
- Extracting images.
- Image-name manifests.
- Lambda, Fargate, S3 events, or queues.
- Visible image gallery, thumbnails, ordering, captions, and client accounts.

## Success criteria

1. Selecting a ZIP never invokes `arrayBuffer()`, JSZip, `FileReader`, or decompression. Upload parts are created with `file.slice(start, end)`.
2. The browser holds at most four part blobs/requests in flight.
3. Part size is `max(64 MiB, ceil(fileSize / 10000))`, rounded up to the next MiB, keeping every upload within S3's 10,000-part maximum.
4. Every non-final part is at least 5 MiB; a single small ZIP still works as a one-part multipart upload.
5. The key is `live/galleries/<slug>/<wordpress-uuid>/<sanitized-original-name>.zip`.
6. Only `manage_options` users can initiate, presign parts, complete, or abort uploads.
7. The protected page is created only after S3 successfully completes the multipart upload and `HeadObject` confirms the expected byte size.
8. The page stores only S3 key, original filename, byte size, and created timestamp in private post metadata.
9. The download endpoint calls `post_password_required($post)` before signing and redirecting; a signed-out client without the correct password cannot obtain an S3 URL.
10. Download URLs expire after 15 minutes and force `Content-Disposition: attachment` with a sanitized filename.
11. Failed/cancelled browser uploads call the WordPress abort endpoint; the bucket also aborts incomplete multipart uploads after one day.
12. `npm run smoke:local-s3` uploads a multi-part fixture through local WordPress, unlocks the generated page, downloads the ZIP, and verifies its byte size and checksum.

## One-time existing-bucket contract

The WordPress AWS principal receives:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "GalleryZipDistribution",
      "Effect": "Allow",
      "Action": [
        "s3:PutObject",
        "s3:GetObject",
        "s3:AbortMultipartUpload",
        "s3:ListMultipartUploadParts"
      ],
      "Resource": "arn:aws:s3:::YOUR_BUCKET_NAME/live/galleries/*"
    }
  ]
}
```

The browser requires this S3 CORS rule; add the deployed WordPress origin later and never use `*`:

```json
[
  {
    "AllowedHeaders": ["content-type"],
    "AllowedMethods": ["PUT"],
    "AllowedOrigins": ["http://localhost:8888"],
    "ExposeHeaders": ["ETag"],
    "MaxAgeSeconds": 3600
  }
]
```

The bucket remains private with Block Public Access enabled. Add an S3 lifecycle rule scoped to `live/galleries/` with `AbortIncompleteMultipartUpload.DaysAfterInitiation = 1`; it removes abandoned parts, not completed ZIP objects.

## File map

```text
gallery-uploads.php                       Plugin bootstrap
composer.json                            AWS SDK and PHP test dependencies
package.json                             Vitest, Playwright, wp-env commands
.wp-env.json                             Mounted local plugin
.wp-env.override.example.json            Local secret/config template
.gitignore                               Secrets, dependencies, build/test output
phpunit.xml.dist                         PHP tests
vitest.config.js                         JavaScript unit tests
playwright.config.js                     Browser smokes
AGENTS.md                                AI session boundaries
src/Config.php                           Existing bucket, region, prefix, credentials
src/S3Gateway.php                        Multipart/head/download-signing interface
src/AwsS3Gateway.php                     AWS SDK implementation
src/UploadService.php                    Reservations and multipart lifecycle
src/RestController.php                   Admin-only upload endpoints
src/AdminPage.php                        Admin form and asset data
src/DownloadController.php               Password-checking download redirect
src/Plugin.php                           Hook composition
assets/admin.js                          Chunking, concurrency, retry, progress, cancel
assets/admin.css                         Admin presentation
assets/multipart-upload.js               Pure chunk/queue functions
tests/php/bootstrap.php                  WordPress test bootstrap
tests/php/test-config.php                Configuration validation
tests/php/test-upload-service.php        Multipart lifecycle and protected-page creation
tests/php/test-rest-controller.php       Capability and input validation
tests/php/test-download-controller.php   Password gate and signed redirect
tests/js/multipart-upload.test.js         Part sizing, slicing, retry, progress, cancel
tests/e2e/admin-upload-ui.spec.js         Fast intercepted UI smoke
tests/e2e/local-s3.spec.js                Real local WordPress/remote-S3 smoke
tests/fixtures/create-large-zip.ps1       Deterministic compressible multipart fixture
scripts/aws-check.ps1                     Read-only CORS/public-block/lifecycle checks
scripts/dev-start.ps1                     Start local mounted WordPress
scripts/check-fast.ps1                    Checks without remote S3 writes
scripts/package-plugin.ps1                Installable plugin ZIP
docs/AWS-SETUP.md                         Console-first one-time AWS walkthrough
DOGFOOD.md                               Parent/daughter iteration exercise and log
README.md                                Architecture and daily commands
```

### Task 1: Scaffold plugin configuration and S3 gateway

**Files:**
- Create: `gallery-uploads.php`
- Create: `composer.json`
- Create: `package.json`
- Create: `.wp-env.json`
- Create: `.wp-env.override.example.json`
- Create: `.gitignore`
- Create: `phpunit.xml.dist`
- Create: `vitest.config.js`
- Create: `src/Config.php`
- Create: `src/S3Gateway.php`
- Create: `src/AwsS3Gateway.php`
- Test: `tests/php/test-config.php`

- [ ] **Step 1: Write failing configuration tests**

Test missing/empty bucket, region, access-key ID, and secret; default prefix `live/galleries/`; normalized custom prefix; and optional session token. The public API is:

```php
$config = GalleryUploads\Config::from_constants();
$this->assertSame('client-files', $config->bucket());
$this->assertSame('YOUR_AWS_REGION', $config->region());
$this->assertSame('live/galleries/', $config->prefix());
```

Read exactly:

```text
GALLERY_UPLOADS_S3_BUCKET
GALLERY_UPLOADS_AWS_REGION
GALLERY_UPLOADS_AWS_ACCESS_KEY_ID
GALLERY_UPLOADS_AWS_SECRET_ACCESS_KEY
GALLERY_UPLOADS_AWS_SESSION_TOKEN     optional
GALLERY_UPLOADS_S3_PREFIX            optional, default live/galleries/
```

- [ ] **Step 2: Run tests to verify RED**

Run: `composer install; vendor/bin/phpunit tests/php/test-config.php`

Expected: FAIL because `GalleryUploads\Config` does not exist.

- [ ] **Step 3: Implement scaffold and narrow gateway**

Composer requires PHP `>=8.1`, `aws/aws-sdk-php:^3.300`, and development PHPUnit. npm installs Vitest, Playwright, and `@wordpress/env`, with these scripts:

```json
{
  "scripts": {
    "dev": "wp-env start",
    "dev:stop": "wp-env stop",
    "test": "vitest",
    "smoke:ui": "playwright test tests/e2e/admin-upload-ui.spec.js",
    "smoke:local-s3": "playwright test tests/e2e/local-s3.spec.js"
  }
}
```

Define:

```php
interface S3Gateway {
    public function initiate(string $key, string $filename): string;
    public function presign_part(string $key, string $upload_id, int $part_number, int $expires_seconds): string;
    public function complete(string $key, string $upload_id, array $parts): void;
    public function abort(string $key, string $upload_id): void;
    public function head(string $key): ?array;
    public function presign_download(string $key, string $filename, int $expires_seconds): string;
}
```

`AwsS3Gateway` uses the configured private bucket and AWS SDK. Initiation sets `ContentType => application/zip`, `ServerSideEncryption => AES256`, and attachment metadata. Download signing sets `ResponseContentDisposition` to an RFC-safe attachment filename.

- [ ] **Step 4: Run tests to verify GREEN**

Run: `vendor/bin/phpunit tests/php/test-config.php`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit scaffold**

```powershell
git add gallery-uploads.php composer.json package.json .wp-env.json .wp-env.override.example.json .gitignore phpunit.xml.dist vitest.config.js src tests/php
git commit -m "chore: scaffold gallery ZIP distribution plugin"
```

### Task 2: Implement the administrator-only multipart control plane

**Files:**
- Create: `src/UploadService.php`
- Create: `src/RestController.php`
- Test: `tests/php/test-upload-service.php`
- Test: `tests/php/test-rest-controller.php`

- [ ] **Step 1: Write failing initiation tests**

`UploadService::initiate($name, $filename, $size)` must reject an empty normalized slug, non-ZIP filename, non-positive size, size above S3's supported object maximum, and an existing WordPress page path. Happy path returns:

```php
[
    'token' => '<wordpress uuid>',
    'slug' => 'smith-family',
    'key' => 'live/galleries/smith-family/<uuid>/smith-family-gallery.zip',
    'partSize' => 67108864,
    'partCount' => 24,
]
```

Store user ID, title, canonical slug, sanitized filename, size, key, S3 upload ID, part size/count, and creation time in a 24-hour transient keyed by the token hash.

- [ ] **Step 2: Run initiation tests to verify RED**

Run: `vendor/bin/phpunit tests/php/test-upload-service.php --filter initiate`

Expected: FAIL because `UploadService` does not exist.

- [ ] **Step 3: Implement initiation and batch part signing**

Part size formula:

```php
$minimum = 64 * 1024 * 1024;
$required = (int) ceil($file_size / 10000);
$part_size = max($minimum, (int) (ceil($required / 1048576) * 1048576));
```

`sign_parts(token, part_numbers)` validates ownership, expiry, unique integers from 1 through `partCount`, and a maximum batch of 20, then returns `{partNumber,url}` entries expiring after 15 minutes.

- [ ] **Step 4: Write failing REST authorization/input tests**

Register:

```text
POST   /gallery-uploads/v1/uploads
POST   /gallery-uploads/v1/uploads/<token>/parts
POST   /gallery-uploads/v1/uploads/<token>/complete
DELETE /gallery-uploads/v1/uploads/<token>
```

Every route uses `current_user_can('manage_options')`. Assert subscribers receive 403, missing REST nonce is rejected by WordPress cookie authentication, and malformed nested part data returns 400.

- [ ] **Step 5: Implement routes and verify GREEN**

Return no AWS credential or S3 upload ID to JavaScript. WordPress retains the upload ID in the transient. Complete accepts only ordered `{partNumber,eTag}` records, verifies count/range/no duplicates, calls S3 completion, checks final byte size, and then creates the protected page. Abort calls S3 abort and removes the transient; repeated abort is idempotent from the browser's perspective.

Run: `vendor/bin/phpunit tests/php/test-upload-service.php tests/php/test-rest-controller.php`

Expected: PASS with 0 failures.

- [ ] **Step 6: Commit control plane**

```powershell
git add src/UploadService.php src/RestController.php tests/php
git commit -m "feat: control multipart gallery ZIP uploads"
```

### Task 3: Stream file slices directly from browser to S3

**Files:**
- Create: `assets/multipart-upload.js`
- Create: `assets/admin.js`
- Create: `assets/admin.css`
- Create: `src/AdminPage.php`
- Create: `src/Plugin.php`
- Test: `tests/js/multipart-upload.test.js`

- [ ] **Step 1: Write failing JavaScript tests**

Test `buildParts(fileSize, partSize)` boundaries, including empty input rejection, one small final part, exact boundaries, and 10,000 parts. Test `uploadMultipart` with four active XHRs maximum, batch signing of at most 20 part numbers, per-part retry twice, ETag collection, aggregate byte progress, user cancellation, and abort callback after terminal failure.

Assert production modules never call `arrayBuffer`, `text`, JSZip, or `FileReader`.

- [ ] **Step 2: Run tests to verify RED**

Run: `npm test -- --run tests/js/multipart-upload.test.js`

Expected: FAIL because the module does not exist.

- [ ] **Step 3: Implement bounded multipart uploads**

For each part use only:

```js
const start = (partNumber - 1) * partSize;
const end = Math.min(file.size, start + partSize);
const body = file.slice(start, end);
```

Upload with `XMLHttpRequest` so progress and ETag response headers are available. Keep four workers, request URLs in batches, retry a failed part with a freshly signed URL, and call WordPress complete only after all ETags exist.

- [ ] **Step 4: Implement the admin screen**

Add `Media > Gallery Uploads` with `manage_options`. Render gallery name, ZIP selector, canonical slug preview, progress bar, transferred/total bytes, cancel button, accessible error region, and success panel containing page URL/password-copy controls. Enqueue assets only on this screen and pass REST URL, nonce, and four-worker configuration through JSON.

- [ ] **Step 5: Run JavaScript and PHP admin tests**

Run:

```powershell
npm test -- --run tests/js/multipart-upload.test.js
vendor/bin/phpunit tests/php/test-rest-controller.php
```

Expected: PASS with 0 failures.

- [ ] **Step 6: Commit browser upload**

```powershell
git add assets src/AdminPage.php src/Plugin.php tests/js
git commit -m "feat: upload large ZIPs with bounded browser memory"
```

### Task 4: Create the protected download page and fresh redirect

**Files:**
- Modify: `src/UploadService.php`
- Create: `src/DownloadController.php`
- Modify: `src/Plugin.php`
- Test: `tests/php/test-upload-service.php`
- Test: `tests/php/test-download-controller.php`

- [ ] **Step 1: Write failing page-creation tests**

After successful S3 completion, insert:

```php
[
    'post_type' => 'page',
    'post_status' => 'publish',
    'post_title' => 'Smith Family',
    'post_name' => 'smith-family',
    'post_content' => '[gallery_download]',
    'post_password' => '<random 16 characters>'
]
```

Save `_gallery_upload_s3_key`, `_gallery_upload_filename`, `_gallery_upload_size`, and `_gallery_upload_created_at`. Return `pageId`, `pageUrl`, `password`, `slug`, and formatted bytes. Delete the transient only after all writes succeed.

- [ ] **Step 2: Run page tests to verify RED**

Run: `vendor/bin/phpunit tests/php/test-upload-service.php --filter complete`

Expected: FAIL because protected page creation is absent.

- [ ] **Step 3: Write failing download-gate tests**

Register `[gallery_download]` as a stable WordPress `admin-post.php?action=gallery_download&post_id=<id>` link. Test missing/invalid post, non-generated page, `post_password_required() === true`, valid password cookie, and S3 signing failure. Only the valid-password case calls `presign_download` and redirects to the returned HTTPS S3 URL.

- [ ] **Step 4: Implement download redirect and verify GREEN**

Hook both `admin_post_gallery_download` and `admin_post_nopriv_gallery_download`. Verify the generated-page metadata and password cookie, sign for 15 minutes, set `Cache-Control: no-store`, and issue the redirect. The shortcode prints escaped filename/size plus one “Download gallery ZIP” button; it never embeds an S3 URL.

Run: `vendor/bin/phpunit tests/php/test-upload-service.php tests/php/test-download-controller.php`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit download distribution**

```powershell
git add src/UploadService.php src/DownloadController.php src/Plugin.php tests/php
git commit -m "feat: create protected ZIP download pages"
```

### Task 5: Walk through AWS once and dogfood local WordPress with remote S3

**Files:**
- Create: `docs/AWS-SETUP.md`
- Create: `scripts/aws-check.ps1`
- Create: `scripts/dev-start.ps1`
- Create: `scripts/check-fast.ps1`
- Create: `scripts/package-plugin.ps1`
- Create: `tests/fixtures/create-large-zip.ps1`
- Create: `tests/e2e/admin-upload-ui.spec.js`
- Create: `tests/e2e/local-s3.spec.js`
- Create: `playwright.config.js`
- Create: `AGENTS.md`
- Create: `DOGFOOD.md`
- Create: `README.md`

- [ ] **Step 1: Write the exact console-first AWS walkthrough**

`docs/AWS-SETUP.md` directs the user to:

1. Confirm bucket region and Block Public Access.
2. Add the CORS JSON in this plan.
3. Create/attach the IAM policy in this plan to a dedicated principal.
4. Add a `live/galleries/` lifecycle rule aborting incomplete multipart uploads after one day without expiring completed objects.
5. Copy `.wp-env.override.example.json` to ignored `.wp-env.override.json` and enter bucket, region, key ID, and secret.
6. Run the read-only `aws-check.ps1`, which calls `head-bucket`, `get-public-access-block`, `get-bucket-cors`, and `get-bucket-lifecycle-configuration`, then reports each expected setting.

- [ ] **Step 2: Write fast and real browser smokes**

Fast smoke intercepts WordPress routes and S3 part PUTs, proving slug, progress, cancellation, completion, URL, and password without remote writes.

Real smoke creates a sparse/compressible fixture larger than 128 MiB so it uses at least three 64 MiB parts, uploads through local WordPress to real S3, unlocks the resulting page in a fresh browser context, downloads through the WordPress redirect, and verifies exact byte size plus SHA-256 checksum.

- [ ] **Step 3: Implement daily commands**

`scripts/dev-start.ps1` verifies Docker/PHP/Composer/Node/npm, requires `.wp-env.override.json`, installs dependencies, starts wp-env, activates the plugin, and prints the admin URL.

`scripts/check-fast.ps1` runs:

```powershell
composer validate --strict
vendor/bin/phpunit
npm test -- --run
npm run smoke:ui
Get-ChildItem -Recurse -Filter *.php | Where-Object FullName -NotMatch '[\\/]vendor[\\/]' | ForEach-Object { php -l $_.FullName }
```

Daily loop:

```powershell
pwsh -File scripts/dev-start.ps1
pwsh -File scripts/check-fast.ps1
npm run smoke:local-s3
```

- [ ] **Step 4: Add package and AI handoff**

Package only plugin bootstrap, `src/`, `assets/`, and production `vendor/` into `build/gallery-uploads.zip`. `AGENTS.md` prohibits ZIP inspection/extraction in V1, preserves REST/S3/post-meta contracts, requires failing tests for behavior changes, and requires `scripts/check-fast.ps1` before handoff.

`DOGFOOD.md` first exercise is presentation-only:

```text
Start local WordPress and run the real-S3 smoke once.
Ask a fresh AI session to improve only upload progress copy/styling, update the fast UI smoke,
preserve multipart behavior, and run scripts/check-fast.ps1.
Review the diff, rerun fast checks, then rerun smoke:local-s3.
Record prompt, changed files, checks, real-S3 result, and confusing steps before handoff.
```

- [ ] **Step 5: Run fresh final verification**

Require:

```powershell
pwsh -File scripts/aws-check.ps1 -Bucket <bucket> -Region <region>
pwsh -File scripts/dev-start.ps1
pwsh -File scripts/check-fast.ps1
npm run smoke:local-s3
pwsh -File scripts/package-plugin.ps1
```

Expected: every command exits 0; the downloaded fixture checksum matches; the plugin ZIP contains runtime files only.

- [ ] **Step 6: Commit handoff**

```powershell
git add docs scripts tests/e2e tests/fixtures playwright.config.js AGENTS.md DOGFOOD.md README.md
git commit -m "docs: add AWS setup and ZIP distribution dogfood loop"
```

## Self-review

- Requirement coverage: admin-only page and slug are Tasks 2/3; huge direct-to-S3 upload is Tasks 2/3; protected client page is Task 4; one-time AWS setup and local-to-remote iteration are Task 5.
- V1 boundary: no code reads archive contents. The ZIP remains one private S3 object and is distributed as one download.
- Large-file correctness: multipart upload, dynamic part sizing, four-part concurrency, retry, abort, exposed ETags, and incomplete-upload lifecycle are all explicit.
- Credential boundary: AWS secrets exist only in ignored local configuration or server configuration and never reach JavaScript, page HTML, logs, or WordPress options.
- V2 seam: the stable S3 key/post metadata can later feed an extraction job without changing V1 uploads or client download behavior.
