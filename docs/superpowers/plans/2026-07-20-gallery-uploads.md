# Gallery Uploads Implementation Plan

> **Superseded:** The existing-bucket, no-Lambda plan is now the active plan: `docs/superpowers/plans/2026-07-20-gallery-uploads-existing-s3.md`.

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build an administrator-only WordPress plugin that uploads a ZIP directly to private S3, creates a password-protected client page, and renders the images extracted from that ZIP.

**Architecture:** WordPress is the control plane: it authenticates administrators, normalizes names, signs a short-lived S3 PUT, confirms the resulting object, creates the protected page, and signs short-lived image GETs. The browser sends the ZIP directly to S3. An S3-triggered Python Lambda safely extracts supported images into a unique gallery prefix and writes `manifest.json`, which the generated WordPress page renders through a shortcode.

**Tech Stack:** WordPress plugin APIs and REST API, PHP 8.1, AWS SDK for PHP v3, vanilla JavaScript, CSS, Python 3.13 Lambda, boto3, AWS SAM, PHPUnit 9.6, Python unittest, Playwright, Composer, `wp-env` for local WordPress iteration.

---

## Assumptions and success criteria

- The repository is a new plugin project; it does not modify a theme.
- WordPress runs PHP 8.1 or newer and can use a Composer-built plugin ZIP containing `vendor/`.
- The S3 bucket remains private. AWS credentials are supplied through the AWS SDK default credential chain (environment variables, container/instance role, or host profile), never entered into the WordPress UI.
- A gallery archive contains browser-displayable `.jpg`, `.jpeg`, `.png`, `.gif`, or `.webp` images. Directory structure inside the ZIP is flattened into stable, collision-safe object keys.
- The default limit is 1 GiB per ZIP, 1,000 images, 2 GiB total uncompressed data, and a 100:1 maximum aggregate compression ratio.
- The generated page is published only after WordPress confirms the uploaded object exists in S3 and matches the expected upload token and size.
- A successful response returns the generated page URL and a random 16-character page password exactly once so the administrator can copy them.
- Only users with `manage_options` can open the admin screen or call either upload REST endpoint.
- S3 upload URLs expire after 15 minutes; image-view URLs expire after 20 minutes.
- If extraction is still running, the client page shows a neutral processing message. If `error.json` exists, it shows a generic unavailable message and leaves details in the WordPress debug log.
- The first deployment creates a dedicated staging S3 bucket in the same AWS SAM stack as the Lambda. Wiring an arbitrary existing bucket is excluded from the first milestone because SAM S3 events require the bucket to be declared in the same template.
- WordPress deployment has two supported paths: universal manual upload of `build/gallery-uploads.zip`, and optional WP-CLI-over-SSH deployment when the hosting provider exposes SSH. The repository cannot safely choose the latter until the staging host and WordPress path are known.

## What “working bones” means

Milestone 1 is intentionally narrow. It is complete when all of the following are true:

1. `scripts/dev-start.ps1` starts a mounted local WordPress plugin and prints the admin URL.
2. `scripts/check-fast.ps1` runs all tests that need neither AWS nor a deployed WordPress site.
3. `scripts/deploy-aws.ps1` creates or updates a staging bucket, Lambda, event notification, CORS policy, encryption, and IAM permissions through one SAM stack.
4. `scripts/package-plugin.ps1` creates the installable WordPress ZIP.
5. The ZIP can be installed on a staging WordPress site through wp-admin; `scripts/deploy-wordpress.ps1` additionally supports WP-CLI over SSH when configured.
6. `scripts/smoke-infrastructure.ps1` proves that a sample gallery ZIP becomes a valid S3 `manifest.json`.
7. `npm run smoke:ui` proves the local admin interaction with mocked network boundaries in under one minute.
8. `npm run smoke:staging` logs into staging WordPress, uploads a real ZIP through the real presigned URL, copies the generated password, opens a signed-out browser context, unlocks the client page, and verifies all sample images render.
9. `DOGFOOD.md` gives you and your daughter the same AI iteration loop; there is no separate maintainer-only process.

This milestone does not add gallery ordering, visual theme controls, client accounts, thumbnail generation, archive retention policies, or support for an existing production bucket. Those are iteration tasks after the bones pass the staging smoke test.

## File map

