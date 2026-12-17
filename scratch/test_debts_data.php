<?php
require_once __DIR__ . '/../config.php';

echo "--- FACTORIES ---\n";
$factory_advances = $db->query("
    SELECT fa.*, f.name AS factory_name 
    FROM factory_cash_advances fa 
    JOIN factories f ON fa.factory_id = f.id
    ORDER BY fa.date DESC
")->fetchAll(PDO::FETCH_ASSOC);

$factory_balances = [];
foreach ($factory_advances as $advance) {
    $factory_id = $advance['factory_id'];
    if (!isset($factory_balances[$factory_id])) {
        $factory_balances[$factory_id] = ['name' => $advance['factory_name'], 'balance' => 0, 'advances' => []];
    }
    $factory_balances[$factory_id]['advances'][] = $advance;
    if ($advance['type'] === 'deposit') {
        $factory_balances[$factory_id]['balance'] += $advance['amount'];
    } else {
        $factory_balances[$factory_id]['balance'] -= $advance['amount'];
    }
}

foreach ($factory_balances as $fid => $f) {
    echo "Factory: {$f['name']}, Balance: {$f['balance']}, Advances Count: " . count($f['advances']) . "\n";
}

echo "\n--- SUPPLIERS ---\n";
$supplier_advances = $db->query("
    SELECT sa.*, s.name AS supplier_name 
    FROM supplier_child_advances sa 
    JOIN suppliers s ON sa.supplier_id = s.id
    ORDER BY sa.date DESC
")->fetchAll(PDO::FETCH_ASSOC);

$supplier_balances = [];
foreach ($supplier_advances as $advance) {
    $supplier_id = $advance['supplier_id'];
    if (!isset($supplier_balances[$supplier_id])) {
        $supplier_balances[$supplier_id] = ['name' => $advance['supplier_name'], 'balance' => 0, 'advances' => []];
    }
    $supplier_balances[$supplier_id]['advances'][] = $advance;
    if ($advance['type'] === 'deposit') {
        $supplier_balances[$supplier_id]['balance'] += $advance['amount'];
    } else {
        $supplier_balances[$supplier_id]['balance'] -= $advance['amount'];
    }
}

foreach ($supplier_balances as $sid => $s) {
    echo "Supplier: {$s['name']}, Balance: {$s['balance']}, Advances Count: " . count($s['advances']) . "\n";
}
