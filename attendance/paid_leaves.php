<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$error_message = '';
$success_message = '';
$info_message = '';

function isValidDateYmd($date)
{
    $date_obj = DateTime::createFromFormat('Y-m-d', $date);
    return $date_obj && $date_obj->format('Y-m-d') === $date;
}

$today = date('Y-m-d');
$selected_from_date = $_POST['from_date'] ?? $_GET['from_date'] ?? $_POST['date'] ?? $_GET['date'] ?? $today;
$selected_to_date = $_POST['to_date'] ?? $_GET['to_date'] ?? $selected_from_date;
$selected_employee_ids = $_POST['employee_ids'] ?? [];
$selected_employee_ids = array_values(array_unique(array_filter($selected_employee_ids, function ($id) {
    return is_string($id) && preg_match('/^E\d{4}$/', $id);
})));

$list_search = trim($_GET['list_search'] ?? '');
$list_from = $_GET['list_from'] ?? '';
$list_to = $_GET['list_to'] ?? '';

try {
    // تم تعديل الترتيب هنا ليكون بالـ ID بدلاً من الاسم
    $employees_stmt = $db->query("SELECT id, name, employee_type, working_hours FROM employees WHERE is_deleted = 0 ORDER BY id");
    $employees = $employees_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب العمال بصفحة الإجازات المدفوعة: " . $e->getMessage() . "\n", FILE_APPEND);
    $employees = [];
    $error_message = 'تعذر تحميل قائمة العاملين.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_paid_leave') {
        $employee_ids = $selected_employee_ids;
        $from_date = $selected_from_date;
        $to_date = $selected_to_date;
        $is_valid_from_date = isValidDateYmd($from_date);
        $is_valid_to_date = isValidDateYmd($to_date);

        if (empty($employee_ids)) {
            $error_message = 'من فضلك اختر عامل واحد على الأقل.';
        } elseif (!$is_valid_from_date || !$is_valid_to_date) {
            $error_message = 'صيغة التاريخ غير صحيحة.';
        } elseif ($from_date > $to_date) {
            $error_message = 'تاريخ البداية يجب أن يكون قبل أو يساوي تاريخ النهاية.';
        } else {
            try {
                $start_period = new DateTime($from_date);
                $end_period = new DateTime($to_date);
                $day_count = $start_period->diff($end_period)->days + 1;

                if ($day_count > 90) {
                    $error_message = 'لا يمكن إضافة إجازات لأكثر من 90 يوم مرة واحدة.';
                } else {
                    $settings_stmt = $db->prepare("SELECT production_required_check_in, regular_required_check_in FROM settings WHERE id = 1");
                    $settings_stmt->execute();
                    $settings = $settings_stmt->fetch(PDO::FETCH_ASSOC);

                    $production_start = !empty($settings['production_required_check_in']) ? $settings['production_required_check_in'] : '08:00:00';
                    $regular_start = !empty($settings['regular_required_check_in']) ? $settings['regular_required_check_in'] : '08:00:00';

                    $employee_stmt = $db->prepare("SELECT id, employee_type, working_hours FROM employees WHERE id = ? AND is_deleted = 0");
                    $existing_stmt = $db->prepare("SELECT id, attendance_type FROM attendance WHERE employee_id = ? AND DATE(date) = ? ORDER BY id DESC LIMIT 1");
                    $insert_stmt = $db->prepare("INSERT INTO attendance (employee_id, date, check_in, check_out, overtime_hours, late_hours, attendance_type) VALUES (?, ?, ?, ?, 0, 0, 'paid_leave')");
                    $update_stmt = $db->prepare("UPDATE attendance SET date = ?, check_in = ?, check_out = ?, overtime_hours = 0, late_hours = 0, attendance_type = 'paid_leave' WHERE id = ?");

                    $inserted_count = 0;
                    $updated_count = 0;
                    $skipped_count = 0;

                    $db->beginTransaction();

                    foreach ($employee_ids as $employee_id) {
                        $employee_stmt->execute([$employee_id]);
                        $employee = $employee_stmt->fetch(PDO::FETCH_ASSOC);

                        if (!$employee) {
                            continue;
                        }

                        $working_hours = isset($employee['working_hours']) ? (float) $employee['working_hours'] : 8;
                        if ($working_hours <= 0) {
                            $working_hours = 8;
                        }

                        $start_time = ($employee['employee_type'] ?? 'regular') === 'production' ? $production_start : $regular_start;
                        $start_dt = DateTime::createFromFormat('H:i:s', $start_time) ?: DateTime::createFromFormat('H:i', $start_time);
                        if (!$start_dt) {
                            $start_dt = DateTime::createFromFormat('H:i:s', '08:00:00');
                        }

                        $minutes = (int) round($working_hours * 60);
                        $end_dt = clone $start_dt;
                        $end_dt->modify('+' . $minutes . ' minutes');

                        $check_in = $start_dt->format('H:i:s');
                        $check_out = $end_dt->format('H:i:s');

                        $cursor_date = new DateTime($from_date);
                        while ($cursor_date->format('Y-m-d') <= $to_date) {
                            $target_date = $cursor_date->format('Y-m-d');
                            $existing_stmt->execute([$employee_id, $target_date]);
                            $existing_attendance = $existing_stmt->fetch(PDO::FETCH_ASSOC);

                            if ($existing_attendance && ($existing_attendance['attendance_type'] ?? 'present') === 'paid_leave') {
                                $skipped_count++;
                                $cursor_date->modify('+1 day');
                                continue;
                            }

                            if ($existing_attendance) {
                                $update_stmt->execute([$target_date, $check_in, $check_out, (int) $existing_attendance['id']]);
                                $updated_count++;
                            } else {
                                $insert_stmt->execute([$employee_id, $target_date, $check_in, $check_out]);
                                $inserted_count++;
                            }

                            $cursor_date->modify('+1 day');
                        }
                    }

                    $db->commit();

                    $affected_total = $inserted_count + $updated_count;
                    if ($affected_total > 0 || $skipped_count > 0) {
                        $success_message = 'تمت معالجة الإجازات المدفوعة بنجاح. جديد: ' . $inserted_count . '، تحديث: ' . $updated_count . '، متجاهل (موجود مسبقاً): ' . $skipped_count . '.';
                    } else {
                        $error_message = 'لم يتم تطبيق أي تغيير. تأكد من اختيار عمال صالحين.';
                    }
                }
            } catch (PDOException $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                file_put_contents(__DIR__ . '/../debug.log', "خطأ في تسجيل الإجازات المدفوعة: " . $e->getMessage() . "\n", FILE_APPEND);
                $error_message = 'حدث خطأ أثناء إضافة الإجازة المدفوعة.';
            }
        }
    } elseif ($action === 'delete_paid_leave') {
        $leave_id = isset($_POST['leave_id']) ? (int) $_POST['leave_id'] : 0;
        if ($leave_id <= 0) {
            $error_message = 'رقم الإجازة غير صالح.';
        } else {
            try {
                $delete_stmt = $db->prepare("DELETE FROM attendance WHERE id = ? AND attendance_type = 'paid_leave'");
                $delete_stmt->execute([$leave_id]);
                if ($delete_stmt->rowCount() > 0) {
                    $success_message = 'تم حذف الإجازة المدفوعة بنجاح.';
                } else {
                    $error_message = 'لم يتم العثور على الإجازة المطلوبة.';
                }
            } catch (PDOException $e) {
                file_put_contents(__DIR__ . '/../debug.log', "خطأ في حذف إجازة مدفوعة: " . $e->getMessage() . "\n", FILE_APPEND);
                $error_message = 'حدث خطأ أثناء حذف الإجازة.';
            }
        }
    } elseif ($action === 'bulk_delete_paid_leave') {
        $leave_ids = $_POST['leave_ids'] ?? [];
        $leave_ids = array_values(array_unique(array_filter(array_map('intval', (array) $leave_ids), function ($id) {
            return $id > 0;
        })));

        if (empty($leave_ids)) {
            $error_message = 'اختر الإجازات التي تريد حذفها أولاً.';
        } else {
            try {
                $placeholders = implode(',', array_fill(0, count($leave_ids), '?'));
                $delete_stmt = $db->prepare("DELETE FROM attendance WHERE attendance_type = 'paid_leave' AND id IN ($placeholders)");
                $delete_stmt->execute($leave_ids);
                $deleted_rows = $delete_stmt->rowCount();

                if ($deleted_rows > 0) {
                    $success_message = 'تم حذف عدد ' . $deleted_rows . ' إجازة مدفوعة بنجاح.';
                } else {
                    $error_message = 'لم يتم حذف أي إجازة. قد تكون حُذفت مسبقاً.';
                }
            } catch (PDOException $e) {
                file_put_contents(__DIR__ . '/../debug.log', "خطأ في الحذف الجماعي للإجازات المدفوعة: " . $e->getMessage() . "\n", FILE_APPEND);
                $error_message = 'حدث خطأ أثناء الحذف الجماعي.';
            }
        }
    } elseif ($action === 'merge_paid_leave_duplicates') {
        try {
            $db->beginTransaction();

            $merge_stmt = $db->prepare("\n                DELETE a1 FROM attendance a1\n                INNER JOIN attendance a2\n                    ON a1.attendance_type = 'paid_leave'\n                    AND a2.attendance_type = 'paid_leave'\n                    AND a1.employee_id <=> a2.employee_id\n                    AND DATE(a1.date) = DATE(a2.date)\n                    AND a1.id > a2.id\n            ");
            $merge_stmt->execute();
            $deleted_duplicates = $merge_stmt->rowCount();

            $db->commit();

            if ($deleted_duplicates > 0) {
                $success_message = 'تم الدمج بنجاح وحذف ' . $deleted_duplicates . ' سجل مكرر، مع الإبقاء على سجل واحد لكل عامل في كل يوم.';
            } else {
                $info_message = 'لا توجد سجلات مكررة للدمج حالياً.';
            }
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            file_put_contents(__DIR__ . '/../debug.log', "خطأ في دمج الإجازات المدفوعة المكررة: " . $e->getMessage() . "\n", FILE_APPEND);
            $error_message = 'حدث خطأ أثناء تنفيذ الدمج.';
        }
    }
}

