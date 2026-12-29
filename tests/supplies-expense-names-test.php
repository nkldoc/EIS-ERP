<?php
// Standalone fixtures; no database or SQL Server extension required.
require dirname(__DIR__) . '/app/SuppliesExpenseNames.php';
function checkExpenseName($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
class ExpenseNameFixtureDb {
    public $queries = array();
    public $freed = 0;
    public function QueryParam($sql, $params) {
        $this->queries[] = array($sql, $params);
        $rows = array(
            array('c_code' => '100100020029', 'c_name' => $params[0] === 2027 ? 'MRI 7 ปี (2566-2572)' : 'MRI 5 ปี (2566-2570)'),
            array('c_code' => '100100020029', 'c_name' => 'Duplicate inactive code'),
            array('c_code' => '002', 'c_name' => 'Canonical master fallback'),
        );
        return (object)array('rows' => $rows);
    }
    public function Fetch($stmt) { return array_shift($stmt->rows); }
    public function FreeSTMT($stmt) { $this->freed++; }
}
checkExpenseName(SuppliesExpenseNames::year(array('i_year' => 2570)) === 2027, 'BE year');
checkExpenseName(SuppliesExpenseNames::year(array('i_yyyy' => '2026')) === 2026, 'AD year');
checkExpenseName(SuppliesExpenseNames::year(array('expense_name_year' => 2569, 'i_year' => 2027)) === 2026, 'Name year wins over unrelated filter year');
checkExpenseName(SuppliesExpenseNames::year(array('i_year' => array(2027)), 2026) === 2026, 'Reject arrays');
checkExpenseName(SuppliesExpenseNames::year(array('i_year' => '2027 OR 1=1'), 2026) === 2026, 'Reject SQL input');
checkExpenseName(SuppliesExpenseNames::year(array(), 2570) === 2027, 'Configured BE year');
$currentFiscalYear = (int)date('Y') + ((int)date('n') >= 10 ? 1 : 0);
checkExpenseName(SuppliesExpenseNames::year(array(), 1) === $currentFiscalYear, 'Invalid configured year falls back to actual fiscal year');
$db = new ExpenseNameFixtureDb();
foreach (array('bg_expense_id', 'po_expense_id') as $idKey) {
    $row = array($idKey => '991', 'c_code' => '100100020029', 'c_name' => 'Legacy name', 'i_enable' => 1, 'f_amt' => 123);
    $updated = SuppliesExpenseNames::row($db, $row, array('i_year' => 2570));
    checkExpenseName($updated['c_name'] === 'MRI 7 ปี (2566-2572)', 'Use annual name in both ID systems');
    unset($updated['c_name'], $row['c_name']);
    checkExpenseName($updated === $row, 'Preserve IDs, flags, codes and amounts');
}
checkExpenseName(count($db->queries) === 1 && $db->freed === 1, 'One query per request year, no N+1 queries');
checkExpenseName($db->queries[0][1] === array(2027), 'Bind normalized year');
checkExpenseName(strpos($db->queries[0][0], 'b.i_step=4 AND b.i_year=?') !== false, 'Same annual source as project form');
checkExpenseName(strpos($db->queries[0][0], 'LEFT JOIN') !== false && strpos($db->queries[0][0], 'ISNULL(b.c_name, a.c_name)') !== false, 'Fallback matches project query');
$otherYear = SuppliesExpenseNames::row($db, array('c_code' => '100100020029', 'c_name' => 'old'), array('i_year' => 2026));
checkExpenseName($otherYear['c_name'] === 'MRI 5 ปี (2566-2570)', 'Do not reuse names from another year');
$fallback = SuppliesExpenseNames::row($db, array('c_code' => '002', 'c_name' => 'Legacy master'), array('i_year' => 2027));
checkExpenseName($fallback['c_name'] === 'Canonical master fallback', 'Use canonical master when no annual rename exists');
$unmapped = array('c_code' => 'legacy-only', 'c_name' => 'Keep old item', 'po_expense_id' => '11');
checkExpenseName(SuppliesExpenseNames::row($db, $unmapped, array('i_year' => 2027)) === $unmapped, 'Keep legacy-only items');
$sentinel = array('id' => '0', 'c_name' => '- all -');
checkExpenseName(SuppliesExpenseNames::row($db, $sentinel, array()) === $sentinel, 'Preserve empty/all rows');
echo "PASS: annual expense names, both ID systems, AD/BE years, fallback and one bound query per year\n";
