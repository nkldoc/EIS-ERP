---
name: repo-eis-erp
description: Read-only security audit of EIS-ERP supplies/procurement PHP endpoints, Ext JS callers and SQL flows. Not for other repositories, ordinary maintenance, skill editing, or deployment.
---

# EIS-ERP security review

## When to use / not use
- Use for requested EIS-ERP source security audits; add this repository context to shared-security-audit.
- Use eis-erp-maintenance for implementation/debugging; skip this skill for CLI discovery alone.

## Workflow
1. Read AGENTS.md and [review map](references/review-map.md); resolve the requested workspace and flow.
2. Follow [execution](references/execution.md): run preflight, then shared-security-audit with the requested scope.
3. Trace page -> JavaScript -> PHP -> SQL/helper; report with [template](assets/report.md) and shared evidence criteria. Redact secrets.

## Stop / fallback
- For ambiguous workspace, missing dependencies or failed preflight, follow [execution](references/execution.md); do not claim uncompleted checks.
- Read-only: no code changes, deletion, application execution, deployment or live database/migration execution. Keep secrets and customer data out of skill resources and reports.
