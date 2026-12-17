<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
  $factory_id = $_GET['factory_id'] ?? 0;
  $start_date = $_GET['start_date'] ?? '';
  $end_date = $_GET['end_date'] ?? '';
  if (!$factory_id || !$start_date || !$end_date) {
    throw new Exception("معرف المصنع أو التواريخ غير موجودة.");
  }

  $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
  $factory->execute([$factory_id]);
  $factory_data = $factory->fetch(PDO::FETCH_ASSOC);
  if (!$factory_data) {
    throw new Exception("المصنع غير موجود.");
  }

  $factory_name = getFactoryName();
  $factory_logo = getFactoryLogo();
  $stmt = $db->prepare("SELECT item_name, quantity, price_per_unit, date FROM factory_returns WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date");
  $stmt->execute([$factory_id, $start_date, $end_date]);
  $returns = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $total_stmt = $db->prepare("SELECT SUM(quantity * price_per_unit) as total FROM factory_returns WHERE factory_id = ? AND date BETWEEN ? AND ?");
  $total_stmt->execute([$factory_id, $start_date, $end_date]);
  $total_amount = $total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
  $advances_stmt = $db->prepare("SELECT type, thread_color, thread_quantity, thread_price_per_kg, cash_amount, date FROM factory_advances WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date");
  $advances_stmt->execute([$factory_id, $start_date, $end_date]);
  $advances = $advances_stmt->fetchAll(PDO::FETCH_ASSOC);
  $cash_advances_stmt = $db->prepare("SELECT COALESCE(SUM(cash_amount), 0) as total FROM factory_advances WHERE factory_id = ? AND type = 'cash' AND date BETWEEN ? AND ?");
  $cash_advances_stmt->execute([$factory_id, $start_date, $end_date]);
  $total_cash_advances = $cash_advances_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
  $thread_advances_stmt = $db->prepare("SELECT COALESCE(SUM(thread_quantity * thread_price_per_kg), 0) as total FROM factory_advances WHERE factory_id = ? AND type = 'thread' AND date BETWEEN ? AND ?");
  $thread_advances_stmt->execute([$factory_id, $start_date, $end_date]);
  $total_thread_advances = $thread_advances_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
  $discounts_stmt = $db->prepare("SELECT amount, notes, date FROM factory_discounts WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date");
  $discounts_stmt->execute([$factory_id, $start_date, $end_date]);
  $discounts = $discounts_stmt->fetchAll(PDO::FETCH_ASSOC);
  $total_discounts_stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM factory_discounts WHERE factory_id = ? AND date BETWEEN ? AND ?");
  $total_discounts_stmt->execute([$factory_id, $start_date, $end_date]);
  $total_discounts = $total_discounts_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

  $rewards_stmt = $db->prepare("SELECT amount, notes, date FROM factory_rewards WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date");
  $rewards_stmt->execute([$factory_id, $start_date, $end_date]);
  $rewards = $rewards_stmt->fetchAll(PDO::FETCH_ASSOC);

  $total_rewards_stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM factory_rewards WHERE factory_id = ? AND date BETWEEN ? AND ?");
  $total_rewards_stmt->execute([$factory_id, $start_date, $end_date]);
  $total_rewards = $total_rewards_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
  $notes_stmt = $db->prepare("SELECT note, date, created_at FROM factory_notes WHERE factory_id = ? AND (date BETWEEN ? AND ? OR date IS NULL) ORDER BY created_at DESC");
  $notes_stmt->execute([$factory_id, $start_date, $end_date]);
  $notes = $notes_stmt->fetchAll(PDO::FETCH_ASSOC);

  $net_payable = ($total_amount + $total_rewards) - ($total_cash_advances + $total_thread_advances + $total_discounts);
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_returns_print.php: " . $e->getMessage() . "\n", FILE_APPEND);
  $error = $e->getMessage();
}
?>

