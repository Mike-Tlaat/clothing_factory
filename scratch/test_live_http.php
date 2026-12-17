<?php
// Test live HTTP server with session cookie

$cookieFile = __DIR__ . '/test_cookie.txt';
if (file_exists($cookieFile)) unlink($cookieFile);

function httpPost($url, $data, $cookieFile) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $response = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return ['body' => $response, 'code' => $info['http_code'], 'url' => $info['url']];
}

function httpGet($url, $cookieFile) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $response = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return ['body' => $response, 'code' => $info['http_code'], 'url' => $info['url']];
}

echo "=== 1. Logging in via HTTP POST ===\n";
$loginRes = httpPost('http://localhost/clothing_factory/index.php', ['username' => '1', 'password' => '1'], $cookieFile);
echo "Login HTTP Code: " . $loginRes['code'] . " | Final URL: " . $loginRes['url'] . "\n";

$pagesToTest = [
    'expenses/daily_expenses_index.php',
    'employees/employees_index.php',
    'attendance/attendance_index.php',
    'salaries/salaries_index.php',
    'factory/factories_index.php',
    'factory/calculate_difference.php',
    'materials/raw_materials_index.php',
    'sales/products_index.php',
    'suppliers/debts_and_receivables.php',
    'reports/reports_index.php',
    'settings/settings_index.php'
];

echo "\n=== 2. Testing App Bar & Help Integration Across Live Pages ===\n";

$allPassed = true;

foreach ($pagesToTest as $page) {
    $url = 'http://localhost/clothing_factory/' . $page;
    $res = httpGet($url, $cookieFile);
    
    if ($res['code'] !== 200) {
        echo "FAIL [$page]: HTTP {$res['code']}\n";
        $allPassed = false;
        continue;
    }
    
    $body = $res['body'];
    
    $hasAppBar = strpos($body, 'id="mainAppBar"') !== false;
    $hasHelpBtn = strpos($body, 'id="appBarHelpBtn"') !== false;
    $hasAppBarCss = strpos($body, 'app-bar.css') !== false;
    $hasHelpDataJs = strpos($body, 'help-data.js') !== false;
    $hasHelpSystemJs = strpos($body, 'help-system.js') !== false;
    $hasSidebar = strpos($body, 'class="sidebar') !== false;
    
    if ($hasAppBar && $hasHelpBtn && $hasAppBarCss && $hasHelpDataJs && $hasHelpSystemJs && $hasSidebar) {
        // Extract title and key
        preg_match('/data-page-key="([^"]+)"/', $body, $km);
        preg_match('/class="app-bar-title">([^<]+)<\/h2>/', $body, $tm);
        $k = $km[1] ?? 'unknown';
        $t = $tm[1] ?? 'unknown';
        echo "PASS [$page] -> Key: '$k' | Title: '$t'\n";
    } else {
        echo "FAIL [$page] -> AppBar:$hasAppBar, HelpBtn:$hasHelpBtn, CSS:$hasAppBarCss, JS:$hasHelpDataJs, Sidebar:$hasSidebar\n";
        $allPassed = false;
    }
}

if ($allPassed) {
    echo "\n=== ALL 11 TESTED PAGES PASSED LIVE VERIFICATION! ===\n";
} else {
    echo "\n=== SOME PAGES FAILED LIVE VERIFICATION ===\n";
}

if (file_exists($cookieFile)) unlink($cookieFile);
