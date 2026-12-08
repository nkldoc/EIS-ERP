<?php
// Standalone: php -n tests/contract-admin-custom-tabs-test.php (no database).
$source = file_get_contents(__DIR__.'/../public/supplies/sp/tor/api/mnCheckingController.php');
$start = strpos($source, '        // Embedded Admin tabs load one inspection');
$end = strpos($source, '        $sqlTempTable =', $start);
$scope = str_replace('exit;', 'throw new RuntimeException("denied");', substr($source,$start,$end-$start));
foreach (array(array(null,0,false),array(22,1,false),array(22,0,true),array(0,1,true)) as $case) {
    list($id,$admin,$deny)=$case;
    $_REQUEST=$id===null ? array() : array('admin_detail_check_id'=>$id);
    $_SESSION=array('dc_center_user'=>$admin);
    $where='department scope';$wh='main grid filters';$arrParam=array();$arrCountParam=array();$denied=false;
    ob_start();
    try { eval($scope); } catch (RuntimeException $e) { $denied=true; }
    ob_end_clean();
    if ($deny!==$denied) throw new RuntimeException('Incorrect Admin access guard');
    if ($id===null && ($where!=='department scope'||$wh!=='main grid filters')) throw new RuntimeException('Normal list scope changed');
    if ($id===22 && $admin===1 && ($where!=='' || $wh!==' AND cc.sp_check_period_hdr_id = ?' || $arrParam!==array(22) || $arrCountParam!==array(22))) {
        throw new RuntimeException('Selected inspection must be bound in both list and count queries');
    }
}
echo "PASS: Admin-only exact inspection binding, invalid IDs rejected, normal list scope preserved\n";
