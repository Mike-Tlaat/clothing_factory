<?php
require __DIR__ . '/../config.php';
$stmt = $db->query("SELECT * FROM users");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "USER: " . $row['username'] . " | PASS: " . $row['password'] . "\n";
}
