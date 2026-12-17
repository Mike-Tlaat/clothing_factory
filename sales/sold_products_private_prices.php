<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$client_id = intval($_GET['client_id'] ?? 0);
$errors = [];

try {
    if ($client_id <= 0) {
        throw new Exception('بيانات غير مكتملة.');
    }

    $client_stmt = $db->prepare("SELECT id, name, phone FROM special_clients WHERE id = ?");
    $client_stmt->execute([$client_id]);
    $client = $client_stmt->fetch(PDO::FETCH_ASSOC);
    if (!$client) {
        throw new Exception('العميل غير موجود.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_price'])) {
        $item_name = trim($_POST['item_name'] ?? '');
        $product_code = trim($_POST['product_code'] ?? '');
        $price_per_unit = floatval($_POST['price_per_unit'] ?? 0);
        if ($item_name && $price_per_unit > 0) {
            $stmt = $db->prepare("INSERT INTO special_client_prices (client_id, item_name, product_code, price_per_unit) VALUES (?, ?, ?, ?)");
            $stmt->execute([$client_id, $item_name, $product_code ?: null, $price_per_unit]);
            header("Location: sold_products_private_prices.php?client_id=$client_id");
            exit;
        }
        $errors[] = 'يرجى إدخال اسم صنف وسعر صالح أكبر من صفر.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_price'])) {
        $price_id = intval($_POST['price_id'] ?? 0);
        if ($price_id > 0) {
            $stmt = $db->prepare("DELETE FROM special_client_prices WHERE id = ? AND client_id = ?");
            $stmt->execute([$price_id, $client_id]);
            header("Location: sold_products_private_prices.php?client_id=$client_id");
            exit;
        }
        $errors[] = 'خطأ أثناء حذف السعر.';
    }

    $prices_stmt = $db->prepare("SELECT id, item_name, product_code, price_per_unit FROM special_client_prices WHERE client_id = ? ORDER BY item_name, id");
    $prices_stmt->execute([$client_id]);
    $prices = $prices_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_prices.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = $e->getMessage();
}
?>

<main class="settings-container sold-products-private-prices-page">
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

    <?php if (!empty($client)): ?>
        <header class="page-header">
            <div class="page-header-content">
                <h1>
                    <i class="fas fa-tags text-primary"></i> 
                    لائحة أسعار: <?php echo htmlspecialchars($client['name']); ?>
                </h1>
                <p class="subtitle">
                    قائمة أسعار الأصناف المعتمدة لحساب هذا العميل (تُطبق تلقائياً في فواتيره الخاصة)
                </p>
            </div>
            <div class="page-actions" style="display: flex; gap: 8px;">
                <a href="sold_products_private_add.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-primary">
                    <i class="fas fa-file-invoice"></i> إنشاء فاتورة للعميل
                </a>
                <a href="sold_products_private_view.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-right"></i> رجوع لملف العميل
                </a>
            </div>
        </header>

        <!-- كارت إضافة سعر صنف جديد -->
        <section class="card mb-4">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
                <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-plus-circle text-primary"></i> تسجيل صنف وسعر جديد للعميل
                </h2>
            </div>

            <form method="POST" class="form-grid">
                <div class="form-group">
                    <label for="item_name"><i class="fas fa-box"></i> اسم الصنف / الموديل <span class="text-danger">*</span></label>
                    <input type="text" id="item_name" name="item_name" placeholder="مثال: ترنج رجالي بيكا، تيشرت قطن 100%" required>
                </div>

                <div class="form-group">
                    <label for="product_code"><i class="fas fa-barcode"></i> كود المنتج <span class="text-muted">(أرقام / حروف / رموز - اختياري)</span></label>
                    <input type="text" id="product_code" name="product_code" placeholder="مثال: PRD-102 أو #B55">
                </div>

                <div class="form-group">
                    <label for="price_per_unit"><i class="fas fa-coins"></i> سعر بيع القطعة (ج.م) <span class="text-danger">*</span></label>
                    <input type="number" id="price_per_unit" name="price_per_unit" step="0.01" min="0.01" placeholder="مثال: 120.00" required>
                </div>

                <div class="form-actions full-width" style="margin-top: 10px;">
                    <button type="submit" name="add_price" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ السعر
                    </button>
                </div>
            </form>
        </section>

        <!-- جدول قائمة الأسعار المعتمدة -->
        <section class="card mb-4">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center;">
                <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-list text-primary"></i> الأصناف المسجلة (<?php echo count($prices); ?> صنف)
                </h2>
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 50px;"><i class="fas fa-hashtag"></i></th>
                            <th><i class="fas fa-box-open"></i> اسم الصنف</th>
                            <th><i class="fas fa-barcode"></i> كود المنتج</th>
                            <th><i class="fas fa-coins"></i> سعر بيع القطعة</th>
                            <th style="width: 180px; text-align: center;"><i class="fas fa-cogs"></i> الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($prices)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center; padding: 36px 16px; color: var(--text-muted);">
                                    <i class="fas fa-tag fa-3x" style="opacity: 0.3; margin-bottom: 12px; display: block;"></i>
                                    لا توجد أسعار مسجلة لهذا العميل حتى الآن. استخدم النموذج أعلاه لإضافة صنف.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($prices as $index => $price): ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                                    <td style="font-weight: 700; color: var(--text-primary);"><?php echo htmlspecialchars($price['item_name']); ?></td>
                                    <td>
                                        <?php if (!empty($price['product_code'])): ?>
                                            <span class="badge" style="background: rgba(2, 132, 199, 0.1); color: var(--primary); font-weight:700; font-size: 0.88rem;">
                                                <i class="fas fa-barcode"></i> <?php echo htmlspecialchars($price['product_code']); ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-weight: 800; color: var(--primary, #0284c7); font-size: 1.05rem;">
                                        <?php echo number_format($price['price_per_unit'], 2); ?> ج.م
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: 6px; justify-content: center; align-items: center;">
                                            <a href="sold_products_private_price_edit.php?client_id=<?php echo urlencode($client_id); ?>&price_id=<?php echo urlencode($price['id']); ?>" class="btn btn-sm btn-primary" title="تعديل">
                                                <i class="fas fa-edit"></i> تعديل
                                            </a>
                                            <form method="POST" style="display:inline; margin:0;" onsubmit="return confirm('هل أنت متأكد من حذف هذا السعر؟');">
                                                <input type="hidden" name="price_id" value="<?php echo $price['id']; ?>">
                                                <button type="submit" name="delete_price" class="btn btn-sm btn-danger" title="حذف">
                                                    <i class="fas fa-trash"></i> حذف
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
