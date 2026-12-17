<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
  // التأكد من وجود معرف المصنع
  $factory_id = $_GET['id'] ?? '';
  if (!$factory_id) {
    throw new Exception("معرف المصنع غير موجود.");
  }

  // جلب بيانات المصنع
  $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
  $factory->execute([$factory_id]);
  $factory_data = $factory->fetch(PDO::FETCH_ASSOC);
  if (!$factory_data) {
    throw new Exception("المصنع غير موجود.");
  }

  function getFactoryAdvanceBalance(PDO $db, $factory_id, $exclude_id = null)
  {
    $sql = "SELECT COALESCE(SUM(CASE WHEN type = 'withdrawal' THEN -amount ELSE amount END), 0) FROM factory_cash_advances WHERE factory_id = ?";
    $params = [$factory_id];
    if ($exclude_id !== null) {
      $sql .= " AND id != ?";
      $params[] = $exclude_id;
    }
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return (float) $stmt->fetchColumn();
  }

  // معالجة إضافة سُلفة جديدة
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_advance'])) {
    $amount = floatval($_POST['amount'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    $date = normalize_input_datetime($_POST['date'] ?? '');
    $type = in_array($_POST['type'] ?? '', ['deposit', 'withdrawal'], true) ? $_POST['type'] : 'deposit';
    $repay_method = (($_POST['repay_method'] ?? '') === 'advances_only') ? 'advances_only' : 'daily';
    if ($amount <= 0) {
      throw new Exception("المبلغ يجب أن يكون أكبر من صفر.");
    }
    $stmt = $db->prepare("INSERT INTO factory_cash_advances (factory_id, amount, notes, date, type, repay_method) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$factory_id, $amount, $notes, $date, $type, $repay_method]);
    $new_id = $db->lastInsertId();
    if ($type === 'withdrawal') {
      if ($repay_method === 'daily') {
        $label = 'رد سلفة (مصنعية): ';
        syncAdvanceCashEntry($db, 'factory_cash_advances', $new_id, 'in', $label . $factory_data['name'], $amount, $date);
      } else {
        deleteAdvanceCashEntry($db, 'factory_cash_advances', $new_id);
      }
    } else {
      if ($repay_method === 'daily') {
        $label = 'سُلفة للمصنعية: ';
        syncAdvanceCashEntry($db, 'factory_cash_advances', $new_id, 'out', $label . $factory_data['name'], $amount, $date);
      } else {
        deleteAdvanceCashEntry($db, 'factory_cash_advances', $new_id);
      }
    }
    header("Location: factory_advance_details.php?id=" . urlencode($factory_id));
    exit;
  }

  // معالجة حذف سُلفة
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $delete_id = $_POST['delete_id'] ?? '';
    if (!$delete_id) {
      throw new Exception("معرف السُلفة غير موجود.");
    }
    $stmt = $db->prepare("DELETE FROM factory_cash_advances WHERE id = ? AND factory_id = ?");
    $stmt->execute([$delete_id, $factory_id]);
    deleteAdvanceCashEntry($db, 'factory_cash_advances', $delete_id);
    header("Location: factory_advance_details.php?id=" . urlencode($factory_id));
    exit;
  }

  // جلب السُلف المسجلة للمصنع مرتبة زمنيًا تصاعديًا لحساب الرصيد بعد كل حركة
  $advances = $db->prepare("SELECT * FROM factory_cash_advances WHERE factory_id = ? ORDER BY date ASC, id ASC");
  $advances->execute([$factory_id]);
  $chronological = $advances->fetchAll(PDO::FETCH_ASSOC);

  $balance = 0;
  foreach ($chronological as &$advance) {
    $balance += ($advance['type'] === 'deposit') ? $advance['amount'] : -$advance['amount'];
    $advance['balance_after'] = $balance;
  }
  unset($advance);
  $advances_data = array_reverse($chronological);
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_advance_details.php: " . $e->getMessage() . "\n", FILE_APPEND);
  $error = $e->getMessage();
  header("Location: factories_index.php?error=" . urlencode($error));
  exit;
}
?>

