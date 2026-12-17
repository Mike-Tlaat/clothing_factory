<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $errors = [];
    $success = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $current_password = trim($_POST['current_password'] ?? '');
        $new_password = trim($_POST['new_password'] ?? '');
        $confirm_password = trim($_POST['confirm_password'] ?? '');

        if (!$current_password || !$new_password || !$confirm_password) {
            $errors[] = 'جميع الحقول مطلوبة.';
        }
        if ($new_password !== $confirm_password) {
            $errors[] = 'كلمات المرور الجديدة غير متطابقة.';
        }
        if (strlen($new_password) < 6) {
            $errors[] = 'كلمة المرور الجديدة يجب أن تكون 6 أحرف على الأقل.';
        }

        if (empty($errors)) {
            $stmt = $db->prepare("SELECT id FROM users WHERE username = ? AND password = ?");
            $stmt->execute([$_SESSION['user_id'], $current_password]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($user) {
                $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$new_password, $user['id']]);
                $success = 'تم تغيير كلمة المرور بنجاح.';
            } else {
                $errors[] = 'كلمة المرور الحالية غير صحيحة.';
            }
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في settings_change_password.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء معالجة البيانات.';
}
?>

<main class="settings-container" style="max-width: 640px; margin: 0 auto;">
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-key"></i> أمان الحساب وكلمة المرور</h1>
            <p class="page-subtitle">قم بتحديث كلمة المرور لحماية بيانات النظام والمصنع.</p>
        </div>
        <div class="top-actions">
            <a href="settings_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>رجوع للإعدادات</span>
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <strong>تنبيه:</strong>
                <?php foreach ($errors as $error): ?>
                    <p style="margin: 2px 0;"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <div>
                <strong>نجاح:</strong> <?php echo htmlspecialchars($success); ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="settings-card">
        <form method="POST">
            <div class="form-group">
                <label for="current_password"><i class="fas fa-lock"></i> كلمة المرور الحالية</label>
                <input type="password" id="current_password" name="current_password" required placeholder="أدخل كلمة المرور الحالية...">
            </div>

            <div class="form-group">
                <label for="new_password"><i class="fas fa-shield-alt"></i> كلمة المرور الجديدة</label>
                <input type="password" id="new_password" name="new_password" required minlength="6" placeholder="6 أحرف أو أرقام على الأقل...">
            </div>

            <div class="form-group">
                <label for="confirm_password"><i class="fas fa-check"></i> تأكيد كلمة المرور الجديدة</label>
                <input type="password" id="confirm_password" name="confirm_password" required minlength="6" placeholder="أعد كتابة كلمة المرور الجديدة...">
            </div>

            <div class="inline-actions" style="margin-top: 24px; justify-content: flex-end;">
                <a href="settings_index.php" class="btn btn-secondary">إلغاء</a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> <span>تحديث كلمة المرور</span>
                </button>
            </div>
        </form>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>