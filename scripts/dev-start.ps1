$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
Push-Location $root
try {
    if (-not (Test-Path '.wp-env.override.json')) { throw 'Copy .wp-env.override.example.json to .wp-env.override.json.' }
    if (-not (Test-Path '.local\gallery-uploads-local-secrets.php')) { throw 'Create the ignored local secrets PHP file from config\gallery-uploads-local-secrets.example.php.' }
    docker info *> $null
    if ($LASTEXITCODE -ne 0) { throw 'Docker Desktop is not running.' }
    if (-not (Test-Path 'vendor\autoload.php')) { throw 'PHP dependencies are missing. Run composer install first.' }
    $pnpmCommand = Get-Command pnpm -ErrorAction SilentlyContinue
    $pnpm = if ($pnpmCommand) { $pnpmCommand.Source } else { Join-Path $env:USERPROFILE '.cache\codex-runtimes\codex-primary-runtime\dependencies\bin\fallback\pnpm.cmd' }
    if (-not (Test-Path -LiteralPath $pnpm)) { throw 'pnpm was not found.' }
    & $pnpm install --frozen-lockfile
    if ($LASTEXITCODE -ne 0) { throw 'pnpm install failed.' }
    & $pnpm exec playwright install chromium
    if ($LASTEXITCODE -ne 0) { throw 'Playwright browser installation failed.' }
    & $pnpm dev
    if ($LASTEXITCODE -ne 0) { throw 'wp-env failed to start.' }
    Write-Output 'Admin: http://localhost:8890/wp-admin/upload.php?page=gallery-uploads (admin / password)'
}
finally {
    Pop-Location
}
