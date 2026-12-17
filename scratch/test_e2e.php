<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../attendance/attendance_common.php';

echo "========================================\n";
echo "E2E VALIDATION TESTS\n";
echo "========================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest($condition, $testName) {
    global $passCount, $failCount;
    if ($condition) {
        echo " [PASS] $testName\n";
        $passCount++;
    } else {
        echo " [FAIL] $testName\n";
        $failCount++;
    }
}

// 1. Missing checkout tests
$r1 = calculateAttendanceHours('08:00:00', null, 'regular', 8.5, '08:00', '08:00');
assertTest($r1['check_out'] === '08:00:00', 'Missing checkout (null): check_out set to check_in');
assertTest($r1['late_hours'] === 8.5, 'Missing checkout (null): late_hours set to working_hours (8.5)');
assertTest($r1['overtime_hours'] === 0.0, 'Missing checkout (null): overtime_hours set to 0');
assertTest($r1['missing_checkout'] === true, 'Missing checkout (null): missing_checkout is true');

$r2 = calculateAttendanceHours('08:15:00', '', 'production', 8.0, '08:00', '08:00');
assertTest($r2['check_out'] === '08:15:00', 'Missing checkout (empty string): check_out set to check_in');
assertTest($r2['late_hours'] === 8.0, 'Missing checkout (empty string): late_hours set to working_hours (8.0)');
assertTest($r2['overtime_hours'] === 0.0, 'Missing checkout (empty string): overtime_hours set to 0');

$r3 = calculateAttendanceHours('08:30:00', '08:30:00', 'regular', 8.5, '08:00', '08:00');
assertTest($r3['check_out'] === '08:30:00', 'Equal check_in and check_out: check_out remains equal');
assertTest($r3['late_hours'] === 8.5, 'Equal check_in and check_out: late_hours set to working_hours (8.5)');
assertTest($r3['overtime_hours'] === 0.0, 'Equal check_in and check_out: overtime_hours set to 0');

// 2. Regular employee delay calculations (Arrival + Early Departure)
// Shift: 08:00 to 16:30 (8.5h). Employee arrives 08:30 (30 min late = 0.5h, penalty = 2*0.5 = 1.0h).
// Employee leaves at 16:00 (30 min early = 0.5h early leave). Total late = 1.0 + 0.5 = 1.5h.
$r4 = calculateAttendanceHours('08:30:00', '16:00:00', 'regular', 8.5, '08:00', '08:00');
assertTest(abs($r4['late_hours'] - 1.5) < 0.01, 'Regular worker: 30m late (2x=1h) + 30m early leave (0.5h) = 1.5h late');
assertTest($r4['overtime_hours'] === 0.0, 'Regular worker with early leave has 0 overtime');

// Regular employee staying late after arriving on time (08:00 to 17:30 = 9.5h worked, 1h overtime)
$r5 = calculateAttendanceHours('08:00:00', '17:30:00', 'regular', 8.5, '08:00', '08:00');
assertTest($r5['late_hours'] === 0.0, 'Regular worker on time has 0 late hours');
assertTest(abs($r5['overtime_hours'] - 1.0) < 0.01, 'Regular worker staying 1h extra gets 1.0h overtime');

// 3. Production employee delay calculations
// Shift: 08:00 to 16:00 (8h). Employee arrives 08:30 (30 min late = 0.5h, 1x penalty).
// Employee leaves 15:30 (30 min early = 0.5h). Total late = 0.5 + 0.5 = 1.0h.
$r6 = calculateAttendanceHours('08:30:00', '15:30:00', 'production', 8.0, '08:00', '08:00');
assertTest(abs($r6['late_hours'] - 1.0) < 0.01, 'Production worker: 30m late (1x=0.5h) + 30m early (0.5h) = 1.0h late');
assertTest($r6['overtime_hours'] === 0.0, 'Production worker has 0 overtime');