```text
gallery-uploads.php                         Plugin bootstrap and constants
composer.json                              PHP runtime and test dependencies
phpunit.xml.dist                           WordPress test-suite configuration
.wp-env.json                               Local WordPress and tests environments
.wp-env.override.example.json              Dummy local config and staging config shape
.gitignore                                 Local dependencies and build output
package.json                               wp-env and Playwright commands
playwright.config.js                       Local and staging browser-smoke configuration
AGENTS.md                                  Project guardrails and exact AI verification commands
src/Plugin.php                             Hook registration/composition root
src/Config.php                             Validated wp-config constants
src/S3Gateway.php                          Narrow S3 interface used by services
src/AwsS3Gateway.php                       AWS SDK implementation and presigning
src/UploadService.php                      Prepare/complete upload workflow
src/AdminPage.php                          Admin menu, markup, assets
src/RestController.php                     Authenticated REST endpoints
src/GalleryRenderer.php                    Shortcode and private signed image URLs
assets/admin.js                            Name/slug preview, PUT, completion UI
assets/admin.css                           Small isolated admin styles
tests/bootstrap.php                        WordPress integration-test bootstrap
tests/test-config.php                      Configuration validation
tests/test-upload-service.php              Slug, token, S3 confirmation, page creation
tests/test-rest-controller.php             Capability and input contract
tests/test-gallery-renderer.php             Password/manifest/render states
infrastructure/gallery_processor/handler.py Safe ZIP extraction and manifest writer
infrastructure/gallery_processor/test_handler.py ZIP safety and manifest tests
infrastructure/gallery_processor/requirements-dev.txt Python test tooling
infrastructure/template.yaml               Deployable bucket, Lambda, event, CORS, IAM, outputs
tests/e2e/admin-upload-ui.spec.js           Fast local UI smoke with network interception
tests/e2e/gallery-staging.spec.js           Real staging end-to-end browser smoke
tests/fixtures/create-gallery-zip.ps1       Reproducible three-image sample ZIP
README.md                                  Local loop, installation, AWS and CORS setup
DOGFOOD.md                                 Parent/daughter AI iteration walkthrough
scripts/dev-start.ps1                      Install dependencies and start mounted local WordPress
scripts/check-fast.ps1                     PHP, JavaScript, and Python fast checks
scripts/deploy-aws.ps1                     Noninteractive SAM build/deploy and stack outputs
scripts/deploy-wordpress.ps1               Optional WP-CLI-over-SSH plugin deployment
scripts/package-plugin.ps1                 Reproducible distributable plugin ZIP
scripts/smoke-infrastructure.ps1            Upload fixture and poll for a valid manifest
```

### Task 1: Scaffold the plugin and configuration contract

**Files:**
- Create: `gallery-uploads.php`
- Create: `composer.json`
- Create: `phpunit.xml.dist`
- Create: `.wp-env.json`
- Create: `.gitignore`
- Create: `src/Config.php`
- Create: `tests/bootstrap.php`
- Test: `tests/test-config.php`

- [ ] **Step 1: Write the failing configuration tests**

Create `tests/test-config.php` with a `WP_UnitTestCase` covering: missing bucket, missing region, whitespace trimming, the 1 GiB default, and an overridden positive `GALLERY_UPLOADS_MAX_ZIP_BYTES`. The public API under test is:

```php
$config = GalleryUploads\Config::from_constants();
$this->assertSame('photo-galleries', $config->bucket());
$this->assertSame('YOUR_AWS_REGION', $config->region());
$this->assertSame(1073741824, $config->max_zip_bytes());
```

Missing values must throw `GalleryUploads\ConfigurationException` with an administrator-safe message naming the missing constant.

- [ ] **Step 2: Run the test to verify RED**

Run: `composer install && vendor/bin/phpunit tests/test-config.php`

Expected: FAIL because `GalleryUploads\Config` does not exist.

- [ ] **Step 3: Implement the minimum configuration object and bootstrap**

`Config::from_constants()` reads these exact constants:

```php
GALLERY_UPLOADS_S3_BUCKET
GALLERY_UPLOADS_AWS_REGION
GALLERY_UPLOADS_MAX_ZIP_BYTES // optional, defaults to 1073741824
```

Reject an empty bucket/region and a non-positive size. `gallery-uploads.php` must declare the plugin header, require `vendor/autoload.php`, and call `GalleryUploads\Plugin::boot()` on `plugins_loaded`. Composer must PSR-4 map `GalleryUploads\\` to `src/` and require `aws/aws-sdk-php:^3.300` plus `phpunit/phpunit:^9.6` for development.

