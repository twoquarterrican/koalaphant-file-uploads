$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
Push-Location $root
try {
    if (-not (Test-Path '.wp-env.override.json')) { throw 'Copy .wp-env.override.example.json to .wp-env.override.json.' }
    if (-not (Test-Path '.local\gallery-uploads-local-secrets.php')) { throw 'Create the ignored local secrets PHP file from config\gallery-uploads-local-secrets.example.php.' }
    docker info *> $null
    if ($LASTEXITCODE -ne 0) { throw 'Docker Desktop is not running.' }
    pnpm install --frozen-lockfile
    pnpm exec playwright install chromium
    pnpm dev
    Write-Output 'Admin: http://localhost:8890/wp-admin/upload.php?page=gallery-uploads (admin / password)'
}
finally {
    Pop-Location
}