// 4. Excel Helper Functions
assertTest(parseExcelTimeValue('08:30:00') === '08:30:00', 'parseExcelTimeValue standard 24h');
assertTest(parseExcelTimeValue('04:30 PM') === '16:30:00', 'parseExcelTimeValue 12h PM');
assertTest(parseExcelTimeValue('08:15 AM') === '08:15:00', 'parseExcelTimeValue 12h AM');
assertTest(parseExcelTimeValue(0.5) === '12:00:00', 'parseExcelTimeValue Excel fraction 0.5');

assertTest(parseExcelDateValue('2026-10-18') === '2026-10-18', 'parseExcelDateValue Y-m-d');
assertTest(parseExcelDateValue('18/10/2026') === '2026-10-18', 'parseExcelDateValue d/m/Y');

assertTest(normalizeEmployeeId('1') === 'E0001', 'normalizeEmployeeId numeric 1 -> E0001');
assertTest(normalizeEmployeeId('25') === 'E0025', 'normalizeEmployeeId numeric 25 -> E0025');
assertTest(normalizeEmployeeId('e25') === 'E0025', 'normalizeEmployeeId e25 -> E0025');
assertTest(normalizeEmployeeId('E0198') === 'E0198', 'normalizeEmployeeId E0198 unchanged');

// 5. Database Interaction Test (Insert and Update attendance)
$testEmpId = 'E0001';
$testDate = '2099-01-01'; // Safe future date

// Cleanup any existing test row
$db->prepare("DELETE FROM attendance WHERE employee_id = ? AND date = ?")->execute([$testEmpId, $testDate]);

// Simulate manual entry with missing check_out
$calcTest = calculateAttendanceHours('08:00:00', '', 'regular', 8.5, '08:00', '08:00');
$stmtIns = $db->prepare("
    INSERT INTO attendance (employee_id, date, check_in, check_out, overtime_hours, late_hours, attendance_type)
    VALUES (?, ?, ?, ?, ?, ?, 'present')
");
$stmtIns->execute([
    $testEmpId,
    $testDate,
    $calcTest['check_in'],
    $calcTest['check_out'],
    $calcTest['overtime_hours'],
    $calcTest['late_hours']
]);

$saved = $db->query("SELECT * FROM attendance WHERE employee_id = '$testEmpId' AND date = '$testDate'")->fetch(PDO::FETCH_ASSOC);
assertTest($saved !== false, 'DB: Attendance record created');
assertTest($saved['check_in'] === '08:00:00', 'DB: check_in saved as 08:00:00');
assertTest($saved['check_out'] === '08:00:00', 'DB: check_out saved equal to check_in');
assertTest((float)$saved['late_hours'] === 8.5, 'DB: late_hours saved as 8.5');
assertTest((float)$saved['overtime_hours'] === 0.0, 'DB: overtime_hours saved as 0.0');

// Now simulate editing attendance to add real check_out (e.g. 16:30)
$calcEdit = calculateAttendanceHours('08:00:00', '16:30:00', 'regular', 8.5, '08:00', '08:00');
$stmtUpd = $db->prepare("
    UPDATE attendance 
    SET check_out = ?, overtime_hours = ?, late_hours = ?
    WHERE employee_id = ? AND date = ?
");
$stmtUpd->execute([
    $calcEdit['check_out'],
    $calcEdit['overtime_hours'],
    $calcEdit['late_hours'],
    $testEmpId,
    $testDate
]);

$savedUpd = $db->query("SELECT * FROM attendance WHERE employee_id = '$testEmpId' AND date = '$testDate'")->fetch(PDO::FETCH_ASSOC);
assertTest($savedUpd['check_out'] === '16:30:00', 'DB: check_out updated to 16:30:00');
assertTest((float)$savedUpd['late_hours'] === 0.0, 'DB: late_hours recalculated to 0.0');
assertTest((float)$savedUpd['overtime_hours'] === 0.0, 'DB: overtime_hours recalculated to 0.0');

// Cleanup
$db->prepare("DELETE FROM attendance WHERE employee_id = ? AND date = ?")->execute([$testEmpId, $testDate]);

echo "\n========================================\n";
echo "SUMMARY: Passed: $passCount | Failed: $failCount\n";
echo "========================================\n";
