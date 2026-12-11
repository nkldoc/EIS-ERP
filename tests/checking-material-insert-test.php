<?php
// Offline: evaluate the actual INSERT validation block without bootstrapping DB/session configuration.
// php tests/checking-material-insert-test.php [supplies|procure] [material|service|asset|holding|wip|asset-missing]
$workspace = $argv[1] ?? 'supplies';
$scenario = $argv[2] ?? 'material';
if (!in_array($workspace, array('supplies','procure'), true)) exit(1);
function requirePaidCheckingAdmin($db, $id) {}
function checkingAssetAccountingContext($db, $id) {
    $GLOBALS['contextCalls']++;
    return array('rule'=>in_array($GLOBALS['scenario'], array('holding','wip')) ? $GLOBALS['scenario'] : 'asset', 'holding_am_mode_id'=>35);
}
function applyCheckingAssetAccountingRule(&$request, &$data, $context) {
    if (intval($request['i_product_type']) !== 2) throw new RuntimeException('Applied asset rule to material/service');
    $GLOBALS['applied'] = true;
}
$contextCalls = 0; $applied = false; $db = null; $data = array();
$type = $scenario === 'material' ? 1 : ($scenario === 'service' ? 0 : 2);
$_REQUEST = array('i_product_type'=>$type, 'inv_mode_id'=>108, 'am_mode_id'=>$scenario === 'asset' ? 21 : 0, 'sp_check_period_hdr_id'=>9);
$source = file_get_contents(__DIR__.'/../public/'.$workspace.'/sp/tor/api/mnCheckingController.php');
$start = strpos($source, 'case "INSERT_CHECKING_DTL":') + strlen('case "INSERT_CHECKING_DTL":');
$end = strpos($source, '$hdr_id =', $start);
eval(substr($source, $start, $end-$start));
if ($scenario === 'asset-missing') throw new RuntimeException('Missing asset category was not rejected');
if ($type !== 2 && ($contextCalls || $applied)) throw new RuntimeException('Non-asset triggered asset validation');
if ($type === 2 && ($contextCalls !== 1 || !$applied)) throw new RuntimeException('Lost asset validation');
if ($_REQUEST['inv_mode_id'] !== 108) throw new RuntimeException('Material category changed');
echo "PASS: $workspace $scenario validation\n";
