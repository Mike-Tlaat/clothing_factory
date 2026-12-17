<?php
require_once __DIR__ . '/../config.php';

$employee_id = $_GET['employee_id'] ?? $_POST['employee_id'] ?? '';
$start_date = $_GET['start_date'] ?? $_POST['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? $_POST['end_date'] ?? '';

if (!$employee_id || !$start_date || !$end_date) {
    header("Location: reports_index.php");
    exit;
}

$report = [];
$bonuses = [];
$deductions = [];
$employee = null;

try {
    $emp_stmt = $db->prepare("SELECT id, name, daily_salary, overtime_hourly_rate, transport_amount, working_hours FROM employees WHERE id = ?");
    $emp_stmt->execute([$employee_id]);
    $employee = $emp_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$employee) {
        throw new Exception("العامل غير موجود.");
    }

    $stmt = $db->prepare("
        SELECT
            e.name,
            e.daily_salary,
            e.overtime_hourly_rate,
            e.working_hours,
            CASE
                WHEN a.id IS NULL THEN 0
                ELSE e.transport_amount
            END AS transport_amount,
            c.date,
            CASE WHEN a.id IS NULL THEN NULL ELSE a.check_in END AS check_in,
            CASE WHEN a.id IS NULL THEN NULL ELSE a.check_out END AS check_out,
            CASE WHEN a.id IS NULL THEN 0 ELSE a.overtime_hours END AS overtime_hours,
            CASE WHEN a.id IS NULL THEN 0 ELSE a.late_hours END AS late_hours,
            CASE
                WHEN a.id IS NOT NULL THEN COALESCE(a.attendance_type, 'present')
                WHEN c.is_friday = 1 THEN 'leave'
                ELSE 'absent'
            END AS attendance_type,
            CASE WHEN a.id IS NULL THEN 0 ELSE COALESCE(dr.deducted_hours, 0) END AS deducted_hours
        FROM calendar c
        JOIN employees e ON e.id = ?
        LEFT JOIN attendance a ON a.employee_id = e.id AND DATE(a.date) = c.date
        LEFT JOIN (
            SELECT employee_id, date, SUM(deducted_hours) as deducted_hours
            FROM deduction_requests
            GROUP BY employee_id, date
        ) dr ON dr.employee_id = e.id AND dr.date = c.date
        WHERE c.date BETWEEN ? AND ?
          AND e.is_deleted = 0
          AND COALESCE(e.salary_type, 'regular') = 'regular'
        ORDER BY c.date
    ");
    $stmt->execute([$employee_id, $start_date, $end_date]);
    $report = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $db->prepare("
        SELECT type, amount, date, notes
        FROM salary_transactions
        WHERE employee_id = ? AND date BETWEEN ? AND ?
        ORDER BY date DESC
    ");
    $stmt->execute([$employee_id, $start_date, $end_date]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $bonuses = array_filter($transactions, fn($t) => $t['type'] == 'bonus');
    $deductions = array_filter($transactions, fn($t) => $t['type'] == 'deduction');

    $total_days = count(array_filter($report, fn($row) => !in_array(($row['attendance_type'] ?? 'present'), ['absent', 'leave'], true)));
    $daily_salary = $employee['daily_salary'] ?? 100;
    $overtime_hourly_rate = $employee['overtime_hourly_rate'] ?? 10;
    $working_hours = $employee['working_hours'] ?? 8;
    $transport_amount = $employee['transport_amount'] ?? 0;
    $basic_salary = $total_days * $daily_salary;
    $total_overtime_hours = array_sum(array_column($report, 'overtime_hours'));
    $overtime_salary = $total_overtime_hours * $overtime_hourly_rate;
    $total_bonuses = array_sum(array_column($bonuses, 'amount'));
    $total_deductions = array_sum(array_column($deductions, 'amount'));
    $total_late_hours = array_sum(array_column($report, 'late_hours'));
    $total_deducted_hours = array_sum(array_column($report, 'deducted_hours'));
    $total_transport = array_sum(array_column($report, 'transport_amount'));
    $hourly_rate = $working_hours > 0 ? ($daily_salary / $working_hours) : 0;
    $late_deduction = $total_late_hours * $hourly_rate;
    $deduction_request_deduction = $total_deducted_hours * $hourly_rate;
    $net_salary = $basic_salary + $overtime_salary + $total_bonuses + $total_transport - $total_deductions - $late_deduction - $deduction_request_deduction;
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في reports_view.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
require_once __DIR__ . '/../header.php';
?>

<main class="settings-container">
    <?php if (isset($error)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
            <i class="fas fa-exclamation-circle"></i> <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>

    <!-- Top Navigation Bar -->
    <div class="page-header no-print">
        <div>
            <h1 class="page-title"><i class="fas fa-file-invoice-dollar"></i> <span>تقرير حساب العامل: <?php echo htmlspecialchars($employee['name'] ?? ''); ?></span></h1>
            <p class="page-subtitle">
                الفترة من <strong><?php echo htmlspecialchars($start_date); ?></strong> إلى <strong><?php echo htmlspecialchars($end_date); ?></strong>
            </p>
        </div>
        <div class="top-actions">
            <a href="reports_print.php?employee_id=<?php echo urlencode($employee_id); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" class="btn btn-secondary" target="_blank">
                <i class="fas fa-print"></i> <span>طباعة التقرير</span>
            </a>
            <a href="reports_index.php" class="btn btn-primary">
                <i class="fas fa-arrow-right"></i> <span>رجوع للتقارير</span>
            </a>
        </div>
    </div>

    <!-- Net Salary Highlight Card -->
    <div class="net-salary" role="status" aria-label="إجمالي الراتب الصافي النهائي" style="margin-bottom: var(--space-5);">
        <i class="fas fa-wallet" aria-hidden="true"></i>
        <span>إجمالي الراتب الصافي النهائي:</span>
        <span class="amount"><?php echo htmlspecialchars(format_number($net_salary ?? 0)); ?></span>
        <span style="margin-left:6px;">جنيه</span>
    </div>

    <!-- Attendance Table -->
    <div class="card" style="margin-bottom: var(--space-5);">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-clipboard-list"></i> سجل الحضور والانصراف</h2>
            <span class="badge badge-info"><?php echo count($report); ?> يوم</span>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th><i class="fas fa-calendar"></i> التاريخ</th>
                        <th><i class="fas fa-clipboard-check"></i> الحالة</th>
                        <th><i class="fas fa-sign-in-alt"></i> وقت الحضور</th>
                        <th><i class="fas fa-sign-out-alt"></i> وقت الانصراف</th>
                        <th><i class="fas fa-clock"></i> ساعات الأوفرتايم</th>
                        <th><i class="fas fa-hourglass-end"></i> ساعات التأخير</th>
                        <th><i class="fas fa-hourglass"></i> ساعات الاستئذان</th>
                        <th><i class="fas fa-bus"></i> المواصلات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($report)): ?>
                        <?php foreach ($report as $record): ?>
                        <tr>
                            <?php $attendance_type = $record['attendance_type'] ?? 'present'; ?>
                            <td><strong><?php echo htmlspecialchars($record['date']); ?></strong></td>
                            <?php if ($attendance_type === 'leave' || $attendance_type === 'absent'): ?>
                                <td colspan="7" style="text-align: center; color: var(--text-muted); font-weight: bold;">
                                    <?php echo $attendance_type === 'leave' ? 'إجازة' : 'غياب'; ?>
                                </td>
                            <?php else: ?>
                                <td><span class="badge badge-success">حضور</span></td>
                                <td><?php echo !empty($record['check_in']) ? date('h:i A', strtotime($record['check_in'])) : '-'; ?></td>
                                <td><?php echo !empty($record['check_out']) ? date('h:i A', strtotime($record['check_out'])) : '-'; ?></td>
                                <td><?php echo format_number($record['overtime_hours']); ?></td>
                                <td><?php echo format_number($record['late_hours']); ?></td>
                                <td><?php echo format_number($record['deducted_hours']); ?></td>
                                <td><?php echo format_number($record['transport_amount']); ?></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8" style="text-align: center; color: var(--text-muted); padding: var(--space-5);">لا توجد سجلات حضور للفترة</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bonuses and Deductions Grids -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: var(--space-4); margin-bottom: var(--space-5);">
        <!-- Bonuses -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title" style="color: var(--success);"><i class="fas fa-money-bill-wave"></i> سجل المكافآت (البونص)</h3>
                <span class="badge badge-success"><?php echo number_format($total_bonuses ?? 0, 2); ?> ج.م</span>
            </div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th><i class="fas fa-calendar"></i> التاريخ</th>
                            <th><i class="fas fa-coins"></i> المبلغ</th>
                            <th><i class="fas fa-comment"></i> الملاحظات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($bonuses)): ?>
                            <?php foreach ($bonuses as $bonus): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($bonus['date']); ?></td>
                                <td style="font-weight: bold; color: var(--success);"><?php echo format_number($bonus['amount']); ?> ج.م</td>
                                <td><?php echo htmlspecialchars($bonus['notes'] ?: '-'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="3" style="text-align: center; color: var(--text-muted); padding: var(--space-4);">لا توجد مكافآت مسجلة</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Deductions -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title" style="color: var(--danger);"><i class="fas fa-minus-circle"></i> سجل الخصومات</h3>
                <span class="badge badge-danger"><?php echo number_format($total_deductions ?? 0, 2); ?> ج.م</span>
            </div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th><i class="fas fa-calendar"></i> التاريخ</th>
                            <th><i class="fas fa-coins"></i> المبلغ</th>
                            <th><i class="fas fa-comment"></i> الملاحظات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($deductions)): ?>
                            <?php foreach ($deductions as $deduction): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($deduction['date']); ?></td>
                                <td style="font-weight: bold; color: var(--danger);"><?php echo format_number($deduction['amount']); ?> ج.م</td>
                                <td><?php echo htmlspecialchars($deduction['notes'] ?: '-'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="3" style="text-align: center; color: var(--text-muted); padding: var(--space-4);">لا توجد خصومات مسجلة</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Totals Summary Breakdown -->
    <div class="card" style="margin-bottom: var(--space-5);">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-calculator"></i> تفاصيل احتساب الراتب</h3>
        </div>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--space-3); padding: var(--space-4);">
            <div style="background: var(--bg-surface-2, rgba(0,0,0,0.03)); padding: var(--space-3); border-radius: var(--radius-md);">
                <i class="fas fa-calendar-day" style="color: var(--primary);"></i> <strong>أيام العمل الفعلية:</strong> <?php echo format_number($total_days ?? 0); ?> يوم
            </div>
            <div style="background: var(--bg-surface-2, rgba(0,0,0,0.03)); padding: var(--space-3); border-radius: var(--radius-md);">
                <i class="fas fa-money-bill" style="color: var(--primary);"></i> <strong>إجمالي الراتب الأساسي:</strong> <?php echo format_number($basic_salary ?? 0); ?> جنيه
            </div>
            <div style="background: var(--bg-surface-2, rgba(0,0,0,0.03)); padding: var(--space-3); border-radius: var(--radius-md);">
                <i class="fas fa-clock" style="color: var(--info, #3b82f6);"></i> <strong>ساعات الأوفرتايم:</strong> <?php echo format_number($total_overtime_hours ?? 0); ?> ساعة (<?php echo format_number($overtime_salary ?? 0); ?> جنيه)
            </div>
            <div style="background: var(--bg-surface-2, rgba(0,0,0,0.03)); padding: var(--space-3); border-radius: var(--radius-md);">
                <i class="fas fa-hourglass-end" style="color: var(--warning);"></i> <strong>خصم التأخير والمرواح:</strong> <?php echo format_number($late_deduction ?? 0); ?> جنيه (<?php echo format_number($total_late_hours ?? 0); ?> ساعة)
            </div>
            <div style="background: var(--bg-surface-2, rgba(0,0,0,0.03)); padding: var(--space-3); border-radius: var(--radius-md);">
                <i class="fas fa-hourglass" style="color: var(--warning);"></i> <strong>خصم الاستئذان:</strong> <?php echo format_number($deduction_request_deduction ?? 0); ?> جنيه (<?php echo format_number($total_deducted_hours ?? 0); ?> ساعة)
            </div>
            <div style="background: var(--bg-surface-2, rgba(0,0,0,0.03)); padding: var(--space-3); border-radius: var(--radius-md);">
                <i class="fas fa-money-bill-wave" style="color: var(--success);"></i> <strong>إجمالي المكافآت:</strong> <?php echo format_number($total_bonuses ?? 0); ?> جنيه
            </div>
            <div style="background: var(--bg-surface-2, rgba(0,0,0,0.03)); padding: var(--space-3); border-radius: var(--radius-md);">
                <i class="fas fa-minus-circle" style="color: var(--danger);"></i> <strong>إجمالي الخصومات:</strong> <?php echo format_number($total_deductions ?? 0); ?> جنيه
            </div>
            <?php if (($total_transport ?? 0) > 0): ?>
            <div style="background: var(--bg-surface-2, rgba(0,0,0,0.03)); padding: var(--space-3); border-radius: var(--radius-md);">
                <i class="fas fa-bus" style="color: var(--info, #3b82f6);"></i> <strong>إجمالي بدل الانتقال:</strong> <?php echo format_number($total_transport); ?> جنيه
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
