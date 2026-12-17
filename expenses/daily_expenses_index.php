<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$current_date = date('Y-m-d\TH:i');

// جلب العمال، المصانع، والموردين لنموذج السُلف
try {
  $employees = $db->query("SELECT id, name FROM employees WHERE is_deleted = 0 ORDER BY CAST(id AS UNSIGNED) ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
  $factories = $db->query("SELECT id, name FROM factories ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
  $suppliers = $db->query("SELECT id, name FROM suppliers ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
  file_put_contents(__DIR__ . '/../debug.log', "تم جلب بيانات العمال والمصانع والموردين بنجاح\n", FILE_APPEND);
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في جلب بيانات العمال/المصانع/الموردين: " . $e->getMessage() . "\n", FILE_APPEND);
}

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
    file_put_contents(__DIR__ . '/../debug.log', "تم إعادة ترقيم advance_number للمورد $supplier_id\n", FILE_APPEND);
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في إعادة ترقيم advance_number: " . $e->getMessage() . "\n", FILE_APPEND);
  }
}

// إضافة مصروف
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_expense'])) {
  $description = $_POST['description'] ?? '';
  $amount = $_POST['amount'] ?? 0;
  $date = normalize_input_datetime($_POST['date'] ?? '');

  if ($description && $amount > 0) {
    try {
      $stmt = $db->prepare("INSERT INTO daily_expenses (description, amount, date) VALUES (?, ?, ?)");
      $stmt->execute([$description, $amount, $date]);
      file_put_contents(__DIR__ . '/../debug.log', "تم إضافة مصروف: $description, المبلغ: $amount, التاريخ: $date\n", FILE_APPEND);
    } catch (PDOException $e) {
      file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في إضافة مصروف: " . $e->getMessage() . "\n", FILE_APPEND);
    }
  }

  header("Location: daily_expenses_index.php");
  exit;
}

