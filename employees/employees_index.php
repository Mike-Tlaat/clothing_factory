<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$error_message = '';
$success_message = '';

if (!empty($_SESSION['success'])) {
    $success_message = $_SESSION['success'];
} elseif (isset($_GET['success'])) {
    if ($_GET['success'] === 'added') {
        $success_message = 'تمت إضافة العامل بنجاح.';
    } elseif ($_GET['success'] === 'updated') {
        $success_message = 'تم حفظ تعديلات العامل بنجاح.';
    } elseif ($_GET['success'] === 'deleted') {
        $success_message = 'تم حذف العامل بنجاح.';
    }
}

if (isset($_GET['bulk_success'])) {
    $count = isset($_GET['count']) ? (int) $_GET['count'] : 0;
    if ($_GET['bulk_success'] === 'salary') {
        $success_message = $count > 0
            ? 'تم تعديل الراتب اليومي لـ ' . $count . ' عامل بنجاح'
            : 'لم يتم تعديل أي بيانات.';
    } elseif ($_GET['bulk_success'] === 'hours') {
        $success_message = $count > 0
            ? 'تم تعديل ساعات العمل اليومية لـ ' . $count . ' عامل بنجاح'
            : 'لم يتم تعديل أي بيانات (قد تكون الساعات الحالية مطابقة للقيمة الجديدة).';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_salary_adjust_submit'])) {
    try {
        $adjust_amount_raw = trim($_POST['bulk_salary_adjust_amount'] ?? '');
        $adjust_type = $_POST['bulk_salary_adjust_type'] ?? '';

        if ($adjust_amount_raw === '' || !is_numeric($adjust_amount_raw)) {
            $error_message = 'من فضلك أدخل مبلغ صحيح.';
        } else {
            $adjust_amount = round((float) $adjust_amount_raw, 2);
            if ($adjust_amount <= 0) {
                $error_message = 'المبلغ يجب أن يكون أكبر من صفر.';
            } elseif (!in_array($adjust_type, ['add', 'subtract'], true)) {
                $error_message = 'من فضلك اختر نوع العملية.';
            } else {
                if ($adjust_type === 'add') {
                    $stmt = $db->prepare("UPDATE employees SET daily_salary = daily_salary + ? WHERE is_deleted = 0");
                    $stmt->execute([$adjust_amount]);
                } else {
                    $stmt = $db->prepare("UPDATE employees SET daily_salary = GREATEST(daily_salary - ?, 0) WHERE is_deleted = 0");
                    $stmt->execute([$adjust_amount]);
                }

                $db->exec("UPDATE employees SET overtime_hourly_rate = ROUND((daily_salary / NULLIF(working_hours, 0)) * 1.5, 2) WHERE is_deleted = 0 AND employee_type = 'regular'");
                $updated_count = $stmt->rowCount();
                header('Location: employees_index.php?bulk_success=salary&count=' . $updated_count);
                exit;
            }
        }
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث المرتب اليومي الجماعي: " . $e->getMessage() . "\n", FILE_APPEND);
        $error_message = 'حدث خطأ أثناء تحديث المرتب اليومي.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_working_hours_submit'])) {
    try {
        $bulk_hours_raw = trim($_POST['bulk_working_hours'] ?? '');

        if ($bulk_hours_raw === '' || !is_numeric($bulk_hours_raw)) {
            $error_message = 'من فضلك أدخل عدد ساعات صحيح.';
        } else {
            $bulk_hours = round((float) $bulk_hours_raw, 2);

            if ($bulk_hours <= 0 || $bulk_hours > 24) {
                $error_message = 'عدد الساعات يجب أن يكون أكبر من صفر وحتى 24 ساعة.';
            } else {
                $stmt = $db->prepare("UPDATE employees SET working_hours = ? WHERE is_deleted = 0");
                $stmt->execute([$bulk_hours]);
                $updated_count = $stmt->rowCount();

                $db->exec("UPDATE employees SET overtime_hourly_rate = ROUND((daily_salary / NULLIF(working_hours, 0)) * 1.5, 2) WHERE is_deleted = 0 AND employee_type = 'regular'");

                header('Location: employees_index.php?bulk_success=hours&count=' . $updated_count);
                exit;
            }
        }
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث ساعات العمل الجماعي: " . $e->getMessage() . "\n", FILE_APPEND);
        $error_message = 'حدث خطأ أثناء تحديث ساعات العمل اليومية.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    try {
        $employee_id = $_POST['delete_id'];

        $stmt = $db->prepare("
            SELECT 
                (SELECT COUNT(*) FROM attendance WHERE employee_id = ?) as attendance_count,
                (SELECT COUNT(*) FROM salaries WHERE employee_id = ?) as salaries_count,
                (SELECT COUNT(*) FROM employee_advances WHERE employee_id = ?) as advances_count,
                (SELECT COUNT(*) FROM salary_transactions WHERE employee_id = ?) as transactions_count
        ");
        $stmt->execute([$employee_id, $employee_id, $employee_id, $employee_id]);
        $counts = $stmt->fetch(PDO::FETCH_ASSOC);

        $has_related_data = $counts['attendance_count'] > 0 || $counts['salaries_count'] > 0 || 
                           $counts['advances_count'] > 0 || $counts['transactions_count'] > 0;

        if ($has_related_data && !isset($_POST['confirm_delete'])) {
            $_SESSION['delete_employee_id'] = $employee_id;
            $_SESSION['has_related_data'] = true;
            header('Location: employees_index.php?confirm_needed=1');
            exit;
        } else {
            $stmt = $db->prepare("SELECT * FROM employees WHERE id = ?");
            $stmt->execute([$employee_id]);
            $employee = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($employee) {
                $stmt = $db->prepare("
                    INSERT INTO deleted_employees (id, name, phone, working_hours, daily_salary, address, job_title, overtime_hourly_rate, employee_type, transport_amount, gender, deleted_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $employee['id'], $employee['name'], $employee['phone'], $employee['working_hours'],
                    $employee['daily_salary'], $employee['address'], $employee['job_title'],
                    $employee['overtime_hourly_rate'], $employee['employee_type'], $employee['transport_amount'], $employee['gender'], date('Y-m-d')
                ]);

                $stmt = $db->prepare("UPDATE employees SET is_deleted = 1 WHERE id = ?");
                $stmt->execute([$employee_id]);

                $success_message = 'تم حذف العامل بنجاح';
            } else {
                $error_message = 'العامل غير موجود';
            }
        }
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في حذف العامل: " . $e->getMessage() . "\n", FILE_APPEND);
        $error_message = 'حدث خطأ غير معروف';
    }
}

try {
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    if ($search !== '') {
        $stmt = $db->prepare("SELECT * FROM employees WHERE name LIKE ? AND is_deleted = 0");
        $stmt->execute(["%$search%"]);
        $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt_count = $db->prepare("SELECT COUNT(*) FROM employees WHERE name LIKE ? AND is_deleted = 0");
        $stmt_count->execute(["%$search%"]);
        $total_employees = $stmt_count->fetchColumn();
    } else {
        $employees = $db->query("SELECT * FROM employees WHERE is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC);
        $total_employees = $db->query("SELECT COUNT(*) FROM employees WHERE is_deleted = 0")->fetchColumn();
    }
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات العمال: " . $e->getMessage() . "\n", FILE_APPEND);
    $employees = [];
    $total_employees = 0;
}

$regular_count = 0;
$production_count = 0;
$male_count = 0;
$female_count = 0;
$total_daily_salary = 0;

if (!empty($employees)) {
    foreach ($employees as $emp) {
        if (($emp['employee_type'] ?? '') === 'production') {
            $production_count++;
        } else {
            $regular_count++;
        }
        if (($emp['gender'] ?? '') === 'female') {
            $female_count++;
        } else {
            $male_count++;
        }
        $total_daily_salary += (float)($emp['daily_salary'] ?? 0);
    }
}
$avg_daily_salary = !empty($employees) ? round($total_daily_salary / count($employees), 2) : 0;
?>

<main class="settings-container">
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-users-cog"></i> إدارة العاملين</h1>
            <p class="page-subtitle">متابعة بيانات العمال وساعات العمل وتحديث المرتبات والكشوفات بكل سهولة.</p>
        </div>
        <div class="top-actions">
            <a href="employees_add.php" class="btn btn-primary">
                <i class="fas fa-user-plus"></i> <span>إضافة عامل</span>
            </a>
            <a href="employees_print.php" class="btn btn-secondary" target="_blank">
                <i class="fas fa-print"></i> <span>طباعة الكشف</span>
            </a>
            <a href="deleted_employees.php" class="btn btn-secondary">
                <i class="fas fa-user-slash"></i> <span>العمال المحذوفين</span>
            </a>
            <button type="button" class="btn btn-secondary toggle-options" id="toggle_bulk_options">
                <i class="fas fa-sliders-h"></i> <span>تعديل جماعي</span>
            </button>
        </div>
    </div>
    
    <?php if ($error_message): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-circle"></i>
            <div><?php echo htmlspecialchars($error_message); ?></div>
        </div>
    <?php elseif ($success_message): ?>
        <div class="alert alert-success mb-4">
            <i class="fas fa-check-circle"></i>
            <div><?php echo htmlspecialchars($success_message); ?></div>
        </div>
    <?php elseif (isset($_GET['confirm_needed']) && isset($_SESSION['has_related_data'])): ?>
        <div class="alert alert-warning mb-4" style="background-color: var(--warning-light); border: 1px solid var(--warning); color: var(--text-primary); padding: var(--space-4);">
            <div style="margin-bottom: var(--space-3); font-weight: 600;">
                <i class="fas fa-exclamation-triangle" style="color: var(--warning);"></i>
                هذا العامل لديه بيانات مرتبطة (حضور، مرتبات، سُلف، أو معاملات). هل أنت متأكد تماماً من رغبتك في حذفه؟
            </div>
            <form method="POST" style="display:inline-flex; gap: var(--space-2);">
                <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($_SESSION['delete_employee_id']); ?>">
                <input type="hidden" name="confirm_delete" value="1">
                <button type="submit" class="btn btn-danger"><i class="fas fa-check"></i> نعم، حذف العامل</button>
                <a href="employees_index.php" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
            </form>
        </div>
    <?php endif; ?>

    <!-- KPI Metrics Grid -->
    <div class="stats-grid mb-5">
        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fas fa-users"></i>
            </div>
            <div class="info">
                <p>إجمالي العاملين</p>
                <h3><?php echo number_format($total_employees); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">عامل</span></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon success">
                <i class="fas fa-user-check"></i>
            </div>
            <div class="info">
                <p>عمال عاديين</p>
                <h3><?php echo number_format($regular_count); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">(<?php echo number_format($production_count); ?> إنتاج)</span></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            <div class="info">
                <p>متوسط الراتب اليومي</p>
                <h3><?php echo number_format($avg_daily_salary, 2); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">ج.م</span></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon female">
                <i class="fas fa-venus-mars"></i>
            </div>
            <div class="info">
                <p>النوع (ذكور / إناث)</p>
                <h3><?php echo number_format($male_count); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">ذكر / <?php echo number_format($female_count); ?> أنثى</span></h3>
            </div>
        </div>
    </div>

    <!-- Collapsible Bulk Operations Drawer -->
    <div class="bulk-forms is-hidden mb-5" id="bulk_options_panel">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--space-3); border-bottom: 1px solid var(--border-color); padding-bottom: var(--space-2);">
            <div style="font-weight: 700; color: var(--text-primary); font-size: var(--font-size-md);">
                <i class="fas fa-sliders-h" style="color: var(--primary);"></i> لوحة التعديلات الجماعية لجميع العاملين
            </div>
            <span style="font-size: var(--font-size-xs); color: var(--text-muted);">تؤثر هذه التعديلات على كافة العمال غير المحذوفين</span>
        </div>
        <div class="bulk-forms-grid">
            <div class="bulk-form-item">
                <div class="bulk-form-title">
                    <i class="fas fa-coins" style="color: var(--warning);"></i> تعديل الراتب اليومي
                </div>
                <form method="POST" class="bulk-salary-form" onsubmit="return confirm('هل تريد بالتأكيد تطبيق تعديل المرتب على جميع العاملين؟');">
                    <div style="display: flex; gap: var(--space-2); margin-bottom: var(--space-2);">
                        <input type="number" name="bulk_salary_adjust_amount" id="bulk_salary_adjust_amount" step="0.01" min="0.01" required placeholder="المبلغ (مثال: 25)" style="flex: 1;">
                        <select name="bulk_salary_adjust_type" required style="width: 130px;">
                            <option value="">نوع التعديل</option>
                            <option value="add">إضافة (+)</option>
                            <option value="subtract">خصم (-)</option>
                        </select>
                    </div>
                    <button type="submit" name="bulk_salary_adjust_submit" class="btn btn-primary w-100">
                        <i class="fas fa-check"></i> تطبيق على الجميع
                    </button>
                </form>
            </div>

            <div class="bulk-form-item">
                <div class="bulk-form-title">
                    <i class="fas fa-clock" style="color: var(--info);"></i> تعديل ساعات العمل اليومية
                </div>
                <form method="POST" class="bulk-hours-form" onsubmit="return confirm('هل تريد بالتأكيد تطبيق عدد الساعات الجديد على جميع العاملين؟');">
                    <div style="display: flex; gap: var(--space-2); margin-bottom: var(--space-2);">
                        <input type="number" name="bulk_working_hours" id="bulk_working_hours" step="0.5" min="0.5" max="24" required placeholder="عدد الساعات (مثال: 8)" style="flex: 1;">
                    </div>
                    <button type="submit" name="bulk_working_hours_submit" class="btn btn-primary w-100">
                        <i class="fas fa-check"></i> تطبيق على الجميع
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Search & Filter Toolbar -->
    <div class="toolbar-card">
        <form method="GET" style="display: flex; gap: var(--space-3); flex: 1; flex-wrap: wrap; align-items: center;">
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" name="search" placeholder="ابحث باسم العامل أو جزء منه..." value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-search"></i> <span>بحث</span>
            </button>
            <?php if ($search !== ''): ?>
                <a href="employees_index.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> <span>إلغاء البحث</span>
                </a>
            <?php endif; ?>
        </form>
        <div style="font-size: var(--font-size-sm); color: var(--text-muted); font-weight: 600;">
            <i class="fas fa-list-ol"></i> معروض الآن: <?php echo count($employees); ?> عامل
        </div>
    </div>

    <!-- Employees Data Table Card -->
    <div class="card table-card" style="padding: 0; overflow: hidden;">
        <div class="table-wrap">
            <table class="table-striped employees-data-table">
                <thead>
                    <tr>
                        <th style="width: 80px;"><i class="fas fa-id-badge"></i> ID</th>
                        <th><i class="fas fa-user"></i> اسم العامل</th>
                        <th><i class="fas fa-venus-mars"></i> الجنس</th>
                        <th><i class="fas fa-briefcase"></i> نوع العمل</th>
                        <th><i class="fas fa-pound-sign"></i> الراتب اليومي</th>
                        <th><i class="fas fa-clock"></i> ساعات العمل</th>
                        <th><i class="fas fa-hourglass-half"></i> الأوفر تايم</th>
                        <th><i class="fas fa-bus"></i> المواصلات</th>
                        <th><i class="fas fa-phone"></i> رقم الهاتف</th>
                        <th><i class="fas fa-location-dot"></i> العنوان</th>
                        <th style="width: 160px;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($employees)): ?>
                        <?php foreach ($employees as $employee): ?>
                        <tr>
                            <td>
                                <span class="badge" style="background: rgba(30, 58, 138, 0.08); color: var(--primary); font-weight: 700; font-family: var(--font-family-mono); padding: 4px 8px; border-radius: var(--radius-xs);">
                                    #<?php echo htmlspecialchars($employee['id']); ?>
                                </span>
                            </td>
                            <td style="text-align: right; font-weight: 700;">
                                <?php echo htmlspecialchars($employee['name']); ?>
                                <?php if (!empty($employee['job_title'])): ?>
                                    <div style="font-size: 0.75rem; font-weight: normal; color: var(--text-muted);"><?php echo htmlspecialchars($employee['job_title']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($employee['gender'] === 'female'): ?>
                                    <span class="badge badge-female"><i class="fas fa-female"></i> أنثى</span>
                                <?php else: ?>
                                    <span class="badge badge-male"><i class="fas fa-male"></i> ذكر</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (($employee['employee_type'] ?? '') === 'production'): ?>
                                    <span class="badge badge-production">إنتاج</span>
                                <?php else: ?>
                                    <span class="badge badge-regular">عادي</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight: 700; color: var(--text-primary);"><?php echo number_format($employee['daily_salary'], 2); ?> ج.م</td>
                            <td><?php echo number_format($employee['working_hours'], 1); ?> س</td>
                            <td>
                                <?php echo $employee['overtime_hourly_rate'] ? number_format($employee['overtime_hourly_rate'], 2) . ' ج.م' : '-'; ?>
                            </td>
                            <td><?php echo number_format($employee['transport_amount'] ?? 0, 2); ?> ج.م</td>
                            <td>
                                <?php if (!empty($employee['phone'])): ?>
                                    <span dir="ltr" style="font-family: var(--font-family-mono); font-size: 0.85rem;"><?php echo htmlspecialchars($employee['phone']); ?></span>
                                <?php else: ?>
                                    <span style="color: var(--text-muted);">-</span>
                                <?php endif; ?>
                            </td>
                            <td style="max-width: 160px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?php echo htmlspecialchars($employee['address'] ?: ''); ?>">
                                <?php echo htmlspecialchars($employee['address'] ?: '-'); ?>
                            </td>
                            <td class="actions-cell">
                                <div style="display: inline-flex; gap: 6px; align-items: center; justify-content: center;">
                                    <a href="employees_edit.php?id=<?php echo urlencode($employee['id']); ?>" class="btn btn-sm btn-primary" title="تعديل بيانات العامل">
                                        <i class="fas fa-edit"></i> <span>تعديل</span>
                                    </a>
                                    <form method="POST" style="display:inline; margin: 0;">
                                        <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($employee['id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('هل أنت متأكد من حذف هذا العامل؟');" title="حذف العامل">
                                            <i class="fas fa-trash-alt"></i> <span>حذف</span>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="11" style="padding: var(--space-6); color: var(--text-muted);">
                                <i class="fas fa-user-slash" style="font-size: 2rem; margin-bottom: var(--space-2); display: block; opacity: 0.5;"></i>
                                لا يوجد عاملون مطابقون للبحث الحالي.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div style="padding: var(--space-3) var(--space-4); background-color: var(--bg-subtle); border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; font-size: var(--font-size-sm); color: var(--text-muted);">
            <div><i class="fas fa-info-circle"></i> عدد السجلات: <?php echo count($employees); ?> من إجمالي <?php echo $total_employees; ?> عامل</div>
            <div>Sara Tex ERP</div>
        </div>
    </div>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/employees_index.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>