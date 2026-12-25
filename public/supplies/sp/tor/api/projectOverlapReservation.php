<?php
require __DIR__ . '/../../../conf/config.php';
require_once __DIR__ . '/../../../lib/database/DatabaseServer.php';
require_once __DIR__ . '/projectOverlap.php';
$projectReservationSystem = 1;
$projectReservationSaveSelection = true;
require dirname(__DIR__,5) . '/app/ProjectOverlapReservationController.php';
