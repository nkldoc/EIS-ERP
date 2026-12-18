#Requires -Version 5.1
[CmdletBinding(SupportsShouldProcess = $true)]
param(
    [string]$VpnInterface,
    [switch]$Apply
)
$ErrorActionPreference = 'Stop'
# Route only the requested SQL host. Do not change the default route or persist a VPN gateway.
$destination = '192.168.201.3/32'
$adapters = @(Get-NetAdapter -IncludeHidden | Where-Object {
    $_.Status -eq 'Up' -and $_.InterfaceDescription -match 'Fortinet'
})
if ($VpnInterface) {
    $adapters = @($adapters | Where-Object { $_.Name -eq $VpnInterface })
}
if ($adapters.Count -eq 0) {
    throw 'No connected Fortinet adapter found. Connect VPN, then run Get-NetAdapter -IncludeHidden to check its name. You can specify -VpnInterface with the actual adapter name.'
}
if ($adapters.Count -gt 1) {
    $names = ($adapters | Select-Object -ExpandProperty Name) -join ', '
    throw "Multiple connected Fortinet adapters found: $names. Specify -VpnInterface with the VPN adapter name. No route was changed."
}
$adapter = $adapters[0]
$VpnInterface = $adapter.Name
$gateways = @(Get-NetRoute -InterfaceIndex $adapter.ifIndex -AddressFamily IPv4 |
    Where-Object { $_.NextHop -ne '0.0.0.0' } |
    Select-Object -ExpandProperty NextHop -Unique)
if ($gateways.Count -ne 1) { throw 'Cannot identify a unique VPN gateway. No route was changed.' }
$gateway = $gateways[0]
$existing = @(Get-NetRoute -DestinationPrefix $destination -AddressFamily IPv4 -ErrorAction SilentlyContinue)
if ($existing.Count) {
    if (@($existing | Where-Object { $_.InterfaceIndex -ne $adapter.ifIndex -or $_.NextHop -ne $gateway }).Count) {
        throw 'A conflicting host route already exists. No route was changed.'
    }
    Write-Host 'The SQL host route already uses this VPN.'
    if ($Apply) { Test-NetConnection -ComputerName '192.168.201.3' -Port 1433 -InformationLevel Detailed }
    return
}
Write-Host "Proposed route: $destination through $VpnInterface via $gateway (ActiveStore only)."
if (!$Apply) {
    Write-Host 'Preview only. To apply, run this script in an Administrator PowerShell with -Apply.'
    return
}
$principal = [Security.Principal.WindowsPrincipal]::new([Security.Principal.WindowsIdentity]::GetCurrent())
if (!$principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Administrator PowerShell is required to add a route. No route was changed.'
}
if ($PSCmdlet.ShouldProcess($destination, "Route through $VpnInterface via $gateway")) {
    New-NetRoute -DestinationPrefix $destination -InterfaceIndex $adapter.ifIndex -NextHop $gateway `
        -RouteMetric 1 -PolicyStore ActiveStore | Out-Null
    Write-Host 'Host route added for this Windows session. This does not grant access through the VPN firewall.'
    Test-NetConnection -ComputerName '192.168.201.3' -Port 1433 -InformationLevel Detailed
}
