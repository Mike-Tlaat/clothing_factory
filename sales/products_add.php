<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim($_POST['name'] ?? '');
        $quantity = trim($_POST['quantity'] ?? '');
        $product_code = trim($_POST['product_code'] ?? '');
        $image = null;

        if (!$name) {
            $errors[] = 'اسم المنتج مطلوب.';
        }
        if ($quantity === '') {
            $errors[] = 'الكمية مطلوبة.';
        } elseif (!is_numeric($quantity) || $quantity < 0) {
            $errors[] = 'الكمية يجب أن تكون رقمًا صحيحًا وغير سالب.';
        } else {
            $quantity = intval($quantity);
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
                $image = 'product_' . time() . '.' . $file_ext;
                if (!move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $image)) {
                    $errors[] = 'فشل في رفع الصورة. حاول مرة أخرى.';
                }
            }
        }

        if (empty($errors)) {
            $stmt = $db->prepare("SELECT id, quantity, image FROM products WHERE name = ? AND product_code = ?");
            $stmt->execute([$name, $product_code]);
            $existing_product = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($existing_product) {
                $new_quantity = $existing_product['quantity'] + $quantity;
                $final_image = $image ?: $existing_product['image'];
                $upload_dir = __DIR__ . '/../Uploads/products/';
                if ($image && $existing_product['image'] && file_exists($upload_dir . $existing_product['image'])) {
                    unlink($upload_dir . $existing_product['image']);
                }
                $stmt = $db->prepare("UPDATE products SET quantity = ?, image = ? WHERE id = ?");
                $stmt->execute([$new_quantity, $final_image, $existing_product['id']]);
            } else {
                $stmt = $db->prepare("INSERT INTO products (name, quantity, product_code, image) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $quantity, $product_code, $image]);
            }
            header('Location: products_index.php');
            exit;
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في products_add.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء حفظ المنتج.';
}
?>

<main class="settings-container products-add-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-plus-circle text-primary"></i> إضافة منتج جديد</h1>
            <p class="subtitle">تسجيل موديل أو زيادة رصيد منتج في مخزن الإنتاج التام بالمصنع</p>
        </div>
        <div class="page-actions">
            <a href="products_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لقائمة المنتجات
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
                <i class="fas fa-tshirt text-primary"></i> بيانات الموديل والمنتج
            </h2>
            <p class="text-muted" style="font-size: 0.85rem; margin: 4px 0 0 0;">
                إذا كان الموديل مسجلاً بنفس الاسم والكود، فسيتم تجميع الكمية الجديدة على رصيد المخزن الحالي تلقائياً.
            </p>
        </div>

        <form method="POST" enctype="multipart/form-data" class="form-grid">
            <div class="form-group">
                <label for="name"><i class="fas fa-tag"></i> اسم المنتج / الموديل <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" list="products_datalist" placeholder="مثال: ترنج رجالي شتوي، تيشرت قطن أوفر سايز" value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" required>
                <datalist id="products_datalist">
                    <option value="تيشرت قطن سنجل">
                    <option value="ترنج ميلتون مبطن">
                    <option value="هودي قطن">
                    <option value="سويت شيرت كاجوال">
                    <option value="بنطلون جوجر">
                    <option value="شورت بيكا">
                </datalist>
            </div>

            <div class="form-group">
                <label for="product_code"><i class="fas fa-barcode"></i> كود المنتج / الموديل <span class="text-danger">*</span></label>
                <input type="text" id="product_code" name="product_code" placeholder="مثال: PRD-101، TSH-2024" value="<?php echo isset($_POST['product_code']) ? htmlspecialchars($_POST['product_code']) : ''; ?>" required>
            </div>

            <div class="form-group">
                <label for="quantity"><i class="fas fa-layer-group"></i> الكمية المضافة (بالقطعة) <span class="text-danger">*</span></label>
                <input type="number" id="quantity" name="quantity" step="1" min="0" placeholder="مثال: 50" value="<?php echo isset($_POST['quantity']) ? htmlspecialchars($_POST['quantity']) : ''; ?>" required>
            </div>

            <div class="form-group">
                <label for="image"><i class="fas fa-camera"></i> صورة المنتج / الموديل (اختياري)</label>
                <input type="file" id="image" name="image" accept="image/jpeg,image/png">
                <small class="text-muted" style="display:block; margin-top:4px;">الصيغ المدعومة: JPG أو PNG بحد أقصى 20 ميجابايت</small>
            </div>

            <div class="form-actions full-width" style="display: flex; gap: 10px; justify-content: flex-start; margin-top: 10px;">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> حفظ وإضافة للمخزن
                </button>
                <a href="products_index.php" class="btn btn-secondary">
                    إلغاء
                </a>
            </div>
        </form>
    </section>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>