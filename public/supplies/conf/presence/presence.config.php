<?php
declare(strict_types=1);

// Versioned config for both dev and production; signing keys stay in private storage.
require_once __DIR__ . '/PresenceEnvironment.php';
return PresenceEnvironment::defaults();
