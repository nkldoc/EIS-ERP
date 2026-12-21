<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/SuppliesAiKnowledge.php';

$manual = SuppliesAiKnowledge::loadManual();
$instruction = SuppliesAiKnowledge::systemInstruction($manual);
$checks = [
    'production manual title is present' => strpos($manual, 'EIS-DOCS') !== false,
    'manual contains workflow guidance' => strpos($manual, 'Workflow') !== false,
    'manual includes template guidance' => strpos($manual, 'Template') !== false,
    'assistant must refuse unsupported answers' => strpos($instruction, 'ห้ามเดา') !== false,
    'manual content is included in the assistant context' => strpos($instruction, $manual) !== false,
];

foreach ($checks as $name => $passed) {
    if (!$passed) {
        fwrite(STDERR, 'FAIL: ' . $name . PHP_EOL);
        exit(1);
    }
}

echo 'PASS: ' . count($checks) . " supplies AI knowledge checks\n";