// إضافة سُلفة (لعامل، مصنعية، أو مورد)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_advance'])) {
  $type = $_POST['advance_type'] ?? '';
  $employee_id = $_POST['employee_id'] ?? '';
  $factory_id = $_POST['factory_id'] ?? '';
  $supplier_id = $_POST['supplier_id'] ?? '';
  $amount = $_POST['amount'] ?? 0;
  $notes = $_POST['notes'] ?? '';
  $date = normalize_input_datetime($_POST['date'] ?? '');

  if ($amount > 0 && ($type === 'employee' || $type === 'factory' || $type === 'supplier')) {
    $description = '';
    try {
      if ($type === 'employee' && $employee_id) {
        $stmt = $db->prepare("SELECT name FROM employees WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$employee_id]);
        $employee = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($employee) {
          $advance_type_employee = in_array($_POST['advance_type_employee'] ?? '', ['take', 'repay'], true) ? $_POST['advance_type_employee'] : 'take';
          $employee_repay_method = ($advance_type_employee === 'repay' && ($_POST['employee_repay_method'] ?? '') === 'salary') ? 'salary' : 'cash';
          $employee_salary_deduction_date = null;
          if ($advance_type_employee === 'repay' && $employee_repay_method === 'salary') {
            $employee_salary_deduction_date = !empty($_POST['employee_salary_deduction_date']) ? $_POST['employee_salary_deduction_date'] : substr($date, 0, 10);
          }

          $stmt = $db->prepare("INSERT INTO employee_advances (employee_id, amount, notes, date, type, repay_method, salary_deduction_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
          $stmt->execute([$employee_id, $amount, $notes, $date, $advance_type_employee, $employee_repay_method, $employee_salary_deduction_date]);
          $new_id = $db->lastInsertId();

          if ($advance_type_employee === 'repay') {
            if ($employee_repay_method === 'salary') {
              // يتم الخصم من الراتب مباشرة ولا يدخل الخزينة اليومية
              syncAdvanceSalaryDeduction($db, $employee_id, $new_id, $amount, $employee_salary_deduction_date, $notes);
            } else {
              // يحسب في المصاريف اليومية كدخل نقدي
              $description = 'رد سلفة (عامل): ' . $employee['name'];
              syncAdvanceCashEntry($db, 'employee_advances', $new_id, 'in', $description, $amount, $date);
            }
          } else {
            $description = 'سُلفة للعامل: ' . $employee['name'];
            syncAdvanceCashEntry($db, 'employee_advances', $new_id, 'out', $description, $amount, $date);
          }
          file_put_contents(__DIR__ . '/../debug.log', "تم تسجيل حركة سلفة للعامل $employee_id: $amount (نوع: $advance_type_employee, طريقة: $employee_repay_method)\n", FILE_APPEND);
        }
      } elseif ($type === 'factory' && $factory_id) {
        $stmt = $db->prepare("SELECT name FROM factories WHERE id = ?");
        $stmt->execute([$factory_id]);
        $factory = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($factory) {
          $advance_type_factory = in_array($_POST['advance_type_factory'] ?? '', ['deposit', 'withdrawal'], true) ? $_POST['advance_type_factory'] : 'deposit';
          $factory_repay_method = (($_POST['factory_repay_method'] ?? '') === 'advances_only') ? 'advances_only' : 'daily';
          $stmt = $db->prepare("INSERT INTO factory_cash_advances (factory_id, amount, notes, date, type, repay_method) VALUES (?, ?, ?, ?, ?, ?)");
          $stmt->execute([$factory_id, $amount, $notes, $date, $advance_type_factory, $factory_repay_method]);
          $new_id = $db->lastInsertId();
          if ($advance_type_factory === 'withdrawal') {
            if ($factory_repay_method === 'daily') {
              $description = 'رد سلفة (مصنعية): ' . $factory['name'];
              syncAdvanceCashEntry($db, 'factory_cash_advances', $new_id, 'in', $description, $amount, $date);
            }
          } else {
            if ($factory_repay_method === 'daily') {
              $description = 'سُلفة للمصنعية: ' . $factory['name'];
              syncAdvanceCashEntry($db, 'factory_cash_advances', $new_id, 'out', $description, $amount, $date);
            }
          }
          file_put_contents(__DIR__ . '/../debug.log', "تم تسجيل حركة سلفة للمصنعية $factory_id: $amount (نوع: $advance_type_factory, طريقة: $factory_repay_method)\n", FILE_APPEND);
        }
      } elseif ($type === 'supplier' && $supplier_id) {
        $advance_type_supplier = in_array($_POST['advance_type_supplier'] ?? '', ['deposit', 'withdrawal'], true) ? $_POST['advance_type_supplier'] : 'deposit';
        $supplier_repay_method = (($_POST['supplier_repay_method'] ?? '') === 'advances_only') ? 'advances_only' : 'daily';
        $stmt = $db->prepare("SELECT name FROM suppliers WHERE id = ?");
        $stmt->execute([$supplier_id]);
        $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($supplier) {
          $db->beginTransaction();
          try {
            $stmt = $db->prepare("INSERT INTO supplier_child_advances (supplier_id, advance_number, amount, notes, date, type, repay_method) VALUES (?, 0, ?, ?, ?, ?, ?)");
            $success = $stmt->execute([$supplier_id, $amount, $notes, $date, $advance_type_supplier, $supplier_repay_method]);
            if ($success) {
              $new_id = $db->lastInsertId();
              resequenceAdvanceNumbers($db, $supplier_id);
              file_put_contents(__DIR__ . '/../debug.log', "تم إضافة سُلفة للمورد $supplier_id: $amount (نوع: $advance_type_supplier, طريقة: $supplier_repay_method)\n", FILE_APPEND);
              if ($advance_type_supplier === 'withdrawal') {
                if ($supplier_repay_method === 'daily') {
                  $description = 'سحب من المورد: ' . $supplier['name'];
                  syncAdvanceCashEntry($db, 'supplier_child_advances', $new_id, 'in', $description, $amount, $date);
                }
              } else {
                if ($supplier_repay_method === 'daily') {
                  $description = 'سُلفة للمورد: ' . $supplier['name'];
                  syncAdvanceCashEntry($db, 'supplier_child_advances', $new_id, 'out', $description, $amount, $date);
                }
              }
              $db->commit();
            } else {
              $db->rollBack();
              file_put_contents(__DIR__ . '/../ERROR.log', "فشل إضافة سُلفة للمورد $supplier_id\n", FILE_APPEND);
            }
          } catch (PDOException $e) {
            $db->rollBack();
            file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في إضافة سُلفة للمورد: " . $e->getMessage() . "\n", FILE_APPEND);
          }
        } else {
          file_put_contents(__DIR__ . '/../ERROR.log', "لم يتم العثور على المورد $supplier_id\n", FILE_APPEND);
        }
      }
    } catch (PDOException $e) {
      file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في إضافة سُلفة: " . $e->getMessage() . "\n", FILE_APPEND);
    }
  } else {
    file_put_contents(__DIR__ . '/../ERROR.log', "بيانات غير صالحة لإضافة السُلفة: نوع=$type, مبلغ=$amount, عامل=$employee_id, مصنع=$factory_id, مورد=$supplier_id\n", FILE_APPEND);
  }

  header("Location: daily_expenses_index.php");
  exit;
}

// حذف مصروف
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_expense'])) {
  $id = $_POST['expense_id'] ?? 0;

  if ($id) {
    try {
      $stmt = $db->prepare("SELECT description, amount, date FROM daily_expenses WHERE id = ?");
      $stmt->execute([$id]);
      $expense = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($expense) {
        $stmt = $db->prepare("SELECT source_table, source_id FROM daily_expenses WHERE id = ?");
        $stmt->execute([$id]);
        $link = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmt = $db->prepare("DELETE FROM daily_expenses WHERE id = ?");
        $stmt->execute([$id]);
        file_put_contents(__DIR__ . '/../debug.log', "تم حذف مصروف ID: $id, الوصف: {$expense['description']}\n", FILE_APPEND);

        // الأولوية للربط الدقيق (source_table/source_id) إن وُجد؛ وإلا نرجع للمطابقة القديمة بالمبلغ+التاريخ (سجلات قديمة قبل الربط)
        if (!empty($link['source_table']) && !empty($link['source_id'])) {
          if ($link['source_table'] === 'supplier_child_advances') {
            $stmt = $db->prepare("SELECT supplier_id FROM supplier_child_advances WHERE id = ?");
            $stmt->execute([$link['source_id']]);
            $sid = $stmt->fetchColumn();
            $db->prepare("DELETE FROM {$link['source_table']} WHERE id = ?")->execute([$link['source_id']]);
            if ($sid)
              resequenceAdvanceNumbers($db, $sid);
          } else {
            $db->prepare("DELETE FROM {$link['source_table']} WHERE id = ?")->execute([$link['source_id']]);
          }
          file_put_contents(__DIR__ . '/../debug.log', "تم حذف الحركة المرتبطة {$link['source_table']}#{$link['source_id']}\n", FILE_APPEND);
        } elseif (strpos($expense['description'], 'سُلفة للمصنعية:') === 0) {
          $factoryName = trim(substr($expense['description'], strlen('سُلفة للمصنعية:')));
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
        } elseif (strpos($expense['description'], 'سُلفة للمورد') === 0) {
          $supplierName = trim(substr($expense['description'], strlen('سُلفة للمورد:')));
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
        } elseif (strpos($expense['description'], 'سُلفة للعامل') === 0) {
          $employeeName = trim(substr($expense['description'], strlen('سُلفة للعامل:')));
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
        }
      }
    } catch (PDOException $e) {
      file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في حذف مصروف: " . $e->getMessage() . "\n", FILE_APPEND);
    }
  }

  header("Location: daily_expenses_index.php");
  exit;
}

