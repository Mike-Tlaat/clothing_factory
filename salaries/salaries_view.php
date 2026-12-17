<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/salaries_common.php';

salaryEnsureTables($db);

$employee_id = trim($_GET['id'] ?? '');
if ($employee_id === '') {
    header('Location: salaries_index.php');
    exit;
}

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t', strtotime($start_date));
$start_date = date('Y-m-d', strtotime($start_date));
$end_date = date('Y-m-d', strtotime($end_date));

$mode = $_GET['mode'] ?? '';
if ($mode !== 'regular' && $mode !== 'fixed') {
    $stmt = $db->prepare("SELECT 1 FROM fixed_salary_employees WHERE employee_id = ? AND is_active = 1");
    $stmt->execute([$employee_id]);
    $mode = $stmt->fetchColumn() ? 'fixed' : 'regular';
}

if ($mode === 'fixed') {
    $salary_month = substr($start_date, 0, 7);
    header('Location: salaries_fixed_view.php?id=' . urlencode($employee_id) . '&salary_month=' . urlencode($salary_month) . '&cycle_no=1');
    exit;
}

header('Location: salaries_regular_view.php?id=' . urlencode($employee_id) . '&start_date=' . urlencode($start_date) . '&end_date=' . urlencode($end_date));
exit;