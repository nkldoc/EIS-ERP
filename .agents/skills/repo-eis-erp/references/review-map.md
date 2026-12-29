# Repository review map

- IIS routes into public/. Choose public/supplies/ or public/procure/ from the actual request. Similar filenames do not justify scanning or changing both.
- sp/tor/: PR, contracts and checking. Check role and object access, status transitions, transactions and audit records.
- bi/: reports. Check data access boundaries and bound filter values.
- po/: disbursement. Check permissions, CSRF and atomic state changes.
- SQL Server wrappers may implement binding and authorization indirectly: inspect their definitions before classifying findings.
- Exclude bundled libraries, vendor assets, uploads, logs, dist, output and tmp from broad scans. Disclose exclusions; expand only for relevant dependencies.
- Preserve Thai text and encoding when reading sources. Do not expose local configuration values.
- Read only relevant task documentation listed by AGENTS.md. Deployment and migration execution are outside this review.
