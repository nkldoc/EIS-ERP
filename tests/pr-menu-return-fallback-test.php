<?php
// php -n tests/pr-menu-return-fallback-test.php. No config, real session or SQL connection.
// Exercise the actual list endpoint's optional loader in separate PHP processes.
$source=file_get_contents(__DIR__.'/../public/supplies/sp/tor/api/List_TorStep.php');
$start=strpos($source,'// Optional display metadata');
$end=strpos($source,'include("../../../conf/config.php")');
if($start===false || $end===false)throw new RuntimeException('Cannot find list optional-history loader');
$loader=substr($source,$start,$end-$start);
$directory=sys_get_temp_dir().'/eis-pr-history-'.bin2hex(random_bytes(8));
if(!mkdir($directory))throw new RuntimeException('Cannot create isolated fixture directory');
$runner=$directory.'/runner.php';$helper=$directory.'/PRMenuReturnHistory.php';
$row=array(array('id'=>41,'c_codeStatus'=>'normal','tor_status_id'=>26));
$program="<?php\n".$loader.'$data='.var_export($row,true).'; $result=listTorStepMenuHistory((object)array(),$data); echo json_encode(array("status"=>http_response_code()?:200,"data"=>$result));';
try {
    file_put_contents($runner,$program);
    $fixtures=array(
        'missing'=>null,
        'parse_error'=>'<?php function broken( {',
        'exception'=>'<?php function prMenuReturnDecorate($db,$data){throw new RuntimeException("simulated metadata failure");}',
        'type_error'=>'<?php function prMenuReturnDecorate($db,$data){strlen(array());}',
        'healthy'=>'<?php function prMenuReturnDecorate($db,$data){$data[0]["c_codeStatus"]="purple";return $data;}'
    );
    foreach($fixtures as $case=>$code){
        if(is_file($helper))unlink($helper);
        if($code!==null)file_put_contents($helper,$code);
        $pipes=array();
        $process=proc_open(escapeshellarg(PHP_BINARY).' -n '.escapeshellarg($runner),array(1=>array('pipe','w'),2=>array('pipe','w')),$pipes);
        $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        $reply=json_decode($out,true);
        if($exit!==0 || !$reply || $reply['status']!==200 || $error!=='')throw new RuntimeException($case.': expected JSON 200 without FastCGI stderr; '.$out.$error);
        $expected=$row;if($case==='healthy')$expected[0]['c_codeStatus']='purple';
        if($reply['data']!==$expected)throw new RuntimeException($case.': list rows changed unexpectedly');
    }
} finally {
    if(is_file($helper))unlink($helper);
    if(is_file($runner))unlink($runner);
    rmdir($directory);
}
echo "PASS: missing/broken helper and runtime failures preserve list JSON 200 without stderr; healthy highlighting still works\n";
