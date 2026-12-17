<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

$stmt = $db->prepare("SELECT production_required_check_in, regular_required_check_in FROM settings WHERE id = 1");
$stmt->execute();
$result = $stmt->fetch(PDO::FETCH_ASSOC);

header('Content-Type: application/json');
echo json_encode([
    'production_required_check_in' => $result['production_required_check_in'] ?? null,
    'regular_required_check_in' => $result['regular_required_check_in'] ?? null
]);
?>