<?php
require_once __DIR__ . '/../app/BillingUploadConfig.php';
function checkUploadConfig($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
checkUploadConfig(BillingUploadConfig::bytes('50M') === 52428800, 'MiB conversion');
checkUploadConfig(BillingUploadConfig::bytes('1G') === 1073741824, 'GiB conversion');
checkUploadConfig(BillingUploadConfig::ceiling() <= 300, 'Keep the IIS limit');
foreach ([0, -1, 301, 1.5, '10', false] as $invalid) {
    try { BillingUploadConfig::save($invalid, 1); throw new RuntimeException('Invalid size accepted'); }
    catch (InvalidArgumentException $expected) {}
}
echo "PASS: size parsing, server ceiling and invalid configuration rejection\n";
