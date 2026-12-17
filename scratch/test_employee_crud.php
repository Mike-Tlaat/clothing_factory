<?php
// Test employee add & edit HTTP flow

$cookieFile = __DIR__ . '/crud_cookie.txt';
if (file_exists($cookieFile)) unlink($cookieFile);

function httpReq($url, $method = 'GET', $data = [], $cookieFile = null) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $response = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return ['body' => $response, 'code' => $info['http_code'], 'url' => $info['url']];
}

echo "=== 1. Login ===\n";
httpReq('http://localhost/clothing_factory/index.php', 'POST', ['username' => '1', 'password' => '1'], $cookieFile);

echo "\n=== 2. Add Employee via POST ===\n";
$addRes = httpReq('http://localhost/clothing_factory/employees/employees_add.php', 'POST', [
    'id' => '',
    'name' => 'عامل اختبار المساعدة',
    'gender' => 'male',
    'job_title' => 'فني جودة',
    'phone' => '01099999999',
    'address' => 'القاهرة',
    'employee_type' => 'regular',
    'regular_payout_type' => 'custom',
    'working_hours' => 8,
    'daily_salary' => 150,
    'transport_amount' => 10,
    'overtime_hourly_rate' => 28.13
], $cookieFile);

echo "Add Redirect URL: " . $addRes['url'] . "\n";
$hasAddedSuccessInUrl = strpos($addRes['url'], 'success=added') !== false;
$hasAddedSuccessInHtml = strpos($addRes['body'], 'تمت إضافة العامل بنجاح') !== false;
$hasServerSuccessJs = strpos($addRes['body'], '__SERVER_SUCCESS_MESSAGE__') !== false;

if ($hasAddedSuccessInUrl && ($hasAddedSuccessInHtml || $hasServerSuccessJs)) {
    echo "PASS: Employee addition redirected with success notification confirmed!\n";
} else {
    echo "FAIL: Employee addition response did not contain expected success indicators.\n";
}

// Find created employee ID from DB
require_once __DIR__ . '/../config.php';
$stmt = $db->query("SELECT id FROM employees WHERE name = 'عامل اختبار المساعدة' LIMIT 1");
$testId = $stmt->fetchColumn();
echo "Created Test Employee ID: " . ($testId ?: 'NOT FOUND') . "\n";

if ($testId) {
    echo "\n=== 3. Edit Employee via POST ===\n";
    $editRes = httpReq('http://localhost/clothing_factory/employees/employees_edit.php?id=' . $testId, 'POST', [
        'id' => $testId,
        'new_id' => $testId,
        'name' => 'عامل اختبار المساعدة (معدل)',
        'gender' => 'male',
        'job_title' => 'مشرف جودة',
        'phone' => '01099999999',
        'address' => 'الجيزة',
        'employee_type' => 'regular',
        'regular_payout_type' => 'custom',
        'working_hours' => 8,
        'daily_salary' => 180,
        'transport_amount' => 15,
        'overtime_hourly_rate' => 33.75
    ], $cookieFile);

    echo "Edit Redirect URL: " . $editRes['url'] . "\n";
    $hasUpdatedSuccessInUrl = strpos($editRes['url'], 'success=updated') !== false;
    $hasUpdatedSuccessInHtml = strpos($editRes['body'], 'تم حفظ تعديلات العامل بنجاح') !== false;
    $hasServerSuccessJs2 = strpos($editRes['body'], '__SERVER_SUCCESS_MESSAGE__') !== false;

    if ($hasUpdatedSuccessInUrl && ($hasUpdatedSuccessInHtml || $hasServerSuccessJs2)) {
        echo "PASS: Employee edit redirected with success notification confirmed!\n";
    } else {
        echo "FAIL: Employee edit response did not contain expected success indicators.\n";
    }

    $db->exec("DELETE FROM employees WHERE id = '$testId'");
    $db->exec("DELETE FROM deleted_employees WHERE id = '$testId'");
    echo "Cleanup completed for $testId.\n";
}

if (file_exists($cookieFile)) unlink($cookieFile);