// حذف دخل يومي
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_income'])) {
  $id = $_POST['income_id'] ?? 0;

  if ($id) {
    try {
      $db->beginTransaction();

      $stmt = $db->prepare("SELECT amount, notes, date, source_table, source_id FROM daily_income WHERE id = ?");
      $stmt->execute([$id]);
      $income = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($income && !empty($income['source_table']) && !empty($income['source_id'])) {
        if ($income['source_table'] === 'supplier_child_advances') {
          $sidStmt = $db->prepare("SELECT supplier_id FROM supplier_child_advances WHERE id = ?");
          $sidStmt->execute([$income['source_id']]);
          $sid = $sidStmt->fetchColumn();
          $db->prepare("DELETE FROM supplier_child_advances WHERE id = ?")->execute([$income['source_id']]);
          if ($sid)
            resequenceAdvanceNumbers($db, $sid);
        } else {
          $db->prepare("DELETE FROM {$income['source_table']} WHERE id = ?")->execute([$income['source_id']]);
        }
        file_put_contents(__DIR__ . '/../debug.log', "تم حذف حركة دخل مرتبطة {$income['source_table']}#{$income['source_id']}\n", FILE_APPEND);
      } elseif ($income) {
        if (strpos($income['notes'], 'رد سلفة (مصنعية):') === 0) {
          $factoryName = trim(substr($income['notes'], strlen('رد سلفة (مصنعية):')));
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
        } elseif (strpos($income['notes'], 'رد سلفة (عامل):') === 0) {
          $employeeName = trim(substr($income['notes'], strlen('رد سلفة (عامل):')));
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
        } elseif (strpos($income['notes'], 'سحب من المورد:') === 0) {
          $supplier_name = trim(str_replace('سحب من المورد:', '', $income['notes']));
          $stmt = $db->prepare("SELECT id FROM suppliers WHERE name = ?");
          $stmt->execute([$supplier_name]);
          $supplier = $stmt->fetch(PDO::FETCH_ASSOC);

          if ($supplier) {
            $supplier_id = $supplier['id'];
            $stmt = $db->prepare("
                            DELETE FROM supplier_child_advances 
                            WHERE supplier_id = ? AND amount = ? AND date = ? AND type = 'withdrawal'
                        ");
            $stmt->execute([$supplier_id, $income['amount'], $income['date']]);
            if ($stmt->rowCount() > 0) {
              resequenceAdvanceNumbers($db, $supplier_id);
              file_put_contents(__DIR__ . '/../debug.log', "تم حذف سُلفة مورد: {$income['amount']} بتاريخ {$income['date']} للمورد $supplier_id\n", FILE_APPEND);
            } else {
              file_put_contents(__DIR__ . '/../debug.log', "لم يتم العثور على سُلفة مورد مطابقة: supplier_id=$supplier_id, المبلغ={$income['amount']}, التاريخ={$income['date']}\n", FILE_APPEND);
            }
          } else {
            file_put_contents(__DIR__ . '/../debug.log', "خطأ: لم يتم العثور على المورد باسم $supplier_name\n", FILE_APPEND);
          }
        }

      }

      if ($income) {
        $stmt = $db->prepare("DELETE FROM daily_income WHERE id = ?");
        $stmt->execute([$id]);
        file_put_contents(__DIR__ . '/../debug.log', "تم حذف دخل يومي ID: $id\n", FILE_APPEND);
        $db->commit();
      } else {
        file_put_contents(__DIR__ . '/../ERROR.log', "خطأ: لم يتم العثور على سجل الدخل بمعرف $id\n", FILE_APPEND);
        $db->rollBack();
      }
    } catch (PDOException $e) {
      $db->rollBack();
      file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في حذف دخل يومي أو سُلفة مورد: " . $e->getMessage() . "\n", FILE_APPEND);
    }
  }

  header("Location: daily_expenses_index.php");
  exit;
}

