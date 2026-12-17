<?php
require_once __DIR__ . '/config.php';
$style_file = __DIR__ . DIRECTORY_SEPARATOR . 'style.css';
$style_version = file_exists($style_file) ? (string) filemtime($style_file) : '1';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user && $new_password === $confirm_password) {
        $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$new_password, $user['id']]);
        $success = "تم إعادة تعيين كلمة المرور بنجاح";
    } else {
        $error = "اسم المستخدم غير صحيح أو كلمات المرور غير متطابقة";
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>استعادة كلمة المرور - <?php echo htmlspecialchars(getFactoryName()); ?></title>
    <link rel="icon" type="image/x-icon" href="112233.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <script>
        (function () {
            try {
                var savedTheme = localStorage.getItem('saratex-theme-name') || 'default';
                var savedMode = localStorage.getItem('saratex-theme') || 'light';
                document.documentElement.setAttribute('data-theme', savedTheme);
                document.documentElement.setAttribute('data-mode', savedMode);
                document.documentElement.setAttribute('data-theme-name', savedTheme);
                document.documentElement.style.colorScheme = savedMode;
                if (savedMode === 'dark' && savedTheme === 'default') {
                    document.documentElement.setAttribute('data-theme', 'dark');
                }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="style.css?v=<?php echo htmlspecialchars($style_version); ?>">
</head>
<body style="min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; background-color: var(--bg-app);">
    <div style="position: fixed; top: 16px; left: 16px; display: flex; gap: 8px; z-index: 100;">
        <button type="button" id="darkModeToggle" class="btn btn-secondary btn-icon" title="تبديل الوضع الداكن" aria-label="تبديل الوضع الداكن">
            <svg class="theme-svg-icon theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" fill="currentColor" fill-opacity="0.18"></path><path d="M19 2l.6 1.9 1.9.6-1.9.6-.6 1.9-.6-1.9-1.9-.6 1.9-.6z" fill="currentColor"></path></svg>
        </button>
        <button type="button" class="btn btn-secondary btn-icon theme-picker-btn" title="المظهر والثيمات" aria-label="المظهر والثيمات">
            <svg class="theme-svg-icon theme-icon-palette" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10c.83 0 1.5-.67 1.5-1.5 0-.39-.15-.74-.39-1.01-.24-.26-.39-.61-.39-1 0-.83.67-1.5 1.5-1.5H16c3.31 0 6-2.69 6-6 0-4.97-4.48-8.99-10-8.99z" fill="currentColor" fill-opacity="0.12"></path><circle cx="7.5" cy="11.5" r="1.5" fill="currentColor"></circle><circle cx="10.5" cy="7.5" r="1.5" fill="currentColor"></circle><circle cx="14.5" cy="7.5" r="1.5" fill="currentColor"></circle><circle cx="17.5" cy="11.5" r="1.5" fill="currentColor"></circle></svg>
        </button>
    </div>

    <div class="card" style="width: 100%; max-width: 440px; margin: 0; padding: 36px 32px; text-align: center; border-radius: var(--radius-lg); box-shadow: var(--shadow-xl);">
        <div style="margin-bottom: 24px;">
            <img src="<?php echo htmlspecialchars(getFactoryLogo()); ?>" alt="شعار المصنع" style="max-height: 75px; max-width: 160px; margin: 0 auto 16px; object-fit: contain;">
            <h1 style="font-size: var(--font-size-xl); margin-bottom: 6px; color: var(--primary);">استعادة كلمة المرور</h1>
            <p style="color: var(--text-muted); font-size: var(--font-size-sm); margin: 0;">أدخل اسم المستخدم وكلمة المرور الجديدة</p>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger" style="margin-bottom: 20px; text-align: right;">
                <i class="fas fa-exclamation-circle"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <?php if (isset($success)): ?>
            <div class="alert alert-success" style="margin-bottom: 20px; text-align: right;">
                <i class="fas fa-check-circle"></i>
                <span><?php echo htmlspecialchars($success); ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" style="display: flex; flex-direction: column; gap: 18px; text-align: right;">
            <div class="form-group" style="margin: 0;">
                <label for="username"><i class="fas fa-user"></i> اسم المستخدم</label>
                <input type="text" name="username" id="username" required autocomplete="username" placeholder="أدخل اسم المستخدم">
            </div>

            <div class="form-group" style="margin: 0;">
                <label for="new_password"><i class="fas fa-key"></i> كلمة المرور الجديدة</label>
                <input type="password" name="new_password" id="new_password" required autocomplete="new-password" placeholder="أدخل كلمة المرور الجديدة">
            </div>

            <div class="form-group" style="margin: 0;">
                <label for="confirm_password"><i class="fas fa-check-double"></i> تأكيد كلمة المرور</label>
                <input type="password" name="confirm_password" id="confirm_password" required autocomplete="new-password" placeholder="أعد إدخال كلمة المرور">
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-100" style="margin-top: 8px;">
                <i class="fas fa-save"></i> إعادة تعيين كلمة المرور
            </button>
        </form>

        <div style="margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--border-color-subtle);">
            <a href="index.php" style="color: var(--primary); font-size: var(--font-size-sm); text-decoration: none; font-weight: 600;">
                <i class="fas fa-arrow-right"></i> الرجوع إلى تسجيل الدخول
            </a>
        </div>
    </div>

    <script src="assets/js/core/theme.js?v=<?php echo time(); ?>"></script>
</body>
</html>