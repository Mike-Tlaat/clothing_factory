<?php

function salaryTableExists(PDO $db, string $tableName): bool {
    $stmt = $db->prepare("SHOW TABLES LIKE ?");
    $stmt->execute([$tableName]);
    return (bool) $stmt->fetchColumn();
}

function salaryGetTableColumns(PDO $db, string $tableName): array {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $tableName)) {
        throw new InvalidArgumentException('Invalid table name');
    }
    $stmt = $db->query("SHOW COLUMNS FROM `{$tableName}`");
    $cols = [];
    if ($stmt) {
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (isset($row['Field'])) {
                $cols[strtolower((string)$row['Field'])] = true;
            }
        }
    }
    return $cols;
}

function salaryTableHasColumns(PDO $db, string $tableName, array $requiredColumns): bool {
    if (!salaryTableExists($db, $tableName)) return false;
    $cols = salaryGetTableColumns($db, $tableName);
    foreach ($requiredColumns as $col) {
        if (!isset($cols[strtolower((string)$col)])) return false;
    }
    return true;
}

function salaryEnsureTables(PDO $db): void {
    if (salaryTableExists($db, 'employees')) {
        $empCols = salaryGetTableColumns($db, 'employees');
        if (!isset($empCols['salary_type'])) {
            $db->exec("ALTER TABLE employees ADD COLUMN salary_type ENUM('regular', 'fixed') NOT NULL DEFAULT 'regular'");
        }
        if (!isset($empCols['regular_payout_type'])) {
            $db->exec("ALTER TABLE employees ADD COLUMN regular_payout_type ENUM('month', 'week', 'custom') NOT NULL DEFAULT 'custom'");
        }
    }

    try {
        $db->exec("CREATE TABLE IF NOT EXISTS fixed_salary_employees (
            id INT PRIMARY KEY AUTO_INCREMENT,
            employee_id VARCHAR(5) NOT NULL,
            fixed_salary_amount DOUBLE NOT NULL,
            payout_type ENUM('month', 'week', 'custom') NOT NULL DEFAULT 'month',
            notes TEXT,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_fixed_employee (employee_id),
            INDEX idx_fixed_employee_id (employee_id),
            CONSTRAINT fk_fixed_salary_employee_common FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (PDOException $e) {
        // Fallback: some installs have MyISAM employees or mismatched engines; create without FK to avoid breaking payroll pages.
        $msg = $e->getMessage();
        if (stripos($msg, 'foreign key') !== false || stripos($msg, 'errno: 150') !== false || stripos($msg, 'errno: 1215') !== false) {
            $db->exec("CREATE TABLE IF NOT EXISTS fixed_salary_employees (
                id INT PRIMARY KEY AUTO_INCREMENT,
                employee_id VARCHAR(5) NOT NULL,
                fixed_salary_amount DOUBLE NOT NULL,
                payout_type ENUM('month', 'week', 'custom') NOT NULL DEFAULT 'month',
                notes TEXT,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_fixed_employee (employee_id),
                INDEX idx_fixed_employee_id (employee_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            throw $e;
        }
    }

    // Basic migrations for older installs (avoid AFTER to support very old schemas)
    if (salaryTableExists($db, 'fixed_salary_employees')) {
        $fseCols = salaryGetTableColumns($db, 'fixed_salary_employees');
        if (!isset($fseCols['fixed_salary_amount'])) {
            $db->exec("ALTER TABLE fixed_salary_employees ADD COLUMN fixed_salary_amount DOUBLE NOT NULL DEFAULT 0");
        }
        if (!isset($fseCols['payout_type'])) {
            $db->exec("ALTER TABLE fixed_salary_employees ADD COLUMN payout_type ENUM('month', 'week', 'custom') NOT NULL DEFAULT 'month'");
        }
        if (!isset($fseCols['notes'])) {
            $db->exec("ALTER TABLE fixed_salary_employees ADD COLUMN notes TEXT");
        }
        if (!isset($fseCols['is_active'])) {
            $db->exec("ALTER TABLE fixed_salary_employees ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1");
        }
        if (!isset($fseCols['created_at'])) {
            $db->exec("ALTER TABLE fixed_salary_employees ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }
        if (!isset($fseCols['updated_at'])) {
            $db->exec("ALTER TABLE fixed_salary_employees ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        }
    }


    try {
        $db->exec("CREATE TABLE IF NOT EXISTS fixed_salary_transactions (
            id INT PRIMARY KEY AUTO_INCREMENT,
            employee_id VARCHAR(5) NOT NULL,
            type ENUM('bonus', 'deduction') NOT NULL,
            cycle_no TINYINT NOT NULL DEFAULT 1,
            amount DOUBLE NOT NULL,
            date DATE NOT NULL,
            notes TEXT,
            INDEX idx_fixed_salary_transactions_employee (employee_id),
            CONSTRAINT fk_fixed_salary_transactions_employee_common FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        if (stripos($msg, 'foreign key') !== false || stripos($msg, 'errno: 150') !== false || stripos($msg, 'errno: 1215') !== false) {
            $db->exec("CREATE TABLE IF NOT EXISTS fixed_salary_transactions (
                id INT PRIMARY KEY AUTO_INCREMENT,
                employee_id VARCHAR(5) NOT NULL,
                type ENUM('bonus', 'deduction') NOT NULL,
                cycle_no TINYINT NOT NULL DEFAULT 1,
                amount DOUBLE NOT NULL,
                date DATE NOT NULL,
                notes TEXT,
                INDEX idx_fixed_salary_transactions_employee (employee_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            throw $e;
        }
    }

    $hasCycleNo = false;
    $columnStmt = $db->query("SHOW COLUMNS FROM fixed_salary_transactions LIKE 'cycle_no'");
    if ($columnStmt && $columnStmt->fetch(PDO::FETCH_ASSOC)) {
        $hasCycleNo = true;
    }
    if (!$hasCycleNo) {
        $db->exec("ALTER TABLE fixed_salary_transactions ADD COLUMN cycle_no TINYINT NOT NULL DEFAULT 1 AFTER type");
    }

    try {
        $db->exec("CREATE TABLE IF NOT EXISTS salary_payments (
            id INT PRIMARY KEY AUTO_INCREMENT,
            employee_id VARCHAR(5) NOT NULL,
            payroll_mode ENUM('regular', 'fixed') NOT NULL,
            payout_method ENUM('range', 'month', 'week', 'custom') NOT NULL,
            payment_month CHAR(7) DEFAULT NULL,
            fixed_cycle_no TINYINT DEFAULT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            basic_salary DOUBLE NOT NULL DEFAULT 0,
            overtime_salary DOUBLE NOT NULL DEFAULT 0,
            bonuses DOUBLE NOT NULL DEFAULT 0,
            deductions DOUBLE NOT NULL DEFAULT 0,
            late_deduction DOUBLE NOT NULL DEFAULT 0,
            deduction_request_deduction DOUBLE NOT NULL DEFAULT 0,
            net_salary DOUBLE NOT NULL DEFAULT 0,
            notes TEXT,
            paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_salary_payments_employee (employee_id),
            INDEX idx_salary_payments_mode (payroll_mode),
            CONSTRAINT fk_salary_payments_employee_common FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        if (stripos($msg, 'foreign key') !== false || stripos($msg, 'errno: 150') !== false || stripos($msg, 'errno: 1215') !== false) {
            $db->exec("CREATE TABLE IF NOT EXISTS salary_payments (
                id INT PRIMARY KEY AUTO_INCREMENT,
                employee_id VARCHAR(5) NOT NULL,
                payroll_mode ENUM('regular', 'fixed') NOT NULL,
                payout_method ENUM('range', 'month', 'week', 'custom') NOT NULL,
                payment_month CHAR(7) DEFAULT NULL,
                fixed_cycle_no TINYINT DEFAULT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                basic_salary DOUBLE NOT NULL DEFAULT 0,
                overtime_salary DOUBLE NOT NULL DEFAULT 0,
                bonuses DOUBLE NOT NULL DEFAULT 0,
                deductions DOUBLE NOT NULL DEFAULT 0,
                late_deduction DOUBLE NOT NULL DEFAULT 0,
                deduction_request_deduction DOUBLE NOT NULL DEFAULT 0,
                net_salary DOUBLE NOT NULL DEFAULT 0,
                notes TEXT,
                paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_salary_payments_employee (employee_id),
                INDEX idx_salary_payments_mode (payroll_mode)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            throw $e;
        }
    }

    $hasPaymentMonth = false;
    $pmStmt = $db->query("SHOW COLUMNS FROM salary_payments LIKE 'payment_month'");
    if ($pmStmt && $pmStmt->fetch(PDO::FETCH_ASSOC)) {
        $hasPaymentMonth = true;
    }
    if (!$hasPaymentMonth) {
        $db->exec("ALTER TABLE salary_payments ADD COLUMN payment_month CHAR(7) DEFAULT NULL AFTER payout_method");
    }

    $hasFixedCycleNo = false;
    $fcStmt = $db->query("SHOW COLUMNS FROM salary_payments LIKE 'fixed_cycle_no'");
    if ($fcStmt && $fcStmt->fetch(PDO::FETCH_ASSOC)) {
        $hasFixedCycleNo = true;
    }
    if (!$hasFixedCycleNo) {
        $db->exec("ALTER TABLE salary_payments ADD COLUMN fixed_cycle_no TINYINT DEFAULT NULL AFTER payment_month");
    }
}

function salaryPayoutTypeLabel(string $type): string {
    if ($type === 'month') return 'قبض شهري';
    if ($type === 'week') return 'قبض أسبوعي';
    return 'قبض بالمدة';
}

function salaryPayoutCycleCount(string $type): int {
    if ($type === 'week') return 4;
    if ($type === 'custom') return 2;
    return 1;
}

function salaryMonthsBetweenInclusive(string $startDate, string $endDate): int {
    $start = new DateTime($startDate);
    $end = new DateTime($endDate);
    $months = ((int)$end->format('Y') - (int)$start->format('Y')) * 12 + ((int)$end->format('m') - (int)$start->format('m')) + 1;
    return max(1, $months);
}

function salaryWeeksBetweenInclusive(string $startDate, string $endDate): int {
    $days = ((strtotime($endDate) - strtotime($startDate)) / 86400) + 1;
    return max(1, (int) ceil($days / 7));
}
