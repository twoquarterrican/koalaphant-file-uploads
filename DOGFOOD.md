# Dogfood the daughter/AI iteration loop

The point is to rehearse the handoff, not merely prove the upload once.

## Parent baseline

1. In S3 CORS, confirm `http://localhost:8890` is an allowed origin.
2. Run `pnpm dev` and open `http://localhost:8890/wp-admin/upload.php?page=gallery-uploads`.
3. Run `pwsh -File scripts/check-fast.ps1`.
4. Upload a tiny throwaway ZIP named for the exercise, such as `dogfood-baseline-2026-07-20.zip`.
5. Confirm the success panel supplies a page URL and password.
6. Open the page in a private browser, verify the download button is unavailable before the password, enter the password, then download the ZIP.
7. Confirm the downloaded byte size matches the original. Do not open the ZIP as part of this test.

Each successful remote smoke leaves a completed S3 object and local WordPress page. Use it only for milestone changes; use the fast tests for ordinary styling/copy iterations.

## Fresh-AI exercise

Give a fresh AI session this prompt:

> Improve only the upload progress wording and presentation. Preserve the V1 boundary: never read or open the ZIP; keep direct multipart S3 upload, four-request concurrency, REST routes, and post metadata unchanged. First add or update a failing test. Run `pwsh -File scripts/check-fast.ps1`. Show me the diff and explain exactly what I should refresh and click locally.

Then perform the loop yourself:

1. Read the proposed acceptance check before the edit.
2. Let the session make the narrow change.
3. Refresh the mounted local admin page and judge the result.
4. Run the fast checks yourself.
5. Inspect `git diff`; reject unrelated infrastructure or V2 extraction work.
6. If upload behavior changed, run one tiny remote-S3 smoke and unlock/download from a private browser.

Record: prompt, changed files, fast-check result, remote-smoke result (if needed), and any instruction that confused you. Those confusing steps are the handoff backlog.
