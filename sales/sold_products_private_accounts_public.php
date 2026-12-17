<?php
require_once __DIR__ . '/../config.php';
// هذا الملف داخل فولدر sales/ ولا يستخدم header.php.
$ASSET_BASE = '../';

// عرض فقط: أي طلب غير GET/HEAD مرفوض على مستوى السيرفر، ولا يُخزَّن في الكاش
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
  http_response_code(405);
  header('Allow: GET, HEAD');
  exit('Method Not Allowed');
}
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow');

$errors = [];
$token = trim($_GET['token'] ?? '');

try {
  if ($token === '') {
    throw new Exception('الرابط غير صالح.');
  }

  ensureSpecialClientShareTokensTable();

  $client_stmt = $db->prepare(
    "SELECT sc.id, sc.name, sc.phone FROM special_client_share_tokens sct "
    . "JOIN special_clients sc ON sc.id = sct.client_id WHERE sct.token = ? LIMIT 1"
  );
  $client_stmt->execute([$token]);
  $client = $client_stmt->fetch(PDO::FETCH_ASSOC);
  if (!$client) {
    throw new Exception('الرابط غير صالح أو منتهي.');
  }

  $client_id = intval($client['id']);

  $entries_stmt = $db->prepare(
    "SELECT entry_type, direction, amount, related_invoice_id, notes, created_at "
    . "FROM special_client_account_entries WHERE client_id = ? ORDER BY created_at DESC, id DESC"
  );
  $entries_stmt->execute([$client_id]);
  $entries = $entries_stmt->fetchAll(PDO::FETCH_ASSOC);

  $totals_stmt = $db->prepare(
    "SELECT SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END) AS total_debit, "
    . "SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END) AS total_credit "
    . "FROM special_client_account_entries WHERE client_id = ?"
  );
  $totals_stmt->execute([$client_id]);
  $totals = $totals_stmt->fetch(PDO::FETCH_ASSOC);
  $total_debit = floatval($totals['total_debit'] ?? 0);
  $total_credit = floatval($totals['total_credit'] ?? 0);
  $balance = $total_debit - $total_credit;
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_accounts_public.php: " . $e->getMessage() . "\n", FILE_APPEND);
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
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>كشف حساب - <?php echo htmlspecialchars(getFactoryName()); ?></title>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?php echo $ASSET_BASE; ?>style.css">
  <link rel="stylesheet" href="<?php echo $ASSET_BASE; ?>assets/css/print.css?v=<?php echo time(); ?>" media="all">
  <script>
    (function () {
      var t = localStorage.getItem('sara_theme') || 'emerald';
      var m = localStorage.getItem('sara_mode') || 'light';
      document.documentElement.setAttribute('data-theme', t);
      document.documentElement.setAttribute('data-mode', m);
    })();
  </script>
  <script src="<?php echo $ASSET_BASE; ?>assets/js/core/theme.js?v=<?php echo time(); ?>" defer></script>
</head>

<body style="background-color: var(--bg-subtle, #f8fafc); min-height: 100vh; padding: 24px 12px;">
  <main class="settings-container" style="max-width: 1000px; margin: 0 auto;">
    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger" style="max-width: 600px; margin: 40px auto;">
        <i class="fas fa-exclamation-triangle"></i>
        <p><?php echo htmlspecialchars($errors[0]); ?></p>
      </div>
    <?php else: ?>
      <!-- رأس كشف الحساب -->
      <div class="card mb-4" style="padding: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
          <div>
            <h1
              style="margin: 0; font-size: 1.5rem; font-weight: 900; color: var(--text-primary); display: flex; align-items: center; gap: 10px;">
              <i class="fas fa-wallet text-primary"></i> كشف حساب: <?php echo htmlspecialchars($client['name']); ?>
            </h1>
            <p style="margin: 4px 0 0 0; color: var(--text-muted); font-size: 0.9rem;">
              <i class="fas fa-phone"></i> <?php echo htmlspecialchars($client['phone'] ?: 'غير مسجل'); ?> |
              <?php echo htmlspecialchars(getFactoryName()); ?>
            </p>
          </div>
          <div style="text-align: left;">
            <button onclick="window.print()" class="btn btn-primary btn-sm">
              <i class="fas fa-print"></i> طباعة كشف الحساب
            </button>
          </div>
        </div>
      </div>

      <!-- بطاقات ملخص الحساب -->
      <div class="stats-grid mb-4">
        <div class="stat-card">
          <div class="stat-icon danger">
            <i class="fas fa-arrow-up"></i>
          </div>
          <div class="stat-content">
            <span class="stat-label">إجمالي المشتريات (عليك)</span>
            <span class="stat-value" style="color: var(--danger);"><?php echo number_format($total_debit, 2); ?> <small
                style="font-size: 0.6em;">ج.م</small></span>
            <span class="stat-hint text-muted">إجمالي الفواتير الصادرة</span>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-icon success">
            <i class="fas fa-arrow-down"></i>
          </div>
          <div class="stat-content">
            <span class="stat-label">إجمالي المسدد (لك)</span>
            <span class="stat-value" style="color: var(--success);"><?php echo number_format($total_credit, 2); ?> <small
                style="font-size: 0.6em;">ج.م</small></span>
            <span class="stat-hint text-muted">إجمالي الدفعات والمقبوضات</span>
          </div>
        </div>

        <div class="stat-card"
          style="border: 2px solid <?php echo $balance > 0 ? 'var(--danger)' : ($balance < 0 ? 'var(--success)' : 'var(--primary)'); ?>;">
          <div class="stat-icon <?php echo $balance > 0 ? 'danger' : ($balance < 0 ? 'success' : ''); ?>">
            <i class="fas fa-balance-scale"></i>
          </div>
          <div class="stat-content">
            <span class="stat-label">الرصيد الصافي المتبقي</span>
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

      <!-- جدول الحركات المالية -->
      <section class="card mb-4">
        <div class="card-header"
          style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
          <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-list-alt text-primary"></i> سجل الحركات والمدفوعات
          </h2>
        </div>

        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th style="width: 170px;"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</th>
                <th><i class="fas fa-file-invoice"></i> نوع الحركة</th>
                <th><i class="fas fa-coins"></i> المبلغ</th>
                <th><i class="fas fa-exchange-alt"></i> الحالة</th>
                <th><i class="fas fa-link"></i> الفاتورة</th>
                <th><i class="fas fa-comment"></i> البيان</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($entries)): ?>
                <tr>
                  <td colspan="6" style="text-align: center; padding: 36px 16px; color: var(--text-muted);">
                    <i class="fas fa-receipt fa-3x" style="opacity: 0.3; margin-bottom: 12px; display: block;"></i>
                    لا توجد حركات مسجلة في هذا الكشف.
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($entries as $entry): ?>
                  <tr>
                    <td style="white-space: nowrap;">
                      <?php echo htmlspecialchars(format_datetime_display($entry['created_at'])); ?></td>
                    <td>
                      <?php if ($entry['entry_type'] === 'invoice'): ?>
                        <span class="badge badge-info"><i class="fas fa-file-invoice"></i> فاتورة</span>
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
                        <span style="color: var(--danger); font-weight: 700;">مبلغ مطلوب منك</span>
                      <?php else: ?>
                        <span style="color: var(--success); font-weight: 700;">لك (مسدد)</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if (!empty($entry['related_invoice_id'])): ?>
                        <a href="sold_products_private_print_single_public.php?id=<?php echo urlencode($entry['related_invoice_id']); ?>&token=<?php echo urlencode($token); ?>"
                          class="btn btn-sm btn-secondary">
                          <i class="fas fa-eye"></i> عرض الفاتورة
                        </a>
                      <?php else: ?>
                        <span class="text-muted">-</span>
                      <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($entry['notes'] ?: '-'); ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
      <div class="print-signatures-block">
        <div class="print-signature-box">
          <div class="print-signature-line">إعداد / إدارة الحسابات</div>
        </div>
        <div class="print-signature-box">
          <div class="print-signature-line">توقيع العميل / المستلم</div>
        </div>
      </div>
    <?php endif; ?>
  </main>
  <script src="<?php echo $ASSET_BASE; ?>js/sold_products_private_accounts_public.js"></script>
  <script src="<?php echo $ASSET_BASE; ?>assets/js/core/print-system.js?v=<?php echo time(); ?>"></script>
</body>

</html>