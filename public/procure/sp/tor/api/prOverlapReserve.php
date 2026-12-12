<?php
// Compatibility route for older PR pages.
$_REQUEST['mode']='RESERVE';
require __DIR__.'/prOverlapController.php';
