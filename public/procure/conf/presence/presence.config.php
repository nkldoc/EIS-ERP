<?php
declare(strict_types=1);

// Share the environment profiles with Supplies; each system keeps its own secret.
require_once dirname(__DIR__, 3) . '/supplies/conf/presence/PresenceEnvironment.php';
return PresenceEnvironment::defaults();
