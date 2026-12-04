<?php
// php tests/procure-contract-year-test.php
require __DIR__ . '/../public/procure/sp/tor/api/ContractFiscalYear.php';

$cases = array(
    '2026-12-04' => 2570,
    '2026-10-01' => 2570,
    '2026-09-30' => 2569,
    '2027-01-15' => 2570,
    '2027-10-01' => 2571,
    '' => 0,
    '04-12-2569' => 0,
    '2026-02-30' => 0,
);
$failed = 0;
foreach ($cases as $day => $expected) {
    $actual = contractFiscalYearBE($day);
    if ($actual !== $expected) {
        $failed++;
        echo "FAIL '{$day}': expected {$expected}, got {$actual}\n";
    }
}

$api = file_get_contents(__DIR__ . '/../public/procure/sp/tor/api/mnContractCode.php');
if (strpos($api, "\$data['ym'] = (string) \$contractYear;") === false) {
    $failed++;
    echo "FAIL GENCODECST does not use the contract date year\n";
}

echo $failed ? "{$failed} failure(s)\n" : "OK procure contract year\n";
exit($failed ? 1 : 0);
