<?php
// Offline: execute the year assignments used by the actual save endpoint.
class CheckingDateConverter {function bc_to_ad($value) {return $value;}}
$date = new CheckingDateConverter();
class CheckingDbStub {function GetDataBySQL($sql,$args){return array('c_overlap'=>'');}}
$db = new CheckingDbStub();
foreach (array('supplies','procure') as $workspace) {
    $source = file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/mnCheckingController.php');
    $start = strpos($source, '        $checkingDate = new DateTimeImmutable(');
    $end = strpos($source, '        $ret_id = $data["id"];', $start);
    foreach (array('2026-07-03'=>2026, '2026-09-30'=>2026, '2026-10-01'=>2027, '2027-01-01'=>2027) as $value=>$expected) {
        $data = array('d_checking_date'=>$value, 'i_budget_year'=>2030, 'i_yyyy_overlap'=>2020);
        $_REQUEST = array('i_budget_year'=>2030, 'i_yyyy_overlap'=>2020);
        eval(substr($source, $start, $end-$start));
        foreach (array('i_budget_year','i_yyyy_overlap') as $key) {
            if ($data[$key] !== $expected || $_REQUEST[$key] !== $expected) throw new RuntimeException('Save trusted an inconsistent client year');
        }
    }
}
foreach (array('supplies','procure') as $workspace) {
// เลือกใบกันแล้ว (c_booking) ต้องคงปีที่ใช้เงินของใบกันไว้
$source = file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/mnCheckingController.php');
$start = strpos($source, '        $checkingDate = new DateTimeImmutable(');
$end = strpos($source, '        $ret_id = $data["id"];', $start);
$data = array('d_checking_date'=>'2026-12-20', 'i_budget_year'=>2030, 'i_yyyy_overlap'=>2026, 'c_booking'=>'123', 'id'=>1);
$_REQUEST = array();
eval(substr($source, $start, $end-$start));
if ($data['i_budget_year'] !== 2027 || $data['i_yyyy_overlap'] !== 2026) throw new RuntimeException('overrode the carryover use-year');
}
echo "PASS: both save endpoints enforce (and keep the carryover use-year when a booking is chosen) the inspection fiscal year across September/October and calendar rollover\n";
