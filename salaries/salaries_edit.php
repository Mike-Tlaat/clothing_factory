<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if ($id <= 0) {
        header('Location: salaries_index.php');
        exit;
    }

    $stmt = $db->prepare("SELECT s.*, e.name, e.daily_salary, e.working_hours FROM salaries s JOIN employees e ON s.employee_id = e.id WHERE s.id = ?");
    $stmt->execute([$id]);
    $salary = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$salary) {
        header('Location: salaries_index.php');
        exit;
    }

    $month = date('Y-m', strtotime($salary['date']));
    $start_date = "$month-01";
    $end_date = date('Y-m-t', strtotime($start_date));

    $stmt = $db->prepare("SELECT COALESCE(SUM(a.late_hours), 0) as total_late_hours FROM attendance a WHERE a.employee_id = ? AND a.date BETWEEN ? AND ?");
    $stmt->execute([$salary['employee_id'], $start_date, $end_date]);
    $late_hours = (float)($stmt->fetch(PDO::FETCH_ASSOC)['total_late_hours'] ?? 0);
    $daily = (float)($salary['daily_salary'] ?: 100);
    $hours = (float)($salary['working_hours'] ?: 8);
    $hourly_rate = $hours > 0 ? ($daily / $hours) : 0;
    $late_deduction = $late_hours * $hourly_rate;

    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $date = trim($_POST['date'] ?? '');
        $basic_salary = floatval($_POST['basic_salary'] ?? 0);
        $overtime_salary = floatval($_POST['overtime_salary'] ?? 0);
        $net_salary = floatval($_POST['net_salary'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if (!$date) {
            $errors[] = 'التاريخ مطلوب.';
        }
        if ($basic_salary <= 0) {
            $errors[] = 'المرتب الأساسي يجب أن يكون أكبر من صفر.';
        }
        if ($net_salary <= 0) {
            $errors[] = 'الراتب الصافي يجب أن يكون أكبر من صفر.';
        }

        if (empty($errors)) {
            $stmt = $db->prepare("UPDATE salaries SET date = ?, basic_salary = ?, overtime_salary = ?, net_salary = ?, notes = ? WHERE id = ?");
            $stmt->execute([$date, $basic_salary, $overtime_salary, $net_salary, $notes, $id]);
            header("Location: salaries_index.php?month=$month");
            exit;
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في salaries_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء معالجة البيانات.';
}
?>

<main class="settings-container salary-edit-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-edit text-primary"></i> تعديل قيد الراتب</h1>
            <p class="subtitle">تعديل بيانات القيد المالي للموظف: <strong><?php echo htmlspecialchars($salary['name'] ?? '-'); ?></strong></p>
        </div>
        <div class="page-actions">
            <a href="salaries_index.php?month=<?php echo urlencode($month); ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع للرواتب
            </a>
        </div>
    </header>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <p class="mb-1"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <section class="card mb-4">
        <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <h2 style="font-size: 1.1rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-money-check-alt text-primary"></i> بيانات المسير المالي
            </h2>
        </div>

        <form method="POST" class="form-grid">
            <div class="form-group">
                <label for="date"><i class="fas fa-calendar-alt"></i> تاريخ الدفع / الاستحقاق <span class="text-danger">*</span></label>
                <input type="date" id="date" name="date" value="<?php echo htmlspecialchars($salary['date']); ?>" required>
            </div>

            <div class="form-group">
                <label for="basic_salary"><i class="fas fa-money-bill-wave"></i> المرتب الأساسي (ج.م) <span class="text-danger">*</span></label>
                <input type="number" id="basic_salary" name="basic_salary" step="0.01" min="0.01" value="<?php echo number_format((float)$salary['basic_salary'], 2, '.', ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="overtime_salary"><i class="fas fa-clock"></i> مرتب الأوفرتايم (ج.م) <span class="text-danger">*</span></label>
                <input type="number" id="overtime_salary" name="overtime_salary" step="0.01" min="0" value="<?php echo number_format((float)$salary['overtime_salary'], 2, '.', ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="net_salary"><i class="fas fa-wallet"></i> الصافي المستحق (ج.م) <span class="text-danger">*</span></label>
                <input type="number" id="net_salary" name="net_salary" step="0.01" min="0.01" value="<?php echo number_format((float)$salary['net_salary'], 2, '.', ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="late_hours"><i class="fas fa-hourglass-end"></i> ساعات التأخير المسجلة</label>
                <input type="number" id="late_hours" name="late_hours" step="0.01" value="<?php echo number_format($late_hours, 2, '.', ''); ?>" readonly style="background: var(--bg-secondary, #f8fafc);">
            </div>

            <div class="form-group">
                <label for="late_deduction"><i class="fas fa-minus-circle"></i> خصم التأخير المحسوب (ج.م)</label>
                <input type="number" id="late_deduction" name="late_deduction" step="0.01" value="<?php echo number_format($late_deduction, 2, '.', ''); ?>" readonly style="background: var(--bg-secondary, #f8fafc);">
            </div>

            <div class="form-group full-width">
                <label for="notes"><i class="fas fa-comment-alt"></i> ملاحظات</label>
                <textarea id="notes" name="notes" rows="2" placeholder="أي ملاحظات حول التعديل..."><?php echo htmlspecialchars($salary['notes'] ?? ''); ?></textarea>
            </div>

            <div class="form-actions full-width" style="display: flex; gap: 8px; justify-content: flex-start; margin-top: 8px;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> حفظ التعديلات
                </button>
                <a href="salaries_index.php?month=<?php echo urlencode($month); ?>" class="btn btn-secondary">
                    <i class="fas fa-times"></i> إلغاء
                </a>
            </div>
        </form>
    </section>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>