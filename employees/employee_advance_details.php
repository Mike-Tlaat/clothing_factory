<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$employee_id = $_GET['id'] ?? '';
if (!$employee_id) {
  header('Location: employee_advances.php');
  exit;
}

try {
  $employee = $db->prepare("SELECT name FROM employees WHERE id = ?");
  $employee->execute([$employee_id]);
  $employee_data = $employee->fetch(PDO::FETCH_ASSOC);
  if (!$employee_data) {
    header('Location: employee_advances.php');
    exit;
  }
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات العامل: " . $e->getMessage() . "\n", FILE_APPEND);
  die("خطأ في جلب بيانات العامل.");
}

// الرصيد الحالي المستحق على العامل = إجمالي (أخذ) - إجمالي (رد)
function getEmployeeAdvanceBalance(PDO $db, $employee_id, $exclude_id = null)
{
  $sql = "SELECT COALESCE(SUM(CASE WHEN type = 'repay' THEN -amount ELSE amount END), 0) FROM employee_advances WHERE employee_id = ?";
  $params = [$employee_id];
  if ($exclude_id !== null) {
    $sql .= " AND id != ?";
    $params[] = $exclude_id;
  }
  $stmt = $db->prepare($sql);
  $stmt->execute($params);
  return (float) $stmt->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_advance'])) {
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
      $stmt = $db->prepare("INSERT INTO employee_advances (employee_id, amount, notes, date, type, repay_method, salary_deduction_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
      $stmt->execute([$employee_id, $amount, $notes, $date, $type, $repay_method, $salary_deduction_date]);
      $new_id = $db->lastInsertId();

      if ($type === 'repay') {
        if ($repay_method === 'salary') {
          // يتم الخصم من مسير الراتب في اليوم المحدد بدلاً من إدخالها الخزينة اليومية
          deleteAdvanceCashEntry($db, 'employee_advances', $new_id);
          syncAdvanceSalaryDeduction($db, $employee_id, $new_id, $amount, $salary_deduction_date, $notes);
        } else {
          // تحتسب في المصاريف اليومية (الخزينة) كدخل نقدي كما هو معتاد
          deleteAdvanceSalaryDeduction($db, $new_id);
          $label = 'رد سلفة (عامل): ';
          syncAdvanceCashEntry($db, 'employee_advances', $new_id, 'in', $label . $employee_data['name'], $amount, $date);
        }
      } else {
        deleteAdvanceSalaryDeduction($db, $new_id);
        $label = 'سُلفة للعامل: ';
        syncAdvanceCashEntry($db, 'employee_advances', $new_id, 'out', $label . $employee_data['name'], $amount, $date);
      }

      header("Location: employee_advance_details.php?id=" . urlencode($employee_id));
      exit;
    }
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في إضافة السُلفة: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = "خطأ أثناء إضافة السُلفة: " . $e->getMessage();
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
  try {
    $stmt = $db->prepare("DELETE FROM employee_advances WHERE id = ? AND employee_id = ?");
    $stmt->execute([$_POST['delete_id'], $employee_id]);
    deleteAdvanceCashEntry($db, 'employee_advances', $_POST['delete_id']);
    deleteAdvanceSalaryDeduction($db, $_POST['delete_id']);
    header("Location: employee_advance_details.php?id=" . urlencode($employee_id));
    exit;
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في حذف السُلفة: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = "خطأ أثناء حذف السُلفة: " . $e->getMessage();
  }
}

try {
  // نجلب الحركات زمنيًا تصاعديًا لحساب الرصيد بعد كل حركة، ثم نعرضها الأحدث أولًا
  $advances = $db->prepare("SELECT * FROM employee_advances WHERE employee_id = ? ORDER BY date ASC, id ASC");
  $advances->execute([$employee_id]);
  $chronological = $advances->fetchAll(PDO::FETCH_ASSOC);

  $running = 0;
  foreach ($chronological as &$row) {
    $row['type'] = in_array($row['type'] ?? null, ['take', 'repay'], true) ? $row['type'] : 'take';
    $running += ($row['type'] === 'repay') ? -$row['amount'] : $row['amount'];
    $row['balance_after'] = $running;
  }
  unset($row);
  $current_balance = $running;
  $advances_data = array_reverse($chronological);
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات السُلف: " . $e->getMessage() . "\n", FILE_APPEND);
  $error = "خطأ في جلب بيانات السُلف.";
  $current_balance = 0;
  $advances_data = [];
}
?>

