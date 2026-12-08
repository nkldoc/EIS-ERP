<?php
require __DIR__.'/../public/supplies/bi/api/ProcurementWorklineFilter.php';
$params=array();if(procurementWorklineCondition('s',$params,array('workline_id'=>''))!==''||$params)throw new RuntimeException('All worklines must stay unfiltered');
foreach(array('2'=>2,'0'=>0) as $input=>$expected){$params=array();$sql=procurementWorklineCondition('s',$params,array('workline_id'=>$input));if($sql!==' AND ISNULL(s.dc_department_id,0)=?'||$params!==array($expected))throw new RuntimeException('Bound workline filter failed');}
foreach(array('-1','2 OR 1=1','invalid',array(2)) as $value){$params=array();try{procurementWorklineCondition('s',$params,array('workline_id'=>$value));throw new RuntimeException('Invalid filter accepted');}catch(InvalidArgumentException $e){}}
echo "PASS: bound workline IDs, explicit unknown zero, all worklines, invalid IDs rejected\n";
