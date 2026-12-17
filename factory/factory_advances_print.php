<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
  $advances = $db->query("
        SELECT fa.*, f.name AS factory_name 
        FROM factory_cash_advances fa 
        JOIN factories f ON fa.factory_id = f.id 
        ORDER BY fa.date DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

  $balances = [];
  foreach ($advances as $advance) {
    $factory_id = $advance['factory_id'];
    if (!isset($balances[$factory_id])) {
      $balances[$factory_id] = ['name' => $advance['factory_name'], 'balance' => 0];
    }
    if ($advance['type'] === 'deposit') {
      $balances[$factory_id]['balance'] += $advance['amount'];
    } else {
      $balances[$factory_id]['balance'] -= $advance['amount'];
    }
  }

  $factory_name = getFactoryName();
  $factory_logo = getFactoryLogo();
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_advances_print.php: " . $e->getMessage() . "\n", FILE_APPEND);
  $error = $e->getMessage();
}
?>

<div class="settings-container"
  style="max-width: 1100px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">

  <?php if (isset($error)): ?>
    <div class="alert alert-danger"
      style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
      <i class="fas fa-exclamation-circle"></i>
      <span><?php echo htmlspecialchars($error); ?></span>
    </div>
  <?php else: ?>

    <!-- Action Bar (Screen Only) -->
    <div class="no-print"
      style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--spacing-lg); flex-wrap: wrap; gap: 12px;">
      <a href="factory_advances.php" class="btn btn-secondary">
        <i class="fas fa-arrow-right"></i> رجوع لسُلف المصانع
      </a>
      <button onclick="window.print()" class="btn btn-primary">
        <i class="fas fa-print"></i> طباعة الكشف
      </button>
    </div>

    <!-- Print Header -->
    <?php
    $meta = [
      'عدد المصانع المسجلة' => count($balances) . ' مصنع',
      'تاريخ التقرير' => date('Y-m-d')
    ];
    echo renderPrintDocumentHeader(
      'كشف سُلف وحسابات المصانع النقدية',
      $meta,
      'بيان أرصدة المصانع النقدية',
      ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
    );
    ?>

    <!-- Balances Per Factory -->
    <div class="card"
      style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
      <div class="card-header"
        style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; align-items: center; gap: 8px;">
        <i class="fas fa-balance-scale" style="color: var(--primary-color);"></i>
        <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">إجمالي الرصيد لكل مصنع</h3>
      </div>
      <div class="table-container" style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; text-align: right;">
          <thead>
            <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
              <th style="padding: 12px 14px; font-weight: 600; color: var(--text-color);"><i class="fas fa-building"></i>
                اسم المصنع</th>
              <th style="padding: 12px 14px; font-weight: 600; color: var(--text-color);"><i class="fas fa-wallet"></i>
                الرصيد الصافي</th>
              <th style="padding: 12px 14px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-info-circle"></i> الحالة</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($balances)): ?>
              <?php foreach ($balances as $f_id => $data): ?>
                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                  <td style="padding: 12px 14px; font-weight: 600; color: var(--text-color);">
                    <?php echo htmlspecialchars($data['name']); ?>
                  </td>
                  <td style="padding: 12px 14px; font-family: monospace; font-size: 1.05rem; font-weight: 700;">
                    <span class="<?php echo $data['balance'] >= 0 ? 'text-success' : 'text-danger'; ?>"
                      style="color: <?php echo $data['balance'] >= 0 ? '#16a34a' : '#ef4444'; ?>;">
                      <?php echo number_format($data['balance'], 2); ?> ج.م
                    </span>
                  </td>
                  <td style="padding: 12px 14px;">
                    <?php if ($data['balance'] > 0): ?>
                      <span class="badge"
                        style="padding: 4px 10px; border-radius: 6px; font-size: 0.85rem; background: rgba(34, 197, 94, 0.15); color: #16a34a; font-weight: 600;">
                        لنا مبلغ عند المصنعية
                      </span>
                    <?php elseif ($data['balance'] < 0): ?>
                      <span class="badge"
                        style="padding: 4px 10px; border-radius: 6px; font-size: 0.85rem; background: rgba(239, 68, 68, 0.15); color: #ef4444; font-weight: 600;">
                        علينا مبلغ للمصنعية
                      </span>
                    <?php else: ?>
                      <span class="badge"
                        style="padding: 4px 10px; border-radius: 6px; font-size: 0.85rem; background: rgba(148, 163, 184, 0.15); color: #64748b; font-weight: 600;">
                        متزن (0.00)
                      </span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="3" style="padding: 24px; text-align: center; color: var(--text-muted);">
                  لا توجد أرصدة مصانع
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="print-signatures-block" style="margin-top: 32px;">
      <div class="print-sig-col">
        <div class="sig-title">مسؤول الخزينة</div>
        <div class="sig-line"></div>
      </div>
      <div class="print-sig-col">
        <div class="sig-title">المراجع المالي</div>
        <div class="sig-line"></div>
      </div>
      <div class="print-sig-col">
        <div class="sig-title">اعتماد المدير العام</div>
        <div class="sig-line"></div>
      </div>
    </div>

  <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../footer.php'; ?>