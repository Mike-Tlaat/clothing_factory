<?php
require_once __DIR__ . '/../config.php';

// Check employee IDs format
$stmt = $db->query("SELECT id, name FROM employees WHERE id NOT REGEXP '^E[0-9]{4}$' LIMIT 20");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "Non-standard employee IDs in employees table: " . count($rows) . "\n";
print_r($rows);

// Check deduction_requests table schema
$cols = $db->query("DESCRIBE deduction_requests")->fetchAll(PDO::FETCH_ASSOC);
echo "\ndeduction_requests columns:\n";
foreach ($cols as $col) {
    echo "  {$col['Field']} ({$col['Type']})\n";
}

// Check attendance table schema
$colsAtt = $db->query("DESCRIBE attendance")->fetchAll(PDO::FETCH_ASSOC);
echo "\nattendance columns:\n";
foreach ($colsAtt as $col) {
    echo "  {$col['Field']} ({$col['Type']})\n";
}
