<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];
$id = intval($_GET['id'] ?? $_POST['id'] ?? 0);

if ($id <= 0) {
    header("Location: supplier_advances.php");
    exit;
}

try {
    $stmt = $db->prepare("SELECT id, name, phone FROM suppliers WHERE id = ?");
    $stmt->execute([$id]);
    $supplier = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$supplier) {
        header("Location: supplier_advances.php");
        exit;
    }
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في supplier_edit.php (Fetch): " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = "حدث خطأ أثناء تحميل بيانات المورد.";
}

$name = $supplier['name'] ?? '';
$phone = $supplier['phone'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    if (empty($name)) {
        $errors[] = 'يرجى إدخال اسم المورد أو الشركة.';
    }

    $cleanPhone = preg_replace('/[\s\-]/', '', $phone);
    if (!empty($phone) && !preg_match('/^\+?\d{8,16}$/', $cleanPhone)) {
        $errors[] = 'يرجى إدخال رقم هاتف صالح (8 إلى 16 رقماً).';
    }

    if (empty($errors)) {
        try {
            $stmt = $db->prepare("UPDATE suppliers SET name = ?, phone = ? WHERE id = ?");
            $stmt->execute([$name, $cleanPhone ?: $phone, $id]);
            $_SESSION['success'] = 'تم تعديل بيانات المورد بنجاح.';
            header("Location: supplier_advances.php");
            exit;
        } catch (PDOException $e) {
            file_put_contents(__DIR__ . '/../debug.log', "خطأ في supplier_edit.php (Update): " . $e->getMessage() . "\n", FILE_APPEND);
            $errors[] = 'حدث خطأ في قاعدة البيانات أثناء حفظ التعديلات: ' . $e->getMessage();
        }
    }
}
?>

<main class="settings-container">
    <div class="page-header" style="margin-bottom: var(--spacing-lg); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 4px 0; font-size: 1.55rem; font-weight: 800; color: var(--text-color);">
                <i class="fas fa-edit" style="color: var(--primary-color);"></i> تعديل بيانات المورد
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.92rem;">
                تعديل الاسم أو رقم الهاتف للمورد #<?php echo $id; ?>
            </p>
        </div>
        <div class="top-actions" style="display: flex; align-items: center; gap: 10px;">
            <a href="supplier_advance_details.php?id=<?php echo urlencode($id); ?>" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                <i class="fas fa-file-invoice"></i> <span>كشف حساب وسُلف المورد</span>
            </a>
            <a href="supplier_advances.php" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                <i class="fas fa-arrow-right"></i> <span>رجوع لقائمة الموردين</span>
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
        <div class="card-header" style="padding: 16px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-user-tie" style="color: var(--primary-color); font-size: 1.15rem;"></i>
                <h2 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                    تعديل بيانات المورد
                </h2>
            </div>
            <span class="badge" style="padding: 4px 10px; border-radius: 20px; background: rgba(79, 70, 229, 0.1); color: var(--primary-color); font-weight: 700; font-size: 0.85rem;">
                <i class="fas fa-hashtag"></i> كود المورد: <?php echo $id; ?>
            </span>
        </div>
        <div class="card-body" style="padding: 24px 22px;">
            <form method="POST" action="supplier_edit.php?id=<?php echo urlencode($id); ?>">
                <input type="hidden" name="id" value="<?php echo $id; ?>">

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="name" style="display: block; margin-bottom: 8px; font-weight: 700; color: var(--text-color); font-size: 0.92rem;">
                        <i class="fas fa-user-tie" style="color: var(--primary-color); margin-inline-end: 6px;"></i> اسم المورد / الشركة <span style="color: var(--danger);">*</span>
                    </label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="أدخل اسم المورد..." value="<?php echo htmlspecialchars($name); ?>" required autofocus
                        style="width: 100%; height: 42px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 14px; font-size: 0.95rem;">
                </div>

                <div class="form-group" style="margin-bottom: 24px;">
                    <label for="phone" style="display: block; margin-bottom: 8px; font-weight: 700; color: var(--text-color); font-size: 0.92rem;">
                        <i class="fas fa-phone" style="color: var(--primary-color); margin-inline-end: 6px;"></i> رقم هاتف المورد (اختياري)
                    </label>
                    <input type="text" id="phone" name="phone" class="form-control" placeholder="مثال: 01012345678" value="<?php echo htmlspecialchars($phone); ?>"
                        style="width: 100%; height: 42px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 14px; font-size: 0.95rem;">
                </div>

                <div style="display: flex; gap: 12px; align-items: center; justify-content: flex-start; padding-top: 8px; border-top: 1px solid var(--border-color-subtle);">
                    <button type="submit" class="btn btn-primary" style="height: 42px; padding: 0 24px; display: inline-flex; align-items: center; gap: 8px; font-weight: 700;">
                        <i class="fas fa-save"></i> <span>حفظ التعديلات</span>
                    </button>
                    <a href="supplier_advances.php" class="btn btn-secondary" style="height: 42px; padding: 0 20px; display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
                        <i class="fas fa-times"></i> <span>إلغاء</span>
                    </a>
                </div>
            </form>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
