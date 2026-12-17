<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/salaries_common.php';

$errors = [];
$employees = [];
$regularPaymentTotals = ['month' => 0, 'week' => 0, 'custom' => 0];

try {
    salaryEnsureTables($db);

    $start_date = $_GET['start_date'] ?? date('Y-m-01');
    $end_date = $_GET['end_date'] ?? date('Y-m-t', strtotime($start_date));
    $search = trim($_GET['search'] ?? '');

    $start_date = date('Y-m-d', strtotime($start_date));
    $end_date = date('Y-m-d', strtotime($end_date));
    if (strtotime($end_date) < strtotime($start_date)) {
        $end_date = $start_date;
    }

    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';

    $hasSalaryTransactions = salaryTableExists($db, 'salary_transactions');
    $hasDeductionRequests = salaryTableExists($db, 'deduction_requests');
    $hasSalaryPayments = salaryTableExists($db, 'salary_payments');

    $selectBonuses = $hasSalaryTransactions ? "COALESCE(bonuses.total_bonuses, 0)" : "0";
    $selectDeductions = $hasSalaryTransactions ? "COALESCE(deductions.total_deductions, 0)" : "0";
    $selectDeductedHours = $hasDeductionRequests ? "COALESCE(deduction_summary.total_deducted_hours, 0)" : "0";

    $joinBonuses = '';
    $joinDeductions = '';
    $joinAttendanceSummary = "LEFT JOIN (
        SELECT a.employee_id,
               COUNT(DISTINCT DATE(a.date)) as attendance_days,
               COUNT(DISTINCT CASE WHEN COALESCE(a.attendance_type, 'present') = 'paid_leave' THEN DATE(a.date) END) as paid_leave_days,
               COALESCE(SUM(CASE WHEN COALESCE(a.attendance_type, 'present') = 'paid_leave' THEN 0 ELSE a.overtime_hours END), 0) as total_overtime,
               COALESCE(SUM(CASE WHEN COALESCE(a.attendance_type, 'present') = 'paid_leave' THEN 0 ELSE a.late_hours END), 0) as total_late_hours
        FROM attendance a
        WHERE a.date BETWEEN ? AND ?
        GROUP BY a.employee_id
    ) attendance_summary ON e.id = attendance_summary.employee_id";
    $joinDeductionRequests = '';
    $searchCondition = '';
    $params = [$start_datetime, $end_datetime];

    if ($hasSalaryTransactions) {
        $joinBonuses = "LEFT JOIN (
            SELECT employee_id, SUM(amount) as total_bonuses
            FROM salary_transactions
            WHERE type = 'bonus' AND date BETWEEN ? AND ?
            GROUP BY employee_id
        ) bonuses ON e.id = bonuses.employee_id";
        $params[] = $start_date;
        $params[] = $end_date;

        $joinDeductions = "LEFT JOIN (
            SELECT employee_id, SUM(amount) as total_deductions
            FROM salary_transactions
            WHERE type = 'deduction' AND date BETWEEN ? AND ?
            GROUP BY employee_id
        ) deductions ON e.id = deductions.employee_id";
        $params[] = $start_date;
        $params[] = $end_date;
    }

    if ($hasDeductionRequests) {
        $joinDeductionRequests = "LEFT JOIN (
            SELECT a.employee_id,
                   COALESCE(SUM(COALESCE(dr_by_day.day_deducted_hours, 0)), 0) as total_deducted_hours
            FROM attendance a
            LEFT JOIN (
                SELECT employee_id, date, SUM(deducted_hours) as day_deducted_hours
                FROM deduction_requests
                GROUP BY employee_id, date
            ) dr_by_day ON a.employee_id = dr_by_day.employee_id AND DATE(a.date) = DATE(dr_by_day.date)
            WHERE a.date BETWEEN ? AND ? AND COALESCE(a.attendance_type, 'present') <> 'paid_leave'
            GROUP BY a.employee_id
        ) deduction_summary ON e.id = deduction_summary.employee_id";
        $params[] = $start_datetime;
        $params[] = $end_datetime;
    }

    if ($search !== '') {
        $searchCondition = " AND (e.name LIKE ? OR CAST(e.id AS CHAR) LIKE ?)";
        $searchValue = "%{$search}%";
        $params[] = $searchValue;
        $params[] = $searchValue;
    }

    $query = "SELECT e.id, e.name, e.gender,
                     COALESCE(e.daily_salary, 100) as daily_salary,
                     COALESCE(e.overtime_hourly_rate, 10) as overtime_hourly_rate,
                     COALESCE(e.working_hours, 8) as working_hours,
                     COALESCE(e.employee_type, 'regular') as employee_type,
                     COALESCE(attendance_summary.attendance_days, 0) as attendance_days,
                     COALESCE(attendance_summary.paid_leave_days, 0) as paid_leave_days,
                     COALESCE(attendance_summary.total_overtime, 0) as total_overtime,
                     COALESCE(attendance_summary.total_late_hours, 0) as total_late_hours,
                     {$selectDeductedHours} as total_deducted_hours,
                     {$selectBonuses} as total_bonuses,
                     {$selectDeductions} as total_deductions
              FROM employees e
              {$joinAttendanceSummary}
              {$joinBonuses}
              {$joinDeductions}
              {$joinDeductionRequests}
              WHERE e.is_deleted = 0 AND COALESCE(e.salary_type, 'regular') = 'regular'
              {$searchCondition}
              ORDER BY e.name";

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($hasSalaryPayments) {
        $stmtTotals = $db->prepare("SELECT payout_method, SUM(net_salary) AS total_net
                                    FROM salary_payments
                                    WHERE payroll_mode = 'regular' AND paid_at BETWEEN ? AND ?
                                    GROUP BY payout_method");
        $stmtTotals->execute([$start_datetime, $end_datetime]);
        $totalsRows = $stmtTotals->fetchAll(PDO::FETCH_ASSOC);
        foreach ($totalsRows as $row) {
            $method = $row['payout_method'] ?? '';
            if (isset($regularPaymentTotals[$method])) {
                $regularPaymentTotals[$method] = (float) $row['total_net'];
            }
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ salaries_regular.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء تحميل الرواتب العادية.';
}

$male = [];
$female = [];
$maleTotal = 0;
$femaleTotal = 0;

foreach ($employees as $employee) {
    $dailySalary = (float)($employee['daily_salary'] ?: 100);
    $workingHours = (float)($employee['working_hours'] ?: 8);
    $attendanceDays = (float)($employee['attendance_days'] ?: 0);
    $overtimeHours = (float)($employee['total_overtime'] ?: 0);
    $overtimeRate = (float)($employee['overtime_hourly_rate'] ?: 10);
    $lateHours = (float)($employee['total_late_hours'] ?: 0);
    $deductedHours = (float)($employee['total_deducted_hours'] ?: 0);
    $bonuses = (float)($employee['total_bonuses'] ?: 0);
    $deductions = (float)($employee['total_deductions'] ?: 0);

    $basicSalary = $dailySalary * $attendanceDays;
    $overtimeSalary = ($employee['employee_type'] === 'production') ? 0 : ($overtimeHours * $overtimeRate);
    $hourlyRate = $dailySalary / ($workingHours > 0 ? $workingHours : 8);
    $lateDeduction = $lateHours * $hourlyRate;
    $deductionRequestDeduction = $deductedHours * $hourlyRate;
    $netSalary = $basicSalary + $overtimeSalary + $bonuses - $deductions - $lateDeduction - $deductionRequestDeduction;

    $calculated = array_merge($employee, [
        'calc_basic' => $basicSalary,
        'calc_overtime' => $overtimeSalary,
        'calc_late_deduction' => $lateDeduction,
        'calc_request_deduction' => $deductionRequestDeduction,
        'calc_net' => $netSalary,
    ]);

    if (($employee['gender'] ?? 'male') === 'female') {
        $female[] = $calculated;
        $femaleTotal += $netSalary;
    } else {
        $male[] = $calculated;
        $maleTotal += $netSalary;
    }
}
$grandTotal = $maleTotal + $femaleTotal;
?>

<main class="settings-container salary-regular-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-user-clock text-primary"></i> مسير الرواتب العادية</h1>
            <p class="subtitle">حساب كشوف المرتبات والأجور للعمالة اليومية والمنتظمة بناءً على سجلات الحضور وساعات العمل والخصومات</p>
        </div>
        <div class="page-actions">
            <a class="btn btn-secondary" href="salaries_index.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>">
                <i class="fas fa-arrow-right"></i> رجوع للرئيسية
            </a>
            <a class="btn btn-primary" href="salaries_regular_print.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&search=<?php echo urlencode($search); ?>" target="_blank">
                <i class="fas fa-print"></i> طباعة الكشف
            </a>
        </div>
    </header>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div><?php echo htmlspecialchars($errors[0]); ?></div>
        </div>
    <?php endif; ?>

    <!-- شريط الفلترة والبحث -->
    <section class="card toolbar-card mb-4">
        <form method="GET" class="filter-form-inline">
            <div class="filter-group">
                <label><i class="fas fa-calendar-alt"></i> من تاريخ</label>
                <input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" required>
            </div>
            <div class="filter-group">
                <label><i class="fas fa-calendar-check"></i> إلى تاريخ</label>
                <input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" required>
            </div>
            <div class="filter-group search-group" style="flex: 1; min-width: 220px;">
                <label><i class="fas fa-search"></i> بحث بالاسم أو الكود</label>
                <input type="text" name="search" placeholder="اكتب اسم العامل أو كوده..." value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="filter-actions" style="display: flex; gap: 8px; align-self: flex-end;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> تطبيق
                </button>
                <?php if ($search !== ''): ?>
                    <a href="salaries_regular.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" class="btn btn-secondary" title="إلغاء البحث">
                        <i class="fas fa-times"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <!-- إحصائيات عامة للمسير -->
    <section class="stats-grid mb-4">
        <div class="stat-card">
            <div class="stat-icon male">
                <i class="fas fa-male"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي رواتب الذكور</span>
                <span class="stat-value text-primary"><?php echo number_format($maleTotal, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint"><i class="fas fa-users"></i> <?php echo count($male); ?> عامل في هذا الكشف</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon female">
                <i class="fas fa-female"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي رواتب الإناث</span>
                <span class="stat-value text-pink"><?php echo number_format($femaleTotal, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint"><i class="fas fa-users"></i> <?php echo count($female); ?> عاملة في هذا الكشف</span>
            </div>
        </div>

        <div class="stat-card highlight">
            <div class="stat-icon success">
                <i class="fas fa-wallet"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">الإجمالي الكلي المستحق</span>
                <span class="stat-value text-success"><?php echo number_format($grandTotal, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint"><i class="fas fa-check-circle"></i> <?php echo count($employees); ?> إجمالي العمال</span>
            </div>
        </div>
    </section>

    <!-- جدول قسم الذكور -->
    <section class="card mb-4">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span class="badge badge-male" style="font-size: 0.95rem; padding: 6px 12px;">
                    <i class="fas fa-mars"></i> قسم الذكور
                </span>
                <span class="text-muted" style="font-size: 0.9rem;">(<?php echo count($male); ?> عامل)</span>
            </div>
            <div style="font-weight: 700; font-size: 1.05rem;">
                الإجمالي: <span class="text-primary"><?php echo number_format($maleTotal, 2); ?> ج.م</span>
            </div>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="min-width: 160px;">العامل</th>
                        <th class="text-center">أيام العمل</th>
                        <th class="text-center">إجازات</th>
                        <th class="text-end">الأساسي</th>
                        <th class="text-end">إضافي</th>
                        <th class="text-end">مكافآت</th>
                        <th class="text-end">خصومات</th>
                        <th class="text-end">تأخير</th>
                        <th class="text-end">استئذان</th>
                        <th class="text-end" style="min-width: 110px;">الصافي</th>
                        <th class="text-center" style="width: 80px;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($male)): ?>
                        <?php foreach ($male as $emp): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($emp['name']); ?></strong>
                                    <div class="text-muted" style="font-size: 0.75rem;">كود: #<?php echo htmlspecialchars($emp['id']); ?></div>
                                </td>
                                <td class="text-center">
                                    <span class="badge badge-secondary"><?php echo number_format($emp['attendance_days'], 0); ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if ($emp['paid_leave_days'] > 0): ?>
                                        <span class="badge badge-info"><?php echo number_format($emp['paid_leave_days'], 0); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?php echo number_format($emp['calc_basic'], 2); ?></td>
                                <td class="text-end">
                                    <?php if ($emp['calc_overtime'] > 0): ?>
                                        <span class="text-success">+<?php echo number_format($emp['calc_overtime'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($emp['total_bonuses'] > 0): ?>
                                        <span class="text-success">+<?php echo number_format($emp['total_bonuses'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($emp['total_deductions'] > 0): ?>
                                        <span class="text-danger">-<?php echo number_format($emp['total_deductions'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($emp['calc_late_deduction'] > 0): ?>
                                        <span class="text-danger">-<?php echo number_format($emp['calc_late_deduction'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($emp['calc_request_deduction'] > 0): ?>
                                        <span class="text-danger">-<?php echo number_format($emp['calc_request_deduction'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <strong class="text-primary font-mono" style="font-size: 1.05rem;">
                                        <?php echo number_format($emp['calc_net'], 2); ?>
                                    </strong>
                                </td>
                                <td class="text-center">
                                    <a class="btn btn-sm btn-outline-primary" href="salaries_regular_view.php?id=<?php echo urlencode($emp['id']); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" title="عرض التفاصيل">
                                        <i class="fas fa-eye"></i> عرض
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="11" class="text-center py-4 text-muted">
                                <i class="fas fa-info-circle"></i> لا توجد بيانات مسجلة لعمال ذكور في الفترة المحددة
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- جدول قسم الإناث -->
    <section class="card mb-4">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span class="badge badge-female" style="font-size: 0.95rem; padding: 6px 12px;">
                    <i class="fas fa-venus"></i> قسم الإناث
                </span>
                <span class="text-muted" style="font-size: 0.9rem;">(<?php echo count($female); ?> عاملة)</span>
            </div>
            <div style="font-weight: 700; font-size: 1.05rem;">
                الإجمالي: <span class="text-pink"><?php echo number_format($femaleTotal, 2); ?> ج.م</span>
            </div>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="min-width: 160px;">العاملة</th>
                        <th class="text-center">أيام العمل</th>
                        <th class="text-center">إجازات</th>
                        <th class="text-end">الأساسي</th>
                        <th class="text-end">إضافي</th>
                        <th class="text-end">مكافآت</th>
                        <th class="text-end">خصومات</th>
                        <th class="text-end">تأخير</th>
                        <th class="text-end">استئذان</th>
                        <th class="text-end" style="min-width: 110px;">الصافي</th>
                        <th class="text-center" style="width: 80px;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($female)): ?>
                        <?php foreach ($female as $emp): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($emp['name']); ?></strong>
                                    <div class="text-muted" style="font-size: 0.75rem;">كود: #<?php echo htmlspecialchars($emp['id']); ?></div>
                                </td>
                                <td class="text-center">
                                    <span class="badge badge-secondary"><?php echo number_format($emp['attendance_days'], 0); ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if ($emp['paid_leave_days'] > 0): ?>
                                        <span class="badge badge-info"><?php echo number_format($emp['paid_leave_days'], 0); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?php echo number_format($emp['calc_basic'], 2); ?></td>
                                <td class="text-end">
                                    <?php if ($emp['calc_overtime'] > 0): ?>
                                        <span class="text-success">+<?php echo number_format($emp['calc_overtime'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($emp['total_bonuses'] > 0): ?>
                                        <span class="text-success">+<?php echo number_format($emp['total_bonuses'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($emp['total_deductions'] > 0): ?>
                                        <span class="text-danger">-<?php echo number_format($emp['total_deductions'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($emp['calc_late_deduction'] > 0): ?>
                                        <span class="text-danger">-<?php echo number_format($emp['calc_late_deduction'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($emp['calc_request_deduction'] > 0): ?>
                                        <span class="text-danger">-<?php echo number_format($emp['calc_request_deduction'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <strong class="font-mono text-pink" style="font-size: 1.05rem;">
                                        <?php echo number_format($emp['calc_net'], 2); ?>
                                    </strong>
                                </td>
                                <td class="text-center">
                                    <a class="btn btn-sm btn-outline-primary" href="salaries_regular_view.php?id=<?php echo urlencode($emp['id']); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" title="عرض التفاصيل">
                                        <i class="fas fa-eye"></i> عرض
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="11" class="text-center py-4 text-muted">
                                <i class="fas fa-info-circle"></i> لا توجد بيانات مسجلة لعمالة إناث في الفترة المحددة
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>