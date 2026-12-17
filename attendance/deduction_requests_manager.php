<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];
$employees = [];
$deduction_requests = [];
$edit_request = null;

$employee_id = $_GET['employee_id'] ?? '';
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';
$search = trim($_GET['search'] ?? '');

try {
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // جلب قائمة الموظفين
    $stmt = $db->prepare("SELECT id, name FROM employees WHERE is_deleted = 0 ORDER BY name ASC");
    $stmt->execute();
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // معالجة تعديل سجل استئذان
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_id'])) {
        $edit_id = (int)($_POST['edit_id'] ?? 0);
        $emp_form_id = trim($_POST['employee_id'] ?? '');
        $date = trim($_POST['date'] ?? '');
        $deduct_from = trim($_POST['deduct_from'] ?? '');
        $deduct_to = trim($_POST['deduct_to'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($emp_form_id === '') {
            $errors[] = 'الرجاء اختيار الموظف.';
        }

        if ($date === '') {
            $errors[] = 'التاريخ مطلوب.';
        }

        if (!$deduct_from || !preg_match('/^\d{2}:\d{2}$/', $deduct_from)) {
            $errors[] = 'وقت البداية غير صالح.';
        }

        if (!$deduct_to || !preg_match('/^\d{2}:\d{2}$/', $deduct_to)) {
            $errors[] = 'وقت النهاية غير صالح.';
        }

        if (empty($errors)) {
            $deduct_from_time = DateTime::createFromFormat('H:i', $deduct_from);
            $deduct_to_time   = DateTime::createFromFormat('H:i', $deduct_to);

            if ($deduct_from_time === false || $deduct_to_time === false) {
                $errors[] = 'تنسيق وقت الاستئذان غير صحيح.';
            } else {
                if ($deduct_to_time <= $deduct_from_time) {
                    $deduct_to_time->modify('+1 day');
                }

                $diffSeconds = $deduct_to_time->getTimestamp() - $deduct_from_time->getTimestamp();
                $deducted_hours = $diffSeconds > 0 ? ($diffSeconds / 3600) : 0;

                // التحقق من التداخل
                $stmt = $db->prepare("
                    SELECT COUNT(*)
                    FROM deduction_requests
                    WHERE employee_id = ?
                      AND date = ?
                      AND id != ?
                      AND (
                        (deduct_from <= ? AND deduct_to >= ?)
                        OR (deduct_from <= ? AND deduct_to >= ?)
                        OR (deduct_from >= ? AND deduct_from <= ?)
                      )
                ");

                $stmt->execute([
                    $emp_form_id,
                    $date,
                    $edit_id,
                    $deduct_from_time->format('H:i:s'),
                    $deduct_to_time->format('H:i:s'),
                    $deduct_from_time->format('H:i:s'),
                    $deduct_to_time->format('H:i:s'),
                    $deduct_from_time->format('H:i:s'),
                    $deduct_to_time->format('H:i:s')
                ]);

                if ((int)$stmt->fetchColumn() > 0) {
                    $errors[] = 'يوجد تداخل مع طلب استئذان آخر في نفس الفترة لهذا الموظف.';
                } else {
                    $stmt = $db->prepare("
                        UPDATE deduction_requests
                        SET employee_id = ?, date = ?, deduct_from = ?, deduct_to = ?, deducted_hours = ?, notes = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $emp_form_id,
                        $date,
                        $deduct_from_time->format('H:i:s'),
                        $deduct_to_time->format('H:i:s'),
                        $deducted_hours,
                        $notes,
                        $edit_id
                    ]);

                    $_SESSION['success'] = 'تم تعديل سجل الاستئذان بنجاح.';
                    header("Location: deduction_requests_manager.php?employee_id=" . urlencode($employee_id) . "&start_date=" . urlencode($start_date) . "&end_date=" . urlencode($end_date) . "&search=" . urlencode($search));
                    exit;
                }
            }
        }

        $_SESSION['errors'] = $errors;
    }

    // معالجة حذف سجل استئذان
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
        $delete_id = (int)($_POST['delete_id'] ?? 0);

        $stmt = $db->prepare("DELETE FROM deduction_requests WHERE id = ?");
        $stmt->execute([$delete_id]);

        $_SESSION['success'] = 'تم حذف سجل الاستئذان بنجاح.';
        header("Location: deduction_requests_manager.php?employee_id=" . urlencode($employee_id) . "&start_date=" . urlencode($start_date) . "&end_date=" . urlencode($end_date) . "&search=" . urlencode($search));
        exit;
    }

    // جلب السجلات
    $query = "
        SELECT dr.id, dr.employee_id, e.name, dr.date, dr.deduct_from, dr.deduct_to, dr.deducted_hours, dr.notes
        FROM deduction_requests dr
        JOIN employees e ON dr.employee_id = e.id
        WHERE e.is_deleted = 0
    ";

    $params = [];

    if ($employee_id !== '') {
        $query .= " AND dr.employee_id = ?";
        $params[] = $employee_id;
    }

    if ($start_date !== '') {
        $query .= " AND dr.date >= ?";
        $params[] = $start_date;
    }

    if ($end_date !== '') {
        $query .= " AND dr.date <= ?";
        $params[] = $end_date;
    }

    if ($search !== '') {
        $query .= " AND (e.name LIKE ? OR dr.employee_id LIKE ? OR COALESCE(dr.notes, '') LIKE ?)";
        $search_like = "%{$search}%";
        $params[] = $search_like;
        $params[] = $search_like;
        $params[] = $search_like;
    }

    $query .= " ORDER BY dr.date DESC, dr.id DESC";

    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $deduction_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // جلب سجل للتعديل
    if (isset($_GET['edit_id']) && $_GET['edit_id'] !== '') {
        $stmt = $db->prepare("
            SELECT id, employee_id, date, deduct_from, deduct_to, deducted_hours, notes
            FROM deduction_requests
            WHERE id = ?
        ");
        $stmt->execute([$_GET['edit_id']]);
        $edit_request = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في deduction_requests_manager.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'خطأ في قاعدة البيانات: ' . $e->getMessage();
}

$total_records = count($deduction_requests);
$active_filters = array_filter([
    $employee_id !== '' ? 'موظف محدد' : null,
    $start_date !== '' ? 'من تاريخ' : null,
    $end_date !== '' ? 'إلى تاريخ' : null,
    $search !== '' ? 'بحث نصي' : null,
]);
?>

<main class="page-wrap">
    <section class="hero-card no-print">
        <div class="hero-head">
            <div>
                <h1 class="page-title">
                    <i class="fas fa-clock"></i>
                    إدارة طلبات الاستئذان
                </h1>
                <p class="page-subtitle">
                    واجهة محسنة للعرض على جميع الشاشات، مع تجربة موبايل احترافية وواضحة.
                </p>
            </div>

            <div class="page-badges">
                <span class="pill primary">
                    <i class="fas fa-list"></i>
                    <?php echo number_format($total_records); ?> سجل
                </span>

                <?php if (!empty($active_filters)): ?>
                    <span class="pill neutral">
                        <i class="fas fa-filter"></i>
                        <?php echo htmlspecialchars(implode(' · ', $active_filters)); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <div class="msg-wrapper">
            <?php if (!empty($_SESSION['errors'])): ?>
                <div class="msg-box msg-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <div>
                        <?php foreach ($_SESSION['errors'] as $error): ?>
                            <p><?php echo htmlspecialchars($error); ?></p>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php unset($_SESSION['errors']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="msg-box msg-success">
                    <i class="fas fa-check-circle"></i>
                    <div>
                        <p><?php echo htmlspecialchars($_SESSION['success']); ?></p>
                    </div>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
        </div>

        <form method="GET">
            <div class="grid-form">
                <div class="form-element">
                    <label for="employee_id"><i class="fas fa-user"></i> الموظف المستأذن</label>
                    <div class="search-box-group">
                        <input type="text" id="filter_employee_name_search" placeholder="بحث سريع عن موظف...">
                        <select name="employee_id" id="employee_id">
                            <option value="">كل الموظفين</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo htmlspecialchars($employee['id']); ?>" <?php echo ($employee_id == $employee['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($employee['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-element">
                    <label for="start_date"><i class="fas fa-calendar-alt"></i> من تاريخ</label>
                    <input type="date" name="start_date" id="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                </div>

                <div class="form-element">
                    <label for="end_date"><i class="fas fa-calendar-alt"></i> إلى تاريخ</label>
                    <input type="date" name="end_date" id="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                </div>

                <div class="form-element">
                    <label for="search"><i class="fas fa-search"></i> كلمة بحث عامة</label>
                    <input type="text" name="search" id="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="اسم، ملاحظات، رقم موظف...">
                </div>
            </div>

            <div class="actions-flex">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i>
                    تطبيق التصفية
                </button>
            </div>
            <div class="helper-line">
                يمكنك البحث السريع باسم الموظف من الحقل العلوي ثم تطبيق التصفية مباشرة.
            </div>
        </form>
    </section>

    <?php if ($edit_request): ?>
        <section class="section-card no-print edit-anchor" id="edit-section">
            <h2 class="section-title">
                <i class="fas fa-edit"></i>
                تعديل بيانات الاستئذان
            </h2>

            <form method="POST">
                <input type="hidden" name="edit_id" value="<?php echo htmlspecialchars($edit_request['id']); ?>">

                <div class="grid-form">
                    <div class="form-element">
                        <label for="edit_employee_id"><i class="fas fa-user"></i> اسم الموظف</label>
                        <div class="search-box-group">
                            <input type="text" id="edit_employee_name_search" placeholder="تصفية أسماء الموظفين...">
                            <select name="employee_id" id="edit_employee_id" required>
                                <?php foreach ($employees as $employee): ?>
                                    <option value="<?php echo htmlspecialchars($employee['id']); ?>" <?php echo ($edit_request['employee_id'] == $employee['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($employee['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-element">
                        <label for="edit_date"><i class="fas fa-calendar"></i> تاريخ الإذن</label>
                        <input type="date" name="date" id="edit_date" value="<?php echo htmlspecialchars($edit_request['date']); ?>" required>
                    </div>

                    <div class="form-element">
                        <label for="edit_deduct_from"><i class="fas fa-clock"></i> من وقت</label>
                        <input type="time" name="deduct_from" id="edit_deduct_from" value="<?php echo htmlspecialchars(substr($edit_request['deduct_from'], 0, 5)); ?>" required>
                    </div>

                    <div class="form-element">
                        <label for="edit_deduct_to"><i class="fas fa-clock"></i> إلى وقت</label>
                        <input type="time" name="deduct_to" id="edit_deduct_to" value="<?php echo htmlspecialchars(substr($edit_request['deduct_to'], 0, 5)); ?>" required>
                    </div>

                    <div class="form-element span-all">
                        <label for="edit_notes"><i class="fas fa-comment-alt"></i> الملاحظات والسبب التفصيلي</label>
                        <textarea name="notes" id="edit_notes" rows="4"><?php echo htmlspecialchars($edit_request['notes'] ?? ''); ?></textarea>
                    </div>
                </div>

                <div class="actions-flex">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        حفظ التعديلات
                    </button>

                    <a href="deduction_requests_manager.php?employee_id=<?php echo urlencode($employee_id); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&search=<?php echo urlencode($search); ?>"
                       class="btn btn-secondary">
                        <i class="fas fa-times"></i>
                        إلغاء
                    </a>
                </div>
            </form>
        </section>

        
    <?php endif; ?>

    <section class="section-card">
        <h2 class="section-title">
            <i class="fas fa-list-alt"></i>
            سجلات الاستئذان
        </h2>

        <div class="table-shell">
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>الموظف</th>
                            <th>التاريخ</th>
                            <th>من وقت</th>
                            <th>إلى وقت</th>
                            <th>إجمالي الساعات</th>
                            <th>الملاحظات</th>
                            <th class="no-print">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($deduction_requests)): ?>
                            <?php foreach ($deduction_requests as $request): ?>
                                <tr>
                                    <td data-label="الموظف" class="cell-title">
                                        <strong><?php echo htmlspecialchars($request['name']); ?></strong>
                                    </td>

                                    <td data-label="التاريخ">
                                        <?php echo htmlspecialchars($request['date']); ?>
                                    </td>

                                    <td data-label="من وقت">
                                        <?php echo date('h:i A', strtotime($request['deduct_from'])); ?>
                                    </td>

                                    <td data-label="إلى وقت">
                                        <?php echo date('h:i A', strtotime($request['deduct_to'])); ?>
                                    </td>

                                    <td data-label="إجمالي الساعات">
                                        <span class="hours-pill">
                                            <i class="fas fa-hourglass-half"></i>
                                            <?php echo number_format((float)$request['deducted_hours'], 2); ?> ساعة
                                        </span>
                                    </td>

                                    <td data-label="الملاحظات" class="notes-cell">
                                        <?php echo htmlspecialchars($request['notes'] ?: 'لا توجد ملاحظات'); ?>
                                    </td>

                                    <td data-label="الإجراءات" class="no-print">
                                        <div class="row-buttons">
                                            <a href="deduction_requests_manager.php?edit_id=<?php echo urlencode($request['id']); ?>&employee_id=<?php echo urlencode($employee_id); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&search=<?php echo urlencode($search); ?>"
                                               class="btn btn-primary btn-sm">
                                                <i class="fas fa-edit"></i>
                                                تعديل
                                            </a>

                                            <form method="POST">
                                                <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($request['id']); ?>">
                                                <button type="submit" class="btn btn-danger btn-sm"
                                                        onclick="return confirm('هل أنت متأكد من حذف هذا السجل نهائياً؟');">
                                                    <i class="fas fa-trash"></i>
                                                    حذف
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <i class="fas fa-folder-open"></i>
                                        <div style="font-weight: 800; color: var(--text-primary); margin-bottom: 6px;">لا توجد سجلات مطابقة</div>
                                        <div>جرّب توسيع نطاق التصفية أو تغيير كلمات البحث.</div>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/deduction_requests_manager.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>