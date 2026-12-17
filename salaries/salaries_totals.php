<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/salaries_common.php';

$errors = [];
$regular_week_start = $_GET['regular_week_start'] ?? date('Y-m-d', strtotime('-6 days'));
$regular_week_end = $_GET['regular_week_end'] ?? date('Y-m-d');
$regular_custom_start = $_GET['regular_custom_start'] ?? date('Y-m-01');
$regular_custom_end = $_GET['regular_custom_end'] ?? date('Y-m-t');
$regular_month_value = $_GET['regular_month'] ?? date('Y-m');
$fixed_month_value = $_GET['fixed_month'] ?? date('Y-m');
$fixed_week_slot = (int)($_GET['fixed_week_slot'] ?? 1);
$fixed_custom_slot = (int)($_GET['fixed_custom_slot'] ?? 1);

$regular_week_start = date('Y-m-d', strtotime($regular_week_start));
$regular_week_end = date('Y-m-d', strtotime($regular_week_end));
$regular_custom_start = date('Y-m-d', strtotime($regular_custom_start));
$regular_custom_end = date('Y-m-d', strtotime($regular_custom_end));

if (strtotime($regular_week_end) < strtotime($regular_week_start)) {
    $regular_week_end = $regular_week_start;
}
if (strtotime($regular_custom_end) < strtotime($regular_custom_start)) {
    $regular_custom_end = $regular_custom_start;
}

if (!preg_match('/^\d{4}-\d{2}$/', $regular_month_value)) {
    $regular_month_value = date('Y-m');
}
if (!preg_match('/^\d{4}-\d{2}$/', $fixed_month_value)) {
    $fixed_month_value = date('Y-m');
}

$fixed_week_slot = max(1, min(4, $fixed_week_slot));
$fixed_custom_slot = max(1, min(2, $fixed_custom_slot));

$regular_month_start = $regular_month_value . '-01';
$regular_month_end = date('Y-m-t', strtotime($regular_month_start));
$fixed_month_start = $fixed_month_value . '-01';
$fixed_month_end = date('Y-m-t', strtotime($fixed_month_start));

$totals = [
    'regular' => [
        'month' => ['basic' => 0, 'overtime' => 0, 'bonuses' => 0, 'deductions' => 0, 'late' => 0, 'deduct_request' => 0, 'attendance_days' => 0, 'absence_days' => 0, 'net' => 0],
        'week' => ['basic' => 0, 'overtime' => 0, 'bonuses' => 0, 'deductions' => 0, 'late' => 0, 'deduct_request' => 0, 'attendance_days' => 0, 'absence_days' => 0, 'net' => 0],
        'custom' => ['basic' => 0, 'overtime' => 0, 'bonuses' => 0, 'deductions' => 0, 'late' => 0, 'deduct_request' => 0, 'attendance_days' => 0, 'absence_days' => 0, 'net' => 0],
        'total' => 0
    ],
    'fixed' => [
        'month' => ['basic' => 0, 'bonuses' => 0, 'deductions' => 0, 'net' => 0],
        'week' => ['basic' => 0, 'bonuses' => 0, 'deductions' => 0, 'net' => 0],
        'custom' => ['basic' => 0, 'bonuses' => 0, 'deductions' => 0, 'net' => 0],
        'total' => 0
    ]
];
$grand_total = 0;

function daysInclusive(string $startDate, string $endDate): int {
    $start = new DateTime($startDate);
    $end = new DateTime($endDate);
    return max(1, (int) $start->diff($end)->days + 1);
}

function monthsInclusive(string $startDate, string $endDate): int {
    $start = new DateTime($startDate);
    $end = new DateTime($endDate);
    $months = ((int)$end->format('Y') - (int)$start->format('Y')) * 12 + ((int)$end->format('m') - (int)$start->format('m')) + 1;
    return max(1, $months);
}

function weeksInclusive(string $startDate, string $endDate): int {
    $days = daysInclusive($startDate, $endDate);
    return max(1, (int) ceil($days / 7));
}

