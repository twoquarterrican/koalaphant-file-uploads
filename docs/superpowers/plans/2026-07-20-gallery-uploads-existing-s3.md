# Gallery Uploads Existing-S3 Implementation Plan

> **Superseded:** V1 is file distribution only. The active plan is `docs/superpowers/plans/2026-07-20-gallery-distribution-v1.md`.

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the minimum working WordPress gallery-upload plugin against an existing private S3 bucket, with a fast local WordPress-to-remote-S3 iteration loop and no Lambda or infrastructure-as-code.

**Architecture:** An administrator selects a ZIP in WordPress. The browser reads the archive with JSZip, sends the canonical image list to an administrator-only WordPress REST endpoint, and receives short-lived presigned PUT URLs for the original ZIP and each extracted image. After all browser uploads succeed, WordPress creates a password-protected page and stores the image object-key manifest in post metadata; page rendering produces short-lived presigned GET URLs.

**Tech Stack:** WordPress plugin and REST APIs, PHP 8.1, AWS SDK for PHP v3, JSZip 3.10.1, vanilla JavaScript/CSS, PHPUnit 9.6, Vitest, Playwright, Composer, npm, Docker, and `wp-env`.

---

## Deliberate scope

This plan includes only:

- Existing private S3 bucket configured once by the user.
- Existing-bucket CORS and a least-privilege IAM user/role configured manually.
- Administrator-only gallery upload screen.
- Local browser ZIP inspection and extraction; no Lambda.
- Direct presigned PUT of `source.zip` and extracted browser-displayable images.
- WordPress page creation, generated password, stored image manifest, and signed image reads.
- Mounted local WordPress talking to the real remote S3 bucket.
- Fast mocked UI checks plus a real local-WordPress/remote-S3 browser smoke.
- A concrete AI iteration exercise for the parent and daughter to use unchanged.

This plan excludes S3 bucket creation, SAM, CloudFormation, Lambda, S3 event notifications, production hosting automation, thumbnails, client accounts, ordering tools, downloads, archive deletion, and image editing.

## Success criteria

1. The bucket remains private; neither the bucket nor gallery prefix is publicly readable.
2. Only a WordPress user with `manage_options` can open the upload page or obtain presigned URLs.
3. The browser uploads directly to S3; PHP never receives the ZIP or image bytes.
4. `Smith & Jones 2026` produces canonical slug `smith-jones-2026`.
5. S3 receives these keys under a unique prefix:

```text
galleries/smith-jones-2026/<uuid>/source.zip
galleries/smith-jones-2026/<uuid>/images/0001-first-photo.jpg
galleries/smith-jones-2026/<uuid>/images/0002-second-photo.png
```

6. The generated published page has `[gallery_upload]`, a random 16-character WordPress page password, and private post metadata containing only the S3 prefix plus normalized image keys/names.
7. Signed PUTs expire after 15 minutes and signed GETs after 20 minutes.
8. A ZIP can contain at most 500 supported images and 1 GiB of compressed bytes. Supported extensions are `.jpg`, `.jpeg`, `.png`, `.gif`, and `.webp`.
9. Upload concurrency is four images; the UI shows archive-reading, ZIP-upload, image-upload, page-creation, success, and error states.
10. `scripts/dev-start.ps1` starts local WordPress, and `npm run smoke:local-s3` proves the real path from local WordPress through remote S3 to the password-protected page.

## One-time AWS contract

The user supplies these values:

```text
bucket name
bucket region
local origin: http://localhost:8888
production/staging WordPress origin when available
IAM access key ID and secret for a dedicated least-privilege principal
```

