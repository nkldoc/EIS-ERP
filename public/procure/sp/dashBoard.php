<?php
// Legacy dashboard links now open the PR progress menu.
require_once __DIR__ . '/../conf/config.php';

if (empty($_SESSION['user_id'])) {
    header('Location: /procure/access/signin.php');
    exit;
}

header('Location: /procure/sp/tor_all.php?st=pro0001');
exit;