<main class="settings-container">
  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fas fa-wallet"></i> كشف سُلف المصنع:
        <?php echo htmlspecialchars($factory_data['name']); ?>
      </h1>
      <p class="page-subtitle">سجل حركات السلف النقدية، السحب والدفع، والمبلغ المتبقي بيننا وبين المصنع.</p>
    </div>
    <div class="top-actions">
      <a href="factory_details.php?id=<?php echo urlencode($factory_id); ?>" class="btn btn-secondary">
        <i class="fas fa-industry"></i> <span>تفاصيل المصنع</span>
      </a>
      <a href="factory_outputs.php?factory_id=<?php echo urlencode($factory_id); ?>" class="btn btn-secondary">
        <i class="fas fa-sign-out-alt"></i> <span>الخروج (الصادر)</span>
      </a>
      <a href="factory_advances.php" class="btn btn-secondary">
        <i class="fas fa-arrow-right"></i> <span>سُلف كل المصانع</span>
      </a>
      <a href="factory_advances_print.php" class="btn btn-primary" target="_blank">
        <i class="fas fa-print"></i> <span>طباعة الكشف</span>
      </a>
    </div>
  </div>

  <?php if (isset($error)): ?>
    <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
      <i class="fas fa-exclamation-circle"></i>
      <div><?php echo htmlspecialchars($error); ?></div>
    </div>
  <?php endif; ?>

  <!-- Current Balance KPI Card -->
  <div class="card"
    style="margin-bottom: var(--space-5); border-right: 4px solid var(--primary); background: var(--bg-surface);">
    <div
      style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-4);">
      <div style="display: flex; align-items: center; gap: var(--space-3);">
        <div class="stat-icon"
          style="background: var(--primary-light); color: var(--primary); width: 50px; height: 50px; border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; font-size: 1.4rem;">
          <i class="fas fa-balance-scale"></i>
        </div>
        <div>
          <div style="font-size: 0.9rem; color: var(--text-muted); font-weight: 600;">المبلغ الحالي بيننا وبين المصنع:
          </div>
          <div style="font-size: 1.75rem; font-weight: 900; color: var(--text-primary); margin-top: 2px;">
            <span class="balance-span <?php echo $balance >= 0 ? 'balance-positive' : 'balance-negative'; ?>">
              <?php echo number_format(abs($balance), 2); ?> جنيه
            </span>
          </div>
        </div>
      </div>
      <div>
        <span class="badge <?php echo $balance >= 0 ? 'badge-danger' : 'badge-success'; ?>"
          style="font-size: 0.95rem; padding: 6px 14px;">
          <i class="fas <?php echo $balance >= 0 ? 'fa-arrow-circle-up' : 'fa-check-circle'; ?>"></i>
          <?php echo $balance >= 0 ? 'على المصنعية مبلغ' : 'للمصنعية مبلغ'; ?>
        </span>
      </div>
    </div>
  </div>

  <!-- Add Advance Movement Card -->
  <div class="card" style="margin-bottom: var(--space-6);">
    <div class="card-header">
      <h2 class="card-title"><i class="fas fa-plus-circle"></i> تسجيل حركة سلفة جديدة</h2>
      <span class="badge badge-primary"><i class="fas fa-exchange-alt"></i> حركة نقدية</span>
    </div>
    <form method="POST" id="factory-advance-form" class="advance-ledger-form"
      data-max-balance="<?php echo htmlspecialchars($balance); ?>" data-repay-value="withdrawal">
      <input type="hidden" name="add_advance" value="1">
      <div class="form-grid">
        <div class="form-group">
          <label for="factory_advance_type"><i class="fas fa-exchange-alt"></i> نوع الحركة</label>
          <select name="type" id="factory_advance_type" required>
            <option value="deposit">أخذ سلفة</option>
            <option value="withdrawal">رد سلفة</option>
          </select>
        </div>
        <div class="form-group" id="repay_method_group">
          <label for="repay_method" id="repay_method_label"><i class="fas fa-sliders-h"></i> طريقة معالجة السُلفة</label>
          <select name="repay_method" id="repay_method">
            <option value="daily">احتسابها في المصاريف اليومية (الخزينة)</option>
            <option value="advances_only">احتسابها في السلف فقط </option>
          </select>
        </div>
        <div class="form-group">
          <label for="amount"><i class="fas fa-money-bill-wave"></i> المبلغ (جنيه)</label>
          <input type="number" id="amount" name="amount" step="0.01" min="0.01" placeholder="0.00" required>
        </div>
        <div class="form-group">
          <label for="date"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</label>
          <input type="datetime-local" id="date" name="date" value="<?php echo date('Y-m-d\TH:i'); ?>" required>
        </div>
      </div>
      <div class="form-group" style="margin-top: var(--space-3);">
        <label for="notes"><i class="fas fa-sticky-note"></i> ملاحظات وبيان الحركة</label>
        <textarea id="notes" name="notes" rows="2"
          placeholder="اكتب بيان الحركة أو ملاحظات السُلفة (اختياري)..."></textarea>
      </div>
      <div style="margin-top: var(--space-4); display: flex; justify-content: flex-end;">
        <button type="submit" class="btn btn-primary btn-large">
          <i class="fas fa-save"></i> <span>تسجيل الحركة الآن</span>
        </button>
      </div>
    </form>
  </div>

  <!-- Advances Ledger History Card -->
  <div class="card" style="margin-bottom: var(--space-6);">
    <div class="card-header">
      <div>
        <h2 class="card-title"><i class="fas fa-history"></i> سجل حركات السُلف والتسويات</h2>
        <p class="card-desc">سجل زمني لجميع الدفعات والسحوبات مع الرصيد التراكمي بعد كل حركة.</p>
      </div>
      <span class="badge badge-secondary"><?php echo count($advances_data); ?> حركات</span>
    </div>
    <div class="table-container">
      <table>
        <thead>
          <tr>
            <th style="width: 7%;"><i class="fas fa-list-ol"></i> #</th>
            <th style="width: 16%;"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</th>
            <th style="width: 15%;"><i class="fas fa-exchange-alt"></i> نوع الحركة</th>
            <th style="width: 15%;"><i class="fas fa-money-bill"></i> المبلغ</th>
            <th><i class="fas fa-sticky-note"></i> الملاحظة والبيان</th>
            <th style="width: 18%;"><i class="fas fa-balance-scale"></i> المتبقي بعد الحركة</th>
            <th style="width: 12%;"><i class="fas fa-cogs"></i> الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($advances_data): ?>
            <?php foreach ($advances_data as $index => $advance): ?>
              <tr>
                <td><?php echo $index + 1; ?></td>
                <td><?php echo htmlspecialchars(format_datetime_display($advance['date'])); ?></td>
                <td>
                  <?php if ($advance['type'] === 'withdrawal'): ?>
                    <span class="badge badge-repay"><i class="fas fa-arrow-down"></i> رد سلفة</span>
                    <?php if (($advance['repay_method'] ?? 'daily') === 'advances_only'): ?>
                      <span class="badge" style="background: rgba(100, 116, 139, 0.15); color: #475569; font-size: 0.72rem; margin-top: 4px; display: inline-flex; align-items: center; gap: 4px;">
                        <i class="fas fa-calculator"></i> في السلف فقط
                      </span>
                    <?php else: ?>
                      <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #059669; font-size: 0.72rem; margin-top: 4px; display: inline-flex; align-items: center; gap: 4px;">
                        <i class="fas fa-cash-register"></i> مضاف للوارد اليومي
                      </span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="badge badge-take"><i class="fas fa-arrow-up"></i> أخذ سلفة</span>
                    <?php if (($advance['repay_method'] ?? 'daily') === 'advances_only'): ?>
                      <span class="badge" style="background: rgba(100, 116, 139, 0.15); color: #475569; font-size: 0.72rem; margin-top: 4px; display: inline-flex; align-items: center; gap: 4px;">
                        <i class="fas fa-calculator"></i> في السلف فقط
                      </span>
                    <?php else: ?>
                      <span class="badge" style="background: rgba(239, 68, 68, 0.15); color: #dc2626; font-size: 0.72rem; margin-top: 4px; display: inline-flex; align-items: center; gap: 4px;">
                        <i class="fas fa-cash-register"></i> مضاف للمصاريف اليومية
                      </span>
                    <?php endif; ?>
                  <?php endif; ?>
                </td>
                <td style="font-weight: 700; color: var(--text-primary);">
                  <?php echo number_format($advance['amount'], 2); ?> ج.م
                </td>
                <td class="notes-td" style="text-align: right;"><?php echo htmlspecialchars($advance['notes'] ?: '-'); ?>
                </td>
                <td style="font-weight: 800; color: var(--primary);">
                  <?php if ($advance['balance_after'] > 0): ?>
                    على المصنعية <?php echo number_format($advance['balance_after'], 2); ?> ج.م
                  <?php elseif ($advance['balance_after'] < 0): ?>
                    للمصنعية <?php echo number_format(abs($advance['balance_after']), 2); ?> ج.م
                  <?php else: ?>
                    الحساب خالص
                  <?php endif; ?>
                </td>
                <td>
                  <div class="small-action-buttons" style="display: flex; gap: var(--space-1); justify-content: center;">
                    <a href="factory_advance_edit.php?id=<?php echo urlencode($advance['id']); ?>&factory_id=<?php echo urlencode($factory_id); ?>"
                      class="btn btn-secondary btn-sm" title="تعديل">
                      <i class="fas fa-edit"></i>
                    </a>
                    <form method="POST" class="inline-form" style="display: inline;" onsubmit="return confirm('هل أنت متأكد من حذف سُلفة <?php echo htmlspecialchars($advance['amount']); ?> ج.م؟');">
                      <input type="hidden" name="delete_id" value="<?php echo $advance['id']; ?>">
                      <button type="submit" class="btn btn-danger btn-sm"
                        data-confirm="هل أنت متأكد من حذف سُلفة <?php echo htmlspecialchars($advance['amount']); ?>؟"
                        title="حذف">
                        <i class="fas fa-trash"></i>
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="7" style="text-align: center; color: var(--text-muted); padding: var(--space-5);">لا توجد حركات
                سلف مسجلة حتى الآن</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
