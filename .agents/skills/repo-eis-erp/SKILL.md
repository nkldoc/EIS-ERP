---
name: repo-eis-erp
description: Review security of EIS-ERP PHP/Ext JS endpoints and related SQL flows in supplies or procurement. Use for repository security audits; ordinary implementation belongs to eis-erp-maintenance.
---

# EIS-ERP security review

1. Read repository AGENTS.md and [review map](references/review-map.md). Establish the requested URL/menu, workspace and scope before selecting similarly named files.
2. Run `python .agents/skills/repo-eis-erp/scripts/preflight.py --repo .` to check local structure without running application code. Exit codes: 0 structure present, 2 missing structure or invalid path.
3. For a security scan, read and use `~/.agents/skills/shared-security-audit/SKILL.md`, including both required references, then run its script with the requested diff/tree scope. If missing, report that dependency; do not claim the audit ran.
4. Trace page -> JavaScript -> PHP endpoint -> SQL/helper. Inspect session, authorization, CSRF, binding, transaction and audit controls at the actual endpoint. Follow [review map](references/review-map.md).
5. Report using [repository report](assets/report.md) and the shared finding categories. Do not change code, delete files, run deployment, execute migrations or access a live database as part of this read-only review.

Never embed secrets, tokens, internal URLs or customer data in these skill files or output.
