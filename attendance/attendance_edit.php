<?php
ob_start();
header('Cache-Control: no-cache, must-revalidate');
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['errors'] = ['رقم السجل غير صالح.'];
    header('Location: attendance_index.php');
    exit;
}

$record_id = $_GET['id'];
$record = null;
$errors = [];

try {
    $stmt = $db->prepare("
        SELECT 
            a.id,
            a.employee_id,
            COALESCE(e.name, de.name, 'عامل محذوف') as name,
            a.date,
            a.check_in,
            a.check_out,
            a.overtime_hours,
            a.late_hours,
            COALESCE(e.working_hours, de.working_hours, 8) as working_hours,
            COALESCE(e.employee_type, de.employee_type, 'regular') as employee_type
        FROM attendance a
        LEFT JOIN employees e ON a.employee_id = e.id AND e.is_deleted = 0
        LEFT JOIN deleted_employees de ON a.employee_id = de.id
        WHERE a.id = ?
    ");
    $stmt->execute([$record_id]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($record === false || empty($record)) {
        $_SESSION['errors'] = ['السجل غير موجود.'];
        header('Location: attendance_index.php');
        exit;
    }
} catch (PDOException $e) {
    $errors[] = "خطأ في استرجاع السجل: " . $e->getMessage();
    file_put_contents(__DIR__ . '/../debug.log', "خطأ استرجاع السجل: " . $e->getMessage() . "\n", FILE_APPEND);
}

try {
    $stmt = $db->prepare("SELECT production_required_check_in, regular_required_check_in FROM settings WHERE id = 1");
    $stmt->execute();
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    $production_required_check_in = $settings['production_required_check_in'] ?? null;
    $regular_required_check_in = $settings['regular_required_check_in'] ?? null;
} catch (PDOException $e) {
    $production_required_check_in = null;
    $regular_required_check_in = null;
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في استرجاع إعدادات وقت الحضور الإجباري: " . $e->getMessage() . "\n", FILE_APPEND);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['employee_id'])) {
    $employee_id = trim($_POST['employee_id']);
    $date = $_POST['date'];
    $check_in = trim($_POST['check_in']);
    $check_out = trim($_POST['check_out']);
    $overtime_hours = floatval($_POST['overtime_hours']);
    $late_hours = floatval($_POST['late_hours']);

    if (empty($employee_id) || !preg_match('/^E\d{4}$/', $employee_id)) {
        $errors[] = 'رقم الموظف غير صالح. يجب أن يكون بصيغة E متبوع بأربعة أرقام (مثل E0001).';
    } else {
        try {
            $stmt = $db->prepare("
                SELECT employee_type, working_hours, id 
                FROM employees 
                WHERE id = ? AND is_deleted = 0
                UNION
                SELECT employee_type, working_hours, id 
                FROM deleted_employees 
                WHERE id = ?
            ");
            $stmt->execute([$employee_id, $employee_id]);
            $employee = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($employee === false || empty($employee)) {
                $errors[] = "الموظف غير موجود.";
            } else {
                if (!$date) $errors[] = 'التاريخ مطلوب.';
                if (!$check_in || !preg_match('/^\d{2}:\d{2}$/', $check_in)) {
                    $errors[] = 'وقت الحضور غير صالح. يجب أن يكون بصيغة HH:MM.';
                }
                if ($check_out && !preg_match('/^\d{2}:\d{2}$/', $check_out)) {
                    $errors[] = 'وقت الانصراف غير صالح. يجب أن يكون بصيغة HH:MM.';
                }

                if (empty($errors)) {
                    $working_hours = (float)($employee['working_hours'] ?: 8.5);
                    $employee_type = $employee['employee_type'] ?: 'regular';

                    $calc = calculateAttendanceHours(
                        $check_in,
                        $check_out,
                        $employee_type,
                        $working_hours,
                        $production_required_check_in,
                        $regular_required_check_in
                    );

                    $check_in_24 = $calc['check_in'];
                    $check_out_24 = $calc['check_out'];
                    $overtime_hours = $calc['overtime_hours'];
                    $late_hours = $calc['late_hours'];

                    try {
                        $stmt = $db->prepare("
                            UPDATE attendance 
                            SET 
                                employee_id = ?,
                                date = ?,
                                check_in = ?,
                                check_out = ?,
                                overtime_hours = ?,
                                late_hours = ?,
                                attendance_type = 'present'
                            WHERE id = ?
                        ");
                        $stmt->execute([
                            $employee_id,
                            $date,
                            $check_in_24,
                            $check_out_24,
                            $overtime_hours,
                            $late_hours,
                            $record_id
                        ]);

                        if ($calc['missing_checkout']) {
                            $_SESSION['success'] = "تم تعديل بيانات الحضور بنجاح. ملاحظة: لم يتم إدخال وقت الانصراف، تم اعتبار وقت الحضور هو وقت الانصراف وخصم ساعات اليوم كاملة.";
                        } else {
                            $_SESSION['success'] = "تم تعديل بيانات الحضور بنجاح.";
                        }
                        header('Location: attendance_index.php?date=' . urlencode($date) . '&success=1');
                        exit;
                    } catch (PDOException $e) {
                        $errors[] = "خطأ قاعدة بيانات عند التحديث: " . $e->getMessage();
                        file_put_contents(__DIR__ . '/../debug.log', "خطأ تحديث: " . $e->getMessage() . "\n", FILE_APPEND);
                    }
                }
            }
        } catch (PDOException $e) {
            $errors[] = "خطأ قاعدة بيانات: " . $e->getMessage();
            file_put_contents(__DIR__ . '/../debug.log', "خطأ قاعدة بيانات: " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
    $_SESSION['errors'] = $errors;
}

$default_date = $record['date'] ?? date('Y-m-d');
?>



<main>
    <h1><i class="fas fa-user-clock"></i> تعديل سجل الحضور</h1>

    <?php if (!empty($errors)): ?>
        <div class="error">
            <?php foreach ($errors as $error): ?>
                <p><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="success">
            <p><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($_SESSION['success']); ?></p>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <form method="POST" id="attendance_form">
        <div class="form-group">
            <label for="employee_id"><i class="fas fa-user"></i> اسم العامل</label>
            <input type="text" value="<?php echo htmlspecialchars($record['name'] ?? ''); ?>" readonly>
            <input type="hidden" name="employee_id" id="employee_id" value="<?php echo htmlspecialchars($record['employee_id'] ?? ''); ?>" data-working-hours="<?php echo $record['working_hours'] ?? 8; ?>" data-employee-type="<?php echo $record['employee_type'] ?? 'regular'; ?>">
        </div>
        <div class="form-group">
            <label for="employee_type"><i class="fas fa-user-tag"></i> نوع العامل</label>
            <input type="text" id="employee_type_display" value="<?php echo $record['employee_type'] === 'production' ? 'إنتاج' : 'عادي'; ?>" readonly>
            <input type="hidden" id="employee_type" name="employee_type" value="<?php echo htmlspecialchars($record['employee_type'] ?? 'regular'); ?>">
        </div>
        <div class="form-group">
            <label for="date"><i class="fas fa-calendar-alt"></i> التاريخ</label>
            <input type="date" name="date" id="date" required value="<?php echo htmlspecialchars($default_date); ?>">
        </div>
        <div class="form-group">
            <label for="check_in"><i class="fas fa-sign-in-alt"></i> وقت الحضور</label>
            <input type="time" name="check_in" id="check_in" required value="<?php echo $record['check_in'] ? date('H:i', strtotime($record['check_in'])) : ''; ?>">
        </div>
        <div class="form-group">
            <label for="check_out"><i class="fas fa-sign-out-alt"></i> وقت الانصراف</label>
            <input type="time" name="check_out" id="check_out" value="<?php echo $record['check_out'] ? date('H:i', strtotime($record['check_out'])) : ''; ?>">
        </div>
        <div class="form-group">
            <label for="overtime_hours"><i class="fas fa-hourglass-half"></i> ساعات الأوفرتايم</label>
            <input type="number" id="overtime_hours" step="0.1" readonly value="<?php echo number_format($record['overtime_hours'] ?? 0, 2); ?>">
            <input type="hidden" name="overtime_hours" id="overtime_hours_hidden" value="<?php echo number_format($record['overtime_hours'] ?? 0, 2); ?>">
        </div>
        <div class="form-group">
            <label for="late_hours"><i class="fas fa-clock"></i> ساعات التأخير</label>
            <input type="number" id="late_hours" step="0.1" readonly value="<?php echo number_format($record['late_hours'] ?? 0, 2); ?>">
            <input type="hidden" name="late_hours" id="late_hours_hidden" value="<?php echo number_format($record['late_hours'] ?? 0, 2); ?>">
        </div>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> حفظ التعديلات</button>
    </form>
</main>

<script>
window.REQUIRED_CHECK_IN = {
    production: <?php echo json_encode($production_required_check_in ?? ''); ?>,
    regular: <?php echo json_encode($regular_required_check_in ?? ''); ?>
};
</script>
<script src="<?php echo $ASSET_BASE; ?>js/attendance.js"></script>
<script src="<?php echo $ASSET_BASE; ?>js/attendance_edit.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>