<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
  // Fetch production employees with non-zero advances
  $stmt = $db->query("
        SELECT e.id, e.name, COALESCE(SUM(CASE WHEN ea.type = 'repay' THEN -ea.amount ELSE ea.amount END), 0) as total
        FROM employees e
        LEFT JOIN employee_advances ea ON e.id = ea.employee_id
        WHERE e.is_deleted = 0 AND e.employee_type = 'production'
        GROUP BY e.id, e.name
        HAVING total > 0
        ORDER BY e.name ASC
    ");
  $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $total_advances_sum = array_sum(array_column($employees, 'total'));
  $factory_name = getFactoryName();
  $logo_url = getFactoryLogoUrl('../');
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../debug.log', "Error fetching production employees with advances: " . $e->getMessage() . "\n", FILE_APPEND);
  $error = "Error fetching data.";
}
?>

<main class="settings-container">
  <?php if (isset($error)): ?>
    <div class="alert alert-danger mb-4"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
    </div>
  <?php else: ?>
    <?php
    echo renderPrintDocumentHeader(
      'كشف سُلف عمال الإنتاج',
      [
        ['label' => 'المصنع', 'value' => $factory_name],
        ['label' => 'عدد عمال الإنتاج', 'value' => count($employees) . ' عامل'],
        ['label' => 'إجمالي السلف المستحقة', 'value' => number_format($total_advances_sum, 2) . ' ج.م'],
        ['label' => 'تاريخ الكشف', 'value' => date('Y-m-d')]
      ],
      'بيان أرصدة السلف المستحقة والمبالغ المراد تسديدها لعمال الإنتاج',
      ['logo_url' => $logo_url]
    );
    ?>

    <div class="print-kpi-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); margin-bottom: 15px;">
      <div class="print-kpi-box">
        <span class="print-kpi-title">عدد عمال الإنتاج الذين عليهم سلف</span>
        <span class="print-kpi-val"><?php echo count($employees); ?></span>
      </div>
      <div class="print-kpi-box">
        <span class="print-kpi-title">إجمالي السُلف المستحقة</span>
        <span class="print-kpi-val text-danger"
          style="color: #b91c1c;"><?php echo number_format($total_advances_sum, 2); ?> ج.م</span>
      </div>
    </div>

    <div class="card table-card"
      style="padding: 0; overflow: hidden; margin-bottom: var(--space-4); border: none; box-shadow: none;">
      <div class="table-wrap">
        <table class="table-striped table-bordered print-clean-table">
          <thead>
            <tr>
              <th style="width: 50px; text-align: center;"><i class="fas fa-list-ol"></i> م</th>
              <th><i class="fas fa-user"></i> اسم العامل</th>
              <th style="width: 200px; text-align: center;"><i class="fas fa-pound-sign"></i> إجمالي السُلف المستحقة</th>
              <th style="width: 200px; text-align: center;"><i class="fas fa-money-bill"></i> المبلغ المراد تسديده</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($employees): ?>
              <?php foreach ($employees as $index => $employee): ?>
                <tr>
                  <td style="text-align: center; font-weight: 600; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                  <td style="font-weight: 700; text-align: right;"><?php echo htmlspecialchars($employee['name']); ?></td>
                  <td style="font-weight: 700; text-align: center; color: var(--danger);">
                    <?php echo number_format($employee['total'], 2); ?> ج.م</td>
                  <td style="text-align: center; min-height: 28px;">&nbsp;</td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="4" style="padding: var(--space-5); text-align: center; color: var(--text-muted);">لا توجد سُلف
                  مستحقة لعمال الإنتاج</td>
              </tr>
            <?php endif; ?>
          </tbody>
          <?php if ($employees): ?>
            <tfoot>
              <tr style="font-weight: 700; background-color: var(--bg-surface-soft, #f1f5f9); color: var(--text-primary);">
                <td colspan="2" style="text-align: center;">الإجمالي العام</td>
                <td style="text-align: center; color: var(--danger);"><?php echo number_format($total_advances_sum, 2); ?> ج.م
                </td>
                <td></td>
              </tr>
            </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </div>

    <div class="print-signatures-block">
      <div class="print-signature-box">
        <div class="print-signature-line">إعداد / شؤون العاملين</div>
      </div>
      <div class="print-signature-box">
        <div class="print-signature-line">المراجع المالي</div>
      </div>
      <div class="print-signature-box">
        <div class="print-signature-line">اعتماد الإدارة</div>
      </div>
    </div>

    <div class="no-print"
      style="display: flex; gap: var(--space-3); justify-content: center; margin-top: var(--space-4);">
      <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> <span>طباعة</span></button>
      <a href="employee_advances.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> <span>رجوع
          للسُلف</span></a>
    </div>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>