<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$advance_id = $_GET['id'] ?? '';
$employee_id = $_GET['employee_id'] ?? '';
if (!$advance_id || !$employee_id) {
  header('Location: employee_advances.php');
  exit;
}

try {
  $advance = $db->prepare("SELECT * FROM employee_advances WHERE id = ? AND employee_id = ?");
  $advance->execute([$advance_id, $employee_id]);
  $advance_data = $advance->fetch(PDO::FETCH_ASSOC);
  if (!$advance_data) {
    header('Location: employee_advances.php');
    exit;
  }
  if (!in_array($advance_data['type'] ?? 'take', ['take', 'repay'], true)) {
    $advance_data['type'] = 'take';
  }

  $employee = $db->prepare("SELECT name FROM employees WHERE id = ?");
  $employee->execute([$employee_id]);
  $employee_data = $employee->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات السُلفة أو العامل: " . $e->getMessage() . "\n", FILE_APPEND);
  die("خطأ في جلب البيانات.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $amount = floatval($_POST['amount'] ?? 0);
  $notes = trim($_POST['notes'] ?? '');
  $date = normalize_input_datetime($_POST['date'] ?? '');
  $type = in_array($_POST['type'] ?? '', ['take', 'repay'], true) ? $_POST['type'] : 'take';
  $repay_method = ($type === 'repay' && ($_POST['repay_method'] ?? '') === 'salary') ? 'salary' : 'cash';
  $salary_deduction_date = null;
  if ($type === 'repay' && $repay_method === 'salary') {
    $salary_deduction_date = !empty($_POST['salary_deduction_date']) ? $_POST['salary_deduction_date'] : date('Y-m-d', strtotime($date));
  }

  try {
    if ($amount <= 0) {
      $error = "يرجى إدخال مبلغ صالح أكبر من 0.";
    } else {
      $stmt = $db->prepare("UPDATE employee_advances SET amount = ?, notes = ?, date = ?, type = ?, repay_method = ?, salary_deduction_date = ? WHERE id = ? AND employee_id = ?");
      $stmt->execute([$amount, $notes, $date, $type, $repay_method, $salary_deduction_date, $advance_id, $employee_id]);

      if ($type === 'repay') {
        if ($repay_method === 'salary') {
          // يتم الخصم من الراتب بدلاً من الخزينة اليومية
          deleteAdvanceCashEntry($db, 'employee_advances', $advance_id);
          syncAdvanceSalaryDeduction($db, $employee_id, $advance_id, $amount, $salary_deduction_date, $notes);
        } else {
          // تحتسب في المصاريف اليومية (الخزينة) نقداً
          deleteAdvanceSalaryDeduction($db, $advance_id);
          $label = 'رد سلفة (عامل): ';
          syncAdvanceCashEntry($db, 'employee_advances', $advance_id, 'in', $label . $employee_data['name'], $amount, $date);
        }
      } else {
        deleteAdvanceSalaryDeduction($db, $advance_id);
        $label = 'سُلفة للعامل: ';
        syncAdvanceCashEntry($db, 'employee_advances', $advance_id, 'out', $label . $employee_data['name'], $amount, $date);
      }

      header("Location: employee_advance_details.php?id=" . urlencode($employee_id));
      exit;
    }
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث السُلفة: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = "خطأ أثناء تحديث السُلفة: " . $e->getMessage();
  }
}
?>

<main class="settings-container">
  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fas fa-edit"></i> تعديل حركة سُلفة:
        <?php echo htmlspecialchars($employee_data['name']); ?></h1>
      <p class="page-subtitle">تعديل قيمة أو تاريخ أو بيان حركة السُلفة المسجلة في حساب العامل.</p>
    </div>
    <div class="top-actions">
      <a href="employee_advance_details.php?id=<?php echo urlencode($employee_id); ?>" class="btn btn-secondary">
        <i class="fas fa-arrow-right"></i> <span>رجوع لكشف حساب العامل</span>
      </a>
    </div>
  </div>

  <?php if (isset($error)): ?>
    <div class="alert alert-danger mb-4">
      <i class="fas fa-exclamation-circle"></i>
      <div><?php echo htmlspecialchars($error); ?></div>
    </div>
  <?php endif; ?>

  <div class="card" style="padding: var(--space-6);">
    <form method="POST">
      <div class="form-grid">
        <div class="form-group">
          <label for="advance_type" class="required"><i class="fas fa-exchange-alt"></i> نوع الحركة</label>
          <select name="type" id="advance_type" required onchange="toggleRepayOptions()">
            <option value="take" <?php echo $advance_data['type'] === 'take' ? 'selected' : ''; ?>>أخذ سلفة (زيادة المستحق
              على العامل)</option>
            <option value="repay" <?php echo $advance_data['type'] === 'repay' ? 'selected' : ''; ?>>رد سلفة (سداد وتقليل
              المستحق)</option>
          </select>
        </div>

        <div class="form-group">
          <label for="advance_amount" class="required"><i class="fas fa-pound-sign"></i> المبلغ (ج.م)</label>
          <input type="number" name="amount" id="advance_amount" step="0.01" min="0.01"
            value="<?php echo number_format($advance_data['amount'], 2, '.', ''); ?>" required>
        </div>

        <div class="form-group">
          <label for="advance_date" class="required"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</label>
          <input type="datetime-local" name="date" id="advance_date"
            value="<?php echo htmlspecialchars(date('Y-m-d\TH:i', strtotime($advance_data['date']))); ?>" required>
        </div>

        <!-- خيار طريقة رد السلفة -->
        <div id="repay_method_group" class="form-group" style="<?php echo ($advance_data['type'] === 'repay') ? '' : 'display: none;'; ?>">
          <label for="repay_method" class="required"><i class="fas fa-sliders-h"></i> طريقة معالجة رد السلفة</label>
          <select name="repay_method" id="repay_method" onchange="toggleSalaryDate()">
            <option value="cash" <?php echo (($advance_data['repay_method'] ?? 'cash') === 'cash') ? 'selected' : ''; ?>>حسابها في المصاريف اليومية / الخزينة (نقدي)</option>
            <option value="salary" <?php echo (($advance_data['repay_method'] ?? 'cash') === 'salary') ? 'selected' : ''; ?>>خصم من راتب العامل في يوم محدد</option>
          </select>
        </div>

        <!-- يوم الخصم من الراتب -->
        <div id="salary_deduction_date_group" class="form-group" style="<?php echo ($advance_data['type'] === 'repay' && ($advance_data['repay_method'] ?? 'cash') === 'salary') ? '' : 'display: none;'; ?>">
          <label for="salary_deduction_date" class="required"><i class="fas fa-calendar-check"></i> يوم الخصم من الراتب</label>
          <input type="date" name="salary_deduction_date" id="salary_deduction_date"
            value="<?php echo htmlspecialchars($advance_data['salary_deduction_date'] ?: substr($advance_data['date'], 0, 10)); ?>">
          <small style="color: var(--text-muted); font-size: 0.78rem; display: block; margin-top: 4px;">
            <i class="fas fa-info-circle"></i> سيتم خصم هذا المبلغ من مسير راتب العامل لتاريخ هذا اليوم، ولن يُحتسب كإيداع في الخزينة.
          </small>
        </div>

        <div class="form-group" style="grid-column: 1 / -1;">
          <label for="advance_notes"><i class="fas fa-comment-alt"></i> البيان والملاحظات</label>
          <textarea name="notes" id="advance_notes" rows="3"
            placeholder="ملاحظة أو سبب السلفة..."><?php echo htmlspecialchars($advance_data['notes']); ?></textarea>
        </div>
      </div>

      <div
        style="display: flex; gap: var(--space-3); border-top: 1px solid var(--border-color); padding-top: var(--space-5); margin-top: var(--space-4);">
        <button type="submit" class="btn btn-primary" style="padding: 10px 24px;">
          <i class="fas fa-save"></i> <span>حفظ التعديلات</span>
        </button>
        <a href="employee_advance_details.php?id=<?php echo urlencode($employee_id); ?>" class="btn btn-secondary"
          style="padding: 10px 24px;">
          <i class="fas fa-times"></i> <span>إلغاء</span>
        </a>
      </div>
    </form>
  </div>
</main>

<script>
function toggleRepayOptions() {
  const typeEl = document.getElementById('advance_type');
  const repayGroup = document.getElementById('repay_method_group');
  const salaryGroup = document.getElementById('salary_deduction_date_group');
  if (!typeEl || !repayGroup) return;

  if (typeEl.value === 'repay') {
    repayGroup.style.display = 'block';
    toggleSalaryDate();
  } else {
    repayGroup.style.display = 'none';
    if (salaryGroup) salaryGroup.style.display = 'none';
  }
}

function toggleSalaryDate() {
  const typeEl = document.getElementById('advance_type');
  const repayEl = document.getElementById('repay_method');
  const salaryGroup = document.getElementById('salary_deduction_date_group');
  if (!typeEl || !repayEl || !salaryGroup) return;

  if (typeEl.value === 'repay' && repayEl.value === 'salary') {
    salaryGroup.style.display = 'block';
  } else {
    salaryGroup.style.display = 'none';
  }
}
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>