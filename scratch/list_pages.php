<?php
$dirs = glob('*', GLOB_ONLYDIR);
foreach ($dirs as $d) {
    if (in_array($d, ['vendor', 'scratch', 'assets', '.git', 'css', 'js', 'fonts', 'images'])) continue;
    $files = glob("$d/*.php");
    echo "[$d] (" . count($files) . "):\n";
    foreach ($files as $f) {
        echo "  " . basename($f) . "\n";
    }
}
$rootFiles = glob("*.php");
echo "[root] (" . count($rootFiles) . "):\n";
foreach ($rootFiles as $f) {
    echo "  " . basename($f) . "\n";
}
