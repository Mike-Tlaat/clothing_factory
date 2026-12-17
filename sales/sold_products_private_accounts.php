<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$client_id = intval($_GET['client_id'] ?? 0);
$errors = [];

try {
  if ($client_id <= 0) {
    throw new Exception('بيانات غير مكتملة.');
  }

  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_entry_id'])) {
    $delete_entry_id = intval($_POST['delete_entry_id']);
    if ($delete_entry_id > 0) {
      $delete_stmt = $db->prepare("DELETE FROM special_client_account_entries WHERE id = ? AND client_id = ?");
      $delete_stmt->execute([$delete_entry_id, $client_id]);
    }
    header('Location: sold_products_private_accounts.php?client_id=' . urlencode((string) $client_id));
    exit;
  }

  $client_stmt = $db->prepare("SELECT id, name, phone FROM special_clients WHERE id = ?");
  $client_stmt->execute([$client_id]);
  $client = $client_stmt->fetch(PDO::FETCH_ASSOC);
  if (!$client) {
    throw new Exception('العميل غير موجود.');
  }

  ensureSpecialClientShareTokensTable();
  $token_stmt = $db->prepare("SELECT token FROM special_client_share_tokens WHERE client_id = ? LIMIT 1");
  $token_stmt->execute([$client_id]);
  $share_token = $token_stmt->fetchColumn();
  if (!$share_token) {
    $share_token = bin2hex(random_bytes(16));
    $insert_token_stmt = $db->prepare("INSERT INTO special_client_share_tokens (client_id, token) VALUES (?, ?)");
    $insert_token_stmt->execute([$client_id, $share_token]);
  }

  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $base_path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
  $share_url = $scheme . '://' . $host . $base_path . '/sold_products_private_accounts_public.php?token=' . urlencode($share_token);

  $entries_stmt = $db->prepare("SELECT id, entry_type, direction, amount, related_invoice_id, notes, created_at FROM special_client_account_entries WHERE client_id = ? ORDER BY created_at DESC, id DESC");
  $entries_stmt->execute([$client_id]);
  $entries = $entries_stmt->fetchAll(PDO::FETCH_ASSOC);

  $totals_stmt = $db->prepare("SELECT SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END) AS total_debit, SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END) AS total_credit FROM special_client_account_entries WHERE client_id = ?");
  $totals_stmt->execute([$client_id]);
  $totals = $totals_stmt->fetch(PDO::FETCH_ASSOC);
  $total_debit = floatval($totals['total_debit'] ?? 0);
  $total_credit = floatval($totals['total_credit'] ?? 0);
  $balance = $total_debit - $total_credit;
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_accounts.php: " . $e->getMessage() . "\n", FILE_APPEND);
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

