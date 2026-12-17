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
        header('Location: salaries_fixed.php');
        exit;
    }

    $salary_month = $_GET['salary_month'] ?? date('Y-m');
    if (!preg_match('/^\d{4}-\d{2}$/', $salary_month)) {
        $salary_month = date('Y-m');
    }
    $month_start = $salary_month . '-01';
    $month_end = date('Y-m-t', strtotime($month_start));

    $employeeStmt = $db->prepare("SELECT id, name, gender, is_deleted FROM employees WHERE id = ?");
    $employeeStmt->execute([$employee_id]);
    $employee = $employeeStmt->fetch(PDO::FETCH_ASSOC);
    if (!$employee || intval($employee['is_deleted']) === 1) {
        header('Location: salaries_fixed.php');
        exit;
    }

    $fixedStmt = $db->prepare("SELECT * FROM fixed_salary_employees WHERE employee_id = ? AND is_active = 1");
    $fixedStmt->execute([$employee_id]);
    $fixed = $fixedStmt->fetch(PDO::FETCH_ASSOC);
    if (!$fixed) {
        header('Location: salaries_fixed.php');
        exit;
    }

    $payment_method = $fixed['payout_type'] ?? 'month';
    $cycle_count = salaryPayoutCycleCount($payment_method);
    $cycle_no = intval($_GET['cycle_no'] ?? 1);
    if ($cycle_no < 1 || $cycle_no > $cycle_count) {
        $cycle_no = 1;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';

        if ($action === 'add_transaction' || $action === 'edit_transaction') {
            $type = trim($_POST['type'] ?? '');
            $amount = floatval($_POST['amount'] ?? 0);
            $date = trim($_POST['date'] ?? '');
            $notes = trim($_POST['notes'] ?? '');
            $posted_cycle_no = intval($_POST['cycle_no'] ?? 1);
            $posted_month = trim($_POST['salary_month'] ?? $salary_month);

            if (!preg_match('/^\d{4}-\d{2}$/', $posted_month)) {
                $posted_month = $salary_month;
            }
            $pStart = $posted_month . '-01';
            $pEnd = date('Y-m-t', strtotime($pStart));

            if (!in_array($type, ['bonus', 'deduction'], true)) $errors[] = 'نوع العملية غير صحيح.';
            if ($amount <= 0) $errors[] = 'المبلغ يجب أن يكون أكبر من صفر.';
            if ($date === '') $errors[] = 'التاريخ مطلوب.';
            if ($posted_cycle_no < 1 || $posted_cycle_no > $cycle_count) $errors[] = 'رقم المرة غير صحيح.';
            if ($date < $pStart || $date > $pEnd) $errors[] = 'تاريخ العملية يجب أن يكون داخل الشهر المحدد.';

            if (empty($errors)) {
                if ($action === 'add_transaction') {
                    $stmt = $db->prepare("INSERT INTO fixed_salary_transactions (employee_id, type, cycle_no, amount, date, notes) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$employee_id, $type, $posted_cycle_no, $amount, $date, $notes]);
                    $success = 'تمت إضافة العملية بنجاح.';
                } else {
                    $edit_id = intval($_POST['edit_id'] ?? 0);
                    $stmt = $db->prepare("UPDATE fixed_salary_transactions SET type = ?, cycle_no = ?, amount = ?, date = ?, notes = ? WHERE id = ? AND employee_id = ?");
                    $stmt->execute([$type, $posted_cycle_no, $amount, $date, $notes, $edit_id, $employee_id]);
                    $success = 'تم تعديل العملية بنجاح.';
                }
            }

            $salary_month = $posted_month;
            $month_start = $salary_month . '-01';
            $month_end = date('Y-m-t', strtotime($month_start));
            $cycle_no = $posted_cycle_no;
        }

        if ($action === 'delete_transaction') {
            $delete_id = intval($_POST['delete_transaction_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM fixed_salary_transactions WHERE id = ? AND employee_id = ?");
            $stmt->execute([$delete_id, $employee_id]);
            $success = 'تم حذف العملية بنجاح.';
        }
    }

    $transactionsStmt = $db->prepare("SELECT * FROM fixed_salary_transactions
                                      WHERE employee_id = ? AND cycle_no = ? AND date BETWEEN ? AND ? ORDER BY date DESC");
    $transactionsStmt->execute([$employee_id, $cycle_no, $month_start, $month_end]);
    $transactions = $transactionsStmt->fetchAll(PDO::FETCH_ASSOC);

    if (isset($_GET['edit_transaction_id'])) {
        $editStmt = $db->prepare("SELECT * FROM fixed_salary_transactions WHERE id = ? AND employee_id = ?");
        $editStmt->execute([intval($_GET['edit_transaction_id']), $employee_id]);
        $edit_transaction = $editStmt->fetch(PDO::FETCH_ASSOC);
    }

    $total_bonuses = array_sum(array_column(array_filter($transactions, fn($t) => $t['type'] === 'bonus'), 'amount'));
    $total_deductions = array_sum(array_column(array_filter($transactions, fn($t) => $t['type'] === 'deduction'), 'amount'));
    $fixed_amount = floatval($fixed['fixed_salary_amount'] ?? 0);
    $basic_salary = $cycle_count > 0 ? ($fixed_amount / $cycle_count) : $fixed_amount;
    $net_salary = $basic_salary + $total_bonuses - $total_deductions;
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ salaries_fixed_view.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء تحميل تفاصيل الراتب الثابت.';
}

$payoutLabels = [
    'month' => 'شهري (مرة واحدة)',
    'week' => 'أسبوعي (4 مرات شهرياً)',
    'custom' => 'بالمدة (مرتان شهرياً)'
];
?>

<main class="settings-container salary-fixed-view-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1>
                <i class="fas fa-file-invoice-dollar text-primary"></i> 
                تفاصيل الراتب الثابت: <?php echo htmlspecialchars($employee['name'] ?? '-'); ?>
            </h1>
            <p class="subtitle">
                كود الموظف: #<?php echo htmlspecialchars($employee['id']); ?> | 
                نظام الصرف: <?php echo htmlspecialchars($payoutLabels[$payment_method] ?? $payment_method); ?> | 
                الراتب الأساسي الشهري: <?php echo number_format($fixed_amount, 2); ?> ج.م
            </p>
        </div>
        <div class="page-actions">
            <a class="btn btn-secondary" href="salaries_fixed.php">
                <i class="fas fa-arrow-right"></i> رجوع للرواتب الثابتة
            </a>
            <a class="btn btn-primary" href="javascript:window.print();">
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

    <?php if (!empty($success)): ?>
        <div class="alert alert-success mb-4">
            <i class="fas fa-check-circle"></i>
            <div><?php echo htmlspecialchars($success); ?></div>
        </div>
    <?php endif; ?>

    <!-- شريط تحديد شهر القبض والمرة -->
    <section class="card toolbar-card mb-4">
        <form method="GET" class="filter-form-inline">
            <input type="hidden" name="id" value="<?php echo htmlspecialchars($employee_id); ?>">
            <div class="filter-group">
                <label><i class="fas fa-calendar-alt"></i> الشهر المحاسبي</label>
                <input type="month" name="salary_month" value="<?php echo htmlspecialchars($salary_month); ?>" required>
            </div>

            <?php if ($cycle_count > 1): ?>
                <div class="filter-group">
                    <label><i class="fas fa-redo"></i> المرة / الدورة</label>
                    <select name="cycle_no" required>
                        <?php for ($i = 1; $i <= $cycle_count; $i++): ?>
                            <option value="<?php echo $i; ?>" <?php echo $cycle_no === $i ? 'selected' : ''; ?>>
                                المرة <?php echo $i; ?> من <?php echo $cycle_count; ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>
            <?php else: ?>
                <input type="hidden" name="cycle_no" value="1">
            <?php endif; ?>

            <div class="filter-actions" style="align-self: flex-end;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-sync-alt"></i> تحديث العرض
                </button>
            </div>
        </form>
    </section>

    <!-- مؤشرات مفردات الراتب للمرة الحالية -->
    <section class="stats-grid mb-4">
        <div class="stat-card highlight">
            <div class="stat-icon success">
                <i class="fas fa-wallet"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">صافي استحقاق المرة #<?php echo $cycle_no; ?></span>
                <span class="stat-value text-success"><?php echo number_format($net_salary, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint">شهر: <?php echo htmlspecialchars($salary_month); ?> (المرة <?php echo $cycle_no; ?> من <?php echo $cycle_count; ?>)</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="fas fa-coins"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">أساسي المرة</span>
                <span class="stat-value text-primary"><?php echo number_format($basic_salary, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint">من إجمالي شهري: <?php echo number_format($fixed_amount, 2); ?> ج.م</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon success">
                <i class="fas fa-gift"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">مكافآت المرة</span>
                <span class="stat-value text-success">+<?php echo number_format($total_bonuses, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint">حوافز مضافة لهذه المرة</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon danger">
                <i class="fas fa-cut"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">استقطاعات المرة</span>
                <span class="stat-value text-danger">-<?php echo number_format($total_deductions, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint">خصومات مستقطعة من هذه المرة</span>
            </div>
        </div>
    </section>

    <!-- شبكة النموذج وسجل الحركات -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px;" class="mb-4">
        
        <!-- بطاقة إضافة / تعديل الحركة -->
        <section class="card">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
                <h2 style="font-size: 1.1rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas <?php echo $edit_transaction ? 'fa-edit text-warning' : 'fa-plus-circle text-primary'; ?>"></i>
                    <?php echo $edit_transaction ? 'تعديل حركة مالية' : 'إضافة مكافأة أو خصم للموظف'; ?>
                </h2>
                <p class="text-muted" style="font-size: 0.85rem; margin: 4px 0 0 0;">
                    تسجيل الحركات المالية المخصصة لشهر <?php echo htmlspecialchars($salary_month); ?>
                </p>
            </div>

            <form method="POST" class="form-grid">
                <input type="hidden" name="action" value="<?php echo $edit_transaction ? 'edit_transaction' : 'add_transaction'; ?>">
                <input type="hidden" name="salary_month" value="<?php echo htmlspecialchars($salary_month); ?>">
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

                <?php if ($cycle_count > 1): ?>
                    <div class="form-group">
                        <label><i class="fas fa-redo"></i> ربط بالمرة رقم <span class="text-danger">*</span></label>
                        <select name="cycle_no" required>
                            <?php for ($i = 1; $i <= $cycle_count; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo intval($edit_transaction['cycle_no'] ?? $cycle_no) === $i ? 'selected' : ''; ?>>
                                    المرة <?php echo $i; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="cycle_no" value="1">
                <?php endif; ?>

                <div class="form-group">
                    <label><i class="fas fa-coins"></i> المبلغ (ج.م) <span class="text-danger">*</span></label>
                    <input type="number" name="amount" min="0.01" step="0.01" required value="<?php echo $edit_transaction ? htmlspecialchars($edit_transaction['amount']) : ''; ?>" placeholder="0.00">
                </div>

                <div class="form-group">
                    <label><i class="fas fa-calendar-day"></i> التاريخ داخل الشهر <span class="text-danger">*</span></label>
                    <input type="date" name="date" min="<?php echo htmlspecialchars($month_start); ?>" max="<?php echo htmlspecialchars($month_end); ?>" required value="<?php echo $edit_transaction ? htmlspecialchars($edit_transaction['date']) : $month_start; ?>">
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
                        <a class="btn btn-secondary" href="salaries_fixed_view.php?id=<?php echo urlencode($employee_id); ?>&salary_month=<?php echo urlencode($salary_month); ?>&cycle_no=<?php echo intval($cycle_no); ?>">
                            <i class="fas fa-times"></i> إلغاء
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <!-- بطاقة سجل العمليات للمرة المختارة -->
        <section class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
                <h2 style="font-size: 1.1rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-history text-primary"></i> عمليات المرة رقم <?php echo $cycle_no; ?>
                </h2>
                <span class="badge badge-secondary"><?php echo count($transactions); ?> حركة</span>
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>النوع</th>
                            <th class="text-center">المرة</th>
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
                                <td class="text-center"><span class="badge badge-secondary"><?php echo intval($transaction['cycle_no'] ?? 1); ?></span></td>
                                <td class="text-end font-mono font-bold <?php echo $transaction['type'] === 'bonus' ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo ($transaction['type'] === 'bonus' ? '+' : '-') . number_format(floatval($transaction['amount']), 2); ?>
                                </td>
                                <td><?php echo htmlspecialchars($transaction['date']); ?></td>
                                <td><small class="text-muted"><?php echo htmlspecialchars($transaction['notes'] ?: '-'); ?></small></td>
                                <td class="text-center">
                                    <div style="display: flex; gap: 4px; justify-content: center;">
                                        <a class="btn btn-sm btn-outline-primary" href="salaries_fixed_view.php?id=<?php echo urlencode($employee_id); ?>&salary_month=<?php echo urlencode($salary_month); ?>&cycle_no=<?php echo intval($cycle_no); ?>&edit_transaction_id=<?php echo intval($transaction['id']); ?>" title="تعديل">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('تحذير: هل أنت متأكد من حذف هذه العملية؟ لا يمكن التراجع بعد الحذف.');">
                                            <input type="hidden" name="action" value="delete_transaction">
                                            <input type="hidden" name="delete_transaction_id" value="<?php echo intval($transaction['id']); ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    <i class="fas fa-info-circle"></i> لا توجد مكافآت أو خصومات مسجلة لهذه الدورة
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