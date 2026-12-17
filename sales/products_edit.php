<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];

try {
    $id = $_GET['id'] ?? 0;
    if (!$id) {
        throw new Exception("معرف المنتج غير موجود.");
    }

    $stmt = $db->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$product) {
        header('Location: products_index.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim($_POST['name'] ?? '');
        $quantity = intval($_POST['quantity'] ?? 0);
        $product_code = trim($_POST['product_code'] ?? '');
        $image = $product['image'];

        if (!$name) {
            $errors[] = 'اسم المنتج مطلوب.';
        }
        if ($quantity < 0) {
            $errors[] = 'الكمية يجب ألا تكون سالبة.';
        }
        if (!$product_code) {
            $errors[] = 'كود المنتج مطلوب.';
        }

        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $allowed_types = ['image/jpeg', 'image/png'];
            $max_size = 20 * 1024 * 1024; // 20MB
            $file_type = mime_content_type($_FILES['image']['tmp_name']);
            $file_size = $_FILES['image']['size'];
            if (!in_array($file_type, $allowed_types)) {
                $errors[] = 'نوع الملف غير مدعوم. يرجى رفع صورة بصيغة JPG أو PNG.';
            } elseif ($file_size > $max_size) {
                $errors[] = 'حجم الصورة يجب ألا يتجاوز 20 ميجابايت.';
            } else {
                $upload_dir = __DIR__ . '/../Uploads/products/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                $file_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $new_image = 'product_' . time() . '.' . $file_ext;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $new_image)) {
                    if ($product['image'] && file_exists($upload_dir . $product['image'])) {
                        unlink($upload_dir . $product['image']);
                    }
                    $image = $new_image;
                } else {
                    $errors[] = 'فشل في رفع الصورة الجديدة. حاول مرة أخرى.';
                }
            }
        }

        if (empty($errors)) {
            $stmt = $db->prepare("UPDATE products SET name = ?, quantity = ?, product_code = ?, image = ? WHERE id = ?");
            $stmt->execute([$name, $quantity, $product_code, $image, $id]);
            header('Location: products_index.php');
            exit;
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في products_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء تعديل بيانات المنتج.';
}
?>

<main class="settings-container products-edit-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-edit text-primary"></i> تعديل بيانات المنتج</h1>
            <p class="subtitle">تعديل مواصفات الموديل، رصيد القطع، أو تحديث صورة العرض</p>
        </div>
        <div class="page-actions">
            <a href="products_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع للمنتجات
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
                <i class="fas fa-tshirt text-primary"></i> بيانات الموديل: <?php echo htmlspecialchars($product['name']); ?>
            </h2>
        </div>

        <form method="POST" enctype="multipart/form-data" class="form-grid">
            <div class="form-group">
                <label for="name"><i class="fas fa-tag"></i> اسم المنتج / الموديل <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($product['name']); ?>" required>
            </div>

            <div class="form-group">
                <label for="product_code"><i class="fas fa-barcode"></i> كود المنتج / الموديل <span class="text-danger">*</span></label>
                <input type="text" id="product_code" name="product_code" value="<?php echo htmlspecialchars($product['product_code']); ?>" required>
            </div>

            <div class="form-group">
                <label for="quantity"><i class="fas fa-layer-group"></i> رصيد المخزن الحالي (قطع) <span class="text-danger">*</span></label>
                <input type="number" id="quantity" name="quantity" step="1" min="0" value="<?php echo htmlspecialchars($product['quantity']); ?>" required>
            </div>

            <div class="form-group">
                <label for="image"><i class="fas fa-upload"></i> تحديث صورة المنتج (اختياري)</label>
                <input type="file" id="image" name="image" accept="image/jpeg,image/png">
                <small class="text-muted" style="display:block; margin-top:4px;">اترك الحقل فارغاً إذا كنت لا ترغب في تغيير الصورة الحالية.</small>
            </div>

            <div class="form-group full-width" style="margin-top: 10px;">
                <label><i class="fas fa-image"></i> معاينة الصورة الحالية للمنتج:</label>
                <div style="margin-top: 8px; display: inline-block;">
                    <?php if ($product['image'] && file_exists(__DIR__ . '/../Uploads/products/' . $product['image'])): ?>
                        <div style="border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 6px; background: var(--bg-subtle); display: inline-flex; align-items: center; gap: 12px;">
                            <img src="<?php echo $ASSET_BASE; ?>Uploads/products/<?php echo htmlspecialchars($product['image']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>" style="width: 80px; height: 80px; object-fit: cover; border-radius: var(--radius-xs);">
                            <div>
                                <span class="badge badge-success" style="display: inline-block; margin-bottom: 4px;">صورة مفعلة</span>
                                <p class="text-muted" style="margin: 0; font-size: 0.8rem;"><?php echo htmlspecialchars($product['image']); ?></p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div style="border: 1px dashed var(--border-color-strong); border-radius: var(--radius-sm); padding: 16px 24px; background: var(--bg-subtle); display: inline-flex; align-items: center; gap: 10px; color: var(--text-muted);">
                            <i class="fas fa-image fa-2x" style="opacity: 0.4;"></i>
                            <span>لا توجد صورة مسجلة لهذا الموديل حتى الآن</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-actions full-width" style="display: flex; gap: 10px; justify-content: flex-start; margin-top: 10px;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> حفظ التعديلات
                </button>
                <a href="products_index.php" class="btn btn-secondary">
                    إلغاء
                </a>
            </div>
        </form>
    </section>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>