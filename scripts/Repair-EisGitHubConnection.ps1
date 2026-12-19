#Requires -Version 5.1
<#
Examples:
  .\scripts\Repair-EisGitHubConnection.ps1
  .\scripts\Repair-EisGitHubConnection.ps1 -Repair
  .\scripts\Repair-EisGitHubConnection.ps1 -Repair -Pull
Repair refreshes the local DNS cache and retries Git using HTTP/1.1.
Pull is opt-in, requires no tracked edits on the requested branch, and uses --ff-only.
#>
[CmdletBinding()]
param(
    [string]$Repository = 'D:\EIS-ERP',
    [ValidatePattern('^[A-Za-z0-9][A-Za-z0-9._/-]*$')]
    [string]$Branch = 'master',
    [ValidateRange(5, 120)][int]$TimeoutSeconds = 25,
    [switch]$Repair,
    [switch]$Pull
)

$ErrorActionPreference = 'Stop'
$repoPath = (Resolve-Path -LiteralPath $Repository).Path
$gitPath = (Get-Command git.exe -ErrorAction Stop).Source

function Protect-Output([string]$Text) {
    # Keep remote credentials and authorization headers out of console output.
    $Text = $Text -replace '(?i)(https?://)[^\s/@]+@', '$1[redacted]@'
    $Text = $Text -replace '(?im)(authorization|proxy-authorization):[^\r\n]*', '$1: [redacted]'
    return $Text.Trim()
}

function Invoke-GitCheck([string]$Arguments, [int]$Seconds = $TimeoutSeconds) {
    $info = New-Object System.Diagnostics.ProcessStartInfo
    $info.FileName = $gitPath
    $info.Arguments = $Arguments
    $info.WorkingDirectory = $repoPath
    $info.UseShellExecute = $false
    $info.CreateNoWindow = $true
    $info.RedirectStandardOutput = $true
    $info.RedirectStandardError = $true
    $info.EnvironmentVariables['GIT_TERMINAL_PROMPT'] = '0'
    $info.EnvironmentVariables['GCM_INTERACTIVE'] = 'Never'
    $info.EnvironmentVariables['GIT_TRACE'] = '0'
    $info.EnvironmentVariables['GIT_TRACE_CURL'] = '0'
    $info.EnvironmentVariables['GIT_CURL_VERBOSE'] = '0'
    $process = New-Object System.Diagnostics.Process
    $process.StartInfo = $info
    try {
        $null = $process.Start()
        $stdout = $process.StandardOutput.ReadToEndAsync()
        $stderr = $process.StandardError.ReadToEndAsync()
        if (!$process.WaitForExit($Seconds * 1000)) {
            $process.Kill()
            return [pscustomobject]@{ ExitCode = 124; Output = "Git timed out after $Seconds seconds." }
        }
        $null = $stdout.Wait(3000)
        $null = $stderr.Wait(3000)
        $output = if ($stdout.IsCompleted) { $stdout.Result } else { '' }
        $errorText = if ($stderr.IsCompleted) { $stderr.Result } else { '' }
        return [pscustomobject]@{ ExitCode = $process.ExitCode; Output = (Protect-Output ($output + "`n" + $errorText)) }
    } finally {
        $process.Dispose()
    }
}

$validRepo = Invoke-GitCheck 'rev-parse --is-inside-work-tree'
if ($validRepo.ExitCode -ne 0 -or $validRepo.Output -ne 'true') { throw 'Repository must be an existing Git working tree.' }
$remote = Invoke-GitCheck 'remote get-url origin'
if ($remote.ExitCode -ne 0 -or $remote.Output -notmatch '^https://github\.com/') {
    throw 'This script requires origin to use https://github.com/.'
}
Write-Host "Computer: $env:COMPUTERNAME | Account: $env:USERNAME"
Write-Host "Repository: $repoPath"

if ($Repair) {
    try {
        Clear-DnsClientCache -ErrorAction Stop
        Write-Host 'DNS cache refreshed.'
    } catch {
        Write-Warning 'Could not refresh DNS cache. Continue checks; Administrator rights may be required.'
    }
}