- [ ] **Step 4: Run the test to verify GREEN**

Run: `vendor/bin/phpunit tests/test-config.php`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit the scaffold**

```powershell
git add gallery-uploads.php composer.json phpunit.xml.dist .wp-env.json .gitignore src/Config.php tests
git commit -m "chore: scaffold gallery uploads plugin"
```

### Task 2: Add the admin-only page and canonical slug preview

**Files:**
- Create: `src/Plugin.php`
- Create: `src/AdminPage.php`
- Create: `assets/admin.js`
- Create: `assets/admin.css`
- Test: `tests/test-admin-page.php`

- [ ] **Step 1: Write the failing admin page tests**

Register the plugin hooks in a WordPress test and assert:

```php
$this->assertFalse(current_user_can('manage_options'));
$this->setExpectedIncorrectUsage('wp_die');
$page->render();

$admin_id = self::factory()->user->create(['role' => 'administrator']);
wp_set_current_user($admin_id);
$html = $this->capture(fn () => $page->render());
$this->assertStringContainsString('Gallery name', $html);
$this->assertStringContainsString('accept=".zip,application/zip"', $html);
```

Also test the REST-backed canonical slug helper with `sanitize_title('  Smith & Jones 2026 ') === 'smith-jones-2026'`. JavaScript may show an optimistic preview, but the server response is authoritative.

- [ ] **Step 2: Run the test to verify RED**

Run: `vendor/bin/phpunit tests/test-admin-page.php`

Expected: FAIL because the admin page classes do not exist.

- [ ] **Step 3: Implement the admin page**

Add a `Media > Gallery Uploads` submenu with capability `manage_options`. Render only a gallery-name input, ZIP file input, slug preview, upload button, progress element, error region with `role="alert"`, and a hidden success panel. Enqueue assets only on this screen and pass `restUrl`, `nonce`, and `maxZipBytes` through `wp_add_inline_script()` using `wp_json_encode()`.

`assets/admin.js` must normalize a preview using lowercase Unicode text, hyphen-separated words, and server replacement after the prepare response. It must not contain AWS credentials or bucket configuration.

- [ ] **Step 4: Run the test to verify GREEN**

Run: `vendor/bin/phpunit tests/test-admin-page.php`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit the admin screen**

```powershell
git add src/Plugin.php src/AdminPage.php assets tests/test-admin-page.php
git commit -m "feat: add admin gallery upload page"
```

### Task 3: Prepare direct-to-S3 uploads

**Files:**
- Create: `src/S3Gateway.php`
- Create: `src/AwsS3Gateway.php`
- Create: `src/UploadService.php`
- Create: `src/RestController.php`
- Test: `tests/test-upload-service.php`
- Test: `tests/test-rest-controller.php`

- [ ] **Step 1: Write failing service tests**

Use a recording fake implementing this interface:

```php
interface S3Gateway {
    public function presign_zip_put(string $key, int $expires_seconds): string;
    public function head(string $key): ?array;
    public function read_json(string $key): ?array;
    public function presign_get(string $key, int $expires_seconds): string;
}
```

Assert `UploadService::prepare('Smith & Jones', 'photos.zip', 1234)` returns:

```php
[
    'slug' => 'smith-jones',
    'uploadToken' => '<wordpress uuid v4>',
    'objectKey' => 'gallery-uploads/smith-jones/<same uuid>/source.zip',
    'uploadUrl' => 'https://signed.example/upload',
    'headers' => ['Content-Type' => 'application/zip'],
]
```

Add one test each for an empty normalized slug, a non-`.zip` filename, zero bytes, a size above the configured maximum, and an existing page path. Every invalid request must avoid calling the S3 gateway.

- [ ] **Step 2: Run service tests to verify RED**

Run: `vendor/bin/phpunit tests/test-upload-service.php`

Expected: FAIL because `UploadService` and `S3Gateway` do not exist.

- [ ] **Step 3: Implement presigning and reservation**

`UploadService::prepare()` must use `sanitize_title()`, `wp_generate_uuid4()`, and a 15-minute WordPress transient keyed by an SHA-256 hash of the token. The transient stores the current user ID, original title, slug, object key, and expected byte size. Do not expose the transient key.