$single_day_view = isValidDateYmd($selected_from_date) && isValidDateYmd($selected_to_date) && $selected_from_date === $selected_to_date;
$employees_paid_leave_today = [];
if ($single_day_view) {
    try {
        $paid_today_stmt = $db->prepare("SELECT DISTINCT employee_id FROM attendance WHERE attendance_type = 'paid_leave' AND DATE(date) = ?");
        $paid_today_stmt->execute([$selected_from_date]);
        $employees_paid_leave_today = $paid_today_stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب موظفي إجازة اليوم: " . $e->getMessage() . "\n", FILE_APPEND);
    }
}

$filters = [];
$params = [];

if ($list_search !== '') {
    $filters[] = "(e.name LIKE ? OR a.employee_id LIKE ?)";
    $like_value = '%' . $list_search . '%';
    $params[] = $like_value;
    $params[] = $like_value;
}

if (isValidDateYmd($list_from)) {
    $filters[] = 'DATE(a.date) >= ?';
    $params[] = $list_from;
}

if (isValidDateYmd($list_to)) {
    $filters[] = 'DATE(a.date) <= ?';
    $params[] = $list_to;
}

$where_clause = '';
if (!empty($filters)) {
    $where_clause = ' AND ' . implode(' AND ', $filters);
}