The dedicated IAM policy is exactly this shape, with `YOUR_BUCKET` replaced in both resource ARNs:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "GalleryObjectAccess",
      "Effect": "Allow",
      "Action": ["s3:PutObject", "s3:GetObject"],
      "Resource": "arn:aws:s3:::YOUR_BUCKET/galleries/*"
    }
  ]
}
```

`HeadObject` is authorized by `s3:GetObject`; the principal does not need `s3:ListBucket`, bucket-policy administration, public ACLs, or object deletion.

The S3 console CORS JSON is:

```json
[
  {
    "AllowedHeaders": ["content-type", "x-amz-server-side-encryption"],
    "AllowedMethods": ["GET", "PUT", "HEAD"],
    "AllowedOrigins": ["http://localhost:8888", "https://YOUR-WORDPRESS-ORIGIN"],
    "ExposeHeaders": ["ETag"],
    "MaxAgeSeconds": 3600
  }
]
```

The production origin entry is omitted until it has a real value; no wildcard origin is used. S3 Block Public Access remains enabled. Default bucket encryption may remain enabled; each presigned PUT also requests SSE-S3 (`AES256`).

## File map

```text
gallery-uploads.php                       Plugin bootstrap
composer.json                            AWS SDK, autoloading, PHP test dependencies
package.json                             JSZip, Vitest, Playwright, wp-env commands
.wp-env.json                             Mounted local plugin configuration
.wp-env.override.example.json            Local secret/config template
.gitignore                               vendor, node_modules, override, build, test output
phpunit.xml.dist                         PHP test configuration
vitest.config.js                         Browser-module unit test configuration
playwright.config.js                     UI and real-S3 smoke configuration
AGENTS.md                                AI session boundaries and verification contract
src/Config.php                           Bucket, region, prefix, credentials, size limits
src/S3Gateway.php                        Narrow presign/head interface
src/AwsS3Gateway.php                     AWS SDK implementation
src/UploadService.php                    Reservation, key normalization, page creation
src/RestController.php                   Admin-only prepare and complete routes
src/AdminPage.php                        WordPress admin screen and asset data
src/GalleryRenderer.php                  Shortcode and presigned GET image markup
src/Plugin.php                           Hook composition
assets/admin.js                          ZIP reading and concurrent direct uploads
assets/admin.css                         Admin screen presentation
assets/zip-reader.js                     JSZip entry validation and Blob extraction
assets/upload-queue.js                   Four-worker upload queue
tests/php/bootstrap.php                  WordPress test bootstrap
tests/php/test-config.php                Config behavior
tests/php/test-upload-service.php        Keys, reservation, completion, page behavior
tests/php/test-rest-controller.php       Capabilities and request validation
tests/php/test-gallery-renderer.php       Manifest and signed-image output
tests/js/zip-reader.test.js               Archive filtering and normalized entry list
tests/js/upload-queue.test.js             Concurrency, progress, and failure behavior
tests/e2e/admin-upload-ui.spec.js         Fast UI smoke with intercepted boundaries
tests/e2e/local-s3.spec.js                Real local WordPress to remote S3 smoke
tests/fixtures/create-gallery-zip.ps1     Deterministic three-image ZIP
scripts/aws-check.ps1                     Read-only verification of bucket CORS/public block
scripts/dev-start.ps1                     Install dependencies and start local WordPress
scripts/check-fast.ps1                    Tests that make no remote S3 writes
scripts/package-plugin.ps1                Installable plugin ZIP
docs/AWS-SETUP.md                         Exact console and CLI one-time AWS walkthrough
DOGFOOD.md                               Parent/daughter AI iteration exercise and log
README.md                                Daily commands and architecture summary
```

### Task 1: Scaffold configuration and the local environment

**Files:**
- Create: `gallery-uploads.php`
- Create: `composer.json`
- Create: `package.json`
- Create: `.gitignore`
- Create: `.wp-env.json`
- Create: `.wp-env.override.example.json`
- Create: `phpunit.xml.dist`
- Create: `vitest.config.js`
- Create: `src/Config.php`
- Test: `tests/php/test-config.php`

- [ ] **Step 1: Write the failing configuration tests**

Test missing/empty bucket, region, key ID, and secret; default prefix `galleries/`; prefix normalization; default 1 GiB archive limit; and explicit positive override. The expected API is:

```php
$config = GalleryUploads\Config::from_constants();
$this->assertSame('client-galleries', $config->bucket());
$this->assertSame('YOUR_AWS_REGION', $config->region());
$this->assertSame('galleries/', $config->prefix());
$this->assertSame(1073741824, $config->max_zip_bytes());
```

Read these exact WordPress constants:

```text
GALLERY_UPLOADS_S3_BUCKET
GALLERY_UPLOADS_AWS_REGION
GALLERY_UPLOADS_AWS_ACCESS_KEY_ID
GALLERY_UPLOADS_AWS_SECRET_ACCESS_KEY
GALLERY_UPLOADS_AWS_SESSION_TOKEN       optional
GALLERY_UPLOADS_S3_PREFIX              optional, defaults to galleries/
GALLERY_UPLOADS_MAX_ZIP_BYTES          optional, defaults to 1073741824
```

- [ ] **Step 2: Run tests to verify RED**

Run: `composer install; vendor/bin/phpunit tests/php/test-config.php`

Expected: FAIL because `GalleryUploads\Config` does not exist.

- [ ] **Step 3: Implement the minimum scaffold**

Composer PSR-4 maps `GalleryUploads\\` to `src/`, requires PHP `>=8.1` and `aws/aws-sdk-php:^3.300`, and installs PHPUnit for development. npm installs JSZip 3.10.1, Vitest, Playwright, and `@wordpress/env` as development dependencies, with these scripts:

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

`.wp-env.json` mounts `.` as a plugin and sets PHP 8.1. `.wp-env.override.example.json` contains the same seven constant names with obvious non-secret example values. `.wp-env.override.json` is ignored by Git.

- [ ] **Step 4: Run tests to verify GREEN**

Run: `vendor/bin/phpunit tests/php/test-config.php`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit the scaffold**

```powershell
git add gallery-uploads.php composer.json package.json .gitignore .wp-env.json .wp-env.override.example.json phpunit.xml.dist vitest.config.js src/Config.php tests/php
git commit -m "chore: scaffold existing S3 gallery plugin"
```

### Task 2: Read and validate ZIP image entries in the browser

**Files:**
- Create: `assets/zip-reader.js`
- Create: `assets/upload-queue.js`
- Create: `tests/js/zip-reader.test.js`
- Create: `tests/js/upload-queue.test.js`

- [ ] **Step 1: Write failing ZIP-reader tests**

Test that `readGalleryZip(file)` returns an ordered array containing `originalName`, `safeName`, `size`, `mimeType`, and the JSZip entry. Cover nested paths, uppercase extensions, directory entries, macOS metadata, unsupported types, duplicate basenames, zero supported images, more than 500 images, and archive bytes above the configured maximum.

Expected normalization:

```js
[
  {originalName: 'Day 1/First Photo.JPG', safeName: 'first-photo.jpg', mimeType: 'image/jpeg'},
  {originalName: 'Day 2/First Photo.JPG', safeName: 'first-photo-2.jpg', mimeType: 'image/jpeg'}
]
```

JSZip path sanitization is not treated as sufficient validation: reject any entry whose `unsafeOriginalName` includes `..`, begins with `/`, or contains a drive-letter prefix.

- [ ] **Step 2: Run tests to verify RED**

Run: `npm test -- --run tests/js/zip-reader.test.js`

Expected: FAIL because `readGalleryZip` does not exist.

- [ ] **Step 3: Implement ZIP reading and extraction**

Use `JSZip.loadAsync(file)` to inspect the central directory. Filter the five allowed image types, sanitize basenames, resolve collisions deterministically, and expose `entry.async('blob')` only when that entry reaches the upload queue so all decompressed images are not held in memory simultaneously.

- [ ] **Step 4: Write and implement the four-worker queue test-first**

Test `uploadEntries(entries, uploadOne, onProgress, concurrency = 4)` for a hard maximum of four active uploads, ordered progress totals, and immediate stop/new-work suppression after a rejected upload. Implement the smallest worker-pool loop that passes.

Run: `npm test -- --run tests/js/zip-reader.test.js tests/js/upload-queue.test.js`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit client ZIP handling**

```powershell
git add assets/zip-reader.js assets/upload-queue.js tests/js
git commit -m "feat: read gallery archives in the browser"
```

### Task 3: Presign source and image PUTs for administrators

**Files:**
- Create: `src/S3Gateway.php`
- Create: `src/AwsS3Gateway.php`
- Create: `src/UploadService.php`
- Create: `src/RestController.php`
- Test: `tests/php/test-upload-service.php`
- Test: `tests/php/test-rest-controller.php`

- [ ] **Step 1: Write failing upload-service tests**

Use a recording fake for:

```php
interface S3Gateway {
    public function presign_put(string $key, string $content_type, int $expires_seconds): array;
    public function head(string $key): ?array;
    public function presign_get(string $key, int $expires_seconds): string;
}
```

Given the title, ZIP metadata, and canonical browser entry list, assert `prepare()` produces a WordPress UUID, prefix, source upload, and image uploads:

```php
[
    'slug' => 'smith-family',
    'uploadToken' => '<uuid>',
    'prefix' => 'galleries/smith-family/<uuid>/',
    'source' => ['key' => '<prefix>source.zip', 'url' => '<signed>', 'headers' => ['Content-Type' => 'application/zip', 'x-amz-server-side-encryption' => 'AES256']],
    'images' => [
        ['key' => '<prefix>images/0001-first-photo.jpg', 'name' => 'First Photo.JPG', 'url' => '<signed>', 'headers' => ['Content-Type' => 'image/jpeg', 'x-amz-server-side-encryption' => 'AES256']]
    ]
]
```

Reject an empty slug, wrong archive extension, invalid archive size, zero/too many images, unsupported MIME/extension pairs, duplicate submitted safe names, and an existing WordPress page path before calling S3.

- [ ] **Step 2: Run tests to verify RED**

Run: `vendor/bin/phpunit tests/php/test-upload-service.php`

Expected: FAIL because the service and gateway do not exist.

- [ ] **Step 3: Implement AWS presigning and reservation**

Build `S3Client` from `Config`, including the optional session token. Each `PutObject` command includes bucket, constrained key, exact content type, and `ServerSideEncryption => AES256`; `createPresignedRequest` expires after 15 minutes. Store the canonical title, slug, prefix, expected source size, image key/name/type list, and current user ID in a 20-minute transient keyed by a SHA-256 hash of the token.

- [ ] **Step 4: Write failing REST authorization tests**

For `POST /gallery-uploads/v1/uploads`, assert a subscriber receives 403 and an administrator with valid JSON receives 201. The route permission callback is:

```php
public function can_manage(): bool {
    return current_user_can('manage_options');
}
```

Require the standard WordPress REST nonce from browser requests and validate every nested image field server-side.

- [ ] **Step 5: Implement and verify the prepare route**

Register the route on `rest_api_init`, return only presigned URLs/headers and canonical object metadata, and never serialize AWS credentials.

Run: `vendor/bin/phpunit tests/php/test-upload-service.php tests/php/test-rest-controller.php`

Expected: PASS with 0 failures.

- [ ] **Step 6: Commit the signing workflow**

```powershell
git add src/S3Gateway.php src/AwsS3Gateway.php src/UploadService.php src/RestController.php tests/php
git commit -m "feat: presign existing S3 gallery objects"
```

### Task 4: Build the admin upload page and protected page creation

**Files:**
- Create: `src/AdminPage.php`
- Create: `src/Plugin.php`
- Create: `assets/admin.js`
- Create: `assets/admin.css`
- Modify: `src/UploadService.php`
- Modify: `src/RestController.php`
- Test: `tests/php/test-upload-service.php`
- Test: `tests/php/test-rest-controller.php`

- [ ] **Step 1: Write failing completion tests**

`complete(token)` must reject an expired token, a token belonging to another user, a missing source ZIP, and a source byte-size mismatch. On success it inserts:

```php
[
    'post_type' => 'page',
    'post_status' => 'publish',
    'post_title' => 'Smith Family',
    'post_name' => 'smith-family',
    'post_content' => '[gallery_upload]',
    'post_password' => '<random 16 characters>'
]
```

Save `_gallery_upload_s3_prefix` and `_gallery_upload_images` post metadata. The latter is a JSON-safe array of only `key`, `name`, and `mimeType`; it contains no URL, password, credential, or client-supplied unsafe path. Delete the reservation only after page and metadata writes succeed.

- [ ] **Step 2: Run completion tests to verify RED**

Run: `vendor/bin/phpunit tests/php/test-upload-service.php --filter complete`

Expected: FAIL because completion is absent.

- [ ] **Step 3: Implement the admin page and direct-upload flow**

Add `Media > Gallery Uploads` with capability `manage_options`. The page has name, ZIP, canonical slug preview, progress, error, and success/password-copy regions. Enqueue the bundled JSZip browser build and the three project modules only on this page.

`assets/admin.js` performs:

```text
read and validate ZIP locally
POST canonical entry metadata to WordPress prepare route
PUT source ZIP directly to S3
extract/upload images directly to S3 with four workers
POST upload token to WordPress complete route
show generated URL and password
```

Every PUT uses the exact returned signed headers. Do not log URLs, credentials, or the generated password.

- [ ] **Step 4: Implement the complete route and verify GREEN**

Add `POST /gallery-uploads/v1/uploads/(?P<token>[0-9a-f-]{36})/complete`, reuse `can_manage`, confirm the source object with `HeadObject`, create the page, and return `pageId`, `pageUrl`, `password`, `slug`, and `imageCount`.

Run: `vendor/bin/phpunit tests/php/test-upload-service.php tests/php/test-rest-controller.php`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit the working admin flow**

```powershell
git add src/AdminPage.php src/Plugin.php src/UploadService.php src/RestController.php assets/admin.js assets/admin.css tests/php
git commit -m "feat: upload archives and create protected pages"
```

### Task 5: Render the stored private-gallery manifest

**Files:**
- Create: `src/GalleryRenderer.php`
- Modify: `src/Plugin.php`
- Test: `tests/php/test-gallery-renderer.php`

- [ ] **Step 1: Write failing renderer tests**

Cover a non-gallery page, empty manifest, valid manifest, invalid key outside the page prefix, unsupported MIME, and S3 signing failure. A valid result contains escaped figure/image markup, `loading="lazy"`, `decoding="async"`, and a distinct presigned GET for every stored key.

- [ ] **Step 2: Run tests to verify RED**

Run: `vendor/bin/phpunit tests/php/test-gallery-renderer.php`

Expected: FAIL because `GalleryRenderer` does not exist.

- [ ] **Step 3: Implement `[gallery_upload]`**

Read prefix and image metadata only from the current generated page. Revalidate that every key begins with that exact prefix, then presign `GetObject` for 20 minutes. Escape all output with WordPress functions and emit a small responsive CSS grid. Do not expose a public manifest endpoint.

- [ ] **Step 4: Run tests to verify GREEN**

Run: `vendor/bin/phpunit tests/php/test-gallery-renderer.php`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit rendering**

```powershell
git add src/GalleryRenderer.php src/Plugin.php tests/php/test-gallery-renderer.php
git commit -m "feat: render private S3 gallery pages"
```

### Task 6: Walk through existing-bucket setup and build the daily loop

**Files:**
- Create: `docs/AWS-SETUP.md`
- Create: `scripts/aws-check.ps1`
- Create: `scripts/dev-start.ps1`
- Create: `scripts/check-fast.ps1`
- Create: `tests/fixtures/create-gallery-zip.ps1`
- Create: `tests/e2e/admin-upload-ui.spec.js`
- Create: `tests/e2e/local-s3.spec.js`
- Create: `playwright.config.js`
- Create: `scripts/package-plugin.ps1`
- Create: `AGENTS.md`
- Create: `DOGFOOD.md`
- Create: `README.md`

- [ ] **Step 1: Write the exact one-time AWS walkthrough**

`docs/AWS-SETUP.md` walks the user through, in this order:

1. Confirm the existing bucket name/region and Block Public Access.
2. Paste the exact CORS JSON from this plan, initially with only `http://localhost:8888`.
3. Create a dedicated IAM policy from this plan and attach it to a dedicated IAM user or host role.
4. If an IAM user is needed, create one access key and copy it once; do not put it in WordPress options or tracked files.
5. Copy `.wp-env.override.example.json` to `.wp-env.override.json` and enter bucket, region, access key ID, and secret.
6. Run `scripts/aws-check.ps1 -Bucket <name> -Region <region>` using an AWS CLI administrator profile. The script performs only `head-bucket`, `get-public-access-block`, and `get-bucket-cors`, then prints pass/fail checks for the local origin and required methods/headers.
7. Start WordPress and run the real S3 smoke.
8. Later, add the exact deployed WordPress origin to CORS and place the same constants in server environment/wp-config rather than the database.