$dnsOK = $false
try {
    $addresses = @(Resolve-DnsName github.com -Type A -DnsOnly -ErrorAction Stop |
        Where-Object { $_.IPAddress -and $_.Section -eq 'Answer' -and $_.Type -eq 'A' } |
        Select-Object -ExpandProperty IPAddress)
    $dnsOK = $addresses.Count -gt 0
    Write-Host "DNS: $($addresses -join ', ')"
} catch { Write-Warning 'DNS lookup failed for github.com.' }

$tcpOK = $false
$tcp = New-Object System.Net.Sockets.TcpClient
try {
    $task = $tcp.ConnectAsync('github.com', 443)
    $tcpOK = $task.Wait($TimeoutSeconds * 1000) -and $tcp.Connected
} catch { $tcpOK = $false } finally { $tcp.Dispose() }
Write-Host "TCP 443: $tcpOK"

$httpsOK = $false
$previousProtocol = [Net.ServicePointManager]::SecurityProtocol
try {
    [Net.ServicePointManager]::SecurityProtocol = $previousProtocol -bor [Net.SecurityProtocolType]::Tls12
    $response = Invoke-WebRequest -Uri 'https://github.com' -Method Head -UseBasicParsing -TimeoutSec $TimeoutSeconds
    $httpsOK = $response.StatusCode -eq 200
    Write-Host "HTTPS status: $($response.StatusCode)"
} catch { Write-Warning ('HTTPS failed: ' + (Protect-Output $_.Exception.Message)) }
finally { [Net.ServicePointManager]::SecurityProtocol = $previousProtocol }

$proxy = Invoke-GitCheck 'config --get-urlmatch http.proxy https://github.com'
if ($proxy.ExitCode -eq 0 -and $proxy.Output) { Write-Host 'Git proxy: configured (value hidden)' }
else { Write-Host 'Git proxy: not configured' }
foreach ($name in @('HTTPS_PROXY', 'HTTP_PROXY', 'ALL_PROXY')) {
    if ([Environment]::GetEnvironmentVariable($name)) { Write-Host "Environment proxy: $name is set (value hidden)" }
}

$gitOptions = '-c credential.interactive=never -c http.lowSpeedLimit=1 -c http.lowSpeedTime=20'
$result = Invoke-GitCheck "$gitOptions ls-remote --exit-code origin refs/heads/$Branch"
if ($result.ExitCode -ne 0 -and $Repair) {
    Write-Warning $result.Output
    Write-Host 'Retrying with HTTP/1.1 for this command only...'
    $gitOptions += ' -c http.version=HTTP/1.1'
    $result = Invoke-GitCheck "$gitOptions ls-remote --exit-code origin refs/heads/$Branch"
}
if ($result.ExitCode -ne 0) {
    Write-Warning $result.Output
    Write-Host "Results: DNS=$dnsOK TCP443=$tcpOK HTTPS=$httpsOK Git=False"
    Write-Host 'Check the network/VPN, required proxy and outbound firewall policy on this computer.'
    Write-Host 'If Git reports authentication failure, check repository access for the account shown above.'
    exit 1
}
Write-Host "Results: DNS=$dnsOK TCP443=$tcpOK HTTPS=$httpsOK Git=True"

if ($Pull) {
    $status = Invoke-GitCheck 'status --porcelain --untracked-files=no'
    if ($status.ExitCode -ne 0 -or $status.Output) { throw 'Pull stopped: commit or stash working-tree changes first.' }
    $current = Invoke-GitCheck 'branch --show-current'
    if ($current.ExitCode -ne 0 -or $current.Output -ne $Branch) { throw "Pull stopped: check out $Branch first." }
    Write-Host "Pulling origin/$Branch with --ff-only..."
    $pulled = Invoke-GitCheck "$gitOptions pull --ff-only origin $Branch" 120
    Write-Host $pulled.Output
    if ($pulled.ExitCode -ne 0) { exit 1 }
} else {
    Write-Host 'Connection verified. Add -Pull to update this checkout.'
}
