<?php
require __DIR__.'/../public/supplies/sp/tor/api/ContractProductTypeGuard.php';
class ProductGuardTestDb {public $row;function QueryParam($sql,$params){return true;}function Fetch($stmt){return $this->row;}}
$db=new ProductGuardTestDb();
foreach(array(array(1,0,false),array(1,null,false),array(1,1,true),array(1,2,true),array(1,3,true),array(2,0,true),array(3,0,true)) as $case){$db->row=array('i_purchase'=>$case[0],'i_product_type'=>$case[1]);if((contractProductTypeError($db,5594)==='')!==$case[2])throw new Exception('Guard failed');}
$db->row=false;if(contractProductTypeError($db,0)==='')throw new Exception('Missing PR allowed');
echo "Passed: server guard validates saved DB type, purchase/hire/rental, missing PR\n";
