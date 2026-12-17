<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];

try {
    $id = intval($_GET['id'] ?? 0);
    if (!$id) {
        throw new Exception("معرف المادة غير موجود.");
    }

    $stmt = $db->prepare("SELECT * FROM raw_materials WHERE id = ?");
    $stmt->execute([$id]);
    $material = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$material) {
        header('Location: raw_materials_index.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim($_POST['name'] ?? '');
        $quantity = floatval($_POST['quantity'] ?? 0);
        $unit = trim($_POST['unit'] ?? '');
        $supplier_name = trim($_POST['supplier_name'] ?? '') ?: null;

        if (!$name) {
            $errors[] = 'اسم المادة الخام مطلوب.';
        }
        if ($quantity < 0) {
            $errors[] = 'الكمية يجب ألا تكون سالبة.';
        }
        if (!$unit) {
            $errors[] = 'وحدة القياس مطلوبة.';
        }

        if (empty($errors)) {
            $stmt = $db->prepare("UPDATE raw_materials SET name = ?, quantity = ?, unit = ?, supplier_name = ? WHERE id = ?");
            $stmt->execute([$name, $quantity, $unit, $supplier_name, $id]);
            header('Location: raw_materials_index.php');
            exit;
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في raw_materials_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = $e->getMessage();
}
?>

<main class="settings-container raw-materials-edit-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-edit text-primary"></i> تعديل بيانات المادة الخام</h1>
            <p class="subtitle">تعديل رصيد أو مسمى الخامة: <strong><?php echo htmlspecialchars($material['name'] ?? ''); ?></strong></p>
        </div>
        <div class="page-actions">
            <a href="raw_materials_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع للمخزون
            </a>
        </div>
    </header>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <p class="mb-1"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <section class="card mb-4">
        <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-sliders-h text-primary"></i> تحديث بيانات الصنف
            </h2>
        </div>

        <form method="POST" class="form-grid">
            <div class="form-group">
                <label for="name"><i class="fas fa-tag"></i> اسم المادة الخام <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($material['name']); ?>" required>
            </div>

            <div class="form-group">
                <label for="quantity"><i class="fas fa-balance-scale"></i> الكمية الحالية بالمستودع <span class="text-danger">*</span></label>
                <input type="number" id="quantity" name="quantity" step="0.01" min="0" value="<?php echo number_format((float)$material['quantity'], 2, '.', ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="unit"><i class="fas fa-ruler"></i> وحدة القياس <span class="text-danger">*</span></label>
                <input type="text" id="unit" name="unit" list="units_datalist" value="<?php echo htmlspecialchars($material['unit']); ?>" required>
                <datalist id="units_datalist">
                    <option value="كجم">
                    <option value="متر">
                    <option value="طاقة">
                    <option value="ثوب">
                    <option value="بكرة">
                    <option value="قطعة">
                </datalist>
            </div>

            <div class="form-group">
                <label for="supplier_name"><i class="fas fa-truck"></i> اسم المورد</label>
                <input type="text" id="supplier_name" name="supplier_name" value="<?php echo htmlspecialchars($material['supplier_name'] ?: ''); ?>" placeholder="اسم المورد أو الشركة">
            </div>

            <div class="form-actions full-width" style="display: flex; gap: 10px; justify-content: flex-start; margin-top: 10px;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> حفظ التعديلات
                </button>
                <a href="raw_materials_index.php" class="btn btn-secondary">
                    إلغاء
                </a>
            </div>
        </form>
    </section>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>