`AwsS3Gateway::presign_zip_put()` must build an AWS SDK `PutObject` command for the configured bucket/key with `ContentType => application/zip`, server-side encryption `AES256`, and metadata `gallery-upload => 1`, then call `createPresignedRequest($command, '+15 minutes')`.

- [ ] **Step 4: Write failing REST authorization tests**

Dispatch `POST /gallery-uploads/v1/uploads` as a subscriber and assert HTTP 403, then as an administrator with `{name,fileName,size}` and assert HTTP 201 plus the canonical slug. Assert missing/invalid fields return HTTP 400. The route permission callback must be exactly a capability check:

```php
public function can_manage(): bool {
    return current_user_can('manage_options');
}
```

- [ ] **Step 5: Implement and verify the prepare route**

Register routes on `rest_api_init`. Use `WP_REST_Server::CREATABLE`, an explicit `permission_callback`, typed argument validators, `rest_ensure_response()`, and `WP_Error` status codes. Browser requests send the standard `X-WP-Nonce` header.

Run: `vendor/bin/phpunit tests/test-upload-service.php tests/test-rest-controller.php`

Expected: PASS with 0 failures.

- [ ] **Step 6: Commit direct-upload preparation**

```powershell
git add src/S3Gateway.php src/AwsS3Gateway.php src/UploadService.php src/RestController.php tests
git commit -m "feat: presign private S3 gallery uploads"
```

### Task 4: Confirm uploads and create protected pages

**Files:**
- Modify: `src/UploadService.php`
- Modify: `src/RestController.php`
- Modify: `assets/admin.js`
- Test: `tests/test-upload-service.php`
- Test: `tests/test-rest-controller.php`

- [ ] **Step 1: Write failing completion tests**

Test `UploadService::complete($token)` for: missing/expired reservation, another administrator's token, missing S3 object, byte-size mismatch, metadata mismatch, and the happy path. The happy path must call `wp_insert_post()` with:

```php
[
    'post_type' => 'page',
    'post_status' => 'publish',
    'post_title' => 'Smith & Jones',
    'post_name' => 'smith-jones',
    'post_content' => '[gallery_upload]',
    'post_password' => '<16 character generated password>',
]
```

It must save `_gallery_upload_s3_prefix` as `gallery-uploads/smith-jones/<uuid>/`, `_gallery_upload_status` as `processing`, and delete the reservation transient only after the page and metadata are stored. The return contract is `pageId`, `pageUrl`, `password`, `slug`, and `status`.

- [ ] **Step 2: Run tests to verify RED**

Run: `vendor/bin/phpunit tests/test-upload-service.php --filter complete`

Expected: FAIL because completion behavior is absent.

- [ ] **Step 3: Implement the completion route and browser flow**

Add `POST /gallery-uploads/v1/uploads/(?P<token>[0-9a-f-]{36})/complete`. Confirm `HeadObject` returns the expected content length and `gallery-upload` metadata before page creation.

In `assets/admin.js`, perform these operations in order:

```js
prepare via authenticated WordPress REST POST
PUT the File to uploadUrl with Content-Type application/zip
complete via authenticated WordPress REST POST
render page URL, canonical slug, and copyable password
```

Use `XMLHttpRequest` for the S3 PUT so upload progress is available. Disable inputs during work, restore them on failure, and never log the password or presigned URL.

- [ ] **Step 4: Run completion and REST tests to verify GREEN**

Run: `vendor/bin/phpunit tests/test-upload-service.php tests/test-rest-controller.php`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit page creation**

```powershell
git add src/UploadService.php src/RestController.php assets/admin.js tests
git commit -m "feat: create protected gallery pages after upload"
```

### Task 5: Render a private S3 gallery

**Files:**
- Create: `src/GalleryRenderer.php`
- Modify: `src/Plugin.php`
- Test: `tests/test-gallery-renderer.php`

- [ ] **Step 1: Write failing renderer tests**

Cover four states for `[gallery_upload]`: no generated-gallery metadata (empty output), missing manifest (processing message), valid manifest (escaped `<figure><img>` markup with signed GET URLs), and an extraction error marker (generic unavailable message). Reject manifest entries whose key is outside the page's stored prefix or whose extension is unsupported.

The accepted manifest schema is exact:

```json
{
  "version": 1,
  "gallerySlug": "smith-jones",
  "images": [
    {"key": "gallery-uploads/smith-jones/UUID/images/0001-photo.jpg", "name": "photo.jpg"}
  ]
}
```

