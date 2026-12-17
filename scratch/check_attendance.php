<?php
require_once __DIR__ . '/../config.php';
$stmt = $db->query("SELECT * FROM attendance WHERE check_out IS NULL OR check_out = '' LIMIT 10");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "Attendance records with check_out NULL or empty: " . count($rows) . "\n";
print_r($rows);

$stmt2 = $db->query("SELECT * FROM attendance ORDER BY id DESC LIMIT 5");
echo "\nLast 5 attendance records:\n";
print_r($stmt2->fetchAll(PDO::FETCH_ASSOC));

$stmt3 = $db->query("SELECT * FROM deduction_requests ORDER BY id DESC LIMIT 5");
echo "\nLast 5 deduction_requests:\n";
print_r($stmt3->fetchAll(PDO::FETCH_ASSOC));
