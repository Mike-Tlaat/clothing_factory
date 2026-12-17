<?php
require_once __DIR__ . '/../config.php';
$ids = $db->query("SELECT id FROM employees ORDER BY id ASC LIMIT 20")->fetchAll(PDO::FETCH_COLUMN);
echo "Employee IDs: " . implode(', ', $ids) . "\n";
