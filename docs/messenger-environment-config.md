# Messenger configuration: dev / production

Supplies and Procure now version `conf/presence/presence.config.php` in Git. Both load profiles from `public/supplies/conf/presence/PresenceEnvironment.php`.

| Environment | Storage | WebSocket |
|---|---|---|
| Production | `//NMU-EIS-DOC/EIS-Presence$` | `wss://doc-eis.nmu.ac.th/eis-docs/presence` |
| Dev/local | `D:/EIS-DOCS/storage/presence` if present, otherwise ERP `storage/presence/dev` | `wss://dev-eis.nmu.ac.th:4003/presence` |

`EIS_APP_ENV=production`, `dev` or `local` takes precedence over hostname detection. Without it, `eis.nmu.ac.th`, `doc-eis.nmu.ac.th`, `10.10.10.2`, and `192.168.168.3` select production; other hosts select dev. A deployment using another hostname must explicitly set the environment. Dev Node must use its corresponding dev storage and keys.

`EIS_PRESENCE_CONFIG` still selects an external config. `EIS_DOCS_PRESENCE_DIR` and `EIS_PRESENCE_WS_URL` still override the corresponding application settings. Review existing overrides when deploying; they may keep old values active. `presence.dev.local.php` is no longer loaded automatically.

Before the first deployment, back up existing untracked `presence.config.php` files outside the web root and move those files aside so Git can install the versioned files. Do not overwrite existing files without reviewing deployment-specific settings. Do not use the old share-configuration scripts to replace the new dynamic config with a production-only array.

Config files contain paths and URLs only. Keep signing keys outside Git and the web root. The `.secret` files remain ignored. SMB authentication, share/NTFS permissions and PHP's actual IIS identity must still be configured on the servers; versioned config does not grant access.

Checks: `php -n tests/presence-environment-config-test.php` and `php -n tests/supplies-presence-production-test.php`. These do not connect to the production share or issue signed tokens with production keys.
