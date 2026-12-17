<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$client_id = intval($_GET['client_id'] ?? 0);
$errors = [];

try {
    if ($client_id <= 0) {
        throw new Exception('بيانات العميل غير مكتملة.');
    }

    $client_stmt = $db->prepare("SELECT id, name, phone FROM special_clients WHERE id = ?");
    $client_stmt->execute([$client_id]);
    $client = $client_stmt->fetch(PDO::FETCH_ASSOC);
    if (!$client) {
        throw new Exception('العميل المطلوب غير مسجل.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_invoice_id'])) {
        $delete_id = intval($_POST['delete_invoice_id']);
        if ($delete_id > 0) {
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("DELETE FROM special_client_account_entries WHERE related_invoice_id = ? AND entry_type = 'invoice'");
                $stmt->execute([$delete_id]);
                $stmt = $db->prepare("DELETE FROM special_sold_products WHERE invoice_id = ?");
                $stmt->execute([$delete_id]);
                $stmt = $db->prepare("DELETE FROM special_invoices WHERE id = ? AND client_id = ?");
                $stmt->execute([$delete_id, $client_id]);
                $db->commit();
                header("Location: sold_products_private_view.php?client_id=$client_id");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                file_put_contents(__DIR__ . '/../debug.log', "خطأ أثناء حذف الفاتورة الخاصة: " . $e->getMessage() . "\n", FILE_APPEND);
                $errors[] = 'حدث خطأ أثناء حذف الفاتورة.';
            }
        }
    }

    $invoices_stmt = $db->prepare("
        SELECT i.*, COUNT(sp.id) AS product_count
        FROM special_invoices i
        LEFT JOIN special_sold_products sp ON i.id = sp.invoice_id
        WHERE i.client_id = ?
        GROUP BY i.id
        ORDER BY i.id DESC
    ");
    $invoices_stmt->execute([$client_id]);
    $invoices = $invoices_stmt->fetchAll(PDO::FETCH_ASSOC);

    // حساب إجماليات العميل
    $client_total_sales = 0;
    $client_total_discounts = 0;
    $client_total_net = 0;
    foreach ($invoices as $inv) {
        $client_total_sales += floatval($inv['total_amount'] ?? 0);
        $client_total_discounts += floatval($inv['discount_amount'] ?? 0);
        $client_total_net += floatval($inv['grand_total'] ?? 0);
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_view.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = $e->getMessage();
}
?>

<main class="settings-container sold-products-private-view-page">
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <p class="mb-1"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="mb-4">
            <a href="sold_products_private_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع للعملاء الخاصين
            </a>
        </div>
    <?php else: ?>
        <header class="page-header">
            <div class="page-header-content">
                <h1>
                    <i class="fas fa-user-circle text-primary"></i> 
                    سجل العميل: <?php echo htmlspecialchars($client['name']); ?>
                </h1>
                <p class="subtitle">
                    <i class="fas fa-phone"></i> <?php echo htmlspecialchars($client['phone'] ?: 'لا يوجد هاتف مسجل'); ?>
                </p>
            </div>
            <div class="page-actions" style="display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="sold_products_private_add.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-primary">
                    <i class="fas fa-plus-circle"></i> إضافة فاتورة جديدة
                </a>
                <a href="sold_products_private_prices.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary">
                    <i class="fas fa-tags"></i> لائحة أسعار العميل
                </a>
                <a href="sold_products_private_accounts.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary">
                    <i class="fas fa-wallet"></i> كشف الحساب المالي
                </a>
                <a href="sold_products_private_index.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-right"></i> قائمة العملاء
                </a>
            </div>
        </header>

        <!-- كروت الإحصائيات الخاصة بالعميل -->
        <div class="stats-grid mb-4">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-wallet"></i>
                </div>
                <div class="stat-content">
                    <span class="stat-label">صافي إجمالي فواتير العميل</span>
                    <span class="stat-value"><?php echo number_format($client_total_net, 2); ?> <small style="font-size: 0.6em;">ج.م</small></span>
                    <span class="stat-hint text-muted">إجمالي قبل الخصم: <?php echo number_format($client_total_sales, 2); ?> ج.م</span>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon warning">
                    <i class="fas fa-file-invoice"></i>
                </div>
                <div class="stat-content">
                    <span class="stat-label">عدد الفواتير الصادرة</span>
                    <span class="stat-value"><?php echo count($invoices); ?></span>
                    <span class="stat-hint text-muted">فاتورة خاصة مسجلة</span>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon danger">
                    <i class="fas fa-tags"></i>
                </div>
                <div class="stat-content">
                    <span class="stat-label">إجمالي الخصومات الممنوحة</span>
                    <span class="stat-value"><?php echo number_format($client_total_discounts, 2); ?> <small style="font-size: 0.6em;">ج.م</small></span>
                    <span class="stat-hint text-muted">خصومات تسوية</span>
                </div>
            </div>
        </div>

        <!-- جدول فواتير العميل -->
        <section class="card mb-4">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center;">
                <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-file-invoice text-primary"></i> فواتير المبيعات الخاصة بالعميل
                </h2>
                <a href="sold_products_private_add.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-primary btn-sm">
                    <i class="fas fa-plus"></i> فاتورة جديدة
                </a>
            </div>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 50px;"><i class="fas fa-hashtag"></i></th>
                            <th><i class="fas fa-boxes"></i> عدد الأصناف</th>
                            <th><i class="fas fa-money-bill-wave"></i> الإجمالي</th>
                            <th><i class="fas fa-tag"></i> الخصم</th>
                            <th><i class="fas fa-wallet"></i> الصافي النهائي</th>
                            <th><i class="fas fa-calendar-alt"></i> تاريخ الفاتورة</th>
                            <th style="width: 220px; text-align: center;"><i class="fas fa-cogs"></i> الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($invoices)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 36px 16px; color: var(--text-muted);">
                                    <i class="fas fa-receipt fa-3x" style="opacity: 0.3; margin-bottom: 12px; display: block;"></i>
                                    لا توجد فواتير خاصة مسجلة لهذا العميل حتى الآن.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($invoices as $index => $invoice): ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                                    <td>
                                        <span class="badge badge-info">
                                            <i class="fas fa-layer-group"></i> <?php echo htmlspecialchars($invoice['product_count']); ?> أصناف
                                        </span>
                                    </td>
                                    <td><?php echo number_format($invoice['total_amount'], 2); ?> ج.م</td>
                                    <td>
                                        <?php if (floatval($invoice['discount_amount']) > 0): ?>
                                            <span class="text-danger" style="font-weight: 600;">-<?php echo number_format($invoice['discount_amount'], 2); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">0.00</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-weight: 800; color: var(--success, #16a34a); font-size: 1.05rem;">
                                        <?php echo number_format($invoice['grand_total'], 2); ?> ج.م
                                    </td>
                                    <td style="white-space: nowrap;"><?php echo htmlspecialchars($invoice['sale_date']); ?></td>
                                    <td>
                                        <div style="display: flex; gap: 6px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                                            <a href="sold_products_private_print_single.php?id=<?php echo urlencode($invoice['id']); ?>" class="btn btn-sm btn-secondary" title="عرض وطباعة">
                                                <i class="fas fa-print"></i>
                                            </a>
                                            <a href="sold_products_private_invoice_edit.php?id=<?php echo urlencode($invoice['id']); ?>" class="btn btn-sm btn-primary" title="تعديل">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="POST" style="display:inline; margin:0;" onsubmit="return confirm('هل أنت متأكد من حذف هذه الفاتورة؟ سيتم تعديل كشف الحساب تلقائياً.');">
                                                <input type="hidden" name="delete_invoice_id" value="<?php echo $invoice['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" title="حذف">
                                                    <i class="fas fa-trash"></i>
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