- [ ] **Step 2: Write the failing fast and real browser smokes**

The fast test intercepts prepare, all PUTs, and complete, then asserts local ZIP parsing, progress, canonical slug, success URL, and password. It makes no S3 writes.

The real test requires `.wp-env.override.json`, logs into local WordPress, uploads the deterministic three-image ZIP without intercepting requests, captures the generated URL/password, opens a fresh browser context, confirms the password form, unlocks it, and asserts three signed S3 images load successfully. Its gallery name is `Smoke <UTC timestamp>` so every run has a unique page and S3 prefix.

Run: `npm run smoke:ui`

Expected before implementation: FAIL because the admin UI does not exist.

- [ ] **Step 3: Implement the local commands**

`scripts/dev-start.ps1` checks Docker, PHP, Composer, Node, and npm; runs `composer install` and `npm install`; requires `.wp-env.override.json`; starts wp-env; activates the plugin; and prints `http://localhost:8888/wp-admin/upload.php?page=gallery-uploads`.

`scripts/check-fast.ps1` runs:

```powershell
composer validate --strict
vendor/bin/phpunit
npm test -- --run
npm run smoke:ui
Get-ChildItem -Recurse -Filter *.php | Where-Object FullName -NotMatch '[\\/]vendor[\\/]' | ForEach-Object { php -l $_.FullName }
```

