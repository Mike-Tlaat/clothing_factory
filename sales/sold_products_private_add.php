<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$client_id = intval($_GET['client_id'] ?? 0);
$errors = [];
$prices = [];
$price_map = [];

try {
  if ($client_id <= 0) {
    throw new Exception('بيانات غير مكتملة.');
  }

  $client_stmt = $db->prepare("SELECT id, name, phone FROM special_clients WHERE id = ?");
  $client_stmt->execute([$client_id]);
  $client = $client_stmt->fetch(PDO::FETCH_ASSOC);
  if (!$client) {
    throw new Exception('الشخص غير موجود.');
  }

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

    if (empty($price_map)) {
      $errors[] = 'يرجى إضافة أسعار لهذا الشخص أولاً قبل إنشاء فاتورة.';
    }

    if (isset($_POST['price_id']) && is_array($_POST['price_id'])) {
      foreach ($_POST['price_id'] as $index => $price_id) {
        $price_id = intval($price_id ?? 0);
        $product_name = trim($_POST['product_name'][$index] ?? '');
        $product_code = trim($_POST['product_code'][$index] ?? '');
        $sack_dozens = intval($_POST['sack_dozens'][$index] ?? 0);
        $sacks = intval($_POST['sacks'][$index] ?? 0);
        $pieces = intval($_POST['pieces'][$index] ?? 0);
        $total_pieces = ($sacks * $sack_dozens * 12) + $pieces;

        if ($price_id || $product_name || $product_code || $sack_dozens > 0 || $sacks > 0 || $pieces > 0) {
          $has_any_item = true;
        }

        $sacks_requires_dozens = $sacks > 0;
        if ($price_id && isset($price_map[$price_id]) && (!$sacks_requires_dozens || $sack_dozens > 0) && $total_pieces > 0) {
          $unit_price = floatval($price_map[$price_id]['price_per_unit']);
          $total = $total_pieces * $unit_price;
          $new_items[$index] = [
            'price_id' => $price_id,
            'product_name' => $price_map[$price_id]['item_name'] ?? $product_name,
            'product_code' => $product_code ?: ($price_map[$price_id]['product_code'] ?? null),
            'sack_dozens' => $sack_dozens,
            'sacks' => $sacks,
            'pieces' => $pieces,
            'quantity' => $total_pieces,
            'unit_price' => $unit_price,
            'total' => $total
          ];
          $total_amount += $total;
        } elseif ($price_id || $product_name || $sacks > 0 || $pieces > 0) {
          if ($sacks_requires_dozens && $sack_dozens <= 0)
            $missing_sack_dozens = true;
          if ($total_pieces <= 0)
            $invalid_quantity = true;
          if ($price_id <= 0)
            $invalid_price = true;
        }
      }
    }

    if (!$has_any_item || empty($new_items))
      $errors[] = 'يرجى إضافة منتجات صالحة من لائحة الأسعار.';
    if ($missing_sack_dozens)
      $errors[] = 'عدد الدستات داخل الشكارة مطلوب لكل منتج.';
    if ($invalid_quantity)
      $errors[] = 'يرجى إدخال كمية صحيحة لكل منتج.';
    if ($invalid_price)
      $errors[] = 'يرجى اختيار الصنف وتحديد سعره من كشف الأسعار.';
    if ($discount < 0)
      $errors[] = 'الخصم لا يمكن أن يكون سالبًا.';
    if ($additional_amount < 0)
      $errors[] = 'إضافة الأموال لا يمكن أن تكون سالبة.';

    $grand_total = $total_amount - $discount + $additional_amount;

    if (empty($errors)) {
      $db->beginTransaction();
      try {
        $stmt = $db->prepare("INSERT INTO special_invoices (client_id, total_amount, discount_amount, discount_note, additional_amount, additional_amount_note, grand_total, sale_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$client_id, $total_amount, $discount, $discount_note, $additional_amount, $additional_amount_note, $grand_total, $sale_date]);
        $invoice_id = $db->lastInsertId();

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
        $stmt = $db->prepare("INSERT INTO special_client_account_entries (client_id, entry_type, direction, amount, related_invoice_id, created_at) VALUES (?, 'invoice', 'debit', ?, ?, ?)");
        $stmt->execute([$client_id, $grand_total, $invoice_id, $entry_created_at]);
        $db->commit();
        header("Location: sold_products_private_view.php?client_id=$client_id");
        exit;
      } catch (Exception $e) {
        $db->rollBack();
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_add.php: " . $e->getMessage() . "\n", FILE_APPEND);
        $errors[] = 'حدث خطأ أثناء معالجة البيانات.';
      }
    }
  }
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_add.php: " . $e->getMessage() . "\n", FILE_APPEND);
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

$form_items = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['price_id']) && is_array($_POST['price_id'])) {
  foreach ($_POST['price_id'] as $idx => $pid) {
    $form_items[] = [
      'price_id' => $pid,
      'product_name' => $_POST['product_name'][$idx] ?? '',
      'product_code' => $_POST['product_code'][$idx] ?? '',
      'sack_dozens' => $_POST['sack_dozens'][$idx] ?? '',
      'sacks' => $_POST['sacks'][$idx] ?? '',
      'pieces' => $_POST['pieces'][$idx] ?? '',
      'unit_price' => $_POST['unit_price'][$idx] ?? '',
    ];
  }
}
if (empty($form_items)) {
  $form_items[] = [
    'price_id' => '',
    'product_name' => '',
    'product_code' => '',
    'sack_dozens' => '',
    'sacks' => '',
    'pieces' => '',
    'unit_price' => '',
  ];
}
?>

