# Run locally on Production, in an elevated Windows PowerShell window.
# Diagnose only: .\Test-EisGitHubConnection.ps1
# Add outbound HTTPS allow rule and diagnose: .\Test-EisGitHubConnection.ps1 -OpenOutbound443
[CmdletBinding()]
param(
    [switch]$OpenOutbound443,
    [switch]$SkipServerIPCheck,
    [string]$ExpectedServerIP = '10.10.10.2',
    [string]$Repository = 'D:\EIS-ERP'
)

$ErrorActionPreference = 'Stop'
$ruleName = 'EIS-GitHub-Outbound-HTTPS'
$localIPs = @(Get-NetIPAddress -AddressFamily IPv4 | Select-Object -ExpandProperty IPAddress)
Write-Host "Server: $env:COMPUTERNAME"
Write-Host "Local IPv4: $($localIPs -join ', ')"
if ($ExpectedServerIP -notin $localIPs) {
    if (!$SkipServerIPCheck) {
        throw "This machine does not have IP $ExpectedServerIP. Verify the server identity. If this is Production behind NAT, rerun with -SkipServerIPCheck, or supply its local IP with -ExpectedServerIP."
    }
    Write-Warning "Skipping expected IP $ExpectedServerIP check. Any firewall changes apply ONLY to $env:COMPUTERNAME."
}
Write-Host "Time: $(Get-Date -Format o)"

if ($OpenOutbound443) {
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = New-Object Security.Principal.WindowsPrincipal($identity)
    if (!$principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Run Windows PowerShell as Administrator to change Windows Firewall.'
    }
    $existing = Get-NetFirewallRule -PolicyStore PersistentStore -Name $ruleName -ErrorAction SilentlyContinue
    if ($existing) {
        # Do not overwrite a rule with unexpected scope.
        $port = $existing | Get-NetFirewallPortFilter
        $address = $existing | Get-NetFirewallAddressFilter
        $application = $existing | Get-NetFirewallApplicationFilter
        if ($existing.Direction -ne 'Outbound' -or $existing.Action -ne 'Allow' -or
            $port.Protocol -ne 'TCP' -or [string]$port.RemotePort -ne '443' -or
            [string]$port.LocalPort -ne 'Any' -or [string]$address.RemoteAddress -ne 'Any' -or
            [string]$application.Program -ne 'Any') {
            throw "Existing rule $ruleName has unexpected settings. Review it manually."
        }
        $existing | Set-NetFirewallRule -Enabled True -Profile Any
    } else {
        New-NetFirewallRule -Name $ruleName -DisplayName 'EIS outbound HTTPS TCP 443' `
            -Description 'Allow outbound HTTPS for EIS Git deployment. No inbound ports opened.' `
            -Direction Outbound -Action Allow -Protocol TCP -RemotePort 443 `
            -Profile Any -Enabled True | Out-Null
    }
    Write-Host "Enabled local outbound TCP 443 rule: $ruleName"
}

Write-Host "`nEffective firewall profiles:"
Get-NetFirewallProfile -PolicyStore ActiveStore |
    Select-Object Name, Enabled, DefaultOutboundAction, AllowLocalFirewallRules | Format-Table -AutoSize
Write-Host 'Note: explicit block rules and domain policy can override a local allow rule.'

Write-Host "`nGitHub DNS and TCP 443:"
$tcpOK = $false
try {
    Resolve-DnsName github.com -Type A | Where-Object IPAddress |
        Select-Object Name, IPAddress | Format-Table -AutoSize
    $connection = Test-NetConnection github.com -Port 443 -WarningAction SilentlyContinue
    $connection | Select-Object ComputerName, RemoteAddress, RemotePort, SourceAddress, TcpTestSucceeded |
        Format-List
    $tcpOK = $connection.TcpTestSucceeded
} catch {
    Write-Warning "DNS/TCP check failed: $($_.Exception.Message)"
}

Write-Host "`nHTTPS check (certificate verification stays enabled):"
$httpsOK = $false
try {
    # Set TLS 1.2 only in this diagnostic process, restoring the previous value below.
    $previousTLS = [Net.ServicePointManager]::SecurityProtocol
    [Net.ServicePointManager]::SecurityProtocol = $previousTLS -bor [Net.SecurityProtocolType]::Tls12
    $response = Invoke-WebRequest -Uri 'https://github.com' -Method Head -UseBasicParsing -TimeoutSec 20
    Write-Host "HTTPS status: $($response.StatusCode)"
    $httpsOK = $true
} catch {
    Write-Warning "HTTPS check failed: $($_.Exception.Message)"
} finally {
    if ($null -ne $previousTLS) { [Net.ServicePointManager]::SecurityProtocol = $previousTLS }
}

Write-Host "`nRead-only Git remote check (no pull or deployment):"
$git = Get-Command git.exe -ErrorAction SilentlyContinue
if (!$git -and (Test-Path -LiteralPath 'C:\Program Files\Git\cmd\git.exe')) {
    $git = Get-Item -LiteralPath 'C:\Program Files\Git\cmd\git.exe'
}
$gitOK = $false
if ($git) {
    $gitPath = if ($git.Source) { $git.Source } else { $git.FullName }
    $oldPrompt = $env:GIT_TERMINAL_PROMPT
    $oldInteractive = $env:GCM_INTERACTIVE
    try {
        $env:GIT_TERMINAL_PROMPT = '0'
        $env:GCM_INTERACTIVE = 'Never'
        $gitArgs = @('-c','http.lowSpeedLimit=1','-c','http.lowSpeedTime=20')
        if (Test-Path -LiteralPath (Join-Path $Repository '.git')) {
            $gitArgs += @('-C', $Repository, 'ls-remote', 'origin', 'HEAD')
        } else {
            $gitArgs += @('ls-remote', 'https://github.com/nkldoc/EIS-ERP.git', 'HEAD')
        }
        & $gitPath @gitArgs
        $gitOK = $LASTEXITCODE -eq 0
    } finally {
        $env:GIT_TERMINAL_PROMPT = $oldPrompt
        $env:GCM_INTERACTIVE = $oldInteractive
    }
} else {
    Write-Warning 'Git executable not found.'
}

Write-Host "`nResults: TCP443=$tcpOK HTTPS=$httpsOK Git=$gitOK"
if (!$tcpOK) {
    Write-Warning 'Check DNS, routing, outbound firewall/domain policy, and upstream firewall. A local allow rule cannot open a network firewall.'
} elseif (!$httpsOK) {
    Write-Warning 'TCP connects but HTTPS failed. Check required proxy, TLS certificate trust, and HTTPS inspection.'
} elseif (!$gitOK) {
    Write-Warning 'HTTPS works but Git failed. Check Git proxy and repository credentials for the actual IIS/service account.'
}
Write-Host 'This check runs as the current account, not the IIS deployment account.'
Write-Host "Rollback the added rule, if needed: Remove-NetFirewallRule -Name '$ruleName'"
if (!$gitOK) { exit 1 }
