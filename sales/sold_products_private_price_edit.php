<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$client_id = intval($_GET['client_id'] ?? 0);
$price_id = intval($_GET['price_id'] ?? 0);
$error = null;

try {
    if ($client_id <= 0 || $price_id <= 0) {
        throw new Exception('بيانات غير مكتملة.');
    }

    $client_stmt = $db->prepare("SELECT name FROM special_clients WHERE id = ?");
    $client_stmt->execute([$client_id]);
    $client = $client_stmt->fetch(PDO::FETCH_ASSOC);
    if (!$client) {
        throw new Exception('العميل غير مسجل.');
    }

    $stmt = $db->prepare("SELECT id, item_name, product_code, price_per_unit FROM special_client_prices WHERE id = ? AND client_id = ?");
    $stmt->execute([$price_id, $client_id]);
    $price = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$price) {
        throw new Exception('السعر المطلوب غير موجود.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_price'])) {
        $item_name = trim($_POST['item_name'] ?? '');
        $product_code = trim($_POST['product_code'] ?? '');
        $price_per_unit = floatval($_POST['price_per_unit'] ?? 0);
        if ($item_name && $price_per_unit > 0) {
            $stmt = $db->prepare("UPDATE special_client_prices SET item_name = ?, product_code = ?, price_per_unit = ? WHERE id = ? AND client_id = ?");
            $stmt->execute([$item_name, $product_code ?: null, $price_per_unit, $price_id, $client_id]);
            header("Location: sold_products_private_prices.php?client_id=$client_id");
            exit;
        }
        $error = 'يرجى إدخال اسم صنف وسعر صالح أكبر من صفر.';
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_price_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main class="settings-container sold-products-private-price-edit-page">
    <?php if ($error): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <p><?php echo htmlspecialchars($error); ?></p>
        </div>
        <div>
            <a href="sold_products_private_prices.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع للائحة الأسعار
            </a>
        </div>
    <?php else: ?>
        <header class="page-header">
            <div class="page-header-content">
                <h1>
                    <i class="fas fa-edit text-primary"></i> 
                    تعديل سعر الصنف للعميل: <?php echo htmlspecialchars($client['name']); ?>
                </h1>
                <p class="subtitle">تعديل اسم الصنف، كود المنتج، أو سعر بيع القطعة المعتمد</p>
            </div>
            <div class="page-actions">
                <a href="sold_products_private_prices.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-right"></i> رجوع للائحة الأسعار
                </a>
            </div>
        </header>

        <section class="card mb-4">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
                <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-tag text-primary"></i> بيانات السعر والصنف
                </h2>
            </div>

            <form method="POST" class="form-grid">
                <div class="form-group">
                    <label for="item_name"><i class="fas fa-box"></i> اسم الصنف / الموديل <span class="text-danger">*</span></label>
                    <input type="text" id="item_name" name="item_name" value="<?php echo htmlspecialchars($price['item_name']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="product_code"><i class="fas fa-barcode"></i> كود المنتج <span class="text-muted">(أرقام / حروف / رموز - اختياري)</span></label>
                    <input type="text" id="product_code" name="product_code" value="<?php echo htmlspecialchars($price['product_code'] ?? ''); ?>" placeholder="مثال: PRD-102 أو #B55">
                </div>

                <div class="form-group">
                    <label for="price_per_unit"><i class="fas fa-coins"></i> سعر بيع القطعة (ج.م) <span class="text-danger">*</span></label>
                    <input type="number" id="price_per_unit" name="price_per_unit" step="0.01" min="0.01" value="<?php echo number_format($price['price_per_unit'], 2, '.', ''); ?>" required>
                </div>

                <div class="form-actions full-width" style="margin-top: 10px; display: flex; gap: 10px;">
                    <button type="submit" name="update_price" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ التعديلات
                    </button>
                    <a href="sold_products_private_prices.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                </div>
            </form>
        </section>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
