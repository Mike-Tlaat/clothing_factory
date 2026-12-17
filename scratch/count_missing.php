<?php
require_once __DIR__ . '/../config.php';
$stmt = $db->query("
    SELECT COUNT(*) as cnt 
    FROM attendance 
    WHERE (check_out IS NULL OR check_out = '' OR check_out = '00:00:00')
      AND (check_in IS NOT NULL AND check_in != '' AND check_in != '00:00:00')
");
$cnt = $stmt->fetchColumn();
echo "Records with check_in present but missing check_out: $cnt\n";
