<?php
// Offline only: never loads local credentials or opens a database connection.
require __DIR__ . '/../public/api-eis/procure/classes/ErpSimulatorLookup.php';
foreach (['NMU_ERP','NMU_EIS'] as $name) {
    if (ErpSimulatorLookup::databaseName($name) !== '[' . $name . ']') throw new RuntimeException('Invalid quoted name');
}
foreach (['NMU_ERP]; DROP TABLE x;--', '', 'name.database', 'db;Encrypt=no'] as $name) {
    try { ErpSimulatorLookup::databaseName($name); }
    catch (InvalidArgumentException $e) { continue; }
    throw new RuntimeException('Unsafe name accepted');
}
echo "PASS: lookup database identifier validation; offline only.\n";

require_once __DIR__ . '/../public/api-eis/procure/conf/runtime.php';
foreach ([['production','/api-eis/procure/x','production'], ['local','/procure/x','local'], [null,'/procure/x','production'], [null,'/api-eis/procure/x','local'], ['development','/','local']] as $case) {
    if (eisRuntimeEnvironment($case[0], $case[1]) !== $case[2]) throw new RuntimeException('Wrong environment');
}
foreach (['local','production'] as $environment) {
    if (basename(ErpSimulatorLookup::configFile($environment)) !== 'erp-lookup.' . $environment . '.json') throw new RuntimeException('Wrong lookup file');
}
try { eisRuntimeEnvironment('invalid', '/'); throw new LogicException('Invalid environment accepted'); }
catch (RuntimeException $e) {}
echo "PASS: production/local environment selection and isolated lookup paths.\n";

