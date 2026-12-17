<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
  // التأكد من وجود معرف السُلفة ومعرف المصنع
  $advance_id = $_GET['id'] ?? '';
  $factory_id = $_GET['factory_id'] ?? '';
  if (!$advance_id || !$factory_id) {
    throw new Exception("معرف السُلفة أو المصنع غير موجود.");
  }

  // جلب بيانات السُلفة
  $advance = $db->prepare("SELECT * FROM factory_cash_advances WHERE id = ? AND factory_id = ?");
  $advance->execute([$advance_id, $factory_id]);
  $advance_data = $advance->fetch(PDO::FETCH_ASSOC);
  if (!$advance_data) {
    throw new Exception("السُلفة غير موجودة.");
  }

  // جلب اسم المصنع
  $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
  $factory->execute([$factory_id]);
  $factory_data = $factory->fetch(PDO::FETCH_ASSOC);
  if (!$factory_data) {
    throw new Exception("المصنع غير موجود.");
  }

  // معالجة تعديل السُلفة
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    $date = normalize_input_datetime($_POST['date'] ?? '');
    $type = in_array($_POST['type'] ?? '', ['deposit', 'withdrawal'], true) ? $_POST['type'] : 'deposit';
    $repay_method = (($_POST['repay_method'] ?? '') === 'advances_only') ? 'advances_only' : 'daily';
    if ($amount <= 0) {
      throw new Exception("المبلغ يجب أن يكون أكبر من صفر.");
    }
    $stmt = $db->prepare("UPDATE factory_cash_advances SET amount = ?, notes = ?, date = ?, type = ?, repay_method = ? WHERE id = ? AND factory_id = ?");
    $stmt->execute([$amount, $notes, $date, $type, $repay_method, $advance_id, $factory_id]);

    if ($type === 'withdrawal') {
      if ($repay_method === 'daily') {
        $label = 'رد سلفة (مصنعية): ';
        syncAdvanceCashEntry($db, 'factory_cash_advances', $advance_id, 'in', $label . $factory_data['name'], $amount, $date);
      } else {
        deleteAdvanceCashEntry($db, 'factory_cash_advances', $advance_id);
      }
    } else {
      if ($repay_method === 'daily') {
        $label = 'سُلفة للمصنعية: ';
        syncAdvanceCashEntry($db, 'factory_cash_advances', $advance_id, 'out', $label . $factory_data['name'], $amount, $date);
      } else {
        deleteAdvanceCashEntry($db, 'factory_cash_advances', $advance_id);
      }
    }

    header("Location: factory_advance_details.php?id=" . urlencode($factory_id));
    exit;
  }
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_advance_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
  $error = $e->getMessage();
}
?>

