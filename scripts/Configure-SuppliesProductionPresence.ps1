#Requires -RunAsAdministrator
#Requires -Version 5.1
[CmdletBinding(SupportsShouldProcess=$true)]
param(
    [Parameter(Mandatory=$true)][string]$SharedDirectory,
    [string]$ApplicationName = 'eis.nmu.ac.th/supplies',
    [string]$ExpectedPool = 'EIS-Supplies-Messenger',
    [string]$ExpectedIdentity = 'NMU-EIS\EISMessenger'
)
$ErrorActionPreference = 'Stop'
if ($env:COMPUTERNAME -ine 'NMU-EIS') { throw 'Run on NMU-EIS (.2), not the Messenger hub.' }
if ($SharedDirectory -notmatch '^\\\\[^\\/]+\\[^\\/]+(?:\\[^\r\n]*)?$' -or $SharedDirectory.Contains("'")) {
    throw 'Specify the verified existing private UNC share.'
}
$appcmd = Join-Path $env:windir 'System32/inetsrv/appcmd.exe'
Add-Type -Path (Join-Path $env:windir 'System32/inetsrv/Microsoft.Web.Administration.dll')
$manager = New-Object Microsoft.Web.Administration.ServerManager
try {
    $split = $ApplicationName.IndexOf('/')
    if ($split -lt 1) { throw 'ApplicationName must be site/application.' }
    $site = $manager.Sites[$ApplicationName.Substring(0, $split)]
    if (-not $site) { throw 'IIS site not found.' }
    $app = $site.Applications[$ApplicationName.Substring($split)]
    if (-not $app) { throw 'IIS application not found.' }
    if ($app.ApplicationPoolName -ine $ExpectedPool) { throw 'Application uses another pool; verify mapping before changing anything.' }
    $pool = $manager.ApplicationPools[$ExpectedPool]
    if ($pool.ProcessModel.IdentityType.ToString() -ne 'SpecificUser' -or $pool.ProcessModel.UserName -ine $ExpectedIdentity) {
        throw 'Pool identity differs from expected account; no identity/password change performed.'
    }
    # Do not silently override an explicit environment configuration.
    foreach ($key in @('EIS_PRESENCE_CONFIG','EIS_DOCS_PRESENCE_DIR','EIS_PRESENCE_WS_URL')) {
        foreach ($scope in @('Process','Machine','User')) {
            if ([Environment]::GetEnvironmentVariable($key, $scope)) { throw "$key override found ($scope). Align that setting first." }
        }
    }
    foreach ($entry in $pool.GetCollection('environmentVariables')) {
        if ([string]$entry['name'] -match '^EIS_(PRESENCE_CONFIG|DOCS_PRESENCE_DIR|PRESENCE_WS_URL|APP_ENV)$') {
            throw 'Pool environment override found. Align it before using this config-file setup.'
        }
    }
    foreach ($scope in @('Process','Machine','User')) {
        $environment = [Environment]::GetEnvironmentVariable('EIS_APP_ENV', $scope)
        if ($environment -and $environment -ine 'production') { throw "EIS_APP_ENV is not production ($scope)." }
    }
    $root = [Environment]::ExpandEnvironmentVariables($app.VirtualDirectories['/'].PhysicalPath)
    $helper = Join-Path $root 'conf/presence/Presence.php'
    if (-not (Test-Path -LiteralPath $helper -PathType Leaf)) { throw 'Supplies helper not found in resolved IIS physical path.' }
    # Preflight only proves administrator access, not worker-process access.
    $stream = $null
    try {
        $stream = [IO.File]::Open((Join-Path $SharedDirectory 'supplies.secret'), 'Open', 'Read', 'ReadWrite')
        if ($stream.Length -eq 0) { throw 'Empty Supplies secret.' }
    } finally { if ($stream) { $stream.Dispose() } }
    foreach ($folder in @('logins','revoked')) {
        if (-not (Test-Path -LiteralPath (Join-Path $SharedDirectory $folder) -PathType Container)) {
            throw "Missing $folder in existing share. Prepare it on the hub first."
        }
    }
    $target = Join-Path $root 'conf/presence/presence.config.php'
    $anonymous = $manager.GetApplicationHostConfiguration().GetSection('system.webServer/security/authentication/anonymousAuthentication', $ApplicationName)
    Write-Host "Application: $ApplicationName; pool: $ExpectedPool; identity: $ExpectedIdentity"
    Write-Host "Physical path: $root; private share: $SharedDirectory"
    Write-Host 'Will set Supplies config and anonymous identity only. Shared pool identity/password remain unchanged.'
    if (-not $PSCmdlet.ShouldProcess($ApplicationName, 'Back up config; set production Messenger UNC config and anonymous authentication to pool identity')) { return }
    $stamp = [guid]::NewGuid().ToString('N')
    $backupDirectory = Join-Path $env:ProgramData ('EIS-Messenger/config-backups/' + $stamp)
    $backupFull = [IO.Path]::GetFullPath($backupDirectory).TrimEnd('\') + '\'
    $rootFull = [IO.Path]::GetFullPath($root).TrimEnd('\') + '\'
    if ($backupFull.StartsWith($rootFull, [StringComparison]::OrdinalIgnoreCase)) { throw 'Backup must be outside web root.' }
    New-Item -ItemType Directory -Path $backupDirectory -Force | Out-Null
    $previous = Join-Path $backupDirectory 'presence.config.php.bak'
    $hadConfig = Test-Path -LiteralPath $target
    if ($hadConfig) { Copy-Item -LiteralPath $target -Destination $previous }
    $iisBackup = 'Before-Supplies-Presence-' + $stamp
    & $appcmd add backup $iisBackup
    if ($LASTEXITCODE -ne 0) { throw 'IIS backup failed; config not changed.' }
    Write-Host "IIS backup: $iisBackup; config backup directory: $backupDirectory"
    $directoryPhp = $SharedDirectory.Replace('\','/')
    $php = "<?php`r`nreturn [`r`n    'enabled' => true,`r`n    'directory' => '$directoryPhp',`r`n    'websocket_url' => 'wss://doc-eis.nmu.ac.th/eis-docs/presence',`r`n];`r`n"
    try {
        [IO.File]::WriteAllText($target, $php, (New-Object Text.UTF8Encoding($false)))
        $anonymous['userName'] = ''
        $anonymous['password'] = ''
        $manager.CommitChanges()
    } catch {
        if ($hadConfig) { Copy-Item -LiteralPath $previous -Destination $target -Force }
        else { Remove-Item -LiteralPath $target -Force -ErrorAction SilentlyContinue }
        throw
    }
    Write-Host 'Configuration applied. Verify the logged-in token endpoint in the browser under the actual PHP identity.'
    Write-Host 'This does not grant SMB/NTFS access, alter passwords, recycle the shared pool or prove authenticated Messenger access.'
} finally { $manager.Dispose() }
