<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if ($id <= 0) {
        header('Location: sold_products_index.php');
        exit;
    }

    $stmt = $db->prepare("SELECT i.* FROM client_invoices i WHERE i.id = ?");
    $stmt->execute([$id]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
    $sold_products = $db->prepare("SELECT sp.* FROM sold_products sp WHERE sp.invoice_id = ?");
    $sold_products->execute([$id]);
    $items = $sold_products->fetchAll(PDO::FETCH_ASSOC);

    if (!$invoice) {
        header('Location: sold_products_index.php');
        exit;
    }

    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $client_name = trim($_POST['client_name'] ?? '');
        $client_phone = trim($_POST['client_phone'] ?? '');
        $sale_date = $_POST['sale_date'] ?: date('Y-m-d');
        $discount = floatval($_POST['discount'] ?? 0);
        $discount_note = trim($_POST['discount_note'] ?? '');
        $additional_amount = floatval($_POST['additional_amount'] ?? 0);
        $additional_amount_note = trim($_POST['additional_amount_note'] ?? '');
        $new_items = [];
        $total_amount = 0;
        $missing_sack_dozens = false;
        $invalid_quantity = false;
        $invalid_price = false;
        $has_any_item = false;

        if (isset($_POST['product_name']) && is_array($_POST['product_name'])) {
            foreach ($_POST['product_name'] as $index => $product_name) {
                $product_name = trim($product_name);
                $product_code = trim($_POST['product_code'][$index] ?? '');
                $sack_dozens = intval($_POST['sack_dozens'][$index] ?? 0);
                $sacks = intval($_POST['sacks'][$index] ?? 0);
                $pieces = intval($_POST['pieces'][$index] ?? 0);
                $unit_price = floatval($_POST['unit_price'][$index] ?? 0);
                $total_pieces = ($sacks * $sack_dozens * 12) + $pieces;
                if ($product_name || $product_code || $sack_dozens > 0 || $sacks > 0 || $pieces > 0 || $unit_price > 0) {
                    $has_any_item = true;
                }
                $sacks_requires_dozens = $sacks > 0;
                if ($product_name && (!$sacks_requires_dozens || $sack_dozens > 0) && $total_pieces > 0 && $unit_price > 0) {
                    $total = $total_pieces * $unit_price;
                    $new_items[$index] = [
                        'product_name' => $product_name,
                        'product_code' => $product_code,
                        'sack_dozens' => $sack_dozens,
                        'sacks' => $sacks,
                        'pieces' => $pieces,
                        'quantity' => $total_pieces,
                        'unit_price' => $unit_price,
                        'total' => $total
                    ];
                    $total_amount += $total;
                } elseif ($product_name) {
                    if ($sacks_requires_dozens && $sack_dozens <= 0) $missing_sack_dozens = true;
                    if ($total_pieces <= 0) $invalid_quantity = true;
                    if ($unit_price <= 0) $invalid_price = true;
                }
            }
        }

        if (!$client_name) $errors[] = 'اسم العميل مطلوب.';
        if (!$client_phone) $errors[] = 'رقم الهاتف مطلوب.';
        if (!$has_any_item || empty($new_items)) $errors[] = 'يرجى إضافة منتجات.';
        if ($missing_sack_dozens) $errors[] = 'عدد الدستات داخل الشكارة مطلوب لكل منتج.';
        if ($invalid_quantity) $errors[] = 'يرجى إدخال كمية صحيحة لكل منتج.';
        if ($invalid_price) $errors[] = 'سعر الوحدة مطلوب لكل منتج.';
        if ($discount < 0) $errors[] = 'الخصم لا يمكن أن يكون سالبًا.';
        if ($additional_amount < 0) $errors[] = 'إضافة الأموال لا يمكن أن تكون سالبة.';
        $grand_total = $total_amount - $discount + $additional_amount;

        if (empty($errors)) {
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("UPDATE client_invoices SET client_name = ?, client_phone = ?, total_amount = ?, discount_amount = ?, discount_note = ?, additional_amount = ?, additional_amount_note = ?, grand_total = ?, sale_date = ? WHERE id = ?");
                $stmt->execute([$client_name, $client_phone, $total_amount, $discount, $discount_note, $additional_amount, $additional_amount_note, $grand_total, $sale_date, $id]);

                $stmt = $db->prepare("DELETE FROM sold_products WHERE invoice_id = ?");
                $stmt->execute([$id]);

                $stmt = $db->prepare("INSERT INTO sold_products (invoice_id, product_name, product_code, sack_dozens, sacks, pieces, quantity, unit_price, total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($new_items as $item) {
                    $stmt->execute([
                        $id,
                        $item['product_name'],
                        $item['product_code'],
                        $item['sack_dozens'],
                        $item['sacks'],
                        $item['pieces'],
                        $item['quantity'],
                        $item['unit_price'],
                        $item['total']
                    ]);
                }
                $db->commit();
                header('Location: sold_products_index.php');
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
                $errors[] = 'حدث خطأ أثناء تعديل الفاتورة.';
            }
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء جلب البيانات.';
}
?>

