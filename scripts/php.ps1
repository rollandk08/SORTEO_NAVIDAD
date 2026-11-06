# Use the isolated PHP installed for this workspace, or PHP from PATH elsewhere.
$ErrorActionPreference = 'Stop'
$isolatedPhp = Join-Path $PSScriptRoot '../../.tools/php83/php.exe'
if (Test-Path -LiteralPath $isolatedPhp) {
    $phpExecutable = (Resolve-Path -LiteralPath $isolatedPhp).Path
} else {
    $phpExecutable = (Get-Command php.exe -ErrorAction Stop).Source
}
$env:PATH = (Split-Path $phpExecutable) + ';' + $env:PATH
Push-Location (Join-Path $PSScriptRoot '..')
try {
    & $phpExecutable @args
    $resultCode = $LASTEXITCODE
} finally {
    Pop-Location
}
exit $resultCode