<div class="settings-container" style="max-width: 800px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
  <!-- Page Header -->
  <div class="page-header" style="margin-bottom: var(--spacing-xl);">
    <div class="page-title-wrap">
      <h1 class="page-title"
        style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.5rem; font-weight: 700; color: var(--text-color);">
        <i class="fas fa-hand-holding-usd" style="color: var(--primary-color);"></i> تعديل سُلفة المصنعية
      </h1>
      <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
        المصنع: <strong
          style="color: var(--text-color);"><?php echo htmlspecialchars($factory_data['name']); ?></strong>
      </p>
    </div>
    <div class="top-actions">
      <a href="factory_advance_details.php?id=<?php echo urlencode($factory_id); ?>" class="btn btn-secondary">
        <i class="fas fa-arrow-right"></i> رجوع لكشف السُلف
      </a>
    </div>
  </div>

  <?php if (isset($error)): ?>
    <div class="alert alert-danger"
      style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
      <i class="fas fa-exclamation-triangle"></i>
      <span><?php echo htmlspecialchars($error); ?></span>
    </div>
  <?php endif; ?>

  <div class="card" style="margin-bottom: var(--spacing-xl);">
    <div class="card-header"
      style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
      <h3 class="card-title" style="margin: 0; font-size: 1.15rem; font-weight: 600;">
        <i class="fas fa-edit" style="color: var(--primary-color);"></i> تعديل بيانات السُلفة النقدية
      </h3>
    </div>

    <div class="card-body" style="padding: var(--spacing-xl);">
      <form method="POST">
        <div class="form-grid"
          style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-lg);">
          <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
            <label for="amount" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
              <i class="fas fa-money-bill-wave" style="color: #10b981;"></i> المبلغ (جنيه):
            </label>
            <input type="number" name="amount" id="amount" step="0.01" min="0"
              value="<?php echo number_format($advance_data['amount'], 2, '.', ''); ?>" required class="form-control"
              style="font-family: monospace; font-size: 1.1rem; font-weight: 700;">
          </div>

          <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
            <label for="type" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
              <i class="fas fa-exchange-alt" style="color: var(--primary-color);"></i> نوع الحركة:
            </label>
            <select name="type" id="type" required class="form-control" style="font-weight: 600;" onchange="updateFactoryRepayLabels()">
              <option value="deposit" <?php echo $advance_data['type'] === 'deposit' ? 'selected' : ''; ?>> أخذ سلفة
                (زيادة مستحق)</option>
              <option value="withdrawal" <?php echo $advance_data['type'] === 'withdrawal' ? 'selected' : ''; ?>>⬇️ رد
                سلفة (سداد)</option>
            </select>
          </div>

          <div class="form-group" id="repay_method_group" style="display: flex; flex-direction: column; gap: 6px;">
            <label for="repay_method" id="repay_method_label" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
              <i class="fas fa-sliders-h" style="color: var(--primary-color);"></i> طريقة معالجة السُلفة:
            </label>
            <select name="repay_method" id="repay_method" class="form-control" style="font-weight: 600;">
              <option value="daily" <?php echo ($advance_data['repay_method'] ?? 'daily') === 'daily' ? 'selected' : ''; ?>>احتسابها في المصاريف اليومية (الخزينة)</option>
              <option value="advances_only" <?php echo ($advance_data['repay_method'] ?? 'daily') === 'advances_only' ? 'selected' : ''; ?>>حسابها في السلف فقط (بدون إضافة للمصاريف اليومية)</option>
            </select>
          </div>

          <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
            <label for="date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
              <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> التاريخ والوقت:
            </label>
            <input type="datetime-local" name="date" id="date" value="<?php echo htmlspecialchars(date('Y-m-d\TH:i', strtotime($advance_data['date']))); ?>"
              required class="form-control">
          </div>

          <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
            <label for="notes" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
              <i class="fas fa-sticky-note" style="color: var(--primary-color);"></i> ملاحظات وبيان:
            </label>
            <textarea name="notes" id="notes" rows="3" class="form-control"
              placeholder="أدخل أي ملاحظات إضافية..."><?php echo htmlspecialchars($advance_data['notes']); ?></textarea>
          </div>
        </div>

        <div
          style="display: flex; gap: var(--spacing-md); justify-content: flex-end; margin-top: var(--spacing-xl); padding-top: var(--spacing-md); border-top: 1px solid var(--border-color);">
          <a href="factory_advance_details.php?id=<?php echo urlencode($factory_id); ?>" class="btn btn-secondary">
            <i class="fas fa-times"></i> إلغاء
          </a>
          <button type="submit" class="btn btn-primary" style="min-width: 140px;">
            <i class="fas fa-save"></i> حفظ التعديلات
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<script>
function updateFactoryRepayLabels() {
  const typeEl = document.getElementById('type');
  const repayLabel = document.getElementById('repay_method_label');
  const repaySelect = document.getElementById('repay_method');
  if (!typeEl || !repayLabel || !repaySelect) return;
  if (typeEl.value === 'withdrawal') {
    repayLabel.innerHTML = '<i class="fas fa-sliders-h" style="color: var(--primary-color);"></i> طريقة معالجة رد السُلفة:';
    repaySelect.options[0].text = 'إضافة للوارد في المصاريف اليومية (الخزينة)';
    repaySelect.options[1].text = 'حسابها في السلف فقط (بدون إضافة للمصاريف اليومية)';
  } else {
    repayLabel.innerHTML = '<i class="fas fa-sliders-h" style="color: var(--primary-color);"></i> طريقة معالجة السُلفة:';
    repaySelect.options[0].text = 'احتسابها في المصاريف اليومية (الخزينة)';
    repaySelect.options[1].text = 'احتسابها في السلف فقط ';
  }
}
document.addEventListener('DOMContentLoaded', updateFactoryRepayLabels);
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>