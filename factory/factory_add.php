<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];
$name = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    if (empty($name)) {
        $errors[] = 'يرجى إدخال اسم المصنع / ورشة التشغيل.';
    }
    if (empty($phone)) {
        $errors[] = 'يرجى إدخال رقم هاتف المسؤول أو المصنع.';
    }

    if (empty($errors)) {
        try {
            $stmt = $db->prepare("INSERT INTO factories (name, phone) VALUES (?, ?)");
            $stmt->execute([$name, $phone]);
            $_SESSION['success'] = 'تم تسجيل المصنع بنجاح.';
            header("Location: factories_index.php");
            exit;
        } catch (PDOException $e) {
            file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_add.php: " . $e->getMessage() . "\n", FILE_APPEND);
            $errors[] = 'حدث خطأ في قاعدة البيانات أثناء تسجيل المصنع: ' . $e->getMessage();
        }
    }
}
?>

<main class="settings-container">
    <div class="page-header" style="margin-bottom: var(--spacing-lg); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 4px 0; font-size: 1.55rem; font-weight: 800; color: var(--text-color);">
                <i class="fas fa-plus-circle" style="color: var(--primary-color);"></i> إضافة مصنع جديد
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.92rem;">
                تسجيل مصنع أو ورشة تشغيل خارجية جديدة لربطها بالصادر والوارد والمصنعية
            </p>
        </div>
        <div class="top-actions">
            <a href="factories_index.php" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                <i class="fas fa-arrow-right"></i> <span>رجوع لقائمة المصانع</span>
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: var(--danger-light); border: 1px solid var(--danger-border); color: var(--danger); display: flex; align-items: flex-start; gap: 10px;">
            <i class="fas fa-exclamation-triangle" style="margin-top: 3px;"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <p style="margin: 0 0 4px 0;"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="card" style="max-width: 640px; margin: 0 auto; background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 14px; box-shadow: var(--shadow-sm); overflow: hidden;">
        <div class="card-header" style="padding: 16px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-industry" style="color: var(--primary-color); font-size: 1.15rem;"></i>
            <h2 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                بيانات المصنع أو ورشة التشغيل
            </h2>
        </div>
        <div class="card-body" style="padding: 24px 22px;">
            <form method="POST" action="factory_add.php">
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="name" style="display: block; margin-bottom: 8px; font-weight: 700; color: var(--text-color); font-size: 0.92rem;">
                        <i class="fas fa-building" style="color: var(--primary-color); margin-inline-end: 6px;"></i> اسم المصنع / ورشة التشغيل <span style="color: var(--danger);">*</span>
                    </label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="أدخل اسم المصنع أو الورشة..." value="<?php echo htmlspecialchars($name); ?>" required autofocus
                        style="width: 100%; height: 42px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 14px; font-size: 0.95rem;">
                </div>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label for="phone" style="display: block; margin-bottom: 8px; font-weight: 700; color: var(--text-color); font-size: 0.92rem;">
                        <i class="fas fa-phone" style="color: var(--primary-color); margin-inline-end: 6px;"></i> رقم هاتف المسؤول <span style="color: var(--danger);">*</span>
                    </label>
                    <input type="text" id="phone" name="phone" class="form-control" placeholder="أدخل رقم الهاتف للتواصل..." value="<?php echo htmlspecialchars($phone); ?>" required
                        style="width: 100%; height: 42px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 14px; font-size: 0.95rem;">
                </div>

                <div style="display: flex; gap: 12px; align-items: center; justify-content: flex-start; padding-top: 8px; border-top: 1px solid var(--border-color-subtle);">
                    <button type="submit" class="btn btn-primary" style="height: 42px; padding: 0 24px; display: inline-flex; align-items: center; gap: 8px; font-weight: 700;">
                        <i class="fas fa-save"></i> <span>حفظ المصنع</span>
                    </button>
                    <a href="factories_index.php" class="btn btn-secondary" style="height: 42px; padding: 0 20px; display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                        <i class="fas fa-times"></i> <span>إلغاء</span>
                    </a>
                </div>
            </form>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
