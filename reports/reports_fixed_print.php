<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../salaries/salaries_common.php';

try {
    salaryEnsureTables($db);

    $employee_id = $_GET['employee_id'] ?? '';
    $salary_month = $_GET['salary_month'] ?? date('Y-m');
    $payout_type = $_GET['payout_type'] ?? 'month';
    $cycle_no = intval($_GET['cycle_no'] ?? 1);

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

    $factory_name = getFactoryName();
    $factory_logo = getFactoryLogo();

    $report = null;
    $bonuses = [];
    $deductions = [];
    $cycle_breakdown = [];
    $is_paid = false;

    if ($employee_id) {
        $stmt = $db->prepare("SELECT e.name, e.gender, fse.fixed_salary_amount, fse.payout_type
                              FROM fixed_salary_employees fse
                              JOIN employees e ON e.id = fse.employee_id
                              WHERE fse.employee_id = ? AND fse.is_active = 1 AND e.is_deleted = 0");
        $stmt->execute([$employee_id]);
        $employeeInfo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$employeeInfo) {
            throw new Exception('لا توجد بيانات لموظف ثابت بهذا المعرف.');
        }
        if ($employeeInfo['payout_type'] !== $payout_type) {
            throw new Exception('الموظف لا يتبع فئة القبض المختارة.');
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
        $bonus_count = count($bonuses);
        $deduction_count = count($deductions);
        $net_salary = $base_per_cycle + $total_bonuses - $total_deductions;

        $paidStmt = $db->prepare("SELECT id FROM salary_payments
                                  WHERE employee_id = ? AND payroll_mode = 'fixed' AND payout_method = ?
                                    AND payment_month = ? AND fixed_cycle_no = ? LIMIT 1");
        $paidStmt->execute([$employee_id, $payout_type, $salary_month, $cycle_no]);
        $is_paid = (bool) $paidStmt->fetch(PDO::FETCH_ASSOC);

        $report = [
            'name' => $employeeInfo['name'],
            'fixed_salary_amount' => $fixed_salary_amount,
            'cycle_count' => $cycle_count,
            'cycle_no' => $cycle_no,
            'basic_salary' => $base_per_cycle,
            'total_bonuses' => $total_bonuses,
            'total_deductions' => $total_deductions,
            'bonus_count' => $bonus_count,
            'deduction_count' => $deduction_count,
            'net_salary' => $net_salary,
        ];
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في reports_fixed_print.php (month-cycle): " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}

function fixed_print_format_number($value) {
    if (floor($value) == $value) return number_format($value, 0);
    return rtrim(rtrim(number_format($value, 2), '0'), '.');
}

function fixed_print_payout_label($type) {
    if ($type === 'month') return 'بالشهر';
    if ($type === 'week') return 'بالأسبوع';
    return 'بالمدة';
}
?>

<main class="settings-container print-portrait" style="max-width: 900px; margin: 0 auto; padding: 20px 14px;">
    <?php if (isset($error)): ?>
        <div class="alert alert-danger no-print"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></div>
    <?php elseif (!empty($report)): ?>
        <div class="no-print" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; gap: 10px; flex-wrap: wrap;">
            <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> طباعة التقرير</button>
            <a href="reports_fixed_index.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> رجوع للرواتب الثابتة</a>
        </div>

        <div class="card p-3" style="background:#fff; border:1px solid #cbd5e1;">
            <?php
            $metaItems = [
                '<i class="fas fa-user"></i> الموظف: <strong>' . htmlspecialchars($report['name']) . '</strong>',
                '<i class="fas fa-calendar-alt"></i> شهر: <strong>' . htmlspecialchars($salary_month) . '</strong>',
                '<i class="fas fa-sync-alt"></i> دورة الصرف: <strong>المرة ' . intval($report['cycle_no']) . ' من ' . intval($report['cycle_count']) . ' (' . fixed_print_payout_label($payout_type) . ')</strong>',
                '<i class="fas fa-info-circle"></i> الحالة: <strong>' . ($is_paid ? 'تم الصرف مسبقاً' : 'لم يتم الصرف بعد') . '</strong>'
            ];
            renderPrintDocumentHeader("تقرير الرواتب الثابتة للموظف", $metaItems, "", [
                'icon' => 'fa-wallet'
            ]);
            ?>

            <h3 style="margin: 12px 0 6px;"><i class="fas fa-calculator text-primary"></i> بيانات الراتب الأساسي والدورة</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="font-mono">الثابت الشهري</th>
                        <th class="font-mono">مرات القبض/شهر</th>
                        <th class="font-mono">أساسي هذه المرة</th>
                        <th class="font-mono">إجمالي المكافآت</th>
                        <th class="font-mono">إجمالي الخصومات</th>
                        <th class="font-mono">صافي هذه المرة</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="font-mono" style="font-weight:700;"><?php echo fixed_print_format_number($report['fixed_salary_amount']); ?> ج.م</td>
                        <td class="font-mono" style="text-align:center;"><?php echo intval($report['cycle_count']); ?></td>
                        <td class="font-mono" style="font-weight:700;"><?php echo fixed_print_format_number($report['basic_salary']); ?> ج.م</td>
                        <td class="font-mono" style="color:#16a34a; font-weight:700;"><?php echo fixed_print_format_number($report['total_bonuses']); ?> ج.م</td>
                        <td class="font-mono" style="color:#dc2626; font-weight:700;"><?php echo fixed_print_format_number($report['total_deductions']); ?> ج.م</td>
                        <td class="font-mono" style="font-weight:800; font-size:1.05rem;"><?php echo fixed_print_format_number($report['net_salary']); ?> ج.م</td>
                    </tr>
                </tbody>
            </table>

            <?php if (!empty($bonuses)): ?>
                <h3 style="margin: 14px 0 6px;"><i class="fas fa-plus-circle text-success"></i> سجل مكافآت الدورة</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 130px;">التاريخ</th>
                            <th style="width: 140px;" class="font-mono">المبلغ</th>
                            <th>الملاحظات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bonuses as $b): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($b['date']); ?></td>
                                <td class="font-mono" style="color:#16a34a; font-weight:700;"><?php echo fixed_print_format_number($b['amount']); ?> ج.م</td>
                                <td><?php echo htmlspecialchars($b['notes'] ?: '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php if (!empty($deductions)): ?>
                <h3 style="margin: 14px 0 6px;"><i class="fas fa-minus-circle text-danger"></i> سجل خصومات الدورة</h3>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 130px;">التاريخ</th>
                            <th style="width: 140px;" class="font-mono">المبلغ</th>
                            <th>الملاحظات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deductions as $d): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($d['date']); ?></td>
                                <td class="font-mono" style="color:#dc2626; font-weight:700;"><?php echo fixed_print_format_number($d['amount']); ?> ج.م</td>
                                <td><?php echo htmlspecialchars($d['notes'] ?: '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <div class="print-section" style="margin-top: 14px; break-inside: avoid;">
                <div class="net-salary" role="status" aria-label="صافي مستحق الصرف">
                    <span><i class="fas fa-wallet" aria-hidden="true"></i> صافي مستحق الصرف النهائي لهذه الدورة:</span>
                    <div>
                        <span class="amount font-mono" style="font-size: 1.3rem;"><?php echo fixed_print_format_number($report['net_salary']); ?></span>
                        <span style="margin-right: 4px;">جنيه مصري</span>
                    </div>
                </div>
            </div>

            <div style="margin-top: 24px; display: flex; justify-content: space-between; font-size: 8.5pt; color: #475569; border-top: 1px dashed #94a3b8; padding-top: 10px; break-inside: avoid;">
                <div>توقيع الموظف / المستلم: ___________________</div>
                <div>توقيع الحسابات / الإدارة: ___________________</div>
            </div>
        </div>
    <?php else: ?>
        <div class="alert alert-info"><i class="fas fa-info-circle"></i> لا توجد بيانات متاحة لهذا الموظف.</div>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; return; ?>

try {
    salaryEnsureTables($db);

    $employee_id = $_GET['employee_id'] ?? '';
    $start_date = $_GET['start_date'] ?? '';
    $end_date = $_GET['end_date'] ?? '';
    $payout_type = $_GET['payout_type'] ?? 'month';

    if (!in_array($payout_type, ['month', 'week', 'custom'], true)) {
        $payout_type = 'month';
    }

    $factory_name = getFactoryName();
    $factory_logo = getFactoryLogo();

    $report = null;
    $bonuses = [];
    $deductions = [];

    if ($employee_id && $start_date && $end_date) {
        $stmt = $db->prepare("SELECT e.name, e.gender, fse.fixed_salary_amount, fse.payout_type, fse.notes
                              FROM fixed_salary_employees fse
                              JOIN employees e ON e.id = fse.employee_id
                              WHERE fse.employee_id = ? AND fse.is_active = 1 AND e.is_deleted = 0");
        $stmt->execute([$employee_id]);
        $employeeInfo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$employeeInfo) {
            throw new Exception('لا توجد بيانات لموظف ثابت بهذا المعرف.');
        }

        if ($employeeInfo['payout_type'] !== $payout_type) {
            throw new Exception('الموظف لا يتبع فئة القبض المختارة.');
        }

        $stmt = $db->prepare("SELECT type, cycle_no, amount, date, notes
                              FROM fixed_salary_transactions
                              WHERE employee_id = ? AND date BETWEEN ? AND ?
                              ORDER BY date DESC");
        $stmt->execute([$employee_id, $start_date, $end_date]);
        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $bonuses = array_filter($transactions, fn($t) => $t['type'] === 'bonus');
        $deductions = array_filter($transactions, fn($t) => $t['type'] === 'deduction');

        $fixed_salary_amount = floatval($employeeInfo['fixed_salary_amount'] ?? 0);
        $months_count = salaryMonthsBetweenInclusive($start_date, $end_date);
        $cycle_count = salaryPayoutCycleCount($payout_type);
        $units = $months_count;

        $basic_salary = $fixed_salary_amount * $units;
        $total_bonuses = array_sum(array_column($bonuses, 'amount'));
        $total_deductions = array_sum(array_column($deductions, 'amount'));
        $net_salary = $basic_salary + $total_bonuses - $total_deductions;

        $base_per_cycle = $cycle_count > 0 ? (($fixed_salary_amount / $cycle_count) * $months_count) : 0;
        $cycle_breakdown = [];
        for ($i = 1; $i <= $cycle_count; $i++) {
            $cycle_bonuses = array_sum(array_column(array_filter($bonuses, fn($t) => intval($t['cycle_no'] ?? 1) === $i), 'amount'));
            $cycle_deductions = array_sum(array_column(array_filter($deductions, fn($t) => intval($t['cycle_no'] ?? 1) === $i), 'amount'));
            $cycle_breakdown[$i] = [
                'base' => $base_per_cycle,
                'bonuses' => $cycle_bonuses,
                'deductions' => $cycle_deductions,
                'net' => $base_per_cycle + $cycle_bonuses - $cycle_deductions
            ];
        }

        $report = [
            'name' => $employeeInfo['name'],
            'gender' => $employeeInfo['gender'],
            'fixed_salary_amount' => $fixed_salary_amount,
            'payout_type' => $payout_type,
            'units' => $units,
            'cycle_count' => $cycle_count,
            'basic_salary' => $basic_salary,
            'total_bonuses' => $total_bonuses,
            'total_deductions' => $total_deductions,
            'net_salary' => $net_salary,
            'notes' => $employeeInfo['notes'] ?? ''
        ];
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في reports_fixed_print.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}

function format_number($value) {
    if (floor($value) == $value) return number_format($value, 0);
    return rtrim(rtrim(number_format($value, 2), '0'), '.');
}

function payout_label($type) {
    if ($type === 'month') return 'بالشهر';
    if ($type === 'week') return 'بالأسبوع';
    return 'بالمدة';
}
?>

<main>
    <?php if (isset($error)): ?>
        <p class="error"><?php echo htmlspecialchars($error); ?></p>
    <?php elseif (!empty($report)): ?>
        <img src="<?php echo htmlspecialchars($factory_logo); ?>" class="print-logo" alt="شعار المصنع">
        <h1><?php echo htmlspecialchars($factory_name); ?></h1>
        <h2>تقرير الرواتب الثابتة - <?php echo htmlspecialchars($report['name']); ?> (<?php echo payout_label($report['payout_type']); ?>)</h2>
        <p style="text-align:center;">الفترة: من <?php echo htmlspecialchars($start_date); ?> إلى <?php echo htmlspecialchars($end_date); ?></p>

        <h3>ملخص الراتب</h3>
        <table>
            <tr><th>قيمة الثابت (شهري)</th><th>عدد الشهور</th><th>مرات القبض/شهر</th><th>الأساسي</th><th>المكافآت</th><th>الخصومات</th></tr>
            <tr>
                <td><?php echo format_number($report['fixed_salary_amount']); ?></td>
                <td><?php echo format_number($report['units']); ?></td>
                <td><?php echo format_number($report['cycle_count']); ?></td>
                <td><?php echo format_number($report['basic_salary']); ?></td>
                <td><?php echo format_number($report['total_bonuses']); ?></td>
                <td><?php echo format_number($report['total_deductions']); ?></td>
            </tr>
        </table>

        <h3>تقسيم تلقائي حسب مرات القبض</h3>
        <table>
            <tr><th>المرة</th><th>أساسي المرة</th><th>مكافآت المرة</th><th>خصومات المرة</th><th>صافي المرة</th></tr>
            <?php foreach (($cycle_breakdown ?? []) as $cycleNo => $cycleData): ?>
                <tr>
                    <td><?php echo $cycleNo; ?></td>
                    <td><?php echo format_number($cycleData['base']); ?></td>
                    <td><?php echo format_number($cycleData['bonuses']); ?></td>
                    <td><?php echo format_number($cycleData['deductions']); ?></td>
                    <td><?php echo format_number($cycleData['net']); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>

        <h3>سجل المكافآت</h3>
        <table>
            <tr><th>المرة</th><th>التاريخ</th><th>المبلغ</th><th>ملاحظات</th></tr>
            <?php if (!empty($bonuses)): foreach ($bonuses as $b): ?>
                <tr><td><?php echo intval($b['cycle_no'] ?? 1); ?></td><td><?php echo htmlspecialchars($b['date']); ?></td><td><?php echo format_number($b['amount']); ?></td><td><?php echo htmlspecialchars($b['notes'] ?: '-'); ?></td></tr>
            <?php endforeach; else: ?>
                <tr><td colspan="4">لا توجد مكافآت</td></tr>
            <?php endif; ?>
        </table>

        <h3>سجل الخصومات</h3>
        <table>
            <tr><th>المرة</th><th>التاريخ</th><th>المبلغ</th><th>ملاحظات</th></tr>
            <?php if (!empty($deductions)): foreach ($deductions as $d): ?>
                <tr><td><?php echo intval($d['cycle_no'] ?? 1); ?></td><td><?php echo htmlspecialchars($d['date']); ?></td><td><?php echo format_number($d['amount']); ?></td><td><?php echo htmlspecialchars($d['notes'] ?: '-'); ?></td></tr>
            <?php endforeach; else: ?>
                <tr><td colspan="4">لا توجد خصومات</td></tr>
            <?php endif; ?>
        </table>

        <div class="net">صافي الراتب النهائي: <?php echo format_number($report['net_salary']); ?> جنيه</div>

        <div class="no-print" style="text-align:center; margin-top:16px;">
            <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> طباعة</button>
        </div>
    <?php else: ?>
        <p class="error">لا توجد بيانات للطباعة</p>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>