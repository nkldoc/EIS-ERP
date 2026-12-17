#Requires -Version 5.1
#Requires -RunAsAdministrator
[CmdletBinding()]
param(
    # Use the php.ini loaded by the IIS FastCGI PHP installation.
    [Parameter(Mandatory = $true)][string]$PhpIni,
    [Parameter(Mandatory = $true)][string]$PhpExe,
    [string]$CaDirectory = 'C:\ProgramData\EIS\certificates',
    [ValidateSet('https://erp.vajira.ac.th', 'https://erpdev.vajira.ac.th')]
    [string]$ErpUrl = 'https://erp.vajira.ac.th',
    [string]$AppPool,
    [switch]$RecycleAppPool
)
$ErrorActionPreference = 'Stop'
if ($RecycleAppPool -and !$AppPool) { throw 'Specify -AppPool when using -RecycleAppPool.' }
$iniPath = (Resolve-Path -LiteralPath $PhpIni).Path
$exePath = (Resolve-Path -LiteralPath $PhpExe).Path
if (!(Test-Path -LiteralPath $iniPath -PathType Leaf)) { throw 'php.ini not found.' }
$null = New-Item -ItemType Directory -Path $CaDirectory -Force
$caPath = Join-Path (Resolve-Path -LiteralPath $CaDirectory).Path 'cacert.pem'
$downloadPath = Join-Path $env:TEMP ('eis-ca-' + [guid]::NewGuid().ToString('N') + '.pem')
$checksumPath = "$downloadPath.sha256"
$probePath = Join-Path $env:TEMP ('eis-tls-' + [guid]::NewGuid().ToString('N') + '.php')
$oldProtocol = [Net.ServicePointManager]::SecurityProtocol
try {
    [Net.ServicePointManager]::SecurityProtocol = $oldProtocol -bor [Net.SecurityProtocolType]::Tls12
    Invoke-WebRequest -UseBasicParsing -Uri 'https://curl.se/ca/cacert.pem' -OutFile $downloadPath
    # Windows PowerShell may return binary Content for this MIME type.
    # Read the downloaded checksum as text instead of casting a byte array.
    Invoke-WebRequest -UseBasicParsing -Uri 'https://curl.se/ca/cacert.pem.sha256' -OutFile $checksumPath
    $hashText = [IO.File]::ReadAllText($checksumPath)
    $hashMatch = [regex]::Match([string]$hashText, '(?i)\b[a-f0-9]{64}\b')
    if (!$hashMatch.Success) {
        throw 'No SHA256 found in checksum response. Check proxy/download filtering. No php.ini changes made.'
    }
    $actualHash = (Get-FileHash -LiteralPath $downloadPath -Algorithm SHA256).Hash
    if ($actualHash -ne $hashMatch.Value) {
        throw "CA download SHA256 mismatch. Expected: $($hashMatch.Value); downloaded: $actualHash. No php.ini changes made."
    }
    if (!(Select-String -LiteralPath $downloadPath -SimpleMatch '-----BEGIN CERTIFICATE-----' -Quiet)) { throw 'Invalid CA bundle.' }
    # Verify TLS using the exact PHP binary and ini, without login or API writes.
    $probe = @'
<?php
if (!extension_loaded('curl')) { fwrite(STDERR, "Enable PHP curl extension first.\n"); exit(1); }
$ch = curl_init($argv[1]);
curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
$ok = curl_exec($ch);
if ($ok === false) { fwrite(STDERR, 'TLS probe failed: curl ' . curl_errno($ch) . ' ' . curl_error($ch) . "\n"); exit(1); }
echo 'TLS verified; HTTP ' . curl_getinfo($ch, CURLINFO_HTTP_CODE) . "\n";
curl_close($ch);
'@
    [IO.File]::WriteAllText($probePath, $probe, (New-Object Text.UTF8Encoding($false)))
    & $exePath -c $iniPath -d "curl.cainfo=$downloadPath" $probePath $ErpUrl
    if ($LASTEXITCODE -ne 0) { throw 'TLS test failed. No php.ini changes made. Check ERP certificate chain or your organization CA.' }
    $stamp = Get-Date -Format 'yyyyMMdd-HHmmss-fff'
    $iniBackup = "$iniPath.eis-ca-$stamp.bak"
    Copy-Item -LiteralPath $iniPath -Destination $iniBackup
    if (Test-Path -LiteralPath $caPath) { Copy-Item -LiteralPath $caPath -Destination "$caPath.$stamp.bak" }
    Copy-Item -LiteralPath $downloadPath -Destination $caPath -Force
    # Give IIS read access, without granting write permissions.
    & icacls.exe (Split-Path -Parent $caPath) /grant '*S-1-5-32-568:(RX)' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Cannot grant IIS_IUSRS directory read access.' }
    & icacls.exe $caPath /grant '*S-1-5-32-568:(R)' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Cannot grant IIS_IUSRS certificate read access.' }
    # Byte-preserving encoding keeps existing comments and non-ASCII bytes intact.
    $encoding = [Text.Encoding]::GetEncoding(28591)
    $ini = [IO.File]::ReadAllText($iniPath, $encoding)
    if ($ini.IndexOf([char]0) -ge 0) { throw 'UTF-16 php.ini is unsupported; restore/use a standard PHP ini encoding.' }
    $line = 'curl.cainfo="' + $caPath.Replace('\', '/') + '"'
    $pattern = '(?m)^[\t ]*curl\.cainfo[\t ]*=[^\r\n]*'
    if ([regex]::IsMatch($ini, $pattern)) {
        $ini = [regex]::Replace($ini, $pattern, [Text.RegularExpressions.MatchEvaluator]{ param($match) $line })
    } else { $ini += "`r`n[curl]`r`n$line`r`n" }
    [IO.File]::WriteAllText($iniPath, $ini, $encoding)
    & $exePath -c $iniPath $probePath $ErpUrl
    if ($LASTEXITCODE -ne 0) {
        Copy-Item -LiteralPath $iniBackup -Destination $iniPath -Force
        throw 'Validation failed; php.ini restored from backup.'
    }
    Write-Host "Configured: $iniPath"
    Write-Host "CA bundle: $caPath"
    Write-Host "Backup: $iniBackup"
    if ([Environment]::GetEnvironmentVariable('EIS_ERP_CA_BUNDLE', 'Machine')) {
        Write-Warning 'EIS_ERP_CA_BUNDLE is set at machine level and overrides curl.cainfo in the ERP simulator. Check that it points to the correct bundle.'
    }
    if ($RecycleAppPool) {
        Import-Module WebAdministration
        Restart-WebAppPool -Name $AppPool
        Write-Host "Recycled application pool: $AppPool"
    } else { Write-Host 'Recycle the affected IIS application pool to load php.ini, then retry ERP Login.' }
} finally {
    [Net.ServicePointManager]::SecurityProtocol = $oldProtocol
    foreach ($temporaryPath in @($downloadPath, $checksumPath, $probePath)) {
        if (Test-Path -LiteralPath $temporaryPath) { Remove-Item -LiteralPath $temporaryPath -Force }
    }
}
