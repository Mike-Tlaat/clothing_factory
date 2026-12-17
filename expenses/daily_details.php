<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

// دالة لإعادة ترقيم advance_number للمورد
function resequenceAdvanceNumbers($db, $supplier_id)
{
  try {
    $stmt = $db->prepare("
            SELECT id
            FROM supplier_child_advances
            WHERE supplier_id = ?
            ORDER BY date DESC, advance_number ASC
        ");
    $stmt->execute([$supplier_id]);
    $advances = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $number = 1;
    foreach ($advances as $advance) {
      $update = $db->prepare("UPDATE supplier_child_advances SET advance_number = ? WHERE id = ?");
      $update->execute([$number, $advance['id']]);
      $number++;
    }
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في إعادة ترقيم advance_number: " . $e->getMessage() . "\n", FILE_APPEND);
  }
}

$date = $_GET['date'] ?? '';
if (!$date) {
  header("Location: daily_expenses_index.php");
  exit;
}
$date = date('Y-m-d', strtotime($date));

$default_datetime_local = $date . 'T' . date('H:i');

// إضافة مصروف يدوي
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_expense'])) {
  $description = trim((string) ($_POST['description'] ?? ''));
  $amount = (float) ($_POST['amount'] ?? 0);
  $datetime = normalize_input_datetime($_POST['date'] ?? ($date . ' ' . date('H:i:s')));

  if ($description !== '' && $amount > 0) {
    try {
      $stmt = $db->prepare("INSERT INTO daily_expenses (description, amount, date) VALUES (?, ?, ?)");
      $stmt->execute([$description, $amount, $datetime]);
    } catch (PDOException $e) {
      file_put_contents(__DIR__ . '/../debug.log', "خطأ في إضافة مصروف يدوي: " . $e->getMessage() . "\n", FILE_APPEND);
    }
  }

  header("Location: daily_details.php?date=" . urlencode($date));
  exit;
}

// إضافة دخل يومي
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_income'])) {
  $amount = (float) ($_POST['income_amount'] ?? 0);
  $notes = trim((string) ($_POST['income_notes'] ?? ''));
  $datetime = normalize_input_datetime($_POST['income_date'] ?? ($date . ' ' . date('H:i:s')));

  if ($amount > 0) {
    try {
      $stmt = $db->prepare("INSERT INTO daily_income (amount, notes, date) VALUES (?, ?, ?)");
      $stmt->execute([$amount, $notes, $datetime]);
    } catch (PDOException $e) {
      file_put_contents(__DIR__ . '/../debug.log', "خطأ في إضافة دخل يومي: " . $e->getMessage() . "\n", FILE_APPEND);
    }
  }

  header("Location: daily_details.php?date=" . urlencode($date));
  exit;
}

