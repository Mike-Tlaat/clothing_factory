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

  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount'] ?? 0);
    $direction = $_POST['direction'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    $entry_date = $_POST['entry_date'] ?? date('Y-m-d');
    $date_obj = DateTime::createFromFormat('Y-m-d', $entry_date);
    if (!$date_obj || $date_obj->format('Y-m-d') !== $entry_date) {
      $errors[] = 'يرجى إدخال تاريخ صحيح.';
    }

    if ($amount > 0 && in_array($direction, ['debit', 'credit'], true) && empty($errors)) {
      $created_at = $entry_date . ' ' . date('H:i:s');
      $stmt = $db->prepare("INSERT INTO special_client_account_entries (client_id, entry_type, direction, amount, notes, created_at) VALUES (?, 'old_balance', ?, ?, ?, ?)");
      $stmt->execute([$client_id, $direction, $amount, $notes, $created_at]);
      header("Location: sold_products_private_accounts.php?client_id=$client_id");
      exit;
    }
    if ($amount <= 0 || !in_array($direction, ['debit', 'credit'], true)) {
      $errors[] = 'يرجى إدخال مبلغ صحيح وتحديد ما إذا كان (عليه) أو (له).';
    }
  }
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_old_balance.php: " . $e->getMessage() . "\n", FILE_APPEND);
  $errors[] = $e->getMessage();
}
?>

<main class="settings-container sold-products-private-old-balance-page">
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
          <i class="fas fa-history text-primary"></i>
          تسجيل رصيد سابق / تسوية: <?php echo htmlspecialchars($client['name']); ?>
        </h1>
        <p class="subtitle">إثبات رصيد افتتاحي أو تسوية مرحلة من دفاتر سابقة لحساب العميل</p>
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
          <i class="fas fa-balance-scale text-primary"></i> بيانات الرصيد السابق
        </h2>
      </div>

      <form method="POST" class="form-grid">
        <div class="form-group">
          <label for="entry_date"><i class="fas fa-calendar-alt"></i> تاريخ القيد <span
              class="text-danger">*</span></label>
          <input type="date" id="entry_date" name="entry_date" required
            value="<?php echo htmlspecialchars($_POST['entry_date'] ?? date('Y-m-d')); ?>">
        </div>

        <div class="form-group">
          <label for="amount"><i class="fas fa-coins"></i> المبلغ (ج.م) <span class="text-danger">*</span></label>
          <input type="number" id="amount" name="amount" step="0.01" min="0.01" placeholder="مثال: 15000.00" required>
        </div>

        <div class="form-group full-width">
          <label><i class="fas fa-exchange-alt"></i> طبيعة الرصيد السابق <span class="text-danger">*</span></label>
          <div
            style="display: flex; gap: 24px; padding: 10px 14px; background: var(--bg-subtle); border: 1px solid var(--border-color); border-radius: var(--radius-sm); margin-top: 4px;">
            <label
              style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: var(--danger); cursor: pointer;">
              <input type="radio" name="direction" value="debit" required style="width: auto; height: auto;">
              عليه مبلغ للمصنع
            </label>
            <label
              style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: var(--success); cursor: pointer;">
              <input type="radio" name="direction" value="credit" required style="width: auto; height: auto;">
              له مبلغ عند المصنع / دفع زيادة
            </label>
          </div>
        </div>

        <div class="form-group full-width">
          <label for="notes"><i class="fas fa-comment"></i> البيان / ملاحظات (اختياري)</label>
          <textarea id="notes" name="notes"
            placeholder="مثال: رصيد مرحل من موسم الشتاء، تصفية حساب دفتر قديم..."></textarea>
        </div>

        <div class="form-actions full-width" style="margin-top: 10px; display: flex; gap: 10px;">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-save"></i> حفظ الرصيد وترحيله للحساب
          </button>
          <a href="sold_products_private_accounts.php?client_id=<?php echo urlencode($client_id); ?>"
            class="btn btn-secondary">
            إلغاء
          </a>
        </div>
      </form>
    </section>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>