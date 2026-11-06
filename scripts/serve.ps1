$ErrorActionPreference = 'Stop'
& (Join-Path $PSScriptRoot 'php.ps1') artisan serve --host=127.0.0.1 --port=8000
exit $LASTEXITCODE
