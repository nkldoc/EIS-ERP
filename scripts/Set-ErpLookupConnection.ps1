#Requires -Version 5.1
#Requires -RunAsAdministrator
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('local', 'production')]
    [string]$Environment,
    [string]$ProcurePath = 'C:\procure',
    [Parameter(Mandatory = $true)]
    [string]$Server,
    [string]$Database = 'NMU_ERP',
    [string]$EisDatabase = 'NMU_EIS',
    [string]$User = 'sa',
    [switch]$Encrypt,
    [switch]$TrustServerCertificate
)
$ErrorActionPreference = 'Stop'
if ($Server -notmatch '^[A-Za-z0-9_.-]+(?:,[0-9]{1,5})?$') { throw 'Invalid server.' }
foreach ($databaseName in @($Database, $EisDatabase)) {
    if ($databaseName -notmatch '^[A-Za-z_][A-Za-z0-9_]{0,127}$') { throw 'Invalid database name.' }
}
$root = (Resolve-Path -LiteralPath $ProcurePath).Path
$conf = Join-Path $root 'conf'
if (!(Test-Path -LiteralPath $conf -PathType Container)) { throw 'Procure conf directory not found.' }
$file = Join-Path $conf ('erp-lookup.' + $Environment + '.json')
$securePassword = Read-Host 'SQL Server password (not displayed)' -AsSecureString
$pointer = [IntPtr]::Zero
try {
    $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
    $passwordText = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer)
    if (!$passwordText) { throw 'Password is required.' }
    $config = [ordered]@{server=$Server;database=$Database;eis_database=$EisDatabase;user=$User;password=$passwordText;trust_server_certificate=[bool]$TrustServerCertificate;encrypt=[bool]$Encrypt}
    if (!(Test-Path -LiteralPath $file)) { New-Item -ItemType File -Path $file | Out-Null }
    # Explicit ACL: Administrators/System full control; IIS read only.
    $acl = New-Object Security.AccessControl.FileSecurity
    $acl.SetAccessRuleProtection($true, $false)
    foreach ($sid in @('S-1-5-32-544','S-1-5-18')) {
        $identity = New-Object Security.Principal.SecurityIdentifier($sid)
        $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule($identity, 'FullControl', 'Allow')))
    }
    $iisIdentity = New-Object Security.Principal.SecurityIdentifier('S-1-5-32-568')
    $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule($iisIdentity, 'Read', 'Allow')))
    Set-Acl -LiteralPath $file -AclObject $acl
    [IO.File]::WriteAllText($file, ($config | ConvertTo-Json), (New-Object Text.UTF8Encoding($false)))
    Write-Host "Configured ERP lookup: $Server / $Database (EIS status: $EisDatabase)"
    Write-Host 'Retry search. No IIS restart is required; this config is read per request.'
} finally {
    if ($pointer -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer) }
    $passwordText = $null; $config = $null
    if ($securePassword) { $securePassword.Dispose() }
}