<main class="settings-container sold-products-edit-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-edit text-primary"></i> تعديل فاتورة بيع #<?php echo htmlspecialchars($invoice['id']); ?></h1>
            <p class="subtitle">تعديل بنود الفاتورة للعميل <?php echo htmlspecialchars($invoice['client_name']); ?></p>
        </div>
        <div class="page-actions">
            <a href="sold_products_print_single.php?id=<?php echo urlencode($id); ?>" class="btn btn-secondary">
                <i class="fas fa-print"></i> معاينة وطباعة
            </a>
            <a href="sold_products_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع للفواتير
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

    <form method="POST">
        <!-- كارت بيانات العميل وتاريخ الفاتورة -->
        <section class="card mb-4">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 14px; margin-bottom: 20px;">
                <h2 style="font-size: 1.2rem; margin: 0; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-user-tag text-primary"></i> بيانات العميل وتاريخ الفاتورة
                </h2>
            </div>
            <div class="form-grid" style="gap: 20px;">
                <div class="form-group">
                    <label for="client_name"><i class="fas fa-user text-primary"></i> اسم العميل أو المحل <span class="text-danger">*</span></label>
                    <input type="text" id="client_name" name="client_name" value="<?php echo htmlspecialchars($invoice['client_name'] ?? ''); ?>" required autocomplete="off">
                </div>

                <div class="form-group">
                    <label for="client_phone"><i class="fas fa-phone text-primary"></i> رقم الهاتف <span class="text-danger">*</span></label>
                    <input type="text" id="client_phone" name="client_phone" value="<?php echo htmlspecialchars($invoice['client_phone'] ?? ''); ?>" required autocomplete="off">
                </div>

                <div class="form-group">
                    <label for="sale_date"><i class="fas fa-calendar-alt text-primary"></i> تاريخ الفاتورة <span class="text-danger">*</span></label>
                    <input type="date" id="sale_date" name="sale_date" value="<?php echo htmlspecialchars($invoice['sale_date'] ?? date('Y-m-d')); ?>" required>
                </div>
            </div>
        </section>

        <!-- قسم بنود ومنتجات الفاتورة -->
        <section class="items-section mb-4">
            <div class="section-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px;">
                <div>
                    <h2 style="font-size: 1.2rem; margin: 0; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-boxes text-primary"></i> بنود ومنتجات الفاتورة
                    </h2>
                    <p class="text-muted" style="font-size: 0.88rem; margin: 4px 0 0 0;">
                        يمكنك إضافة أو تعديل أو إزالة أصناف مع تحديث فوري لكافة الإجماليات
                    </p>
                </div>
                <button type="button" id="add-item" class="btn btn-primary btn-sm">
                    <i class="fas fa-plus"></i> إضافة صنف جديد
                </button>
            </div>

            <div id="items" class="items-container">
                <?php foreach ($items as $index => $item): ?>
                    <div class="item-row" data-row-index="<?php echo $index; ?>">
                        <div class="item-row-header">
                            <div class="item-badge-wrap">
                                <span class="item-index-badge"><i class="fas fa-tag"></i> صنف <span class="row-number"><?php echo $index + 1; ?></span></span>
                            </div>
                            <button type="button" class="remove-item" title="حذف هذا الصنف">
                                <i class="fas fa-trash-alt"></i> حذف الصنف
                            </button>
                        </div>

                        <div class="item-row-main" style="display: grid; grid-template-columns: minmax(200px, 2fr) minmax(140px, 1fr); gap: 14px;">
                            <div class="item-field item-field-name">
                                <label><i class="fas fa-box-open text-primary"></i> اسم المنتج أو الموديل <span class="text-danger">*</span></label>
                                <div class="product-input-wrapper">
                                    <input type="text" name="product_name[<?php echo $index; ?>]" class="product-name-input"
                                        value="<?php echo htmlspecialchars($item['product_name'] ?? ''); ?>"
                                        placeholder="اسم المنتج أو الموديل أو الصنف" required autocomplete="off">
                                </div>
                            </div>
                            <div class="item-field item-field-code">
                                <label><i class="fas fa-barcode text-primary"></i> كود المنتج <span class="text-muted" style="font-weight: normal; font-size: 0.8rem;">(أرقام / حروف / رموز)</span></label>
                                <div class="product-code-wrapper">
                                    <input type="text" name="product_code[<?php echo $index; ?>]" class="product-code-input"
                                        value="<?php echo htmlspecialchars($item['product_code'] ?? ''); ?>"
                                        placeholder="مثال: PRD-101 أو #A20" autocomplete="off">
                                </div>
                            </div>
                        </div>

                        <div class="item-row-grid">
                            <div class="item-field">
                                <label><i class="fas fa-layer-group"></i> دست في الشكارة</label>
                                <input type="number" name="sack_dozens[<?php echo $index; ?>]" class="sack-dozens" min="0"
                                    value="<?php echo htmlspecialchars($item['sack_dozens'] ?? '0'); ?>" placeholder="0">
                            </div>

                            <div class="item-field">
                                <label><i class="fas fa-shopping-bag"></i> عدد الشكاير</label>
                                <input type="number" name="sacks[<?php echo $index; ?>]" class="sacks" min="0"
                                    value="<?php echo htmlspecialchars($item['sacks'] ?? '0'); ?>" placeholder="0">
                            </div>

                            <div class="item-field">
                                <label><i class="fas fa-cubes"></i> قطع إضافية</label>
                                <input type="number" name="pieces[<?php echo $index; ?>]" class="pieces" min="0"
                                    value="<?php echo htmlspecialchars($item['pieces'] ?? '0'); ?>" placeholder="0">
                            </div>

                            <div class="item-field item-calc-box">
                                <label><i class="fas fa-calculator"></i> إجمالي القطع</label>
                                <div class="calc-display-wrap">
                                    <input type="number" class="total-pieces" value="<?php echo htmlspecialchars($item['quantity'] ?? '0'); ?>" readonly tabindex="-1" aria-readonly="true" placeholder="0">
                                    <span class="field-unit">قطعة</span>
                                </div>
                            </div>

                            <div class="item-field item-calc-box">
                                <label><i class="fas fa-coins text-warning"></i> سعر الوحدة <span class="text-danger">*</span></label>
                                <div class="calc-display-wrap">
                                    <input type="number" name="unit_price[<?php echo $index; ?>]" class="unit-price" step="0.01" min="0.01"
                                        value="<?php echo number_format($item['unit_price'] ?? 0, 2, '.', ''); ?>" placeholder="0.00" required>
                                    <span class="field-unit">ج.م</span>
                                </div>
                            </div>

                            <div class="item-field item-calc-box item-total-box">
                                <label><i class="fas fa-receipt text-success"></i> إجمالي الصنف</label>
                                <div class="calc-display-wrap total-highlight">
                                    <input type="number" class="line-total" value="<?php echo number_format($item['total'] ?? 0, 2, '.', ''); ?>" readonly tabindex="-1" aria-readonly="true" placeholder="0.00">
                                    <span class="field-unit">ج.م</span>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <button type="button" id="add-item-bottom" class="btn-add-item-dashed">
                <i class="fas fa-plus-circle"></i> إضافة صنف آخر للفاتورة
            </button>
        </section>

        <!-- كارت الخصم والإضافات والإجمالي النهائي -->
        <section class="card mb-4">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 14px; margin-bottom: 20px;">
                <h2 style="font-size: 1.2rem; margin: 0; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-calculator text-primary"></i> التسوية والخصومات والإجمالي النهائي
                </h2>
            </div>

            <div class="invoice-summary-grid">
                <div class="form-group">
                    <label for="discount"><i class="fas fa-tags text-danger"></i> قيمة الخصم (ج.م)</label>
                    <input type="number" id="discount" name="discount" step="0.01" min="0" value="<?php echo number_format($invoice['discount_amount'] ?? 0, 2, '.', ''); ?>">
                </div>

                <div class="form-group">
                    <label for="discount_note"><i class="fas fa-comment"></i> سبب / ملاحظات الخصم</label>
                    <textarea id="discount_note" name="discount_note" rows="2" placeholder="أدخل ملاحظات الخصم (اختياري)"><?php echo htmlspecialchars($invoice['discount_note'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="additional_amount"><i class="fas fa-plus-circle text-success"></i> إضافة أموال (ج.م)</label>
                    <input type="number" id="additional_amount" name="additional_amount" step="0.01" min="0" value="<?php echo number_format($invoice['additional_amount'] ?? 0, 2, '.', ''); ?>">
                </div>

                <div class="form-group">
                    <label for="additional_amount_note"><i class="fas fa-comment"></i> سبب / ملاحظات الإضافة</label>
                    <textarea id="additional_amount_note" name="additional_amount_note" rows="2" placeholder="أدخل ملاحظات إضافة الأموال (اختياري)"><?php echo htmlspecialchars($invoice['additional_amount_note'] ?? ''); ?></textarea>
                </div>
            </div>

            <!-- لافتة الإجمالي النهائي الفوري -->
            <div class="grand-total-banner">
                <div class="gt-info">
                    <i class="fas fa-wallet"></i>
                    <div>
                        <h3 class="gt-title">الإجمالي الصافي للفاتورة</h3>
                        <p class="gt-subtitle">يتم تحديثه لحظياً شاملاً الخصم وأي إضافات</p>
                    </div>
                </div>
                <div class="gt-val-box">
                    <span class="gt-amount-val" id="grand_total_display"><?php echo number_format($invoice['grand_total'] ?? 0, 2, '.', ','); ?></span>
                    <input type="hidden" id="grand_total" value="<?php echo number_format($invoice['grand_total'] ?? 0, 2, '.', ''); ?>">
                    <span class="gt-currency">جنيه مصري</span>
                </div>
            </div>

            <div class="form-actions" style="margin-top: 26px; display: flex; gap: 14px;">
                <button type="submit" class="btn btn-primary" style="font-size: 1.05rem; padding: 12px 28px;">
                    <i class="fas fa-save"></i> حفظ التعديلات
                </button>
                <a href="sold_products_index.php" class="btn btn-secondary" style="font-size: 1.05rem; padding: 12px 24px;">
                    إلغاء
                </a>
            </div>
        </section>
    </form>
</main>

<script>window.SOLD_PRODUCTS_ITEM_COUNT = <?php echo count($items); ?>;</script>
<script src="<?php echo $ASSET_BASE; ?>js/sold_products_edit.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>