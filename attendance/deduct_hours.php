<?php
ob_start();
header('Cache-Control: no-cache, must-revalidate');
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$selected_date = $_POST['date'] ?? $_GET['date'] ?? date('Y-m-d');
$errors = [];

try {
    $stmt = $db->prepare("
        SELECT 
            e.id as employee_id,
            e.name,
            e.working_hours,
            e.employee_type
        FROM employees e
        WHERE e.is_deleted = 0
    ");
    $stmt->execute();
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $errors[] = "خطأ في استرجاع قائمة الموظفين: " . $e->getMessage();
    file_put_contents(__DIR__ . '/../debug.log', "خطأ استرجاع الموظفين: " . $e->getMessage() . "\n", FILE_APPEND);
}

// معالجة إضافة الاستئذان
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['employee_id'])) {
    $employee_id = normalizeEmployeeId(trim($_POST['employee_id']));
    $date = trim($_POST['date'] ?? '');
    $deduct_from = trim($_POST['deduct_from']);
    $deduct_to = trim($_POST['deduct_to']);
    $notes = trim($_POST['notes'] ?? '');

    if (empty($employee_id) || !preg_match('/^E\d{4}$/', $employee_id)) {
        $errors[] = 'رقم الموظف غير صالح. يجب أن يكون بصيغة E متبوع بأربعة أرقام (مثل E0001).';
    }
    if (!$date) {
        $errors[] = 'التاريخ مطلوب.';
    }
    if (!$deduct_from || !preg_match('/^\d{2}:\d{2}$/', $deduct_from)) {
        $errors[] = 'وقت بداية الاستئذان غير صالح. يجب أن يكون بصيغة HH:MM.';
    }
    if (!$deduct_to || !preg_match('/^\d{2}:\d{2}$/', $deduct_to)) {
        $errors[] = 'وقت نهاية الاستئذان غير صالح. يجب أن يكون بصيغة HH:MM.';
    }
    if ($deduct_from !== '' && $deduct_to !== '' && $deduct_from === $deduct_to) {
        $errors[] = 'وقت بداية الاستئذان يجب ألا يساوي وقت نهايته.';
    }

    if (empty($errors)) {
        try {
            $stmt = $db->prepare("
                SELECT 
                    a.check_in,
                    a.check_out,
                    COALESCE(a.attendance_type, 'present') as attendance_type,
                    COALESCE(e.working_hours, de.working_hours, 8) as working_hours,
                    COALESCE(e.employee_type, de.employee_type, 'regular') as employee_type
                FROM attendance a
                LEFT JOIN employees e ON a.employee_id = e.id AND e.is_deleted = 0
                LEFT JOIN deleted_employees de ON a.employee_id = de.id
                WHERE a.employee_id = ? AND a.date = ?
            ");
            $stmt->execute([$employee_id, $date]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($record === false || empty($record)) {
                $errors[] = "لا يوجد سجل حضور للموظف في التاريخ المحدد.";
            } elseif (($record['attendance_type'] ?? 'present') === 'paid_leave') {
                $errors[] = "لا يمكن تسجيل استئذان في يوم إجازة مدفوعة الأجر.";
            } else {
                $deduct_from_time = DateTime::createFromFormat('H:i', $deduct_from);
                $deduct_to_time = DateTime::createFromFormat('H:i', $deduct_to);
                if ($deduct_from_time === false || $deduct_to_time === false) {
                    $errors[] = 'تنسيق وقت الاستئذان غير صحيح.';
                } else {
                    if ($deduct_to_time <= $deduct_from_time) {
                        $deduct_to_time->modify('+1 day');
                    }
                    $diffSec = $deduct_to_time->getTimestamp() - $deduct_from_time->getTimestamp();
                    $deducted_hours = round($diffSec / 3600, 2);

                    // فحص التداخل مع طلب استئذان آخر لنفس الموظف في نفس اليوم
                    $stmtOverlap = $db->prepare("
                        SELECT COUNT(*)
                        FROM deduction_requests
                        WHERE employee_id = ?
                          AND date = ?
                          AND (
                            (deduct_from <= ? AND deduct_to >= ?)
                            OR (deduct_from <= ? AND deduct_to >= ?)
                            OR (deduct_from >= ? AND deduct_from <= ?)
                          )
                    ");
                    $stmtOverlap->execute([
                        $employee_id,
                        $date,
                        $deduct_from_time->format('H:i:s'),
                        $deduct_to_time->format('H:i:s'),
                        $deduct_from_time->format('H:i:s'),
                        $deduct_to_time->format('H:i:s'),
                        $deduct_from_time->format('H:i:s'),
                        $deduct_to_time->format('H:i:s')
                    ]);

                    if ((int)$stmtOverlap->fetchColumn() > 0) {
                        $errors[] = 'يوجد تداخل مع طلب استئذان مسجل مسبقاً في نفس الفترة لهذا الموظف.';
                    } else {
                        $stmt = $db->prepare("
                            INSERT INTO deduction_requests (employee_id, date, deduct_from, deduct_to, deducted_hours, notes)
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$employee_id, $date, $deduct_from_time->format('H:i:s'), $deduct_to_time->format('H:i:s'), $deducted_hours, $notes]);

                        $_SESSION['success'] = 'تم تسجيل الاستئذان بنجاح.';
                        header("Location: deduct_hours.php?date=" . urlencode($date) . "&success=1");
                        exit;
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
?>

<main>
    <h1><i class="fas fa-minus-circle"></i> تسجيل استئذان</h1>

    <?php if (isset($_SESSION['errors'])): ?>
        <div class="error">
            <?php foreach ($_SESSION['errors'] as $error): ?>
                <p><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
        <?php unset($_SESSION['errors']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['success']) || isset($_GET['success'])): ?>
        <div class="success">
            <p><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($_SESSION['success'] ?? 'تمت العملية بنجاح.'); ?></p>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <div class="form-group">
        <label for="employee_search"><i class="fas fa-search"></i> بحث عن موظف</label>
        <input type="text" id="employee_search" placeholder="ابحث باسم الموظف..." autocomplete="off">
    </div>
    <form method="POST" id="deduct_hours_form">
        <div class="form-group">
            <label for="employee_id"><i class="fas fa-user"></i> اسم العامل</label>
            <select name="employee_id" id="employee_id" required>
                <option value="">اختر العامل</option>
                <?php foreach ($employees as $employee): ?>
                    <option value="<?php echo htmlspecialchars($employee['employee_id']); ?>">
                        <?php echo htmlspecialchars($employee['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="date"><i class="fas fa-calendar-alt"></i> التاريخ</label>
            <input type="date" name="date" id="date" required value="<?php echo htmlspecialchars($selected_date); ?>" onchange="document.getElementById('deduct_hours_form').submit();">
        </div>
        <div class="form-group">
            <label for="deduct_from"><i class="fas fa-clock"></i> من وقت</label>
            <input type="time" name="deduct_from" id="deduct_from" required>
        </div>
        <div class="form-group">
            <label for="deduct_to"><i class="fas fa-clock"></i> إلى وقت</label>
            <input type="time" name="deduct_to" id="deduct_to" required>
        </div>
        <div class="form-group">
            <label for="notes"><i class="fas fa-comment"></i> ملاحظات</label>
            <textarea name="notes" id="notes"></textarea>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fas fa-minus"></i> تسجيل الاستئذان</button>
    </form>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/deduct_hours.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>