- [ ] **Step 2: Run tests to verify RED**

Run: `vendor/bin/phpunit tests/test-gallery-renderer.php`

Expected: FAIL because `GalleryRenderer` does not exist.

- [ ] **Step 3: Implement the shortcode**

Register `[gallery_upload]` in `Plugin::boot()`. Resolve the current post, read its private prefix metadata, fetch `manifest.json` server-side, validate version and every key, and presign each `GetObject` for 20 minutes. Escape URL, alt text, and captions with WordPress escaping functions. Cache the decoded manifest in a transient for 60 seconds but do not cache signed HTML or password forms.

Output a CSS grid with native `loading="lazy"` and `decoding="async"`. Do not add a public manifest REST route.

- [ ] **Step 4: Run tests to verify GREEN**

Run: `vendor/bin/phpunit tests/test-gallery-renderer.php`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit gallery rendering**

```powershell
git add src/GalleryRenderer.php src/Plugin.php tests/test-gallery-renderer.php
git commit -m "feat: render password-protected private galleries"
```

### Task 6: Safely extract uploaded ZIPs in S3

**Files:**
- Create: `infrastructure/gallery_processor/handler.py`
- Create: `infrastructure/gallery_processor/test_handler.py`
- Create: `infrastructure/gallery_processor/requirements-dev.txt`

- [ ] **Step 1: Write failing Python tests**

Using in-memory ZIPs and a small fake S3 client, test: supported image extraction, nested input paths, duplicate basenames, path traversal members, encrypted members, unsupported files, more than 1,000 images, more than 2 GiB declared uncompressed data, compression ratio above 100:1, and manifest-last behavior. Assert an invalid archive writes only `<prefix>/error.json`; it must never leave a valid `manifest.json`.

- [ ] **Step 2: Run tests to verify RED**

Run: `python -m unittest infrastructure.gallery_processor.test_handler -v`

Expected: FAIL because the handler does not exist.

- [ ] **Step 3: Implement the extraction function**

`handler.lambda_handler(event, context)` must URL-decode each S3 event key, accept only keys ending `/source.zip`, derive the gallery prefix from that key, and download to `/tmp/<request-id>.zip`. Before extraction, validate all central-directory entries and aggregate limits. For each supported regular file, stream it from `ZipFile.open()` into `upload_fileobj()` using a key shaped as `images/{index:04d}-{sanitized-basename}` with the correct image MIME type and `CacheControl: private, max-age=31536000, immutable`.

Write `manifest.json` only after every image upload succeeds. Task 8 grants the deployed function only `s3:GetObject` for `gallery-uploads/*/source.zip` and `s3:PutObject` for `gallery-uploads/*/images/*`, `manifest.json`, and `error.json`, plus CloudWatch Logs permissions.

- [ ] **Step 4: Run tests to verify GREEN**

Run: `python -m unittest infrastructure.gallery_processor.test_handler -v`

Expected: PASS with 0 failures.

- [ ] **Step 5: Commit the extraction worker**

```powershell
git add infrastructure/gallery_processor
git commit -m "feat: extract gallery archives safely in S3"
```

### Task 7: Make the local AI iteration loop one command

**Files:**
- Create: `package.json`
- Create: `playwright.config.js`
- Create: `.wp-env.json`
- Create: `.wp-env.override.example.json`
- Create: `scripts/dev-start.ps1`
- Create: `scripts/check-fast.ps1`
- Create: `tests/e2e/admin-upload-ui.spec.js`
- Modify: `.gitignore`

- [ ] **Step 1: Write the failing fast UI smoke**

The Playwright test logs into local wp-env with its development account, opens `Media > Gallery Uploads`, and intercepts only the external boundaries:

```js
await page.route('**/wp-json/gallery-uploads/v1/uploads', route => route.fulfill({
  status: 201,
  json: {
    slug: 'smith-family',
    uploadToken: '11111111-1111-4111-8111-111111111111',
    uploadUrl: 'https://upload.test/source.zip',
    headers: {'Content-Type': 'application/zip'}
  }
}));
await page.route('https://upload.test/source.zip', route => route.fulfill({status: 200}));
await page.route('**/complete', route => route.fulfill({
  status: 200,
  json: {
    slug: 'smith-family',
    pageUrl: 'http://localhost:8888/smith-family/',
    password: 'MapleRiver2026',
    status: 'processing'
  }
}));
```

