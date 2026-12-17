<?php
require_once __DIR__ . '/../config.php';

try {
    $employee_id = $_POST['employee_id'] ?? '';
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';

    $employees = $db->query("SELECT e.id, e.name, e.daily_salary, e.overtime_hourly_rate, e.transport_amount
                             FROM employees e
                             WHERE e.is_deleted = 0 AND COALESCE(e.salary_type, 'regular') = 'regular'")->fetchAll(PDO::FETCH_ASSOC);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $employee_id && $start_date && $end_date) {
        header("Location: reports_view.php?employee_id=" . urlencode($employee_id) . "&start_date=" . urlencode($start_date) . "&end_date=" . urlencode($end_date));
        exit;
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في reports_index.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}

require_once __DIR__ . '/../header.php';
?>

<main>
    <?php if (isset($error)): ?>
        <p class="error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>
    <h1><i class="fas fa-file-alt"></i> تقرير العمال</h1>
    <div class="buttons" style="text-align: center; margin-bottom: 20px;">
        <a href="reports_print_all.php" class="btn btn-primary"><i class="fas fa-users"></i> طباعة الكل</a>
        <a href="reports_fixed_index.php" class="btn btn-primary" style="margin-right:8px;"><i class="fas fa-wallet"></i> تقارير الرواتب الثابتة</a>
    </div>
    <form method="GET" action="reports_view.php">
        <label for="search"><i class="fas fa-search"></i> بحث بالاسم</label>
        <input type="text" id="search" placeholder="اكتب اسم العامل" onkeyup="filterNames()">
        <label for="employee_id"><i class="fas fa-user"></i> اسم العامل</label>
        <select name="employee_id" id="employeeSelect" required>
            <option value="">اختر العامل</option>
            <?php foreach ($employees as $employee): ?>
                <option value="<?php echo htmlspecialchars($employee['id']); ?>" <?php if ($employee_id == $employee['id']) echo 'selected'; ?>>
                    <?php echo htmlspecialchars($employee['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <label for="start_date"><i class="fas fa-calendar"></i> من تاريخ</label>
        <input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date ?: date('Y-m-01')); ?>" required>
        <label for="end_date"><i class="fas fa-calendar"></i> إلى تاريخ</label>
        <input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date ?: date('Y-m-d')); ?>" required>
        <button type="submit" class="btn btn-primary"><i class="fas fa-eye"></i> عرض التقرير في صفحة منفصلة</button>
    </form>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/reports_index.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>