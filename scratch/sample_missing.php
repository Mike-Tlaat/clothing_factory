<?php
require_once __DIR__ . '/../config.php';
$stmt = $db->query("
    SELECT a.id, a.employee_id, e.name, a.date, a.check_in, a.check_out, a.late_hours, a.overtime_hours, e.working_hours, e.employee_type
    FROM attendance a
    JOIN employees e ON a.employee_id = e.id
    WHERE (a.check_out IS NULL OR a.check_out = '' OR a.check_out = '00:00:00')
      AND (a.check_in IS NOT NULL AND a.check_in != '' AND a.check_in != '00:00:00')
    ORDER BY a.date DESC
    LIMIT 10
");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
