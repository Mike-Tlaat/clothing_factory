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

$id = $_GET['id'] ?? 0;
if (!$id) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ: معرف الدخل غير موجود\n", FILE_APPEND);
    header("Location: " . (isSafeReturnTo($return_to) ? $return_to : "daily_expenses_index.php"));
    exit;
}

try {
    $stmt = $db->prepare("SELECT amount, notes, date FROM daily_income WHERE id = ?");
    $stmt->execute([$id]);
    $income = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$income) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ: لم يتم العثور على سجل الدخل بمعرف $id\n", FILE_APPEND);
        header("Location: " . (isSafeReturnTo($return_to) ? $return_to : "daily_expenses_index.php"));
        exit;
    }
    file_put_contents(__DIR__ . '/../debug.log', "تم جلب بيانات الدخل ID=$id: المبلغ={$income['amount']}, الملاحظات={$income['notes']}, التاريخ={$income['date']}\n", FILE_APPEND);
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات الدخل: " . $e->getMessage() . "\n", FILE_APPEND);
    die("خطأ في جلب بيانات الدخل.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_income'])) {
    $amount = $_POST['amount'] ?? $income['amount'];
    $notes = $_POST['notes'] ?? $income['notes'];
    $date = normalize_input_datetime($_POST['date'] ?? $income['date']);

    if ($amount > 0) {
        try {
            $db->beginTransaction();

            // تحديث سجل الدخل اليومي
            $stmt = $db->prepare("UPDATE daily_income SET amount = ?, notes = ?, date = ? WHERE id = ?");
            $stmt->execute([$amount, $notes, $date, $id]);
            file_put_contents(__DIR__ . '/../debug.log', "تم تحديث الدخل اليومي ID=$id: المبلغ=$amount, الملاحظات=$notes, التاريخ=$date\n", FILE_APPEND);

            // التحقق مما إذا كان السجل مرتبطًا بسُلفة مورد من نوع "سحب"
            if (strpos($notes, 'سحب من المورد:') === 0) {
                // استخراج اسم المورد من الملاحظات
                $supplier_name = trim(str_replace('سحب من المورد:', '', $notes));
                $stmt = $db->prepare("SELECT id FROM suppliers WHERE name = ?");
                $stmt->execute([$supplier_name]);
                $supplier = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($supplier) {
                    $supplier_id = $supplier['id'];
                    // تحديث سجل السُلفة في supplier_child_advances
                    $stmt = $db->prepare("
                        UPDATE supplier_child_advances 
                        SET amount = ?, notes = ?, date = ? 
                        WHERE supplier_id = ? AND amount = ? AND date = ? AND type = 'withdrawal'
                    ");
                    $success = $stmt->execute([$amount, $notes, $date, $supplier_id, $income['amount'], $income['date']]);
                    
                    if ($success && $stmt->rowCount() > 0) {
                        file_put_contents(__DIR__ . '/../debug.log', "تم تحديث سُلفة مورد ID=$supplier_id: المبلغ=$amount, الملاحظات=$notes, التاريخ=$date\n", FILE_APPEND);
                    } else {
                        file_put_contents(__DIR__ . '/../debug.log', "لم يتم العثور على سُلفة مورد مطابقة للتحديث: supplier_id=$supplier_id, المبلغ={$income['amount']}, التاريخ={$income['date']}\n", FILE_APPEND);
                    }
                } else {
                    file_put_contents(__DIR__ . '/../debug.log', "خطأ: لم يتم العثور على المورد باسم $supplier_name\n", FILE_APPEND);
                }
            }

            $db->commit();
            header("Location: " . (isSafeReturnTo($return_to) ? $return_to : "daily_expenses_index.php"));
            exit;
        } catch (PDOException $e) {
            $db->rollBack();
            file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث الدخل أو سُلفة المورد: " . $e->getMessage() . "\n", FILE_APPEND);
            $error = "خطأ أثناء تحديث الدخل: " . $e->getMessage();
        }
    } else {
        $error = "يرجى إدخال مبلغ صالح أكبر من 0.";
        file_put_contents(__DIR__ . '/../debug.log', "خطأ: المبلغ غير صالح ($amount) للدخل ID=$id\n", FILE_APPEND);
    }
}
?>

<main>
    <h1><i class="fas fa-money-check-alt"></i> تعديل الدخل اليومي</h1>
    <?php if (isset($error)): ?>
        <p class="error"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>
    <form method="POST">
        <label for="amount"><i class="fas fa-pound-sign"></i> المبلغ (جنيه)</label>
        <input type="number" name="amount" step="0.01" min="0" value="<?php echo htmlspecialchars(number_format($income['amount'], 2, '.', '')); ?>" required>
        <label for="date"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</label>
        <input type="datetime-local" name="date" value="<?php echo htmlspecialchars(date('Y-m-d\TH:i', strtotime($income['date']))); ?>" required>
        <label for="notes"><i class="fas fa-comment-alt"></i> ملاحظات</label>
        <div class="form-actions" style="margin-top: 16px; display: flex; gap: 10px;">
            <button type="submit" name="update_income" class="btn btn-primary"><i class="fas fa-save"></i> حفظ التعديلات</button>
            <a href="daily_expenses_index.php" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
        </div>
    </form>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>