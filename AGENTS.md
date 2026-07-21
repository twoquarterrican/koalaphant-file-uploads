# AI contribution guardrails

## Teaching workflow

- The primary student is 12 years old and working under supervision. Explain changes in plain language and define project-specific terms when they first matter.
- Make one visible change at a time. Prefer HTML, CSS, copy, and layout tasks that let the student refresh the browser and immediately see what changed.
- Before editing, explain why the edit is useful. After editing, name the changed files and what each change does.
- Encourage safe experimentation in `assets/admin.css`, markup owned by the admin page, and small tests. Keep diffs small enough for a beginner to review.
- Avoid authentication, authorization, S3 signing, upload completion, password, and download security logic unless the user explicitly asks for that area.
- Never expose credentials in chat, screenshots, logs, or committed files. Never modify `.local/` secrets except to create placeholder examples or when the user explicitly confirms local-only secret setup.
- Never push, merge, or publish without explicit user approval. Recommend a branch and commit plan, but wait before network Git writes.

## Technical boundaries

- V1 distributes one unchanged ZIP. Never inspect entries, call `arrayBuffer()`, use `FileReader`/JSZip, extract images, or add a manifest/Lambda.
- Keep S3 private. AWS credentials remain server-side and Git-ignored; JavaScript receives only short-lived presigned URLs.
- Preserve `live/galleries/<slug>/<uuid>/<filename>.zip`, the `gallery-uploads/v1` REST namespace, and `_gallery_upload_*` post metadata unless the user explicitly approves a migration.
- Keep at most four S3 part requests active and request no more than 20 signed URLs per batch.
- Only `manage_options` users may access upload routes or the admin page.
- Create the password-protected page only after multipart completion and byte-size verification.
- The download endpoint must call `post_password_required()` before producing a 15-minute signed GET URL.
- Start behavior changes with a failing focused test. Run `pwsh -File scripts/check-fast.ps1` before handoff.
- Treat `npm run smoke:local-s3` or the manual remote smoke as a milestone check: it writes a completed object that this least-privilege principal cannot delete.