The daily commands are:

```powershell
pwsh -File scripts/dev-start.ps1
pwsh -File scripts/check-fast.ps1
npm run smoke:local-s3
```

- [ ] **Step 4: Add packaging and AI guardrails**

`scripts/package-plugin.ps1` creates `build/gallery-uploads.zip` containing only `gallery-uploads.php`, `src/`, `assets/`, and production `vendor/`. `AGENTS.md` instructs AI sessions to preserve the S3 key/post-meta contract, keep appearance work in the admin files, write a failing test for behavior changes, run `scripts/check-fast.ps1`, and never print or track credentials/presigned URLs/passwords.

- [ ] **Step 5: Dogfood the actual daughter workflow**

`DOGFOOD.md` contains this exact first exercise:

```text
1. Run scripts/dev-start.ps1 and open the printed admin URL.
2. Upload the sample ZIP once and run npm run smoke:local-s3 to establish the baseline.
3. Start a fresh AI session and ask:
   "Make the Gallery Uploads success panel friendlier for a photography client.
   Change only copy/presentation, update the UI smoke assertion, and run
   scripts/check-fast.ps1 before handing it back. Preserve upload behavior."
4. Review git diff; expect only AdminPage.php, admin.js, admin.css, and the UI smoke.
5. Run scripts/check-fast.ps1 yourself and refresh the local admin page.
6. Run npm run smoke:local-s3 to prove the real remote-S3 path still works.
7. Keep or revert the presentation change, then record the prompt, changed files,
   fast-check result, real-S3 result, and any confusing instruction in the Dogfood log.
```

