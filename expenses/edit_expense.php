<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

function isSafeReturnTo($url) {
    if (!$url) return false;
    if (strpos($url, '://') !== false) return false;
    if (strpos($url, "\n") !== false || strpos($url, "\r") !== false) return false;
    if (strpos($url, '//') === 0) return false;
    return true;
}

$return_to = $_GET['return_to'] ?? '';

// دالة لإعادة ترقيم advance_number للمورد
function resequenceAdvanceNumbers($db, $supplier_id) {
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
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في إعادة ترقيم advance_number: " . $e->getMessage() . "\n", FILE_APPEND);
    }
}

$expense_id = $_GET['id'] ?? 0;

if (!$expense_id) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ: معرف المصروف غير موجود\n", FILE_APPEND);
    header("Location: " . (isSafeReturnTo($return_to) ? $return_to : "daily_expenses_index.php"));
    exit;
}

try {
    $stmt = $db->prepare("
        SELECT de.id, de.description, de.amount, de.date, de.source_table, de.source_id, sca.type as advance_type
        FROM daily_expenses de
        LEFT JOIN supplier_child_advances sca ON (de.source_table = 'supplier_child_advances' AND de.source_id = sca.id) OR (de.source_table IS NULL AND de.amount = sca.amount AND de.date = sca.date)
        WHERE de.id = ?
    ");
    $stmt->execute([$expense_id]);
    $expense = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$expense) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ: لم يتم العثور على سجل المصروف بمعرف $expense_id\n", FILE_APPEND);
        header("Location: " . (isSafeReturnTo($return_to) ? $return_to : "daily_expenses_index.php"));
        exit;
    }
    file_put_contents(__DIR__ . '/../debug.log', "تم جلب بيانات المصروف ID=$expense_id: الوصف={$expense['description']}, المبلغ={$expense['amount']}, التاريخ={$expense['date']}\n", FILE_APPEND);
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات المصروف: " . $e->getMessage() . "\n", FILE_APPEND);
    die("خطأ في جلب بيانات المصروف.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_expense'])) {
    $new_description = $_POST['new_description'] ?? $expense['description'];
    $new_amount = (float)($_POST['new_amount'] ?? $expense['amount']);
    $new_date = normalize_input_datetime($_POST['new_date'] ?? $expense['date']);

    if ($new_description && $new_amount > 0) {
        try {
            // الأولوية للربط الدقيق عبر source_table و source_id
            if (!empty($expense['source_table']) && !empty($expense['source_id'])) {
                $srcTable = $expense['source_table'];
                $srcId = (int)$expense['source_id'];

                if ($srcTable === 'employee_advances') {
                    $stmt = $db->prepare("UPDATE employee_advances SET amount = ?, date = ? WHERE id = ?");
                    $stmt->execute([$new_amount, $new_date, $srcId]);
                    file_put_contents(__DIR__ . '/../debug.log', "تم تحديث سلفة عامل مرتبطة ID=$srcId: المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);
                } elseif ($srcTable === 'factory_cash_advances') {
                    $stmt = $db->prepare("UPDATE factory_cash_advances SET amount = ?, date = ? WHERE id = ?");
                    $stmt->execute([$new_amount, $new_date, $srcId]);
                    file_put_contents(__DIR__ . '/../debug.log', "تم تحديث سلفة مصنعية مرتبطة ID=$srcId: المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);
                } elseif ($srcTable === 'supplier_child_advances') {
                    $advance_type_supplier = $_POST['advance_type_supplier'] ?? ($expense['advance_type'] ?? 'deposit');
                    $stmt = $db->prepare("UPDATE supplier_child_advances SET amount = ?, date = ?, type = ? WHERE id = ?");
                    $stmt->execute([$new_amount, $new_date, $advance_type_supplier, $srcId]);
                    $supStmt = $db->prepare("SELECT supplier_id FROM supplier_child_advances WHERE id = ?");
                    $supStmt->execute([$srcId]);
                    $sid = $supStmt->fetchColumn();
                    if ($sid) {
                        resequenceAdvanceNumbers($db, $sid);
                    }
                    file_put_contents(__DIR__ . '/../debug.log', "تم تحديث سلفة مورد مرتبطة ID=$srcId: المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);
                }

                // تحديث المصروف نفسه
                $stmt = $db->prepare("UPDATE daily_expenses SET description = ?, amount = ?, date = ? WHERE id = ?");
                $stmt->execute([$new_description, $new_amount, $new_date, $expense_id]);
            } elseif (strpos($expense['description'], 'سُلفة للعامل') === 0) {
                // تحديث سلفة العامل في جدول employee_advances (للسجلات القديمة)
                $stmt = $db->prepare("UPDATE employee_advances SET amount = ?, date = ?, notes = ? WHERE amount = ? AND date = ?");
                $stmt->execute([$new_amount, $new_date, $new_description, $expense['amount'], $expense['date']]);
                file_put_contents(__DIR__ . '/../debug.log', "تم تحديث سُلفة عامل: المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);

                // تحديث المصروف المرتبط في جدول daily_expenses
                $stmt = $db->prepare("UPDATE daily_expenses SET description = ?, amount = ?, date = ? WHERE id = ?");
                $stmt->execute([$new_description, $new_amount, $new_date, $expense_id]);
                file_put_contents(__DIR__ . '/../debug.log', "تم تحديث المصروف ID=$expense_id: الوصف=$new_description, المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);
            } elseif (strpos($expense['description'], 'سُلفة للمصنعية') === 0) {
                $stmt = $db->prepare("UPDATE factory_cash_advances SET amount = ?, date = ?, notes = ? WHERE amount = ? AND date = ?");
                $stmt->execute([$new_amount, $new_date, $new_description, $expense['amount'], $expense['date']]);
                file_put_contents(__DIR__ . '/../debug.log', "تم تحديث سُلفة مصنعية: المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);

                // تحديث المصروف المرتبط في جدول daily_expenses
                $stmt = $db->prepare("UPDATE daily_expenses SET description = ?, amount = ?, date = ? WHERE id = ?");
                $stmt->execute([$new_description, $new_amount, $new_date, $expense_id]);
                file_put_contents(__DIR__ . '/../debug.log', "تم تحديث المصروف ID=$expense_id: الوصف=$new_description, المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);
            } elseif (strpos($expense['description'], 'سُلفة للمورد') === 0) {
                $advance_type_supplier = $_POST['advance_type_supplier'] ?? 'deposit';
                $stmt = $db->prepare("SELECT supplier_id FROM supplier_child_advances WHERE amount = ? AND date = ?");
                $stmt->execute([$expense['amount'], $expense['date']]);
                $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($supplier) {
                    $db->beginTransaction();
                    try {
                        $stmt = $db->prepare("UPDATE supplier_child_advances SET amount = ?, date = ?, notes = ?, type = ? WHERE amount = ? AND date = ? AND supplier_id = ?");
                        $stmt->execute([$new_amount, $new_date, $new_description, $advance_type_supplier, $expense['amount'], $expense['date'], $supplier['supplier_id']]);
                        resequenceAdvanceNumbers($db, $supplier['supplier_id']);
                        file_put_contents(__DIR__ . '/../debug.log', "تم تحديث سُلفة مورد: المبلغ=$new_amount, التاريخ=$new_date, النوع=$advance_type_supplier, المورد={$supplier['supplier_id']}\n", FILE_APPEND);

                        if ($advance_type_supplier === 'withdrawal') {
                            $income_notes = "سحب من المورد: " . explode(': ', $new_description)[1];
                            $stmt = $db->prepare("SELECT id FROM daily_income WHERE amount = ? AND date = ? AND notes LIKE ?");
                            $stmt->execute([$expense['amount'], $expense['date'], "سحب من المورد:%"]);
                            $existing_income = $stmt->fetch(PDO::FETCH_ASSOC);
                            if ($existing_income) {
                                $stmt = $db->prepare("UPDATE daily_income SET amount = ?, date = ?, notes = ? WHERE id = ?");
                                $stmt->execute([$new_amount, $new_date, $income_notes, $existing_income['id']]);
                                file_put_contents(__DIR__ . '/../debug.log', "تم تحديث دخل يومي: المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);
                            } else {
                                $stmt = $db->prepare("INSERT INTO daily_income (amount, notes, date) VALUES (?, ?, ?)");
                                $stmt->execute([$new_amount, $income_notes, $new_date]);
                                file_put_contents(__DIR__ . '/../debug.log', "تم إضافة دخل يومي: المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);
                            }
                            $stmt = $db->prepare("DELETE FROM daily_expenses WHERE id = ?");
                            $stmt->execute([$expense_id]);
                            file_put_contents(__DIR__ . '/../debug.log', "تم حذف المصروف ID=$expense_id بعد تحويله إلى دخل يومي\n", FILE_APPEND);
                        } else {
                            $stmt = $db->prepare("UPDATE daily_expenses SET description = ?, amount = ?, date = ? WHERE id = ?");
                            $stmt->execute([$new_description, $new_amount, $new_date, $expense_id]);
                            file_put_contents(__DIR__ . '/../debug.log', "تم تحديث المصروف ID=$expense_id: الوصف=$new_description, المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);
                            $stmt = $db->prepare("DELETE FROM daily_income WHERE amount = ? AND date = ? AND notes LIKE ?");
                            $stmt->execute([$expense['amount'], $expense['date'], "سحب من المورد:%"]);
                            file_put_contents(__DIR__ . '/../debug.log', "تم حذف دخل يومي مرتبط إن وجد\n", FILE_APPEND);
                        }
                        $db->commit();
                    } catch (PDOException $e) {
                        $db->rollBack();
                        file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث سُلفة المورد: " . $e->getMessage() . "\n", FILE_APPEND);
                        $error = "خطأ أثناء تحديث السُلفة: " . $e->getMessage();
                    }
                }
            } else {
                $stmt = $db->prepare("UPDATE daily_expenses SET description = ?, amount = ?, date = ? WHERE id = ?");
                $stmt->execute([$new_description, $new_amount, $new_date, $expense_id]);
                file_put_contents(__DIR__ . '/../debug.log', "تم تحديث المصروف ID=$expense_id: الوصف=$new_description, المبلغ=$new_amount, التاريخ=$new_date\n", FILE_APPEND);
            }

            if (!isset($error)) {
                header("Location: " . (isSafeReturnTo($return_to) ? $return_to : "daily_expenses_index.php"));
                exit;
            }
        } catch (PDOException $e) {
            file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث المصروف أو السُلفة: " . $e->getMessage() . "\n", FILE_APPEND);
            $error = "خطأ أثناء تحديث المصروف: " . $e->getMessage();
        }
    } else {
        $error = "يرجى إدخال وصف صالح ومبلغ أكبر من 0.";
        file_put_contents(__DIR__ . '/../debug.log', "خطأ: الوصف أو المبلغ غير صالح (الوصف='$new_description', المبلغ=$new_amount) للمصروف ID=$expense_id\n", FILE_APPEND);
    }
}
?>

<main>
    <h2><i class="fas fa-edit"></i> تعديل المصروف</h2>
    <?php if (isset($error)): ?>
        <p class="error"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>
    <form method="POST">
        <label for="new_description"><i class="fas fa-comment-alt"></i> الوصف</label>
        <input type="text" name="new_description" value="<?php echo htmlspecialchars($expense['description']); ?>" required>
        <label for="new_amount"><i class="fas fa-pound-sign"></i> المبلغ (جنيه)</label>
        <input type="number" name="new_amount" value="<?php echo htmlspecialchars(number_format($expense['amount'], 2, '.', '')); ?>" step="0.01" min="0" required>
        <label for="new_date"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</label>
        <input type="datetime-local" name="new_date" value="<?php echo htmlspecialchars(date('Y-m-d\TH:i', strtotime($expense['date']))); ?>" required>
        <?php if (strpos($expense['description'], 'سُلفة للمورد') === 0): ?>
            <label for="advance_type_supplier"><i class="fas fa-exchange-alt"></i> نوع السُلفة</label>
            <select name="advance_type_supplier" id="advance_type_supplier">
                <option value="deposit" <?php echo ($expense['advance_type'] === 'deposit') ? 'selected' : ''; ?>>دفع للعميل</option>
                <option value="withdrawal" <?php echo ($expense['advance_type'] === 'withdrawal') ? 'selected' : ''; ?>>سحب من العميل</option>
            </select>
        <?php endif; ?>
        <div class="form-actions" style="margin-top: 16px; display: flex; gap: 10px;">
            <button type="submit" name="edit_expense" class="btn btn-primary"><i class="fas fa-save"></i> حفظ التعديلات</button>
            <a href="daily_expenses_index.php" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
        </div>
    </form>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>