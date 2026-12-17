<?php
require_once __DIR__ . '/../config.php';

$start_date = $_GET['start_date'] ?? $_GET['summary_start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? $_GET['summary_end_date'] ?? date('Y-m-d');

$start_datetime = $start_date ? $start_date . ' 00:00:00' : '';
$end_datetime = $end_date ? $end_date . ' 23:59:59' : '';

$summary_data = [];
$summary_cash_data = [];
$summary_income_data = [];
$summary_total = 0;
$summary_cash_total = 0;
$summary_income_total = 0;
$summary_remaining_balance = 0;

if ($start_date && $end_date) {
    try {
        // مصروفات الخزينة اليومية
        $stmt = $db->prepare("
            SELECT DATE(date) as date, SUM(amount) as daily_total 
            FROM daily_expenses 
            WHERE date BETWEEN ? AND ? AND description NOT LIKE 'مصاريف الكاش:%'
            GROUP BY DATE(date) 
            ORDER BY date
        ");
        $stmt->execute([$start_datetime, $end_datetime]);
        $summary_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // مصاريف الكاش (المحفظة) اليومية - للعلم والإحصاء فقط
        $cash_stmt = $db->prepare("
            SELECT DATE(date) as date, SUM(amount) as daily_cash_total 
            FROM daily_expenses 
            WHERE date BETWEEN ? AND ? AND description LIKE 'مصاريف الكاش:%'
            GROUP BY DATE(date) 
            ORDER BY date
        ");
        $cash_stmt->execute([$start_datetime, $end_datetime]);
        $summary_cash_data = $cash_stmt->fetchAll(PDO::FETCH_ASSOC);

        // الدخل اليومي
        $income_stmt = $db->prepare("
            SELECT DATE(date) as date, SUM(amount) as daily_income_total 
            FROM daily_income 
            WHERE date BETWEEN ? AND ? 
            GROUP BY DATE(date) 
            ORDER BY date
        ");
        $income_stmt->execute([$start_datetime, $end_datetime]);
        $summary_income_data = $income_stmt->fetchAll(PDO::FETCH_ASSOC);

        // إجمالي مصروفات الخزينة
        $total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE date BETWEEN ? AND ? AND description NOT LIKE 'مصاريف الكاش:%'");
        $total_stmt->execute([$start_datetime, $end_datetime]);
        $summary_total = (float)($total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        // إجمالي مصاريف الكاش
        $cash_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE date BETWEEN ? AND ? AND description LIKE 'مصاريف الكاش:%'");
        $cash_total_stmt->execute([$start_datetime, $end_datetime]);
        $summary_cash_total = (float)($cash_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        // إجمالي الدخل
        $income_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_income WHERE date BETWEEN ? AND ?");
        $income_total_stmt->execute([$start_datetime, $end_datetime]);
        $summary_income_total = (float)($income_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        // الصافي المتبقي في الخزينة (الدخل - مصروفات الخزينة الفعلية فقط)
        $summary_remaining_balance = $summary_income_total - $summary_total;
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب تقرير المصروفات: " . $e->getMessage() . " في " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);
    }
}

$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();

$dates = array_unique(array_merge(
    array_column($summary_data, 'date'),
    array_column($summary_cash_data, 'date'),
    array_column($summary_income_data, 'date')
));
sort($dates);
require_once __DIR__ . '/../header.php';
?>

<main class="settings-container">
  <!-- Top Navigation & Title Bar -->
  <div class="page-header no-print">
    <div>
      <h1 class="page-title"><i class="fas fa-chart-line"></i> <span>تقرير الإجماليات المالية للفترة</span></h1>
      <p class="page-subtitle">
        الفترة من <strong><?php echo htmlspecialchars($start_date); ?></strong> إلى <strong><?php echo htmlspecialchars($end_date); ?></strong>
      </p>
    </div>
    <div class="top-actions">
      <button onclick="window.print()" class="btn btn-secondary">
        <i class="fas fa-print"></i> <span>طباعة التقرير</span>
      </button>
      <a href="summary_expenses.php" class="btn btn-primary">
        <i class="fas fa-arrow-right"></i> <span>رجوع لإدارة المصاريف</span>
      </a>
    </div>
  </div>

  <!-- Print Header -->
  <div class="print-header">
    <?php if (!empty($factory_logo)): ?>
      <img src="<?php echo htmlspecialchars($factory_logo); ?>" class="print-logo" alt="شعار المصنع">
    <?php endif; ?>
    <h3 style="white-space: pre-line; margin: 5px 0; color: var(--text-primary);">
      <?php echo nl2br(htmlspecialchars($factory_name)); ?>
    </h3>
    <h4 style="color: var(--text-muted); margin: 10px 0;">
      كشف إجماليات المصروفات والدخل من الفترة <?php echo htmlspecialchars($start_date); ?> إلى <?php echo htmlspecialchars($end_date); ?>
    </h4>
  </div>

  <!-- KPI Cards -->
  <div class="stats-grid" style="margin-bottom: var(--space-6);">
    <div class="stat-card">
      <div class="stat-icon danger">
        <i class="fas fa-arrow-down"></i>
      </div>
      <div class="stat-content">
        <span class="stat-label">إجمالي مصروفات الخزينة</span>
        <span class="stat-value" style="color: var(--danger);"><?php echo number_format($summary_total, 2); ?> <small>ج.م</small></span>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon" style="color: #f59e0b; background: rgba(245, 158, 11, 0.12);">
        <i class="fas fa-wallet"></i>
      </div>
      <div class="stat-content">
        <span class="stat-label">مصاريف الكاش (المحفظة - للعلم)</span>
        <span class="stat-value" style="color: #d97706;"><?php echo number_format($summary_cash_total, 2); ?> <small>ج.م</small></span>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon success">
        <i class="fas fa-arrow-up"></i>
      </div>
      <div class="stat-content">
        <span class="stat-label">إجمالي الدخل الكلي</span>
        <span class="stat-value" style="color: var(--success);"><?php echo number_format($summary_income_total, 2); ?> <small>ج.م</small></span>
      </div>
    </div>

    <div class="stat-card highlight">
      <div class="stat-icon <?php echo $summary_remaining_balance >= 0 ? 'success' : 'danger'; ?>">
        <i class="fas fa-scale-balanced"></i>
      </div>
      <div class="stat-content">
        <span class="stat-label">الرصيد الصافي للخزينة</span>
        <span class="stat-value" style="color: <?php echo $summary_remaining_balance >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;"><?php echo number_format($summary_remaining_balance, 2); ?> <small>ج.م</small></span>
      </div>
    </div>
  </div>

  <!-- Detailed Table -->
  <div class="card" style="margin-bottom: var(--space-6);">
    <div class="card-header no-print">
      <h2 class="card-title"><i class="fas fa-table"></i> حركة الأيام التفصيلية خلال الفترة</h2>
      <span class="badge badge-secondary"><?php echo count($dates); ?> يوم مسجل</span>
    </div>

    <div class="table-container">
      <table>
        <thead>
          <tr>
            <th><i class="fas fa-calendar-alt"></i> التاريخ</th>
            <th><i class="fas fa-money-bill-wave" style="color:var(--danger-color)"></i> المصروفات (خزينة)</th>
            <th><i class="fas fa-wallet" style="color:#f59e0b"></i> مصاريف الكاش</th>
            <th><i class="fas fa-hand-holding-usd" style="color:var(--success-color)"></i> إجمالي الدخل</th>
            <th><i class="fas fa-scale-balanced"></i> صافي الخزينة</th>
            <th class="no-print"><i class="fas fa-cogs"></i> الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($dates)): ?>
            <?php foreach ($dates as $date):
              $daily_expense = array_filter($summary_data, fn($item) => $item['date'] === $date);
              $daily_cash = array_filter($summary_cash_data, fn($item) => $item['date'] === $date);
              $daily_income = array_filter($summary_income_data, fn($item) => $item['date'] === $date);
              $expense_total = !empty($daily_expense) ? reset($daily_expense)['daily_total'] : 0;
              $cash_total = !empty($daily_cash) ? reset($daily_cash)['daily_cash_total'] : 0;
              $income_total = !empty($daily_income) ? reset($daily_income)['daily_income_total'] : 0;
              $balance = $income_total - $expense_total;
            ?>
              <tr>
                <td><strong><?php echo htmlspecialchars($date); ?></strong></td>
                <td style="color: var(--danger-color); font-weight: 600;">
                  <?php echo number_format($expense_total, 2); ?> ج.م
                </td>
                <td style="color: #d97706; font-weight: 600;">
                  <?php echo number_format($cash_total, 2); ?> ج.م
                </td>
                <td style="color: var(--success-color); font-weight: 600;">
                  <?php echo number_format($income_total, 2); ?> ج.م
                </td>
                <td style="color: <?php echo $balance >= 0 ? 'var(--info-color)' : 'var(--danger-color)'; ?>; font-weight: 700;">
                  <?php echo number_format($balance, 2); ?> ج.م
                </td>
                <td class="no-print">
                  <div class="actions-cell">
                    <a href="daily_details.php?date=<?php echo htmlspecialchars($date); ?>" class="btn btn-primary btn-sm">
                      <i class="fas fa-eye"></i> عرض وتعديل
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="6" style="text-align: center; color: var(--text-muted); padding: var(--space-5);">
                لا توجد حركات مالية مسجلة في هذه الفترة
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
        <?php if (!empty($dates)): ?>
        <tfoot>
          <tr style="background: var(--bg-surface, #f8fafc); font-weight: 700; border-top: 2px solid var(--border-color, #cbd5e1);">
            <td>الإجمالي الكلي</td>
            <td style="color: var(--danger-color);"><?php echo number_format($summary_total, 2); ?> ج.م</td>
            <td style="color: #d97706;"><?php echo number_format($summary_cash_total, 2); ?> ج.م</td>
            <td style="color: var(--success-color);"><?php echo number_format($summary_income_total, 2); ?> ج.م</td>
            <td style="color: <?php echo $summary_remaining_balance >= 0 ? 'var(--info-color)' : 'var(--danger-color)'; ?>;"><?php echo number_format($summary_remaining_balance, 2); ?> ج.م</td>
            <td class="no-print">-</td>
          </tr>
        </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
