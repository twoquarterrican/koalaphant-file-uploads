$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
Push-Location $root
try {
    docker run --rm -v "${PWD}:/app" -w /app wp-env-gallery-distribution-v1-cea041d5-cli:latest vendor/bin/phpunit
    if ($LASTEXITCODE -ne 0) { throw 'PHP tests failed.' }

    $node = 'C:\Users\jthomas\.cache\codex-runtimes\codex-primary-runtime\dependencies\node\bin\node.exe'
    if (-not (Test-Path -LiteralPath $node)) { $node = (Get-Command node -ErrorAction Stop).Source }
    & $node node_modules\vitest\vitest.mjs --run
    if ($LASTEXITCODE -ne 0) { throw 'JavaScript tests failed.' }

    & $node node_modules\@playwright\test\cli.js test tests/e2e/admin-upload-ui.spec.js
    if ($LASTEXITCODE -ne 0) { throw 'Local admin UI smoke failed. Is wp-env running on port 8890?' }

    $forbidden = Get-ChildItem assets -Filter *.js | Select-String -Pattern 'arrayBuffer|FileReader|JSZip'
    if ($forbidden) { throw 'V1 ZIP-reading API found in production assets.' }
    Write-Output 'Fast checks passed.'
}
finally {
    Pop-Location
}
