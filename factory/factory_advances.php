<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
  // إذا تم تمرير معرف المصنع، يتم فتح صفحة سُلف المصنع المحدد مباشرة
  if (!empty($_GET['id']) || !empty($_GET['factory_id'])) {
    $fid = !empty($_GET['id']) ? $_GET['id'] : $_GET['factory_id'];
    header("Location: factory_advance_details.php?id=" . urlencode($fid));
    exit;
  }

  // جلب جميع المصانع
  $factories = $db->query("SELECT id, name FROM factories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

  // جلب إحصائيات وأرصدة سلف كل مصنع
  $balances_stmt = $db->query("
        SELECT factory_id, 
               COALESCE(SUM(CASE WHEN type = 'withdrawal' THEN -amount ELSE amount END), 0) AS balance,
               COUNT(*) AS total_transactions
        FROM factory_cash_advances 
        GROUP BY factory_id
    ");
  $factory_stats = [];
  $total_outstanding_balance = 0;
  $total_movements = 0;

  while ($row = $balances_stmt->fetch(PDO::FETCH_ASSOC)) {
    $bal = (float) $row['balance'];
    $cnt = (int) $row['total_transactions'];
    $factory_stats[$row['factory_id']] = [
      'balance' => $bal,
      'count' => $cnt
    ];
    if ($bal > 0) {
      $total_outstanding_balance += $bal;
    }
    $total_movements += $cnt;
  }
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_advances.php: " . $e->getMessage() . "\n", FILE_APPEND);
  $error = $e->getMessage();
}
?>

<main class="settings-container">
  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fas fa-hand-holding-usd"></i> سُلف المصنعية (الحسابات النقدية)</h1>
      <p class="page-subtitle">متابعة حركات السحب والدفع النقدية وسجل التسويات والأرصدة المستحقة لكل مصنع.</p>
    </div>
    <div class="top-actions">
      <a href="factories_index.php" class="btn btn-secondary">
        <i class="fas fa-industry"></i> <span>قائمة المصانع</span>
      </a>
      <a href="factory_advances_print.php" class="btn btn-primary" target="_blank">
        <i class="fas fa-print"></i> <span>طباعة كشف السُلف</span>
      </a>
    </div>
  </div>

  <?php if (isset($error)): ?>
    <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
      <i class="fas fa-exclamation-circle"></i>
      <div><?php echo htmlspecialchars($error); ?></div>
    </div>
  <?php endif; ?>

  <!-- Summary KPI Cards -->
  <div class="grid-3" style="margin-bottom: var(--space-5);">
    <div class="card" style="display: flex; align-items: center; gap: var(--space-3); padding: var(--space-4);">
      <div
        style="background: var(--primary-light); color: var(--primary); width: 48px; height: 48px; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
        <i class="fas fa-building"></i>
      </div>
      <div>
        <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600;">إجمالي المصانع</div>
        <div style="font-size: 1.4rem; font-weight: 800; color: var(--text-primary);"><?php echo count($factories); ?>
          مصنع</div>
      </div>
    </div>

    <div class="card" style="display: flex; align-items: center; gap: var(--space-3); padding: var(--space-4);">
      <div
        style="background: var(--danger-light); color: var(--danger); width: 48px; height: 48px; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
        <i class="fas fa-balance-scale"></i>
      </div>
      <div>
        <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600;">إجمالي المبالغ على المصانع</div>
        <div style="font-size: 1.4rem; font-weight: 800; color: var(--danger);">
          <?php echo number_format($total_outstanding_balance, 2); ?> ج.م</div>
      </div>
    </div>

    <div class="card" style="display: flex; align-items: center; gap: var(--space-3); padding: var(--space-4);">
      <div
        style="background: var(--success-light); color: var(--success); width: 48px; height: 48px; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
        <i class="fas fa-receipt"></i>
      </div>
      <div>
        <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600;">إجمالي حركات السُلف المسجلة</div>
        <div style="font-size: 1.4rem; font-weight: 800; color: var(--text-primary);"><?php echo $total_movements; ?>
          حركة</div>
      </div>
    </div>
  </div>

  <div class="card" style="margin-bottom: var(--space-6);">
    <div class="card-header"
      style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--space-3);">
      <div>
        <h2 class="card-title" style="margin: 0;"><i class="fas fa-building"></i> المصانع وسجل السُلف</h2>
        <p class="card-desc" style="margin: 4px 0 0 0;">اضغط على "عرض / تسجيل سُلفة" للانتقال مباشرة لصفحة السُلف الخاصة
          بالمصنع.</p>
      </div>
      <div style="display: flex; align-items: center; gap: var(--space-2);">
        <input type="text" id="factorySearchInput" placeholder="🔍 بحث سريع باسم المصنع..."
          style="padding: 6px 12px; border-radius: var(--radius-sm); border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); font-size: 0.9rem; min-width: 240px;">
      </div>
    </div>
    <div class="table-container">
      <table id="factoriesAdvancesTable">
        <thead>
          <tr>
            <th style="width: 8%;"><i class="fas fa-list-ol"></i> #</th>
            <th><i class="fas fa-building"></i> اسم المصنع</th>
            <th style="width: 22%;"><i class="fas fa-balance-scale"></i> الرصيد المستحق</th>
            <th style="width: 15%;"><i class="fas fa-exchange-alt"></i> عدد الحركات</th>
            <th style="width: 25%; text-align: center;"><i class="fas fa-cog"></i> إجراءات السُلف</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($factories)): ?>
            <?php foreach ($factories as $factory): ?>
              <?php
              $stats = $factory_stats[$factory['id']] ?? ['balance' => 0.0, 'count' => 0];
              $bal = $stats['balance'];
              ?>
              <tr>
                <td style="font-weight: 700; color: var(--text-muted);"><?php echo htmlspecialchars($factory['id']); ?></td>
                <td style="font-weight: 700; color: var(--text-primary); text-align: right;">
                  <i class="fas fa-industry" style="color: var(--primary); margin-left: 6px;"></i>
                  <?php echo htmlspecialchars($factory['name']); ?>
                </td>
                <td>
                  <?php if ($bal > 0): ?>
                    <span class="badge badge-danger" style="font-size: 0.95rem; font-weight: 800; padding: 4px 10px;">
                      <i class="fas fa-arrow-up"></i> <?php echo number_format($bal, 2); ?> ج.م (مستحق)
                    </span>
                  <?php elseif ($bal < 0): ?>
                    <span class="badge badge-success" style="font-size: 0.95rem; font-weight: 800; padding: 4px 10px;">
                      <i class="fas fa-arrow-down"></i> <?php echo number_format(abs($bal), 2); ?> ج.م (له)
                    </span>
                  <?php else: ?>
                    <span class="badge badge-secondary" style="font-size: 0.9rem; font-weight: 600; padding: 4px 10px;">
                      0.00 ج.م (خالص)
                    </span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge badge-secondary" style="font-size: 0.85rem;">
                    <?php echo $stats['count']; ?> حركة
                  </span>
                </td>
                <td style="text-align: center;">
                  <div style="display: flex; gap: var(--space-2); justify-content: center;">
                    <a href="factory_advance_details.php?id=<?php echo urlencode($factory['id']); ?>"
                      class="btn btn-primary btn-sm">
                      <i class="fas fa-plus-circle"></i> <span>عرض / تسجيل سُلفة</span>
                    </a>
                    <a href="factory_details.php?id=<?php echo urlencode($factory['id']); ?>"
                      class="btn btn-secondary btn-sm" title="تفاصيل وعمليات المصنع">
                      <i class="fas fa-external-link-alt"></i>
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="5" style="text-align: center; color: var(--text-muted); padding: var(--space-5);">لا توجد مصانع
                مسجلة</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/factory_advances.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>