#Requires -Version 5.1
[CmdletBinding()]
param(
    [ValidateSet('Client','Hub','Application')][string]$Role = 'Client',
    [string[]]$Origins = @('https://doc-eis.nmu.ac.th','https://eis.nmu.ac.th'),
    [uri]$WebSocketUrl = 'wss://doc-eis.nmu.ac.th/eis-docs/presence',
    [string]$PrivateDirectory,
    [ValidateSet('eis-docs','supplies','procure','nmu-eis')][string[]]$Systems = @(),
    [string]$ApplicationName = 'doc-eis.nmu.ac.th/eis-docs'
)
# Read-only diagnostics. No tokens, secret contents, config dumps or service changes.
$ErrorActionPreference = 'Stop'
$results = New-Object 'System.Collections.Generic.List[object]'
function Record([string]$Check, [string]$Status, [string]$Detail) {
    $results.Add([pscustomobject]@{Check=$Check; Status=$Status; Detail=$Detail})
}
function Check-Tcp([string]$Target, [int]$Port) {
    $tcp = New-Object Net.Sockets.TcpClient
    try {
        $pending = $tcp.ConnectAsync($Target, $Port)
        if (-not $pending.Wait(3000)) { throw 'timeout' }
        $pending.GetAwaiter().GetResult()
        Record "TCP ${Target}:$Port" PASS 'Connected'
    } catch { Record "TCP ${Target}:$Port" FAIL 'Unreachable; check routing, listener and firewall' }
    finally { $tcp.Dispose() }
}
Record 'Execution host' INFO "$env:COMPUTERNAME; role=$Role; identity=$([Security.Principal.WindowsIdentity]::GetCurrent().Name)"
foreach ($target in @('10.10.10.6','10.10.10.24','10.10.10.2')) { Check-Tcp $target 443 }
try {
    $addresses = [Net.Dns]::GetHostAddresses($WebSocketUrl.DnsSafeHost) | ForEach-Object { $_.IPAddressToString }
    Record 'Hub DNS' INFO ($addresses -join ', ')
} catch { Record 'Hub DNS' FAIL 'Cannot resolve hub hostname' }
foreach ($origin in $Origins) {
    $socket = New-Object Net.WebSockets.ClientWebSocket
    $cancel = New-Object Threading.CancellationTokenSource
    $cancel.CancelAfter(8000)
    try {
        $socket.Options.SetRequestHeader('Origin', $origin)
        $socket.ConnectAsync($WebSocketUrl, $cancel.Token).GetAwaiter().GetResult()
        if ($socket.State -ne [Net.WebSockets.WebSocketState]::Open) { throw 'Socket not open' }
        Record "WSS Origin=$origin" PASS 'Upgrade accepted; login authentication NOT tested'
    } catch { Record "WSS Origin=$origin" FAIL 'Upgrade failed; check DNS/TLS/IIS route/ARR/WebSocket/origin allowlist' }
    finally { $socket.Dispose(); $cancel.Dispose() }
}
if ($Role -eq 'Hub') {
    try {
        $health = Invoke-RestMethod 'http://127.0.0.1:4003/health' -TimeoutSec 5
        if ($health.status -ne 'ok' -or $health.service -ne 'docs-supplies-presence') { throw 'Unexpected health' }
        Record 'Local Node health' PASS "status=ok; build=$($health.build); protocol=$($health.protocolVersion)"
    } catch { Record 'Local Node health' FAIL 'Expected healthy HTTP backend on 127.0.0.1:4003' }
    $appcmd = Join-Path $env:windir 'System32/inetsrv/appcmd.exe'
    if (Test-Path -LiteralPath $appcmd) {
        foreach ($section in @('system.webServer/rewrite/rules','system.webServer/webSocket','system.webServer/proxy')) {
            $arguments = @('list','config')
            if ($section -ne 'system.webServer/proxy') { $arguments += $ApplicationName }
            $arguments += "/section:$section"
            $null = & $appcmd @arguments 2>&1
            if ($LASTEXITCODE -eq 0) { Record "IIS $section" INFO 'Section readable; verify effective rule and enabled settings separately' }
            else { Record "IIS $section" FAIL 'Section unavailable or insufficient permission' }
        }
    } else { Record 'IIS' FAIL 'appcmd not found; run Hub mode on production IIS server' }
}
if ($PrivateDirectory) {
    foreach ($system in $Systems) {
        $file = Join-Path $PrivateDirectory ($system + '.secret')
        $stream = $null
        try {
            $stream = [IO.File]::Open($file, [IO.FileMode]::Open, [IO.FileAccess]::Read, [IO.FileShare]::ReadWrite)
            if ($stream.Length -eq 0) { throw 'Empty file' }
            Record "Secret $system" PASS 'Nonempty and readable by execution identity; PHP/Node service identity still needs verification'
        } catch { Record "Secret $system" FAIL 'Missing, empty or unreadable by execution identity' }
        finally { if ($stream) { $stream.Dispose() } }
    }
} else { Record 'Private directory' SKIP 'Supply verified private directory and Systems to check file readability' }
$results | Format-Table -AutoSize -Wrap
if (@($results | Where-Object Status -eq 'FAIL').Count) { exit 1 }
exit 0
