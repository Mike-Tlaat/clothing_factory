<?php
require_once __DIR__ . '/../scratch/test_calc.php';

$testRow1 = ['E0001', 'عمار', '', '', '2026-10-23', '', '', '08:00', '16:30'];
$testRow2 = ['E0001', 'عمار', '', '', '2026-10-23', '', '', '08:00']; // Only check-in!
$testRow3 = ['E0001', 'عمار', '', '', '2026-10-23', '', '', '08:00', '08:00']; // Duplicate punch
$testRow4 = ['E0001', 'عمار', '', '', '2026-10-23', '', '', '09:00', '15:00']; // Late + early leave

foreach (['Normal' => $testRow1, 'Only check-in' => $testRow2, 'Duplicate punch' => $testRow3, 'Late + early leave' => $testRow4] as $name => $row) {
    $raw = array_slice($row, 7);
    $punches = array_filter($raw, fn($v) => !empty(trim((string)$v)));
    
    $check_in = !empty($punches) ? reset($punches) : '';
    $check_out = (count($punches) >= 2 && reset($punches) !== end($punches)) ? end($punches) : '';
    
    $calc = calculateAttendanceHours($check_in, $check_out, 'regular', 8.5, '08:00:00', '08:00:00');
    echo "[$name]: In={$calc['check_in']}, Out={$calc['check_out']}, Late={$calc['late_hours']}, Overtime={$calc['overtime_hours']}, MissingOut=" . ($calc['missing_checkout'] ? 'YES' : 'NO') . "\n";
}
