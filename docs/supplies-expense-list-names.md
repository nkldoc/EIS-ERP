# Supplies expense list names

Legacy Supplies expense lookup APIs now use `app/SuppliesExpenseNames.php` to display
the same annual names as the continuing-contract expense list. The original queries
still determine eligibility, ordering and IDs; only the displayed expense name changes.

- Canonical source: `NMU_EIS.dbo.bg_expense` with a left join to
  `NMU_EIS.dbo.bg_down_temp_dc_expense`, `i_step=4`, for the requested fiscal year.
- Match legacy expense records by `c_code`, preserving their `po_expense_id` or
  `bg_expense_id`. Missing annual names fall back to the canonical master name;
  codes absent from that master retain their existing name.
- Read the name map once per database connection/year per request, not per row.
- Year precedence: `expense_name_year`, `i_year`, `i_yyyy`, `i_budget_year`, `bg_year`,
  then valid `YEARBG`, otherwise the actual Thai fiscal year. AD and BE years are accepted.
- Applies to expense lookup branches under `sp/api`, `sp/tor/api`, `po/api`,
  `bi/api`, `dc/api`, `alert/api` and `asset/api`, including BI `get_options.php`.
- `public/supplies/js/expense-list-year.js`, loaded by `lib/loadJs.php`, refreshes
  legacy local expense combos when opened for another fiscal year. It reads the
  nearest form's year and preserves the saved selection. The existing
  `project_expense_year` lookup retains its dedicated year-loading behavior.

Deployment must include the new helper under `app/`, the new JavaScript file,
`public/supplies/lib/loadJs.php`, and all changed lookup PHP files together.
No schema migration is required.

Checks (standalone fixtures; no live database access):

```text
php -n tests/supplies-expense-names-test.php
node tests/supplies-expense-list-year-test.cjs
node tests/pr-expense-year-test.cjs
```

Live SQL Server data and deployed menus still require verification after deployment.
