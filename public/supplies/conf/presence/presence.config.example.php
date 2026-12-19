<?php
// The versioned presence.config.php already supports dev and production.
// Set EIS_APP_ENV=production|dev|local to override hostname detection.
// EIS_PRESENCE_CONFIG can select an external config for a custom deployment.
require_once __DIR__ . '/PresenceEnvironment.php';
return PresenceEnvironment::defaults();
