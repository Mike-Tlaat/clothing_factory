<?php
require_once __DIR__ . '/../config.php';
$stmt = $db->query("
    SELECT COUNT(*) 
    FROM attendance 
    WHERE check_in IS NOT NULL AND check_in != '' AND check_in = check_out
");
echo "Records where check_in = check_out: " . $stmt->fetchColumn() . "\n";
