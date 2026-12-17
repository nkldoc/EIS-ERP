<?php
// Offline: run the actual accounting context resolver and enforcement functions.
$workspace = $argv[1] ?? 'supplies';
$source = file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/mnCheckingController.php');
$start = strpos($source, 'function checkingAssetAccountingContext(');
$end = strpos($source, 'function shouldUseWorkInProcessAccount(', $start);
eval(substr($source, $start, $end-$start));
define('DB_CENTER', 'center.');
class AccountingContextDb {
    public $row;
    function QueryParam($sql, $params) {return true;}
    function Fetch($stmt) {return $this->row;}
}
$db = new AccountingContextDb();
foreach (array(1=>'holding', 2=>'wip') as $installments=>$expected) {
    $db->row = array('installment_count'=>$installments, 'period_row_count'=>$installments,
        'budget_year_count'=>1, 'dc_expense_budget_type_id'=>1,
        'dc_expense_budget_type2_id'=>0, 'dc_expense_budget_type3_id'=>0, 'holding_am_mode_id'=>35);
    $context = checkingAssetAccountingContext($db, 9);
    if ($context['rule'] !== $expected) throw new RuntimeException('Incorrect accounting rule');
    $request = array('i_product_type'=>2, 'am_mode_id'=>21, 'f_net_total_price'=>107);
    $data = array();
    applyCheckingAssetAccountingRule($request, $data, $context);
    if ($expected === 'holding' && ($request['am_mode_id'] !== 35 || $data['am_mode_id'] !== 35)) throw new RuntimeException('Holding category not enforced');
    if ($expected === 'wip' && $request['f_wip_total_price'] != 107) throw new RuntimeException('Multiple installments lost WIP');
}
echo "PASS: $workspace single installment forces holding; multiple installments retain WIP\n";