// الحسابات والعرض اليومي للمصروفات والدخل
try {
  $daily_expenses_stmt = $db->prepare("
        SELECT de.id, de.description, de.amount, de.date,
               CASE 
                   WHEN de.description LIKE 'سُلفة للعامل:%' AND ea.employee_id IS NOT NULL THEN e.name
                   WHEN de.description LIKE 'سُلفة للعامل:%' AND ea.employee_id IS NULL THEN NULL
                   ELSE NULL
               END as employee_name
        FROM daily_expenses de
        LEFT JOIN employee_advances ea ON de.amount = ea.amount AND de.date = ea.date AND de.description LIKE 'سُلفة للعامل:%'
        LEFT JOIN employees e ON ea.employee_id = e.id AND e.is_deleted = 0
        WHERE DATE(de.date) = ? AND de.description NOT LIKE 'مصاريف الكاش:%'
        ORDER BY de.id DESC
    ");
  $daily_expenses_stmt->execute([date('Y-m-d')]);
  $daily_expenses = $daily_expenses_stmt->fetchAll(PDO::FETCH_ASSOC);

  $daily_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE DATE(date) = ? AND description NOT LIKE 'مصاريف الكاش:%'");
  $daily_total_stmt->execute([date('Y-m-d')]);
  $daily_total = $daily_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

  $cash_expenses_stmt = $db->prepare("SELECT id, description, amount, date FROM daily_expenses WHERE DATE(date) = ? AND description LIKE 'مصاريف الكاش:%' ORDER BY id DESC");
  $cash_expenses_stmt->execute([date('Y-m-d')]);
  $cash_expenses = $cash_expenses_stmt->fetchAll(PDO::FETCH_ASSOC);

  $cash_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE DATE(date) = ? AND description LIKE 'مصاريف الكاش:%'");
  $cash_total_stmt->execute([date('Y-m-d')]);
  $cash_total = $cash_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في جلب المصروفات اليومية: " . $e->getMessage() . "\n", FILE_APPEND);
}

try {
  $daily_income_stmt = $db->prepare("SELECT id, amount, notes, date FROM daily_income WHERE DATE(date) = ? ORDER BY id DESC");
  $daily_income_stmt->execute([date('Y-m-d')]);
  $daily_income = $daily_income_stmt->fetchAll(PDO::FETCH_ASSOC);

  $daily_income_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_income WHERE DATE(date) = ?");
  $daily_income_total_stmt->execute([date('Y-m-d')]);
  $daily_income_total = $daily_income_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في جلب الدخل اليومي: " . $e->getMessage() . "\n", FILE_APPEND);
}

$remaining_balance = $daily_income_total - $daily_total;
$overall_expenses_total = $daily_total + $cash_total;
?>

<main>
  <h1 class="main-title"><i class="fas fa-wallet"></i> إدارة الخزينة والمصروفات اليومية</h1>

  <div class="action-bar no-print">
    <a href="daily_expenses_print.php?date=<?php echo htmlspecialchars(date('Y-m-d')); ?>"
      class="btn-action secondary"><i class="fas fa-print"></i> طباعة تقرير اليوم</a>
    <a href="add_daily_income.php" class="btn-action success"><i class="fas fa-plus"></i> إضافة دخل جديد</a>
    <a href="cash_expenses_add.php" class="btn-action primary"><i class="fas fa-money-bill-wave"></i> مصاريف الكاش</a>
    <a href="summary_expenses.php" class="btn-action primary"><i class="fas fa-chart-bar"></i> ملخص الإجماليات</a>
  </div>

  <div class="stats-grid">
    <div class="stat-card income">
      <div class="info">
        <p>إجمالي الدخل اليومي</p>
        <h3><?php echo number_format($daily_income_total, 2); ?> <small>ج.م</small></h3>
      </div>
      <div class="icon-wrapper"><i class="fas fa-long-arrow-alt-up"></i></div>
    </div>
    <div class="stat-card expenses">
      <div class="info">
        <p>مصروفات الخزينة اليومية</p>
        <h3><?php echo number_format($daily_total, 2); ?> <small>ج.م</small></h3>
      </div>
      <div class="icon-wrapper"><i class="fas fa-long-arrow-alt-down"></i></div>
    </div>
    <div class="stat-card" style="background: var(--bg-card, #ffffff); border-right: 4px solid #f59e0b;">
      <div class="info">
        <p style="color: #d97706;"><i class="fas fa-wallet"></i> مصاريف الكاش (المحفظة)</p>
        <h3 style="color: #d97706;"><?php echo number_format($cash_total, 2); ?> <small>ج.م</small></h3>
        <span style="font-size: 0.75rem; color: var(--text-muted); display: block; margin-top: 2px;">إحصائي - لا يخصم من الخزينة</span>
      </div>
      <div class="icon-wrapper" style="background: rgba(245, 158, 11, 0.15); color: #d97706;"><i class="fas fa-wallet"></i></div>
    </div>
    <div class="stat-card balance">
      <div class="info">
        <p>الصافي المتبقي في الخزينة</p>
        <h3><?php echo number_format($remaining_balance, 2); ?> <small>ج.م</small></h3>
      </div>
      <div class="icon-wrapper"><i class="fas fa-scale-balanced"></i></div>
    </div>
  </div>

  <div class="forms-container no-print">
    <div class="form-card">
      <h2 class="section-title"><i class="fas fa-plus-circle"></i> تسجيل مصروف جديد</h2>
      <form method="POST" class="ui-form">
        <div class="form-group">
          <label><i class="fas fa-comment-alt"></i> البيان / البند</label>
          <input type="text" name="description" class="ui-input" placeholder="مثال: شراء مستلزمات بضاعة" required>
        </div>
        <div class="form-group">
          <label><i class="fas fa-pound-sign"></i> المبلغ (بالجنيه)</label>
          <input type="number" name="amount" step="0.01" min="0" class="ui-input" placeholder="0.00" required>
        </div>
        <div class="form-group">
          <label><i class="fas fa-calendar-alt"></i> التاريخ والوقت</label>
          <input type="datetime-local" name="date" class="ui-input"
            value="<?php echo htmlspecialchars($current_date); ?>" required>
        </div>
        <button type="submit" name="add_expense" class="ui-btn btn-primary"><i class="fas fa-save"></i> حفظ
          البند</button>
      </form>
    </div>

    <div class="form-card">
      <h2 class="section-title"><i class="fas fa-hand-holding-usd"></i> تسجيل سُلفة جديدة</h2>
      <form method="POST" class="ui-form">
        <input type="hidden" name="add_advance" value="1">

        <div class="form-group">
          <label><i class="fas fa-tags"></i> نوع السُلفة</label>
          <select name="advance_type" id="advance_type" class="ui-input" required onchange="toggleAdvanceFields()">
            <option value="">اختر الفئة</option>
            <option value="employee">سُلفة لـ عامل</option>
            <option value="factory">سُلفة لـ مصنعية</option>
            <option value="supplier">سُلفة لـ مورد</option>
          </select>
        </div>

        <div id="employee_field" class="form-group" style="display: none;">
          <label><i class="fas fa-user"></i> اسم العامل</label>
          <div class="search-wrapper">
            <input type="text" id="employee_search" class="ui-input"
              oninput="filterSelect('employee_search', 'employee_select')" placeholder="ابحث سريعاً عن العامل...">
          </div>
          <select name="employee_id" id="employee_select" class="ui-input">
            <option value="">اختر العامل</option>
            <?php foreach ($employees as $employee): ?>
              <option value="<?php echo htmlspecialchars($employee['id']); ?>">
                #<?php echo htmlspecialchars($employee['id']); ?> - <?php echo htmlspecialchars($employee['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
          <label style="margin-top: 10px;"><i class="fas fa-exchange-alt"></i> طبيعة الحركة</label>
          <select name="advance_type_employee" id="advance_type_employee" class="ui-input" onchange="toggleDailyExpenseRepayFields()">
            <option value="take">أخذ سلفة (للعامل)</option>
            <option value="repay">رد سلفة (من العامل)</option>
          </select>
          <div id="employee_repay_method_box" style="display: none; margin-top: 10px; padding: 10px; background: var(--bg-subtle); border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
            <label><i class="fas fa-sliders-h"></i> طريقة معالجة رد السلفة</label>
            <select name="employee_repay_method" id="employee_repay_method" class="ui-input" onchange="toggleDailyExpenseSalaryDate()">
              <option value="cash">حسابها في المصاريف اليومية / الخزينة (نقدي)</option>
              <option value="salary">خصم من راتب العامل في يوم محدد</option>
            </select>
            <div id="employee_salary_date_box" style="display: none; margin-top: 8px;">
              <label><i class="fas fa-calendar-day"></i> يوم الخصم من الراتب</label>
              <input type="date" name="employee_salary_deduction_date" id="employee_salary_deduction_date" class="ui-input" value="<?php echo date('Y-m-d'); ?>">
              <small style="color: var(--text-muted); font-size: 0.78rem; display: block; margin-top: 4px;">
                <i class="fas fa-info-circle"></i> سيتم خصم هذا المبلغ من مسير راتب العامل لتاريخ هذا اليوم، ولن يُحتسب كإيداع في الخزينة اليومية.
              </small>
            </div>
          </div>
        </div>

        <div id="factory_field" class="form-group" style="display: none;">
          <label><i class="fas fa-industry"></i> اسم المصنعية</label>
          <div class="search-wrapper">
            <input type="text" id="factory_search" class="ui-input"
              oninput="filterSelect('factory_search', 'factory_select')" placeholder="ابحث عن المصنعية...">
          </div>
          <select name="factory_id" id="factory_select" class="ui-input">
            <option value="">اختر المصنعية</option>
            <?php foreach ($factories as $factory): ?>
              <option value="<?php echo htmlspecialchars($factory['id']); ?>">
                #<?php echo htmlspecialchars($factory['id']); ?> - <?php echo htmlspecialchars($factory['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
          <label style="margin-top: 10px;"><i class="fas fa-exchange-alt"></i> طبيعة الحركة</label>
          <select name="advance_type_factory" id="advance_type_factory" class="ui-input" onchange="toggleDailyExpenseFactoryRepayFields()">
            <option value="deposit">أخذ سلفة (للمصنعية)</option>
            <option value="withdrawal">رد سلفة (من المصنعية)</option>
          </select>
          <div id="factory_repay_method_box" style="margin-top: 10px; padding: 10px; background: var(--bg-subtle); border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
            <label id="factory_repay_method_label"><i class="fas fa-sliders-h"></i> طريقة احتساب السُلفة في المصاريف</label>
            <select name="factory_repay_method" id="factory_repay_method" class="ui-input">
              <option value="daily">احتسابها في المصاريف اليومية (الخزينة)</option>
              <option value="advances_only">احتسابها في السلف فقط (بدون إضافة للمصاريف اليومية)</option>
            </select>
          </div>
        </div>

        <div id="supplier_field" class="form-group" style="display: none;">
          <label><i class="fas fa-truck"></i> اسم المورد</label>
          <div class="search-wrapper">
            <input type="text" id="supplier_search" class="ui-input"
              oninput="filterSelect('supplier_search', 'supplier_select')" placeholder="ابحث عن المورد...">
          </div>
          <select name="supplier_id" id="supplier_select" class="ui-input">
            <option value="">اختر المورد</option>
            <?php foreach ($suppliers as $supplier): ?>
              <option value="<?php echo htmlspecialchars($supplier['id']); ?>">
                #<?php echo htmlspecialchars($supplier['id']); ?> - <?php echo htmlspecialchars($supplier['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>

          <label style="margin-top: 10px;"><i class="fas fa-exchange-alt"></i> طبيعة الحركة</label>
          <select name="advance_type_supplier" id="advance_type_supplier" class="ui-input" onchange="toggleDailyExpenseSupplierRepayFields()">
            <option value="deposit">دفع إلى المورد</option>
            <option value="withdrawal">سحب من المورد (رد سلفة)</option>
          </select>
          <div id="supplier_repay_method_box" style="margin-top: 10px; padding: 10px; background: var(--bg-subtle); border-radius: var(--radius-md); border: 1px dashed var(--border-color);">
            <label id="supplier_repay_method_label"><i class="fas fa-sliders-h"></i> طريقة احتساب السُلفة في المصاريف</label>
            <select name="supplier_repay_method" id="supplier_repay_method" class="ui-input">
              <option value="daily">احتسابها في المصاريف اليومية (الخزينة)</option>
              <option value="advances_only">احتسابها في السلف فقط (بدون إضافة للمصاريف اليومية)</option>
            </select>
          </div>
        </div>

        <div class="form-group">
          <label><i class="fas fa-pound-sign"></i> قيمة السُلفة</label>
          <input type="number" name="amount" step="0.01" min="0" class="ui-input" placeholder="0.00" required>
        </div>
        <div class="form-group">
          <label><i class="fas fa-calendar-alt"></i> التاريخ والوقت</label>
          <input type="datetime-local" name="date" class="ui-input"
            value="<?php echo htmlspecialchars($current_date); ?>" required>
        </div>
        <div class="form-group">
          <label><i class="fas fa-sticky-note"></i> ملاحظات إضافية</label>
          <textarea name="notes" class="ui-input" rows="2" placeholder="اكتب أي ملاحظات هنا..."></textarea>
        </div>

        <button type="submit" name="add_advance" class="ui-btn btn-primary"><i class="fas fa-save"></i> حفظ
          السُلفة</button>
      </form>
    </div>
  </div>

  <div class="table-card">
    <h2 class="section-title"><i class="fas fa-list-ul"></i> بيان المصروفات العمومية لليوم
      (<?php echo htmlspecialchars(date('Y-m-d')); ?>)</h2>
    <div class="table-responsive">
      <table class="ui-table">
        <thead>
          <tr>
            <th>البيان البند</th>
            <th>المبلغ</th>
            <th>التاريخ والوقت</th>
            <th class="no-print">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($daily_expenses): ?>
            <?php foreach ($daily_expenses as $expense): ?>
              <tr>
                <td>
                  <?php
                  if (strpos($expense['description'], 'سُلفة للعامل') === 0 && $expense['employee_name']) {
                    echo htmlspecialchars("سُلفة للعامل: " . $expense['employee_name']);
                  } else {
                    echo htmlspecialchars($expense['description']);
                  }
                  ?>
                </td>
                <td style="font-weight: 600; color: var(--danger);"><?php echo number_format($expense['amount'], 2); ?> ج.م
                </td>
                <td><?php echo htmlspecialchars(format_datetime_display($expense['date'])); ?></td>
                <td class="action-buttons-group no-print">
                  <a href="edit_expense.php?id=<?php echo $expense['id']; ?>" class="btn-sm edit"><i
                      class="fas fa-edit"></i> تعديل</a>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="expense_id" value="<?php echo $expense['id']; ?>">
                    <button type="submit" name="delete_expense" class="btn-sm delete"
                      onclick="return confirm('هل أنت متأكد من الحذف؟ سيتم حذف السُلفة المرتبطة من سجل العامل أو المصنعية أو المورد إن وجدت.');"><i
                        class="fas fa-trash"></i> حذف</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="4" style="text-align: center; color: #999;">لا توجد مصروفات مسجلة اليوم.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="table-card">
    <h2 class="section-title"><i class="fas fa-wallet"></i> بيان مصاريف الكاش
      (<?php echo htmlspecialchars(date('Y-m-d')); ?>)</h2>
    <div class="table-responsive">
      <table class="ui-table">
        <thead>
          <tr>
            <th>البند</th>
            <th>المبلغ</th>
            <th>التاريخ والوقت</th>
            <th class="no-print">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($cash_expenses)): ?>
            <?php foreach ($cash_expenses as $cash): ?>
              <tr>
                <td><?php echo htmlspecialchars(str_replace('مصاريف الكاش:', '', $cash['description'])); ?></td>
                <td style="font-weight: 600; color: var(--danger);"><?php echo number_format($cash['amount'], 2); ?> ج.م
                </td>
                <td><?php echo htmlspecialchars(format_datetime_display($cash['date'])); ?></td>
                <td class="action-buttons-group no-print">
                  <a href="edit_expense.php?id=<?php echo $cash['id']; ?>" class="btn-sm edit"><i class="fas fa-edit"></i>
                    تعديل</a>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="expense_id" value="<?php echo $cash['id']; ?>">
                    <button type="submit" name="delete_expense" class="btn-sm delete"
                      onclick="return confirm('هل أنت متأكد من حذف هذا المصروف الكاش؟');"><i class="fas fa-trash"></i>
                      حذف</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="4" style="text-align: center; color: #999;">لا توجد مصاريف كاش اليوم.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="table-card">
    <h2 class="section-title"><i class="fas fa-arrow-alt-circle-up" style="color:var(--success);"></i> بيان الدخل
      والإيرادات لليوم (<?php echo htmlspecialchars(date('Y-m-d')); ?>)</h2>
    <div class="table-responsive">
      <table class="ui-table">
        <thead>
          <tr>
            <th>قيمة الإيراد</th>
            <th>ملاحظات والبيان</th>
            <th>التاريخ والوقت</th>
            <th class="no-print">الإجراءات</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($daily_income): ?>
            <?php foreach ($daily_income as $income): ?>
              <tr>
                <td style="font-weight: 600; color: var(--success);"><?php echo number_format($income['amount'], 2); ?> ج.م
                </td>
                <td><?php echo htmlspecialchars($income['notes'] ?? '-'); ?></td>
                <td><?php echo htmlspecialchars(format_datetime_display($income['date'])); ?></td>
                <td class="action-buttons-group no-print">
                  <a href="edit_daily_income.php?id=<?php echo $income['id']; ?>" class="btn-sm edit"><i
                      class="fas fa-edit"></i> تعديل</a>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="income_id" value="<?php echo $income['id']; ?>">
                    <button type="submit" name="delete_income" class="btn-sm delete"
                      onclick="return confirm('هل أنت متأكد من الحذف؟ سيتم حذف رد السلفة المرتبط من سجل العامل أو المصنعية أو المورد إن وجد.');"><i
                        class="fas fa-trash"></i> حذف</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="4" style="text-align: center; color: #999;">لا توجد إيرادات مسجلة اليوم.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/daily_expenses_index.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>