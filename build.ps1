$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
& php -d extension=zip (Join-Path $projectRoot 'tools\build.php')
if ($LASTEXITCODE -ne 0) {
    throw 'Package build failed.'
}
