<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/salaries_common.php';

$errors = [];
$success = '';
$fixedEmployees = [];
$fixedSummary = [];

try {
    salaryEnsureTables($db);

    $start_date = $_GET['start_date'] ?? date('Y-m-01');
    $end_date = $_GET['end_date'] ?? date('Y-m-t', strtotime($start_date));

    $start_date = date('Y-m-d', strtotime($start_date));
    $end_date = date('Y-m-d', strtotime($end_date));
    if (strtotime($end_date) < strtotime($start_date)) {
        $end_date = $start_date;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';

        if ($action === 'add_fixed_salary') {
            $employee_id = trim($_POST['employee_id'] ?? '');
            $fixed_salary_amount = floatval($_POST['fixed_salary_amount'] ?? 0);
            $payout_type = trim($_POST['payout_type'] ?? 'month');
            $notes = trim($_POST['notes'] ?? '');

            if ($employee_id === '') $errors[] = 'اختر الموظف أولاً.';
            if ($fixed_salary_amount <= 0) $errors[] = 'الراتب الثابت يجب أن يكون أكبر من صفر.';
            if (!in_array($payout_type, ['month', 'week', 'custom'], true)) $errors[] = 'طريقة قبض غير صالحة.';

            if (empty($errors)) {
                $checkStmt = $db->prepare("SELECT 1 FROM fixed_salary_employees WHERE employee_id = ? AND is_active = 1");
                $checkStmt->execute([$employee_id]);
                if ($checkStmt->fetchColumn()) {
                    $errors[] = 'هذا الموظف مسجل بالفعل في نظام الرواتب الثابتة.';
                }
            }

            if (empty($errors)) {
                $db->beginTransaction();
                try {
                    $stmt = $db->prepare("INSERT INTO fixed_salary_employees (employee_id, fixed_salary_amount, payout_type, notes, is_active)
                                          VALUES (?, ?, ?, ?, 1)
                                          ON DUPLICATE KEY UPDATE
                                          fixed_salary_amount = VALUES(fixed_salary_amount),
                                          payout_type = VALUES(payout_type),
                                          notes = VALUES(notes),
                                          is_active = 1");
                    $stmt->execute([$employee_id, $fixed_salary_amount, $payout_type, $notes]);

                    $updateType = $db->prepare("UPDATE employees SET salary_type = 'fixed' WHERE id = ?");
                    $updateType->execute([$employee_id]);

                    $db->commit();
                    $success = 'تمت إضافة الراتب الثابت للموظف بنجاح.';
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    throw $e;
                }
            }
        }

        if ($action === 'remove_fixed_salary') {
            $employee_id = trim($_POST['employee_id'] ?? '');
            if ($employee_id !== '') {
                $db->beginTransaction();
                try {
                    $stmt = $db->prepare("UPDATE fixed_salary_employees SET is_active = 0 WHERE employee_id = ?");
                    $stmt->execute([$employee_id]);

                    $updateType = $db->prepare("UPDATE employees SET salary_type = 'regular' WHERE id = ?");
                    $updateType->execute([$employee_id]);

                    $db->commit();
                    $success = 'تم تحويل الموظف بنجاح إلى نظام الرواتب العادية وإزالته من الثابت.';
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    throw $e;
                }
            }
        }
    }

    $stmtCandidates = $db->query("SELECT e.id, e.name, e.gender
                                  FROM employees e
                                  LEFT JOIN fixed_salary_employees fse ON e.id = fse.employee_id AND fse.is_active = 1
                                  WHERE e.is_deleted = 0 AND COALESCE(e.salary_type, 'regular') = 'regular'
                                  ORDER BY e.name");
    $candidates = $stmtCandidates->fetchAll(PDO::FETCH_ASSOC);

    $stmtFixed = $db->query("SELECT e.id, e.name, e.gender, fse.fixed_salary_amount, fse.payout_type, fse.notes
                             FROM fixed_salary_employees fse
                             JOIN employees e ON e.id = fse.employee_id
                             WHERE fse.is_active = 1 AND e.is_deleted = 0
                             ORDER BY e.name");
    $fixedEmployees = $stmtFixed->fetchAll(PDO::FETCH_ASSOC);

    $stmtFixedSummary = $db->prepare("SELECT e.id, e.name, e.gender, fse.fixed_salary_amount,
                                             COALESCE(SUM(CASE WHEN fst.type = 'bonus' THEN fst.amount ELSE 0 END), 0) AS total_bonuses,
                                             COALESCE(SUM(CASE WHEN fst.type = 'deduction' THEN fst.amount ELSE 0 END), 0) AS total_deductions
                                      FROM fixed_salary_employees fse
                                      JOIN employees e ON e.id = fse.employee_id
                                      LEFT JOIN fixed_salary_transactions fst
                                          ON fst.employee_id = fse.employee_id AND fst.date BETWEEN ? AND ?
                                      WHERE fse.is_active = 1 AND e.is_deleted = 0
                                      GROUP BY e.id, e.name, e.gender, fse.fixed_salary_amount
                                      ORDER BY e.name");
    $stmtFixedSummary->execute([$start_date, $end_date]);
    $fixedSummary = $stmtFixedSummary->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ salaries_fixed.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء تحميل بيانات الرواتب الثابتة.';
    $candidates = [];
}

$male = array_values(array_filter($fixedEmployees, fn($e) => ($e['gender'] ?? 'male') === 'male'));
$female = array_values(array_filter($fixedEmployees, fn($e) => ($e['gender'] ?? 'male') === 'female'));

$male_month = array_values(array_filter($male, fn($e) => ($e['payout_type'] ?? 'month') === 'month'));
$male_week = array_values(array_filter($male, fn($e) => ($e['payout_type'] ?? 'month') === 'week'));
$male_custom = array_values(array_filter($male, fn($e) => ($e['payout_type'] ?? 'month') === 'custom'));

$female_month = array_values(array_filter($female, fn($e) => ($e['payout_type'] ?? 'month') === 'month'));
$female_week = array_values(array_filter($female, fn($e) => ($e['payout_type'] ?? 'month') === 'week'));
$female_custom = array_values(array_filter($female, fn($e) => ($e['payout_type'] ?? 'month') === 'custom'));

$male_month_total = array_sum(array_column($male_month, 'fixed_salary_amount'));
$male_week_total = array_sum(array_column($male_week, 'fixed_salary_amount'));
$male_custom_total = array_sum(array_column($male_custom, 'fixed_salary_amount'));

$female_month_total = array_sum(array_column($female_month, 'fixed_salary_amount'));
$female_week_total = array_sum(array_column($female_week, 'fixed_salary_amount'));
$female_custom_total = array_sum(array_column($female_custom, 'fixed_salary_amount'));

$totalFixedMonthly = $male_month_total + $female_month_total;
$totalFixedWeekly = $male_week_total + $female_week_total;
$totalFixedCustom = $male_custom_total + $female_custom_total;
$grandFixedBase = $totalFixedMonthly + $totalFixedWeekly + $totalFixedCustom;
?>

<main class="settings-container salary-fixed-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-file-invoice-dollar text-primary"></i> إدارة الرواتب الثابتة</h1>
            <p class="subtitle">تحديد وصرف الرواتب الشهرية والأسبوعية والدورية للعمال والإداريين وإدارة بدلاتهم</p>
        </div>
        <div class="page-actions">
            <a class="btn btn-secondary" href="salaries_index.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>">
                <i class="fas fa-arrow-right"></i> رجوع للرئيسية
            </a>
            <a class="btn btn-secondary" href="../reports/reports_fixed_index.php">
                <i class="fas fa-calendar-check"></i> تقرير وقت القبض
            </a>
            <a class="btn btn-primary" href="#fixed-summary">
                <i class="fas fa-list-alt"></i> جدول الملخص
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

    <!-- بطاقات إحصائيات الرواتب الثابتة -->
    <section class="stats-grid mb-4">
        <div class="stat-card highlight">
            <div class="stat-icon" style="background: rgba(16, 185, 129, 0.12); color: #059669;">
                <i class="fas fa-wallet"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي الرواتب الأساسية الثابتة</span>
                <span class="stat-value text-success"><?php echo number_format($grandFixedBase, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint"><i class="fas fa-users"></i> <?php echo count($fixedEmployees); ?> موظف بالراتب الثابت</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="fas fa-calendar-alt"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">الرواتب الشهرية</span>
                <span class="stat-value text-primary"><?php echo number_format($totalFixedMonthly, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint"><?php echo count($male_month) + count($female_month); ?> موظف بنظام الشهر</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-calendar-week"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">الرواتب الأسبوعية والمدة</span>
                <span class="stat-value text-warning"><?php echo number_format($totalFixedWeekly + $totalFixedCustom, 2); ?> <small>ج.م</small></span>
                <span class="stat-hint"><?php echo (count($male_week) + count($female_week) + count($male_custom) + count($female_custom)); ?> موظف أسبوعي / بالمدة</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon purple">
                <i class="fas fa-user-friends"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">توزيع العاملين</span>
                <span class="stat-value" style="font-size: 1.25rem;">
                    <span class="badge badge-male"><?php echo count($male); ?> ذكور</span>
                    <span class="badge badge-female"><?php echo count($female); ?> إناث</span>
                </span>
                <span class="stat-hint">حسب النوع</span>
            </div>
        </div>
    </section>

    <!-- نموذج إضافة راتب ثابت -->
    <section class="card mb-4">
        <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-user-plus text-primary"></i> تعيين موظف بنظام الراتب الثابت
            </h2>
            <p class="text-muted" style="font-size: 0.85rem; margin: 4px 0 0 0;">
                اختر موظفاً من قائمة الموظفين العاديين وحدد له راتباً ثابتاً ودورة الصرف المناسبة
            </p>
        </div>

        <form method="POST" class="form-grid">
            <input type="hidden" name="action" value="add_fixed_salary">

            <div class="form-group">
                <label for="fixed_employee_search"><i class="fas fa-search"></i> تصفية الموظفين</label>
                <input type="text" id="fixed_employee_search" placeholder="اكتب اسم الموظف لتصفيته في القائمة..." oninput="filterFixedCandidates()">
            </div>

            <div class="form-group">
                <label for="employee_id_select"><i class="fas fa-user"></i> الموظف المراد تعيينه <span class="text-danger">*</span></label>
                <select name="employee_id" id="employee_id_select" required>
                    <option value="">-- اختر موظف من القائمة --</option>
                    <?php foreach ($candidates as $candidate): ?>
                        <option value="<?php echo htmlspecialchars($candidate['id']); ?>">
                            <?php echo htmlspecialchars($candidate['name']); ?> (<?php echo ($candidate['gender'] ?? 'male') === 'female' ? 'أنثى' : 'ذكر'; ?>) - #<?php echo htmlspecialchars($candidate['id']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label><i class="fas fa-money-bill"></i> قيمة الراتب الثابت (ج.م) <span class="text-danger">*</span></label>
                <input type="number" step="0.01" min="0.01" name="fixed_salary_amount" placeholder="مثال: 3500.00" required>
            </div>

            <div class="form-group">
                <label><i class="fas fa-clock"></i> طريقة ونظام الصرف <span class="text-danger">*</span></label>
                <select name="payout_type" required>
                    <option value="month">قبض بالشهر (شهري)</option>
                    <option value="week">قبض بالأسبوع (أسبوعي)</option>
                    <option value="custom">قبض بالمدة (مخصص)</option>
                </select>
            </div>

            <div class="form-group full-width">
                <label><i class="fas fa-comment"></i> ملاحظات إضافية</label>
                <textarea name="notes" rows="2" placeholder="أي ملاحظات تخص الاتفاق أو الاستثناءات..."></textarea>
            </div>

            <div class="form-actions full-width" style="display: flex; gap: 10px; justify-content: flex-start; margin-top: 8px;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> حفظ وتعيين الراتب الثابت
                </button>
            </div>
        </form>
    </section>

    <!-- شريط بحث داخل الجداول الحالية -->
    <section class="card toolbar-card mb-4">
        <div style="display: flex; gap: 12px; align-items: center; width: 100%;">
            <div style="flex: 1;">
                <label style="display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 4px;">
                    <i class="fas fa-search"></i> بحث سريع في جداول الرواتب الثابتة الحالية:
                </label>
                <input type="text" id="fixed_list_search" placeholder="اكتب اسم أي موظف للبحث المباشر في الجداول أدناه..." oninput="filterFixedEmployeesList()" style="width: 100%;">
            </div>
        </div>
    </section>

    <!-- قسم الذكور والإناث في شبكة متناسقة -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 20px;" class="mb-4">
        
        <!-- بطاقة قسم الذكور -->
        <section class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 10px; margin-bottom: 16px;">
                <span class="badge badge-male" style="font-size: 1rem; padding: 6px 14px;">
                    <i class="fas fa-mars"></i> قسم الذكور (<?php echo count($male); ?> موظف)
                </span>
                <span class="font-mono text-primary" style="font-weight: 700;">
                    المجموع: <?php echo number_format($male_month_total + $male_week_total + $male_custom_total, 2); ?> ج.م
                </span>
            </div>

            <!-- ذكور - قبض بالشهر -->
            <div class="mb-4">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <h3 style="font-size: 0.95rem; margin: 0; color: var(--text-primary);">
                        <i class="fas fa-calendar-alt text-primary"></i> قبض بالشهر (<?php echo count($male_month); ?>)
                    </h3>
                    <span class="badge badge-secondary"><?php echo number_format($male_month_total, 2); ?> ج.م</span>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>الاسم</th>
                                <th class="text-end">الراتب</th>
                                <th class="text-center" style="width: 120px;">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($male_month)): foreach ($male_month as $emp): ?>
                                <tr class="fixed-employee-row" data-search="<?php echo htmlspecialchars(mb_strtolower($emp['name'], 'UTF-8')); ?>">
                                    <td>
                                        <strong><?php echo htmlspecialchars($emp['name']); ?></strong>
                                    </td>
                                    <td class="text-end font-mono text-primary font-bold">
                                        <?php echo number_format($emp['fixed_salary_amount'], 2); ?>
                                    </td>
                                    <td class="text-center">
                                        <div style="display: flex; gap: 6px; justify-content: center;">
                                            <a class="btn btn-sm btn-outline-primary" href="salaries_fixed_view.php?id=<?php echo urlencode($emp['id']); ?>&salary_month=<?php echo urlencode(substr($start_date, 0, 7)); ?>&cycle_no=1" title="عرض التفاصيل">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من إلغاء الراتب الثابت لهذا الموظف وتحويله لنظام الراتب العادي؟');">
                                                <input type="hidden" name="action" value="remove_fixed_salary">
                                                <input type="hidden" name="employee_id" value="<?php echo htmlspecialchars($emp['id']); ?>">
                                                <button class="btn btn-sm btn-danger" type="submit" title="إلغاء الراتب الثابت">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3" class="text-center text-muted py-2">لا يوجد موظفون مسجلون بالراتب الشهري</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ذكور - قبض بالأسبوع -->
            <div class="mb-4">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <h3 style="font-size: 0.95rem; margin: 0; color: var(--text-primary);">
                        <i class="fas fa-calendar-week text-warning"></i> قبض بالأسبوع (<?php echo count($male_week); ?>)
                    </h3>
                    <span class="badge badge-secondary"><?php echo number_format($male_week_total, 2); ?> ج.م</span>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>الاسم</th>
                                <th class="text-end">الراتب</th>
                                <th class="text-center" style="width: 120px;">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($male_week)): foreach ($male_week as $emp): ?>
                                <tr class="fixed-employee-row" data-search="<?php echo htmlspecialchars(mb_strtolower($emp['name'], 'UTF-8')); ?>">
                                    <td>
                                        <strong><?php echo htmlspecialchars($emp['name']); ?></strong>
                                    </td>
                                    <td class="text-end font-mono text-warning font-bold">
                                        <?php echo number_format($emp['fixed_salary_amount'], 2); ?>
                                    </td>
                                    <td class="text-center">
                                        <div style="display: flex; gap: 6px; justify-content: center;">
                                            <a class="btn btn-sm btn-outline-primary" href="salaries_fixed_view.php?id=<?php echo urlencode($emp['id']); ?>&salary_month=<?php echo urlencode(substr($start_date, 0, 7)); ?>&cycle_no=1" title="عرض التفاصيل">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من إلغاء الراتب الثابت لهذا الموظف؟');">
                                                <input type="hidden" name="action" value="remove_fixed_salary">
                                                <input type="hidden" name="employee_id" value="<?php echo htmlspecialchars($emp['id']); ?>">
                                                <button class="btn btn-sm btn-danger" type="submit" title="إلغاء الراتب الثابت">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3" class="text-center text-muted py-2">لا يوجد موظفون مسجلون بالراتب الأسبوعي</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ذكور - قبض بالمدة -->
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <h3 style="font-size: 0.95rem; margin: 0; color: var(--text-primary);">
                        <i class="fas fa-hourglass-half text-info"></i> قبض بالمدة (<?php echo count($male_custom); ?>)
                    </h3>
                    <span class="badge badge-secondary"><?php echo number_format($male_custom_total, 2); ?> ج.م</span>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>الاسم</th>
                                <th class="text-end">الراتب</th>
                                <th class="text-center" style="width: 120px;">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($male_custom)): foreach ($male_custom as $emp): ?>
                                <tr class="fixed-employee-row" data-search="<?php echo htmlspecialchars(mb_strtolower($emp['name'], 'UTF-8')); ?>">
                                    <td>
                                        <strong><?php echo htmlspecialchars($emp['name']); ?></strong>
                                    </td>
                                    <td class="text-end font-mono text-info font-bold">
                                        <?php echo number_format($emp['fixed_salary_amount'], 2); ?>
                                    </td>
                                    <td class="text-center">
                                        <div style="display: flex; gap: 6px; justify-content: center;">
                                            <a class="btn btn-sm btn-outline-primary" href="salaries_fixed_view.php?id=<?php echo urlencode($emp['id']); ?>&salary_month=<?php echo urlencode(substr($start_date, 0, 7)); ?>&cycle_no=1" title="عرض التفاصيل">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من إلغاء الراتب الثابت لهذا الموظف؟');">
                                                <input type="hidden" name="action" value="remove_fixed_salary">
                                                <input type="hidden" name="employee_id" value="<?php echo htmlspecialchars($emp['id']); ?>">
                                                <button class="btn btn-sm btn-danger" type="submit" title="إلغاء الراتب الثابت">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3" class="text-center text-muted py-2">لا يوجد موظفون مسجلون بنظام المدة</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- بطاقة قسم الإناث -->
        <section class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 10px; margin-bottom: 16px;">
                <span class="badge badge-female" style="font-size: 1rem; padding: 6px 14px;">
                    <i class="fas fa-venus"></i> قسم الإناث (<?php echo count($female); ?> موظفة)
                </span>
                <span class="font-mono text-pink" style="font-weight: 700;">
                    المجموع: <?php echo number_format($female_month_total + $female_week_total + $female_custom_total, 2); ?> ج.م
                </span>
            </div>

            <!-- إناث - قبض بالشهر -->
            <div class="mb-4">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <h3 style="font-size: 0.95rem; margin: 0; color: var(--text-primary);">
                        <i class="fas fa-calendar-alt text-primary"></i> قبض بالشهر (<?php echo count($female_month); ?>)
                    </h3>
                    <span class="badge badge-secondary"><?php echo number_format($female_month_total, 2); ?> ج.م</span>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>الاسم</th>
                                <th class="text-end">الراتب</th>
                                <th class="text-center" style="width: 120px;">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($female_month)): foreach ($female_month as $emp): ?>
                                <tr class="fixed-employee-row" data-search="<?php echo htmlspecialchars(mb_strtolower($emp['name'], 'UTF-8')); ?>">
                                    <td>
                                        <strong><?php echo htmlspecialchars($emp['name']); ?></strong>
                                    </td>
                                    <td class="text-end font-mono font-bold text-pink">
                                        <?php echo number_format($emp['fixed_salary_amount'], 2); ?>
                                    </td>
                                    <td class="text-center">
                                        <div style="display: flex; gap: 6px; justify-content: center;">
                                            <a class="btn btn-sm btn-outline-primary" href="salaries_fixed_view.php?id=<?php echo urlencode($emp['id']); ?>&salary_month=<?php echo urlencode(substr($start_date, 0, 7)); ?>&cycle_no=1" title="عرض التفاصيل">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من إلغاء الراتب الثابت؟');">
                                                <input type="hidden" name="action" value="remove_fixed_salary">
                                                <input type="hidden" name="employee_id" value="<?php echo htmlspecialchars($emp['id']); ?>">
                                                <button class="btn btn-sm btn-danger" type="submit" title="إلغاء الراتب الثابت">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3" class="text-center text-muted py-2">لا توجد موظفات مسجلات بالراتب الشهري</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- إناث - قبض بالأسبوع -->
            <div class="mb-4">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <h3 style="font-size: 0.95rem; margin: 0; color: var(--text-primary);">
                        <i class="fas fa-calendar-week text-warning"></i> قبض بالأسبوع (<?php echo count($female_week); ?>)
                    </h3>
                    <span class="badge badge-secondary"><?php echo number_format($female_week_total, 2); ?> ج.م</span>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>الاسم</th>
                                <th class="text-end">الراتب</th>
                                <th class="text-center" style="width: 120px;">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($female_week)): foreach ($female_week as $emp): ?>
                                <tr class="fixed-employee-row" data-search="<?php echo htmlspecialchars(mb_strtolower($emp['name'], 'UTF-8')); ?>">
                                    <td>
                                        <strong><?php echo htmlspecialchars($emp['name']); ?></strong>
                                    </td>
                                    <td class="text-end font-mono text-warning font-bold">
                                        <?php echo number_format($emp['fixed_salary_amount'], 2); ?>
                                    </td>
                                    <td class="text-center">
                                        <div style="display: flex; gap: 6px; justify-content: center;">
                                            <a class="btn btn-sm btn-outline-primary" href="salaries_fixed_view.php?id=<?php echo urlencode($emp['id']); ?>&salary_month=<?php echo urlencode(substr($start_date, 0, 7)); ?>&cycle_no=1" title="عرض التفاصيل">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من إلغاء الراتب الثابت؟');">
                                                <input type="hidden" name="action" value="remove_fixed_salary">
                                                <input type="hidden" name="employee_id" value="<?php echo htmlspecialchars($emp['id']); ?>">
                                                <button class="btn btn-sm btn-danger" type="submit" title="إلغاء الراتب الثابت">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3" class="text-center text-muted py-2">لا توجد موظفات مسجلات بالراتب الأسبوعي</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- إناث - قبض بالمدة -->
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <h3 style="font-size: 0.95rem; margin: 0; color: var(--text-primary);">
                        <i class="fas fa-hourglass-half text-info"></i> قبض بالمدة (<?php echo count($female_custom); ?>)
                    </h3>
                    <span class="badge badge-secondary"><?php echo number_format($female_custom_total, 2); ?> ج.م</span>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>الاسم</th>
                                <th class="text-end">الراتب</th>
                                <th class="text-center" style="width: 120px;">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($female_custom)): foreach ($female_custom as $emp): ?>
                                <tr class="fixed-employee-row" data-search="<?php echo htmlspecialchars(mb_strtolower($emp['name'], 'UTF-8')); ?>">
                                    <td>
                                        <strong><?php echo htmlspecialchars($emp['name']); ?></strong>
                                    </td>
                                    <td class="text-end font-mono text-info font-bold">
                                        <?php echo number_format($emp['fixed_salary_amount'], 2); ?>
                                    </td>
                                    <td class="text-center">
                                        <div style="display: flex; gap: 6px; justify-content: center;">
                                            <a class="btn btn-sm btn-outline-primary" href="salaries_fixed_view.php?id=<?php echo urlencode($emp['id']); ?>&salary_month=<?php echo urlencode(substr($start_date, 0, 7)); ?>&cycle_no=1" title="عرض التفاصيل">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من إلغاء الراتب الثابت؟');">
                                                <input type="hidden" name="action" value="remove_fixed_salary">
                                                <input type="hidden" name="employee_id" value="<?php echo htmlspecialchars($emp['id']); ?>">
                                                <button class="btn btn-sm btn-danger" type="submit" title="إلغاء الراتب الثابت">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3" class="text-center text-muted py-2">لا توجد موظفات مسجلات بنظام المدة</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>

    <!-- جدول الرواتب الثابتة الشامل / المختصر -->
    <?php $fixedTotal = 0; ?>
    <section class="card mb-4" id="fixed-summary">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <div>
                <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-table text-primary"></i> جدول ملخص الرواتب الثابتة والبدلات
                </h2>
                <p class="text-muted" style="font-size: 0.85rem; margin: 4px 0 0 0;">
                    الفترة الحالية: من <?php echo htmlspecialchars($start_date); ?> إلى <?php echo htmlspecialchars($end_date); ?>
                </p>
            </div>
            <a class="btn btn-sm btn-secondary" href="#top">
                <i class="fas fa-arrow-up"></i> لأعلى الصفحة
            </a>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>الموظف</th>
                        <th class="text-center">النوع</th>
                        <th class="text-end">الراتب الأساسي</th>
                        <th class="text-end">المكافآت</th>
                        <th class="text-end">الخصومات</th>
                        <th class="text-end" style="min-width: 120px;">الصافي المستحق</th>
                        <th class="text-center" style="width: 80px;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($fixedSummary)): foreach ($fixedSummary as $employee):
                        $basic_salary = $employee['fixed_salary_amount'] ?: 0;
                        $net_salary = $basic_salary + $employee['total_bonuses'] - $employee['total_deductions'];
                        $fixedTotal += $net_salary;
                    ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($employee['name']); ?></strong>
                                <div class="text-muted" style="font-size: 0.75rem;">كود: #<?php echo htmlspecialchars($employee['id']); ?></div>
                            </td>
                            <td class="text-center">
                                <?php if (($employee['gender'] ?? 'male') === 'female'): ?>
                                    <span class="badge badge-female">أنثى</span>
                                <?php else: ?>
                                    <span class="badge badge-male">ذكر</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end font-mono"><?php echo number_format($basic_salary, 2); ?></td>
                            <td class="text-end font-mono">
                                <?php if ($employee['total_bonuses'] > 0): ?>
                                    <span class="text-success">+<?php echo number_format($employee['total_bonuses'], 2); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">0.00</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end font-mono">
                                <?php if ($employee['total_deductions'] > 0): ?>
                                    <span class="text-danger">-<?php echo number_format($employee['total_deductions'], 2); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">0.00</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end font-mono">
                                <strong class="text-success" style="font-size: 1.05rem;">
                                    <?php echo number_format($net_salary, 2); ?>
                                </strong>
                            </td>
                            <td class="text-center">
                                <a class="btn btn-sm btn-outline-primary" href="salaries_fixed_view.php?id=<?php echo urlencode($employee['id']); ?>&salary_month=<?php echo urlencode(substr($start_date, 0, 7)); ?>&cycle_no=1" title="عرض التفاصيل">
                                    <i class="fas fa-eye"></i> عرض
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">لا يوجد موظفون بالراتب الثابت مسجلون حالياً</td></tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr style="background: rgba(16, 185, 129, 0.08); font-weight: 700;">
                        <td colspan="5" class="text-start" style="padding: 12px 16px; font-size: 1rem;">
                            الإجمالي الصافي للرواتب الثابتة:
                        </td>
                        <td class="text-end font-mono text-success" style="font-size: 1.15rem; padding: 12px 16px;">
                            <?php echo number_format($fixedTotal, 2); ?> ج.م
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/salaries_fixed.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>