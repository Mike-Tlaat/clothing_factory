<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/salaries_common.php';

$errors = [];
$success = '';
$transactions = [];
$edit_transaction = null;

try {
    salaryEnsureTables($db);

    $employee_id = trim($_GET['id'] ?? '');
    if ($employee_id === '') {
        header('Location: salaries_regular.php');
        exit;
    }

    $start_date = $_GET['start_date'] ?? date('Y-m-01');
    $end_date = $_GET['end_date'] ?? date('Y-m-t', strtotime($start_date));
    $start_date = date('Y-m-d', strtotime($start_date));
    $end_date = date('Y-m-d', strtotime($end_date));
    if (strtotime($end_date) < strtotime($start_date)) $end_date = $start_date;

    $employeeStmt = $db->prepare("SELECT id, name, gender, daily_salary, overtime_hourly_rate, working_hours, employee_type, regular_payout_type, is_deleted FROM employees WHERE id = ?");
    $employeeStmt->execute([$employee_id]);
    $employee = $employeeStmt->fetch(PDO::FETCH_ASSOC);

    if (!$employee || intval($employee['is_deleted']) === 1) {
        header('Location: salaries_regular.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';

        if ($action === 'add_transaction' || $action === 'edit_transaction') {
            $type = trim($_POST['type'] ?? '');
            $amount = floatval($_POST['amount'] ?? 0);
            $date = trim($_POST['date'] ?? '');
            $notes = trim($_POST['notes'] ?? '');

            if (!in_array($type, ['bonus', 'deduction'], true)) $errors[] = 'نوع العملية غير صحيح.';
            if ($amount <= 0) $errors[] = 'المبلغ يجب أن يكون أكبر من صفر.';
            if ($date === '') $errors[] = 'التاريخ مطلوب.';

            if (empty($errors)) {
                if ($action === 'add_transaction') {
                    $stmt = $db->prepare("INSERT INTO salary_transactions (employee_id, type, amount, date, notes) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$employee_id, $type, $amount, $date, $notes]);
                    $success = 'تمت إضافة العملية بنجاح.';
                } else {
                    $edit_id = intval($_POST['edit_id'] ?? 0);
                    $stmt = $db->prepare("UPDATE salary_transactions SET type = ?, amount = ?, date = ?, notes = ? WHERE id = ? AND employee_id = ?");
                    $stmt->execute([$type, $amount, $date, $notes, $edit_id, $employee_id]);
                    $success = 'تم تعديل العملية بنجاح.';
                }
            }
        }

        if ($action === 'delete_transaction') {
            $delete_id = intval($_POST['delete_transaction_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM salary_transactions WHERE id = ? AND employee_id = ?");
            $stmt->execute([$delete_id, $employee_id]);
            $success = 'تم حذف العملية بنجاح.';
        }
    }

    $transactionsStmt = $db->prepare("SELECT * FROM salary_transactions WHERE employee_id = ? AND date BETWEEN ? AND ? ORDER BY date DESC");
    $transactionsStmt->execute([$employee_id, $start_date, $end_date]);
    $transactions = $transactionsStmt->fetchAll(PDO::FETCH_ASSOC);

    if (isset($_GET['edit_transaction_id'])) {
        $editStmt = $db->prepare("SELECT * FROM salary_transactions WHERE id = ? AND employee_id = ?");
        $editStmt->execute([intval($_GET['edit_transaction_id']), $employee_id]);
        $edit_transaction = $editStmt->fetch(PDO::FETCH_ASSOC);
    }

    $hasDeductionRequests = salaryTableExists($db, 'deduction_requests');
    $deductionSelect = $hasDeductionRequests ? "COALESCE(SUM(COALESCE(dr.day_deducted_hours, 0)), 0)" : "0";
    $deductionJoin = $hasDeductionRequests ? "LEFT JOIN (
                                SELECT employee_id, date, SUM(deducted_hours) as day_deducted_hours
                                FROM deduction_requests
                                GROUP BY employee_id, date
                            ) dr ON a.employee_id = dr.employee_id
                                 AND DATE(a.date) = DATE(dr.date)
                                 AND COALESCE(a.attendance_type, 'present') <> 'paid_leave'" : "";

    $stmt = $db->prepare("SELECT e.daily_salary, e.overtime_hourly_rate, e.working_hours, e.employee_type,
                                 COUNT(DISTINCT DATE(a.date)) as attendance_days,
                                 COUNT(DISTINCT CASE WHEN COALESCE(a.attendance_type, 'present') = 'paid_leave' THEN DATE(a.date) END) as paid_leave_days,
                                 COALESCE(SUM(CASE WHEN COALESCE(a.attendance_type, 'present') = 'paid_leave' THEN 0 ELSE a.overtime_hours END), 0) as total_overtime,
                                 COALESCE(SUM(CASE WHEN COALESCE(a.attendance_type, 'present') = 'paid_leave' THEN 0 ELSE a.late_hours END), 0) as total_late_hours,
                                 {$deductionSelect} as total_deducted_hours
                          FROM employees e
                          LEFT JOIN attendance a ON e.id = a.employee_id AND a.date BETWEEN ? AND ?
                          {$deductionJoin}
                          WHERE e.id = ?
                          GROUP BY e.id");
    $stmt->execute([$start_date . ' 00:00:00', $end_date . ' 23:59:59', $employee_id]);
    $calc = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $total_bonuses = array_sum(array_column(array_filter($transactions, fn($t) => $t['type'] === 'bonus'), 'amount'));
    $total_deductions = array_sum(array_column(array_filter($transactions, fn($t) => $t['type'] === 'deduction'), 'amount'));

    $daily_salary = floatval($calc['daily_salary'] ?? 100);
    $working_hours = floatval($calc['working_hours'] ?? 8);
    $hourly_rate = $working_hours > 0 ? ($daily_salary / $working_hours) : 0;
    $basic_salary = $daily_salary * floatval($calc['attendance_days'] ?? 0);
    $overtime_salary = ($calc['employee_type'] ?? 'regular') === 'production' ? 0 : (floatval($calc['total_overtime'] ?? 0) * floatval($calc['overtime_hourly_rate'] ?? 10));
    $late_deduction = floatval($calc['total_late_hours'] ?? 0) * $hourly_rate;
    $deduction_request_deduction = floatval($calc['total_deducted_hours'] ?? 0) * $hourly_rate;
    $total_all_deductions = $total_deductions + $late_deduction + $deduction_request_deduction;
    $net_salary = $basic_salary + $overtime_salary + $total_bonuses - $total_all_deductions;
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ salaries_regular_view.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء تحميل تفاصيل الراتب.';
}
?>

<main class="settings-container salary-regular-view-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1>
                <i class="fas fa-file-invoice-dollar text-primary"></i> 
                تفاصيل راتب: <?php echo htmlspecialchars($employee['name'] ?? '-'); ?>
            </h1>
            <p class="subtitle">
                كود العامل: #<?php echo htmlspecialchars($employee['id']); ?> | 
                النوع: <?php echo ($employee['gender'] ?? 'male') === 'female' ? 'أنثى' : 'ذكر'; ?> | 
                الأجر اليومي: <?php echo number_format($daily_salary, 2); ?> ج.م | 
                ساعات العمل: <?php echo number_format($working_hours, 1); ?> ساعة
            </p>
        </div>
        <div class="page-actions">
            <a class="btn btn-secondary" href="salaries_regular.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>">
                <i class="fas fa-arrow-right"></i> رجوع للرواتب العادية
            </a>
            <a class="btn btn-primary" href="javascript:window.print();">
                <i class="fas fa-print"></i> طباعة كشف الموظف
            </a>
        </div>
    </header>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div><?php echo htmlspecialchars($errors[0]); ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success mb-4">
            <i class="fas fa-check-circle"></i>
            <div><?php echo htmlspecialchars($success); ?></div>
        </div>
    <?php endif; ?>

    <!-- شريط تحديد فترة الحساب -->
    <section class="card toolbar-card mb-4">
        <form method="GET" class="filter-form-inline">
            <input type="hidden" name="id" value="<?php echo htmlspecialchars($employee_id ?? ''); ?>">
            <div class="filter-group">
                <label><i class="fas fa-calendar-alt"></i> من تاريخ</label>
                <input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" required>
            </div>
            <div class="filter-group">
                <label><i class="fas fa-calendar-check"></i> إلى تاريخ</label>
                <input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" required>
            </div>
            <div class="filter-actions" style="align-self: flex-end;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-sync-alt"></i> تحديث الحساب
                </button>
            </div>
        </form>
    </section>

    <!-- بطاقات مؤشرات ومفردات الراتب -->
    <section class="stats-grid mb-4">
        <div class="stat-card highlight">
            <div class="stat-icon success">
                <i class="fas fa-money-check-alt"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">صافي الراتب المستحق</span>
                <span class="stat-value text-success"><?php echo number_format($net_salary, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint"><i class="fas fa-check"></i> الصافي بعد كافة الإضافات والخصومات</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="fas fa-calendar-check"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">الراتب الأساسي للأيام</span>
                <span class="stat-value text-primary"><?php echo number_format($basic_salary, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint">
                    <?php echo number_format(floatval($calc['attendance_days'] ?? 0), 0); ?> يوم عمل
                    <?php if (floatval($calc['paid_leave_days'] ?? 0) > 0): ?>
                        (منها <?php echo number_format(floatval($calc['paid_leave_days'] ?? 0), 0); ?> إجازة)
                    <?php endif; ?>
                </span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">الأوفرتايم والمكافآت</span>
                <span class="stat-value text-success">+<?php echo number_format($overtime_salary + $total_bonuses, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint">إضافي: <?php echo number_format($overtime_salary, 2); ?> | حوافز: <?php echo number_format($total_bonuses, 2); ?></span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon danger">
                <i class="fas fa-cut"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي الاستقطاعات</span>
                <span class="stat-value text-danger">-<?php echo number_format($total_all_deductions, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint">تأخير: <?php echo number_format($late_deduction, 2); ?> | استئذان: <?php echo number_format($deduction_request_deduction, 2); ?> | خصم: <?php echo number_format($total_deductions, 2); ?></span>
            </div>
        </div>
    </section>

    <!-- شبكة النماذج والسجل -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px;" class="mb-4">
        
        <!-- بطاقة إضافة / تعديل مكافأة أو خصم -->
        <section class="card">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
                <h2 style="font-size: 1.1rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas <?php echo $edit_transaction ? 'fa-edit text-warning' : 'fa-plus-circle text-primary'; ?>"></i>
                    <?php echo $edit_transaction ? 'تعديل حركة مالية' : 'إضافة مكافأة أو خصم إداري'; ?>
                </h2>
                <p class="text-muted" style="font-size: 0.85rem; margin: 4px 0 0 0;">
                    تسجيل الحوافز الإضافية أو الخصومات اليدوية لهذا العامل
                </p>
            </div>

            <form method="POST" class="form-grid">
                <input type="hidden" name="action" value="<?php echo $edit_transaction ? 'edit_transaction' : 'add_transaction'; ?>">
                <?php if ($edit_transaction): ?>
                    <input type="hidden" name="edit_id" value="<?php echo intval($edit_transaction['id']); ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label><i class="fas fa-tag"></i> نوع العملية <span class="text-danger">*</span></label>
                    <select name="type" required>
                        <option value="bonus" <?php echo $edit_transaction && $edit_transaction['type'] === 'bonus' ? 'selected' : ''; ?>>مكافأة / حافز (+)</option>
                        <option value="deduction" <?php echo $edit_transaction && $edit_transaction['type'] === 'deduction' ? 'selected' : ''; ?>>خصم إداري (-)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-coins"></i> المبلغ (ج.م) <span class="text-danger">*</span></label>
                    <input type="number" name="amount" min="0.01" step="0.01" required value="<?php echo $edit_transaction ? htmlspecialchars($edit_transaction['amount']) : ''; ?>" placeholder="0.00">
                </div>

                <div class="form-group full-width">
                    <label><i class="fas fa-calendar-day"></i> التاريخ <span class="text-danger">*</span></label>
                    <input type="date" name="date" required value="<?php echo $edit_transaction ? htmlspecialchars($edit_transaction['date']) : date('Y-m-d'); ?>">
                </div>

                <div class="form-group full-width">
                    <label><i class="fas fa-comment-alt"></i> البيان والملاحظات</label>
                    <textarea name="notes" rows="2" placeholder="اكتب سبب المكافأة أو سبب الخصم..."><?php echo $edit_transaction ? htmlspecialchars($edit_transaction['notes']) : ''; ?></textarea>
                </div>

                <div class="form-actions full-width" style="display: flex; gap: 8px; justify-content: flex-start; margin-top: 8px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> <?php echo $edit_transaction ? 'حفظ التعديلات' : 'تسجيل العملية'; ?>
                    </button>
                    <?php if ($edit_transaction): ?>
                        <a class="btn btn-secondary" href="salaries_regular_view.php?id=<?php echo urlencode($employee_id); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>">
                            إلغاء التعديل
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <!-- بطاقة سجل العمليات للفترة -->
        <section class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
                <h2 style="font-size: 1.1rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-history text-primary"></i> سجل العمليات بالفترة
                </h2>
                <span class="badge badge-secondary"><?php echo count($transactions); ?> حركة مسجلة</span>
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>النوع</th>
                            <th class="text-end">المبلغ</th>
                            <th>التاريخ</th>
                            <th>البيان والملاحظات</th>
                            <th class="text-center" style="width: 100px;">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($transactions)): foreach ($transactions as $transaction): ?>
                            <tr>
                                <td>
                                    <?php if ($transaction['type'] === 'bonus'): ?>
                                        <span class="badge badge-success"><i class="fas fa-plus"></i> مكافأة</span>
                                    <?php else: ?>
                                        <?php if (!empty($transaction['source_table']) && $transaction['source_table'] === 'employee_advances'): ?>
                                            <span class="badge badge-warning" title="مستقطع من سُلفة العامل"><i class="fas fa-hand-holding-usd"></i> خصم سُلفة</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger"><i class="fas fa-minus"></i> خصم</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end font-mono font-bold <?php echo $transaction['type'] === 'bonus' ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo ($transaction['type'] === 'bonus' ? '+' : '-') . number_format(floatval($transaction['amount']), 2); ?>
                                </td>
                                <td><?php echo htmlspecialchars($transaction['date']); ?></td>
                                <td><small class="text-muted"><?php echo htmlspecialchars($transaction['notes'] ?: '-'); ?></small></td>
                                <td class="text-center">
                                    <div style="display: flex; gap: 4px; justify-content: center;">
                                        <a class="btn btn-sm btn-outline-primary" href="salaries_regular_view.php?id=<?php echo urlencode($employee_id); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&edit_transaction_id=<?php echo intval($transaction['id']); ?>" title="تعديل">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من حذف هذه الحركة؟');">
                                            <input type="hidden" name="action" value="delete_transaction">
                                            <input type="hidden" name="delete_transaction_id" value="<?php echo intval($transaction['id']); ?>">
                                            <button class="btn btn-sm btn-danger" type="submit" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-4 text-muted">
                                    <i class="fas fa-info-circle"></i> لا توجد مكافآت أو خصومات مسجلة في هذه الفترة
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>