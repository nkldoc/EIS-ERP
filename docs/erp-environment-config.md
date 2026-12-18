# ERP API environment configuration

Set `APP_ENV=production` or `APP_ENV=local` in the server process environment.
`development` and `dev` are aliases for local; `prod` is an alias for production.
Without APP_ENV, `/procure/` selects production and `/api-eis/procure/` selects local.
For other routes, explicitly set APP_ENV on production.

Private files under `public/api-eis/procure/conf/`:

| Purpose | Local | Production |
| --- | --- | --- |
| Authentication and database defaults | database.local.php | database.production.php |
| ERP search SQL connection | erp-lookup.local.json | erp-lookup.production.json |

`database.php` loads only the selected environment file. Existing MYSQL_DB_* and
MSSQL_DB_* process environment overrides still apply. ERP lookup does not fall
back to the other environment. These private configuration files are excluded
from Git with the existing public/api-eis ignore rule.

Create the lookup configuration on its target machine using PowerShell:

```powershell
./scripts/Set-ErpLookupConnection.ps1 -Environment production -ProcurePath C:/procure -Server SQL_SERVER
```

Use `-Environment local` and the local application path for local setup. The
script prompts for the password without displaying it. Set the correct server,
database names and user for each environment. Existing erp-lookup.local.json is
retained; production requires its own erp-lookup.production.json.

Deploy runtime.php, database.php and ErpSimulatorLookup.php together, and provision
the matching private configuration files separately. Do not overwrite server
credentials from another environment. ERP DEV/Production in the UI selects the
outgoing ERP host only; it does not select the EIS database configuration.

## Machine configuration

`conf/environment.local.php` pins the environment for an individual machine:

```php
<?php
return 'production'; // use 'local' on DEV
```

This private file takes precedence over APP_ENV and URL detection. The current
checkout is pinned to local. Do not copy this file from DEV to production.
Production defaults use SQL Server 192.168.201.3 and MySQL 192.168.201.24;
local defaults use SQL Server `.` and MySQL localhost.
If the selected erp-lookup JSON does not exist, lookup reuses the same environment's
MSSQL configuration, including Encrypt and TrustServerCertificate. An existing
JSON explicitly overrides that environment. Invalid JSON does not fall back.
