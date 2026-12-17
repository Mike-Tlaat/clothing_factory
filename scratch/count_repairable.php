<?php
require_once __DIR__ . '/../config.php';

$c1 = $db->query("
    SELECT COUNT(*) 
    FROM attendance 
    WHERE (check_out IS NULL OR check_out = '' OR check_out = '00:00:00')
      AND (check_in IS NOT NULL AND check_in != '' AND check_in != '00:00:00')
      AND COALESCE(attendance_type, 'present') != 'paid_leave'
")->fetchColumn();

$c2 = $db->query("
    SELECT COUNT(*) 
    FROM attendance 
    WHERE check_in IS NOT NULL 
      AND check_in != ''
      AND check_in = check_out
      AND late_hours = 0
      AND COALESCE(attendance_type, 'present') != 'paid_leave'
")->fetchColumn();

echo "Records with missing check_out: $c1\n";
echo "Records with check_in = check_out & late_hours = 0: $c2\n";