function updateFactoryRepayLabels() {
  const typeEl = document.getElementById('factory_advance_type');
  const repayLabel = document.getElementById('repay_method_label');
  const repaySelect = document.getElementById('repay_method');
  if (!typeEl || !repayLabel || !repaySelect) return;
  if (typeEl.value === 'withdrawal') {
    repayLabel.innerHTML = '<i class="fas fa-sliders-h"></i> طريقة معالجة رد السُلفة:';
    repaySelect.options[0].text = 'إضافة للوارد في المصاريف اليومية (الخزينة)';
    repaySelect.options[1].text = 'حسابها في السلف فقط (بدون إضافة للمصاريف اليومية)';
  } else {
    repayLabel.innerHTML = '<i class="fas fa-sliders-h"></i> طريقة معالجة السُلفة:';
    repaySelect.options[0].text = 'احتسابها في المصاريف اليومية (الخزينة)';
    repaySelect.options[1].text = 'احتسابها في السلف فقط (بدون إضافة للمصاريف اليومية)';
  }
}
document.getElementById('factory_advance_type')?.addEventListener('change', updateFactoryRepayLabels);
document.addEventListener('DOMContentLoaded', updateFactoryRepayLabels);
</script>
<script src="<?php echo $ASSET_BASE; ?>js/advances_ledger.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>