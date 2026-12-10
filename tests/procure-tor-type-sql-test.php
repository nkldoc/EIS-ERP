<?php
$root = __DIR__ . '/../public/procure/sp';
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$tested = 0;
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') continue;
    $path = str_replace('\\', '/', $file->getPathname());
    if (strpos($path, '/lib/') !== false || strpos($path, '/vendor/') !== false || strpos($path, '/uploads/') !== false) continue;
    foreach (file($file->getPathname()) as $line) {
        if (strpos(ltrim($line), '//') === 0 || strpos($line, '$wh .=') === false || strpos($line, "a.tor_type_id =") === false || strpos($line, "\$_REQUEST['tor_type_id']") === false) continue;
        foreach (array('' => '', '0' => '', '3' => ' and a.tor_type_id =3', 'invalid' => '') as $input => $expected) {
            $_REQUEST['tor_type_id'] = (string) $input;
            $wh = '';
            eval($line);
            if ($wh !== $expected) throw new RuntimeException($path . ': unexpected filter for ' . $input . ': ' . $wh);
        }
        $tested++;
    }
}
if ($tested < 30) throw new RuntimeException('Missing filter cases: ' . $tested);
echo "PASS: $tested filters accept blank, zero, valid ID and invalid text\n";
