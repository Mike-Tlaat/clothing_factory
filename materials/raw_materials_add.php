<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim($_POST['name'] ?? '');
        $quantity = floatval($_POST['quantity'] ?? 0);
        $unit = trim($_POST['unit'] ?? '');
        $supplier_name = trim($_POST['supplier_name'] ?? '') ?: null;

        if (!$name) {
            $errors[] = 'اسم المادة الخام مطلوب.';
        }
        if ($quantity <= 0) {
            $errors[] = 'الكمية يجب أن تكون أكبر من صفر.';
        }
        if (!$unit) {
            $errors[] = 'وحدة القياس مطلوبة.';
        }

        if (empty($errors)) {
            $stmt = $db->prepare("SELECT id, quantity FROM raw_materials WHERE name = ? AND unit = ? AND (supplier_name = ? OR (supplier_name IS NULL AND ? IS NULL))");
            $stmt->execute([$name, $unit, $supplier_name, $supplier_name]);
            $existing_material = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($existing_material) {
                $new_quantity = $existing_material['quantity'] + $quantity;
                $stmt = $db->prepare("UPDATE raw_materials SET quantity = ?, supplier_name = ? WHERE id = ?");
                $stmt->execute([$new_quantity, $supplier_name, $existing_material['id']]);
            } else {
                $stmt = $db->prepare("INSERT INTO raw_materials (name, quantity, unit, supplier_name) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $quantity, $unit, $supplier_name]);
            }
            header('Location: raw_materials_index.php');
            exit;
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في raw_materials_add.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء حفظ المادة الخام.';
}
?>

<main class="settings-container raw-materials-add-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-plus-circle text-primary"></i> إضافة مادة خام جديدة</h1>
            <p class="subtitle">تسجيل خامة جديدة أو زيادة رصيد خامة موجودة بالمستودع</p>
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
                <i class="fas fa-cubes text-primary"></i> بيانات المادة الخام
            </h2>
            <p class="text-muted" style="font-size: 0.85rem; margin: 4px 0 0 0;">
                إذا كانت الخامة مسجلة بنفس الوحدة والمورد سيتم إضافة الكمية الجديدة إلى رصيدها الحالي تلقائياً
            </p>
        </div>

        <form method="POST" class="form-grid">
            <div class="form-group">
                <label for="name"><i class="fas fa-tag"></i> اسم المادة الخام <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" list="materials_datalist" placeholder="مثال: قماش ميلتون أسود، خيط تطريز، أستك 4سم" value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" required>
                <datalist id="materials_datalist">
                    <option value="قماش سنجل قطن">
                    <option value="قماش ميلتون">
                    <option value="قماش بيكا">
                    <option value="قماش وتربروف">
                    <option value="خيط بوليستر">
                    <option value="أستك مطاطي">
                    <option value="سوست عظم">
                    <option value="أزرار بلاستيك">
                </datalist>
            </div>

            <div class="form-group">
                <label for="quantity"><i class="fas fa-balance-scale"></i> الكمية الواردة <span class="text-danger">*</span></label>
                <input type="number" id="quantity" name="quantity" step="0.01" min="0.01" placeholder="مثال: 150.00" value="<?php echo isset($_POST['quantity']) ? htmlspecialchars($_POST['quantity']) : ''; ?>" required>
            </div>

            <div class="form-group">
                <label for="unit"><i class="fas fa-ruler"></i> وحدة القياس <span class="text-danger">*</span></label>
                <input type="text" id="unit" name="unit" list="units_datalist" placeholder="مثال: كجم، متر، طاقة، بكرة" value="<?php echo isset($_POST['unit']) ? htmlspecialchars($_POST['unit']) : ''; ?>" required>
                <datalist id="units_datalist">
                    <option value="كجم">
                    <option value="متر">
                    <option value="طاقة">
                    <option value="ثوب">
                    <option value="بكرة">
                    <option value="قطعة">
                    <option value="دزينة">
                </datalist>
            </div>

            <div class="form-group">
                <label for="supplier_name"><i class="fas fa-truck"></i> اسم المورد (اختياري)</label>
                <input type="text" id="supplier_name" name="supplier_name" placeholder="اسم المورد أو الشركة الموردة" value="<?php echo isset($_POST['supplier_name']) ? htmlspecialchars($_POST['supplier_name']) : ''; ?>">
            </div>

            <div class="form-actions full-width" style="display: flex; gap: 10px; justify-content: flex-start; margin-top: 10px;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> حفظ وإضافة للمستودع
                </button>
                <a href="raw_materials_index.php" class="btn btn-secondary">
                    إلغاء
                </a>
            </div>
        </form>
    </section>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>