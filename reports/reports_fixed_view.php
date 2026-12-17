<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../salaries/salaries_common.php';

function fixed_report_format_number($value) {
    if (floor($value) == $value) return number_format($value, 0);
    return rtrim(rtrim(number_format($value, 2), '0'), '.');
}

function fixed_report_payout_label($type) {
    if ($type === 'month') return 'بالشهر';
    if ($type === 'week') return 'بالأسبوع';
    return 'بالمدة';
}

try {
    salaryEnsureTables($db);

    $employee_id = $_GET['employee_id'] ?? $_POST['employee_id'] ?? '';
    $salary_month = $_GET['salary_month'] ?? $_POST['salary_month'] ?? date('Y-m');
    $payout_type = $_GET['payout_type'] ?? $_POST['payout_type'] ?? 'month';
    $cycle_no = intval($_GET['cycle_no'] ?? $_POST['cycle_no'] ?? 1);

    if (!$employee_id) {
        header("Location: reports_fixed_index.php");
        exit;
    }

    if (!preg_match('/^\d{4}-\d{2}$/', $salary_month)) {
        $salary_month = date('Y-m');
    }
    if (!in_array($payout_type, ['month', 'week', 'custom'], true)) {
        $payout_type = 'month';
    }
    $cycle_count = salaryPayoutCycleCount($payout_type);
    if ($cycle_no < 1 || $cycle_no > $cycle_count) {
        $cycle_no = 1;
    }

    $month_start = $salary_month . '-01';
    $month_end = date('Y-m-t', strtotime($month_start));

    $stmt = $db->prepare("SELECT e.name, e.gender, fse.fixed_salary_amount, fse.payout_type
                          FROM fixed_salary_employees fse
                          JOIN employees e ON e.id = fse.employee_id
                          WHERE fse.employee_id = ? AND fse.is_active = 1 AND e.is_deleted = 0");
    $stmt->execute([$employee_id]);
    $employeeInfo = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$employeeInfo) {
        throw new Exception('الموظف ليس ضمن الرواتب الثابتة.');
    }
    if ($employeeInfo['payout_type'] !== $payout_type) {
        throw new Exception('الموظف لا يتبع الفئة المختارة.');
    }

    $stmt = $db->prepare("SELECT type, cycle_no, amount, date, notes
                          FROM fixed_salary_transactions
                          WHERE employee_id = ? AND cycle_no = ? AND date BETWEEN ? AND ?
                          ORDER BY date DESC");
    $stmt->execute([$employee_id, $cycle_no, $month_start, $month_end]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $bonuses = array_filter($transactions, fn($t) => $t['type'] === 'bonus');
    $deductions = array_filter($transactions, fn($t) => $t['type'] === 'deduction');

    $fixed_salary_amount = floatval($employeeInfo['fixed_salary_amount'] ?? 0);
    $base_per_cycle = $cycle_count > 0 ? ($fixed_salary_amount / $cycle_count) : $fixed_salary_amount;
    $total_bonuses = array_sum(array_column($bonuses, 'amount'));
    $total_deductions = array_sum(array_column($deductions, 'amount'));
    $net_salary = $base_per_cycle + $total_bonuses - $total_deductions;

    $cycle_breakdown = [];
    for ($i = 1; $i <= $cycle_count; $i++) {
        $stmtC = $db->prepare("SELECT type, amount FROM fixed_salary_transactions WHERE employee_id = ? AND cycle_no = ? AND date BETWEEN ? AND ?");
        $stmtC->execute([$employee_id, $i, $month_start, $month_end]);
        $tx = $stmtC->fetchAll(PDO::FETCH_ASSOC);
        $b = array_sum(array_column(array_filter($tx, fn($t) => $t['type'] === 'bonus'), 'amount'));
        $d = array_sum(array_column(array_filter($tx, fn($t) => $t['type'] === 'deduction'), 'amount'));
        $cycle_breakdown[$i] = ['base' => $base_per_cycle, 'bonuses' => $b, 'deductions' => $d, 'net' => $base_per_cycle + $b - $d];
    }

    $paidStmt = $db->prepare("SELECT id FROM salary_payments
                              WHERE employee_id = ? AND payroll_mode = 'fixed' AND payout_method = ?
                                AND payment_month = ? AND fixed_cycle_no = ? LIMIT 1");
    $paidStmt->execute([$employee_id, $payout_type, $salary_month, $cycle_no]);
    $is_paid = (bool) $paidStmt->fetch(PDO::FETCH_ASSOC);

    $report = [
        'name' => $employeeInfo['name'],
        'gender' => $employeeInfo['gender'],
        'fixed_salary_amount' => $fixed_salary_amount,
        'payout_type' => $payout_type,
        'cycle_count' => $cycle_count,
        'cycle_no' => $cycle_no,
        'basic_salary' => $base_per_cycle,
        'total_bonuses' => $total_bonuses,
        'total_deductions' => $total_deductions,
        'net_salary' => $net_salary,
    ];
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في reports_fixed_view.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
require_once __DIR__ . '/../header.php';
?>

<main class="settings-container">
    <?php if (isset($error)): ?><div class="alert alert-danger" style="margin-bottom: var(--space-4);"><i class="fas fa-exclamation-circle"></i> <span><?php echo htmlspecialchars($error); ?></span></div><?php endif; ?>

    <!-- Top Navigation Bar -->
    <div class="page-header no-print">
        <div>
            <h1 class="page-title"><i class="fas fa-wallet"></i> <span>تقرير الراتب الثابت: <?php echo htmlspecialchars($report['name'] ?? ''); ?></span></h1>
            <p class="page-subtitle">
                شهر <strong><?php echo htmlspecialchars($salary_month); ?></strong> - المرة <strong><?php echo intval($cycle_no); ?></strong> (فئة: <?php echo fixed_report_payout_label($payout_type); ?>)
            </p>
        </div>
        <div class="top-actions">
            <a href="reports_fixed_print.php?employee_id=<?php echo urlencode($employee_id); ?>&payout_type=<?php echo urlencode($payout_type); ?>&salary_month=<?php echo urlencode($salary_month); ?>&cycle_no=<?php echo intval($cycle_no); ?>" class="btn btn-secondary" target="_blank">
                <i class="fas fa-print"></i> <span>طباعة التقرير</span>
            </a>
            <a href="reports_fixed_index.php" class="btn btn-primary">
                <i class="fas fa-arrow-right"></i> <span>رجوع للاختيار</span>
            </a>
        </div>
    </div>

    <?php if (!empty($report)): ?>
        <?php if ($is_paid): ?>
            <p class="warn" style="margin-bottom: var(--space-4);"><i class="fas fa-info-circle"></i> تنبيه: هذه المرة تم قبضها بالفعل في هذا الشهر.</p>
        <?php else: ?>
            <p class="ok" style="margin-bottom: var(--space-4);"><i class="fas fa-check-circle"></i> هذه المرة لم تُقبض بعد.</p>
        <?php endif; ?>

        <!-- Main Details Table -->
        <div class="card" style="margin-bottom: var(--space-5);">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-file-invoice"></i> تفاصيل المرة المختارة</h3>
            </div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>الثابت الشهري</th>
                            <th>مرات القبض/شهر</th>
                            <th>أساسي المرة</th>
                            <th>مكافآت المرة</th>
                            <th>خصومات المرة</th>
                            <th>صافي المرة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><?php echo fixed_report_format_number($report['fixed_salary_amount']); ?> ج.م</td>
                            <td><?php echo intval($report['cycle_count']); ?></td>
                            <td><?php echo fixed_report_format_number($report['basic_salary']); ?> ج.م</td>
                            <td style="color: var(--success); font-weight: bold;"><?php echo fixed_report_format_number($report['total_bonuses']); ?> ج.م</td>
                            <td style="color: var(--danger); font-weight: bold;"><?php echo fixed_report_format_number($report['total_deductions']); ?> ج.م</td>
                            <td style="color: var(--primary); font-weight: 800; font-size: 1.1rem;"><?php echo fixed_report_format_number($report['net_salary']); ?> ج.م</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Cycle Breakdown Table -->
        <div class="card" style="margin-bottom: var(--space-5);">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-layer-group"></i> التقسيم التلقائي لكل مرات الشهر</h3>
            </div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>المرة</th>
                            <th>أساسي</th>
                            <th>مكافآت</th>
                            <th>خصومات</th>
                            <th>الصافي</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cycle_breakdown as $cNo => $cData): ?>
                            <tr style="<?php echo $cNo === $cycle_no ? 'background: rgba(59, 130, 246, 0.08); font-weight: bold;' : ''; ?>">
                                <td>المرة <?php echo $cNo; ?><?php echo $cNo === $cycle_no ? ' (الحالية)' : ''; ?></td>
                                <td><?php echo fixed_report_format_number($cData['base']); ?> ج.م</td>
                                <td style="color: var(--success);"><?php echo fixed_report_format_number($cData['bonuses']); ?> ج.م</td>
                                <td style="color: var(--danger);"><?php echo fixed_report_format_number($cData['deductions']); ?> ج.م</td>
                                <td style="font-weight: bold;"><?php echo fixed_report_format_number($cData['net']); ?> ج.م</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Bonuses and Deductions -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: var(--space-4); margin-bottom: var(--space-5);">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title" style="color: var(--success);"><i class="fas fa-gift"></i> سجل المكافآت (المرة المختارة)</h3>
                </div>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>المرة</th>
                                <th>التاريخ</th>
                                <th>المبلغ</th>
                                <th>الملاحظات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($bonuses)): foreach ($bonuses as $b): ?>
                                <tr>
                                    <td><?php echo intval($b['cycle_no'] ?? 1); ?></td>
                                    <td><?php echo htmlspecialchars($b['date']); ?></td>
                                    <td style="color: var(--success); font-weight: bold;"><?php echo fixed_report_format_number($b['amount']); ?> ج.م</td>
                                    <td><?php echo htmlspecialchars($b['notes'] ?: '-'); ?></td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="4" style="text-align: center; color: var(--text-muted); padding: var(--space-4);">لا توجد مكافآت مسجلة</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title" style="color: var(--danger);"><i class="fas fa-minus-circle"></i> سجل الخصومات (المرة المختارة)</h3>
                </div>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>المرة</th>
                                <th>التاريخ</th>
                                <th>المبلغ</th>
                                <th>الملاحظات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($deductions)): foreach ($deductions as $d): ?>
                                <tr>
                                    <td><?php echo intval($d['cycle_no'] ?? 1); ?></td>
                                    <td><?php echo htmlspecialchars($d['date']); ?></td>
                                    <td style="color: var(--danger); font-weight: bold;"><?php echo fixed_report_format_number($d['amount']); ?> ج.م</td>
                                    <td><?php echo htmlspecialchars($d['notes'] ?: '-'); ?></td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="4" style="text-align: center; color: var(--text-muted); padding: var(--space-4);">لا توجد خصومات مسجلة</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="net-final" style="margin-bottom: var(--space-5);">
            الصافي النهائي المستحق: <?php echo fixed_report_format_number($report['net_salary']); ?> جنيه
        </div>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
