<?php
require __DIR__.'/../../../conf/config.php';
require_once __DIR__.'/prOverlapDatabase.php';
require_once __DIR__.'/prOverlapReservation.php';
header('Content-Type: application/json; charset=utf-8');
try {
    if (empty($_SESSION['user_id'])) throw new DomainException('Session expired');
    $mode=(string)($_REQUEST['mode'] ?? '');
    if ($mode==='LIST') {
        $db=new PrOverlapDatabase();
        list($sql,$params)=prOverlapQuery($_SESSION, 0, max(0, (int)($_REQUEST['own_pr_id'] ?? 0)));
        $stmt=$db->QueryParam($sql,$params);$rows=array();
        while ($row=$db->Fetch($stmt)) $rows[]=$row;
        $db->FreeSTMT($stmt);
        echo json_encode(array('success'=>true,'rows'=>$rows,'is_admin'=>prOverlapIsAdmin($_SESSION)));
        exit;
    }
    $token=hash_hmac('sha256','pr-overlap-reserve|'.$_SESSION['user_id'],session_id());
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || !hash_equals($token,(string)($_POST['csrf_token'] ?? ''))) throw new DomainException('Please reopen the PR form');
    $id=(int)($_POST['id'] ?? 0);
    if ($id<=0) throw new DomainException('Save the PR first');
    if (!in_array($mode,array('SAVE_SELECTION','RESERVE'),true)) throw new DomainException('Invalid overlap action');
    $db=new PrOverlapDatabase();
    if ($mode==='SAVE_SELECTION') {
        $doc=prOverlapSaveSelectionTransaction($db,$_SESSION,$id,(int)($_POST['pr_overlap_id'] ?? 0));
        $result=array('success'=>true,'c_overlap'=>$doc['c_code_ref'],'i_overlap'=>1);
    } else {
        $reserve=prOverlapReserveTransaction($db,$_SESSION,$id,(int)($_POST['pr_overlap_id'] ?? 0));
        $result=array('success'=>true,'bg_reserve_overlap_id'=>$reserve,'i_overlap'=>2);
    }
    $result['api_version']='pr-overlap-controller-v3';
    echo json_encode($result);
} catch (Exception $e) {
    $result=prOverlapReserveError($e);$result['api_version']='pr-overlap-controller-v3';
    echo json_encode($result);
}
