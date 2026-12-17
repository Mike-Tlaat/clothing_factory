<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../salaries/salaries_common.php';

try {
    salaryEnsureTables($db);

    $employee_id = $_POST['employee_id'] ?? '';
    $salary_month = $_POST['salary_month'] ?? date('Y-m');
    $payout_type = $_POST['payout_type'] ?? 'month';
    $cycle_no = intval($_POST['cycle_no'] ?? 1);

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

    $employees = $db->query("SELECT e.id, e.name, e.gender, fse.payout_type
                             FROM fixed_salary_employees fse
                             JOIN employees e ON e.id = fse.employee_id
                             WHERE e.is_deleted = 0 AND fse.is_active = 1
                             ORDER BY e.name")->fetchAll(PDO::FETCH_ASSOC);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $employee_id) {
        header("Location: reports_fixed_view.php?employee_id=" . urlencode($employee_id) . "&payout_type=" . urlencode($payout_type) . "&salary_month=" . urlencode($salary_month) . "&cycle_no=" . intval($cycle_no));
        exit;
    }

    function fixed_report_format_number($value) {
        if (floor($value) == $value) return number_format($value, 0);
        return rtrim(rtrim(number_format($value, 2), '0'), '.');
    }

    function fixed_report_payout_label($type) {
        if ($type === 'month') return 'بالشهر';
        if ($type === 'week') return 'بالأسبوع';
        return 'بالمدة';
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في reports_fixed_index.php (month-cycle): " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
require_once __DIR__ . '/../header.php';
?>

<div class="fixed-report">
<main>
    <?php if (isset($error)): ?><p class="error"><?php echo htmlspecialchars($error); ?></p><?php endif; ?>

    <h1>تقرير الرواتب الثابتة (وقت القبض)</h1>
    <div style="text-align:center; margin-bottom:12px;">
        <a href="reports_fixed_print_all.php" class="btn" style="width:auto; padding:10px 14px;">طباعة الكل للرواتب الثابتة</a>
    </div>
    <form method="GET" action="reports_fixed_view.php">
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
                <input type="text" id="search" placeholder="اكتب اسم الموظف" onkeyup="filterNames()">
            </div>
        </div>

        <label>اسم الموظف</label>
        <select name="employee_id" id="employeeSelect" required>
            <option value="">اختر الموظف</option>
            <?php foreach ($employees as $employee): ?>
                <option data-payout="<?php echo htmlspecialchars($employee['payout_type']); ?>" value="<?php echo htmlspecialchars($employee['id']); ?>" <?php echo ($employee_id ?? '') === $employee['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($employee['name']); ?> - <?php echo ($employee['gender'] ?? 'male') === 'female' ? 'أنثى' : 'ذكر'; ?> - <?php echo fixed_report_payout_label($employee['payout_type']); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">عرض التقرير في صفحة منفصلة</button>
    </form>

</main>
</div>

<script>
window.CYCLE_NO = <?php echo intval($cycle_no ?? 1); ?>;
</script>
<script src="<?php echo $ASSET_BASE; ?>assets/js/pages/reports_fixed_index.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
