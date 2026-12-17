<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$invoice_id = intval($_GET['id'] ?? 0);
$errors = [];
$prices = [];
$price_map = [];

try {
    if ($invoice_id <= 0) {
        throw new Exception('بيانات غير مكتملة.');
    }

    $stmt = $db->prepare("SELECT i.*, c.name, c.phone, c.id AS client_id FROM special_invoices i JOIN special_clients c ON c.id = i.client_id WHERE i.id = ?");
    $stmt->execute([$invoice_id]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$invoice) {
        throw new Exception('الفاتورة غير موجودة.');
    }

    $client_id = intval($invoice['client_id']);

    $items_stmt = $db->prepare("SELECT * FROM special_sold_products WHERE invoice_id = ?");
    $items_stmt->execute([$invoice_id]);
    $items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

    $prices_stmt = $db->prepare("SELECT id, item_name, product_code, price_per_unit FROM special_client_prices WHERE client_id = ? ORDER BY item_name, id");
    $prices_stmt->execute([$client_id]);
    $prices = $prices_stmt->fetchAll(PDO::FETCH_ASSOC);

    $price_map = [];
    foreach ($prices as $price) {
        $price_map[$price['id']] = $price;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

        if (isset($_POST['price_id']) && is_array($_POST['price_id'])) {
            foreach ($_POST['price_id'] as $index => $price_id) {
                $price_id = intval($price_id ?? 0);
                $product_name = trim($_POST['product_name'][$index] ?? '');
                $product_code = trim($_POST['product_code'][$index] ?? '');
                $unit_price = floatval($_POST['unit_price'][$index] ?? 0);
                $sack_dozens = intval($_POST['sack_dozens'][$index] ?? 0);
                $sacks = intval($_POST['sacks'][$index] ?? 0);
                $pieces = intval($_POST['pieces'][$index] ?? 0);
                $total_pieces = ($sacks * $sack_dozens * 12) + $pieces;

                if ($price_id || $product_name || $product_code || $sack_dozens > 0 || $sacks > 0 || $pieces > 0) {
                    $has_any_item = true;
                }

                $sacks_requires_dozens = $sacks > 0;
                if ($price_id && isset($price_map[$price_id])) {
                    $product_name = $price_map[$price_id]['item_name'];
                    $unit_price = floatval($price_map[$price_id]['price_per_unit']);
                    if (!$product_code) $product_code = $price_map[$price_id]['product_code'] ?? '';
                }

                if (($price_id && isset($price_map[$price_id])) || ($product_name && $unit_price > 0)) {
                    if ($product_name && (!$sacks_requires_dozens || $sack_dozens > 0) && $total_pieces > 0) {
                        $total = $total_pieces * $unit_price;
                        $new_items[$index] = [
                            'price_id' => $price_id ?: null,
                            'product_name' => $product_name,
                            'product_code' => $product_code ?: null,
                            'sack_dozens' => $sack_dozens,
                            'sacks' => $sacks,
                            'pieces' => $pieces,
                            'quantity' => $total_pieces,
                            'unit_price' => $unit_price,
                            'total' => $total
                        ];
                        $total_amount += $total;
                    } else {
                        if ($sacks_requires_dozens && $sack_dozens <= 0) $missing_sack_dozens = true;
                        if ($total_pieces <= 0) $invalid_quantity = true;
                    }
                } elseif ($price_id || $product_name || $sacks > 0 || $pieces > 0) {
                    $invalid_price = true;
                }
            }
        }

        if (!$has_any_item || empty($new_items)) $errors[] = 'يرجى إضافة منتجات.';
        if ($missing_sack_dozens) $errors[] = 'عدد الدستات داخل الشكارة مطلوب لكل منتج.';
        if ($invalid_quantity) $errors[] = 'يرجى إدخال كمية صحيحة لكل منتج.';
        if ($invalid_price) $errors[] = 'يرجى اختيار الصنف من كشف الأسعار.';
        if ($discount < 0) $errors[] = 'الخصم لا يمكن أن يكون سالبًا.';
        if ($additional_amount < 0) $errors[] = 'إضافة الأموال لا يمكن أن تكون سالبة.';

        $grand_total = $total_amount - $discount + $additional_amount;

        if (empty($errors)) {
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("UPDATE special_invoices SET total_amount = ?, discount_amount = ?, discount_note = ?, additional_amount = ?, additional_amount_note = ?, grand_total = ?, sale_date = ? WHERE id = ?");
                $stmt->execute([$total_amount, $discount, $discount_note, $additional_amount, $additional_amount_note, $grand_total, $sale_date, $invoice_id]);

                $stmt = $db->prepare("DELETE FROM special_sold_products WHERE invoice_id = ?");
                $stmt->execute([$invoice_id]);

                $stmt = $db->prepare("INSERT INTO special_sold_products (invoice_id, price_id, product_name, product_code, sack_dozens, sacks, pieces, quantity, unit_price, total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($new_items as $item) {
                    $stmt->execute([
                        $invoice_id,
                        $item['price_id'],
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

                $entry_created_at = $sale_date . ' ' . date('H:i:s');
                $stmt = $db->prepare("UPDATE special_client_account_entries SET amount = ?, created_at = ? WHERE related_invoice_id = ? AND entry_type = 'invoice'");
                $stmt->execute([$grand_total, $entry_created_at, $invoice_id]);
                if ($stmt->rowCount() === 0) {
                    $stmt = $db->prepare("INSERT INTO special_client_account_entries (client_id, entry_type, direction, amount, related_invoice_id, created_at) VALUES (?, 'invoice', 'debit', ?, ?, ?)");
                    $stmt->execute([$client_id, $grand_total, $invoice_id, $entry_created_at]);
                }
                $db->commit();
                header("Location: sold_products_private_view.php?client_id=$client_id");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_invoice_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
                $errors[] = 'حدث خطأ أثناء تعديل الفاتورة.';
            }
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_invoice_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = $e->getMessage();
}

$price_list = [];
foreach ($prices as $price) {
    $price_list[] = [
        'id' => (int)$price['id'],
        'item_name' => (string)$price['item_name'],
        'product_code' => (string)($price['product_code'] ?? ''),
        'price_per_unit' => (float)$price['price_per_unit']
    ];
}
?>

<main class="settings-container sold-products-private-edit-page">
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

    <?php if (!empty($invoice)): ?>
        <header class="page-header">
            <div class="page-header-content">
                <h1>
                    <i class="fas fa-edit text-primary"></i> 
                    تعديل فاتورة خاصة #<?php echo htmlspecialchars($invoice['id']); ?> - <?php echo htmlspecialchars($invoice['name']); ?>
                </h1>
                <p class="subtitle">تعديل بنود الفاتورة وإعادة احتساب رصيد كشف الحساب تلقائياً</p>
            </div>
            <div class="page-actions" style="display: flex; gap: 8px;">
                <a href="sold_products_private_print_single.php?id=<?php echo urlencode($invoice['id']); ?>" class="btn btn-secondary">
                    <i class="fas fa-print"></i> معاينة وطباعة
                </a>
                <a href="sold_products_private_view.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary">
                    <i class="fas fa-arrow-right"></i> رجوع لفواتير العميل
                </a>
            </div>
        </header>

        <form method="POST">
            <!-- كارت بيانات الفاتورة والعميل الأساسية -->
            <section class="card mb-4">
                <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
                    <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-file-invoice text-primary"></i> بيانات الفاتورة والعميل الأساسية
                    </h2>
                </div>

                <div class="invoice-client-meta-banner">
                    <div class="invoice-meta-item">
                        <div class="invoice-meta-icon"><i class="fas fa-user"></i></div>
                        <div>
                            <div class="invoice-meta-label">اسم العميل</div>
                            <div class="invoice-meta-val"><?php echo htmlspecialchars($invoice['name']); ?></div>
                        </div>
                    </div>
                    <div class="invoice-meta-item">
                        <div class="invoice-meta-icon"><i class="fas fa-phone"></i></div>
                        <div>
                            <div class="invoice-meta-label">رقم الهاتف</div>
                            <div class="invoice-meta-val"><?php echo htmlspecialchars($invoice['phone'] ?: 'غير مسجل'); ?></div>
                        </div>
                    </div>
                    <div class="invoice-meta-item">
                        <div class="invoice-meta-icon"><i class="fas fa-hashtag"></i></div>
                        <div>
                            <div class="invoice-meta-label">رقم الفاتورة</div>
                            <div class="invoice-meta-val">#<?php echo htmlspecialchars($invoice['id']); ?></div>
                        </div>
                    </div>
                    <div class="invoice-meta-item">
                        <div class="invoice-meta-icon"><i class="fas fa-tags"></i></div>
                        <div>
                            <div class="invoice-meta-label">الأسعار المسجلة</div>
                            <div class="invoice-meta-val"><?php echo count($prices); ?> صنف معتمد</div>
                        </div>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group" style="max-width: 320px;">
                        <label for="sale_date"><i class="fas fa-calendar-alt text-primary"></i> تاريخ إصدار الفاتورة <span class="text-danger">*</span></label>
                        <input type="date" id="sale_date" name="sale_date" value="<?php echo htmlspecialchars($invoice['sale_date'] ?? date('Y-m-d')); ?>" required>
                    </div>
                </div>
            </section>

            <!-- قسم بنود ومنتجات الفاتورة -->
            <section class="items-section mb-4">
                <div class="section-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
                    <div>
                        <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-boxes text-primary"></i> بنود ومنتجات الفاتورة الخاصة
                        </h2>
                        <p class="text-muted" style="font-size: 0.85rem; margin: 4px 0 0 0;">
                            اكتب اسم المنتج لمطابقته بلائحة الأسعار واضبط الكميات ليتم الاحتساب التلقائي فورياً
                        </p>
                    </div>
                    <button type="button" id="add-item" class="btn btn-primary btn-sm">
                        <i class="fas fa-plus"></i> إضافة صنف جديد
                    </button>
                </div>

<style>
.product-input-wrapper, .product-code-wrapper {
  position: relative;
}
.price-dropdown {
  position: absolute;
  top: calc(100% + 4px);
  right: 0;
  left: 0;
  background: var(--bg-surface, #ffffff);
  border: 1px solid var(--border-color, #cbd5e1);
  border-radius: 8px;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.2), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
  z-index: 999;
  max-height: 250px;
  overflow-y: auto;
}
.price-dropdown-item {
  padding: 10px 14px;
  cursor: pointer;
  border-bottom: 1px solid var(--border-color-subtle, rgba(0,0,0,0.06));
  display: flex;
  justify-content: space-between;
  align-items: center;
  transition: background 0.15s ease;
}
.price-dropdown-item:last-child {
  border-bottom: none;
}
.price-dropdown-item:hover, .price-dropdown-item.active {
  background: var(--primary-light, #f0fdf4);
}
.dropdown-item-info {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.dropdown-item-name {
  font-weight: 600;
  color: var(--text-color, #1e293b);
  font-size: 0.95rem;
}
.dropdown-item-code {
  font-size: 0.8rem;
  color: #64748b;
}
.dropdown-item-price {
  font-weight: 700;
  color: var(--primary, #059669);
  font-size: 1rem;
}
</style>

                <div id="items" class="items-container">
                    <?php foreach ($items as $index => $item): ?>
                        <div class="item-row" data-row-index="<?php echo $index; ?>">
                            <div class="item-row-header">
                                <div class="item-badge-wrap">
                                    <span class="item-index-badge"><i class="fas fa-tag"></i> صنف <span class="row-number"><?php echo $index + 1; ?></span></span>
                                    <span class="item-matched-pill <?php echo (!empty($item['unit_price']) && floatval($item['unit_price']) > 0) ? 'text-success' : 'text-muted'; ?>">
                                        <i class="fas fa-barcode"></i> <?php echo (!empty($item['unit_price']) && floatval($item['unit_price']) > 0) ? 'معتمد: ' . number_format($item['unit_price'], 2) . ' ج.م' : 'السعر المعتمد للعميل'; ?>
                                    </span>
                                </div>
                                <button type="button" class="remove-item" title="حذف هذا الصنف">
                                    <i class="fas fa-trash-alt"></i> حذف الصنف
                                </button>
                            </div>

                            <div class="item-row-main" style="display: grid; grid-template-columns: 1fr 2fr; gap: 12px;">
                                <div class="item-field item-field-code">
                                    <label><i class="fas fa-barcode text-primary"></i> كود المنتج <span class="text-muted" style="font-weight:normal; font-size:0.8rem;">(بحث سريع)</span></label>
                                    <div class="product-input-wrapper">
                                        <input type="text" name="product_code[<?php echo $index; ?>]" class="product-code-input" value="<?php echo htmlspecialchars($item['product_code'] ?? ''); ?>" placeholder="كود الصنف (أرقام/حروف/رموز)" autocomplete="off">
                                    </div>
                                </div>
                                <div class="item-field item-field-name" style="position: relative;">
                                    <label><i class="fas fa-box-open text-primary"></i> اسم المنتج من كشف الأسعار <span class="text-danger">*</span></label>
                                    <div class="product-input-wrapper" style="position: relative;">
                                        <input type="text" name="product_name[<?php echo $index; ?>]" class="product-name-input" value="<?php echo htmlspecialchars($item['product_name'] ?? ''); ?>" placeholder="اكتب اسم المنتج للبحث والمطابقة في قائمة الأسعار" required autocomplete="off">
                                        <div class="price-dropdown" style="display: none;"></div>
                                        <select class="price-match" data-index="<?php echo $index; ?>" style="display: none;"></select>
                                        <input type="hidden" name="price_id[<?php echo $index; ?>]" class="price-id" value="<?php echo htmlspecialchars($item['price_id'] ?? ''); ?>">
                                    </div>
                                </div>
                            </div>

                            <div class="item-row-grid">
                                <div class="item-field">
                                    <label><i class="fas fa-layer-group"></i> دست في الشكارة</label>
                                    <input type="number" name="sack_dozens[<?php echo $index; ?>]" class="sack-dozens" min="0" value="<?php echo (!empty($item['sack_dozens']) && $item['sack_dozens'] > 0) ? htmlspecialchars($item['sack_dozens']) : ''; ?>" placeholder="0">
                                </div>

                                <div class="item-field">
                                    <label><i class="fas fa-shopping-bag"></i> عدد الشكاير</label>
                                    <input type="number" name="sacks[<?php echo $index; ?>]" class="sacks" min="0" value="<?php echo (!empty($item['sacks']) && $item['sacks'] > 0) ? htmlspecialchars($item['sacks']) : ''; ?>" placeholder="0">
                                </div>

                                <div class="item-field">
                                    <label><i class="fas fa-cubes"></i> قطع إضافية</label>
                                    <input type="number" name="pieces[<?php echo $index; ?>]" class="pieces" min="0" value="<?php echo (!empty($item['pieces']) && $item['pieces'] > 0) ? htmlspecialchars($item['pieces']) : ''; ?>" placeholder="0">
                                </div>

                                <div class="item-field item-calc-box">
                                    <label><i class="fas fa-calculator"></i> إجمالي القطع</label>
                                    <div class="calc-display-wrap">
                                        <input type="number" class="total-pieces" value="<?php echo (!empty($item['quantity']) && $item['quantity'] > 0) ? htmlspecialchars($item['quantity']) : ''; ?>" placeholder="0" readonly tabindex="-1" aria-readonly="true">
                                        <span class="field-unit">قطعة</span>
                                    </div>
                                </div>

                                <div class="item-field item-calc-box">
                                    <label><i class="fas fa-coins text-warning"></i> سعر الوحدة</label>
                                    <div class="calc-display-wrap">
                                        <input type="number" name="unit_price[<?php echo $index; ?>]" class="unit-price" value="<?php echo (!empty($item['unit_price']) && floatval($item['unit_price']) > 0) ? number_format($item['unit_price'], 2, '.', '') : ''; ?>" placeholder="0.00" readonly tabindex="-1" aria-readonly="true">
                                        <span class="field-unit">ج.م</span>
                                    </div>
                                </div>

                                <div class="item-field item-calc-box item-total-box">
                                    <label><i class="fas fa-receipt text-success"></i> إجمالي الصنف</label>
                                    <div class="calc-display-wrap total-highlight">
                                        <input type="number" class="line-total" value="<?php echo (!empty($item['total']) && floatval($item['total']) > 0) ? number_format($item['total'], 2, '.', '') : ''; ?>" placeholder="0.00" readonly tabindex="-1" aria-readonly="true">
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
                <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
                    <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-calculator text-primary"></i> التسوية والخصومات والإجمالي النهائي
                    </h2>
                </div>

                <div class="invoice-summary-grid">
                    <div class="form-group">
                        <label for="discount"><i class="fas fa-tags text-danger"></i> قيمة الخصم (ج.م)</label>
                        <input type="number" id="discount" name="discount" step="0.01" min="0" value="<?php echo (!empty($invoice['discount_amount']) && floatval($invoice['discount_amount']) > 0) ? number_format($invoice['discount_amount'], 2, '.', '') : ''; ?>" placeholder="0.00">
                    </div>

                    <div class="form-group">
                        <label for="discount_note"><i class="fas fa-comment"></i> سبب / ملاحظات الخصم</label>
                        <textarea id="discount_note" name="discount_note" rows="2" placeholder="أدخل ملاحظات الخصم (اختياري)"><?php echo htmlspecialchars($invoice['discount_note'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="additional_amount"><i class="fas fa-plus-circle text-success"></i> إضافة أموال (ج.م)</label>
                        <input type="number" id="additional_amount" name="additional_amount" step="0.01" min="0" value="<?php echo (!empty($invoice['additional_amount']) && floatval($invoice['additional_amount']) > 0) ? number_format($invoice['additional_amount'], 2, '.', '') : ''; ?>" placeholder="0.00">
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
                            <h3 class="gt-title">الإجمالي الصافي للفاتورة الخاصة</h3>
                            <p class="gt-subtitle">سيتم تحديث رصيد كشف حساب العميل تلقائياً بهذا المبلغ</p>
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
                        <i class="fas fa-save"></i> حفظ التعديلات وتحديث الحساب
                    </button>
                    <a href="sold_products_private_view.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary" style="font-size: 1.05rem; padding: 12px 24px;">
                        إلغاء
                    </a>
                </div>
            </section>
        </form>
    <?php endif; ?>
</main>

<script>
window.PRIVATE_PRICE_LIST = <?php echo json_encode($price_list, JSON_UNESCAPED_UNICODE); ?>;
window.PRIVATE_ITEM_COUNT = <?php echo count($items ?? []); ?>;
</script>
<script src="<?php echo $ASSET_BASE; ?>js/sold_products_private_edit.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
