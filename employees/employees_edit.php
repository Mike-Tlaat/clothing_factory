<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../salaries/salaries_common.php';

salaryEnsureTables($db);

$id = $_GET['id'] ?? '';
try {
    $stmt = $db->prepare("SELECT * FROM employees WHERE id = ?");
    $stmt->execute([$id]);
    $employee = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$employee) {
        header('Location: employees_index.php');
        exit;
    }
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات العامل: " . $e->getMessage() . "\n", FILE_APPEND);
    die("خطأ في جلب بيانات العامل.");
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_id = trim($_POST['id']);
    $name = trim($_POST['name']);
    $employee_type = $_POST['employee_type'];
    $regular_payout_type = $_POST['regular_payout_type'] ?? 'custom';
    $gender = $_POST['gender']; // إضافة حقل الجنس
    $phone = $_POST['phone'];
    $working_hours = $_POST['working_hours'];
    $daily_salary = $_POST['daily_salary'];
    $address = $_POST['address'];
    $job_title = $_POST['job_title'];
    $overtime_hourly_rate = null;
    $transport_amount = $_POST['transport_amount'] ?? 0;

    try {
        if (empty($name)) {
            $errors[] = 'الاسم مطلوب.';
        }
        if (empty($working_hours)) {
            $errors[] = 'ساعات العمل مطلوبة.';
        }
        if (empty($daily_salary)) {
            $errors[] = 'الراتب اليومي مطلوب.';
        }
        if ($employee_type === 'regular') {
            if ((float) $working_hours <= 0) {
                $errors[] = 'ساعات العمل يجب أن تكون أكبر من صفر لحساب الأوفر تايم.';
            } elseif ((float) $daily_salary <= 0) {
                $errors[] = 'الراتب اليومي يجب أن يكون أكبر من صفر لحساب الأوفر تايم.';
            } else {
                $base_hourly = (float) $daily_salary / (float) $working_hours;
                $overtime_hourly_rate = round($base_hourly * 1.5, 2);
            }
        }
        if (!in_array($regular_payout_type, ['month', 'week', 'custom'], true)) {
            $errors[] = 'طريقة قبض الرواتب العادية غير صالحة.';
        }
        if ($transport_amount < 0) {
            $errors[] = 'مبلغ المواصلات يجب أن يكون أكبر من أو يساوي صفر.';
        }
        if (empty($gender)) {
            $errors[] = 'الجنس مطلوب.'; // التحقق من حقل الجنس
        }

        if ($new_id && !preg_match('/^E\d{4}$/', $new_id)) {
            $errors[] = 'رقم الموظف يجب أن يكون بصيغة E متبوع بأربعة أرقام (مثل E0001).';
        }

        if ($new_id !== $id) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM employees WHERE id = ?");
            $stmt->execute([$new_id]);
            if ($stmt->fetchColumn() > 0) {
                $errors[] = 'رقم الموظف موجود بالفعل.';
            }
        }

        if (empty($errors)) {
            $stmt = $db->prepare("UPDATE employees SET id = ?, name = ?, phone = ?, working_hours = ?, daily_salary = ?, address = ?, job_title = ?, overtime_hourly_rate = ?, employee_type = ?, transport_amount = ?, gender = ?, regular_payout_type = ? WHERE id = ?");
            $stmt->execute([$new_id, $name, $phone, $working_hours, $daily_salary, $address, $job_title, $overtime_hourly_rate, $employee_type, $transport_amount, $gender, $regular_payout_type, $id]);
            $_SESSION['success'] = 'تم حفظ تعديلات العامل بنجاح.';
            header('Location: employees_index.php?success=updated');
            exit;
        }
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث العامل: " . $e->getMessage() . "\n", FILE_APPEND);
        $errors[] = "خطأ أثناء تحديث العامل: " . $e->getMessage();
    }
}
?>

