# Repository execution and fallback

## Preflight

Run from the repository root, or substitute absolute paths:

```text
python .agents/skills/repo-eis-erp/scripts/preflight.py --repo .
```

`--help` only displays usage. A normal run checks directory structure without executing application code. Exit 0 means structure present; exit 2 means missing/invalid structure. A successful preflight does not verify security, configuration or database connectivity.

## Shared audit dependency

Read `~/.agents/skills/shared-security-audit/SKILL.md` and its required references before running its scanner. Resolve `~` to the actual user home when invoking Python; preserve the shared CLI and exit codes. Use the shared workflow for scan scope, redaction and evidence classification.

## Local review

Trace session, role/object authorization, CSRF, parameter binding, transaction and audit controls at the actual endpoint. Follow wrapper definitions and routing/server rules before claiming a path is reachable. Do not infer shared behavior from similarly named files in both workspaces.

## Stop / fallback

- Ambiguous URL/menu/workspace: ask only when choosing a copy would change coverage. A confirmed whole-repository scope permits reviewing both workspaces.
- Preflight exit 2: report missing paths and verify the root; do not create directories to make the check pass.
- Shared skill or references missing: report the dependency and offer bounded manual review. Do not claim a scanner ran or copy repository-specific guidance into the shared skill.
- Scan failure/interruption: follow shared execution fallback; state unfinished coverage. Do not access a live database, execute deployment/migrations or alter configuration to complete a read-only audit.
