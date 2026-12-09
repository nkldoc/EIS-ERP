<?php
require __DIR__.'/../public/'.($argv[1] ?? 'supplies').'/sp/tor/api/checkingPeriodGuard.php';
function expect($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$boundary = checkingClosedPeriodBoundary(array('c_yyyy'=>2569,'c_mm'=>9));
expect($boundary['min_date']==='2026-10-01', 'September closes through September 30');
expect(checkingPeriodDateError('2026-09-30', $boundary)!=='', 'Reject last day of closed month');
expect(checkingPeriodDateError('2025-12-01', $boundary)!=='', 'Reject prior year');
expect(checkingPeriodDateError('2026-10-01', $boundary)==='', 'Allow first open day');
expect(checkingPeriodDateError('2026-12-20', $boundary)==='', 'Allow December inspection');
expect(strpos(checkingPeriodDateError('2026-08-11', $boundary), '09/2569')!==false, 'Explain latest closed month');
expect(checkingPeriodDateError('2026-02-30', $boundary)!=='', 'Reject invalid date');
expect(checkingPeriodDateError('2026-01-01', null)==='', 'No closed periods');
expect(checkingClosedPeriodBoundary(array('c_yyyy'=>2026,'c_mm'=>12))['min_date']==='2027-01-01', 'AD year and December rollover');
expect(checkingClosedPeriodBoundary(array('c_yyyy'=>2567,'c_mm'=>2))['min_date']==='2024-03-01', 'Leap year');
try { checkingClosedPeriodBoundary(array('c_yyyy'=>2569,'c_mm'=>13)); throw new LogicException('Expected invalid period'); }
catch (RuntimeException $error) { expect(!($error instanceof LogicException), 'Reject invalid period'); }
echo "PASS: closed accounting period boundaries and reasons\n";
