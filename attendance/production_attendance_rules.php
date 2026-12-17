<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // إلغاء وقت الحضور الإجباري لعمال الإنتاج
        if (isset($_POST['cancel_production'])) {
            $stmt = $db->prepare("UPDATE settings SET production_required_check_in = NULL WHERE id = 1");
            $stmt->execute();
            $_SESSION['success'] = 'تم إلغاء وقت الحضور الإجباري لعمال الإنتاج بنجاح!';
            header('Location: production_attendance_rules.php');
            exit;
        }

        // إلغاء وقت الحضور الإجباري للعمال العاديين
        if (isset($_POST['cancel_regular'])) {
            $stmt = $db->prepare("UPDATE settings SET regular_required_check_in = NULL WHERE id = 1");
            $stmt->execute();
            $_SESSION['success'] = 'تم إلغاء وقت الحضور الإجباري للعمال العاديين بنجاح!';
            header('Location: production_attendance_rules.php');
            exit;
        }

        // التحقق من إرسال وقت الحضور الإجباري لعمال الإنتاج
        if (isset($_POST['production_required_check_in'])) {
            $production_required_check_in = trim($_POST['production_required_check_in']);
            if ($production_required_check_in && !preg_match('/^\d{2}:\d{2}$/', $production_required_check_in)) {
                $errors[] = 'وقت الحضور الإجباري لعمال الإنتاج غير صالح.';
            } else {
                $stmt = $db->prepare("UPDATE settings SET production_required_check_in = ? WHERE id = 1");
                $stmt->execute([$production_required_check_in ?: null]);
                $_SESSION['success'] = 'تم حفظ وقت الحضور الإجباري لعمال الإنتاج بنجاح!';
            }
        }

        // التحقق من إرسال وقت الحضور الإجباري للعمال العاديين
        if (isset($_POST['regular_required_check_in'])) {
            $regular_required_check_in = trim($_POST['regular_required_check_in']);
            if ($regular_required_check_in && !preg_match('/^\d{2}:\d{2}$/', $regular_required_check_in)) {
                $errors[] = 'وقت الحضور الإجباري للعمال العاديين غير صالح.';
            } else {
                $stmt = $db->prepare("UPDATE settings SET regular_required_check_in = ? WHERE id = 1");
                $stmt->execute([$regular_required_check_in ?: null]);
                $_SESSION['success'] = 'تم حفظ وقت الحضور الإجباري للعمال العاديين بنجاح!';
            }
        }

        // إعادة التوجيه إذا لم يكن هناك أخطاء
        if (empty($errors)) {
            header('Location: production_attendance_rules.php');
            exit;
        }
    }

    // جلب وقت الحضور الإجباري الحالي
    $stmt = $db->prepare("SELECT production_required_check_in, regular_required_check_in FROM settings WHERE id = 1");
    $stmt->execute();
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$settings) {
        throw new Exception("لم يتم العثور على إعدادات النظام.");
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في production_attendance_rules.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = $e->getMessage();
}
?>

<main>
    <h1><i class="fas fa-user-clock"></i> إدارة قواعد حضور العمال</h1>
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

    <h2><i class="fas fa-clock"></i> وقت الحضور الإجباري لعمال الإنتاج</h2>
    <form method="POST">
        <label for="production_required_check_in"><i class="fas fa-sign-in-alt"></i> وقت الحضور الإجباري (اختياري)</label>
        <input type="time" name="production_required_check_in" value="<?php echo $settings['production_required_check_in'] ? date('H:i', strtotime($settings['production_required_check_in'])) : ''; ?>">
        <div class="buttons">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> حفظ</button>
            <button type="submit" name="cancel_production" class="btn btn-cancel"><i class="fas fa-times"></i> إلغاء</button>
        </div>
    </form>

    <h2><i class="fas fa-clock"></i> وقت الحضور الإجباري للعمال العاديين</h2>
    <form method="POST">
        <label for="regular_required_check_in"><i class="fas fa-sign-in-alt"></i> وقت الحضور الإجباري (اختياري)</label>
        <input type="time" name="regular_required_check_in" value="<?php echo $settings['regular_required_check_in'] ? date('H:i', strtotime($settings['regular_required_check_in'])) : ''; ?>">
        <div class="buttons">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> حفظ</button>
            <button type="submit" name="cancel_regular" class="btn btn-cancel"><i class="fas fa-times"></i> إلغاء</button>
        </div>
    </form>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>