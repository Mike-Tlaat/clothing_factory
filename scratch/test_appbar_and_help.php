<?php
// Test verification for App Bar, Help Drawer injection, and Contextual Help Data

require_once __DIR__ . '/../config.php';

$test_pages = [
    'expenses/daily_expenses_index.php',
    'employees/employees_index.php',
    'employees/employees_add.php',
    'employees/employees_edit.php?id=1',
    'attendance/attendance_index.php',
    'salaries/salaries_index.php',
    'factory/factories_index.php',
    'factory/calculate_difference.php',
    'sales/products_index.php',
    'reports/reports_index.php',
    'settings/settings.php'
];

echo "=== Testing App Bar & Help System HTML Output ===\n";

$_SESSION['user_id'] = 1;
$_SESSION['username'] = '1';

// Setup buffer and mock environment for testing PHP includes
$rootDir = realpath(__DIR__ . '/..');

foreach ($test_pages as $pageWithQuery) {
    $parts = explode('?', $pageWithQuery);
    $relFile = $parts[0];
    $queryString = $parts[1] ?? '';
    
    $_GET = [];
    if ($queryString) {
        parse_str($queryString, $_GET);
    }

    $filePath = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relFile);
    if (!file_exists($filePath)) {
        echo "FAIL (Missing file): $relFile\n";
        continue;
    }

    // Capture output
    ob_start();
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['SCRIPT_FILENAME'] = $filePath;
    $_SERVER['SCRIPT_NAME'] = '/clothing_factory/' . $relFile;
    $_SERVER['PHP_SELF'] = '/clothing_factory/' . $relFile;
    $_SERVER['REQUEST_URI'] = '/clothing_factory/' . $pageWithQuery;

    try {
        // Execute page in isolated scope or include
        // Note: exit calls in scripts might terminate if not caught, but GET requests don't exit unless unauthorized
        include $filePath;
        $html = ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        echo "FAIL (Exception in $relFile): " . $e->getMessage() . "\n";
        continue;
    }

    // Assertions
    $hasAppBar = strpos($html, 'id="mainAppBar"') !== false;
    $hasHelpBtn = strpos($html, 'id="btnOpenHelp"') !== false;
    $hasHelpDrawer = strpos($html, 'id="helpDrawer"') !== false;
    $hasAppBarCss = strpos($html, 'app-bar.css') !== false;
    $hasHelpDataJs = strpos($html, 'help-data.js') !== false;
    $hasHelpSystemJs = strpos($html, 'help-system.js') !== false;
    $hasSidebar = strpos($html, 'class="sidebar"') !== false || strpos($html, "class='sidebar'") !== false;

    if ($hasAppBar && $hasHelpBtn && $hasHelpDrawer && $hasAppBarCss && $hasHelpDataJs && $hasHelpSystemJs && $hasSidebar) {
        echo "PASS: $relFile (App Bar, Help Drawer, Help JS/CSS, & Sidebar verified)\n";
    } else {
        echo "FAIL: $relFile -> AppBar:$hasAppBar, HelpBtn:$hasHelpBtn, Drawer:$hasHelpDrawer, CSS:$hasAppBarCss, JS:$hasHelpDataJs, Sidebar:$hasSidebar\n";
    }
}

echo "\n=== Testing JS Help Data Keys ===\n";
$helpDataContent = file_get_contents($rootDir . '/assets/js/core/help-data.js');
// Count defined keys
preg_match_all('/"([^"]+)"\s*:\s*\{/', $helpDataContent, $matches);
$keys = $matches[1] ?? [];
echo "Total Help Registry Pages Found: " . count($keys) . "\n";

$sampleKeys = [
    'expenses/daily_expenses_index.php',
    'employees/employees_index.php',
    'employees/employees_add.php',
    'employees/employees_edit.php',
    'attendance/attendance_index.php',
    'salaries/salaries_index.php',
    'factory/factories_index.php',
    'factory/calculate_difference.php',
    'sales/products_index.php',
    'reports/reports_index.php',
];

foreach ($sampleKeys as $sk) {
    if (in_array($sk, $keys)) {
        echo "PASS: Key '$sk' exists in help registry\n";
    } else {
        echo "FAIL: Key '$sk' MISSING from help registry\n";
    }
}