<main class="settings-container">
  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fas fa-hand-holding-usd"></i> كشف حساب وسُلف العامل:
        <?php echo htmlspecialchars($employee_data['name']); ?>
      </h1>
      <p class="page-subtitle">متابعة الأرصدة المستحقة وتسجيل عمليات أخذ ورد السُلف والتسويات المالية.</p>
    </div>
    <div class="top-actions">
      <a href="employees_edit.php?id=<?php echo urlencode($employee_id); ?>" class="btn btn-secondary">
        <i class="fas fa-user-edit"></i> <span>ملف العامل</span>
      </a>
      <a href="employee_advances.php" class="btn btn-secondary">
        <i class="fas fa-arrow-right"></i> <span>رجوع لسُلف العاملين</span>
      </a>
    </div>
  </div>

  <?php if (isset($error)): ?>
    <div class="alert alert-danger mb-4">
      <i class="fas fa-exclamation-circle"></i>
      <div><?php echo htmlspecialchars($error); ?></div>
    </div>
  <?php endif; ?>

  <!-- Summary KPI Balance Cards -->
  <div class="stats-grid mb-5">
    <div class="stat-card <?php echo $current_balance > 0 ? 'expenses' : 'income'; ?>">
      <div class="stat-icon <?php echo $current_balance > 0 ? 'danger' : 'success'; ?>">
        <i class="fas <?php echo $current_balance > 0 ? 'fa-balance-scale' : 'fa-check-circle'; ?>"></i>
      </div>
      <div class="info">
        <p>
          <?php echo $current_balance > 0 ? 'المبلغ الذي على العامل' : ($current_balance < 0 ? 'المبلغ الذي لنا عند العامل' : 'الحساب خالص'); ?>
        </p>
        <h3 style="color: <?php echo $current_balance > 0 ? 'var(--danger)' : 'var(--success)'; ?>;">
          <?php echo number_format($current_balance, 2); ?> <span
            style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">ج.م</span>
        </h3>
      </div>
    </div>

    <div class="stat-card">
      <div class="stat-icon info">
        <i class="fas fa-history"></i>
      </div>
      <div class="info">
        <p>إجمالي الحركات المسجلة</p>
        <h3><?php echo count($advances_data); ?> <span
            style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">حركة</span></h3>
      </div>
    </div>
  </div>

  <!-- New Advance Transaction Form Card -->
  <div class="card mb-5" style="padding: var(--space-5);">
    <div
      style="font-size: var(--font-size-md); font-weight: 700; color: var(--text-primary); border-bottom: 2px solid var(--border-color); padding-bottom: var(--space-2); margin-bottom: var(--space-4);">
      <i class="fas fa-plus-circle" style="color: var(--primary);"></i>
      <span>تسجيل حركة سلفة جديدة</span>
    </div>

    <form method="POST" id="advance-form" class="advance-ledger-form"
      data-max-balance="<?php echo htmlspecialchars($current_balance); ?>" data-repay-value="repay">
      <input type="hidden" name="add_advance" value="1">
      <div class="form-grid">
        <div class="form-group">
          <label for="advance_type" class="required"><i class="fas fa-exchange-alt"></i> نوع الحركة</label>
          <select name="type" id="advance_type" required onchange="toggleRepayOptions()">
            <option value="take">أخذ سلفة (زيادة الرصيد المستحق)</option>
            <option value="repay">رد سلفة (تقليل الرصيد المستحق)</option>
          </select>
        </div>

        <div class="form-group">
          <label for="advance_amount" class="required"><i class="fas fa-pound-sign"></i> المبلغ (ج.م)</label>
          <input type="number" name="amount" id="advance_amount" step="0.01" min="0.01" required
            placeholder="مثال: 500">
        </div>

        <div class="form-group">
          <label for="advance_date" class="required"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</label>
          <input type="datetime-local" name="date" id="advance_date" value="<?php echo date('Y-m-d\TH:i'); ?>" required>
        </div>

        <!-- خيار معالجة رد السلفة (يظهر فقط عند اختيار رد سلفة) -->
        <div id="repay_method_group" class="form-group" style="display: none;">
          <label for="repay_method" class="required"><i class="fas fa-sliders-h"></i> طريقة معالجة رد السلفة</label>
          <select name="repay_method" id="repay_method" onchange="toggleSalaryDate()">
            <option value="cash">حسابها في المصاريف اليومية / الخزينة (نقدي)</option>
            <option value="salary">خصم من راتب العامل في يوم محدد</option>
          </select>
        </div>

        <!-- تاريخ الخصم من الراتب (يظهر عند اختيار خصم من الراتب) -->
        <div id="salary_deduction_date_group" class="form-group" style="display: none;">
          <label for="salary_deduction_date" class="required"><i class="fas fa-calendar-check"></i> يوم الخصم من الراتب</label>
          <input type="date" name="salary_deduction_date" id="salary_deduction_date" value="<?php echo date('Y-m-d'); ?>">
          <small style="color: var(--text-muted); font-size: 0.78rem; display: block; margin-top: 4px;">
            <i class="fas fa-info-circle"></i> سيتم خصم هذا المبلغ من مسير راتب العامل لتاريخ هذا اليوم، ولن يُحتسب كإيداع في الخزينة.
          </small>
        </div>

        <div class="form-group" style="grid-column: 1 / -1;">
          <label for="advance_notes"><i class="fas fa-comment-alt"></i> البيان والملاحظات</label>
          <textarea name="notes" id="advance_notes" rows="2" placeholder="ملاحظة أو سبب السلفة..."></textarea>
        </div>
      </div>

      <div style="margin-top: var(--space-4); display: flex; justify-content: flex-end;">
        <button type="submit" class="btn btn-primary" style="padding: 9px 22px;">
          <i class="fas fa-save"></i> <span>تسجيل الحركة الآن</span>
        </button>
      </div>
    </form>
  </div>

  <!-- Advances History Table Card -->
  <div class="card table-card" style="padding: 0; overflow: hidden;">
    <div
      style="padding: var(--space-4); background-color: var(--bg-surface); border-bottom: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between;">
      <div style="font-weight: 700; color: var(--text-primary); font-size: var(--font-size-base);">
        <i class="fas fa-list-alt" style="color: var(--primary);"></i> سجل حركات السلف (الأحدث أولاً)
      </div>
      <span style="font-size: var(--font-size-xs); color: var(--text-muted); font-weight: 600;">الرصيد يُحسب تراكمياً
        بعد كل حركة</span>
    </div>
    <div class="table-wrap">
      <table class="table-striped">
        <thead>
          <tr>
            <th style="width: 60px;"><i class="fas fa-list-ol"></i> #</th>
            <th style="width: 150px;"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</th>
            <th style="width: 170px;"><i class="fas fa-exchange-alt"></i> نوع الحركة</th>
            <th style="width: 130px;"><i class="fas fa-pound-sign"></i> المبلغ</th>
            <th style="width: 160px;"><i class="fas fa-balance-scale"></i> الرصيد بعد الحركة</th>
            <th><i class="fas fa-comment-alt"></i> البيان / الملاحظات</th>
            <th style="width: 150px;"><i class="fas fa-cogs"></i> الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($advances_data)): ?>
            <?php foreach ($advances_data as $index => $advance): ?>
              <tr>
                <td><?php echo $index + 1; ?></td>
                <td><span
                    style="font-family: var(--font-family-mono); font-size: 0.88rem;"><?php echo htmlspecialchars(format_datetime_display($advance['date'])); ?></span>
                </td>
                <td>
                  <?php if (($advance['type'] ?? 'take') === 'repay'): ?>
                    <?php if (($advance['repay_method'] ?? 'cash') === 'salary'): ?>
                      <span class="badge badge-warning" style="display: inline-flex; align-items: center; gap: 4px;">
                        <i class="fas fa-file-invoice-dollar"></i> رد سلفة (خصم راتب)
                      </span>
                      <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 3px;">
                        يوم الخصم: <?php echo htmlspecialchars($advance['salary_deduction_date'] ?: substr($advance['date'], 0, 10)); ?>
                      </div>
                    <?php else: ?>
                      <span class="badge badge-repay" style="display: inline-flex; align-items: center; gap: 4px;">
                        <i class="fas fa-cash-register"></i> رد سلفة (نقدي / مصاريف)
                      </span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="badge badge-take"><i class="fas fa-arrow-up"></i> أخذ سلفة</span>
                  <?php endif; ?>
                </td>
                <td style="font-weight: 700;"><?php echo number_format($advance['amount'], 2); ?> ج.م</td>
                <td
                  style="font-weight: 800; color: <?php echo $advance['balance_after'] > 0 ? 'var(--danger)' : 'var(--text-primary)'; ?>;">
                  <?php echo number_format($advance['balance_after'], 2); ?> ج.م
                </td>
                <td style="text-align: right;"><?php echo htmlspecialchars($advance['notes'] ?: '-'); ?></td>
                <td class="actions-cell">
                  <div style="display: inline-flex; gap: 6px; align-items: center; justify-content: center;">
                    <a href="employee_advance_edit.php?id=<?php echo urlencode($advance['id']); ?>&employee_id=<?php echo urlencode($employee_id); ?>"
                      class="btn btn-sm btn-primary" title="تعديل">
                      <i class="fas fa-edit"></i> <span>تعديل</span>
                    </a>
                    <form method="POST" style="display:inline; margin: 0;">
                      <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($advance['id']); ?>">
                      <button type="submit" class="btn btn-sm btn-danger"
                        onclick="return confirm('هل أنت متأكد من حذف هذه الحركة؟');" title="حذف">
                        <i class="fas fa-trash"></i>
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="7" style="padding: var(--space-6); color: var(--text-muted);">
                <i class="fas fa-receipt"
                  style="font-size: 2rem; margin-bottom: var(--space-2); display: block; opacity: 0.5;"></i>
                لا توجد حركات سُلف مسجلة لهذا العامل حتى الآن.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div
      style="padding: var(--space-3) var(--space-4); background-color: var(--bg-subtle); border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; font-size: var(--font-size-sm); color: var(--text-muted);">
      <div><i class="fas fa-wallet"></i> الرصيد الصافي المتبقي: <?php echo number_format($current_balance, 2); ?> ج.م
      </div>
      <div>Sara Tex ERP</div>
    </div>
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

document.addEventListener('DOMContentLoaded', function () {
  toggleRepayOptions();
});
</script>
<script src="<?php echo $ASSET_BASE; ?>js/advances_ledger.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>