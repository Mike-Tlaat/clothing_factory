<?php
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/clothing_factory/suppliers/debts_and_receivables.php';
$_SERVER['SCRIPT_FILENAME'] = 'c:\\xampp\\htdocs\\clothing_factory\\suppliers\\debts_and_receivables.php';

ob_start();
include 'c:\\xampp\\htdocs\\clothing_factory\\suppliers\\debts_and_receivables.php';
$html = ob_get_clean();
echo "debts_and_receivables.php HTML Length: " . strlen($html) . " bytes\n";
if (strpos($html, 'كشف الديون والمستحقات المالي') !== false) {
    echo "Found Hub Title!\n";
} else {
    echo "FAILED to find Hub Title!\n";
}
