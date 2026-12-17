<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$client_id = intval($_GET['client_id'] ?? 0);
$entry_id = intval($_GET['entry_id'] ?? 0);
$errors = [];
$entry = null;
$client = null;

try {
  if ($client_id <= 0 || $entry_id <= 0) {
    throw new Exception('بيانات غير مكتملة.');
  }

  $client_stmt = $db->prepare("SELECT id, name, phone FROM special_clients WHERE id = ?");
  $client_stmt->execute([$client_id]);
  $client = $client_stmt->fetch(PDO::FETCH_ASSOC);
  if (!$client) {
    throw new Exception('العميل غير موجود.');
  }

  $entry_stmt = $db->prepare("SELECT id, entry_type, direction, amount, notes, related_invoice_id, created_at FROM special_client_account_entries WHERE id = ? AND client_id = ?");
  $entry_stmt->execute([$entry_id, $client_id]);
  $entry = $entry_stmt->fetch(PDO::FETCH_ASSOC);
  if (!$entry) {
    throw new Exception('الحركة المالية غير موجودة.');
  }

  if ($entry['entry_type'] === 'invoice') {
    throw new Exception('تعديل قيد الفاتورة يتم مباشرة من خلال تعديل الفاتورة نفسها.');
  }

  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    $direction = $_POST['direction'] ?? $entry['direction'];
    $entry_date = $_POST['entry_date'] ?? date('Y-m-d');
    $date_obj = DateTime::createFromFormat('Y-m-d', $entry_date);
    if (!$date_obj || $date_obj->format('Y-m-d') !== $entry_date) {
      $errors[] = 'يرجى إدخال تاريخ صحيح.';
    }

    if ($entry['entry_type'] === 'payment') {
      $direction = 'credit';
    }

    if ($amount <= 0) {
      $errors[] = 'يرجى إدخال مبلغ صحيح أكبر من صفر.';
    }

    if ($entry['entry_type'] === 'old_balance' && !in_array($direction, ['debit', 'credit'], true)) {
      $errors[] = 'يرجى تحديد ما إذا كان عليه أو له.';
    }

    if (empty($errors)) {
      $existing_time = $entry['created_at'] ? date('H:i:s', strtotime($entry['created_at'])) : date('H:i:s');
      $created_at = $entry_date . ' ' . $existing_time;
      $update_stmt = $db->prepare("UPDATE special_client_account_entries SET amount = ?, direction = ?, notes = ?, created_at = ? WHERE id = ? AND client_id = ?");
      $update_stmt->execute([$amount, $direction, $notes, $created_at, $entry_id, $client_id]);
      header("Location: sold_products_private_accounts.php?client_id=$client_id");
      exit;
    }
  }
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_account_entry_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
  $errors[] = $e->getMessage();
}

function formatEntryType($type)
{
  if ($type === 'invoice')
    return 'فاتورة مبيعات';
  if ($type === 'payment')
    return 'سداد نقدي / دفعة';
  if ($type === 'old_balance')
    return 'رصيد سابق / تسوية';
  return $type;
}
?>

<main class="settings-container sold-products-private-account-entry-edit-page">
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

  <?php if (!empty($entry) && !empty($client)): ?>
    <header class="page-header">
      <div class="page-header-content">
        <h1>
          <i class="fas fa-edit text-primary"></i>
          تعديل حركة مالية: <?php echo htmlspecialchars($client['name']); ?>
        </h1>
        <p class="subtitle">
          تعديل قيد (<?php echo htmlspecialchars(formatEntryType($entry['entry_type'])); ?>) برقم
          #<?php echo htmlspecialchars($entry['id']); ?>
        </p>
      </div>
      <div class="page-actions">
        <a href="sold_products_private_accounts.php?client_id=<?php echo urlencode($client_id); ?>"
          class="btn btn-secondary">
          <i class="fas fa-arrow-right"></i> رجوع لكشف الحساب
        </a>
      </div>
    </header>

    <section class="card mb-4">
      <div class="card-header"
        style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
        <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
          <i class="fas fa-receipt text-primary"></i> بيانات القيد المالي
        </h2>
      </div>

      <form method="POST" class="form-grid">
        <div class="form-group">
          <label for="entry_date"><i class="fas fa-calendar-alt"></i> تاريخ القيد <span
              class="text-danger">*</span></label>
          <input type="date" id="entry_date" name="entry_date" required
            value="<?php echo htmlspecialchars($_POST['entry_date'] ?? date('Y-m-d', strtotime($entry['created_at']))); ?>">
        </div>

        <div class="form-group">
          <label for="amount"><i class="fas fa-coins"></i> المبلغ (ج.م) <span class="text-danger">*</span></label>
          <input type="number" id="amount" name="amount" step="0.01" min="0.01"
            value="<?php echo htmlspecialchars($entry['amount']); ?>" required>
        </div>

        <?php if ($entry['entry_type'] === 'old_balance'): ?>
          <div class="form-group full-width">
            <label><i class="fas fa-exchange-alt"></i> طبيعة الرصيد <span class="text-danger">*</span></label>
            <div
              style="display: flex; gap: 24px; padding: 10px 14px; background: var(--bg-subtle); border: 1px solid var(--border-color); border-radius: var(--radius-sm); margin-top: 4px;">
              <label
                style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: var(--danger); cursor: pointer;">
                <input type="radio" name="direction" value="debit" required <?php echo $entry['direction'] === 'debit' ? 'checked' : ''; ?> style="width: auto; height: auto;">
                عليه مبلغ للمصنع
              </label>
              <label
                style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: var(--success); cursor: pointer;">
                <input type="radio" name="direction" value="credit" required <?php echo $entry['direction'] === 'credit' ? 'checked' : ''; ?> style="width: auto; height: auto;">
                له مبلغ عند المصنع / دفع زيادة
              </label>
            </div>
          </div>
        <?php else: ?>
          <div class="form-group">
            <label><i class="fas fa-exchange-alt"></i> طبيعة القيد</label>
            <input type="text" value="له (دفعة نقدية تقلل المبلغ المطلوب)" disabled
              style="background: var(--bg-muted); color: var(--success); font-weight: 700;">
          </div>
        <?php endif; ?>

        <div class="form-group full-width">
          <label for="notes"><i class="fas fa-comment"></i> البيان / الملاحظات</label>
          <textarea id="notes" name="notes"
            placeholder="ملاحظات القيد"><?php echo htmlspecialchars($entry['notes'] ?? ''); ?></textarea>
        </div>

        <div class="form-actions full-width" style="margin-top: 10px; display: flex; gap: 10px;">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-save"></i> حفظ التعديلات
          </button>
          <a href="sold_products_private_accounts.php?client_id=<?php echo urlencode($client_id); ?>"
            class="btn btn-secondary">
            <i class="fas fa-times"></i> إلغاء
          </a>
        </div>
      </form>
    </section>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>