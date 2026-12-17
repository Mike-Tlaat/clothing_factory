<?php
$helpData = file_get_contents(__DIR__ . '/../assets/js/core/help-data.js');
preg_match_all('/"([a-z0-9_]+)"\s*:\s*\{/i', $helpData, $matches);
$existingKeys = $matches[1] ?? [];

$dirs = ['attendance', 'employees', 'expenses', 'factory', 'materials', 'reports', 'salaries', 'sales', 'settings', 'suppliers', '.'];
$systemPages = [];
foreach ($dirs as $d) {
    $pattern = ($d === '.') ? __DIR__ . '/../*.php' : __DIR__ . '/../' . $d . '/*.php';
    foreach (glob($pattern) as $file) {
        $name = basename($file, '.php');
        if (!in_array($name, ['config', 'auth', 'header', 'footer', 'logout', 'forgot_password'])) {
            $systemPages[] = $name;
        }
    }
}

$missing = [];
foreach ($systemPages as $p) {
    if (!in_array($p, $existingKeys)) {
        $missing[] = $p;
    }
}

echo "Total System Pages: " . count($systemPages) . "\n";
echo "Covered in HELP_DATABASE: " . count($existingKeys) . "\n";
echo "Missing Keys: " . count($missing) . "\n";
echo "Missing List:\n" . implode(', ', $missing) . "\n";