// حذف الدخل اليومي (مع التعامل مع سحب المورد لو موجود)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_income_id'])) {
  $delete_id = (int) ($_POST['delete_income_id'] ?? 0);
  if ($delete_id) {
    try {
      $db->beginTransaction();

      $stmt = $db->prepare("SELECT amount, notes, date, source_table, source_id FROM daily_income WHERE id = ?");
      $stmt->execute([$delete_id]);
      $income = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($income) {
        if (!empty($income['source_table']) && !empty($income['source_id'])) {
          $sourceTable = $income['source_table'];
          $sourceId = (int) $income['source_id'];
          $allowedSourceTables = ['employee_advances', 'factory_cash_advances', 'supplier_child_advances'];
          if (in_array($sourceTable, $allowedSourceTables, true)) {
            $supplierId = null;
            if ($sourceTable === 'supplier_child_advances') {
              $supplierStmt = $db->prepare("SELECT supplier_id FROM supplier_child_advances WHERE id = ?");
              $supplierStmt->execute([$sourceId]);
              $supplierId = $supplierStmt->fetchColumn();
            }
            $db->prepare("DELETE FROM {$sourceTable} WHERE id = ?")->execute([$sourceId]);
            if ($supplierId) {
              resequenceAdvanceNumbers($db, $supplierId);
            }
          }
        } elseif (strpos((string) $income['notes'], 'رد سلفة (مصنعية):') === 0) {
          $factoryName = trim(substr((string) $income['notes'], strlen('رد سلفة (مصنعية):')));
          $factoryStmt = $db->prepare("SELECT id FROM factories WHERE TRIM(name) = ? LIMIT 1");
          $factoryStmt->execute([$factoryName]);
          $factoryId = $factoryStmt->fetchColumn();
          if ($factoryId) {
            $advanceStmt = $db->prepare("SELECT id FROM factory_cash_advances WHERE factory_id = ? AND amount = ? AND date = ? AND type = 'withdrawal' ORDER BY id DESC LIMIT 1");
            $advanceStmt->execute([$factoryId, $income['amount'], $income['date']]);
            $advanceId = $advanceStmt->fetchColumn();
            if ($advanceId) {
              $db->prepare("DELETE FROM factory_cash_advances WHERE id = ?")->execute([$advanceId]);
            }
          }
        } elseif (strpos((string) $income['notes'], 'رد سلفة (عامل):') === 0) {
          $employeeName = trim(substr((string) $income['notes'], strlen('رد سلفة (عامل):')));
          $employeeStmt = $db->prepare("SELECT id FROM employees WHERE TRIM(name) = ? LIMIT 1");
          $employeeStmt->execute([$employeeName]);
          $employeeId = $employeeStmt->fetchColumn();
          if ($employeeId) {
            $advanceStmt = $db->prepare("SELECT id FROM employee_advances WHERE employee_id = ? AND amount = ? AND date = ? AND type = 'repay' ORDER BY id DESC LIMIT 1");
            $advanceStmt->execute([$employeeId, $income['amount'], $income['date']]);
            $advanceId = $advanceStmt->fetchColumn();
            if ($advanceId) {
              $db->prepare("DELETE FROM employee_advances WHERE id = ?")->execute([$advanceId]);
            }
          }
        } elseif (strpos((string) $income['notes'], 'سحب من المورد:') === 0) {
          $supplier_name = trim(str_replace('سحب من المورد:', '', (string) $income['notes']));
          $stmt = $db->prepare("SELECT id FROM suppliers WHERE name = ?");
          $stmt->execute([$supplier_name]);
          $supplier = $stmt->fetch(PDO::FETCH_ASSOC);

          if ($supplier) {
            $supplier_id = (int) $supplier['id'];
            $stmt = $db->prepare(
              "DELETE FROM supplier_child_advances
                             WHERE supplier_id = ? AND amount = ? AND date = ? AND type = 'withdrawal'"
            );
            $stmt->execute([$supplier_id, $income['amount'], $income['date']]);
            resequenceAdvanceNumbers($db, $supplier_id);
          }
        }

        $stmt = $db->prepare("DELETE FROM daily_income WHERE id = ?");
        $stmt->execute([$delete_id]);
      }

      $db->commit();
    } catch (PDOException $e) {
      $db->rollBack();
      file_put_contents(__DIR__ . '/../debug.log', "خطأ في حذف الدخل اليومي: " . $e->getMessage() . "\n", FILE_APPEND);
    }
  }

  header("Location: daily_details.php?date=" . urlencode($date));
  exit;
}

