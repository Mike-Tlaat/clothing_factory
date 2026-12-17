<?php
require_once __DIR__ . '/../config.php';
$stmt = $db->query("
    SELECT late_hours, count(*) as c 
    FROM attendance 
    WHERE check_in IS NOT NULL AND check_in != '' AND check_in = check_out 
    GROUP BY late_hours 
    ORDER BY c DESC 
    LIMIT 10
");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
