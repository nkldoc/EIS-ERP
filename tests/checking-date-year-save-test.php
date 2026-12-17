<?php
// Offline: execute the year assignments used by the actual save endpoint.
class CheckingDateConverter {function bc_to_ad($value) {return $value;}}
$date = new CheckingDateConverter();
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
echo "PASS: both save endpoints enforce the inspection fiscal year across September/October and calendar rollover\n";
