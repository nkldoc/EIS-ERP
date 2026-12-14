<?php
// Offline: evaluate actual overlap read block; never include config or connect to a database.
class PrReservationListDb {
    public $remaining=array(),$queries=array();
    function QueryParam($sql,$params) {
        $this->queries[]=array($sql,$params);
        $byPr=strpos($sql,'AND pr_id = ?')!==false;
        foreach(array(
            array('pr_id'=>2093,'po_id'=>0),
            array('pr_id'=>2093,'po_id'=>1642),
            array('pr_id'=>9999,'po_id'=>1642)
        ) as $row) {
            if ($row[$byPr?'pr_id':'po_id']==$params[0]) $this->remaining[]=$row+array('d_create'=>null,'d_update'=>null);
        }
        return true;
    }
    function Fetch($stmt) {return array_shift($this->remaining);}
}
foreach(array('procure'=>3,'supplies'=>1) as $workspace=>$system) {
    $source=file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/List_mnChck_book.php');
    $start=strpos($source,'if ($type == "po_money_overlap")');
    $end=strpos($source,'}else if ($type == "po_money")',$start);
    $block=str_replace('exit();','return;',substr($source,$start,$end-$start).'}');
    foreach(array('pr','po','invalid') as $scope) {
        $type='po_money_overlap';$db=new PrReservationListDb();
        $_REQUEST=array('pr_id'=>2093,'po_id'=>1642);
        if ($scope!=='po') $_REQUEST['lookup_scope']='pr';
        if ($scope==='invalid') $_REQUEST['pr_id']=0;
        ob_start();eval($block);$result=json_decode(ob_get_clean(),true);
        if (!$result['success']) throw new RuntimeException('Query failed');
        if ($scope==='invalid') {
            if ($result['rows'] || $db->queries) throw new RuntimeException('Missing ID must not scan all reservations');
            continue;
        }
        if (count($result['rows'])!==2) throw new RuntimeException('Wrong row count');
        if ($scope==='pr') {
            if ($result['rows'][0]['po_id']!==0 || $result['rows'][1]['pr_id']!==2093) throw new RuntimeException('PR-stage row hidden or unrelated PR leaked');
        } elseif ($result['rows'][0]['po_id']!==1642 || $result['rows'][1]['pr_id']!==9999) throw new RuntimeException('Legacy PO lookup changed');
        if (strpos($db->queries[0][0],"i_sys = $system")===false) throw new RuntimeException('Workspace system filter lost');
        if ($db->queries[0][1]!==array($scope==='pr'?2093:1642)) throw new RuntimeException('ID not bound');
    }
}
echo "PASS: PR lookup includes pre-PO reservations, excludes unrelated PRs, preserves PO lookups and system scope\n";