Upload the generated fixture, assert the canonical slug preview, submit, and assert the page URL and password are visible. The test fails if the page makes an unhandled network request.

- [ ] **Step 2: Run the smoke to verify RED**

Run: `npm run smoke:ui`

Expected: FAIL because the local scripts and UI do not exist.

- [ ] **Step 3: Add the exact local commands**

`package.json` exposes:

```json
{
  "scripts": {
    "dev": "wp-env start",
    "dev:stop": "wp-env stop",
    "smoke:ui": "playwright test tests/e2e/admin-upload-ui.spec.js",
    "smoke:staging": "playwright test tests/e2e/gallery-staging.spec.js"
  }
}
```

`scripts/dev-start.ps1` checks for Docker, PHP, Composer, Node, and npm; runs `composer install` and `npm install`; starts wp-env; activates `gallery-uploads`; and prints `http://localhost:8888/wp-admin/upload.php?page=gallery-uploads`. `.wp-env.json` mounts the current directory as a plugin and supplies non-secret placeholder bucket/region constants so the admin page renders while Playwright intercepts its network calls.

`scripts/check-fast.ps1` runs exactly:

```powershell
composer validate --strict
vendor/bin/phpunit
python -m unittest infrastructure.gallery_processor.test_handler -v
npm run smoke:ui
Get-ChildItem -Recurse -Filter *.php | Where-Object FullName -NotMatch '[\\/]vendor[\\/]' | ForEach-Object { php -l $_.FullName }
```

- [ ] **Step 4: Run the local loop to verify GREEN**

Run:

```powershell
pwsh -File scripts/dev-start.ps1
pwsh -File scripts/check-fast.ps1
```

Expected: the local admin URL is printed and every fast check exits 0 without AWS credentials.

- [ ] **Step 5: Commit the local loop**

```powershell
git add package.json playwright.config.js .wp-env.json .wp-env.override.example.json scripts tests/e2e/admin-upload-ui.spec.js .gitignore
git commit -m "chore: add one-command local iteration loop"
```

### Task 8: Deploy and smoke-test the AWS staging infrastructure

**Files:**
- Create: `infrastructure/template.yaml`
- Create: `scripts/deploy-aws.ps1`
- Create: `scripts/smoke-infrastructure.ps1`
- Create: `tests/fixtures/create-gallery-zip.ps1`

- [ ] **Step 1: Write the SAM template and validate it**

The template has parameters `WordPressOrigin` and `GalleryPrefix` (default `gallery-uploads/`). It creates:

```yaml
GalleryBucket:
  Type: AWS::S3::Bucket
  Properties:
    BucketEncryption:
      ServerSideEncryptionConfiguration:
        - ServerSideEncryptionByDefault: { SSEAlgorithm: AES256 }
    PublicAccessBlockConfiguration:
      BlockPublicAcls: true
      BlockPublicPolicy: true
      IgnorePublicAcls: true
      RestrictPublicBuckets: true
GalleryProcessor:
  Type: AWS::Serverless::Function
  Properties:
    CodeUri: gallery_processor/
    Handler: handler.lambda_handler
    Runtime: python3.13
    Timeout: 300
    MemorySize: 1024
    EphemeralStorage: { Size: 3072 }
    Events:
      GalleryZip:
        Type: S3
        Properties:
          Bucket: { Ref: GalleryBucket }
          Events: s3:ObjectCreated:*
          Filter:
            S3Key:
              Rules:
                - { Name: prefix, Value: gallery-uploads/ }
                - { Name: suffix, Value: source.zip }
```

Add bucket CORS for the exact `WordPressOrigin`, least-privilege function policies, and outputs `GalleryBucketName`, `AwsRegion`, and the JSON policy the WordPress signer principal needs for `PutObject`, `HeadObject`, and `GetObject` under `gallery-uploads/*`.

Run: `sam validate --lint --template-file infrastructure/template.yaml`

Expected: exits 0.

- [ ] **Step 2: Implement the repeatable deployment command**

`scripts/deploy-aws.ps1` accepts mandatory `-WordPressOrigin`, optional `-Region` defaulting to `YOUR_AWS_REGION`, and optional `-StackName` defaulting to `gallery-uploads-staging`. It checks `aws sts get-caller-identity`, runs `sam build`, then:

```powershell
sam deploy `
  --stack-name $StackName `
  --region $Region `
  --resolve-s3 `
  --capabilities CAPABILITY_IAM `
  --no-confirm-changeset `
  --no-fail-on-empty-changeset `
  --parameter-overrides "WordPressOrigin=$WordPressOrigin"
```

After deployment, query CloudFormation outputs and print the exact `wp-config.php` bucket and region constants. Never create or print an AWS secret access key.

- [ ] **Step 3: Write the infrastructure smoke script**

`tests/fixtures/create-gallery-zip.ps1` deterministically creates three 1x1 PNG images with distinct filenames and archives them as `build/fixtures/smoke-gallery.zip`.

`scripts/smoke-infrastructure.ps1` reads the bucket output from the stack, uploads that ZIP to `gallery-uploads/infrastructure-smoke/<new uuid>/source.zip`, polls for `manifest.json` for at most 90 seconds, downloads it, and asserts `version === 1`, `images.Count === 3`, and every referenced key exists. It prints Lambda logs if `error.json` appears or the timeout expires.

- [ ] **Step 4: Run the AWS deploy and smoke**

Run:

```powershell
pwsh -File scripts/deploy-aws.ps1 -WordPressOrigin https://staging.example.com
pwsh -File scripts/smoke-infrastructure.ps1
```

Expected: SAM deploy exits 0 and the smoke script reports three extracted images. Replace `https://staging.example.com` with the actual staging origin before running.

- [ ] **Step 5: Commit deployment automation**

```powershell
git add infrastructure/template.yaml scripts/deploy-aws.ps1 scripts/smoke-infrastructure.ps1 tests/fixtures
git commit -m "infra: deploy and smoke-test gallery staging stack"
```

### Task 9: Package and deploy the WordPress plugin

**Files:**
- Create: `scripts/package-plugin.ps1`
- Create: `scripts/deploy-wordpress.ps1`
- Modify: `.gitignore`

- [ ] **Step 1: Add and test the packaging script**

The script runs `composer install --no-dev --optimize-autoloader`, stages only `gallery-uploads.php`, `src/`, `assets/`, and `vendor/` under `build/gallery-uploads/`, then creates `build/gallery-uploads.zip`. After packaging it enumerates ZIP entries and fails if any start with `tests/`, `docs/`, `infrastructure/`, `.git/`, or `node_modules/`.

Run: `pwsh -File scripts/package-plugin.ps1`

Expected: exits 0 and prints the absolute ZIP path.

- [ ] **Step 2: Support universal manual deployment**

Document the baseline deployment: open staging WordPress `Plugins > Add New > Upload Plugin`, select `build/gallery-uploads.zip`, choose Install Now, then Activate or Replace Current with Uploaded. This path requires no hosting-specific automation.

- [ ] **Step 3: Add optional repeatable WP-CLI deployment**

`scripts/deploy-wordpress.ps1` accepts mandatory `-SshTarget` and `-WordPressPath`, runs the packaging script, then executes:

```powershell
wp --ssh=$SshTarget --path=$WordPressPath plugin install build/gallery-uploads.zip --force --activate
```

The script refuses an empty target/path and runs `wp plugin status gallery-uploads` afterward. It does not store SSH keys or WordPress passwords.

- [ ] **Step 4: Verify the artifact and optional deployment path**

Run `pwsh -File scripts/package-plugin.ps1`. If staging SSH is available, also run `pwsh -File scripts/deploy-wordpress.ps1 -SshTarget '<configured-target>' -WordPressPath '<configured-path>'`; otherwise install the printed ZIP through wp-admin.

- [ ] **Step 5: Commit WordPress delivery**

```powershell
git add scripts/package-plugin.ps1 scripts/deploy-wordpress.ps1 .gitignore
git commit -m "chore: package and deploy gallery uploads plugin"
```

### Task 10: Dogfood the daughter-facing AI workflow

**Files:**
- Create: `AGENTS.md`
- Create: `DOGFOOD.md`
- Create: `README.md`
- Create: `tests/e2e/gallery-staging.spec.js`
- Modify: `playwright.config.js`
- Modify: `assets/admin.css`

- [ ] **Step 1: Write the failing real staging smoke**

