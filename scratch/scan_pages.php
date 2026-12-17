<?php
$dirs = ['attendance', 'employees', 'expenses', 'factory', 'materials', 'reports', 'salaries', 'sales', 'settings', 'suppliers', '.'];
foreach ($dirs as $d) {
    $pattern = ($d === '.') ? __DIR__ . '/../*.php' : __DIR__ . '/../' . $d . '/*.php';
    foreach (glob($pattern) as $file) {
        $name = basename($file);
        $folder = ($d === '.') ? '' : $d . '/';
        echo $folder . $name . "\n";
    }
}
