<?php
$pages = [];
$dirs = glob('*', GLOB_ONLYDIR);
foreach ($dirs as $d) {
    if (in_array($d, ['vendor', 'scratch', 'assets', '.git'])) continue;
    foreach (glob("$d/*.php") as $f) {
        $pages[] = str_replace('\\', '/', $f);
    }
}

$noHeader = [];
$noFooter = [];
foreach ($pages as $p) {
    if (strpos($p, 'print') !== false || strpos($p, '.inc.php') !== false) continue;
    $content = file_get_contents($p);
    if (strpos($content, 'header.php') === false) {
        $noHeader[] = $p;
    }
    if (strpos($content, 'footer.php') === false) {
        $noFooter[] = $p;
    }
}

echo "Pages without header.php (" . count($noHeader) . "):\n";
foreach ($noHeader as $f) echo "  $f\n";

echo "Pages without footer.php (" . count($noFooter) . "):\n";
foreach ($noFooter as $f) echo "  $f\n";
