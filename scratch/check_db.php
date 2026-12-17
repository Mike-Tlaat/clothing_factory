<?php
require_once __DIR__ . '/../config.php';
$s = $db->query("SELECT * FROM settings WHERE id=1")->fetch(PDO::FETCH_ASSOC);
echo "Settings:\n";
print_r($s);

$e = $db->query("SELECT id, name, employee_type, working_hours, daily_salary FROM employees LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
echo "\nSample employees:\n";
print_r($e);
