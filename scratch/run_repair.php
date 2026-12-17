<?php
require_once __DIR__ . '/../config.php';

try {
    // 1. Create a backup table
    $backupTableName = 'attendance_backup_' . date('Ymd_His');
    $db->exec("CREATE TABLE `$backupTableName` AS SELECT * FROM attendance");
    echo "Backup table created successfully: $backupTableName\n";

    // 2. Fix records with check_out NULL or empty or '00:00:00'
    $sql1 = "
        UPDATE attendance a
        LEFT JOIN employees e ON a.employee_id = e.id
        LEFT JOIN deleted_employees de ON a.employee_id = de.id
        SET a.check_out = a.check_in,
            a.overtime_hours = 0,
            a.late_hours = COALESCE(e.working_hours, de.working_hours, 8.5)
        WHERE (a.check_out IS NULL OR a.check_out = '' OR a.check_out = '00:00:00')
          AND (a.check_in IS NOT NULL AND a.check_in != '' AND a.check_in != '00:00:00')
          AND COALESCE(a.attendance_type, 'present') != 'paid_leave'
    ";
    $affected1 = $db->exec($sql1);
    echo "Updated missing check_out records: $affected1\n";

    // 3. Fix records where check_in = check_out and late_hours = 0
    $sql2 = "
        UPDATE attendance a
        LEFT JOIN employees e ON a.employee_id = e.id
        LEFT JOIN deleted_employees de ON a.employee_id = de.id
        SET a.overtime_hours = 0,
            a.late_hours = COALESCE(e.working_hours, de.working_hours, 8.5)
        WHERE a.check_in IS NOT NULL 
          AND a.check_in != ''
          AND a.check_in = a.check_out
          AND a.late_hours = 0
          AND COALESCE(a.attendance_type, 'present') != 'paid_leave'
    ";
    $affected2 = $db->exec($sql2);
    echo "Updated equal check_in/check_out with 0 late_hours records: $affected2\n";

    echo "Repair completed successfully!\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