The Playwright test reads `WP_STAGING_URL`, `WP_ADMIN_USER`, and `WP_ADMIN_PASSWORD` from process environment, logs in through `wp-login.php`, uploads the generated three-image ZIP without intercepting requests, copies the returned page URL/password from the success panel, and opens the page in a new browser context. It asserts the password form is initially visible, submits the password, polls until three gallery images render, and fails with a screenshot and trace after 120 seconds.

Run: `npm run smoke:staging`

Expected before staging configuration: exit 1 with a message naming the three required environment variables.

- [ ] **Step 2: Write the exact AI handoff contract**

`AGENTS.md` tells every AI session:

```text
Keep the first milestone small. Do not add frameworks or change the S3 object/manifest contract.
For admin appearance and copy, start in assets/admin.css, assets/admin.js, and src/AdminPage.php.
For behavior changes, write or update the smallest failing test first.
Before handoff run: pwsh -File scripts/check-fast.ps1
For a release candidate also run: npm run smoke:staging
Never place AWS or WordPress credentials in tracked files, browser JavaScript, screenshots, or logs.
```

- [ ] **Step 3: Write the parent/daughter dogfood exercise**

`DOGFOOD.md` contains this first 15-minute exercise verbatim:

```text
1. Run: pwsh -File scripts/dev-start.ps1
2. Open the printed Gallery Uploads admin URL.
3. Start a fresh AI session in this repository and ask:
   "Make the upload success panel warmer and friendlier for a photography client.
   Change only presentation/copy, preserve behavior, add or update the UI smoke assertion,
   and run scripts/check-fast.ps1 before handing it back."
4. Review git diff. Every changed line should be in AdminPage.php, admin.js, admin.css,
   or the matching UI smoke unless the AI explains why.
5. Run: pwsh -File scripts/check-fast.ps1
6. Refresh the local page and decide whether to keep the change.
7. Package and install on staging, then run: npm run smoke:staging
8. If the staging smoke passes, commit. If it fails, give the same AI session the trace
   path and ask it to diagnose before changing code.
```

Also include three next exercises: helper text, progress-state styling, and mobile layout. Each must be presentation-only so the first iterations teach a safe loop before touching AWS or password behavior.

- [ ] **Step 4: Dogfood the process before handoff**

Run the exercise exactly as written, including a fresh AI session, review its diff, run `scripts/check-fast.ps1`, deploy the resulting plugin ZIP to staging, and run `npm run smoke:staging`. Record the date, prompt, changed files, fast-check result, staging-smoke result, and any confusing step in a `Dogfood log` table in `DOGFOOD.md`.

- [ ] **Step 5: Run fresh full verification**

Require every applicable command to exit 0:

```powershell
pwsh -File scripts/check-fast.ps1
sam validate --lint --template-file infrastructure/template.yaml
pwsh -File scripts/package-plugin.ps1
pwsh -File scripts/smoke-infrastructure.ps1
npm run smoke:staging
```

Then inspect `build/gallery-uploads.zip` and confirm it includes runtime files only.

- [ ] **Step 6: Commit the handoff workflow**

```powershell
git add AGENTS.md DOGFOOD.md README.md tests/e2e/gallery-staging.spec.js playwright.config.js assets/admin.css
git commit -m "docs: add dogfooded AI iteration workflow"
```

## Self-review

- Spec coverage: the admin-only page is Task 2/3 authorization; direct presigned ZIP upload is Tasks 3/4; canonical slug normalization is Tasks 2/3; protected page creation is Task 4; viewable extracted gallery content is Tasks 5/6; local rapid iteration is Task 7; staging infrastructure deployment is Task 8; WordPress packaging/deployment is Task 9; automated smoke testing and the dogfood loop are Task 10.
- Security coverage: administrator capability plus REST nonce, private S3, credential-chain-only AWS auth, random page password, upload confirmation, archive bomb/path validation, prefix-constrained manifests, short-lived PUT/GET URLs, and least-privilege Lambda IAM.
- Deployment gap made explicit: the AWS stack is repeatable; the plugin ZIP is repeatable; remote WordPress installation becomes one command only if the host supplies WP-CLI-over-SSH. Otherwise the supported deployment is the ordinary wp-admin ZIP upload.
- Scope deliberately excluded: arbitrary existing-bucket wiring, client accounts, e-commerce, image editing, thumbnail generation, archive deletion/retention automation, CloudFront signed cookies, and gallery reordering. These can be separate projects after the school-project baseline works.