<main class="settings-container sold-products-private-accounts-page">
  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger mb-4">
      <i class="fas fa-exclamation-triangle"></i>
      <p><?php echo htmlspecialchars($errors[0]); ?></p>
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
          <i class="fas fa-wallet text-primary"></i>
          كشف حساب: <?php echo htmlspecialchars($client['name']); ?>
        </h1>
        <p class="subtitle">
          <i class="fas fa-phone"></i> <?php echo htmlspecialchars($client['phone'] ?: 'لا يوجد هاتف مسجل'); ?>
        </p>
      </div>
      <div class="page-actions" style="display: flex; gap: 8px; flex-wrap: wrap;">
        <button type="button" id="share_link" class="btn btn-secondary"
          data-url="<?php echo htmlspecialchars($share_url); ?>">
          <i class="fas fa-share-alt"></i> مشاركة الرابط
        </button>
        <a href="sold_products_private_payment_add.php?client_id=<?php echo urlencode($client_id); ?>"
          class="btn btn-primary">
          <i class="fas fa-hand-holding-usd"></i> تسجيل دفعة سداد
        </a>
        <a href="sold_products_private_old_balance.php?client_id=<?php echo urlencode($client_id); ?>"
          class="btn btn-secondary">
          <i class="fas fa-history"></i> تسجيل رصيد سابق
        </a>
        <a href="sold_products_private_view.php?client_id=<?php echo urlencode($client_id); ?>" class="btn btn-secondary">
          <i class="fas fa-arrow-right"></i> فواتير العميل
        </a>
      </div>
    </header>

    <!-- بطاقات ملخص كشف الحساب -->
    <div class="stats-grid mb-4">
      <div class="stat-card">
        <div class="stat-icon danger">
          <i class="fas fa-arrow-up"></i>
        </div>
        <div class="stat-content">
          <span class="stat-label">إجمالي المبالغ المطلوبة من العميل</span>
          <span class="stat-value" style="color: var(--danger);"><?php echo number_format($total_debit, 2); ?> <small
              style="font-size: 0.6em;">ج.م</small></span>
          <span class="stat-hint text-muted">قيمة البضائع الصادرة</span>
        </div>
      </div>

      <div class="stat-card">
        <div class="stat-icon success">
          <i class="fas fa-arrow-down"></i>
        </div>
        <div class="stat-content">
          <span class="stat-label">إجمالي المبالغ التي دفعها العميل</span>
          <span class="stat-value" style="color: var(--success);"><?php echo number_format($total_credit, 2); ?> <small
              style="font-size: 0.6em;">ج.م</small></span>
          <span class="stat-hint text-muted">إجمالي المبالغ المسددة</span>
        </div>
      </div>

      <div class="stat-card"
        style="border: 2px solid <?php echo $balance > 0 ? 'var(--danger)' : ($balance < 0 ? 'var(--success)' : 'var(--primary)'); ?>;">
        <div class="stat-icon <?php echo $balance > 0 ? 'danger' : ($balance < 0 ? 'success' : ''); ?>">
          <i class="fas fa-balance-scale"></i>
        </div>
        <div class="stat-content">
          <span class="stat-label">الرصيد الصافي النهائي</span>
          <span class="stat-value"
            style="color: <?php echo $balance > 0 ? 'var(--danger)' : ($balance < 0 ? 'var(--success)' : 'var(--text-primary)'); ?>;">
            <?php echo number_format(abs($balance), 2); ?> <small style="font-size: 0.6em;">ج.م</small>
          </span>
          <span class="stat-hint"
            style="font-weight: 700; color: <?php echo $balance > 0 ? 'var(--danger)' : ($balance < 0 ? 'var(--success)' : 'var(--text-muted)'); ?>;">
            <?php
            if ($balance > 0)
              echo 'على العميل مبلغ للمصنع';
            elseif ($balance < 0)
              echo 'للعميل مبلغ عند المصنع (دفع زيادة)';
            else
              echo 'الحساب خالص بالكامل (0.00)';
            ?>
          </span>
        </div>
      </div>
    </div>

    <!-- جدول حركة الحساب -->
    <section class="card mb-4">
      <div class="card-header"
        style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center;">
        <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
          <i class="fas fa-list-alt text-primary"></i> جدول الحركات المالية والقيود
        </h2>
        <div style="font-size: 0.85rem; color: var(--text-muted);">
          إجمالي القيود: <?php echo count($entries); ?>
        </div>
      </div>

      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th style="width: 170px;"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</th>
              <th><i class="fas fa-file-invoice"></i> نوع الحركة</th>
              <th><i class="fas fa-coins"></i> المبلغ</th>
              <th><i class="fas fa-exchange-alt"></i> الطبيعة</th>
              <th><i class="fas fa-link"></i> الفاتورة المرتبطة</th>
              <th><i class="fas fa-sticky-note"></i> الملاحظات</th>
              <th style="width: 160px; text-align: center;"><i class="fas fa-cogs"></i> الإجراءات</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($entries)): ?>
              <tr>
                <td colspan="7" style="text-align: center; padding: 36px 16px; color: var(--text-muted);">
                  <i class="fas fa-receipt fa-3x" style="opacity: 0.3; margin-bottom: 12px; display: block;"></i>
                  لا توجد أي حركات مالية مسجلة في كشف حساب هذا العميل حتى الآن.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($entries as $entry): ?>
                <tr>
                  <td style="white-space: nowrap;">
                    <?php echo htmlspecialchars(format_datetime_display($entry['created_at'])); ?></td>
                  <td>
                    <?php if ($entry['entry_type'] === 'invoice'): ?>
                      <span class="badge badge-info"><i class="fas fa-file-invoice"></i> فاتورة مبيعات</span>
                    <?php elseif ($entry['entry_type'] === 'payment'): ?>
                      <span class="badge badge-success"><i class="fas fa-hand-holding-usd"></i> دفعة سداد</span>
                    <?php else: ?>
                      <span class="badge badge-warning"><i class="fas fa-history"></i> رصيد سابق</span>
                    <?php endif; ?>
                  </td>
                  <td
                    style="font-weight: 800; font-size: 1.05rem; color: <?php echo $entry['direction'] === 'debit' ? 'var(--danger)' : 'var(--success)'; ?>;">
                    <?php echo number_format($entry['amount'], 2); ?> ج.م
                  </td>
                  <td>
                    <?php if ($entry['direction'] === 'debit'): ?>
                      <span style="color: var(--danger); font-weight: 700;"><i class="fas fa-arrow-up"></i> مبلغ مطلوب من
                        العميل</span>
                    <?php else: ?>
                      <span style="color: var(--success); font-weight: 700;"><i class="fas fa-arrow-down"></i> مبلغ دفعه العميل</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!empty($entry['related_invoice_id'])): ?>
                      <a href="sold_products_private_print_single.php?id=<?php echo urlencode($entry['related_invoice_id']); ?>"
                        class="btn btn-sm btn-secondary" title="عرض الفاتورة">
                        <i class="fas fa-file-alt"></i> فاتورة #<?php echo htmlspecialchars($entry['related_invoice_id']); ?>
                      </a>
                    <?php else: ?>
                      <span class="text-muted">-</span>
                    <?php endif; ?>
                  </td>
                  <td><?php echo htmlspecialchars($entry['notes'] ?: '-'); ?></td>
                  <td>
                    <div style="display: flex; gap: 6px; justify-content: center; align-items: center;">
                      <?php
                      $edit_url = '';
                      $edit_label = 'تعديل';
                      if ($entry['entry_type'] === 'invoice' && !empty($entry['related_invoice_id'])) {
                        $edit_url = 'sold_products_private_invoice_edit.php?id=' . urlencode($entry['related_invoice_id']);
                      } elseif ($entry['entry_type'] !== 'invoice') {
                        $edit_url = 'sold_products_private_account_entry_edit.php?client_id=' . urlencode($client_id) . '&entry_id=' . urlencode($entry['id']);
                      }
                      ?>
                      <?php if ($edit_url): ?>
                        <a href="<?php echo htmlspecialchars($edit_url); ?>" class="btn btn-sm btn-primary" title="تعديل">
                          <i class="fas fa-edit"></i>
                        </a>
                      <?php endif; ?>

                      <form method="post" style="display:inline; margin:0;"
                        onsubmit="return confirm('هل أنت متأكد من حذف هذه الحركة من كشف الحساب؟');">
                        <input type="hidden" name="delete_entry_id" value="<?php echo htmlspecialchars($entry['id']); ?>">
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

<script>
  window.SHARE_URL = <?php echo json_encode($share_url); ?>;
  window.SHARE_TEXT = <?php echo json_encode('كشف حساب: ' . ($client['name'] ?? '')); ?>;
</script>
<script src="<?php echo $ASSET_BASE; ?>js/sold_products_private_accounts.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>