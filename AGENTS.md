# EIS-ERP working guide

## Project map
- Legacy PHP application served by IIS; `web.config` routes into `public/`.
- `public/supplies/`: supplies workspace. `public/procure/`: procurement/finance workspace. Similar filenames exist in both; trace the requested URL/menu before selecting a copy. Change both only when shared behavior requires it.
- Within each workspace: `sp/tor/` contains PR, contracts and checking flows; `bi/` contains reports; `po/` contains disbursement flows. Trace page -> JavaScript -> PHP API -> SQL for the affected feature.
- `app/Services/GitDeployment.php`: deployment service. `app/session-lifetime.php`: session lifetime helper.
- `tests/`: standalone PHP and Node `.cjs` regression scripts. `database/migrations/`: dated SQL changes.

## Keep context focused
- Start with `git status --short`, then search the affected module with `rg -n` or `rg --files`. Expand scope only when dependencies require it.
- Read relevant functions and callers before whole large files. Exclude bundled `lib/`, vendor assets, uploads, logs, `dist/`, `output/` and `tmp/` from broad discovery unless directly relevant.
- Open existing docs only for the task: report status -> `docs/report-status-data-map.md`; backdated contracts -> `docs/contract-backdate-approval-flow.md`; sessions -> `docs/session-lifetime.md`; billing uploads -> `docs/billing-upload-release.md`; deployment -> `docs/git-deployment.md`.
- Keep reports concise: outcome, changed files, checks and remaining limitations. For a handoff, retain the objective, decisions, paths, checks and next step rather than full logs.

## Implementation and checks
- Follow the affected module's PHP/Ext JS conventions and preserve Thai text and file encoding. Do not assume a root Composer/npm build; bundled libraries have their own manifests.
- Keep SQL Server queries compatible with existing wrappers; preserve parameter binding, permission/session checks, CSRF protection and transaction/audit behavior where applicable.
- Lint changed PHP files with `php -l <file>` (fallback `C:\PHP\php.exe`). Run the relevant `node tests/<name>.cjs` and/or PHP regression script from the repository root.
- Read a test's setup before running it: some require `php -n` and scenario arguments; database integration tests require local configuration and SQL Server. Report skipped checks explicitly.
- Put schema changes in a dated migration following nearby conventions. Creating a migration does not authorize executing it on a live database.
- Local config, runtime files and credentials are excluded by `.gitignore`; avoid printing secrets or adding them to Git. Deployment and service scripts can affect running systems; use them only within the requested task scope.