// حذف المصروف إذا تم إرسال POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_expense_id'])) {
  $delete_id = $_POST['delete_expense_id'];
  try {
    $db->beginTransaction();

    $stmt = $db->prepare("SELECT description, amount, date, source_table, source_id FROM daily_expenses WHERE id = ?");
    $stmt->execute([$delete_id]);
    $expense = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($expense && !empty($expense['source_table']) && !empty($expense['source_id'])) {
      $sourceTable = $expense['source_table'];
      $sourceId = (int) $expense['source_id'];
      $allowedSourceTables = ['employee_advances', 'factory_cash_advances', 'supplier_child_advances'];
      if (in_array($sourceTable, $allowedSourceTables, true)) {
        $supplierId = null;
        if ($sourceTable === 'supplier_child_advances') {
          $supplierStmt = $db->prepare("SELECT supplier_id FROM supplier_child_advances WHERE id = ?");
          $supplierStmt->execute([$sourceId]);
          $supplierId = $supplierStmt->fetchColumn();
        }
        $db->prepare("DELETE FROM {$sourceTable} WHERE id = ?")->execute([$sourceId]);
        if ($supplierId) {
          resequenceAdvanceNumbers($db, $supplierId);
        }
      }
    } elseif ($expense) {
      $description = (string) ($expense['description'] ?? '');
      if (strpos($description, 'سُلفة للمصنعية:') === 0) {
        $factoryName = trim(substr($description, strlen('سُلفة للمصنعية:')));
        $factoryStmt = $db->prepare("SELECT id FROM factories WHERE TRIM(name) = ? LIMIT 1");
        $factoryStmt->execute([$factoryName]);
        $factoryId = $factoryStmt->fetchColumn();
        if ($factoryId) {
          $advanceStmt = $db->prepare("SELECT id FROM factory_cash_advances WHERE factory_id = ? AND amount = ? AND date = ? AND type = 'deposit' ORDER BY id DESC LIMIT 1");
          $advanceStmt->execute([$factoryId, $expense['amount'], $expense['date']]);
          $advanceId = $advanceStmt->fetchColumn();
          if ($advanceId) {
            $db->prepare("DELETE FROM factory_cash_advances WHERE id = ?")->execute([$advanceId]);
          }
        }
      } elseif (strpos($description, 'سُلفة للعامل:') === 0) {
        $employeeName = trim(substr($description, strlen('سُلفة للعامل:')));
        $employeeStmt = $db->prepare("SELECT id FROM employees WHERE TRIM(name) = ? LIMIT 1");
        $employeeStmt->execute([$employeeName]);
        $employeeId = $employeeStmt->fetchColumn();
        if ($employeeId) {
          $advanceStmt = $db->prepare("SELECT id FROM employee_advances WHERE employee_id = ? AND amount = ? AND date = ? AND type = 'take' ORDER BY id DESC LIMIT 1");
          $advanceStmt->execute([$employeeId, $expense['amount'], $expense['date']]);
          $advanceId = $advanceStmt->fetchColumn();
          if ($advanceId) {
            $db->prepare("DELETE FROM employee_advances WHERE id = ?")->execute([$advanceId]);
          }
        }
      } elseif (strpos($description, 'سُلفة للمورد:') === 0) {
        $supplierName = trim(substr($description, strlen('سُلفة للمورد:')));
        $supplierStmt = $db->prepare("SELECT id FROM suppliers WHERE TRIM(name) = ? LIMIT 1");
        $supplierStmt->execute([$supplierName]);
        $supplierId = $supplierStmt->fetchColumn();
        if ($supplierId) {
          $advanceStmt = $db->prepare("SELECT id FROM supplier_child_advances WHERE supplier_id = ? AND amount = ? AND date = ? AND type = 'deposit' ORDER BY id DESC LIMIT 1");
          $advanceStmt->execute([$supplierId, $expense['amount'], $expense['date']]);
          $advanceId = $advanceStmt->fetchColumn();
          if ($advanceId) {
            $db->prepare("DELETE FROM supplier_child_advances WHERE id = ?")->execute([$advanceId]);
          }
          resequenceAdvanceNumbers($db, $supplierId);
        }
      }
    }

    $stmt = $db->prepare("DELETE FROM daily_expenses WHERE id = ?");
    $stmt->execute([$delete_id]);
    $db->commit();
    file_put_contents(__DIR__ . '/../debug.log', "تم حذف المصروف رقم $delete_id\n", FILE_APPEND);
  } catch (PDOException $e) {
    if ($db->inTransaction()) {
      $db->rollBack();
    }
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في الحذف: " . $e->getMessage() . "\n", FILE_APPEND);
  }

  // إعادة تحميل الصفحة
  header("Location: daily_details.php?date=" . urlencode($date));
  exit;
}

