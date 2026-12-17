<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $factory_id = $_GET['factory_id'] ?? 0;
    $discount_id = $_GET['discount_id'] ?? 0;
    if (!$factory_id || !$discount_id) {
        throw new Exception("معرف المصنع أو الخصم غير موجود.");
    }

    $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
    $factory->execute([$factory_id]);
    $factory_data = $factory->fetch(PDO::FETCH_ASSOC);
    if (!$factory_data) {
        throw new Exception("المصنع غير موجود.");
    }

    $stmt = $db->prepare("SELECT amount, notes, date FROM factory_discounts WHERE id = ? AND factory_id = ?");
    $stmt->execute([$discount_id, $factory_id]);
    $discount = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$discount) {
        throw new Exception("الخصم غير موجود.");
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_discount'])) {
        $amount = floatval($_POST['amount'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $date = $_POST['date'] ?? date('Y-m-d');
        if ($amount > 0) {
            $stmt = $db->prepare("UPDATE factory_discounts SET amount = ?, notes = ?, date = ? WHERE id = ? AND factory_id = ?");
            $stmt->execute([$amount, $notes, $date, $discount_id, $factory_id]);
            header("Location: ../factory/factory_returns.php?factory_id=$factory_id");
            exit;
        } else {
            $error = "يجب أن يكون المبلغ أكبر من صفر.";
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في edit_discount.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main>
    <?php if (isset($error)): ?>
        <p class="error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></p>
    <?php else: ?>
        <h1><i class="fas fa-edit"></i> تعديل خصم - <?php echo htmlspecialchars($factory_data['name']); ?></h1>
        <form method="POST">
            <label for="amount"><i class="fas fa-money-bill"></i> المبلغ</label>
            <input type="number" name="amount" step="0.01" min="0" value="<?php echo htmlspecialchars($discount['amount']); ?>" required>
            <label for="notes"><i class="fas fa-sticky-note"></i> الملاحظات</label>
            <textarea name="notes"><?php echo htmlspecialchars($discount['notes'] ?? ''); ?></textarea>
            <label for="date"><i class="fas fa-calendar"></i> التاريخ</label>
            <div class="form-actions" style="margin-top: 16px; display: flex; gap: 10px;">
                <button type="submit" name="edit_discount" class="btn btn-primary"><i class="fas fa-save"></i> حفظ التعديلات</button>
                <a href="../factory/factory_returns.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary"><i class="fas fa-times"></i> إلغاء</a>
            </div>
        </form>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>