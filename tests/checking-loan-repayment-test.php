<?php
// Offline: php -n tests/checking-loan-repayment-test.php
require __DIR__.'/../public/supplies/sp/tor/api/checkingLoanRepayment.php';
class LoanRepaymentSchemaDb {
    public $exists;
    public function GetDataBySQL($sql, $params) {
        if ($params !== array() || strpos($sql, "'i_loan_repayment'") === false) {
            throw new RuntimeException('Unexpected schema lookup');
        }
        return $this->exists ? 1 : null;
    }
}
foreach (array('supplies','procure') as $workspace) {
    $source = file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/mnCheckingController.php');
    $ui = file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/checking.js');
    if (strpos($ui, 'id: "i_loan_repayment"') < strpos($ui, 'id: "i_reserve_pay"')) {
        throw new RuntimeException('Loan repayment must follow advance payer');
    }
    $prefix = 'if ($hasLoanRepaymentColumn) $arrParam[] = ';
    $start = strpos($source, $prefix);
    if ($start === false) throw new RuntimeException('Missing bound save value');
    $statement = substr($source, $start, strpos($source, ';', $start)-$start+1);
    foreach (array(false,true) as $hasLoanRepaymentColumn) {
        foreach (array(array(),array('i_loan_repayment'=>'1'),array('i_loan_repayment'=>'0')) as $data) {
            $arrParam = array();
            eval($statement);
            $expected = $hasLoanRepaymentColumn ? array(!empty($data['i_loan_repayment']) ? 1 : 0) : array();
            if ($arrParam !== $expected) throw new RuntimeException('Incorrect checkbox save value');
        }
        $db = new LoanRepaymentSchemaDb();
        $db->exists = $hasLoanRepaymentColumn;
        if (checkingHasLoanRepaymentColumn($db) !== $hasLoanRepaymentColumn) throw new RuntimeException('Incorrect schema fallback');
    }
    if (strpos($source, '($hasLoanRepaymentColumn ? " , i_loan_repayment = ?" : "")') === false ||
        strpos($source, "'CAST(0 AS bit)'") === false ||
        strpos($source, '"i_loan_repayment" => intval($row["i_loan_repayment"] ?? 0)') === false) {
        throw new RuntimeException('Missing schema-compatible load/save');
    }
}
echo "PASS: both workspaces load/save checkbox, clear unchecked values and handle missing schema\n";
