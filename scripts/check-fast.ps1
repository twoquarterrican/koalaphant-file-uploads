$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
Push-Location $root
try {
    $php = Get-Command php -ErrorAction SilentlyContinue
    $useLocalPhp = $false
    if ($php) {
        & $php.Source -r "exit(extension_loaded('dom') && extension_loaded('mbstring') && extension_loaded('xmlwriter') ? 0 : 1);" 2>$null
        $useLocalPhp = $LASTEXITCODE -eq 0
    }
    if ($useLocalPhp) {
        & $php.Source vendor\bin\phpunit
    }
    else {
        $projectName = Split-Path -Leaf $root
        $cliImage = docker images --format '{{.Repository}}:{{.Tag}}' | Where-Object { $_ -like "wp-env-$projectName-*-cli:*" } | Select-Object -First 1
        if (-not $cliImage) { throw 'PHP was not found and no wp-env CLI image exists. Start the local environment first.' }
        docker run --rm -v "${root}:/app" -w /app $cliImage vendor/bin/phpunit
    }
    if ($LASTEXITCODE -ne 0) { throw 'PHP tests failed.' }

    $nodeCommand = Get-Command node -ErrorAction SilentlyContinue
    $node = if ($nodeCommand) { $nodeCommand.Source } else { Join-Path $env:USERPROFILE '.cache\codex-runtimes\codex-primary-runtime\dependencies\node\bin\node.exe' }
    if (-not (Test-Path -LiteralPath $node)) { throw 'Node.js was not found.' }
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
