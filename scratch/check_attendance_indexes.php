<?php
require_once __DIR__ . '/../config.php';
$stmt = $db->query("SHOW INDEX FROM attendance");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
