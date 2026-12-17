<?php
require_once __DIR__ . '/../config.php';
$stmt = $db->query('SELECT id, name, is_deleted, daily_salary, working_hours FROM employees ORDER BY id DESC LIMIT 5');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
