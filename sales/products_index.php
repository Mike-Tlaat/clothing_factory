<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$error = '';
$success = '';

try {
    $products = [];
    
    // معالجة طلب الحذف المنطقي
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
        $delete_id = intval($_POST['delete_id'] ?? 0);
        if ($delete_id) {
            $db->beginTransaction();
            try {
                // استرجاع الصورة وحذفها إذا وجدت
                $stmt = $db->prepare("SELECT image FROM products WHERE id = ?");
                $stmt->execute([$delete_id]);
                $image = $stmt->fetchColumn();
                if ($image && file_exists(__DIR__ . '/../Uploads/products/' . $image)) {
                    unlink(__DIR__ . '/../Uploads/products/' . $image);
                }

                // تحديث حقل is_deleted بدلاً من حذف السجل
                $stmt = $db->prepare("UPDATE products SET is_deleted = 1 WHERE id = ?");
                $stmt->execute([$delete_id]);

                $db->commit();
                $success = 'تم حذف المنتج بنجاح.';
            } catch (Exception $e) {
                $db->rollBack();
                file_put_contents(__DIR__ . '/../debug.log', "خطأ أثناء حذف المنتج: " . $e->getMessage() . "\n", FILE_APPEND);
                $error = 'حدث خطأ أثناء حذف المنتج.';
            }
        }
    }

    // جلب المنتجات غير المحذوفة
    $stmt = $db->query("SELECT * FROM products WHERE is_deleted = 0 ORDER BY id DESC");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_products_count = count($products);
    $total_pieces = array_sum(array_column($products, 'quantity'));
    $low_stock_count = count(array_filter($products, fn($p) => (int)$p['quantity'] <= 5));
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في products_index.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main class="settings-container products-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-tshirt text-primary"></i> إدارة منتجات المصنع</h1>
            <p class="subtitle">دليل المنتجات الجاهزة والملابس المصنعة وأكوادها ورصيد المخزون</p>
        </div>
        <div class="page-actions">
            <a href="products_add.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> إضافة منتج جديد
            </a>
            <a href="sold_products_index.php" class="btn btn-secondary">
                <i class="fas fa-file-invoice"></i> فواتير المبيعات
            </a>
        </div>
    </header>

    <?php if ($error): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success mb-4">
            <i class="fas fa-check-circle"></i>
            <div><?php echo htmlspecialchars($success); ?></div>
        </div>
    <?php endif; ?>

    <!-- بطاقات المؤشرات الإحصائية للمنتجات -->
    <section class="stats-grid mb-4">
        <div class="stat-card highlight">
            <div class="stat-icon" style="background: rgba(16, 185, 129, 0.12); color: #059669;">
                <i class="fas fa-boxes"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي رصيد المخزون</span>
                <span class="stat-value text-success"><?php echo number_format($total_pieces, 0); ?> <small>قطعة</small></span>
                <span class="stat-hint"><i class="fas fa-cubes"></i> مجموع القطع الجاهزة بالمخزن</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="fas fa-tags"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">عدد موديلات المنتجات</span>
                <span class="stat-value text-primary"><?php echo $total_products_count; ?></span>
                <span class="stat-hint"><i class="fas fa-tshirt"></i> صنف ملابس وموديل مسجل</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">أصناف منخفضة الرصيد</span>
                <span class="stat-value text-warning"><?php echo $low_stock_count; ?></span>
                <span class="stat-hint">كميتها 5 قطع أو أقل بالمستودع</span>
            </div>
        </div>
    </section>

    <!-- شريط البحث والتصفية السريع -->
    <section class="card toolbar-card mb-4">
        <div style="display: flex; gap: 12px; align-items: center; width: 100%;">
            <div style="flex: 1; position: relative;">
                <input type="text" id="productSearch" placeholder="بحث سريع باسم الموديل أو كود المنتج..." oninput="filterProducts()" style="width: 100%; padding-right: 36px;">
                <i class="fas fa-search" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: var(--text-muted, #94a3b8);"></i>
            </div>
        </div>
    </section>

    <!-- جدول قائمة المنتجات -->
    <section class="card mb-4">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-tshirt text-primary"></i> قائمة منتجات المصنع والموديلات
            </h2>
            <span class="badge badge-secondary"><?php echo $total_products_count; ?> منتج</span>
        </div>

        <div class="table-wrap">
            <table class="data-table" id="productsTable">
                <thead>
                    <tr>
                        <th style="width: 60px;" class="text-center">الصورة</th>
                        <th style="min-width: 180px;"><i class="fas fa-tag"></i> اسم المنتج / الموديل</th>
                        <th style="min-width: 130px;"><i class="fas fa-barcode"></i> كود المنتج</th>
                        <th class="text-center" style="min-width: 140px;"><i class="fas fa-boxes"></i> الكمية</th>
                        <th class="text-center" style="width: 140px;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($products)): ?>
                        <?php foreach ($products as $product): ?>
                            <tr class="product-row">
                                <td class="text-center">
                                    <?php if ($product['image'] && file_exists(__DIR__ . '/../Uploads/products/' . $product['image'])): ?>
                                        <img src="<?php echo $ASSET_BASE; ?>Uploads/products/<?php echo htmlspecialchars($product['image']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>" style="width: 44px; height: 44px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color);">
                                    <?php else: ?>
                                        <div style="width: 44px; height: 44px; border-radius: 8px; background: var(--bg-muted, #f1f5f9); display: inline-flex; align-items: center; justify-content: center; color: var(--text-muted); font-size: 1.1rem;">
                                            <i class="fas fa-tshirt"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong class="product-name"><?php echo htmlspecialchars($product['name']); ?></strong>
                                    <div class="text-muted" style="font-size: 0.75rem;">رقم: #<?php echo htmlspecialchars($product['id']); ?></div>
                                </td>
                                <td>
                                    <span class="badge badge-secondary font-mono product-code" style="font-size: 0.85rem; letter-spacing: 0.5px;">
                                        <i class="fas fa-barcode"></i> <?php echo htmlspecialchars($product['product_code']); ?>
                                    </span>
                                </td>
                                <td class="text-end font-mono">
                                    <?php if ((int)$product['quantity'] <= 0): ?>
                                        <span class="badge badge-danger">نفد المخزون (0)</span>
                                    <?php elseif ((int)$product['quantity'] <= 5): ?>
                                        <span class="badge badge-warning"><?php echo number_format($product['quantity'], 0); ?> قطعة (منخفض)</span>
                                    <?php else: ?>
                                        <strong class="text-success" style="font-size: 1.05rem;">
                                            <?php echo number_format($product['quantity'], 0); ?> <small style="font-size: 0.75rem;">قطعة</small>
                                        </strong>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div style="display: flex; gap: 6px; justify-content: center;">
                                        <a href="products_edit.php?id=<?php echo urlencode($product['id']); ?>" class="btn btn-sm btn-outline-primary" title="تعديل المنتج">
                                            <i class="fas fa-edit"></i> تعديل
                                        </a>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('تحذير: هل أنت متأكد من حذف هذا المنتج؟');">
                                            <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($product['id']); ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-4 text-muted">
                                <i class="fas fa-info-circle"></i> لا توجد منتجات مسجلة حالياً
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<script>
function filterProducts() {
    const query = (document.getElementById('productSearch')?.value || '').toLowerCase().trim();
    const rows = document.querySelectorAll('#productsTable tbody tr.product-row');
    rows.forEach(row => {
        const name = (row.querySelector('.product-name')?.textContent || '').toLowerCase();
        const code = (row.querySelector('.product-code')?.textContent || '').toLowerCase();
        if (name.includes(query) || code.includes(query)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>