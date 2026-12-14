#requires -Version 5.1
#requires -RunAsAdministrator
[CmdletBinding(SupportsShouldProcess = $true, ConfirmImpact = 'High')]
param(
    [ValidateSet('Audit', 'Install', 'Verify', 'Restart')]
    [string]$Mode = 'Audit',
    [ValidatePattern('^(KB)?[0-9]+$')]
    [string[]]$KB = @(),
    [string]$ExpectedBuild,
    [string[]]$WebRoot = @("$env:SystemDrive\inetpub\wwwroot"),
    [ValidateRange(1, 365)][int]$RecentDays = 14,
    [string]$OutputRoot = "$env:ProgramData\EIS\WindowsUpdateReports"
)

$ErrorActionPreference = 'Stop'
$report = Join-Path $OutputRoot (Get-Date -Format 'yyyyMMdd-HHmmss-fff')
New-Item -ItemType Directory -Path $report -Force | Out-Null
function Save-Json($Name, $Value) {
    ConvertTo-Json -InputObject $Value -Depth 8 | Set-Content -LiteralPath (Join-Path $report "$Name.json") -Encoding UTF8
}
function Get-PendingReboot {
    $session = Get-ItemProperty 'HKLM:\SYSTEM\CurrentControlSet\Control\Session Manager'
    return ((Test-Path 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Component Based Servicing\RebootPending') -or
        (Test-Path 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\WindowsUpdate\Auto Update\RebootRequired') -or
        [bool]$session.PendingFileRenameOperations -or
        (New-Object -ComObject Microsoft.Update.SystemInfo).RebootRequired)
}
function Find-Updates {
    $script:wuSession = New-Object -ComObject Microsoft.Update.Session
    $script:wuSession.ClientApplicationID = 'EIS Windows Server maintenance'
    $search = $script:wuSession.CreateUpdateSearcher().Search("IsInstalled=0 and IsHidden=0 and Type='Software'")
    if ($search.ResultCode -ne 2) { throw "Update search incomplete: $($search.ResultCode)" }
    return $search
}
function Update-Rows($Updates) {
    foreach ($update in $Updates) {
        [pscustomobject]@{ Title = $update.Title; KB = @($update.KBArticleIDs); Downloaded = $update.IsDownloaded }
    }
}

$os = Get-CimInstance Win32_OperatingSystem
if ($os.ProductType -eq 1) { throw 'Run this script on the intended Windows Server, not a workstation.' }
$version = Get-ItemProperty 'HKLM:\SOFTWARE\Microsoft\Windows NT\CurrentVersion'
$build = "$($version.CurrentBuildNumber).$($version.UBR)"
Save-Json 'system' ([pscustomobject]@{
    Computer = $env:COMPUTERNAME; CollectedAt = (Get-Date).ToString('o'); OS = $os.Caption
    Architecture = $os.OSArchitecture; Build = $build; LastBoot = $os.LastBootUpTime.ToString('o')
    PendingReboot = Get-PendingReboot
})
Save-Json 'dotnet' @(Get-ChildItem 'HKLM:\SOFTWARE\Microsoft\NET Framework Setup\NDP' -Recurse |
    Get-ItemProperty | Where-Object { $_.Version -or $_.Release } |
    Select-Object PSChildName, Version, Release, Install)
Save-Json 'hotfixes' @(Get-HotFix | Select-Object HotFixID, Description, InstalledOn)

if ($Mode -eq 'Restart') {
    if ($PSCmdlet.ShouldProcess($env:COMPUTERNAME, 'Restart Windows Server now')) { Restart-Computer }
    return
}

if ($Mode -eq 'Audit') {
    # Inventories are review candidates, not a malware verdict. Do not collect script contents or task arguments.
    $scanErrors = @()
    $files = foreach ($root in $WebRoot) {
        Get-ChildItem -LiteralPath $root -Recurse -File -ErrorAction SilentlyContinue -ErrorVariable +scanErrors |
            Where-Object { $_.Extension -in '.aspx', '.ashx', '.asmx', '.asp', '.php', '.ps1', '.cmd', '.bat', '.js' -and
                $_.LastWriteTime -ge (Get-Date).AddDays(-$RecentDays) } |
            Select-Object FullName, Length, CreationTimeUtc, LastWriteTimeUtc
    }
    Save-Json 'recent-web-scripts' @($files)
    Save-Json 'scan-errors' @($scanErrors | ForEach-Object { $_.ToString() })
    try {
        $admins = Get-LocalGroup -SID 'S-1-5-32-544'
        Save-Json 'administrators' @(Get-LocalGroupMember -Group $admins.Name | Select-Object Name, SID, ObjectClass)
    } catch { Save-Json 'administrators-error' $_.Exception.Message }
    Save-Json 'tasks' @(Get-ScheduledTask | Select-Object TaskPath, TaskName, State,
        @{Name='User'; Expression={$_.Principal.UserId}})
    Save-Json 'firewall-profiles' @(Get-NetFirewallProfile | Select-Object Name, Enabled, DefaultInboundAction)
    $rules = @(Get-NetFirewallRule -PolicyStore ActiveStore -Enabled True -Direction Inbound)
    $ports = foreach ($rule in $rules) {
        foreach ($port in @($rule | Get-NetFirewallPortFilter)) {
            # Include all rules: Any and port ranges may also expose 443.
            [pscustomobject]@{ Name=$rule.Name; DisplayName=$rule.DisplayName; Action="$($rule.Action)"
                Protocol="$($port.Protocol)"; LocalPort=@($port.LocalPort)
                RemoteAddress=@(($rule | Get-NetFirewallAddressFilter).RemoteAddress) }
        }
    }
    Save-Json 'inbound-firewall' @($ports)
    Save-Json 'tls' @(Get-ChildItem 'HKLM:\SYSTEM\CurrentControlSet\Control\SecurityProviders\SCHANNEL\Protocols' -Recurse |
        Get-ItemProperty | Select-Object PSPath, Enabled, DisabledByDefault)
    if (Get-Module -ListAvailable WebAdministration) {
        Import-Module WebAdministration
        Save-Json 'iis-sites' @(Get-Website | Select-Object Name, State, PhysicalPath,
            @{Name='Bindings'; Expression={@($_.Bindings.Collection | Select-Object protocol, bindingInformation)}},
            @{Name='LogDirectory'; Expression={$_.logFile.directory}})
    }
}

$search = Find-Updates
Save-Json 'available-updates' @(Update-Rows $search.Updates)
$ids = @($KB | ForEach-Object { $_ -replace '^KB', '' } | Select-Object -Unique)
if ($Mode -eq 'Install') {
    if (!$ids.Count) { throw 'Specify verified Windows AND .NET KB numbers with -KB. No updates were installed.' }
    if (Get-PendingReboot) { throw 'A restart is already pending. Restart and audit again before installation.' }
    $selected = New-Object -ComObject Microsoft.Update.UpdateColl
    foreach ($update in $search.Updates) {
        if (@($update.KBArticleIDs | Where-Object { $_ -in $ids }).Count) { [void]$selected.Add($update) }
    }
    Save-Json 'selected-updates' @(Update-Rows $selected)
    if (!$selected.Count) { throw 'No requested KB is offered by the configured update source. Check WSUS approval, applicability or supersedence.' }
    foreach ($id in $ids) {
        if (!@($selected | Where-Object { $id -in @($_.KBArticleIDs) }).Count) {
            throw "KB$id is not offered. Resolve installed/superseded/not-applicable status before installing this set."
        }
    }
    if ($PSCmdlet.ShouldProcess($env:COMPUTERNAME, "Download and install KB $($ids -join ', '); no automatic reboot")) {
        foreach ($update in $selected) { if (!$update.EulaAccepted) { $update.AcceptEula() } }
        $downloader = $wuSession.CreateUpdateDownloader(); $downloader.Updates = $selected
        $download = $downloader.Download()
        if ($download.ResultCode -ne 2) { throw "Download failed or incomplete: $($download.ResultCode)" }
        $installer = $wuSession.CreateUpdateInstaller(); $installer.Updates = $selected
        $result = $installer.Install()
        $results = for ($i = 0; $i -lt $selected.Count; $i++) {
            $item = $result.GetUpdateResult($i)
            [pscustomobject]@{Title=$selected.Item($i).Title; ResultCode=$item.ResultCode; HResult=$item.HResult; RebootRequired=$item.RebootRequired}
        }
        Save-Json 'install-results' @($results)
        if ($result.ResultCode -ne 2 -or @($results | Where-Object { $_.ResultCode -ne 2 }).Count) {
            throw 'Installation failed or partially succeeded. Inspect install-results.json before continuing.'
        }
        Write-Output "Installation succeeded. Reboot required: $($result.RebootRequired). Restart in the maintenance window, then run Verify."
    }
}
if ($Mode -eq 'Verify') {
    if (!$ExpectedBuild -or !$ids.Count) { throw 'Verify requires -ExpectedBuild (build.UBR) and -KB for both patch families.' }
    $installed = $wuSession.CreateUpdateSearcher().Search("IsInstalled=1 and Type='Software'")
    if ($installed.ResultCode -ne 2) { throw 'Installed update search incomplete.' }
    $installedIds = @($installed.Updates | ForEach-Object { $_.KBArticleIDs })
    $hotfixIds = @(Get-HotFix | ForEach-Object { $_.HotFixID -replace '^KB', '' })
    $missing = @($ids | Where-Object { $_ -notin $installedIds -and $_ -notin $hotfixIds })
    Save-Json 'verification' ([pscustomobject]@{ ExpectedBuild=$ExpectedBuild; ActualBuild=$build
        MissingKB=$missing; PendingReboot=(Get-PendingReboot); RemainingUpdates=$search.Updates.Count })
    if ($build -ne $ExpectedBuild -or $missing.Count -or (Get-PendingReboot) -or $search.Updates.Count) {
        throw 'Verification incomplete. Review verification.json; superseding KBs require explicit review and updated expected KB/build.'
    }
    Write-Output 'Build, specified KBs, reboot state and offered update queue verified. Security review and external TLS/443 tests remain manual.'
}
Write-Output "Report: $report"
