$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$build = Join-Path $root 'build'
$stage = Join-Path $build 'gallery-uploads'
$zip = Join-Path $build 'gallery-uploads.zip'

if (Test-Path -LiteralPath $stage) { Remove-Item -LiteralPath $stage -Recurse -Force }
if (Test-Path -LiteralPath $zip) { Remove-Item -LiteralPath $zip -Force }
New-Item -ItemType Directory -Path $stage -Force | Out-Null

Copy-Item -LiteralPath (Join-Path $root 'gallery-uploads.php') -Destination $stage
Copy-Item -LiteralPath (Join-Path $root 'src') -Destination $stage -Recurse
Copy-Item -LiteralPath (Join-Path $root 'assets') -Destination $stage -Recurse
Copy-Item -LiteralPath (Join-Path $root 'composer.json') -Destination $stage
Copy-Item -LiteralPath (Join-Path $root 'composer.lock') -Destination $stage

$composer = Get-Command composer -ErrorAction SilentlyContinue
if ($composer) {
    Push-Location $stage
    try { & $composer.Source install --no-dev --classmap-authoritative --no-interaction }
    finally { Pop-Location }
}
else {
    $projectName = Split-Path -Leaf $root
    $cliImage = docker images --format '{{.Repository}}:{{.Tag}}' | Where-Object { $_ -like "wp-env-$projectName-*-cli:*" } | Select-Object -First 1
    if (-not $cliImage) { throw 'Composer was not found and no wp-env CLI image exists. Start the local environment first.' }
    docker run --rm -v "${stage}:/app" -w /app $cliImage composer install --no-dev --classmap-authoritative --no-interaction
}
if ($LASTEXITCODE -ne 0) { throw 'Production Composer install failed.' }

Compress-Archive -LiteralPath $stage -DestinationPath $zip -CompressionLevel Optimal
Write-Output $zip