Also include safe follow-up exercises for helper copy, progress styling, and mobile layout.

- [ ] **Step 6: Run fresh final verification**

Require all commands to exit 0:

```powershell
pwsh -File scripts/aws-check.ps1 -Bucket <configured-bucket> -Region <configured-region>
pwsh -File scripts/dev-start.ps1
pwsh -File scripts/check-fast.ps1
npm run smoke:local-s3
pwsh -File scripts/package-plugin.ps1
```

Inspect the plugin ZIP and confirm it excludes tests, docs, local overrides, node modules, and build tooling.

- [ ] **Step 7: Commit the working handoff**

```powershell
git add docs scripts tests/e2e tests/fixtures playwright.config.js AGENTS.md DOGFOOD.md README.md
git commit -m "docs: add existing S3 setup and dogfood loop"
```

## Self-review

- Requirement coverage: administrator-only UI is Tasks 3/4; presigned existing-S3 upload is Tasks 2/3/4; slug normalization and protected page creation are Tasks 3/4; gallery viewing is Task 5; one-time manual AWS setup and local WordPress/remote-S3 iteration are Task 6.
- Architecture consistency: there is no Lambda, event notification, SAM template, generated bucket, S3 manifest, or public object. The browser derives image names and uploads extracted blobs; WordPress post metadata is the manifest.
- Credential boundary: secrets live only in ignored local wp-env override or production server configuration, are used only by PHP, and never reach admin JavaScript or generated pages.
- Practical constraint: client-side extraction is ideal for these working bones but consumes browser CPU/memory. The 1 GiB/500-image caps make that tradeoff explicit; thumbnails or server-side processing can be a later project if real galleries expose performance limits.