<main class="settings-container">
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-user-edit"></i> تعديل بيانات العامل: <?php echo htmlspecialchars($employee['name']); ?></h1>
            <p class="page-subtitle">تحديث الملف الشخصي ونظام الأجور والمسمى الوظيفي للعامل.</p>
        </div>
        <div class="top-actions">
            <a href="employee_advance_details.php?id=<?php echo urlencode($employee['id']); ?>" class="btn btn-secondary">
                <i class="fas fa-hand-holding-usd"></i> <span>سُلف العامل</span>
            </a>
            <a href="employees_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>رجوع للعاملين</span>
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-circle"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <div><?php echo htmlspecialchars($error); ?></div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="card" style="padding: var(--space-6);">
        <form method="POST">
            <!-- Section 1: Basic Information -->
            <div style="margin-bottom: var(--space-5);">
                <div style="display: flex; align-items: center; gap: var(--space-2); font-size: var(--font-size-md); font-weight: 700; color: var(--text-primary); border-bottom: 2px solid var(--border-color); padding-bottom: var(--space-2); margin-bottom: var(--space-4);">
                    <i class="fas fa-id-card" style="color: var(--primary);"></i>
                    <span>البيانات الأساسية والشخصية</span>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="id" class="required"><i class="fas fa-barcode"></i> كود العامل (ID)</label>
                        <input type="text" name="id" id="id" value="<?php echo htmlspecialchars($employee['id']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="name" class="required"><i class="fas fa-user"></i> اسم العامل</label>
                        <input type="text" name="name" id="name" value="<?php echo htmlspecialchars($employee['name']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="gender" class="required"><i class="fas fa-venus-mars"></i> النوع / الجنس</label>
                        <select name="gender" id="gender" required>
                            <option value="male" <?php echo $employee['gender'] == 'male' ? 'selected' : ''; ?>>ذكر</option>
                            <option value="female" <?php echo $employee['gender'] == 'female' ? 'selected' : ''; ?>>أنثى</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="job_title"><i class="fas fa-briefcase"></i> المسمى الوظيفي</label>
                        <input type="text" name="job_title" id="job_title" value="<?php echo htmlspecialchars($employee['job_title']); ?>">
                    </div>

                    <div class="form-group">
                        <label for="phone"><i class="fas fa-phone"></i> رقم الهاتف</label>
                        <input type="text" name="phone" id="phone" value="<?php echo htmlspecialchars($employee['phone']); ?>">
                    </div>

                    <div class="form-group">
                        <label for="address"><i class="fas fa-map-marker-alt"></i> العنوان</label>
                        <input type="text" name="address" id="address" value="<?php echo htmlspecialchars($employee['address']); ?>">
                    </div>
                </div>
            </div>

            <!-- Section 2: Salary & Work Details -->
            <div style="margin-bottom: var(--space-6);">
                <div style="display: flex; align-items: center; gap: var(--space-2); font-size: var(--font-size-md); font-weight: 700; color: var(--text-primary); border-bottom: 2px solid var(--border-color); padding-bottom: var(--space-2); margin-bottom: var(--space-4);">
                    <i class="fas fa-money-check-alt" style="color: var(--primary);"></i>
                    <span>نظام العمل وحساب الأجور</span>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="employee_type" class="required"><i class="fas fa-users-cog"></i> نوع العامل</label>
                        <select name="employee_type" id="employee_type" required onchange="toggleOvertimeField()">
                            <option value="regular" <?php echo $employee['employee_type'] == 'regular' ? 'selected' : ''; ?>>عادي (حساب باليومية)</option>
                            <option value="production" <?php echo $employee['employee_type'] == 'production' ? 'selected' : ''; ?>>إنتاج (قطعة / مصنعية)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="regular_payout_type" class="required"><i class="fas fa-calendar-check"></i> طريقة قبض الرواتب العادية</label>
                        <select name="regular_payout_type" id="regular_payout_type" required>
                            <option value="custom" <?php echo ($employee['regular_payout_type'] ?? 'custom') === 'custom' ? 'selected' : ''; ?>>بالمدة (تاريخ مخصص)</option>
                            <option value="week" <?php echo ($employee['regular_payout_type'] ?? '') === 'week' ? 'selected' : ''; ?>>بالأسبوع</option>
                            <option value="month" <?php echo ($employee['regular_payout_type'] ?? '') === 'month' ? 'selected' : ''; ?>>بالشهر</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="working_hours" class="required"><i class="fas fa-clock"></i> ساعات العمل اليومية</label>
                        <input type="number" name="working_hours" id="working_hours" step="0.1" min="0" value="<?php echo $employee['working_hours']; ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="daily_salary" class="required"><i class="fas fa-pound-sign"></i> الراتب اليومي (ج.م)</label>
                        <input type="number" name="daily_salary" id="daily_salary" step="0.01" min="0" value="<?php echo number_format($employee['daily_salary'], 2, '.', ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="transport_amount"><i class="fas fa-bus"></i> بدل المواصلات اليومي (ج.م)</label>
                        <input type="number" name="transport_amount" id="transport_amount" step="0.01" min="0" value="<?php echo number_format($employee['transport_amount'] ?? 0, 2, '.', ''); ?>">
                    </div>

                    <div class="form-group" id="overtime_field">
                        <label for="overtime_hourly_rate"><i class="fas fa-hourglass-half"></i> سعر ساعة الإضافي (أوفر تايم)</label>
                        <input type="number" name="overtime_hourly_rate" id="overtime_hourly_rate" step="0.01" min="0" value="<?php echo number_format($employee['overtime_hourly_rate'], 2, '.', ''); ?>" readonly>
                        <span style="font-size: 0.78rem; color: var(--text-muted);">يحسب تلقائياً = (الراتب ÷ الساعات) × 1.5</span>
                    </div>
                </div>
            </div>

            <!-- Form Actions -->
            <div style="display: flex; gap: var(--space-3); border-top: 1px solid var(--border-color); padding-top: var(--space-5);">
                <button type="submit" class="btn btn-primary" style="padding: 10px 24px;">
                    <i class="fas fa-save"></i> <span>حفظ التعديلات</span>
                </button>
                <a href="employees_index.php" class="btn btn-secondary" style="padding: 10px 24px;">
                    <i class="fas fa-times"></i> <span>إلغاء</span>
                </a>
            </div>
        </form>
    </div>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/employees_edit.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>