$paid_leaves = [];
try {
    $paid_leaves_sql = "
        SELECT a.id, a.employee_id, e.name AS employee_name, DATE(a.date) AS leave_date, a.check_in, a.check_out
        FROM attendance a
        LEFT JOIN employees e ON e.id = a.employee_id
        WHERE a.attendance_type = 'paid_leave' $where_clause
        ORDER BY DATE(a.date) DESC, a.id DESC
        LIMIT 1000
    ";
    $paid_leaves_stmt = $db->prepare($paid_leaves_sql);
    $paid_leaves_stmt->execute($params);
    $paid_leaves = $paid_leaves_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب قائمة الإجازات المدفوعة: " . $e->getMessage() . "\n", FILE_APPEND);
    $error_message = $error_message ?: 'تعذر تحميل قائمة الإجازات المدفوعة.';
}

?>

<main>
    <h1><i class="fas fa-calendar-check"></i> الاجازات المدفوعة</h1>

    <div class="actions">
        <a href="attendance_index.php" class="btn"><i class="fas fa-arrow-right"></i> رجوع للحضور</a>
    </div>

    <?php if ($error_message): ?>
        <p class="error"><?php echo htmlspecialchars($error_message); ?></p>
    <?php endif; ?>

    <?php if ($success_message): ?>
        <p class="success"><?php echo htmlspecialchars($success_message); ?></p>
    <?php endif; ?>

    <?php if ($info_message): ?>
        <p class="info"><?php echo htmlspecialchars($info_message); ?></p>
    <?php endif; ?>

    <form method="POST" id="paid_leave_form">
        <input type="hidden" name="action" value="add_paid_leave">

        <div class="grid-2">
            <div class="form-group">
                <label for="from_date"><i class="fas fa-calendar-alt"></i> من تاريخ</label>
                <input type="date" name="from_date" id="from_date" required value="<?php echo htmlspecialchars($selected_from_date); ?>">
            </div>
            <div class="form-group">
                <label for="to_date"><i class="fas fa-calendar-alt"></i> إلى تاريخ</label>
                <input type="date" name="to_date" id="to_date" required value="<?php echo htmlspecialchars($selected_to_date); ?>">
            </div>
        </div>

        <h2><i class="fas fa-users"></i> اختر العمال</h2>
        <div class="form-group">
            <label for="employee_search">بحث داخل العمال</label>
            <input type="text" id="employee_search" placeholder="اكتب الاسم أو الكود...">
        </div>
        <div class="select-controls">
            <button type="button" class="btn" id="select_all_btn"><i class="fas fa-check-square"></i> تحديد الكل</button>
            <button type="button" class="btn" id="clear_all_btn"><i class="fas fa-square"></i> إلغاء تحديد الكل</button>
        </div>

        <div class="employee-list">
            <?php if (!empty($employees)): ?>
                <?php foreach ($employees as $employee): ?>
                    <?php
                        $emp_id = $employee['id'];
                        $already_paid_leave_today = in_array($emp_id, $employees_paid_leave_today, true);
                        $is_checked = in_array($emp_id, $selected_employee_ids, true);
                    ?>
                    <label class="employee-item">
                        <input
                            type="checkbox"
                            name="employee_ids[]"
                            value="<?php echo htmlspecialchars($emp_id); ?>"
                            <?php echo $is_checked ? 'checked' : ''; ?>
                            <?php echo $single_day_view && $already_paid_leave_today ? 'disabled' : ''; ?>
                        >
                        <span>
                            <?php echo htmlspecialchars($employee['name']); ?> (<?php echo htmlspecialchars($emp_id); ?>)
                            <?php if ($single_day_view && $already_paid_leave_today): ?>
                                <span class="badge">لديه إجازة في هذا اليوم</span>
                            <?php endif; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            <?php else: ?>
                <p>لا يوجد عمال متاحون.</p>
            <?php endif; ?>
        </div>

        <button type="submit" name="add_paid_leave" class="btn" onclick="return confirm('هل تريد إضافة إجازة مدفوعة للعمال المختارين في هذا التاريخ؟');">
            <i class="fas fa-plus-circle"></i> إضافة الإجازة المدفوعة
        </button>
    </form>

    <h2 class="section-title"><i class="fas fa-list"></i> إدارة كل الإجازات المدفوعة</h2>

    <form method="GET" class="search-controls">
        <div class="form-group">
            <label for="list_search">بحث بالاسم أو الكود</label>
            <input type="text" id="list_search" name="list_search" value="<?php echo htmlspecialchars($list_search); ?>" placeholder="مثال: أحمد أو E0001">
        </div>
        <div class="form-group">
            <label for="list_from">من تاريخ</label>
            <input type="date" id="list_from" name="list_from" value="<?php echo htmlspecialchars($list_from); ?>">
        </div>
        <div class="form-group">
            <label for="list_to">إلى تاريخ</label>
            <input type="date" id="list_to" name="list_to" value="<?php echo htmlspecialchars($list_to); ?>">
        </div>
        <button type="submit" class="btn"><i class="fas fa-search"></i> بحث</button>
    </form>

    <form method="POST" style="margin-bottom: 12px;">
        <input type="hidden" name="action" value="merge_paid_leave_duplicates">
        <button type="submit" class="btn" onclick="return confirm('هل تريد دمج السجلات المكررة بحيث يبقى لكل عامل سجل واحد فقط في كل يوم؟');">
            <i class="fas fa-compress-arrows-alt"></i> دمج
        </button>
    </form>

    <form method="POST">
        <input type="hidden" name="action" value="bulk_delete_paid_leave">

        <div class="select-controls" style="margin-bottom: 12px;">
            <button type="button" class="btn" id="select_all_leaves_btn"><i class="fas fa-check-square"></i> تحديد كل النتائج</button>
            <button type="button" class="btn" id="clear_all_leaves_btn"><i class="fas fa-square"></i> إلغاء تحديد النتائج</button>
            <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i> حذف المحدد</button>
        </div>

        <div class="table-wrapper">
            <table id="paid_leaves_table">
                <thead>
                    <tr>
                        <th>تحديد</th>
                        <th>الكود</th>
                        <th>اسم العامل</th>
                        <th>تاريخ الإجازة</th>
                        <th>دخول</th>
                        <th>خروج</th>
                        <th>إجراء</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($paid_leaves)): ?>
                        <?php foreach ($paid_leaves as $leave): ?>
                            <tr>
                                <td>
                                    <input type="checkbox" class="leave-checkbox" name="leave_ids[]" value="<?php echo (int) $leave['id']; ?>">
                                </td>
                                <td><?php echo htmlspecialchars($leave['employee_id'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($leave['employee_name'] ?? 'غير معروف'); ?></td>
                                <td><?php echo htmlspecialchars($leave['leave_date']); ?></td>
                                <td><?php echo !empty($leave['check_in']) ? htmlspecialchars(date('h:i A', strtotime($leave['check_in']))) : '-'; ?></td>
                                <td><?php echo !empty($leave['check_out']) ? htmlspecialchars(date('h:i A', strtotime($leave['check_out']))) : '-'; ?></td>
                                <td>
                                    <div class="table-actions">
                                        <button
                                            type="submit"
                                            class="btn btn-danger delete-single-btn"
                                            name="action"
                                            value="delete_paid_leave"
                                            data-leave-id="<?php echo (int) $leave['id']; ?>"
                                        >
                                            <i class="fas fa-trash"></i> حذف
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7">لا توجد إجازات مدفوعة مطابقة للبحث.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <input type="hidden" name="leave_id" id="single_leave_id" value="">
    </form>

    <p class="hint">يعرض الجدول آخر 1000 سجل إجازة مدفوعة.</p>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/paid_leaves.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>