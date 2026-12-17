<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../salaries/salaries_common.php';

try {
    salaryEnsureTables($db);

    $payout_type = $_POST['payout_type'] ?? 'month';
    $salary_month = $_POST['salary_month'] ?? date('Y-m');
    $cycle_no = intval($_POST['cycle_no'] ?? 1);
    $employee_ids = $_POST['employee_ids'] ?? [];

    if (!in_array($payout_type, ['month', 'week', 'custom'], true)) {
        $payout_type = 'month';
    }
    if (!preg_match('/^\d{4}-\d{2}$/', $salary_month)) {
        $salary_month = date('Y-m');
    }

    $cycle_count = salaryPayoutCycleCount($payout_type);
    if ($cycle_no < 1 || $cycle_no > $cycle_count) {
        $cycle_no = 1;
    }

    $month_start = $salary_month . '-01';
    $month_end = date('Y-m-t', strtotime($month_start));

    $factory_name = getFactoryName();
    $factory_logo = getFactoryLogo();

    $employees = $db->query("SELECT e.id, e.name, e.gender, fse.payout_type
                             FROM fixed_salary_employees fse
                             JOIN employees e ON e.id = fse.employee_id
                             WHERE e.is_deleted = 0 AND fse.is_active = 1
                             ORDER BY e.name")->fetchAll(PDO::FETCH_ASSOC);

    $reports = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($employee_ids)) {
        foreach ($employee_ids as $employee_id) {
            $stmt = $db->prepare("SELECT e.id, e.name, e.gender, fse.fixed_salary_amount, fse.payout_type
                                  FROM fixed_salary_employees fse
                                  JOIN employees e ON e.id = fse.employee_id
                                  WHERE e.id = ? AND e.is_deleted = 0 AND fse.is_active = 1");
            $stmt->execute([$employee_id]);
            $employeeInfo = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$employeeInfo || $employeeInfo['payout_type'] !== $payout_type) {
                continue;
            }

            $txStmt = $db->prepare("SELECT type, cycle_no, amount, date, notes
                                    FROM fixed_salary_transactions
                                    WHERE employee_id = ? AND cycle_no = ? AND date BETWEEN ? AND ?
                                    ORDER BY date DESC");
            $txStmt->execute([$employee_id, $cycle_no, $month_start, $month_end]);
            $transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);

            $bonuses = array_values(array_filter($transactions, fn($t) => $t['type'] === 'bonus'));
            $deductions = array_values(array_filter($transactions, fn($t) => $t['type'] === 'deduction'));

            $fixed_salary = floatval($employeeInfo['fixed_salary_amount'] ?? 0);
            $base_per_cycle = $cycle_count > 0 ? ($fixed_salary / $cycle_count) : $fixed_salary;
            $total_bonuses = array_sum(array_column($bonuses, 'amount'));
            $total_deductions = array_sum(array_column($deductions, 'amount'));
            $net = $base_per_cycle + $total_bonuses - $total_deductions;

            $paidStmt = $db->prepare("SELECT id FROM salary_payments
                                      WHERE employee_id = ? AND payroll_mode = 'fixed' AND payout_method = ?
                                        AND payment_month = ? AND fixed_cycle_no = ? LIMIT 1");
            $paidStmt->execute([$employee_id, $payout_type, $salary_month, $cycle_no]);
            $is_paid = (bool) $paidStmt->fetch(PDO::FETCH_ASSOC);

            $reports[] = [
                'employee' => $employeeInfo,
                'bonuses' => $bonuses,
                'deductions' => $deductions,
                'base' => $base_per_cycle,
                'bonus_count' => count($bonuses),
                'deduction_count' => count($deductions),
                'total_bonuses' => $total_bonuses,
                'total_deductions' => $total_deductions,
                'net' => $net,
                'is_paid' => $is_paid,
            ];
        }
    }

    function fpa_num($value) {
        if (floor($value) == $value) return number_format($value, 0);
        return rtrim(rtrim(number_format($value, 2), '0'), '.');
    }

    function fpa_label($type) {
        if ($type === 'month') return 'بالشهر';
        if ($type === 'week') return 'بالأسبوع';
        return 'بالمدة';
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في reports_fixed_print_all.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main>
    <?php if (isset($error)): ?><p class="error"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

    <h1>طباعة الكل - الرواتب الثابتة</h1>

    <form method="POST" class="no-print">
        <div class="row">
            <div>
                <label>فئة القبض</label>
                <select name="payout_type" id="payout_type" required>
                    <option value="month" <?php echo ($payout_type ?? 'month') === 'month' ? 'selected' : ''; ?>>بالشهر</option>
                    <option value="week" <?php echo ($payout_type ?? '') === 'week' ? 'selected' : ''; ?>>بالأسبوع</option>
                    <option value="custom" <?php echo ($payout_type ?? '') === 'custom' ? 'selected' : ''; ?>>بالمدة</option>
                </select>
            </div>
            <div>
                <label>الشهر</label>
                <input type="month" name="salary_month" value="<?php echo htmlspecialchars($salary_month ?? date('Y-m')); ?>" required>
            </div>
        </div>

        <div class="row">
            <div>
                <label>المرة</label>
                <select name="cycle_no" id="cycle_no" required></select>
            </div>
            <div>
                <label>بحث بالاسم</label>
                <input type="text" id="search" placeholder="اكتب الاسم" onkeyup="filterNames()">
            </div>
        </div>

        <label>اختر الموظفين</label>
        <div class="employee-list" id="employeeList">
            <?php foreach ($employees as $emp): ?>
                <label class="emp-item" data-payout="<?php echo htmlspecialchars($emp['payout_type']); ?>">
                    <input type="checkbox" name="employee_ids[]" value="<?php echo htmlspecialchars($emp['id']); ?>" <?php echo in_array($emp['id'], $employee_ids ?? []) ? 'checked' : ''; ?>>
                    <?php echo htmlspecialchars($emp['name']); ?> - <?php echo ($emp['gender'] ?? 'male') === 'female' ? 'أنثى' : 'ذكر'; ?> - <?php echo fpa_label($emp['payout_type']); ?>
                </label><br>
            <?php endforeach; ?>
        </div>

        <button type="button" id="selectAllBtn">تحديد الكل الظاهر</button>
        <button type="submit">عرض/طباعة المحدد</button>
    </form>

    <?php if (!empty($reports)): ?>
        <div class="no-print" style="text-align:center; margin: 16px 0;">
            <button type="button" onclick="if(window.SaraTexPrint){ SaraTexPrint.executePrint('.print-batch-unit'); } else { window.print(); }" class="btn btn-primary" style="padding:10px 24px; font-weight:600; font-size:15px; cursor:pointer;">
                <i class="fas fa-print"></i> طباعة التقارير Duplex
            </button>
        </div>

        <?php foreach ($reports as $r): ?>
            <section class="print-report report-card print-batch-unit" style="margin-bottom: 24px;" data-unit-name="<?php echo htmlspecialchars($r['employee']['name']); ?>">
                <?php
                $meta = [
                    'الموظف' => $r['employee']['name'],
                    'فئة الصرف' => fpa_label($payout_type),
                    'الشهر' => $salary_month,
                    'المرة' => 'المرة ' . intval($cycle_no),
                    'حالة الصرف' => $r['is_paid'] ? 'تم القبض' : 'لم يتم القبض بعد'
                ];
                echo renderPrintDocumentHeader(
                    'مفردات مرتب موظف (راتب ثابت)',
                    $meta,
                    'تقرير استحقاق الراتب والبدلات والخصومات',
                    ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
                );
                ?>

                <div class="print-kpi-grid" style="margin-bottom: 16px;">
                    <div class="print-kpi-cell">
                        <span class="label">أساسي المرة</span>
                        <span class="val text-brand"><?php echo fpa_num($r['base']); ?> ج.م</span>
                    </div>
                    <div class="print-kpi-cell">
                        <span class="label">إجمالي المكافآت (+)</span>
                        <span class="val text-success"><?php echo fpa_num($r['total_bonuses']); ?> ج.م</span>
                    </div>
                    <div class="print-kpi-cell">
                        <span class="label">إجمالي الخصومات (-)</span>
                        <span class="val text-danger"><?php echo fpa_num($r['total_deductions']); ?> ج.م</span>
                    </div>
                    <div class="print-kpi-cell highlight">
                        <span class="label">صافي الاستحقاق النهائي</span>
                        <span class="val"><?php echo fpa_num($r['net']); ?> ج.م</span>
                    </div>
                </div>

                <?php if (!empty($r['bonuses'])): ?>
                    <h3 class="print-section-title" style="margin-top: 14px; font-size: 14px; border-bottom: 1px solid #ddd; padding-bottom: 4px;">تفاصيل المكافآت</h3>
                    <table class="print-clean-table">
                        <thead>
                            <tr>
                                <th style="width: 25%;">التاريخ</th>
                                <th style="width: 25%;">المبلغ</th>
                                <th>ملاحظات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($r['bonuses'] as $b): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($b['date']); ?></td>
                                    <td class="text-tabular" style="font-weight:600;"><?php echo fpa_num($b['amount']); ?></td>
                                    <td><?php echo htmlspecialchars($b['notes'] ?: '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <?php if (!empty($r['deductions'])): ?>
                    <h3 class="print-section-title" style="margin-top: 14px; font-size: 14px; border-bottom: 1px solid #ddd; padding-bottom: 4px;">تفاصيل الخصومات</h3>
                    <table class="print-clean-table">
                        <thead>
                            <tr>
                                <th style="width: 25%;">التاريخ</th>
                                <th style="width: 25%;">المبلغ</th>
                                <th>ملاحظات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($r['deductions'] as $d): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($d['date']); ?></td>
                                    <td class="text-tabular" style="font-weight:600;"><?php echo fpa_num($d['amount']); ?></td>
                                    <td><?php echo htmlspecialchars($d['notes'] ?: '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <div class="print-signatures-block" style="margin-top: 24px;">
                    <div class="print-sig-col">
                        <div class="sig-title">توقيع المستلم (الموظف)</div>
                        <div class="sig-line"></div>
                    </div>
                    <div class="print-sig-col">
                        <div class="sig-title">مسؤول الحسابات</div>
                        <div class="sig-line"></div>
                    </div>
                    <div class="print-sig-col">
                        <div class="sig-title">اعتماد الإدارة</div>
                        <div class="sig-line"></div>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</main>

<script>window.CYCLE_NO = <?php echo json_encode(intval($cycle_no ?? 1)); ?>;</script>
<script src="<?php echo $ASSET_BASE; ?>js/reports_fixed_print_all.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>