// عرض المصروفات اليومية (الخزينة)
try {
  $daily_expenses_stmt = $db->prepare("
        SELECT de.id, de.description, de.amount, de.date,
                COALESCE(e.name, d.name, 'عامل محذوف') as employee_name
        FROM daily_expenses de
        LEFT JOIN employee_advances ea ON de.amount = ea.amount AND de.date = ea.date AND de.description LIKE 'سُلفة للعامل:%'
        LEFT JOIN employees e ON ea.employee_id = e.id AND e.is_deleted = 0
        LEFT JOIN deleted_employees d ON ea.employee_id = d.id
        WHERE DATE(de.date) = ? AND de.description NOT LIKE 'مصاريف الكاش:%'
        ORDER BY de.id DESC
    ");
  $daily_expenses_stmt->execute([$date]);
  $daily_expenses = $daily_expenses_stmt->fetchAll(PDO::FETCH_ASSOC);

  $daily_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE DATE(date) = ? AND description NOT LIKE 'مصاريف الكاش:%'");
  $daily_total_stmt->execute([$date]);
  $daily_total = (float)($daily_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

  // مصاريف الكاش (المحفظة) - مفصولة ولا تخصم من الخزينة
  $cash_expenses_stmt = $db->prepare("SELECT id, description, amount, date FROM daily_expenses WHERE DATE(date) = ? AND description LIKE 'مصاريف الكاش:%' ORDER BY id DESC");
  $cash_expenses_stmt->execute([$date]);
  $cash_expenses = $cash_expenses_stmt->fetchAll(PDO::FETCH_ASSOC);

  $cash_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE DATE(date) = ? AND description LIKE 'مصاريف الكاش:%'");
  $cash_total_stmt->execute([$date]);
  $cash_total = (float)($cash_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب المصروفات اليومية: " . $e->getMessage() . "\n", FILE_APPEND);
}

// الدخل اليومي
try {
  $daily_income_stmt = $db->prepare("SELECT id, amount, notes, date FROM daily_income WHERE DATE(date) = ? ORDER BY id DESC");
  $daily_income_stmt->execute([$date]);
  $daily_income = $daily_income_stmt->fetchAll(PDO::FETCH_ASSOC);

  $daily_income_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_income WHERE DATE(date) = ?");
  $daily_income_total_stmt->execute([$date]);
  $daily_income_total = (float)($daily_income_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب الدخل اليومي: " . $e->getMessage() . "\n", FILE_APPEND);
}

// حساب الباقي في الخزينة (الدخل - مصروفات الخزينة الفعلية فقط)
$remaining_balance = $daily_income_total - $daily_total;

$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();
?>

<main>
  <div class="page-header-block">
    <?php if (!empty($factory_logo)): ?>
      <img src="<?php echo htmlspecialchars($factory_logo); ?>" class="print-logo" alt="شعار المصنع">
    <?php endif; ?>
    <h3 class="factory-title"><i class="fas fa-industry no-print"></i>
      <?php echo nl2br(htmlspecialchars($factory_name)); ?></h3>
    <h1 class="page-main-title"><i class="fas fa-list no-print"></i> كشف تفاصيل حركة يوم
      (<?php echo htmlspecialchars($date); ?>)</h1>
  </div>

  <div class="no-print top-actions">
    <a class="btn btn-secondary" href="summary_expenses.php"><i class="fas fa-arrow-right"></i> الإجماليات والتقارير</a>
    <a class="btn btn-primary" href="daily_expenses_index.php"><i class="fas fa-wallet"></i> شاشة المصروفات والسُلف</a>
    <a class="btn btn-edit" href="add_daily_income.php"><i class="fas fa-plus"></i> إضافة دخل منفصل</a>
  </div>

  <div class="ui-card no-print">
    <h2><i class="fas fa-plus-circle"></i> إضافة حركة سريعة (مصروف / دخل) لهذا اليوم</h2>
    <div class="add-grid">
      <form method="post" class="sub-panel expense-panel">
        <h3><i class="fas fa-minus-circle" style="color:var(--danger-color)"></i> تسجيل مصروف جديد</h3>

        <div class="form-group">
          <label>بيان المصروف (الوصف)</label>
          <input name="description" type="text" placeholder="مثال: شراء قطع غيار، صيانة..." required>
        </div>

        <div class="form-group">
          <label>المبلغ (جنيه)</label>
          <input name="amount" type="number" step="0.01" min="0" placeholder="0.00" required>
        </div>

        <div class="form-group">
          <label>التاريخ والوقت</label>
          <input name="date" type="datetime-local" value="<?php echo htmlspecialchars($default_datetime_local); ?>"
            required>
        </div>

        <div style="text-align:center; margin-top:15px;">
          <button class="btn btn-danger" type="submit" name="add_expense" style="width:100%"><i class="fas fa-save"></i>
            حفظ المصروف</button>
        </div>
      </form>

      <form method="post" class="sub-panel income-panel">
        <h3><i class="fas fa-plus-circle" style="color:var(--success-color)"></i> تسجيل دخل جديد</h3>

        <div class="form-group">
          <label>المبلغ المستلم (جنيه)</label>
          <input name="income_amount" type="number" step="0.01" min="0" placeholder="0.00" required>
        </div>

        <div class="form-group">
          <label>ملاحظات الدخل</label>
          <input name="income_notes" type="text" placeholder="مثال: توريد إنتاج، دفعة من...">
        </div>

        <div class="form-group">
          <label>التاريخ والوقت</label>
          <input name="income_date" type="datetime-local"
            value="<?php echo htmlspecialchars($default_datetime_local); ?>" required>
        </div>

        <div style="text-align:center; margin-top:15px;">
          <button class="btn btn-edit" type="submit" name="add_income" style="width:100%"><i class="fas fa-save"></i>
            حفظ الدخل</button>
        </div>
      </form>
    </div>
  </div>

  <div class="ui-card">
    <h2><i class="fas fa-money-bill-wave" style="color: var(--danger-color)"></i> سجل مصروفات اليوم</h2>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>بيان المنصرف</th>
            <th>القيمة الماليّة</th>
            <th>التاريخ والوقت</th>
            <th class="no-print">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($daily_expenses): ?>
            <?php foreach ($daily_expenses as $expense): ?>
              <tr>
                <td style="text-align:right;">
                  <?php
                  if (strpos($expense['description'], 'سُلفة للعامل') === 0) {
                    echo '<strong><i class="fas fa-user" style="color:#718096;font-size:0.85rem"></i> سُلفة للعامل:</strong> ' . htmlspecialchars($expense['employee_name']);
                  } else {
                    echo htmlspecialchars($expense['description']);
                  }
                  ?>
                </td>
                <td style="color:var(--danger-color); font-weight:600;"><?php echo number_format($expense['amount'], 2); ?>
                  ج.م</td>
                <td style="color:#718096; font-size:0.9rem;">
                  <?php echo htmlspecialchars(format_datetime_display($expense['date'])); ?>
                </td>
                <td class="actions-cell no-print">
                  <a href="edit_expense.php?id=<?php echo $expense['id']; ?>&return_to=<?php echo urlencode('daily_details.php?date=' . $date); ?>"
                    class="btn btn-primary btn-sm"><i class="fas fa-edit"></i> تعديل</a>
                  <form method="post" onsubmit="return confirm('هل أنت متأكد من حذف هذا السجل نهائياً؟');"
                    class="inline-delete">
                    <input type="hidden" name="delete_expense_id" value="<?php echo $expense['id']; ?>">
                    <button type="submit" class="btn btn-delete btn-sm"><i class="fas fa-trash"></i> حذف</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="4" style="color:#a0aec0; padding:20px;">لا توجد مصروفات مسجلة لهذا اليوم.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="ui-card">
    <h2><i class="fas fa-hand-holding-usd" style="color: var(--success-color)"></i> سجل واردات الدخل اليومي</h2>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>المبلغ المورد</th>
            <th>ملاحظات وتفاصيل</th>
            <th>التاريخ والوقت</th>
            <th class="no-print">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($daily_income)): ?>
            <?php foreach ($daily_income as $income): ?>
              <tr>
                <td style="color:var(--success-color); font-weight:600;">
                  <?php echo number_format((float) $income['amount'], 2); ?> ج.م
                </td>
                <td style="text-align:right; font-size:0.95rem;">
                  <?php echo htmlspecialchars((string) ($income['notes'] ?? '-')); ?>
                </td>
                <td style="color:#718096; font-size:0.9rem;">
                  <?php echo htmlspecialchars(format_datetime_display($income['date'])); ?>
                </td>
                <td class="actions-cell no-print">
                  <a href="edit_daily_income.php?id=<?php echo (int) $income['id']; ?>&return_to=<?php echo urlencode('daily_details.php?date=' . $date); ?>"
                    class="btn btn-primary btn-sm"><i class="fas fa-edit"></i> تعديل</a>
                  <form method="post" onsubmit="return confirm('هل أنت متأكد من حذف هذا السجل نهائياً؟');"
                    class="inline-delete">
                    <input type="hidden" name="delete_income_id" value="<?php echo (int) $income['id']; ?>">
                    <button type="submit" class="btn btn-delete btn-sm"><i class="fas fa-trash"></i> حذف</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="4" style="color:#a0aec0; padding:20px;">لا توجد حركات دخل مسجلة لهذا اليوم.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="ui-card">
    <h2><i class="fas fa-wallet" style="color: #f59e0b"></i> بيان مصاريف الكاش (المحفظة - للعلم والإحصاء فقط)</h2>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>البند / البيان</th>
            <th>المبلغ</th>
            <th>التاريخ والوقت</th>
            <th class="no-print">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($cash_expenses)): ?>
            <?php foreach ($cash_expenses as $cash): ?>
              <tr>
                <td style="text-align:right; font-weight:600;">
                  <?php echo htmlspecialchars(str_replace('مصاريف الكاش:', '', $cash['description'])); ?>
                </td>
                <td style="color:var(--danger-color); font-weight:600;"><?php echo number_format($cash['amount'], 2); ?> ج.م</td>
                <td style="color:#718096; font-size:0.9rem;">
                  <?php echo htmlspecialchars(format_datetime_display($cash['date'])); ?>
                </td>
                <td class="actions-cell no-print">
                  <a href="edit_expense.php?id=<?php echo $cash['id']; ?>&return_to=<?php echo urlencode('daily_details.php?date=' . $date); ?>"
                    class="btn btn-primary btn-sm"><i class="fas fa-edit"></i> تعديل</a>
                  <form method="post" onsubmit="return confirm('هل أنت متأكد من حذف هذا المصروف الكاش؟ سيتم حذف السُلفة المرتبطة إن وجدت.');"
                    class="inline-delete">
                    <input type="hidden" name="delete_expense_id" value="<?php echo $cash['id']; ?>">
                    <button type="submit" class="btn btn-delete btn-sm"><i class="fas fa-trash"></i> حذف</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="4" style="color:#a0aec0; padding:20px;">لا توجد مصاريف كاش مسجلة لهذا اليوم.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="stats-summary-grid">
    <div class="stat-box expense">
      <span class="box-label"><i class="fas fa-arrow-down"></i> إجمالي مصروفات اليوم (الخزينة)</span>
      <span class="box-value"><?php echo number_format($daily_total, 2); ?> ج.م</span>
    </div>
    <div class="stat-box" style="border-top: 3px solid #f59e0b; background: rgba(245, 158, 11, 0.05);">
      <span class="box-label" style="color: #d97706;"><i class="fas fa-wallet"></i> مصاريف الكاش (المحفظة - للعلم)</span>
      <span class="box-value" style="color: #d97706;"><?php echo number_format($cash_total, 2); ?> ج.م</span>
    </div>
    <div class="stat-box income">
      <span class="box-label"><i class="fas fa-arrow-up"></i> إجمالي دخل اليوم</span>
      <span class="box-value"><?php echo number_format($daily_income_total, 2); ?> ج.م</span>
    </div>
    <div class="stat-box balance">
      <span class="box-label"><i class="fas fa-scale-balanced"></i> الباقي (صافي الخزينة)</span>
      <span class="box-value"
        style="color: <?php echo $remaining_balance >= 0 ? 'var(--info-color)' : 'var(--danger-color)'; ?>;">
        <?php echo number_format($remaining_balance, 2); ?> ج.م
      </span>
    </div>
  </div>

  <div class="no-print buttons">
    <a href="daily_expenses_print.php?date=<?php echo htmlspecialchars($date); ?>" class="btn btn-edit"
      style="padding: 12px 30px;"><i class="fas fa-print"></i> طباعة الكشف</a>
    <a href="daily_expenses_index.php" class="btn btn-secondary" style="padding: 12px 30px;"><i
        class="fas fa-arrow-left"></i> إغلاق ورجوع</a>
  </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>