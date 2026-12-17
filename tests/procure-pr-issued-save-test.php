<?php
// Offline: guard a repeat GENCODE request using the actual endpoint block.
class IssuedPrDb {
    public $code, $committed=false;
    function GetDataBySQL($sql,$params) {
        if ($params!==array(2094) || strpos($sql,'UPDLOCK,HOLDLOCK')===false) throw new RuntimeException('Unbound or unlocked PR');
        return array('tor_id'=>2094,'c_code'=>$this->code);
    }
    function CommitTran() {$this->committed=true;return true;}
}
$source=file_get_contents(__DIR__.'/../public/procure/sp/tor/api/mnTorControllerReq.php');
$start=strpos($source,"if (\$mode === 'GENCODE') {");
$end=strpos($source,'switch ($mode) {',$start);
$guard=str_replace('exit;', 'return;',substr($source,$start,$end-$start));
foreach(array('PR11225690800008','') as $code) {
    $db=new IssuedPrDb();$db->code=$code;$mode='GENCODE';$data=array('id'=>2094);
    ob_start();(function()use($guard,$db,$mode,$data){eval($guard);})();$output=ob_get_clean();
    if($code!=='') {
        $result=json_decode($output,true);
        if(!$db->committed || $result['c_code']!==$code || $result['id']!==2094) throw new RuntimeException('Issued PR was not preserved');
    } elseif($db->committed || $output!=='') throw new RuntimeException('New PR numbering was blocked');
}
echo "PASS: repeated numbering preserves the issued PR; unissued PR reaches numbering\n";