function splitRangeByPart(string $startDate, string $endDate, int $parts, int $selectedPart): array {
    $parts = max(1, $parts);
    $selectedPart = max(1, min($parts, $selectedPart));

    $start = new DateTime($startDate);
    $totalDays = daysInclusive($startDate, $endDate);

    $baseDays = intdiv($totalDays, $parts);
    $remaining = $totalDays % $parts;

    $offsetDays = 0;
    for ($i = 1; $i < $selectedPart; $i++) {
        $offsetDays += $baseDays + ($i <= $remaining ? 1 : 0);
    }

    $selectedDays = $baseDays + ($selectedPart <= $remaining ? 1 : 0);
    $selectedDays = max(1, $selectedDays);

    $rangeStart = clone $start;
    if ($offsetDays > 0) {
        $rangeStart->modify('+' . $offsetDays . ' day');
    }

    $rangeEnd = clone $rangeStart;
    $rangeEnd->modify('+' . ($selectedDays - 1) . ' day');

    return [$rangeStart->format('Y-m-d'), $rangeEnd->format('Y-m-d')];
}

function computeRegularTotals(PDO $db, string $startDate, string $endDate, string $method): array {
    $startDateTime = $startDate . ' 00:00:00';
    $endDateTime = $endDate . ' 23:59:59';

    $sql = "SELECT e.id,
                   COALESCE(e.daily_salary, 100) AS daily_salary,
                   COALESCE(e.overtime_hourly_rate, 10) AS overtime_hourly_rate,
                   COALESCE(e.working_hours, 8) AS working_hours,
                   COALESCE(e.employee_type, 'regular') AS employee_type,
                   COALESCE(att.attendance_days, 0) AS attendance_days,
                   COALESCE(att.total_overtime, 0) AS total_overtime,
                   COALESCE(att.total_late_hours, 0) AS total_late_hours,
                   COALESCE(dr.total_deducted_hours, 0) AS total_deducted_hours,
                   COALESCE(b.total_bonuses, 0) AS total_bonuses,
                   COALESCE(d.total_deductions, 0) AS total_deductions
            FROM employees e
            LEFT JOIN (
                SELECT employee_id,
                       COUNT(DISTINCT DATE(date)) AS attendance_days,
                       COALESCE(SUM(overtime_hours), 0) AS total_overtime,
                       COALESCE(SUM(late_hours), 0) AS total_late_hours
                FROM attendance
                WHERE date BETWEEN ? AND ?
                GROUP BY employee_id
            ) att ON e.id = att.employee_id
            LEFT JOIN (
                SELECT employee_id, COALESCE(SUM(deducted_hours), 0) AS total_deducted_hours
                FROM deduction_requests
                WHERE date BETWEEN ? AND ?
                GROUP BY employee_id
            ) dr ON e.id = dr.employee_id
            LEFT JOIN (
                SELECT employee_id, COALESCE(SUM(amount), 0) AS total_bonuses
                FROM salary_transactions
                WHERE type = 'bonus' AND date BETWEEN ? AND ?
                GROUP BY employee_id
            ) b ON e.id = b.employee_id
            LEFT JOIN (
                SELECT employee_id, COALESCE(SUM(amount), 0) AS total_deductions
                FROM salary_transactions
                WHERE type = 'deduction' AND date BETWEEN ? AND ?
                GROUP BY employee_id
            ) d ON e.id = d.employee_id
            WHERE e.is_deleted = 0
              AND COALESCE(e.salary_type, 'regular') = 'regular'
              AND COALESCE(e.regular_payout_type, 'custom') = ?";

    $stmt = $db->prepare($sql);
    $stmt->execute([$startDateTime, $endDateTime, $startDate, $endDate, $startDate, $endDate, $startDate, $endDate, $method]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = ['basic' => 0, 'overtime' => 0, 'bonuses' => 0, 'deductions' => 0, 'late' => 0, 'deduct_request' => 0, 'attendance_days' => 0, 'absence_days' => 0, 'net' => 0, 'employee_count' => count($rows)];
    $days = daysInclusive($startDate, $endDate);

    foreach ($rows as $employee) {
        $dailySalary = (float) $employee['daily_salary'];
        $attendanceDays = (float) $employee['attendance_days'];
        $workingHours = max(1.0, (float) $employee['working_hours']);
        $hourlyRate = $dailySalary / $workingHours;

        $basic = $dailySalary * $attendanceDays;
        $overtime = ($employee['employee_type'] === 'production') ? 0 : ((float) $employee['total_overtime'] * (float) $employee['overtime_hourly_rate']);
        $late = (float) $employee['total_late_hours'] * $hourlyRate;
        $deductRequest = (float) $employee['total_deducted_hours'] * $hourlyRate;
        $bonuses = (float) $employee['total_bonuses'];
        $deductions = (float) $employee['total_deductions'];
        $net = $basic + $overtime + $bonuses - $deductions - $late - $deductRequest;

        $result['basic'] += $basic;
        $result['overtime'] += $overtime;
        $result['bonuses'] += $bonuses;
        $result['deductions'] += $deductions;
        $result['late'] += $late;
        $result['deduct_request'] += $deductRequest;
        $result['attendance_days'] += $attendanceDays;
        $result['absence_days'] += max(0, $days - $attendanceDays);
        $result['net'] += $net;
    }

    return $result;
}

function computeFixedTotals(PDO $db, string $startDate, string $endDate, string $method): array {
    $ratio = 1.0;
    if ($method === 'week') {
        $ratio = 0.25;
    } elseif ($method === 'custom') {
        $ratio = 0.5;
    }

    $sql = "SELECT fse.employee_id,
                   fse.fixed_salary_amount,
                   COALESCE(b.total_bonuses, 0) AS total_bonuses,
                   COALESCE(d.total_deductions, 0) AS total_deductions
            FROM fixed_salary_employees fse
            JOIN employees e ON e.id = fse.employee_id
            LEFT JOIN (
                SELECT employee_id, COALESCE(SUM(amount), 0) AS total_bonuses
                FROM fixed_salary_transactions
                WHERE type = 'bonus' AND date BETWEEN ? AND ?
                GROUP BY employee_id
            ) b ON fse.employee_id = b.employee_id
            LEFT JOIN (
                SELECT employee_id, COALESCE(SUM(amount), 0) AS total_deductions
                FROM fixed_salary_transactions
                WHERE type = 'deduction' AND date BETWEEN ? AND ?
                GROUP BY employee_id
            ) d ON fse.employee_id = d.employee_id
            WHERE fse.is_active = 1 AND e.is_deleted = 0 AND fse.payout_type = ?";

    $stmt = $db->prepare($sql);
    $stmt->execute([$startDate, $endDate, $startDate, $endDate, $method]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = ['basic' => 0, 'bonuses' => 0, 'deductions' => 0, 'net' => 0];
    foreach ($rows as $employee) {
        $basic = (float) $employee['fixed_salary_amount'] * $ratio;
        $bonuses = (float) $employee['total_bonuses'];
        $deductions = (float) $employee['total_deductions'];
        $net = $basic + $bonuses - $deductions;

        $result['basic'] += $basic;
        $result['bonuses'] += $bonuses;
        $result['deductions'] += $deductions;
        $result['net'] += $net;
    }

    return $result;
}

try {
    salaryEnsureTables($db);

    $fixed_week_range = splitRangeByPart($fixed_month_start, $fixed_month_end, 4, $fixed_week_slot);
    $fixed_custom_range = splitRangeByPart($fixed_month_start, $fixed_month_end, 2, $fixed_custom_slot);

    $regularRanges = [
        'week' => [$regular_week_start, $regular_week_end],
        'custom' => [$regular_custom_start, $regular_custom_end],
        'month' => [$regular_month_start, $regular_month_end]
    ];

    $fixedRanges = [
        'week' => $fixed_week_range,
        'custom' => $fixed_custom_range,
        'month' => [$fixed_month_start, $fixed_month_end]
    ];

    foreach (['week', 'custom', 'month'] as $method) {
        [$regularStart, $regularEnd] = $regularRanges[$method];
        $totals['regular'][$method] = computeRegularTotals($db, $regularStart, $regularEnd, $method);

        [$fixedStart, $fixedEnd] = $fixedRanges[$method];
        $totals['fixed'][$method] = computeFixedTotals($db, $fixedStart, $fixedEnd, $method);
    }

    $totals['regular']['total'] = $totals['regular']['month']['net'] + $totals['regular']['week']['net'] + $totals['regular']['custom']['net'];
    $totals['fixed']['total'] = $totals['fixed']['month']['net'] + $totals['fixed']['week']['net'] + $totals['fixed']['custom']['net'];
    $grand_total = $totals['regular']['total'] + $totals['fixed']['total'];
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ salaries_totals.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء تحميل الإجماليات.';
}

$weekSlotLabels = [1 => 'الأولى (الربع 1)', 2 => 'الثانية (الربع 2)', 3 => 'الثالثة (الربع 3)', 4 => 'الرابعة (الربع 4)'];
$customSlotLabels = [1 => 'الأولى (النصف 1)', 2 => 'الثانية (النصف 2)'];
?>

<main class="settings-container salary-totals-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-chart-pie text-primary"></i> إجماليات الرواتب الشاملة</h1>
            <p class="subtitle">تقرير مالي مجمع لاحتساب تكلفة الأجور للرواتب العادية والثابتة بكافة دورات الصرف</p>
        </div>
        <div class="page-actions">
            <a class="btn btn-secondary" href="salaries_index.php">
                <i class="fas fa-arrow-right"></i> رجوع للرئيسية
            </a>
            <a class="btn btn-primary" href="javascript:window.print();">
                <i class="fas fa-print"></i> طباعة التقرير
            </a>
        </div>
    </header>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div><?php echo htmlspecialchars($errors[0]); ?></div>
        </div>
    <?php endif; ?>

    <!-- مؤشرات الأداء الرئيسية -->
    <section class="stats-grid mb-4">
        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="fas fa-user-clock"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي الرواتب العادية</span>
                <span class="stat-value text-primary"><?php echo number_format($totals['regular']['total'], 2); ?> <small>ج.م</small></span>
                <span class="stat-hint">شهري + أسبوعي + بالمدة</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon purple">
                <i class="fas fa-file-invoice-dollar"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي الرواتب الثابتة</span>
                <span class="stat-value text-purple"><?php echo number_format($totals['fixed']['total'], 2); ?> <small>ج.م</small></span>
                <span class="stat-hint">وفق الدورات المحددة</span>
            </div>
        </div>

        <div class="stat-card highlight">
            <div class="stat-icon success">
                <i class="fas fa-coins"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">الإجمالي العام الشامل للأجور</span>
                <span class="stat-value text-success"><?php echo number_format($grand_total, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint"><i class="fas fa-calculator"></i> مجموع العادي والثابت المعتمد</span>
            </div>
        </div>
    </section>

    <!-- شريط ونموذج تحديد الفترات -->
    <section class="card mb-4">
        <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 10px; margin-bottom: 16px;">
            <h2 style="font-size: 1.1rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-sliders-h text-primary"></i> تحديد فترات ودورات الاحتساب
            </h2>
        </div>

        <form method="GET">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px;" class="mb-4">
                
                <!-- إعدادات الرواتب العادية -->
                <div style="background: var(--bg-secondary, #f8fafc); padding: 16px; border-radius: 8px; border: 1px solid var(--border-color, #e2e8f0);">
                    <h3 style="font-size: 0.95rem; margin: 0 0 12px 0; color: var(--primary); display: flex; align-items: center; gap: 6px;">
                        <i class="fas fa-calendar-alt"></i> إعدادات فترات الرواتب العادية
                    </h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>الأسبوع (من)</label>
                            <input type="date" name="regular_week_start" value="<?php echo htmlspecialchars($regular_week_start); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>الأسبوع (إلى)</label>
                            <input type="date" name="regular_week_end" value="<?php echo htmlspecialchars($regular_week_end); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>المدة المخصصة (من)</label>
                            <input type="date" name="regular_custom_start" value="<?php echo htmlspecialchars($regular_custom_start); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>المدة المخصصة (إلى)</label>
                            <input type="date" name="regular_custom_end" value="<?php echo htmlspecialchars($regular_custom_end); ?>" required>
                        </div>
                        <div class="form-group full-width">
                            <label>الشهر للرواتب الشهرية العادية</label>
                            <input type="month" name="regular_month" value="<?php echo htmlspecialchars($regular_month_value); ?>" required>
                        </div>
                    </div>
                </div>

                <!-- إعدادات الرواتب الثابتة -->
                <div style="background: var(--bg-secondary, #f8fafc); padding: 16px; border-radius: 8px; border: 1px solid var(--border-color, #e2e8f0);">
                    <h3 class="text-purple" style="font-size: 0.95rem; margin: 0 0 12px 0; display: flex; align-items: center; gap: 6px;">
                        <i class="fas fa-file-invoice-dollar"></i> إعدادات فترات الرواتب الثابتة
                    </h3>
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label>شهر احتساب الرواتب الثابتة</label>
                            <input type="month" name="fixed_month" value="<?php echo htmlspecialchars($fixed_month_value); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>دورة قبض الأسبوع (الربع)</label>
                            <select name="fixed_week_slot" required>
                                <option value="1" <?php echo $fixed_week_slot === 1 ? 'selected' : ''; ?>>الأولى</option>
                                <option value="2" <?php echo $fixed_week_slot === 2 ? 'selected' : ''; ?>>الثانية</option>
                                <option value="3" <?php echo $fixed_week_slot === 3 ? 'selected' : ''; ?>>الثالثة</option>
                                <option value="4" <?php echo $fixed_week_slot === 4 ? 'selected' : ''; ?>>الرابعة</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>دورة قبض المدة (النصف)</label>
                            <select name="fixed_custom_slot" required>
                                <option value="1" <?php echo $fixed_custom_slot === 1 ? 'selected' : ''; ?>>الأولى</option>
                                <option value="2" <?php echo $fixed_custom_slot === 2 ? 'selected' : ''; ?>>الثانية</option>
                            </select>
                        </div>
                        <div class="full-width" style="font-size: 0.8rem; color: var(--text-muted, #64748b); margin-top: 4px;">
                            <i class="fas fa-info-circle"></i> يتم تقسيم راتب الأسبوع الثابت بنسبة 25% والمدة بنسبة 50% من الراتب الشهري المحدد.
                        </div>
                    </div>
                </div>
            </div>

            <div style="display: flex; gap: 10px; justify-content: flex-start;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-calculator"></i> إعادة احتساب وتحديث الإجماليات
                </button>
            </div>
        </form>
    </section>

    <!-- جدول تفاصيل الرواتب العادية -->
    <section class="card mb-4">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span class="badge badge-info" style="font-size: 0.95rem; padding: 6px 14px;">
                    <i class="fas fa-user-clock"></i> إجماليات الرواتب العادية
                </span>
            </div>
            <div style="font-weight: 700;">
                المجموع: <span class="text-primary font-mono" style="font-size: 1.1rem;"><?php echo number_format($totals['regular']['total'], 2); ?> ج.م</span>
            </div>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="min-width: 160px;">نظام الصرف</th>
                        <th class="text-center" title="إجمالي عدد أيام الحضور الفعلية لكافة عمال هذا النظام مجتمعين خلال الفترة">
                            مجموع الحضور <small class="text-muted" style="display: block; font-size: 0.75rem;">(أيام كافة العمال)</small>
                        </th>
                        <th class="text-center" title="إجمالي عدد أيام الغياب المحتسبة لكافة عمال هذا النظام مجتمعين خلال الفترة">
                            مجموع الغياب <small class="text-muted" style="display: block; font-size: 0.75rem;">(أيام كافة العمال)</small>
                        </th>
                        <th class="text-end">الأساسي</th>
                        <th class="text-end">الأوفرتايم</th>
                        <th class="text-end">المكافآت</th>
                        <th class="text-end">الخصومات</th>
                        <th class="text-end">تأخير</th>
                        <th class="text-end">استئذان</th>
                        <th class="text-end" style="min-width: 120px;">الصافي</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <strong><i class="fas fa-calendar-alt text-primary"></i> قبض بالشهر</strong>
                            <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 2px;">
                                <i class="fas fa-users"></i> <?php echo (int)($totals['regular']['month']['employee_count'] ?? 0); ?> عامل مسجل
                            </div>
                        </td>
                        <td class="text-center" title="مجموع أيام حضور جميع عمال القبض الشهري في الفترة">
                            <span class="badge badge-secondary"><?php echo number_format($totals['regular']['month']['attendance_days'], 0); ?> يوم</span>
                        </td>
                        <td class="text-center" title="مجموع أيام غياب جميع عمال القبض الشهري في الفترة">
                            <span class="text-muted" style="font-weight: 600;"><?php echo number_format($totals['regular']['month']['absence_days'], 0); ?> يوم</span>
                        </td>
                        <td class="text-end font-mono"><?php echo number_format($totals['regular']['month']['basic'], 2); ?></td>
                        <td class="text-end font-mono text-success"><?php echo number_format($totals['regular']['month']['overtime'], 2); ?></td>
                        <td class="text-end font-mono text-success"><?php echo number_format($totals['regular']['month']['bonuses'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['regular']['month']['deductions'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['regular']['month']['late'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['regular']['month']['deduct_request'], 2); ?></td>
                        <td class="text-end font-mono"><strong class="text-primary"><?php echo number_format($totals['regular']['month']['net'], 2); ?></strong></td>
                    </tr>
                    <tr>
                        <td>
                            <strong><i class="fas fa-calendar-week text-warning"></i> قبض بالأسبوع</strong>
                            <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 2px;">
                                <i class="fas fa-users"></i> <?php echo (int)($totals['regular']['week']['employee_count'] ?? 0); ?> عامل مسجل
                            </div>
                        </td>
                        <td class="text-center" title="مجموع أيام حضور جميع عمال القبض الأسبوعي في الفترة">
                            <span class="badge badge-secondary"><?php echo number_format($totals['regular']['week']['attendance_days'], 0); ?> يوم</span>
                        </td>
                        <td class="text-center" title="مجموع أيام غياب جميع عمال القبض الأسبوعي في الفترة">
                            <span class="text-muted" style="font-weight: 600;"><?php echo number_format($totals['regular']['week']['absence_days'], 0); ?> يوم</span>
                        </td>
                        <td class="text-end font-mono"><?php echo number_format($totals['regular']['week']['basic'], 2); ?></td>
                        <td class="text-end font-mono text-success"><?php echo number_format($totals['regular']['week']['overtime'], 2); ?></td>
                        <td class="text-end font-mono text-success"><?php echo number_format($totals['regular']['week']['bonuses'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['regular']['week']['deductions'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['regular']['week']['late'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['regular']['week']['deduct_request'], 2); ?></td>
                        <td class="text-end font-mono"><strong class="text-primary"><?php echo number_format($totals['regular']['week']['net'], 2); ?></strong></td>
                    </tr>
                    <tr>
                        <td>
                            <strong><i class="fas fa-hourglass-half text-info"></i> قبض بالمدة</strong>
                            <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 2px;">
                                <i class="fas fa-users"></i> <?php echo (int)($totals['regular']['custom']['employee_count'] ?? 0); ?> عامل مسجل
                            </div>
                        </td>
                        <td class="text-center" title="مجموع أيام حضور جميع عمال القبض بالمدة في الفترة">
                            <span class="badge badge-secondary"><?php echo number_format($totals['regular']['custom']['attendance_days'], 0); ?> يوم</span>
                        </td>
                        <td class="text-center" title="مجموع أيام غياب جميع عمال القبض بالمدة في الفترة">
                            <span class="text-muted" style="font-weight: 600;"><?php echo number_format($totals['regular']['custom']['absence_days'], 0); ?> يوم</span>
                        </td>
                        <td class="text-end font-mono"><?php echo number_format($totals['regular']['custom']['basic'], 2); ?></td>
                        <td class="text-end font-mono text-success"><?php echo number_format($totals['regular']['custom']['overtime'], 2); ?></td>
                        <td class="text-end font-mono text-success"><?php echo number_format($totals['regular']['custom']['bonuses'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['regular']['custom']['deductions'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['regular']['custom']['late'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['regular']['custom']['deduct_request'], 2); ?></td>
                        <td class="text-end font-mono"><strong class="text-primary"><?php echo number_format($totals['regular']['custom']['net'], 2); ?></strong></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr style="background: rgba(59, 130, 246, 0.08); font-weight: 700;">
                        <td colspan="9" class="text-start" style="padding: 12px 16px;">إجمالي صافي الرواتب العادية المستحقة:</td>
                        <td class="text-end font-mono text-primary" style="font-size: 1.15rem; padding: 12px 16px;">
                            <?php echo number_format($totals['regular']['total'], 2); ?> ج.م
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div style="padding: 10px 16px; background: rgba(59, 130, 246, 0.05); border-top: 1px solid var(--border-color, #e2e8f0); font-size: 0.84rem; color: var(--text-secondary); display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-info-circle text-primary"></i>
            <span><strong>توضيح مهم:</strong> أرقام الحضور والغياب في هذا الجدول هي <strong>أرقام تجميعية تراكمية</strong> (أي مجموع أيام حضور وغياب <em>كافة العمال المسجلين</em> في هذا النظام خلال الفترة، وليست لأيام شهر واحد لعامل فردي).</span>
        </div>
    </section>

    <!-- جدول تفاصيل الرواتب الثابتة -->
    <section class="card mb-4">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span class="badge badge-purple" style="font-size: 0.95rem; padding: 6px 14px;">
                    <i class="fas fa-file-invoice-dollar"></i> إجماليات الرواتب الثابتة
                </span>
            </div>
            <div style="font-weight: 700;">
                المجموع: <span class="font-mono text-purple" style="font-size: 1.1rem;"><?php echo number_format($totals['fixed']['total'], 2); ?> ج.م</span>
            </div>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="min-width: 180px;">نظام الصرف</th>
                        <th class="text-end">الراتب الأساسي المعتمد</th>
                        <th class="text-end">المكافآت والبدلات</th>
                        <th class="text-end">الخصومات والاستقطاعات</th>
                        <th class="text-end" style="min-width: 120px;">الصافي المستحق</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <strong><i class="fas fa-calendar-alt text-primary"></i> قبض بالشهر</strong>
                        </td>
                        <td class="text-end font-mono"><?php echo number_format($totals['fixed']['month']['basic'], 2); ?></td>
                        <td class="text-end font-mono text-success"><?php echo number_format($totals['fixed']['month']['bonuses'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['fixed']['month']['deductions'], 2); ?></td>
                        <td class="text-end font-mono"><strong class="text-purple"><?php echo number_format($totals['fixed']['month']['net'], 2); ?></strong></td>
                    </tr>
                    <tr>
                        <td>
                            <strong><i class="fas fa-calendar-week text-warning"></i> قبض بالأسبوع</strong>
                            <span class="text-muted" style="font-size: 0.8rem;">(دورة: <?php echo htmlspecialchars($weekSlotLabels[$fixed_week_slot] ?? 'الأولى'); ?>)</span>
                        </td>
                        <td class="text-end font-mono"><?php echo number_format($totals['fixed']['week']['basic'], 2); ?></td>
                        <td class="text-end font-mono text-success"><?php echo number_format($totals['fixed']['week']['bonuses'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['fixed']['week']['deductions'], 2); ?></td>
                        <td class="text-end font-mono"><strong class="text-purple"><?php echo number_format($totals['fixed']['week']['net'], 2); ?></strong></td>
                    </tr>
                    <tr>
                        <td>
                            <strong><i class="fas fa-hourglass-half text-info"></i> قبض بالمدة</strong>
                            <span class="text-muted" style="font-size: 0.8rem;">(دورة: <?php echo htmlspecialchars($customSlotLabels[$fixed_custom_slot] ?? 'الأولى'); ?>)</span>
                        </td>
                        <td class="text-end font-mono"><?php echo number_format($totals['fixed']['custom']['basic'], 2); ?></td>
                        <td class="text-end font-mono text-success"><?php echo number_format($totals['fixed']['custom']['bonuses'], 2); ?></td>
                        <td class="text-end font-mono text-danger"><?php echo number_format($totals['fixed']['custom']['deductions'], 2); ?></td>
                        <td class="text-end font-mono"><strong class="text-purple"><?php echo number_format($totals['fixed']['custom']['net'], 2); ?></strong></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr style="background: rgba(139, 92, 246, 0.08); font-weight: 700;">
                        <td colspan="4" class="text-start" style="padding: 12px 16px;">إجمالي صافي الرواتب الثابتة المستحقة:</td>
                        <td class="text-end font-mono text-purple" style="font-size: 1.15rem; padding: 12px 16px;">
                            <?php echo number_format($totals['fixed']['total'], 2); ?> ج.م
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
