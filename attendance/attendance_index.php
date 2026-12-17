<?php
ob_start();
header('Cache-Control: no-cache, must-revalidate');
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

// تفعيل وضع تصحيح الأخطاء لـ PDO
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$selected_date = $_POST['date'] ?? date('Y-m-d');
$current_date = date('Y-m-d');
$start_date = date('Y-m-d', strtotime('-15 days'));

try {
    $stmt = $db->prepare("
        SELECT id, name, working_hours, employee_type 
        FROM employees 
        WHERE is_deleted = 0 
        AND id NOT IN (
            SELECT employee_id 
            FROM attendance 
            WHERE date = ?
        )
    ");
    $stmt->execute([$selected_date]);
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $errors[] = "خطأ في استرجاع قائمة الموظفين: " . $e->getMessage();
    file_put_contents(__DIR__ . '/../debug.log', "خطأ استرجاع الموظفين: " . $e->getMessage() . "\n", FILE_APPEND);
}

$errors = [];

// معالجة تسجيل الحضور اليدوي
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['employee_id']) && !isset($_POST['delete_all']) && !isset($_FILES['excel_file'])) {
    $employee_id = trim($_POST['employee_id']);
    $date = $_POST['date'];
    $check_in = trim($_POST['check_in']);
    $check_out = trim($_POST['check_out']);

    // التحقق من صيغة employee_id
    if (empty($employee_id) || !preg_match('/^E\d{4}$/', $employee_id)) {
        $errors[] = 'رقم الموظف غير صالح. يجب أن يكون بصيغة E متبوع بأربعة أرقام (مثل E0001).';
    } else {
        try {
            // التحقق من وجود الموظف
            $stmt = $db->prepare("SELECT employee_type, working_hours, id FROM employees WHERE id = ? AND is_deleted = 0");
            $stmt->execute([$employee_id]);
            $employee = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($employee === false || empty($employee)) {
                $errors[] = "الموظف غير موجود أو تم حذفه.";
            } else {
                $employee_type = $employee['employee_type'];
                $working_hours = $employee['working_hours'] ?: 8;

                // جلب وقت الحضور الإجباري من جدول settings
                $stmt = $db->prepare("SELECT production_required_check_in, regular_required_check_in FROM settings WHERE id = 1");
                $stmt->execute();
                $settings = $stmt->fetch(PDO::FETCH_ASSOC);
                $production_required_check_in = $settings['production_required_check_in'] ?? null;
                $regular_required_check_in = $settings['regular_required_check_in'] ?? null;

                if (!$date) $errors[] = 'التاريخ مطلوب.';
                if (!$check_in || !preg_match('/^\d{2}:\d{2}$/', $check_in)) {
                    $errors[] = 'وقت الحضور غير صالح. يجب أن يكون بصيغة HH:MM.';
                }
                if ($check_out && !preg_match('/^\d{2}:\d{2}$/', $check_out)) {
                    $errors[] = 'وقت الانصراف غير صالح. يجب أن يكون بصيغة HH:MM.';
                }

                if (empty($errors)) {
                    $calc = calculateAttendanceHours(
                        $check_in,
                        $check_out,
                        $employee_type,
                        (float)$working_hours,
                        $production_required_check_in,
                        $regular_required_check_in
                    );

                    $check_in_24 = $calc['check_in'];
                    $check_out_24 = $calc['check_out'];
                    $overtime_hours = $calc['overtime_hours'];
                    $late_hours = $calc['late_hours'];

                    if (empty($check_in_24)) {
                        $errors[] = 'تنسيق وقت الحضور غير صحيح.';
                    } else {
                        try {
                            $stmt = $db->prepare("SELECT id FROM attendance WHERE employee_id = ? AND date = ?");
                            $stmt->execute([$employee_id, $date]);
                            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                            if ($existing) {
                                $stmt = $db->prepare("
                                    UPDATE attendance 
                                    SET check_in = ?, 
                                        check_out = ?, 
                                        overtime_hours = ?, 
                                        late_hours = ?,
                                        attendance_type = 'present'
                                    WHERE id = ?
                                ");
                                $stmt->execute([
                                    $check_in_24, $check_out_24, $overtime_hours, $late_hours,
                                    $existing['id']
                                ]);
                            } else {
                                $stmt = $db->prepare("
                                    INSERT INTO attendance (employee_id, date, check_in, check_out, overtime_hours, late_hours, attendance_type) 
                                    VALUES (?, ?, ?, ?, ?, ?, 'present')
                                ");
                                $stmt->execute([
                                    $employee_id, $date, $check_in_24, $check_out_24, $overtime_hours, $late_hours
                                ]);
                            }

                            if ($calc['missing_checkout']) {
                                $_SESSION['success'] = "تم تسجيل الحضور بنجاح. ملاحظة: لم يتم إدخال وقت الانصراف، تم اعتبار وقت الحضور هو وقت الانصراف وخصم ساعات اليوم كاملة في الحسابات.";
                            } else {
                                $_SESSION['success'] = "تم تسجيل الحضور بنجاح.";
                            }
                            header('Location: attendance_index.php?date=' . urlencode($date) . '&success=1');
                            exit;
                        } catch (PDOException $e) {
                            $errors[] = "خطأ قاعدة بيانات عند الإدراج: " . $e->getMessage();
                            file_put_contents(__DIR__ . '/../debug.log', "خطأ إدراج: " . $e->getMessage() . "\n", FILE_APPEND);
                        }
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

// معالجة حذف كل حضور اليوم
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_all'])) {
    try {
        $stmt = $db->prepare("DELETE FROM attendance WHERE date = ?");
        $stmt->execute([$selected_date]);
        $_SESSION['success'] = "تم حذف جميع سجلات حضور اليوم بنجاح.";
        header('Location: attendance_index.php?success=1');
        exit;
    } catch (PDOException $e) {
        $_SESSION['errors'] = ["خطأ أثناء حذف سجلات اليوم: " . $e->getMessage()];
        file_put_contents(__DIR__ . '/../debug.log', "خطأ حذف سجلات اليوم: " . $e->getMessage() . "\n", FILE_APPEND);
    }
}

// معالجة الحذف الفردي
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    try {
        $stmt = $db->prepare("DELETE FROM attendance WHERE id = ?");
        $stmt->execute([$_POST['delete_id']]);
        $_SESSION['success'] = "تم حذف السجل بنجاح.";
        header('Location: attendance_index.php?success=1');
        exit;
    } catch (PDOException $e) {
        $_SESSION['errors'] = ["خطأ أثناء الحذف: " . $e->getMessage()];
        file_put_contents(__DIR__ . '/../debug.log', "خطأ أثناء الحذف: " . $e->getMessage() . "\n", FILE_APPEND);
    }
}

// معالجة استيراد Excel - الجزء المعدل بالكامل
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file']['tmp_name'];
    $errors = [];

    try {
        $spreadsheet = IOFactory::load($file);
        $worksheet = $spreadsheet->getActiveSheet();
        $rows = $worksheet->toArray();
        array_shift($rows); // إزالة رأس الجدول

        // جلب وقت الحضور الإجباري من جدول settings مرة واحدة قبل الدوران
        $stmt_settings = $db->prepare("SELECT production_required_check_in, regular_required_check_in FROM settings WHERE id = 1");
        $stmt_settings->execute();
        $settings = $stmt_settings->fetch(PDO::FETCH_ASSOC);
        $production_required_check_in = $settings['production_required_check_in'] ?? null;
        $regular_required_check_in = $settings['regular_required_check_in'] ?? null;

        $stmt_emp = $db->prepare("SELECT id, working_hours, employee_type FROM employees WHERE id = ? AND is_deleted = 0");
        $stmt_check_exist = $db->prepare("SELECT id FROM attendance WHERE employee_id = ? AND date = ?");
        $stmt_update = $db->prepare("
            UPDATE attendance 
            SET check_in = ?, 
                check_out = ?, 
                overtime_hours = ?, 
                late_hours = ?, 
                attendance_type = 'present'
            WHERE id = ?
        ");
        $stmt_insert = $db->prepare("
            INSERT INTO attendance (employee_id, date, check_in, check_out, overtime_hours, late_hours, attendance_type) 
            VALUES (?, ?, ?, ?, ?, ?, 'present')
        ");

        $inserted_count = 0;
        $updated_count = 0;
        $missing_checkout_count = 0;

        foreach ($rows as $row_number => $data) {
            // تخطي الصفوف الفارغة
            if (empty(array_filter($data))) {
                continue;
            }

            $raw_emp_id = trim($data[0] ?? '');
            $employee_name = trim($data[1] ?? '');
            $raw_date = trim($data[4] ?? '');

            $employee_id = normalizeEmployeeId($raw_emp_id);

            if (empty($employee_id) || !preg_match('/^E\d{4}$/', $employee_id)) {
                $errors[] = "السطر " . ($row_number + 2) . ": رقم الموظف غير صالح ($raw_emp_id).";
                continue;
            }

            // تحويل التاريخ من أي تنسيق إلى Y-m-d
            $date = parseExcelDateValue($raw_date);
            if (!$date) {
                $errors[] = "السطر " . ($row_number + 2) . ": تنسيق التاريخ غير صحيح ($raw_date) للموظف $employee_id - $employee_name.";
                continue;
            }

            // التحقق من وجود الموظف
            $stmt_emp->execute([$employee_id]);
            $employee = $stmt_emp->fetch(PDO::FETCH_ASSOC);

            if ($employee === false || empty($employee)) {
                $errors[] = "السطر " . ($row_number + 2) . ": الموظف $employee_id - $employee_name غير موجود أو تم حذفه.";
                continue;
            }

            $working_hours = (float)($employee['working_hours'] ?: 8.5);
            $employee_type = $employee['employee_type'] ?: 'regular';

            // جمع أوقات التسجيل من الأعمدة 7 فما بعدها (بصمات الحضور والانصراف)
            $raw_punches = array_slice($data, 7);
            $timestamps = [];
            foreach ($raw_punches as $punch_val) {
                $parsed_time = parseExcelTimeValue($punch_val);
                if ($parsed_time !== null) {
                    $timestamps[] = $parsed_time;
                }
            }

            // تخطي الصف إذا لم تكن هناك أي بصمة مسجلة لهذا اليوم
            if (empty($timestamps)) {
                continue;
            }

            // تحديد وقت الحضور ووقت الانصراف
            $check_in = reset($timestamps);
            // إذا كان هناك بصمة واحدة فقط، أو كانت كل البصمات في نفس الدقيقة:
            // لم يسجل الموظف انصرافاً
            if (count($timestamps) === 1 || reset($timestamps) === end($timestamps)) {
                $check_out = ''; // لم يسجل انصراف
            } else {
                $check_out = end($timestamps);
            }

            // حساب أوقات الحضور والتأخير والانصراف المبكر أو خصم اليوم كاملاً
            $calc = calculateAttendanceHours(
                $check_in,
                $check_out,
                $employee_type,
                $working_hours,
                $production_required_check_in,
                $regular_required_check_in
            );

            if ($calc['missing_checkout']) {
                $missing_checkout_count++;
            }

            try {
                // فحص إذا كان هناك سجل سابق لنفس العامل في نفس اليوم لتحديثه أو إدراجه
                $stmt_check_exist->execute([$employee_id, $date]);
                $existing = $stmt_check_exist->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    $stmt_update->execute([
                        $calc['check_in'],
                        $calc['check_out'],
                        $calc['overtime_hours'],
                        $calc['late_hours'],
                        $existing['id']
                    ]);
                    $updated_count++;
                } else {
                    $stmt_insert->execute([
                        $employee_id,
                        $date,
                        $calc['check_in'],
                        $calc['check_out'],
                        $calc['overtime_hours'],
                        $calc['late_hours']
                    ]);
                    $inserted_count++;
                }

            } catch (PDOException $e) {
                $errors[] = "السطر " . ($row_number + 2) . ": خطأ قاعدة بيانات عند حفظ سجل الحضور للموظف $employee_id - $employee_name: " . $e->getMessage();
                continue;
            }
        }

        if (!empty($errors)) {
            $_SESSION['errors'] = $errors;
        }

        if ($inserted_count > 0 || $updated_count > 0) {
            $msg = "تم استيراد بيانات الحضور بنجاح (تمت إضافة {$inserted_count} سجل، وتحديث {$updated_count} سجل).";
            if ($missing_checkout_count > 0) {
                $msg .= " ملاحظة: تم رصد ({$missing_checkout_count}) سجل بدون بصمة انصراف، وتم ضبط وقت الحضور كوقت انصراف وخصم ساعات اليوم كاملة تلقائياً.";
            }
            $_SESSION['success'] = $msg;
        } elseif (empty($errors)) {
            $_SESSION['success'] = "تمت معالجة الملف، لم توجد سجلات جديدة لإضافتها.";
        }

        header('Location: attendance_index.php');
        exit;

    } catch (Exception $e) {
        $_SESSION['errors'] = ["خطأ أثناء معالجة ملف Excel: " . $e->getMessage()];
        header('Location: attendance_index.php');
        exit;
    }
}

try {
    // استرجاع كل السجلات لمدة 15 يوم + اليوم الحالي لتخزينها في السيشن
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
            COALESCE(a.attendance_type, 'present') as attendance_type,
            COALESCE(e.working_hours, de.working_hours, 8) as working_hours,
            COALESCE(e.employee_type, de.employee_type, 'regular') as employee_type
        FROM attendance a
        LEFT JOIN employees e ON a.employee_id = e.id AND e.is_deleted = 0
        LEFT JOIN deleted_employees de ON a.employee_id = de.id
        WHERE a.date BETWEEN ? AND ?
        ORDER BY a.date DESC
    ");
    $stmt->execute([$start_date, $current_date]);
    $attendance = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $_SESSION['attendance'] = $attendance;

    // تصفية السجلات لعرض سجلات اليوم المحدد فقط في الجدول
    $display_attendance = array_filter($attendance, function($record) use ($selected_date) {
        return $record['date'] === $selected_date;
    });

    // ترتيب العمال حسب رقم الموظف تصاعديًا
    usort($display_attendance, function($a, $b) {
        return strcmp($a['employee_id'], $b['employee_id']);
    });

} catch (PDOException $e) {
    $errors[] = "خطأ في استرجاع سجلات الحضور: " . $e->getMessage();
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
}

$attended_count = count($display_attendance);
$unattended_count = count($employees);
$total_day_overtime = array_sum(array_map(fn($r) => floatval($r['overtime_hours'] ?? 0), $display_attendance));
$total_day_late = array_sum(array_map(fn($r) => floatval($r['late_hours'] ?? 0), $display_attendance));
?>

<main class="settings-container">
    <div class="page-header mb-4">
        <div>
            <h1 class="page-title"><i class="fas fa-user-clock text-primary"></i> إدارة الحضور والانصراف</h1>
            <p class="page-subtitle">تسجيل ومتابعة حضور وانصراف العاملين وساعات العمل الإضافية والتأخير يومياً.</p>
        </div>
        <div class="top-actions">
            <a href="paid_leaves.php?date=<?php echo htmlspecialchars($selected_date); ?>" class="btn btn-secondary">
                <i class="fas fa-calendar-check"></i> <span>الإجازات المدفوعة</span>
            </a>
            <a href="deduct_hours.php?date=<?php echo htmlspecialchars($selected_date); ?>" class="btn btn-secondary">
                <i class="fas fa-minus-circle"></i> <span>خصم ساعات</span>
            </a>
            <form method="POST" style="display:inline; margin: 0;">
                <input type="hidden" name="date" value="<?php echo htmlspecialchars($selected_date); ?>">
                <input type="hidden" name="delete_all" value="1">
                <button type="submit" class="btn btn-danger" onclick="return confirm('هل أنت متأكد تماماً من حذف جميع سجلات حضور اليوم؟');">
                    <i class="fas fa-trash-alt"></i> <span>حذف كل حضور اليوم</span>
                </button>
            </form>
        </div>
    </div>

    <?php if (isset($_SESSION['errors'])): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <?php foreach ($_SESSION['errors'] as $error): ?>
                    <p style="margin: 2px 0;"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
        <?php unset($_SESSION['errors']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['success']) || isset($_GET['success'])): ?>
        <div class="alert alert-success mb-4">
            <i class="fas fa-check-circle"></i>
            <div><?php echo htmlspecialchars($_SESSION['success'] ?? 'تمت العملية بنجاح.'); ?></div>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <!-- KPI Metrics Grid -->
    <div class="stats-grid mb-4">
        <div class="stat-card">
            <div class="stat-icon success">
                <i class="fas fa-user-check"></i>
            </div>
            <div class="info">
                <p>الحضور المسجل اليوم</p>
                <h3><?php echo number_format($attended_count); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">عامل</span></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-user-clock"></i>
            </div>
            <div class="info">
                <p>بانتظار تسجيل الحضور</p>
                <h3><?php echo number_format($unattended_count); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">عامل</span></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fas fa-hourglass-half"></i>
            </div>
            <div class="info">
                <p>إجمالي ساعات الأوفرتايم</p>
                <h3><?php echo number_format($total_day_overtime, 1); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">ساعة</span></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon danger">
                <i class="fas fa-clock"></i>
            </div>
            <div class="info">
                <p>إجمالي ساعات التأخير</p>
                <h3><?php echo number_format($total_day_late, 1); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">ساعة</span></h3>
            </div>
        </div>
    </div>

    <!-- Operations Grid (Manual Entry & Excel Import) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: var(--space-4); margin-bottom: var(--space-5);">
        
        <!-- بطاقة تسجيل الحضور اليدوي -->
        <section class="card" style="margin-bottom: 0;">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: var(--space-3); margin-bottom: var(--space-4);">
                <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-plus-circle text-primary"></i> تسجيل حضور يدوي
                </h2>
                <p style="font-size: 0.85rem; color: var(--text-muted); margin: 4px 0 0 0;">
                    إدخال أوقات الحضور والانصراف لعامل محدد
                </p>
            </div>

            <div class="form-group mb-3">
                <label for="employee_search"><i class="fas fa-search"></i> تصفية قائمة العمال</label>
                <input type="text" id="employee_search" placeholder="ابحث باسم الموظف..." autocomplete="off">
            </div>

            <form method="POST" id="attendance_form">
                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: var(--space-3); margin-bottom: var(--space-3);">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="employee_id"><i class="fas fa-user"></i> اسم العامل <span class="text-danger">*</span></label>
                        <select name="employee_id" id="employee_id" required onchange="updateEmployeeType()">
                            <option value="">اختر العامل</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo htmlspecialchars($employee['id']); ?>" data-working-hours="<?php echo $employee['working_hours']; ?>" data-employee-type="<?php echo $employee['employee_type']; ?>">
                                    <?php echo htmlspecialchars($employee['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="employee_type"><i class="fas fa-user-tag"></i> نوع العامل</label>
                        <input type="text" id="employee_type_display" readonly style="background-color: var(--bg-subtle);">
                    </div>
                </div>

                <div class="form-group mb-3">
                    <label for="date"><i class="fas fa-calendar-alt"></i> تاريخ اليوم <span class="text-danger">*</span></label>
                    <input type="date" name="date" id="date" required value="<?php echo htmlspecialchars($selected_date); ?>" onchange="document.getElementById('attendance_form').submit();">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-3); margin-bottom: var(--space-3);">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="check_in"><i class="fas fa-sign-in-alt text-success"></i> وقت الحضور <span class="text-danger">*</span></label>
                        <input type="time" name="check_in" id="check_in" required>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="check_out"><i class="fas fa-sign-out-alt text-danger"></i> وقت الانصراف</label>
                        <input type="time" name="check_out" id="check_out">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-3); margin-bottom: var(--space-4);">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="overtime_hours"><i class="fas fa-hourglass-half text-info"></i> ساعات الأوفرتايم</label>
                        <input type="number" name="overtime_hours" id="overtime_hours" step="0.1" readonly style="background-color: var(--bg-subtle); font-weight: 700;">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="late_hours"><i class="fas fa-clock text-warning"></i> ساعات التأخير</label>
                        <input type="number" name="late_hours" id="late_hours" step="0.1" readonly style="background-color: var(--bg-subtle); font-weight: 700;">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100" style="height: 42px; font-weight: 700;">
                    <i class="fas fa-check"></i> تسجيل الحضور
                </button>
            </form>
        </section>

        <!-- بطاقة استيراد من ملف Excel -->
        <section class="card" style="margin-bottom: 0; display: flex; flex-direction: column;">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: var(--space-3); margin-bottom: var(--space-4);">
                <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-file-excel text-success"></i> استيراد من ملف Excel
                </h2>
                <p style="font-size: 0.85rem; color: var(--text-muted); margin: 4px 0 0 0;">
                    سحب ملف البصمة اليومي واستيراد الحضور تلقائياً
                </p>
            </div>

            <form method="POST" enctype="multipart/form-data" id="excel_form" style="display: flex; flex-direction: column; flex: 1; justify-content: space-between;">
                <div>
                    <div class="form-group mb-4">
                        <label for="excel_file"><i class="fas fa-file-upload"></i> اختر ملف الحضور (.xlsx, .xls)</label>
                        <input type="file" name="excel_file" id="excel_file" accept=".xlsx, .xls" required style="padding: 10px;">
                    </div>

                    <div style="background-color: var(--bg-subtle); border: 1px dashed var(--border-color); border-radius: var(--radius-sm); padding: var(--space-4); font-size: 0.85rem; color: var(--text-muted); line-height: 1.6;">
                        <div style="font-weight: 700; color: var(--text-primary); margin-bottom: 6px;">
                            <i class="fas fa-info-circle text-primary"></i> تعليمات الاستيراد:
                        </div>
                        • يجب أن يحتوي الملف على رقم العامل واسمه وأوقات التسجيل اليومية.<br>
                        • سيتم حساب أوقات التأخير والأوفرتايم تلقائياً طبقاً للائحة الحضور المعتمدة.
                    </div>
                </div>

                <button type="submit" class="btn btn-secondary w-100" style="height: 42px; font-weight: 700; margin-top: var(--space-4);">
                    <i class="fas fa-file-import"></i> بدء استيراد الملف
                </button>
            </form>
        </section>
    </div>

    <!-- شريط البحث وعرض الجدول -->
    <div class="toolbar-card mb-3">
        <div class="search-box" style="flex: 1; max-width: 480px;">
            <i class="fas fa-search"></i>
            <input type="text" id="attendance_search" placeholder="ابحث باسم الموظف أو رقم الموظف أو التاريخ...">
        </div>
        <div style="font-size: var(--font-size-sm); color: var(--text-muted); font-weight: 600;">
            <i class="fas fa-list"></i> إجمالي سجلات اليوم: <strong><?php echo count($display_attendance); ?></strong>
        </div>
    </div>

    <!-- جدول سجل الحضور -->
    <div class="card table-card" style="padding: 0; overflow: hidden;">
        <div class="table-wrap">
            <table class="data-table table-striped">
                <thead>
                    <tr>
                        <th style="text-align: right;"><i class="fas fa-user"></i> اسم العامل</th>
                        <th style="width: 100px;"><i class="fas fa-id-card"></i> رقم العامل</th>
                        <th><i class="fas fa-calendar-alt"></i> التاريخ</th>
                        <th style="width: 130px;"><i class="fas fa-clipboard-check"></i> الحالة</th>
                        <th><i class="fas fa-sign-in-alt"></i> وقت الحضور</th>
                        <th><i class="fas fa-sign-out-alt"></i> وقت الانصراف</th>
                        <th><i class="fas fa-hourglass-half"></i> ساعات الأوفرتايم</th>
                        <th><i class="fas fa-clock"></i> ساعات التأخير</th>
                        <th style="width: 160px; text-align: center;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($display_attendance)): ?>
                        <?php foreach ($display_attendance as $record): ?>
                            <tr>
                                <td style="font-weight: 700; text-align: right;"><?php echo htmlspecialchars($record['name'] ?? 'موظف محذوف'); ?></td>
                                <td>
                                    <span class="badge" style="background: rgba(30, 58, 138, 0.08); color: var(--primary); font-weight: 700; font-family: var(--font-family-mono); padding: 4px 8px; border-radius: var(--radius-xs);">
                                        #<?php echo htmlspecialchars($record['employee_id'] ?? 'غير متوفر'); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($record['date'] ?? ''); ?></td>
                                <td>
                                    <?php if (($record['attendance_type'] ?? 'present') === 'paid_leave'): ?>
                                        <span class="badge badge-info"><i class="fas fa-calendar-day"></i> إجازة مدفوعة</span>
                                    <?php elseif (!empty($record['check_in']) && $record['check_in'] === $record['check_out'] && floatval($record['late_hours'] ?? 0) >= floatval($record['working_hours'] ?? 8)): ?>
                                        <span class="badge badge-warning" title="لم يسجل انصراف - تم خصم ساعات اليوم كاملة"><i class="fas fa-exclamation-triangle"></i> بدون انصراف (مخصوم)</span>
                                    <?php else: ?>
                                        <span class="badge badge-success"><i class="fas fa-check"></i> حضور</span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-mono">
                                    <?php echo (($record['attendance_type'] ?? 'present') === 'paid_leave') ? '-' : (!empty($record['check_in']) ? htmlspecialchars(date('h:i A', strtotime($record['check_in']))) : '-'); ?>
                                </td>
                                <td class="font-mono">
                                    <?php echo (($record['attendance_type'] ?? 'present') === 'paid_leave') ? '-' : (!empty($record['check_out']) ? htmlspecialchars(date('h:i A', strtotime($record['check_out']))) : '-'); ?>
                                </td>
                                <td class="font-mono" style="font-weight: 700; color: <?php echo floatval($record['overtime_hours'] ?? 0) > 0 ? 'var(--success)' : 'inherit'; ?>;">
                                    <?php echo number_format($record['overtime_hours'] ?? 0, 2); ?>
                                </td>
                                <td class="font-mono" style="font-weight: 700; color: <?php echo floatval($record['late_hours'] ?? 0) > 0 ? 'var(--danger)' : 'inherit'; ?>;">
                                    <?php echo number_format($record['late_hours'] ?? 0, 2); ?>
                                </td>
                                <td class="actions-cell">
                                    <div style="display: inline-flex; gap: 6px; align-items: center; justify-content: center;">
                                        <a href="attendance_edit.php?id=<?php echo htmlspecialchars($record['id'] ?? ''); ?>" class="btn btn-sm btn-primary" title="تعديل هذا السجل">
                                            <i class="fas fa-edit"></i> <span>تعديل</span>
                                        </a>
                                        <form method="POST" style="display:inline; margin: 0;">
                                            <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($record['id'] ?? ''); ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('هل أنت متأكد من حذف هذا السجل؟');" title="حذف هذا السجل">
                                                <i class="fas fa-trash-alt"></i> <span>حذف</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: var(--space-8); color: var(--text-muted);">
                                <i class="fas fa-user-clock fa-3x" style="opacity: 0.3; margin-bottom: 12px; display: block;"></i>
                                لا توجد تسجيلات حضور مسجلة لهذا اليوم حتى الآن.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div style="padding: var(--space-3) var(--space-4); background-color: var(--bg-subtle); border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; font-size: var(--font-size-sm); color: var(--text-muted);">
            <div><i class="fas fa-info-circle"></i> تاريخ العرض: <?php echo htmlspecialchars($selected_date); ?></div>
            <div>Sara Tex ERP</div>
        </div>
    </div>
</main>

<script>
window.REQUIRED_CHECK_IN = {
    production: <?php echo json_encode($production_required_check_in ?? ''); ?>,
    regular: <?php echo json_encode($regular_required_check_in ?? ''); ?>
};
</script>
<script src="<?php echo $ASSET_BASE; ?>js/attendance.js"></script>
<script src="<?php echo $ASSET_BASE; ?>js/attendance_add.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>