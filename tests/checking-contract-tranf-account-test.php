<?php
// ทดสอบ applyContractTranfAccountOverride (procure mnCheckingController): สัญญา 911 -> บัญชี 50301020209 เมื่อระบบหยิบ 405/418
// รัน: php -n tests/checking-contract-tranf-account-test.php
$src = file_get_contents(__DIR__ . '/../public/procure/sp/tor/api/mnCheckingController.php');
if (!preg_match('/\/\/ สัญญาที่ต้องใช้บัญชีรายการตรวจรับตายตัว.*?\nfunction applyContractTranfAccountOverride.*?\n}\n/s', $src, $m)) {
    fwrite(STDERR, "FAIL: function not found\n");
    exit(1);
}
define('DB_CENTER', 'NMU_DATACENTER.dbo.');
eval(substr($m[0], strpos($m[0], 'function ')));

class StubDb {
    public $contract;
    public $codes = array(405 => '10207010101', 418 => '10208010101', 721 => '50301020209', 1310 => '40302050101');
    public function GetDataBySQL($sql, $params) {
        if (strpos($sql, 'sp_tor_contract_id') !== false) return $this->contract;
        if (strpos($sql, 'WHERE dc_acc_id = ?') !== false) return $this->codes[$params[0]] ?? '';
        if (strpos($sql, 'WHERE c_code = ?') !== false) return array_search($params[0], $this->codes);
        return null;
    }
}

$fail = 0;
function check($name, $got, $want) {
    global $fail;
    if ($got !== $want) { $fail++; echo "FAIL $name: got " . var_export($got, true) . " want " . var_export($want, true) . "\n"; }
    else echo "ok   $name\n";
}

$db = new StubDb();
$db->contract = 911;
$a = array('sp_check_period_hdr_id' => 2100, 'dc_acc_id' => 418); applyContractTranfAccountOverride($db, $a);
check('911 + 418 (งานระหว่างดำเนินการ) -> 721', $a['dc_acc_id'], 721);
$a = array('sp_check_period_hdr_id' => 2100, 'dc_acc_id' => 405); applyContractTranfAccountOverride($db, $a);
check('911 + 405 (โปรแกรม) -> 721', $a['dc_acc_id'], 721);
$a = array('sp_check_period_hdr_id' => 2100, 'dc_acc_id' => 1310); applyContractTranfAccountOverride($db, $a);
check('911 + บัญชีที่ผู้ใช้เลือกเอง ไม่ทับ', $a['dc_acc_id'], 1310);
$a = array('sp_check_period_hdr_id' => 2100, 'dc_acc_id' => 0); applyContractTranfAccountOverride($db, $a);
check('911 + ไม่มีบัญชี ไม่ทำอะไร', $a['dc_acc_id'], 0);
$db->contract = 500;
$a = array('sp_check_period_hdr_id' => 2100, 'dc_acc_id' => 418); applyContractTranfAccountOverride($db, $a);
check('สัญญาอื่น ไม่แตะ', $a['dc_acc_id'], 418);

echo $fail ? "FAILED: $fail\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
