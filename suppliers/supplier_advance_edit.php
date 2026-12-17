<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];
$success = '';

// التحقق من المعرفات
$advance_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$supplier_id = isset($_GET['supplier_id']) ? intval($_GET['supplier_id']) : 0;

if ($advance_id <= 0 || $supplier_id <= 0) {
    header("Location: supplier_advance_details.php?id=$supplier_id");
    exit;
}

// جلب بيانات السُلفة
$stmt = $db->prepare("SELECT * FROM supplier_child_advances WHERE id = ? AND supplier_id = ?");
$stmt->execute([$advance_id, $supplier_id]);
$advance = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$advance) {
    header("Location: supplier_advance_details.php?id=$supplier_id");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_advance'])) {
    $amount = floatval($_POST['amount'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    $date = normalize_input_datetime($_POST['date'] ?? '');
    $type = $_POST['type'] ?? 'deposit';
    $repay_method = (($_POST['repay_method'] ?? '') === 'advances_only') ? 'advances_only' : 'daily';

    if ($amount <= 0) $errors[] = 'المبلغ يجب أن يكون أكبر من 0.';
    if (!in_array($type, ['deposit', 'withdrawal'])) $errors[] = 'نوع السُلفة غير صالح.';

    if (empty($errors)) {
        try {
            $stmt = $db->prepare("UPDATE supplier_child_advances SET amount = ?, notes = ?, date = ?, type = ?, repay_method = ? WHERE id = ? AND supplier_id = ?");
            $stmt->execute([$amount, $notes, $date, $type, $repay_method, $advance_id, $supplier_id]);

            $supplierStmt = $db->prepare("SELECT name FROM suppliers WHERE id = ?");
            $supplierStmt->execute([$supplier_id]);
            $supplier_name = $supplierStmt->fetchColumn() ?: '';
            if ($type === 'withdrawal') {
                if ($repay_method === 'daily') {
                    $label = 'سحب من المورد: ';
                    syncAdvanceCashEntry($db, 'supplier_child_advances', $advance_id, 'in', $label . $supplier_name, $amount, $date);
                } else {
                    deleteAdvanceCashEntry($db, 'supplier_child_advances', $advance_id);
                }
            } else {
                if ($repay_method === 'daily') {
                    $label = 'سُلفة للمورد: ';
                    syncAdvanceCashEntry($db, 'supplier_child_advances', $advance_id, 'out', $label . $supplier_name, $amount, $date);
                } else {
                    deleteAdvanceCashEntry($db, 'supplier_child_advances', $advance_id);
                }
            }

            header("Location: supplier_advance_details.php?id=$supplier_id");
            exit;
        } catch (Exception $e) {
            file_put_contents(__DIR__ . '/../debug.log', "خطأ أثناء التحديث: " . $e->getMessage() . "\n", FILE_APPEND);
            $errors[] = 'حدث خطأ أثناء تحديث السُلفة.';
        }
    }
}
?>

<main class="settings-container" style="max-width: 640px; margin: var(--space-6) auto;">
    <div class="card">
        <div class="card-header">
            <h1 class="card-title"><i class="fas fa-edit"></i> تعديل السُلفة</h1>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
                <i class="fas fa-exclamation-circle"></i>
                <div>
                    <?php foreach ($errors as $error): ?>
                        <p style="margin: 0;"><?php echo htmlspecialchars($error); ?></p>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="update_advance" value="1">

            <div class="form-group">
                <label for="amount"><i class="fas fa-money-bill-wave"></i> المبلغ (جنيه):</label>
                <input type="number" id="amount" name="amount" step="0.01" min="0.01" required value="<?php echo htmlspecialchars($advance['amount']); ?>">
            </div>

            <div class="form-group">
                <label for="type"><i class="fas fa-exchange-alt"></i> طبيعة الحركة:</label>
                <select id="type" name="type" required onchange="updateSupplierRepayLabels()">
                    <option value="deposit" <?php if ($advance['type'] === 'deposit') echo 'selected'; ?>>⬆ دفع للمورد (دفعة له)</option>
                    <option value="withdrawal" <?php if ($advance['type'] === 'withdrawal') echo 'selected'; ?>>⬇ سحب من المورد (استرداد منه)</option>
                </select>
            </div>

            <div class="form-group" id="repay_method_group">
                <label for="repay_method" id="repay_method_label"><i class="fas fa-sliders-h"></i> طريقة احتساب السلفة في المصاريف:</label>
                <select id="repay_method" name="repay_method">
                    <option value="daily" <?php if (($advance['repay_method'] ?? 'daily') === 'daily') echo 'selected'; ?>>احتسابها في المصاريف اليومية (الخزينة)</option>
                    <option value="advances_only" <?php if (($advance['repay_method'] ?? 'daily') === 'advances_only') echo 'selected'; ?>>احتسابها في السلف فقط </option>
                </select>
            </div>

            <div class="form-group">
                <label for="date"><i class="fas fa-calendar-alt"></i> التاريخ والوقت:</label>
                <input type="datetime-local" id="date" name="date" required value="<?php echo htmlspecialchars(date('Y-m-d\TH:i', strtotime($advance['date']))); ?>">
            </div>

            <div class="form-group">
                <label for="notes"><i class="fas fa-sticky-note"></i> الملاحظات:</label>
                <textarea id="notes" name="notes" rows="3"><?php echo htmlspecialchars($advance['notes']); ?></textarea>
            </div>

            <div style="margin-top: var(--space-5); display: flex; gap: var(--space-2); justify-content: flex-end;">
                <a href="supplier_advance_details.php?id=<?php echo $supplier_id; ?>" class="btn btn-secondary">إلغاء</a>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> حفظ التعديلات</button>
            </div>
        </form>
    </div>
</main>

<script>
function updateSupplierRepayLabels() {
    const typeEl = document.getElementById('type');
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
        repaySelect.options[1].text = 'احتسابها في السلف فقط ';
    }
}
document.addEventListener('DOMContentLoaded', updateSupplierRepayLabels);
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>
