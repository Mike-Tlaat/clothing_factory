<?php
require_once __DIR__ . '/../config.php';

$tables = ['daily_expenses', 'daily_income', 'cash_expenses', 'employee_advances', 'factory_cash_advances', 'supplier_child_advances', 'supplier_advances', 'attendance', 'salaries', 'factory_outputs', 'customer_orders'];
foreach ($tables as $t) {
    try {
        $cols = $db->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_ASSOC);
        $dateCols = array_filter($cols, function($c) {
            return strpos($c['Type'], 'date') !== false || strpos($c['Type'], 'time') !== false || in_array($c['Field'], ['date', 'created_at', 'timestamp']);
        });
        echo "Table: $t\n";
        foreach ($dateCols as $dc) {
            echo "  Column: {$dc['Field']} ({$dc['Type']})\n";
        }
        $sample = $db->query("SELECT * FROM `$t` ORDER BY id DESC LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($sample as $row) {
            foreach ($dateCols as $dc) {
                $f = $dc['Field'];
                echo "    Sample $f: " . ($row[$f] ?? 'NULL') . "\n";
            }
        }
    } catch (Exception $e) {
        echo "Error on $t: " . $e->getMessage() . "\n";
    }
}