<div class="settings-container"
  style="max-width: 1200px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">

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
      <a href="factory_returns.php?factory_id=<?php echo urlencode($factory_id); ?>" class="btn btn-secondary">
        <i class="fas fa-arrow-right"></i> رجوع لرجوع المصنع
      </a>
      <button onclick="window.print()" class="btn btn-primary">
        <i class="fas fa-print"></i> طباعة التقرير
      </button>
    </div>

    <!-- Print Header -->
    <?php
    $meta = [
      'المصنع' => $factory_data['name'],
      'الفترة' => "من {$start_date} إلى {$end_date}",
      'تاريخ الإصدار' => date('Y-m-d')
    ];
    echo renderPrintDocumentHeader(
      'كشف حساب الرجوع والسُلف والخصومات - ' . $factory_data['name'],
      $meta,
      'بيان تفصيلي بحركات استلام المنتجات والسُلف النقدية والخيط والخصومات',
      ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
    );
    ?>

    <!-- Financial KPIs Grid -->
    <div class="print-kpi-grid" style="margin-bottom: var(--spacing-xl);">
      <div class="print-kpi-cell">
        <span class="label">إجمالي الرجوع</span>
        <span class="val text-brand"><?php echo number_format($total_amount, 2); ?> ج.م</span>
      </div>
      <div class="print-kpi-cell">
        <span class="label">سُلف نقدية</span>
        <span class="val text-danger"><?php echo number_format($total_cash_advances, 2); ?> ج.م</span>
      </div>
      <div class="print-kpi-cell">
        <span class="label">سُلف خيط وأستك</span>
        <span class="val text-danger"><?php echo number_format($total_thread_advances, 2); ?> ج.م</span>
      </div>
      <div class="print-kpi-cell">
        <span class="label">إجمالي الخصومات</span>
        <span class="val text-danger"><?php echo number_format($total_discounts, 2); ?> ج.م</span>
      </div>
      <div class="print-kpi-cell">
        <span class="label">إجمالي المكافآت</span>
        <span class="val text-success"><?php echo number_format($total_rewards, 2); ?> ج.م</span>
      </div>
      <div class="print-kpi-cell highlight">
        <span class="label">الصافي المستحق</span>
        <span class="val"><?php echo number_format($net_payable, 2); ?> ج.م</span>
      </div>
    </div>

    <!-- Section 1: Returns Table -->
    <div class="card"
      style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
      <div class="card-header"
        style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; justify-content: space-between; align-items: center;">
        <div style="display: flex; align-items: center; gap: 8px;">
          <i class="fas fa-undo" style="color: var(--primary-color);"></i>
          <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">بيان الرجوع</h3>
        </div>
        <span style="font-size: 0.9rem; font-weight: 600; color: var(--text-muted);">
          الإجمالي: <strong style="font-family: monospace; color: #16a34a;"><?php echo number_format($total_amount, 2); ?>
            ج.م</strong>
        </span>
      </div>
      <div class="table-container" style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; text-align: right;">
          <thead>
            <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
              <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-box"></i> اسم
                الصنف</th>
              <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-balance-scale"></i> العدد</th>
              <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-tag"></i> سعر
                القطعة</th>
              <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-money-bill-wave"></i> الإجمالي</th>
              <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-calendar-alt"></i> التاريخ</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($returns)): ?>
              <?php foreach ($returns as $return): ?>
                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                  <td style="padding: 10px 12px; font-weight: 600; color: var(--text-color);">
                    <?php echo htmlspecialchars($return['item_name']); ?></td>
                  <td style="padding: 10px 12px; font-family: monospace; font-weight: 600; color: var(--text-color);">
                    <?php echo number_format($return['quantity'], 2); ?></td>
                  <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);">
                    <?php echo number_format($return['price_per_unit'], 2); ?> ج.م</td>
                  <td style="padding: 10px 12px; font-family: monospace; font-weight: 700; color: #16a34a;">
                    <?php echo number_format($return['quantity'] * $return['price_per_unit'], 2); ?> ج.م</td>
                  <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);">
                    <?php echo htmlspecialchars($return['date']); ?></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="5" style="padding: 24px; text-align: center; color: var(--text-muted);">
                  لا توجد عمليات رجوع مسجلة خلال هذه الفترة
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Section 2: Advances Table -->
    <div class="card"
      style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
      <div class="card-header"
        style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; justify-content: space-between; align-items: center;">
        <div style="display: flex; align-items: center; gap: 8px;">
          <i class="fas fa-hand-holding-usd" style="color: var(--primary-color);"></i>
          <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">بيان السُلف</h3>
        </div>
        <span style="font-size: 0.9rem; font-weight: 600; color: var(--text-muted);">
          نقدي: <strong
            style="font-family: monospace; color: #d97706;"><?php echo number_format($total_cash_advances, 2); ?></strong>
          |
          خيط: <strong
            style="font-family: monospace; color: #2563eb;"><?php echo number_format($total_thread_advances, 2); ?></strong>
        </span>
      </div>
      <div class="table-container" style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; text-align: right;">
          <thead>
            <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
              <th style="padding: 10px 12px; width: 140px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-tag"></i> النوع</th>
              <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-info-circle"></i> التفاصيل</th>
              <th style="padding: 10px 12px; width: 160px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-calendar-alt"></i> التاريخ</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($advances)): ?>
              <?php foreach ($advances as $advance): ?>
                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                  <td style="padding: 10px 12px;">
                    <?php if ($advance['type'] === 'thread'): ?>
                      <span class="badge"
                        style="padding: 4px 8px; border-radius: 4px; background: rgba(59, 130, 246, 0.12); color: #2563eb; font-weight: 600;">
                        <i class="fas fa-circle-notch"></i> خيط
                      </span>
                    <?php else: ?>
                      <span class="badge"
                        style="padding: 4px 8px; border-radius: 4px; background: rgba(16, 185, 129, 0.12); color: #059669; font-weight: 600;">
                        <i class="fas fa-money-bill-wave"></i> نقدي
                      </span>
                    <?php endif; ?>
                  </td>
                  <td style="padding: 10px 12px; font-weight: 600; color: var(--text-color);">
                    <?php
                    if ($advance['type'] === 'thread') {
                      echo formatFactoryAdvanceDetails($advance);
                    } else {
                      echo "المبلغ: <span style='font-family: monospace; color: #d97706;'>" . number_format($advance['cash_amount'], 2) . "</span> ج.م";
                    }
                    ?>
                  </td>
                  <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);">
                    <?php echo htmlspecialchars($advance['date']); ?></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="3" style="padding: 24px; text-align: center; color: var(--text-muted);">
                  لا توجد سُلف مسجلة خلال هذه الفترة
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Section 3: Discounts Table -->
    <div class="card"
      style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
      <div class="card-header"
        style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; justify-content: space-between; align-items: center;">
        <div style="display: flex; align-items: center; gap: 8px;">
          <i class="fas fa-cut" style="color: #dc2626;"></i>
          <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">بيان الخصومات</h3>
        </div>
        <span style="font-size: 0.9rem; font-weight: 600; color: var(--text-muted);">
          الإجمالي: <strong
            style="font-family: monospace; color: #dc2626;"><?php echo number_format($total_discounts, 2); ?> ج.م</strong>
        </span>
      </div>
      <div class="table-container" style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; text-align: right;">
          <thead>
            <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
              <th style="padding: 10px 12px; width: 160px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-money-bill-wave"></i> المبلغ</th>
              <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-sticky-note"></i> سبب الخصم / ملاحظات</th>
              <th style="padding: 10px 12px; width: 160px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-calendar-alt"></i> التاريخ</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($discounts)): ?>
              <?php foreach ($discounts as $discount): ?>
                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                  <td style="padding: 10px 12px; font-family: monospace; font-weight: 700; color: #dc2626;">
                    <?php echo number_format($discount['amount'], 2); ?> ج.م</td>
                  <td class="notes-td" style="padding: 10px 12px; color: var(--text-color);">
                    <?php echo htmlspecialchars($discount['notes'] ?? '-'); ?></td>
                  <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);">
                    <?php echo htmlspecialchars($discount['date']); ?></td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="3" style="padding: 24px; text-align: center; color: var(--text-muted);">
                  لا توجد خصومات مسجلة خلال هذه الفترة
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Section 4: Rewards Table -->
    <div class="card"
      style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
      <div class="card-header"
        style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; justify-content: space-between; align-items: center;">
        <div style="display: flex; align-items: center; gap: 8px;">
          <i class="fas fa-gift" style="color: #9333ea;"></i>
          <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">بيان المكافآت</h3>
        </div>
        <span style="font-size: 0.9rem; font-weight: 600; color: var(--text-muted);">
          الإجمالي: <strong
            style="font-family: monospace; color: #9333ea;"><?php echo number_format($total_rewards, 2); ?> ج.م</strong>
        </span>
      </div>
      <div class="table-container" style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; text-align: right;">
          <thead>
            <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
              <th style="padding: 10px 12px; width: 160px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-money-bill-wave"></i> المبلغ</th>
              <th style="padding: 10px 12px; width: 160px; font-weight: 600; color: var(--text-color);"><i
                  class="fas fa-calendar-alt"></i> التاريخ</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($rewards)): ?>
              <?php foreach ($rewards as $reward): ?>
                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                  <td style="padding: 10px 12px; font-family: monospace; font-weight: 700; color: #9333ea;">
                    <?php echo number_format($reward['amount'], 2); ?> ج.م</td>
                  <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);">
                    <?php echo htmlspecialchars($reward['date']); ?></td>
                </tr>
                <?php if (trim((string) ($reward['notes'] ?? '')) !== ''): ?>
                  <tr class="reward-note-row"
                    style="background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0);">
                    <td colspan="2" class="notes-td" style="padding: 8px 12px; font-size: 0.9rem; color: var(--text-muted);">
                      <strong>ملاحظة المكافأة:</strong> <?php echo nl2br(htmlspecialchars($reward['notes'])); ?>
                    </td>
                  </tr>
                <?php endif; ?>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="2" style="padding: 24px; text-align: center; color: var(--text-muted);">
                  لا توجد مكافآت مسجلة خلال هذه الفترة
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Section 5: Notes Table (If Any) -->
    <?php if (!empty($notes)): ?>
      <div class="card"
        style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
        <div class="card-header"
          style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; align-items: center; gap: 8px;">
          <i class="fas fa-sticky-note" style="color: var(--primary-color);"></i>
          <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">الملاحظات الإدارية</h3>
        </div>
        <div class="table-container" style="overflow-x: auto;">
          <table style="width: 100%; border-collapse: collapse; text-align: right;">
            <thead>
              <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
                <th style="padding: 10px 12px; width: 60px; font-weight: 600; color: var(--text-muted);"><i
                    class="fas fa-list-ol"></i> #</th>
                <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i
                    class="fas fa-comment-alt"></i> نص الملاحظة</th>
                <th style="padding: 10px 12px; width: 160px; font-weight: 600; color: var(--text-color);"><i
                    class="fas fa-calendar-alt"></i> التاريخ</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($notes as $index => $note): ?>
                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                  <td style="padding: 10px 12px; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                  <td class="notes-td" style="padding: 10px 12px; color: var(--text-color); line-height: 1.6;">
                    <?php echo htmlspecialchars($note['note']); ?></td>
                  <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);">
                    <?php echo htmlspecialchars($note['date'] ?? '-'); ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <!-- Net Salary Box -->
    <div class="net-salary" role="status" aria-label="الصافي النهائي"
      style="margin: var(--spacing-xl) 0; padding: var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border: 2px solid var(--primary-color, #4f46e5); border-radius: var(--border-radius-lg, 12px); display: flex; align-items: center; justify-content: center; gap: 16px; text-align: center;">
      <i class="fas fa-wallet" aria-hidden="true" style="font-size: 2.2rem; color: var(--primary-color);"></i>
      <div>
        <div class="label" style="font-size: 1rem; font-weight: 600; color: var(--text-muted); margin-bottom: 4px;">الصافي
          النهائي الذي للمصنع</div>
        <div class="amount"
          style="font-size: 1.85rem; font-weight: 800; color: var(--text-color); font-family: monospace;">
          <?php echo number_format($net_payable, 2); ?> <span
            style="font-size: 0.6em; color: var(--text-muted);">جنيه</span>
        </div>
      </div>
      <!-- Signatures Block -->
      <div class="print-signatures-block" style="margin-top: 32px;">
        <div class="print-sig-col">
          <div class="sig-title">المحاسب المسؤول</div>
          <div class="sig-line"></div>
        </div>
        <div class="print-sig-col">
          <div class="sig-title">مندوب المصنع المستلم</div>
          <div class="sig-line"></div>
        </div>
        <div class="print-sig-col">
          <div class="sig-title">اعتماد الإدارة</div>
          <div class="sig-line"></div>
        </div>
      </div>

    <?php endif; ?>

  </div>

  <?php require_once __DIR__ . '/../footer.php'; ?>