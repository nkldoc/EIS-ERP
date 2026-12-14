# Windows Server / IIS update runbook

Run `scripts/Update-EisWindowsServer.ps1` in **64-bit Windows PowerShell 5.1 as Administrator on the intended server**, during an approved maintenance window. Take a recoverable backup first. Reports contain infrastructure details; keep the default ProgramData output access restricted to administrators and do not commit reports.

## 1. Inventory and select packages

```powershell
.\scripts\Update-EisWindowsServer.ps1 -Mode Audit -WebRoot 'D:\EIS-ERP\public','C:\inetpub\wwwroot'
```

Read `system.json`, `dotnet.json` (exact installed Version/Release values), `hotfixes.json`, and `available-updates.json`. Include every actual IIS application/virtual directory webroot in `-WebRoot`; `iis-sites.json` lists top-level sites only. Investigate any scan errors. Registry TLS values that are absent use OS defaults; absence does not mean disabled.

Use the Microsoft Security Update Guide to select the **Windows December 10, 2026 cumulative OOB update** and the separate **December 8, 2026 .NET Framework update(s)** matching OS, architecture and installed .NET versions. Include all applicable .NET families. Do not copy a KB/build from another server. The script does not infer CVE coverage from update titles.

- [Microsoft OOB guidance](https://www.microsoft.com/en-us/msrc/blog/2026/12/customer-guidance-for-the-out-of-band-iis-security-update-cve-2026-105519)
- [Windows/IIS CVE](https://msrc.microsoft.com/update-guide/vulnerability/CVE-2026-105519)
- [.NET CVE](https://msrc.microsoft.com/update-guide/vulnerability/CVE-2026-142748)
- [HTTP.sys CVE](https://msrc.microsoft.com/update-guide/vulnerability/CVE-2026-145705)

## 2. Install reviewed KBs

Replace the example variables with verified KB numbers and expected full build/UBR from the package release notes. They are deliberately not populated here.

```powershell
$patchKBs = @('KB<Windows-number>', 'KB<NET-number>') # replace placeholders
$targetBuild = '<build.UBR>'                         # replace placeholder
.\scripts\Update-EisWindowsServer.ps1 -Mode Install -KB $patchKBs -WhatIf
.\scripts\Update-EisWindowsServer.ps1 -Mode Install -KB $patchKBs
```

The script uses the configured Windows Update/WSUS source without changing policy or installing a module. It accepts EULAs only after confirmation. It installs only the requested offered KBs and does not reboot automatically. Missing KBs stop the install: check WSUS approval, applicability, already installed packages, and superseding packages. For Catalog-only packages, obtain the correct Microsoft-signed package through the [Microsoft Update Catalog](https://www.catalog.update.microsoft.com/), follow its release instructions, then verify separately. Do not treat a missing offered update as proof of protection.

`install-results.json` records per-update result/HRESULT. Result code 2 means success; partial success fails the run. Inspect the report directory even when the command throws. Scan again after reboot; dependencies may expose further updates. Hidden updates and updates not published/approved by WSUS are outside the offered queue check.

## 3. Restart and verify

```powershell
.\scripts\Update-EisWindowsServer.ps1 -Mode Restart
# Reconnect after Windows has booted:
.\scripts\Update-EisWindowsServer.ps1 -Mode Verify -KB $patchKBs -ExpectedBuild $targetBuild
.\scripts\Update-EisWindowsServer.ps1 -Mode Audit -WebRoot 'D:\EIS-ERP\public','C:\inetpub\wwwroot'
```

Compare `LastBoot` before/after to confirm a full reboot occurred after installation. Verify requires an exact reviewed build, evidence of the specified KBs, no detected pending reboot and no visible offered software updates. Superseding updates may change both build and KB evidence; review their release notes before revising expectations. The script does not automatically establish that a reboot occurred after a particular installation.

Test the public application login and a representative ERP workflow. Review IIS logs at the configured site log directories, normally `%SystemDrive%\inetpub\logs\LogFiles`, including unexpected requests, status codes and write activity. Compare `recent-web-scripts.json`, `administrators.json` and `tasks.json` with a trusted baseline; old or timestamp-altered web shells may escape this recent-file inventory. Domain controllers/unavailable LocalAccounts commands produce a separate administrator collection error requiring manual review. Task arguments and file contents are intentionally not collected. No suspicious items in these inventories is **not** a clean-system verdict. Suspected compromise requires incident investigation; patching does not remove persistence. Follow Microsoft's guidance for exposed ASP.NET machine keys.

## 4. Firewall, IIS and TLS review

Review all enabled inbound rules in `inbound-firewall.json`, including `Any`, ranges, program/service rules, address scope, and profile defaults. Check edge firewall/NAT/WAF rules as well. Choose required source networks before restricting 443; an additional narrow allow rule does not override an existing broad allow rule. Confirm administrative access and a rollback path before applying firewall changes.

Review site bindings and stop/disable only explicitly identified unused IIS sites/services. Configure Schannel through reviewed policy to disable SSL 2/3 and TLS 1.0/1.1 and retain TLS 1.2. Enable TLS 1.3 only on supported systems (Windows Server 2022 and later); do not attempt to enable it on unsupported versions. Check application/client compatibility, back up policy/configuration and reboot when required. [Microsoft TLS settings](https://learn.microsoft.com/en-us/windows-server/security/tls/tls-registry-settings).

From a host **outside** the server network, test TCP 443 and the public application with its actual hostname/SNI, and use an approved TLS scanner to confirm old protocols fail and TLS 1.2 (and TLS 1.3 where supported) succeeds. Test each intended public endpoint, including any proxy TLS termination. Local registry inspection cannot prove external exposure or negotiated TLS. Firewall changes, TLS changes, stopping sites, log investigation and external probing are manual in this runbook.
