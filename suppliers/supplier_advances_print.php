<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
  // التأكد من وجود معرف المورد
  $supplier_id = isset($_GET['supplier_id']) ? intval($_GET['supplier_id']) : 0;
  if ($supplier_id <= 0) {
    header('Location: supplier_advances.php');
    exit;
  }

  // جلب بيانات المورد
  $stmt = $db->prepare("SELECT name FROM suppliers WHERE id = ?");
  $stmt->execute([$supplier_id]);
  $supplier_data = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$supplier_data) {
    header('Location: supplier_advances.php');
    exit;
  }

  // جلب سُلف المورد
  $stmt = $db->prepare("
        SELECT sa.*, s.name AS supplier_name 
        FROM supplier_child_advances sa 
        JOIN suppliers s ON sa.supplier_id = s.id 
        WHERE sa.supplier_id = ? 
        ORDER BY sa.date DESC, sa.advance_number ASC
    ");
  $stmt->execute([$supplier_id]);
  $advances_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

  // حساب الرصيد
  $balance = 0;
  if (!empty($advances_data)) {
    foreach ($advances_data as $advance) {
      $balance += ($advance['type'] === 'deposit') ? $advance['amount'] : -$advance['amount'];
    }
  }

  // جلب اسم المصنع واللوجو
  $factory_name = getFactoryName();
  $factory_logo = getFactoryLogo();
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في supplier_advances_print.php: " . $e->getMessage() . "\n", FILE_APPEND);
  $errors[] = 'حدث خطأ أثناء جلب البيانات.';
}
?>

<main class="settings-container" style="max-width: 900px; margin: 0 auto; padding: 24px 16px;">
  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger mb-4" style="padding: 12px; border-radius: 8px;">
      <i class="fas fa-exclamation-circle"></i>
      <?php foreach ($errors as $error): ?>
        <p style="margin: 2px 0;"><?php echo htmlspecialchars($error); ?></p>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <?php
    $meta = [
      'المورد' => $supplier_data['name'],
      'عدد الحركات' => count($advances_data) . ' حركة',
      'حالة الحساب' => $balance >= 0 ? 'له مبلغ عندنا' : 'عليه مبلغ لنا',
      'تاريخ الإصدار' => date('Y-m-d')
    ];
    echo renderPrintDocumentHeader(
      'كشف حساب وسُلف المورد - ' . $supplier_data['name'],
      $meta,
      'بيان تفصيلي بجميع دفعات وسحوبات السُلف النقدية والرصيد القائم',
      ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
    );
    ?>

    <div class="print-kpi-grid" style="margin-bottom: 20px;">
      <div class="print-kpi-cell">
        <span class="label">إجمالي عدد الحركات</span>
        <span class="val text-brand"><?php echo count($advances_data); ?></span>
      </div>
      <div class="print-kpi-cell highlight">
        <span class="label">الرصيد الصافي النهائي</span>
        <span class="val" style="color: <?php echo $balance >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
          <?php echo number_format(abs($balance), 2); ?> ج.م
          <span
            style="font-size: 0.6em; display: block; font-weight: normal; color: var(--text-muted);"><?php echo $balance >= 0 ? '(للمورد مبلغ عندنا)' : '(على المورد مبلغ لنا)'; ?></span>
        </span>
      </div>
    </div>

    <table class="print-clean-table">
      <thead>
        <tr>
          <th style="width: 10%;"><i class="fas fa-hashtag"></i> الرقم</th>
          <th style="width: 20%;"><i class="fas fa-coins"></i> المبلغ</th>
          <th style="width: 20%;"><i class="fas fa-exchange-alt"></i> نوع الحركة</th>
          <th style="width: 22%;"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</th>
          <th><i class="fas fa-sticky-note"></i> ملاحظات</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($advances_data)): ?>
          <?php foreach ($advances_data as $advance): ?>
            <tr>
              <td class="text-tabular" style="font-weight: 600; color: var(--text-muted);">
                <?php echo htmlspecialchars($advance['advance_number']); ?></td>
              <td class="text-tabular"
                style="font-weight: 700; color: <?php echo $advance['type'] === 'deposit' ? 'var(--success)' : 'var(--danger)'; ?>;">
                <?php echo number_format($advance['amount'], 2); ?> ج.م
              </td>
              <td>
                <?php 
                  if ($advance['type'] === 'deposit') {
                    echo ($advance['repay_method'] ?? 'daily') === 'advances_only' ? 'دفع للمورد (سلف فقط)' : 'دفع للمورد (مصروف يومي)';
                  } else {
                    echo ($advance['repay_method'] ?? 'daily') === 'advances_only' ? 'سحب من المورد (سلف فقط)' : 'سحب من المورد (وارد يومي)';
                  }
                ?>
              </td>
              <td class="text-tabular"><?php echo htmlspecialchars(format_datetime_display($advance['date'])); ?></td>
              <td><?php echo htmlspecialchars($advance['notes'] ?: '-'); ?></td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 20px;">لا توجد سُلف مسجلة لهذا المورد</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>

    <div class="print-signatures-block" style="margin-top: 36px;">
      <div class="print-sig-col">
        <div class="sig-title">المحاسب المسؤول</div>
        <div class="sig-line"></div>
      </div>
      <div class="print-sig-col">
        <div class="sig-title">المورد المستلم</div>
        <div class="sig-line"></div>
      </div>
      <div class="print-sig-col">
        <div class="sig-title">اعتماد الإدارة</div>
        <div class="sig-line"></div>
      </div>
    </div>

    <div class="buttons no-print" style="margin-top: 24px; text-align: center;">
      <button onclick="window.print()" class="btn btn-primary" style="padding: 10px 24px; font-weight: 600;"><i
          class="fas fa-print"></i> طباعة الكشف</button>
    </div>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>