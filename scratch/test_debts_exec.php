<?php
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';

echo "=== TESTING TYPE = DEBTS ===\n";
$_GET['type'] = 'debts';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/clothing_factory/suppliers/debts_details.php';
$_SERVER['SCRIPT_FILENAME'] = 'c:\\xampp\\htdocs\\clothing_factory\\suppliers\\debts_details.php';

ob_start();
include 'c:\\xampp\\htdocs\\clothing_factory\\suppliers\\debts_details.php';
$html_debts = ob_get_clean();
echo "Debts HTML Length: " . strlen($html_debts) . " bytes\n";
if (strpos($html_debts, 'ديون والتزامات المصنع') !== false) {
    echo "Found Debts Title!\n";
} else {
    echo "FAILED to find Debts Title!\n";
}

echo "\n=== TESTING TYPE = RECEIVABLES ===\n";
$_GET['type'] = 'receivables';
ob_start();
include 'c:\\xampp\\htdocs\\clothing_factory\\suppliers\\debts_details.php';
$html_rec = ob_get_clean();
echo "Receivables HTML Length: " . strlen($html_rec) . " bytes\n";
if (strpos($html_rec, 'مستحقات وأموال المصنع') !== false) {
    echo "Found Receivables Title!\n";
} else {
    echo "FAILED to find Receivables Title!\n";
}