<main class="settings-container sold-products-private-add-page">
  <header class="page-header">
    <div class="page-header-content">
      <h1>
        <i class="fas fa-plus-circle text-primary"></i>
        فاتورة خاصة: <?php echo htmlspecialchars($client['name'] ?? ''); ?>
      </h1>
      <p class="subtitle">إصدار فاتورة جديدة مربوطة بالأسعار المتفق عليها وكشف حساب العميل</p>
    </div>
    <div class="page-actions" style="display: flex; gap: 8px;">
      <a href="sold_products_private_prices.php?client_id=<?php echo urlencode($client_id); ?>"
        class="btn btn-secondary">
        <i class="fas fa-tags"></i> لائحة الأسعار
      </a>
      <a href="sold_products_private_view.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary">
        <i class="fas fa-arrow-right"></i> رجوع لفواتير العميل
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

  <?php if (empty($prices)): ?>
    <div class="alert alert-warning mb-4"
      style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
      <div>
        <i class="fas fa-exclamation-circle fa-lg"></i>
        <strong>تنبيه: لم يتم تسجيل أي أسعار لهذا العميل حتى الآن!</strong>
        <p style="margin: 4px 0 0 0;">يجب إضافة قائمة بأسعار الأصناف المعتمدة لهذا العميل قبل إصدار فواتير خاصة له.</p>
      </div>
      <a href="sold_products_private_prices.php?client_id=<?php echo urlencode($client_id); ?>"
        class="btn btn-primary btn-sm">
        <i class="fas fa-plus"></i> إضافة أسعار العميل الآن
      </a>
    </div>
  <?php endif; ?>

  <form method="POST">
    <!-- كارت بيانات الفاتورة والعميل الأساسية -->
    <section class="card mb-4">
      <div class="card-header"
        style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
        <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
          <i class="fas fa-file-invoice text-primary"></i> بيانات الفاتورة والعميل الأساسية
        </h2>
      </div>

      <div class="invoice-client-meta-banner">
        <div class="invoice-meta-item">
          <div class="invoice-meta-icon"><i class="fas fa-user"></i></div>
          <div>
            <div class="invoice-meta-label">اسم العميل</div>
            <div class="invoice-meta-val"><?php echo htmlspecialchars($client['name'] ?? ''); ?></div>
          </div>
        </div>
        <div class="invoice-meta-item">
          <div class="invoice-meta-icon"><i class="fas fa-phone"></i></div>
          <div>
            <div class="invoice-meta-label">رقم الهاتف</div>
            <div class="invoice-meta-val"><?php echo htmlspecialchars($client['phone'] ?: 'غير مسجل'); ?></div>
          </div>
        </div>
        <div class="invoice-meta-item">
          <div class="invoice-meta-icon"><i class="fas fa-tags"></i></div>
          <div>
            <div class="invoice-meta-label">الأسعار المسجلة للعميل</div>
            <div class="invoice-meta-val"><?php echo count($prices); ?> صنف معتمد</div>
          </div>
        </div>
      </div>

      <div class="form-grid">
        <div class="form-group" style="max-width: 320px;">
          <label for="sale_date"><i class="fas fa-calendar-alt text-primary"></i> تاريخ إصدار الفاتورة <span class="text-danger">*</span></label>
          <input type="date" id="sale_date" name="sale_date"
            value="<?php echo isset($_POST['sale_date']) ? htmlspecialchars($_POST['sale_date']) : date('Y-m-d'); ?>" required>
        </div>
      </div>
    </section>

    <!-- قسم المنتجات وبنود الفاتورة -->
    <section class="items-section mb-4">
      <div class="section-header"
        style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
        <div>
          <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-boxes text-primary"></i> بنود ومنتجات الفاتورة الخاصة
          </h2>
          <p class="text-muted" style="font-size: 0.85rem; margin: 4px 0 0 0;">
            ابدأ بكتابة اسم الصنف ليتم مطابقته واختيار سعره المعتمد للعميل تلقائياً
          </p>
        </div>
        <button type="button" id="add-item" class="btn btn-primary btn-sm">
          <i class="fas fa-plus"></i> إضافة صنف جديد
        </button>
      </div>

      <div id="items" class="items-container">
        <?php foreach ($form_items as $index => $item): ?>
          <div class="item-row" data-row-index="<?php echo $index; ?>">
            <div class="item-row-header">
              <div class="item-badge-wrap">
                <span class="item-index-badge"><i class="fas fa-tag"></i> صنف <span class="row-number"><?php echo $index + 1; ?></span></span>
                <span class="item-matched-pill text-muted"><i class="fas fa-barcode"></i> السعر المعتمد للعميل</span>
              </div>
              <button type="button" class="remove-item" title="حذف هذا الصنف">
                <i class="fas fa-trash-alt"></i> حذف الصنف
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
  transition: background 0.15s;
  font-size: 0.92rem;
}
.price-dropdown-item:hover, .price-dropdown-item.active {
  background-color: rgba(2, 132, 199, 0.12);
}
.price-dropdown-item:last-child {
  border-bottom: none;
}
.price-dropdown-item .item-title {
  font-weight: 700;
  color: var(--text-primary);
}
.price-dropdown-item .item-code-tag {
  font-size: 0.78rem;
  background: rgba(2, 132, 199, 0.12);
  color: var(--primary);
  padding: 2px 6px;
  border-radius: 4px;
  font-weight: 600;
  margin-right: 6px;
}
.price-dropdown-item .item-price-tag {
  font-weight: 800;
  color: #059669;
  font-size: 0.95rem;
}
</style>

            <div class="item-row-main" style="display: grid; grid-template-columns: minmax(150px, 1fr) minmax(220px, 2fr); gap: 14px;">
              <div class="item-field item-field-code">
                <label><i class="fas fa-barcode text-primary"></i> كود المنتج <span class="text-muted" style="font-weight: normal; font-size: 0.8rem;">(بحث بالكود)</span></label>
                <div class="product-code-wrapper">
                  <input type="text" name="product_code[<?php echo $index; ?>]" class="product-code-input"
                    value="<?php echo htmlspecialchars($item['product_code'] ?? ''); ?>"
                    placeholder="أدخل الكود للبحث..." autocomplete="off">
                </div>
              </div>

              <div class="item-field item-field-name">
                <label><i class="fas fa-box-open text-primary"></i> اسم المنتج من كشف الأسعار <span class="text-danger">*</span></label>
                <div class="product-input-wrapper">
                  <input type="text" name="product_name[<?php echo $index; ?>]" class="product-name-input"
                    value="<?php echo htmlspecialchars($item['product_name'] ?? ''); ?>"
                    placeholder="اكتب اسم المنتج أو أول كلمة للمطابقة..." required autocomplete="off">
                  <input type="hidden" name="price_id[<?php echo $index; ?>]" class="price-id" value="<?php echo htmlspecialchars($item['price_id'] ?? ''); ?>">
                  <div class="price-dropdown" style="display: none;"></div>
                </div>
              </div>
            </div>

            <div class="item-row-grid">
              <div class="item-field">
                <label><i class="fas fa-layer-group"></i> دست في الشكارة</label>
                <input type="number" name="sack_dozens[<?php echo $index; ?>]" class="sack-dozens" min="0"
                  value="<?php echo htmlspecialchars($item['sack_dozens'] ?? ''); ?>" placeholder="0">
              </div>

              <div class="item-field">
                <label><i class="fas fa-shopping-bag"></i> عدد الشكاير</label>
                <input type="number" name="sacks[<?php echo $index; ?>]" class="sacks" min="0"
                  value="<?php echo htmlspecialchars($item['sacks'] ?? ''); ?>" placeholder="0">
              </div>

              <div class="item-field">
                <label><i class="fas fa-cubes"></i> قطع إضافية</label>
                <input type="number" name="pieces[<?php echo $index; ?>]" class="pieces" min="0"
                  value="<?php echo htmlspecialchars($item['pieces'] ?? ''); ?>" placeholder="0">
              </div>

              <div class="item-field item-calc-box">
                <label><i class="fas fa-calculator"></i> إجمالي القطع</label>
                <div class="calc-display-wrap">
                  <input type="number" class="total-pieces" readonly tabindex="-1" aria-readonly="true" placeholder="0">
                  <span class="field-unit">قطعة</span>
                </div>
              </div>

              <div class="item-field item-calc-box">
                <label><i class="fas fa-coins text-warning"></i> سعر الوحدة</label>
                <div class="calc-display-wrap">
                  <input type="number" name="unit_price[<?php echo $index; ?>]" class="unit-price"
                    value="<?php echo htmlspecialchars($item['unit_price'] ?? ''); ?>"
                    readonly tabindex="-1" aria-readonly="true" placeholder="0.00">
                  <span class="field-unit">ج.م</span>
                </div>
              </div>

              <div class="item-field item-calc-box item-total-box">
                <label><i class="fas fa-receipt text-success"></i> إجمالي الصنف</label>
                <div class="calc-display-wrap total-highlight">
                  <input type="number" class="line-total" readonly tabindex="-1" aria-readonly="true" placeholder="0.00">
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
      <div class="card-header"
        style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
        <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
          <i class="fas fa-calculator text-primary"></i> التسوية والخصومات والإجمالي النهائي
        </h2>
      </div>

      <div class="invoice-summary-grid">
        <div class="form-group">
          <label for="discount"><i class="fas fa-tags text-danger"></i> قيمة الخصم (ج.م)</label>
          <input type="number" id="discount" name="discount" step="0.01" min="0" placeholder="0.00"
            value="<?php echo isset($_POST['discount']) ? htmlspecialchars($_POST['discount']) : ''; ?>">
        </div>

        <div class="form-group">
          <label for="discount_note"><i class="fas fa-comment"></i> سبب / ملاحظات الخصم</label>
          <textarea id="discount_note" name="discount_note" rows="2" placeholder="ملاحظة حول سبب الخصم (اختياري)"><?php echo isset($_POST['discount_note']) ? htmlspecialchars($_POST['discount_note']) : ''; ?></textarea>
        </div>

        <div class="form-group">
          <label for="additional_amount"><i class="fas fa-plus-circle text-success"></i> إضافة أموال (ج.م)</label>
          <input type="number" id="additional_amount" name="additional_amount" step="0.01" min="0" placeholder="0.00"
            value="<?php echo isset($_POST['additional_amount']) ? htmlspecialchars($_POST['additional_amount']) : ''; ?>">
        </div>

        <div class="form-group">
          <label for="additional_amount_note"><i class="fas fa-comment"></i> سبب / ملاحظات الإضافة</label>
          <textarea id="additional_amount_note" name="additional_amount_note" rows="2"
            placeholder="شحن، تغليف، أو مصاريف إضافية (اختياري)"><?php echo isset($_POST['additional_amount_note']) ? htmlspecialchars($_POST['additional_amount_note']) : ''; ?></textarea>
        </div>
      </div>

      <!-- لافتة الإجمالي النهائي الفوري -->
      <div class="grand-total-banner">
        <div class="gt-info">
          <i class="fas fa-wallet"></i>
          <div>
            <h3 class="gt-title">الإجمالي الصافي للفاتورة الخاصة</h3>
            <p class="gt-subtitle">سيُضاف هذا المبلغ تلقائيًا إلى المبلغ المطلوب من العميل</p>
          </div>
        </div>
        <div class="gt-val-box">
          <span class="gt-amount-val" id="grand_total_display">0.00</span>
          <input type="hidden" id="grand_total" value="0.00">
          <span class="gt-currency">جنيه مصري</span>
        </div>
      </div>

      <div class="form-actions" style="margin-top: 26px; display: flex; gap: 14px;">
        <button type="submit" class="btn btn-primary" style="font-size: 1.05rem; padding: 12px 28px;">
          <i class="fas fa-save"></i> حفظ وإصدار الفاتورة وترحيلها للحساب
        </button>
        <a href="sold_products_private_view.php?client_id=<?php echo urlencode($client_id); ?>"
          class="btn btn-secondary" style="font-size: 1.05rem; padding: 12px 24px;">
          إلغاء
        </a>
      </div>
    </section>
  </form>
</main>

<script>
window.PRIVATE_PRICE_LIST = <?php echo json_encode($price_list, JSON_UNESCAPED_UNICODE); ?>;
window.PRIVATE_ITEM_COUNT = <?php echo count($form_items); ?>;
</script>
<script src="<?php echo $ASSET_BASE; ?>js/sold_products_private_add.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>